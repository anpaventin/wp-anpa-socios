<?php
/**
 * 1.112.0 (menu phase 2): the module registry of the core.
 *
 * The members («socios») are the core; Extraescolares and Colaboradores are
 * modules. A module registers itself with a definition (see rexistrar()) from
 * the `anpa_socios_modulos_rexistrar` action, which iniciar() fires once the
 * plugin files are loaded: the core never names a module's classes.
 *
 * - The switches live in ONE place, Axustes xerais → Módulos (render_tab(),
 *   handle_cambiar()). cambiar() asks the module whether it can be turned
 *   off, stores its option, runs its ao_acender / ao_apagar, writes the audit
 *   log and fires `anpa_socios_modulo_cambiado`.
 * - A module that is off has no menu entry; an old URL of one of its pages
 *   shows a neutral message (paxinas_apagadas()), and its public shortcodes
 *   use aviso_publico(). Its data are kept.
 * - The settings catalogue (catalogo_xeral() plus each module's `axustes`)
 *   and the wizard state feed the setup wizard (1.113.0,
 *   ANPA_Socios_Asistente_Page): pasos_asistente(), estado_asistente(),
 *   debe_amosarse_asistente() and aplicar_entrada().
 *
 * The pure rules are in ANPA_Socios_Modulos_Regras and ANPA_Socios_Asistente.
 *
 * @since   1.112.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module registry, the «Módulos» tab and the settings catalogue.
 *
 * @since 1.112.0
 */
final class ANPA_Socios_Modulos {

	const CAP = 'manage_options';

	/** Action the modules register themselves on. */
	const HOOK_REXISTRAR = 'anpa_socios_modulos_rexistrar';

	/** admin-post action of the switch (nonce: ACCION . '_' . id). */
	const ACCION = 'anpa_socios_modulo';

	/** Tab of Axustes xerais. */
	const TAB = 'modulos';

	/** admin_menu priority of the neutral pages (after the modules' own entries at 30). */
	const MENU_PRIORITY = 35;

	/**
	 * Normalised definitions by id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private static $defs = array();

	/** @var bool */
	private static $iniciado = false;

	/**
	 * Lets the modules register themselves and wires the core side. Called
	 * once from the main plugin file, after every file is loaded.
	 *
	 * @return void
	 */
	public static function iniciar(): void {
		if ( self::$iniciado ) {
			return;
		}
		self::$iniciado = true;
		/**
		 * Modules register here with ANPA_Socios_Modulos::rexistrar() and hook
		 * the rest of their code.
		 */
		do_action( self::HOOK_REXISTRAR );
		add_action( 'admin_menu', array( __CLASS__, 'paxinas_apagadas' ), self::MENU_PRIORITY );
		add_action( 'admin_post_' . self::ACCION, array( __CLASS__, 'handle_cambiar' ) );
	}

	/**
	 * Plugin activation: the modules hook `anpa_socios_activar_plugin`.
	 *
	 * @return void
	 */
	public static function ao_activar_plugin(): void {
		do_action( 'anpa_socios_activar_plugin' );
	}

	/**
	 * Plugin deactivation: the modules hook `anpa_socios_desactivar_plugin`
	 * (and remove their scheduled events).
	 *
	 * @return void
	 */
	public static function ao_desactivar_plugin(): void {
		do_action( 'anpa_socios_desactivar_plugin' );
	}

	// ── Registry ───────────────────────────────────────────────────────

	/**
	 * Registers a module. Keys of $def: nome, descricion (plain Galician for
	 * the junta), orde, opcion_activo ('' = always on, no switch),
	 * por_defecto, recomendado (array( 'valor' => bool, 'motivo' => string )),
	 * pode_apagarse (callable → true or the reason), ao_acender, ao_apagar,
	 * taboas, opcions (callables → arrays), menu (admin page slugs) and
	 * axustes (callable → the module's settings catalogue). An invalid
	 * definition is ignored (and reported to developers).
	 *
	 * @param  string              $id  Module id.
	 * @param  array<string,mixed> $def Definition.
	 * @return void
	 */
	public static function rexistrar( string $id, array $def ): void {
		$n = ANPA_Socios_Modulos_Regras::normalizar( $id, $def );
		if ( is_string( $n ) ) {
			if ( function_exists( '_doing_it_wrong' ) ) {
				_doing_it_wrong( __METHOD__, esc_html( 'Definición de módulo non válida (' . $id . '): ' . $n ), '1.112.0' );
			}
			return;
		}
		self::$defs[ $id ] = $n;
	}

	/**
	 * Every module, ordered.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function todos(): array {
		// With the texts as strings: for showing. The rules below read the
		// definitions as registered (bruta()), so nothing asks for a
		// translation while the plugin is still loading.
		return array_map( array( 'ANPA_Socios_Modulos_Regras', 'textos' ), ANPA_Socios_Modulos_Regras::ordenar( self::$defs ) );
	}

	/**
	 * The definition as registered (its texts may still be callables).
	 *
	 * @param  string $id Module id.
	 * @return array<string,mixed>|null
	 */
	private static function bruta( string $id ): ?array {
		return self::$defs[ $id ] ?? null;
	}

	/**
	 * @param  string $id Module id.
	 * @return array<string,mixed>|null
	 */
	public static function definicion( string $id ): ?array {
		return isset( self::$defs[ $id ] ) ? ANPA_Socios_Modulos_Regras::textos( self::$defs[ $id ] ) : null;
	}

	/**
	 * Whether a module is on (a module that is not registered is not).
	 *
	 * @param  string $id Module id.
	 * @return bool
	 */
	public static function activo( string $id ): bool {
		$def = self::bruta( $id );
		if ( null === $def ) {
			return false;
		}
		if ( ! ANPA_Socios_Modulos_Regras::ten_interruptor( $def ) ) {
			return true;
		}

		return ANPA_Socios_Modulos_Regras::activo( $def, get_option( (string) $def['opcion_activo'], null ) );
	}

	/**
	 * Turns a module on or off. Turning on runs ao_acender before the option
	 * is stored (its tables and events exist when the module starts working);
	 * turning off stores the option first and then runs ao_apagar. Nothing
	 * is done when the module is already as asked.
	 *
	 * @param  string $id  Module id.
	 * @param  bool   $on  On.
	 * @param  string $por Admin email (audit actor).
	 * @return true|WP_Error
	 */
	public static function cambiar( string $id, bool $on, string $por ) {
		$def = self::definicion( $id );
		if ( null === $def ) {
			return new WP_Error( 'anpa_modulo_desconecido', __( 'Ese módulo non existe.', 'anpa-socios' ) );
		}
		$actual = self::activo( $id );
		$pode   = true;
		if ( ( ! $on || ! ANPA_Socios_Modulos_Regras::ten_interruptor( $def ) ) && is_callable( $def['pode_apagarse'] ) ) {
			$pode = call_user_func( $def['pode_apagarse'] );
		}
		$cambio = ANPA_Socios_Modulos_Regras::cambio( $def, $actual, $on, $pode );
		if ( ANPA_Socios_Modulos_Regras::XA === $cambio ) {
			return true;
		}
		if ( ANPA_Socios_Modulos_Regras::CAMBIAR !== $cambio ) {
			return new WP_Error( 'anpa_modulo_non', $cambio );
		}
		$opcion = (string) $def['opcion_activo'];
		try {
			if ( $on ) {
				if ( is_callable( $def['ao_acender'] ) ) {
					call_user_func( $def['ao_acender'] );
				}
				update_option( $opcion, '1', false );
			} else {
				update_option( $opcion, '0', false );
				if ( is_callable( $def['ao_apagar'] ) ) {
					call_user_func( $def['ao_apagar'] );
				}
			}
		} catch ( Throwable $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[anpa-socios] module switch failed (' . $id . '): ' . $e->getMessage() );
			return new WP_Error( 'anpa_modulo_erro', __( 'Non se puido completar o cambio. Volve tentalo e, se segue sen funcionar, avisa a quen mantén a web.', 'anpa-socios' ) );
		}
		// The switch really is stored: otherwise nothing is recorded nor announced.
		if ( ( $on ? '1' : '0' ) !== (string) get_option( $opcion, '' ) ) {
			return new WP_Error( 'anpa_modulo_erro', __( 'Non se puido completar o cambio. Volve tentalo e, se segue sen funcionar, avisa a quen mantén a web.', 'anpa-socios' ) );
		}
		if ( class_exists( 'ANPA_Socios_Admin_Shared' ) ) {
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'modulo', $id, $on ? 'modulo_activado' : 'modulo_apagado' );
		}
		/**
		 * A module was turned on or off.
		 *
		 * @param string $id Module id.
		 * @param bool   $on Whether it is on now.
		 */
		do_action( 'anpa_socios_modulo_cambiado', $id, $on );

		return true;
	}

	/**
	 * Tables of every module (for backup / wipe / uninstall listings).
	 *
	 * @return array<string,array{taboas:array<int,string>,opcions:array<int,string>}>
	 */
	public static function inventario(): array {
		$out = array();
		foreach ( self::todos() as $id => $def ) {
			$out[ $id ] = array(
				'taboas'  => self::lista( $def['taboas'] ),
				'opcions' => self::lista( $def['opcions'] ),
			);
		}

		return $out;
	}

	/**
	 * Strings returned by a callable (empty when it is not one).
	 *
	 * @param  mixed $f Callable or null.
	 * @return array<int,string>
	 */
	private static function lista( $f ): array {
		$r = is_callable( $f ) ? call_user_func( $f ) : array();

		return array_values( array_filter( is_array( $r ) ? $r : array(), 'is_string' ) );
	}

	// ── A module that is off ───────────────────────────────────────────

	/**
	 * The short neutral message of a public shortcode of a module that is off.
	 *
	 * @return string Escaped HTML.
	 */
	public static function aviso_publico(): string {
		return '<p class="anpa-modulo-apagado">' . esc_html__( 'Esta sección non está dispoñible agora.', 'anpa-socios' ) . '</p>';
	}

	/**
	 * URL of Axustes xerais → Módulos.
	 *
	 * @return string Unescaped URL.
	 */
	public static function url_modulos(): string {
		return add_query_arg( 'tab', self::TAB, admin_url( 'admin.php?page=' . ANPA_Socios_Admin_Nav::paxina_slug( 'settings' ) ) );
	}

	/**
	 * admin_menu: the pages of every module that is off stay reachable by their
	 * old URL (out of the menu) and show the neutral message instead of
	 * WordPress's «not allowed».
	 *
	 * @return void
	 */
	public static function paxinas_apagadas(): void {
		$algunha = false;
		foreach ( self::todos() as $id => $def ) {
			if ( self::activo( (string) $id ) ) {
				continue;
			}
			foreach ( $def['menu'] as $slug ) {
				add_submenu_page( ANPA_Socios_Admin_Settings::OVERVIEW_SLUG, esc_html( (string) $def['nome'] ), esc_html( (string) $def['nome'] ), self::CAP, $slug, array( __CLASS__, 'render_apagado' ) );
				ANPA_Socios_Admin_Settings::ocultar_do_menu( $slug );
				$algunha = true;
			}
		}
		if ( $algunha ) {
			add_filter( 'parent_file', array( __CLASS__, 'menu_pai_apagado' ) );
			add_filter( 'submenu_file', array( __CLASS__, 'menu_fillo_apagado' ) );
		}
	}

	/**
	 * The module that is off whose page is being opened, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	private static function modulo_da_paxina(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( '' === $page ) {
			return null;
		}
		foreach ( self::todos() as $id => $def ) {
			if ( in_array( $page, $def['menu'], true ) && ! self::activo( (string) $id ) ) {
				return $def;
			}
		}

		return null;
	}

	/**
	 * On the neutral page the plugin's menu stays open and the page has a
	 * title (WordPress finds none for a page out of the menu).
	 *
	 * @param  mixed $parent_file Parent menu slug.
	 * @return mixed
	 */
	public static function menu_pai_apagado( $parent_file ) {
		$def = self::modulo_da_paxina();
		if ( null === $def ) {
			return $parent_file;
		}
		global $title;
		if ( empty( $title ) ) {
			$title = (string) $def['nome']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the page has no menu entry to take it from.
		}

		return ANPA_Socios_Admin_Settings::pai_real();
	}

	/**
	 * On the neutral page «Axustes xerais» is the highlighted entry.
	 *
	 * @param  mixed $submenu_file Submenu slug.
	 * @return mixed
	 */
	public static function menu_fillo_apagado( $submenu_file ) {
		return null !== self::modulo_da_paxina() ? ANPA_Socios_Admin_Nav::paxina_slug( 'settings' ) : $submenu_file;
	}

	/**
	 * The neutral page of a module that is off.
	 *
	 * @return void
	 */
	public static function render_apagado(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		$def  = self::modulo_da_paxina();
		$nome = null !== $def ? (string) $def['nome'] : __( 'Módulo', 'anpa-socios' );
		echo '<div class="wrap anpa-cfg"><h1>' . esc_html( $nome ) . '</h1>';
		echo '<div class="notice notice-warning inline anpa-ui-w-860"><p>' . esc_html__( 'Este módulo está apagado. Pódese activar en Axustes xerais → Módulos.', 'anpa-socios' ) . '</p></div>';
		echo '<p><a class="button button-primary" href="' . esc_url( self::url_modulos() ) . '">' . esc_html__( 'Ir a Axustes xerais → Módulos', 'anpa-socios' ) . '</a></p>';
		echo '</div>';
	}

	// ── Axustes xerais → Módulos ───────────────────────────────────────

	/**
	 * admin-post: turns one module on or off (capability + nonce of that
	 * module), back to the tab with a notice key.
	 *
	 * @return void
	 */
	public static function handle_cambiar(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		$id = isset( $_POST['modulo'] ) && is_string( $_POST['modulo'] ) ? sanitize_key( wp_unslash( $_POST['modulo'] ) ) : '';
		check_admin_referer( self::ACCION . '_' . $id );
		$on  = isset( $_POST['on'] ) && '1' === (string) wp_unslash( $_POST['on'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to a literal.
		$u   = wp_get_current_user();
		$por = ( $u instanceof WP_User ) ? (string) $u->user_email : '';
		$r   = self::cambiar( $id, $on, $por );
		if ( is_wp_error( $r ) ) {
			$msg = 'anpa_modulo_non' === $r->get_error_code() ? 'modulo_non_cambia' : 'modulo_erro';
		} else {
			$msg = $on ? 'modulo_activado' : 'modulo_apagado';
		}
		$args = array( 'anpa_msg' => $msg );
		if ( null !== self::definicion( $id ) ) {
			$args['modulo'] = $id;
		}
		wp_safe_redirect( add_query_arg( $args, self::url_modulos() ) );
		exit;
	}

	/**
	 * Axustes xerais → Módulos: one card per module with its state, the
	 * recommendation and, for a module with a switch, one button.
	 *
	 * @return void
	 */
	public static function render_tab(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$post = admin_url( 'admin-post.php' );
		echo '<section class="anpa-ui-card"><h2>' . esc_html__( 'Módulos', 'anpa-socios' ) . '</h2><div class="anpa-ui-card__body">';
		echo '<p class="description anpa-ui-w-860">' . esc_html__( 'Os socios e socias son a base do plugin. Cada módulo engade unha parte que a asociación pode usar ou non. Un módulo apagado desaparece do menú e das páxinas da web, pero os seus datos consérvanse: se se activa de novo, está todo como estaba.', 'anpa-socios' ) . '</p>';
		// 1.113.0: the setup wizard goes through the modules too.
		echo '<p>' . esc_html__( 'O asistente de configuración repasa os módulos e os axustes de cada un, paso a paso.', 'anpa-socios' ) . ' <a class="button" href="' . esc_url( ANPA_Socios_Asistente_Page::url() ) . '">' . esc_html__( 'Lanzar o asistente', 'anpa-socios' ) . '</a></p>';
		echo '</div></section>';
		echo '<div class="anpa-modulos">';
		foreach ( self::todos() as $id => $def ) {
			self::render_tarxeta( (string) $id, $def, $post );
		}
		echo '</div>';
	}

	/**
	 * One module card.
	 *
	 * @param  string              $id   Module id.
	 * @param  array<string,mixed> $def  Normalised definition.
	 * @param  string              $post Unescaped admin-post URL.
	 * @return void
	 */
	private static function render_tarxeta( string $id, array $def, string $post ): void {
		$activo = self::activo( $id );
		$estado = ANPA_Socios_Modulos_Regras::estado( $def, $activo );
		$textos = array(
			ANPA_Socios_Modulos_Regras::SEMPRE  => __( 'Sempre activo', 'anpa-socios' ),
			ANPA_Socios_Modulos_Regras::ACTIVO  => __( 'Activo', 'anpa-socios' ),
			ANPA_Socios_Modulos_Regras::APAGADO => __( 'Apagado', 'anpa-socios' ),
		);
		// 1.136.0: the state is a badge (on = ok, off = neutral), the text is the same.
		$insignias = array(
			ANPA_Socios_Modulos_Regras::SEMPRE  => 'ok',
			ANPA_Socios_Modulos_Regras::ACTIVO  => 'ok',
			ANPA_Socios_Modulos_Regras::APAGADO => 'neutral',
		);
		$pode = true;
		if ( ( $activo || ANPA_Socios_Modulos_Regras::SEMPRE === $estado ) && is_callable( $def['pode_apagarse'] ) ) {
			$pode = call_user_func( $def['pode_apagarse'] );
		}

		echo '<section class="anpa-ui-card anpa-modulo" id="modulo-' . esc_attr( $id ) . '">';
		echo '<h2>' . esc_html( (string) $def['nome'] ) . ' <span class="anpa-ui-badge anpa-ui-badge--' . esc_attr( $insignias[ $estado ] ) . '">' . esc_html( $textos[ $estado ] ) . '</span></h2><div class="anpa-ui-card__body">';
		echo '<p>' . esc_html( (string) $def['descricion'] ) . '</p>';
		$rec = $def['recomendado'];
		echo '<p><strong>' . esc_html__( 'Recomendación:', 'anpa-socios' ) . '</strong> '
			. esc_html( $rec['valor'] ? __( 'telo activado.', 'anpa-socios' ) : __( 'deixalo apagado polo de agora.', 'anpa-socios' ) )
			. ( '' !== $rec['motivo'] ? ' ' . esc_html( $rec['motivo'] ) : '' ) . '</p>';

		if ( ANPA_Socios_Modulos_Regras::SEMPRE === $estado ) {
			if ( is_string( $pode ) && '' !== trim( $pode ) ) {
				echo '<p class="description">' . esc_html( $pode ) . '</p>';
			}
		} elseif ( $activo && true !== $pode ) {
			echo '<p class="description"><strong>' . esc_html__( 'Agora non se pode apagar:', 'anpa-socios' ) . '</strong> ' . esc_html( is_string( $pode ) ? $pode : '' ) . '</p>';
		} else {
			$confirmar = $activo
				/* translators: %s: module name */
				? sprintf( __( 'Apagar %s? Desaparece do menú e das páxinas da web; os datos consérvanse.', 'anpa-socios' ), (string) $def['nome'] )
				: '';
			echo '<form method="post" action="' . esc_url( $post ) . '"' . ( '' !== $confirmar ? ' data-anpa-confirmar="' . esc_attr( $confirmar ) . '" data-anpa-confirmar-accion="' . esc_attr__( 'Apagar', 'anpa-socios' ) . '" data-anpa-confirmar-titulo="' . esc_attr( sprintf( /* translators: %s: module name */ __( 'Apagar %s?', 'anpa-socios' ), (string) $def['nome'] ) ) . '" data-anpa-confirmar-perigo="1"' : '' ) . '>';
			echo '<input type="hidden" name="action" value="' . esc_attr( self::ACCION ) . '">';
			echo '<input type="hidden" name="modulo" value="' . esc_attr( $id ) . '">';
			echo '<input type="hidden" name="on" value="' . ( $activo ? '0' : '1' ) . '">';
			wp_nonce_field( self::ACCION . '_' . $id );
			/* translators: %s: module name */
			submit_button( sprintf( $activo ? __( 'Apagar %s', 'anpa-socios' ) : __( 'Activar %s', 'anpa-socios' ), (string) $def['nome'] ), $activo ? 'secondary' : 'primary', 'submit', false );
			echo '</form>';
		}
		if ( $activo && array() !== $def['menu'] ) {
			echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . $def['menu'][0] ) ) . '">' . esc_html(
				/* translators: %s: module name */
				sprintf( __( 'Ir a %s', 'anpa-socios' ), (string) $def['nome'] )
			) . '</a></p>';
		}
		echo '</div></section>';
	}

	/**
	 * Notices of the tab, for ANPA_Socios_Admin_Settings::render_flash().
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function avisos(): array {
		return array(
			'modulo_activado'   => array( 'success', __( 'Módulo activado. Xa aparece no menú.', 'anpa-socios' ) ),
			'modulo_apagado'    => array( 'success', __( 'Módulo apagado. Os seus datos consérvanse.', 'anpa-socios' ) ),
			'modulo_non_cambia' => array( 'warning', __( 'Non se cambiou nada: ese módulo agora non se pode apagar (o motivo está na súa tarxeta).', 'anpa-socios' ) ),
			'modulo_erro'       => array( 'error', __( 'Non se puido completar o cambio. Volve tentalo e, se segue sen funcionar, avisa a quen mantén a web.', 'anpa-socios' ) ),
		);
	}

	// ── Settings catalogue and wizard state ────────────────────────────

	/**
	 * Current values of the plugin-wide settings, read through the getters.
	 *
	 * @return array<string,mixed>
	 */
	private static function valores_xerais(): array {
		return array(
			'association_name'                  => ANPA_Socios_Config::association_name(),
			// 1.118.0 (the contact email: only the saved one, '' = the root admin's).
			'contact_email'                     => (string) get_option( ANPA_Socios_Config::OPTION_CONTACT_EMAIL, '' ),
			// 1.120.0.
			'contact_phone'                     => ANPA_Socios_Config::contact_phone_text(),
			'association_address'               => ANPA_Socios_Config::association_address(),
			'association_nif'                   => ANPA_Socios_Config::association_nif(),
			'association_registry'              => ANPA_Socios_Config::association_registry(),
			'master_email'                      => ANPA_Socios_Config::master_email(),
			'menu_name'                         => (string) get_option( ANPA_Socios_Config::OPTION_MENU_NAME, '' ),
			'default_town'                      => ANPA_Socios_Config::default_town(),
			'landing_page_url'                  => ANPA_Socios_Admin_Settings::landing_page_url(),
			'require_approval'                  => ANPA_Socios_Config::require_approval(),
			'google_contacts_email'             => ANPA_Socios_Config::google_contacts_email(),
			'instrucions_url'                   => ANPA_Socios_Config::instrucions_url(),
			'email_signature'                   => ANPA_Socios_Config::email_signature(),
			// 1.114.0: only whether there is at least one role.
			'xunta_directiva'                   => array() !== ANPA_Socios_Xunta_Directiva_Page::cargos(),
			'avisos_xunta_gardados'             => is_array( get_option( ANPA_Socios_Config::OPTION_AVISOS_XUNTA, null ) ),
			// 1.113.0: only whether Telegram works, never the token nor the chat.
			'telegram_configurado'              => ANPA_Socios_Telegram_Xunta::configurado(),
			'clave_bancaria'                    => ANPA_Socios_Banking_Key::is_configured(),
			'meses_retencion_baixa'             => ANPA_Socios_Config::meses_retencion_baixa(),
			'meses_retencion_baixa_defecto'     => ANPA_Socios_Retencion::MESES_BAIXA,
			'meses_retencion_auditoria'         => ANPA_Socios_Config::meses_retencion_auditoria(),
			'meses_retencion_auditoria_defecto' => ANPA_Socios_Retencion::MESES_AUDITORIA,
			'use_prereleases'                   => ANPA_Socios_Config::use_prereleases(),
		);
	}

	/**
	 * Base of the admin URLs (what `onde` must start with).
	 *
	 * @return string
	 */
	private static function admin_base(): string {
		return admin_url( '' );
	}

	/**
	 * The plugin-wide settings catalogue.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function catalogo_xeral(): array {
		return ANPA_Socios_Asistente::limpar( ANPA_Socios_Asistente::catalogo_xeral( self::valores_xerais(), 'admin_url' ), self::admin_base() );
	}

	/**
	 * The settings catalogue of a module (its `axustes`), valid entries only.
	 *
	 * @param  string $id Module id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function catalogo_modulo( string $id ): array {
		$def = self::definicion( $id );
		if ( null === $def || ! is_callable( $def['axustes'] ) ) {
			return array();
		}

		return ANPA_Socios_Asistente::limpar( call_user_func( $def['axustes'] ), self::admin_base() );
	}

	/**
	 * The steps of the setup wizard (1.113.0: ANPA_Socios_Asistente::pasos()):
	 * the core steps first (Asociación, Socios, Correos e avisos, Seguridade e
	 * copias), then «Módulos» (the switch of every module, on or off), then
	 * one step per module that is on, in the modules' order. Each step carries
	 * its id and the count of its mandatory entries still unset. Filtered
	 * through `anpa_socios_asistente_pasos` (the result is validated again).
	 *
	 * @return array<int,array{id:string,grupo:string,modulo:string,entradas:array,pendentes:int}>
	 */
	public static function pasos_asistente(): array {
		$modulos = array();
		foreach ( self::todos() as $id => $def ) {
			$activo = self::activo( (string) $id );
			// Whether a module that is on can be turned off now (true or the reason, as its card).
			$pode = true;
			if ( $activo && is_callable( $def['pode_apagarse'] ) ) {
				$pode = call_user_func( $def['pode_apagarse'] );
			}
			$modulos[] = array(
				'id'            => (string) $id,
				'nome'          => (string) $def['nome'],
				'activo'        => $activo,
				'opcion_activo' => (string) $def['opcion_activo'],
				'entradas'      => self::catalogo_modulo( (string) $id ),
				'pode_apagarse' => true === $pode ? true : ( is_string( $pode ) ? $pode : '' ),
			);
		}
		$pasos = ANPA_Socios_Asistente::pasos( self::catalogo_xeral(), $modulos );

		/**
		 * The steps of the setup wizard.
		 *
		 * @param array $pasos Steps: id, grupo, modulo, entradas, pendentes.
		 */
		$filtrados = apply_filters( 'anpa_socios_asistente_pasos', $pasos );
		if ( ! is_array( $filtrados ) ) {
			return $pasos;
		}
		$out  = array();
		$ids  = array();
		foreach ( $filtrados as $n => $p ) {
			if ( ! is_array( $p ) || ! isset( $p['grupo'] ) || ! is_string( $p['grupo'] ) || '' === trim( $p['grupo'] ) ) {
				continue;
			}
			$entradas = ANPA_Socios_Asistente::limpar( $p['entradas'] ?? array(), self::admin_base() );
			if ( array() === $entradas ) {
				continue;
			}
			$id = isset( $p['id'] ) && is_string( $p['id'] ) && 1 === preg_match( ANPA_Socios_Asistente::PATRON_ID, $p['id'] ) ? $p['id'] : 'paso_' . (int) $n;
			if ( isset( $ids[ $id ] ) || ANPA_Socios_Asistente::PASO_FIN === $id ) {
				continue;
			}
			$ids[ $id ] = true;
			$out[]      = array(
				'id'        => $id,
				'grupo'     => $p['grupo'],
				'modulo'    => isset( $p['modulo'] ) && is_string( $p['modulo'] ) ? $p['modulo'] : '',
				'entradas'  => $entradas,
				'pendentes' => count( ANPA_Socios_Asistente::pendentes( $entradas ) ),
			);
		}

		return $out;
	}

	/**
	 * 1.113.0: applies a value chosen in the setup wizard, through the same
	 * code as the settings screens: a module switch through cambiar(), any
	 * other entry through the setter its catalogue names (`aplicar`). The
	 * caller checked the capability and its nonce.
	 *
	 * @param  array<string,mixed> $e     Valid entry (from pasos_asistente()).
	 * @param  mixed               $valor Value to store (ANPA_Socios_Asistente::valor_escollido()).
	 * @param  string              $por   Admin email (audit actor).
	 * @return true|string|WP_Error True, or why it was not applied (WP_Error without the capability).
	 */
	public static function aplicar_entrada( array $e, $valor, string $por ) {
		if ( ! current_user_can( self::CAP ) ) {
			return new WP_Error( 'anpa_asistente_permiso', __( 'Acceso non permitido.', 'anpa-socios' ) );
		}
		if ( 'aplicar' !== ANPA_Socios_Asistente::modo( $e ) ) {
			return __( 'Este axuste non se pode cambiar dende o asistente.', 'anpa-socios' );
		}
		if ( ANPA_Socios_Asistente::APLICAR_MODULO === $e['aplicar'] ) {
			foreach ( self::todos() as $id => $def ) {
				if ( '' !== $def['opcion_activo'] && $def['opcion_activo'] === $e['clave'] ) {
					$r = self::cambiar( (string) $id, (bool) $valor, $por );
					return is_wp_error( $r ) ? $r->get_error_message() : true;
				}
			}
			return __( 'Ese módulo non existe.', 'anpa-socios' );
		}
		if ( ! is_callable( $e['aplicar'] ) ) {
			return __( 'Este axuste non se pode cambiar dende o asistente.', 'anpa-socios' );
		}
		$r = call_user_func( $e['aplicar'], $valor, (string) $e['clave'] );

		return true === $r ? true : ( is_string( $r ) && '' !== $r ? $r : __( 'Non se puido gardar.', 'anpa-socios' ) );
	}

	/**
	 * Claves of the mandatory settings still unset (every step).
	 *
	 * @return array<int,string>
	 */
	public static function pendentes_obrigatorios(): array {
		$out = array();
		foreach ( self::pasos_asistente() as $p ) {
			$out = array_merge( $out, ANPA_Socios_Asistente::pendentes( $p['entradas'] ) );
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * The stored wizard state (option `anpa_socios_asistente`).
	 *
	 * @return array{feito:bool,version:string,saltados:array<int,string>,nova:bool,aberto:bool,descartado:string}
	 */
	public static function estado_asistente(): array {
		return ANPA_Socios_Asistente::estado( get_option( ANPA_Socios_Asistente::OPCION, array() ) );
	}

	/**
	 * Whether the wizard opens by itself now (1.113.0: only on a site recorded
	 * as brand new at activation, once the banking key setup is done, until
	 * it is opened once; «no banking key» alone never counts as new).
	 *
	 * @return bool
	 */
	public static function debe_amosarse_asistente(): bool {
		return ANPA_Socios_Asistente::debe_amosarse( self::estado_asistente(), ANPA_Socios_Banking_Key::is_configured() );
	}
}
