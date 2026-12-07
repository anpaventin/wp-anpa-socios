<?php
/**
 * Unit tests for the admin navigation/subsection helper (fase17a).
 *
 * @since  1.32.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return $GLOBALS['anpa_socios_admin_nav_options'][ $key ] ?? $default;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return strip_tags( (string) $text );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return (string) $text;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return (string) $text;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) {
		return esc_attr( $text );
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		return true;
	}
}

if ( ! function_exists( 'add_menu_page' ) ) {
	function add_menu_page( ...$args ) {
		$GLOBALS['anpa_socios_admin_nav_menu_calls'][] = $args;

		return 'toplevel_page_' . (string) $args[3];
	}
}

if ( ! function_exists( 'add_submenu_page' ) ) {
	function add_submenu_page( ...$args ) {
		$GLOBALS['anpa_socios_admin_nav_submenu_calls'][] = $args;

		return false;
	}
}

if ( ! function_exists( 'remove_submenu_page' ) ) {
	function remove_submenu_page( ...$args ) {
		$GLOBALS['anpa_socios_admin_nav_removed_submenus'][] = $args;
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url = '' ) {
		$q = http_build_query( (array) $args );
		return (string) $url . ( false === strpos( (string) $url, '?' ) ? '?' : '&' ) . $q;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return $value;
	}
}

require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-management-page.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php';

class Test_ANPA_Socios_Admin_Nav extends TestCase {

	public function test_settings_tabs_are_grouped_without_maintenance_children_as_top_level(): void {
		// 1.111.0: «Axustes xerais» keeps only what serves the whole plugin.
		// 1.112.0: «Módulos» (the module switches) between Seguridade e copias and Estado.
		$this->assertSame(
			array( 'asociacion', 'socios', 'curso-centro', 'correos', 'seguranza', 'modulos', 'estado' ),
			array_keys( ANPA_Socios_Admin_Nav::settings_tabs() )
		);
		$this->assertSame( 'Estado e actualizacións', ANPA_Socios_Admin_Nav::settings_tabs()['estado'] );

		$this->assertTrue( ANPA_Socios_Admin_Nav::is_settings_tab( 'estado' ) );
		$this->assertTrue( ANPA_Socios_Admin_Nav::is_settings_tab( 'curso-centro' ) );
		$this->assertFalse( ANPA_Socios_Admin_Nav::is_settings_tab( 'verificacion' ) );
		$this->assertFalse( ANPA_Socios_Admin_Nav::is_settings_tab( 'xeral' ) );
		$this->assertFalse( ANPA_Socios_Admin_Nav::is_settings_tab( 'contenido' ), 'Contidos da web has its own entry' );
		$this->assertFalse( ANPA_Socios_Admin_Nav::is_settings_tab( 'mantemento' ) );
	}

	public function test_legacy_settings_tabs_helper_is_not_loaded_by_bootstrap_anymore(): void {
		$this->assertFalse( class_exists( 'ANPA_Socios_Settings_Tabs', false ) );

		$plugin_bootstrap = file_get_contents( dirname( __DIR__ ) . '/anpa-socios.php' );
		$test_bootstrap   = file_get_contents( dirname( __DIR__ ) . '/tests/bootstrap.php' );

		$this->assertStringNotContainsString( 'includes/lib/class-anpa-socios-settings-tabs.php', $plugin_bootstrap );
		$this->assertStringNotContainsString( 'includes/lib/class-anpa-socios-settings-tabs.php', $test_bootstrap );
	}

	public function test_settings_sections_are_ordered_by_tab(): void {
		$this->assertSame(
			array( 'curso-escolar', 'estrutura', 'ferramentas' ),
			array_keys( ANPA_Socios_Admin_Nav::settings_sections( 'curso-centro' ) )
		);
		foreach ( array( 'asociacion', 'socios', 'correos', 'seguranza', 'estado', 'mantemento' ) as $tab ) {
			$this->assertSame( array(), ANPA_Socios_Admin_Nav::settings_sections( $tab ), $tab );
		}
		$this->assertSame(
			array( 'xunta-directiva', 'transporte', 'libros', 'bos-dias', 'comedor', 'tardes-divertidas' ),
			array_keys( ANPA_Socios_Admin_Nav::contidos_sections() )
		);
	}

	/** 1.111.0: every old tab and section lands where that setting is now. */
	public function test_old_settings_links_land_on_the_new_place(): void {
		$casos = array(
			array( 'xeral', '', 'settings', 'estado', '' ),
			array( 'verificacion', '', 'settings', 'estado', '' ),
			array( 'xeral', 'estado', 'settings', 'estado', '' ),
			array( 'xeral', 'mantemento', 'settings', 'seguranza', '' ),
			array( 'xeral', 'configuracion', 'settings', 'asociacion', '' ),
			array( 'xeral', 'avisos', 'settings', 'correos', '' ),
			array( 'xeral', 'paxinas', 'settings', 'socios', '' ),
			array( 'xeral', 'actualizacions', 'settings', 'estado', '' ),
			array( 'actualizacions', '', 'settings', 'estado', '' ),
			array( 'localizacion', '', 'settings', 'asociacion', '' ),
			array( 'cursos', '', 'settings', 'curso-centro', 'curso-escolar' ),
			array( 'cursos', 'estrutura', 'settings', 'curso-centro', 'estrutura' ),
			array( 'cursos', 'crear-novo', 'settings', 'curso-centro', 'curso-escolar' ),
			array( 'contenido', 'libros', 'contidos', '', 'libros' ),
			array( 'contenido', '', 'contidos', '', 'xunta-directiva' ),
			array( 'contenido', 'xunta-directiva', 'contidos', '', 'xunta-directiva' ),
			array( 'curso-centro', 'ferramentas', 'settings', 'curso-centro', 'ferramentas' ),
			array( 'correos', '', 'settings', 'correos', '' ),
			array( '', '', 'settings', 'asociacion', '' ),
			array( 'inventada', 'x', 'settings', 'asociacion', '' ),
		);
		foreach ( $casos as $c ) {
			$this->assertSame(
				array( 'paxina' => $c[2], 'tab' => $c[3], 'section' => $c[4] ),
				ANPA_Socios_Admin_Nav::settings_location( $c[0], $c[1] ),
				$c[0] . '/' . $c[1]
			);
		}
		$this->assertSame( 'settings', ANPA_Socios_Admin_Nav::settings_location( null, array() )['paxina'] );
	}

	public function test_active_settings_tab_and_section_fall_back_safely(): void {
		$this->assertSame( 'asociacion', ANPA_Socios_Admin_Nav::active_settings_tab( null ) );
		$this->assertSame( 'asociacion', ANPA_Socios_Admin_Nav::active_settings_tab( 'verificacion' ) );
		$this->assertSame( 'estado', ANPA_Socios_Admin_Nav::active_settings_tab( 'estado' ) );
		$this->assertSame( 'asociacion', ANPA_Socios_Admin_Nav::active_settings_tab( 'mantemento' ) );

		$this->assertSame( '', ANPA_Socios_Admin_Nav::active_settings_section( 'estado', null ) );
		$this->assertSame( 'curso-escolar', ANPA_Socios_Admin_Nav::active_settings_section( 'curso-centro', null ) );
		$this->assertSame( 'curso-escolar', ANPA_Socios_Admin_Nav::active_settings_section( 'curso-centro', 'crear-novo' ) );
		$this->assertSame( 'ferramentas', ANPA_Socios_Admin_Nav::active_settings_section( 'curso-centro', 'ferramentas' ) );
		$this->assertSame( '', ANPA_Socios_Admin_Nav::active_settings_section( 'mantemento', 'verificacion' ) );
		$this->assertSame( '', ANPA_Socios_Admin_Nav::active_settings_section( 'mantemento', 'unknown' ) );
		$this->assertSame( 'xunta-directiva', ANPA_Socios_Admin_Nav::active_contidos_section( 'inventada' ) );
	}

	public function test_active_management_section_supports_deep_links_and_legacy_aliases(): void {
		$this->assertSame( 'grupos-horarios', ANPA_Socios_Admin_Nav::active_management_section( 'grupos-horarios', 'extraescolares' ) );
		$this->assertSame( 'matriculas', ANPA_Socios_Admin_Nav::active_management_section( 'cursos-matriculas', 'extraescolares' ) );
		$this->assertSame( 'matriculas', ANPA_Socios_Admin_Nav::active_management_section( null, 'extraescolares' ) );
		$this->assertSame( 'curso-prazos', ANPA_Socios_Admin_Nav::active_management_section( 'curso-prazos', 'extraescolares' ) );
		$this->assertSame( 'socios', ANPA_Socios_Admin_Nav::active_management_section( 'descoñecida' ) );
		$this->assertSame( 'socios', ANPA_Socios_Admin_Nav::active_management_section( null ) );
		$this->assertSame( 'aprobacions', ANPA_Socios_Admin_Nav::active_management_section( 'baixas' ) );
		// 1.111.0: a section of the other page (the page redirects there first).
		$this->assertSame( 'extraescolares', ANPA_Socios_Admin_Nav::paxina_da_seccion( 'matriculas' ) );
		$this->assertSame( 'extraescolares', ANPA_Socios_Admin_Nav::paxina_da_seccion( 'cursos-matriculas' ) );
		$this->assertSame( 'xestion', ANPA_Socios_Admin_Nav::paxina_da_seccion( 'aprobacions' ) );
		$this->assertSame( 'xestion', ANPA_Socios_Admin_Nav::paxina_da_seccion( 'baixas' ) );
		$this->assertSame( '', ANPA_Socios_Admin_Nav::paxina_da_seccion( 'inventada' ) );
		$this->assertSame( '', ANPA_Socios_Admin_Nav::paxina_da_seccion( null ) );
	}

	/** 1.111.0: old links to Xestión → Extraescolares open the new entry. */
	public function test_both_pages_redirect_sections_of_the_other_page(): void {
		$page = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-management-page.php' );
		$this->assertSame( 2, substr_count( $page, "add_action( 'load-' . \$hook, array( __CLASS__, 'redirect_seccion_doutra_paxina' ) );" ) );
		$this->assertStringContainsString( "\$onde === self::paxina_actual()", $page );
		$this->assertStringContainsString( "\$args['page'] = ANPA_Socios_Admin_Nav::paxina_slug( \$onde );", $page );
		$this->assertSame( 'anpa-socios-extraescolares', ANPA_Socios_Admin_Management_Page::EXTRAESCOLARES_SLUG );
		$this->assertSame( 'anpa-socios-extraescolares', ANPA_Socios_Admin_Nav::paxina_slug( 'extraescolares' ) );
		$this->assertSame( 'anpa-socios-management', ANPA_Socios_Admin_Nav::paxina_slug( 'xestion' ) );
		$this->assertSame( '', ANPA_Socios_Admin_Nav::paxina_slug( 'inventada' ) );
		// The application jumps between the two pages with the URLs it is given.
		$js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/admin-management.js' );
		// 1.136.0: the section links are <a> inside .subsubsub (they were buttons).
		$this->assertStringContainsString( "if (navEl && !navEl.querySelector('.subsubsub a[data-section=\"' + section + '\"]') && cfg.paxinas && cfg.paxinas[section]) {", $js );
		$this->assertStringContainsString( "'paxinas'     => self::urls_seccions(),", $page );
	}

	public function test_management_page_localizes_the_resolved_initial_section(): void {
		$page = file_get_contents( __DIR__ . '/../includes/class-anpa-socios-admin-management-page.php' );
		$js   = file_get_contents( __DIR__ . '/../assets/js/admin-management.js' );

		$this->assertStringContainsString( 'active_management_section', $page );
		$this->assertStringContainsString( "'section'", $page );
		$this->assertStringContainsString( "navigateTo(cfg.section || 'socios')", $js );
	}

	public function test_management_sections_are_grouped_by_domain_and_hide_removed_visible_slugs(): void {
		$sections = ANPA_Socios_Admin_Nav::management_sections();

		// 1.111.0: Xestión keeps Socios and Operacións; Extraescolares has its own entry.
		$this->assertSame( array( 'socios', 'operacions' ), array_keys( $sections ) );
		// 1.133.0 (S6): the inner group tab is «Familias»; the slug stays 'socios'.
		$this->assertSame( 'Familias', $sections['socios']['label'] );
		$this->assertSame( 'Operacións', $sections['operacions']['label'] );
		$this->assertSame( array( 'socios', 'fillos' ), array_keys( $sections['socios']['sections'] ) );
		// 1.74.0: Lista Gmail (a periodic export) moves to Operacións.
		// 1.84.0: «Correos masivos» after Lista Gmail.
		$this->assertSame( array( 'aprobacions', 'lista-gmail', 'correos', 'importar-listados', 'auditoria' ), array_keys( $sections['operacions']['sections'] ) );

		$extra = ANPA_Socios_Admin_Nav::extraescolares_sections();
		$this->assertSame( array( 'extraescolares' ), array_keys( $extra ) );
		$this->assertSame( array( 'matriculas', 'grupos-horarios', 'actividades', 'empresas', 'curso-prazos' ), array_keys( $extra['extraescolares']['sections'] ) );
		$this->assertSame( 'Curso e prazos', $extra['extraescolares']['sections']['curso-prazos'] );

		$this->assertSame(
			array( 'socios', 'fillos', 'aprobacions', 'lista-gmail', 'correos', 'importar-listados', 'auditoria', 'matriculas', 'grupos-horarios', 'actividades', 'empresas', 'curso-prazos' ),
			array_keys( ANPA_Socios_Admin_Nav::mapa_seccions() )
		);
		$visible_slugs = array_keys( ANPA_Socios_Admin_Nav::mapa_seccions() );
		$this->assertNotContains( 'inicio', $visible_slugs );
		$this->assertNotContains( 'curso-activo', $visible_slugs );
		$this->assertNotContains( 'cursos-matriculas', $visible_slugs );
		$this->assertNotContains( 'listados', $visible_slugs );
	}

	public function test_management_page_renders_group_labels_and_visible_buttons_in_order(): void {
		// 1.73.0: the Aprobacións button counts the queues (the plugin loads this handler).
		require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-approvals-handler.php';
		// 1.134.0: the Inicio tests load the Lista Gmail handler for the whole run, so its count
		// (the «Lista Gmail (N)» button) reads emails here: a database that has none.
		$antes           = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class() {
			public $prefix = 'wp_';
			public function get_col( $q ) { return array(); }
			public function get_var( $q ) { return 0; }
			public function prepare( $q, ...$a ) { return $q; }
		};
		unset( $_GET['page'], $_GET['vista'], $_GET['section'] );
		ob_start();
		try {
			ANPA_Socios_Admin_Management_Page::render_page();
			$html = (string) ob_get_clean();
		} finally {
			$GLOBALS['wpdb'] = $antes;
		}

		// 1.136.0: the grouped boxes became WP tabs (the groups) + subsubsub links (the sections);
		// the same groups, labels and order are pinned. The new markup is covered in Test_ANPA_Socios_Nav_Exportar_1136.
		$this->assertStringContainsString( 'role="tablist" aria-label="Seccións de xestión">', $html );
		$this->assertMatchesRegularExpression( '/class="nav-tab nav-tab-active"[^>]*data-group="socios"[^>]*>Familias</', $html );
		$this->assertMatchesRegularExpression( '/class="nav-tab"[^>]*data-group="operacions"[^>]*>Operacións</', $html );
		// 1.111.0: no Extraescolares tab on Xestión.
		$this->assertStringNotContainsString( 'data-group="extraescolares"', $html );
		$this->assertStringNotContainsString( 'data-section="matriculas"', $html );
		$this->assertStringNotContainsString( 'data-section="inicio"', $html );
		$this->assertStringNotContainsString( 'data-section="cursos-matriculas"', $html );
		$this->assertStringNotContainsString( 'Cursos e matrículas', $html );

		$this->assertLessThan( strpos( $html, 'data-section="fillos"' ), strpos( $html, 'data-section="socios"' ) );
		$this->assertLessThan( strpos( $html, 'data-section="aprobacions"' ), strpos( $html, 'data-section="fillos"' ) );
		$this->assertLessThan( strpos( $html, 'data-section="importar-listados"' ), strpos( $html, 'data-section="aprobacions"' ) );
		// 1.73.0 → 1.136.0: the link carries the count as a badge (none at 0).
		$this->assertMatchesRegularExpression( '/data-section="aprobacions" data-pendentes="\d+"[^>]*>Aprobacións/', $html );
		$this->assertStringNotContainsString( 'data-section="baixas"', $html );
		$this->assertLessThan( strpos( $html, 'data-section="auditoria"' ), strpos( $html, 'data-section="importar-listados"' ) );
	}

	/** 1.111.0: the «Extraescolares» entry, its five sections and its settings. */
	public function test_extraescolares_page_renders_its_sections_and_settings_link(): void {
		require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-approvals-handler.php';
		$_GET['page'] = 'anpa-socios-extraescolares';
		unset( $_GET['vista'], $_GET['section'] );
		ob_start();
		ANPA_Socios_Admin_Management_Page::render_extraescolares_page();
		$html = (string) ob_get_clean();
		unset( $_GET['page'] );

		$this->assertStringContainsString( '<h1>Extraescolares</h1>', $html );
		$this->assertStringContainsString( 'role="tablist" aria-label="Seccións de extraescolares">', $html );
		$orde = array( 'matriculas', 'grupos-horarios', 'actividades', 'empresas', 'curso-prazos' );
		$prev = -1;
		foreach ( $orde as $slug ) {
			$pos = strpos( $html, 'data-section="' . $slug . '"' );
			$this->assertIsInt( $pos, $slug );
			$this->assertGreaterThan( $prev, $pos, $slug );
			$prev = $pos;
		}
		$this->assertMatchesRegularExpression( '/data-section="matriculas" data-pendentes="\d+"[^>]*>Matrículas/', $html );
		// 1.136.0: «Axustes» is the last TAB (the sections are the links under the tabs).
		$this->assertStringContainsString( 'vista=axustes', $html, 'the module settings, last' );
		$this->assertGreaterThan( (int) strpos( $html, 'data-group="extraescolares"' ), strpos( $html, 'vista=axustes' ) );
		$this->assertLessThan( (int) strpos( $html, '<ul class="subsubsub"' ), strpos( $html, 'vista=axustes' ) );
		$this->assertStringNotContainsString( 'data-section="socios"', $html );
		$this->assertStringContainsString( '<div id="anpa-management-root"', $html );

		$src = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-management-page.php' );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Settings::render_config_extraescolares();', $src, 'Axustes: the PHP form, no application' );
		$this->assertStringContainsString( '|| self::vista_axustes() ) {', $src, 'no application script on the settings view' );
	}

	public function test_management_css_has_focus_and_mobile_rules_without_important(): void {
		$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/admin-management.css' );

		// 1.136.0: the nav is WP's (admin-ui.css has the .nav-tab focus rule); here the subsubsub links.
		$this->assertStringContainsString( '.anpa-mgmt-tabs .subsubsub a:focus-visible', $css );
		$this->assertStringNotContainsString( '.anpa-mgmt-nav', $css );
		$this->assertStringContainsString( '@media (max-width: 782px)', $css );
		$this->assertStringNotContainsString( '!important', $css );
	}

	public function test_management_desktop_visually_separates_groups_and_subtabs(): void {
		// 1.136.0: groups = WP tabs (admin-ui.css), sections = a row of subsubsub links.
		$ui  = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/admin-ui.css' );
		$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/admin-management.css' );

		$this->assertMatchesRegularExpression( '/\.anpa-mgmt-tabs \.nav-tab-active[^{]*\{[^}]*box-shadow: inset 0 3px 0 #2271b1;/s', $ui );
		$this->assertMatchesRegularExpression( '/\.anpa-mgmt-tabs \.subsubsub\s*\{[^}]*display: flex;/s', $css );
		$this->assertMatchesRegularExpression( '/\.anpa-mgmt-tabs \.subsubsub a\.current\s*\{[^}]*font-weight: 600;/s', $css );
	}

	public function test_management_mobile_contains_wide_tables_inside_the_content_root(): void {
		$css = (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/admin-management.css' );

		$this->assertMatchesRegularExpression(
			'/@media \(max-width: 782px\).*?#anpa-management-root\s*\{[^}]*max-width:\s*100%;[^}]*overflow-x:\s*auto;/s',
			$css
		);
	}

	public function test_admin_management_js_uses_visible_matriculas_and_grupos_horarios_slugs(): void {
		$js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/admin-management.js' );

		$this->assertStringContainsString( "'matriculas': loadCursos", $js );
		$this->assertStringContainsString( "'grupos-horarios': loadGruposHorarios", $js );
		$this->assertStringContainsString( "'cursos-matriculas': 'matriculas'", $js );
		$this->assertStringNotContainsString( "'cursos-matriculas': loadCursos", $js );
	}

	public function test_matriculas_renderer_has_no_course_lifecycle_writes(): void {
		$js    = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/admin-management.js' );
		$start = strpos( $js, 'function loadCursos()' );
		$end   = strpos( $js, '// ── Section: Auditoría', $start );
		$this->assertNotFalse( $start );
		$this->assertNotFalse( $end );
		$renderer = substr( $js, $start, $end - $start );

		$this->assertStringNotContainsString( "anpaAdminFetch('curso', { method: 'PUT'", $renderer );
		$this->assertStringNotContainsString( 'Pechar matrículas', $renderer );
		$this->assertStringNotContainsString( 'Desactivar curso', $renderer );
		$this->assertStringNotContainsString( 'Activar curso seleccionado', $renderer );
		$this->assertStringContainsString( 'admin.php?page=anpa-socios-settings&tab=curso-centro', $renderer );
		// 1.111.0: the course cycle is its own section, «Curso e prazos».
		$this->assertStringContainsString( "navigateTo('curso-prazos')", $renderer );
		$this->assertStringNotContainsString( "var estadoHost = document.createElement('div');", $renderer );
		$this->assertStringContainsString( "'curso-prazos': loadCursoPrazos,", $js );
		$this->assertStringContainsString( "(SECTION_MAP[currentSection] || loadCursos)();", $js, 'a cycle action refreshes the section that is open' );
		$this->assertStringContainsString( "anpaAdminFetch('matriculas?curso='", $renderer );
	}

	public function test_pr26s3_promotes_updates_and_moves_course_controls_to_settings(): void {
		$settings = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );

		// 1.111.0: updates live in «Estado e actualizacións»; old links land there.
		$this->assertStringContainsString( "case 'estado':", $settings );
		$this->assertStringContainsString( 'self::render_subsection_actualizacions(', $settings );
		$this->assertStringContainsString( "'tab' => 'estado'", $settings );
		$this->assertSame( 'estado', ANPA_Socios_Admin_Nav::settings_location( 'xeral', 'actualizacions' )['tab'], 'legacy xeral section must be recognised' );
		$this->assertStringContainsString( 'ANPA_Socios_Curso_Activo::get()', $settings, 'Xeral Estado must show the canonical active course' );
		$this->assertStringContainsString( 'name="estado"', $settings );
		// 1.51.0 (E3): the checkbox is gone; the course form shows the derived state read-only.
		$this->assertStringNotContainsString( 'name="matriculas_abertas"', $settings );
		$this->assertStringContainsString( 'ANPA_Socios_Matricula_Gate::etiqueta(', $settings );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Cursos_Handler::update_curso', $settings, 'admin-post must delegate to the canonical lifecycle service' );
		$this->assertStringContainsString( 'Horario de comedor', $settings );
		$this->assertStringNotContainsString( 'Xestión ANPA → Cursos e matrículas', $settings );
	}

	public function test_course_settings_body_params_reach_the_canonical_lifecycle_writer(): void {
		$settings = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
		$shared   = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-shared.php' );

		$this->assertStringContainsString( '$request->set_body_params(', $settings );
		$this->assertStringContainsString( '$request->get_body_params()', $shared );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Cursos_Handler::update_curso( $request )', $settings );
	}

	public function test_course_settings_integrates_creation_and_removes_global_classroom_limit(): void {
		$settings = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
		$config   = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-config.php' );

		$this->assertStringContainsString( 'Crear novo curso', $settings );
		$this->assertStringNotContainsString( "'crear-novo' !== \$section", $settings );
		$this->assertStringNotContainsString( 'Liñas por curso (aula máxima)', $settings );
		$this->assertStringNotContainsString( "\$_POST['aula_max']", $settings );
		$this->assertStringNotContainsString( 'OPTION_AULA_MAX', $config );
		$this->assertStringNotContainsString( 'function aula_max', $config );
		$this->assertStringNotContainsString( 'function aulas', $config );
	}

	public function test_family_area_uses_active_course_structure_without_global_fallback(): void {
		$page = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-area-page.php' );
		$js   = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/area.js' );

		$this->assertStringContainsString( 'ANPA_Socios_Curso_Activo::get()', $page );
		$this->assertStringNotContainsString( 'ANPA_Socios_Config::aulas()', $page );
		$this->assertStringNotContainsString( 'data-aulas=', $page );
		$this->assertStringNotContainsString( "root.getAttribute('data-aulas')", $js );
		$this->assertStringNotContainsString( "['A', 'B', 'C', 'D']", $js );
	}

	public function test_native_management_page_metadata_is_available(): void {
		// 1.133.0 (S6): this metadata constant now carries the section name «Socios» (register_menu uses the same translated label).
		$this->assertSame(
			array(
				'slug'       => 'anpa-socios-management',
				'menu_label' => 'Socios',
				'page_title' => 'Socios',
			),
			ANPA_Socios_Admin_Nav::native_management_page()
		);
	}

	public function test_plugin_submenus_are_ordered_without_duplicate_parent_entry(): void {
		$this->assertSame(
			array(
				'management'     => array(
					'slug'       => 'anpa-socios-management',
					// 1.133.0 (S6): «Socios», as test_native_management_page_metadata_is_available.
					'menu_label' => 'Socios',
					'page_title' => 'Socios',
				),
				'extraescolares' => array(
					'slug'       => 'anpa-socios-extraescolares',
					'menu_label' => 'Extraescolares',
					'page_title' => 'Extraescolares',
				),
				'contidos'       => array(
					'slug'       => 'anpa-socios-contidos',
					'menu_label' => 'Contidos da web',
					'page_title' => 'Contidos da web',
				),
				'settings'       => array(
					'slug'       => 'anpa-socios-settings',
					'menu_label' => 'Axustes xerais',
					'page_title' => 'Axustes xerais',
				),
				'documentation'  => array(
					'slug'       => 'anpa-socios-docs',
					'menu_label' => 'Axuda',
					'page_title' => 'Axuda',
				),
			),
			ANPA_Socios_Admin_Nav::plugin_submenus()
		);
	}

	/**
	 * The configurable top-level opens a distinct plugin overview. Management,
	 * Axustes and Axuda (the former Documentación) stay stable below it.
	 */
	public function test_register_menu_uses_configurable_sidebar_label_and_management_callback(): void {
		$settings   = file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
		$management = file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-management-page.php' );

		$this->assertStringContainsString( 'public const OVERVIEW_SLUG', $settings );
		// 1.134.0: the top level now renders «Inicio» (ANPA_Socios_Admin_Inicio_Page); the old overview cards are gone.
		$this->assertStringContainsString( "array( 'ANPA_Socios_Admin_Inicio_Page', 'render' )", $settings );
		$this->assertStringContainsString(
			"ANPA_Socios_Admin_Management_Page::register_menu( self::OVERVIEW_SLUG, self::CAP );",
			$settings
		);
		// 1.134.0: the first submenu entry («Inicio») shares the top-level slug, so it is no longer removed.
		$this->assertStringNotContainsString( 'remove_submenu_page( self::OVERVIEW_SLUG, self::OVERVIEW_SLUG )', $settings );
		$this->assertStringNotContainsString( 'Axustes — %s', $settings );
		$this->assertStringNotContainsString( 'Documentación — %s', $settings );
		$this->assertGreaterThanOrEqual( 3, substr_count( $settings, 'ANPA_Socios_Config::MENU_NAME_MAX_LENGTH' ) );
		// 1.133.0: submenu label and page title are «Socios».
		$this->assertStringContainsString( "esc_html__( 'Socios', 'anpa-socios' )", $management );
		$this->assertStringContainsString( "array( __CLASS__, 'render_page' )", $management );
		$this->assertStringContainsString( "self::MANAGEMENT_SLUG", $management );

	}

	public function test_register_menu_emits_the_final_wordpress_menu_contract(): void {
		$GLOBALS['anpa_socios_admin_nav_options']       = array();
		$GLOBALS['anpa_socios_admin_nav_menu_calls']    = array();
		$GLOBALS['anpa_socios_admin_nav_submenu_calls'] = array();
		$GLOBALS['anpa_socios_admin_nav_removed_submenus'] = array();

		ANPA_Socios_Admin_Settings::register_menu();

		$this->assertCount( 1, $GLOBALS['anpa_socios_admin_nav_menu_calls'] );
		$this->assertSame(
			array(
				'ANPA Socios',
				'Xestión ANPA',
				'manage_options',
				'anpa-socios',
				// 1.134.0: «Inicio» is the top-level page.
				array( 'ANPA_Socios_Admin_Inicio_Page', 'render' ),
				'dashicons-groups',
				58,
			),
			$GLOBALS['anpa_socios_admin_nav_menu_calls'][0]
		);

		// 1.111.0: Xestión and Extraescolares first; the templates page is
		// registered (it is opened from Correos e avisos) but leaves the menu.
		// 1.134.0: «Inicio» (same slug as the top level) is the first entry, then Socios.
		$this->assertSame(
			array( 'anpa-socios', 'anpa-socios-management', 'anpa-socios-extraescolares', 'anpa-socios-templates' ),
			array_column( $GLOBALS['anpa_socios_admin_nav_submenu_calls'], 4 )
		);
		// 1.114.0: the templates page stays under the plugin menu during
		// admin_menu (removing it then left WordPress refusing the page); it
		// leaves the side menu at admin_head.
		$this->assertSame( 'anpa-socios', $GLOBALS['anpa_socios_admin_nav_submenu_calls'][3][0] );
		// 1.134.0: the top-level entry stays in the submenu as «Inicio», so nothing is removed during admin_menu.
		$this->assertSame( array(), $GLOBALS['anpa_socios_admin_nav_removed_submenus'] );
		ANPA_Socios_Admin_Settings::quitar_ocultas_do_menu();
		$this->assertSame(
			array( array( 'anpa-socios', 'anpa-socios-templates' ) ),
			$GLOBALS['anpa_socios_admin_nav_removed_submenus']
		);

		// Colaboradores (priority 30) comes in between; then Contidos da web and
		// Axustes xerais, and «Axuda» closes the menu.
		ANPA_Socios_Admin_Settings::register_menu_tail();
		ANPA_Socios_Admin_Settings::register_help_menu();

		$this->assertSame(
			array( 'anpa-socios', 'anpa-socios-management', 'anpa-socios-extraescolares', 'anpa-socios-templates', 'anpa-socios-contidos', 'anpa-socios-settings', 'anpa-socios-docs' ),
			array_column( $GLOBALS['anpa_socios_admin_nav_submenu_calls'], 4 )
		);
		$this->assertSame(
			// 1.133.0: the first entry is «Socios» (was «Xestión»).
			// 1.134.0: «Inicio» comes first.
			array( 'Inicio', 'Socios', 'Extraescolares', 'Plantillas dos correos', 'Contidos da web', 'Axustes xerais', 'Axuda' ),
			array_column( $GLOBALS['anpa_socios_admin_nav_submenu_calls'], 2 )
		);
		$this->assertNotContains( 'ANPA Socios', array_column( $GLOBALS['anpa_socios_admin_nav_submenu_calls'], 2 ) );

		$settings = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
		$this->assertSame( 40, ANPA_Socios_Admin_Settings::TAIL_MENU_PRIORITY );
		$this->assertStringContainsString( "add_action( 'admin_menu', array( __CLASS__, 'register_menu_tail' ), self::TAIL_MENU_PRIORITY );", $settings );
		$colab = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php' );
		$this->assertSame( 1, preg_match( "/add_action\( 'admin_menu', array\( __CLASS__, 'register_menu' \), (\d+) \);/", $colab, $m ) );
		$this->assertLessThan( ANPA_Socios_Admin_Settings::TAIL_MENU_PRIORITY, (int) $m[1], 'Colaboradores before Contidos da web' );
		// 1.134.0: the old start page no longer redirects to Socios (it IS Inicio now).
		$this->assertStringNotContainsString( 'redirect_overview', $settings );
		$this->assertStringContainsString( "add_action( 'load-' . \$axustes, array( __CLASS__, 'redirect_legacy_settings' ) );", $settings );
	}

	/**
	 * 1.106.0: «Axuda» is hooked after every module screen, and the
	 * collaborators screen before it.
	 */
	public function test_help_menu_is_hooked_after_the_modules(): void {
		$settings = file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
		$colab    = file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php' );

		$this->assertSame( 9999, ANPA_Socios_Admin_Settings::HELP_MENU_PRIORITY );
		$this->assertStringContainsString( "add_action( 'admin_menu', array( __CLASS__, 'register_help_menu' ), self::HELP_MENU_PRIORITY );", $settings );
		$this->assertSame( 1, preg_match( "/add_action\( 'admin_menu', array\( __CLASS__, 'register_menu' \), (\d+) \);/", $colab, $m ) );
		$this->assertLessThan( ANPA_Socios_Admin_Settings::HELP_MENU_PRIORITY, (int) $m[1] );
	}

	/**
	 * 1.134.0: the explanatory overview (cards «Socios», «Extraescolares»,
	 * «Axustes», «Axuda») was replaced by «Inicio»: the pending work and the
	 * figures. The menu itself still reaches the three destinations.
	 */
	public function test_overview_is_replaced_by_inicio_and_the_menu_still_links_the_destinations(): void {
		$settings = file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );

		$this->assertStringNotContainsString( 'function render_overview_page', $settings );
		$this->assertStringNotContainsString( 'Este plugin centraliza', $settings );
		$this->assertFileExists( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-inicio-page.php' );
		$this->assertStringContainsString( "'Axustes xerais'", $settings );
		$this->assertStringContainsString( "'Axuda'", $settings );
		$this->assertContains( 'Socios', array_column( ANPA_Socios_Admin_Nav::plugin_submenus(), 'menu_label' ) );
	}

	public function test_management_requires_completed_setup(): void {
		$this->assertFalse( ANPA_Socios_Admin_Nav::can_access_management( false ) );
		$this->assertTrue( ANPA_Socios_Admin_Nav::can_access_management( true ) );
	}

	public function test_clean_install_management_redirect_is_wired_and_old_warning_removed(): void {
		$management = file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-management-page.php' );
		$plugin     = file_get_contents( dirname( __DIR__ ) . '/anpa-socios.php' );

		$this->assertStringContainsString( 'ANPA_Socios_Banking_Key::is_configured()', $management );
		$this->assertStringContainsString( 'wp_safe_redirect', $management );
		$this->assertStringNotContainsString( 'Un admin debe executar o setup da clave', $plugin );
	}

	public function test_import_targets_are_read_only_planning_targets(): void {
		$this->assertSame(
			array( 'socios', 'fillos', 'empresas', 'actividades', 'matriculas' ),
			array_keys( ANPA_Socios_Admin_Nav::import_targets() )
		);
	}

	public function test_export_actions_are_attached_to_domain_sections_not_listados(): void {
		$actions = ANPA_Socios_Admin_Nav::management_export_actions();

		$this->assertArrayHasKey( 'socios', $actions );
		$this->assertSame( 'Socios/as CSV', $actions['socios']['csv']['label'] );
		$this->assertSame( 'Descargar Socios IBAN', $actions['socios']['sensitive_full']['label'] );
		$this->assertSame( true, $actions['socios']['sensitive_full']['requires_passphrase'] );
		$this->assertArrayNotHasKey( 'listados', $actions );
	}

	public function test_docs_sections_cover_operator_help_topics(): void {
		$this->assertSame(
			array(
				'posta-en-marcha',
				'ciclo-curso',
				'socios',
				'extraescolares',
				// 1.112.0: 'colaboradores' comes from its module (anpa_socios_axuda_seccions).
				'comunicacions',
				'exportacions-copias',
				'privacidade-seguridade',
				'manual-familias',
				'checklist-admins',
			),
			array_keys( ANPA_Socios_Admin_Nav::docs_sections() )
		);

		$sections = ANPA_Socios_Admin_Nav::docs_sections();
		$this->assertSame( 'Posta en marcha', $sections['posta-en-marcha'] );
		$this->assertSame( 'Privacidade e seguridade', $sections['privacidade-seguridade'] );
	}
}
