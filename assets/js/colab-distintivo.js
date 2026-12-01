/**
 * Collaborators network (1.115.0): the «Establecemento colaborador» window
 * badge and the bare QR codes.
 *
 * One engine for ANPA → Colaboradores → «Materiais» and for the «O teu
 * distintivo» block of the shop panel (colab-portal.js). The badge is the
 * same for every shop: the association name and logo, fixed texts and a QR
 * to the public directory. It is built here as an SVG string; the PNG
 * (300 dpi) is that SVG drawn on a canvas, and «Imprimir» prints it from a
 * hidden frame with a page of the exact size and no margin.
 *
 * Every text comes translated from PHP (the `textos` of the configuration)
 * and is escaped for XML before it goes into the SVG. The logo is embedded
 * as a data URI; when it cannot be read (another origin without CORS, an
 * error, a type that is not an image) the badge goes out without it and a
 * notice says so. Nodes are built with createElement/textContent only.
 *
 * Configuration (JSON from ANPA_Socios_Colab_Materiais::config()):
 * { asociacion, logo, url, dominio, formatos: { a5: {...}, cadrado: {...} },
 *   qr_px, boton, aviso, textos: {...} }
 *
 * In the page: <div data-anpa-distintivo="distintivo" data-config="…"> and
 * <div data-anpa-distintivo="qr" data-qr-url="…" data-qr-ficheiro="…"
 * data-config="…">. The panel calls window.AnpaColabDistintivo.montar().
 *
 * Needs window.qrcode (assets/js/vendor/qrcode-generator.js).
 *
 * @since  1.115.0
 * @package ANPA_Socios
 */

(function (global) {
	'use strict';

	var NS = 'http://www.w3.org/2000/svg';
	var SANS = 'system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';
	// The member card's colours (area.js), so card and badge look alike.
	// Every text is ≥ 4.5:1 on its background, and the badge stays readable
	// printed in black and white (dark text on white or very light fills,
	// white text on the dark green header).
	var COR = {
		verde: '#1b5e3b',
		textoVerde: '#0f4a2e',
		pilula: '#bfe3f7',
		textoAzul: '#0d4a85',
		texto: '#1f1f1f',
		branco: '#ffffff',
		borde: '#cfe3d8',
	};
	var ORDE = ['a5', 'cadrado'];
	var LOGO_MAX = 3 * 1024 * 1024;
	var LOGO_TIPOS = /^image\/(png|jpe?g|gif|webp)$/;
	var DATA_LOGO = /^data:image\/(png|jpe?g|gif|webp);base64,[A-Za-z0-9+\/=]+$/;
	var MARXE_TEXTO = 1.06; // Room for a slightly wider font where the SVG is opened.
	var seq = 0;

	/* ── Escaping and numbers ─────────────────────────────────────── */

	/** Text for XML content or a quoted attribute (control characters dropped). */
	function escXml(s) {
		return String(s === undefined || s === null ? '' : s)
			.replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\uFFFE\uFFFF]/g, '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&apos;');
	}

	function n(v) {
		return String(Math.round(v * 1000) / 1000);
	}

	function texto(cfg, k) {
		var t = cfg && cfg.textos ? cfg.textos[k] : '';
		return typeof t === 'string' ? t : '';
	}

	function conValor(modelo, valor) {
		return String(modelo || '').replace('%s', String(valor || ''));
	}

	function urlSegura(u) {
		return typeof u === 'string' && /^https?:\/\//i.test(u) ? u : '';
	}

	/* ── Text measuring and wrapping (units: mm) ──────────────────── */

	var medidor = null;
	function ancho(t, tam, peso) {
		if (medidor === null) {
			medidor = false;
			try {
				if (typeof document !== 'undefined') {
					medidor = document.createElement('canvas').getContext('2d') || false;
				}
			} catch (_) {
				medidor = false;
			}
		}
		if (medidor) {
			medidor.font = peso + ' 100px ' + SANS;
			return medidor.measureText(String(t)).width / 100 * tam;
		}
		return String(t).length * tam * (peso >= 700 ? 0.62 : 0.56);
	}

	function cabe(t, max, tam, peso) {
		return ancho(t, tam, peso) * MARXE_TEXTO <= max;
	}

	function recortar(t, max, tam, peso) {
		var s = String(t);
		if (cabe(s, max, tam, peso)) { return s; }
		while (s.length > 1 && !cabe(s + '…', max, tam, peso)) { s = s.slice(0, -1); }
		return s.replace(/\s+$/, '') + '…';
	}

	function encher(palabras, max, tam, peso) {
		var linhas = [];
		var actual = '';
		palabras.forEach(function (p) {
			var proba = actual ? actual + ' ' + p : p;
			if (actual && !cabe(proba, max, tam, peso)) {
				linhas.push(actual);
				actual = p;
			} else {
				actual = proba;
			}
		});
		if (actual) { linhas.push(actual); }
		return linhas;
	}

	/** Two lines of similar width (no lone last word) when that fits too. */
	function equilibrar(linhas, max, tam, peso) {
		if (linhas.length !== 2) { return linhas; }
		var p = (linhas[0] + ' ' + linhas[1]).split(' ');
		var mellor = linhas;
		var peor = Math.max(ancho(linhas[0], tam, peso), ancho(linhas[1], tam, peso));
		for (var i = 1; i < p.length; i++) {
			var a = p.slice(0, i).join(' ');
			var b = p.slice(i).join(' ');
			var w = Math.max(ancho(a, tam, peso), ancho(b, tam, peso));
			if (w < peor && cabe(a, max, tam, peso) && cabe(b, max, tam, peso)) {
				mellor = [a, b];
				peor = w;
			}
		}
		return mellor;
	}

	/**
	 * Splits `t` into at most `maxLinhas` lines no wider than `max`. Fewer
	 * lines win while the font stays at 85 % of `tamMax` or more; then the
	 * largest size down to `tamMin` that fits. At the smallest size whatever
	 * is left over is cut with «…».
	 */
	function partir(t, max, tamMax, tamMin, maxLinhas, peso) {
		var palabras = String(t || '').replace(/\s+/g, ' ').trim().split(' ').filter(Boolean);
		if (!palabras.length) { return { linhas: [], tam: tamMax }; }
		for (var k = 1; k <= maxLinhas; k++) {
			var chan = k < maxLinhas ? Math.max(tamMin, tamMax * 0.85) : tamMin;
			for (var tam = tamMax; tam >= chan - 1e-9; tam -= 0.2) {
				var l = encher(palabras, max, tam, peso);
				var todas = l.every(function (x) { return cabe(x, max, tam, peso); });
				if (l.length <= k && todas) { return { linhas: equilibrar(l, max, tam, peso), tam: tam }; }
			}
		}
		var linhas = encher(palabras, max, tamMin, peso);
		if (linhas.length > maxLinhas) {
			linhas = linhas.slice(0, maxLinhas - 1).concat([linhas.slice(maxLinhas - 1).join(' ')]);
		}
		return {
			linhas: linhas.map(function (x) { return recortar(x, max, tamMin, peso); }),
			tam: tamMin,
		};
	}

	/**
	 * <text> lines centred on `centro` (vertical middle of the block).
	 * `ancla`: 'middle' (x = centre) or 'start' (x = left edge).
	 */
	function linhasTexto(b, x, centro, cor, peso, ancla, alto) {
		if (!b.linhas.length) { return ''; }
		var lh = b.tam * (alto || 1.16);
		var y0 = centro - (lh * (b.linhas.length - 1)) / 2 + b.tam * 0.35;
		return b.linhas.map(function (l, i) {
			return '<text x="' + n(x) + '" y="' + n(y0 + i * lh) + '" font-size="' + n(b.tam) + '" font-weight="' + peso + '"'
				+ ' fill="' + cor + '" text-anchor="' + ancla + '">' + escXml(l) + '</text>';
		}).join('');
	}

	/* ── QR ───────────────────────────────────────────────────────── */

	/** The QR modules of `url` (level M), or null. */
	function matrizQr(url) {
		if (!url || typeof global.qrcode !== 'function') { return null; }
		try {
			var qr = global.qrcode(0, 'M');
			qr.addData(String(url));
			qr.make();
			var lado = qr.getModuleCount();
			var filas = [];
			for (var r = 0; r < lado; r++) {
				var fila = [];
				for (var c = 0; c < lado; c++) { fila.push(!!qr.isDark(r, c)); }
				filas.push(fila);
			}
			return { n: lado, m: filas };
		} catch (_) {
			return null;
		}
	}

	/** Path data of the dark modules in module units (one rectangle per run). */
	function caminoQr(q) {
		var d = [];
		for (var r = 0; r < q.n; r++) {
			var c = 0;
			while (c < q.n) {
				if (!q.m[r][c]) { c++; continue; }
				var ini = c;
				while (c < q.n && q.m[r][c]) { c++; }
				d.push('M' + ini + ' ' + r + 'h' + (c - ini) + 'v1h-' + (c - ini) + 'z');
			}
		}
		return d.join('');
	}

	/**
	 * The QR inside a white rounded box with a green border: the box is
	 * `lado` wide; inside it, `pad` of plain white, then a quiet zone of four
	 * modules (at least) and the modules.
	 */
	function caixaQr(q, x, y, lado, pad) {
		var interior = lado - 2 * pad;
		var mod = interior / (q.n + 8);
		var ox = x + pad + 4 * mod;
		var oy = y + pad + 4 * mod;
		return '<rect x="' + n(x) + '" y="' + n(y) + '" width="' + n(lado) + '" height="' + n(lado) + '" rx="' + n(lado * 0.06) + '"'
			+ ' fill="' + COR.branco + '" stroke="' + COR.verde + '" stroke-width="' + n(Math.max(0.6, lado * 0.016)) + '"/>'
			+ '<path transform="translate(' + n(ox) + ' ' + n(oy) + ') scale(' + n(mod) + ')" d="' + caminoQr(q) + '" fill="#000000" shape-rendering="crispEdges"/>';
	}

	/* ── The badge ────────────────────────────────────────────────── */

	function cabeceiraSvg(ancho_, alto_, unidades, px) {
		var w = px ? String(px.w) : ancho_ + 'mm';
		var h = px ? String(px.h) : alto_ + 'mm';
		return '<svg xmlns="' + NS + '" xmlns:xlink="http://www.w3.org/1999/xlink" version="1.1"'
			+ ' width="' + w + '" height="' + h + '" viewBox="0 0 ' + unidades + '"'
			+ ' font-family="' + escXml(SANS) + '">';
	}

	/** The round logo in a white circle (nothing when there is no logo). */
	function logoSvg(logo, cx, cy, r, id) {
		if (!logo || !DATA_LOGO.test(logo.src)) { return ''; }
		var ri = r - Math.max(0.5, r * 0.08);
		var href = escXml(logo.src);
		var lado;
		var aspecto;
		if (logo.redondo) {
			lado = 2 * ri;
			aspecto = 'xMidYMid slice';
		} else {
			lado = 2 * ri * 0.72; // A wide logo fits whole in the square inside the circle.
			aspecto = 'xMidYMid meet';
		}
		return '<defs><clipPath id="' + id + '"><circle cx="' + n(cx) + '" cy="' + n(cy) + '" r="' + n(ri) + '"/></clipPath></defs>'
			+ '<circle cx="' + n(cx) + '" cy="' + n(cy) + '" r="' + n(r) + '" fill="' + COR.branco + '"/>'
			+ '<image x="' + n(cx - lado / 2) + '" y="' + n(cy - lado / 2) + '" width="' + n(lado) + '" height="' + n(lado) + '"'
			+ ' preserveAspectRatio="' + aspecto + '" clip-path="url(#' + id + ')" href="' + href + '" xlink:href="' + href + '"/>';
	}

	/** Frame with a green header band (rounded corners, no decoration). */
	function marcoSvg(W, H, m, r, altoCab, id) {
		var w = W - 2 * m;
		var h = H - 2 * m;
		return '<rect width="' + W + '" height="' + H + '" fill="' + COR.branco + '"/>'
			+ '<defs><clipPath id="' + id + '"><rect x="' + n(m) + '" y="' + n(m) + '" width="' + n(w) + '" height="' + n(h) + '" rx="' + n(r) + '"/></clipPath></defs>'
			+ '<g clip-path="url(#' + id + ')"><rect x="' + n(m) + '" y="' + n(m) + '" width="' + n(w) + '" height="' + n(altoCab) + '" fill="' + COR.verde + '"/></g>'
			+ '<rect x="' + n(m) + '" y="' + n(m) + '" width="' + n(w) + '" height="' + n(h) + '" rx="' + n(r) + '" fill="none" stroke="' + COR.verde + '" stroke-width="' + n(Math.max(0.8, W * 0.008)) + '"/>';
	}

	/** A pill (rounded box) with centred lines. */
	function pilulaSvg(b, cx, cy, maxAncho) {
		if (!b.linhas.length) { return ''; }
		var lh = b.tam * 1.16;
		var largo = 0;
		b.linhas.forEach(function (l) { largo = Math.max(largo, ancho(l, b.tam, 700) * MARXE_TEXTO); });
		var w = Math.min(maxAncho, largo + b.tam * 2.4);
		var h = lh * b.linhas.length + b.tam * 1.1;
		return '<rect x="' + n(cx - w / 2) + '" y="' + n(cy - h / 2) + '" width="' + n(w) + '" height="' + n(h) + '" rx="' + n(Math.min(h / 2, b.tam * 1.4)) + '" fill="' + COR.pilula + '"/>'
			+ linhasTexto(b, cx, cy, COR.textoVerde, 700, 'middle');
	}

	/** Height of a block of lines (same line height as linhasTexto()). */
	function altoLinhas(b, alto) {
		return b.linhas.length ? b.tam * (alto || 1.16) * b.linhas.length : 0;
	}

	/** Height of a pill (same as pilulaSvg()). */
	function altoPilula(b) {
		return b.linhas.length ? b.tam * 1.16 * b.linhas.length + b.tam * 1.1 : 0;
	}

	/**
	 * The association name in the header: beside the logo (left aligned) or,
	 * without a logo, centred; at most two lines, smaller before it is cut.
	 */
	function cabeceiraNome(cfg, logo, ids, W, m, altoCab, r, tamMax, tamMin) {
		var nome = String(cfg.asociacion || '');
		var cy = m + altoCab / 2;
		if (logo) {
			var cx = m + 4 + r;
			var x = cx + r + 5;
			return logoSvg(logo, cx, cy, r, ids.logo)
				+ linhasTexto(partir(nome, W - m - 4 - x, tamMax, tamMin, 2, 700), x, cy, COR.branco, 700, 'start', 1.12);
		}
		return linhasTexto(partir(nome, W - 2 * m - 12, tamMax, tamMin, 2, 700), W / 2, cy, COR.branco, 700, 'middle', 1.12);
	}

	/**
	 * A5 portrait, 148 × 210 mm (units: mm). The blocks are stacked and the
	 * QR box takes the room left (up to 80 mm). The texts below the header
	 * are 7 mm or more (capital letters about 5 mm), readable at 1–2 m.
	 */
	function corpoA5(cfg, q, logo, ids) {
		var W = 148;
		var H = 210;
		var m = 5;
		var altoCab = 28;
		var o = marcoSvg(W, H, m, 6, altoCab, ids.marco);
		var max = W - 2 * m - 10;
		o += cabeceiraNome(cfg, logo, ids, W, m, altoCab, 10.5, 6, 4.2);

		var bT = partir(texto(cfg, 'titular'), max, 10.5, 8.5, 2, 800);
		var bV = partir(texto(cfg, 'vantaxes'), max, 7.4, 7, 2, 600);
		var bP = partir(texto(cfg, 'carne'), max - 8, 7.2, 6.8, 2, 700);
		var bC = partir(texto(cfg, 'consulta'), max, 7.6, 7, 1, 700);
		var bD = partir(String(cfg.dominio || ''), max, 7.2, 6, 1, 600);
		var hT = altoLinhas(bT, 1.08);
		var hV = altoLinhas(bV);
		var hP = altoPilula(bP);
		var hC = altoLinhas(bC);
		var hD = altoLinhas(bD);
		var g = 2.6;
		var arriba = m + altoCab + 3;
		var abaixo = H - m - 4;
		// QR box: what is left, between 60 and 80 mm (modules ≥ 30 mm for any URL).
		var lado = Math.max(60, Math.min(80, abaixo - arriba - hT - hV - hP - hC - hD - 6 * g));
		var y = arriba;
		o += linhasTexto(bT, W / 2, y + hT / 2, COR.textoVerde, 800, 'middle', 1.08);
		y += hT + g;
		o += linhasTexto(bV, W / 2, y + hV / 2, COR.texto, 600, 'middle');
		y += hV + g;
		o += pilulaSvg(bP, W / 2, y + hP / 2, W - 2 * m - 8);
		y += hP + g + 1;
		o += caixaQr(q, (W - lado) / 2, y, lado, 2);
		y += lado + g;
		o += linhasTexto(bC, W / 2, y + hC / 2, COR.textoVerde, 700, 'middle');
		y += hC + 1;
		o += linhasTexto(bD, W / 2, y + hD / 2, COR.textoAzul, 600, 'middle');
		return o;
	}

	/**
	 * Square sticker, 120 × 120 mm (units: mm): header, title (one line when
	 * it fits), the advantages line, then the card reminder (left) beside
	 * the QR box (right, 45–52 mm), and under them the call and the web
	 * address. Texts below the header are at least 5 mm (capitals ≈ 3.5 mm).
	 */
	function corpoCadrado(cfg, q, logo, ids) {
		var W = 120;
		var m = 4;
		var altoCab = 16;
		var o = marcoSvg(W, W, m, 5, altoCab, ids.marco);
		var max = W - 2 * m - 8;
		o += cabeceiraNome(cfg, logo, ids, W, m, altoCab, 6.4, 4.4, 3);

		var bT = partir(texto(cfg, 'titular'), max, 7.2, 5.6, 2, 800);
		var bV = partir(texto(cfg, 'vantaxes'), max, 5.4, 5, 2, 600);
		var bC = partir(texto(cfg, 'consulta'), max, 5.6, 5, 1, 700);
		var bD = partir(String(cfg.dominio || ''), max, 5.4, 4.6, 1, 600);
		var hT = altoLinhas(bT, 1.08);
		var hV = altoLinhas(bV);
		var hC = altoLinhas(bC);
		var hD = altoLinhas(bD);
		var g = 2.4;
		var arriba = m + altoCab + 3;
		var abaixo = W - m - 2.5;
		var lado = Math.max(45, Math.min(52, abaixo - arriba - hT - hV - hC - hD - 4 * g - 1));
		var y = arriba;
		o += linhasTexto(bT, W / 2, y + hT / 2, COR.textoVerde, 800, 'middle', 1.08);
		y += hT + g;
		o += linhasTexto(bV, W / 2, y + hV / 2, COR.texto, 600, 'middle');
		y += hV + g;
		// QR box (modules ≥ 28 mm for any URL) on the right; the card reminder in the column left of it.
		var qx = W - m - 4 - lado;
		o += caixaQr(q, qx, y, lado, 1.5);
		var colAncho = qx - (m + 4) - 4;
		o += pilulaSvg(partir(texto(cfg, 'carne'), colAncho - 8, 5.4, 5, 3, 700), m + 4 + colAncho / 2, y + lado / 2, colAncho);
		y += lado + g;
		o += linhasTexto(bC, W / 2, y + hC / 2, COR.textoVerde, 700, 'middle');
		y += hC + 1;
		o += linhasTexto(bD, W / 2, y + hD / 2, COR.textoAzul, 600, 'middle');
		return o;
	}

	/**
	 * The badge as an SVG string ('' when the QR cannot be made). `px`
	 * ({w, h}) sizes it in pixels for the PNG; without it the size is in mm.
	 */
	function svgDistintivo(formato, cfg, logo, px) {
		var q = matrizQr(cfg && cfg.url);
		if (!q) { return ''; }
		seq += 1;
		var ids = { marco: 'anpa-dist-marco-' + seq, logo: 'anpa-dist-logo-' + seq };
		if (formato === 'cadrado') {
			return cabeceiraSvg(120, 120, '120 120', px) + corpoCadrado(cfg, q, logo, ids) + '</svg>';
		}
		return cabeceiraSvg(148, 210, '148 210', px) + corpoA5(cfg, q, logo, ids) + '</svg>';
	}

	/** A bare QR code (white quiet zone of four modules), `lado` px wide. */
	function svgQr(url, minPx) {
		var q = matrizQr(url);
		if (!q) { return null; }
		var t = q.n + 8;
		var lado = Math.ceil((minPx || 1200) / t) * t;
		return {
			lado: lado,
			svg: '<svg xmlns="' + NS + '" version="1.1" width="' + lado + '" height="' + lado + '" viewBox="0 0 ' + t + ' ' + t + '">'
				+ '<rect width="' + t + '" height="' + t + '" fill="#ffffff"/>'
				+ '<path transform="translate(4 4)" d="' + caminoQr(q) + '" fill="#000000" shape-rendering="crispEdges"/></svg>',
		};
	}

	/* ── Logo as a data URI ───────────────────────────────────────── */

	var logos = {};

	function lerDataUri(blob) {
		return new Promise(function (resolve, reject) {
			var fr = new FileReader();
			fr.onload = function () { resolve(String(fr.result || '')); };
			fr.onerror = function () { reject(new Error('read')); };
			fr.readAsDataURL(blob);
		});
	}

	function medirLogo(src) {
		return new Promise(function (resolve, reject) {
			var img = new Image();
			img.onload = function () {
				var w = img.naturalWidth || 0;
				var h = img.naturalHeight || 0;
				if (!(w > 0 && h > 0)) { reject(new Error('size')); return; }
				var r = w / h;
				resolve({ src: src, redondo: r >= 0.8 && r <= 1.25 });
			};
			img.onerror = function () { reject(new Error('img')); };
			img.src = src;
		});
	}

	/**
	 * The logo read into a data URI, or null. Same origin: with the cookies;
	 * another origin: without them, and it only works when that server allows
	 * it (CORS). Never longer than ten seconds.
	 */
	function cargarLogo(url) {
		var u = urlSegura(url);
		if (!u || typeof fetch !== 'function' || typeof FileReader !== 'function') { return Promise.resolve(null); }
		if (!logos[u]) {
			var mesma = false;
			try { mesma = new URL(u, global.location.href).origin === global.location.origin; } catch (_) { mesma = false; }
			var ler = fetch(u, { credentials: mesma ? 'same-origin' : 'omit', mode: mesma ? 'same-origin' : 'cors' })
				.then(function (r) {
					if (!r.ok) { throw new Error('http'); }
					return r.blob();
				})
				.then(function (b) {
					if (!LOGO_TIPOS.test(String(b.type || '').toLowerCase()) || b.size > LOGO_MAX) { throw new Error('type'); }
					return lerDataUri(b);
				})
				.then(function (src) {
					if (!DATA_LOGO.test(src)) { throw new Error('uri'); }
					return medirLogo(src);
				})
				.catch(function () { return null; });
			var tempo = new Promise(function (resolve) { global.setTimeout(function () { resolve(null); }, 10000); });
			logos[u] = Promise.race([ler, tempo]);
		}
		return logos[u];
	}

	/* ── PNG, SVG file and printing ───────────────────────────────── */

	var taboaCrc = null;
	function crc32(bytes) {
		if (!taboaCrc) {
			taboaCrc = [];
			for (var k = 0; k < 256; k++) {
				var c = k;
				for (var j = 0; j < 8; j++) { c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1; }
				taboaCrc.push(c >>> 0);
			}
		}
		var crc = 0xFFFFFFFF;
		for (var i = 0; i < bytes.length; i++) { crc = taboaCrc[(crc ^ bytes[i]) & 0xFF] ^ (crc >>> 8); }
		return (crc ^ 0xFFFFFFFF) >>> 0;
	}

	/** Adds a pHYs chunk (300 dpi) after the IHDR of a PNG; the blob as it was on any doubt. */
	function con300ppp(blob) {
		if (!blob || typeof blob.arrayBuffer !== 'function') { return Promise.resolve(blob); }
		return blob.arrayBuffer().then(function (buf) {
			var b = new Uint8Array(buf);
			// Signature (8) + IHDR chunk (4 length + 4 type + 13 data + 4 CRC) = 33.
			if (b.length < 33 || b[12] !== 0x49 || b[13] !== 0x48 || b[14] !== 0x44 || b[15] !== 0x52) { return blob; }
			// Only one pHYs is allowed: leave a PNG that already has one as it is.
			var lido = new DataView(buf);
			for (var pos = 8; pos + 8 <= b.length;) {
				var tipo = String.fromCharCode(b[pos + 4], b[pos + 5], b[pos + 6], b[pos + 7]);
				if (tipo === 'pHYs') { return blob; }
				if (tipo === 'IDAT' || tipo === 'IEND') { break; }
				pos += 12 + lido.getUint32(pos);
			}
			var ppm = 11811; // 300 dpi in pixels per metre.
			var chunk = new Uint8Array(21);
			var dv = new DataView(chunk.buffer);
			dv.setUint32(0, 9);
			chunk.set([0x70, 0x48, 0x59, 0x73], 4); // «pHYs».
			dv.setUint32(8, ppm);
			dv.setUint32(12, ppm);
			chunk[16] = 1; // Unit: metre.
			dv.setUint32(17, crc32(chunk.subarray(4, 17)));
			return new Blob([b.subarray(0, 33), chunk, b.subarray(33)], { type: 'image/png' });
		}).catch(function () { return blob; });
	}

	/** Draws an SVG string on a w × h canvas (white background) and returns a PNG blob. */
	function pngDeSvg(svg, w, h) {
		return new Promise(function (resolve, reject) {
			var img = new Image();
			img.onload = function () {
				try {
					var canvas = document.createElement('canvas');
					canvas.width = w;
					canvas.height = h;
					var ctx = canvas.getContext('2d');
					if (!ctx || typeof canvas.toBlob !== 'function') { reject(new Error('canvas')); return; }
					ctx.fillStyle = '#ffffff';
					ctx.fillRect(0, 0, w, h);
					ctx.drawImage(img, 0, 0, w, h);
					canvas.toBlob(function (b) {
						if (b) { resolve(b); } else { reject(new Error('blob')); }
					}, 'image/png');
				} catch (e) {
					reject(e);
				}
			};
			img.onerror = function () { reject(new Error('svg')); };
			img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
		});
	}

	function descargar(blob, nome) {
		var u = URL.createObjectURL(blob);
		var a = document.createElement('a');
		a.href = u;
		a.setAttribute('download', nome);
		a.hidden = true;
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		global.setTimeout(function () { URL.revokeObjectURL(u); }, 30000);
	}

	function descargarSvg(svg, nome) {
		descargar(new Blob(['<?xml version="1.0" encoding="UTF-8"?>\n', svg], { type: 'image/svg+xml;charset=utf-8' }), nome);
	}

	/**
	 * Prints `svg` (sized in mm) alone, from a hidden frame whose page is
	 * exactly ancho × alto mm with no margin.
	 */
	function imprimir(svg, anchoMm, altoMm, titulo) {
		var marco = document.createElement('iframe');
		marco.setAttribute('aria-hidden', 'true');
		marco.setAttribute('tabindex', '-1');
		marco.style.position = 'fixed';
		marco.style.right = '0';
		marco.style.bottom = '0';
		marco.style.width = '0';
		marco.style.height = '0';
		marco.style.border = '0';
		document.body.appendChild(marco);
		var quitar = function () {
			if (marco.parentNode) { marco.parentNode.removeChild(marco); }
		};
		var win = marco.contentWindow;
		var doc = win && win.document;
		if (!doc) {
			quitar();
			return false;
		}
		var w = n(anchoMm) + 'mm';
		var h = n(altoMm) + 'mm';
		doc.open();
		doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>' + escXml(titulo) + '</title><style>'
			+ '@page{size:' + w + ' ' + h + ';margin:0}'
			+ 'html,body{margin:0;padding:0;background:#fff}'
			+ 'svg{display:block;width:' + w + ';height:' + h + '}'
			+ '*{-webkit-print-color-adjust:exact;print-color-adjust:exact}'
			+ '</style></head><body>' + svg + '</body></html>');
		doc.close();
		global.setTimeout(function () {
			try {
				win.addEventListener('afterprint', function () { global.setTimeout(quitar, 500); });
				win.focus();
				win.print();
			} catch (_) {
				quitar();
				return;
			}
			global.setTimeout(quitar, 60000); // In case afterprint never comes.
		}, 300);
		return true;
	}

	/* ── Building the blocks ──────────────────────────────────────── */

	function elemento(tag, clase, txt) {
		var e = document.createElement(tag);
		if (clase) { e.className = clase; }
		if (txt !== undefined && txt !== null) { e.textContent = String(txt); }
		return e;
	}

	function boton(cfg, txt) {
		var b = elemento('button', String(cfg.boton || 'button'), txt);
		b.type = 'button';
		return b;
	}

	/** A notice line in the block (escaped text only). */
	function aviso(caixa, cfg, txt) {
		caixa.textContent = '';
		if (!txt) {
			caixa.hidden = true;
			return;
		}
		var clase = String(cfg.aviso || '');
		if (/\bnotice\b/.test(clase)) {
			var d = elemento('div', clase);
			d.appendChild(elemento('p', '', txt));
			caixa.appendChild(d);
		} else {
			caixa.appendChild(elemento('p', clase, txt));
		}
		caixa.hidden = false;
	}

	function imaxeSvg(svg, alt, anchoCss) {
		var img = elemento('img', 'anpa-distintivo-vista');
		img.alt = alt;
		img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
		img.style.display = 'block';
		img.style.width = anchoCss;
		img.style.maxWidth = '100%';
		img.style.height = 'auto';
		img.style.background = '#ffffff';
		img.style.boxShadow = '0 1px 4px rgba(0,0,0,0.18)';
		return img;
	}

	function fila() {
		var d = elemento('div', 'anpa-distintivo-accions');
		d.style.display = 'flex';
		d.style.flexWrap = 'wrap';
		d.style.gap = '8px';
		d.style.marginTop = '10px';
		return d;
	}

	/**
	 * The badge block: one card per format with its preview and the three
	 * buttons. Does nothing without a QR address.
	 */
	function montar(host, cfg) {
		if (!host || !cfg || !urlSegura(cfg.url)) { return false; }
		host.textContent = '';
		var avisos = elemento('div', 'anpa-distintivo-avisos');
		avisos.setAttribute('role', 'status');
		avisos.setAttribute('aria-live', 'polite');
		avisos.hidden = true;
		var grella = elemento('div', 'anpa-distintivo-grella');
		grella.style.display = 'flex';
		grella.style.flexWrap = 'wrap';
		grella.style.gap = '28px';
		grella.style.alignItems = 'flex-start';
		var estado = elemento('p', 'anpa-distintivo-preparando', texto(cfg, 'preparando'));
		host.appendChild(avisos);
		host.appendChild(estado);
		host.appendChild(grella);

		if (!matrizQr(cfg.url)) {
			estado.hidden = true;
			aviso(avisos, cfg, texto(cfg, 'erro_qr'));
			return false;
		}

		cargarLogo(cfg.logo).then(function (logo) {
			estado.hidden = true;
			if (urlSegura(cfg.logo) && !logo) { aviso(avisos, cfg, texto(cfg, 'sen_logo')); }
			ORDE.forEach(function (k) {
				var f = cfg.formatos && cfg.formatos[k];
				if (!f) { return; }
				var nomeFormato = texto(cfg, k);
				var vista = svgDistintivo(k, cfg, logo, null);
				if (!vista) { return; }
				var tarxeta = elemento('figure', 'anpa-distintivo-formato');
				tarxeta.style.margin = '0';
				tarxeta.style.width = k === 'a5' ? '260px' : '240px';
				tarxeta.style.maxWidth = '100%';
				tarxeta.appendChild(imaxeSvg(vista, conValor(texto(cfg, 'vista_previa'), nomeFormato), '100%'));
				var pe = elemento('figcaption', '', nomeFormato);
				pe.style.marginTop = '8px';
				pe.style.fontWeight = '600';
				tarxeta.appendChild(pe);
				var accions = fila();
				var ficheiro = 'distintivo-establecemento-colaborador-' + (k === 'a5' ? 'a5' : '12x12cm');
				var bPng = boton(cfg, texto(cfg, 'png'));
				bPng.addEventListener('click', function () {
					bPng.disabled = true;
					pngDeSvg(svgDistintivo(k, cfg, logo, { w: f.ancho_px, h: f.alto_px }), f.ancho_px, f.alto_px)
						.then(con300ppp)
						.then(function (b) { descargar(b, ficheiro + '.png'); })
						.catch(function () { aviso(avisos, cfg, texto(cfg, 'erro_png')); })
						.then(function () { bPng.disabled = false; });
				});
				var bSvg = boton(cfg, texto(cfg, 'svg'));
				bSvg.addEventListener('click', function () {
					descargarSvg(svgDistintivo(k, cfg, logo, null), ficheiro + '.svg');
				});
				var bImp = boton(cfg, texto(cfg, 'imprimir'));
				bImp.addEventListener('click', function () {
					var ok = false;
					try { ok = imprimir(svgDistintivo(k, cfg, logo, null), f.ancho_mm, f.alto_mm, texto(cfg, 'titulo_impresion')); } catch (_) { ok = false; }
					if (!ok) { aviso(avisos, cfg, texto(cfg, 'erro_imprimir')); }
				});
				accions.appendChild(bPng);
				accions.appendChild(bSvg);
				accions.appendChild(bImp);
				tarxeta.appendChild(accions);
				grella.appendChild(tarxeta);
			});
		}).catch(function () {
			estado.hidden = true;
			aviso(avisos, cfg, texto(cfg, 'erro_qr'));
		});
		return true;
	}

	/** A bare QR code: preview, PNG (≥ qr_px) and SVG. */
	function montarQr(host, cfg, url, ficheiro) {
		if (!host || !cfg) { return false; }
		var u = urlSegura(url);
		host.textContent = '';
		var avisos = elemento('div', 'anpa-distintivo-avisos');
		avisos.setAttribute('role', 'status');
		avisos.setAttribute('aria-live', 'polite');
		avisos.hidden = true;
		host.appendChild(avisos);
		var qr = u ? svgQr(u, parseInt(cfg.qr_px, 10) || 1200) : null;
		if (!qr) {
			aviso(avisos, cfg, texto(cfg, 'erro_qr'));
			return false;
		}
		var nome = /^[a-z0-9\-]+$/.test(String(ficheiro || '')) ? String(ficheiro) : 'qr';
		host.appendChild(imaxeSvg(qr.svg, conValor(texto(cfg, 'vista_qr'), u), '180px'));
		var accions = fila();
		var bPng = boton(cfg, texto(cfg, 'png'));
		bPng.addEventListener('click', function () {
			bPng.disabled = true;
			pngDeSvg(qr.svg, qr.lado, qr.lado)
				.then(function (b) { descargar(b, nome + '.png'); })
				.catch(function () { aviso(avisos, cfg, texto(cfg, 'erro_png')); })
				.then(function () { bPng.disabled = false; });
		});
		var bSvg = boton(cfg, texto(cfg, 'svg'));
		bSvg.addEventListener('click', function () { descargarSvg(qr.svg, nome + '.svg'); });
		accions.appendChild(bPng);
		accions.appendChild(bSvg);
		host.appendChild(accions);
		return true;
	}

	function lerConfig(s) {
		try {
			var c = JSON.parse(String(s || ''));
			return c && typeof c === 'object' ? c : null;
		} catch (_) {
			return null;
		}
	}

	function iniciar() {
		var nodos = document.querySelectorAll('[data-anpa-distintivo]');
		Array.prototype.forEach.call(nodos, function (nodo) {
			var cfg = lerConfig(nodo.getAttribute('data-config'));
			if (!cfg) { return; }
			var tipo = nodo.getAttribute('data-anpa-distintivo');
			if (tipo === 'distintivo') {
				montar(nodo, cfg);
			} else if (tipo === 'qr') {
				montarQr(nodo, cfg, nodo.getAttribute('data-qr-url'), nodo.getAttribute('data-qr-ficheiro'));
			}
		});
	}

	global.AnpaColabDistintivo = {
		con300ppp: con300ppp,
		montar: montar,
		montarQr: montarQr,
		svgDistintivo: svgDistintivo,
		svgQr: svgQr,
		escXml: escXml,
	};

	if (typeof document !== 'undefined') {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', iniciar);
		} else {
			iniciar();
		}
	}
}(typeof window !== 'undefined' ? window : this));
