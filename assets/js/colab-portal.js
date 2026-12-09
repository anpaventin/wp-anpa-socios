/**
 * Collaborators network (1.104.0, v2 in 1.105.0): the shop's own panel.
 *
 * Sign in with email + code, propose the shop's own data and logo, create or
 * edit offers in a one-screen form (type, value, title; the rest folded in
 * «Máis opcións», since 1.106.0), and show / print /
 * renew the shop's till QR (1.115.0: and download or print the generic
 * window badge, drawn by colab-distintivo.js). The shop session token travels only in the
 * X-Anpa-Colab-Token header and is kept in sessionStorage.
 *
 * Every text written by a shop is put on the page with textContent: this file
 * never builds markup from strings.
 *
 * @since  1.104.0
 * @package ANPA_Socios
 */

(function () {
	'use strict';
	const { __, sprintf } = wp.i18n;

	var TOKEN_KEY = 'anpa_colab_token';
	var TOKEN_HEADER = 'X-Anpa-Colab-Token';
	var ESTADOS = ['pendente', 'aprobada', 'rexeitada', 'retirada'];
	var LIMITES = { titulo: 80, desconto: 60, descricion: 300, condicions: 400 };
	var LIMITES_DATOS = { nome: 120, responsable: 60, telefono: 30, url_web: 512, instagram: 190, enderezo: 200, lugar: 80, parroquia: 80, concello: 80, provincia: 60, descricion: 400 };
	var CAMPOS_DATOS = ['nome', 'responsable', 'telefono', 'url_web', 'instagram', 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia', 'descricion'];
	// 1.121.0: the shop's switches to show its phone, address and email to the families (saved at once).
	var PUBLICAR = ['publicar_telefono', 'publicar_enderezo', 'publicar_email'];
	var USOS_MODOS = ['sen', 'dia', 'total']; // No limit (the default since 1.106.0), one a day, a number in total.
	var TIPOS = ['porcentaxe', 'euros', 'prezo', 'agasallo', 'outra'];
	var TIPOS_VALOR = ['porcentaxe', 'euros', 'prezo']; // Types with a number; the server words their label.
	var IMAXE_TIPOS = ['image/jpeg', 'image/png', 'image/webp'];
	var IMAXE_MAX = 3 * 1024 * 1024;

	var root = document.getElementById('anpa-colab-portal');
	if (!root) {
		return;
	}

	var urls = {
		codigo: root.dataset.codigoUrl || '',
		entrar: root.dataset.entrarUrl || '',
		enlace: root.dataset.enlaceUrl || '',
		me: root.dataset.meUrl || '',
		sair: root.dataset.sairUrl || '',
		logo: root.dataset.logoUrl || '',
		proposta: root.dataset.propostaUrl || '',
		qr: root.dataset.qrUrl || '',
		colaboracion: root.dataset.colaboracionUrl || '',
		baixa: root.dataset.baixaUrl || '',
		correoCurso: root.dataset.correoCursoUrl || '',
		publicar: root.dataset.publicarUrl || '',
		volver: root.dataset.volverUrl || '',
		ofertas: (root.dataset.ofertasUrl || '').replace(/\/+$/, ''),
	};

	/*
	 * 1.109.0: a link of the course-start email (#volver=<token> or
	 * #sen-correo=<token>). Taken before anything else and removed from the
	 * address bar at once; nothing changes until the person confirms (POST).
	 */
	function tomarLigazon() {
		var h = '';
		try { h = String(window.location.hash || ''); } catch (_) {}
		var m = /^#(volver|sen-correo)=(.*)$/.exec(h);
		if (!m) { return null; }
		try { window.history.replaceState(null, '', window.location.pathname + window.location.search); } catch (_) {}
		var token = '';
		try { token = decodeURIComponent(m[2]); } catch (_) { token = ''; }
		return { accion: m[1] === 'volver' ? 'volver' : 'sen_correo', token: /^[^\s#&<>"']{1,512}$/.test(token) ? token : '' };
	}
	var ligazonInicial = tomarLigazon();
	/*
	 * 1.129.0: the magic link of the login email (#anpa_enlace=<token>). Read and
	 * removed from the address bar at once; nothing is sent until the person presses
	 * «Entrar» (a GET never uses the link up).
	 */
	function tomarEnlace() {
		var h = '';
		try { h = String(window.location.hash || ''); } catch (_) {}
		var m = /^#anpa_enlace=([A-Za-z0-9_-]{1,128})$/.exec(h);
		if (!m) { return null; }
		try { window.history.replaceState(null, '', window.location.pathname + window.location.search); } catch (_) {}
		return { token: m[1] };
	}
	var enlaceInicial = tomarEnlace();
	/*
	 * 1.115.0: the generic window badge (colab-distintivo.js). The same for
	 * every shop; its texts come translated in data-distintivo. Shown only in
	 * the panel, that is, to an active shop that is signed in.
	 */
	var distintivo = null;
	try { distintivo = JSON.parse(root.dataset.distintivo || 'null'); } catch (_) { distintivo = null; }
	var contacto = root.dataset.contacto || '';
	var memToken = null; // Fallback when sessionStorage is not available.
	var panel = null;    // Last panel answer (every panel route returns it whole).
	var asistente = null; // Wizard state.
	var busyDepth = 0;
	var urlsLocais = []; // Object URLs of local image previews (revoked on change).

	/* ── Token ─────────────────────────────────────────────────────── */

	function saveToken(token) {
		memToken = token;
		try { sessionStorage.setItem(TOKEN_KEY, token); } catch (_) {}
	}

	function loadToken() {
		try {
			var t = sessionStorage.getItem(TOKEN_KEY);
			if (t) { return t; }
		} catch (_) {}
		return memToken;
	}

	function clearToken() {
		memToken = null;
		try { sessionStorage.removeItem(TOKEN_KEY); } catch (_) {}
	}

	/* ── DOM helpers (no markup strings, ever) ─────────────────────── */

	/**
	 * Creates an element. `props.text` becomes textContent, `props.class`
	 * the class list, `props.attrs` plain attributes; other keys are set as
	 * properties. Children may be nodes or strings (as text nodes).
	 */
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

	function urlSegura(u) {
		return typeof u === 'string' && /^https?:\/\//i.test(u) ? u : '';
	}

	/** An <img> for a server URL (only http/https), or null. */
	function imaxe(url, alt, clase) {
		var u = urlSegura(url);
		if (!u) { return null; }
		return el('img', { src: u, alt: alt || '', class: clase || '', attrs: { loading: 'lazy', decoding: 'async' } });
	}

	/** Object URL for a local file preview; all of them are revoked together. */
	function urlLocal(ficheiro) {
		try {
			var u = URL.createObjectURL(ficheiro);
			urlsLocais.push(u);
			return u;
		} catch (_) {
			return '';
		}
	}

	function soltarUrlsLocais() {
		urlsLocais.forEach(function (u) { try { URL.revokeObjectURL(u); } catch (_) {} });
		urlsLocais = [];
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

	function dataBaleira(d) {
		return !d || d === '0000-00-00';
	}

	function dataValida(s) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s);
		if (!m) { return false; }
		var y = +m[1], mo = +m[2], d = +m[3];
		var dt = new Date(Date.UTC(y, mo - 1, d));
		return dt.getUTCFullYear() === y && dt.getUTCMonth() === mo - 1 && dt.getUTCDate() === d;
	}

	function nomesMeses() {
		return [
			__( 'xaneiro', 'anpa-socios' ), __( 'febreiro', 'anpa-socios' ), __( 'marzo', 'anpa-socios' ),
			__( 'abril', 'anpa-socios' ), __( 'maio', 'anpa-socios' ), __( 'xuño', 'anpa-socios' ),
			__( 'xullo', 'anpa-socios' ), __( 'agosto', 'anpa-socios' ), __( 'setembro', 'anpa-socios' ),
			__( 'outubro', 'anpa-socios' ), __( 'novembro', 'anpa-socios' ), __( 'decembro', 'anpa-socios' ),
		];
	}

	function formatarData(s) {
		if (!dataValida(s)) { return s; }
		var p = s.split('-');
		/* translators: 1: day, 2: month name, 3: year */
		return sprintf( __( '%1$d de %2$s de %3$s', 'anpa-socios' ), parseInt(p[2], 10), nomesMeses()[parseInt(p[1], 10) - 1], p[0] );
	}

	function formatarTs(ts) {
		var n = parseInt(ts, 10);
		if (!(n > 0)) { return ''; }
		var d = new Date(n * 1000);
		var hh = String(d.getHours()).padStart(2, '0');
		var mm = String(d.getMinutes()).padStart(2, '0');
		/* translators: 1: day, 2: month name, 3: time */
		return sprintf( __( '%1$d de %2$s ás %3$s', 'anpa-socios' ), d.getDate(), nomesMeses()[d.getMonth()], hh + ':' + mm );
	}

	function tiposOferta() {
		return [
			{ valor: 'porcentaxe', texto: __( 'Porcentaxe de desconto', 'anpa-socios' ) },
			{ valor: 'euros', texto: __( 'Desconto en euros', 'anpa-socios' ) },
			{ valor: 'prezo', texto: __( 'Prezo especial', 'anpa-socios' ) },
			{ valor: 'agasallo', texto: __( 'Agasallo', 'anpa-socios' ) },
			{ valor: 'outra', texto: __( 'Outra vantaxe', 'anpa-socios' ) },
		];
	}

	function textoTipo(t) {
		var op = tiposOferta().filter(function (x) { return x.valor === t; })[0];
		return op ? op.texto : '';
	}

	function tipoConValor(t) {
		return TIPOS_VALOR.indexOf(t) >= 0;
	}

	/** «7,5» or «7.5» → 7.5; NaN when it is not a plain positive number. */
	function lerNumero(s) {
		var t = String(s === undefined || s === null ? '' : s).replace(/\s+/g, '').replace(',', '.');
		return /^\d+(\.\d+)?$/.test(t) ? parseFloat(t) : NaN;
	}

	/** 7.5 → «7,5», 10 → «10» (Galician decimal comma, at most two decimals). */
	function formatarNumero(n) {
		return String(Math.round(n * 100) / 100).replace('.', ',');
	}

	/** How the advantage reads («10 %», «5 €», «Prezo especial: 12 €» or the shop's text). */
	function textoVantaxe(tipo, valor, desconto) {
		if (!tipoConValor(tipo)) { return linha(desconto); }
		var n = lerNumero(valor);
		if (isNaN(n) || n <= 0) { return ''; }
		var x = formatarNumero(n);
		/* translators: %s: percentage (number) */
		if (tipo === 'porcentaxe') { return sprintf( __( '%s %%', 'anpa-socios' ), x ); }
		/* translators: %s: amount in euros */
		if (tipo === 'euros') { return sprintf( __( '%s €', 'anpa-socios' ), x ); }
		/* translators: %s: price in euros */
		return sprintf( __( 'Prezo especial: %s €', 'anpa-socios' ), x );
	}

	/**
	 * When an approved offer is announced in the web post. The server words
	 * it «Anunciarase na web o xoves 3 ás 16:00» (1.107.0; or a sentence
	 * without a date when the junta publishes by hand); an older «Sae o …»
	 * is still shown as «Anunciarase o …».
	 */
	function textoAnuncio(s) {
		var t = linha(s);
		var m = /^Sae o\s+(.+)$/i.exec(t);
		/* translators: %s: day and time («xoves 3 ás 16:00») */
		return m ? sprintf( __( 'Anunciarase o %s', 'anpa-socios' ), m[1] ) : t;
	}

	function textoUsosFamilia(n, periodo) {
		n = parseInt(n, 10) || 0;
		if (n <= 0) { return __( 'Sen límite', 'anpa-socios' ); }
		if (periodo === 'dia') {
			if (n === 1) { return __( 'Un uso ao día por familia', 'anpa-socios' ); }
			/* translators: %d: uses per family each day */
			return sprintf( __( '%d usos ao día por familia', 'anpa-socios' ), n );
		}
		if (n === 1) { return __( '1 uso por familia', 'anpa-socios' ); }
		/* translators: %d: uses per family */
		return sprintf( __( '%d usos por familia', 'anpa-socios' ), n );
	}

	function textoAcumulable(si) {
		return si ? __( 'Acumulable con outras ofertas', 'anpa-socios' ) : __( 'Non acumulable', 'anpa-socios' );
	}

	function horasAprobacion() {
		var h = parseInt(panel && panel.horas_aprobacion, 10);
		return isNaN(h) ? 0 : h;
	}

	/** Client check of a chosen image (the server checks again and re-encodes it). */
	function erroImaxe(ficheiro) {
		if (!ficheiro) { return ''; }
		if (IMAXE_TIPOS.indexOf(ficheiro.type) < 0) {
			return __( 'A imaxe ten que ser JPG, PNG ou WebP.', 'anpa-socios' );
		}
		if (ficheiro.size > IMAXE_MAX) {
			return __( 'A imaxe non pode pasar de 3 MB.', 'anpa-socios' );
		}
		return '';
	}

	/* ── QR drawing (vendored generator, window.qrcode) ───────────── */

	/**
	 * Draws `texto` as a QR on a new canvas, with an optional caption below.
	 * Returns null when the generator is missing or the text does not fit.
	 */
	function canvasQr(texto, lendas) {
		if (!texto || typeof window.qrcode !== 'function') { return null; }
		var qr;
		try {
			qr = window.qrcode(0, 'M');
			qr.addData(texto);
			qr.make();
		} catch (_) { return null; }
		var n = qr.getModuleCount();
		var marxe = 4;
		var escala = Math.max(4, Math.floor(480 / (n + marxe * 2)));
		var lado = (n + marxe * 2) * escala;
		lendas = (lendas || []).filter(Boolean);
		var alto = lado + (lendas.length ? 24 + lendas.length * 34 : 0);
		var canvas = el('canvas', { class: 'anpa-colab-qr-canvas' });
		canvas.width = lado;
		canvas.height = alto;
		var ctx = canvas.getContext('2d');
		if (!ctx) { return null; }
		ctx.fillStyle = '#ffffff';
		ctx.fillRect(0, 0, lado, alto);
		ctx.fillStyle = '#000000';
		for (var r = 0; r < n; r++) {
			for (var c = 0; c < n; c++) {
				if (qr.isDark(r, c)) { ctx.fillRect((c + marxe) * escala, (r + marxe) * escala, escala, escala); }
			}
		}
		ctx.textAlign = 'center';
		ctx.textBaseline = 'middle';
		lendas.forEach(function (t, i) {
			ctx.font = (i === 0 ? '700 26px' : '400 20px') + ' system-ui, sans-serif';
			ctx.fillStyle = i === 0 ? '#1f1f1f' : '#4d4d4d';
			ctx.fillText(String(t), lado / 2, lado + 8 + i * 34 + 14, lado - 24);
		});
		return canvas;
	}

	function descargarCanvas(canvas, nome) {
		if (!canvas || typeof canvas.toBlob !== 'function') {
			showMessage(__( 'Este navegador non permite descargar a imaxe.', 'anpa-socios' ), 'error');
			return;
		}
		try {
			canvas.toBlob(function (blob) {
				if (!blob) {
					showMessage(__( 'Non se puido preparar a imaxe.', 'anpa-socios' ), 'error');
					return;
				}
				var u = URL.createObjectURL(blob);
				var a = el('a', { href: u, attrs: { download: nome } });
				a.hidden = true;
				document.body.appendChild(a);
				a.click();
				document.body.removeChild(a);
				window.setTimeout(function () { URL.revokeObjectURL(u); }, 30000);
			}, 'image/png');
		} catch (_) {
			showMessage(__( 'Non se puido preparar a imaxe.', 'anpa-socios' ), 'error');
		}
	}

	/** Prints only `node` (see the print rules in colab.css). */
	function imprimirSo(node) {
		var html = document.documentElement;
		var limpar = function () {
			html.classList.remove('anpa-colab-imprimindo');
			node.classList.remove('anpa-colab-imprimible');
			window.removeEventListener('afterprint', limpar);
		};
		html.classList.add('anpa-colab-imprimindo');
		node.classList.add('anpa-colab-imprimible');
		window.addEventListener('afterprint', limpar);
		try { window.print(); } catch (_) {}
		window.setTimeout(limpar, 1000);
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
		soltarUrlsLocais();
		while (vista.firstChild) { vista.removeChild(vista.firstChild); }
	}

	function enfocar(node) {
		if (!node) { return; }
		try { node.focus(); } catch (_) {}
	}

	/* ── Busy state ────────────────────────────────────────────────── */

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

	/**
	 * Sends a request: JSON, or multipart when `body` is a FormData. Returns
	 * {ok, status, data}, or null when the request failed in a way already
	 * reported (network, expired session).
	 */
	async function api(method, url, body, auth) {
		var headers = { Accept: 'application/json' };
		var multipart = typeof FormData !== 'undefined' && body instanceof FormData;
		if (body !== undefined && !multipart) { headers['Content-Type'] = 'application/json'; }
		if (auth) {
			var token = loadToken();
			if (!token) {
				sessionEnded();
				return null;
			}
			headers[TOKEN_HEADER] = token; // Header only: never in a URL.
		}
		setBusy(true);
		try {
			var res;
			try {
				res = await fetch(url, {
					method: method,
					headers: headers,
					body: body === undefined ? undefined : (multipart ? body : JSON.stringify(body)),
					credentials: 'same-origin',
				});
			} catch (_) {
				showMessage(__( 'Erro de rede. Téntao de novo.', 'anpa-socios' ), 'error');
				return null;
			}
			var data = null;
			if (res.status !== 204) {
				try { data = await res.json(); } catch (_) { data = null; }
			}
			if (auth && (res.status === 401 || res.status === 403)) {
				sessionEnded(data && data.message);
				return null;
			}
			return { ok: res.ok, status: res.status, data: data };
		} finally {
			setBusy(false);
		}
	}

	function errorMessage(res) {
		return (res && res.data && typeof res.data.message === 'string' && res.data.message)
			|| __( 'Non foi posible completar a operación.', 'anpa-socios' );
	}

	function esPanel(res) {
		return !!(res && res.ok && res.data && res.data.comercio);
	}

	/** `tipo`: the kind of message (an expired session is an error; leaving the network is not). */
	function sessionEnded(msg, tipo) {
		clearToken();
		panel = null;
		asistente = null;
		renderEntrar(true);
		showMessage(msg || __( 'A sesión rematou. Entra de novo.', 'anpa-socios' ), tipo || 'error');
	}

	/**
	 * Sends one image to `url`: a file (multipart, field `nomeCampo`) or, when
	 * `ficheiro` is a string, a link (JSON, field `nomeCampo_url`) that the
	 * server downloads once and checks like an upload.
	 */
	function subirImaxe(url, nomeCampo, ficheiro) {
		if (typeof ficheiro === 'string') {
			var corpoUrl = {};
			corpoUrl[nomeCampo + '_url'] = ficheiro;
			return api('POST', url, corpoUrl, true);
		}
		var fd = new FormData();
		fd.append(nomeCampo, ficheiro, ficheiro.name || (nomeCampo + '.jpg'));
		return api('POST', url, fd, true);
	}

	/* ── Form field helpers ───────────────────────────────────────── */

	var uid = 0;
	function novoId(base) {
		uid += 1;
		return 'anpa-colab-' + base + '-' + uid;
	}

	/**
	 * A labelled field: label above, optional hint, control, optional
	 * counter, error line. Returns { wrap, input, erro, contador }.
	 */
	function campo(opts) {
		var id = novoId(opts.name);
		var describedby = [];
		var wrap = el('div', { class: 'anpa-colab-campo' });
		wrap.dataset.campo = opts.name;
		var etiqueta = el('label', { class: 'anpa-colab-etiqueta', attrs: { for: id }, text: opts.label });
		if (opts.optional) {
			etiqueta.appendChild(el('span', { class: 'anpa-colab-opcional', text: ' ' + __( '(opcional)', 'anpa-socios' ) }));
		}
		marcaObrigatorio(etiqueta, opts);
		wrap.appendChild(etiqueta);
		var axuda = null;
		if (opts.hint) {
			axuda = el('p', { class: 'anpa-colab-axuda', id: id + '-axuda', text: opts.hint });
			describedby.push(axuda.id);
			wrap.appendChild(axuda);
		}
		var input = el(opts.multiline ? 'textarea' : 'input', { id: id, name: opts.name });
		if (!opts.multiline) { input.type = opts.type || 'text'; }
		if (opts.multiline) { input.rows = opts.rows || 4; }
		Object.keys(opts.attrs || {}).forEach(function (a) { input.setAttribute(a, opts.attrs[a]); });
		if (opts.max) { input.maxLength = opts.max; }
		if (opts.placeholder) { input.placeholder = opts.placeholder; }
		if (opts.obrigatorio) { input.required = true; input.setAttribute('aria-required', 'true'); }
		input.value = opts.value || '';
		wrap.appendChild(input);

		var contador = null;
		if (opts.max && opts.counter !== false) {
			contador = el('p', { class: 'anpa-colab-contador', id: id + '-contador' });
			describedby.push(contador.id);
			var actualizar = function () {
				var n = lonxitude(opts.multiline ? parrafo(input.value) : linha(input.value));
				/* translators: 1: characters typed, 2: maximum */
				contador.textContent = sprintf( __( '%1$d / %2$d caracteres', 'anpa-socios' ), n, opts.max );
				contador.classList.toggle('anpa-colab-contador--curto', !!opts.min && n > 0 && n < opts.min);
				contador.classList.toggle('anpa-colab-contador--limite', n >= opts.max);
			};
			input.addEventListener('input', actualizar);
			actualizar();
			wrap.appendChild(contador);
		}

		var erro = el('p', { class: 'anpa-colab-erro-campo', id: id + '-erro', hidden: true });
		wrap.appendChild(erro);
		describedby.push(erro.id);
		input.setAttribute('aria-describedby', describedby.join(' '));

		return { wrap: wrap, input: input, erro: erro, contador: contador };
	}

	/**
	 * A group of radio buttons in a fieldset. Returns { wrap, input (first
	 * radio, for focus), erro, valor() }.
	 */
	function radios(opts) {
		var nome = novoId(opts.name);
		var wrap = el('fieldset', { class: 'anpa-colab-campo anpa-colab-radios' });
		wrap.dataset.campo = opts.name;
		wrap.appendChild(el('legend', { class: 'anpa-colab-etiqueta', text: opts.label }));
		var describedby = [];
		if (opts.hint) {
			var axuda = el('p', { class: 'anpa-colab-axuda', id: nome + '-axuda', text: opts.hint });
			describedby.push(axuda.id);
			wrap.appendChild(axuda);
		}
		var erro = el('p', { class: 'anpa-colab-erro-campo', id: nome + '-erro', hidden: true });
		describedby.push(erro.id);
		var lista = el('div', { class: 'anpa-colab-radios-lista' });
		var inputs = [];
		opts.opcions.forEach(function (op) {
			var id = novoId(opts.name + '-op');
			var input = el('input', { type: 'radio', id: id, name: nome, value: String(op.valor) });
			input.checked = String(op.valor) === String(opts.value);
			if (opts.onChange) { input.addEventListener('change', function () { if (input.checked) { opts.onChange(op.valor); } }); }
			inputs.push(input);
			lista.appendChild(el('label', { class: 'anpa-colab-radio', attrs: { for: id } }, [input, el('span', { text: op.texto })]));
		});
		wrap.appendChild(lista);
		wrap.appendChild(erro);
		wrap.setAttribute('aria-describedby', describedby.join(' '));
		var marcado = inputs.filter(function (i) { return i.checked; })[0];
		return { wrap: wrap, input: marcado || inputs[0], erro: erro };
	}

	/**
	 * A labelled <select>: `opts.opcions` = [{ valor, texto }]. Returns
	 * { wrap, input, erro }, like campo().
	 */
	function campoSelect(opts) {
		var id = novoId(opts.name);
		var describedby = [];
		var wrap = el('div', { class: 'anpa-colab-campo' });
		wrap.dataset.campo = opts.name;
		var etiqueta = el('label', { class: 'anpa-colab-etiqueta', attrs: { for: id }, text: opts.label });
		if (opts.optional) {
			etiqueta.appendChild(el('span', { class: 'anpa-colab-opcional', text: ' ' + __( '(opcional)', 'anpa-socios' ) }));
		}
		marcaObrigatorio(etiqueta, opts);
		wrap.appendChild(etiqueta);
		if (opts.hint) {
			var axuda = el('p', { class: 'anpa-colab-axuda', id: id + '-axuda', text: opts.hint });
			describedby.push(axuda.id);
			wrap.appendChild(axuda);
		}
		var input = el('select', { id: id, name: opts.name, class: 'anpa-colab-select' });
		opts.opcions.forEach(function (op) {
			var o = el('option', { value: String(op.valor), text: op.texto });
			o.selected = String(op.valor) === String(opts.value);
			input.appendChild(o);
		});
		if (opts.obrigatorio) { input.required = true; input.setAttribute('aria-required', 'true'); }
		wrap.appendChild(input);
		var erro = el('p', { class: 'anpa-colab-erro-campo', id: id + '-erro', hidden: true });
		wrap.appendChild(erro);
		describedby.push(erro.id);
		input.setAttribute('aria-describedby', describedby.join(' '));
		return { wrap: wrap, input: input, erro: erro };
	}

	/**
	 * 1.119.0: a required field: a visible « *» after the label (hidden from
	 * screen readers, which hear aria-required on the control instead).
	 */
	function marcaObrigatorio(etiqueta, opts) {
		if (!opts.obrigatorio) { return; }
		etiqueta.appendChild(el('span', { class: 'anpa-colab-obrigatorio', text: ' *', attrs: { 'aria-hidden': 'true' } }));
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

	function cabeceira(nivel, texto) {
		return el(nivel, { class: 'anpa-colab-cabeceira', text: texto, attrs: { tabindex: '-1' } });
	}

	/**
	 * An image picker: current image (if any), file input, local preview and
	 * an error line. `onChange(file|null)` is called with the valid file.
	 * Returns { wrap, input, erro }.
	 */
	function selectorImaxe(opts) {
		var id = novoId(opts.name);
		var wrap = el('div', { class: 'anpa-colab-campo anpa-colab-imaxe-campo' });
		wrap.dataset.campo = opts.name;
		var etiqueta = el('label', { class: 'anpa-colab-etiqueta', attrs: { for: id }, text: opts.label });
		if (opts.optional) {
			etiqueta.appendChild(el('span', { class: 'anpa-colab-opcional', text: ' ' + __( '(opcional)', 'anpa-socios' ) }));
		}
		marcaObrigatorio(etiqueta, opts);
		wrap.appendChild(etiqueta);
		var axuda = el('p', { class: 'anpa-colab-axuda', id: id + '-axuda', text: opts.hint || '' });
		wrap.appendChild(axuda);

		var previa = el('div', { class: 'anpa-colab-imaxe-previa', attrs: { 'aria-live': 'polite' } });
		function amosar(src, texto) {
			while (previa.firstChild) { previa.removeChild(previa.firstChild); }
			if (src) {
				previa.appendChild(el('img', { src: src, alt: opts.alt || '' }));
			}
			if (texto) {
				previa.appendChild(el('p', { class: 'anpa-colab-axuda', text: texto }));
			}
		}
		amosar(urlSegura(opts.actual), opts.actual ? opts.textoActual : opts.textoSen);

		var input = el('input', { type: 'file', id: id, name: opts.name, accept: IMAXE_TIPOS.join(',') });
		var erro = el('p', { class: 'anpa-colab-erro-campo', id: id + '-erro', hidden: true });
		input.setAttribute('aria-describedby', axuda.id + ' ' + erro.id);
		var res = { wrap: wrap, input: input, erro: erro, amosar: amosar };
		input.addEventListener('change', function () {
			var f = input.files && input.files[0] ? input.files[0] : null;
			var e = erroImaxe(f);
			if (e) {
				marcarErro(res, e);
				input.value = '';
				opts.onChange(null);
				return;
			}
			marcarErro(res, '');
			if (f) {
				amosar(urlLocal(f), __( 'Imaxe nova (aínda sen enviar).', 'anpa-socios' ));
			}
			opts.onChange(f);
		});
		// 1.122.0: or a link to the image; `onChange` gets the link as a string.
		var idUrl = id + '-url';
		var entradaUrl = el('input', { type: 'url', id: idUrl, name: opts.name + '_url', attrs: { placeholder: 'https://', inputmode: 'url', autocapitalize: 'off', spellcheck: 'false', maxlength: '500', 'aria-describedby': erro.id } });
		entradaUrl.addEventListener('change', function () {
			var u = linha(entradaUrl.value);
			if (u && !/^https?:\/\/\S+$/i.test(u)) {
				marcarErro(res, __( 'O enlace ten que comezar por https:// ou http://.', 'anpa-socios' ));
				opts.onChange(null);
				return;
			}
			marcarErro(res, '');
			if (u) {
				input.value = '';
				amosar('', __( 'A imaxe do enlace descargarase ao enviar.', 'anpa-socios' ));
			}
			opts.onChange(u || null);
		});
		input.addEventListener('change', function () { entradaUrl.value = ''; });
		wrap.appendChild(previa);
		wrap.appendChild(input);
		wrap.appendChild(el('label', { class: 'anpa-colab-axuda', attrs: { for: idUrl }, text: __( 'ou un enlace á imaxe:', 'anpa-socios' ) }));
		wrap.appendChild(entradaUrl);
		wrap.appendChild(erro);
		return res;
	}

	/* ── a. Sign in ────────────────────────────────────────────────── */

	function renderEntrar(focus, email) {
		asistente = null;
		limparVista();
		var h = cabeceira('h2', __( 'Acceso para comercios colaboradores', 'anpa-socios' ));
		var intro = el('p', { class: 'anpa-colab-intro', text: __( 'Escribe o correo do comercio e enviarémosche un código de 6 cifras para entrar.', 'anpa-socios' ) });
		var cEmail = campo({
			name: 'email',
			type: 'email',
			label: __( 'Correo electrónico do comercio', 'anpa-socios' ),
			value: email || '',
			attrs: { autocomplete: 'email', required: 'required', inputmode: 'email', autocapitalize: 'off', spellcheck: 'false' },
		});

		// Honeypot: people never see or reach it; bots tend to fill it in.
		var hpId = novoId('website');
		var hpInput = el('input', { type: 'text', id: hpId, name: 'website', tabIndex: -1, attrs: { autocomplete: 'off' } });
		var hp = el('div', { class: 'anpa-colab-hp', attrs: { 'aria-hidden': 'true' } }, [
			el('label', { attrs: { for: hpId }, text: __( 'Non enchas este campo', 'anpa-socios' ) }),
			hpInput,
		]);

		var enviar = el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--primario', text: __( 'Enviar código', 'anpa-socios' ) });
		var form = el('form', { class: 'anpa-colab-form', noValidate: true }, [cEmail.wrap, hp, el('div', { class: 'anpa-colab-accions' }, [enviar])]);

		form.addEventListener('submit', async function (ev) {
			ev.preventDefault();
			if (busyDepth > 0) { return; }
			var valor = cEmail.input.value.trim();
			if (!valor || !cEmail.input.checkValidity()) {
				marcarErro(cEmail, __( 'Escribe un correo válido.', 'anpa-socios' ));
				enfocar(cEmail.input);
				return;
			}
			marcarErro(cEmail, '');
			var res = await api('POST', urls.codigo, { email: valor, website: hpInput.value, _ts: root.dataset.ts || '' }, false);
			if (!res) { return; }
			if (!res.ok) {
				showMessage(errorMessage(res), 'error');
				return;
			}
			renderCodigo(valor);
			showMessage((res.data && res.data.message) || __( 'Se o correo é dun comercio colaborador, recibirás un código en breve.', 'anpa-socios' ), 'info');
		});

		vista.appendChild(el('section', { class: 'anpa-colab-tarxeta-paso' }, [h, intro, form]));
		if (focus) { enfocar(h); }
	}

	/* ── b. Code ───────────────────────────────────────────────────── */

	function renderCodigo(email) {
		limparVista();
		var h = cabeceira('h2', __( 'Escribe o código', 'anpa-socios' ));
		/* translators: %s: email address */
		var intro = el('p', { class: 'anpa-colab-intro', text: sprintf( __( 'Mira o correo de %s e escribe aquí o código de 6 cifras. Se non chega en poucos minutos, revisa o correo lixo.', 'anpa-socios' ), email ) });
		var cCod = campo({
			name: 'codigo',
			label: __( 'Código de acceso', 'anpa-socios' ),
			// No maxlength: a pasted «123 456» is cleaned below instead of cut short.
			attrs: { inputmode: 'numeric', autocomplete: 'one-time-code', pattern: '[0-9]*', required: 'required' },
		});
		cCod.input.classList.add('anpa-colab-input-codigo');
		cCod.input.addEventListener('input', function () {
			var limpo = cCod.input.value.replace(/\D/g, '').slice(0, 6);
			if (limpo !== cCod.input.value) { cCod.input.value = limpo; }
		});

		var entrar = el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--primario', text: __( 'Entrar', 'anpa-socios' ) });
		// «Reenviar código»: same request as the first send, same address; the
		// server's answer (limit message included) is shown as it comes.
		var reenviar = boton(__( 'Reenviar código', 'anpa-socios' ), 'ligazon', async function () {
			if (busyDepth > 0) { return; }
			showMessage('', 'info');
			var res = await api('POST', urls.codigo, { email: email, website: '', _ts: root.dataset.ts || '' }, false);
			if (!res) { return; }
			if (!res.ok) {
				showMessage(errorMessage(res), 'error');
			} else {
				showMessage((res.data && res.data.message) || __( 'Se o correo é dun comercio colaborador, recibirás un código en breve.', 'anpa-socios' ), 'info');
			}
			marcarErro(cCod, '');
			cCod.input.value = '';
			enfocar(cCod.input);
		});
		// «Usar outro correo»: back to the address step.
		var outro = boton(__( 'Usar outro correo', 'anpa-socios' ), 'ligazon', function () {
			showMessage('', 'info');
			renderEntrar(true, email);
		});
		var form = el('form', { class: 'anpa-colab-form', noValidate: true }, [cCod.wrap, el('div', { class: 'anpa-colab-accions' }, [entrar, reenviar, outro])]);

		form.addEventListener('submit', async function (ev) {
			ev.preventDefault();
			if (busyDepth > 0) { return; }
			var codigo = cCod.input.value.replace(/\D/g, '');
			if (codigo.length !== 6) {
				marcarErro(cCod, __( 'O código ten 6 cifras.', 'anpa-socios' ));
				enfocar(cCod.input);
				return;
			}
			marcarErro(cCod, '');
			var res = await api('POST', urls.entrar, { email: email, codigo: codigo }, false);
			if (!res) { return; }
			if (!res.ok || !res.data || typeof res.data.session_token !== 'string' || !res.data.session_token) {
				showMessage(errorMessage(res), 'error');
				enfocar(cCod.input);
				return;
			}
			saveToken(res.data.session_token);
			showMessage('', 'info');
			cargarPanel(true, '', true);
		});

		vista.appendChild(el('section', { class: 'anpa-colab-tarxeta-paso' }, [h, intro, form]));
		enfocar(cCod.input);
	}

	/* ── c. Panel ──────────────────────────────────────────────────── */

	/** A shop without approved data and without a proposal fills its data first. */
	function precisaDatos() {
		return !!(panel && panel.comercio && panel.comercio.cubertos === false && !panel.proposta);
	}

	async function cargarPanel(focus, msg, entrada) {
		var res = await api('GET', urls.me, undefined, true);
		if (!res) { return; }
		if (!esPanel(res)) {
			if (!panel) { renderEntrar(focus); }
			showMessage(errorMessage(res), 'error');
			return;
		}
		panel = res.data;
		if (entrada && precisaDatos()) {
			renderDatos(true);
			return;
		}
		renderPanel(focus);
		if (msg) { showMessage(msg, 'success'); }
	}

	function ofertasVivas() {
		return ((panel && panel.ofertas) || []).filter(function (o) { return o.estado !== 'retirada'; }).length;
	}

	function maxOfertas() {
		var n = parseInt(panel && panel.max_ofertas, 10);
		return isNaN(n) ? 10 : n;
	}

	function maxDescricion() {
		var n = parseInt(panel && panel.max_descricion, 10);
		return n > 0 ? n : LIMITES.descricion;
	}

	function textoVixencia(dende, ata) {
		var d = dataBaleira(dende) ? '' : dende;
		var a = dataBaleira(ata) ? '' : ata;
		if (d && a) {
			/* translators: 1: start date, 2: end date */
			return sprintf( __( 'Do %1$s ao %2$s', 'anpa-socios' ), formatarData(d), formatarData(a) );
		}
		if (d) {
			/* translators: %s: date */
			return sprintf( __( 'Permanente, desde o %s', 'anpa-socios' ), formatarData(d) );
		}
		if (a) {
			/* translators: %s: date */
			return sprintf( __( 'Ata o %s', 'anpa-socios' ), formatarData(a) );
		}
		return __( 'Permanente', 'anpa-socios' );
	}

	function renderPanel(focus) {
		asistente = null;
		limparVista();
		var c = panel.comercio || {};

		var h = cabeceira('h2', c.nome || __( 'O teu comercio', 'anpa-socios' ));
		var sair = boton(__( 'Saír', 'anpa-socios' ), 'secundario', async function () {
			if (busyDepth > 0) { return; }
			if (loadToken()) {
				await api('DELETE', urls.sair, undefined, true);
			}
			clearToken();
			panel = null;
			renderEntrar(true);
			showMessage(__( 'Saíches do panel do comercio.', 'anpa-socios' ), 'info');
		});
		var topo = el('div', { class: 'anpa-colab-panel-topo' }, [h, sair]);

		// 1.119.0: one section at a time, chosen in the tab bar (montarPestanas).
		vista.appendChild(el('div', { class: 'anpa-colab-panel' }, [topo, montarPestanas([
			{ id: 'datos', sec: seccionDatos() },
			{ id: 'vantaxes', sec: seccionOfertas() },
			{ id: 'colaboracion', sec: seccionColaboracion() },
			{ id: 'qr', sec: seccionQr() },
			{ id: 'materiais', sec: seccionDistintivo() },
			{ id: 'axuda', sec: seccionAxuda() },
		])]));
		if (focus) { enfocar(h); }
	}

	/* ── 1.119.0: tabs of the panel and «Axuda» ────────────────────── */

	/** Tab ids, in order; also the address fragment (#vantaxes, #axuda…). */
	var PESTANAS = ['datos', 'vantaxes', 'colaboracion', 'qr', 'materiais', 'axuda'];

	/** The tab named in the address (#axuda from the welcome email), or ''. */
	function pestanaDoEnderezo() {
		return window.AnpaPestanas ? window.AnpaPestanas.idDoEnderezo(PESTANAS) : '';
	}

	/** The tab shown; kept when the panel is drawn again after saving. */
	var pestana = pestanaDoEnderezo();
	var pestanaSel = null; // function (id, focus) of the tab bar on screen.

	/** Short tab names (the section headings, shortened). */
	function nomesPestanas() {
		return {
			datos: __( 'Os meus datos', 'anpa-socios' ),
			vantaxes: __( 'As túas ofertas', 'anpa-socios' ),
			colaboracion: __( 'Colaboración', 'anpa-socios' ),
			qr: __( 'QR da caixa', 'anpa-socios' ),
			materiais: __( 'Materiais', 'anpa-socios' ),
			axuda: __( 'Axuda', 'anpa-socios' ),
		};
	}

	/** What waits in a section, in words ('' = nothing). */
	function pendentesPestana(id) {
		if (id === 'datos') {
			return panel.proposta && panel.proposta.estado === 'pendente' ? __( 'pendente', 'anpa-socios' ) : '';
		}
		if (id === 'vantaxes') {
			var n = (panel.ofertas || []).filter(function (o) { return o.estado === 'pendente'; }).length;
			/* translators: %d: offers waiting for approval */
			return n === 1 ? __( '1 pendente', 'anpa-socios' ) : (n > 1 ? sprintf( __( '%d pendentes', 'anpa-socios' ), n ) : '');
		}
		return '';
	}

	/**
	 * The tab bar (role tablist; arrows, Home and End move between tabs) and
	 * one panel per section. The chosen tab goes in the address (#id) so a
	 * link can open it. A section that is not there (no badge) has no tab.
	 */
	function montarPestanas(lista) {
		var seccions = lista.filter(function (x) { return x.sec; });
		var ids = seccions.map(function (x) { return x.id; });
		if (ids.indexOf(pestana) < 0) {
			// First visit without offers: the help is open; otherwise the first tab.
			pestana = (panel.ofertas || []).length === 0 && ids.indexOf('axuda') >= 0 ? 'axuda' : ids[0];
		}
		var nomes = nomesPestanas();
		var barra = el('div', { class: 'anpa-colab-pestanas' });
		var corpo = el('div', { class: 'anpa-colab-pestanas-corpo' });
		var botons = {};
		var lista2 = [];
		seccions.forEach(function (x) {
			var conta = pendentesPestana(x.id);
			var b = el('button', {
				type: 'button',
				id: 'anpa-colab-pestana-' + x.id,
				class: 'anpa-colab-pestana',
				attrs: { 'data-pestana': x.id },
			}, [
				el('span', { text: nomes[x.id] || x.id }),
				conta ? ' ' : null,
				conta ? el('span', { class: 'anpa-colab-pestana-conta', text: conta }) : null,
			]);
			botons[x.id] = b;
			barra.appendChild(b);
			var panelEl = el('div', {
				id: 'anpa-colab-panel-' + x.id,
				class: 'anpa-colab-pestana-panel',
				attrs: { tabindex: '-1' },
			}, [x.sec]);
			corpo.appendChild(panelEl);
			lista2.push({ id: x.id, tab: b, panel: panelEl });
		});

		// Roles, keys, #hash and back button: the shared component (anpa-pestanas.js).
		var comp = window.AnpaPestanas.montar({
			barra: barra,
			etiqueta: __( 'Seccións do panel', 'anpa-socios' ),
			pestanas: lista2,
			inicial: pestana,
			alEscoller: function (id) { pestana = id; },
		});
		pestanaSel = function (id, foco) { comp.escoller(id, { foco: !!foco }); };
		// A help button to a section that is not there (no badge) is hidden.
		Array.prototype.forEach.call(corpo.querySelectorAll('[data-ir]'), function (b) {
			if (!botons[b.getAttribute('data-ir')]) { b.hidden = true; }
		});
		return el('div', { class: 'anpa-colab-pestanas-wrap' }, [barra, corpo]);
	}

	/** Help texts (data-axuda, translated by the server), or null. */
	function textosAxuda() {
		var t = null;
		try { t = JSON.parse(root.dataset.axuda || 'null'); } catch (_) { t = null; }
		return t && Array.isArray(t.pasos) && t.pasos.length ? t : null;
	}

	/** «Axuda»: how the panel works, step by step, with a button to each section. */
	function seccionAxuda() {
		var t = textosAxuda();
		if (!t) { return null; }
		var nomes = nomesPestanas();
		var sec = el('section', { class: 'anpa-colab-seccion anpa-colab-axuda-panel' });
		sec.appendChild(el('h3', { text: String(t.titulo || nomes.axuda) }));
		if (t.intro) { sec.appendChild(el('p', { class: 'anpa-colab-intro', text: String(t.intro) })); }
		var ol = el('ol', { class: 'anpa-colab-pasos anpa-colab-axuda-pasos' });
		t.pasos.forEach(function (p, i) {
			if (!p || !p.titulo) { return; }
			var ir = p.ir && nomes[p.ir] ? String(p.ir) : '';
			ol.appendChild(el('li', { class: 'anpa-colab-axuda-paso' }, [
				el('span', { class: 'anpa-colab-axuda-num', text: String(i + 1), attrs: { 'aria-hidden': 'true' } }),
				el('div', { class: 'anpa-colab-axuda-texto' }, [
					el('h4', { text: String(p.titulo) }),
					p.texto ? el('p', { text: String(p.texto) }) : null,
					ir ? boton(
						/* translators: %s: name of a section of the panel */
						sprintf( __( 'Ir a «%s»', 'anpa-socios' ), nomes[ir] ),
						'ligazon',
						function () {
							if (!pestanaSel || !vista.querySelector('#anpa-colab-pestana-' + ir)) { return; }
							pestanaSel(ir, true);
						},
						{ attrs: { 'data-ir': ir } }
					) : null,
				]),
			]));
		});
		sec.appendChild(ol);
		if (contacto) {
			sec.appendChild(el('p', { class: 'anpa-colab-axuda-contacto' }, [
				el('strong', { text: __( 'Dúbidas?', 'anpa-socios' ) + ' ' }),
				/* translators: %s: ANPA contact email */
				sprintf( __( 'Escribe á ANPA a %s.', 'anpa-socios' ), contacto ),
			]));
		}
		return sec;
	}

	/* ── c1. «Os meus datos» ───────────────────────────────────────── */

	function etiquetasDatos() {
		return {
			nome: __( 'Nome do comercio', 'anpa-socios' ),
			responsable: __( 'Persoa de contacto', 'anpa-socios' ),
			telefono: __( 'Teléfono', 'anpa-socios' ),
			url_web: __( 'Web', 'anpa-socios' ),
			instagram: __( 'Instagram', 'anpa-socios' ),
			enderezo: __( 'Enderezo', 'anpa-socios' ),
			lugar: __( 'Lugar', 'anpa-socios' ),
			parroquia: __( 'Parroquia', 'anpa-socios' ),
			concello: __( 'Concello', 'anpa-socios' ),
			provincia: __( 'Provincia', 'anpa-socios' ),
			descricion: __( 'Descrición', 'anpa-socios' ),
		};
	}

	/** 1.123.0: the ANPA's province and concello and the parishes / lugares by concello that the server sends. */
	function datosEnderezo() {
		var e = panel && panel.enderezo_datos;
		e = e && typeof e === 'object' ? e : {};
		return {
			provincia: typeof e.provincia === 'string' ? e.provincia : '',
			concello: typeof e.concello === 'string' ? e.concello : '',
			concellos: e.concellos && typeof e.concellos === 'object' ? e.concellos : {},
		};
	}

	/** 1.123.0: a name without accents, in lower case, for comparing places. */
	function normalizarLugar(s) {
		return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
	}

	/** 1.123.0: { parroquias, lugares } of a concello when it is a known one, else null. */
	function datosConcello(nome) {
		var n = normalizarLugar(nome);
		var todos = datosEnderezo().concellos;
		var achado = null;
		Object.keys(todos).forEach(function (k) {
			if (n && normalizarLugar(k) === n) { achado = todos[k]; }
		});
		return achado;
	}

	/** The categories the server offers ({ slug: label }), or an empty object. */
	function categorias() {
		var c = panel && panel.categorias;
		return c && typeof c === 'object' && !Array.isArray(c) ? c : {};
	}

	/** Label of a category slug ('' when there is none). */
	function textoCategoria(slug) {
		var s = slug ? String(slug) : '';
		if (!s) { return ''; }
		var c = categorias();
		return typeof c[s] === 'string' && c[s] ? c[s] : s;
	}

	/** A read-only list of shop data (approved or proposed). */
	function fichaDatos(datos, conEmail) {
		var et = etiquetasDatos();
		var dl = el('dl', { class: 'anpa-colab-ficha' });
		function fila(etiqueta, valor) {
			if (!valor) { return; }
			dl.appendChild(el('dt', { text: etiqueta }));
			dl.appendChild(el('dd', {}, [valor]));
		}
		CAMPOS_DATOS.forEach(function (k) {
			var v = datos[k] ? String(datos[k]) : '';
			if ((k === 'url_web' || k === 'instagram') && v) {
				var web = urlSegura(v);
				fila(et[k], web ? el('a', { href: web, text: v, attrs: { rel: 'noopener noreferrer nofollow', target: '_blank' } }) : v);
				return;
			}
			fila(et[k], v);
			if (k === 'nome') {
				fila(__( 'Categoría', 'anpa-socios' ), textoCategoria(datos.categoria));
			}
		});
		if (conEmail) {
			fila(__( 'Correo de acceso', 'anpa-socios' ), datos.email ? String(datos.email) : '');
		}
		return dl;
	}

	function seccionDatos() {
		var c = panel.comercio || {};
		var p = panel.proposta || null;
		var sec = el('section', { class: 'anpa-colab-seccion anpa-colab-datos-comercio' });
		var cab = el('div', { class: 'anpa-colab-ofertas-topo' }, [
			el('h3', { text: __( 'Os meus datos', 'anpa-socios' ) }),
			boton(__( 'Editar os meus datos', 'anpa-socios' ), 'secundario', function () { renderDatos(false); }),
		]);
		sec.appendChild(cab);

		// State of the data.
		var estado = el('div', { class: 'anpa-colab-proposta' });
		if (p && p.estado === 'pendente') {
			estado.classList.add('anpa-colab-proposta--pendente');
			estado.appendChild(el('span', { class: 'anpa-colab-chip anpa-colab-chip--pendente', text: __( 'Pendente de aprobación', 'anpa-socios' ) }));
			var cando = formatarTs(p.enviada_ts);
			estado.appendChild(el('p', {
				text: cando
					/* translators: %s: date and time */
					? sprintf( __( 'Enviaches cambios o %s. Mentres a xunta non os aproba, a web segue amosando os datos aprobados.', 'anpa-socios' ), cando )
					: __( 'Enviaches cambios. Mentres a xunta non os aproba, a web segue amosando os datos aprobados.', 'anpa-socios' ),
			}));
			var horas = horasAprobacion();
			if (!p.manual && horas > 0) {
				/* translators: %d: hours */
				estado.appendChild(el('p', { class: 'anpa-colab-axuda', text: sprintf( __( 'Se ninguén os revisa, aprobaranse sós en %d horas.', 'anpa-socios' ), horas ) }));
			} else if (p.manual) {
				estado.appendChild(el('p', { class: 'anpa-colab-axuda', text: __( 'Estes cambios non se aproban sós: ten que revisalos a xunta.', 'anpa-socios' ) }));
			}
		} else if (p && p.estado === 'rexeitada') {
			estado.classList.add('anpa-colab-proposta--rexeitada');
			estado.appendChild(el('span', { class: 'anpa-colab-chip anpa-colab-chip--rexeitada', text: __( 'Non aprobada', 'anpa-socios' ) }));
			estado.appendChild(el('p', { text: __( 'A xunta non aprobou os últimos cambios. Podes corrixilos e envialos de novo.', 'anpa-socios' ) }));
			if (p.motivo) {
				estado.appendChild(el('p', { class: 'anpa-colab-motivo' }, [
					el('strong', { text: __( 'Motivo:', 'anpa-socios' ) + ' ' }),
					String(p.motivo),
				]));
			}
		} else if (c.cubertos) {
			estado.classList.add('anpa-colab-proposta--aprobada');
			estado.appendChild(el('span', { class: 'anpa-colab-chip anpa-colab-chip--aprobada', text: __( 'Aprobados', 'anpa-socios' ) }));
			estado.appendChild(el('p', { text: __( 'Os teus datos están aprobados: son os que se ven na web.', 'anpa-socios' ) }));
		} else {
			estado.appendChild(el('p', { class: 'anpa-colab-aviso', text: __( 'Aínda non enviaches os datos do teu comercio. Preme «Editar os meus datos» para completalos.', 'anpa-socios' ) }));
		}
		sec.appendChild(estado);

		// What the website shows now (approved).
		var aprobados = el('div', { class: 'anpa-colab-datos-bloque' });
		aprobados.appendChild(el('h4', { text: __( 'Datos que se ven na web', 'anpa-socios' ) }));
		var logo = imaxe(c.logo_url, __( 'Logo do comercio', 'anpa-socios' ), 'anpa-colab-logo-panel');
		if (logo) { aprobados.appendChild(logo); }
		aprobados.appendChild(fichaDatos(c, true));
		// 1.119.0: what of it is not public. 1.121.0: the phone, the address and
		// the email only when the shop switches each one on (saved at once).
		aprobados.appendChild(el('p', { class: 'anpa-colab-nota-datos', text: __( 'A persoa de contacto só a ve a ANPA. O teléfono, o enderezo e o correo só se ven na web se o marcas aquí abaixo.', 'anpa-socios' ) }));
		if (urls.publicar) { aprobados.appendChild(campoPublicar()); }
		aprobados.appendChild(el('p', {
			class: 'anpa-colab-nota-datos',
			text: contacto
				/* translators: %s: ANPA contact email */
				? sprintf( __( 'O correo de acceso só o cambia a ANPA. Se hai que cambialo, escribe a %s.', 'anpa-socios' ), contacto )
				: __( 'O correo de acceso só o cambia a ANPA. Se hai que cambialo, avisa á xunta directiva.', 'anpa-socios' ),
		}));
		sec.appendChild(aprobados);

		// What was proposed.
		if (p) {
			var proposto = el('div', { class: 'anpa-colab-datos-bloque anpa-colab-datos-bloque--proposta' });
			proposto.appendChild(el('h4', { text: p.estado === 'pendente' ? __( 'Cambios enviados', 'anpa-socios' ) : __( 'Cambios non aprobados', 'anpa-socios' ) }));
			var logoP = imaxe(p.logo_url, __( 'Logo proposto', 'anpa-socios' ), 'anpa-colab-logo-panel');
			if (logoP) { proposto.appendChild(logoP); }
			proposto.appendChild(fichaDatos(p.campos || {}, false));
			proposto.appendChild(el('div', { class: 'anpa-colab-accions' }, [
				boton(__( 'Retirar a proposta', 'anpa-socios' ), 'perigo', retirarProposta),
			]));
			sec.appendChild(proposto);
		}
		return sec;
	}

	async function retirarProposta() {
		if (busyDepth > 0) { return; }
		if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Retirar os cambios?', 'anpa-socios' ), texto: __( 'Seguro que queres retirar os cambios enviados? A web seguirá amosando os datos aprobados.', 'anpa-socios' ), aceptar: __( 'Retirar cambios', 'anpa-socios' ), perigo: true }))) {
			return;
		}
		var res = await api('DELETE', urls.proposta, undefined, true);
		if (!res) { return; }
		if (!esPanel(res)) {
			showMessage(errorMessage(res), 'error');
			return;
		}
		panel = res.data;
		renderPanel(true);
		showMessage(__( 'Proposta retirada.', 'anpa-socios' ), 'success');
	}

	/** The data form. `primeiraVez`: a shop without approved data, just signed in. */
	function renderDatos(primeiraVez) {
		asistente = null;
		limparVista();
		var c = panel.comercio || {};
		var p = panel.proposta || null;
		var base = {};
		CAMPOS_DATOS.concat(['categoria']).forEach(function (k) {
			base[k] = String((p && p.campos && p.campos[k] !== undefined ? p.campos[k] : c[k]) || '');
		});
		var et = etiquetasDatos();
		var listaCategorias = categorias();
		var conCategorias = Object.keys(listaCategorias).length > 0;
		var logoNovo = null;

		var h = cabeceira('h2', primeiraVez ? __( 'Benvida/o! Completa os datos do teu comercio', 'anpa-socios' ) : __( 'Os meus datos', 'anpa-socios' ));
		var corpo = el('div', { class: 'anpa-colab-paso-corpo' });
		if (primeiraVez) {
			corpo.appendChild(el('p', { class: 'anpa-colab-intro', text: __( 'Antes de nada, completa os datos do teu comercio e engade o teu logo. Así as familias saberán quen ofrece cada oferta.', 'anpa-socios' ) }));
		}
		var horas = horasAprobacion();
		corpo.appendChild(el('p', {
			class: 'anpa-colab-aviso anpa-colab-aviso--info',
			text: horas > 0
				/* translators: %d: hours */
				? sprintf( __( 'Calquera cambio queda pendente ata que o aprobe a xunta directiva (ou só, en %d horas). Mentres, a web segue amosando os datos aprobados.', 'anpa-socios' ), horas )
				: __( 'Calquera cambio queda pendente ata que o aprobe a xunta directiva. Mentres, a web segue amosando os datos aprobados.', 'anpa-socios' ),
		}));

		// 1.119.0: the phone, the address and the category are required (the
		// ANPA needs them to talk to the shop); the legend explains the « *».
		corpo.appendChild(el('p', { class: 'anpa-colab-lenda-obrigatorios', text: __( 'Os campos marcados con * son obrigatorios.', 'anpa-socios' ) }));

		var campos = {};
		function engadir(opts) {
			opts.value = base[opts.name];
			opts.label = et[opts.name];
			opts.max = LIMITES_DATOS[opts.name];
			var cc = campo(opts);
			cc.input.addEventListener('input', function () { marcarErro(cc, ''); });
			campos[opts.name] = cc;
			corpo.appendChild(cc.wrap);
		}
		engadir({ name: 'nome', obrigatorio: true, hint: __( 'Como queres que apareza na web.', 'anpa-socios' ), min: 2, attrs: { autocomplete: 'organization' } });
		if (conCategorias) {
			var opcionsCat = [{ valor: '', texto: __( 'Escolle unha categoría', 'anpa-socios' ) }];
			Object.keys(listaCategorias).forEach(function (slug) {
				opcionsCat.push({ valor: slug, texto: String(listaCategorias[slug] || slug) });
			});
			// A category that no longer exists stays visible until the shop changes it.
			if (base.categoria && !Object.prototype.hasOwnProperty.call(listaCategorias, base.categoria)) {
				opcionsCat.push({ valor: base.categoria, texto: base.categoria });
			}
			var cCat = campoSelect({
				name: 'categoria',
				label: __( 'Categoría', 'anpa-socios' ),
				obrigatorio: true,
				hint: __( 'Axuda ás familias a atopar o teu comercio na web.', 'anpa-socios' ),
				value: base.categoria,
				opcions: opcionsCat,
			});
			cCat.input.addEventListener('change', function () { marcarErro(cCat, ''); });
			campos.categoria = cCat;
			corpo.appendChild(cCat.wrap);
		}
		engadir({ name: 'responsable', hint: __( 'A persoa coa que pode falar a ANPA.', 'anpa-socios' ), attrs: { autocomplete: 'name' } });
		// 1.119.0: the phone and the address are for the ANPA only; the web is
		// the link of the shop's name in the public list.
		engadir({ name: 'telefono', type: 'tel', obrigatorio: true, counter: false, hint: __( 'A ANPA úsao para falar contigo. Só se ve na web se marcas «Amosar o teléfono ás familias».', 'anpa-socios' ), attrs: { autocomplete: 'tel', inputmode: 'tel' } });
		engadir({ name: 'url_web', type: 'url', counter: false, hint: __( 'Ten que comezar por https:// ou http://. Na web, o nome do teu comercio leva a ela.', 'anpa-socios' ), placeholder: 'https://', attrs: { autocomplete: 'url', inputmode: 'url', autocapitalize: 'off', spellcheck: 'false' } });
		// 1.121.0: optional; the server keeps it as https://www.instagram.com/<usuario>/.
		engadir({ name: 'instagram', counter: false, hint: __( 'Opcional. O teu usuario (@atuatenda) ou a ligazón ao teu perfil. Vese na web, no botón de contacto.', 'anpa-socios' ), placeholder: '@', attrs: { autocapitalize: 'off', spellcheck: 'false', autocomplete: 'off' } });
		engadir({ name: 'enderezo', obrigatorio: true, hint: __( 'Rúa e número. Só se ve na web se marcas «Amosar o enderezo ás familias».', 'anpa-socios' ), attrs: { autocomplete: 'street-address' } });
		// 1.123.0: where it is: lugar (with the known ones as suggestions), parroquia (a list for a known concello, a text otherwise), concello and provincia (the ANPA's while empty). All optional.
		var enderezoIni = datosEnderezo();
		if (!base.concello && !base.provincia) {
			base.concello = enderezoIni.concello;
			base.provincia = enderezoIni.provincia;
		}
		engadir({ name: 'lugar', hint: __( 'Núcleo ou lugar, por exemplo O Milladoiro ou Bertamiráns. Se é un dos coñecidos, énchese a parroquia.', 'anpa-socios' ), counter: false });
		engadir({ name: 'parroquia', counter: false });
		engadir({ name: 'concello', counter: false, attrs: { autocomplete: 'address-level2' } });
		engadir({ name: 'provincia', counter: false, attrs: { autocomplete: 'address-level1' } });
		(function () {
			var lista = el('datalist', { id: campos.lugar.input.id + '-lista' });
			campos.lugar.input.setAttribute('list', lista.id);
			campos.lugar.wrap.appendChild(lista);
			var seleccion = el('select', { id: campos.parroquia.input.id + '-lista', class: 'anpa-colab-select', attrs: { 'aria-label': et.parroquia } });
			campos.parroquia.wrap.insertBefore(seleccion, campos.parroquia.input);
			function pintar() {
				var c = datosConcello(campos.concello.input.value);
				var actual = linha(campos.parroquia.input.value);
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
				campos.parroquia.input.hidden = !!c;
			}
			seleccion.addEventListener('change', function () { campos.parroquia.input.value = seleccion.value; });
			campos.concello.input.addEventListener('input', pintar);
			campos.lugar.input.addEventListener('input', function () {
				var c = datosConcello(campos.concello.input.value);
				if (!c || linha(campos.parroquia.input.value)) { return; }
				var n = linha(campos.lugar.input.value).toLowerCase();
				Object.keys(c.lugares || {}).forEach(function (nome) {
					if (nome.toLowerCase() === n) { campos.parroquia.input.value = c.lugares[nome]; pintar(); }
				});
			});
			pintar();
		}());
		engadir({ name: 'descricion', multiline: true, rows: 4, hint: __( 'Que fas, horario, o que queiras contar ás familias.', 'anpa-socios' ) });

		var logoActual = (p && p.logo_url) || c.logo_url || '';
		var cLogo = selectorImaxe({
			name: 'logo',
			label: __( 'Logo do comercio', 'anpa-socios' ),
			optional: true,
			hint: __( 'JPG, PNG ou WebP, ata 3 MB. Mellor cadrado e con fondo claro.', 'anpa-socios' ),
			actual: logoActual,
			alt: __( 'Logo do comercio', 'anpa-socios' ),
			textoActual: (p && p.logo_url) ? __( 'Logo enviado (pendente).', 'anpa-socios' ) : __( 'Logo actual.', 'anpa-socios' ),
			textoSen: __( 'Aínda non hai logo.', 'anpa-socios' ),
			onChange: function (f) { logoNovo = f; },
		});
		corpo.appendChild(cLogo.wrap);

		var enviar = el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--primario', text: __( 'Enviar para aprobación', 'anpa-socios' ) });
		var cancelar = boton(primeiraVez ? __( 'Agora non, ir ao panel', 'anpa-socios' ) : __( 'Cancelar', 'anpa-socios' ), 'ligazon', function () {
			showMessage('', 'info');
			renderPanel(true);
		});
		var form = el('form', { class: 'anpa-colab-form', noValidate: true }, [corpo, el('div', { class: 'anpa-colab-accions anpa-colab-accions--asistente' }, [enviar, cancelar])]);

		form.addEventListener('submit', async function (ev) {
			ev.preventDefault();
			if (busyDepth > 0) { return; }
			var d = {};
			CAMPOS_DATOS.forEach(function (k) {
				d[k] = k === 'descricion' ? parrafo(campos[k].input.value) : linha(campos[k].input.value);
			});
			if (campos.categoria) { d.categoria = campos.categoria.input.value; }
			var erros = {};
			if (lonxitude(d.nome) < 2) { erros.nome = __( 'Escribe o nome do comercio.', 'anpa-socios' ); }
			if (!d.telefono) { erros.telefono = __( 'Escribe o teléfono de contacto.', 'anpa-socios' ); }
			if (!d.enderezo) { erros.enderezo = __( 'Escribe o enderezo do comercio.', 'anpa-socios' ); }
			if (campos.categoria && !d.categoria) { erros.categoria = __( 'Escolle a categoría do comercio.', 'anpa-socios' ); }
			if (d.url_web && !/^https?:\/\/\S+$/i.test(d.url_web)) { erros.url_web = __( 'A web debe comezar por http:// ou https://.', 'anpa-socios' ); }
			if (d.instagram && !instagramValido(d.instagram)) { erros.instagram = __( 'O Instagram non é válido: escribe o teu usuario (por exemplo, @atuatenda) ou a ligazón https://www.instagram.com/atuatenda/.', 'anpa-socios' ); }
			if (marcarErros(campos, erros)) { return; }

			var cambiou = CAMPOS_DATOS.some(function (k) { return d[k] !== (k === 'descricion' ? parrafo(base[k]) : linha(base[k])); })
				|| (campos.categoria && d.categoria !== base.categoria);
			if (!cambiou && !logoNovo) {
				showMessage(__( 'Non cambiaches ningún dato.', 'anpa-socios' ), 'info');
				return;
			}
			if (cambiou) {
				var res = await api('PUT', urls.me, d, true);
				if (!res) { return; }
				if (!esPanel(res)) {
					var f = res.data && res.data.data && res.data.data.fields;
					if (res.status === 400 && f && typeof f === 'object') { marcarErros(campos, f); }
					showMessage(errorMessage(res), 'error');
					return;
				}
				panel = res.data;
			}
			if (logoNovo) {
				var r2 = await subirImaxe(urls.logo, 'logo', logoNovo);
				if (!r2) { return; }
				if (!esPanel(r2)) {
					if (cambiou) {
						renderPanel(true);
						/* translators: %s: server error */
						showMessage(sprintf( __( 'Os datos enviáronse, pero o logo non: %s', 'anpa-socios' ), errorMessage(r2) ), 'error');
					} else {
						marcarErro(cLogo, errorMessage(r2));
						showMessage(errorMessage(r2), 'error');
					}
					return;
				}
				panel = r2.data;
			}
			renderPanel(true);
			showMessage(__( 'Datos enviados. Quedan pendentes de aprobación.', 'anpa-socios' ), 'success');
		});

		vista.appendChild(el('section', { class: 'anpa-colab-asistente' }, [h, form]));
		enfocar(h);
	}

	/** Marks field errors (map name → text); focuses the first. Returns whether any. */
	function marcarErros(campos, erros) {
		var primeiro = null;
		Object.keys(campos).forEach(function (k) {
			var t = typeof erros[k] === 'string' ? erros[k] : '';
			marcarErro(campos[k], t);
			if (t && !primeiro) { primeiro = campos[k].input; }
		});
		if (primeiro) {
			enfocar(primeiro);
			showMessage(__( 'Revisa os campos marcados.', 'anpa-socios' ), 'error');
		}
		return !!primeiro;
	}

	/* ── c2. Offers ────────────────────────────────────────────────── */

	function seccionOfertas() {
		var vivas = ofertasVivas();
		var max = maxOfertas();
		var cheo = vivas >= max;
		var explicacionId = novoId('max');
		var nova = boton(__( 'Nova oferta', 'anpa-socios' ), 'primario', function () {
			abrirAsistente(null);
		});
		var cabOfertas = el('div', { class: 'anpa-colab-ofertas-topo' }, [
			el('h3', { text: __( 'As túas ofertas', 'anpa-socios' ) }),
			nova,
		]);
		/* translators: 1: offers not withdrawn, 2: maximum */
		var conta = el('p', { class: 'anpa-colab-conta', text: sprintf( __( '%1$d de %2$d ofertas (sen contar as retiradas).', 'anpa-socios' ), vivas, max ) });
		var envio = el('p', { class: 'anpa-colab-axuda' }, [
			__( 'Unha oferta aprobada xa vale nas tendas desde ese momento. Na web anúncianse todas xuntas cando a xunta publica as novidades.', 'anpa-socios' ),
			panel.seguinte_envio ? ' ' : null,
			panel.seguinte_envio ? el('strong', { text: textoAnuncio(panel.seguinte_envio) + '.' }) : null,
		]);
		var explicacion = null;
		if (cheo) {
			nova.disabled = true;
			nova.setAttribute('aria-describedby', explicacionId);
			explicacion = el('p', {
				class: 'anpa-colab-aviso',
				id: explicacionId,
				text: __( 'Xa tes o máximo de ofertas. Retira algunha antes de crear outra.', 'anpa-socios' ),
			});
		}

		var lista;
		var ofertas = (panel.ofertas || []);
		if (ofertas.length === 0) {
			lista = el('p', { class: 'anpa-colab-intro', text: __( 'Aínda non tes ofertas. Crea a primeira con «Nova oferta».', 'anpa-socios' ) });
		} else {
			lista = el('ul', { class: 'anpa-colab-panel-ofertas' });
			ofertas.forEach(function (o) { lista.appendChild(tarxetaOferta(o)); });
		}

		return el('section', { class: 'anpa-colab-seccion' }, [cabOfertas, conta, envio, explicacion, lista]);
	}

	function tarxetaOferta(o) {
		var estado = ESTADOS.indexOf(o.estado) >= 0 ? o.estado : 'outro';
		var li = el('li', { class: 'anpa-colab-tarxeta anpa-colab-tarxeta--' + estado });
		var cab = el('div', { class: 'anpa-colab-tarxeta-cab' });
		var foto = imaxe(o.imaxe_url || (panel.comercio && panel.comercio.logo_url), '', 'anpa-colab-tarxeta-imaxe');
		if (foto) { cab.appendChild(foto); }
		var textos = el('div', { class: 'anpa-colab-tarxeta-textos' }, [
			el('span', { class: 'anpa-colab-chip anpa-colab-chip--' + estado, text: o.estado_texto || o.estado || '' }),
			el('h4', { class: 'anpa-colab-tarxeta-titulo', text: o.titulo || '' }),
			o.desconto || textoTipo(o.tipo) ? el('p', { class: 'anpa-colab-tarxeta-vantaxe' }, [
				o.desconto ? el('span', { class: 'anpa-colab-desconto', text: o.desconto }) : null,
				o.desconto && textoTipo(o.tipo) ? ' ' : null,
				textoTipo(o.tipo) ? el('span', { class: 'anpa-colab-tipo', text: textoTipo(o.tipo) }) : null,
			]) : null,
		]);
		cab.appendChild(textos);
		li.appendChild(cab);
		if (o.sae_o) {
			// sae_o is when the web post announces it: the offer is already valid.
			li.appendChild(el('p', { class: 'anpa-colab-sae' }, [
				el('strong', { text: __( 'Xa vale nas tendas.', 'anpa-socios' ) }),
				' ',
				textoAnuncio(o.sae_o) + '.',
			]));
		}
		if (o.descricion) {
			li.appendChild(el('p', { class: 'anpa-colab-texto', text: o.descricion }));
		}
		if (o.condicions) {
			li.appendChild(el('p', { class: 'anpa-colab-condicions', text: o.condicions }));
		}
		li.appendChild(el('p', { class: 'anpa-colab-vixencia', text: textoVixencia(o.valida_dende, o.valida_ata) }));
		li.appendChild(el('p', { class: 'anpa-colab-etiquetas' }, [
			el('span', { class: 'anpa-colab-etiqueta' + (o.acumulable ? ' anpa-colab-etiqueta--si' : ''), text: textoAcumulable(!!o.acumulable) }),
			' ',
			el('span', { class: 'anpa-colab-etiqueta', text: textoUsosFamilia(o.usos_familia, o.usos_periodo) }),
			!o.imaxe_url ? ' ' : null,
			!o.imaxe_url ? el('span', { class: 'anpa-colab-etiqueta anpa-colab-etiqueta--suave', text: __( 'Sen imaxe: amósase o logo', 'anpa-socios' ) }) : null,
		]));
		// After a rejection the offer waits for the junta, whatever the hours.
		if (o.estado === 'pendente' && o.so_manual) {
			li.appendChild(el('p', { class: 'anpa-colab-usos', text: __( 'Esta oferta non se aproba soa: ten que aprobala a xunta.', 'anpa-socios' ) }));
		}
		// Uses applied at the till (counts only, never who).
		if (o.estado === 'aprobada' || (parseInt(o.usos, 10) || 0) > 0) {
			li.appendChild(el('p', {
				class: 'anpa-colab-usos',
				/* translators: 1: uses in total, 2: uses in the last 30 days */
				text: sprintf( __( 'Usos: %1$s en total · %2$s nos últimos 30 días', 'anpa-socios' ), String(parseInt(o.usos, 10) || 0), String(parseInt(o.usos_mes, 10) || 0) ),
			}));
		}
		if (o.motivo) {
			li.appendChild(el('p', { class: 'anpa-colab-motivo' }, [
				el('strong', { text: __( 'Motivo:', 'anpa-socios' ) + ' ' }),
				String(o.motivo),
			]));
		}

		// 1.120.0: changes to an offer in force wait for the junta; the approved
		// version keeps showing meanwhile.
		var cambios = o.estado === 'aprobada' && o.cambios ? o.cambios : null;
		if (cambios) {
			li.appendChild(bloqueCambios(o, cambios));
		}

		var accions = el('div', { class: 'anpa-colab-accions' });
		// A withdrawn offer is not edited back to life here: that would skip the
		// limit of offers, which the server only checks on creation.
		if (o.estado !== 'retirada') {
			accions.appendChild(boton(__( 'Editar', 'anpa-socios' ), 'secundario', function () {
				abrirAsistente(o);
			}, { attrs: { 'aria-label': sprintf( /* translators: %s: offer title */ __( 'Editar «%s»', 'anpa-socios' ), o.titulo || '' ) } }));
			accions.appendChild(boton(__( 'Retirar', 'anpa-socios' ), 'perigo', function () {
				retirar(o);
			}, { attrs: { 'aria-label': sprintf( /* translators: %s: offer title */ __( 'Retirar «%s»', 'anpa-socios' ), o.titulo || '' ) } }));
		}
		if (accions.firstChild) { li.appendChild(accions); }
		return li;
	}

	/** 1.120.0: the ANPA contact (email and, when there is one, phone) as text nodes. */
	function contactoAnpa() {
		var c = (panel && panel.contacto_anpa) || {};
		var email = String(c.email || contacto || '');
		var tel = String(c.telefono || '');
		if (!email && !tel) { return null; }
		return el('p', { class: 'anpa-colab-cambios-contacto' }, [
			el('strong', { text: __( 'Se precisas falar coa ANPA:', 'anpa-socios' ) + ' ' }),
			email ? email : null,
			email && tel ? ' · ' : null,
			/* translators: %s: ANPA contact phone */
			tel ? sprintf( __( 'teléfono %s', 'anpa-socios' ), tel ) : null,
		]);
	}

	/** 1.120.0: the box of the changes of an offer in force. */
	function bloqueCambios(o, cambios) {
		var campos = cambios.campos || {};
		var caixa = el('div', { class: 'anpa-colab-cambios' + (cambios.pendente ? '' : ' anpa-colab-cambios--rexeitados') });
		if (cambios.pendente) {
			caixa.appendChild(el('p', { class: 'anpa-colab-cambios-titulo' }, [
				el('strong', { text: __( 'Tes cambios pendentes de revisión.', 'anpa-socios' ) }),
				' ',
				__( 'Mentres a xunta non os revisa, as familias seguen vendo a versión aprobada que tes enriba.', 'anpa-socios' ),
			]));
		} else {
			caixa.appendChild(el('p', { class: 'anpa-colab-cambios-titulo' }, [
				el('strong', { text: __( 'A xunta non aprobou os teus últimos cambios.', 'anpa-socios' ) }),
				' ',
				__( 'Segue publicada a versión aprobada.', 'anpa-socios' ),
			]));
			if (cambios.motivo) {
				caixa.appendChild(el('p', { class: 'anpa-colab-motivo' }, [
					el('strong', { text: __( 'Motivo:', 'anpa-socios' ) + ' ' }),
					String(cambios.motivo),
				]));
			}
		}
		var novo = el('div', { class: 'anpa-colab-cambios-novo' }, [
			el('p', { class: 'anpa-colab-cambios-etiqueta', text: __( 'Versión nova:', 'anpa-socios' ) }),
			el('h5', { class: 'anpa-colab-tarxeta-titulo', text: String(campos.titulo || '') }),
			campos.desconto ? el('p', { class: 'anpa-colab-tarxeta-vantaxe', text: String(campos.desconto) }) : null,
			campos.descricion ? el('p', { class: 'anpa-colab-texto', text: String(campos.descricion) }) : null,
			campos.condicions ? el('p', { class: 'anpa-colab-condicions', text: String(campos.condicions) }) : null,
		]);
		caixa.appendChild(novo);
		if (cambios.pendente) {
			caixa.appendChild(el('p', { class: 'anpa-colab-axuda', text: __( 'Se prefires que a versión antiga deixe de verse xa, retíraa: a vantaxe queda sen publicar mentres a xunta revisa os cambios. Ou descarta os cambios e segue a versión aprobada.', 'anpa-socios' ) }));
			var id = encodeURIComponent(String(parseInt(o.id, 10)));
			caixa.appendChild(el('div', { class: 'anpa-colab-accions' }, [
				boton(__( 'Retirar a versión antiga', 'anpa-socios' ), 'secundario', function () {
					accionCambios('POST', urls.ofertas + '/' + id + '/cambios/retirar-actual',
						__( 'A versión antiga deixará de verse na web e na caixa ata que a xunta aprobe os cambios. Seguir?', 'anpa-socios' ),
						__( 'Versión antiga retirada. Os cambios seguen pendentes de aprobación.', 'anpa-socios' ),
						__( 'Retirar a versión antiga?', 'anpa-socios' ), __( 'Retirar versión antiga', 'anpa-socios' ));
				}, { attrs: { 'aria-label': sprintf( /* translators: %s: offer title */ __( 'Retirar a versión antiga de «%s»', 'anpa-socios' ), o.titulo || '' ) } }),
				boton(__( 'Descartar os cambios', 'anpa-socios' ), 'ligazon', function () {
					accionCambios('DELETE', urls.ofertas + '/' + id + '/cambios',
						__( 'Seguro que queres descartar os cambios? A web seguirá amosando os datos aprobados.', 'anpa-socios' ),
						__( 'Cambios descartados.', 'anpa-socios' ),
						__( 'Descartar os cambios?', 'anpa-socios' ), __( 'Descartar cambios', 'anpa-socios' ));
				}, { attrs: { 'aria-label': sprintf( /* translators: %s: offer title */ __( 'Descartar os cambios de «%s»', 'anpa-socios' ), o.titulo || '' ) } }),
			]));
		}
		var ct = contactoAnpa();
		if (ct) { caixa.appendChild(ct); }
		return caixa;
	}

	/** 1.120.0: one call on the changes of an offer in force, after a confirmation. */
	async function accionCambios(metodo, url, pregunta, feito, titulo, aceptar) {
		if (busyDepth > 0) { return; }
		if (!(await window.AnpaConfirmar.abrir({ titulo: titulo, texto: pregunta, aceptar: aceptar, perigo: true }))) { return; }
		var res = await api(metodo, url, metodo === 'POST' ? {} : undefined, true);
		if (!res) { return; }
		if (!esPanel(res)) {
			showMessage(errorMessage(res), 'error');
			return;
		}
		panel = res.data;
		renderPanel(true);
		showMessage(feito, 'success');
	}

	async function retirar(o) {
		if (busyDepth > 0) { return; }
		/* translators: %s: offer title */
		if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Retirar a oferta?', 'anpa-socios' ), texto: sprintf( __( 'Seguro que queres retirar a oferta «%s»? Deixará de verse na web e de poder usarse.', 'anpa-socios' ), o.titulo || '' ), aceptar: __( 'Retirar oferta', 'anpa-socios' ), perigo: true }))) {
			return;
		}
		var res = await api('POST', urls.ofertas + '/' + encodeURIComponent(String(parseInt(o.id, 10))) + '/retirar', {}, true);
		if (!res) { return; }
		if (!esPanel(res)) {
			showMessage(errorMessage(res), 'error');
			return;
		}
		panel = res.data;
		renderPanel(true);
		showMessage(__( 'Oferta retirada.', 'anpa-socios' ), 'success');
	}

	/* ── c2b. «A túa colaboración» (1.109.0) ───────────────────────── */

	/** Today on this device as YYYY-MM-DD (only the `min` of the date; the server decides). */
	function hoxe() {
		var d = new Date();
		return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
	}

	/** The end date of the collaboration ('' = no end date). */
	function colaboraAta() {
		var a = String((panel && panel.comercio && panel.comercio.colabora_ata) || '');
		return dataValida(a) ? a : '';
	}

	/** «Sen data de fin» / «Ata o …»: the server's words when it sends them. */
	function textoColaboracion() {
		var t = linha(panel && panel.comercio && panel.comercio.colaboracion_texto);
		if (t) { return t; }
		var a = colaboraAta();
		/* translators: %s: last day of the collaboration */
		return a ? sprintf( __( 'Ata o %s', 'anpa-socios' ), formatarData(a) ) : __( 'Sen data de fin', 'anpa-socios' );
	}

	function seccionColaboracion() {
		var ata = colaboraAta();
		var sec = el('section', { class: 'anpa-colab-seccion anpa-colab-colaboracion' });
		var cab = cabeceira('h3', __( 'A túa colaboración', 'anpa-socios' ));
		sec.appendChild(cab);
		sec.appendChild(el('p', { class: 'anpa-colab-colaboracion-estado' }, [
			el('strong', { text: __( 'Colaboras coa ANPA:', 'anpa-socios' ) + ' ' }),
			textoColaboracion(),
		]));

		// The end date: optional; the last day is included.
		var cAta = campo({
			name: 'ata',
			type: 'date',
			label: __( 'Colaborar ata', 'anpa-socios' ),
			optional: true,
			hint: __( 'Baleiro quere dicir sen data de fin. Ese día é o último: despois o teu comercio sae da Rede só.', 'anpa-socios' ),
			value: ata,
			counter: false,
			attrs: { min: hoxe() },
		});
		cAta.input.addEventListener('input', function () { marcarErro(cAta, ''); });
		var accionsData = el('div', { class: 'anpa-colab-accions' }, [
			el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--secundario', text: __( 'Gardar', 'anpa-socios' ) }),
			ata ? boton(__( 'Quitar a data de fin', 'anpa-socios' ), 'ligazon', function () {
				cAta.input.value = '';
				gardarColaboracion(cAta, '');
			}) : null,
		]);
		var form = el('form', { class: 'anpa-colab-form anpa-colab-colaboracion-form', noValidate: true }, [cAta.wrap, accionsData]);
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			gardarColaboracion(cAta, linha(cAta.input.value));
		});
		sec.appendChild(form);

		// 1.109.0: the course-start email, saved as soon as it changes.
		if (urls.correoCurso) { sec.appendChild(campoCorreoCurso()); }

		// Leaving the network: apart, and only after an inline confirmation.
		var confId = novoId('baixa');
		var zona = el('div', { class: 'anpa-colab-baixa' });
		zona.appendChild(el('h4', { text: __( 'Darse de baixa da Rede', 'anpa-socios' ) }));
		var abrir = boton(__( 'Darse de baixa da Rede', 'anpa-socios' ), 'perigo', null, { attrs: { 'aria-expanded': 'false', 'aria-controls': confId } });
		var texto = el('p', {
			id: confId + '-texto',
			class: 'anpa-colab-baixa-texto',
			text: __( 'As túas vantaxes deixarán de estar dispoñibles para as familias. Podes volver cando queiras escribindo á ANPA.', 'anpa-socios' ),
			attrs: { tabindex: '-1' },
		});
		var cancelar = boton(__( 'Cancelar', 'anpa-socios' ), 'secundario', function () {
			confirmacion.hidden = true;
			abrir.hidden = false;
			abrir.setAttribute('aria-expanded', 'false');
			enfocar(abrir);
		});
		var si = boton(__( 'Si, darme de baixa', 'anpa-socios' ), 'perigo', function () { darseDeBaixa(); });
		var confirmacion = el('div', {
			id: confId,
			class: 'anpa-colab-baixa-confirmar',
			hidden: true,
			attrs: { role: 'group', 'aria-labelledby': confId + '-texto' },
		}, [texto, el('div', { class: 'anpa-colab-accions' }, [si, cancelar])]);
		abrir.addEventListener('click', function () {
			if (busyDepth > 0) { return; }
			confirmacion.hidden = false;
			abrir.hidden = true;
			abrir.setAttribute('aria-expanded', 'true');
			enfocar(texto);
		});
		zona.appendChild(abrir);
		zona.appendChild(confirmacion);
		sec.appendChild(zona);
		return sec;
	}

	/** 1.109.0: whether the shop gets the course-start email (missing = yes). */
	function recibeCorreoCurso() {
		return !(panel && panel.comercio && panel.comercio.correo_curso === false);
	}

	/**
	 * 1.121.0: whether an Instagram typed by the shop looks like a profile
	 * (twin of ANPA_Socios_Colab::instagram(); the server has the last word).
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

	/** 1.121.0: the labels of the switches to show a contact datum to the families. */
	function etiquetasPublicar() {
		return {
			publicar_telefono: __( 'Amosar o teléfono ás familias', 'anpa-socios' ),
			publicar_enderezo: __( 'Amosar o enderezo ás familias', 'anpa-socios' ),
			publicar_email: __( 'Amosar o correo ás familias', 'anpa-socios' ),
		};
	}

	/** 1.121.0: the three switches, saved on change (not reviewed by the junta). */
	function campoPublicar() {
		var c = (panel && panel.comercio) || {};
		var et = etiquetasPublicar();
		var id = novoId('publicar');
		var caixas = PUBLICAR.map(function (k) {
			var idk = id + '-' + k;
			var input = el('input', { type: 'checkbox', id: idk, name: k, checked: c[k] === true });
			input.addEventListener('change', function () { gardarPublicar(input, k); });
			return el('label', { class: 'anpa-colab-check', attrs: { for: idk } }, [input, el('span', { text: et[k] })]);
		});
		return el('fieldset', { class: 'anpa-colab-campo anpa-colab-publicar', attrs: { 'aria-describedby': id + '-axuda' } }, [
			el('legend', { text: __( 'Que ven as familias', 'anpa-socios' ) }),
		].concat(caixas, [
			el('p', { class: 'anpa-colab-axuda', id: id + '-axuda', text: __( 'Vense no botón de contacto do teu comercio, na páxina de establecementos e no carné. Gárdase ao momento, sen revisión da xunta. A web e o Instagram vense sempre que os teñas.', 'anpa-socios' ) }),
		]));
	}

	/** 1.121.0: saves one switch; on failure the box goes back. */
	async function gardarPublicar(input, k) {
		var valor = !!input.checked;
		if (busyDepth > 0) {
			input.checked = !valor;
			return;
		}
		input.disabled = true;
		var corpo = {};
		corpo[k] = valor;
		var res;
		try {
			res = await api('POST', urls.publicar, corpo, true);
		} finally {
			input.disabled = false;
		}
		if (!res) {
			if (input.isConnected) { input.checked = !valor; }
			return;
		}
		if (!esPanel(res)) {
			input.checked = !valor;
			showMessage(errorMessage(res), 'error');
			enfocar(input);
			return;
		}
		panel = res.data;
		input.checked = !!(panel.comercio && panel.comercio[k] === true);
		showMessage(input.checked
			/* translators: %s: «Amosar o teléfono ás familias»… */
			? sprintf( __( 'Gardado: «%s» activado.', 'anpa-socios' ), etiquetasPublicar()[k] )
			: sprintf( __( 'Gardado: «%s» desactivado.', 'anpa-socios' ), etiquetasPublicar()[k] ), 'success');
	}

	/** 1.109.0: «Recibir o correo de comezo de curso», saved on change. */
	function campoCorreoCurso() {
		var id = novoId('correo-curso');
		var input = el('input', { type: 'checkbox', id: id, name: 'correo_curso', checked: recibeCorreoCurso(), attrs: { 'aria-describedby': id + '-axuda' } });
		input.addEventListener('change', function () { gardarCorreoCurso(input); });
		return el('div', { class: 'anpa-colab-campo anpa-colab-correo-curso' }, [
			el('label', { class: 'anpa-colab-check', attrs: { for: id } }, [input, el('span', { text: __( 'Recibir o correo de comezo de curso', 'anpa-socios' ) })]),
			el('p', { class: 'anpa-colab-axuda', id: id + '-axuda', text: __( 'A ANPA envíao unha vez ao ano, cando comeza o curso, para lembrarche as túas vantaxes e convidarte a crear outras novas.', 'anpa-socios' ) }),
		]);
	}

	/** 1.109.0: saves the course-start email choice; on failure the box goes back. */
	async function gardarCorreoCurso(input) {
		var recibir = !!input.checked;
		if (busyDepth > 0) {
			input.checked = !recibir;
			return;
		}
		input.disabled = true;
		var res;
		try {
			res = await api('POST', urls.correoCurso, { recibir: recibir }, true);
		} finally {
			input.disabled = false;
		}
		if (!res) {
			// Network error (already reported) or the session ended.
			if (input.isConnected) { input.checked = !recibir; }
			return;
		}
		if (!esPanel(res)) {
			input.checked = !recibir;
			showMessage(errorMessage(res), 'error');
			enfocar(input);
			return;
		}
		panel = res.data;
		input.checked = recibeCorreoCurso();
		showMessage(input.checked
			? __( 'Gardado. Recibirás o correo de comezo de curso.', 'anpa-socios' )
			: __( 'Gardado. Non recibirás o correo de comezo de curso.', 'anpa-socios' ), 'success');
	}

	/** Saves the end date ('' = no end date) and shows the panel again. */
	async function gardarColaboracion(c, ata) {
		if (busyDepth > 0) { return; }
		if (ata && !dataValida(ata)) {
			marcarErro(c, __( 'Escribe unha data válida ou déixao baleiro.', 'anpa-socios' ));
			enfocar(c.input);
			return;
		}
		if (ata === colaboraAta()) {
			showMessage(__( 'Non cambiaches a data.', 'anpa-socios' ), 'info');
			return;
		}
		marcarErro(c, '');
		var res = await api('POST', urls.colaboracion, { ata: ata }, true);
		if (!res) { return; }
		if (!esPanel(res)) {
			var f = res.data && res.data.data && res.data.data.fields;
			if (res.status === 400 && f && typeof f === 'object' && typeof f.ata === 'string') {
				marcarErro(c, f.ata);
				enfocar(c.input);
			}
			showMessage(errorMessage(res), 'error');
			return;
		}
		panel = res.data;
		renderPanel(false);
		enfocar(vista.querySelector('.anpa-colab-colaboracion .anpa-colab-cabeceira'));
		showMessage(ata
			/* translators: %s: last day of the collaboration */
			? sprintf( __( 'Gardado. Colaboras ata o %s; ao día seguinte o teu comercio sae da Rede só.', 'anpa-socios' ), formatarData(ata) )
			: __( 'Gardado. A túa colaboración non ten data de fin.', 'anpa-socios' ), 'success');
	}

	/** The shop leaves the network: the session is over afterwards. */
	async function darseDeBaixa() {
		if (busyDepth > 0) { return; }
		var res = await api('POST', urls.baixa, { confirmo: true }, true);
		if (!res) { return; }
		if (!res.ok || !res.data || res.data.baixa !== true) {
			showMessage(errorMessage(res), 'error');
			return;
		}
		sessionEnded(contacto
			/* translators: %s: ANPA contact email */
			? sprintf( __( 'Déchete de baixa da Rede de colaboradores: as túas vantaxes xa non están dispoñibles. Grazas por colaborar! Se queres volver, escribe a %s.', 'anpa-socios' ), contacto )
			: __( 'Déchete de baixa da Rede de colaboradores: as túas vantaxes xa non están dispoñibles. Grazas por colaborar! Se queres volver, escribe á ANPA.', 'anpa-socios' ), 'success');
	}

	/* ── c4. «O teu distintivo» (1.115.0) ────────────────────────────── */

	/**
	 * The «Establecemento colaborador» badge to print and show in the shop
	 * (A5 and 12 × 12 cm sticker: PNG, SVG, print), drawn by the shared
	 * engine. Nothing without the engine or its configuration.
	 */
	function seccionDistintivo() {
		var motor = window.AnpaColabDistintivo;
		var t = distintivo && distintivo.textos;
		if (!motor || typeof motor.montar !== 'function' || !t || !urlSegura(distintivo.url)) { return null; }
		var sec = el('section', { class: 'anpa-colab-seccion anpa-colab-distintivo' });
		sec.appendChild(el('h3', { text: String(t.bloque_titulo || '') }));
		if (t.bloque_axuda) { sec.appendChild(el('p', { class: 'anpa-colab-axuda', text: String(t.bloque_axuda) })); }
		var host = el('div', { class: 'anpa-colab-distintivo-formatos' });
		sec.appendChild(host);
		try {
			if (!motor.montar(host, distintivo)) { return null; }
		} catch (_) {
			return null;
		}
		// 1.118.0: the counter sheet «Como comprobar o carné» for the shop's staff.
		var folla = distintivo.mostrador;
		var tf = folla && folla.textos;
		if (tf && typeof motor.montarPeza === 'function') {
			var titulo = el('h4', { text: String(tf.mostrador_titulo || '') });
			var axuda = tf.bloque_axuda ? el('p', { class: 'anpa-colab-axuda', text: String(tf.bloque_axuda) }) : null;
			var hostFolla = el('div', { class: 'anpa-colab-distintivo-mostrador' });
			sec.appendChild(titulo);
			if (axuda) { sec.appendChild(axuda); }
			sec.appendChild(hostFolla);
			var montada = false;
			try { montada = motor.montarPeza(hostFolla, folla, 'mostrador'); } catch (_) { montada = false; }
			if (!montada) {
				[titulo, axuda, hostFolla].forEach(function (x) { if (x && x.parentNode) { x.parentNode.removeChild(x); } });
			}
		}
		return sec;
	}

	/* ── c3. The shop's till QR ────────────────────────────────────── */

	function seccionQr() {
		var c = panel.comercio || {};
		var caixa = panel.caixa || {};
		var sec = el('section', { class: 'anpa-colab-seccion anpa-colab-qr-comercio' });
		sec.appendChild(el('h3', { text: __( 'O QR do meu comercio', 'anpa-socios' ) }));
		sec.appendChild(el('p', { class: 'anpa-colab-aviso anpa-colab-aviso--perigo' }, [
			el('strong', { text: __( 'Este QR é a clave do teu comercio.', 'anpa-socios' ) + ' ' }),
			__( 'Con el calquera pode aplicar ofertas no teu nome. Non o poñas á vista do público (nin no mostrador nin no escaparate) e gárdao como unha chave.', 'anpa-socios' ),
		]));
		var horasCaixa = parseInt(panel.caixa_horas, 10);
		if (!(horasCaixa > 0)) { horasCaixa = 12; }
		sec.appendChild(el('div', { class: 'anpa-colab-caixa-modos' }, [
			el('p', {}, [
				el('strong', { text: __( 'Vantaxes sen límite:', 'anpa-socios' ) }),
				' ',
				__( 'escanea o carné da familia coa cámara do móbil, mira que pon «Familia socia válida» e aplica o desconto. Non hai que rexistrar nada.', 'anpa-socios' ),
			]),
			el('p', {}, [
				el('strong', { text: __( 'Vantaxes con límite de usos:', 'anpa-socios' ) }),
				' ',
				/* translators: %d: hours the till stays open on that device */
				sprintf( __( 'abre a caixa con este QR unha vez (queda aberta %d horas nese dispositivo), escanea o carné e preme «Aplicar».', 'anpa-socios' ), horasCaixa ),
			]),
		]));

		var canvas = canvasQr(caixa.qr || '', [c.nome || '', __( 'QR de caixa · uso interno, non o expoñas', 'anpa-socios' )]);
		if (!canvas) {
			sec.appendChild(el('p', {
				class: 'anpa-colab-aviso',
				text: caixa.qr
					? __( 'Non se puido debuxar o QR neste navegador.', 'anpa-socios' )
					: __( 'Aínda non hai páxina de caixa na web. Avisa á xunta directiva.', 'anpa-socios' ),
			}));
		} else {
			canvas.setAttribute('role', 'img');
			canvas.setAttribute('aria-label', __( 'QR de caixa do teu comercio', 'anpa-socios' ));
			var marco = el('div', { class: 'anpa-colab-qr-marco' }, [canvas]);
			sec.appendChild(marco);
			sec.appendChild(el('div', { class: 'anpa-colab-accions' }, [
				boton(__( 'Imprimir', 'anpa-socios' ), 'secundario', function () { imprimirSo(marco); }),
				boton(__( 'Descargar', 'anpa-socios' ), 'secundario', function () { descargarCanvas(canvas, 'qr-caixa-comercio.png'); }),
				boton(__( 'Renovar QR', 'anpa-socios' ), 'perigo', renovarQr),
			]));
		}
		if (caixa.clave) {
			var clave = String(caixa.clave).replace(/(.{4})(?=.)/g, '$1-');
			sec.appendChild(el('details', { class: 'anpa-colab-clave' }, [
				el('summary', { text: __( 'Ver a clave en texto (se non podes escanear)', 'anpa-socios' ) }),
				el('p', { class: 'anpa-colab-axuda', text: __( 'Escríbea na páxina de caixa. É secreta coma o QR.', 'anpa-socios' ) }),
				el('p', { class: 'anpa-colab-clave-texto', text: clave }),
			]));
		}
		var paxina = urlSegura(caixa.url || root.dataset.caixaPaxina || '');
		if (paxina) {
			sec.appendChild(el('p', {}, [
				el('a', { href: paxina, class: 'anpa-colab-ligazon', text: __( 'Abrir a páxina de caixa', 'anpa-socios' ) }),
			]));
		}
		return sec;
	}

	async function renovarQr() {
		if (busyDepth > 0) { return; }
		if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Renovar o QR?', 'anpa-socios' ), texto: __( 'Se renovas o QR, o actual deixa de funcionar e terás que escanear o novo en todos os dispositivos da caixa. Renovalo agora?', 'anpa-socios' ), aceptar: __( 'Renovar QR', 'anpa-socios' ), perigo: true }))) {
			return;
		}
		var res = await api('POST', urls.qr, {}, true);
		if (!res) { return; }
		if (!esPanel(res)) {
			showMessage(errorMessage(res), 'error');
			return;
		}
		panel = res.data;
		renderPanel(true);
		showMessage(__( 'QR renovado. O anterior xa non funciona: escanea o novo nos dispositivos da caixa.', 'anpa-socios' ), 'success');
	}

	/* ── d. Offer form (one screen: type, value, title, description) ─ */

	/** The order fields are checked and focused in (server keys included). */
	var CAMPOS_OFERTA = ['tipo', 'valor', 'desconto', 'titulo', 'descricion', 'valida_dende', 'valida_ata', 'usos_periodo', 'usos_familia', 'acumulable', 'condicions', 'imaxe'];
	/** Fields inside «Máis opcións». */
	var CAMPOS_MAIS = ['valida_dende', 'valida_ata', 'usos_periodo', 'usos_familia', 'acumulable', 'condicions', 'imaxe'];

	function abrirAsistente(o) {
		showMessage('', 'info');
		var usos = o ? parseInt(o.usos_familia, 10) : 0;
		usos = isNaN(usos) || usos < 0 ? 0 : usos;
		var modo = usos <= 0 ? 'sen' : (o.usos_periodo === 'dia' ? 'dia' : 'total');
		var tipo = o && TIPOS.indexOf(o.tipo) >= 0 ? o.tipo : (o ? 'outra' : 'porcentaxe');
		var n = o ? parseFloat(o.valor) : NaN;
		var v = {
			tipo: tipo,
			valor: o && tipoConValor(tipo) && n > 0 ? formatarNumero(n) : '',
			desconto: o && !tipoConValor(tipo) ? (o.desconto || '') : '',
			titulo: o ? (o.titulo || '') : '',
			descricion: o ? (o.descricion || '') : '',
			condicions: o ? (o.condicions || '') : '',
			valida_dende: o && !dataBaleira(o.valida_dende) ? o.valida_dende : '',
			valida_ata: o && !dataBaleira(o.valida_ata) ? o.valida_ata : '',
			acumulable: !!(o && o.acumulable),
			usos_modo: modo,
			// The number of the «in total» choice (1 until one is typed).
			usos_familia: modo === 'total' ? usos : 1,
		};
		asistente = {
			id: o ? parseInt(o.id, 10) : 0,
			estado: o ? o.estado : '',
			erros: {},
			imaxeActual: o ? (o.imaxe_url || '') : '',
			imaxeNova: null,
			quitarImaxe: false,
			// An offer that already uses the advanced fields opens with them shown.
			mais: !!(v.valida_dende || v.valida_ata || v.usos_modo !== 'sen' || v.acumulable || v.condicions || (o && o.imaxe_url)),
			v: v,
		};
		renderAsistente();
	}

	function valores() {
		var v = asistente.v;
		var conValor = tipoConValor(v.tipo);
		var n = lerNumero(v.valor);
		return {
			tipo: v.tipo,
			// A number when it reads as one; otherwise the raw text, so the server says why.
			valor: conValor ? (isNaN(n) ? String(v.valor || '').trim() : n) : 0,
			desconto: conValor ? '' : linha(v.desconto),
			titulo: linha(v.titulo),
			descricion: parrafo(v.descricion),
			condicions: parrafo(v.condicions),
			valida_dende: String(v.valida_dende || '').trim(),
			valida_ata: String(v.valida_ata || '').trim(),
			acumulable: !!v.acumulable,
			usos_familia: v.usos_modo === 'sen' ? 0 : (v.usos_modo === 'dia' ? 1 : (parseInt(v.usos_familia, 10) || 0)),
			usos_periodo: v.usos_modo === 'dia' ? 'dia' : 'total',
		};
	}

	/** Same rules as the server's offer cleaning; the server checks again. */
	function validar() {
		var d = valores();
		var e = {};
		var maxD = maxDescricion();
		if (TIPOS.indexOf(d.tipo) < 0) {
			e.tipo = __( 'Escolle o tipo de vantaxe.', 'anpa-socios' );
		} else if (tipoConValor(d.tipo)) {
			var bruto = String(asistente.v.valor || '').trim();
			if (bruto === '') {
				e.valor = d.tipo === 'prezo' ? __( 'Escribe o prezo especial.', 'anpa-socios' ) : __( 'Escribe a cantidade do desconto.', 'anpa-socios' );
			} else if (typeof d.valor !== 'number') {
				e.valor = __( 'Escribe só un número (por exemplo 10 ou 7,5).', 'anpa-socios' );
			} else if (d.valor <= 0) {
				e.valor = __( 'Ten que ser maior que 0.', 'anpa-socios' );
			} else if (d.tipo === 'porcentaxe' && d.valor > 100) {
				e.valor = __( 'Unha porcentaxe non pode pasar de 100.', 'anpa-socios' );
			}
		} else if (d.desconto === '') {
			e.desconto = d.tipo === 'agasallo'
				? __( 'Conta que agasallo dás (por exemplo «Unha bolsa de regalo»).', 'anpa-socios' )
				: __( 'Conta que vantaxe ofreces (por exemplo «2x1 en cafés»).', 'anpa-socios' );
		} else if (lonxitude(d.desconto) > LIMITES.desconto) {
			e.desconto = __( 'Pode ter como moito 60 caracteres.', 'anpa-socios' );
		}
		var nt = lonxitude(d.titulo);
		if (nt < 5) {
			e.titulo = __( 'Escribe un título de polo menos 5 caracteres.', 'anpa-socios' );
		} else if (nt > LIMITES.titulo) {
			e.titulo = __( 'O título pode ter como moito 80 caracteres.', 'anpa-socios' );
		}
		var nd = lonxitude(d.descricion);
		if (nd < 10) {
			e.descricion = __( 'Describe a oferta (polo menos 10 caracteres).', 'anpa-socios' );
		} else if (nd > maxD) {
			/* translators: %d: maximum characters */
			e.descricion = sprintf( __( 'A descrición pode ter como moito %d caracteres.', 'anpa-socios' ), maxD );
		}
		if (lonxitude(d.condicions) > LIMITES.condicions) {
			e.condicions = __( 'As condicións poden ter como moito 400 caracteres.', 'anpa-socios' );
		}
		['valida_dende', 'valida_ata'].forEach(function (k) {
			if (d[k] !== '' && !dataValida(d[k])) {
				e[k] = __( 'A data non é válida.', 'anpa-socios' );
			}
		});
		if (!e.valida_dende && !e.valida_ata && d.valida_dende && d.valida_ata && d.valida_ata < d.valida_dende) {
			e.valida_ata = __( 'A data final non pode ser anterior á inicial.', 'anpa-socios' );
		}
		if (USOS_MODOS.indexOf(asistente.v.usos_modo) < 0) {
			e.usos_periodo = __( 'Escolle o límite de usos.', 'anpa-socios' );
		} else if (asistente.v.usos_modo === 'total' && (!/^\s*\d{1,2}\s*$/.test(String(asistente.v.usos_familia)) || d.usos_familia < 1 || d.usos_familia > 99)) {
			e.usos_familia = __( 'Escribe un número de usos de 1 a 99.', 'anpa-socios' );
		}
		return e;
	}

	function renderAsistente(focusField) {
		var a = asistente;
		limparVista();
		var editando = a.id > 0;
		var h = cabeceira('h2', editando ? __( 'Editar oferta', 'anpa-socios' ) : __( 'Nova oferta', 'anpa-socios' ));
		var corpo = el('div', { class: 'anpa-colab-paso-corpo' });
		var campos = {};
		corpo.appendChild(el('p', { class: 'anpa-colab-intro', text: __( 'Escolle o tipo de vantaxe, a cantidade e un título. O resto é opcional.', 'anpa-socios' ) }));

		function limparErro(nome, c) {
			if (a.erros[nome]) {
				delete a.erros[nome];
				marcarErro(c, '');
			}
		}
		function engadirCampo(opts, destino) {
			opts.value = a.v[opts.name];
			var c = campo(opts);
			c.input.addEventListener('input', function () {
				a.v[opts.name] = c.input.value;
				limparErro(opts.name, c);
			});
			if (a.erros[opts.name]) { marcarErro(c, a.erros[opts.name]); }
			campos[opts.name] = c;
			(destino || corpo).appendChild(c.wrap);
			return c;
		}

		// Type of advantage.
		var cTipo = campoSelect({
			name: 'tipo',
			label: __( 'Tipo de vantaxe', 'anpa-socios' ),
			value: a.v.tipo,
			opcions: tiposOferta(),
		});
		if (a.erros.tipo) { marcarErro(cTipo, a.erros.tipo); }
		campos.tipo = cTipo;
		corpo.appendChild(cTipo.wrap);

		// The amount (with a % / € suffix) or, for a gift or other advantage, a short text.
		var cValor = engadirCampo({
			name: 'valor',
			label: '',
			placeholder: '10',
			counter: false,
			attrs: { inputmode: 'decimal', autocomplete: 'off', maxlength: '9' },
		});
		cValor.wrap.classList.add('anpa-colab-campo--valor');
		var sufixo = el('span', { class: 'anpa-colab-sufixo', attrs: { 'aria-hidden': 'true' } });
		var grupo = el('span', { class: 'anpa-colab-valor-grupo' });
		cValor.input.parentNode.insertBefore(grupo, cValor.input);
		grupo.appendChild(cValor.input);
		grupo.appendChild(sufixo);
		var etiquetaValor = cValor.wrap.querySelector('label');

		var cDesconto = engadirCampo({
			name: 'desconto',
			label: __( 'Que ofreces', 'anpa-socios' ),
			hint: __( 'Unha vantaxe curta, por exemplo «Unha bolsa de regalo» ou «2x1 en cafés».', 'anpa-socios' ),
			max: LIMITES.desconto,
		});

		// Live preview of how the advantage will read.
		var previaTexto = el('span', { class: 'anpa-colab-desconto' });
		var previaBaleira = el('span', { class: 'anpa-colab-axuda', text: __( 'Escribe a cantidade ou a vantaxe para ver como queda.', 'anpa-socios' ) });
		var previa = el('p', { class: 'anpa-colab-vantaxe-previa', attrs: { 'aria-live': 'polite' } }, [
			el('span', { class: 'anpa-colab-vantaxe-previa-etiqueta', text: __( 'Así se lerá:', 'anpa-socios' ) + ' ' }),
			previaTexto,
			previaBaleira,
		]);
		corpo.appendChild(previa);

		function actualizarPrevia() {
			var t = textoVantaxe(a.v.tipo, a.v.valor, a.v.desconto);
			previaTexto.textContent = t;
			previaTexto.hidden = !t;
			previaBaleira.hidden = !!t;
		}
		function actualizarTipo() {
			var conValor = tipoConValor(a.v.tipo);
			cValor.wrap.hidden = !conValor;
			cDesconto.wrap.hidden = conValor;
			sufixo.textContent = a.v.tipo === 'porcentaxe' ? '%' : '€';
			etiquetaValor.textContent = a.v.tipo === 'porcentaxe'
				? __( 'Desconto (en %)', 'anpa-socios' )
				: (a.v.tipo === 'euros' ? __( 'Desconto (en euros)', 'anpa-socios' ) : __( 'Prezo especial para as familias (en euros)', 'anpa-socios' ));
			cValor.input.placeholder = a.v.tipo === 'prezo' ? '12' : (a.v.tipo === 'euros' ? '5' : '10');
			actualizarPrevia();
		}
		cTipo.input.addEventListener('change', function () {
			a.v.tipo = cTipo.input.value;
			limparErro('tipo', cTipo);
			actualizarTipo();
		});
		cValor.input.addEventListener('input', actualizarPrevia);
		cDesconto.input.addEventListener('input', actualizarPrevia);
		actualizarTipo();

		engadirCampo({
			name: 'titulo',
			label: __( 'Título da oferta', 'anpa-socios' ),
			hint: __( 'Entre 5 e 80 caracteres.', 'anpa-socios' ),
			placeholder: __( 'Por exemplo: 10 % en toda a tenda', 'anpa-socios' ),
			max: LIMITES.titulo,
			min: 5,
		});
		var maxD = maxDescricion();
		engadirCampo({
			name: 'descricion',
			label: __( 'Descrición curta', 'anpa-socios' ),
			/* translators: %d: maximum characters */
			hint: sprintf( __( 'Que se ofrece, en poucas liñas (entre 10 e %d caracteres).', 'anpa-socios' ), maxD ),
			multiline: true,
			rows: 3,
			max: maxD,
			min: 10,
		});

		// Everything else, folded.
		var mais = el('div', { class: 'anpa-colab-mais-corpo' });
		var detalles = el('details', { class: 'anpa-colab-mais' }, [
			el('summary', {}, [
				el('span', { class: 'anpa-colab-mais-titulo', text: __( 'Máis opcións', 'anpa-socios' ) }),
				' ',
				el('span', { class: 'anpa-colab-mais-resumo', text: __( '(datas, usos por familia, acumulable, condicións, imaxe)', 'anpa-socios' ) }),
			]),
			mais,
		]);
		detalles.open = !!a.mais;
		detalles.addEventListener('toggle', function () { a.mais = detalles.open; });

		mais.appendChild(el('p', { class: 'anpa-colab-aviso anpa-colab-aviso--info', text: __( 'Sen datas, a vantaxe é permanente: vale desde que se aproba ata que a retires.', 'anpa-socios' ) }));
		var cDende = engadirCampo({
			name: 'valida_dende',
			type: 'date',
			label: __( 'Válida desde', 'anpa-socios' ),
			optional: true,
			hint: __( 'Baleiro: desde que se aprobe.', 'anpa-socios' ),
			placeholder: 'AAAA-MM-DD',
		}, mais);
		var cAta = engadirCampo({
			name: 'valida_ata',
			type: 'date',
			label: __( 'Válida ata', 'anpa-socios' ),
			optional: true,
			hint: __( 'Baleiro: permanente, sen data de fin.', 'anpa-socios' ),
			placeholder: 'AAAA-MM-DD',
		}, mais);
		var porMin = function () {
			if (dataValida(cDende.input.value)) { cAta.input.min = cDende.input.value; } else { cAta.input.removeAttribute('min'); }
		};
		cDende.input.addEventListener('change', porMin);
		porMin();

		// 1.106.0: no limit (the default), one use a day, or a number in total.
		var notaUsos = el('p', {
			class: 'anpa-colab-aviso anpa-colab-aviso--info',
			text: __( 'Con límite, cada uso rexístrase na caixa: abres a caixa co QR do comercio, escaneas o carné da familia e premes «Aplicar». Sen límite non hai que rexistrar nada.', 'anpa-socios' ),
		});
		var notaDia = el('p', {
			class: 'anpa-colab-aviso anpa-colab-aviso--info',
			text: __( 'Cada familia pode usala unha vez ao día. Cada uso rexístrase na caixa.', 'anpa-socios' ),
		});
		var cUsos = radios({
			name: 'usos_periodo',
			label: __( 'Cantas veces pode usala cada familia?', 'anpa-socios' ),
			value: a.v.usos_modo,
			opcions: [
				{ valor: 'sen', texto: __( 'Sen límite', 'anpa-socios' ) },
				{ valor: 'dia', texto: __( 'Un uso ao día por familia', 'anpa-socios' ) },
				{ valor: 'total', texto: __( 'Un número de usos en total', 'anpa-socios' ) },
			],
			onChange: function (v) {
				a.v.usos_modo = v;
				amosarUsos();
				limparErro('usos_periodo', cUsos);
			},
		});
		if (a.erros.usos_periodo) { marcarErro(cUsos, a.erros.usos_periodo); }
		campos.usos_periodo = cUsos;
		mais.appendChild(cUsos.wrap);
		var cNumero = engadirCampo({
			name: 'usos_familia',
			type: 'number',
			label: __( 'Cantos usos en total por familia', 'anpa-socios' ),
			hint: __( 'De 1 a 99.', 'anpa-socios' ),
			attrs: { min: '1', max: '99', step: '1', inputmode: 'numeric' },
		}, mais);
		mais.appendChild(notaDia);
		mais.appendChild(notaUsos);
		function amosarUsos() {
			cNumero.wrap.hidden = a.v.usos_modo !== 'total';
			notaDia.hidden = a.v.usos_modo !== 'dia';
			notaUsos.hidden = a.v.usos_modo !== 'total';
		}
		amosarUsos();

		var cAcum = radios({
			name: 'acumulable',
			label: __( 'Acumulable con outras ofertas', 'anpa-socios' ),
			hint: __( 'Se se pode xuntar con outras promocións ou descontos do teu comercio.', 'anpa-socios' ),
			value: a.v.acumulable ? '1' : '0',
			opcions: [
				{ valor: '0', texto: __( 'Non', 'anpa-socios' ) },
				{ valor: '1', texto: __( 'Si', 'anpa-socios' ) },
			],
			onChange: function (v) {
				a.v.acumulable = v === '1';
				limparErro('acumulable', cAcum);
			},
		});
		if (a.erros.acumulable) { marcarErro(cAcum, a.erros.acumulable); }
		campos.acumulable = cAcum;
		mais.appendChild(cAcum.wrap);

		engadirCampo({
			name: 'condicions',
			label: __( 'Condicións', 'anpa-socios' ),
			optional: true,
			hint: __( 'Exclusións, se hai que avisar antes, compra mínima…', 'anpa-socios' ),
			multiline: true,
			rows: 3,
			max: LIMITES.condicions,
		}, mais);

		var temLogo = !!urlSegura((panel && panel.comercio && panel.comercio.logo_url) || '');
		var actual = a.imaxeActual && !a.quitarImaxe ? a.imaxeActual : '';
		var cImaxe = selectorImaxe({
			name: 'imaxe',
			label: __( 'Imaxe da oferta', 'anpa-socios' ),
			optional: true,
			hint: __( 'Unha foto pequena do produto ou servizo. JPG, PNG ou WebP, ata 3 MB.', 'anpa-socios' ),
			actual: actual,
			alt: __( 'Imaxe da oferta', 'anpa-socios' ),
			textoActual: __( 'Imaxe actual.', 'anpa-socios' ),
			textoSen: temLogo
				? __( 'Se non engades imaxe, usarase o logo do teu comercio.', 'anpa-socios' )
				: __( 'Se non engades imaxe, usarase o logo do teu comercio (cando o teñas).', 'anpa-socios' ),
			onChange: function (f) {
				a.imaxeNova = f;
				if (f) { a.quitarImaxe = false; }
			},
		});
		if (a.imaxeNova && typeof a.imaxeNova !== 'string') {
			cImaxe.amosar(urlLocal(a.imaxeNova), __( 'Imaxe nova (aínda sen enviar).', 'anpa-socios' ));
		}
		if (a.erros.imaxe) { marcarErro(cImaxe, a.erros.imaxe); }
		campos.imaxe = cImaxe;
		mais.appendChild(cImaxe.wrap);
		if (a.imaxeActual || a.imaxeNova) {
			mais.appendChild(el('div', { class: 'anpa-colab-accions' }, [
				boton(__( 'Quitar a imaxe', 'anpa-socios' ), 'ligazon', function () {
					a.imaxeNova = null;
					a.quitarImaxe = !!a.imaxeActual;
					renderAsistente('imaxe');
				}),
			]));
		}
		corpo.appendChild(detalles);

		// What happens next.
		var horas = horasAprobacion();
		corpo.appendChild(el('p', {
			class: 'anpa-colab-aviso anpa-colab-aviso--info',
			text: horas > 0
				/* translators: %d: hours */
				? sprintf( __( 'A xunta directiva revisará a oferta (se ninguén a revisa, aprobarase soa en %d horas). Desde que se aproba xa vale nas tendas.', 'anpa-socios' ), horas )
				: __( 'A xunta directiva revisará a oferta. Desde que se aproba xa vale nas tendas.', 'anpa-socios' ),
		}));
		var envio = panel && panel.seguinte_envio ? textoAnuncio(panel.seguinte_envio) : '';
		if (envio) {
			corpo.appendChild(el('p', {
				class: 'anpa-colab-axuda',
				text: envio + '.',
			}));
		}
		if (editando && a.estado === 'aprobada') {
			corpo.appendChild(el('p', {
				class: 'anpa-colab-aviso',
				text: __( 'Ao gardar os cambios, as familias seguen vendo a versión aprobada ata que a xunta aprobe os cambios.', 'anpa-socios' ),
			}));
			var ctx = contactoAnpa();
			if (ctx) { corpo.appendChild(ctx); }
		}

		var enviar = el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--primario', text: editando ? __( 'Gardar os cambios', 'anpa-socios' ) : __( 'Enviar a oferta', 'anpa-socios' ) });
		var nav = el('div', { class: 'anpa-colab-accions anpa-colab-accions--asistente' }, [
			enviar,
			boton(__( 'Cancelar', 'anpa-socios' ), 'ligazon', function () {
				showMessage('', 'info');
				renderPanel(true);
			}),
		]);

		var form = el('form', { class: 'anpa-colab-form', noValidate: true }, [corpo, nav]);
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			enviarOferta();
		});

		vista.appendChild(el('section', { class: 'anpa-colab-asistente' }, [h, form]));

		if (focusField && campos[focusField]) {
			if (CAMPOS_MAIS.indexOf(focusField) >= 0) { detalles.open = true; }
			enfocar(campos[focusField].input);
		} else {
			enfocar(h);
		}
	}

	async function enviarOferta() {
		if (busyDepth > 0) { return; }
		var a = asistente;
		var e = validar();
		if (Object.keys(e).length) {
			irAoErro(e);
			showMessage(__( 'Revisa os campos marcados.', 'anpa-socios' ), 'error');
			return;
		}
		var editando = a.id > 0;
		var url = editando ? urls.ofertas + '/' + encodeURIComponent(String(a.id)) : urls.ofertas;
		var res = await api(editando ? 'PUT' : 'POST', url, valores(), true);
		if (!res) { return; }
		if (!res.ok) {
			var fields = res.data && res.data.data && res.data.data.fields;
			if (res.status === 400 && fields && typeof fields === 'object' && asistente === a) {
				var e2 = {};
				Object.keys(fields).forEach(function (k) {
					if (typeof fields[k] !== 'string') { return; }
					// The server builds the label of the numeric types: its error belongs to the amount.
					var destino = k === 'desconto' && tipoConValor(a.v.tipo) ? 'valor' : k;
					e2[destino] = fields[k];
				});
				if (Object.keys(e2).length) { irAoErro(e2); }
			}
			showMessage(errorMessage(res), 'error');
			return;
		}
		if (esPanel(res)) { panel = res.data; }
		var id = editando ? a.id : parseInt(res.data && res.data.gardada, 10);
		var erroImx = '';
		if (id > 0 && a.imaxeNova) {
			var r2 = await subirImaxe(urls.ofertas + '/' + encodeURIComponent(String(id)) + '/imaxe', 'imaxe', a.imaxeNova);
			if (!r2) { return; }
			if (esPanel(r2)) { panel = r2.data; } else { erroImx = errorMessage(r2); }
		} else if (id > 0 && a.quitarImaxe && a.imaxeActual) {
			var r3 = await api('DELETE', urls.ofertas + '/' + encodeURIComponent(String(id)) + '/imaxe', undefined, true);
			if (!r3) { return; }
			if (esPanel(r3)) { panel = r3.data; } else { erroImx = errorMessage(r3); }
		}
		if (!esPanel(res)) {
			cargarPanel(true, __( 'Oferta gardada.', 'anpa-socios' ));
			return;
		}
		renderPanel(true);
		if (erroImx) {
			/* translators: %s: server error */
			showMessage(sprintf( __( 'A oferta gardouse, pero a imaxe non: %s', 'anpa-socios' ), erroImx ), 'error');
			return;
		}
		showMessage(editando
			? (a.estado === 'aprobada'
				? __( 'Cambios gardados. Mentres a xunta directiva non os revisa, segue véndose a versión aprobada.', 'anpa-socios' )
				: __( 'Cambios gardados. A xunta directiva revisará a oferta.', 'anpa-socios' ))
			: __( 'Oferta enviada. A xunta directiva revisaraa en breve.', 'anpa-socios' ), 'success');
	}

	/** Marks the fields with an error and focuses the first (opening «Máis opcións» if needed). */
	function irAoErro(erros) {
		var a = asistente;
		a.erros = erros;
		var primeiro = CAMPOS_OFERTA.filter(function (k) { return erros[k]; })[0] || '';
		if (CAMPOS_MAIS.some(function (k) { return erros[k]; })) { a.mais = true; }
		renderAsistente(primeiro);
	}

	/* ── 1.109.0: links of the course-start email ──────────────────── */

	/** What the page shows when no emailed link is being handled. */
	function inicio(focus, msg, tipo) {
		if (loadToken()) {
			cargarPanel(focus, tipo === 'success' ? msg : '', true);
			if (msg && tipo !== 'success') { showMessage(msg, tipo); }
			return;
		}
		renderEntrar(focus);
		if (msg) { showMessage(msg, tipo || 'info'); }
	}

	/**
	 * The small confirmation screen of an emailed link: nothing is sent until
	 * the person presses the confirmation button.
	 */
	function renderLigazon(l) {
		asistente = null;
		limparVista();
		var volver = l.accion === 'volver';
		var h = cabeceira('h2', volver ? __( 'Volver colaborar coa ANPA', 'anpa-socios' ) : __( 'Deixar de recibir este correo', 'anpa-socios' ));
		var intro = el('p', {
			class: 'anpa-colab-intro',
			text: volver
				? __( 'O teu establecemento volverá estar na Rede de colaboradores coas vantaxes que tiña. Ao volver aceptas o acordo de colaboración vixente.', 'anpa-socios' )
				: __( 'Non che enviaremos máis o correo de comezo de curso.', 'anpa-socios' ),
		});
		var si = boton(volver ? __( 'Si, quero volver', 'anpa-socios' ) : __( 'Si, non enviar máis', 'anpa-socios' ), 'primario', function () { confirmarLigazon(l); });
		var non = boton(volver ? __( 'Agora non', 'anpa-socios' ) : __( 'Cancelar', 'anpa-socios' ), 'secundario', function () {
			if (busyDepth > 0) { return; }
			l.token = '';
			showMessage('', 'info');
			inicio(true);
		});
		vista.appendChild(el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-volta' }, [h, intro, el('div', { class: 'anpa-colab-accions' }, [si, non])]));
		enfocar(h);
	}

	/** The interstitial of the login link: one button sends the POST that uses the link up. */
	function renderEnlace(e) {
		asistente = null;
		limparVista();
		var h = cabeceira('h2', __( 'Entrar no panel do establecemento', 'anpa-socios' ));
		var intro = el('p', { class: 'anpa-colab-intro', text: __( 'Preme o botón para entrar. Se non o pediches ti, non premas nada.', 'anpa-socios' ) });
		var si = boton(__( 'Entrar', 'anpa-socios' ), 'primario', async function () {
			if (busyDepth > 0) { return; }
			var res = await api('POST', urls.enlace, { token: e.token }, false);
			if (!res) { return; } // Network error, already reported: the screen stays to try again.
			e.token = '';
			if (!res.ok || !res.data || typeof res.data.session_token !== 'string' || !res.data.session_token) {
				renderEntrar(true);
				showMessage(errorMessage(res), 'error');
				return;
			}
			saveToken(res.data.session_token);
			showMessage('', 'info');
			cargarPanel(true, '', true);
		});
		var non = boton(__( 'Agora non', 'anpa-socios' ), 'ligazon', function () {
			if (busyDepth > 0) { return; }
			e.token = '';
			showMessage('', 'info');
			inicio(true);
		});
		vista.appendChild(el('section', { class: 'anpa-colab-tarxeta-paso' }, [h, intro, el('div', { class: 'anpa-colab-accions' }, [si, non])]));
		enfocar(h);
	}

	/** Sends the confirmation of an emailed link (public route, no session). */
	async function confirmarLigazon(l) {
		if (busyDepth > 0) { return; }
		var res = await api('POST', urls.volver, { token: l.token, accion: l.accion }, false);
		if (!res) { return; } // Network error, already reported: the screen stays to try again.
		l.token = '';
		if (!res.ok || !res.data || res.data.ok !== true) {
			inicio(true, errorMessage(res), 'error');
			return;
		}
		inicio(true, l.accion === 'volver'
			? __( 'Xa estás de novo na Rede. Entra no panel para revisar as túas vantaxes.', 'anpa-socios' )
			: __( 'Feito: non che enviaremos máis o correo de comezo de curso. Podes cambialo cando queiras no teu panel.', 'anpa-socios' ), 'success');
	}

	/* ── Start ─────────────────────────────────────────────────────── */

	if (enlaceInicial && urls.enlace) {
		renderEnlace(enlaceInicial);
	} else if (ligazonInicial && ligazonInicial.token && urls.volver) {
		renderLigazon(ligazonInicial);
	} else if (ligazonInicial) {
		// A broken link: say so and carry on as usual.
		inicio(false, __( 'A ligazón non é válida ou xa non se pode usar. Se queres, entra no panel.', 'anpa-socios' ), 'error');
	} else {
		inicio(false);
	}
})();
