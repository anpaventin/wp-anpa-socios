/**
 * Collaborators network (1.105.0 v2): the till (caixa) of a shop.
 *
 * Three steps: 1) scan the shop's QR (its key; the device remembers it for
 * the hours the server says, 12 by default), 2) scan the family's card QR,
 * 3) see «valid member family» and that family's offers at this shop, choose
 * one and apply it (with undo for 15 minutes since 1.120.0; the server sends
 * the minutes). Unlimited offers are applied
 * directly and never registered.
 *
 * 1.106.0, public card check: on a device with no shop key, a family card
 * (#f=…, typically opened by the phone's own camera) is checked against the
 * public endpoint, which only answers valid / not valid, and the advantages
 * in force at every shop are listed with a search box. «Son un comercio»
 * goes to step 1 and, once the key is accepted, the same family code is
 * checked again without scanning.
 *
 * Codes arrive only in the URL fragment (#k=… shop key, #f=… family code),
 * which is removed from the address bar before anything else, and travel
 * only in a header (shop key) or a POST body (family code). They are never
 * put in a query string, the page title or the console.
 *
 * Every text from the server is put on the page with textContent: this file
 * never builds markup from strings.
 *
 * @since  1.105.0
 * @package ANPA_Socios
 */

(function () {
	'use strict';

	// Before anything else: take the fragment and remove it from the address bar.
	var fragmentoInicial = '';
	function tomarFragmento() {
		var h = '';
		try { h = String(window.location.hash || ''); } catch (_) {}
		if (h) {
			try { window.history.replaceState(null, '', window.location.pathname + window.location.search); } catch (_) {}
		}
		return h;
	}
	fragmentoInicial = tomarFragmento();

	const { __, _n, sprintf } = wp.i18n;

	var CAIXA_HEADER = 'X-Anpa-Colab-Caixa';
	var STORE_KEY = 'anpa_colab_caixa';
	var HORAS_DEFECTO = 12; // Until GET /colab/caixa says otherwise.
	var HORA_MS = 3600 * 1000;
	var PUBLICAS_MS = 10 * 60 * 1000; // The public advantages list is reused this long.
	var ALFABETO = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
	var LONX_FAMILIA = 12;
	var LONX_CLAVE = 26;

	var root = document.getElementById('anpa-colab-caixa');
	if (!root) {
		return;
	}

	var urls = {
		caixa: root.dataset.caixaUrl || '',
		familia: root.dataset.familiaUrl || '',
		aplicar: root.dataset.aplicarUrl || '',
		desfacer: root.dataset.desfacerUrl || '',
		verificar: root.dataset.verificarUrl || '',
		publicas: root.dataset.publicasUrl || '',
		acceso: root.dataset.accesoPaxina || '',
		directorio: root.dataset.directorioPaxina || '',
	};
	var asociacion = root.dataset.asociacion || '';
	// 1.120.0: the undo time comes from the server (ANPA_Socios_Colab::DESFACER_SEGUNDOS).
	var DESFACER_MIN = Math.max(1, parseInt(root.dataset.desfacerMinutos, 10) || 15);
	var DESFACER_MS = DESFACER_MIN * 60 * 1000;
	var contacto = { email: root.dataset.contactoEmail || '', telefono: root.dataset.contactoTelefono || '' };

	/** 1.120.0: «Xa pasaron 15 minutos. Pídelle á ANPA que anule este uso.» with the contact. */
	function textoPrazoDesfacer() {
		/* translators: %d: minutes */
		var t = sprintf( _n( 'Xa pasou %d minuto. Pídelle á ANPA que anule este uso.', 'Xa pasaron %d minutos. Pídelle á ANPA que anule este uso.', DESFACER_MIN, 'anpa-socios' ), DESFACER_MIN );
		if (contacto.email && contacto.telefono) {
			/* translators: 1: contact email, 2: contact phone */
			t += ' ' + sprintf( __( 'Contacto: %1$s · teléfono %2$s.', 'anpa-socios' ), contacto.email, contacto.telefono );
		} else if (contacto.email) {
			/* translators: %s: contact email */
			t += ' ' + sprintf( __( 'Contacto: %s.', 'anpa-socios' ), contacto.email );
		}
		return t;
	}

	var memClave = null; // {k, exp} when localStorage is not available.
	var estado = {
		comercio: '',
		familia: '',          // Family code being served (memory only).
		pendenteFamilia: '',  // Family code that arrived before the shop key.
		valida: false,
		ofertas: [],
		escollida: 0,
		ultimoUso: null,      // {id, titulo, desconto, ts}
		horas: HORAS_DEFECTO, // How long the shop key stays on this device.
	};
	var busyDepth = 0;
	var desfacerTimer = null;
	var escaner = null;
	var publicasCache = null; // {ts, comercios}: memory only, this page load.

	/* ── Codes ─────────────────────────────────────────────────────── */

	/** Same rules as ANPA_Socios_Colab::normalizar_codigo(). */
	function normalizar(v, lonx) {
		var s = String(v === undefined || v === null ? '' : v).toUpperCase();
		if (s.length > 80) { return ''; }
		s = s.replace(/[\s-]+/g, '').replace(/O/g, '0').replace(/[IL]/g, '1');
		if (s.length !== lonx) { return ''; }
		for (var i = 0; i < s.length; i++) {
			if (ALFABETO.indexOf(s.charAt(i)) < 0) { return ''; }
		}
		return s;
	}

	/** {k, f} from a fragment («#k=…», «#f=…»). */
	function lerFragmento(h) {
		var out = { k: '', f: '' };
		var s = String(h || '').replace(/^#/, '');
		if (!s) { return out; }
		try {
			var p = new URLSearchParams(s);
			out.k = p.get('k') || '';
			out.f = p.get('f') || '';
		} catch (_) {}
		return out;
	}

	/** What a scanned QR holds: a URL with a fragment, or a bare code. */
	function lerQr(texto) {
		var t = String(texto || '').trim();
		var i = t.indexOf('#');
		if (i >= 0) { return lerFragmento(t.slice(i)); }
		if (normalizar(t, LONX_CLAVE)) { return { k: t, f: '' }; }
		if (normalizar(t, LONX_FAMILIA)) { return { k: '', f: t }; }
		return { k: '', f: '' };
	}

	function formatarCodigo(c) {
		return String(c || '').replace(/(.{4})(?=.)/g, '$1-');
	}

	/* ── Shop key storage (server hours; works for the session without storage) ── */

	/** The key lifetime the server sent (1–720 hours), or the default. */
	function lerHoras(data) {
		var h = parseInt(data && data.horas, 10);
		return h >= 1 && h <= 720 ? h : HORAS_DEFECTO;
	}

	function textoHoras(h) {
		/* translators: %d: number of hours */
		return sprintf( _n( '%d hora', '%d horas', h, 'anpa-socios' ), h );
	}

	function gardarClave(k, horas) {
		memClave = { k: k, exp: Date.now() + horas * HORA_MS };
		try { window.localStorage.setItem(STORE_KEY, JSON.stringify(memClave)); } catch (_) {}
	}

	/**
	 * A key stored earlier never outlives the lifetime the server sends now
	 * (when the association shortens it). It is never extended.
	 */
	function limitarClave(k, horas) {
		var max = Date.now() + horas * HORA_MS;
		var exp = 0;
		try {
			var raw = window.localStorage.getItem(STORE_KEY);
			var d = raw ? JSON.parse(raw) : null;
			if (d && d.k === k && typeof d.exp === 'number') { exp = d.exp; }
		} catch (_) {}
		if (!exp && memClave && memClave.k === k) { exp = memClave.exp; }
		if (exp > max) { gardarClave(k, horas); }
	}

	function lerClave() {
		var candidatos = [];
		try {
			var raw = window.localStorage.getItem(STORE_KEY);
			if (raw) { candidatos.push(JSON.parse(raw)); }
		} catch (_) {}
		candidatos.push(memClave);
		for (var i = 0; i < candidatos.length; i++) {
			var d = candidatos[i];
			if (d && typeof d.k === 'string' && normalizar(d.k, LONX_CLAVE) && typeof d.exp === 'number' && d.exp > Date.now()) {
				return d.k;
			}
		}
		esquecerClave();
		return '';
	}

	function esquecerClave() {
		memClave = null;
		try { window.localStorage.removeItem(STORE_KEY); } catch (_) {}
	}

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
			class: 'anpa-colab-boton anpa-colab-boton--grande' + (variante ? ' anpa-colab-boton--' + variante : ''),
			text: texto,
		}, extra || {}));
		if (onClick) { b.addEventListener('click', onClick); }
		return b;
	}

	function urlSegura(u) {
		return typeof u === 'string' && /^https?:\/\//i.test(u) ? u : '';
	}

	function cabeceira(texto) {
		return el('h2', { class: 'anpa-colab-cabeceira anpa-colab-caixa-titulo', text: texto, attrs: { tabindex: '-1' } });
	}

	function enfocar(node) {
		if (!node) { return; }
		try { node.focus(); } catch (_) {}
	}

	function hora(ts) {
		var d = new Date(ts);
		return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
	}

	/** 1.106.0: whether the uses limit of an offer counts per day. */
	function porDia(o) {
		return !!o && o.usos_periodo === 'dia';
	}

	function textoRestan(o) {
		if (o.restan === null || o.restan === undefined) { return __( 'Usos ilimitados', 'anpa-socios' ); }
		var n = parseInt(o.restan, 10) || 0;
		// A per-day offer: `restan` is today's.
		if (porDia(o)) { return n > 0 ? __( 'Dispoñible hoxe', 'anpa-socios' ) : __( 'Xa usada hoxe', 'anpa-socios' ); }
		if (n <= 0) { return __( 'Xa usada', 'anpa-socios' ); }
		if (n === 1) { return __( 'Queda 1 uso', 'anpa-socios' ); }
		/* translators: %d: remaining uses */
		return sprintf( __( 'Quedan %d usos', 'anpa-socios' ), n );
	}

	/** «d/m/aaaa» from «aaaa-mm-dd» ('' when it is not a date). */
	function dataCurta(ymd) {
		var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(ymd || ''));
		if (!m || m[1] === '0000') { return ''; }
		return parseInt(m[3], 10) + '/' + parseInt(m[2], 10) + '/' + m[1];
	}

	/** «Permanente» or «Ata o d/m/aaaa» (null when neither is known). */
	function etiquetaVixencia(o) {
		var ata = dataCurta(o.valida_ata);
		if (o.permanente === true || (o.permanente === undefined && !ata && 'valida_ata' in o)) {
			return el('span', { class: 'anpa-colab-etiqueta anpa-colab-etiqueta--permanente', text: __( 'Permanente', 'anpa-socios' ) });
		}
		if (!ata) { return null; }
		/* translators: %s: date (d/m/yyyy) */
		return el('span', { class: 'anpa-colab-etiqueta anpa-colab-etiqueta--promocion', text: sprintf( __( 'Ata o %s', 'anpa-socios' ), ata ) });
	}

	function ilimitada(o) {
		return !!o && o.ilimitada === true;
	}

	/** Lower case, no accents, single spaces: for the client-side search. */
	function paraBusca(s) {
		var t = String(s === undefined || s === null ? '' : s).toLowerCase();
		try { t = t.normalize('NFD').replace(/[̀-ͯ]/g, ''); } catch (_) {}
		return t.replace(/\s+/g, ' ').trim();
	}

	/* ── Layout ────────────────────────────────────────────────────── */

	while (root.firstChild) { root.removeChild(root.firstChild); }
	var topo = el('div', { class: 'anpa-colab-caixa-topo', hidden: true });
	var mensaxe = el('div', {
		class: 'anpa-colab-mensaxe',
		hidden: true,
		attrs: { 'aria-live': 'polite', 'aria-atomic': 'true' },
	});
	var vista = el('div', { class: 'anpa-colab-vista' });
	root.classList.add('anpa-colab-caixa');
	if (asociacion) {
		root.appendChild(el('p', { class: 'anpa-colab-caixa-asociacion', text: asociacion + ' · ' + __( 'Caixa dos comercios colaboradores', 'anpa-socios' ) }));
	}
	root.appendChild(topo);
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
		pecharEscaner();
		if (desfacerTimer) { window.clearInterval(desfacerTimer); desfacerTimer = null; }
		while (vista.firstChild) { vista.removeChild(vista.firstChild); }
	}

	function pintarTopo() {
		while (topo.firstChild) { topo.removeChild(topo.firstChild); }
		topo.hidden = !estado.comercio;
		if (!estado.comercio) { return; }
		topo.appendChild(el('p', { class: 'anpa-colab-caixa-comercio' }, [
			el('span', { text: __( 'Caixa de', 'anpa-socios' ) + ' ' }),
			el('strong', { text: estado.comercio }),
		]));
		topo.appendChild(el('button', {
			type: 'button',
			class: 'anpa-colab-boton anpa-colab-boton--secundario anpa-colab-caixa-pechar',
			text: __( 'Pechar a caixa neste dispositivo', 'anpa-socios' ),
			onclick: pecharCaixa,
		}));
	}

	async function pecharCaixa() {
		if (busyDepth > 0) { return; }
		if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Pechar a caixa?', 'anpa-socios' ), texto: __( 'Este dispositivo deixará de ser a caixa do comercio ata que escanees de novo o seu QR. Pechar a caixa?', 'anpa-socios' ), aceptar: __( 'Pechar caixa', 'anpa-socios' ), perigo: false }))) { return; }
		esquecerClave();
		estado.comercio = '';
		limparFamilia();
		pintarTopo();
		renderPaso1();
		showMessage(__( 'Caixa pechada. Este dispositivo xa non lembra o comercio.', 'anpa-socios' ), 'info');
	}

	function indicador(paso) {
		/* translators: 1: current step, 2: total steps */
		return el('p', { class: 'anpa-colab-progreso-texto', text: sprintf( __( 'Paso %1$d de %2$d', 'anpa-socios' ), paso, 3 ) });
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
	 * A till request with the shop key in the header. Returns {ok, status,
	 * data}, or null when the failure was already handled (network, bad key,
	 * too many requests).
	 */
	async function api(method, url, clave, body) {
		var headers = { Accept: 'application/json' };
		headers[CAIXA_HEADER] = clave; // Header only: never in a URL.
		if (body !== undefined) { headers['Content-Type'] = 'application/json'; }
		setBusy(true);
		try {
			var res;
			try {
				res = await fetch(url, {
					method: method,
					headers: headers,
					body: body !== undefined ? JSON.stringify(body) : undefined,
					credentials: 'omit',
					cache: 'no-store',
				});
			} catch (_) {
				showMessage(__( 'Erro de rede. Comproba a conexión e téntao de novo.', 'anpa-socios' ), 'error');
				return null;
			}
			var data = null;
			try { data = await res.json(); } catch (_) { data = null; }
			if (res.status === 401) {
				esquecerClave();
				estado.comercio = '';
				pintarTopo();
				var pendente = estado.familia || estado.pendenteFamilia;
				limparFamilia();
				estado.pendenteFamilia = pendente;
				renderPaso1();
				showMessage((data && typeof data.message === 'string' && data.message) || __( 'Este dispositivo non ten a clave dun comercio activo. Escanea de novo o QR do teu comercio.', 'anpa-socios' ), 'error');
				return null;
			}
			if (res.status === 429) {
				showMessage(__( 'Houbo demasiadas comprobacións seguidas. Agarda uns minutos e téntao de novo.', 'anpa-socios' ), 'error');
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

	function codigoErro(res) {
		return res && res.data && typeof res.data.code === 'string' ? res.data.code : '';
	}

	/**
	 * A public request (no shop key, no cookies). Always returns
	 * {rede, ok, status, data}; `rede` is true when the network failed.
	 */
	async function pedirPublico(method, url, body) {
		if (!url) { return { rede: true, ok: false, status: 0, data: null }; }
		var headers = { Accept: 'application/json' };
		if (body !== undefined) { headers['Content-Type'] = 'application/json'; }
		setBusy(true);
		try {
			var res;
			try {
				res = await fetch(url, {
					method: method,
					headers: headers,
					body: body !== undefined ? JSON.stringify(body) : undefined,
					credentials: 'omit',
					cache: 'no-store',
				});
			} catch (_) {
				return { rede: true, ok: false, status: 0, data: null };
			}
			var data = null;
			try { data = await res.json(); } catch (_) { data = null; }
			return { rede: false, ok: res.ok, status: res.status, data: data };
		} finally {
			setBusy(false);
		}
	}

	function limparFamilia() {
		estado.familia = '';
		estado.pendenteFamilia = '';
		estado.valida = false;
		estado.ofertas = [];
		estado.escollida = 0;
		estado.ultimoUso = null;
	}

	/* ── Camera scanner ────────────────────────────────────────────── */

	function haiCamara() {
		return !!(navigator.mediaDevices && typeof navigator.mediaDevices.getUserMedia === 'function' && window.isSecureContext !== false);
	}

	function podeEscanear() {
		return haiCamara() && (('BarcodeDetector' in window) || typeof window.jsQR === 'function');
	}

	async function detectorNativo() {
		if (!('BarcodeDetector' in window)) { return null; }
		try {
			if (typeof window.BarcodeDetector.getSupportedFormats === 'function') {
				var f = await window.BarcodeDetector.getSupportedFormats();
				if (Array.isArray(f) && f.indexOf('qr_code') < 0) { return null; }
			}
			return new window.BarcodeDetector({ formats: ['qr_code'] });
		} catch (_) {
			return null;
		}
	}

	function pecharEscaner() {
		var e = escaner;
		escaner = null;
		if (!e) { return; }
		if (e.timer) { window.clearTimeout(e.timer); }
		if (e.stream) {
			try { e.stream.getTracks().forEach(function (t) { t.stop(); }); } catch (_) {}
		}
		try { e.video.srcObject = null; } catch (_) {}
		if (e.caixa && e.caixa.parentNode) { e.caixa.parentNode.removeChild(e.caixa); }
		if (e.volver) { enfocar(e.volver); }
	}

	/**
	 * Opens the in-page scanner inside `host`. `onTexto(text)` gets the first
	 * QR read; the camera is stopped before it is called.
	 */
	async function abrirEscaner(host, volver, onTexto) {
		pecharEscaner();
		if (!podeEscanear()) {
			showMessage(__( 'Este navegador non pode escanear aquí. Escribe o código a man.', 'anpa-socios' ), 'error');
			return;
		}
		var detector = await detectorNativo();
		if (!detector && typeof window.jsQR !== 'function') {
			showMessage(__( 'Este navegador non pode escanear aquí. Escribe o código a man.', 'anpa-socios' ), 'error');
			return;
		}
		var video = el('video', { class: 'anpa-colab-escaner-video', muted: true, playsInline: true, attrs: { playsinline: '', muted: '', 'aria-hidden': 'true' } });
		var pechar = el('button', { type: 'button', class: 'anpa-colab-boton anpa-colab-boton--secundario anpa-colab-boton--grande', text: __( 'Pechar a cámara', 'anpa-socios' ) });
		var caixa = el('div', { class: 'anpa-colab-escaner', attrs: { role: 'group', 'aria-label': __( 'Escáner de QR', 'anpa-socios' ) } }, [
			el('div', { class: 'anpa-colab-escaner-marco' }, [video, el('span', { class: 'anpa-colab-escaner-guia', attrs: { 'aria-hidden': 'true' } })]),
			el('p', { class: 'anpa-colab-intro', text: __( 'Apunta ao QR e mantén o móbil quieto un momento.', 'anpa-socios' ) }),
			pechar,
		]);
		var e = { video: video, caixa: caixa, stream: null, timer: null, volver: volver };
		escaner = e;
		pechar.addEventListener('click', function () { pecharEscaner(); });
		caixa.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { pecharEscaner(); } });
		host.appendChild(caixa);
		try {
			e.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
		} catch (err) {
			var nome = err && err.name ? err.name : '';
			pecharEscaner();
			showMessage(nome === 'NotAllowedError' || nome === 'SecurityError'
				? __( 'Non hai permiso para usar a cámara. Permíteo no navegador ou escribe o código a man.', 'anpa-socios' )
				: __( 'Non se puido abrir a cámara. Escribe o código a man.', 'anpa-socios' ), 'error');
			return;
		}
		if (escaner !== e) {
			// Closed while the permission prompt was open.
			e.stream.getTracks().forEach(function (t) { t.stop(); });
			return;
		}
		video.srcObject = e.stream;
		try { await video.play(); } catch (_) {}
		enfocar(pechar);

		var lenzo = null;
		var ctx = null;
		var atopado = function (texto) {
			if (escaner !== e) { return; }
			e.volver = null;
			pecharEscaner();
			onTexto(String(texto || ''));
		};
		var seguinte = function () {
			if (escaner === e) { e.timer = window.setTimeout(tick, 200); }
		};
		var tick = function () {
			if (escaner !== e) { return; }
			if (video.readyState < 2 || !video.videoWidth) { seguinte(); return; }
			if (detector) {
				detector.detect(video).then(function (codigos) {
					if (codigos && codigos.length && codigos[0].rawValue) { atopado(codigos[0].rawValue); } else { seguinte(); }
				}).catch(seguinte);
				return;
			}
			try {
				var escala = Math.min(1, 640 / video.videoWidth);
				var w = Math.max(1, Math.round(video.videoWidth * escala));
				var h = Math.max(1, Math.round(video.videoHeight * escala));
				if (!lenzo) {
					lenzo = document.createElement('canvas');
					ctx = lenzo.getContext('2d', { willReadFrequently: true });
				}
				lenzo.width = w;
				lenzo.height = h;
				ctx.drawImage(video, 0, 0, w, h);
				var img = ctx.getImageData(0, 0, w, h);
				var r = window.jsQR(img.data, w, h, { inversionAttempts: 'dontInvert' });
				if (r && r.data) { atopado(r.data); return; }
			} catch (_) {}
			seguinte();
		};
		tick();
	}

	// The camera never stays on in the background.
	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'hidden') { pecharEscaner(); }
	});
	window.addEventListener('pagehide', pecharEscaner);

	/* ── Step 1: the shop QR ───────────────────────────────────────── */

	function renderPaso1() {
		limparVista();
		var h = cabeceira(__( 'Escanea o QR do teu comercio', 'anpa-socios' ));
		var sec = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-caixa-paso' }, [indicador(1), h]);
		sec.appendChild(el('p', { class: 'anpa-colab-intro', text: __( 'Usa a cámara deste móbil ou tableta para escanear o QR do panel do teu comercio. O dispositivo lembrará o comercio unhas horas, para non ter que escanealo con cada familia.', 'anpa-socios' ) }));
		if (estado.pendenteFamilia) {
			sec.appendChild(el('p', { class: 'anpa-colab-aviso', text: __( 'Despois de identificar a caixa verás as ofertas do carné que escaneaches, sen escanealo de novo.', 'anpa-socios' ) }));
		}
		var zona = el('div', { class: 'anpa-colab-escaner-zona' });
		if (podeEscanear()) {
			var b = boton(__( 'Escanear o QR do comercio', 'anpa-socios' ), 'primario', function () {
				showMessage('', 'info');
				abrirEscaner(zona, b, function (texto) {
					var q = lerQr(texto);
					if (q.f && !q.k) {
						estado.pendenteFamilia = q.f;
						showMessage(__( 'Ese QR é dun carné de familia. Primeiro escanea o QR do teu comercio.', 'anpa-socios' ), 'error');
						renderPaso1();
						return;
					}
					usarClave(q.k);
				});
			});
			zona.appendChild(b);
		}
		sec.appendChild(zona);

		// Typed or pasted key.
		var id = 'anpa-colab-caixa-clave';
		var input = el('input', {
			type: 'text',
			id: id,
			class: 'anpa-colab-input-codigo anpa-colab-input-clave',
			attrs: { autocomplete: 'off', autocapitalize: 'characters', spellcheck: 'false', 'aria-describedby': id + '-axuda' },
		});
		var form = el('form', { class: 'anpa-colab-form', noValidate: true }, [
			el('div', { class: 'anpa-colab-campo' }, [
				el('label', { class: 'anpa-colab-etiqueta', attrs: { for: id }, text: podeEscanear() ? __( 'Ou escribe a clave do comercio', 'anpa-socios' ) : __( 'Escribe a clave do comercio', 'anpa-socios' ) }),
				el('p', { class: 'anpa-colab-axuda', id: id + '-axuda', text: __( 'Son 26 caracteres. Está no panel do comercio, debaixo do QR («Ver a clave en texto»).', 'anpa-socios' ) }),
				input,
			]),
			el('div', { class: 'anpa-colab-accions' }, [
				el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--secundario anpa-colab-boton--grande', text: __( 'Continuar', 'anpa-socios' ) }),
			]),
		]);
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			if (busyDepth > 0) { return; }
			var q = lerQr(input.value);
			usarClave(q.k || input.value);
		});
		sec.appendChild(form);

		var acceso = urlSegura(urls.acceso);
		if (acceso) {
			sec.appendChild(el('p', { class: 'anpa-colab-axuda' }, [
				__( 'Onde está o QR? No panel do comercio, en «O QR do meu comercio».', 'anpa-socios' ) + ' ',
				el('a', { href: acceso, class: 'anpa-colab-ligazon', text: __( 'Ir ao panel do comercio', 'anpa-socios' ) }),
			]));
		}

		// Without identifying the till: back to the card just scanned, or check one.
		var pendente = estado.pendenteFamilia;
		sec.appendChild(el('div', { class: 'anpa-colab-accions anpa-colab-caixa-alternativa' }, [
			pendente
				? boton(__( 'Volver ao carné sen identificar a caixa', 'anpa-socios' ), 'ligazon', function () {
					verificarPublico(pendente);
				})
				: boton(__( 'Só quero comprobar un carné', 'anpa-socios' ), 'ligazon', function () {
					limparFamilia();
					showMessage('', 'info');
					renderPaso2();
				}),
		]));
		vista.appendChild(sec);
		enfocar(h);
	}

	async function usarClave(cru) {
		var k = normalizar(cru, LONX_CLAVE);
		if (!k) {
			showMessage(__( 'Iso non parece a clave dun comercio. Escanea o QR do panel do teu comercio.', 'anpa-socios' ), 'error');
			return;
		}
		var res = await api('GET', urls.caixa, k);
		if (!res) { return; }
		if (!res.ok || !res.data || typeof res.data.comercio !== 'string') {
			showMessage(errorMessage(res), 'error');
			return;
		}
		estado.horas = lerHoras(res.data);
		gardarClave(k, estado.horas);
		estado.comercio = res.data.comercio;
		pintarTopo();
		var pendente = estado.pendenteFamilia;
		estado.pendenteFamilia = '';
		if (pendente) {
			// The family card scanned before: checked now, without scanning again.
			comprobarFamilia(pendente);
			return;
		}
		renderPaso2();
		/* translators: 1: shop name, 2: «12 horas», «1 hora»… */
		showMessage(sprintf( __( 'Listo: este dispositivo é a caixa de %1$s durante %2$s.', 'anpa-socios' ), estado.comercio, textoHoras(estado.horas) ), 'success');
	}

	/* ── Step 2: the family QR ─────────────────────────────────────── */

	/**
	 * The family QR. Without a shop key on the device it is the public card
	 * check (no step counter). `opts.abrir` opens the camera at once (only
	 * from a button, so the browser sees a user gesture).
	 */
	function renderPaso2(opts) {
		limparVista();
		var publico = !lerClave();
		var h = cabeceira(publico ? __( 'Comproba o carné da familia', 'anpa-socios' ) : __( 'Escanea o QR da familia', 'anpa-socios' ));
		var sec = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-caixa-paso' }, [publico ? null : indicador(2), h]);
		sec.appendChild(el('p', { class: 'anpa-colab-intro', text: publico
			? __( 'Escanea o QR do carné de socio/a (no móbil da familia ou impreso) para saber se é válido.', 'anpa-socios' )
			: __( 'Pídelle á familia o seu carné de socio/a (no móbil ou impreso) e escanea o QR.', 'anpa-socios' ) }));
		var zona = el('div', { class: 'anpa-colab-escaner-zona' });
		var b = null;
		if (podeEscanear()) {
			b = boton(__( 'Escanear o carné', 'anpa-socios' ), 'primario', function () {
				showMessage('', 'info');
				abrirEscaner(zona, b, function (texto) {
					var q = lerQr(texto);
					if (q.k && !q.f) {
						if (!lerClave()) {
							// A shop QR on a device with no key: identify the till with it.
							usarClave(q.k);
							return;
						}
						showMessage(__( 'Ese QR é o dun comercio, non o dun carné. Escanea o carné da familia.', 'anpa-socios' ), 'error');
						enfocar(b);
						return;
					}
					usarFamilia(q.f);
				});
			});
			zona.appendChild(b);
		}
		sec.appendChild(zona);

		var id = 'anpa-colab-caixa-familia';
		var input = el('input', {
			type: 'text',
			id: id,
			class: 'anpa-colab-input-codigo',
			placeholder: 'XXXX-XXXX-XXXX',
			attrs: { autocomplete: 'off', autocapitalize: 'characters', spellcheck: 'false', 'aria-describedby': id + '-axuda' },
		});
		var form = el('form', { class: 'anpa-colab-form', noValidate: true }, [
			el('div', { class: 'anpa-colab-campo' }, [
				el('label', { class: 'anpa-colab-etiqueta', attrs: { for: id }, text: podeEscanear() ? __( 'Ou escribe o código do carné', 'anpa-socios' ) : __( 'Escribe o código do carné', 'anpa-socios' ) }),
				el('p', { class: 'anpa-colab-axuda', id: id + '-axuda', text: __( 'Son 12 caracteres, debaixo do QR do carné.', 'anpa-socios' ) }),
				input,
			]),
			el('div', { class: 'anpa-colab-accions' }, [
				el('button', { type: 'submit', class: 'anpa-colab-boton anpa-colab-boton--secundario anpa-colab-boton--grande', text: __( 'Comprobar', 'anpa-socios' ) }),
			]),
		]);
		form.addEventListener('submit', function (ev) {
			ev.preventDefault();
			if (busyDepth > 0) { return; }
			var q = lerQr(input.value);
			usarFamilia(q.f || input.value);
		});
		sec.appendChild(form);
		if (publico) {
			sec.appendChild(el('div', { class: 'anpa-colab-accions anpa-colab-caixa-alternativa' }, [
				botonSonComercio(''),
			]));
		}
		vista.appendChild(sec);
		enfocar(h);
		if (opts && opts.abrir && b) { b.click(); }
	}

	/** «Son un comercio: identificar esta caixa» (keeps `codigo` for after). */
	function botonSonComercio(codigo) {
		return boton(__( 'Son un comercio: identificar esta caixa', 'anpa-socios' ), 'secundario', function () {
			limparFamilia();
			estado.pendenteFamilia = codigo || '';
			showMessage('', 'info');
			renderPaso1();
		});
	}

	/** «Escanear outro carné»: a new family, camera open when it can be. */
	function botonOutroCarne(variante) {
		return boton(__( 'Escanear outro carné', 'anpa-socios' ), variante || 'primario', seguinteFamilia);
	}

	function usarFamilia(cru) {
		var f = normalizar(cru, LONX_FAMILIA);
		if (!f) {
			showMessage(__( 'Iso non parece o código dun carné. Son 12 caracteres.', 'anpa-socios' ), 'error');
			return;
		}
		comprobarFamilia(f);
	}

	async function comprobarFamilia(codigo, msg) {
		var clave = lerClave();
		if (!clave) {
			// No shop key on this device: the public check (flow A).
			verificarPublico(codigo);
			return;
		}
		// Kept while the request runs: if the key turns out to be bad (401),
		// this family is checked again right after the shop QR is scanned.
		estado.pendenteFamilia = codigo;
		var res = await api('POST', urls.familia, clave, { codigo: codigo });
		if (!res) {
			if (lerClave()) { estado.pendenteFamilia = ''; }
			return;
		}
		estado.pendenteFamilia = '';
		if (!res.ok || !res.data) {
			showMessage(errorMessage(res), 'error');
			return;
		}
		estado.familia = codigo;
		estado.valida = res.data.valida === true;
		estado.ofertas = Array.isArray(res.data.ofertas) ? res.data.ofertas : [];
		estado.ultimoUso = null;
		var libres = estado.ofertas.filter(function (o) { return o.disponible && !ilimitada(o); });
		estado.escollida = libres.length === 1 ? parseInt(libres[0].id, 10) : 0;
		renderPaso3();
		showMessage(msg || '', 'error');
	}

	/* ── Public card check (no shop key on this device) ────────────── */

	/**
	 * Asks the public endpoint whether the card is valid. The code travels
	 * only in the POST body and stays only in memory.
	 */
	async function verificarPublico(codigo) {
		estado.comercio = '';
		pintarTopo();
		limparFamilia();
		estado.familia = codigo;
		showMessage('', 'info');
		var res = await pedirPublico('POST', urls.verificar, { codigo: codigo });
		if (estado.familia !== codigo || lerClave()) { return; } // Superseded meanwhile.
		if (res.rede) {
			renderVerificacionErro(codigo, __( 'Non se puido comprobar o carné: non hai conexión. Comproba a rede e téntao de novo.', 'anpa-socios' ));
			return;
		}
		if (res.status === 429) {
			renderVerificacionErro(codigo, __( 'Demasiadas comprobacións, agarda uns minutos.', 'anpa-socios' ));
			return;
		}
		if (!res.ok || !res.data || typeof res.data.valida !== 'boolean') {
			renderVerificacionErro(codigo, errorMessage(res));
			return;
		}
		estado.valida = res.data.valida === true;
		renderVerificacion();
	}

	function renderVerificacionErro(codigo, texto) {
		limparVista();
		var h = cabeceira(__( 'Non se puido comprobar o carné', 'anpa-socios' ));
		var sec = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-caixa-paso anpa-colab-verificacion' }, [h]);
		sec.appendChild(el('p', { class: 'anpa-colab-aviso anpa-colab-aviso--perigo', attrs: { role: 'alert' }, text: texto }));
		sec.appendChild(el('div', { class: 'anpa-colab-accions' }, [
			boton(__( 'Tentar de novo', 'anpa-socios' ), 'primario', function () {
				if (busyDepth > 0) { return; }
				verificarPublico(codigo);
			}),
			botonOutroCarne('secundario'),
		]));
		vista.appendChild(sec);
		enfocar(h);
	}

	function renderVerificacion() {
		limparVista();
		var valida = estado.valida;
		var titulo = valida ? __( 'Familia socia válida', 'anpa-socios' ) : __( 'Carné non válido', 'anpa-socios' );
		var h = cabeceira(titulo);
		h.classList.add('anpa-colab-visualmente-oculto');
		var sec = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-caixa-paso anpa-colab-verificacion' }, [h]);
		sec.appendChild(resultado(valida, titulo, valida ? '' : __( 'Pode estar caducado ou renovado. Pídelle á familia que abra o seu carné na área de socios.', 'anpa-socios' )));
		if (valida) {
			sec.appendChild(el('p', { class: 'anpa-colab-verificacion-nota', text: __( 'As vantaxes sen límite de usos aplícanse directamente; as que teñen límite rexístranse desde a caixa do comercio.', 'anpa-socios' ) }));
		}
		sec.appendChild(el('div', { class: 'anpa-colab-accions' }, [
			botonOutroCarne('primario'),
			// The same code continues once the till is identified.
			botonSonComercio(valida ? estado.familia : ''),
		]));
		if (valida) {
			var zona = el('div', { class: 'anpa-colab-vantaxes' });
			sec.appendChild(zona);
			cargarVantaxes(zona);
		}
		vista.appendChild(sec);
		enfocar(h);
	}

	/** The advantages in force at every shop (public list, cached in memory). */
	async function cargarVantaxes(zona) {
		while (zona.firstChild) { zona.removeChild(zona.firstChild); }
		if (publicasCache && Date.now() - publicasCache.ts < PUBLICAS_MS) {
			pintarVantaxes(zona, publicasCache.comercios);
			return;
		}
		zona.appendChild(el('p', { class: 'anpa-colab-axuda', text: __( 'Cargando as vantaxes…', 'anpa-socios' ) }));
		var res = await pedirPublico('GET', urls.publicas);
		if (!zona.isConnected) { return; }
		while (zona.firstChild) { zona.removeChild(zona.firstChild); }
		if (!res.ok || !res.data || !Array.isArray(res.data.comercios)) {
			zona.appendChild(el('p', { class: 'anpa-colab-aviso', text: res.rede
				? __( 'Non se puideron cargar as vantaxes: non hai conexión.', 'anpa-socios' )
				: __( 'Non se puideron cargar as vantaxes.', 'anpa-socios' ) }));
			zona.appendChild(el('div', { class: 'anpa-colab-accions' }, [
				boton(__( 'Tentar de novo', 'anpa-socios' ), 'secundario', function () {
					if (busyDepth > 0) { return; }
					cargarVantaxes(zona);
				}),
			]));
			return;
		}
		publicasCache = { ts: Date.now(), comercios: res.data.comercios };
		pintarVantaxes(zona, res.data.comercios);
	}

	function etiquetasVantaxe(o) {
		var usos = parseInt(o.usos_familia, 10) || 0;
		var sen = o.ilimitada === true || (o.ilimitada === undefined && usos <= 0);
		var texto;
		if (sen) {
			texto = __( 'Sen límite', 'anpa-socios' );
		} else if (porDia(o)) {
			/* translators: %d: uses per family each day */
			texto = usos === 1 ? __( 'Un uso ao día', 'anpa-socios' ) : sprintf( __( '%d usos ao día', 'anpa-socios' ), usos );
		} else {
			/* translators: %d: uses per family */
			texto = sprintf( _n( '%d uso por familia', '%d usos por familia', usos, 'anpa-socios' ), usos );
		}
		return el('p', { class: 'anpa-colab-etiquetas' }, [
			etiquetaVixencia(o),
			el('span', {
				class: 'anpa-colab-etiqueta' + (sen ? ' anpa-colab-etiqueta--si' : ''),
				text: texto,
			}),
			o.acumulable === true ? el('span', { class: 'anpa-colab-etiqueta', text: __( 'Acumulable', 'anpa-socios' ) }) : null,
		]);
	}

	function pintarVantaxes(zona, comercios) {
		var grupos = (comercios || []).filter(function (c) {
			return c && Array.isArray(c.ofertas) && c.ofertas.length;
		});
		var h = el('h3', { class: 'anpa-colab-vantaxes-titulo', text: __( 'Vantaxes en vigor', 'anpa-socios' ) });
		zona.appendChild(h);
		if (!grupos.length) {
			zona.appendChild(el('p', { class: 'anpa-colab-intro', text: __( 'Agora mesmo non hai vantaxes en vigor.', 'anpa-socios' ) }));
			return;
		}

		var id = 'anpa-colab-caixa-busca';
		var busca = el('input', {
			type: 'search',
			id: id,
			class: 'anpa-colab-busca',
			attrs: { autocomplete: 'off', spellcheck: 'false', enterkeyhint: 'search', 'aria-describedby': id + '-conta' },
		});
		var conta = el('p', { class: 'anpa-colab-conta-resultados', id: id + '-conta', attrs: { 'aria-live': 'polite', 'aria-atomic': 'true' } });
		var ningun = el('p', { class: 'anpa-colab-sen-resultados', hidden: true, text: __( 'Ningunha vantaxe coincide coa busca.', 'anpa-socios' ) });
		zona.appendChild(el('div', { class: 'anpa-colab-campo anpa-colab-busca-campo', attrs: { role: 'search' } }, [
			el('label', { class: 'anpa-colab-etiqueta', attrs: { for: id }, text: __( 'Buscar por comercio, categoría ou vantaxe', 'anpa-socios' ) }),
			busca,
		]));
		zona.appendChild(conta);

		var lista = el('div', { class: 'anpa-colab-vantaxes-lista' });
		var indice = [];
		grupos.forEach(function (c) {
			var nome = String(c.nome || '');
			var cat = String(c.categoria_texto || '');
			var ul = el('ul', { class: 'anpa-colab-ofertas' });
			var items = [];
			c.ofertas.forEach(function (o) {
				var limitada = !(o.ilimitada === true || (o.ilimitada === undefined && !(parseInt(o.usos_familia, 10) > 0)));
				var li = el('li', { class: 'anpa-colab-vantaxe' }, [
					o.desconto ? el('span', { class: 'anpa-colab-desconto', text: String(o.desconto) }) : null,
					el('strong', { class: 'anpa-colab-titulo', text: String(o.titulo || '') }),
					o.condicions ? el('p', { class: 'anpa-colab-condicions', text: String(o.condicions) }) : null,
					etiquetasVantaxe(o),
					limitada ? el('p', { class: 'anpa-colab-vantaxe-nota', text: __( 'Para rexistrar este uso, identifica a caixa do comercio', 'anpa-socios' ) }) : null,
				]);
				ul.appendChild(li);
				items.push({ li: li, texto: paraBusca([o.titulo, o.desconto, o.descricion, o.condicions].join(' ')) });
			});
			var art = el('article', { class: 'anpa-colab-vantaxes-comercio' }, [
				el('div', { class: 'anpa-colab-vantaxes-cab' }, [
					el('h4', { class: 'anpa-colab-vantaxes-nome', text: nome }),
					cat ? el('p', { class: 'anpa-colab-categoria', text: cat }) : null,
				]),
				ul,
			]);
			lista.appendChild(art);
			indice.push({ art: art, texto: paraBusca(nome + ' ' + cat + ' ' + String(c.categoria || '')), items: items });
		});
		zona.appendChild(lista);
		zona.appendChild(ningun);

		var filtrar = function () {
			var palabras = paraBusca(busca.value).split(' ').filter(Boolean);
			var cumpre = function (texto) {
				return palabras.every(function (p) { return texto.indexOf(p) >= 0; });
			};
			var n = 0;
			indice.forEach(function (g) {
				var todo = cumpre(g.texto);
				var algunha = false;
				g.items.forEach(function (it) {
					var ve = todo || cumpre(g.texto + ' ' + it.texto);
					it.li.hidden = !ve;
					if (ve) { algunha = true; }
				});
				g.art.hidden = !algunha;
				if (algunha) { n += 1; }
			});
			/* translators: %d: number of shops */
			conta.textContent = sprintf( _n( '%d establecemento', '%d establecementos', n, 'anpa-socios' ), n );
			ningun.hidden = n > 0;
		};
		busca.addEventListener('input', filtrar);
		busca.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); busca.blur(); } });
		filtrar();
	}

	/* ── Step 3: result and offers ─────────────────────────────────── */

	function resultado(valida, titulo, texto) {
		var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('class', 'anpa-colab-resultado-icona');
		svg.setAttribute('aria-hidden', 'true');
		svg.setAttribute('focusable', 'false');
		var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
		path.setAttribute('fill', 'none');
		path.setAttribute('stroke', 'currentColor');
		path.setAttribute('stroke-width', '2.5');
		path.setAttribute('stroke-linecap', 'round');
		path.setAttribute('stroke-linejoin', 'round');
		path.setAttribute('d', valida ? 'M4 12.5l5 5L20 6.5' : 'M6 6l12 12M18 6L6 18');
		svg.appendChild(path);
		return el('div', { class: valida ? 'anpa-colab-resultado--valido' : 'anpa-colab-resultado--invalido', attrs: { role: 'status' } }, [
			svg,
			el('div', { class: 'anpa-colab-resultado-texto' }, [
				el('p', { class: 'anpa-colab-resultado-titulo', text: titulo }),
				texto ? el('p', { text: texto }) : null,
			]),
		]);
	}

	function renderPaso3() {
		limparVista();
		var sec = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-caixa-paso' }, [indicador(3)]);
		var h;
		if (!estado.valida) {
			h = cabeceira(__( 'Carné non válido', 'anpa-socios' ));
			h.classList.add('anpa-colab-visualmente-oculto');
			sec.appendChild(h);
			sec.appendChild(resultado(false, __( 'Carné non válido', 'anpa-socios' ), __( 'Pode estar caducado ou renovado. Pídelle á familia que abra o seu carné na área de socios. Non apliques ningunha oferta.', 'anpa-socios' )));
			sec.appendChild(el('div', { class: 'anpa-colab-accions' }, [
				botonOutroCarne('primario'),
			]));
			vista.appendChild(sec);
			enfocar(h);
			return;
		}
		h = cabeceira(__( 'Familia socia válida', 'anpa-socios' ));
		h.classList.add('anpa-colab-visualmente-oculto');
		sec.appendChild(h);
		sec.appendChild(resultado(true, __( 'Familia socia válida', 'anpa-socios' ), ''));

		var ofertas = estado.ofertas;
		if (!ofertas.length) {
			sec.appendChild(el('p', { class: 'anpa-colab-aviso', text: __( 'O teu comercio non ten ofertas publicadas en vigor neste momento.', 'anpa-socios' ) }));
			sec.appendChild(el('div', { class: 'anpa-colab-accions' }, [
				botonOutroCarne('primario'),
			]));
			vista.appendChild(sec);
			enfocar(h);
			return;
		}

		var limitadas = ofertas.filter(function (o) { return !ilimitada(o); });
		var directas = ofertas.filter(ilimitada);

		var grupo = 'anpa-colab-caixa-oferta';
		var lista = el('div', { class: 'anpa-colab-caixa-ofertas' });
		var fs = el('fieldset', { class: 'anpa-colab-campo anpa-colab-caixa-escolla' }, [
			el('legend', { class: 'anpa-colab-etiqueta', text: __( 'Escolle a oferta que vas aplicar', 'anpa-socios' ) }),
			lista,
		]);
		limitadas.forEach(function (o) {
			var id = parseInt(o.id, 10);
			if (!(id > 0)) { return; }
			var inputId = grupo + '-' + id;
			var input = el('input', { type: 'radio', name: grupo, id: inputId, value: String(id) });
			input.checked = estado.escollida === id;
			input.disabled = !o.disponible;
			input.addEventListener('change', function () { if (input.checked) { estado.escollida = id; } });
			var etiquetas = el('p', { class: 'anpa-colab-etiquetas' }, [
				el('span', { class: 'anpa-colab-etiqueta anpa-colab-etiqueta--restan' + (o.disponible ? '' : ' anpa-colab-etiqueta--esgotada'), text: textoRestan(o) }),
				' ',
				el('span', { class: 'anpa-colab-etiqueta' + (o.acumulable ? ' anpa-colab-etiqueta--si' : ''), text: o.acumulable ? __( 'Acumulable con outras ofertas', 'anpa-socios' ) : __( 'Non acumulable', 'anpa-socios' ) }),
				' ',
				etiquetaVixencia(o),
			]);
			var corpo = el('span', { class: 'anpa-colab-caixa-oferta-corpo' }, [
				o.desconto ? el('span', { class: 'anpa-colab-desconto', text: String(o.desconto) }) : null,
				el('strong', { class: 'anpa-colab-titulo', text: String(o.titulo || '') }),
				o.descricion ? el('span', { class: 'anpa-colab-texto', text: String(o.descricion) }) : null,
				o.condicions ? el('span', { class: 'anpa-colab-condicions', text: String(o.condicions) }) : null,
				etiquetas,
			]);
			lista.appendChild(el('label', {
				class: 'anpa-colab-caixa-oferta' + (o.disponible ? '' : ' anpa-colab-caixa-oferta--usada'),
				attrs: { for: inputId },
			}, [input, corpo]));
		});
		var aplicarB = null;
		if (limitadas.length) {
			sec.appendChild(fs);
			aplicarB = boton(__( 'Aplicar', 'anpa-socios' ), 'primario', aplicar);
			var hai = limitadas.some(function (o) { return o.disponible; });
			if (!hai) {
				aplicarB.disabled = true;
				sec.appendChild(el('p', { class: 'anpa-colab-aviso', text: directas.length
					? __( 'Esta familia xa usou todas as ofertas con límite do teu comercio.', 'anpa-socios' )
					: __( 'Esta familia xa usou todas as ofertas do teu comercio.', 'anpa-socios' ) }));
			}
			sec.appendChild(el('div', { class: 'anpa-colab-accions' }, [aplicarB]));
		}

		// Unlimited offers: shown, never registered (no apply button).
		if (directas.length) {
			var ul = el('ul', { class: 'anpa-colab-ofertas anpa-colab-caixa-directas-lista' });
			directas.forEach(function (o) {
				ul.appendChild(el('li', { class: 'anpa-colab-caixa-directa' }, [
					o.desconto ? el('span', { class: 'anpa-colab-desconto', text: String(o.desconto) }) : null,
					el('strong', { class: 'anpa-colab-titulo', text: String(o.titulo || '') }),
					o.descricion ? el('p', { class: 'anpa-colab-texto', text: String(o.descricion) }) : null,
					o.condicions ? el('p', { class: 'anpa-colab-condicions', text: String(o.condicions) }) : null,
					el('p', { class: 'anpa-colab-etiquetas' }, [
						el('span', { class: 'anpa-colab-etiqueta anpa-colab-etiqueta--si', text: __( 'Sen límite', 'anpa-socios' ) }),
						' ',
						el('span', { class: 'anpa-colab-etiqueta', text: o.acumulable ? __( 'Acumulable con outras ofertas', 'anpa-socios' ) : __( 'Non acumulable', 'anpa-socios' ) }),
						' ',
						etiquetaVixencia(o),
					]),
					el('p', { class: 'anpa-colab-caixa-directa-nota', text: __( 'Aplícaa directamente: non hai que rexistrala', 'anpa-socios' ) }),
				]));
			});
			sec.appendChild(el('div', { class: 'anpa-colab-caixa-directas' }, [
				el('h3', { class: 'anpa-colab-caixa-directas-titulo', text: __( 'Sen límite de usos', 'anpa-socios' ) }),
				ul,
			]));
		}

		sec.appendChild(el('div', { class: 'anpa-colab-accions' }, [
			botonOutroCarne(limitadas.length ? 'secundario' : 'primario'),
		]));
		vista.appendChild(sec);
		enfocar(h);
	}

	async function aplicar() {
		if (busyDepth > 0) { return; }
		var id = estado.escollida;
		var oferta = estado.ofertas.filter(function (o) { return parseInt(o.id, 10) === id; })[0];
		if (ilimitada(oferta)) {
			showMessage(__( 'Esta oferta non ten límite de usos: aplícaa directamente, non hai que rexistrala.', 'anpa-socios' ), 'info');
			return;
		}
		if (!oferta || !oferta.disponible) {
			showMessage(__( 'Escolle unha oferta dispoñible.', 'anpa-socios' ), 'error');
			var primeiro = vista.querySelector('input[type="radio"]:not(:disabled)');
			enfocar(primeiro);
			return;
		}
		var clave = lerClave();
		if (!clave) {
			esquecerClave();
			estado.comercio = '';
			pintarTopo();
			estado.pendenteFamilia = estado.familia;
			renderPaso1();
			showMessage(__( 'Pasou o tempo da caixa neste dispositivo: escanea de novo o QR do teu comercio.', 'anpa-socios' ), 'error');
			return;
		}
		showMessage('', 'info');
		var res = await api('POST', urls.aplicar, clave, { codigo: estado.familia, oferta_id: id });
		if (!res) { return; }
		if (!res.ok) {
			var c = codigoErro(res);
			if (c === 'anpa_colab_ilimitada') {
				// The offer became unlimited meanwhile: reload this family's offers.
				comprobarFamilia(estado.familia, __( 'Esta oferta non ten límite de usos: aplícaa directamente, non hai que rexistrala.', 'anpa-socios' ));
				return;
			}
			if (res.status === 403 || c === 'anpa_colab_familia_non_valida') {
				estado.valida = false;
				estado.ofertas = [];
				renderPaso3();
				return;
			}
			if (res.status === 404 || res.status === 409) {
				comprobarFamilia(estado.familia, errorMessage(res));
				return;
			}
			showMessage(errorMessage(res), 'error');
			return;
		}
		estado.ofertas = Array.isArray(res.data && res.data.ofertas) ? res.data.ofertas : estado.ofertas;
		estado.ultimoUso = {
			id: parseInt(res.data && res.data.uso_id, 10) || 0,
			oferta: id,
			titulo: String(oferta.titulo || ''),
			desconto: String(oferta.desconto || ''),
			ts: Date.now(),
		};
		renderConfirmacion();
	}

	function renderConfirmacion() {
		limparVista();
		var u = estado.ultimoUso;
		var h = cabeceira(__( 'Oferta aplicada', 'anpa-socios' ));
		h.classList.add('anpa-colab-visualmente-oculto');
		var sec = el('section', { class: 'anpa-colab-tarxeta-paso anpa-colab-caixa-paso' }, [h]);
		/* translators: 1: offer title, 2: time */
		sec.appendChild(resultado(true, __( 'Oferta aplicada', 'anpa-socios' ), sprintf( __( '«%1$s» ás %2$s.', 'anpa-socios' ), u.titulo, hora(u.ts) )));
		if (u.desconto) {
			sec.appendChild(el('p', {}, [el('span', { class: 'anpa-colab-desconto anpa-colab-desconto--grande', text: u.desconto })]));
		}
		var agora = estado.ofertas.filter(function (o) { return parseInt(o.id, 10) === u.oferta; })[0];
		if (agora) {
			sec.appendChild(el('p', {
				class: 'anpa-colab-intro',
				text: agora.disponible
					/* translators: %s: «Queda 1 uso», «Usos ilimitados»… */
					? sprintf( __( 'Para esta familia: %s.', 'anpa-socios' ), textoRestan(agora) )
					: (porDia(agora)
						? __( 'Esta familia xa usou hoxe esta vantaxe. Poderá usala de novo mañá.', 'anpa-socios' )
						: __( 'Esta familia xa non ten máis usos desta oferta.', 'anpa-socios' )),
			}));
		}

		var nota = el('p', { class: 'anpa-colab-axuda' });
		var desfacerB = boton(__( 'Desfacer', 'anpa-socios' ), 'perigo', desfacer, { attrs: { 'aria-describedby': 'anpa-colab-caixa-desfacer-nota' } });
		nota.id = 'anpa-colab-caixa-desfacer-nota';
		var actualizar = function () {
			var fin = u.ts + DESFACER_MS;
			if (Date.now() >= fin || !u.id) {
				desfacerB.disabled = true;
				delete desfacerB.dataset.colabBusy;
				nota.textContent = textoPrazoDesfacer();
				if (desfacerTimer) { window.clearInterval(desfacerTimer); desfacerTimer = null; }
				return;
			}
			/* translators: %s: time */
			/* translators: 1: time, 2: minutes */
			nota.textContent = sprintf( __( 'Se te equivocaches, podes desfacelo ata as %1$s (%2$d minutos).', 'anpa-socios' ), hora(fin), DESFACER_MIN );
		};
		actualizar();
		desfacerTimer = window.setInterval(actualizar, 15000);

		var seguinte = botonOutroCarne('primario');
		var accions = el('div', { class: 'anpa-colab-accions' }, [seguinte, desfacerB]);
		if (estado.ofertas.some(function (o) { return o.disponible && !ilimitada(o); })) {
			accions.appendChild(boton(__( 'Outra oferta para esta familia', 'anpa-socios' ), 'secundario', function () {
				estado.escollida = 0;
				estado.ultimoUso = null;
				renderPaso3();
			}));
		}
		sec.appendChild(accions);
		sec.appendChild(nota);
		vista.appendChild(sec);
		enfocar(h);
	}

	async function desfacer() {
		if (busyDepth > 0) { return; }
		var u = estado.ultimoUso;
		if (!u || !u.id) { return; }
		if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Desfacer o uso?', 'anpa-socios' ), texto: sprintf( /* translators: %s: offer title */ __( 'Desfacer o uso de «%s»? A familia recupera ese uso.', 'anpa-socios' ), u.titulo ), aceptar: __( 'Desfacer uso', 'anpa-socios' ), perigo: false }))) {
			return;
		}
		var clave = lerClave();
		if (!clave) {
			showMessage(__( 'Pasou o tempo da caixa neste dispositivo: escanea de novo o QR do teu comercio.', 'anpa-socios' ), 'error');
			return;
		}
		var res = await api('POST', urls.desfacer, clave, { codigo: estado.familia, uso_id: u.id });
		if (!res) { return; }
		if (!res.ok) {
			if (res.status === 403) {
				estado.valida = false;
				estado.ofertas = [];
				renderPaso3();
				return;
			}
			showMessage(errorMessage(res), 'error');
			return;
		}
		estado.ofertas = Array.isArray(res.data && res.data.ofertas) ? res.data.ofertas : estado.ofertas;
		estado.ultimoUso = null;
		estado.escollida = 0;
		renderPaso3();
		showMessage(__( 'Uso desfeito. A familia recupera ese uso.', 'anpa-socios' ), 'success');
	}

	/** «Escanear outro carné», from every state: forget this family, scan again. */
	function seguinteFamilia() {
		if (busyDepth > 0) { return; }
		limparFamilia();
		showMessage('', 'info');
		if (!lerClave() && estado.comercio) {
			// The key expired while serving: carry on with the public check.
			estado.comercio = '';
			pintarTopo();
			renderPaso2({ abrir: true });
			showMessage(__( 'Pasou o tempo da caixa neste dispositivo. Podes seguir comprobando carnés ou identificar de novo a caixa.', 'anpa-socios' ), 'info');
			return;
		}
		renderPaso2({ abrir: true });
	}

	/* ── Start ─────────────────────────────────────────────────────── */

	async function procesarFragmento(h) {
		var p = lerFragmento(h);
		var k = normalizar(p.k, LONX_CLAVE);
		var f = normalizar(p.f, LONX_FAMILIA);
		if (f) { estado.pendenteFamilia = f; }
		if (k) {
			await usarClave(k);
			return true;
		}
		return false;
	}

	async function iniciar() {
		var feito = await procesarFragmento(fragmentoInicial);
		fragmentoInicial = '';
		if (feito) { return; }
		var clave = lerClave();
		if (!clave) {
			if (estado.pendenteFamilia) {
				// A family card opened with the phone's camera on a device
				// that is not a till: the public check (flow A).
				var f = estado.pendenteFamilia;
				estado.pendenteFamilia = '';
				verificarPublico(f);
				return;
			}
			renderPaso1();
			return;
		}
		var res = await api('GET', urls.caixa, clave);
		if (!res) {
			if (!vista.firstChild) { renderPaso1(); }
			return;
		}
		if (!res.ok || !res.data || typeof res.data.comercio !== 'string') {
			renderPaso1();
			showMessage(errorMessage(res), 'error');
			return;
		}
		estado.horas = lerHoras(res.data);
		limitarClave(clave, estado.horas);
		estado.comercio = res.data.comercio;
		pintarTopo();
		var pendente = estado.pendenteFamilia;
		estado.pendenteFamilia = '';
		if (pendente) {
			comprobarFamilia(pendente);
			return;
		}
		renderPaso2();
	}

	// A QR opened in this same tab (only the fragment changes).
	window.addEventListener('hashchange', function () {
		var h = tomarFragmento();
		if (!h) { return; }
		limparFamilia();
		showMessage('', 'info');
		procesarFragmento(h).then(function (feito) {
			if (feito) { return; }
			if (estado.pendenteFamilia) {
				var f = estado.pendenteFamilia;
				estado.pendenteFamilia = '';
				comprobarFamilia(f);
			}
		});
	});

	iniciar();
})();
