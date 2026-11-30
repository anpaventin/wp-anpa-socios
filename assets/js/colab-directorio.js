/**
 * Collaborators network (1.106.0): filtering of the public directory
 * ([anpa_colaboradores]).
 *
 * The list is rendered by the server and page-cached, the same for every
 * visitor. This file only shows the search box and the category chips (hidden
 * in the markup, so without JavaScript the whole list shows) and hides the
 * shops that do not match. It reads `data-categoria` and `data-texto` (lower
 * case, no accents) from each shop and never builds markup from strings.
 *
 * @since  1.106.0
 * @package ANPA_Socios
 */

(function () {
	'use strict';

	const { _n, sprintf } = wp.i18n;

	/** Lower case, no accents, single spaces (as the server writes data-texto). */
	function paraBusca(s) {
		var t = String(s === undefined || s === null ? '' : s).toLowerCase();
		try { t = t.normalize('NFD').replace(/[̀-ͯ]/g, ''); } catch (_) {}
		return t.replace(/\s+/g, ' ').trim();
	}

	function iniciar(dir) {
		var filtros = dir.querySelector('.anpa-colab-filtros');
		var busca = dir.querySelector('.anpa-colab-busca');
		var conta = dir.querySelector('.anpa-colab-conta-resultados');
		var ningun = dir.querySelector('.anpa-colab-sen-resultados');
		var chips = Array.prototype.slice.call(dir.querySelectorAll('.anpa-colab-chip-filtro'));
		var comercios = Array.prototype.slice.call(dir.querySelectorAll('.anpa-colab-lista .anpa-colab-comercio')).map(function (art) {
			return {
				art: art,
				categoria: art.getAttribute('data-categoria') || '',
				texto: paraBusca(art.getAttribute('data-texto') || art.textContent),
			};
		});
		if (!filtros || !busca || !comercios.length) { return; }

		var categoria = '';

		function filtrar() {
			var palabras = paraBusca(busca.value).split(' ').filter(Boolean);
			var n = 0;
			comercios.forEach(function (c) {
				var ve = (categoria === '' || c.categoria === categoria)
					&& palabras.every(function (p) { return c.texto.indexOf(p) >= 0; });
				c.art.hidden = !ve;
				if (ve) { n += 1; }
			});
			if (conta) {
				/* translators: %d: number of shops */
				conta.textContent = sprintf( _n( '%d establecemento', '%d establecementos', n, 'anpa-socios' ), n );
			}
			if (ningun) { ningun.hidden = n > 0; }
		}

		chips.forEach(function (b) {
			b.addEventListener('click', function () {
				categoria = b.getAttribute('data-categoria') || '';
				chips.forEach(function (o) {
					o.setAttribute('aria-pressed', o === b ? 'true' : 'false');
				});
				filtrar();
			});
		});
		busca.addEventListener('input', filtrar);
		busca.addEventListener('keydown', function (ev) {
			if (ev.key === 'Enter') { ev.preventDefault(); busca.blur(); }
		});

		filtros.hidden = false;
		filtrar();
	}

	function todos() {
		Array.prototype.forEach.call(document.querySelectorAll('.anpa-colab-directorio'), iniciar);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', todos);
	} else {
		todos();
	}
})();
