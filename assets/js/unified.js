/**
 * Unified Socios Area — entry point for both alta and area flows.
 *
 * Detects the user's session/status and routes them to the correct
 * flow: alta (new member), area (existing member), baixa (cancel),
 * or reactivation.
 *
 * BUGFIX 1.21.1: Changed pf.estado → pf.next (preflight returns {next}, not {estado}).
 * BUGFIX 1.21.1: Token is now stored properly — never use the email as a token.
 * BUGFIX 1.21.1: Added proxenitor2 detection via preflight flags.
 * 1.117.0 (security): no preflight any more. Every valid address gets a code
 * (the server picks the wording) and where the person goes is decided after
 * the code is verified, from the server's «destino» — an anonymous visitor
 * can no longer tell whether an address is a member, a former member, etc.
 *
 * @since  1.21.0
 * @package ANPA_Socios
 */
(function () {
	'use strict';
	const { __ } = wp.i18n;

	/**
	 * Parse data attributes from the container element.
	 * @returns {object|null} Config map or null if container not found.
	 */
	function parseConfig() {
		var root = document.getElementById('anpa-unified');
		if (!root) { return null; }
		return {
			root: root,
			preflightUrl: root.dataset.preflightUrl,
			requestCodeUrl: root.dataset.requestCodeUrl,
			requestCodeAltaUrl: root.dataset.requestCodeAltaUrl,
			verifyCodeUrl: root.dataset.verifyCodeUrl,
			sessionUrl: root.dataset.sessionUrl,
			sessionStatusUrl: root.dataset.sessionStatusUrl,
			profileUrl: root.dataset.profileUrl,
			logoutUrl: root.dataset.logoutUrl,
			baixaUrl: root.dataset.baixaUrl,
			baixaCancelUrl: root.dataset.baixaCancelUrl,
			reactivarUrl: root.dataset.reactivarUrl,
			referenciasUrl: root.dataset.referenciasUrl,
			altaUrl: root.dataset.altaUrl,
			fillosUrl: root.dataset.fillosUrl,
			filloUrl: root.dataset.filloUrl,
			proxenitor2Url: root.dataset.proxenitor2Url,
			adminBaseUrl: root.dataset.adminBaseUrl,
			areaPageUrl: root.dataset.areaPageUrl,
			altaPageUrl: root.dataset.altaPageUrl || '',
			landingUrl: root.dataset.landingUrl || '',
			empresaRequestCodeUrl: root.dataset.empresaRequestCodeUrl || '',
			empresaSessionUrl: root.dataset.empresaSessionUrl || '',
			enlaceUrl: root.dataset.enlaceUrl || '',
			empresaEnlaceUrl: root.dataset.empresaEnlaceUrl || '',
			enlaceCorreoUrl: root.dataset.enlaceCorreoUrl || '',
			confirmarP2Url: root.dataset.confirmarP2Url || '',
		};
	}

	/**
	 * Make a JSON POST request.
	 * @param {string} url
	 * @param {object} body
	 * @param {string|null} token  Optional area session token.
	 * @returns {Promise<object|null>}
	 */
	async function apiPost(url, body, token) {
		var headers = { 'Content-Type': 'application/json' };
		if (token) {
			headers['X-Anpa-Area-Token'] = token;
		}
		var res;
		try {
			res = await fetch(url, {
				method: 'POST',
				headers: headers,
				body: JSON.stringify(body),
			});
		} catch (_) {
			return null;
		}
		if (token && res.status === 401) {
			// 1.130.0: a 401 on an area call: the token is dead, drop it (the caller shows the login).
			clearAllTokens();
			return { error: __( 'A túa sesión caducou. Volve entrar.', 'anpa-socios' ), code: 401 };
		}
		if (token && res.ok) {
			// 1.130.0: a valid call slides the stored expiry: min(now + 2 h, issued + 24 h).
			try {
				var issued = parseInt(localStorage.getItem('anpa_area_token_issued') || '0', 10) || Date.now();
				localStorage.setItem('anpa_area_token_expires', String(Math.min(Date.now() + 7200000, issued + 86400000)));
			} catch (_) {}
		}
		if (!res.ok) {
			var errBody;
			try { errBody = await res.json(); } catch (_) {}
			return { error: (errBody && errBody.message) || __( 'Erro do servidor', 'anpa-socios' ), code: res.status };
		}
		try { return await res.json(); } catch (_) { return null; }
	}

	/**
	 * Show a step, hide all others.
	 * @param {object} cfg
	 * @param {string} step
	 */
	function showStep(cfg, step) {
		cfg.root.querySelectorAll('[data-step]').forEach(function (el) {
			el.hidden = el.dataset.step !== step;
		});
	}

	/**
	 * Show a notice message.
	 * @param {object} cfg
	 * @param {string} msg
	 * @param {boolean} isError
	 */
	function showNotice(cfg, msg, isError) {
		var el = cfg.root.querySelector('[data-notice]');
		if (!el) { return; }
		el.textContent = msg;
		el.className = 'anpa-unified-notice' + (isError ? ' anpa-unified-error' : '');
		el.hidden = false;
	}

	function hideNotice(cfg) {
		var el = cfg.root.querySelector('[data-notice]');
		if (el) { el.hidden = true; }
	}

	/**
	 * Session token stored for the current socio (stored temporarily during alta flow,
	 * permanently after login). Uses a consistent key shared with header-nav.
	 * @returns {string|null}
	 */
	function getToken() {
		try {
			return localStorage.getItem('anpa_area_token') || null;
		} catch (_) { return null; }
	}

	/**
	 * Save the area session token to localStorage.
	 * @param {string} token
	 * @param {number} ttlSeconds
	 */
	function saveToken(token, ttlSeconds) {
		try {
			var expires = Date.now() + (ttlSeconds || 7200) * 1000;
			localStorage.setItem('anpa_area_token', token);
			localStorage.setItem('anpa_area_token_expires', String(expires));
			localStorage.setItem('anpa_area_token_issued', String(Date.now()));
		} catch (_) {}
	}

	/**
	 * Store the email temporarily during the alta/code verification flow.
	 * Uses a separate key so it doesn't collide with the session token.
	 * @param {string} email
	 */
	function savePendingEmail(email) {
		try {
			localStorage.setItem('anpa_pending_email', email);
			localStorage.setItem('anpa_pending_email_ts', String(Date.now()));
		} catch (_) {}
	}

	/**
	 * Retrieve and clear the pending email.
	 * Only valid for 10 minutes.
	 * @returns {string|null}
	 */
	function getPendingEmail() {
		try {
			var email = localStorage.getItem('anpa_pending_email');
			var ts = parseInt(localStorage.getItem('anpa_pending_email_ts') || '0', 10);
			if (!email || !ts || Date.now() - ts > 600000) {
				clearPendingEmail();
				return null;
			}
			return email;
		} catch (_) { return null; }
	}

	function clearPendingEmail() {
		try {
			localStorage.removeItem('anpa_pending_email');
			localStorage.removeItem('anpa_pending_email_ts');
		} catch (_) {}
	}

	/**
	 * Remove all ANPA tokens from localStorage (complete logout).
	 */
	function clearAllTokens() {
		try {
			localStorage.removeItem('anpa_area_token');
			localStorage.removeItem('anpa_area_token_expires');
			localStorage.removeItem('anpa_area_token_issued');
			localStorage.removeItem('anpa_session_token');
			localStorage.removeItem('anpa_session_expires');
			clearPendingEmail();
			localStorage.removeItem('anpa_unified_flow');
		} catch (_) {}
	}

	/**
	 * Check if we have a valid session token.
	 * @param {object} cfg
	 * @returns {Promise<object|null>} Session info or null.
	 */
	async function checkSession(cfg) {
		var token = getToken();
		if (!token) { return null; }

		try {
			var expires = parseInt(localStorage.getItem('anpa_area_token_expires') || '0', 10);
			if (expires && Date.now() > expires) {
				clearAllTokens();
				return null;
			}
		} catch (_) {}

		var res = await apiPost(cfg.sessionStatusUrl, {}, token);
		if (res && res.email) {
			return res;
		}
		clearAllTokens();
		return null;
	}

	/**
	 * Falls back to the legacy personal-area page when inline initialisation is
	 * unavailable. Kept during Fase 19 as a rollback path.
	 *
	 * @param {object} cfg
	 */
	function redirectToLegacyArea(cfg) {
		// Legacy area unavailable: fail closed on the canonical page instead
		// of reloading it forever on clean installations.
		if (!cfg.areaPageUrl) {
			cfg.root.hidden = false;
			showNotice(cfg, __( 'Non foi posible abrir a área persoal. Recarga a páxina e téntao de novo.', 'anpa-socios' ), true);
			return false;
		}

		var destination = cfg.areaPageUrl;
		var currentBase = String(window.location.href).split('#')[0].split('?')[0].replace(/\/+$/, '');
		var destinationBase = String(destination).split('#')[0].split('?')[0].replace(/\/+$/, '');
		if (destinationBase === currentBase) {
			cfg.root.hidden = false;
			showNotice(cfg, __( 'Non foi posible abrir a área persoal. Recarga a páxina e téntao de novo.', 'anpa-socios' ), true);
			return false;
		}

		window.location.href = destination
			+ (destination.indexOf('?') > -1 ? '&' : '?')
			+ 'anpa_r=' + Date.now();
		return true;
	}

	/**
	 * Reveals and initialises the shared area shell on this page.
	 *
	 * @param {object} cfg
	 * @returns {Promise<boolean>}
	 */
	/**
	 * 1.130.0: the alta form's script and styles are not part of the first paint: they are
	 * injected (AnpaArea.loadAsset, one request) when a verified new address needs the form.
	 */
	async function cargarAlta(altaHost) {
		if (window.AnpaAlta || !window.AnpaArea || typeof window.AnpaArea.loadAsset !== 'function') { return; }
		await Promise.all([
			window.AnpaArea.loadAsset(altaHost.dataset.lazyAltaCss, 'css'),
			window.AnpaArea.loadAsset(altaHost.dataset.lazyAltaJs, 'js'),
		]);
	}

	async function openAreaInline(cfg) {
		var host = document.getElementById('anpa-area-host');
		var areaRoot = host ? host.querySelector('#anpa-area') : null;
		if (!host || !areaRoot || !window.AnpaArea || typeof window.AnpaArea.init !== 'function') {
			return false;
		}

		var altaHost = document.getElementById('anpa-alta-form-host');
		if (altaHost) { altaHost.hidden = true; }
		cfg.root.hidden = true;
		host.hidden = false;

		var opened = await window.AnpaArea.init(areaRoot);
		if (!opened) {
			host.hidden = true;
			cfg.root.hidden = false;
			return false;
		}

		try { areaRoot.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (_) {}
		return true;
	}

	/**
	 * 1.55.1: company flow. Exchanges the verified code for a company session
	 * and opens the company panel inside the shared area shell on this page.
	 *
	 * @param {object} cfg
	 * @param {string} verificationToken
	 * @returns {Promise<boolean>}
	 */
	async function exchangeVerifiedEmpresaSession(cfg, verificationToken) {
		if (!verificationToken || !cfg.empresaSessionUrl) { return false; }

		var session = await apiPost(cfg.empresaSessionUrl, { token: verificationToken });
		if (!session || !session.session_token) { return false; }

		try { localStorage.removeItem('anpa_unified_flow'); } catch (_) {}
		showNotice(cfg, __( 'Código verificado. Abrindo o panel da empresa...', 'anpa-socios' ));

		return openEmpresaInline(cfg, session.session_token);
	}

	/**
	 * Opens the company panel inside the shared area shell with a company session.
	 *
	 * @param {object} cfg
	 * @param {string} sessionToken
	 * @returns {Promise<boolean>}
	 */
	async function openEmpresaInline(cfg, sessionToken) {
		var host = document.getElementById('anpa-area-host');
		var areaRoot = host ? host.querySelector('#anpa-area') : null;
		if (!host || !areaRoot || !window.AnpaArea || typeof window.AnpaArea.openEmpresa !== 'function') {
			return false;
		}
		var altaHost = document.getElementById('anpa-alta-form-host');
		if (altaHost) { altaHost.hidden = true; }
		cfg.root.hidden = true;
		host.hidden = false;

		var opened = await window.AnpaArea.openEmpresa(areaRoot, sessionToken);
		if (!opened) {
			host.hidden = true;
			cfg.root.hidden = false;
			return false;
		}
		return true;
	}

	async function exchangeVerifiedAreaSession(cfg, verificationToken) {
		if (!verificationToken) { return false; }

		var session = await apiPost(cfg.sessionUrl, { token: verificationToken });
		if (!session || !session.session_token) { return false; }

		saveToken(session.session_token, session.expires_in || 7200);
		try { localStorage.removeItem('anpa_unified_flow'); } catch (_) {}
		showNotice(cfg, __( 'Código verificado. Abrindo a túa área persoal...', 'anpa-socios' ));

		if (!await openAreaInline(cfg)) {
			redirectToLegacyArea(cfg);
		}
		return true;
	}

	/**
	 * 1.117.0: asks for a code for ANY address. The server sends one to every
	 * valid address (access wording for members and companies, sign-up wording
	 * for anyone else) and answers the same, so nothing here depends on whether
	 * the address is known. Where to go is decided after the code (initCodeStep).
	 * @param {object} cfg
	 * @param {string} email
	 * @param {string} ts     Anti-bot timestamp
	 * @param {HTMLElement} requestBtn
	 */
	async function requestCode(cfg, email, ts, requestBtn) {
		try { localStorage.removeItem('anpa_unified_flow'); } catch (_) {}
		var hpEl = cfg.root.querySelector('#anpa-unified-website');
		var result = await apiPost(cfg.requestCodeAltaUrl || cfg.requestCodeUrl, {
			email: email,
			_ts: ts,
			website: hpEl ? hpEl.value : '',
		});

		if (!result) {
			requestBtn.disabled = false;
			showNotice(cfg, 'Non se puido enviar o código. Téntao de novo.', true);
			return;
		}
		if (result.error) {
			// e.g. pre-season gate (anpa_preseason 403): show the message, no code sent.
			requestBtn.disabled = false;
			showNotice(cfg, result.error, true);
			return;
		}

		savePendingEmail(email);
		showStep(cfg, 'code');
		var codeInput = cfg.root.querySelector('#anpa-unified-code');
		if (codeInput) {
			codeInput.value = '';
			codeInput.focus();
		}
		showNotice(cfg, __( 'Enviouse un código a ', 'anpa-socios' ) + email);
	}

	/**
	 * 1.117.0: the verified address of a former member and its single-use token,
	 * for the reactivation request (the server requires that proof).
	 */
	var inactivoCtx = { email: '', token: '' };

	/**
	 * Step: alta — request verification code for the alta flow.
	 * @param {object} cfg
	 */
	/**
	 * 1.62.1: Enter in a step's input acts like its main button. The widget is
	 * not a <form> (the three steps share one root and their buttons are
	 * type="button"), so without this Enter did nothing.
	 * @param {HTMLElement|null} input
	 * @param {HTMLElement|null} button
	 */
	function bindEnter(input, button) {
		if (!input || !button) { return; }
		input.addEventListener('keydown', function (event) {
			if (event.key !== 'Enter' || event.isComposing) { return; }
			event.preventDefault();
			if (!button.disabled) { button.click(); }
		});
	}

	function initAltaStep(cfg) {
		var emailInput = cfg.root.querySelector('#anpa-unified-email');
		var tsInput = cfg.root.querySelector('#anpa-unified-ts');

		var requestBtn = cfg.root.querySelector('[data-action="request-code-alta"]');
		if (!requestBtn) { return; }
		bindEnter(emailInput, requestBtn);

		requestBtn.addEventListener('click', async function () {
			var email = (emailInput.value || '').trim().toLowerCase();
			if (!email) {
				showNotice(cfg, __( 'Introduce un correo electrónico.', 'anpa-socios' ), true);
				return;
			}
			hideNotice(cfg);
			requestBtn.disabled = true;
			var ts = tsInput ? tsInput.value : '0';

			await requestCode(cfg, email, ts, requestBtn);
			requestBtn.disabled = false;
		});
	}

	/**
	 * Step: code — verify the code and redirect to alta form or area.
	 * @param {object} cfg
	 */
	function initCodeStep(cfg) {
		var codeInput = cfg.root.querySelector('#anpa-unified-code');
		var verifyBtn = cfg.root.querySelector('[data-action="verify-code"]');
		var resendBtn = cfg.root.querySelector('[data-action="resend-code"]');
		var backBtn = cfg.root.querySelector('[data-action="back-email"]');
		bindEnter(codeInput, verifyBtn);

		if (verifyBtn) {
			verifyBtn.addEventListener('click', async function () {
				var code = (codeInput.value || '').trim();
				if (code.length !== 6) {
					showNotice(cfg, 'O código debe ter 6 díxitos.', true);
					return;
				}
				hideNotice(cfg);
				verifyBtn.disabled = true;

				var email = getPendingEmail();
				if (!email || email.indexOf('@') === -1) {
					showNotice(cfg, 'Perdeuse o email. Volve comezar.', true);
					showStep(cfg, 'alta');
					verifyBtn.disabled = false;
					return;
				}

				var result = await apiPost(cfg.verifyCodeUrl, {
					email: email,
					codigo: code,
				});

				if (!result || result.error || !result.token) {
					verifyBtn.disabled = false;
					showNotice(cfg, (result && result.error) || __( 'Código incorrecto ou caducado.', 'anpa-socios' ), true);
					return;
				}

				clearPendingEmail();
				try { localStorage.removeItem('anpa_unified_flow'); } catch (_) {}

				// 1.117.0: where the verified address goes, from the server.
				var destino = typeof result.destino === 'string' ? result.destino : '';
				if (destino === 'empresa' || result.fluxo === 'empresa') {
					// 1.55.1: company session, never the socio session nor the alta form.
					if (!await exchangeVerifiedEmpresaSession(cfg, result.token)) {
						showNotice(cfg, __( 'Non se puido abrir o panel da empresa. Téntao de novo.', 'anpa-socios' ), true);
					}
					verifyBtn.disabled = false;
					return;
				}
				if (destino === 'area' || destino === 'baixa_pendente') {
					if (!await exchangeVerifiedAreaSession(cfg, result.token)) {
						showNotice(cfg, __( 'Non se puido iniciar a sesión. Téntao de novo.', 'anpa-socios' ), true);
					}
					verifyBtn.disabled = false;
					return;
				}
				if (destino === 'inactivo') {
					// Former member: offer the reactivation, proved by this token.
					inactivoCtx = { email: email, token: result.token };
					hideNotice(cfg);
					showStep(cfg, 'inactivo');
					verifyBtn.disabled = false;
					return;
				}
				if (destino === 'pendente_aprobacion') {
					// Alta done, waiting for the junta: nothing to send again.
					showStep(cfg, 'alta');
					showNotice(cfg, 'A túa solicitude de alta está pendente de aprobación pola directiva. Recibirás un correo cando estea aprobada.', false);
					verifyBtn.disabled = false;
					return;
				}
				if (destino === '') {
					// No «destino»: the verify route comes from the legacy plugin. Try the
					// member session, then a company/canteen panel, then the alta form.
					if (await exchangeVerifiedAreaSession(cfg, result.token)) {
						verifyBtn.disabled = false;
						return;
					}
					// 1.77.0: a company/canteen address verified by the legacy plugin's route
					// (no «fluxo»): open its panel, never the alta form.
					if (typeof result.fluxo === 'undefined' && await exchangeVerifiedEmpresaSession(cfg, result.token)) {
						verifyBtn.disabled = false;
						return;
					}
				}

				// Alta flow (new member). The full alta form is embedded on THIS
				// page (#anpa-alta-form-host). Reveal it and hand off the verified
				// token so the applicant completes the alta here — no cross-page
				// redirect (that handoff proved fragile). asociarse.js exposes
				// window.AnpaAlta.initAltaForm(formEl, { email, token }).
				var altaHost = document.getElementById('anpa-alta-form-host');
				var altaForm = document.getElementById('anpa-asociarse');
				// 1.130.0: asociarse.js/css load now, the first time the alta form opens.
				if (altaHost && altaForm) { await cargarAlta(altaHost); }
				if (altaHost && altaForm && window.AnpaAlta && typeof window.AnpaAlta.initAltaForm === 'function') {
					hideNotice(cfg);
					// Hide the unified entry steps and show the alta form in place.
					cfg.root.querySelectorAll('[data-step]').forEach(function (el) { el.hidden = true; });
					altaHost.hidden = false;
					window.AnpaAlta.initAltaForm(altaForm, { email: email, token: result.token });
					try { altaForm.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (_) {}
					verifyBtn.disabled = false;
					return;
				}

				// Fallback (embedded form not present): use the configured signup
				// page if any, else stay on the members page.
				var altaDest = (cfg.altaPageUrl && cfg.altaPageUrl.length) ? cfg.altaPageUrl : '';
				if (altaDest) {
					showNotice(cfg, 'Código verificado. Redirixíndoche ao formulario de alta...');
					// 1.117.0: the email (and the verified token) travel in sessionStorage,
					// never in the query string (server logs, Referer). Without sessionStorage,
					// only the email goes in the #fragment, which the browser never sends.
					var handoff = handOffAlta(email, result.token);
					setTimeout(function () {
						window.location.href = handoff ? altaDest : altaDest.split('#')[0] + '#anpa_email=' + encodeURIComponent(email);
					}, 1000);
				} else {
					showNotice(cfg, 'Código verificado. Xa podes continuar a túa alta na área de socios.');
					var backDest = (cfg.landingUrl || window.location.href.split('?')[0]);
					setTimeout(function () {
						window.location.href = backDest + (backDest.indexOf('?') > -1 ? '&' : '?') + 'anpa_r=' + Date.now();
					}, 1200);
				}
				verifyBtn.disabled = false;
			});
		}

		// 1.129.0: «Reenviar código» replaces «Cambiar email» (as in the shop panel):
		// the same send-code request as the first send; the server's limit message
		// is shown as it comes.
		if (resendBtn) {
			resendBtn.addEventListener('click', async function () {
				var email = getPendingEmail();
				if (!email || email.indexOf('@') === -1) {
					showNotice(cfg, 'Perdeuse o email. Volve comezar.', true);
					showStep(cfg, 'alta');
					return;
				}
				hideNotice(cfg);
				resendBtn.disabled = true;
				var tsEl = cfg.root.querySelector('#anpa-unified-ts');
				await requestCode(cfg, email, tsEl ? tsEl.value : '0', resendBtn);
				resendBtn.disabled = false;
			});
		}

		// «Usar outro correo»: back to the address step.
		if (backBtn) {
			backBtn.addEventListener('click', function () {
				showStep(cfg, 'alta');
				hideNotice(cfg);
				clearPendingEmail();
			});
		}
	}


	/**
	 * 1.117.0: hands the verified email and token to the alta page through
	 * sessionStorage (same tab, same origin), as asociarse.js already keeps them.
	 * @param {string} email
	 * @param {string} token
	 * @returns {boolean} False when sessionStorage is not available.
	 */
	function handOffAlta(email, token) {
		try {
			sessionStorage.setItem('anpa_alta_email', email);
			if (token) { sessionStorage.setItem('anpa_alta_token', token); }
			return sessionStorage.getItem('anpa_alta_email') === email;
		} catch (_) {
			return false;
		}
	}

	/**
	 * Handle inactivo (reactivation) actions.
	 * @param {object} cfg
	 */
	function initInactivo(cfg) {
		var reactivarBtn = cfg.root.querySelector('[data-action="request-reactivar"]');
		if (reactivarBtn) {
			reactivarBtn.addEventListener('click', async function () {
				reactivarBtn.disabled = true;
				// 1.117.0: only after the code: the address and its verification token.
				var email = inactivoCtx.email;
				var token = inactivoCtx.token;
				if (!email || email.indexOf('@') === -1 || !token) {
					showNotice(cfg, 'Perdeuse o email. Volve comezar.', true);
					showStep(cfg, 'alta');
					reactivarBtn.disabled = false;
					return;
				}
				// 1.81.0: without the antibot fields the server silently ignored the request.
				var tsR = cfg.root.querySelector('#anpa-unified-ts');
				var hpR = cfg.root.querySelector('#anpa-unified-website');
				var result = await apiPost(cfg.reactivarUrl, { email: email, token: token, _ts: tsR ? tsR.value : '', website: hpR ? hpR.value : '' });
				if (!result) {
					reactivarBtn.disabled = false;
					showNotice(cfg, 'Non se puido solicitar a reactivación. Téntao de novo.', true);
					return;
				}
				inactivoCtx = { email: '', token: '' }; // the token is single-use.
				showNotice(cfg, 'Solicitude de reactivación enviada. A directiva revisaraa.');
				setTimeout(function () {
					showStep(cfg, 'alta');
				}, 3000);
				reactivarBtn.disabled = false;
			});
		}
	}

	/**
	 * 1.129.0: the magic link of an email (#anpa_enlace=<token>[&tipo=empresa|correo|confirmar]).
	 * Read and removed from the address bar at once (history.replaceState): the
	 * token never stays in the history. Nothing is sent here: a GET (opening the
	 * page) never uses the link up, only the button of the interstitial does.
	 *
	 * @returns {{token:string,tipo:string}|null}
	 */
	function takeEnlace() {
		var h = '';
		try { h = String(window.location.hash || ''); } catch (_) {}
		var m = /^#anpa_enlace=([A-Za-z0-9_-]{1,128})(?:&tipo=(empresa|correo|confirmar))?$/.exec(h);
		if (!m) { return null; }
		try { window.history.replaceState(null, '', window.location.pathname + window.location.search); } catch (_) {}
		return { token: m[1], tipo: m[2] || '' };
	}

	/**
	 * The interstitial of a link: a short text and one button that sends the POST.
	 * A wrong, expired or used link says so and leaves the normal «send code» form.
	 *
	 * @param {object} cfg
	 * @param {{token:string,tipo:string}} link
	 */
	function showEnlace(cfg, link) {
		var step = cfg.root.querySelector('[data-step="enlace"]');
		var titulo = step ? step.querySelector('[data-enlace-titulo]') : null;
		var texto = step ? step.querySelector('[data-enlace-texto]') : null;
		var useBtn = step ? step.querySelector('[data-action="usar-enlace"]') : null;
		var skipBtn = step ? step.querySelector('[data-action="enlace-cancelar"]') : null;
		var correo = link.tipo === 'correo';
		var confirmar = link.tipo === 'confirmar';
		var url = confirmar ? cfg.confirmarP2Url : (correo ? cfg.enlaceCorreoUrl : (link.tipo === 'empresa' ? cfg.empresaEnlaceUrl : cfg.enlaceUrl));
		var logged = !!getToken();
		var entry = function (msg, isError) {
			showStep(cfg, 'alta');
			initAltaStep(cfg);
			initCodeStep(cfg);
			initInactivo(cfg);
			if (msg) { showNotice(cfg, msg, !!isError); }
		};
		if (!step || !useBtn || !url) {
			entry(__( 'A ligazón non é válida ou xa non se pode usar. Pide un código novo.', 'anpa-socios' ), true);
			return;
		}
		if (correo && !logged) {
			// Not signed in in this browser: the change is confirmed from the area, with the code.
			entry(__( 'Para confirmar o novo correo, inicia sesión primeiro con ese correo e escribe o código que che enviamos.', 'anpa-socios' ), false);
			return;
		}
		titulo.textContent = confirmar ? __( 'Confirmar o meu correo', 'anpa-socios' ) : (correo ? __( 'Confirmar o novo correo', 'anpa-socios' ) : __( 'Entrar na túa conta', 'anpa-socios' ));
		texto.textContent = confirmar
			? __( 'Preme o botón para confirmar o teu correo como segundo proxenitor/titor na área de socios/as. Se non sabes nada disto, non premas nada.', 'anpa-socios' )
			: correo
			? __( 'Preme o botón para confirmar o novo correo da túa conta. Se non pediches este cambio, non premas nada.', 'anpa-socios' )
			: __( 'Preme o botón para entrar. Se non o pediches ti, non premas nada.', 'anpa-socios' );
		useBtn.textContent = confirmar ? __( 'Confirmar o meu correo', 'anpa-socios' ) : (correo ? __( 'Confirmar o novo correo', 'anpa-socios' ) : __( 'Entrar', 'anpa-socios' ));
		cfg.root.hidden = false;
		var host = document.getElementById('anpa-area-host');
		if (host) { host.hidden = true; }
		showStep(cfg, 'enlace');
		hideNotice(cfg);
		var token = link.token;
		useBtn.addEventListener('click', async function () {
			useBtn.disabled = true;
			var res = await apiPost(url, { token: token }, correo ? getToken() : null);
			if (confirmar) {
				if (!res || res.error || !res.confirmado) {
					useBtn.disabled = false;
					entry((res && res.error) || __( 'A ligazón non é válida ou xa non se pode usar.', 'anpa-socios' ), true);
					return;
				}
				// Confirmed: nobody is signed in by this. Say so and show the code form with the address filled in.
				token = '';
				entry('', false);
				var emailBox = cfg.root.querySelector('#anpa-unified-email');
				if (emailBox && res.email) { emailBox.value = res.email; }
				showNotice(cfg, __( 'Correo confirmado. Xa podes entrar: preme «Enviar código» e escribe o código que che chegue.', 'anpa-socios' ), false);
				return;
			}
			if (!res || res.error || (!correo && !res.session_token)) {
				useBtn.disabled = false;
				if (correo) {
					showNotice(cfg, (res && res.error) || __( 'A ligazón non é válida ou xa non se pode usar.', 'anpa-socios' ), true);
					return;
				}
				entry((res && res.error) || __( 'A ligazón non é válida ou xa non se pode usar. Pide un código novo.', 'anpa-socios' ), true);
				return;
			}
			token = '';
			if (correo) {
				// The old address's sessions are gone (as when the code is used): sign in again with the new one.
				clearAllTokens();
				entry(__( 'Correo cambiado. Volve entrar co novo correo.', 'anpa-socios' ), false);
				return;
			}
			try { localStorage.removeItem('anpa_unified_flow'); } catch (_) {}
			if (link.tipo === 'empresa') {
				if (!await openEmpresaInline(cfg, res.session_token)) {
					entry(__( 'Non se puido abrir o panel da empresa. Téntao de novo.', 'anpa-socios' ), true);
				}
				return;
			}
			saveToken(res.session_token, res.expires_in || 7200);
			if (!await openAreaInline(cfg)) { redirectToLegacyArea(cfg); }
		});
		skipBtn.addEventListener('click', function () {
			token = '';
			if (correo) {
				openAreaInline(cfg).then(function (ok) { if (!ok) { entry('', false); } });
				return;
			}
			entry('', false);
		});
	}

	/**
	 * Main init — check session and route.
	 */
	async function init() {
		var cfg = parseConfig();
		if (!cfg) { return; }

		// 1.129.0: a magic link of an email wins over the stored session.
		var enlace = takeEnlace();
		if (enlace) {
			showEnlace(cfg, enlace);
			return;
		}

		// area.js owns canonical session restoration. The legacy status check
		// remains only as a fallback when the inline API cannot initialise.
		if (getToken()) {
			if (await openAreaInline(cfg)) {
				return;
			}
			var session = await checkSession(cfg);
			if (session) {
				redirectToLegacyArea(cfg);
				return;
			}
		}

		// Pre-season: the course has not started yet. For non-logged-in visitors
		// we show ONLY the informative notice (rendered server-side) and hide the
		// email/login form: members have nothing to do yet, and admins access
		// wp-admin directly rather than through this page. Already-authenticated
		// sessions were handled above (they were restored/redirected).
		if (cfg.root.dataset.preseason === '1') {
			return;
		}

		// Prefill email from URL parameter if present.
		var urlParams = new URLSearchParams(window.location.search);
		var prefilledEmail = urlParams.get('email');
		if (prefilledEmail) {
			var emailInput = cfg.root.querySelector('#anpa-unified-email');
			if (emailInput) {
				emailInput.value = prefilledEmail;
			}
		}

		// Start with the entry step.
		showStep(cfg, 'alta');
		initAltaStep(cfg);
		initCodeStep(cfg);
		initInactivo(cfg);
	}

	window.AnpaUnified = {
		openArea: function () {
			var cfg = parseConfig();
			return cfg ? openAreaInline(cfg) : Promise.resolve(false);
		},
		showEntry: function (message, isError) {
			var cfg = parseConfig();
			if (!cfg) { return false; }
			var host = document.getElementById('anpa-area-host');
			var altaHost = document.getElementById('anpa-alta-form-host');
			if (host) { host.hidden = true; }
			if (altaHost) { altaHost.hidden = true; }
			cfg.root.hidden = false;
			// In pre-season keep the login/alta form hidden (only the notice shows).
			showStep(cfg, cfg.root.dataset.preseason === '1' ? '' : 'alta');
			if (message) {
				showNotice(cfg, message, !!isError);
			} else {
				hideNotice(cfg);
			}
			return true;
		},
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
