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
 * 1.118.0: the {{variables}} of the agreement (resolver(), twin of
 * ANPA_Socios_Colab::acordo_substituir(); tests/fixtures/acordo-variables.json).
 * The preview shows them with today's data (data-anpa-acordo-valores, built
 * on the server); the buttons [data-anpa-acordo-var] write one at the cursor
 * and [data-anpa-acordo-orixinal] puts the factory text back in the textarea.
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
	var VARIABLES = ['anpa_nome', 'anpa_correo', 'anpa_nif', 'anpa_enderezo', 'anpa_rexistro', 'anpa_datos'];
	var RE_VARIABLE = /\{\{([^{}\n]*)\}\}/g;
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

	/**
	 * The text with the values in place of its variables. A variable is
	 * «{{name}}» (spaces around the name allowed, any case); one without a
	 * value, or unknown, stays as it is.
	 *
	 * @param  {string} texto
	 * @param  {Object<string,string>} valores Variable name => value.
	 * @return {string}
	 */
	function resolver(texto, valores) {
		valores = valores || {};
		return String(texto || '').replace(RE_VARIABLE, function (todo, dentro) {
			var nome = String(dentro).replace(/^[ \t]+|[ \t]+$/g, '').toLowerCase();
			var v = Object.prototype.hasOwnProperty.call(valores, nome) ? valores[nome] : '';
			return VARIABLES.indexOf(nome) >= 0 && typeof v === 'string' && v !== '' ? v : todo;
		});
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
	function lerValores(det) {
		var raw = det.getAttribute('data-anpa-acordo-valores');
		if (!raw) { return {}; }
		try {
			var v = JSON.parse(raw);
			return v && typeof v === 'object' ? v : {};
		} catch (e) {
			return {};
		}
	}

	function avisarCambio(doc, area) {
		var ev;
		try {
			ev = new Event('input', { bubbles: true });
		} catch (e) {
			ev = doc.createEvent('Event');
			ev.initEvent('input', true, true);
		}
		area.dispatchEvent(ev);
	}

	/** Writes a text at the cursor of a textarea (replacing the selection). */
	function inserir(doc, area, texto) {
		var ini = typeof area.selectionStart === 'number' ? area.selectionStart : area.value.length;
		var fin = typeof area.selectionEnd === 'number' ? area.selectionEnd : ini;
		area.focus();
		if (typeof area.setRangeText === 'function') {
			area.setRangeText(texto, ini, fin, 'end');
		} else {
			area.value = area.value.substring(0, ini) + texto + area.value.substring(fin);
			area.setSelectionRange(ini + texto.length, ini + texto.length);
		}
		avisarCambio(doc, area);
	}

	/**
	 * 1.137.0: asks in the dialog of the document's window: the admin one (anpaConfirmar, admin-dialogo.js),
	 * else the public one (AnpaConfirmar, anpa-confirmar.js, which falls back to the native question).
	 */
	function preguntar(win, o) {
		if (typeof win.anpaConfirmar === 'function') { return win.anpaConfirmar(o); }
		if (win.AnpaConfirmar && typeof win.AnpaConfirmar.abrir === 'function') { return win.AnpaConfirmar.abrir(o); }
		return Promise.resolve(false); // Nothing to ask with: leave the text as it is.
	}

	/** 1.118.0: the variable buttons and «Restablecer o texto orixinal». */
	function conectarEditor(doc) {
		Array.prototype.forEach.call(doc.querySelectorAll('[data-anpa-acordo-var]'), function (b) {
			b.addEventListener('click', function () {
				var area = doc.getElementById(b.getAttribute('data-anpa-acordo-campo'));
				if (area) {
					inserir(doc, area, '{' + '{' + b.getAttribute('data-anpa-acordo-var') + '}' + '}');
				}
			});
		});
		Array.prototype.forEach.call(doc.querySelectorAll('[data-anpa-acordo-orixinal]'), function (b) {
			b.addEventListener('click', function (ev) {
				var area = doc.getElementById(b.getAttribute('data-anpa-acordo-orixinal'));
				var texto = b.getAttribute('data-anpa-acordo-texto');
				if (!area || texto === null) { return; } // The form posts it instead.
				ev.preventDefault();
				if (area.value === texto) { return; }
				var pregunta = b.getAttribute('data-anpa-acordo-confirmar') || '';
				var poñer = function () {
					area.value = texto;
					area.focus();
					avisarCambio(doc, area);
				};
				if (area.value === area.defaultValue || pregunta === '') { poñer(); return; }
				preguntar(doc.defaultView || window, {
					titulo: 'Restaurar o texto orixinal?',
					texto: pregunta,
					aceptar: 'Restaurar texto',
					perigo: true
				}).then(function (ok) { if (ok) { poñer(); } });
			});
		});
	}

	function conectarVistas(doc) {
		if (!doc || !doc.querySelectorAll) { return; }
		var iniciar = function () {
			Array.prototype.forEach.call(doc.querySelectorAll('details[data-anpa-acordo-vista]'), function (det) {
				var area = doc.getElementById(det.getAttribute('data-anpa-acordo-vista'));
				var saida = det.querySelector('[data-anpa-acordo-saida]');
				if (!area || !saida) { return; }
				var valores = lerValores(det);
				var refrescar = function () {
					if (!det.open) { return; }
					while (saida.firstChild) { saida.removeChild(saida.firstChild); }
					saida.appendChild(pintar(resolver(area.value, valores), doc));
				};
				det.addEventListener('toggle', refrescar);
				area.addEventListener('input', refrescar);
				refrescar();
			});
			conectarEditor(doc);
		};
		if (doc.readyState === 'loading') {
			doc.addEventListener('DOMContentLoaded', iniciar);
		} else {
			iniciar();
		}
	}

	return { bloques: bloques, senMarcas: senMarcas, resolver: resolver, pintar: pintar, conectarVistas: conectarVistas };
}));
