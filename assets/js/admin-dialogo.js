/**
 * Common admin dialog (1.133.0 anpaDialogo, moved here in 1.136.0) and the
 * promise helper anpaConfirmar that replaces window.confirm in the admin.
 *
 *   anpaDialogo({ titulo, corpo: Node, accions: [{ texto, primaria, perigo, desactivada, onClick(pechar, boton) }], alPechar })
 *   anpaConfirmar({ titulo, texto, aceptar, perigo }) → Promise<boolean>
 *
 * Forms and buttons with data-anpa-confirmar="<text>" (+ optional
 * data-anpa-confirmar-accion, -titulo, -perigo) ask first and then submit
 * (or click) natively. Every text goes in with textContent.
 *
 * @package ANPA_Socios
 */
(function () {
	'use strict';

	// Focus goes to the first control, Esc or a click on the backdrop closes it and the focus goes
	// back to the opener. Without <dialog> support the same element is shown as a plain fixed
	// overlay (see .anpa-mgmt-dialogo in admin-ui.css).
	var anpaDialogoSeq = 0;
	function anpaDialogo(opts) {
		var opener = document.activeElement;
		var dlg = document.createElement('dialog');
		dlg.className = 'anpa-mgmt-dialogo';
		var id = 'anpa-mgmt-dialogo-' + (++anpaDialogoSeq);
		var h = document.createElement('h2');
		h.id = id + '-titulo';
		h.className = 'anpa-mgmt-dialogo-titulo';
		h.textContent = opts.titulo || '';
		dlg.setAttribute('aria-labelledby', h.id);
		dlg.appendChild(h);
		var corpo = document.createElement('div');
		corpo.className = 'anpa-mgmt-dialogo-corpo';
		if (opts.corpo) { corpo.appendChild(opts.corpo); }
		dlg.appendChild(corpo);
		var pe = document.createElement('div');
		pe.className = 'anpa-mgmt-dialogo-accions';
		var botons = [];
		var pechado = false;
		function pechar() {
			if (pechado) { return; }
			pechado = true;
			if (typeof dlg.close === 'function' && dlg.open) { dlg.close(); }
			dlg.removeAttribute('open');
			if (dlg.parentNode) { dlg.parentNode.removeChild(dlg); }
			if (opener && typeof opener.focus === 'function') { opener.focus(); }
			if (typeof opts.alPechar === 'function') { opts.alPechar(); }
		}
		(opts.accions || []).forEach(function (a) {
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'anpa-ui-btn' + (a.perigo ? ' anpa-ui-btn--danger' : (a.primaria ? ' anpa-ui-btn--primary' : ''));
			b.textContent = a.texto;
			b.disabled = !!a.desactivada;
			b.addEventListener('click', function () { if (a.onClick) { a.onClick(pechar, b); } else { pechar(); } });
			botons.push(b);
			pe.appendChild(b);
		});
		dlg.appendChild(pe);
		// Esc (native «cancel» event, plus keydown for the overlay fallback) and the backdrop.
		dlg.addEventListener('cancel', function (e) { e.preventDefault(); pechar(); });
		dlg.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); pechar(); } });
		dlg.addEventListener('click', function (e) { if (e.target === dlg) { pechar(); } });
		document.body.appendChild(dlg);
		if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
		var primeiro = dlg.querySelector('input, select, textarea, button:not([disabled])');
		if (primeiro) { primeiro.focus(); }
		return { dialog: dlg, pechar: pechar, botons: botons };
	}

	// «Cancelar» (secondary, first, initial focus) + the verb button. Esc, backdrop and Cancelar → false.
	function anpaConfirmar(opts) {
		return new Promise(function (resolve) {
			var corpo = document.createElement('p');
			corpo.className = 'anpa-mgmt-dialogo-texto';
			corpo.textContent = opts.texto || '';
			var d = anpaDialogo({
				titulo: opts.titulo || '',
				corpo: corpo,
				alPechar: function () { resolve(false); },
				accions: [
					{ texto: 'Cancelar' },
					{ texto: opts.aceptar || 'Confirmar', primaria: true, perigo: !!opts.perigo, onClick: function (pechar) { resolve(true); pechar(); } }
				]
			});
			d.botons[0].focus();
		});
	}

	window.anpaDialogo = anpaDialogo;
	window.anpaConfirmar = anpaConfirmar;

	// ── data-anpa-confirmar: PHP forms and buttons ──
	var ATTR = 'data-anpa-confirmar';
	var omitir = false; // loop guard: the native re-submit/click after «yes» must not ask again.

	function pedir(el) {
		var aceptar = el.getAttribute(ATTR + '-accion') || 'Confirmar';
		return anpaConfirmar({
			titulo: el.getAttribute(ATTR + '-titulo') || aceptar + '?',
			texto: el.getAttribute(ATTR) || '',
			aceptar: aceptar,
			perigo: el.hasAttribute(ATTR + '-perigo')
		});
	}

	document.addEventListener('submit', function (ev) {
		var f = ev.target;
		if (omitir || !f || f.tagName !== 'FORM') { return; }
		var sub = ev.submitter || null;
		var el = f.hasAttribute(ATTR) ? f : (sub && sub.hasAttribute(ATTR) ? sub : null);
		if (!el) { return; }
		ev.preventDefault();
		pedir(el).then(function (ok) {
			if (!ok) { return; }
			omitir = true;
			try {
				if (typeof f.requestSubmit === 'function') { f.requestSubmit(sub || undefined); } else { f.submit(); }
			} finally { omitir = false; }
		});
	});

	// Buttons or links outside a submit (a submit button is handled by the submit event above).
	document.addEventListener('click', function (ev) {
		if (omitir || !ev.target || typeof ev.target.closest !== 'function') { return; }
		var el = ev.target.closest('[' + ATTR + ']');
		if (!el || el.tagName === 'FORM' || el.type === 'submit') { return; }
		ev.preventDefault();
		pedir(el).then(function (ok) {
			if (!ok) { return; }
			omitir = true;
			try { el.click(); } finally { omitir = false; }
		});
	});
}());
