/**
 * Passwordless state machine for the ANPA Socios personal area.
 *
 * The area token is persisted in localStorage with a client-side expiry and
 * validated server-side on every authenticated request.
 *
 * @since  1.1.0
 * @package ANPA_Socios
 */

(function () {
	'use strict';
	const { __, sprintf } = wp.i18n;

	// Idle session timeout: end an inactive session and return to login.
	// 1.130.0: 2 h without use, the same idle expiry the server applies (each valid
	// call slides it); the server also caps a session at 24 h from issue. Warn 2 min
	// before so the user can stay connected.
	// The empresa session keeps its 30 min idle limit; only the member session gets 2 h.
	var IDLE_LIMIT_MS = 2 * 60 * 60 * 1000;
	var EMPRESA_IDLE_LIMIT_MS = 30 * 60 * 1000;
	var IDLE_WARN_MS = 2 * 60 * 1000;
	var SESSION_MAX_MS = 24 * 60 * 60 * 1000;
	var AREA_TOKEN_KEY = 'anpa_area_token';
	var AREA_TOKEN_EXPIRES_KEY = 'anpa_area_token_expires';
	var AREA_TOKEN_ISSUED_KEY = 'anpa_area_token_issued';
	var initializedRoots = new WeakSet();
	var activeUi = null;

	// 1.130.0: files the page does not need at first paint (the carné's styles and QR
	// generator, the occupancy styles, the activity details window, the company panel's
	// list helpers) are not enqueued by PHP: their versioned URLs travel in data-lazy-*
	// attributes and this loader injects them on first use. One request per URL; a URL the
	// page already has (another shortcode enqueued it) is not added twice. Resolves true
	// when the file is there, false when it could not be loaded (the caller degrades).
	var lazyAssets = {};
	function loadAsset(url, kind) {
		if (!url) { return Promise.resolve(false); }
		if (lazyAssets[url]) { return lazyAssets[url]; }
		var base = String(url).split('?')[0];
		var present = Array.prototype.some.call(document.querySelectorAll(kind === 'css' ? 'link[rel="stylesheet"]' : 'script[src]'), function (n) {
			return String(n.getAttribute(kind === 'css' ? 'href' : 'src') || '').split('?')[0] === base;
		});
		if (present) { lazyAssets[url] = Promise.resolve(true); return lazyAssets[url]; }
		lazyAssets[url] = new Promise(function (resolve) {
			var node;
			if (kind === 'css') {
				node = document.createElement('link');
				node.rel = 'stylesheet';
				node.href = url;
			} else {
				node = document.createElement('script');
				node.src = url;
				node.async = true;
			}
			node.onload = function () { resolve(true); };
			node.onerror = function () { delete lazyAssets[url]; resolve(false); };
			document.head.appendChild(node);
		});
		return lazyAssets[url];
	}

	function saveAreaToken(token, expiresInSeconds) {
		try {
			localStorage.setItem(AREA_TOKEN_KEY, token);
			var expiresAt = expiresInSeconds ? Date.now() + expiresInSeconds * 1000 : 0;
			localStorage.setItem(AREA_TOKEN_EXPIRES_KEY, String(expiresAt));
			localStorage.setItem(AREA_TOKEN_ISSUED_KEY, String(Date.now()));
		} catch (_) {}
	}

	// 1.130.0: a successful authenticated call slides the stored expiry, as the
	// server does: min(now + 2 h, issued + 24 h).
	function extendAreaToken() {
		try {
			if (!localStorage.getItem(AREA_TOKEN_KEY)) { return; }
			var issued = parseInt(localStorage.getItem(AREA_TOKEN_ISSUED_KEY) || '0', 10) || Date.now();
			var next = Math.min(Date.now() + IDLE_LIMIT_MS, issued + SESSION_MAX_MS);
			localStorage.setItem(AREA_TOKEN_EXPIRES_KEY, String(next));
		} catch (_) {}
	}

	function loadAreaToken() {
		try {
			var token = localStorage.getItem(AREA_TOKEN_KEY);
			var expires = localStorage.getItem(AREA_TOKEN_EXPIRES_KEY);
			if (!token) { return null; }
			if (expires && Date.now() > parseInt(expires, 10)) {
				clearAreaToken();
				return null;
			}
			return token;
		} catch (_) {
			return null;
		}
	}

	function clearAreaToken() {
		try {
			localStorage.removeItem(AREA_TOKEN_KEY);
			localStorage.removeItem(AREA_TOKEN_EXPIRES_KEY);
			localStorage.removeItem(AREA_TOKEN_ISSUED_KEY);
		} catch (_) {}
	}

	// 1.130.0: any 401 from an area call ends the session on the page: the token is
	// cleared and the login is shown with the notice (never a half-logged-in page).
	function areaSessionExpired(root) {
		clearAreaToken();
		if (root && typeof root._anpaSessionExpired === 'function') {
			root._anpaSessionExpired();
		}
	}

	function showStep(root, step) {
		root.querySelectorAll('[data-step]').forEach((el) => {
			el.hidden = el.dataset.step !== step;
		});
	}

	/**
	 * Scrolls an element to the top of the viewport (1.55.0 navigation). Used
	 * after every user-triggered section change so the person lands at the
	 * beginning of what they asked for, not wherever the page was scrolled.
	 */
	function scrollToEl(el) {
		if (!el) { return; }
		try { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (_) { try { el.scrollIntoView(); } catch (__) {} }
	}
	function scrollToStep(root, step) {
		scrollToEl(root.querySelector('[data-step="' + step + '"]'));
	}

	function showMessage(root, text, type) {
		const box = root.querySelector('[data-area-message]');
		box.textContent = text || '';
		box.dataset.type = type || 'info';
		box.hidden = !text;
		if (text) {
			// The notice sits at the top of the widget; bring it to the middle of
			// the screen so it is seen even when the user is far down a panel (E8).
			try { box.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (_) { box.scrollIntoView(); }
		}
	}

	/**
	 * Marks the inputs named by a server `fields` map (E8). Field keys map to
	 * the area's ids (#anpa-fillo-nome, #anpa-fillo-data…); unknown keys are ignored.
	 */
	function applyFieldErrors(root, fields) {
		root.querySelectorAll('.anpa-invalid').forEach(function (el) { el.classList.remove('anpa-invalid'); el.removeAttribute('title'); });
		if (!fields || typeof fields !== 'object') { return; }
		var idMap = { data_nacemento: 'anpa-fillo-data' };
		var first = null;
		Object.keys(fields).forEach(function (key) {
			var bare = key.replace(/^fillo_\d+_/, '');
			var el = root.querySelector('[data-field="' + key + '"]') || root.querySelector('#' + (idMap[bare] || ('anpa-fillo-' + bare)));
			if (el) {
				el.classList.add('anpa-invalid');
				el.title = fields[key];
				if (!first) { first = el; }
			}
		});
		if (first) { try { first.focus({ preventScroll: true }); } catch (_) {} }
	}

	// Working-overlay control (shared across all area fetches). A depth counter
	// keeps the overlay up while any request is in flight.
	let busyDepth = 0;
	function setBusyOverlay(root, on) {
		busyDepth = Math.max(0, busyDepth + (on ? 1 : -1));
		const overlay = root.querySelector('[data-busy]');
		if (overlay) {
			overlay.hidden = busyDepth === 0;
		}
	}

	async function callJson(url, options, root) {
		setBusyOverlay(root, true);
		try {
			let response;
			try {
				response = await fetch(url, options);
			} catch (_) {
				showMessage(root, __( 'Erro de rede. Téntao de novo.', 'anpa-socios' ), 'error');
				return null;
			}

			var areaCall = !!(options && options.headers && options.headers['X-Anpa-Area-Token']);
			if (areaCall && response.status === 401) {
				areaSessionExpired(root);
				return null;
			}
			if (areaCall && response.ok) {
				extendAreaToken();
			}

			if (response.status === 204) {
				return {};
			}

			let body = {};
			try {
				body = await response.json();
			} catch (_) {
				body = {};
			}

			if (!response.ok) {
				applyFieldErrors(root, body && body.data ? body.data.fields : null);
				showMessage(root, body.message || __( 'Non foi posible completar a operación.', 'anpa-socios' ), 'error');
				return null;
			}

			return body;
		} finally {
			setBusyOverlay(root, false);
		}
	}

	function jsonPost(url, body, root) {
		return callJson(url, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body),
		}, root);
	}

	function tokenRequest(method, url, token, body, root) {
		// The session token travels only in the header: a custom header already
		// stops cross-site requests, and a token in the URL ends up in server logs.
		const options = {
			method,
			headers: {
				'Content-Type': 'application/json',
				'X-Anpa-Area-Token': token,
			},
		};
		if (body) {
			options.body = JSON.stringify(body);
		}

		return callJson(url, options, root);
	}

	function fillProfile(root, profile) {
		// Stash the raw profile so other panels (e.g. the IBAN form) can reuse
		// the socio's known, non-encrypted data (nif, enderezo, poboacion, cp).
		root._anpaProfile = profile || {};
		root.querySelector('[data-profile-email]').textContent = profile.email || '';
		root.querySelector('#anpa-area-nome').value = profile.nome || '';
		root.querySelector('#anpa-area-apelidos').value = profile.apelidos || '';
		// Reactivated fields: telefono, nif, email-edit (previously dead).
		var telEl = root.querySelector('#anpa-area-telefono');
		if (telEl) { telEl.value = profile.telefono || ''; }
		var nifEl = root.querySelector('#anpa-area-nif');
		if (nifEl) { nifEl.value = profile.nif || ''; }
		var emailEditEl = root.querySelector('#anpa-area-email-edit');
		if (emailEditEl) { emailEditEl.value = profile.email || ''; }

		// 1.102.0: a pending email change keeps the typed address and asks for the code.
		var emailCodigoBox = root.querySelector('[data-email-codigo]');
		var emailCodigoEl = root.querySelector('#anpa-area-email-codigo');
		if (emailCodigoEl) { emailCodigoEl.value = ''; }
		if (emailCodigoBox) { emailCodigoBox.hidden = !profile.email_pendente; }
		if (emailEditEl && profile.email_pendente) { emailEditEl.value = profile.email_pendente; }

		// Second parent inline display/edit.
		var p2 = profile.segundo_proxenitor || null;
		var p2Section = root.querySelector('[data-p2-inline]');
		// 1.103.0: both adults of the family may correct each other's data (the
		// other one is emailed the changes).
		if (p2Section) {
			if (p2) {
				p2Section.hidden = false;
				var setP2 = function(id, val) {
					var el = root.querySelector('#' + id);
					if (el) { el.value = val || ''; }
				};
				setP2('anpa-area-p2-nome', p2.nome);
				setP2('anpa-area-p2-apelidos', p2.apelidos);
				setP2('anpa-area-p2-email', p2.email);
				setP2('anpa-area-p2-nif', p2.nif);
				setP2('anpa-area-p2-telefono', p2.telefono);
				// 1.105.0: a new address for the other parent waits for its code.
				if (profile.p2_email_pendente) { setP2('anpa-area-p2-email', profile.p2_email_pendente); }
				// Update button label to "Gardar" instead of "Engadir".
				var p2Btn = root.querySelector('[data-action="proxenitor2-save"]');
				if (p2Btn) { p2Btn.textContent = __( 'Gardar 2º proxenitor', 'anpa-socios' ); }
			} else {
				p2Section.hidden = true;
				// Clear fields.
				['anpa-area-p2-nome','anpa-area-p2-apelidos','anpa-area-p2-email','anpa-area-p2-nif','anpa-area-p2-telefono'].forEach(function(id) {
					var el = root.querySelector('#' + id);
					if (el) { el.value = ''; }
				});
			}
		}

		// 1.129.0: «pendente de confirmar» and «Reenviar confirmación» of the other parent.
		var p2Pendente = root.querySelector('[data-p2-pendente]');
		if (p2Pendente) { p2Pendente.hidden = !(p2 && p2.email && p2.email_sen_confirmar); }

		var p2CodigoBox = root.querySelector('[data-p2-email-codigo]');
		var p2CodigoEl = root.querySelector('#anpa-area-p2-email-codigo');
		if (p2CodigoEl) { p2CodigoEl.value = ''; }
		if (p2CodigoBox) { p2CodigoBox.hidden = !profile.p2_email_pendente; }

		// Toggle "Engadir proxenitor" button vs inline section.
		var toggleP2Btn = root.querySelector('[data-action="toggle-proxenitor2"]');
		if (toggleP2Btn) {
			toggleP2Btn.textContent = p2 ? __( 'Editar 2º proxenitor/titor', 'anpa-socios' ) : __( 'Engadir outro proxenitor/titor', 'anpa-socios' );
		}

		// Role-aware help text describing exactly what the user can do.
		const help = root.querySelector('[data-profile-help]');
		if (help) {
			help.textContent = 'Aquí podes actualizar os teus datos persoais e os do segundo proxenitor/titor, e xestionar os teus fillos/as (engadir, editar ou dar de baixa) co botón de abaixo.';
			help.classList.remove('anpa-area-warning');
		}
		// Baixa request indicator + button.
		const pendingBaixa = profile.baixa_estado === 'solicitada';
		const baixaStatus = root.querySelector('[data-baixa-status]');
		if (baixaStatus) {
			if (pendingBaixa) {
				baixaStatus.textContent = 'Tes unha solicitude de baixa pendente de confirmación pola directiva. A baixa será efectiva a fin de curso.';
				baixaStatus.hidden = false;
			} else {
				baixaStatus.textContent = '';
				baixaStatus.hidden = true;
			}
		}
		const baixaBtn = root.querySelector('[data-baixa-btn]');
		if (baixaBtn) {
			baixaBtn.hidden = pendingBaixa;
		}
		const baixaCancelBtn = root.querySelector('[data-baixa-cancel-btn]');
		if (baixaCancelBtn) {
			baixaCancelBtn.hidden = !pendingBaixa;
		}
	}

	function init(root) {
		if (!root) {
			return Promise.resolve(false);
		}
		if (initializedRoots.has(root)) {
			return typeof root.anpaRestoreSession === 'function'
				? root.anpaRestoreSession()
				: Promise.resolve(false);
		}
		initializedRoots.add(root);

		// Safe single-element binding: a missing node (markup/JS drift) must
		// never throw and break the wiring of every handler defined after it.
		function bind(selector, event, handler) {
			const el = root.querySelector(selector);
			if (el) {
				el.addEventListener(event, handler);
			}
		}

		// 1.62.1: Enter in a login input acts like the step's main button. The
		// login steps are cards, not a <form>, and their buttons are type="button".
		function enterClicks(inputSelector, buttonSelector) {
			const input = root.querySelector(inputSelector);
			const button = root.querySelector(buttonSelector);
			if (!input || !button) { return; }
			input.addEventListener('keydown', function (event) {
				if (event.key !== 'Enter' || event.isComposing) { return; }
				event.preventDefault();
				if (!button.disabled) { button.click(); }
			});
		}
		enterClicks('#anpa-area-email', '[data-action="request-code"]');
		enterClicks('#anpa-area-code', '[data-action="verify-code"]');
		enterClicks('#anpa-area-email-alta', '[data-action="request-code-alta"]');

		let email = '';
		let fase1Token = '';
		let areaToken = '';
		let empresaToken = '';

		// ── Idle session timeout ────────────────────────────────────────
		let idleWarnTimer = null;
		let idleExpireTimer = null;
		let idleCountdown = null;
		let idleLastReset = 0;

		function sessionActive() {
			return !!(areaToken || empresaToken);
		}

		function idleLimitMs() {
			return areaToken ? IDLE_LIMIT_MS : EMPRESA_IDLE_LIMIT_MS;
		}

		function clearIdleTimers() {
			if (idleWarnTimer) { clearTimeout(idleWarnTimer); idleWarnTimer = null; }
			if (idleExpireTimer) { clearTimeout(idleExpireTimer); idleExpireTimer = null; }
			if (idleCountdown) { clearInterval(idleCountdown); idleCountdown = null; }
			const w = root.querySelector('[data-idle-warning]');
			if (w) { w.hidden = true; }
		}

		function startIdleTimers() {
			clearIdleTimers();
			if (!sessionActive()) { return; }
			idleWarnTimer = setTimeout(showIdleWarning, Math.max(0, idleLimitMs() - IDLE_WARN_MS));
			idleExpireTimer = setTimeout(idleExpire, idleLimitMs());
		}

		function showIdleWarning() {
			const box = root.querySelector('[data-idle-warning]');
			const txt = root.querySelector('[data-idle-text]');
			if (!box || !txt) { return; }
			let remaining = Math.round(IDLE_WARN_MS / 1000);
			const render = () => {
				txt.textContent = 'A túa sesión pechará en ' + remaining + ' s por inactividade. '
					+ 'Navega, fai unha acción ou preme «Seguir conectado» para continuar.';
			};
			render();
			box.hidden = false;
			idleCountdown = setInterval(() => {
				remaining -= 1;
				if (remaining <= 0) { clearInterval(idleCountdown); idleCountdown = null; return; }
				render();
			}, 1000);
		}

		async function idleExpire() {
			clearIdleTimers();
			const wasArea = !!areaToken;
			const wasEmpresa = !!empresaToken;
			try {
				if (wasArea) {
					await tokenRequest('DELETE', root.dataset.logoutUrl, areaToken, null, root);
				} else if (wasEmpresa) {
					await empresaCallChecked('DELETE', root.dataset.empresaLogoutUrl, null);
				}
			} catch (_) {
				// best-effort revocation; proceed to local logout regardless.
			}
			areaToken = '';
			empresaToken = '';
			fase1Token = '';
			clearAreaToken();
			root.classList.remove('anpa-area-wide');
			if (navTabs) { navTabs.limpar(); }
			hideSessionHeader();
			if (wasArea) {
				showSocioLoggedOut(__( 'A túa sesión pechouse por inactividade.', 'anpa-socios' ), 'info');
			} else {
				showStep(root, 'email');
				showMessage(root, __( 'A túa sesión pechouse por inactividade.', 'anpa-socios' ), 'info');
			}
		}

		// Reset the idle timer on genuine activity (throttled to once / 3s).
		function onIdleActivity() {
			if (!sessionActive()) { return; }
			const now = Date.now();
			if (now - idleLastReset < 3000) { return; }
			idleLastReset = now;
			startIdleTimers();
		}

		['click', 'keydown', 'touchstart', 'mousemove', 'scroll'].forEach((evt) => {
			root.addEventListener(evt, onIdleActivity, { passive: true });
		});

		bind('[data-action="idle-stay"]', 'click', () => {
			startIdleTimers();
		});

		// ── Session header (logged-in indicator + logout) ───────────────
		function showSessionHeader(emailValue) {
			const who = root.querySelector('[data-session-email]');
			if (who) { who.textContent = emailValue || ''; }
			const hdr = root.querySelector('[data-session-header]');
			if (hdr) { hdr.hidden = false; }
		}

		function hideSessionHeader() {
			const hdr = root.querySelector('[data-session-header]');
			if (hdr) { hdr.hidden = true; }
		}

		// 1.130.0: the page-level reaction to a 401 on any area call.
		root._anpaSessionExpired = function () {
			clearIdleTimers();
			areaToken = '';
			fase1Token = '';
			if (navTabs) { navTabs.limpar(); }
			hideSessionHeader();
			showSocioLoggedOut(__( 'A túa sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
		};

		function showSocioLoggedOut(message, type) {
			root.anpaInitPromise = null;
			root.classList.remove('anpa-area-wide');
			if (
				root.dataset.autoInit === '0'
				&& window.AnpaUnified
				&& typeof window.AnpaUnified.showEntry === 'function'
			) {
				window.AnpaUnified.showEntry(message, type === 'error');
				return;
			}
			showStep(root, 'email');
			showMessage(root, message, type);
		}

		// ── Persistent navigation + welcome panel (fase32) ──────────────
		// The nav (and the panel's shortcut buttons) route via data-nav using a
		// single dispatcher that reuses the existing loaders/handlers, so no
		// behaviour is duplicated and no wiring is removed.
		// 1.126.0: the bar is the shared tab component (anpa-pestanas.js): ARIA
		// roles, arrows/Home/End, #hash deep links and the back button. The ids
		// are the address fragments (#extraescolares, #conta...).
		// 1.127.0: the bar is built by the page from the modules that are on, so only
		// the tabs that exist are addresses (NAV_STEPS is filled from the buttons).
		var NAV_IDS = { panel: 'inicio', extraescolares: 'extraescolares', fillos: 'fillos', carne: 'carne', profile: 'datos', banking: 'conta' };
		var NAV_STEPS = {};
		var navTabs = null;
		(function montarNavegacion() {
			var barra = root.querySelector('[data-area-tabs]');
			if (!barra || !window.AnpaPestanas) { return; }
			var lista = [];
			barra.querySelectorAll('[data-nav]').forEach(function (b) {
				var id = NAV_IDS[b.dataset.nav];
				if (id) {
					NAV_STEPS[id] = b.dataset.nav;
					lista.push({ id: id, tab: b, panel: root.querySelector('[data-step="' + b.dataset.nav + '"]') });
				}
			});
			navTabs = window.AnpaPestanas.montar({
				barra: barra,
				pestanas: lista,
				padrao: 'inicio',
				ocultar: false,
				// Address changes only matter while a member is inside the area.
				activo: function () {
					var hdr = root.querySelector('[data-session-header]');
					return !!areaToken && !!hdr && !hdr.hidden;
				},
				// The focus stays on the tab (tabs pattern), for click and keys alike.
				alEscoller: function (id) { navigateArea(NAV_STEPS[id], { semFoco: true, inicial: true }); },
			});
		}());

		/** Marks the tab of a step; `inicial`: the address is already right (no new entry). */
		function setActiveNav(step, inicial) {
			if (navTabs && NAV_IDS[step]) { navTabs.marcar(NAV_IDS[step], !inicial, false); }
		}

		/** A warning or next step that points to a tab: goes through the shared component (#hash, history, keys). */
		function irAPestana(step) {
			var id = NAV_IDS[step];
			if (navTabs && id && NAV_STEPS[id]) {
				navTabs.escoller(id, { foco: false });
				return;
			}
			navigateArea(step);
		}

		/** After login/restore: the tab named in the address, else Inicio. */
		function abrirInicio() {
			var id = window.AnpaPestanas ? window.AnpaPestanas.idDoEnderezo(Object.keys(NAV_STEPS)) : '';
			// 1.130.0: #extraescolares-prazas and the like open Extraescolares.
			if (!id && window.AnpaPestanas && NAV_STEPS.extraescolares && window.AnpaPestanas.idDoEnderezo(EXTRA_SUB_HASH)) { id = 'extraescolares'; }
			if (id && id !== 'inicio') {
				navigateArea(NAV_STEPS[id], { inicial: true });
				return;
			}
			renderPanel();
			showStep(root, 'panel');
			setActiveNav('panel', true);
		}

		function renderPanel() {
			renderCifras();
			// Greeting from the already-filled profile fields (no extra fetch).
			var saudo = root.querySelector('[data-panel-saudo]');
			if (saudo) {
				var nome = (root.querySelector('#anpa-area-nome') || {}).value || '';
				var emailTxt = (root.querySelector('[data-profile-email]') || {}).textContent || '';
				saudo.textContent = nome
					? ( 'Ola, ' + nome )
					: ( emailTxt ? ( 'Ola, ' + emailTxt ) : 'A túa área de socio/a' );
			}
			// Mirror any pending-baixa notice onto the panel.
			var pbaixa = root.querySelector('[data-panel-baixa]');
			var sbaixa = root.querySelector('[data-baixa-status]');
			if (pbaixa) {
				if (sbaixa && sbaixa.textContent && !sbaixa.hidden) {
					pbaixa.textContent = sbaixa.textContent;
					pbaixa.hidden = false;
				} else {
					pbaixa.textContent = '';
					pbaixa.hidden = true;
				}
			}
			// Banking / classroom warnings (the enrolled list lives in Extraescolares since 1.130.0).
			// 1.127.0: with the module off there is no extraescolares content (nor its warnings).
			var host = root.querySelector('[data-panel-avisos]');
			var missing = root.querySelector('[data-panel-banking-missing]');
			if (root.dataset.moduloExtraescolares === '0') { return; }
			if (host && areaToken) {
				host.textContent = '';
				// Gate on banking completeness: when the SEPA details are missing show the
				// red mandatory-data notice (no enrolment is possible until they are filled).
				// 1.130.0: banking and children are independent: asked together.
				Promise.all([
					tokenRequest('GET', root.dataset.profileUrl + '/banking', areaToken, null, root),
					tokenRequest('GET', root.dataset.fillosUrl, areaToken, null, root)
				]).then(function (res) {
					var banking = res[0];
					var fillos = res[1];
					var complete = !!(banking && banking.banking_complete);
					if (!complete) {
						if (missing) {
							missing.textContent = __( 'Faltan datos bancarios obrigatorios (IBAN, NIF do titular, enderezo e código postal). É necesario cubrilos en «Conta / IBAN» para poder matricular fillos/as en actividades.', 'anpa-socios' );
							missing.hidden = false;
						}
						var go = document.createElement('button');
						go.type = 'button';
						go.textContent = __( 'Completar Conta / IBAN', 'anpa-socios' );
						go.addEventListener('click', function () { irAPestana('banking'); });
						host.appendChild(go);
						return;
					}
					if (missing) { missing.hidden = true; }
					// 1.54.0: remind families whose children have no classroom letter yet.
					var sen = (Array.isArray(fillos) ? fillos : []).filter(function (f) { return !f.aula; });
					if (sen.length && missing) {
						missing.textContent = __( 'Falta indicar a aula (letra da clase) de:', 'anpa-socios' ) + ' ' + sen.map(function (f) { return ((f.nome || '') + ' ' + (f.apelidos || '')).trim(); }).join(', ') + '. ' + __( 'Faino en «Fillos/as» antes de matricular en extraescolares.', 'anpa-socios' );
						missing.hidden = false;
						var irFillos = document.createElement('button');
						irFillos.type = 'button';
						irFillos.textContent = __( 'Ir a Fillos/as', 'anpa-socios' );
						irFillos.addEventListener('click', function () { irAPestana('fillos'); });
						host.appendChild(irFillos);
					}
				});
			}
		}

		// 1.130.0: occupancy per group, now in Extraescolares -> «Actividades e prazas».
		// Same markup as before; every activity and group row carries data-actividade-id
		// (the hook of the per-activity details).
		function pintarOcupacion(ocHost, actividades) {
			function el(tag, cls, text) {
				var e = document.createElement(tag);
				if (cls) { e.className = cls; }
				if (text !== undefined && text !== null) { e.textContent = String(text); }
				return e;
			}
			function num(n) {
				return Number(n || 0).toLocaleString('gl-ES');
			}
			function seccion(titulo) {
				var s = el('section', 'anpa-cifras-seccion');
				s.appendChild(el('h4', 'anpa-cifras-seccion-titulo', titulo));
				return s;
			}
					// 1.97.0: occupancy per group (places, minimum and state belong to each
					// group), grouped by activity. Activities without enrolment get their own card.
					{
						// 1.99.0: every state chip explains itself on hover / focus (tap on phones).
						var ESTADOS = {
							creado: [__( 'Grupo formado', 'anpa-socios' ), 'creado', __( 'Grupo confirmado: acadou o mínimo de inscricións e a actividade realízase.', 'anpa-socios' )],
							aberto: [__( 'Aberto', 'anpa-socios' ), 'aberto', __( 'Admite inscricións. O grupo aínda non está confirmado: confírmase ao pechar a inscrición.', 'anpa-socios' )],
							sen_minimo: [__( 'Sen grupo', 'anpa-socios' ), 'sen-minimo', __( 'O grupo aínda non acadou o mínimo de inscricións para crearse. Segue admitindo inscricións: se chega ao mínimo, fórmase.', 'anpa-socios' )],
							non_acadado: [__( 'Non acadou o mínimo', 'anpa-socios' ), 'non-acadado', __( 'Non chegou ao mínimo de inscricións: o grupo non se forma este curso.', 'anpa-socios' )],
							sen_inscricion: [__( 'Sen inscrición', 'anpa-socios' ), 'sen-inscricion', __( 'Non precisa inscrición: participa todo o alumnado do curso no seu horario.', 'anpa-socios' )]
						};
						var COMPLETO = [__( 'Completo', 'anpa-socios' ), 'completo', __( 'Todas as prazas están ocupadas: as novas inscricións quedan en lista de espera.', 'anpa-socios' )];
						var oc = seccion(__( 'Ocupación das actividades por grupo', 'anpa-socios' ));
						var list = el('div', 'anpa-cifras-ocupacion');
						// 1.130.0: details window shared with the public offer (extraescolares.js).
						var detalles = !!(window.AnpaExtraDialog && typeof window.AnpaExtraDialog.abrirActividade === 'function');
						function abrirDetalles(card, a, orixe) {
							var corpo = el('div', 'anpa-extra-mais-corpo');
							function meta(rotulo, valor) {
								var p = el('p', 'anpa-extra-meta');
								p.appendChild(el('strong', null, rotulo));
								p.appendChild(document.createTextNode(' '));
								if (valor instanceof Node) { p.appendChild(valor); } else { p.appendChild(document.createTextNode(String(valor))); }
								corpo.appendChild(p);
							}
							if (a.descripcion) { meta(__( 'Descripción:', 'anpa-socios' ), a.descripcion); }
							if (a.empresa_nome) {
								var emp = document.createTextNode(a.empresa_nome);
								if (a.empresa_url && /^https?:\/\//i.test(a.empresa_url)) {
									emp = el('a', null, a.empresa_nome);
									emp.href = a.empresa_url;
									emp.target = '_blank';
									emp.rel = 'noopener';
								}
								meta(__( 'Empresa:', 'anpa-socios' ), emp);
							}
							if (a.datas) { meta(__( 'Datas:', 'anpa-socios' ), a.datas); }
							if (a.prezo) { meta(__( 'Prezo:', 'anpa-socios' ), a.prezo); }
							if (a.sen_inscricion) { corpo.appendChild(el('p', 'anpa-extra-meta', __( 'Actividade para todo o alumnado do curso: non hai que inscribirse.', 'anpa-socios' ))); }
							// The groups of the card (schedule, state, places), copied inside .anpa-cifras for its styles.
							var grupos = el('div', 'anpa-cifras anpa-extra-grupos');
							card.querySelectorAll('.anpa-cifras-grupo').forEach(function (g) { grupos.appendChild(g.cloneNode(true)); });
							window.AnpaExtraDialog.abrirActividade({
								titulo: a.nome,
								orixe: orixe,
								detalles: corpo,
								grupos: grupos.childNodes.length ? grupos : null
							});
						}
						actividades.forEach(function (a) {
							var grupos = Array.isArray(a.grupos) ? a.grupos : [];
							var aberta = !!a.sen_inscricion;
							var naoForma = !aberta && grupos.length > 0 && grupos.every(function (g) { return g.estado === 'non_acadado'; });
							var card = el('article', 'anpa-cifras-act' + (aberta ? ' anpa-cifras-act--aberta' : '') + (naoForma ? ' anpa-cifras-act--non-forma' : ''));
							if (a.id) { card.setAttribute('data-actividade-id', String(a.id)); }
							var cab = el('div', 'anpa-cifras-act-cab');
							// 1.130.0: the name is a real button (Enter / Space) that opens the details.
							if (detalles) {
								var btnNome = el('button', 'anpa-cifras-act-nome anpa-cifras-act-abrir', a.nome);
								btnNome.type = 'button';
								btnNome.setAttribute('aria-haspopup', 'dialog');
								btnNome.setAttribute('aria-label', sprintf( __( 'Ver os detalles de %s', 'anpa-socios' ), a.nome ));
								cab.appendChild(btnNome);
							} else {
								cab.appendChild(el('span', 'anpa-cifras-act-nome', a.nome));
							}
							if (aberta) {
								cab.appendChild(el('span', 'anpa-cifras-act-num', __( 'Para todo o alumnado', 'anpa-socios' )));
							} else if (naoForma) {
								cab.appendChild(el('span', 'anpa-cifras-act-num', __( 'Non se forma este curso', 'anpa-socios' )));
							} else {
								var prazas = Number(a.prazas || 0);
								cab.appendChild(el('span', 'anpa-cifras-act-num', prazas > 0
									? sprintf( __( '%1$s de %2$s prazas', 'anpa-socios' ), num(a.inscritos), num(prazas) )
									: sprintf( __( '%s inscritos/as', 'anpa-socios' ), num(a.inscritos) )));
							}
							card.appendChild(cab);
							if (aberta) {
								card.appendChild(el('p', 'anpa-cifras-act-nota', __( 'Non precisa inscrición nin ten prazas: participa todo o alumnado do curso no seu horario.', 'anpa-socios' )));
							}
							grupos.forEach(function (g) {
								var inscritos = Number(g.inscritos || 0);
								var maximo = Number(g.maximo || 0);
								var minimo = Number(g.minimo || 0);
								var completo = maximo > 0 && inscritos >= maximo;
								var row = el('div', 'anpa-cifras-grupo' + (completo ? ' anpa-cifras-grupo--completo' : ''));
								if (a.id) { row.setAttribute('data-actividade-id', String(a.id)); }
								var top = el('div', 'anpa-cifras-grupo-cab');
								top.appendChild(el('span', 'anpa-cifras-grupo-nome', g.nome));
								var est = ESTADOS[g.estado] || [g.estado, 'aberto', ''];
								if (completo && g.estado !== 'non_acadado') { est = COMPLETO; }
								// 1.99.0: groups without places nor minimum always run: no state chip.
								if (maximo > 0 || minimo > 0 || g.estado === 'non_acadado') {
									var chip = el('span', 'anpa-cifras-chip anpa-cifras-chip--' + est[1], est[0]);
									if (est[2]) {
										chip.className += ' anpa-axuda';
										chip.setAttribute('tabindex', '0');
										chip.setAttribute('data-axuda', est[2]);
										chip.appendChild(el('span', 'screen-reader-text', ': ' + est[2]));
									}
									top.appendChild(chip);
								}
								row.appendChild(top);
								var horario = [g.dias, g.franxa, g.horario].filter(function (x) { return x; }).join(' · ');
								if (horario) { row.appendChild(el('p', 'anpa-cifras-grupo-horario', horario)); }
								if (!aberta) {
									var datos = el('div', 'anpa-cifras-grupo-datos');
									// 1.99.0: red full, orange below the minimum / «Sen grupo», green created or minimum reached.
									var nivel = completo ? 'completo' : (g.estado === 'creado' ? 'ok' : ((g.estado === 'sen_minimo' || (minimo > 0 && inscritos < minimo)) ? 'baixo' : 'ok'));
									datos.appendChild(el('span', 'anpa-cifras-grupo-num anpa-cifras-grupo-num--' + nivel, maximo > 0
										? sprintf( __( '%1$s de %2$s', 'anpa-socios' ), num(inscritos), num(maximo) )
										: sprintf( __( '%s inscritos/as · sen límite', 'anpa-socios' ), num(inscritos) )));
									if (g.estado === 'sen_minimo' && minimo > inscritos) {
										datos.appendChild(el('span', 'anpa-cifras-grupo-falta', sprintf( __( 'faltan %s para o mínimo', 'anpa-socios' ), num(minimo - inscritos) )));
									}
									if (Number(g.espera || 0) > 0) {
										datos.appendChild(el('span', 'anpa-cifras-chip anpa-cifras-chip--espera', sprintf( __( '%s en espera', 'anpa-socios' ), num(g.espera) )));
									}
									row.appendChild(datos);
									if (maximo > 0) {
										var pct = Math.min(100, Math.round(inscritos * 100 / maximo));
										var barra = el('div', 'anpa-cifras-barra anpa-cifras-barra--' + nivel);
										barra.setAttribute('aria-hidden', 'true');
										var fill = el('span');
										fill.style.width = pct + '%';
										barra.appendChild(fill);
										if (minimo > 0 && minimo < maximo) {
											var mark = el('i', 'anpa-cifras-barra-minimo');
											mark.style.left = Math.round(minimo * 100 / maximo) + '%';
											barra.appendChild(mark);
										}
										row.appendChild(barra);
									}
								}
								card.appendChild(row);
							});
							list.appendChild(card);
						});
						if (detalles) {
							// A click on the card or on a group row opens the same details as the button.
							list.addEventListener('click', function (ev) {
								if (ev.target.closest('.anpa-axuda, a')) { return; }
								var card = ev.target.closest('[data-actividade-id].anpa-cifras-act');
								if (!card) { return; }
								var a = actividades.filter(function (x) { return String(x.id) === card.getAttribute('data-actividade-id'); })[0];
								if (!a) { return; }
								abrirDetalles(card, a, card.querySelector('.anpa-cifras-act-abrir') || card);
							});
						}
						oc.appendChild(list);
						oc.appendChild(el('p', 'anpa-cifras-nota', __( 'A marca vertical da barra é o mínimo de inscricións para formar o grupo.', 'anpa-socios' )));
						ocHost.appendChild(oc);
					}
		}

		// 1.130.0: /area/cifras does not change while the page is open, and Inicio (figures)
		// and Extraescolares -> «Actividades e prazas» (occupancy) read the same response:
		// fetched once per session token and reused across tab switches. A failed fetch is
		// not kept (the next visit asks again); an enrol, baixa, accept or reject drops it
		// (loadExtraescolares) because the places have changed.
		var cifrasCache = { token: '', promise: null };
		function cargarCifras() {
			if (!root.dataset.cifrasUrl || !areaToken) { return Promise.resolve(null); }
			if (cifrasCache.token !== areaToken) { cifrasCache = { token: areaToken, promise: null }; }
			if (!cifrasCache.promise) {
				var token = areaToken;
				var p = (async function () {
					try {
						var r = await fetch(root.dataset.cifrasUrl, { method: 'GET', headers: { 'X-Anpa-Area-Token': token } });
						if (r.status === 401) { areaSessionExpired(root); return null; }
						if (r.ok) { extendAreaToken(); return await r.json(); }
					} catch (_) { /* quiet: the callers hide their section */ }
					return null;
				}());
				cifrasCache.promise = p;
				p.then(function (d) { if (!d && cifrasCache.promise === p) { cifrasCache.promise = null; } });
			}
			return cifrasCache.promise;
		}

		// 1.95.0: «A ANPA en cifras» on the Inicio panel. Quiet request: on any
		// failure the section just stays hidden (no error banner).
		// 1.96.2: tiles with icons, «Este curso» tiles and occupancy bars.
		function renderCifras() {
			var section = root.querySelector('[data-panel-cifras-section]');
			var host = root.querySelector('[data-panel-cifras]');
			if (!section || !host || !root.dataset.cifrasUrl || !areaToken) {
				return;
			}
			function el(tag, cls, text) {
				var e = document.createElement(tag);
				if (cls) { e.className = cls; }
				if (text !== undefined && text !== null) { e.textContent = String(text); }
				return e;
			}
			function num(n) {
				return Number(n || 0).toLocaleString('gl-ES');
			}
			function tiles(items, mini) {
				var ul = el('ul', 'anpa-cifras-lista anpa-cifras-lista--n' + items.length + (mini ? ' anpa-cifras-lista--mini' : ''));
				items.forEach(function (c) {
					var li = el('li', 'anpa-cifras-item anpa-cifras-item--' + String(c.clave || '').replace(/[^a-z_-]/g, ''));
					li.appendChild(el('span', 'anpa-cifras-valor', c.valor));
					li.appendChild(el('span', 'anpa-cifras-etiqueta', c.etiqueta));
					ul.appendChild(li);
				});
				return ul;
			}
			function seccion(titulo) {
				var s = el('section', 'anpa-cifras-seccion');
				s.appendChild(el('h4', 'anpa-cifras-seccion-titulo', titulo));
				return s;
			}
			Promise.all([cargarCifras(), loadAsset(root.dataset.lazyCifrasCss, 'css')])
				.then(function (res) { return res[0]; })
				.then(function (data) {
					if (!data || !Array.isArray(data.cifras)) {
						section.hidden = true;
						return;
					}
					host.textContent = '';
					if (data.curso) {
						host.appendChild(el('p', 'anpa-cifras-curso', sprintf( __( 'Curso %s', 'anpa-socios' ), data.curso )));
					}
					host.appendChild(tiles(data.cifras, false));

					// Este curso: altas, baixas, places and waiting list as small tiles.
					var pz = data.prazas || {};
					var curso = seccion(__( 'Este curso', 'anpa-socios' ));
					var fichas = [
						{ clave: 'altas', valor: num(data.altas), etiqueta: __( 'altas novas de familias', 'anpa-socios' ) },
					];
					// 1.130.0: the server sends baixas only to the junta.
					if (data.baixas !== undefined) {
						fichas.splice(1, 0, { clave: 'baixas', valor: num(data.baixas), etiqueta: __( 'baixas de familias', 'anpa-socios' ) });
					}
					// 1.127.0: places and waiting list belong to Extraescolares.
					if (data.extraescolares === false) {
						pz = {};
					} else {
						fichas.push(
							{ clave: 'prazas', valor: num(pz.grupos_con_prazas), etiqueta: __( 'grupos con prazas libres', 'anpa-socios' ) },
							{ clave: 'completos', valor: num(pz.completos), etiqueta: __( 'grupos completos', 'anpa-socios' ) },
							{ clave: 'espera', valor: num(data.espera), etiqueta: __( 'solicitudes en lista de espera', 'anpa-socios' ) }
						);
					}
					curso.appendChild(tiles(fichas, true));
					if (pz.prazas_libres) {
						curso.appendChild(el('p', 'anpa-cifras-nota', sprintf( __( 'Quedan %s prazas libres nos grupos con número máximo.', 'anpa-socios' ), num(pz.prazas_libres) )));
					}
					host.appendChild(curso);

					section.hidden = false;
				})
				.catch(function () {
					section.hidden = true;
				});
		}

		function navigateArea(step, opts) {
			opts = opts || {};
			showMessage(root, '', 'info');
			if (step === 'panel') {
				renderPanel();
				showStep(root, 'panel');
			} else if (step === 'fillos') {
				resetFilloForm();
				showStep(root, 'fillos');
				loadFillos();
			} else if (step === 'extraescolares') {
				showStep(root, 'extraescolares');
				abrirExtraescolares();
			} else if (step === 'carne') {
				// 1.127.0: the card, the shops' offers and the directory link (module Colaboradores).
				showStep(root, 'carne');
				cargarOfertasCarne();
			} else if (step === 'banking') {
				// Reuse the banking loader (kept as a hidden proxy in the profile card).
				var b = root.querySelector('[data-action="toggle-banking"]');
				if (b) { b.click(); }
			} else if (step === 'profile') {
				showStep(root, 'profile');
				// 1.130.0: refresh the profile from the server, so an expired session
				// goes back to login here too instead of showing the stored data.
				if (areaToken && root.dataset.profileUrl) {
					tokenRequest('GET', root.dataset.profileUrl, areaToken, null, root).then(function (profile) {
						if (profile && areaToken) { fillProfile(root, profile); }
					});
				}
			}
			setActiveNav(step, opts.inicial);
			// Keys keep the focus on the tab; otherwise it goes to the section heading.
			if (opts.semFoco) { return; }
			var heading = root.querySelector('[data-step="' + step + '"] h2');
			if (heading) {
				heading.setAttribute('tabindex', '-1');
				try { heading.focus({ preventScroll: true }); } catch (_) { try { heading.focus(); } catch (__) {} }
			}
			scrollToStep(root, step);
		}

		// The tabs of the bar are wired by the shared component; the shortcut
		// buttons elsewhere (data-nav) go through the same dispatcher.
		root.querySelectorAll('[data-nav]').forEach(function (btn) {
			if (btn.closest('[data-area-tabs]')) { return; }
			btn.addEventListener('click', function () { navigateArea(btn.dataset.nav); });
		});

		bind('[data-action="header-logout"]', 'click', async () => {
			const wasArea = !!areaToken;
			if (areaToken) {
				await tokenRequest('DELETE', root.dataset.logoutUrl, areaToken, null, root);
				areaToken = '';
			} else if (empresaToken) {
				await empresaCallChecked('DELETE', root.dataset.empresaLogoutUrl, null);
				empresaToken = '';
			}
			fase1Token = '';
			clearAreaToken();
			clearIdleTimers();
			if (navTabs) { navTabs.limpar(); }
			hideSessionHeader();
			root.classList.remove('anpa-area-wide');
			if (wasArea) {
				showSocioLoggedOut(__( 'Sesión pechada.', 'anpa-socios' ), 'success');
			} else {
				showStep(root, 'email');
				showMessage(root, __( 'Sesión pechada.', 'anpa-socios' ), 'success');
			}
		});

		bind('[data-action="request-code"]', 'click', async () => {
			showMessage(root, '', 'info');
			email = (root.querySelector('#anpa-area-email').value || '').trim();
			if (!email) {
				showMessage(root, __( 'Introduce o teu email.', 'anpa-socios' ), 'error');
				return;
			}

			// Read anti-bot fields from the form.
			const website = (root.querySelector('#anpa-area-website') || {}).value || '';
			const _ts = (root.querySelector('#anpa-area-ts') || {}).value || '';

			// 1.117.0 (security): no preflight. Every valid address gets a code (the
			// server picks the wording) with the same answer; where to go is decided
			// after the code, from the server's «destino» (verify-code below).
			root.dataset.empresaFlow = '';
			const result = await jsonPost(root.dataset.requestCodeUrl, { email, website, _ts }, root);
			if (result) {
				showStep(root, 'code');
				showMessage(root, __( 'Se o email é válido, recibirás un código en breve.', 'anpa-socios' ), 'success');
			}
		});

		bind('[data-action="back-email"]', 'click', () => {
			fase1Token = '';
			areaToken = '';
			empresaToken = '';
			root.dataset.empresaFlow = '';
			clearIdleTimers();
			hideSessionHeader();
			root.classList.remove('anpa-area-wide');
			showMessage(root, '', 'info');
			showStep(root, 'email');
		});

		bind('[data-action="request-reactivar"]', 'click', async () => {
			showMessage(root, '', 'info');
			if (!email) {
				showStep(root, 'email');
				showMessage(root, __( 'Introduce o teu email.', 'anpa-socios' ), 'error');
				return;
			}
			const website = (root.querySelector('#anpa-area-website') || {}).value || '';
			const _ts = (root.querySelector('#anpa-area-ts') || {}).value || '';
			// 1.117.0: the server only acts with the token of the code just verified.
			const token = fase1Token;
			if (!token) {
				showStep(root, 'email');
				showMessage(root, __( 'Introduce o teu email.', 'anpa-socios' ), 'error');
				return;
			}
			const result = await jsonPost(root.dataset.reactivarUrl, { email, token, website, _ts }, root);
			fase1Token = ''; // single use.
			if (result) {
				showMessage(root, result.message || __( 'Solicitude de reactivación enviada.', 'anpa-socios' ), 'success');
			}
		});

		bind('[data-action="verify-code"]', 'click', async () => {
			showMessage(root, '', 'info');
			const codigo = (root.querySelector('#anpa-area-code').value || '').trim();
			if (!email || !codigo) {
				showMessage(root, __( 'Introduce o email e o código.', 'anpa-socios' ), 'error');
				return;
			}

			const verified = await jsonPost(root.dataset.verifyCodeUrl, { email, codigo }, root);
			if (!verified || verified.success !== true || !verified.token) {
				if (verified) {
					showMessage(root, verified.message || __( 'Código incorrecto.', 'anpa-socios' ), 'error');
				}
				return;
			}

			fase1Token = verified.token;

			// 1.117.0: where the verified address goes, from the server.
			const destino = typeof verified.destino === 'string' ? verified.destino : '';
			if (destino === 'inactivo') {
				// Former member: the reactivation request carries this token.
				showMessage(root, '', 'info');
				showStep(root, 'inactivo');
				return;
			}
			if (destino === 'pendente_aprobacion') {
				fase1Token = '';
				showStep(root, 'email');
				showMessage(root, 'A túa solicitude de alta está pendente de aprobación pola directiva. Recibirás un correo cando estea aprobada.', 'info');
				return;
			}
			if (destino === 'alta') {
				fase1Token = '';
				showStep(root, 'email');
				showMessage(root, 'Este correo aínda non é dunha familia socia. Para facerte socio/a, completa a alta na páxina de socios/as da ANPA.', 'info');
				return;
			}
			if (destino === 'empresa' || verified.fluxo === 'empresa') {
				root.dataset.empresaFlow = '1';
			}

			// Branch: empresa flow uses a different session endpoint.
			if (root.dataset.empresaFlow === '1') {
				root.dataset.empresaFlow = '';
				const session = await jsonPost(root.dataset.empresaSessionUrl, { token: fase1Token }, root);
				if (!session || !session.session_token) {
					return;
				}
				empresaToken = session.session_token;
				fase1Token = '';
				await loadEmpresaPanel();
				return;
			}

			const session = await jsonPost(root.dataset.sessionUrl, { token: fase1Token }, root);
			if (!session || !session.session_token) {
				return;
			}

			areaToken = session.session_token;
			fase1Token = '';
			saveAreaToken(areaToken, session.expires_in || 7200);

			const profile = await tokenRequest('GET', root.dataset.profileUrl, areaToken, null, root);
			if (profile) {
				fillProfile(root, profile);
				startIdleTimers();
				showSessionHeader(profile.email || '');
				if (typeof window.anpaHeaderNavCheck === 'function') {
					window.anpaHeaderNavCheck();
				}
				abrirInicio();
				showMessage(root, '', 'info');
				return;
			}

			// If profile fetch failed but we have a token, stay on email step with a clear message.
			areaToken = '';
			clearAreaToken();
			showStep(root, 'email');
			showMessage(root, __( 'Non foi posible cargar o perfil. Téntao de novo.', 'anpa-socios' ), 'error');
			return;
		});

		bind('[data-action="save-profile"]', 'click', async () => {
			showMessage(root, '', 'info');
			if (!areaToken) {
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}

			const nome = root.querySelector('#anpa-area-nome').value || '';
			const apelidos = root.querySelector('#anpa-area-apelidos').value || '';
			const telefono = (root.querySelector('#anpa-area-telefono') || {}).value || '';
			const nif = (root.querySelector('#anpa-area-nif') || {}).value || '';
			const emailEdit = (root.querySelector('#anpa-area-email-edit') || {}).value || '';

			var payload = { nome, apelidos };
			if (telefono.trim()) { payload.telefono = telefono; }
			if (nif.trim()) { payload.nif = nif; }
			if (emailEdit.trim()) { payload.email_edit = emailEdit; }
			const emailCodigo = ((root.querySelector('#anpa-area-email-codigo') || {}).value || '').trim();
			if (emailCodigo) { payload.email_codigo = emailCodigo; }
			const emailAntes = (root._anpaProfile && root._anpaProfile.email) || '';

			// Include 2nd parent if the inline section is visible and has data.
			var p2Section = root.querySelector('[data-p2-inline]');
			if (p2Section && !p2Section.hidden) {
				var p2Nome = (root.querySelector('#anpa-area-p2-nome') || {}).value || '';
				var p2Apelidos = (root.querySelector('#anpa-area-p2-apelidos') || {}).value || '';
				var p2Email = (root.querySelector('#anpa-area-p2-email') || {}).value || '';
				var p2Nif = (root.querySelector('#anpa-area-p2-nif') || {}).value || '';
				var p2Telefono = (root.querySelector('#anpa-area-p2-telefono') || {}).value || '';
				if (p2Nome.trim() || p2Apelidos.trim() || p2Email.trim() || p2Nif.trim() || p2Telefono.trim()) {
					payload.segundo_proxenitor = {
						nome: p2Nome,
						apelidos: p2Apelidos,
						email: p2Email,
						nif: p2Nif,
						telefono: p2Telefono,
					};
					var p2Codigo = ((root.querySelector('#anpa-area-p2-email-codigo') || {}).value || '').trim();
					if (p2Codigo) { payload.p2_email_codigo = p2Codigo; }
				}
			}

			const profile = await tokenRequest('PUT', root.dataset.profileUrl, areaToken, payload, root);
			if (profile) {
				if (emailAntes && profile.email && profile.email !== emailAntes) {
					// The old address's sessions are gone: sign in again with the new one.
					areaToken = '';
					fase1Token = '';
					clearAreaToken();
					clearIdleTimers();
					hideSessionHeader();
					root.classList.remove('anpa-area-wide');
					showSocioLoggedOut(__( 'Correo cambiado. Volve entrar co novo correo.', 'anpa-socios' ), 'success');
					return;
				}
				fillProfile(root, profile);
				if (profile.email_pendente) {
					showMessage(root, __( 'Datos gardados. Para cambiar o correo, escribe o código que che enviamos ao novo enderezo e garda de novo.', 'anpa-socios' ), 'info');
					var codigoEl = root.querySelector('#anpa-area-email-codigo');
					if (codigoEl) { try { codigoEl.focus(); } catch (_) {} }
				} else if (profile.p2_email_pendente) {
					showMessage(root, __( 'Datos gardados. Para gardar o correo do outro proxenitor/titor, escribe o código que lle enviamos a ese enderezo e garda de novo.', 'anpa-socios' ), 'info');
					var p2CodEl = root.querySelector('#anpa-area-p2-email-codigo');
					if (p2CodEl) { try { p2CodEl.focus(); } catch (_) {} }
				} else {
					showMessage(root, __( 'Datos gardados correctamente.', 'anpa-socios' ), 'success');
				}
			}
		});

		// 1.105.0: the family's permanent member card for the partner shops,
		// drawn on a canvas (association, logo, «Familia socia», the adults'
		// names, the QR and the code), plus the offers with what the family has
		// left and the weekly email switch. Built with nodes and textContent only.
		var carneDatos = null;
		var carneCanvas = null;
		var carneSeq = 0;
		function carneUrlSegura(u) {
			return typeof u === 'string' && /^https?:\/\//i.test(u) ? u : '';
		}
		// 1.121.0: the contact line of a shop on an offer: phone (tel:), address,
		// email (mailto:) and Instagram, only what the server sent (the phone,
		// the address and the email only when the shop allows it). null = nothing.
		function carneContacto(o) {
			var ul = document.createElement('ul');
			ul.className = 'anpa-carne-oferta-contacto';
			function item(clase, href, texto, fora, etiqueta) {
				var li = document.createElement('li');
				li.className = clase;
				var n = document.createElement(href ? 'a' : 'span');
				n.textContent = texto;
				if (href) {
					n.href = href;
					if (fora) {
						n.target = '_blank';
						n.rel = 'noopener noreferrer';
					}
				}
				if (etiqueta) { n.setAttribute('aria-label', etiqueta); }
				li.appendChild(n);
				ul.appendChild(li);
			}
			var tel = typeof o.telefono === 'string' ? o.telefono.trim() : '';
			if (tel) {
				var dixitos = tel.replace(/[^\d+]/g, '').replace(/(?!^)\+/g, '');
				item('anpa-carne-oferta-telefono', dixitos.replace('+', '').length >= 3 ? 'tel:' + dixitos : '', tel, false, sprintf(__('Teléfono: %s', 'anpa-socios'), tel));
			}
			var ende = typeof o.enderezo === 'string' ? o.enderezo.trim() : '';
			if (ende) { item('anpa-carne-oferta-enderezo', '', ende, false, sprintf(__('Enderezo: %s', 'anpa-socios'), ende)); }
			var mail = typeof o.email === 'string' ? o.email.trim() : '';
			if (mail && /^[^\s@<>"']+@[^\s@<>"']+$/.test(mail)) {
				item('anpa-carne-oferta-email', 'mailto:' + mail, mail, false, sprintf(__('Correo: %s', 'anpa-socios'), mail));
			}
			var insta = typeof o.instagram === 'string' && /^https:\/\/www\.instagram\.com\/[A-Za-z0-9._]{1,30}\/$/.test(o.instagram) ? o.instagram : '';
			if (insta) {
				var usuario = '@' + insta.slice('https://www.instagram.com/'.length, -1);
				item('anpa-carne-oferta-instagram', insta, 'Instagram ' + usuario, true, sprintf(__('Instagram: %s (ábrese nunha lapela nova)', 'anpa-socios'), usuario));
			}
			return ul.childNodes.length ? ul : null;
		}
		function limparCarne() {
			carneSeq += 1;
			carneDatos = null;
			carneCanvas = null;
			var host = root.querySelector('[data-panel-carne]');
			if (host) { host.textContent = ''; }
			['[data-carne-accions]', '[data-carne-cargar]', '[data-carne-correo-campo]', '[data-carne-ofertas]'].forEach(function (s) {
				var n = root.querySelector(s);
				if (n) { n.hidden = true; }
			});
			var lista = root.querySelector('[data-carne-ofertas]');
			if (lista) { lista.textContent = ''; }
		}
		function carneTexto(ctx, texto, maxW) {
			var t = String(texto || '');
			if (ctx.measureText(t).width <= maxW) { return t; }
			while (t.length > 1 && ctx.measureText(t + '…').width > maxW) { t = t.slice(0, -1); }
			return t + '…';
		}
		function carneRect(ctx, x, y, w, h, r) {
			ctx.beginPath();
			ctx.moveTo(x + r, y);
			ctx.arcTo(x + w, y, x + w, y + h, r);
			ctx.arcTo(x + w, y + h, x, y + h, r);
			ctx.arcTo(x, y + h, x, y, r);
			ctx.arcTo(x, y, x + w, y, r);
			ctx.closePath();
		}
		/** The code grouped as XXXX-XXXX-XXXX (the server usually sends it grouped already). */
		function carneCodigo(c) {
			var s = String(c || '').trim();
			if (s.indexOf('-') >= 0) { return s; }
			var limpo = s.replace(/[^0-9A-Za-z]/g, '').toUpperCase();
			return limpo.length > 4 ? limpo.match(/.{1,4}/g).join('-') : limpo;
		}
		/** A pill: rounded rectangle as tall as `h`, filled and/or outlined. */
		function carnePilula(ctx, x, y, w, h, fondo, borde, grosor) {
			carneRect(ctx, x, y, w, h, h / 2);
			if (fondo) {
				ctx.fillStyle = fondo;
				ctx.fill();
			}
			if (borde) {
				ctx.strokeStyle = borde;
				ctx.lineWidth = grosor || 3;
				ctx.stroke();
			}
		}
		/** Decoration only: header waves and the grass/water/bush ground (1.106.0: no cloud, no birds). */
		function carneFondo(ctx, W, H, cor) {
			// Soft blue wave under the header, then the green header with a wavy edge.
			ctx.fillStyle = cor.ondaAzul;
			ctx.beginPath();
			ctx.moveTo(0, 0);
			ctx.lineTo(W, 0);
			ctx.lineTo(W, 164);
			ctx.bezierCurveTo(W * 0.72, 136, W * 0.36, 172, 0, 148);
			ctx.closePath();
			ctx.fill();
			ctx.fillStyle = cor.verde;
			ctx.beginPath();
			ctx.moveTo(0, 0);
			ctx.lineTo(W, 0);
			ctx.lineTo(W, 144);
			ctx.bezierCurveTo(W * 0.72, 114, W * 0.36, 150, 0, 128);
			ctx.closePath();
			ctx.fill();

			// Ground: water at the bottom, grass at the left, a bush at the right.
			ctx.fillStyle = cor.ondaAzul;
			ctx.beginPath();
			ctx.moveTo(250, H);
			ctx.bezierCurveTo(360, 588, 560, 604, 720, 590);
			ctx.bezierCurveTo(840, 580, 930, 582, W, 574);
			ctx.lineTo(W, H);
			ctx.closePath();
			ctx.fill();
			ctx.fillStyle = cor.auga;
			ctx.beginPath();
			ctx.moveTo(300, H);
			ctx.bezierCurveTo(420, 606, 600, 620, 760, 606);
			ctx.bezierCurveTo(870, 598, 950, 600, W, 594);
			ctx.lineTo(W, H);
			ctx.closePath();
			ctx.fill();
			ctx.fillStyle = cor.herba;
			ctx.beginPath();
			ctx.moveTo(0, H);
			var topo = function (x) { return 580 + Math.pow(x / 330, 2) * 52; };
			ctx.lineTo(0, topo(0));
			for (var gx = 0; gx < 330; gx += 22) {
				ctx.lineTo(gx + 11, topo(gx + 11) - 12);
				ctx.lineTo(gx + 22, topo(gx + 22));
			}
			ctx.lineTo(380, H);
			ctx.closePath();
			ctx.fill();
			ctx.fillStyle = cor.arbusto;
			[[1004, 580, 64], [940, 612, 44], [1030, 540, 40]].forEach(function (c) {
				ctx.beginPath();
				ctx.arc(c[0], c[1], c[2], 0, Math.PI * 2);
				ctx.fill();
			});
			ctx.fillStyle = cor.folla;
			[[960, 586, -0.6], [992, 560, -0.3], [1000, 606, 0.4], [944, 620, -0.9]].forEach(function (f) {
				ctx.save();
				ctx.translate(f[0], f[1]);
				ctx.rotate(f[2]);
				ctx.beginPath();
				ctx.ellipse(0, 0, 13, 6, 0, 0, Math.PI * 2);
				ctx.fill();
				ctx.restore();
			});
		}
		/**
		 * Draws the whole card on `canvas`: 1012×638 layout units (a bank card
		 * at 300 dpi) rendered at twice that resolution, so it stays sharp on
		 * high-DPI screens, in the PNG and on paper. Only real data is drawn.
		 */
		function debuxarCarneCanvas(canvas, d, logo) {
			var W = 1012;
			var H = 638;
			var K = 2;
			canvas.width = W * K;
			canvas.height = H * K;
			var ctx = canvas.getContext('2d');
			if (!ctx) { return false; }
			// Text colours are AA (≥ 4.5:1) on the background they sit on.
			var cor = {
				verde: '#1b5e3b',      // header; white text on it ≈ 7.8:1
				textoVerde: '#0f4a2e',
				crema: '#fdf7ec',
				ondaAzul: '#8ccbef',
				auga: '#4fa6e0',
				herba: '#7bbb46',
				arbusto: '#5a9e34',
				folla: '#9ccc65',
				pilulaAzul: '#bfe3f7',
				pilulaVerde: '#d9ebcf',
				bordeAzul: '#4a98d8',
				textoAzul: '#0d4a85',
				texto: '#1f1f1f',
			};
			var sans = 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
			ctx.setTransform(1, 0, 0, 1, 0, 0);
			ctx.clearRect(0, 0, canvas.width, canvas.height);
			ctx.setTransform(K, 0, 0, K, 0, 0);
			ctx.save();
			carneRect(ctx, 0, 0, W, H, 36);
			ctx.clip();
			ctx.fillStyle = cor.crema;
			ctx.fillRect(0, 0, W, H);
			carneFondo(ctx, W, H, cor);

			// Header: the logo in a white frame, a divider and the association
			// name. A round or square logo (the site icon) sits in a circle and
			// fills it; a wide one keeps the oval.
			var x = 44;
			if (logo) {
				var proporcion = (logo.naturalWidth || 100) / (logo.naturalHeight || 100);
				var redondo = proporcion >= 0.8 && proporcion <= 1.25;
				var cx = redondo ? 116 : 126;
				var cy = redondo ? 84 : 78;
				var rx = redondo ? 74 : 94;
				var ry = redondo ? 74 : 68;
				var divisor = redondo ? 216 : 248;
				ctx.save();
				ctx.shadowColor = 'rgba(0, 0, 0, 0.18)';
				ctx.shadowBlur = 8;
				ctx.shadowOffsetY = 2;
				ctx.fillStyle = '#ffffff';
				ctx.beginPath();
				ctx.ellipse(cx, cy, rx, ry, 0, 0, Math.PI * 2);
				ctx.fill();
				ctx.restore();
				ctx.save();
				var ix = rx - (redondo ? 5 : 7);
				var iy = ry - (redondo ? 5 : 7);
				ctx.beginPath();
				ctx.ellipse(cx, cy, ix, iy, 0, 0, Math.PI * 2);
				ctx.clip();
				var nw = logo.naturalWidth || 100;
				var nh = logo.naturalHeight || 100;
				var r = nw / nh;
				var lw;
				var lh;
				if (redondo) {
					// Cover the circle: a round logo fills its frame edge to edge.
					lw = r >= 1 ? 2 * iy * r : 2 * ix;
					lh = lw / r;
				} else {
					// Fit the logo to the rectangle inscribed in the oval, a little
					// larger so wide logos do not look tiny (the corners are clipped).
					var hy = 1 / Math.sqrt((r * r) / (ix * ix) + 1 / (iy * iy));
					lw = Math.min(2 * ix, 2 * r * hy * 1.12);
					lh = lw / r;
					if (lh > 2 * iy) { lh = 2 * iy; lw = lh * r; }
				}
				ctx.drawImage(logo, cx - lw / 2, cy - lh / 2, lw, lh);
				ctx.restore();
				ctx.strokeStyle = '#cfe3d8';
				ctx.lineWidth = 3;
				ctx.lineCap = 'round';
				ctx.beginPath();
				ctx.moveTo(divisor, 42);
				ctx.lineTo(divisor, 108);
				ctx.stroke();
				x = divisor + 24;
			}
			var nome = String(d.asociacion || '');
			// Without the cloud the name may use the whole header.
			var maxW = 968 - x;
			ctx.fillStyle = '#ffffff';
			ctx.textBaseline = 'middle';
			ctx.textAlign = 'left';
			var tam = 40;
			ctx.font = '700 ' + tam + 'px ' + sans;
			while (tam > 28 && ctx.measureText(nome).width > maxW) {
				tam -= 2;
				ctx.font = '700 ' + tam + 'px ' + sans;
			}
			if (ctx.measureText(nome).width <= maxW) {
				ctx.fillText(nome, x, 72);
			} else {
				// Two lines: split at the space nearest the middle.
				var medio = Math.floor(nome.length / 2);
				var corte = nome.lastIndexOf(' ', medio);
				if (corte < 1) { corte = nome.indexOf(' ', medio); }
				var l1 = corte > 0 ? nome.slice(0, corte) : nome;
				var l2 = corte > 0 ? nome.slice(corte + 1) : '';
				ctx.fillText(carneTexto(ctx, l1, maxW), x, 52);
				ctx.fillText(carneTexto(ctx, l2, maxW), x, 94);
			}

			// QR (right): white rounded box, dark green border, pure black
			// modules and a quiet zone of at least 4 modules.
			var lado = 334;
			var qx = W - lado - 52;
			var qy = 178;
			carneRect(ctx, qx, qy, lado, lado, 26);
			ctx.fillStyle = '#ffffff';
			ctx.fill();
			ctx.strokeStyle = cor.verde;
			ctx.lineWidth = 5;
			ctx.stroke();
			if (d.url && typeof window.qrcode === 'function') {
				try {
					var qr = window.qrcode(0, 'M');
					qr.addData(String(d.url));
					qr.make();
					var n = qr.getModuleCount();
					var interior = (lado - 20) * K; // Inside the border, in device pixels.
					var m = Math.floor(interior / (n + 8));
					if (m >= 1) {
						var ox = Math.round(qx * K + (lado * K - m * n) / 2);
						var oy = Math.round(qy * K + (lado * K - m * n) / 2);
						ctx.save();
						ctx.setTransform(1, 0, 0, 1, 0, 0); // Whole device pixels: sharp edges.
						ctx.fillStyle = '#000000';
						for (var rr = 0; rr < n; rr++) {
							for (var c = 0; c < n; c++) {
								if (qr.isDark(rr, c)) { ctx.fillRect(ox + c * m, oy + rr * m, m, m); }
							}
						}
						ctx.restore();
					}
				} catch (_) {}
			}

			// Body (left): «Familia socia», names, school year, code.
			var bx = 40;
			var bw = qx - bx - 30;
			ctx.textBaseline = 'middle';
			ctx.font = '800 52px ' + sans;
			var fam = carneTexto(ctx, __( 'Familia socia', 'anpa-socios' ), bw - 60);
			var pw = Math.min(bw, ctx.measureText(fam).width + 60);
			carnePilula(ctx, bx, 180, pw, 76, cor.pilulaAzul);
			ctx.fillStyle = cor.textoVerde;
			ctx.fillText(fam, bx + 30, 220);
			if (bx + pw + 44 < qx - 6) {
				// Three short strokes, like the mock-up's sparkle.
				ctx.strokeStyle = '#2e7d32';
				ctx.lineWidth = 5;
				ctx.lineCap = 'round';
				[[pw + 8, 178, pw + 16, 162], [pw + 18, 192, pw + 32, 182], [pw + 22, 208, pw + 38, 206]].forEach(function (s) {
					ctx.beginPath();
					ctx.moveTo(bx + s[0], s[1]);
					ctx.lineTo(bx + s[2], s[3]);
					ctx.stroke();
				});
			}

			var adultos = Array.isArray(d.adultos) ? d.adultos.map(String).filter(function (a) { return a.trim() !== ''; }).slice(0, 4) : [];
			// Names band: down to the school year pill, or to the code without one.
			var faixa = { topo: 266, alto: d.curso ? 120 : 190 };
			var base = adultos.length <= 2 ? 34 : (adultos.length === 3 ? 29 : 25);
			var linhaAlto = adultos.length <= 2 ? 48 : (adultos.length === 3 ? 38 : 30);
			var y0 = faixa.topo + (faixa.alto - linhaAlto * adultos.length) / 2 + linhaAlto / 2;
			ctx.fillStyle = cor.texto;
			adultos.forEach(function (a, i) {
				// Long names get a smaller font before they are ever cut.
				var fs = base;
				ctx.font = '600 ' + fs + 'px ' + sans;
				while (fs > 22 && ctx.measureText(a).width > bw - 16) {
					fs -= 1;
					ctx.font = '600 ' + fs + 'px ' + sans;
				}
				ctx.fillText(carneTexto(ctx, a, bw - 16), bx + 16, y0 + i * linhaAlto);
			});

			if (d.curso) {
				ctx.font = '600 30px ' + sans;
				/* translators: %s: school year */
				var curso = carneTexto(ctx, sprintf( __( 'Curso %s', 'anpa-socios' ), String(d.curso) ), bw - 100);
				var cw = Math.min(bw - 4, ctx.measureText(curso).width + 100);
				carnePilula(ctx, bx + 4, 396, cw, 58, null, cor.bordeAzul, 3);
				// Calendar icon.
				ctx.strokeStyle = cor.textoVerde;
				ctx.lineWidth = 3.5;
				ctx.lineJoin = 'round';
				ctx.lineCap = 'round';
				carneRect(ctx, bx + 28, 410, 32, 30, 5);
				ctx.stroke();
				ctx.beginPath();
				ctx.moveTo(bx + 28, 420);
				ctx.lineTo(bx + 60, 420);
				ctx.moveTo(bx + 37, 405);
				ctx.lineTo(bx + 37, 413);
				ctx.moveTo(bx + 51, 405);
				ctx.lineTo(bx + 51, 413);
				ctx.stroke();
				ctx.fillStyle = cor.textoAzul;
				ctx.fillText(curso, bx + 76, 426);
			}

			var codigo = carneCodigo(d.codigo);
			if (codigo) {
				ctx.font = '700 40px ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace';
				var cod = carneTexto(ctx, codigo, bw - 84);
				var kw = Math.min(bw + 6, ctx.measureText(cod).width + 104);
				carnePilula(ctx, bx - 6, 470, kw, 68, cor.pilulaVerde);
				// Tag icon.
				ctx.save();
				ctx.translate(bx + 34, 504);
				ctx.rotate(-Math.PI / 4);
				ctx.strokeStyle = cor.textoVerde;
				ctx.lineWidth = 4;
				ctx.lineJoin = 'round';
				ctx.beginPath();
				ctx.moveTo(-16, -11);
				ctx.lineTo(8, -11);
				ctx.lineTo(18, 0);
				ctx.lineTo(8, 11);
				ctx.lineTo(-16, 11);
				ctx.closePath();
				ctx.stroke();
				ctx.beginPath();
				ctx.arc(5, 0, 3, 0, Math.PI * 2);
				ctx.stroke();
				ctx.restore();
				ctx.fillStyle = cor.textoVerde;
				ctx.fillText(cod, bx + 66, 506);
			}
			ctx.restore();
			ctx.setTransform(1, 0, 0, 1, 0, 0); // Callers copy the canvas pixel for pixel.
			return true;
		}
		function cargarLogoCarne(url) {
			return new Promise(function (resolve) {
				var u = carneUrlSegura(url);
				if (!u) { resolve(null); return; }
				var img = new Image();
				var t = setTimeout(function () { resolve(null); }, 6000);
				img.crossOrigin = 'anonymous'; // Without CORS it fails instead of tainting the canvas.
				img.onload = function () { clearTimeout(t); resolve(img); };
				img.onerror = function () { clearTimeout(t); resolve(null); };
				img.src = u;
			});
		}
		function amosarCarne(d) {
			var host = root.querySelector('[data-panel-carne]');
			if (!host) { return; }
			var seq = ++carneSeq;
			carneDatos = d;
			host.textContent = '';
			var canvas = document.createElement('canvas');
			canvas.className = 'anpa-carne-canvas';
			canvas.setAttribute('role', 'img');
			var nomes = Array.isArray(d.adultos) ? d.adultos.map(String).join(', ') : '';
			/* translators: 1: association name, 2: parents' names, 3: card code */
			canvas.setAttribute('aria-label', sprintf( __( 'Carné de familia socia de %1$s: %2$s. Código %3$s.', 'anpa-socios' ), String(d.asociacion || ''), nomes, String(d.codigo || '') ));
			debuxarCarneCanvas(canvas, d, null);
			carneCanvas = canvas;
			// The wrapper is what «Imprimir» prints (only the card).
			var tarxeta = document.createElement('div');
			tarxeta.className = 'anpa-carne-tarxeta';
			tarxeta.appendChild(canvas);
			host.appendChild(tarxeta);
			var cod = document.createElement('p');
			cod.className = 'anpa-carne-codigo';
			cod.textContent = carneCodigo(d.codigo);
			host.appendChild(cod);
			var rexistro = document.createElement('p');
			rexistro.className = 'anpa-carne-rexistro anpa-area-muted';
			rexistro.textContent = __( 'Cada vez que un establecemento consulta este carné queda rexistrado (día, hora e establecemento) para as estatísticas da ANPA e para revisar posibles erros. Só a xunta directiva pode velo.', 'anpa-socios' );
			host.appendChild(rexistro);
			if (!d.url) {
				var aviso = document.createElement('p');
				aviso.className = 'anpa-carne-aviso';
				aviso.textContent = __( 'Aínda non se pode xerar o QR: falta a páxina de caixa dos comercios. Avisa á xunta directiva.', 'anpa-socios' );
				host.appendChild(aviso);
			}
			var accions = root.querySelector('[data-carne-accions]');
			if (accions) { accions.hidden = false; }
			var cargar = root.querySelector('[data-carne-cargar]');
			if (cargar) { cargar.hidden = true; }
			var campo = root.querySelector('[data-carne-correo-campo]');
			var caixa = root.querySelector('[data-carne-correo]');
			if (campo && caixa) {
				caixa.checked = d.recibir_correo !== false;
				campo.hidden = !root.dataset.carneCorreoUrl;
			}
			// The logo goes in only if it loads and leaves the canvas readable.
			cargarLogoCarne(d.logo_url).then(function (logo) {
				if (!logo || seq !== carneSeq) { return; }
				var proba = document.createElement('canvas');
				try {
					debuxarCarneCanvas(proba, d, logo);
					proba.getContext('2d').getImageData(0, 0, 1, 1);
				} catch (_) {
					return; // Tainted or failed: keep the card without the logo.
				}
				var ctx = canvas.getContext('2d');
				ctx.clearRect(0, 0, canvas.width, canvas.height);
				ctx.drawImage(proba, 0, 0);
			});
		}
		function textoRestanCarne(o) {
			if (o.ilimitada) { return __( 'Sen límite: non hai que rexistrala', 'anpa-socios' ); }
			if (o.restan === null || o.restan === undefined) { return __( 'Usos ilimitados', 'anpa-socios' ); }
			var n = parseInt(o.restan, 10) || 0;
			// 1.106.0: a per-day offer; `restan` is today's.
			if (o.usos_periodo === 'dia') { return n > 0 ? __( 'Dispoñible hoxe', 'anpa-socios' ) : __( 'Xa a usaches hoxe', 'anpa-socios' ); }
			if (n <= 0) { return __( 'Xa usada', 'anpa-socios' ); }
			if (n === 1) { return __( 'Queda 1 uso', 'anpa-socios' ); }
			/* translators: %d: remaining uses */
			return sprintf( __( 'Quedan %d usos', 'anpa-socios' ), n );
		}
		function amosarOfertasCarne(ofertas) {
			var host = root.querySelector('[data-carne-ofertas]');
			if (!host) { return; }
			host.textContent = '';
			var h = document.createElement('h4');
			h.textContent = __( 'Vantaxes para familias socias', 'anpa-socios' );
			host.appendChild(h);
			if (!ofertas.length) {
				var nada = document.createElement('p');
				nada.className = 'anpa-area-muted';
				nada.textContent = __( 'Agora mesmo non hai vantaxes publicadas.', 'anpa-socios' );
				host.appendChild(nada);
				host.hidden = false;
				return;
			}
			var ul = document.createElement('ul');
			ul.className = 'anpa-carne-ofertas-lista';
			ofertas.forEach(function (o) {
				var li = document.createElement('li');
				li.className = 'anpa-carne-oferta-item' + (o.disponible === false ? ' anpa-carne-oferta-item--usada' : '');
				var src = carneUrlSegura(o.imaxe_url);
				if (src) {
					var img = document.createElement('img');
					img.src = src;
					img.alt = '';
					img.loading = 'lazy';
					img.decoding = 'async';
					img.className = 'anpa-carne-oferta-imaxe';
					li.appendChild(img);
				}
				var corpo = document.createElement('div');
				corpo.className = 'anpa-carne-oferta-corpo';
				// 1.119.0: the shop's logo next to its name (a link to its web when
				// it has one) and its category as a small tag. No address.
				var tenda = document.createElement('div');
				tenda.className = 'anpa-carne-oferta-comercio';
				var logoTenda = carneUrlSegura(o.logo_url);
				if (logoTenda) {
					var li2 = document.createElement('img');
					li2.src = logoTenda;
					li2.alt = '';
					li2.loading = 'lazy';
					li2.decoding = 'async';
					li2.className = 'anpa-carne-oferta-logo';
					tenda.appendChild(li2);
				}
				var webTenda = carneUrlSegura(o.web);
				var nomeTenda = document.createElement(webTenda ? 'a' : 'span');
				nomeTenda.className = 'anpa-carne-oferta-nome';
				nomeTenda.textContent = String(o.comercio || '');
				if (webTenda) {
					nomeTenda.href = webTenda;
					nomeTenda.target = '_blank';
					nomeTenda.rel = 'noopener noreferrer';
				}
				tenda.appendChild(nomeTenda);
				if (o.categoria) {
					var catTenda = document.createElement('span');
					catTenda.className = 'anpa-carne-oferta-categoria';
					catTenda.textContent = String(o.categoria);
					tenda.appendChild(catTenda);
				}
				corpo.appendChild(tenda);
				// 1.121.0: the shop's Instagram, and its phone, address and email only
				// when it allows it (the server sends '' otherwise).
				var contactoTenda = carneContacto(o);
				if (contactoTenda) { corpo.appendChild(contactoTenda); }
				var tit = document.createElement('p');
				tit.className = 'anpa-carne-oferta-titulo';
				if (o.desconto) {
					var desc = document.createElement('span');
					desc.className = 'anpa-carne-oferta-desconto';
					desc.textContent = String(o.desconto);
					tit.appendChild(desc);
					tit.appendChild(document.createTextNode(' '));
				}
				tit.appendChild(document.createTextNode(String(o.titulo || '')));
				corpo.appendChild(tit);
				if (o.descricion) {
					var dsc = document.createElement('p');
					dsc.className = 'anpa-carne-oferta-texto';
					dsc.textContent = String(o.descricion);
					corpo.appendChild(dsc);
				}
				if (o.condicions) {
					var cnd = document.createElement('p');
					cnd.className = 'anpa-carne-oferta-texto anpa-area-muted';
					cnd.textContent = String(o.condicions);
					corpo.appendChild(cnd);
				}
				var et = document.createElement('p');
				et.className = 'anpa-carne-oferta-etiquetas';
				var resta = document.createElement('span');
				resta.className = 'anpa-carne-etiqueta anpa-carne-etiqueta--restan'
					+ (o.ilimitada ? ' anpa-carne-etiqueta--ilimitada' : '')
					+ (o.disponible === false && !o.ilimitada ? ' anpa-carne-etiqueta--usada' : '');
				resta.textContent = textoRestanCarne(o);
				et.appendChild(resta);
				if (o.usos_periodo === 'dia' && !o.ilimitada) {
					et.appendChild(document.createTextNode(' '));
					var dia = document.createElement('span');
					dia.className = 'anpa-carne-etiqueta';
					var nd = parseInt(o.usos_familia, 10) || 1;
					/* translators: %d: uses per family each day */
					dia.textContent = nd === 1 ? __( 'Un uso ao día', 'anpa-socios' ) : sprintf( __( '%d usos ao día', 'anpa-socios' ), nd );
					et.appendChild(dia);
				}
				et.appendChild(document.createTextNode(' '));
				var acu = document.createElement('span');
				acu.className = 'anpa-carne-etiqueta';
				acu.textContent = o.acumulable ? __( 'Acumulable con outras ofertas', 'anpa-socios' ) : __( 'Non acumulable', 'anpa-socios' );
				et.appendChild(acu);
				var ata = String(o.valida_ata || '');
				var conFin = /^\d{4}-\d{2}-\d{2}$/.test(ata) && ata !== '0000-00-00';
				if (conFin || o.permanente !== false) {
					et.appendChild(document.createTextNode(' '));
					var vx = document.createElement('span');
					vx.className = 'anpa-carne-etiqueta';
					if (conFin) {
						var p = ata.split('-');
						/* translators: %s: date (d/m/yyyy) */
						vx.textContent = sprintf( __( 'Ata o %s', 'anpa-socios' ), parseInt(p[2], 10) + '/' + parseInt(p[1], 10) + '/' + p[0] );
					} else {
						vx.textContent = __( 'Permanente', 'anpa-socios' );
					}
					et.appendChild(vx);
				}
				corpo.appendChild(et);
				li.appendChild(corpo);
				ul.appendChild(li);
			});
			host.appendChild(ul);
			host.hidden = false;
		}
		// Called when the panel opens: the card and the offers, silently (a
		// family that is not a member now simply gets a short note).
		function cargarOfertasCarne() {
			var host = root.querySelector('[data-panel-carne]');
			if (!host || !root.dataset.carneUrl || !areaToken) { return; }
			var seq = ++carneSeq;
			var cab = { 'X-Anpa-Area-Token': areaToken };
			// 1.130.0: the card's styles (colab.css) and the QR generator load on first use,
			// together with the card data; the card is drawn only when both are there.
			var recursos = Promise.all([loadAsset(root.dataset.lazyCarneCss, 'css'), loadAsset(root.dataset.lazyCarneJs, 'js')]);
			Promise.all([fetch(root.dataset.carneUrl, { method: 'GET', headers: cab, cache: 'no-store' }), recursos])
				.then(function (res) { return res[0]; })
				.then(function (r) {
					if (r.status === 401) { areaSessionExpired(root); return { expired: true }; }
					if (r.ok) { extendAreaToken(); }
					return r.json().catch(function () { return null; }).then(function (d) { return { ok: r.ok, d: d }; });
				})
				.then(function (res) {
					if (res.expired || seq !== carneSeq) { return; }
					if (res.ok && res.d && res.d.codigo) {
						amosarCarne(res.d);
						return;
					}
					host.textContent = '';
					var p = document.createElement('p');
					p.className = 'anpa-area-muted';
					p.textContent = (res.d && typeof res.d.message === 'string' && res.d.message) || __( 'Non se puido cargar o carné.', 'anpa-socios' );
					host.appendChild(p);
					var cargar = root.querySelector('[data-carne-cargar]');
					if (cargar) { cargar.hidden = false; }
				})
				.catch(function () {
					var cargar = root.querySelector('[data-carne-cargar]');
					if (cargar) { cargar.hidden = false; }
				});
			if (root.dataset.carneOfertasUrl) {
				fetch(root.dataset.carneOfertasUrl, { method: 'GET', headers: cab, cache: 'no-store' })
					.then(function (r) {
						if (r.status === 401) { areaSessionExpired(root); return null; }
						return r.ok ? r.json() : null;
					})
					.then(function (d) {
						if (d && Array.isArray(d.ofertas)) { amosarOfertasCarne(d.ofertas); }
					})
					.catch(function () {});
			}
		}
		bind('[data-action="carne"]', 'click', function () {
			showMessage(root, '', 'info');
			cargarOfertasCarne();
		});
		bind('[data-action="carne-descargar"]', 'click', function () {
			if (!carneCanvas || typeof carneCanvas.toBlob !== 'function') { return; }
			try {
				carneCanvas.toBlob(function (blob) {
					if (!blob) {
						showMessage(root, __( 'Non se puido preparar a imaxe do carné.', 'anpa-socios' ), 'error');
						return;
					}
					var u = URL.createObjectURL(blob);
					var a = document.createElement('a');
					a.href = u;
					a.download = 'carne-familia-socia.png';
					a.hidden = true;
					document.body.appendChild(a);
					a.click();
					document.body.removeChild(a);
					setTimeout(function () { URL.revokeObjectURL(u); }, 30000);
				}, 'image/png');
			} catch (_) {
				showMessage(root, __( 'Non se puido preparar a imaxe do carné.', 'anpa-socios' ), 'error');
			}
		});
		bind('[data-action="carne-imprimir"]', 'click', function () {
			var panelCarne = root.querySelector('[data-panel-carne]');
			// Only the card itself goes to paper (not the code line or the notice).
			var host = (panelCarne && panelCarne.querySelector('.anpa-carne-tarxeta')) || panelCarne;
			if (!host || !carneCanvas) { return; }
			var html = document.documentElement;
			var limpar = function () {
				html.classList.remove('anpa-colab-imprimindo');
				host.classList.remove('anpa-colab-imprimible');
				window.removeEventListener('afterprint', limpar);
			};
			html.classList.add('anpa-colab-imprimindo');
			host.classList.add('anpa-colab-imprimible');
			window.addEventListener('afterprint', limpar);
			try { window.print(); } catch (_) {}
			setTimeout(limpar, 1000);
		});
		bind('[data-action="carne-renovar"]', 'click', async () => {
			if (!areaToken || !root.dataset.carneRenovarUrl) { return; }
			if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Renovar o carné?', 'anpa-socios' ), texto: __( 'Se renovas o carné, o QR e o código actuais deixan de funcionar (tamén os impresos ou descargados). Renovalo agora?', 'anpa-socios' ), aceptar: __( 'Renovar carné', 'anpa-socios' ), perigo: true }))) {
				return;
			}
			const datos = await tokenRequest('POST', root.dataset.carneRenovarUrl, areaToken, {}, root);
			if (!datos || !datos.codigo) { return; }
			amosarCarne(datos);
			showMessage(root, __( 'Carné renovado. O anterior xa non funciona: descarga ou imprime o novo.', 'anpa-socios' ), 'success');
		});
		bind('[data-carne-correo]', 'change', async (ev) => {
			var caixa = ev.target;
			if (!areaToken || !root.dataset.carneCorreoUrl) { return; }
			var querer = !!caixa.checked;
			caixa.disabled = true;
			const res = await tokenRequest('PUT', root.dataset.carneCorreoUrl, areaToken, { recibir: querer }, root);
			caixa.disabled = false;
			if (!res) {
				caixa.checked = !querer;
				return;
			}
			caixa.checked = !!res.recibir_correo;
			if (carneDatos) { carneDatos.recibir_correo = caixa.checked; }
			showMessage(root, caixa.checked
				? __( 'Recibirás por correo as vantaxes cando se anuncien.', 'anpa-socios' )
				: __( 'Xa non recibirás as vantaxes por correo.', 'anpa-socios' ), 'success');
		});

		bind('[data-action="logout"]', 'click', async () => {
			if (areaToken) {
				await tokenRequest('DELETE', root.dataset.logoutUrl, areaToken, null, root);
			}
			limparCarne();
			areaToken = '';
			fase1Token = '';
			clearAreaToken();
			clearIdleTimers();
			hideSessionHeader();
			root.classList.remove('anpa-area-wide');
			showSocioLoggedOut(__( 'Sesión pechada.', 'anpa-socios' ), 'success');
		});

		bind('[data-action="request-baixa"]', 'click', async () => {
			showMessage(root, '', 'info');
			if (!areaToken) {
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}
			const warning = 'Vas solicitar a baixa como socio/a.\n\n'
				+ '\u2022 A baixa será efectiva a FIN DE CURSO, tras a confirmación da directiva.\n'
				+ '\u2022 A cota anual do curso xa xerada NON se devolve.\n'
				+ '\u2022 Avisarase á directiva da túa solicitude.\n\n'
				+ 'Queres continuar?';
			if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Solicitar a baixa?', 'anpa-socios' ), texto: warning, aceptar: __( 'Solicitar baixa', 'anpa-socios' ), perigo: true }))) {
				return;
			}
			const result = await tokenRequest('POST', root.dataset.baixaUrl, areaToken, {}, root);
			if (result) {
				showMessage(root, result.message || __( 'Solicitude de baixa rexistrada.', 'anpa-socios' ), 'success');
				const profile = await tokenRequest('GET', root.dataset.profileUrl, areaToken, null, root);
				if (profile) {
					fillProfile(root, profile);
				}
			}
		});

		bind('[data-action="cancel-baixa"]', 'click', async () => {
			showMessage(root, '', 'info');
			if (!areaToken) {
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}
			const result = await tokenRequest('POST', root.dataset.baixaCancelUrl, areaToken, {}, root);
			if (result) {
				showMessage(root, result.message || __( 'Solicitude de baixa anulada.', 'anpa-socios' ), 'success');
				const profile = await tokenRequest('GET', root.dataset.profileUrl, areaToken, null, root);
				if (profile) {
					fillProfile(root, profile);
				}
			}
		});

		// ── Fillos management ───────────────────────────────────────────

		const fillosListEl = root.querySelector('[data-fillos-list]');
		const filloEditIdEl = root.querySelector('[data-fillo-edit-id]');
		const filloFormTitleEl = root.querySelector('[data-fillos-form-title]');
		const cancelEditBtn = root.querySelector('[data-action="cancel-fillo-edit"]');
		// 1.81.0: children in baixa the family can recover (list built here, below the active one).
		let filloRecuperarId = '';
		let recuperablesEl = null;
		if (fillosListEl) {
			recuperablesEl = document.createElement('div');
			recuperablesEl.className = 'anpa-fillos-recuperables';
			recuperablesEl.hidden = true;
			fillosListEl.insertAdjacentElement('afterend', recuperablesEl);
		}

		// ── Dynamic nivel→aula selectors (ES4) ──
		let populateFilloAulas = function () {};
		(function buildDynamicFilloSelectors() {
			const cursoSel = root.querySelector('#anpa-fillo-curso');
			const aulaSel  = root.querySelector('#anpa-fillo-aula');
			if (!cursoSel || !aulaSel) { return; }

			let estrutura = null;
			try { estrutura = JSON.parse(root.getAttribute('data-estrutura') || ''); } catch (e) { /* fail closed */ }

			const niveis = (estrutura && Array.isArray(estrutura.niveis)) ? estrutura.niveis : [];
			const aulas  = (estrutura && Array.isArray(estrutura.aulas)) ? estrutura.aulas : [];

			populateFilloAulas = function (nivelCod) {
				aulaSel.textContent = '';
				const placeholder = document.createElement('option');
				placeholder.value = '';
				placeholder.textContent = '-- Selecciona --';
				aulaSel.appendChild(placeholder);
				const nivel = niveis.find(function (item) { return item.codigo === nivelCod; });
				if (!nivel) { return; }
				aulas.forEach(function (aula) {
					if (parseInt(aula.nivel_id, 10) !== parseInt(nivel.id, 10)) { return; }
					const option = document.createElement('option');
					option.value = aula.codigo;
					option.textContent = aula.etiqueta;
					aulaSel.appendChild(option);
				});
			};

			if (niveis.length > 0) {
				// Populate curso select from niveis
				cursoSel.textContent = '';
				const ph1 = document.createElement('option'); ph1.value = ''; ph1.textContent = '-- Selecciona --';
				cursoSel.appendChild(ph1);
				niveis.forEach(function (n) {
					const o = document.createElement('option'); o.value = n.codigo; o.textContent = n.etiqueta;
					cursoSel.appendChild(o);
				});

				cursoSel.addEventListener('change', function () { populateFilloAulas(cursoSel.value); });
			} else {
				cursoSel.textContent = '';
				const placeholder = document.createElement('option');
				placeholder.value = '';
				placeholder.textContent = '-- Sen estrutura activa --';
				cursoSel.appendChild(placeholder);
			}
			populateFilloAulas('');
		})();

		function readFilloForm() {
			return {
				nome: (root.querySelector('#anpa-fillo-nome').value || '').trim(),
				apelidos: (root.querySelector('#anpa-fillo-apelidos').value || '').trim(),
				data_nacemento: (root.querySelector('#anpa-fillo-data').value || '').trim(),
				curso: (root.querySelector('#anpa-fillo-curso').value || '').trim(),
				aula: (root.querySelector('#anpa-fillo-aula').value || '').trim(),
			};
		}

		function resetFilloForm() {
			filloEditIdEl.value = '';
			root.querySelector('#anpa-fillo-nome').value = '';
			root.querySelector('#anpa-fillo-apelidos').value = '';
			root.querySelector('#anpa-fillo-data').value = '';
			root.querySelector('#anpa-fillo-curso').value = '';
			root.querySelector('#anpa-fillo-aula').value = '';
			filloFormTitleEl.textContent = 'Engadir fillo/a';
			cancelEditBtn.hidden = true;
			filloRecuperarId = '';
		}

		function fillRecuperarForm(fillo) {
			resetFilloForm();
			filloRecuperarId = String(fillo.id);
			root.querySelector('#anpa-fillo-nome').value = fillo.nome || '';
			root.querySelector('#anpa-fillo-apelidos').value = fillo.apelidos || '';
			root.querySelector('#anpa-fillo-data').value = fillo.data_nacemento || '';
			// The level proposed by age for this course; the family checks it and picks the class letter.
			root.querySelector('#anpa-fillo-curso').value = fillo.curso || '';
			populateFilloAulas(fillo.curso || '');
			root.querySelector('#anpa-fillo-aula').value = '';
			filloFormTitleEl.textContent = __( 'Recuperar fillo/a', 'anpa-socios' ) + ': ' + (fillo.nome || '');
			cancelEditBtn.hidden = false;
		}

		function renderRecuperables(list) {
			if (!recuperablesEl) { return; }
			recuperablesEl.textContent = '';
			recuperablesEl.hidden = !Array.isArray(list) || list.length === 0;
			if (recuperablesEl.hidden) { return; }
			const h = document.createElement('h3');
			h.textContent = __( 'Fillos/as de cursos anteriores', 'anpa-socios' );
			recuperablesEl.appendChild(h);
			const p = document.createElement('p');
			p.className = 'anpa-area-muted';
			p.textContent = __( 'Estes fillos/as estiveron dados de alta connosco. Se seguen no colexio, pulsa «Recuperar», comproba o curso, escolle a aula e garda: recuperas os seus datos sen escribilos de novo.', 'anpa-socios' );
			recuperablesEl.appendChild(p);
			list.forEach((fillo) => {
				const row = document.createElement('div');
				row.className = 'anpa-fillo-row';
				const info = document.createElement('span');
				info.className = 'anpa-fillo-info';
				info.textContent = (fillo.nome || '') + ' ' + (fillo.apelidos || '') + (fillo.curso_anterior ? ' (' + __( 'antes en', 'anpa-socios' ) + ' ' + fillo.curso_anterior + ')' : '');
				row.appendChild(info);
				if (fillo.fora_de_idade) {
					const note = document.createElement('span');
					note.className = 'anpa-area-muted';
					note.textContent = __( 'Pola idade pode que xa rematase no colexio.', 'anpa-socios' );
					row.appendChild(note);
				}
				const btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'anpa-area-secondary';
				btn.dataset.filloRecuperar = String(fillo.id);
				btn.textContent = __( 'Recuperar', 'anpa-socios' );
				row.appendChild(btn);
				recuperablesEl.appendChild(row);
			});
		}

		async function loadRecuperables() {
			if (!areaToken || !recuperablesEl) { return []; }
			const list = await tokenRequest('GET', root.dataset.fillosUrl + '/recuperables', areaToken, null, root);
			renderRecuperables(Array.isArray(list) ? list : []);
			return Array.isArray(list) ? list : [];
		}

		/** The recoverable children without painting them (loadFillos paints them once the list is there). */
		async function pedirRecuperables() {
			if (!areaToken || !recuperablesEl) { return []; }
			const list = await tokenRequest('GET', root.dataset.fillosUrl + '/recuperables', areaToken, null, root);
			return Array.isArray(list) ? list : [];
		}

		function fillFilloForm(fillo) {
			filloRecuperarId = '';
			filloEditIdEl.value = String(fillo.id);
			root.querySelector('#anpa-fillo-nome').value = fillo.nome || '';
			root.querySelector('#anpa-fillo-apelidos').value = fillo.apelidos || '';
			root.querySelector('#anpa-fillo-data').value = fillo.data_nacemento || '';
			root.querySelector('#anpa-fillo-curso').value = fillo.curso || '';
			populateFilloAulas(fillo.curso || '');
			root.querySelector('#anpa-fillo-aula').value = fillo.aula || '';
			filloFormTitleEl.textContent = 'Editar fillo/a';
			cancelEditBtn.hidden = false;
		}

		function renderFillos(list) {
			fillosListEl.textContent = '';
			if (!Array.isArray(list) || list.length === 0) {
				const empty = document.createElement('p');
				empty.className = 'anpa-area-muted';
				empty.textContent = 'Aínda non engadiches ningún fillo/a.';
				fillosListEl.appendChild(empty);
				return;
			}

			list.forEach((fillo) => {
				const row = document.createElement('div');
				row.className = 'anpa-fillo-row';

				const info = document.createElement('span');
				info.className = 'anpa-fillo-info';
				const detail = [fillo.curso, fillo.aula].filter(Boolean).join(' · ');
				info.textContent = (fillo.nome || '') + ' ' + (fillo.apelidos || '') + (detail ? ' (' + detail + ')' : '');
				row.appendChild(info);
				if (!fillo.aula) {
					// 1.54.0: the letter was cleared (level change or start-of-year reset).
					const warn = document.createElement('span');
					warn.className = 'anpa-area-required-warning anpa-fillo-sen-aula';
					warn.textContent = __( 'Falta a aula (letra da clase): pulsa «Editar», escolle o curso e a aula e garda. Sen ela non se pode matricular.', 'anpa-socios' );
					row.appendChild(warn);
				}

				const editBtn = document.createElement('button');
				editBtn.type = 'button';
				editBtn.className = 'anpa-area-secondary';
				editBtn.dataset.filloEdit = String(fillo.id);
				editBtn.textContent = __( 'Editar', 'anpa-socios' );
				row.appendChild(editBtn);

				const delBtn = document.createElement('button');
				delBtn.type = 'button';
				delBtn.className = 'anpa-area-secondary';
				delBtn.dataset.filloDelete = String(fillo.id);
				delBtn.dataset.action = 'deactivate';
			delBtn.textContent = __( 'Desactivar', 'anpa-socios' );
				row.appendChild(delBtn);

				fillosListEl.appendChild(row);
			});
		}

		async function loadFillos() {
			if (!areaToken) {
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}
			// 1.130.0: the list and the recoverable children are independent: asked together.
			const [list, recuperables] = await Promise.all([
				tokenRequest('GET', root.dataset.fillosUrl, areaToken, null, root),
				pedirRecuperables(),
			]);
			if (list) {
				renderFillos(list);
				renderRecuperables(recuperables);
			}
		}

		// ── Extraescolares (socio self-enrolment, fase7 PR-7d) ───────────
		const EXTRA_DIA_LABELS = { luns: 'Luns', martes: 'Martes', mercores: 'Mércores', xoves: 'Xoves', venres: 'Venres' };
		const EXTRA_ESTADO_LABELS = {
			activo: 'Matriculado/a',
			lista_espera: __( 'En lista de espera', 'anpa-socios' ),
			oferta: __( 'Oferta de praza pendente', 'anpa-socios' ),
			baixa_solicitada: __( 'Baixa solicitada', 'anpa-socios' ),
			pendente_aprobacion: __( 'Pendente de aprobación pola directiva', 'anpa-socios' ),
			baixa: __( 'Baixa', 'anpa-socios' ),
		};
		// 1.68.0: with the course active but the enrolment window closed, the offer is
		// still shown and a request lands as «pendente_aprobacion» for the junta.
		let ofertaPechada = false;

		function extraDiasText(csv) {
			return String(csv || '').split(',').filter(Boolean).map((d) => EXTRA_DIA_LABELS[d] || d).join(', ');
		}

		/**
		 * 1.56.1: GET /area/me/matriculas returns { matriculas, current, available_courses }
		 * (a bare array in very old builds). Reading it as an array hid every enrolment
		 * behind «Aínda non tes ningunha matrícula».
		 */
		function matriculasList(mats) {
			if (Array.isArray(mats)) { return mats; }
			return mats && Array.isArray(mats.matriculas) ? mats.matriculas : [];
		}

		// 1.130.0: Extraescolares has three sub-tabs. Each loads its data the first time it
		// is opened and keeps it for the page lifetime (reset when the session token changes);
		// the enrolled list and the sign-up form are invalidated after an enrol, baixa,
		// accept or reject (loadExtraescolares).
		var EXTRA_SUBS = ['minas', 'prazas', 'apuntarse'];
		var EXTRA_SUB_HASH = EXTRA_SUBS.map(function (k) { return 'extraescolares-' + k; });
		var extraSubTabs = null;
		var extraCache = { token: '', feito: {} };

		function extraSubActual() {
			return extraSubTabs && extraSubTabs.actual() ? extraSubTabs.actual().replace('extraescolares-', '') : 'minas';
		}

		async function cargarSubExtra(sub) {
			if (extraCache.token !== areaToken) { extraCache = { token: areaToken, feito: {} }; }
			if (extraCache.feito[sub]) { return; }
			extraCache.feito[sub] = true;
			try {
				if (sub === 'prazas') { await cargarPrazas(); }
				else if (sub === 'apuntarse') { await cargarApuntarse(); }
				else { await cargarMinas(); }
			} catch (e) {
				extraCache.feito[sub] = false;
			}
		}

		/** Opens the Extraescolares tab: the sub-tab named in the address, else the one already open. */
		function abrirExtraescolares() {
			var hash = window.AnpaPestanas ? window.AnpaPestanas.idDoEnderezo(EXTRA_SUB_HASH) : '';
			if (hash && extraSubTabs) {
				extraSubTabs.marcar(hash, false, false);
			} else if (extraSubTabs && !extraSubTabs.actual()) {
				extraSubTabs.marcar('extraescolares-minas', false, false);
			}
			return cargarSubExtra(extraSubActual());
		}

		/** After an enrol, baixa, accept or reject: the list and the form are loaded again. */
		function loadExtraescolares() {
			extraCache.feito.minas = false;
			extraCache.feito.apuntarse = false;
			cifrasCache.promise = null; // 1.130.0: the places changed.
			return cargarSubExtra(extraSubActual());
		}

		(function montarSubpestanas() {
			var barra = root.querySelector('[data-extra-tabs]');
			if (!barra || !window.AnpaPestanas) { return; }
			var lista = [];
			barra.querySelectorAll('[data-subtab]').forEach(function (b) {
				lista.push({ id: 'extraescolares-' + b.dataset.subtab, tab: b, panel: root.querySelector('[data-extra-subpanel="' + b.dataset.subtab + '"]') });
			});
			extraSubTabs = window.AnpaPestanas.montar({
				barra: barra,
				pestanas: lista,
				inicial: 'extraescolares-minas',
				ocultar: true,
				// Only while a member is looking at Extraescolares.
				activo: function () { return !!areaToken && !!navTabs && navTabs.actual() === 'extraescolares'; },
				alEscoller: function () { cargarSubExtra(extraSubActual()); },
			});
			// A sub-tab address followed while another tab is open brings Extraescolares up.
			window.addEventListener('hashchange', function () {
				var hash = window.AnpaPestanas.idDoEnderezo(EXTRA_SUB_HASH);
				var hdr = root.querySelector('[data-session-header]');
				if (hash && areaToken && hdr && !hdr.hidden && navTabs && navTabs.actual() !== 'extraescolares' && NAV_STEPS.extraescolares) {
					navigateArea('extraescolares', { inicial: true, semFoco: true });
				}
			});
		}());

		async function cargarMinas() {
			const matsEl = root.querySelector('[data-extra-matriculas]');
			if (!matsEl) { return; }
			matsEl.textContent = '';
			const mats = await tokenRequest('GET', root.dataset.extraMatriculasUrl, areaToken, null, root);
			renderMatriculas(matsEl, matriculasList(mats));
		}

		// «Actividades e prazas»: the occupancy of /area/cifras (the same data as before in Inicio).
		async function cargarPrazas() {
			const host = root.querySelector('[data-extra-prazas]');
			if (!host || !root.dataset.cifrasUrl) { return; }
			host.textContent = '';
			// 1.130.0: the figures (shared with Inicio, fetched once) and the styles and
			// details window of the occupancy come together; the window must be there
			// before pintarOcupacion looks for it.
			const lote = await Promise.all([
				cargarCifras(),
				loadAsset(root.dataset.lazyCifrasCss, 'css'),
				loadAsset(root.dataset.lazyExtraDialogCss, 'css'),
				loadAsset(root.dataset.lazyExtraDialogJs, 'js'),
			]);
			if (!areaToken) { return; } // a 401 ended the session meanwhile
			const data = lote[0];
			const p = document.createElement('p');
			p.className = 'anpa-area-muted';
			if (!data || !Array.isArray(data.actividades)) {
				p.textContent = __( 'Non se puideron cargar as prazas. Volve intentalo máis tarde.', 'anpa-socios' );
				host.appendChild(p);
				throw new Error('prazas');
			}
			if (!data.actividades.length) {
				p.textContent = __( 'Aínda non hai actividades publicadas.', 'anpa-socios' );
				host.appendChild(p);
				return;
			}
			pintarOcupacion(host, data.actividades);
		}

		async function cargarApuntarse() {
			const enrolEl = root.querySelector('[data-extra-enrol]');
			if (!enrolEl) { return; }
			enrolEl.textContent = '';

			// Banking gate: without COMPLETE SEPA details the family cannot enrol
			// (the backend enforces this too). Show a red notice + CTA instead of
			// the enrolment form. Existing matrículas above stay visible.
			// 1.130.0: banking and children are independent: asked together.
			const [banking, fillos] = await Promise.all([
				tokenRequest('GET', root.dataset.profileUrl + '/banking', areaToken, null, root),
				tokenRequest('GET', root.dataset.fillosUrl, areaToken, null, root),
			]);
			if (!banking || !banking.banking_complete) {
				const warn = document.createElement('p');
				warn.className = 'anpa-area-required-warning';
				warn.textContent = __( 'Para matricular en actividades debes ter os datos bancarios completos (IBAN, NIF do titular, enderezo e código postal). Complétaos en «Conta / IBAN».', 'anpa-socios' );
				enrolEl.appendChild(warn);
				const goBtn = document.createElement('button');
				goBtn.type = 'button';
				goBtn.textContent = __( 'Completar Conta / IBAN', 'anpa-socios' );
				goBtn.addEventListener('click', function () { irAPestana('banking'); });
				enrolEl.appendChild(goBtn);
				return;
			}

			const fillosList = Array.isArray(fillos) ? fillos : [];
			let oferta = [];
			if (fillosList.length) {
				const sep = String(root.dataset.extraOfertaUrl || '').indexOf('?') === -1 ? '?' : '&';
				const ofertaData = await tokenRequest('GET', root.dataset.extraOfertaUrl + sep + 'fillo_id=' + encodeURIComponent(fillosList[0].id), areaToken, null, root);
				oferta = Array.isArray(ofertaData) ? ofertaData : (ofertaData && Array.isArray(ofertaData.activities) ? ofertaData.activities : []);
				ofertaPechada = !!(ofertaData && !Array.isArray(ofertaData) && ofertaData.matriculas_abertas === false);
			}
			renderEnrolForm(enrolEl, oferta, fillosList);
		}

		function renderMatriculas(host, list) {
			if (!list.length) {
				const p = document.createElement('p');
				p.className = 'anpa-area-muted';
				p.textContent = __( 'Aínda non tes ningunha matrícula en extraescolares.', 'anpa-socios' );
				host.appendChild(p);
				return;
			}
			// 1.97.0: one block per child and one card per enrolment (activity, group,
			// timetable and a state badge) instead of a single line of text.
			const ORDE = { oferta: 0, activo: 1, pendente_aprobacion: 2, lista_espera: 3, baixa_solicitada: 4, baixa: 5 };
			const DIAS = { luns: 'Luns', martes: 'Martes', mercores: 'Mércores', xoves: 'Xoves', venres: 'Venres' };
			const HORARIO = { 'maña': 'Mañá', manha: 'Comedor', tarde: 'Tarde' };
			const nodo = function (tag, cls, text) {
				const e = document.createElement(tag);
				if (cls) { e.className = cls; }
				if (text !== undefined && text !== null && text !== '') { e.textContent = String(text); }
				return e;
			};
			const grupoCurto = function (actividade, grupo) {
				let g = String(grupo || '').trim();
				const a = String(actividade || '').trim();
				if (a && g.toLowerCase().indexOf(a.toLowerCase()) === 0) {
					g = g.slice(a.length).replace(/^[\s:·–—-]+|[\s:·–—-]+$/g, '');
					const m = g.match(/^\((.*)\)$/);
					if (m) { g = m[1].trim(); }
				}
				return g;
			};
			const ordenadas = list.slice().sort(function (x, y) {
				const ox = ORDE[x.estado] === undefined ? 9 : ORDE[x.estado];
				const oy = ORDE[y.estado] === undefined ? 9 : ORDE[y.estado];
				return ox - oy || String(x.actividade || '').localeCompare(String(y.actividade || ''), 'gl');
			});
			const porFillo = {};
			const wrap = nodo('div', 'anpa-extra-mine');
			ordenadas.forEach((m) => {
				const fid = String(m.fillo_id || ((m.fillo_nome || '') + (m.fillo_apelidos || '')));
				if (!porFillo[fid]) {
					const sec = nodo('section', 'anpa-extra-fillo');
					const cab = nodo('div', 'anpa-extra-fillo-cab');
					const nomeFillo = ((m.fillo_nome || '') + ' ' + (m.fillo_apelidos || '')).trim();
					cab.appendChild(nodo('span', 'anpa-extra-fillo-avatar', (m.fillo_nome || '?').trim().charAt(0).toUpperCase()));
					cab.appendChild(nodo('h4', 'anpa-extra-fillo-nome', nomeFillo));
					sec.appendChild(cab);
					const lista = nodo('ul', 'anpa-extra-mine-lista');
					sec.appendChild(lista);
					wrap.appendChild(sec);
					porFillo[fid] = lista;
				}
				const li = nodo('li', 'anpa-extra-mat anpa-extra-mat--' + String(m.estado || '').replace(/[^a-z_]/g, ''));
				const corpo = nodo('div', 'anpa-extra-mat-corpo');
				const topo = nodo('div', 'anpa-extra-mat-topo');
				topo.appendChild(nodo('span', 'anpa-extra-mat-act', m.actividade || ''));
				let estadoTxt = EXTRA_ESTADO_LABELS[m.estado] || m.estado;
				// 1.85.0: the position is the place in THIS group's waiting list.
				if (m.estado === 'lista_espera' && m.posicion) { estadoTxt += ' · ' + sprintf( __( 'posición %s', 'anpa-socios' ), m.posicion ); }
				topo.appendChild(nodo('span', 'anpa-extra-mat-estado', estadoTxt));
				corpo.appendChild(topo);
				const grupo = grupoCurto(m.actividade, m.grupo_nome);
				const dias = String(m.dias || '').split(',').map(function (d) { return DIAS[d.trim()] || ''; }).filter(Boolean).join(', ');
				const detalles = [grupo, dias, String(m.franxa || '').replace('-', '–'), HORARIO[m.horario] || ''].filter(Boolean);
				if (detalles.length) { corpo.appendChild(nodo('p', 'anpa-extra-mat-detalle', detalles.join(' · '))); }
				if (m.estado === 'pendente_aprobacion' && m.oferta_aceptada_en) { corpo.appendChild(nodo('p', 'anpa-extra-mat-nota', __( 'Praza reservada: a directiva confirmaraa.', 'anpa-socios' ))); }
				li.appendChild(corpo);
				const acts = nodo('div', 'anpa-extra-mat-accions');
				li.appendChild(acts);

				const base = root.dataset.extraMatriculaBaseUrl + encodeURIComponent(m.id);
				if (m.estado === 'oferta') {
					const acc = document.createElement('button');
					acc.type = 'button';
					acc.textContent = __( 'Aceptar praza', 'anpa-socios' );
					acc.addEventListener('click', async () => {
						const done = await tokenRequest('POST', base + '/oferta/aceptar', areaToken, {}, root);
						if (done) { showMessage(root, __( 'Praza aceptada e reservada. A directiva confirmaraa e avisarémoste por correo.', 'anpa-socios' ), 'success'); await loadExtraescolares(); }
					});
					acts.appendChild(acc);
					// 1.85.0: turning it down keeps the pupil on the list, at the end.
					const rex = document.createElement('button');
					rex.type = 'button';
					rex.className = 'anpa-area-secondary';
					rex.textContent = __( 'Rexeitar a praza', 'anpa-socios' );
					rex.addEventListener('click', async () => {
						if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Rexeitar a praza?', 'anpa-socios' ), texto: __( 'Rexeitar esta praza? Segues na lista de espera, pero pasas ao final, e a praza ofrécese á seguinte familia.', 'anpa-socios' ), aceptar: __( 'Rexeitar praza', 'anpa-socios' ), perigo: true }))) { return; }
						const done = await tokenRequest('POST', base + '/oferta/rexeitar', areaToken, {}, root);
						if (done) { showMessage(root, __( 'Praza rexeitada: segues na lista de espera, ao final.', 'anpa-socios' ), 'success'); await loadExtraescolares(); }
					});
					acts.appendChild(rex);
				}
				if (m.estado === 'activo' || m.estado === 'lista_espera' || m.estado === 'oferta') {
					const baixa = document.createElement('button');
					baixa.type = 'button';
					baixa.className = 'anpa-area-secondary anpa-area-danger';
					baixa.textContent = __( 'Dar de baixa', 'anpa-socios' );
					baixa.addEventListener('click', async () => {
						if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Dar de baixa da actividade?', 'anpa-socios' ), texto: 'Solicitar a baixa desta actividade?', aceptar: __( 'Solicitar baixa', 'anpa-socios' ), perigo: true }))) { return; }
						const done = await tokenRequest('POST', base + '/baixa', areaToken, {}, root);
						if (done) { showMessage(root, __( 'Solicitude de baixa rexistrada.', 'anpa-socios' ), 'success'); await loadExtraescolares(); }
					});
					acts.appendChild(baixa);
				}
				if (m.estado === 'pendente_aprobacion') {
					const retirar = document.createElement('button');
					retirar.type = 'button';
					retirar.className = 'anpa-area-secondary anpa-area-danger';
					retirar.textContent = __( 'Retirar solicitude', 'anpa-socios' );
					retirar.addEventListener('click', async () => {
						if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Retirar a solicitude?', 'anpa-socios' ), texto: __( 'Retirar a solicitude de matrícula? Non se garda ningunha praza.', 'anpa-socios' ), aceptar: __( 'Retirar solicitude', 'anpa-socios' ), perigo: true }))) { return; }
						const done = await tokenRequest('POST', base + '/baixa', areaToken, {}, root);
						if (done) { showMessage(root, __( 'Solicitude retirada.', 'anpa-socios' ), 'success'); await loadExtraescolares(); }
					});
					acts.appendChild(retirar);
				}
				if (m.estado === 'baixa_solicitada') {
					const cancel = document.createElement('button');
					cancel.type = 'button';
					cancel.className = 'anpa-area-secondary';
					cancel.textContent = __( 'Anular baixa', 'anpa-socios' );
					cancel.addEventListener('click', async () => {
						const done = await tokenRequest('POST', base + '/baixa/cancel', areaToken, {}, root);
						if (done) { showMessage(root, __( 'Baixa anulada.', 'anpa-socios' ), 'success'); await loadExtraescolares(); }
					});
					acts.appendChild(cancel);
				}

				if (!acts.childNodes.length) { li.removeChild(acts); }
				porFillo[fid].appendChild(li);
			});
			host.appendChild(wrap);
		}

		function renderEnrolForm(host, oferta, fillos) {
			if (!fillos.length) {
				const p = document.createElement('p');
				p.className = 'anpa-area-muted';
				p.textContent = 'Engade primeiro un fillo/a na sección «Xestionar fillos/as».';
				host.appendChild(p);
				return;
			}
			if (!oferta.length) {
				const p = document.createElement('p');
				p.className = 'anpa-area-muted';
				p.textContent = __( 'Non hai actividades dispoñibles neste momento.', 'anpa-socios' );
				host.appendChild(p);
				return;
			}

			if (ofertaPechada) {
				const aviso = document.createElement('p');
				aviso.className = 'anpa-area-muted anpa-area-warning';
				aviso.textContent = __( 'As inscricións quedan pendentes de aprobación pola directiva. Cando se aprobe recibirás un correo de confirmación: praza se hai sitio no grupo ou, se está completo, lista de espera.', 'anpa-socios' );
				host.appendChild(aviso);
			}

			const form = document.createElement('div');
			form.className = 'anpa-socio-edit';

			function addLabel(t) { const l = document.createElement('label'); l.textContent = t; form.appendChild(l); }

			// 1.54.0: children without classroom letter cannot enrol (backend enforces it too).
			const senAula = fillos.filter((f) => !f.aula);
			if (senAula.length) {
				const warn = document.createElement('p');
				warn.className = 'anpa-area-required-warning';
				warn.textContent = __( 'Antes de matricular hai que indicar a aula (letra da clase) de:', 'anpa-socios' ) + ' ' + senAula.map((f) => ((f.nome || '') + ' ' + (f.apelidos || '')).trim()).join(', ') + '. ' + __( 'Vai a «Fillos/as», pulsa «Editar», escolle o curso e a aula e garda.', 'anpa-socios' );
				host.appendChild(warn);
				const goFillos = document.createElement('button');
				goFillos.type = 'button';
				goFillos.textContent = __( 'Ir a Fillos/as', 'anpa-socios' );
				goFillos.addEventListener('click', function () { irAPestana('fillos'); });
				host.appendChild(goFillos);
				if (senAula.length === fillos.length) { return; }
			}

			addLabel('Alumno/a');
			const filloSel = document.createElement('select');
			fillos.forEach((f) => {
				const o = document.createElement('option');
				o.value = String(f.id);
				o.textContent = ((f.nome || '') + ' ' + (f.apelidos || '')).trim() + ' (curso ' + (f.curso || '?') + (f.aula ? ' ' + f.aula : ' — ' + __( 'falta a aula', 'anpa-socios' )) + ')';
				o.dataset.curso = String(f.curso || '');
				if (!f.aula) { o.disabled = true; }
				filloSel.appendChild(o);
			});
			if (filloSel.options.length && filloSel.options[filloSel.selectedIndex] && filloSel.options[filloSel.selectedIndex].disabled) {
				for (let i = 0; i < filloSel.options.length; i++) { if (!filloSel.options[i].disabled) { filloSel.selectedIndex = i; break; } }
			}
			form.appendChild(filloSel);

			addLabel('Actividade');
			const actSel = document.createElement('select');
			function populateActivities() {
				actSel.textContent = '';
				if (!oferta.length) {
					const o = document.createElement('option');
					o.value = '';
					o.textContent = 'Non hai actividades dispoñibles para este alumno/a';
					actSel.appendChild(o);
					return;
				}
				oferta.forEach((a) => {
					const o = document.createElement('option');
					o.value = String(a.id);
					o.textContent = a.nome;
					actSel.appendChild(o);
				});
			}
			populateActivities();
			form.appendChild(actSel);

			addLabel('Grupo');
			const grupoSel = document.createElement('select');
			form.appendChild(grupoSel);

			function selectedCurso() {
				const opt = filloSel.options[filloSel.selectedIndex];
				return opt ? String(opt.dataset.curso || '') : '';
			}
			function refreshGrupos() {
				grupoSel.textContent = '';
				const act = oferta.find((a) => String(a.id) === actSel.value);
				if (!act) { refreshAutorizacions(); return; }
				(act.grupos || []).forEach((g) => {
					const o = document.createElement('option');
					o.value = String(g.id);
					o.dataset.franxa = String(g.franxa || '');
					let label = (g.nome || 'Grupo') + ' · ' + (g.horario_label || '') + ' · ' + (g.franxa || '') + ' · ' + extraDiasText(g.dias);
					// 1.87.0: max 0 = no limit.
					label += g.cheo ? ' (completo — lista de espera)' : (parseInt(g.max_pupilos, 10) > 0 ? ' (' + (g.max_pupilos - g.activos) + ' prazas)' : ' (prazas sen límite)');
					o.textContent = label;
					grupoSel.appendChild(o);
				});
				if (!grupoSel.options.length) {
					const o = document.createElement('option');
					o.value = '';
					o.textContent = 'Non hai grupos compatibles co curso do alumno/a';
					grupoSel.appendChild(o);
				}
				refreshAutorizacions();
			}

			function selectedGroup() {
				const act = oferta.find((a) => String(a.id) === actSel.value);
				return act ? (act.grupos || []).find((g) => String(g.id) === grupoSel.value) : null;
			}
			function selectedGroupFranja() {
				const grupo = selectedGroup();
				return grupo ? String(grupo.franxa || '') : '';
			}
			function selectedGroupHorario() {
				const grupo = selectedGroup();
				return grupo ? String(grupo.horario || '') : '';
			}
			function selectedGroupRequiresComedorAuth() {
				const horario = selectedGroupHorario();
				if ('manha' === horario) { return true; }
				if ('maña' === horario || 'tarde' === horario) { return false; }
				return isComedorFranja(selectedGroupFranja());
			}
			function isComedorFranja(franxa) {
				const m = String(franxa || '').match(/^(\d{2}):(\d{2})-/);
				if (!m) { return false; }
				return (parseInt(m[1], 10) * 60 + parseInt(m[2], 10)) < (16 * 60 + 10);
			}
			const authHost = document.createElement('div');
			authHost.className = 'anpa-extra-autorizacions';
			form.appendChild(authHost);

			function addRadio(name, value, label) {
				const l = document.createElement('label');
				const input = document.createElement('input');
				input.type = 'radio';
				input.name = name;
				input.value = value;
				l.appendChild(input);
				l.appendChild(document.createTextNode(' ' + label));
				authHost.appendChild(l);
			}
			function addCheckbox(name, label, checked) {
				const l = document.createElement('label');
				const input = document.createElement('input');
				input.type = 'checkbox';
				input.name = name;
				input.checked = !!checked;
				l.appendChild(input);
				l.appendChild(document.createTextNode(' ' + label));
				authHost.appendChild(l);
				return input;
			}
			function refreshAutorizacions() {
				authHost.textContent = '';
				if (!grupoSel.value) { authHost.dispatchEvent(new Event('change')); return; }
				const title = document.createElement('h4');
				title.textContent = 'Autorizacións';
				authHost.appendChild(title);
				if (selectedGroupRequiresComedorAuth()) {
					const p = document.createElement('p');
					p.textContent = 'No caso de actividades realizadas durante o período de comedor:';
					authHost.appendChild(p);
					addRadio('autorizacion_comedor', 'si', 'Quero que o persoal de comedor lle facilite a participación na actividade ao meu neno/a.');
					addRadio('autorizacion_comedor', 'non', 'Non autorizo ao persoal de comedor a facilitar a participación na actividade.');
				} else {
					const p = document.createElement('p');
					p.textContent = 'No caso dunha actividade extraescolar realizada pola tarde:';
					authHost.appendChild(p);
					addRadio('tarde_transicion', 'comedor', 'O meu neno/a fai uso do servizo de comedor e quero que tralo comedor pase directamente á actividade.');
					addRadio('tarde_transicion', 'familia', 'O meu neno/a NON fai uso do servizo de comedor, polo que eu mesmo/a levarei ao neno/a á actividade.');
					addCheckbox('tardes_divertidas_continua', 'O meu neno/a fai uso do servizo de tardes divertidas e quero que cando finalice a actividade continúe en tardes divertidas.');
					addCheckbox('recollida_autorizada', 'Cando finalice a actividade eu ou unha persoa autorizada recollerá ao neno/a.');
				}
				// 1.55.0: pre-checked (it is mandatory to enrol); the family can still untick it and will be told why it is needed.
				const cesionInput = addCheckbox('cesion_datos_empresa', 'Autorizo a que se cedan á empresa de actividades os datos necesarios para a correcta xestión da actividade extraescolar.', true);
				// 1.70.0: unticking it shows why it is needed right there and blocks «Matricular».
				const cesionWarn = document.createElement('p');
				cesionWarn.className = 'anpa-area-required-warning';
				cesionWarn.setAttribute('role', 'alert');
				cesionWarn.hidden = true;
				cesionWarn.textContent = __( 'A cesión de datos á empresa é necesaria para matricular: a empresa e o persoal de comedor precisan os datos do alumno/a e o contacto da familia para organizar a actividade, localizar ao neno/a e xestionar o cobro. Marca a autorización para continuar.', 'anpa-socios' );
				authHost.appendChild(cesionWarn);
				cesionInput.dispatchEvent(new Event('change', { bubbles: true }));
			}
			filloSel.addEventListener('change', async () => {
				const sep = String(root.dataset.extraOfertaUrl || '').indexOf('?') === -1 ? '?' : '&';
				const ofertaData = await tokenRequest('GET', root.dataset.extraOfertaUrl + sep + 'fillo_id=' + encodeURIComponent(filloSel.value), areaToken, null, root);
				oferta = Array.isArray(ofertaData) ? ofertaData : (ofertaData && Array.isArray(ofertaData.activities) ? ofertaData.activities : []);
				populateActivities();
				refreshGrupos();
			});
			actSel.addEventListener('change', refreshGrupos);
			grupoSel.addEventListener('change', refreshAutorizacions);
			refreshGrupos();

			const actions = document.createElement('div');
			actions.className = 'anpa-area-actions';
			const enrolBtn = document.createElement('button');
			enrolBtn.type = 'button';
			enrolBtn.textContent = 'Matricular';
			// 1.70.0: the consent is pre-checked; while it is unticked the warning shows and the button stays disabled.
			function syncCesion() {
				const input = authHost.querySelector('input[name="cesion_datos_empresa"]');
				const warn = authHost.querySelector('.anpa-area-required-warning');
				const ok = !input || input.checked;
				if (warn) { warn.hidden = ok; }
				enrolBtn.disabled = !ok;
			}
			authHost.addEventListener('change', syncCesion);
			enrolBtn.addEventListener('click', async () => {
				showMessage(root, '', 'info');
				if (!grupoSel.value) {
					showMessage(root, __( 'Selecciona un grupo compatible.', 'anpa-socios' ), 'error');
					return;
				}
				const cesion = authHost.querySelector('input[name="cesion_datos_empresa"]');
				if (!cesion || !cesion.checked) {
					showMessage(root, __( 'É obrigatorio autorizar a cesión dos datos necesarios á empresa da actividade.', 'anpa-socios' ), 'error');
					return;
				}
				const payload = {
					actividad_id: parseInt(actSel.value, 10) || 0,
					grupo_id: parseInt(grupoSel.value, 10) || 0,
					cesion_datos_empresa: true,
				};
				if (selectedGroupRequiresComedorAuth()) {
					const autComedor = authHost.querySelector('input[name="autorizacion_comedor"]:checked');
					if (!autComedor) {
						showMessage(root, __( 'Indica se autorizas ao persoal de comedor a facilitar a participación.', 'anpa-socios' ), 'error');
						return;
					}
					payload.autorizacion_comedor = autComedor.value;
				} else {
					const transicion = authHost.querySelector('input[name="tarde_transicion"]:checked');
					if (!transicion) {
						showMessage(root, __( 'Indica se o neno/a vén do comedor ou se a familia o levará á actividade.', 'anpa-socios' ), 'error');
						return;
					}
					payload.tarde_transicion = transicion.value;
					payload.tardes_divertidas_continua = !!(authHost.querySelector('input[name="tardes_divertidas_continua"]') || {}).checked;
					payload.recollida_autorizada = !!(authHost.querySelector('input[name="recollida_autorizada"]') || {}).checked;
				}
				const url = root.dataset.extraFilloBaseUrl + encodeURIComponent(filloSel.value) + '/matricula';
				const result = await tokenRequest('POST', url, areaToken, payload, root);
				if (result) {
					const msg = (result.estado === 'pendente_aprobacion')
						? __( 'Solicitude rexistrada: queda pendente de aprobación. Recibirás un correo coa confirmación.', 'anpa-socios' )
						: (result.estado === 'lista_espera')
							? 'Matrícula en lista de espera (posición ' + (result.posicion || '?') + ').'
							: __( 'Matrícula confirmada.', 'anpa-socios' );
					showMessage(root, msg, 'success');
					await loadExtraescolares();
				}
			});
			actions.appendChild(enrolBtn);
			form.appendChild(actions);

			host.appendChild(form);
		}

		cancelEditBtn.addEventListener('click', () => {
			resetFilloForm();
			showMessage(root, '', 'info');
			scrollToStep(root, 'fillos');
		});

		// ── Proxenitor2 (fase 1.20.0 → inline edit in profile, fase 20) ───
		bind('[data-action="toggle-proxenitor2"]', 'click', () => {
			showMessage(root, '', 'info');
			var p2Section = root.querySelector('[data-p2-inline]');
			if (p2Section) {
				p2Section.hidden = !p2Section.hidden;
			}
		});

		// 1.129.0: resend the confirmation email of the other parent (the server limits it per hour).
		bind('[data-action="proxenitor2-reenviar"]', 'click', async () => {
			showMessage(root, '', 'info');
			if (!areaToken || !root.dataset.p2ReenviarUrl) { return; }
			const r = await tokenRequest('POST', root.dataset.p2ReenviarUrl, areaToken, {}, root);
			if (r && r.enviado) {
				showMessage(root, __( 'Confirmación reenviada ao outro proxenitor/titor.', 'anpa-socios' ), 'success');
			}
		});

		// Dedicated save button for the 2nd parent section (convenience;
		// also triggers the main save-profile which includes p2 data).
		bind('[data-action="proxenitor2-save"]', 'click', () => {
			var saveBtn = root.querySelector('[data-action="save-profile"]');
			if (saveBtn) { saveBtn.click(); }
		});

		// ── Banking / Modificación IBAN (fase 1.20.0) ──────────────────
		// Provincia/Poboación are free-text inputs (generic: no municipality
		// dataset, no server round-trip). No-op kept so callers don't change.
		async function loadBankingReferencias() {}

		bind('[data-action="toggle-banking"]', 'click', async () => {
			showMessage(root, '', 'info');
			if (!areaToken) {
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}
			showStep(root, 'banking');
			scrollToStep(root, 'banking');

			// Load provincia/poboacion dropdowns
			await loadBankingReferencias();

			var setVal = function(id, val) {
				var el = root.querySelector('#' + id);
				if (el) { el.value = val || ''; }
			};

			// The socio's own known, non-encrypted data (loaded with the profile
			// at login). Used as sensible defaults for the account holder so the
			// form is never blank for a socio who has not set up a domiciliación
			// yet. A saved banking record overrides these.
			// The socio's own known, non-encrypted identity (nome, apelidos, NIF)
			// loaded with the profile at login. Used as sensible defaults for the
			// account holder. The address (enderezo/poboación/CP) is NOT stored on
			// the socio: it only lives in the domiciliación, so it can only be
			// prefilled from a saved banking record.
			var prof = root._anpaProfile || {};
			var pNome = prof.nome || (root.querySelector('#anpa-area-nome') || {}).value || '';
			var pApelidos = prof.apelidos || (root.querySelector('#anpa-area-apelidos') || {}).value || '';
			var pNif = prof.nif || (root.querySelector('#anpa-area-nif') || {}).value || '';

			// Load existing banking data
			var banking = await tokenRequest('GET', root.dataset.profileUrl + '/banking', areaToken, null, root);
			var hasBanking = !!(banking && banking.has_banking);
			var bankingComplete = !!(banking && banking.banking_complete);

			// Red mandatory-data warning when the SEPA details are missing or
			// incomplete (e.g. migrated rows with no address). Enrolment in
			// activities is blocked until these are filled and saved.
			var missingEl = root.querySelector('[data-banking-missing]');
			if (missingEl) {
				if (!bankingComplete) {
					missingEl.textContent = __( 'Faltan datos bancarios obrigatorios. Debes cubrir o IBAN, o NIF do titular, o enderezo e o código postal e gardar. Mentres non o fagas, non poderás matricular fillos/as en actividades.', 'anpa-socios' );
					missingEl.hidden = false;
				} else {
					missingEl.hidden = true;
				}
			}

			// Prefill the non-encrypted holder fields. Account holder defaults to
			// the socio; a saved record's values win when present.
			setVal('anpa-bank-titular-nome', (hasBanking && banking.titular_nome) ? banking.titular_nome : pNome);
			setVal('anpa-bank-titular-apelidos', (hasBanking && banking.titular_apelidos) ? banking.titular_apelidos : pApelidos);
			setVal('anpa-bank-entidade', hasBanking ? banking.entidade_bancaria : '');
			// Address only exists in the domiciliación record.
			setVal('anpa-bank-enderezo', hasBanking ? banking.enderezo : '');
			if (hasBanking && banking.poboacion) { setVal('anpa-bank-poboacion', banking.poboacion); }
			setVal('anpa-bank-cp', hasBanking ? banking.codigo_postal : '');

			// Re-affirm the previously granted authorization by default.
			var autEl = root.querySelector('#anpa-bank-autorizacion');
			if (autEl) { autEl.checked = hasBanking ? !!banking.autorizacion : false; }

			// IBAN is encrypted: never prefill it (a mask can't be saved). The
			// holder NIF defaults to the socio's own (non-encrypted) NIF so the
			// field is not blank; the saved NIF is encrypted, so the mask is shown
			// only as a reference when the socio has no NIF on file.
			setVal('anpa-bank-iban', '');
			setVal('anpa-bank-titular-nif', pNif);
			var nifMaskEl = root.querySelector('[data-nif-mask]');
			if (nifMaskEl) {
				if (!pNif && hasBanking && banking.titular_nif_mask) {
					nifMaskEl.textContent = 'NIF actual: ' + banking.titular_nif_mask + ' — reintroduce o NIF completo para gardar.';
					nifMaskEl.hidden = false;
				} else {
					nifMaskEl.hidden = true;
				}
			}
			var maskEl = root.querySelector('[data-iban-mask]');
			if (maskEl) {
				if (hasBanking && banking.iban_mascara) {
					maskEl.textContent = 'IBAN actual: ' + banking.iban_mascara + ' — introduce o novo IBAN para cambialo.';
					maskEl.hidden = false;
				} else {
					maskEl.hidden = true;
				}
			}
		});

		bind('[data-action="save-banking"]', 'click', async () => {
			showMessage(root, '', 'info');
			if (!areaToken) {
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}

			var q = function(id) { return (root.querySelector('#' + id) || {}).value || ''; };

			var payload = {
				titular_nome: q('anpa-bank-titular-nome'),
				titular_apelidos: q('anpa-bank-titular-apelidos'),
				titular_nif: q('anpa-bank-titular-nif'),
				iban: q('anpa-bank-iban'),
				entidade_bancaria: q('anpa-bank-entidade'),
				enderezo: q('anpa-bank-enderezo'),
				poboacion: q('anpa-bank-poboacion'),
				codigo_postal: q('anpa-bank-cp'),
				autorizacion: !!(root.querySelector('#anpa-bank-autorizacion') || {}).checked,
			};

			if (!payload.iban && !payload.titular_nome && !payload.titular_nif) {
				showMessage(root, __( 'Para modificar os datos bancarios debes cubrir IBAN, titular e autorización.', 'anpa-socios' ), 'error');
				return;
			}
			if (!payload.autorizacion) {
				showMessage(root, __( 'Debes autorizar a domiciliación dos recibos.', 'anpa-socios' ), 'error');
				return;
			}

			var result = await tokenRequest('PUT', root.dataset.profileUrl + '/banking', areaToken, payload, root);
			if (result) {
				showMessage(root, result.message || __( 'Datos bancarios actualizados correctamente.', 'anpa-socios' ), 'success');
				// Reload banking to show updated mask/fields
				var banking = await tokenRequest('GET', root.dataset.profileUrl + '/banking', areaToken, null, root);
				if (banking && banking.has_banking) {
					var maskEl = root.querySelector('[data-iban-mask]');
					if (maskEl && banking.iban_mascara) {
						maskEl.textContent = 'IBAN actual: ' + banking.iban_mascara;
						maskEl.hidden = false;
					}
					// Clear the IBAN input for security (mask is shown instead)
					var ibanInput = root.querySelector('#anpa-bank-iban');
					if (ibanInput) { ibanInput.value = ''; }
				}
			}
		});

		bind('[data-action="save-fillo"]', 'click', async () => {
			showMessage(root, '', 'info');
			if (!areaToken) {
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}

			const data = readFilloForm();
			if (!data.nome || !data.apelidos || !data.data_nacemento || !data.curso || !data.aula) {
				var faltan = {};
				var etiquetas = { nome: __( 'Escribe o nome.', 'anpa-socios' ), apelidos: __( 'Escribe os apelidos.', 'anpa-socios' ), data_nacemento: __( 'Indica a data de nacemento.', 'anpa-socios' ), curso: __( 'Escolle o curso.', 'anpa-socios' ), aula: __( 'Escolle a aula.', 'anpa-socios' ) };
				Object.keys(etiquetas).forEach(function (k) { if (!data[k]) { faltan[k] = etiquetas[k]; } });
				applyFieldErrors(root, faltan);
				showMessage(root, __( 'Completa todos os campos do fillo/a:', 'anpa-socios' ) + ' ' + Object.keys(faltan).map(function (k) { return etiquetas[k]; }).join(' '), 'error');
				return;
			}

			const editId = (filloEditIdEl.value || '').trim();
			let result;
			if (filloRecuperarId) {
				result = await tokenRequest('POST', root.dataset.filloUrl + encodeURIComponent(filloRecuperarId) + '/recuperar', areaToken, data, root);
			} else if (editId) {
				result = await tokenRequest('PATCH', root.dataset.filloUrl + encodeURIComponent(editId), areaToken, data, root);
			} else {
				result = await tokenRequest('POST', root.dataset.fillosUrl, areaToken, data, root);
			}

			if (result) {
				resetFilloForm();
				showMessage(root, result.recuperado ? __( 'Fillo/a recuperado cos datos que xa tiñamos. Xa o podes matricular nas extraescolares.', 'anpa-socios' ) : 'Datos do fillo/a gardados.', 'success');
				await loadFillos();
				scrollToStep(root, 'fillos');
			}
		});

		if (recuperablesEl) {
			recuperablesEl.addEventListener('click', async (event) => {
				const target = event.target;
				if (!(target instanceof HTMLElement) || !target.dataset.filloRecuperar) { return; }
				const list = await loadRecuperables();
				const fillo = list.find((f) => String(f.id) === target.dataset.filloRecuperar);
				if (!fillo) { return; }
				fillRecuperarForm(fillo);
				showMessage(root, __( 'Comproba o curso, escolle a aula e pulsa Gardar.', 'anpa-socios' ), 'info');
				scrollToEl(filloFormTitleEl);
				try { root.querySelector('#anpa-fillo-aula').focus({ preventScroll: true }); } catch (_) {}
			});
		}

		fillosListEl.addEventListener('click', async (event) => {
			const target = event.target;
			if (!(target instanceof HTMLElement)) {
				return;
			}

			const editId = target.dataset.filloEdit;
			if (editId) {
				const list = await tokenRequest('GET', root.dataset.fillosUrl, areaToken, null, root);
				if (Array.isArray(list)) {
					const fillo = list.find((f) => String(f.id) === editId);
					if (fillo) {
						fillFilloForm(fillo);
						showMessage(root, '', 'info');
						// 1.55.0: take the user to the edit form, not the list.
						scrollToEl(root.querySelector('[data-fillos-form-title]'));
						try { root.querySelector('#anpa-fillo-nome').focus({ preventScroll: true }); } catch (_) {}
					}
				}
				return;
			}

			const deleteId = target.dataset.filloDelete;
			if (deleteId) {
				if (!(await window.AnpaConfirmar.abrir({ titulo: __( 'Dar de baixa o fillo/a?', 'anpa-socios' ), texto: 'Seguro que queres dar de baixa este fillo/a?', aceptar: __( 'Dar de baixa', 'anpa-socios' ), perigo: true }))) {
					return;
				}
				const done = await tokenRequest('DELETE', root.dataset.filloUrl + encodeURIComponent(deleteId), areaToken, null, root);
				if (done) {
					showMessage(root, 'Fillo/a dado de baixa.', 'success');
					resetFilloForm();
					await loadFillos();
				}
			}
		});

		// ── Empresa panel ───────────────────────────────────────────────

		async function empresaCallChecked(method, url, body) {
			let response;
			try {
				response = await fetch(url, {
					method,
					headers: {
						'Content-Type': 'application/json',
						'X-Anpa-Empresa-Token': empresaToken,
					},
					body: body ? JSON.stringify(body) : undefined,
				});
			} catch (_) {
				showMessage(root, __( 'Erro de rede. Téntao de novo.', 'anpa-socios' ), 'error');
				return null;
			}

			if (response.status === 204) {
				return {};
			}

			if (response.status === 401) {
				empresaToken = '';
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return null;
			}

			if (response.status === 429) {
				showMessage(root, __( 'Demasiadas solicitudes. Agarda uns minutos.', 'anpa-socios' ), 'error');
				return null;
			}

			let data = {};
			try {
				data = await response.json();
			} catch (_) {
				data = {};
			}

			if (!response.ok) {
				showMessage(root, data.message || __( 'Non foi posible completar a operación.', 'anpa-socios' ), 'error');
				return null;
			}

			return data;
		}

		const EMPRESA_ESTADO_LABELS = { activo: 'Activa', lista_espera: 'Lista de espera', oferta: 'Oferta de praza', baixa_solicitada: 'Baixa solicitada', pendente_aprobacion: 'Pendente de aprobación', baixa: 'Baixa' };

		/** Human summary of the options and authorisations chosen by the family (1.56.0). */
		function opcionsLabel(r) {
			const parts = [];
			if (r.autorizacion_comedor === 'si') { parts.push(__( 'Comedor: autoriza ao persoal', 'anpa-socios' )); }
			else if (r.autorizacion_comedor === 'non') { parts.push(__( 'Comedor: NON autoriza ao persoal', 'anpa-socios' )); }
			if (r.tarde_transicion === 'comedor') { parts.push(__( 'Tras o comedor pasa á actividade', 'anpa-socios' )); }
			else if (r.tarde_transicion === 'familia') { parts.push(__( 'A familia lévao á actividade', 'anpa-socios' )); }
			if (Number(r.tardes_divertidas_continua)) { parts.push(__( 'Continúa en Tardes divertidas', 'anpa-socios' )); }
			if (Number(r.recollida_autorizada)) { parts.push(__( 'Recollida por persoa autorizada', 'anpa-socios' )); }
			// 1.70.0: the data-sharing consent is always given (mandatory), so it is no longer listed.
			return parts.join(' · ');
		}

		// 1.60.0: trimester + enrolment window of the active course, as served by
		// /empresa/me (matriculas: {estado, trimestre, titulo, texto}). Kept for
		// the download notice: while enrolments are open the CSV may go stale.
		let empresaAvisoMatriculas = null;

		function renderEmpresaAviso(aviso) {
			const box = root.querySelector('[data-empresa-aviso-matriculas]');
			if (!box) { return; }
			empresaAvisoMatriculas = aviso && typeof aviso === 'object' ? aviso : null;
			box.classList.remove('anpa-empresa-aviso--abertas', 'anpa-empresa-aviso--pechadas');
			if (!empresaAvisoMatriculas || !empresaAvisoMatriculas.titulo) { box.hidden = true; return; }
			box.classList.add(empresaAvisoMatriculas.estado === 'abertas' ? 'anpa-empresa-aviso--abertas' : 'anpa-empresa-aviso--pechadas');
			const t = box.querySelector('[data-empresa-aviso-titulo]');
			if (t) { t.textContent = empresaAvisoMatriculas.titulo; }
			const x = box.querySelector('[data-empresa-aviso-texto]');
			if (x) { x.textContent = empresaAvisoMatriculas.texto || ''; }
			box.hidden = false;
		}

		function renderEmpresaProfile(profile) {
			const set = function (sel, val) { const el = root.querySelector(sel); if (el) { el.textContent = val || '—'; } };
			renderEmpresaAviso(profile.matriculas);
			// 1.56.0: the canteen account shares this panel; it sees every company and only active enrolments.
			const comedor = profile.tipo === 'comedor';
			const titulo = root.querySelector('[data-empresa-titulo]');
			if (titulo) { titulo.textContent = comedor ? __( 'Panel do comedor', 'anpa-socios' ) : __( 'Panel da empresa', 'anpa-socios' ); }
			const descricion = root.querySelector('[data-empresa-descricion]');
			if (descricion) {
				descricion.textContent = comedor
					? __( 'Alumnado matriculado nas actividades extraescolares do curso actual, clasificado por actividade, coas opcións e autorizacións indicadas polas familias. Só se amosan as matrículas activas (sen baixas).', 'anpa-socios' )
					: __( 'Datos da empresa, actividades ofertadas e alumnado matriculado no curso actual. Para cambiar os datos da empresa, escribe á directiva da ANPA.', 'anpa-socios' );
			}
			root.querySelectorAll('[data-empresa-so-empresa]').forEach(function (el) { el.hidden = comedor; });
			const btnTodos = root.querySelector('[data-action="empresa-export"][data-ambito="todos"]');
			if (btnTodos) { btnTodos.hidden = comedor; }
			const btnActivos = root.querySelector('[data-action="empresa-export"][data-ambito="activos"]');
			if (btnActivos) { btnActivos.textContent = comedor ? __( 'CSV: listado completo sen baixas', 'anpa-socios' ) : __( 'CSV: só activos', 'anpa-socios' ); }
			// 1.74.0: the canteen downloads the complete list as a spreadsheet; companies get one per activity below.
			const btnOdsComedor = root.querySelector('[data-action="empresa-export-ods-comedor"]');
			if (btnOdsComedor) { btnOdsComedor.hidden = !comedor; }
			const odsAxuda = root.querySelector('[data-empresa-ods-axuda]');
			if (odsAxuda) { odsAxuda.hidden = comedor; }
			empresaPerfil = profile;
			set('[data-empresa-nome]', profile.nome);
			set('[data-empresa-email]', profile.email);
			set('[data-empresa-responsable]', profile.responsable);
			set('[data-empresa-telefono]', profile.telefono);
			set('[data-empresa-curso]', profile.curso_escolar);
			const web = root.querySelector('[data-empresa-web]');
			if (web) {
				web.textContent = '';
				if (profile.url_web && /^https?:\/\//i.test(profile.url_web)) {
					// 1.103.0: only http(s) values become a link.
					const a = document.createElement('a'); a.href = profile.url_web; a.target = '_blank'; a.rel = 'noopener'; a.textContent = profile.url_web; web.appendChild(a);
				} else { web.textContent = '—'; }
			}

			// Activities and groups offered this course, with seat counts.
			const actHost = root.querySelector('[data-empresa-actividades]');
			if (actHost) {
				actHost.textContent = '';
				const acts = Array.isArray(profile.actividades) ? profile.actividades : [];
				if (!acts.length) {
					const p = document.createElement('p'); p.className = 'anpa-area-muted'; p.textContent = __( 'Non hai actividades da empresa con grupos neste curso.', 'anpa-socios' ); actHost.appendChild(p);
				}
				acts.forEach(function (a) {
					const h4 = document.createElement('h4'); h4.textContent = a.nome + (comedor && a.empresa ? ' — ' + a.empresa : '') + (a.estado === 'inactivo' ? ' (' + __( 'inactiva', 'anpa-socios' ) + ')' : ''); actHost.appendChild(h4);
					// 1.74.0: one spreadsheet per activity for the company: «Empresa - Actividade - data.ods».
					if (!comedor) {
						const odsBtn = document.createElement('button');
						odsBtn.type = 'button';
						odsBtn.className = 'anpa-empresa-ods';
						odsBtn.textContent = __( 'Descargar folla de cálculo (.ods)', 'anpa-socios' );
						odsBtn.addEventListener('click', function () {
							descargarEmpresa('formato=ods&actividad_id=' + encodeURIComponent(String(a.id)), nomeFicheiro([profile.nome, a.nome], 'ods'));
						});
						actHost.appendChild(odsBtn);
					}
					const ul = document.createElement('ul'); ul.className = 'anpa-extra-mine';
					(a.grupos || []).forEach(function (g) {
						const li = document.createElement('li');
						li.textContent = (g.nome || 'Grupo') + ' · ' + (g.horario_label || '') + ' ' + (g.franxa || '') + ' · ' + (g.dias || '') + ' · ' + (g.estado_label || g.estado) + ' · ' + __( 'activos', 'anpa-socios' ) + ' ' + g.activos + (parseInt(g.max_pupilos, 10) > 0 ? '/' + g.max_pupilos : ' (' + __( 'sen límite', 'anpa-socios' ) + ')') + (g.lista_espera ? ' · ' + __( 'en espera', 'anpa-socios' ) + ' ' + g.lista_espera : '') + (g.baixas ? ' · ' + __( 'baixas', 'anpa-socios' ) + ' ' + g.baixas : '');
						ul.appendChild(li);
					});
					actHost.appendChild(ul);
				});
			}

			// Pupils table (all states) + totals.
			const totais = profile.totais || {};
			const totEl = root.querySelector('[data-empresa-totais]');
			if (totEl) {
				totEl.textContent = __( 'Activos', 'anpa-socios' ) + ': ' + (totais.activo || 0) + ' · ' + __( 'Lista de espera', 'anpa-socios' ) + ': ' + (totais.lista_espera || 0) + ' · ' + __( 'Ofertas pendentes', 'anpa-socios' ) + ': ' + (totais.oferta || 0) + ' · ' + __( 'Baixas solicitadas', 'anpa-socios' ) + ': ' + (totais.baixa_solicitada || 0) + ' · ' + __( 'Baixas', 'anpa-socios' ) + ': ' + (totais.baixa || 0);
			}
			const alHost = root.querySelector('[data-empresa-alumnos]');
			if (alHost) {
				renderEmpresaAlumnos(alHost, Array.isArray(profile.alumnos) ? profile.alumnos : [], comedor);
			}
		}

		// ── Pupils list: search box + sortable columns ──────────────────
		// Same building blocks as the Xestión listings: admin-table.js
		// (window.AnpaAdminTable) sorts locale-aware and numeric, anpa-utils.js
		// (window.AnpaUtils) runs the case-insensitive "contains" search over
		// the visible columns. Both are pure and enqueued as dependencies of
		// area.js (ANPA_Socios_Area_Page::area_script_deps()); the fallbacks
		// only keep the table rendering if a theme drops a dependency.
		// 1.130.0: only a company login needs them, so they are not enqueued with area.js:
		// loadEmpresaPanel loads them (data-lazy-empresa-*) together with the panel data.
		let listTbl = window.AnpaAdminTable || { sortRows: function (r) { return Array.isArray(r) ? r.slice() : []; } };
		let listUtils = window.AnpaUtils || { filterRows: function (r) { return r; } };
		async function cargarAxudasListaxe() {
			await Promise.all([
				loadAsset(root.dataset.lazyEmpresaTableJs, 'js'),
				loadAsset(root.dataset.lazyEmpresaUtilsJs, 'js'),
			]);
			if (window.AnpaAdminTable) { listTbl = window.AnpaAdminTable; }
			if (window.AnpaUtils) { listUtils = window.AnpaUtils; }
		}
		// Sort/search state survives a panel reload; an empty key keeps the
		// server order (activity, company, group, state, surname).
		const empresaListSt = { sort: { key: '', dir: 'asc' }, searchQuery: '' };

		/** Flattens a REST row into the display columns; the keys double as sort keys and search fields. */
		function empresaAlumnoRow(r) {
			return {
				actividade: r.actividade || '',
				empresa: r.empresa || '',
				grupo: (r.grupo || '') + (r.horario ? ' · ' + r.horario + ' ' + (r.franxa || '') : ''),
				alumno: ((r.nome || '') + ' ' + (r.apelidos || '')).trim(),
				curso: (r.curso || '') + (r.aula ? ' ' + r.aula : ''),
				// 1.93.0: a baixa says when it took (or takes) effect.
				estado: (r.estado_label || EMPRESA_ESTADO_LABELS[r.estado] || r.estado || '') + (r.baixa_efectiva && r.estado === 'baixa' && (r.estado_label || '').indexOf(r.baixa_efectiva) === -1 ? ' (' + __( 'efectiva o', 'anpa-socios' ) + ' ' + r.baixa_efectiva + ')' : ''),
				opcions: opcionsLabel(r),
				// 1.70.0: both parents; flat text for search/sort, raw parts for the links.
				proxenitor1: [nomeCompleto(r.proxenitor1_nome, r.proxenitor1_apelidos), r.proxenitor1_telefono, r.proxenitor1_email].filter(Boolean).join(' · '),
				proxenitor2: [nomeCompleto(r.proxenitor2_nome, r.proxenitor2_apelidos), r.proxenitor2_telefono, r.proxenitor2_email].filter(Boolean).join(' · '),
				// Raw state for the row colour; leading underscore = not a column.
				_estado: r.estado || '',
				_proxenitor1: { nome: nomeCompleto(r.proxenitor1_nome, r.proxenitor1_apelidos), telefono: r.proxenitor1_telefono || '', email: r.proxenitor1_email || '' },
				_proxenitor2: { nome: nomeCompleto(r.proxenitor2_nome, r.proxenitor2_apelidos), telefono: r.proxenitor2_telefono || '', email: r.proxenitor2_email || '' },
			};
		}

		/** «Nome Apelidos» (1.88.0: the API sends name and surnames apart). */
		function nomeCompleto(nome, apelidos) { return ((nome || '') + ' ' + (apelidos || '')).trim(); }

		/** Contact cell: name, then the phone as a tel: link and the email as a mailto: link, one per line. */
		function fillContactoCell(td, p) {
			if (!p || (!p.nome && !p.telefono && !p.email)) { td.textContent = '—'; return; }
			if (p.nome) { const b = document.createElement('strong'); b.textContent = p.nome; td.appendChild(b); }
			[['tel:', p.telefono], ['mailto:', p.email]].forEach(function (pair) {
				if (!pair[1]) { return; }
				if (td.childNodes.length) { td.appendChild(document.createElement('br')); }
				const a = document.createElement('a');
				a.href = pair[0] + (pair[0] === 'tel:' ? pair[1].replace(/[^0-9+]/g, '') : pair[1]);
				a.textContent = pair[1];
				td.appendChild(a);
			});
		}

		function renderEmpresaAlumnos(alHost, rawRows, comedor) {
			alHost.textContent = '';
			if (!rawRows.length) {
				const p = document.createElement('p'); p.className = 'anpa-area-muted'; p.textContent = __( 'Aínda non hai alumnado matriculado nas vosas actividades.', 'anpa-socios' ); alHost.appendChild(p);
				return;
			}
			const cols = [{ key: 'actividade', label: __( 'Actividade', 'anpa-socios' ) }];
			if (comedor) { cols.push({ key: 'empresa', label: __( 'Empresa', 'anpa-socios' ) }); }
			cols.push(
				{ key: 'grupo', label: __( 'Grupo', 'anpa-socios' ) },
				{ key: 'alumno', label: __( 'Alumno/a', 'anpa-socios' ) },
				{ key: 'curso', label: __( 'Curso', 'anpa-socios' ) },
				{ key: 'estado', label: __( 'Estado', 'anpa-socios' ) },
				{ key: 'opcions', label: __( 'Opcións e autorizacións', 'anpa-socios' ) },
				{ key: 'proxenitor1', label: __( '1º proxenitor', 'anpa-socios' ) },
				{ key: 'proxenitor2', label: __( '2º proxenitor', 'anpa-socios' ) }
			);
			const keys = cols.map(function (c) { return c.key; });
			const rows = rawRows.map(empresaAlumnoRow);
			const st = empresaListSt;

			// Filter bar (count + search). The bar is built once and the table
			// re-renders underneath it, so typing never loses the focus.
			const bar = document.createElement('div'); bar.className = 'anpa-empresa-filter-bar';
			const count = document.createElement('span'); count.className = 'anpa-area-muted anpa-empresa-count';
			const search = document.createElement('input');
			search.type = 'search';
			search.placeholder = __( 'Buscar…', 'anpa-socios' );
			search.setAttribute('aria-label', __( 'Buscar na listaxe', 'anpa-socios' ));
			search.value = st.searchQuery || '';
			bar.appendChild(count); bar.appendChild(search);
			alHost.appendChild(bar);
			const listHost = document.createElement('div');
			alHost.appendChild(listHost);

			function renderList() {
				listHost.textContent = '';
				const filtered = listUtils.filterRows(rows, st.searchQuery || '', keys);
				const sorted = listTbl.sortRows(filtered, st.sort.key, st.sort.dir);
				count.textContent = sprintf( __( '%1$s de %2$s', 'anpa-socios' ), sorted.length, rows.length );
				if (!sorted.length) {
					const p = document.createElement('p'); p.className = 'anpa-area-muted'; p.textContent = __( 'Sen resultados.', 'anpa-socios' ); listHost.appendChild(p);
					return;
				}
				const wrap = document.createElement('div'); wrap.className = 'anpa-empresa-table-wrap';
				const table = document.createElement('table'); table.className = 'anpa-empresa-alumnos';
				const thead = document.createElement('thead'); const trh = document.createElement('tr');
				cols.forEach(function (c) {
					const th = document.createElement('th');
					th.className = 'anpa-sortable';
					th.scope = 'col';
					let label = c.label;
					if (st.sort.key === c.key) {
						label += st.sort.dir === 'asc' ? ' ▲' : ' ▼';
						th.setAttribute('aria-sort', st.sort.dir === 'asc' ? 'ascending' : 'descending');
					}
					th.textContent = label;
					th.addEventListener('click', function () {
						if (st.sort.key === c.key) {
							st.sort.dir = st.sort.dir === 'asc' ? 'desc' : 'asc';
						} else {
							st.sort.key = c.key;
							st.sort.dir = 'asc';
						}
						renderList();
					});
					trh.appendChild(th);
				});
				thead.appendChild(trh); table.appendChild(thead);
				const tbody = document.createElement('tbody');
				sorted.forEach(function (row) {
					const tr = document.createElement('tr'); tr.className = 'anpa-empresa-estado-' + row._estado;
					keys.forEach(function (k) {
						const td = document.createElement('td');
						if (k === 'proxenitor1' || k === 'proxenitor2') { td.className = 'anpa-empresa-contacto'; fillContactoCell(td, row['_' + k]); }
						else { td.textContent = row[k] || ''; }
						tr.appendChild(td);
					});
					tbody.appendChild(tr);
				});
				table.appendChild(tbody); wrap.appendChild(table); listHost.appendChild(wrap);
			}

			let timer = null;
			search.addEventListener('input', function () {
				st.searchQuery = this.value;
				if (timer) { clearTimeout(timer); }
				timer = setTimeout(renderList, 300);
			});
			renderList();
		}

		async function loadEmpresaPanel() {
			showMessage(root, '', 'info');
			const [profile] = await Promise.all([
				empresaCallChecked('GET', root.dataset.empresaMeUrl, null),
				cargarAxudasListaxe(),
			]);
			if (!profile) {
				return;
			}
			renderEmpresaProfile(profile);
			showStep(root, 'empresa');
			scrollToStep(root, 'empresa');
			startIdleTimers();
			showSessionHeader(profile.email || '');
		}

		// 1.74.0: every download of the company / canteen panel goes through here:
		// CSV (activos | todos) and the .ods spreadsheet (one per activity for a
		// company, the complete list for the canteen). The file name comes from the
		// server (Content-Disposition) and falls back to a descriptive one.
		let empresaPerfil = null;
		function hoxeIso() {
			const d = new Date();
			return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
		}
		function nomeFicheiro(partes, ext) {
			const limpas = partes.map(function (p) { return String(p || '').replace(/[\/\\]/g, '-').replace(/[<>:"|?*]/g, '').replace(/\s+/g, ' ').trim(); }).filter(Boolean);
			return (limpas.length ? limpas.join(' - ') : 'Listado') + ' - ' + hoxeIso() + '.' + ext;
		}
		function nomeDaResposta(response, fallback) {
			const cd = response.headers.get('Content-Disposition') || '';
			const m = /filename\*=UTF-8''([^;]+)/i.exec(cd);
			if (m) { try { return decodeURIComponent(m[1]); } catch (_) { /* fall back */ } }
			return fallback;
		}
		async function descargarEmpresa(query, nomeFallback) {
			showMessage(root, '', 'info');
			if (!empresaToken) {
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}

			let response;
			try {
				const sepx = String(root.dataset.empresaExportUrl || '').indexOf('?') === -1 ? '?' : '&';
				response = await fetch(root.dataset.empresaExportUrl + sepx + query, {
					method: 'GET',
					headers: { 'X-Anpa-Empresa-Token': empresaToken },
				});
			} catch (_) {
				showMessage(root, __( 'Erro de rede. Téntao de novo.', 'anpa-socios' ), 'error');
				return;
			}

			if (response.status === 401) {
				empresaToken = '';
				showStep(root, 'email');
				showMessage(root, __( 'A sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');
				return;
			}

			if (!response.ok) {
				let msg = __( 'Non foi posible descargar o ficheiro.', 'anpa-socios' );
				try { const j = await response.json(); if (j && j.message) { msg = j.message; } } catch (_) { /* keep the generic message */ }
				showMessage(root, msg, 'error');
				return;
			}

			const blob = await response.blob();
			const url = URL.createObjectURL(blob);
			const a = document.createElement('a');
			a.href = url;
			a.download = nomeDaResposta(response, nomeFallback);
			a.rel = 'noopener';
			a.style.display = 'none';
			document.body.appendChild(a);
			a.click();
			// 1.65.5: keep the blob URL alive until the browser has started the download
			// (revoking it at once cancelled the download in Firefox and recent Chromium).
			setTimeout(() => {
				document.body.removeChild(a);
				URL.revokeObjectURL(url);
			}, 60000);
			// 1.60.0: only while enrolments are open — the downloaded list may change (altas/baixas).
			if (empresaAvisoMatriculas && empresaAvisoMatriculas.estado === 'abertas') {
				const tri = Number(empresaAvisoMatriculas.trimestre) || 0;
				showMessage(root, __( 'Descargado.', 'anpa-socios' ) + ' ' + (tri
					? __( 'Aviso: as matrículas do %dº trimestre están abertas; este listado pode cambiar por altas e baixas.', 'anpa-socios' ).replace('%d', String(tri))
					: __( 'Aviso: as matrículas están abertas; este listado pode cambiar por altas e baixas.', 'anpa-socios' )), 'warning');
			}
		}

		// CSV (secondary): «Empresa - Activos - data.csv» / «Comedor - Listado completo - data.csv».
		root.querySelectorAll('[data-action="empresa-export"]').forEach(function (exportBtn) { exportBtn.addEventListener('click', function () {
			const ambito = exportBtn.dataset.ambito === 'todos' ? 'todos' : 'activos';
			const comedor = empresaPerfil && empresaPerfil.tipo === 'comedor';
			const partes = comedor
				? [__( 'Comedor', 'anpa-socios' ), __( 'Listado completo', 'anpa-socios' )]
				: [empresaPerfil ? empresaPerfil.nome : '', ambito === 'todos' ? __( 'Listado completo', 'anpa-socios' ) : __( 'Activos', 'anpa-socios' )];
			descargarEmpresa('ambito=' + ambito, nomeFicheiro(partes, 'csv'));
		}); });

		// Spreadsheet for the canteen: the complete list.
		bind('[data-action="empresa-export-ods-comedor"]', 'click', function () {
			descargarEmpresa('formato=ods', nomeFicheiro([__( 'Comedor', 'anpa-socios' ), __( 'Listado completo', 'anpa-socios' )], 'ods'));
		});

		// ── Persistent session recovery on page load ─────────────────────
		// If the browser has a valid stored area token, try to restore the
		// profile without asking for a new code. On failure, silently fall
		// back to the email step.
		function goToLogin() {
			if (root.dataset.autoInit === '0') {
				return;
			}
			// Centralised login lives on the unified /socios/ page. Sending the
			// user there avoids showing the old area email form (and its flash).
			var loginUrl = root.dataset.loginUrl || '';
			if (loginUrl) {
				window.location.href = loginUrl;
			} else {
				showStep(root, 'email');
			}
		}

		activeUi = {
			showSessionHeader: showSessionHeader,
			hideSessionHeader: hideSessionHeader,
		};

		function restoreSession() {
			if (root.anpaInitPromise) {
				return root.anpaInitPromise;
			}

			const attempt = (async function restoreSessionAttempt() {
				const stored = loadAreaToken();
				if (!stored || !root.dataset.sessionStatusUrl) {
					goToLogin();
					return false;
				}
				// 1.130.0: the two calls are independent, so they go out together. The
				// token check still gates everything: nothing of the profile is stored
				// or painted unless session-status confirmed the session.
				// session-status only carries the slim identity (email, nome,
				// apelidos). Fetch the FULL profile from /area/me or the first
				// render shows empty teléfono/NIF/2º proxenitor/fillos.
				const [status, profile] = await Promise.all([
					callJson(root.dataset.sessionStatusUrl, {
						method: 'GET',
						headers: { 'X-Anpa-Area-Token': stored },
					}, root),
					tokenRequest('GET', root.dataset.profileUrl, stored, null, root),
				]);
				if (!status || !status.email) {
					clearAreaToken();
					goToLogin();
					return false;
				}
				areaToken = stored;
				email = status.email;
				if (!profile) {
					clearAreaToken();
					goToLogin();
					return false;
				}
				fillProfile(root, profile);
				showSessionHeader(status.email);
				startIdleTimers();
				abrirInicio();
				return true;
			}());

			root.anpaInitPromise = attempt;
			attempt.then(
				function (opened) {
					if (!opened && root.anpaInitPromise === attempt) {
						root.anpaInitPromise = null;
					}
				},
				function () {
					if (root.anpaInitPromise === attempt) {
						root.anpaInitPromise = null;
					}
				}
			);
			return attempt;
		}

		/**
		 * 1.55.1: opens the company panel with a session token obtained by the
		 * unified entry form (window.AnpaArea.openEmpresa). Resolves true when
		 * the panel is showing.
		 */
		root.anpaOpenEmpresa = async function (sessionToken) {
			if (!sessionToken) { return false; }
			clearAreaToken();
			areaToken = '';
			fase1Token = '';
			root.dataset.empresaFlow = '';
			empresaToken = String(sessionToken);
			await loadEmpresaPanel();
			var panel = root.querySelector('[data-step="empresa"]');
			return !!(empresaToken && panel && !panel.hidden);
		};
		root.anpaRestoreSession = restoreSession;
		return root.anpaRestoreSession();
	}

	function autoInit() {
		var root = document.getElementById('anpa-area');
		if (!root || root.dataset.autoInit === '0') {
			return;
		}
		init(root);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', autoInit);
	} else {
		autoInit();
	}

	// ── Public API for unified flow (T5) ────────────────────────
	window.AnpaArea = {
		init: init,
		showMessage: showMessage,
		showStep: showStep,
		openEmpresa: function (root, sessionToken) {
			if (!root) { return Promise.resolve(false); }
			var ready = initializedRoots.has(root) ? Promise.resolve(false) : init(root);
			return Promise.resolve(ready).then(function () {
				return typeof root.anpaOpenEmpresa === 'function' ? root.anpaOpenEmpresa(sessionToken) : false;
			}, function () {
				return typeof root.anpaOpenEmpresa === 'function' ? root.anpaOpenEmpresa(sessionToken) : false;
			});
		},
		getSessionToken: loadAreaToken,
		loadAsset: loadAsset,
		saveSessionToken: saveAreaToken,
		clearSessionToken: clearAreaToken,
		showSessionHeader: function (email) {
			if (activeUi) { activeUi.showSessionHeader(email); }
		},
		hideSessionHeader: function () {
			if (activeUi) { activeUi.hideSessionHeader(); }
		},
	};
})();
