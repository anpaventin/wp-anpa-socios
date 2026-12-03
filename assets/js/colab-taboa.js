/**
 * Colaboradores admin lists: click-to-sort headers, instant search and
 * pagination over server-rendered tables (`<table data-colab-taboa>`).
 *
 * Progressive enhancement of the same list pattern as Xestión (admin-table.js
 * sortRows/pageSlice, `anpa-sortable` headers, «Buscar…», «Por páxina»). The
 * PHP-rendered <tr> nodes are kept, so their links, forms and nonces keep
 * working; without JavaScript the table renders complete.
 *
 * Optional select filter on one column (1.123.1, e.g. the contacts' state):
 * the table declares `data-colab-filtro` (column index), `data-colab-filtro-etiqueta`
 * (label), `data-colab-filtro-opcions` (JSON [[value,label],…]) and optionally
 * `data-colab-filtro-inicial`; each cell of that column carries `data-filtro`.
 * It applies at once, like the search.
 *
 * Sort key per cell: its `data-orde` attribute when present (timestamps,
 * numbers, state order), else its text. Headers with `data-sen-orde` (actions,
 * thumbnails) are not sortable.
 *
 * UMD-style: the pure helpers are exported for Node tests.
 *
 * @since 1.123.0
 * @package ANPA_Socios
 */
(function (root, factory) {
	'use strict';
	var taboa = root && root.AnpaAdminTable ? root.AnpaAdminTable : (typeof require === 'function' ? require('./admin-table.js') : null);
	var api = factory(taboa);
	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}
	if (root) {
		root.AnpaColabTaboa = api;
		if (root.document) {
			var arrincar = function () { api.iniciar(root.document); };
			if (root.document.readyState === 'loading') {
				root.document.addEventListener('DOMContentLoaded', arrincar);
			} else {
				arrincar();
			}
		}
	}
})(typeof window !== 'undefined' ? window : null, function (taboa) {
	'use strict';

	var TAMAÑOS = [['10', '10'], ['50', '50'], ['100', '100'], ['0', 'Todos']];

	/**
	 * Sort key of a cell: `data-orde` (a number when numeric) or the text.
	 *
	 * @param {string|null} orde  data-orde attribute, null when absent.
	 * @param {string} texto      Cell text.
	 * @returns {number|string}
	 */
	function chaveOrde(orde, texto) {
		var v = orde === null || orde === undefined || String(orde).trim() === '' ? String(texto || '').trim() : String(orde).trim();
		return /^-?\d+(\.\d+)?$/.test(v) ? Number(v) : v;
	}

	function normalizar(s) {
		var t = String(s || '').toLowerCase();
		return typeof t.normalize === 'function' ? t.normalize('NFD').replace(/[\u0300-\u036f]/g, '') : t;
	}

	/**
	 * Whether a row's text contains every word of the query (accent- and
	 * case-insensitive). An empty query matches everything.
	 */
	function coincide(textoFila, consulta) {
		var palabras = normalizar(consulta).split(/\s+/).filter(Boolean);
		var texto = normalizar(textoFila);
		return palabras.every(function (p) { return texto.indexOf(p) !== -1; });
	}

	/**
	 * Rows ({texto, chaves:[...], filtro}) filtered by the query on `texto` and
	 * by the select value on `filtro` ('' = all), then sorted by the column
	 * index. Pure: returns a new array.
	 */
	function preparar(filas, consulta, col, dir, filtro) {
		var fv = filtro === null || filtro === undefined ? '' : String(filtro);
		var visibles = filas.filter(function (f) { return coincide(f.texto, consulta) && ('' === fv || String(f.filtro || '') === fv); });
		if (col === null || col === undefined || col < 0) {
			return visibles;
		}
		var chaveadas = visibles.map(function (f) { return { f: f, k: f.chaves[col] }; });
		return taboa.sortRows(chaveadas, 'k', dir).map(function (e) { return e.f; });
	}

	function el(doc, tag, clase, texto) {
		var e = doc.createElement(tag);
		if (clase) { e.className = clase; }
		if (texto !== undefined) { e.textContent = texto; }
		return e;
	}

	function melloraTaboa(doc, taboaEl) {
		var cabeceira = taboaEl.tHead && taboaEl.tHead.rows[0];
		var corpo = taboaEl.tBodies[0];
		if (!cabeceira || !corpo || taboaEl.getAttribute('data-colab-taboa-activa')) { return; }
		taboaEl.setAttribute('data-colab-taboa-activa', '1');

		var colFiltro = taboaEl.hasAttribute('data-colab-filtro') ? parseInt(taboaEl.getAttribute('data-colab-filtro'), 10) : -1;
		var filas = Array.prototype.map.call(corpo.rows, function (tr) {
			var cela = colFiltro >= 0 ? tr.cells[colFiltro] : null;
			return {
				nodo: tr,
				texto: tr.textContent,
				filtro: cela ? (cela.getAttribute('data-filtro') || '') : '',
				chaves: Array.prototype.map.call(tr.cells, function (td) { return chaveOrde(td.getAttribute('data-orde'), td.textContent); })
			};
		});
		var estado = { col: null, dir: 'asc', pax: 1, tam: 10, q: '', f: '' };
		var etiquetas = [];

		var envolt = el(doc, 'div', 'anpa-colab-taboa-envolt');
		taboaEl.parentNode.insertBefore(envolt, taboaEl);
		var barra = el(doc, 'div', 'anpa-colab-taboa-barra');
		var busca = el(doc, 'input');
		busca.type = 'search';
		busca.placeholder = 'Buscar\u2026';
		busca.setAttribute('aria-label', 'Buscar na listaxe');
		var conta = el(doc, 'span', 'anpa-colab-taboa-conta');
		barra.appendChild(busca);
		if (colFiltro >= 0) {
			var opcions = [];
			try { opcions = JSON.parse(taboaEl.getAttribute('data-colab-filtro-opcions') || '[]'); } catch (e) { opcions = []; }
			var rotulo = el(doc, 'label', 'anpa-colab-taboa-filtro', (taboaEl.getAttribute('data-colab-filtro-etiqueta') || '') + ' ');
			var selF = el(doc, 'select');
			var todos = el(doc, 'option', '', 'Todos');
			todos.value = '';
			selF.appendChild(todos);
			var inicial = taboaEl.getAttribute('data-colab-filtro-inicial') || '';
			opcions.forEach(function (o) {
				var opt = el(doc, 'option', '', String(o[1]));
				opt.value = String(o[0]);
				if (opt.value === inicial) { opt.selected = true; estado.f = inicial; }
				selF.appendChild(opt);
			});
			selF.addEventListener('change', function () { estado.f = selF.value; estado.pax = 1; pintar(); });
			rotulo.appendChild(selF);
			barra.appendChild(rotulo);
		}
		barra.appendChild(conta);
		var cadro = el(doc, 'div', 'anpa-colab-taboa-cadro');
		envolt.appendChild(barra);
		envolt.appendChild(cadro);
		cadro.appendChild(taboaEl);
		var pe = el(doc, 'div', 'anpa-mgmt-pagination');
		envolt.appendChild(pe);

		Array.prototype.forEach.call(cabeceira.cells, function (th, i) {
			etiquetas[i] = th.textContent;
			if (th.hasAttribute('data-sen-orde')) { return; }
			th.classList.add('anpa-sortable');
			th.addEventListener('click', function () {
				if (estado.col === i) {
					estado.dir = estado.dir === 'asc' ? 'desc' : 'asc';
				} else {
					estado.col = i;
					estado.dir = 'asc';
				}
				estado.pax = 1;
				pintar();
			});
		});

		function pintar() {
			var lista = preparar(filas, estado.q, estado.col, estado.dir, estado.f);
			var paxinas = Math.max(1, Math.ceil(lista.length / (estado.tam || lista.length || 1)));
			estado.pax = Math.min(Math.max(1, estado.pax), paxinas);
			Array.prototype.forEach.call(cabeceira.cells, function (th, i) {
				if (th.classList.contains('anpa-sortable')) {
					th.textContent = etiquetas[i] + (estado.col === i ? (estado.dir === 'asc' ? ' \u25B2' : ' \u25BC') : '');
				}
			});
			while (corpo.firstChild) { corpo.removeChild(corpo.firstChild); }
			taboa.pageSlice(lista, estado.pax, estado.tam).forEach(function (f) { corpo.appendChild(f.nodo); });
			conta.textContent = lista.length + ' de ' + filas.length;
			pintarPaxinacion(pe, lista.length, paxinas);
		}

		function pintarPaxinacion(pe, total, paxinas) {
			while (pe.firstChild) { pe.removeChild(pe.firstChild); }
			var rot = el(doc, 'label', '', 'Por p\u00E1xina: ');
			var sel = el(doc, 'select');
			TAMAÑOS.forEach(function (o) {
				var opt = el(doc, 'option', '', o[1]);
				opt.value = o[0];
				if (String(estado.tam) === o[0]) { opt.selected = true; }
				sel.appendChild(opt);
			});
			sel.addEventListener('change', function () { estado.tam = parseInt(sel.value, 10) || 0; estado.pax = 1; pintar(); });
			rot.appendChild(sel);
			pe.appendChild(rot);
			var ant = el(doc, 'button', 'button button-small', 'Anterior');
			ant.type = 'button';
			ant.disabled = estado.pax <= 1;
			ant.addEventListener('click', function () { estado.pax -= 1; pintar(); });
			pe.appendChild(ant);
			pe.appendChild(el(doc, 'span', '', 'P\u00E1xina ' + estado.pax + ' de ' + paxinas + ' (' + total + ')'));
			var seg = el(doc, 'button', 'button button-small', 'Seguinte');
			seg.type = 'button';
			seg.disabled = estado.pax >= paxinas;
			seg.addEventListener('click', function () { estado.pax += 1; pintar(); });
			pe.appendChild(seg);
		}

		busca.addEventListener('input', function () { estado.q = busca.value; estado.pax = 1; pintar(); });
		pintar();
	}

	function iniciar(doc) {
		Array.prototype.forEach.call(doc.querySelectorAll('table[data-colab-taboa]'), function (t) { melloraTaboa(doc, t); });
	}

	return { chaveOrde: chaveOrde, coincide: coincide, preparar: preparar, iniciar: iniciar };
});
