<?php
/**
 * Page renderer and asset loader for the ANPA Socios personal area.
 *
 * @since  1.1.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the [anpa_socios_area_persoal] shortcode and loads its assets.
 *
 * @since 1.1.0
 */
class ANPA_Socios_Area_Page {

	/**
	 * Shortcode callback for the socio personal area.
	 *
	 * @since  1.1.0
	 * @param  array $atts Shortcode attributes (none used).
	 * @return string
	 */
	public static function render( $atts ): string {
		return self::render_shell( false );
	}

	/**
	 * Renders the area shell for manual initialisation inside the unified page.
	 *
	 * @since  1.43.0
	 * @return string
	 */
	public static function render_embedded(): string {
		return self::render_shell( true );
	}

	/**
	 * Shared area markup used by both the legacy and unified shortcodes.
	 *
	 * @since  1.43.0
	 * @param  bool $embedded Whether area.js must wait for manual init.
	 * @return string
	 */
	private static function render_shell( bool $embedded ): string {
		ANPA_Socios_Non_Cachear::marcar(); // 1.96.1: live page, never from a page cache.
		$solicitar_codigo_url = rest_url( 'anpa/v1/solicitar-codigo' );
		$verificar_codigo_url  = rest_url( 'anpa/v1/verificar-codigo' );
		$preflight_url         = rest_url( 'anpa-socios/v1/area/preflight' );
		$session_url           = rest_url( 'anpa-socios/v1/area/session' );
		$session_status_url    = rest_url( 'anpa-socios/v1/area/session-status' );
		$profile_url           = rest_url( 'anpa-socios/v1/area/me' );
		$logout_url            = rest_url( 'anpa-socios/v1/area/me/session' );
		$baixa_url             = rest_url( 'anpa-socios/v1/area/me/baixa' );
		$baixa_cancel_url      = rest_url( 'anpa-socios/v1/area/me/baixa/cancel' );
		$reactivar_url         = rest_url( 'anpa-socios/v1/area/reactivar' );
		$fillos_url            = rest_url( 'anpa-socios/v1/fillos' );
		$fillo_url             = rest_url( 'anpa-socios/v1/fillo/' );
		$referencias_url       = rest_url( 'anpa-socios/v1/area/referencias' );
		$p2_reenviar_url       = rest_url( 'anpa-socios/v1/area/me/proxenitor2/reenviar' ); // 1.129.0.

		// Extraescolares enrolment endpoints (fase7).
		$extra_oferta_url      = rest_url( 'anpa-socios/v1/area/extraescolares' );
		$extra_matriculas_url  = rest_url( 'anpa-socios/v1/area/me/matriculas' );
		$extra_fillo_base_url  = rest_url( 'anpa-socios/v1/area/fillo/' );
		$extra_matricula_base_url = rest_url( 'anpa-socios/v1/area/matricula/' );
		// 1.95.0: «A ANPA en cifras» for the Inicio panel.
		$cifras_url = rest_url( 'anpa-socios/v1/area/cifras' );

		// Empresa endpoints (PR4b).
		$empresa_session_url      = rest_url( 'anpa-socios/v1/empresa/session' );
		$empresa_me_url           = rest_url( 'anpa-socios/v1/empresa/me' );
		$empresa_logout_url       = rest_url( 'anpa-socios/v1/empresa/me/session' );
		$empresa_export_url       = rest_url( 'anpa-socios/v1/empresa/me/export' );
		$empresa_request_code_url = rest_url( 'anpa-socios/v1/empresa/solicitar-codigo' );
		// 1.112.0: the panels of the modules that are on (the collaborators' member
		// card), with their data-* attributes for area.js.
		$seccions_modulos = self::seccions_modulos();
		// 1.127.0: the tab bar follows the modules that are on.
		$extra_activo = ANPA_Socios_Extraescolares_Modulo::activo();
		$menu_area    = ANPA_Socios_Area_Menu::entradas( $extra_activo, isset( $seccions_modulos['carne'] ) );

		ob_start();
		?>
		<section id="anpa-area" data-auto-init="<?php echo $embedded ? '0' : '1'; ?>"
			data-preflight-url="<?php echo esc_attr( $preflight_url ); ?>"
			data-request-code-url="<?php echo esc_attr( $solicitar_codigo_url ); ?>"
			data-verify-code-url="<?php echo esc_attr( $verificar_codigo_url ); ?>"
			data-session-url="<?php echo esc_attr( $session_url ); ?>"
			data-session-status-url="<?php echo esc_attr( $session_status_url ); ?>"
			data-profile-url="<?php echo esc_attr( $profile_url ); ?>"
			data-logout-url="<?php echo esc_attr( $logout_url ); ?>"
			data-baixa-url="<?php echo esc_attr( $baixa_url ); ?>"
			data-baixa-cancel-url="<?php echo esc_attr( $baixa_cancel_url ); ?>"
			data-reactivar-url="<?php echo esc_attr( $reactivar_url ); ?>"
			data-fillos-url="<?php echo esc_attr( $fillos_url ); ?>"
			data-fillo-url="<?php echo esc_attr( $fillo_url ); ?>"
			data-referencias-url="<?php echo esc_attr( $referencias_url ); ?>"
			data-p2-reenviar-url="<?php echo esc_attr( $p2_reenviar_url ); ?>"
			data-extra-oferta-url="<?php echo esc_attr( $extra_oferta_url ); ?>"
			data-extra-matriculas-url="<?php echo esc_attr( $extra_matriculas_url ); ?>"
			data-extra-fillo-base-url="<?php echo esc_attr( $extra_fillo_base_url ); ?>"
			data-extra-matricula-base-url="<?php echo esc_attr( $extra_matricula_base_url ); ?>"
			data-cifras-url="<?php echo esc_attr( $cifras_url ); ?>"
			<?php // 1.130.0: files loaded by area.js only when used (loadAsset), not enqueued up front. ?>
			data-lazy-cifras-css="<?php echo esc_url( ANPA_Socios_Assets::url_diferida( 'assets/css/cifras.css' ) ); ?>"
			data-lazy-empresa-table-js="<?php echo esc_url( ANPA_Socios_Assets::url_diferida( 'assets/js/admin-table.js' ) ); ?>"
			data-lazy-empresa-utils-js="<?php echo esc_url( ANPA_Socios_Assets::url_diferida( 'assets/js/anpa-utils.js' ) ); ?>"
			<?php if ( $extra_activo ) : ?>
			data-lazy-extra-dialog-js="<?php echo esc_url( ANPA_Socios_Assets::url_diferida( 'assets/js/extraescolares.js' ) ); ?>"
			data-lazy-extra-dialog-css="<?php echo esc_url( ANPA_Socios_Assets::url_diferida( 'assets/css/extraescolares.css' ) ); ?>"
			<?php endif; ?>
			data-modulo-extraescolares="<?php echo $extra_activo ? '1' : '0'; ?>"
			<?php echo self::atributos_modulos( $seccions_modulos ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in atributos_modulos(). ?>
			data-empresa-session-url="<?php echo esc_attr( $empresa_session_url ); ?>"
			data-empresa-request-code-url="<?php echo esc_attr( $empresa_request_code_url ); ?>"
			data-empresa-me-url="<?php echo esc_attr( $empresa_me_url ); ?>"
			data-empresa-logout-url="<?php echo esc_attr( $empresa_logout_url ); ?>"
			data-empresa-export-url="<?php echo esc_attr( $empresa_export_url ); ?>"
			data-estrutura="<?php echo esc_attr( (string) wp_json_encode( self::get_estrutura_data() ) ); ?>"
			data-login-url="<?php echo esc_attr( class_exists( 'ANPA_Socios_Admin_Settings' ) ? ANPA_Socios_Admin_Settings::landing_page_url() : '' ); ?>">
			<div class="anpa-area-notice" data-area-message hidden></div>
			<div class="anpa-area-idle" data-idle-warning hidden role="alertdialog" aria-live="assertive">
				<span data-idle-text></span>
				<button type="button" data-action="idle-stay"><?php esc_html_e( 'Seguir conectado', 'anpa-socios' ); ?></button>
			</div>
			<div class="anpa-area-busy" data-busy hidden aria-hidden="true"><span class="anpa-area-spinner" role="status" aria-label="<?php esc_attr_e( 'Traballando', 'anpa-socios' ); ?>"></span></div>
			<div class="anpa-area-session-header" data-session-header hidden>
				<div class="anpa-area-nav-session">
					<span class="anpa-area-session-who"><?php esc_html_e( 'Conectada/o como', 'anpa-socios' ); ?> <strong data-session-email></strong></span>
					<?php // 1.126.0: the only «Pechar sesión» of the area (same place as «Saír» in the shop panel). ?>
					<button type="button" class="anpa-area-secondary anpa-area-danger" data-action="header-logout"><?php esc_html_e( 'Pechar sesión', 'anpa-socios' ); ?></button>
				</div>
				<?php // 1.126.0: tab bar of the shared component (assets/js/anpa-pestanas.js): roles, keys, #hash and back button. ?>
				<nav class="anpa-area-nav anpa-pestanas" data-area-nav data-area-tabs aria-label="<?php esc_attr_e( 'Navegación da área de socios/as', 'anpa-socios' ); ?>">
					<?php foreach ( $menu_area as $anpa_tab ) : ?>
						<button type="button" class="anpa-area-nav-btn anpa-pestana" id="anpa-area-tab-<?php echo esc_attr( $anpa_tab['id'] ); ?>" role="tab" aria-selected="false" aria-controls="anpa-area-panel-<?php echo esc_attr( $anpa_tab['id'] ); ?>" data-nav="<?php echo esc_attr( $anpa_tab['step'] ); ?>"><?php echo esc_html( $anpa_tab['etiqueta'] ); ?></button>
					<?php endforeach; ?>
				</nav>
			</div>
			<div class="anpa-area-card" data-step="email" hidden>
				<h2><?php esc_html_e( 'Área persoal de socios/as', 'anpa-socios' ); ?></h2>
				<p><?php esc_html_e( 'Introduce o email co que estás dado/a de alta na ANPA. Enviarémosche un código para acceder sen contrasinal.', 'anpa-socios' ); ?></p>
				<label for="anpa-area-email"><?php esc_html_e( 'Email', 'anpa-socios' ); ?></label>
				<input id="anpa-area-email" type="email" autocomplete="email" required placeholder="<?php esc_attr_e( 'nome@exemplo.com', 'anpa-socios' ); ?>">
				<div style="position:absolute;left:-9999px" aria-hidden="true">
					<input type="text" id="anpa-area-website" name="website" tabindex="-1" autocomplete="off" value="">
				</div>
				<input type="hidden" id="anpa-area-ts" name="_ts" value="<?php echo (int) time(); ?>">
				<button type="button" data-action="request-code"><?php esc_html_e( 'Enviar código', 'anpa-socios' ); ?></button>
			</div>

			<div class="anpa-area-card" data-step="code" hidden>
				<h2><?php esc_html_e( 'Revisa o teu correo', 'anpa-socios' ); ?></h2>
				<p><?php esc_html_e( 'Escribe o código recibido para abrir a túa área persoal.', 'anpa-socios' ); ?></p>
				<label for="anpa-area-code"><?php esc_html_e( 'Código de 6 díxitos', 'anpa-socios' ); ?></label>
				<input id="anpa-area-code" type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required placeholder="123456">
				<button type="button" data-action="verify-code"><?php esc_html_e( 'Entrar', 'anpa-socios' ); ?></button>
				<button type="button" class="anpa-area-secondary" data-action="back-email"><?php esc_html_e( 'Cambiar email', 'anpa-socios' ); ?></button>
			</div>

			<div class="anpa-area-card" data-step="alta" hidden>
				<h2><?php esc_html_e( 'Completa a túa alta', 'anpa-socios' ); ?></h2>
				<p><?php esc_html_e( 'Se o email é válido, recibirás un código. Tras introducilo, pedirémosche os teus datos para completar a alta como socio/a.', 'anpa-socios' ); ?></p>
				<label for="anpa-area-email-alta"><?php esc_html_e( 'Email', 'anpa-socios' ); ?></label>
				<input id="anpa-area-email-alta" type="email" autocomplete="email" required placeholder="<?php esc_attr_e( 'nome@exemplo.com', 'anpa-socios' ); ?>">
				<button type="button" data-action="request-code-alta"><?php esc_html_e( 'Enviar código', 'anpa-socios' ); ?></button>
			</div>

			<div class="anpa-area-card" data-step="inactivo" hidden>
				<h2><?php esc_html_e( 'A túa solicitude de baixa está procesada', 'anpa-socios' ); ?></h2>
				<p><?php esc_html_e( 'Se queres volver a ser socio/a, podes solicitar a reactivación da túa conta. Un/unha administrador/a da ANPA deberá aprobala antes de poder acceder de novo.', 'anpa-socios' ); ?></p>
				<div class="anpa-area-actions">
					<button type="button" data-action="request-reactivar"><?php esc_html_e( 'Solicitar reactivación', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-area-secondary" data-action="back-email"><?php esc_html_e( 'Cambiar email', 'anpa-socios' ); ?></button>
				</div>
			</div>

			<!-- ── Panel / welcome dashboard (fase32): shown on entry, highlights extraescolares ── -->
			<div class="anpa-area-card" id="anpa-area-panel-inicio" data-step="panel" hidden>
				<h2 data-panel-saudo><?php esc_html_e( 'A túa área de socio/a', 'anpa-socios' ); ?></h2>
				<p class="anpa-area-muted"><?php esc_html_e( 'Un resumo da túa familia: o que está pendente e as cifras da ANPA.', 'anpa-socios' ); ?></p>
				<p class="anpa-area-baixa-status" data-panel-baixa hidden></p>
				<p class="anpa-area-required-warning" data-panel-banking-missing hidden></p>
				<?php if ( $extra_activo ) : ?>
				<div data-panel-avisos></div>
				<?php endif; ?>
				<?php // 1.130.0: short instructions, built from the tabs that are shown. ?>
				<div class="anpa-area-instrucions" data-panel-instrucions>
					<p><strong><?php esc_html_e( 'Que hai en cada pestana:', 'anpa-socios' ); ?></strong></p>
					<ul>
						<?php foreach ( ANPA_Socios_Area_Menu::instrucions( $menu_area ) as $anpa_ins ) : ?>
						<li><strong><?php echo esc_html( $anpa_ins['etiqueta'] ); ?></strong>: <?php echo esc_html( $anpa_ins['texto'] ); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
				<section class="anpa-area-panel-cifras" data-panel-cifras-section hidden>
					<h3><?php esc_html_e( 'A ANPA en cifras', 'anpa-socios' ); ?></h3>
					<div class="anpa-cifras" data-panel-cifras></div>
				</section>
			</div>

			<?php
			// 1.127.0: «Carné e colaboradores» — the card, the shops' offers and the link to the
			// directory, built by the Colaboradores module (only present while it is on).
			if ( isset( $seccions_modulos['carne'] ) ) :
				?>
			<div class="anpa-area-card" id="anpa-area-panel-carne" data-step="carne" hidden>
				<h2><?php esc_html_e( 'Carné e colaboradores', 'anpa-socios' ); ?></h2>
				<?php echo $seccions_modulos['carne']['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the module that builds it. ?>
			</div>
			<?php endif; ?>

			<!-- ── Profile step (fase8b: expanded with telefono, nif, email, proxenitor2, banking) ── -->
			<div class="anpa-area-card" id="anpa-area-panel-datos" data-step="profile" hidden>
				<h2><?php esc_html_e( 'Os teus datos', 'anpa-socios' ); ?></h2>
				<p class="anpa-area-muted" data-profile-help></p>
				<p><strong>Email:</strong> <span data-profile-email></span></p>
				<!-- Profile edit fields -->
				<label for="anpa-area-nome"><?php esc_html_e( 'Nome', 'anpa-socios' ); ?></label>
				<input id="anpa-area-nome" type="text" autocomplete="given-name" required>
				<span class="anpa-field-error" data-error="nome" hidden></span>
				<label for="anpa-area-apelidos"><?php esc_html_e( 'Apelidos', 'anpa-socios' ); ?></label>
				<input id="anpa-area-apelidos" type="text" autocomplete="family-name" required>
				<span class="anpa-field-error" data-error="apelidos" hidden></span>
				<label for="anpa-area-telefono"><?php esc_html_e( 'Teléfono', 'anpa-socios' ); ?></label>
				<input id="anpa-area-telefono" type="tel" autocomplete="tel">
				<span class="anpa-field-error" data-error="telefono" hidden></span>
				<label for="anpa-area-nif"><?php esc_html_e( 'NIF / NIE', 'anpa-socios' ); ?></label>
				<input id="anpa-area-nif" type="text" autocomplete="off" required>
				<span class="anpa-field-error" data-error="nif" hidden></span>
				<label for="anpa-area-email-edit"><?php esc_html_e( 'Correo electrónico', 'anpa-socios' ); ?></label>
				<input id="anpa-area-email-edit" type="email" autocomplete="email">
				<span class="anpa-field-error" data-error="email" hidden></span>
				<!-- 1.102.0: code sent to the new address before the email changes. -->
				<div data-email-codigo hidden>
					<label for="anpa-area-email-codigo"><?php esc_html_e( 'Código enviado ao novo correo', 'anpa-socios' ); ?></label>
					<input id="anpa-area-email-codigo" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6">
					<span class="anpa-field-error" data-error="email_codigo" hidden></span>
				</div>

				<!-- ── Segundo proxenitor / inline edit (fase 20) ── -->
				<div class="anpa-area-p2-inline" data-p2-inline hidden>
					<h3><?php esc_html_e( 'Segundo proxenitor / titor', 'anpa-socios' ); ?></h3>
					<!-- 1.129.0: the other parent has not confirmed the address yet. -->
					<div class="anpa-area-p2-pendente" data-p2-pendente hidden>
						<p class="anpa-area-warning"><strong><?php esc_html_e( 'Pendente de confirmar', 'anpa-socios' ); ?></strong> <?php esc_html_e( 'O outro proxenitor/titor aínda non confirmou o seu correo: ata que o faga non pode entrar nin recibe correos da asociación. Enviámoslle un correo cunha ligazón que caduca en 72 horas.', 'anpa-socios' ); ?></p>
						<button type="button" class="anpa-area-secondary" data-action="proxenitor2-reenviar"><?php esc_html_e( 'Reenviar confirmación', 'anpa-socios' ); ?></button>
					</div>
					<p class="anpa-area-muted"><?php esc_html_e( 'Se cambias estes datos, o outro proxenitor/titor recibirá un correo cos cambios feitos.', 'anpa-socios' ); ?></p>
					<p class="anpa-area-muted"><?php esc_html_e( 'Datos do outro proxenitor/titor da unidade familiar. O email é opcional; o NIF é obrigatorio.', 'anpa-socios' ); ?></p>
					<label for="anpa-area-p2-nome"><?php esc_html_e( 'Nome', 'anpa-socios' ); ?></label>
					<input id="anpa-area-p2-nome" type="text" autocomplete="off">
					<label for="anpa-area-p2-apelidos"><?php esc_html_e( 'Apelidos', 'anpa-socios' ); ?></label>
					<input id="anpa-area-p2-apelidos" type="text" autocomplete="off">
					<label for="anpa-area-p2-email"><?php esc_html_e( 'Email (opcional)', 'anpa-socios' ); ?></label>
					<input id="anpa-area-p2-email" type="email" autocomplete="off" placeholder="<?php esc_attr_e( 'Deixa baleiro se non quere recibir notificacións', 'anpa-socios' ); ?>">
					<span class="anpa-field-error" data-error="p2_email" hidden></span>
					<!-- 1.105.0: code sent to the other parent's new address before it is saved. -->
					<div data-p2-email-codigo hidden>
						<label for="anpa-area-p2-email-codigo"><?php esc_html_e( 'Código enviado ao correo do outro proxenitor/titor', 'anpa-socios' ); ?></label>
						<input id="anpa-area-p2-email-codigo" type="text" inputmode="numeric" autocomplete="off" maxlength="6">
						<span class="anpa-field-error" data-error="p2_email_codigo" hidden></span>
					</div>
					<label for="anpa-area-p2-nif"><?php esc_html_e( 'NIF / NIE', 'anpa-socios' ); ?></label>
					<input id="anpa-area-p2-nif" type="text" autocomplete="off">
					<label for="anpa-area-p2-telefono"><?php esc_html_e( 'Teléfono (opcional)', 'anpa-socios' ); ?></label>
					<input id="anpa-area-p2-telefono" type="tel" autocomplete="off" inputmode="numeric">
					<button type="button" class="anpa-area-secondary" data-action="proxenitor2-save"><?php esc_html_e( 'Gardar 2º proxenitor', 'anpa-socios' ); ?></button>
				</div>

				<p class="anpa-area-baixa-status" data-baixa-status hidden></p>
				<!-- Navegación entre seccións (fillos, extraescolares, pechar sesión) vive
				     agora na barra de navegación persistente. Aquí só quedan a acción
				     primaria (gardar) e as accións de conta. `toggle-banking` mantense
				     (oculto na barra) porque a entrada «Conta / IBAN» da nav actívao. -->
				<div class="anpa-area-actions">
					<button type="button" data-action="save-profile"><?php esc_html_e( 'Gardar cambios', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-area-secondary" data-action="toggle-proxenitor2"><?php esc_html_e( 'Engadir outro proxenitor/titor', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-area-secondary anpa-area-nav-proxy" data-action="toggle-banking" hidden aria-hidden="true" tabindex="-1"><?php esc_html_e( 'Modificación IBAN', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-area-secondary anpa-area-danger" data-action="request-baixa" data-baixa-btn hidden><?php esc_html_e( 'Solicitar baixa de socio/a', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-area-secondary" data-action="cancel-baixa" data-baixa-cancel-btn hidden><?php esc_html_e( 'Anular solicitude de baixa', 'anpa-socios' ); ?></button>
				</div>
			</div>

			<!-- ── Banking / Modificación do IBAN (fase 1.20.0; fase32: enfocado no IBAN) ── -->
			<div class="anpa-area-card" id="anpa-area-panel-conta" data-step="banking" hidden>
				<h2>Modificación do IBAN</h2>
				<p class="anpa-area-muted">Prefíllanse os datos gardados que non están cifrados. Por seguridade, o <strong>IBAN</strong> e o <strong>NIF/NIE do titular</strong> están cifrados e non se poden mostrar: para gardar os cambios debes reintroducilos. Amósase o valor actual enmascarado como referencia.</p>
				<p class="anpa-area-required-warning" data-banking-missing hidden></p>
				<label for="anpa-bank-titular-nome">Nome do titular</label>
				<input id="anpa-bank-titular-nome" type="text" required>
				<span class="anpa-field-error" data-error="titular_nome" hidden></span>
				<label for="anpa-bank-titular-apelidos">Apelidos do titular</label>
				<input id="anpa-bank-titular-apelidos" type="text" required>
				<span class="anpa-field-error" data-error="titular_apelidos" hidden></span>
				<label for="anpa-bank-titular-nif">NIF / NIE do titular</label>
				<input id="anpa-bank-titular-nif" type="text" autocomplete="off" required>
				<span class="anpa-field-error" data-error="titular_nif" hidden></span>
				<small class="anpa-area-muted" data-nif-mask hidden></small>
				<label for="anpa-bank-iban">IBAN</label>
				<input id="anpa-bank-iban" type="text" autocomplete="off" placeholder="ES00 0000 0000 0000 0000 0000">
				<span class="anpa-field-error" data-error="iban" hidden></span>
				<small class="anpa-area-muted" id="anpa-bank-iban-mask" data-iban-mask></small>
				<label for="anpa-bank-entidade">Entidade bancaria</label>
				<input id="anpa-bank-entidade" type="text" required>
				<span class="anpa-field-error" data-error="entidade_bancaria" hidden></span>
				<label for="anpa-bank-enderezo">Enderezo</label>
				<input id="anpa-bank-enderezo" type="text" required>
				<span class="anpa-field-error" data-error="enderezo" hidden></span>
				<label for="anpa-bank-poboacion">Poboación</label>
				<input id="anpa-bank-poboacion" type="text" autocomplete="address-level2" required value="<?php echo esc_attr( ANPA_Socios_Config::default_town() ); ?>">
				<span class="anpa-field-error" data-error="poboacion" hidden></span>
				<label for="anpa-bank-cp">Código postal</label>
				<input id="anpa-bank-cp" type="text" inputmode="numeric" maxlength="5" required>
				<span class="anpa-field-error" data-error="codigo_postal" hidden></span>
				<label class="anpa-admin-check">
					<input type="checkbox" id="anpa-bank-autorizacion" required>
					Autorizo a ANPA a domiciliar os recibos das cotas
				</label>
				<span class="anpa-field-error" data-error="autorizacion" hidden></span>
				<div class="anpa-area-actions">
					<button type="button" data-action="save-banking">Gardar cambios</button>
				</div>
			</div>

			<div class="anpa-area-card" id="anpa-area-panel-fillos" data-step="fillos" hidden>
				<h2><?php esc_html_e( 'Os teus fillos e fillas', 'anpa-socios' ); ?></h2>
				<p class="anpa-area-muted"><?php esc_html_e( 'Engade, edita ou da de baixa os datos básicos dos teus fillos/as. Só ti podes ver e xestionar os teus.', 'anpa-socios' ); ?></p>
				<div data-fillos-list></div>
				<h3 data-fillos-form-title><?php esc_html_e( 'Engadir fillo/a', 'anpa-socios' ); ?></h3>
				<input type="hidden" data-fillo-edit-id value="">
				<label for="anpa-fillo-nome"><?php esc_html_e( 'Nome', 'anpa-socios' ); ?></label>
				<input id="anpa-fillo-nome" type="text" autocomplete="off" required>
				<label for="anpa-fillo-apelidos"><?php esc_html_e( 'Apelidos', 'anpa-socios' ); ?></label>
				<input id="anpa-fillo-apelidos" type="text" autocomplete="off" required>
				<label for="anpa-fillo-data"><?php esc_html_e( 'Data de nacemento', 'anpa-socios' ); ?></label>
				<input id="anpa-fillo-data" type="date" required>
				<label for="anpa-fillo-curso"><?php esc_html_e( 'Curso', 'anpa-socios' ); ?></label>
				<select id="anpa-fillo-curso" required>
					<option value=""><?php esc_html_e( '-- Selecciona --', 'anpa-socios' ); ?></option>
				</select>
				<label for="anpa-fillo-aula"><?php esc_html_e( 'Grupo', 'anpa-socios' ); ?></label>
				<select id="anpa-fillo-aula" required>
					<option value=""><?php esc_html_e( '-- Selecciona --', 'anpa-socios' ); ?></option>
				</select>
				<div class="anpa-area-actions">
					<button type="button" data-action="save-fillo"><?php esc_html_e( 'Gardar fillo/a', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-area-secondary" data-action="cancel-fillo-edit" hidden><?php esc_html_e( 'Cancelar edición', 'anpa-socios' ); ?></button>
				</div>
			</div>

			<?php if ( $extra_activo ) : // 1.127.0: no Extraescolares panel while the module is off. ?>
			<div class="anpa-area-card" id="anpa-area-panel-extraescolares" data-step="extraescolares" hidden>
				<h2><?php esc_html_e( 'Actividades extraescolares', 'anpa-socios' ); ?></h2>
				<p class="anpa-area-muted"><?php esc_html_e( 'Anota os teus fillos/as nas actividades dispoñibles. Se un grupo está completo, entrarán na lista de espera e avisarémosvos por correo se queda praza.', 'anpa-socios' ); ?></p>
				<?php // 1.130.0: three sub-tabs (second AnpaPestanas bar); each loads its data when first opened. ?>
				<nav class="anpa-pestanas anpa-pestanas--sub" data-extra-tabs aria-label="<?php esc_attr_e( 'Seccións de Extraescolares', 'anpa-socios' ); ?>">
					<button type="button" class="anpa-pestana" id="anpa-area-subtab-minas" data-subtab="minas" aria-controls="anpa-area-subpanel-minas"><?php esc_html_e( 'As miñas actividades', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-pestana" id="anpa-area-subtab-prazas" data-subtab="prazas" aria-controls="anpa-area-subpanel-prazas"><?php esc_html_e( 'Actividades e prazas', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-pestana" id="anpa-area-subtab-apuntarse" data-subtab="apuntarse" aria-controls="anpa-area-subpanel-apuntarse"><?php esc_html_e( 'Apuntarse', 'anpa-socios' ); ?></button>
				</nav>
				<div id="anpa-area-subpanel-minas" data-extra-subpanel="minas">
					<div data-extra-matriculas></div>
				</div>
				<div id="anpa-area-subpanel-prazas" data-extra-subpanel="prazas" hidden>
					<div class="anpa-cifras anpa-area-panel-ocupacion" data-extra-prazas></div>
				</div>
				<div id="anpa-area-subpanel-apuntarse" data-extra-subpanel="apuntarse" hidden>
					<div data-extra-enrol></div>
				</div>
			</div>
			<?php endif; ?>

			<div class="anpa-area-card" data-step="empresa" hidden>
				<h2 data-empresa-titulo><?php esc_html_e( 'Panel da empresa', 'anpa-socios' ); ?></h2>
				<p class="anpa-area-muted" data-empresa-descricion><?php esc_html_e( 'Datos da empresa, actividades ofertadas e alumnado matriculado no curso actual. Para cambiar os datos da empresa, escribe á directiva da ANPA.', 'anpa-socios' ); ?></p>
				<?php // 1.60.0: trimester + enrolment window, so the reader knows whether the list below can still change. ?>
				<div class="anpa-empresa-aviso" data-empresa-aviso-matriculas role="status" hidden>
					<strong data-empresa-aviso-titulo></strong>
					<span data-empresa-aviso-texto></span>
				</div>
				<?php // Downloads first: the buttons must be visible as soon as the panel opens, before the (long) pupils list. ?>
				<div class="anpa-area-actions anpa-empresa-toolbar">
					<?php // 1.74.0: spreadsheet first (canteen); CSV stays as the secondary format. ?>
					<button type="button" data-action="empresa-export-ods-comedor" hidden><?php esc_html_e( 'Descargar listado completo (.ods)', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-area-secondary" data-action="empresa-export" data-ambito="activos"><?php esc_html_e( 'CSV: alumnado que asiste agora', 'anpa-socios' ); ?></button>
					<button type="button" class="anpa-area-secondary" data-action="empresa-export" data-ambito="todos"><?php esc_html_e( 'CSV: listado completo', 'anpa-socios' ); ?></button>
				</div>
				<p class="anpa-area-muted" data-empresa-ods-axuda><?php esc_html_e( 'A folla de cálculo (.ods, ábrese con Excel, LibreOffice ou Google Sheets) descárgase por actividade no apartado «Actividades ofertadas», máis abaixo.', 'anpa-socios' ); ?></p>
				<details class="anpa-empresa-csv-guia">
					<summary><?php esc_html_e( 'Que significa cada columna do CSV?', 'anpa-socios' ); ?></summary>
					<dl>
						<?php foreach ( ANPA_Socios_Listado_Empresa::guia_csv( true ) as $anpa_col => $anpa_desc ) : ?>
							<dt><code><?php echo esc_html( $anpa_col ); ?></code></dt><dd><?php echo esc_html( $anpa_desc ); ?><?php echo 'empresa_nome' === $anpa_col ? ' ' . esc_html__( '(só no listado do comedor)', 'anpa-socios' ) : ''; ?></dd>
						<?php endforeach; ?>
					</dl>
				</details>
				<dl class="anpa-empresa-datos">
					<dt><?php esc_html_e( 'Empresa', 'anpa-socios' ); ?></dt><dd data-empresa-nome></dd>
					<dt><?php esc_html_e( 'Email', 'anpa-socios' ); ?></dt><dd data-empresa-email></dd>
					<dt data-empresa-so-empresa><?php esc_html_e( 'Responsable', 'anpa-socios' ); ?></dt><dd data-empresa-so-empresa data-empresa-responsable></dd>
					<dt data-empresa-so-empresa><?php esc_html_e( 'Teléfono', 'anpa-socios' ); ?></dt><dd data-empresa-so-empresa data-empresa-telefono></dd>
					<dt data-empresa-so-empresa><?php esc_html_e( 'Web', 'anpa-socios' ); ?></dt><dd data-empresa-so-empresa data-empresa-web></dd>
					<dt><?php esc_html_e( 'Curso escolar', 'anpa-socios' ); ?></dt><dd data-empresa-curso></dd>
				</dl>
				<h3><?php esc_html_e( 'Alumnado matriculado e baixas', 'anpa-socios' ); ?></h3>
				<p class="anpa-area-muted" data-empresa-totais></p>
				<div data-empresa-alumnos></div>
				<?php // The offer comes after the pupils list: the canteen staff and the companies come here for the enrolments. ?>
				<h3><?php esc_html_e( 'Actividades ofertadas', 'anpa-socios' ); ?></h3>
				<div data-empresa-actividades></div>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Enqueues assets only for pages containing [anpa_socios_area_persoal].
	 *
	 * @since  1.1.0
	 * @return void
	 */
	public static function enqueue_assets(): void {
		if ( ! is_singular() ) {
			return;
		}

		global $post;
		if ( ! ( $post instanceof WP_Post ) || ! has_shortcode( (string) $post->post_content, 'anpa_socios_area_persoal' ) ) {
			return;
		}

		$js_path     = ANPA_SOCIOS_PLUGIN_DIR . 'assets/js/area.js';
		$css_path    = ANPA_SOCIOS_PLUGIN_DIR . 'assets/css/area.css';
		$js_version  = file_exists( $js_path ) ? (int) filemtime( $js_path ) : ANPA_SOCIOS_VERSION;
		$css_version = file_exists( $css_path ) ? (int) filemtime( $css_path ) : ANPA_SOCIOS_VERSION;

		wp_enqueue_script(
			'anpa-socios-area',
			plugins_url( 'assets/js/area.js', ANPA_SOCIOS_PLUGIN_FILE ),
			self::area_script_deps(),
			$js_version,
			true
		);
		wp_set_script_translations( 'anpa-socios-area', 'anpa-socios', ANPA_SOCIOS_PLUGIN_DIR . 'languages' );

		wp_enqueue_style(
			'anpa-socios-area',
			plugins_url( 'assets/css/area.css', ANPA_SOCIOS_PLUGIN_FILE ),
			array( ANPA_Socios_Assets::base_style() ),
			$css_version
		);
		// 1.130.0: cifras.css and the details window (extraescolares.js/css) load on first use
		// (render_shell data-lazy-* attributes); the pupils-list helpers too (empresa panel only).
	}

	/**
	 * The dependency list for area.js.
	 *
	 * 1.130.0: the pure list helpers of the company/canteen panel (admin-table.js: sort;
	 * anpa-utils.js: search filter) are no longer dependencies: only a company login uses
	 * them, so area.js loads them when that panel opens (data-lazy-empresa-* attributes).
	 *
	 * @since  1.59.0
	 * @return array<string>
	 */
	public static function area_script_deps(): array {
		// 1.112.0: the scripts the modules' panels need (the member card draws a QR
		// with the vendored generator; its module also enqueues its styles).
		$deps = array( 'wp-i18n', ANPA_Socios_Assets::tabs_script() );
		// 1.137.0: the in-page confirmation dialog (anpa-confirmar.js).
		$deps[] = ANPA_Socios_Assets::confirmar_script();
		foreach ( self::seccions_modulos() as $seccion ) {
			foreach ( $seccion['scripts'] as $handle ) {
				if ( ! in_array( $handle, $deps, true ) ) {
					$deps[] = $handle;
				}
			}
		}
		return $deps;
	}

	/**
	 * 1.112.0: the panels the modules that are on add to the members' area,
	 * through the `anpa_socios_area_seccions` filter, once per request. Each:
	 * id => array( 'atributos' => data-* attributes for area.js, 'scripts' =>
	 * script handles, 'html' => the panel, escaped by the module ).
	 *
	 * @return array<string,array{atributos:array<string,string>,scripts:array<int,string>,html:string}>
	 */
	private static function seccions_modulos(): array {
		static $cache = null;
		if ( null !== $cache ) {
			return $cache;
		}
		/**
		 * Panels of the modules in the members' area.
		 *
		 * @param array $seccions Panels by id.
		 */
		$filtradas = apply_filters( 'anpa_socios_area_seccions', array() );
		$cache     = array();
		foreach ( is_array( $filtradas ) ? $filtradas : array() as $id => $s ) {
			if ( ! is_string( $id ) || '' === $id || sanitize_key( $id ) !== $id || ! is_array( $s ) ) {
				continue;
			}
			$atributos = array();
			foreach ( isset( $s['atributos'] ) && is_array( $s['atributos'] ) ? $s['atributos'] : array() as $k => $v ) {
				if ( is_string( $k ) && 1 === preg_match( '/^data-[a-z0-9-]{1,60}$/', $k ) && is_scalar( $v ) ) {
					$atributos[ $k ] = (string) $v;
				}
			}
			$cache[ $id ] = array(
				'atributos' => $atributos,
				'scripts'   => array_values( array_filter( isset( $s['scripts'] ) && is_array( $s['scripts'] ) ? $s['scripts'] : array(), static function ( $h ) { return is_string( $h ) && '' !== $h; } ) ),
				'html'      => isset( $s['html'] ) && is_string( $s['html'] ) ? $s['html'] : '',
			);
		}

		return $cache;
	}

	/**
	 * 1.112.0: the data-* attributes of the modules' panels for #anpa-area.
	 *
	 * @param  array<string,array{atributos:array<string,string>}> $seccions seccions_modulos().
	 * @return string Escaped attributes.
	 */
	private static function atributos_modulos( array $seccions ): string {
		$out = '';
		foreach ( $seccions as $s ) {
			foreach ( $s['atributos'] as $k => $v ) {
				$out .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
			}
		}

		return $out;
	}

	/**
	 * Returns the estrutura data for the current curso_escolar.
	 *
	 * @since  1.28.0
	 * @return array{niveis:array,aulas:array}
	 */
	private static function get_estrutura_data(): array {
		$curso_escolar = ANPA_Socios_Curso_Activo::get();
		if ( null === $curso_escolar ) {
			return array( 'niveis' => array(), 'aulas' => array() );
		}
		$niveis = ANPA_Socios_DB::get_niveis_for_curso( $curso_escolar );
		$nivel_ids = array();
		foreach ( $niveis as $n ) {
			$nivel_ids[] = (int) $n['id'];
		}
		$aulas = ANPA_Socios_DB::get_aulas_for_niveis( $nivel_ids );
		return array( 'niveis' => $niveis, 'aulas' => $aulas );
	}
}
