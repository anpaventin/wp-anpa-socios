/**
 * Public confirmation dialog (1.137.0): replaces window.confirm in the member area,
 * the shop panel and the till.
 *
 *   window.AnpaConfirmar.abrir({ titulo, texto, aceptar, perigo }) → Promise<boolean>
 *
 * A native <dialog> opened with showModal(). Focus starts on «Cancelar»; Esc and a click on
 * the backdrop mean «no»; focus goes back to the opener. Every text goes in with textContent.
 * Without <dialog> support (or if anything throws while opening it) the answer is the native
 * confirm of `texto`, so an action is never run without asking. Look: assets/css/anpa-base.css
 * (.anpa-confirmar). The admin has its own window.anpaConfirmar (admin-dialogo.js), which this
 * file never replaces.
 *
 * @package ANPA_Socios
 */
(function () {
	'use strict';

	var i18n = (window.wp && window.wp.i18n && typeof window.wp.i18n.__ === 'function') ? window.wp.i18n : null;
	function __(s) { return i18n ? i18n.__(s, 'anpa-socios') : s; }

	var seq = 0;

	function nativo(texto) {
		try { return Promise.resolve(!!window.confirm(texto)); } catch (_) { return Promise.resolve(false); }
	}

	function abrir(opts) {
		opts = opts || {};
		var texto = String(opts.texto || '');
		if (typeof window.HTMLDialogElement === 'undefined' || typeof document.createElement !== 'function') {
			return nativo(texto);
		}
		var dlg = null;
		try {
			dlg = document.createElement('dialog');
			if (typeof dlg.showModal !== 'function') { return nativo(texto); }
		} catch (_) {
			return nativo(texto);
		}

		return new Promise(function (resolve) {
			var opener = document.activeElement;
			var feito = false;
			function pechar(resposta) {
				if (feito) { return; }
				feito = true;
				try { if (dlg.open && typeof dlg.close === 'function') { dlg.close(); } } catch (_) {}
				dlg.removeAttribute('open');
				if (dlg.parentNode) { dlg.parentNode.removeChild(dlg); }
				if (opener && typeof opener.focus === 'function') { opener.focus(); }
				resolve(!!resposta);
			}
			try {
				var id = 'anpa-confirmar-' + (++seq);
				dlg.className = 'anpa-confirmar';
				dlg.setAttribute('aria-labelledby', id + '-titulo');
				dlg.setAttribute('aria-describedby', id + '-texto');
				var h = document.createElement('h2');
				h.id = id + '-titulo';
				h.className = 'anpa-confirmar-titulo';
				h.textContent = opts.titulo || '';
				var p = document.createElement('p');
				p.id = id + '-texto';
				p.className = 'anpa-confirmar-texto';
				p.textContent = texto;
				var pe = document.createElement('div');
				pe.className = 'anpa-confirmar-accions';
				var cancelar = document.createElement('button');
				cancelar.type = 'button';
				cancelar.className = 'anpa-confirmar-btn anpa-confirmar-btn--secundario';
				cancelar.textContent = __('Cancelar');
				cancelar.addEventListener('click', function () { pechar(false); });
				var aceptar = document.createElement('button');
				aceptar.type = 'button';
				aceptar.className = 'anpa-confirmar-btn' + (opts.perigo ? ' anpa-confirmar-btn--perigo' : '');
				aceptar.textContent = opts.aceptar || __('Confirmar');
				aceptar.addEventListener('click', function () { pechar(true); });
				pe.appendChild(cancelar);
				pe.appendChild(aceptar);
				dlg.appendChild(h);
				dlg.appendChild(p);
				dlg.appendChild(pe);
				// Esc (native «cancel» event) and a click on the backdrop.
				dlg.addEventListener('cancel', function (e) { e.preventDefault(); pechar(false); });
				dlg.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); pechar(false); } });
				dlg.addEventListener('click', function (e) { if (e.target === dlg) { pechar(false); } });
				document.body.appendChild(dlg);
				dlg.showModal();
				cancelar.focus();
			} catch (_) {
				// Could not show it: ask natively instead of running the action unasked.
				feito = true;
				try { if (dlg.parentNode) { dlg.parentNode.removeChild(dlg); } } catch (_e) {}
				nativo(texto).then(resolve);
			}
		});
	}

	window.AnpaConfirmar = { abrir: abrir };
}());
