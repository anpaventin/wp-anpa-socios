/**
 * Collaborators network (1.109.0): «Quero colaborar», the form a business
 * applies to join with.
 *
 * Step 1: the business data, what it would offer, the collaboration
 * agreement and its acceptance. Step 2: the 6-digit code sent to the
 * address. Step 3: the confirmation (the junta reviews it and answers by
 * email). Nothing is uploaded here: the shop adds its logo later from its
 * panel.
 *
 * 1.119.0: the agreement opens in a dialog from the acceptance line (like a
 * privacy policy), its version is not shown, and the phone (a Spanish
 * number), the category and the address are required.
 *
 * Every text from the server or typed by people is put on the page with
 * textContent: this file never builds markup from strings.
 *
 * @since  1.109.0
 * @package ANPA_Socios
 */

(function () {
	'use strict';
	const { __, sprintf } = wp.i18n;

	var LOGO_MAX_BYTES = 3 * 1024 * 1024;
	var LOGO_TIPOS = ['image/jpeg', 'image/png', 'image/webp'];
	var LIMITES = { nome: 120, responsable: 60, cargo: 60, email: 190, telefono: 30, enderezo: 200, lugar: 80, parroquia: 80, concello: 80, provincia: 60, url_web: 512, instagram: 190, descricion: 400, vantaxe: 400, logo_url: 500 };
	var MINIMOS = { nome: 2, responsable: 2, vantaxe: 5 };
	var ORDE = ['nome', 'categoria', 'responsable', 'cargo', 'email', 'telefono', 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia', 'url_web', 'instagram', 'descricion', 'vantaxe', 'colabora_ata', 'acepta'];
	var SELO_RENOVAR_MS = 100 * 60 * 1000; // The server takes a stamp up to 2 hours old.

	var root = document.getElementById('anpa-colab-adhesion');
	if (!root) {
		return;
	}

	var urls = {
		adhesion: root.dataset.adhesionUrl || '',
		verificar: root.dataset.verificarUrl || '',
	};
	var contacto = root.dataset.contacto || '';
	var estado = {
		acordo: null,     // { version, texto }
		categorias: {},
		lugares: { provincia: '', concello: '', concellos: {} }, // 1.123.0: the ANPA's province and concello, and the parishes / lugares by concello.
		selo: '',
		seloEn: 0,        // When the stamp was fetched (local clock).
		datos: {},        // What was typed (kept when going back to the form).
		token: '',
		email: '',
	};
	var busyDepth = 0;

	/* ── DOM helpers (no markup strings, ever) ─────────────────────── */

	function el(tag, props, children) {
		var node = document.createElement(tag);
		props = props || {};
		Object.keys(props).forEach(function (k) {
			var v = props[k];
			if (v === undefined || v === null) { return; }
			if (k === 'text') {
				node.textContent = String(v);
			} else if (k === 'class') {
				node.className = v;
			} else if (k === 'attrs') {
				Object.keys(v).forEach(function (a) {
					if (v[a] !== undefined && v[a] !== null && v[a] !== false) {
						node.setAttribute(a, String(v[a]));
					}
				});
			} else if (k === 'on') {
				Object.keys(v).forEach(function (ev) { node.addEventListener(ev, v[ev]); });
			} else {
				node[k] = v;
			}
		});
		(children || []).forEach(function (c) {
			if (c === null || c === undefined || c === false) { return; }
			node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
		});
		return node;
	}

	function boton(texto, variante, onClick, extra) {
		var b = el('button', Object.assign({
			type: 'button',
			class: 'anpa-colab-boton' + (variante ? ' anpa-colab-boton--' + variante : ''),
			text: texto,
		}, extra || {}));
		if (onClick) { b.addEventListener('click', onClick); }
		return b;
	}

	function lonxitude(s) {
		return Array.from(s || '').length;
	}

	function linha(s) {
		return String(s || '').replace(/\s+/g, ' ').trim();
	}

	function parrafo(s) {
		return String(s || '').replace(/\r\n?/g, '\n').replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim();
	}

	/** Today on this device as YYYY-MM-DD (the `min` of the end date; the server checks again). */
	function hoxe() {
		var d = new Date();
		return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
	}

	function dataValida(s) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s);
		if (!m) { return false; }
		var y = +m[1], mo = +m[2], d = +m[3];
		var dt = new Date(Date.UTC(y, mo - 1, d));
		return dt.getUTCFullYear() === y && dt.getUTCMonth() === mo - 1 && dt.getUTCDate() === d;
	}

	var uid = 0;
	function novoId(base) {
		uid += 1;
		return 'anpa-colab-adh-' + base + '-' + uid;
	}

	function cabeceira(nivel, texto) {
		return el(nivel, { class: 'anpa-colab-cabeceira', text: texto, attrs: { tabindex: '-1' } });
	}

	function enfocar(node) {
		if (!node) { return; }
		try { node.focus(); } catch (_) {}
	}

	/* ── Layout: message region + view ───────────────────────────── */

	while (root.firstChild) { root.removeChild(root.firstChild); }
	var mensaxe = el('div', {
		class: 'anpa-colab-mensaxe',
		hidden: true,
		attrs: { 'aria-live': 'polite', 'aria-atomic': 'true' },
	});
	var vista = el('div', { class: 'anpa-colab-vista' });
	root.appendChild(mensaxe);
	root.appendChild(vista);

	var mensaxeSeq = 0;
	function showMessage(text, type) {
		mensaxeSeq += 1;
		var seq = mensaxeSeq;
		mensaxe.textContent = '';
		mensaxe.dataset.type = type || 'info';
		mensaxe.hidden = !text;
		if (text) {
			// Set after clearing so a repeated message is announced again.
			window.setTimeout(function () {
				if (seq === mensaxeSeq) { mensaxe.textContent = text; }
			}, 30);
		}
	}

	function limparVista() {
		while (vista.firstChild) { vista.removeChild(vista.firstChild); }
	}

	function setBusy(on) {
		busyDepth = Math.max(0, busyDepth + (on ? 1 : -1));
		var ocupado = busyDepth > 0;
		root.classList.toggle('anpa-colab-app--ocupado', ocupado);
		root.setAttribute('aria-busy', ocupado ? 'true' : 'false');
		root.querySelectorAll('button').forEach(function (b) {
			if (ocupado && !b.disabled) {
				b.disabled = true;
				b.dataset.colabBusy = '1';
			} else if (!ocupado && b.dataset.colabBusy) {
				b.disabled = false;
				delete b.dataset.colabBusy;
			}
		});
	}

	/* ── Requests ──────────────────────────────────────────────────── */

	/** JSON request. Returns {ok, status, data}, or null after a network error (already reported). */
	async function api(method, url, body) {
		var headers = { Accept: 'application/json' };
		// 1.122.0: a FormData body (the logo file) sets its own multipart Content-Type.
		var multipart = typeof FormData !== 'undefined' && body instanceof FormData;
		if (body !== undefined && !multipart) { headers['Content-Type'] = 'application/json'; }
		setBusy(true);
		try {
			var res;
			try {
				res = await fetch(url, {
					method: method,
					headers: headers,
					body: body === undefined ? undefined : (multipart ? body : JSON.stringify(body)),
					credentials: 'same-origin',
					cache: 'no-store',
				});
			} catch (_) {
				showMessage(__( 'Erro de rede. Téntao de novo.', 'anpa-socios' ), 'error');
				return null;
			}
			var data = null;
			try { data = await res.json(); } catch (_) { data = null; }
			return { ok: res.ok, status: res.status, data: data };
		} finally {
			setBusy(false);
		}
	}

	function errorMessage(res) {
		return (res && res.data && typeof res.data.message === 'string' && res.data.message)
			|| __( 'Non foi posible completar a operación.', 'anpa-socios' );
	}

	/** Reads the form data from the server (open?, agreement, categories, stamp). */
	async function cargar() {
		var res = await api('GET', urls.adhesion);
		if (!res) { return false; }
		if (!res.ok || !res.data) {
			showMessage(errorMessage(res), 'error');
			return false;
		}
		var d = res.data;
		estado.categorias = d.categorias && typeof d.categorias === 'object' ? d.categorias : {};
		var en = d.enderezo && typeof d.enderezo === 'object' ? d.enderezo : {};
		estado.lugares = {
			provincia: typeof en.provincia === 'string' ? en.provincia : '',
			concello: typeof en.concello === 'string' ? en.concello : '',
			concellos: en.concellos && typeof en.concellos === 'object' ? en.concellos : {},
		};
		estado.selo = typeof d.selo === 'string' ? d.selo : '';
		estado.seloEn = Date.now();
		estado.acordo = d.aberta && d.acordo && typeof d.acordo.texto === 'string' ? { version: parseInt(d.acordo.version, 10) || 0, texto: d.acordo.texto } : null;
		return true;
	}

	/* ── Fields ────────────────────────────────────────────────────── */

	/** A labelled field. Returns { wrap, input, erro }. */
	function campo(opts) {
		var id = novoId(opts.name);
		var describedby = [];
		var wrap = el('div', { class: 'anpa-colab-campo' });
		wrap.dataset.campo = opts.name;
		var etiqueta = el('label', { class: 'anpa-colab-etiqueta', attrs: { for: id }, text: opts.label });
		// 1.119.0: required fields carry an asterisk (explained above the form);
		// the others no longer say «(opcional)».
		if (opts.required) {
			etiqueta.appendChild(el('span', { class: 'anpa-colab-obrigatorio', text: ' *', attrs: { 'aria-hidden': 'true' } }));
		}
		wrap.appendChild(etiqueta);
		if (opts.hint) {
			var axuda = el('p', { class: 'anpa-colab-axuda', id: id + '-axuda', text: opts.hint });
			describedby.push(axuda.id);
			wrap.appendChild(axuda);
		}
		var input;
		if (opts.opcions) {
			input = el('select', { id: id, name: opts.name, class: 'anpa-colab-select' });
			opts.opcions.forEach(function (op) {
				var o = el('option', { value: String(op.valor), text: op.texto });
				o.selected = String(op.valor) === String(opts.value || '');
				input.appendChild(o);
			});
		} else {
			input = el(opts.multiline ? 'textarea' : 'input', { id: id, name: opts.name });
			if (!opts.multiline) { input.type = opts.type || 'text'; }
			if (opts.multiline) { input.rows = opts.rows || 3; }
			if (LIMITES[opts.name]) { input.maxLength = LIMITES[opts.name]; }
			input.value = opts.value || '';
		}
		Object.keys(opts.attrs || {}).forEach(function (a) { input.setAttribute(a, opts.attrs[a]); });
		if (!opts.optional) { input.setAttribute('aria-required', 'true'); }
		wrap.appendChild(input);
		var erro = el('p', { class: 'anpa-colab-erro-campo', id: id + '-erro', hidden: true });
		wrap.appendChild(erro);
		describedby.push(erro.id);
		input.setAttribute('aria-describedby', describedby.join(' '));
		return { wrap: wrap, input: input, erro: erro };
	}

	/** 1.123.0: the data of a concello ({ parroquias, lugares }) when it is a known one (any case or accents), else null. */
	function datosConcello(nome) {
		var n = String(nome || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
		var todos = estado.lugares.concellos;
		var achado = null;
		Object.keys(todos).forEach(function (k) {
			if (k.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim() === n && n) { achado = todos[k]; }
		});
		return achado;
	}

	/**
	 * 1.123.0: the place fields of the address: lugar (with the known lugares
	 * as suggestions), parroquia (a list of the parishes when the concello is a
	 * known one, free text otherwise), concello and provincia (prefilled with
	 * the ANPA's). The parish text input is the one that is read; the list
	 * only fills it. A known lugar fills an empty parish.
	 */
	function camposLugar(d) {
		var concelloIni = d.concello !== undefined ? d.concello : estado.lugares.concello;
		var provinciaIni = d.provincia !== undefined ? d.provincia : estado.lugares.provincia;
		var lugar = campo({ name: 'lugar', optional: true, label: __( 'Lugar', 'anpa-socios' ), hint: __( 'Núcleo ou lugar, por exemplo O Milladoiro ou Bertamiráns.', 'anpa-socios' ), value: d.lugar });
		var parroquia = campo({ name: 'parroquia', optional: true, label: __( 'Parroquia', 'anpa-socios' ), value: d.parroquia });
		var concello = campo({ name: 'concello', optional: true, label: __( 'Concello', 'anpa-socios' ), value: concelloIni, attrs: { autocomplete: 'address-level2' } });
		var provincia = campo({ name: 'provincia', optional: true, label: __( 'Provincia', 'anpa-socios' ), value: provinciaIni, attrs: { autocomplete: 'address-level1' } });

		var lista = el('datalist', { id: lugar.input.id + '-lista' });
		lugar.input.setAttribute('list', lista.id);
		lugar.wrap.appendChild(lista);
		var seleccion = el('select', { id: parroquia.input.id + '-lista', class: 'anpa-colab-select', attrs: { 'aria-label': __( 'Parroquia', 'anpa-socios' ) } });
		parroquia.wrap.insertBefore(seleccion, parroquia.input);

		function pintar() {
			var c = datosConcello(concello.input.value);
			var actual = linha(parroquia.input.value);
			while (lista.firstChild) { lista.removeChild(lista.firstChild); }
			while (seleccion.firstChild) { seleccion.removeChild(seleccion.firstChild); }
			if (c) {
				Object.keys(c.lugares || {}).forEach(function (nome) { lista.appendChild(el('option', { value: nome })); });
				seleccion.appendChild(el('option', { value: '', text: __( 'Escolle a parroquia', 'anpa-socios' ) }));
				var parroquias = (c.parroquias || []).slice();
				if (actual && parroquias.indexOf(actual) === -1) { parroquias.push(actual); }
				parroquias.forEach(function (p) {
					var o = el('option', { value: p, text: p });
					o.selected = p === actual;
					seleccion.appendChild(o);
				});
			}
			seleccion.hidden = !c;
			parroquia.input.hidden = !!c;
		}
		seleccion.addEventListener('change', function () { parroquia.input.value = seleccion.value; });
		concello.input.addEventListener('input', pintar);
		lugar.input.addEventListener('input', function () {
			var c = datosConcello(concello.input.value);
			if (!c || linha(parroquia.input.value)) { return; }
			var n = linha(lugar.input.value).toLowerCase();
			Object.keys(c.lugares || {}).forEach(function (nome) {
				if (nome.toLowerCase() === n) { parroquia.input.value = c.lugares[nome]; pintar(); }
			});
		});
		pintar();

		return { lugar: lugar, parroquia: parroquia, concello: concello, provincia: provincia };
	}

	function marcarErro(c, texto) {
		if (texto) {
			c.erro.textContent = texto;
			c.erro.hidden = false;
			c.input.setAttribute('aria-invalid', 'true');
			c.wrap.classList.add('anpa-colab-campo--erro');
		} else {
			c.erro.textContent = '';
			c.erro.hidden = true;
			c.input.removeAttribute('aria-invalid');
			c.wrap.classList.remove('anpa-colab-campo--erro');
		}
	}

	/**
	 * 1.119.0: a Spanish phone number (9 digits starting with 6, 7, 8 or 9;
	 * spaces, dots, dashes, brackets and the prefix +34 / 0034 allowed) as
	 * «981 123 456», or null. Twin of ANPA_Socios_Colab::limpar_telefono().
	 */
	function telefonoNormal(s) {
		var t = String(s || '').replace(/[\s.\-()]+/g, '');
		var m = /^(?:\+|00)34(\d{9})$/.exec(t);
		if (m) { t = m[1]; }
		if (!/^[6789]\d{8}$/.test(t)) { return null; }
		return t.slice(0, 3) + ' ' + t.slice(3, 6) + ' ' + t.slice(6);
	}

	/**
	 * 1.121.0: whether an Instagram looks like a profile: @usuario, usuario or
	 * an instagram.com link (twin of ANPA_Socios_Colab::instagram()).
	 */
	function instagramValido(v) {
		var s = String(v || '').trim();
		var m = /^(?:https?:\/\/)?(?:(?:www|m)\.)?instagram\.com(\/[^?#\s]*)?(?:[?#]\S*)?$/i.exec(s);
		if (m) {
			var partes = String(m[1] || '').split('/').filter(Boolean);
			if (partes.length !== 1) { return false; }
			s = partes[0];
		} else if (s.charAt(0) === '@') {
			s = s.slice(1);
		}
		return /^[A-Za-z0-9._]{1,30}$/.test(s) && s.charAt(0) !== '.' && s.slice(-1) !== '.' && s.indexOf('..') === -1;
	}

	/** Light checks before sending (the server checks everything again). */
	function validar(v) {
		var e = {};
		if (lonxitude(v.nome) < MINIMOS.nome) { e.nome = __( 'Escribe o nome do comercio.', 'anpa-socios' ); }
		// 1.119.0: category, phone and address are required.
		if (!v.categoria) { e.categoria = __( 'Escolle a categoría do establecemento.', 'anpa-socios' ); }
		if (lonxitude(v.responsable) < MINIMOS.responsable) { e.responsable = __( 'Escribe o nome da persoa de contacto.', 'anpa-socios' ); }
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email)) { e.email = __( 'O correo non é válido.', 'anpa-socios' ); }
		if (!v.telefono) {
			e.telefono = __( 'Escribe o teléfono do establecemento.', 'anpa-socios' );
		} else if (!telefonoNormal(v.telefono)) {
			e.telefono = __( 'Escribe un teléfono español de 9 cifras que comece por 6, 7, 8 ou 9 (por exemplo, 981 123 456 ou 600 123 456).', 'anpa-socios' );
		}
		if (!v.enderezo) { e.enderezo = __( 'Escribe o enderezo do establecemento.', 'anpa-socios' ); }
		if (v.url_web && !/^https?:\/\/\S+$/i.test(v.url_web)) { e.url_web = __( 'A web debe comezar por http:// ou https://.', 'anpa-socios' ); }
		// 1.121.0: optional Instagram (the server keeps it as https://www.instagram.com/<usuario>/).
		if (v.instagram && !instagramValido(v.instagram)) { e.instagram = __( 'O Instagram non é válido: escribe o teu usuario (por exemplo, @atuatenda) ou a ligazón https://www.instagram.com/atuatenda/.', 'anpa-socios' ); }
		// 1.109.0: the optional end date of the collaboration ('' = no end date).
		if (v.colabora_ata && !dataValida(v.colabora_ata)) {
			e.colabora_ata = __( 'Escribe unha data válida ou déixao baleiro.', 'anpa-socios' );
		} else if (v.colabora_ata && v.colabora_ata < hoxe()) {
			e.colabora_ata = __( 'A data de fin non pode ser anterior a hoxe.', 'anpa-socios' );
		}
		if (lonxitude(v.vantaxe) < MINIMOS.vantaxe) { e.vantaxe = __( 'Conta que vantaxe ofrecerías ás familias socias (polo menos 5 caracteres).', 'anpa-socios' ); }
		if (!v.acepta) { e.acepta = __( 'Para enviar a solicitude tes que ler e aceptar o acordo de colaboración.', 'anpa-socios' ); }
		return e;
	}

	/* ── 1.119.0: the agreement in a dialog ─────────────────────────── */

	var DIALOGO_NATIVO = typeof window.HTMLDialogElement === 'function'
		&& typeof document.createElement('dialog').showModal === 'function';

	/** The agreement text: title, clauses and «**bold**» by colab-acordo.js; plain text without it. */
	function textoAcordo() {
		if (window.anpaColabAcordo && typeof window.anpaColabAcordo.pintar === 'function') {
			return window.anpaColabAcordo.pintar(estado.acordo.texto, document);
		}
		return el('div', { class: 'anpa-colab-acordo-texto--plano', text: estado.acordo.texto });
	}

	/**
	 * The agreement in a modal <dialog>: a title, «Pechar» above and below,
	 * «Aceptar e pechar» (calls `aceptar`), Esc and a click outside close it,
	 * the text scrolls inside and the focus goes back to what opened it.
	 * Without <dialog>, the same box opens and closes in place under the
	 * acceptance line. Returns { nodo, nativo, abrir(disparador) }.
	 */
	function dialogoAcordo(aceptar) {
		var id = novoId('acordo-dialogo');
		var disparador = null;
		var premido = null;
		var dlg = el(DIALOGO_NATIVO ? 'dialog' : 'div', {
			id: id,
			class: 'anpa-colab-dialogo' + (DIALOGO_NATIVO ? '' : ' anpa-colab-dialogo--enlinha'),
			attrs: { 'aria-labelledby': id + '-titulo', role: DIALOGO_NATIVO ? null : 'region' },
		});
		if (!DIALOGO_NATIVO) { dlg.hidden = true; }
		var titulo = el('h2', { id: id + '-titulo', class: 'anpa-colab-dialogo-titulo', text: __( 'Acordo de colaboración', 'anpa-socios' ), attrs: { tabindex: '-1' } });
		var corpo = el('div', { class: 'anpa-colab-dialogo-corpo anpa-colab-acordo-texto' }, [textoAcordo()]);
		dlg.appendChild(el('div', { class: 'anpa-colab-dialogo-cab' }, [
			titulo,
			boton(__( 'Pechar', 'anpa-socios' ), 'secundario', function () { pechar(); }),
		]));
		dlg.appendChild(corpo);
		dlg.appendChild(el('div', { class: 'anpa-colab-dialogo-pe' }, [
			boton(__( 'Pechar', 'anpa-socios' ), 'secundario', function () { pechar(); }),
			boton(__( 'Aceptar e pechar', 'anpa-socios' ), '', function () {
				aceptar();
				pechar();
			}),
		]));

		function aberto() {
			return DIALOGO_NATIVO ? dlg.open : !dlg.hidden;
		}

		function abrir(orixe) {
			disparador = orixe || null;
			if (!aberto()) {
				if (DIALOGO_NATIVO) {
					dlg.showModal();
					document.documentElement.classList.add('anpa-colab-dialogo-aberto');
				} else {
					dlg.hidden = false;
					if (disparador) { disparador.setAttribute('aria-expanded', 'true'); }
				}
			}
			corpo.scrollTop = 0;
			enfocar(titulo);
		}

		function pechar() {
			if (!aberto()) { return; }
			if (DIALOGO_NATIVO) {
				dlg.close(); // The «close» event ends the job.
			} else {
				dlg.hidden = true;
				rematar();
			}
		}

		function rematar() {
			document.documentElement.classList.remove('anpa-colab-dialogo-aberto');
			if (disparador) {
				if (!DIALOGO_NATIVO) { disparador.setAttribute('aria-expanded', 'false'); }
				enfocar(disparador);
			}
		}

		if (DIALOGO_NATIVO) {
			// Esc closes it by itself («cancel» then «close»).
			dlg.addEventListener('close', rematar);
			// The content fills the dialog, so a click that both starts and ends
			// on the <dialog> itself is a click on the backdrop.
			dlg.addEventListener('pointerdown', function (ev) { premido = ev.target; });
			dlg.addEventListener('click', function (ev) {
				if (ev.target === dlg && premido === dlg) { pechar(); }
				premido = null;
			});
		} else {
			dlg.addEventListener('keydown', function (ev) {
				if (ev.key === 'Escape' || ev.key === 'Esc') {
					ev.preventDefault();
					pechar();
				}
			});
		}

		return { nodo: dlg, nativo: DIALOGO_NATIVO, abrir: abrir };
	}

	/* ── Step 1: the form ──────────────────────────────────────────── */

	function renderPechada() {
		limparVista();
		var p = el('p', { class: 'anpa-colab-aviso anpa-colab-aviso--info', text: __( 'A adhesión de novos establecementos aínda non está aberta.', 'anpa-socios' ) });
		if (contacto) {
			/* translators: %s: contact email */
			p.appendChild(document.createTextNode(' ' + sprintf( __( 'Se queres colaborar, escribe a %s.', 'anpa-socios' ), contacto )));
		}
		vista.appendChild(p);
	}

	function renderFormulario() {
		limparVista();
		if (!estado.acordo) {
			renderPechada();
			return;
		}
		var d = estado.datos;
		var tarxeta = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-adhesion' });
		var titulo = cabeceira('h2', __( 'Quero colaborar', 'anpa-socios' ));
		tarxeta.appendChild(titulo);
		tarxeta.appendChild(el('p', { class: 'anpa-colab-intro', text: __( 'Cubre os datos do teu establecemento e a vantaxe que ofrecerías ás familias socias. Enviarémosche un código para confirmar o correo e despois a xunta directiva revisará a solicitude.', 'anpa-socios' ) }));

		var form = el('form', { class: 'anpa-colab-form', attrs: { novalidate: 'novalidate' } });
		var campos = {};
		var opcionsCat = [{ valor: '', texto: __( 'Escolle unha categoría', 'anpa-socios' ) }];
		Object.keys(estado.categorias).forEach(function (slug) {
			opcionsCat.push({ valor: slug, texto: String(estado.categorias[slug]) });
		});

		// 1.119.0: the fields with * are required (said once, above them).
		form.appendChild(el('p', { class: 'anpa-colab-axuda anpa-colab-lenda', text: __( 'Os campos con * son obrigatorios.', 'anpa-socios' ) }));
		campos.nome = campo({ name: 'nome', required: true, label: __( 'Nome do establecemento', 'anpa-socios' ), value: d.nome, attrs: { autocomplete: 'organization' } });
		campos.categoria = campo({ name: 'categoria', required: true, label: __( 'Categoría', 'anpa-socios' ), opcions: opcionsCat, value: d.categoria });
		campos.responsable = campo({ name: 'responsable', required: true, label: __( 'Persoa de contacto', 'anpa-socios' ), value: d.responsable, attrs: { autocomplete: 'name' } });
		campos.cargo = campo({ name: 'cargo', label: __( 'Cargo', 'anpa-socios' ), optional: true, hint: __( 'Por exemplo: titular, xerente, encargada.', 'anpa-socios' ), value: d.cargo, attrs: { autocomplete: 'organization-title' } });
		campos.email = campo({ name: 'email', type: 'email', required: true, label: __( 'Correo electrónico', 'anpa-socios' ), hint: __( 'Con este correo entrarás no panel do establecemento.', 'anpa-socios' ), value: d.email, attrs: { autocomplete: 'email', inputmode: 'email', spellcheck: 'false' } });
		campos.telefono = campo({ name: 'telefono', type: 'tel', required: true, label: __( 'Teléfono', 'anpa-socios' ), hint: __( 'Para que a ANPA poida falar contigo. Despois, no teu panel, decides se o ven as familias.', 'anpa-socios' ), value: d.telefono, attrs: { autocomplete: 'tel', inputmode: 'tel' } });
		campos.enderezo = campo({ name: 'enderezo', required: true, label: __( 'Enderezo', 'anpa-socios' ), hint: __( 'Rúa e número. No teu panel decides se o ven as familias.', 'anpa-socios' ), value: d.enderezo, attrs: { autocomplete: 'street-address' } });
		// 1.123.0: the address goes on in its parts; only the street (Enderezo) is required.
		Object.assign(campos, camposLugar(d));
		campos.url_web = campo({ name: 'url_web', type: 'url', label: __( 'Web', 'anpa-socios' ), optional: true, value: d.url_web, attrs: { autocomplete: 'url', inputmode: 'url', placeholder: 'https://', spellcheck: 'false' } });
		campos.instagram = campo({ name: 'instagram', label: __( 'Instagram', 'anpa-socios' ), optional: true, hint: __( 'O teu usuario (@atuatenda) ou a ligazón ao teu perfil.', 'anpa-socios' ), value: d.instagram, attrs: { placeholder: '@', autocapitalize: 'off', spellcheck: 'false' } });
		campos.descricion = campo({ name: 'descricion', multiline: true, label: __( 'Descrición breve do establecemento', 'anpa-socios' ), optional: true, value: d.descricion });
		// 1.122.0: optional logo, a file or a link to the image (not part of ORDE: it is read apart).
		campos.logo_ficheiro = campo({ name: 'logo_ficheiro', type: 'file', label: __( 'Logo', 'anpa-socios' ), optional: true, hint: __( 'JPG, PNG ou WebP, ata 3 MB. Se non o tes á man, pega abaixo un enlace á imaxe.', 'anpa-socios' ), attrs: { accept: 'image/jpeg,image/png,image/webp' } });
		campos.logo_url = campo({ name: 'logo_url', type: 'url', label: __( 'Enlace ao logo', 'anpa-socios' ), optional: true, value: d.logo_url, attrs: { placeholder: 'https://', inputmode: 'url', spellcheck: 'false' } });
		campos.vantaxe = campo({ name: 'vantaxe', multiline: true, required: true, label: __( 'Que vantaxe ofrecerías', 'anpa-socios' ), hint: __( 'Por exemplo: «10 % de desconto en toda a tenda» ou «un agasallo por compras de máis de 20 €». Despois concretarala no teu panel.', 'anpa-socios' ), value: d.vantaxe });

		// 1.109.0: no end date by default; the shop can change it later from its panel.
		campos.colabora_ata = campo({ name: 'colabora_ata', type: 'date', label: __( 'Colaborar ata', 'anpa-socios' ), optional: true, hint: __( 'Deixao baleiro se non queres pór data de fin. Poderás cambialo despois.', 'anpa-socios' ), value: d.colabora_ata, attrs: { min: hoxe() } });

		ORDE.forEach(function (k) {
			if (campos[k]) { form.appendChild(campos[k].wrap); }
			if (k === 'descricion') {
				form.appendChild(campos.logo_ficheiro.wrap);
				form.appendChild(campos.logo_url.wrap);
			}
		});

		// 1.119.0: the acceptance in one line, as with a privacy policy: «acordo
		// de colaboración» opens the text in a dialog (its version is not shown;
		// it still travels with the application). The box can be ticked without
		// opening it.
		var acordo = el('div', { class: 'anpa-colab-campo anpa-colab-acordo' });
		acordo.dataset.campo = 'acepta';
		var checkId = novoId('acepta');
		var check = el('input', { type: 'checkbox', id: checkId, name: 'acepta', attrs: { 'aria-required': 'true', 'aria-describedby': checkId + '-erro', 'aria-labelledby': checkId + '-texto ' + checkId + '-ligazon' } });
		check.checked = !!d.acepta;
		var checkErro = el('p', { class: 'anpa-colab-erro-campo', id: checkId + '-erro', hidden: true });
		campos.acepta = { wrap: acordo, input: check, erro: checkErro };
		var dialogo = dialogoAcordo(function () {
			check.checked = true;
			marcarErro(campos.acepta, '');
		});
		var ligazon = el('button', {
			type: 'button',
			id: checkId + '-ligazon',
			class: 'anpa-colab-ligazon-acordo',
			text: __( 'acordo de colaboración', 'anpa-socios' ),
			attrs: dialogo.nativo ? { 'aria-haspopup': 'dialog' } : { 'aria-expanded': 'false', 'aria-controls': dialogo.nodo.id },
		});
		ligazon.addEventListener('click', function (ev) {
			ev.preventDefault();
			dialogo.abrir(ligazon);
		});
		/* translators: %s: the link «acordo de colaboración» */
		var frase = __( 'Lin e acepto o %s', 'anpa-socios' ).split('%s');
		acordo.appendChild(el('div', { class: 'anpa-colab-check' }, [
			check,
			el('span', { class: 'anpa-colab-check-texto' }, [
				el('label', { id: checkId + '-texto', attrs: { for: checkId }, text: frase[0].replace(/\s+$/, '') }),
				' ',
				ligazon,
				frase.length > 1 && frase[1] !== '' ? el('label', { attrs: { for: checkId }, text: frase.slice(1).join('') }) : null,
			]),
		]));
		acordo.appendChild(checkErro);
		acordo.appendChild(dialogo.nodo);
		form.appendChild(acordo);

		// Honeypot: out of sight; a person never fills it.
		var hpId = novoId('web-empresa');
		var hp = el('input', { type: 'text', id: hpId, name: 'web_empresa', attrs: { tabindex: '-1', autocomplete: 'off' } });
		form.appendChild(el('div', { class: 'anpa-colab-hp', attrs: { 'aria-hidden': 'true' } }, [
			el('label', { attrs: { for: hpId }, text: __( 'Non cubras este campo', 'anpa-socios' ) }),
			hp,
		]));

		var enviar = el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--grande', text: __( 'Enviar a solicitude', 'anpa-socios' ) });
		form.appendChild(el('div', { class: 'anpa-colab-accions' }, [enviar]));

		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			enviarSolicitude(campos, hp);
		});
		tarxeta.appendChild(form);
		vista.appendChild(tarxeta);
		return titulo;
	}

	function ler(campos) {
		var v = {};
		ORDE.forEach(function (k) {
			if (k === 'acepta') { return; }
			var raw = campos[k].input.value;
			v[k] = (k === 'descricion' || k === 'vantaxe') ? parrafo(raw) : linha(raw);
		});
		v.email = v.email.toLowerCase();
		v.acepta = !!campos.acepta.input.checked;
		return v;
	}

	function mostrarErros(campos, erros) {
		var primeiro = null;
		ORDE.forEach(function (k) {
			if (!campos[k]) { return; }
			var t = erros[k] && typeof erros[k] === 'string' ? erros[k] : '';
			marcarErro(campos[k], t);
			if (t && !primeiro) { primeiro = campos[k].input; }
		});
		if (primeiro) { enfocar(primeiro); }
		return !!primeiro;
	}

	/** 1.122.0: the problems of the logo fields ('' = fine). */
	function erroLogo(campos) {
		var e = { ficheiro: '', url: '' };
		var f = campos.logo_ficheiro.input.files && campos.logo_ficheiro.input.files[0];
		var u = linha(campos.logo_url.input.value);
		if (f) {
			if (f.size > LOGO_MAX_BYTES) {
				e.ficheiro = __( 'A imaxe non pode pasar de 3 MB.', 'anpa-socios' );
			} else if (LOGO_TIPOS.indexOf(f.type) === -1) {
				e.ficheiro = __( 'A imaxe ten que ser JPG, PNG ou WebP.', 'anpa-socios' );
			}
		} else if (u && !/^https?:\/\/\S+$/i.test(u)) {
			e.url = __( 'O enlace á imaxe ten que comezar por http:// ou https://.', 'anpa-socios' );
		}
		return e;
	}

	async function enviarSolicitude(campos, hp) {
		var v = ler(campos);
		estado.datos = v;
		var erros = validar(v);
		if (mostrarErros(campos, erros)) {
			showMessage(__( 'Revisa os campos marcados.', 'anpa-socios' ), 'error');
			return;
		}
		// 1.122.0: the logo (optional) is checked here too: a file of at most 3 MB, JPG / PNG / WebP, or a link that starts with http(s)://.
		var logoErro = erroLogo(campos);
		marcarErro(campos.logo_ficheiro, logoErro.ficheiro);
		marcarErro(campos.logo_url, logoErro.url);
		if (logoErro.ficheiro || logoErro.url) {
			enfocar(logoErro.ficheiro ? campos.logo_ficheiro.input : campos.logo_url.input);
			showMessage(__( 'Revisa os campos marcados.', 'anpa-socios' ), 'error');
			return;
		}
		v.telefono = telefonoNormal(v.telefono) || v.telefono; // 1.119.0: «981 123 456».
		if (!estado.selo || Date.now() - estado.seloEn > SELO_RENOVAR_MS) {
			if (!(await cargar())) { return; }
			if (!estado.acordo) { renderPechada(); return; }
		}
		var corpo = Object.assign({}, v, {
			acordo_version: estado.acordo.version,
			acepta: v.acepta,
			selo: estado.selo,
			web_empresa: hp.value,
		});
		// 1.122.0: a chosen file goes as multipart; otherwise the link (if any) goes in the JSON.
		var logoFicheiro = campos.logo_ficheiro.input.files && campos.logo_ficheiro.input.files[0];
		var logoUrl = linha(campos.logo_url.input.value);
		estado.datos.logo_url = logoUrl;
		var res;
		if (logoFicheiro) {
			var formData = new FormData();
			Object.keys(corpo).forEach(function (k) { formData.append(k, String(corpo[k])); });
			formData.append('logo', logoFicheiro, logoFicheiro.name);
			res = await api('POST', urls.adhesion, formData);
		} else {
			if (logoUrl) { corpo.logo_url = logoUrl; }
			res = await api('POST', urls.adhesion, corpo);
		}
		if (!res) { return; }
		if (res.ok && res.data && typeof res.data.token === 'string') {
			estado.token = res.data.token;
			estado.email = v.email;
			showMessage('', 'info');
			enfocar(renderCodigo());
			return;
		}
		var fields = res.data && res.data.data && res.data.data.fields;
		if (res.status === 400 && fields && typeof fields === 'object') {
			mostrarErros(campos, fields);
			showMessage(errorMessage(res), 'error');
			return;
		}
		// 1.122.0: a problem with the logo is not an expired stamp: the message goes next to the logo field and the form (and the other answers) stays.
		var codigo = res.data && typeof res.data.code === 'string' ? res.data.code : '';
		if (codigo.indexOf('anpa_colab_imaxe') === 0 || codigo === 'anpa_colab_limite') {
			var alvo = logoFicheiro ? campos.logo_ficheiro : campos.logo_url;
			marcarErro(alvo, errorMessage(res));
			enfocar(alvo.input);
			showMessage(errorMessage(res), 'error');
			return;
		}
		if (res.status === 409 || res.status === 422 || res.status === 403) {
			// The agreement changed, the stamp is no longer good or the form closed: read everything again.
			var msx = errorMessage(res);
			if (await cargar()) {
				enfocar(renderFormulario());
			}
			showMessage(msx, 'error');
			return;
		}
		showMessage(errorMessage(res), 'error');
	}

	/* ── Step 2: the code ──────────────────────────────────────────── */

	function renderCodigo() {
		limparVista();
		var tarxeta = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-adhesion' });
		var titulo = cabeceira('h2', __( 'Confirma o teu correo', 'anpa-socios' ));
		tarxeta.appendChild(titulo);
		/* translators: %s: email address */
		tarxeta.appendChild(el('p', { class: 'anpa-colab-intro', text: sprintf( __( 'Escribe o código de 6 díxitos que che enviamos a %s.', 'anpa-socios' ), estado.email ) }));
		tarxeta.appendChild(el('p', { class: 'anpa-colab-axuda', text: __( 'Se non o ves, mira no correo non desexado (spam). O código vale durante 30 minutos.', 'anpa-socios' ) }));

		var form = el('form', { class: 'anpa-colab-form', attrs: { novalidate: 'novalidate' } });
		var c = campo({
			name: 'codigo',
			label: __( 'Código', 'anpa-socios' ),
			attrs: { inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '6', pattern: '[0-9]{6}', spellcheck: 'false' },
		});
		c.input.classList.add('anpa-colab-input-codigo');
		form.appendChild(c.wrap);
		var confirmar = el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--grande', text: __( 'Confirmar', 'anpa-socios' ) });
		form.appendChild(el('div', { class: 'anpa-colab-accions' }, [
			confirmar,
			boton(__( 'Volver ao formulario', 'anpa-socios' ), 'secundario', function () {
				estado.token = '';
				showMessage('', 'info');
				cargar().then(function (ok) { if (ok) { enfocar(renderFormulario()); } });
			}),
		]));
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			verificar(c);
		});
		tarxeta.appendChild(form);
		vista.appendChild(tarxeta);
		return titulo;
	}

	async function verificar(c) {
		var codigo = String(c.input.value || '').replace(/\D/g, '');
		if (codigo.length !== 6) {
			marcarErro(c, __( 'O código ten 6 díxitos.', 'anpa-socios' ));
			enfocar(c.input);
			return;
		}
		marcarErro(c, '');
		var res = await api('POST', urls.verificar, { token: estado.token, codigo: codigo });
		if (!res) { return; }
		if (res.ok && res.data && res.data.ok === true) {
			showMessage('', 'info');
			enfocar(renderFeito());
			return;
		}
		if (res.status === 429) {
			showMessage(errorMessage(res), 'error');
			return;
		}
		marcarErro(c, __( 'Código incorrecto ou caducado', 'anpa-socios' ));
		showMessage(__( 'Código incorrecto ou caducado. Revísao e téntao de novo; se fallas varias veces ou pasan 30 minutos, volve ao formulario e envía de novo a solicitude.', 'anpa-socios' ), 'error');
		c.input.select();
		enfocar(c.input);
	}

	/* ── Step 3: done ──────────────────────────────────────────────── */

	function renderFeito() {
		limparVista();
		estado.datos = {};
		estado.token = '';
		var tarxeta = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-adhesion anpa-colab-adhesion-feito' });
		var titulo = cabeceira('h2', __( 'Solicitude enviada', 'anpa-socios' ));
		tarxeta.appendChild(titulo);
		tarxeta.appendChild(el('p', { text: __( 'Grazas! A túa solicitude xa está na xunta directiva. Revisarémola e responderémosche por correo.', 'anpa-socios' ) }));
		tarxeta.appendChild(el('p', { class: 'anpa-colab-axuda', text: __( 'Cando estea aprobada recibirás un correo co acceso ao panel do teu establecemento, onde crearás a túa vantaxe.', 'anpa-socios' ) }));
		if (contacto) {
			/* translators: %s: contact email */
			tarxeta.appendChild(el('p', { class: 'anpa-colab-axuda', text: sprintf( __( 'Para calquera dúbida, escribe a %s.', 'anpa-socios' ), contacto ) }));
		}
		vista.appendChild(tarxeta);
		return titulo;
	}

	/* ── Start ─────────────────────────────────────────────────────── */

	cargar().then(function (ok) {
		if (ok) { renderFormulario(); }
	});
})();
