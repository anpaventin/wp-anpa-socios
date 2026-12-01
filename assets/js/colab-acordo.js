/**
 * Collaborators network (1.117.0): the collaboration agreement as it is
 * shown. The stored text is plain text; this file only reads its structure
 * (the PHP twin is ANPA_Socios_Colab::acordo_bloques(), and both must give
 * the same blocks for the same text: tests/fixtures/acordo-casos.json):
 *  - the first non-empty line is the title (unless it is a clause);
 *  - a line «N. Title. rest» is a clause (number and title in bold);
 *  - other lines are paragraphs; consecutive lines continue the block above
 *    and empty lines close it;
 *  - «**text**» on one line is bold; an unclosed «**» or an empty pair stays
 *    as literal text.
 *
 * Every piece of text goes in with textContent: this file never builds markup
 * from strings. Used by «Quero colaborar» (colab-adhesion.js) and by the
 * «Ver como quedará» preview in Colaboradores → Axustes.
 *
 * @since  1.117.0
 * @package ANPA_Socios
 */

(function (root, factory) {
	'use strict';
	var api = factory();
	if (typeof module === 'object' && module.exports) {
		module.exports = api; // Node (the parity check of the parser).
	} else {
		root.anpaColabAcordo = api;
		api.conectarVistas(root.document);
	}
}(typeof self !== 'undefined' ? self : this, function () {
	'use strict';

	var TITULO_CLAUSULA_MAX = 80;
	var RE_CLAUSULA = /^(\d{1,3})\.[ \t]+([^.]+)\.(?:[ \t]+([\s\S]*))?$/u;
	var RE_LETRA = /\p{L}/u;

	function recortar(s) {
		return String(s).replace(/^[ \t]+|[ \t]+$/g, '');
	}

	function xuntar(anacos) {
		var out = [];
		anacos.forEach(function (a) {
			if (a.texto === '') { return; }
			var k = out.length - 1;
			if (k >= 0 && out[k].forte === a.forte) {
				out[k].texto += a.texto;
			} else {
				out.push({ texto: a.texto, forte: a.forte });
			}
		});
		return out;
	}

	/** One line cut into plain and bold pieces. */
	function anacos(s, sen_xuntar) {
		var out = [];
		var buf = '';
		var i = 0;
		while (i < s.length) {
			var a = s.indexOf('**', i);
			if (a < 0) { break; }
			var b = s.indexOf('**', a + 2);
			if (b < 0) { break; }
			var dentro = s.slice(a + 2, b);
			if (recortar(dentro) === '') {
				// An empty pair («****», «** **») stays as plain text.
				buf += s.slice(i, b + 2);
				i = b + 2;
				continue;
			}
			buf += s.slice(i, a);
			if (buf !== '') {
				out.push({ texto: buf, forte: false });
				buf = '';
			}
			out.push({ texto: dentro, forte: true });
			i = b + 2;
		}
		buf += s.slice(i);
		if (buf !== '') {
			out.push({ texto: buf, forte: false });
		}
		return sen_xuntar ? out : xuntar(out);
	}

	function soTexto(lista) {
		return lista.map(function (a) { return a.texto; }).join('');
	}

	function clausula(linha) {
		var m = RE_CLAUSULA.exec(linha);
		if (!m) { return null; }
		var titulo = soTexto(anacos(recortar(m[2])));
		if (titulo === '' || !RE_LETRA.test(titulo) || Array.from(titulo).length > TITULO_CLAUSULA_MAX) {
			return null;
		}
		return { tipo: 'clausula', numero: m[1], titulo: titulo, anacos: anacos(m[3] || '') };
	}

	/**
	 * The blocks of an agreement text.
	 *
	 * @param  {string} texto
	 * @return {Array<{tipo:string,numero?:string,titulo?:string,anacos:Array<{texto:string,forte:boolean}>}>}
	 */
	function bloques(texto) {
		var linhas = String(texto || '').split(/\r\n|\r|\n/);
		var out = [];
		var aberto = false;
		var primeira = true;
		linhas.forEach(function (bruta) {
			var linha = recortar(bruta);
			if (linha === '') {
				aberto = false;
				return;
			}
			var c = clausula(linha);
			if (primeira && c === null) {
				out.push({ tipo: 'titulo', anacos: anacos(linha) });
				primeira = false;
				aberto = false;
				return;
			}
			primeira = false;
			if (c !== null) {
				out.push(c);
				aberto = true;
				return;
			}
			if (aberto && out.length) {
				var u = out[out.length - 1];
				u.anacos = xuntar(u.anacos.concat([{ texto: '\n', forte: false }], anacos(linha)));
				return;
			}
			out.push({ tipo: 'paragrafo', anacos: anacos(linha) });
			aberto = true;
		});
		return out;
	}

	/** The text without the «**» of closed pairs (for plain-text places). */
	function senMarcas(texto) {
		return String(texto || '').split(/\r\n|\r|\n/).map(function (l) {
			return soTexto(anacos(l, true));
		}).join('\n');
	}

	/** Appends text to a node, a <br> for each line break. */
	function engadirTexto(doc, nodo, texto) {
		texto.split('\n').forEach(function (parte, n) {
			if (n > 0) { nodo.appendChild(doc.createElement('br')); }
			if (parte !== '') { nodo.appendChild(doc.createTextNode(parte)); }
		});
	}

	function engadirAnacos(doc, nodo, lista, todoForte) {
		lista.forEach(function (a) {
			var destino = nodo;
			if (a.forte && !todoForte) {
				destino = doc.createElement('strong');
				nodo.appendChild(destino);
			}
			engadirTexto(doc, destino, a.texto);
		});
	}

	/**
	 * The agreement as DOM nodes inside a new <div class="anpa-acordo">.
	 *
	 * @param  {string}   texto
	 * @param  {Document} doc
	 * @return {HTMLElement}
	 */
	function pintar(texto, doc) {
		doc = doc || document;
		var caixa = doc.createElement('div');
		caixa.className = 'anpa-acordo';
		bloques(texto).forEach(function (b) {
			var nodo;
			if (b.tipo === 'titulo') {
				nodo = doc.createElement('h4');
				nodo.className = 'anpa-acordo-titulo';
				engadirAnacos(doc, nodo, b.anacos, true);
			} else if (b.tipo === 'clausula') {
				nodo = doc.createElement('p');
				nodo.className = 'anpa-acordo-clausula';
				var t = doc.createElement('strong');
				t.className = 'anpa-acordo-clausula-titulo';
				t.textContent = b.numero + '. ' + b.titulo + '.';
				nodo.appendChild(t);
				if (b.anacos.length) {
					nodo.appendChild(doc.createTextNode(' '));
					engadirAnacos(doc, nodo, b.anacos, false);
				}
			} else {
				nodo = doc.createElement('p');
				nodo.className = 'anpa-acordo-parrafo';
				engadirAnacos(doc, nodo, b.anacos, false);
			}
			caixa.appendChild(nodo);
		});
		return caixa;
	}

	/**
	 * «Ver como quedará» (admin): a <details data-anpa-acordo-vista="<textarea id>">
	 * with a [data-anpa-acordo-saida] inside shows the textarea as it will look.
	 */
	function conectarVistas(doc) {
		if (!doc || !doc.querySelectorAll) { return; }
		var iniciar = function () {
			Array.prototype.forEach.call(doc.querySelectorAll('details[data-anpa-acordo-vista]'), function (det) {
				var area = doc.getElementById(det.getAttribute('data-anpa-acordo-vista'));
				var saida = det.querySelector('[data-anpa-acordo-saida]');
				if (!area || !saida) { return; }
				var refrescar = function () {
					if (!det.open) { return; }
					while (saida.firstChild) { saida.removeChild(saida.firstChild); }
					saida.appendChild(pintar(area.value, doc));
				};
				det.addEventListener('toggle', refrescar);
				area.addEventListener('input', refrescar);
				refrescar();
			});
		};
		if (doc.readyState === 'loading') {
			doc.addEventListener('DOMContentLoaded', iniciar);
		} else {
			iniciar();
		}
	}

	return { bloques: bloques, senMarcas: senMarcas, pintar: pintar, conectarVistas: conectarVistas };
}));
