<?php
/**
 * Page renderer and asset loader for the unified "Área de socios" page.
 *
 * Replaces both [anpa_socios_asociarse] and [anpa_socios_area] with a single
 * entry point that detects the user's status and routes accordingly.
 *
 * Visual styling is intentionally delegated to the active WordPress theme.
 * Only structural CSS (step visibility, spinner, actions row) is provided
 * by the plugin.
 *
 * @since  1.21.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the [anpa_socios_area] shortcode and loads its assets.
 *
 * @since 1.21.0
 */
class ANPA_Socios_Unified_Page {

	/**
	 * Shortcode callback for the unified socios page.
	 *
	 * Renders a light container with all REST URLs as data attributes.
	 * The JS (unified.js) decides which section to show based on session status.
	 *
	 * @since  1.21.0
	 * @param  array $atts Shortcode attributes (none used).
	 * @return string
	 */
	public static function render( $atts ): string {
		ANPA_Socios_Non_Cachear::marcar(); // 1.96.1: live page, never from a page cache.
		$preflight_url        = rest_url( 'anpa-socios/v1/area/preflight' );
		$solicitar_codigo_url = rest_url( 'anpa/v1/solicitar-codigo' );
		// Alta (new member) code endpoint: issues a code to ANY valid email.
		// The login endpoint above (anpa/v1/solicitar-codigo) only sends codes
		// to already-registered active socios, so the alta branch MUST use this
		// one — otherwise a new applicant never receives a code.
		$solicitar_codigo_alta_url = rest_url( 'anpa-socios/v1/solicitar-codigo-alta' );
		$verificar_codigo_url = rest_url( 'anpa/v1/verificar-codigo' );
		$session_url          = rest_url( 'anpa-socios/v1/area/session' );
		$session_status_url   = rest_url( 'anpa-socios/v1/area/session-status' );
		$profile_url          = rest_url( 'anpa-socios/v1/area/me' );
		$logout_url           = rest_url( 'anpa-socios/v1/area/me/session' );
		$baixa_url            = rest_url( 'anpa-socios/v1/area/me/baixa' );
		$baixa_cancel_url     = rest_url( 'anpa-socios/v1/area/me/baixa/cancel' );
		$reactivar_url        = rest_url( 'anpa-socios/v1/area/reactivar' );
		$referencias_url      = rest_url( 'anpa-socios/v1/area/referencias' );
		$alta_url             = rest_url( 'anpa-socios/v1/alta' );
		$fillos_url           = rest_url( 'anpa-socios/v1/fillos' );
		$fillo_url            = rest_url( 'anpa-socios/v1/fillo/' );
		$proxenitor2_url      = rest_url( 'anpa-socios/v1/area/me/proxenitor2' );
		$admin_base_url       = rest_url( 'anpa-socios/v1/admin/' );

		// Pre-season lifecycle: when the current course has not started yet,
		// non-admin socios cannot log in. We render a prominent notice; the
		// login form stays available so admins/master can still access.
		$season          = ANPA_Socios_Season_Service::current_course_row();
		$is_preseason    = ANPA_Socios_Season::ESTADO_PENDENTE === (string) $season['estado'];
		$preseason_curso = (string) $season['curso_escolar'];
		$preseason_date  = ANPA_Socios_Preseason_Guard::format_date_gl( (string) $season['data_inicio'] );

		// Keep the legacy personal-area URL only as a rollback fallback. The
		// normal Fase 19 path renders the shared area inline on this page.
		$area_page_url = ANPA_Socios_Hub_Page::find_page_url( 'anpa_socios_area_persoal' );
		$new_area      = get_page_by_path( 'socios/area-persoal' );
		// 1.100.1: only a published page counts (it may be removed as a duplicate).
		if ( $new_area && 'publish' === $new_area->post_status ) {
			$area_page_url = (string) get_permalink( $new_area->ID );
		}

		// Resolve the public alta page dynamically so we don't hardcode
		// `/socios/asociarse/` (that path now redirects to /socios-old/).
		// find_page_url() locates the published page that actually contains
		// the [anpa_socios_asociarse] shortcode, wherever it currently lives.
		$alta_page_url = ANPA_Socios_Hub_Page::find_page_url( 'anpa_socios_asociarse' );

		// 1.55.1: company emails enter through this same form and land on the company panel.
		$empresa_request_code_url = rest_url( 'anpa-socios/v1/empresa/solicitar-codigo' );
		$empresa_session_url      = rest_url( 'anpa-socios/v1/empresa/session' );
		// 1.129.0: the magic links of the emails (the page that holds them is this one).
		$enlace_url        = rest_url( 'anpa-socios/v1/area/enlace' );
		$empresa_enlace_url = rest_url( 'anpa-socios/v1/empresa/enlace' );
		$enlace_correo_url = rest_url( 'anpa-socios/v1/area/me/enlace-correo' );
		$confirmar_p2_url  = rest_url( 'anpa-socios/v1/area/confirmar-p2' ); // 1.129.0: second parent's confirmation.

		ob_start();
		?>
		<div id="anpa-unified"
			data-preflight-url="<?php echo esc_attr( $preflight_url ); ?>"
			data-request-code-url="<?php echo esc_attr( $solicitar_codigo_url ); ?>"
			data-request-code-alta-url="<?php echo esc_attr( $solicitar_codigo_alta_url ); ?>"
			data-verify-code-url="<?php echo esc_attr( $verificar_codigo_url ); ?>"
			data-session-url="<?php echo esc_attr( $session_url ); ?>"
			data-session-status-url="<?php echo esc_attr( $session_status_url ); ?>"
			data-profile-url="<?php echo esc_attr( $profile_url ); ?>"
			data-logout-url="<?php echo esc_attr( $logout_url ); ?>"
			data-baixa-url="<?php echo esc_attr( $baixa_url ); ?>"
			data-baixa-cancel-url="<?php echo esc_attr( $baixa_cancel_url ); ?>"
			data-reactivar-url="<?php echo esc_attr( $reactivar_url ); ?>"
			data-referencias-url="<?php echo esc_attr( $referencias_url ); ?>"
			data-alta-url="<?php echo esc_attr( $alta_url ); ?>"
			data-fillos-url="<?php echo esc_attr( $fillos_url ); ?>"
			data-fillo-url="<?php echo esc_attr( $fillo_url ); ?>"
			data-proxenitor2-url="<?php echo esc_attr( $proxenitor2_url ); ?>"
			data-admin-base-url="<?php echo esc_attr( $admin_base_url ); ?>"
			data-preseason="<?php echo $is_preseason ? '1' : '0'; ?>"
			data-preseason-date="<?php echo esc_attr( $preseason_date ); ?>"
			data-area-page-url="<?php echo esc_attr( $area_page_url ); ?>"
			data-alta-page-url="<?php echo esc_attr( (string) $alta_page_url ); ?>"
			data-landing-url="<?php echo esc_attr( ANPA_Socios_Admin_Settings::landing_page_url() ); ?>"
			data-empresa-request-code-url="<?php echo esc_attr( $empresa_request_code_url ); ?>"
			data-empresa-session-url="<?php echo esc_attr( $empresa_session_url ); ?>"
			data-enlace-url="<?php echo esc_attr( $enlace_url ); ?>"
			data-empresa-enlace-url="<?php echo esc_attr( $empresa_enlace_url ); ?>"
			data-enlace-correo-url="<?php echo esc_attr( $enlace_correo_url ); ?>"
			data-confirmar-p2-url="<?php echo esc_attr( $confirmar_p2_url ); ?>">

			<?php if ( $is_preseason ) : ?>
			<!-- PRE-SEASON: course not started yet; only admins can log in. -->
			<div class="anpa-preseason-notice anpa-aviso" role="status">
				<h2><?php echo sprintf( esc_html__( 'O curso escolar %s aínda non comezou', 'anpa-socios' ), esc_html( $preseason_curso ) ); ?></h2>
				<p><?php echo sprintf( __( 'A alta de socios e a matriculación nas actividades extraescolares abriranse automaticamente o <strong>%s</strong>. O proceso farase de xeito automático, non tes que facer nada agora.', 'anpa-socios' ), esc_html( $preseason_date ) ); ?></p>
			</div>
			<?php endif; ?>

			<!-- PERSISTENT NOTICES -->
			<div class="anpa-unified-notice" data-notice hidden></div>
			<div class="anpa-unified-busy" data-busy hidden>
				<span class="anpa-area-spinner" role="status" aria-label="<?php esc_attr_e( 'Traballando', 'anpa-socios' ); ?>"></span>
			</div>

			<!-- STEP: alta -- email input for new members -->
			<div data-step="alta" hidden>
				<h2><?php esc_html_e( 'Entra na área de socios/as', 'anpa-socios' ); ?></h2>
				<?php // 1.96.0: say what the area is for and how the code works (the old text spoke only about the alta form). ?>
				<p><?php esc_html_e( 'Escribe o teu correo e enviarémosche un código de 6 díxitos e, no mesmo correo, unha ligazón para entrar directamente co botón. Con calquera dos dous entras sen contrasinal para ver e cambiar os teus datos, os teus fillos/as, as extraescolares e a conta bancaria.', 'anpa-socios' ); ?></p>
				<p class="anpa-unified-nota"><?php echo sprintf( esc_html__( 'Aínda non es socio/a da %s? Escribe igualmente o teu correo: despois do código completas a alta.', 'anpa-socios' ), esc_html( ANPA_Socios_Config::association_name() ) ); ?></p>
				<label for="anpa-unified-email"><?php esc_html_e( 'Email', 'anpa-socios' ); ?></label>
				<input id="anpa-unified-email" type="email" autocomplete="email" required placeholder="<?php esc_attr_e( 'nome@exemplo.com', 'anpa-socios' ); ?>">
				<div style="position:absolute;left:-9999px" aria-hidden="true">
					<input type="text" id="anpa-unified-website" name="website" tabindex="-1" autocomplete="off" value="">
				</div>
				<input type="hidden" id="anpa-unified-ts" name="_ts" value="<?php echo (int) time(); ?>">
				<div class="anpa-unified-actions">
					<button type="button" class="wp-element-button" data-action="request-code-alta"><?php esc_html_e( 'Enviar código', 'anpa-socios' ); ?></button>
				</div>
			</div>

			<!-- STEP: code -- verification code entry -->
			<div data-step="code" hidden>
				<h2><?php esc_html_e( 'Revisa o teu correo', 'anpa-socios' ); ?></h2>
				<p><?php esc_html_e( 'Escribe o código recibido para continuar.', 'anpa-socios' ); ?></p>
				<label for="anpa-unified-code"><?php esc_html_e( 'Código de 6 díxitos', 'anpa-socios' ); ?></label>
				<input id="anpa-unified-code" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required placeholder="123456">
				<div class="anpa-unified-actions">
					<button type="button" class="wp-element-button" data-action="verify-code"><?php esc_html_e( 'Verificar', 'anpa-socios' ); ?></button>
					<button type="button" class="wp-element-button is-style-outline" data-action="resend-code"><?php esc_html_e( 'Reenviar código', 'anpa-socios' ); ?></button>
				</div>
				<?php // Way back to the address step for a mistyped email, as a quiet link so it is not confused with the resend button. ?>
				<p class="anpa-unified-volver"><button type="button" class="anpa-unified-ligazon" data-action="back-email"><?php esc_html_e( 'Usar outro correo', 'anpa-socios' ); ?></button></p>
			</div>


			<!-- STEP: enlace -- 1.129.0: interstitial of the magic link of an email. A GET never uses
			     the link up: only this button (POST) does. unified.js fills the texts. -->
			<div data-step="enlace" hidden>
				<h2 data-enlace-titulo></h2>
				<p data-enlace-texto></p>
				<div class="anpa-unified-actions">
					<button type="button" class="wp-element-button" data-action="usar-enlace"><?php esc_html_e( 'Entrar', 'anpa-socios' ); ?></button>
				</div>
				<p class="anpa-unified-volver"><button type="button" class="anpa-unified-ligazon" data-action="enlace-cancelar"><?php esc_html_e( 'Agora non', 'anpa-socios' ); ?></button></p>
			</div>

			<!-- STEP: inactivo -- member has been deactivated -->
			<div data-step="inactivo" hidden>
				<h2><?php esc_html_e( 'A túa conta está dada de baixa', 'anpa-socios' ); ?></h2>
				<p><?php esc_html_e( 'Se queres volver ser socio/a, solicita a reactivación e a directiva revisará a túa petición.', 'anpa-socios' ); ?></p>
				<div class="anpa-unified-actions">
					<button type="button" class="wp-element-button" data-action="request-reactivar"><?php esc_html_e( 'Solicitar reactivación', 'anpa-socios' ); ?></button>
				</div>
			</div>

			<!-- STEP: area -- logged-in dashboard (redirect by default) -->
			<div data-step="area" hidden>
				<h2><?php esc_html_e( 'Benvido/a á túa área de socio/a', 'anpa-socios' ); ?></h2>
				<p><?php esc_html_e( 'Redirixíndoche á túa área persoal...', 'anpa-socios' ); ?></p>
			</div>

			<!-- STEP: error -- generic error display -->
			<div data-step="error" hidden>
				<h2><?php esc_html_e( 'Houbo un problema', 'anpa-socios' ); ?></h2>
				<p data-error-text></p>
				<div class="anpa-unified-actions">
					<button type="button" class="wp-element-button is-style-outline" data-action="back-email"><?php esc_html_e( 'Tentar de novo', 'anpa-socios' ); ?></button>
				</div>
			</div>
		</div>

		<!-- Embedded alta form. Hidden until the alta flow verifies the code;
		     unified.js then reveals it and calls AnpaAlta.initAltaForm() with
		     the verified token, so the whole alta happens on this one page. -->
		<?php // 1.130.0: asociarse.js/css are not enqueued: unified.js loads them (data-lazy-*) when the alta form is first opened. ?>
		<div id="anpa-alta-form-host" hidden
			data-lazy-alta-js="<?php echo esc_url( ANPA_Socios_Assets::url_diferida( 'assets/js/asociarse.js' ) ); ?>"
			data-lazy-alta-css="<?php echo esc_url( ANPA_Socios_Assets::url_diferida( 'assets/css/asociarse.css' ) ); ?>">
			<?php
			// render_alta_form() returns pre-built, escaped markup.
			echo ANPA_Socios_Socios_Page::render_alta_form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>

		<!-- Embedded personal area. area.js waits for AnpaArea.init() because
		     this host must remain inert until unified.js validates a session. -->
		<div id="anpa-area-host" hidden>
			<?php
			echo ANPA_Socios_Area_Page::render_embedded(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Enqueues assets for the unified page.
	 *
	 * @since  1.21.0
	 * @return void
	 */
	public static function enqueue_assets(): void {
		if ( ! is_singular() ) {
			return;
		}

		global $post;
		if ( ! ( $post instanceof WP_Post ) || ! has_shortcode( (string) $post->post_content, 'anpa_socios_area' ) ) {
			return;
		}

		$js_path          = ANPA_SOCIOS_PLUGIN_DIR . 'assets/js/unified.js';
		$css_path         = ANPA_SOCIOS_PLUGIN_DIR . 'assets/css/unified.css';
		$area_js_path     = ANPA_SOCIOS_PLUGIN_DIR . 'assets/js/area.js';
		$area_css_path    = ANPA_SOCIOS_PLUGIN_DIR . 'assets/css/area.css';
		$js_version       = file_exists( $js_path ) ? (int) filemtime( $js_path ) : ANPA_SOCIOS_VERSION;
		$css_version      = file_exists( $css_path ) ? (int) filemtime( $css_path ) : ANPA_SOCIOS_VERSION;
		$area_js_version  = file_exists( $area_js_path ) ? (int) filemtime( $area_js_path ) : ANPA_SOCIOS_VERSION;
		$area_css_version = file_exists( $area_css_path ) ? (int) filemtime( $area_css_path ) : ANPA_SOCIOS_VERSION;

		wp_enqueue_script(
			'anpa-socios-area',
			plugins_url( 'assets/js/area.js', ANPA_SOCIOS_PLUGIN_FILE ),
			ANPA_Socios_Area_Page::area_script_deps(),
			$area_js_version,
			true
		);
		wp_set_script_translations( 'anpa-socios-area', 'anpa-socios', ANPA_SOCIOS_PLUGIN_DIR . 'languages' );

		wp_enqueue_style(
			'anpa-socios-area',
			plugins_url( 'assets/css/area.css', ANPA_SOCIOS_PLUGIN_FILE ),
			array( ANPA_Socios_Assets::base_style() ),
			$area_css_version
		);

		wp_enqueue_script(
			'anpa-socios-unified',
			plugins_url( 'assets/js/unified.js', ANPA_SOCIOS_PLUGIN_FILE ),
			array( 'wp-i18n', 'anpa-socios-area' ),
			$js_version,
			true
		);
		wp_set_script_translations( 'anpa-socios-unified', 'anpa-socios', ANPA_SOCIOS_PLUGIN_DIR . 'languages' );

		wp_enqueue_style(
			'anpa-socios-unified',
			plugins_url( 'assets/css/unified.css', ANPA_SOCIOS_PLUGIN_FILE ),
			array( ANPA_Socios_Assets::base_style() ),
			$css_version
		);
		// 1.130.0: nothing else is enqueued. cifras.css, the activity details window, the
		// carné's styles and QR, and asociarse.js/css are loaded by the scripts on first use
		// (ANPA_Socios_Assets::url_diferida + AnpaArea.loadAsset), so a logged-out first paint
		// carries only area, unified and the shared base.

		// The alta form's data and translations must exist when asociarse.js is injected
		// later, so they travel as inline code of unified.js (small, no extra request).
		$curso_escolar = ANPA_Socios_Curso_Activo::get() ?? ANPA_Socios_Curso_Escolar::current();
		$niveis = ANPA_Socios_DB::get_niveis_for_curso( $curso_escolar );
		$nivel_ids = array();
		foreach ( $niveis as $n ) {
			$nivel_ids[] = (int) $n['id'];
		}
		$aulas = ANPA_Socios_DB::get_aulas_for_niveis( $nivel_ids );
		wp_add_inline_script(
			'anpa-socios-unified',
			'window.anpaAltaEstrutura = ' . wp_json_encode( array(
				'niveis'        => $niveis,
				'aulas'         => $aulas,
				'curso_escolar' => $curso_escolar,
			) ) . ';',
			'before'
		);
		// Translations of asociarse.js: the same JSON WordPress would print for the handle,
		// attached to unified.js instead (wp.i18n keeps them by text domain). Own handle so it
		// never clashes with the one the stand-alone alta page enqueues.
		wp_register_script( 'anpa-socios-asociarse-diferido', plugins_url( 'assets/js/asociarse.js', ANPA_SOCIOS_PLUGIN_FILE ), array( 'wp-i18n' ), ANPA_SOCIOS_VERSION, true );
		wp_set_script_translations( 'anpa-socios-asociarse-diferido', 'anpa-socios', ANPA_SOCIOS_PLUGIN_DIR . 'languages' );
		$traducions = wp_scripts()->print_translations( 'anpa-socios-asociarse-diferido', false );
		if ( is_string( $traducions ) && '' !== $traducions ) {
			wp_add_inline_script( 'anpa-socios-unified', trim( (string) preg_replace( '#</?script[^>]*>#i', '', $traducions ) ), 'before' );
		}
	}
}
