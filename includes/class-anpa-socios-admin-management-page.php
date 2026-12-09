<?php
/**
 * Native wp-admin page for ANPA management operations.
 *
 * Renders the "Xestión ANPA" submenu page with section navigation and
 * enqueues admin-management.js which drives the UI via WP REST + nonce.
 *
 * @since  1.33.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Native wp-admin management page (post-fase17 rewrite).
 *
 * @since 1.33.0
 */
final class ANPA_Socios_Admin_Management_Page {

	/**
	 * Native wp-admin submenu slug.
	 *
	 * @since 1.32.0
	 * @var string
	 */
	public const MANAGEMENT_SLUG = 'anpa-socios-management';

	/**
	 * 1.111.0: the «Extraescolares» entry (same application, its own sections).
	 *
	 * @var string
	 */
	public const EXTRAESCOLARES_SLUG = 'anpa-socios-extraescolares';

	/**
	 * Registers hooks owned by this page.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Registers the submenu entry.
	 *
	 * @param  string $parent_slug Parent menu slug.
	 * @param  string $capability  Capability required by wp-admin.
	 * @return void
	 */
	public static function register_menu( string $parent_slug, string $capability ): void {
		$hook = add_submenu_page(
			$parent_slug,
			esc_html__( 'Socios', 'anpa-socios' ),
			esc_html__( 'Socios', 'anpa-socios' ),
			$capability,
			self::MANAGEMENT_SLUG,
			array( __CLASS__, 'render_page' )
		);
		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'maybe_redirect_to_setup' ) );
			add_action( 'load-' . $hook, array( __CLASS__, 'redirect_seccion_doutra_paxina' ) );
		}
		// 1.127.0: no entry while the module is off (the registry serves the old URL).
		if ( ! ANPA_Socios_Extraescolares_Modulo::activo() ) {
			return;
		}
		// 1.111.0: Extraescolares has its own entry, right after Xestión.
		$hook = add_submenu_page(
			$parent_slug,
			esc_html__( 'Extraescolares', 'anpa-socios' ),
			esc_html__( 'Extraescolares', 'anpa-socios' ),
			$capability,
			self::EXTRAESCOLARES_SLUG,
			array( __CLASS__, 'render_extraescolares_page' )
		);
		if ( false !== $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'maybe_redirect_to_setup' ) );
			add_action( 'load-' . $hook, array( __CLASS__, 'redirect_seccion_doutra_paxina' ) );
		}
	}

	/**
	 * 1.111.0: the page of the current request ('xestion' or 'extraescolares').
	 *
	 * @return string
	 */
	private static function paxina_actual(): string {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return self::EXTRAESCOLARES_SLUG === $page ? 'extraescolares' : 'xestion';
	}

	/**
	 * 1.111.0: a link to a section that now lives on the other page (an old
	 * bookmark or email: `page=anpa-socios-management&section=matriculas`)
	 * goes there, keeping the rest of the query.
	 *
	 * @return void
	 */
	public static function redirect_seccion_doutra_paxina(): void {
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$onde    = ANPA_Socios_Admin_Nav::paxina_da_seccion( $section );
		if ( '' === $onde || $onde === self::paxina_actual() ) {
			return;
		}
		// Scalars only, and encoded: add_query_arg() does not encode values, so
		// one holding «&» or «#» would split or cut the link.
		$args = array();
		foreach ( wp_unslash( (array) $_GET ) as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( is_scalar( $v ) ) {
				$args[ sanitize_key( (string) $k ) ] = rawurlencode( sanitize_text_field( (string) $v ) );
			}
		}
		$args['page'] = ANPA_Socios_Admin_Nav::paxina_slug( $onde );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * 1.111.0: the URL of every section, for the buttons that jump from one
	 * page to the other («Importar CSV», «Ir a Matrículas»…).
	 *
	 * @return array<string,string>
	 */
	private static function urls_seccions(): array {
		$out = array();
		foreach ( ANPA_Socios_Admin_Nav::mapa_seccions() as $section => $paxina ) {
			$out[ $section ] = add_query_arg( array( 'page' => ANPA_Socios_Admin_Nav::paxina_slug( $paxina ), 'section' => $section ), admin_url( 'admin.php' ) );
		}

		return $out;
	}

	/**
	 * 1.111.0: whether the Extraescolares page shows its «Axustes» (a PHP
	 * form, no application).
	 *
	 * @return bool
	 */
	private static function vista_axustes(): bool {
		return 'extraescolares' === self::paxina_actual() && isset( $_GET['vista'] ) && 'axustes' === sanitize_key( wp_unslash( $_GET['vista'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * 1.111.0: the «Extraescolares» page: Matrículas, Grupos e horarios,
	 * Actividades, Empresas, Curso e prazos and Axustes.
	 *
	 * @return void
	 */
	public static function render_extraescolares_page(): void {
		self::render_app( 'extraescolares' );
	}

	/**
	 * Redirects clean installations to the setup wizard before output starts.
	 *
	 * @since  1.34.0
	 * @return void
	 */
	public static function maybe_redirect_to_setup(): void {
		if ( ANPA_Socios_Admin_Nav::can_access_management( ANPA_Socios_Banking_Key::is_configured() ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=anpa-socios-settings' ) );
		exit;
	}

	/**
	 * Renders the native management page.
	 *
	 * Outputs navigation tabs and an empty container that admin-management.js
	 * populates via REST API calls with X-WP-Nonce authentication.
	 *
	 * @return void
	 */
	public static function render_page(): void {
		self::render_app( 'xestion' );
	}

	/**
	 * Renders one page of the management application (1.111.0: Xestión or
	 * Extraescolares).
	 *
	 * @param  string $paxina 'xestion' or 'extraescolares'.
	 * @return void
	 */
	private static function render_app( string $paxina ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}

		$extra          = 'extraescolares' === $paxina;
		$groups         = ANPA_Socios_Admin_Nav::grupos_da_paxina( $paxina );
		$axustes        = $extra && self::vista_axustes();
		$active_section = $axustes ? '' : self::active_section_from_request();
		$titulo         = $extra ? __( 'Extraescolares', 'anpa-socios' ) : __( 'Socios', 'anpa-socios' );
		$lead           = $extra
			? __( 'Matrículas, grupos e horarios, actividades, empresas e prazos do curso.', 'anpa-socios' )
			: __( 'Familias socias e fillos/as, e as operacións da xunta: aprobacións, correos e listados.', 'anpa-socios' );

		echo '<div class="wrap anpa-mgmt-wrap">';
		echo '<div class="anpa-ui-header"><h1>' . esc_html( $titulo ) . '</h1><p class="anpa-ui-header__lead">' . esc_html( $lead ) . '</p></div><hr class="wp-header-end">';
		echo '<div id="anpa-mgmt-message" class="anpa-mgmt-message"></div>';

		// 1.136.0: WordPress tabs (the groups) with, under them, the sections of the
		// active group as «subsubsub» links. Every link is a real deep link
		// (&section=), so it works without the script too.
		$contas  = null;
		$tabs    = '';
		$subs    = '';
		$grupo_activo = '';
		foreach ( $groups as $group_slug => $group ) {
			foreach ( ( isset( $group['sections'] ) && is_array( $group['sections'] ) ) ? array_keys( $group['sections'] ) : array() as $s ) {
				if ( $active_section === $s ) {
					$grupo_activo = (string) $group_slug;
				}
			}
		}
		foreach ( $groups as $group_slug => $group ) {
			$group_label = isset( $group['label'] ) ? (string) $group['label'] : ucfirst( (string) $group_slug );
			$sections    = isset( $group['sections'] ) && is_array( $group['sections'] ) ? $group['sections'] : array();
			$activo      = ! $axustes && (string) $group_slug === $grupo_activo;
			$total       = 0;
			$items       = array();
			$primeira    = '';
			foreach ( $sections as $slug => $label ) {
				if ( '' === $primeira ) {
					$primeira = (string) $slug;
				}
				// 1.73.0: «Aprobacións», N = everything waiting for the junta.
				// 1.74.0: «Matrículas», N = activity baixas to confirm.
				$pendentes = 0;
				if ( in_array( $slug, array( 'aprobacions', 'matriculas' ), true ) && class_exists( 'ANPA_Socios_Admin_Approvals_Handler' ) ) {
					if ( null === $contas ) {
						$contas = ANPA_Socios_Admin_Approvals_Handler::contas_pendentes();
					}
					$pendentes = (int) ( 'aprobacions' === $slug ? $contas['total'] : $contas['baixas_actividades'] );
				}
				// 1.80.0: «Lista Gmail», N = altas + baixas not yet exported to Google Contacts.
				if ( 'lista-gmail' === $slug && class_exists( 'ANPA_Socios_Admin_Contactos_Google_Handler' ) ) {
					$pendentes = (int) ANPA_Socios_Admin_Contactos_Google_Handler::cambios_pendentes();
				}
				$total  += $pendentes;
				$items[] = sprintf(
					'<li><a href="%s" data-section="%s" data-pendentes="%d"%s>%s%s</a></li>',
					esc_url( add_query_arg( array( 'page' => 'extraescolares' === $paxina ? self::EXTRAESCOLARES_SLUG : self::MANAGEMENT_SLUG, 'section' => $slug ), admin_url( 'admin.php' ) ) ),
					esc_attr( (string) $slug ),
					$pendentes,
					$active_section === $slug ? ' class="current" aria-current="page"' : '',
					esc_html( (string) $label ),
					self::distintivo_pendentes( $pendentes )
				);
			}
			$tabs .= sprintf(
				'<a href="%s" class="nav-tab%s" role="tab" data-group="%s" aria-controls="anpa-management-root" aria-selected="%s" tabindex="%s">%s%s</a>',
				esc_url( add_query_arg( array( 'page' => 'extraescolares' === $paxina ? self::EXTRAESCOLARES_SLUG : self::MANAGEMENT_SLUG, 'section' => $primeira ), admin_url( 'admin.php' ) ) ),
				$activo ? ' nav-tab-active' : '',
				esc_attr( (string) $group_slug ),
				$activo ? 'true' : 'false',
				$activo ? '0' : '-1',
				esc_html( $group_label ),
				self::distintivo_pendentes( $total )
			);
			if ( ! $axustes ) {
				$subs .= sprintf(
					'<ul class="subsubsub" data-group="%s" aria-label="%s"%s>%s</ul>',
					esc_attr( (string) $group_slug ),
					esc_attr( $group_label ),
					$activo ? '' : ' hidden',
					implode( '', $items )
				);
			}
		}
		if ( $extra ) {
			// 1.111.0: the module's own settings, last (a PHP form).
			$tabs .= sprintf(
				'<a href="%s" class="nav-tab%s" role="tab" aria-selected="%s" tabindex="-1"%s>%s</a>',
				esc_url( add_query_arg( array( 'page' => self::EXTRAESCOLARES_SLUG, 'vista' => 'axustes' ), admin_url( 'admin.php' ) ) ),
				$axustes ? ' nav-tab-active' : '',
				$axustes ? 'true' : 'false',
				$axustes ? ' aria-current="page"' : '',
				esc_html__( 'Axustes', 'anpa-socios' )
			);
		}
		echo '<div class="anpa-mgmt-tabs">';
		echo '<div class="nav-tab-wrapper" role="tablist" aria-label="' . esc_attr( $extra ? __( 'Seccións de extraescolares', 'anpa-socios' ) : __( 'Seccións de xestión', 'anpa-socios' ) ) . '">' . $tabs . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_*.
		echo $subs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built above with esc_*.
		echo '</div>';

		if ( $axustes ) {
			ANPA_Socios_Admin_Settings::render_config_extraescolares();
			echo '</div>';
			return;
		}
		echo '<div id="anpa-management-root" tabindex="-1"></div>';
		echo '</div>';
	}

	/**
	 * 1.136.0: the pending-count badge of a tab or link: nothing at 0; the
	 * number plus a text for screen readers otherwise.
	 *
	 * @param  int $n Pending items.
	 * @return string
	 */
	private static function distintivo_pendentes( int $n ): string {
		if ( $n <= 0 ) {
			return '';
		}

		return ' <span class="anpa-ui-badge anpa-ui-badge--warn">' . (int) $n . '<span class="screen-reader-text"> ' . esc_html__( 'pendentes', 'anpa-socios' ) . '</span></span>';
	}

	/**
	 * Enqueues assets only on the native management page.
	 *
	 * Loads admin-table.js, anpa-utils.js, admin-management.js and
	 * admin-management.css. Does NOT load area.js.
	 *
	 * @return void
	 */
	public static function enqueue_assets(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $page, array( ANPA_Socios_Admin_Nav::native_management_page()['slug'], self::EXTRAESCOLARES_SLUG ), true ) || self::vista_axustes() ) {
			return;
		}

		$plugin_url  = plugins_url( '', ANPA_SOCIOS_PLUGIN_FILE );
		$plugin_dir  = ANPA_SOCIOS_PLUGIN_DIR;

		// admin-table.js (sort + pagination helpers).
		$table_path = $plugin_dir . 'assets/js/admin-table.js';
		wp_enqueue_script(
			'anpa-socios-admin-table',
			$plugin_url . '/assets/js/admin-table.js',
			array(),
			file_exists( $table_path ) ? (string) filemtime( $table_path ) : ANPA_SOCIOS_VERSION,
			true
		);

		// anpa-utils.js (labels, filter, CSV helpers).
		$utils_path = $plugin_dir . 'assets/js/anpa-utils.js';
		wp_enqueue_script(
			'anpa-socios-utils',
			$plugin_url . '/assets/js/anpa-utils.js',
			array(),
			file_exists( $utils_path ) ? (string) filemtime( $utils_path ) : ANPA_SOCIOS_VERSION,
			true
		);

		// admin-management.js (main page driver).
		$mgmt_path = $plugin_dir . 'assets/js/admin-management.js';
		wp_enqueue_script(
			'anpa-socios-admin-management',
			$plugin_url . '/assets/js/admin-management.js',
			array( 'wp-i18n', 'anpa-socios-admin-table', 'anpa-socios-utils', 'anpa-socios-admin-dialogo' ),
			file_exists( $mgmt_path ) ? (string) filemtime( $mgmt_path ) : ANPA_SOCIOS_VERSION,
			true
		);

		// Localize: REST root + nonce + dynamic estrutura data.
		global $wpdb;
		$curso_escolar = ANPA_Socios_Curso_Escolar::current();
		$niveis = ANPA_Socios_DB::get_niveis_for_curso( $curso_escolar );
		$nivel_ids = array();
		foreach ( $niveis as $n ) {
			$nivel_ids[] = (int) $n['id'];
		}
		$aulas = ANPA_Socios_DB::get_aulas_for_niveis( $nivel_ids );
		$cursos_escolares = $wpdb->get_col(
			'SELECT curso_escolar FROM ' . ANPA_Socios_DB::tabela_cursos() . ' ORDER BY curso_escolar DESC'
		);
		$cursos_escolares = is_array( $cursos_escolares ) ? array_values( array_unique( array_map( 'strval', $cursos_escolares ) ) ) : array();
		$curso_activo      = ANPA_Socios_Curso_Activo::get();

		wp_localize_script( 'anpa-socios-admin-management', 'anpaAdminMgmt', array(
			'root'       => esc_url_raw( rest_url( 'anpa-socios/v1/admin/' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'filloniveis' => $niveis,
			'filloaulas'  => $aulas,
			'cursosescolares' => $cursos_escolares,
			'cursoactivo' => null === $curso_activo ? '' : $curso_activo,
			'section'     => self::active_section_from_request(),
			// 1.111.0: sections of the other page open there (Xestión ↔ Extraescolares).
			'paxinas'     => self::urls_seccions(),
			'extraescolaresaxustes' => add_query_arg( array( 'page' => self::EXTRAESCOLARES_SLUG, 'vista' => 'axustes' ), admin_url( 'admin.php' ) ),
			// 1.71.0: Extraescolares → Axustes, prefills the «prazo de matrículas» notice.
			'datainicioactividades' => ANPA_Socios_Config::data_inicio_actividades(),
		) );

		// admin-management.css.
		$css_path = $plugin_dir . 'assets/css/admin-management.css';
		wp_enqueue_style(
			'anpa-socios-admin-management',
			$plugin_url . '/assets/css/admin-management.css',
			array( 'anpa-socios-admin-ui' ),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : ANPA_SOCIOS_VERSION
		);
	}

	/**
	 * Resolves the current management deep-link without exposing aliases to UI.
	 *
	 * @return string
	 */
	private static function active_section_from_request(): string {
		$requested = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		return ANPA_Socios_Admin_Nav::active_management_section( $requested, self::paxina_actual() );
	}
}
