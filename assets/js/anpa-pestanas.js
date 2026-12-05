/**
 * ANPA Socios - shared tab navigation (1.126.0).
 *
 * One component for the shop panel (colab-portal.js) and the member area
 * (area.js): ARIA tablist / tab / tabpanel roles, aria-selected, roving
 * tabindex, Left/Right/Home/End keys, #hash deep links and the browser back
 * button (popstate / hashchange). It does not draw anything: each screen
 * builds its buttons and passes them in; the colours live in anpa-base.css.
 *
 * AnpaPestanas.montar({
 *   barra:      element that holds the tab buttons (gets role="tablist"),
 *   etiqueta:   accessible name of the tab bar (optional),
 *   pestanas:   [{ id, tab: button, panel: element|null }, ...] in order; ids
 *               are lowercase letters (they are the #hash),
 *   inicial:    id marked at start (optional; none = nothing marked yet),
 *   padrao:     id shown when the address has no tab (back to the first entry),
 *   ocultar:    false when the screen shows/hides the panels itself,
 *   activo:     function () -> bool; false = ignore address changes,
 *   alEscoller: function (id, { foco }) called after a tab is chosen,
 * }) -> { escoller(id, { foco, historial }), marcar(id, historial, rolar), actual(), limpar() }
 */
(function () {
	'use strict';

	var instancias = [];
	var escoitando = false;

	/** The tab named in the address (#axuda), or ''. */
	function idDoEnderezo(ids) {
		var h = '';
		try { h = String(window.location.hash || ''); } catch (_) {}
		var m = /^#([a-z]+(?:-[a-z]+)*)$/.exec(h);
		return m && ids.indexOf(m[1]) >= 0 ? m[1] : '';
	}

	function enderezoBaleiro() {
		var h = '';
		try { h = String(window.location.hash || ''); } catch (_) {}
		return h === '' || h === '#';
	}

	function aoCambiarEnderezo() {
		// A panel that was drawn again leaves its old bar out of the page.
		instancias = instancias.filter(function (p) { return document.documentElement.contains(p.barra); });
		instancias.forEach(function (p) { p.sincronizar(); });
	}

	function escoitar() {
		if (escoitando) { return; }
		escoitando = true;
		window.addEventListener('hashchange', aoCambiarEnderezo);
		window.addEventListener('popstate', aoCambiarEnderezo);
	}

	function montar(opts) {
		var barra = opts.barra;
		var lista = opts.pestanas || [];
		var ids = lista.map(function (p) { return p.id; });
		var porId = {};
		var actual = '';
		var ocultar = opts.ocultar !== false;

		barra.setAttribute('role', 'tablist');
		if (opts.etiqueta) { barra.setAttribute('aria-label', opts.etiqueta); }
		lista.forEach(function (p, i) {
			porId[p.id] = p;
			p.tab.setAttribute('role', 'tab');
			p.tab.setAttribute('aria-selected', 'false');
			p.tab.tabIndex = i === 0 ? 0 : -1;
			if (p.panel) {
				if (p.panel.id) { p.tab.setAttribute('aria-controls', p.panel.id); }
				p.panel.setAttribute('role', 'tabpanel');
				if (p.tab.id) { p.panel.setAttribute('aria-labelledby', p.tab.id); }
			}
			p.tab.addEventListener('click', function () { escoller(p.id, { foco: false }); });
		});

		/** Marks one tab (ARIA, tabindex, panels); `historial`: write #id in the address. */
		function marcar(id, historial, rolar) {
			if (!porId[id]) { return false; }
			actual = id;
			lista.forEach(function (p) {
				var si = p.id === id;
				p.tab.setAttribute('aria-selected', si ? 'true' : 'false');
				p.tab.tabIndex = si ? 0 : -1;
				p.tab.classList.toggle('is-active', si);
				if (ocultar && p.panel) { p.panel.hidden = !si; }
			});
			if (rolar) {
				try { porId[id].tab.scrollIntoView({ block: 'nearest', inline: 'nearest' }); } catch (_) {}
			}
			if (historial) {
				try {
					if (window.location.hash !== '#' + id) {
						window.history.pushState(null, '', window.location.pathname + window.location.search + '#' + id);
					}
				} catch (_) {}
			}
			return true;
		}

		/** Chooses a tab: marks it, tells the screen and (keys) moves the focus. */
		function escoller(id, o) {
			o = o || {};
			if (!marcar(id, o.historial !== false, o.rolar !== false)) { return; }
			if (opts.alEscoller) { opts.alEscoller(id, { foco: !!o.foco }); }
			if (o.foco) {
				try { porId[id].tab.focus(); } catch (_) {}
			}
		}

		barra.addEventListener('keydown', function (ev) {
			var i = ids.indexOf(actual);
			if (i < 0) { i = 0; }
			var j = -1;
			if (ev.key === 'ArrowRight' || ev.key === 'ArrowDown') { j = (i + 1) % ids.length; }
			else if (ev.key === 'ArrowLeft' || ev.key === 'ArrowUp') { j = (i - 1 + ids.length) % ids.length; }
			else if (ev.key === 'Home') { j = 0; }
			else if (ev.key === 'End') { j = ids.length - 1; }
			if (j < 0) { return; }
			ev.preventDefault();
			escoller(ids[j], { foco: true });
		});

		var inst = {
			barra: barra,
			sincronizar: function () {
				if (opts.activo && !opts.activo()) { return; }
				var id = idDoEnderezo(ids);
				if (!id && opts.padrao && enderezoBaleiro()) { id = opts.padrao; }
				if (id && id !== actual) { escoller(id, { foco: true, historial: false }); }
			},
			escoller: escoller,
			marcar: marcar,
			actual: function () { return actual; },
			/** Drops the #id from the address (the session ended). */
			limpar: function () {
				try {
					if (idDoEnderezo(ids)) {
						window.history.replaceState(null, '', window.location.pathname + window.location.search);
					}
				} catch (_) {}
			},
		};
		if (opts.inicial) { marcar(opts.inicial, false, false); }
		instancias.push(inst);
		escoitar();
		return inst;
	}

	window.AnpaPestanas = { montar: montar, idDoEnderezo: idDoEnderezo };
}());
