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
 * 1.118.0: the same engine draws three more pieces over the illustrations
 * of assets/img/colab/materiais/ — the recruiting poster (A4 and A3, QR to
 * «Quero colaborar»), the counter sheet «Como comprobar o carné» (A6) and
 * the image for networks (1080 × 1350 px): <div data-anpa-distintivo="peza"
 * data-peza="cartel|mostrador|redes" data-config="…"> (configuration from
 * ANPA_Socios_Colab_Materiais::config_pezas()); the panel calls
 * montarPeza(). Every text is editable by the junta, so every text place is
 * fitted: split into its few lines, smaller down to a readable minimum and,
 * only then, cut with «…»; when the whole stack still does not fit its area,
 * every size goes down together (axustar()). Illustrations are embedded as
 * data URIs like the logo; one that cannot be read leaves the piece without
 * it and a notice says so. Text, logo and QR are vector shapes above them.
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
	// 1.120.1: the big titles (badge, poster, image for networks) in a bold serif, as in the campaign design.
	var SERIF = "Georgia, 'Times New Roman', Times, serif";
	var FONTE_SERIF = ' font-family="' + escXml(SERIF) + '"';
	// The member card's colours (area.js), so card and badge look alike.
	// Every text is ≥ 4.5:1 on its background, and the badge stays readable
	// printed in black and white (dark text on white or very light fills,
	// white text on the dark green header).
	var COR_BASE = {
		verde: '#1d4f42',
		textoVerde: '#0f4a2e',
		pilula: '#bfe3f7',
		textoAzul: '#0d4a85',
		texto: '#1f1f1f',
		branco: '#ffffff',
		borde: '#cfe3d8',
		// 1.118.0: the poster, the counter sheet and the image for networks.
		// 1.120.0: the campaign palette («Rede de colaboradores · Rúa de Ames»).
		verdeEscuro: '#153d34',
		crema: '#f8f0e4',
		// 1.120.1: the lines and the shop icon of the badge (≥ 4.5:1 on white).
		terracota: '#a0492f',
	};
	// 1.124.0: the colours in use. aplicarCores() sets them from the config
	// at the start of every drawing; without `cores` they are COR_BASE.
	var COR = {};
	var ROL_COR = { verde: 'principal', verdeEscuro: 'escuro', terracota: 'acento', crema: 'fondo', pilula: 'suave', texto: 'texto' };
	var HEX_COR = /^#[0-9a-fA-F]{6}$/;

	/** The colour of a role from `cfg.cores`: only a plain #rrggbb, else the default one. */
	function corDe(cfg, rol) {
		var c = cfg && cfg.cores && typeof cfg.cores === 'object' ? cfg.cores[ROL_COR[rol]] : '';
		return typeof c === 'string' && HEX_COR.test(c) ? c.toLowerCase() : COR_BASE[rol];
	}

	function aplicarCores(cfg) {
		Object.keys(COR_BASE).forEach(function (k) {
			COR[k] = Object.prototype.hasOwnProperty.call(ROL_COR, k) ? corDe(cfg, k) : COR_BASE[k];
		});
	}
	aplicarCores(null);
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
	function ancho(t, tam, peso, fam) {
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
			medidor.font = peso + ' 100px ' + (fam || SANS);
			return medidor.measureText(String(t)).width / 100 * tam;
		}
		return String(t).length * tam * (peso >= 700 ? 0.62 : 0.56) * (fam ? 1.04 : 1);
	}

	function cabe(t, max, tam, peso, fam) {
		return ancho(t, tam, peso, fam) * MARXE_TEXTO <= max;
	}

	function recortar(t, max, tam, peso, fam) {
		var s = String(t);
		if (cabe(s, max, tam, peso, fam)) { return s; }
		while (s.length > 1 && !cabe(s + '…', max, tam, peso, fam)) { s = s.slice(0, -1); }
		return s.replace(/\s+$/, '') + '…';
	}

	function encher(palabras, max, tam, peso, fam) {
		var linhas = [];
		var actual = '';
		palabras.forEach(function (p) {
			var proba = actual ? actual + ' ' + p : p;
			if (actual && !cabe(proba, max, tam, peso, fam)) {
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
	function equilibrar(linhas, max, tam, peso, fam) {
		if (linhas.length !== 2) { return linhas; }
		var p = (linhas[0] + ' ' + linhas[1]).split(' ');
		var mellor = linhas;
		var peor = Math.max(ancho(linhas[0], tam, peso, fam), ancho(linhas[1], tam, peso, fam));
		for (var i = 1; i < p.length; i++) {
			var a = p.slice(0, i).join(' ');
			var b = p.slice(i).join(' ');
			var w = Math.max(ancho(a, tam, peso, fam), ancho(b, tam, peso, fam));
			if (w < peor && cabe(a, max, tam, peso, fam) && cabe(b, max, tam, peso, fam)) {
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
	 * is left over is cut with «…». 1.120.1: `fam` (optional) is the font
	 * family it is measured in (SERIF for the big titles; default SANS).
	 */
	function partir(t, max, tamMax, tamMin, maxLinhas, peso, fam) {
		var palabras = String(t || '').replace(/\s+/g, ' ').trim().split(' ').filter(Boolean);
		if (!palabras.length) { return { linhas: [], tam: tamMax }; }
		for (var k = 1; k <= maxLinhas; k++) {
			var chan = k < maxLinhas ? Math.max(tamMin, tamMax * 0.85) : tamMin;
			for (var tam = tamMax; tam >= chan - 1e-9; tam -= 0.2) {
				var l = encher(palabras, max, tam, peso, fam);
				var todas = l.every(function (x) { return cabe(x, max, tam, peso, fam); });
				if (l.length <= k && todas) { return { linhas: equilibrar(l, max, tam, peso, fam), tam: tam }; }
			}
		}
		var linhas = encher(palabras, max, tamMin, peso, fam);
		if (linhas.length > maxLinhas) {
			linhas = linhas.slice(0, maxLinhas - 1).concat([linhas.slice(maxLinhas - 1).join(' ')]);
		}
		linhas = linhas.map(function (x) { return recortar(x, max, tamMin, peso, fam); });
		// 1.118.0: counted, so axustar() prefers smaller texts to cut ones.
		var cortado = linhas.join(' ') !== palabras.join(' ');
		if (cortado) { cortes += 1; }
		return { linhas: linhas, tam: tamMin, cortado: cortado };
	}

	/** 1.118.0: texts cut with «…» since axustar() last reset it. */
	var cortes = 0;

	/**
	 * 1.118.0: a paragraph (notes, the text of a step): at size `tam` on
	 * as many lines as it needs up to `maxLinhas`, so paragraphs side by side
	 * keep one size; only a longer one goes through partir() (smaller, then «…»).
	 */
	function parrafo(t, max, tam, tamMin, maxLinhas, peso) {
		var palabras = String(t || '').replace(/\s+/g, ' ').trim().split(' ').filter(Boolean);
		if (!palabras.length) { return { linhas: [], tam: tam }; }
		var l = encher(palabras, max, tam, peso);
		if (l.length <= maxLinhas && l.every(function (x) { return cabe(x, max, tam, peso); })) {
			return { linhas: equilibrar(l, max, tam, peso), tam: tam };
		}
		return partir(t, max, tam, tamMin, maxLinhas, peso);
	}

	/**
	 * <text> lines centred on `centro` (vertical middle of the block).
	 * `ancla`: 'middle' (x = centre), 'start' (x = left edge) or 'end'
	 * (x = right edge). `extra`: more attributes, only constants of this file.
	 */
	function linhasTexto(b, x, centro, cor, peso, ancla, alto, extra) {
		if (!b.linhas.length) { return ''; }
		var lh = b.tam * (alto || 1.16);
		var y0 = centro - (lh * (b.linhas.length - 1)) / 2 + b.tam * 0.35;
		return b.linhas.map(function (l, i) {
			return '<text x="' + n(x) + '" y="' + n(y0 + i * lh) + '" font-size="' + n(b.tam) + '" font-weight="' + peso + '"'
				+ ' fill="' + cor + '"' + (extra || '') + ' text-anchor="' + ancla + '">' + escXml(l) + '</text>';
		}).join('');
	}

	/** The same lines, from `arriba` down (returns the SVG; the height is altoLinhas()). */
	function linhasDende(b, x, arriba, cor, peso, ancla, alto, extra) {
		return linhasTexto(b, x, arriba + altoLinhas(b, alto) / 2, cor, peso, ancla, alto, extra);
	}

	/** A size `v` scaled by `s`, never below `min`. */
	function mx(v, min, s) {
		return Math.max(min, v * s);
	}

	/**
	 * Draws with `debuxo(s)` (which returns { svg, cabe }) at full size and,
	 * while it does not fit, or it cuts more texts with «…» than the
	 * smallest drawing does, with every size a little smaller, down to `min`
	 * of it. Each text keeps its own readable minimum, so at the end the
	 * stack is the one the longest allowed texts were measured for.
	 */
	function axustar(debuxo, min) {
		var sMin = min || 0.5;
		cortes = 0;
		var pequeno = debuxo(sMin);
		var cortesMin = cortes;
		for (var s = 1; s > sMin + 1e-9; s -= 0.04) {
			cortes = 0;
			var r = debuxo(s);
			if (r.cabe && cortes <= cortesMin) { return r.svg; }
		}
		return pequeno.svg;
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

	/**
	 * 1.120.1: the badge's frame, as the campaign sticker: white, with a thin
	 * rounded dark green border (no header band).
	 */
	function marcoSvg(W, H, m, r) {
		return '<rect width="' + W + '" height="' + H + '" fill="' + COR.branco + '"/>'
			+ '<rect x="' + n(m) + '" y="' + n(m) + '" width="' + n(W - 2 * m) + '" height="' + n(H - 2 * m) + '" rx="' + n(r) + '"'
			+ ' fill="none" stroke="' + COR.verde + '" stroke-width="' + n(Math.max(0.6, W * 0.0075)) + '"/>';
	}

	/** Height of a block of lines (same line height as linhasTexto()). */
	function altoLinhas(b, alto) {
		return b.linhas.length ? b.tam * (alto || 1.16) * b.linhas.length : 0;
	}

	/**
	 * 1.120.1: the top of the badge: the round logo centred or, without a
	 * logo, the association name in its place (two lines at most).
	 */
	function logoCentro(cfg, logo, ids, W, arriba, r, max, tamMax, tamMin) {
		if (logo) { return logoSvg(logo, W / 2, arriba + r, r, ids.logo); }
		var b = partir(String(cfg.asociacion || ''), max, tamMax, tamMin, 2, 700);
		return linhasTexto(b, W / 2, arriba + r, COR.verde, 700, 'middle', 1.12);
	}

	/**
	 * 1.120.1: the network line («REDE DE COLABORADORES»): small capitals,
	 * spaced, between two short terracotta lines. `cy`: its vertical middle.
	 */
	function etiquetaRede(t, cx, cy, max, tam, tamMin, trazo, oco) {
		var esp = 0.12; // Letter spacing, em.
		// The spacing makes each letter about 20 % wider than measured.
		var b = partir(String(t || '').toUpperCase(), (max - 2 * (trazo + oco)) / 1.2, tam, tamMin, 1, 700);
		if (!b.linhas.length) { return ''; }
		var l = b.linhas[0];
		var w = ancho(l, b.tam, 700) * MARXE_TEXTO + esp * b.tam * Math.max(0, l.length - 1);
		var g = ' stroke="' + COR.terracota + '" stroke-width="' + n(Math.max(0.35, tam * 0.1)) + '" stroke-linecap="round"';
		var x1 = cx - w / 2 - oco;
		var x2 = cx + w / 2 + oco;
		return '<line x1="' + n(x1 - trazo) + '" y1="' + n(cy) + '" x2="' + n(x1) + '" y2="' + n(cy) + '"' + g + '/>'
			+ '<line x1="' + n(x2) + '" y1="' + n(cy) + '" x2="' + n(x2 + trazo) + '" y2="' + n(cy) + '"' + g + '/>'
			// The spacing is shared out on both sides of the centre.
			+ linhasTexto(b, cx + esp * b.tam / 2, cy, COR.verde, 700, 'middle', 1, ' letter-spacing="' + n(esp * b.tam) + '"');
	}

	/**
	 * 1.120.1: the shop icon (an awning over a shop front), terracotta
	 * outline, drawn `w` wide from (x, y) (height: w × 20 / 24).
	 */
	function iconaTenda(x, y, w) {
		var e = w / 24;
		return '<g transform="translate(' + n(x) + ' ' + n(y) + ') scale(' + n(e) + ')" fill="none" stroke="' + COR.terracota + '"'
			+ ' stroke-width="1.3" stroke-linejoin="round" stroke-linecap="round">'
			+ '<path d="M3 1H21L23 7H1Z"/>'
			+ '<path d="M8 1L6.5 7M12 1V7M16 1L17.5 7"/>'
			+ '<path d="M1 7v1.2a2.75 2.75 0 0 0 5.5 0a2.75 2.75 0 0 0 5.5 0a2.75 2.75 0 0 0 5.5 0a2.75 2.75 0 0 0 5.5 0V7"/>'
			+ '<path d="M3 11V19H21V11"/>'
			+ '<path d="M6 19V13.5H10.5V19"/>'
			+ '<path d="M13 13.5H18.5V17H13Z"/>'
			+ '<path d="M1 19H23"/>'
			+ '</g>';
	}

	/**
	 * 1.120.1: the badge, as the campaign sticker, one centred column: logo,
	 * the network line between terracotta lines, the shop icon, the big
	 * serif title, the advantages line and the card reminder (small), the
	 * QR box (the room left, between `qMin` and `qMax`), the call and the
	 * web address. `d`: the sizes of the format.
	 */
	function debuxoInsignia(cfg, q, logo, ids, s, d) {
		var W = d.W;
		var H = d.H;
		var m = d.m;
		var max = W - 2 * m - d.pad * 2;
		var o = marcoSvg(W, H, m, d.r);
		var y = m + d.arriba;
		o += logoCentro(cfg, logo, ids, W, y, d.logo, max, d.nome, d.nome * 0.7);
		y += 2 * d.logo + d.g;
		var tR = mx(d.rede, d.rede * 0.85, s);
		if (texto(cfg, 'rede')) {
			o += etiquetaRede(texto(cfg, 'rede'), W / 2, y + tR / 2, max, tR, d.rede * 0.85, d.trazo, tR * 0.9);
			y += tR + d.g;
		}
		var wI = d.icona * Math.max(0.85, s);
		o += iconaTenda((W - wI) / 2, y, wI);
		y += wI * 20 / 24 + d.g;

		var bT = partir(texto(cfg, 'titular'), max, d.titulo * s, d.titulo * 0.75 * s, 2, 700, SERIF);
		var bV = partir(texto(cfg, 'vantaxes'), max, d.vantaxes * s, d.vantaxes * 0.85, 2, 600);
		var bP = partir(texto(cfg, 'carne'), max, d.carne * s, d.carne * 0.85, 1, 600);
		var bC = partir(texto(cfg, 'consulta'), max, d.consulta * s, d.consulta * 0.85, 1, 700);
		var bD = partir(String(cfg.dominio || ''), max, d.dominio, d.dominio * 0.8, 1, 600);
		var hT = altoLinhas(bT, 1.04);
		var hV = altoLinhas(bV, 1.18);
		var hP = altoLinhas(bP);
		var hC = altoLinhas(bC);
		var hD = altoLinhas(bD);
		var abaixo = H - m - d.baixo;
		var resto = abaixo - y - hT - hV - hP - hC - hD - 3.4 * d.g;
		var lado = Math.max(d.qMin, Math.min(d.qMax, resto));
		o += linhasDende(bT, W / 2, y, COR.verde, 700, 'middle', 1.04, FONTE_SERIF);
		y += hT + d.g * 0.6;
		o += linhasDende(bV, W / 2, y, COR.texto, 600, 'middle', 1.18);
		y += hV + d.g * 0.2;
		o += linhasDende(bP, W / 2, y, COR.terracota, 600, 'middle');
		y += hP + d.g * 0.8;
		o += caixaQr(q, (W - lado) / 2, y, lado, d.qPad);
		y += lado + d.g * 0.8;
		o += linhasDende(bC, W / 2, y, COR.verde, 700, 'middle');
		y += hC;
		o += linhasDende(bD, W / 2, y, COR.verdeEscuro, 600, 'middle');
		return { svg: o, cabe: resto >= d.qMin };
	}

	/** Sizes of the A5 badge, portrait 148 × 210 mm (units: mm). */
	var INSIGNIA_A5 = {
		W: 148, H: 210, m: 5, r: 7, pad: 8, arriba: 8, baixo: 5, g: 4,
		logo: 15, nome: 7, rede: 4.4, trazo: 9, icona: 20,
		titulo: 12.5, vantaxes: 6, carne: 5.4, consulta: 6.4, dominio: 6,
		qMin: 60, qMax: 76, qPad: 2,
	};

	/** Sizes of the square sticker, 120 × 120 mm (units: mm). */
	var INSIGNIA_CADRADO = {
		W: 120, H: 120, m: 4, r: 6, pad: 5, arriba: 3.2, baixo: 2.2, g: 2.2,
		logo: 9, nome: 4.4, rede: 3, trazo: 7, icona: 10.5,
		titulo: 7.6, vantaxes: 3.6, carne: 3.2, consulta: 3.6, dominio: 3.6,
		qMin: 38, qMax: 44, qPad: 1.5,
	};

	/**
	 * A5 portrait: the same drawing as the sticker with more room. The QR
	 * box is 60–76 mm (modules ≥ 30 mm for any URL); texts below the title
	 * are 5.4 mm or more at full size.
	 */
	function corpoA5(cfg, q, logo, ids) {
		// 1.118.0: the texts are editable; long ones make every size a little smaller (down to 75 %).
		return axustar(function (s) { return debuxoA5(cfg, q, logo, ids, s); }, 0.75);
	}

	function debuxoA5(cfg, q, logo, ids, s) {
		return debuxoInsignia(cfg, q, logo, ids, s, INSIGNIA_A5);
	}

	/**
	 * Square sticker, 120 × 120 mm: QR box 38–44 mm (modules ≥ 25 mm for
	 * any URL), centred under the title as in the campaign sticker.
	 */
	function corpoCadrado(cfg, q, logo, ids) {
		// 1.118.0: as corpoA5(), long texts make every size a little smaller (down to 75 %).
		return axustar(function (s) { return debuxoCadrado(cfg, q, logo, ids, s); }, 0.75);
	}

	function debuxoCadrado(cfg, q, logo, ids, s) {
		return debuxoInsignia(cfg, q, logo, ids, s, INSIGNIA_CADRADO);
	}

	/**
	 * The badge as an SVG string ('' when the QR cannot be made). `px`
	 * ({w, h}) sizes it in pixels for the PNG; without it the size is in mm.
	 */
	function svgDistintivo(formato, cfg, logo, px) {
		aplicarCores(cfg);
		var q = matrizQr(cfg && cfg.url);
		if (!q) { return ''; }
		seq += 1;
		var ids = { logo: 'anpa-dist-logo-' + seq };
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

	/* ── 1.118.0: the poster, the counter sheet and the image for networks ── */

	/**
	 * An embedded illustration (nothing unless it is an image data URI). Only
	 * xlink:href, which every browser and drawing program reads: the data
	 * URI is large and is not written twice.
	 */
	function ilustracion(img, x, y, w, h, aspecto) {
		if (!img || !DATA_LOGO.test(img.src)) { return ''; }
		var href = escXml(img.src);
		return '<image x="' + n(x) + '" y="' + n(y) + '" width="' + n(w) + '" height="' + n(h) + '"'
			+ ' preserveAspectRatio="' + (aspecto || 'xMidYMid slice') + '" xlink:href="' + href + '"/>';
	}

	/** 1.124.0: whether the junta replaced the illustration `k` (cfg.imaxes_propias). */
	function propia(cfg, k) {
		return !!(cfg && Array.isArray(cfg.imaxes_propias) && cfg.imaxes_propias.indexOf(k) !== -1);
	}

	/** A rounded box with one line of text centred in it. */
	function caixaTexto(b, x, y, w, h, fondo, cor, peso) {
		return '<rect x="' + n(x) + '" y="' + n(y) + '" width="' + n(w) + '" height="' + n(h) + '" rx="' + n(h / 2) + '" fill="' + fondo + '"/>'
			+ linhasTexto(b, x + w / 2, y + h / 2, cor, peso, 'middle');
	}

	/**
	 * Labels as pills in rows from the left edge `esq` (1.120.1; before, to
	 * the right edge), no row wider than `max` (a label too long for a row
	 * alone is made smaller or cut).
	 */
	function filaPilulas(textos, esq, arriba, max, tam, tamMin, padX, padY, oco) {
		var medir = function (t2) {
			return textos.map(function (t) {
				var b = partir(t, max - 2 * padX, t2, Math.min(tamMin, t2), 1, 700);
				var w = b.linhas.length ? Math.min(max, ancho(b.linhas[0], b.tam, 700) * MARXE_TEXTO + 2 * padX) : 0;
				return { b: b, w: w, h: b.tam * 1.16 + 2 * padY };
			}).filter(function (p) { return p.w > 0; });
		};
		// One row when a slightly smaller size (down to tamMin) is enough; else rows.
		var antes = cortes;
		var ps = medir(tam);
		for (var t2 = tam - 0.2; t2 >= tamMin - 1e-9; t2 -= 0.2) {
			var total = ps.reduce(function (a, p) { return a + p.w; }, 0) + oco * Math.max(0, ps.length - 1);
			if (total <= max) { break; }
			ps = medir(t2);
		}
		var unha = ps.reduce(function (a, p) { return a + p.w; }, 0) + oco * Math.max(0, ps.length - 1) <= max;
		if (!unha) { ps = medir(tam); }
		// Only the labels drawn count as cut, not the sizes tried.
		cortes = antes + ps.filter(function (p) { return p.b.cortado; }).length;
		var filas = [];
		ps.forEach(function (p) {
			var f = filas[filas.length - 1];
			if (f && f.w + oco + p.w <= max) {
				f.ps.push(p);
				f.w += oco + p.w;
				f.h = Math.max(f.h, p.h);
			} else {
				filas.push({ ps: [p], w: p.w, h: p.h });
			}
		});
		var o = '';
		var y = arriba;
		filas.forEach(function (f, i) {
			if (i) { y += oco * 0.8; }
			var x = esq;
			f.ps.forEach(function (p) {
				o += caixaTexto(p.b, x, y + (f.h - p.h) / 2, p.w, p.h, COR.pilula, COR.verdeEscuro, 700);
				x += p.w + oco;
			});
			y += f.h;
		});
		return { svg: o, alto: y - arriba };
	}

	/**
	 * 1.120.1: the header of the poster and of the image for networks, as
	 * the campaign design: the round logo at the top left, the association
	 * name and the «Rede de colaboradores» line right aligned on the same
	 * row, and a thin rule under them across the whole width (`esq`–`dir`).
	 * Returns the SVG and the bottom of the block (the rule).
	 */
	function cabeceiraFila(cfg, logo, ids, esq, dir, arriba, r, oco, tN, tNmin, tR, tRmin, trazo) {
		var cy = arriba + r;
		var xL = logo ? esq + 2 * r + oco : esq;
		var bN = partir(String(cfg.asociacion || ''), dir - xL, tN, tNmin, 2, 700);
		var bR = partir(texto(cfg, 'captacion_rede'), dir - xL, tR, tRmin, 1, 400);
		var hN = altoLinhas(bN, 1.25);
		var hR = altoLinhas(bR, 1.25);
		var top = Math.max(arriba, cy - (hN + hR) / 2);
		var o = logo ? logoSvg(logo, esq + r, cy, r, ids.logo) : '';
		o += linhasDende(bR, dir, top, COR.verde, 400, 'end', 1.25);
		o += linhasDende(bN, dir, top + hR, COR.verdeEscuro, 700, 'end', 1.25);
		var y = Math.max(logo ? arriba + 2 * r : arriba, top + hN + hR) + oco;
		o += '<line x1="' + n(esq) + '" y1="' + n(y) + '" x2="' + n(dir) + '" y2="' + n(y) + '" stroke="' + COR.verde + '"'
			+ ' stroke-opacity="0.45" stroke-width="' + n(trazo) + '"/>';
		return { svg: o, abaixo: y };
	}

	/** Blocks stacked from `arriba` ([block, colour, weight, line height, gap before, extra]). */
	function pila(bloques, x, arriba, ancla) {
		var o = '';
		var y = arriba;
		var primeiro = true;
		bloques.forEach(function (k) {
			if (!k[0].linhas.length) { return; }
			if (!primeiro) { y += k[4]; }
			primeiro = false;
			o += linhasDende(k[0], x, y, k[1], k[2], ancla, k[3], k[5]);
			y += altoLinhas(k[0], k[3]);
		});
		return { svg: o, alto: y - arriba };
	}

	/** Height pila() would take. */
	function altoPila(bloques) {
		var h = 0;
		var primeiro = true;
		bloques.forEach(function (k) {
			if (!k[0].linhas.length) { return; }
			if (!primeiro) { h += k[4]; }
			primeiro = false;
			h += altoLinhas(k[0], k[3]);
		});
		return h;
	}

	/**
	 * Recruiting poster, drawn on A4 (210 × 297 mm; the A3 one is the same
	 * drawing, larger). The illustration (2:3) fills the width from the top
	 * and is covered from 252 mm down by the green band with the QR. At the
	 * top (1.120.1, as the campaign design): the header row (logo left,
	 * names right, a rule), then the title (bold serif), subtitle and
	 * labels, left aligned across the width (14 mm margins), which must end
	 * above the houses (100 mm); in the band, the call, the line, the
	 * website and the email, and the note.
	 */
	function debuxoCartel(cfg, q, rec, ids, s) {
		var W = 210;
		var H = 297;
		var esq = 14;
		var dir = W - 14;
		var max = dir - esq;
		var g = Math.max(0.6, s);
		var o = '<rect width="' + W + '" height="' + H + '" fill="' + COR.crema + '"/>'
			+ (propia(cfg, 'cartel')
				// 1.124.0: the junta's image fills the page, cropped to cover.
				? ilustracion(rec.imx.cartel, 0, 0, W, H, 'xMidYMid slice')
				: ilustracion(rec.imx.cartel, 0, 0, W, 315, 'none'));
		var cab = cabeceiraFila(cfg, rec.logo, ids, esq, dir, 10, 9, 3.5, mx(4.4, 3.4, s), 3.4, mx(3.8, 3, s), 3, 0.35);
		o += cab.svg;
		var halo = ' stroke="' + COR.crema + '" stroke-width="' + n(1.2 * g) + '" stroke-linejoin="round" paint-order="stroke"';
		var bT = partir(texto(cfg, 'captacion_titular'), max, mx(16, 10, s), 10, 2, 700, SERIF);
		var bS = partir(texto(cfg, 'cartel_subtitulo'), max, mx(6.3, 5, s), 5, 3, 600);
		var arriba = pila([
			[bT, COR.verde, 700, 1.08, 0, halo + FONTE_SERIF],
			[bS, COR.verdeEscuro, 600, 1.22, 4 * g, halo],
		], esq, cab.abaixo + 8 * g, 'start');
		o += arriba.svg;
		var y = cab.abaixo + 8 * g + arriba.alto;
		var etiquetas = [1, 2, 3].map(function (k) { return texto(cfg, 'cartel_etiqueta_' + k); }).filter(Boolean);
		if (etiquetas.length) {
			var et = filaPilulas(etiquetas, esq, y + 5 * g, max, mx(4.4, 3.6, s), 3.6, 4, 1.6, 3);
			o += et.svg;
			y += 5 * g + et.alto;
		}

		// The green band: QR on the left, the texts beside it.
		var pe = 252;
		var lado = 36;
		o += '<rect x="0" y="' + pe + '" width="' + W + '" height="' + (H - pe) + '" fill="' + COR.verde + '"/>';
		o += caixaQr(q, 14, pe + (H - pe - lado) / 2, lado, 1);
		var x0 = 14 + lado + 8;
		var w = W - 14 - x0;
		var contacto = [String(cfg.dominio || ''), String(cfg.correo || '')].filter(Boolean).join(' · ');
		var franxa = [
			[partir(texto(cfg, 'cartel_chamada'), w, mx(9.5, 7, s), 7, 1, 800), COR.branco, 800, 1.25, 0],
			[partir(texto(cfg, 'cartel_escanea'), w, mx(4.6, 3.6, s), 3.6, 1, 600), COR.branco, 600, 1.25, 1.2 * g],
			[partir(contacto, w, mx(4.6, 3.4, s), 3.4, 2, 400), COR.branco, 400, 1.25, 0.6 * g],
			[partir(texto(cfg, 'cartel_condicions'), w, mx(3.7, 3, s), 3, 2, 400), COR.branco, 400, 1.25, 2.2 * g, ' fill-opacity="0.92"'],
		];
		var hF = altoPila(franxa);
		o += pila(franxa, x0, pe + (H - pe - hF) / 2, 'start').svg;
		return { svg: o, cabe: y <= 100 && hF <= H - pe - 5 };
	}

	/**
	 * Image for networks, 1080 × 1350 px (units: px): the illustration fills
	 * it; at the top (1.120.1) the header row as on the poster, then the
	 * title, the subtitle and the address in a green pill, left aligned
	 * across the width (64 px margins), all above the houses (640 px).
	 */
	function debuxoRedes(cfg, rec, ids, s) {
		var W = 1080;
		var H = 1350;
		var esq = 64;
		var dir = W - 64;
		var max = dir - esq;
		var g = Math.max(0.6, s);
		var o = '<rect width="' + W + '" height="' + H + '" fill="' + COR.crema + '"/>'
			+ ilustracion(rec.imx.redes, 0, 0, W, H);
		var cab = cabeceiraFila(cfg, rec.logo, ids, esq, dir, 56, 48, 20, mx(26, 20, s), 20, mx(23, 18, s), 18, 2);
		o += cab.svg;
		// The title has room for a third line here (the poster keeps two).
		var bT = partir(texto(cfg, 'captacion_titular'), max, mx(92, 48, s), 48, 3, 700, SERIF);
		var bS = partir(texto(cfg, 'redes_subtitulo'), max, mx(38, 28, s), 28, 3, 600);
		var p = pila([
			[bT, COR.verde, 700, 1.06, 0, FONTE_SERIF],
			[bS, COR.verdeEscuro, 600, 1.25, 26 * g],
		], esq, cab.abaixo + 48 * g, 'start');
		o += p.svg;
		var y = cab.abaixo + 48 * g + p.alto;
		// A cut address is useless: an address too long for the pill gives way to the website.
		var c0 = cortes;
		var bU = partir(String(cfg.enderezo || ''), max - 68, mx(32, 22, s), 22, 1, 700);
		if (bU.cortado) {
			cortes = c0;
			bU = partir(String(cfg.dominio || ''), max - 68, mx(32, 22, s), 22, 1, 700);
		}
		if (bU.linhas.length) {
			var wU = Math.min(max, ancho(bU.linhas[0], bU.tam, 700) * MARXE_TEXTO + 68);
			var hU = bU.tam * 1.16 + 28;
			y += 30 * g;
			o += caixaTexto(bU, esq, y, wU, hU, COR.verde, COR.branco, 700);
			y += hU;
		}
		return { svg: o, cabe: y <= 640 };
	}

	/**
	 * Counter sheet, A6 105 × 148 mm (units: mm): green header with the
	 * logo, the title and «association · Rede de colaboradores»; three steps
	 * (icon, number, title and text); a rule and the notes; and a blue foot
	 * with «Dúbidas:» and the contact email (or the website without one).
	 */
	function debuxoMostrador(cfg, rec, ids, s) {
		var W = 105;
		var H = 148;
		var m = 6;
		var altoCab = 20;
		var pe = 140;
		var g = Math.max(0.6, s);
		var o = '<rect width="' + W + '" height="' + H + '" fill="' + COR.branco + '"/>'
			+ '<rect width="' + W + '" height="' + altoCab + '" fill="' + COR.verde + '"/>';

		// Header.
		var xT = rec.logo ? m + 14 + 3 : m;
		if (rec.logo) { o += logoSvg(rec.logo, m + 7, altoCab / 2, 7, ids.logo); }
		// «Association · Rede de colaboradores» on one line when it fits; else one line each.
		var wT = W - m - xT;
		var tSub = mx(3.2, 2.6, s);
		var nome = String(cfg.asociacion || '');
		var rede = texto(cfg, 'captacion_rede');
		var xunto = [nome, rede].filter(Boolean).join(' · ');
		var bTitulo = partir(texto(cfg, 'mostrador_titulo'), wT, mx(5.3, 4, s), 4, 2, 800);
		var cabeceira = [[bTitulo, COR.branco, 800, 1.2, 0]];
		if (cabe(xunto, wT, tSub, 400)) {
			cabeceira.push([partir(xunto, wT, tSub, tSub, 1, 400), COR.branco, 400, 1.2, 0.4 * g]);
		} else {
			// A long name gets a second line while the title takes one.
			cabeceira.push([partir(nome, wT, tSub, 2.6, bTitulo.linhas.length > 1 ? 1 : 2, 400), COR.branco, 400, 1.2, 0.4 * g]);
			cabeceira.push([partir(rede, wT, tSub, 2.6, 1, 400), COR.branco, 400, 1.2, 0]);
		}
		var hCab = altoPila(cabeceira);
		o += pila(cabeceira, xT, (altoCab - hCab) / 2, 'start').svg;

		// Steps.
		var y = altoCab + 3 * g;
		var ic = mx(22, 16, s);
		var nd = mx(6.2, 4.8, s);
		var colX = m + ic + 4;
		var colW = W - m - colX;
		['icona_carne', 'icona_escanear', 'icona_desconto'].forEach(function (k, i) {
			var bTi = partir(texto(cfg, 'mostrador_paso_' + (i + 1) + '_titulo'), colW - nd - 1.6, mx(4.6, 3.5, s), 3.5, 2, 800);
			var bTx = parrafo(texto(cfg, 'mostrador_paso_' + (i + 1) + '_texto'), colW, mx(3.5, 2.8, s), 2.8, 3, 400);
			// The number circle sits on the first line of the title.
			var lh1 = bTi.linhas.length ? bTi.tam * 1.2 : 0;
			var off = Math.max(0, (nd - lh1) / 2);
			var hTi = altoLinhas(bTi, 1.2) + 2 * off;
			var hTx = altoLinhas(bTx, 1.25);
			var hTexto = hTi + (hTx ? 0.8 * g + hTx : 0);
			var alto = Math.max(ic, hTexto);
			o += ilustracion(rec.imx[k], m, y + (alto - ic) / 2, ic, ic, 'xMidYMid meet');
			var t0 = y + (alto - hTexto) / 2;
			var cy = t0 + off + (lh1 ? lh1 / 2 : nd / 2 - off);
			o += '<circle cx="' + n(colX + nd / 2) + '" cy="' + n(cy) + '" r="' + n(nd / 2) + '" fill="' + COR.verde + '"/>'
				+ linhasTexto({ linhas: [String(i + 1)], tam: nd * 0.62 }, colX + nd / 2, cy, COR.branco, 800, 'middle');
			o += linhasDende(bTi, colX + nd + 1.6, t0 + off, COR.verde, 800, 'start', 1.2);
			o += linhasDende(bTx, colX, t0 + hTi + 0.8 * g, COR.verdeEscuro, 400, 'start', 1.25);
			y += alto + 2.2 * g;
		});

		// Rule and notes.
		y += 0.8 * g;
		o += '<line x1="' + m + '" y1="' + n(y) + '" x2="' + (W - m) + '" y2="' + n(y) + '" stroke="' + COR.verde + '" stroke-width="0.35"/>';
		y += 2.2 * g;
		[1, 2, 3, 4].forEach(function (k) {
			var b = parrafo(texto(cfg, 'mostrador_nota_' + k), W - 2 * m - 2.6, mx(2.9, 2.4, s), 2.4, 3, 400);
			if (!b.linhas.length) { return; }
			o += linhasTexto({ linhas: ['•'], tam: b.tam }, m, y + b.tam * 1.36 / 2, COR.verdeEscuro, 400, 'start');
			o += linhasDende(b, m + 2.6, y, COR.verdeEscuro, 400, 'start', 1.36);
			y += altoLinhas(b, 1.36) + 0.5 * g;
		});

		// Foot: «Dúbidas:» and the contact email from the settings.
		o += '<rect x="0" y="' + pe + '" width="' + W + '" height="' + (H - pe) + '" fill="' + COR.pilula + '"/>';
		var contacto = String(cfg.correo || cfg.dominio || '');
		if (contacto) {
			// One line; else the email alone on the second one.
			var bP = partir([texto(cfg, 'mostrador_dubidas'), contacto].filter(Boolean).join(' '), W - 2 * m, mx(3.1, 2.4, s), 2.4, 2, 700);
			o += linhasTexto(bP, W / 2, pe + (H - pe) / 2, COR.verdeEscuro, 700, 'middle', 1.12);
		}
		return { svg: o, cabe: y <= pe - 1 && hCab <= altoCab - 2 };
	}

	/** What each piece needs: illustrations, formats, files, preview width. */
	var PEZAS = {
		cartel: {
			imaxes: ['cartel'],
			formatos: ['cartel_a4', 'cartel_a3'],
			ficheiros: { cartel_a4: 'cartel-captacion-a4', cartel_a3: 'cartel-captacion-a3' },
			qr: true,
			vista: 'vista_cartel',
			titulo: 'titulo_impresion_cartel',
			ancho: '320px',
		},
		mostrador: {
			imaxes: ['icona_carne', 'icona_escanear', 'icona_desconto'],
			formatos: ['mostrador'],
			ficheiros: { mostrador: 'folla-mostrador-a6' },
			qr: false,
			vista: 'vista_mostrador',
			titulo: 'titulo_impresion_mostrador',
			ancho: '280px',
		},
		redes: {
			imaxes: ['redes'],
			formatos: ['redes'],
			ficheiros: { redes: 'imaxe-redes-1080x1350' },
			qr: false,
			vista: 'vista_redes',
			titulo: '',
			ancho: '300px',
		},
	};

	/** The definition of a piece, or null (only the three own keys). */
	function definicion(tipo) {
		return Object.prototype.hasOwnProperty.call(PEZAS, String(tipo)) ? PEZAS[String(tipo)] : null;
	}

	/**
	 * A piece as an SVG string ('' when it cannot be made). `rec`: the
	 * loaded logo and illustrations ({ logo, imx }). `px` ({w, h}) sizes it
	 * in pixels for the PNG; without it the size is the format's in mm.
	 */
	function svgPeza(tipo, formato, cfg, rec, px) {
		var f = cfg && cfg.formatos && Object.prototype.hasOwnProperty.call(cfg.formatos, formato) ? cfg.formatos[formato] : null;
		if (!f || !definicion(tipo)) { return ''; }
		aplicarCores(cfg);
		rec = rec || { logo: null, imx: {} };
		rec.imx = rec.imx || {};
		seq += 1;
		var ids = { logo: 'anpa-mat-logo-' + seq };
		if (tipo === 'cartel') {
			var q = matrizQr(cfg.url);
			if (!q) { return ''; }
			return cabeceiraSvg(f.ancho_mm, f.alto_mm, '210 297', px)
				+ axustar(function (s) { return debuxoCartel(cfg, q, rec, ids, s); }) + '</svg>';
		}
		if (tipo === 'mostrador') {
			return cabeceiraSvg(f.ancho_mm, f.alto_mm, '105 148', px)
				+ axustar(function (s) { return debuxoMostrador(cfg, rec, ids, s); }) + '</svg>';
		}
		return cabeceiraSvg(0, 0, '1080 1350', px || { w: f.ancho_px, h: f.alto_px })
			+ axustar(function (s) { return debuxoRedes(cfg, rec, ids, s); }) + '</svg>';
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
		return conPpp(blob, 300);
	}

	/** 1.118.0: the same with any resolution (the A3 poster goes at 250 dpi). */
	function conPpp(blob, ppp) {
		if (!blob || typeof blob.arrayBuffer !== 'function' || !(ppp > 0)) { return Promise.resolve(blob); }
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
			var ppm = Math.round(ppp / 0.0254); // Pixels per metre (300 dpi = 11811).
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

	/**
	 * 1.118.0: a piece (poster, counter sheet, image for networks): one
	 * preview and, per format, «Descargar PNG», «Descargar SVG» and
	 * «Imprimir» (the image for networks only has the PNG). Waits for the
	 * logo and the illustrations; whatever cannot be read is left out with
	 * a notice. Does nothing without a QR address when the piece has a QR.
	 */
	function montarPeza(host, cfg, tipo) {
		var def = definicion(tipo);
		if (!host || !cfg || !def || (def.qr && !urlSegura(cfg.url))) { return false; }
		host.textContent = '';
		var avisos = elemento('div', 'anpa-distintivo-avisos');
		avisos.setAttribute('role', 'status');
		avisos.setAttribute('aria-live', 'polite');
		avisos.hidden = true;
		var estado = elemento('p', 'anpa-distintivo-preparando', texto(cfg, 'preparando'));
		host.appendChild(avisos);
		host.appendChild(estado);
		if (def.qr && !matrizQr(cfg.url)) {
			estado.hidden = true;
			aviso(avisos, cfg, texto(cfg, 'erro_qr'));
			return false;
		}
		var imaxes = cfg.imaxes || {};
		var cargas = [cargarLogo(cfg.logo)].concat(def.imaxes.map(function (k) { return cargarLogo(imaxes[k]); }));
		Promise.all(cargas).then(function (res) {
			estado.hidden = true;
			var rec = { logo: res[0], imx: {} };
			var falta = false;
			def.imaxes.forEach(function (k, i) {
				rec.imx[k] = res[i + 1];
				if (!res[i + 1]) { falta = true; }
			});
			var notas = [];
			if (urlSegura(cfg.logo) && !rec.logo) { notas.push(texto(cfg, 'sen_logo')); }
			if (falta) { notas.push(texto(cfg, 'sen_imaxe')); }
			aviso(avisos, cfg, notas.join(' '));
			var vista = svgPeza(tipo, def.formatos[0], cfg, rec, null);
			if (!vista) {
				aviso(avisos, cfg, texto(cfg, 'erro_qr'));
				return;
			}
			var tarxeta = elemento('figure', 'anpa-distintivo-formato');
			tarxeta.style.margin = '0';
			tarxeta.style.width = def.ancho;
			tarxeta.style.maxWidth = '100%';
			tarxeta.appendChild(imaxeSvg(vista, texto(cfg, def.vista), '100%'));
			def.formatos.forEach(function (k) {
				var f = cfg.formatos && cfg.formatos[k];
				if (!f) { return; }
				var pe = elemento('figcaption', '', texto(cfg, 'formato_' + k));
				pe.style.marginTop = '10px';
				pe.style.fontWeight = '600';
				tarxeta.appendChild(pe);
				var accions = fila();
				accions.style.marginTop = '6px';
				var ficheiro = def.ficheiros[k];
				var bPng = boton(cfg, texto(cfg, 'png'));
				bPng.addEventListener('click', function () {
					bPng.disabled = true;
					pngDeSvg(svgPeza(tipo, k, cfg, rec, { w: f.ancho_px, h: f.alto_px }), f.ancho_px, f.alto_px)
						.then(function (b) { return f.ppp ? conPpp(b, f.ppp) : b; })
						.then(function (b) { descargar(b, ficheiro + '.png'); })
						.catch(function () { aviso(avisos, cfg, texto(cfg, 'erro_png')); })
						.then(function () { bPng.disabled = false; });
				});
				accions.appendChild(bPng);
				if (f.ancho_mm) {
					var bSvg = boton(cfg, texto(cfg, 'svg'));
					bSvg.addEventListener('click', function () {
						descargarSvg(svgPeza(tipo, k, cfg, rec, null), ficheiro + '.svg');
					});
					var bImp = boton(cfg, texto(cfg, 'imprimir'));
					bImp.addEventListener('click', function () {
						var ok = false;
						try { ok = imprimir(svgPeza(tipo, k, cfg, rec, null), f.ancho_mm, f.alto_mm, texto(cfg, def.titulo)); } catch (_) { ok = false; }
						if (!ok) { aviso(avisos, cfg, texto(cfg, 'erro_imprimir')); }
					});
					accions.appendChild(bSvg);
					accions.appendChild(bImp);
				}
				tarxeta.appendChild(accions);
			});
			host.appendChild(tarxeta);
		}).catch(function () {
			estado.hidden = true;
			aviso(avisos, cfg, texto(cfg, 'erro_png'));
		});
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
			} else if (tipo === 'peza') {
				montarPeza(nodo, cfg, nodo.getAttribute('data-peza'));
			}
		});
	}

	global.AnpaColabDistintivo = {
		con300ppp: con300ppp,
		montar: montar,
		montarQr: montarQr,
		montarPeza: montarPeza,
		svgDistintivo: svgDistintivo,
		svgPeza: svgPeza,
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
