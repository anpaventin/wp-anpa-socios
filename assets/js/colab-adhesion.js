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
 * Every text from the server or typed by people is put on the page with
 * textContent: this file never builds markup from strings.
 *
 * @since  1.109.0
 * @package ANPA_Socios
 */

(function () {
	'use strict';
	const { __, sprintf } = wp.i18n;

	var LIMITES = { nome: 120, responsable: 60, cargo: 60, email: 190, telefono: 30, enderezo: 200, url_web: 512, descricion: 400, vantaxe: 400 };
	var MINIMOS = { nome: 2, responsable: 2, vantaxe: 5 };
	var ORDE = ['nome', 'categoria', 'responsable', 'cargo', 'email', 'telefono', 'enderezo', 'url_web', 'descricion', 'vantaxe', 'colabora_ata', 'acepta'];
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
		if (body !== undefined) { headers['Content-Type'] = 'application/json'; }
		setBusy(true);
		try {
			var res;
			try {
				res = await fetch(url, {
					method: method,
					headers: headers,
					body: body === undefined ? undefined : JSON.stringify(body),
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
		if (opts.optional) {
			etiqueta.appendChild(el('span', { class: 'anpa-colab-opcional', text: ' ' + __( '(opcional)', 'anpa-socios' ) }));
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

	/** Light checks before sending (the server checks everything again). */
	function validar(v) {
		var e = {};
		if (lonxitude(v.nome) < MINIMOS.nome) { e.nome = __( 'Escribe o nome do comercio.', 'anpa-socios' ); }
		if (lonxitude(v.responsable) < MINIMOS.responsable) { e.responsable = __( 'Escribe o nome da persoa de contacto.', 'anpa-socios' ); }
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v.email)) { e.email = __( 'O correo non é válido.', 'anpa-socios' ); }
		if (v.url_web && !/^https?:\/\/\S+$/i.test(v.url_web)) { e.url_web = __( 'A web debe comezar por http:// ou https://.', 'anpa-socios' ); }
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

		campos.nome = campo({ name: 'nome', label: __( 'Nome do establecemento', 'anpa-socios' ), value: d.nome, attrs: { autocomplete: 'organization' } });
		campos.categoria = campo({ name: 'categoria', label: __( 'Categoría', 'anpa-socios' ), optional: true, opcions: opcionsCat, value: d.categoria });
		campos.responsable = campo({ name: 'responsable', label: __( 'Persoa de contacto', 'anpa-socios' ), value: d.responsable, attrs: { autocomplete: 'name' } });
		campos.cargo = campo({ name: 'cargo', label: __( 'Cargo', 'anpa-socios' ), optional: true, hint: __( 'Por exemplo: titular, xerente, encargada.', 'anpa-socios' ), value: d.cargo, attrs: { autocomplete: 'organization-title' } });
		campos.email = campo({ name: 'email', type: 'email', label: __( 'Correo electrónico', 'anpa-socios' ), hint: __( 'Con este correo entrarás no panel do establecemento.', 'anpa-socios' ), value: d.email, attrs: { autocomplete: 'email', inputmode: 'email', spellcheck: 'false' } });
		campos.telefono = campo({ name: 'telefono', type: 'tel', label: __( 'Teléfono', 'anpa-socios' ), optional: true, value: d.telefono, attrs: { autocomplete: 'tel', inputmode: 'tel' } });
		campos.enderezo = campo({ name: 'enderezo', label: __( 'Enderezo', 'anpa-socios' ), optional: true, value: d.enderezo, attrs: { autocomplete: 'street-address' } });
		campos.url_web = campo({ name: 'url_web', type: 'url', label: __( 'Web', 'anpa-socios' ), optional: true, value: d.url_web, attrs: { autocomplete: 'url', inputmode: 'url', placeholder: 'https://', spellcheck: 'false' } });
		campos.descricion = campo({ name: 'descricion', multiline: true, label: __( 'Descrición breve do establecemento', 'anpa-socios' ), optional: true, value: d.descricion });
		campos.vantaxe = campo({ name: 'vantaxe', multiline: true, label: __( 'Que vantaxe ofrecerías', 'anpa-socios' ), hint: __( 'Por exemplo: «10 % de desconto en toda a tenda» ou «un agasallo por compras de máis de 20 €». Despois concretarala no teu panel.', 'anpa-socios' ), value: d.vantaxe });

		// 1.109.0: no end date by default; the shop can change it later from its panel.
		campos.colabora_ata = campo({ name: 'colabora_ata', type: 'date', label: __( 'Colaborar ata', 'anpa-socios' ), optional: true, hint: __( 'Deixao baleiro se non queres pór data de fin. Poderás cambialo despois.', 'anpa-socios' ), value: d.colabora_ata, attrs: { min: hoxe() } });

		ORDE.forEach(function (k) {
			if (campos[k]) { form.appendChild(campos[k].wrap); }
		});

		// The agreement: its text in a scrollable box, its version and the acceptance.
		var acordoId = novoId('acordo');
		var acordo = el('div', { class: 'anpa-colab-campo anpa-colab-acordo' });
		acordo.dataset.campo = 'acepta';
		acordo.appendChild(el('h3', { id: acordoId + '-titulo', text: __( 'Acordo de colaboración', 'anpa-socios' ) }));
		/* translators: %d: agreement version */
		acordo.appendChild(el('p', { class: 'anpa-colab-axuda', text: sprintf( __( 'Versión %d', 'anpa-socios' ), estado.acordo.version ) }));
		// 1.117.0: drawn with its title, clauses and «**bold**» by colab-acordo.js
		// (nodes and textContent only); as plain text if that file is missing.
		var acordoCaixa = el('div', {
			class: 'anpa-colab-acordo-texto',
			attrs: { tabindex: '0', role: 'region', 'aria-labelledby': acordoId + '-titulo' },
		});
		if (window.anpaColabAcordo && typeof window.anpaColabAcordo.pintar === 'function') {
			acordoCaixa.appendChild(window.anpaColabAcordo.pintar(estado.acordo.texto, document));
		} else {
			acordoCaixa.classList.add('anpa-colab-acordo-texto--plano');
			acordoCaixa.textContent = estado.acordo.texto;
		}
		acordo.appendChild(acordoCaixa);
		var checkId = novoId('acepta');
		var check = el('input', { type: 'checkbox', id: checkId, name: 'acepta', attrs: { 'aria-required': 'true', 'aria-describedby': checkId + '-erro' } });
		check.checked = !!d.acepta;
		acordo.appendChild(el('label', { class: 'anpa-colab-check', attrs: { for: checkId } }, [check, el('span', { text: __( 'Lin e acepto o acordo de colaboración', 'anpa-socios' ) })]));
		var checkErro = el('p', { class: 'anpa-colab-erro-campo', id: checkId + '-erro', hidden: true });
		acordo.appendChild(checkErro);
		campos.acepta = { wrap: acordo, input: check, erro: checkErro };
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

	async function enviarSolicitude(campos, hp) {
		var v = ler(campos);
		estado.datos = v;
		var erros = validar(v);
		if (mostrarErros(campos, erros)) {
			showMessage(__( 'Revisa os campos marcados.', 'anpa-socios' ), 'error');
			return;
		}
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
		var res = await api('POST', urls.adhesion, corpo);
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
