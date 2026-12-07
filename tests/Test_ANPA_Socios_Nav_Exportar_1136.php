<?php
/**
 * 1.136.0 (T6 step 4a, S4): Socios and Extraescolares use the WordPress tab
 * pattern (nav-tab-wrapper for the groups, subsubsub links for the sections),
 * the common header, and a «Exportar ▾» disclosure in Socios → Familias →
 * Socios/as. Static source tests plus one render of each page.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Nav_Exportar_1136 extends TestCase {

	private function src( string $rel ): string {
		return str_replace( "\r\n", "\n", (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel ) );
	}

	private function page_html( string $paxina, array $get = array() ): string {
		require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-approvals-handler.php';
		$antes           = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class() {
			public $prefix = 'wp_';
			public function get_col( $q ) { return array(); }
			public function get_var( $q ) { return 0; }
			public function prepare( $q, ...$a ) { return $q; }
		};
		unset( $_GET['page'], $_GET['vista'], $_GET['section'] );
		foreach ( $get as $k => $v ) {
			$_GET[ $k ] = $v;
		}
		ob_start();
		try {
			if ( 'extraescolares' === $paxina ) {
				ANPA_Socios_Admin_Management_Page::render_extraescolares_page();
			} else {
				ANPA_Socios_Admin_Management_Page::render_page();
			}
			return (string) ob_get_clean();
		} finally {
			$GLOBALS['wpdb'] = $antes;
			unset( $_GET['page'], $_GET['vista'], $_GET['section'] );
		}
	}

	public function test_socios_nav_is_wp_tabs_plus_subsubsub_links(): void {
		$html = $this->page_html( 'xestion' );
		$this->assertStringContainsString( '<div class="nav-tab-wrapper" role="tablist" aria-label="Seccións de xestión">', $html );
		$this->assertMatchesRegularExpression( '/<a [^>]*class="nav-tab nav-tab-active"[^>]*role="tab"[^>]*data-group="socios"[^>]*aria-selected="true" tabindex="0">Familias</', $html );
		$this->assertMatchesRegularExpression( '/<a [^>]*class="nav-tab"[^>]*data-group="operacions"[^>]*aria-selected="false" tabindex="-1">Operacións</', $html );
		$this->assertStringContainsString( '<ul class="subsubsub" data-group="socios" aria-label="Familias">', $html );
		$this->assertStringContainsString( '<ul class="subsubsub" data-group="operacions" aria-label="Operacións" hidden>', $html );
		// Current link: .current + aria-current; the others carry neither.
		$this->assertMatchesRegularExpression( '/<a href="[^"]*section=socios" data-section="socios" data-pendentes="0" class="current" aria-current="page">Socios\/as<\/a>/', $html );
		$this->assertMatchesRegularExpression( '/data-section="fillos" data-pendentes="0">Fillos\/as<\/a>/', $html );
		$this->assertSame( 1, substr_count( $html, 'aria-current="page"' ) );
		// The old grouped boxes are gone.
		$this->assertStringNotContainsString( 'anpa-mgmt-nav', $html );
		$this->assertStringNotContainsString( 'role="tab" data-section', $html );
		$this->assertStringContainsString( '<div id="anpa-management-root"', $html );
	}

	public function test_deep_link_selects_the_group_and_link_of_the_section(): void {
		// «Operacións» group opens with its link current; the other group's row is hidden.
		$html = $this->page_html( 'xestion', array( 'section' => 'aprobacions' ) );
		$this->assertMatchesRegularExpression( '/class="nav-tab nav-tab-active"[^>]*data-group="operacions"/', $html );
		$this->assertStringContainsString( '<ul class="subsubsub" data-group="operacions" aria-label="Operacións">', $html );
		$this->assertStringContainsString( '<ul class="subsubsub" data-group="socios" aria-label="Familias" hidden>', $html );
		$this->assertMatchesRegularExpression( '/data-section="aprobacions" data-pendentes="\d+" class="current" aria-current="page">Aprobacións/', $html );
		// Old alias still resolves (baixas → aprobacions), and an unknown one falls back to the first.
		$html = $this->page_html( 'xestion', array( 'section' => 'baixas' ) );
		$this->assertMatchesRegularExpression( '/data-section="aprobacions"[^>]*class="current"/', $html );
		$html = $this->page_html( 'xestion', array( 'section' => 'inventada' ) );
		$this->assertMatchesRegularExpression( '/data-section="socios"[^>]*class="current"/', $html );
		// Tab and link hrefs are the same deep links as before (page + section).
		$this->assertStringContainsString( 'page=anpa-socios-management', $html );
		$this->assertStringContainsString( 'section=importar-listados', $html );
	}

	public function test_extraescolares_tabs_and_axustes_tab(): void {
		$html = $this->page_html( 'extraescolares', array( 'page' => 'anpa-socios-extraescolares' ) );
		$this->assertStringContainsString( 'role="tablist" aria-label="Seccións de extraescolares">', $html );
		$this->assertMatchesRegularExpression( '/class="nav-tab nav-tab-active"[^>]*data-group="extraescolares"[^>]*>Extraescolares</', $html );
		$this->assertStringContainsString( 'section=curso-prazos', $html );
		$this->assertMatchesRegularExpression( '/<a href="[^"]*vista=axustes" class="nav-tab" role="tab" aria-selected="false" tabindex="-1">Axustes<\/a>/', $html );
		$this->assertStringNotContainsString( 'anpa-mgmt-nav', $html );
	}

	public function test_header_is_the_common_one(): void {
		$page = $this->src( 'includes/class-anpa-socios-admin-management-page.php' );
		$this->assertStringContainsString( '<div class="anpa-ui-header"><h1>', $page );
		$this->assertStringContainsString( '<p class="anpa-ui-header__lead">', $page );
		$this->assertStringContainsString( '<hr class="wp-header-end">', $page );
		$html = $this->page_html( 'xestion' );
		$this->assertMatchesRegularExpression( '/<div class="anpa-ui-header"><h1>Socios<\/h1><p class="anpa-ui-header__lead">[^<]+<\/p><\/div>/', $html );
		$html = $this->page_html( 'extraescolares', array( 'page' => 'anpa-socios-extraescolares' ) );
		$this->assertMatchesRegularExpression( '/<div class="anpa-ui-header"><h1>Extraescolares<\/h1><p class="anpa-ui-header__lead">[^<]+<\/p><\/div>/', $html );
	}

	public function test_count_badge_keeps_the_text_for_screen_readers(): void {
		$page = $this->src( 'includes/class-anpa-socios-admin-management-page.php' );
		$this->assertStringContainsString( '<span class="anpa-ui-badge anpa-ui-badge--warn">', $page );
		$this->assertStringContainsString( '<span class="screen-reader-text"> ', $page );
		$this->assertStringContainsString( "esc_html__( 'pendentes', 'anpa-socios' )", $page );
		$js = $this->src( 'assets/js/admin-management.js' );
		$fn = substr( $js, (int) strpos( $js, 'function setNavBadge(' ), 700 );
		$this->assertStringContainsString( "'anpa-ui-badge anpa-ui-badge--warn'", $fn );
		$this->assertStringContainsString( "mk('span', 'screen-reader-text', ' pendentes')", $fn );
		// A tab shows the sum of its links.
		$this->assertStringContainsString( "tab = navEl.querySelector('.nav-tab[data-group=\"'", $js );
		$this->assertStringContainsString( 'total += parseInt(a.getAttribute(\'data-pendentes\'), 10) || 0;', $js );
		$this->assertStringContainsString( "setNavCount('matriculas', 'Matrículas', mats.length);", $js );
		$this->assertStringContainsString( "setNavCount('lista-gmail', 'Lista Gmail'", $js );
		$this->assertStringContainsString( "setNavCount('aprobacions', 'Aprobacións', n);", $js );
	}

	public function test_js_nav_keeps_aria_keyboard_and_deep_links(): void {
		$js = $this->src( 'assets/js/admin-management.js' );
		$this->assertStringContainsString( "var navEl = document.querySelector('.anpa-mgmt-tabs');", $js );
		$nav = substr( $js, (int) strpos( $js, '// Update nav active state' ), 1400 );
		$this->assertStringContainsString( "a.setAttribute('aria-current', 'page')", $nav );
		$this->assertStringContainsString( "a.removeAttribute('aria-current')", $nav );
		$this->assertStringContainsString( "tab.setAttribute('aria-selected', selected ? 'true' : 'false')", $nav );
		$this->assertStringContainsString( 'tab.tabIndex = selected ? 0 : -1;', $nav );
		$this->assertStringContainsString( "a.classList.toggle('current', selected)", $nav );
		foreach ( array( "'ArrowRight'", "'ArrowLeft'", "'Home'", "'End'" ) as $key ) {
			$this->assertStringContainsString( $key, $js );
		}
		// Links are real hrefs: a plain click is handled, a modified one (new tab) is left to the browser.
		$this->assertStringContainsString( 'function plainClick(event)', $js );
		$this->assertStringContainsString( 'event.ctrlKey || event.metaKey', $js );
		// Deep links: the PHP-resolved section, aliases and the other page's sections are kept.
		$this->assertStringContainsString( "navigateTo(cfg.section || 'socios');", $js );
		$this->assertStringContainsString( "var SECTION_ALIASES = { 'cursos-matriculas': 'matriculas', 'baixas': 'aprobacions' };", $js );
		$this->assertStringContainsString( 'window.location.href = cfg.paxinas[section];', $js );
		$this->assertStringNotContainsString( "button[data-section", $js );
	}

	public function test_exportar_disclosure_wraps_the_same_export_handlers(): void {
		$js = $this->src( 'assets/js/admin-management.js' );
		$fn = substr( $js, (int) strpos( $js, 'function addExportMenu(' ), 2600 );
		$this->assertStringContainsString( "mk('button', 'anpa-mgmt-btn anpa-mgmt-btn-secondary', 'Exportar \\u25BE')", $fn );
		$this->assertStringContainsString( "btn.setAttribute('aria-expanded', 'false');", $fn );
		$this->assertStringContainsString( "btn.setAttribute('aria-controls', id);", $fn );
		$this->assertStringContainsString( "btn.setAttribute('aria-expanded', 'true');", $fn );
		$this->assertStringContainsString( "event.key === 'Escape'", $fn );
		$this->assertStringContainsString( "document.addEventListener('click', onOutside, true);", $fn );
		$this->assertStringContainsString( "document.removeEventListener('click', onOutside, true);", $fn );
		$this->assertStringContainsString( 'if (returnFocus) { btn.focus(); }', $fn );
		$this->assertStringContainsString( 'close(true); item.run();', $fn );

		// Socios → Familias → Socios/as: three actions, the same handlers, then the import button.
		$socios = substr( $js, (int) strpos( $js, 'addExportMenu(bar, [' ), 600 );
		$this->assertStringContainsString( "run: function () { exportCsvAction('socios'); }", $socios );
		$this->assertStringContainsString( "run: function () { exportOdsAction('socios'); }", $socios );
		$this->assertStringContainsString( "{ label: 'Descargar Socios IBAN', run: exportSensitive }", $socios );
		$this->assertLessThan( (int) strpos( $socios, "addCsvImportBtn(bar, 'socios');" ), (int) strpos( $socios, 'addExportMenu' ) );
		$this->assertSame( 1, substr_count( $js, 'addExportMenu(bar, [' ) );
		$this->assertStringNotContainsString( "addCsvExportBtn(bar, 'socios'", $js );
		// The other listings keep their two separate buttons, now through the same actions.
		$this->assertStringContainsString( "addCsvExportBtn(bar, 'fillos', allRows, FILLOS_COLS);", $js );
		$this->assertStringContainsString( "btn.addEventListener('click', function () { exportCsvAction(section, onDone); });", $js );
		$this->assertStringContainsString( "ods.addEventListener('click', function () { exportOdsAction(section, onDone); });", $js );
		$this->assertStringContainsString( "exportServerCsv(section, 'anpa-' + section + '.csv', onDone);", $js );
		$this->assertStringContainsString( "anpaAdminFetch('export/' + section + '?formato=ods')", $js );
	}

	public function test_css_has_no_old_nav_and_styles_the_new_one(): void {
		$mgmt = $this->src( 'assets/css/admin-management.css' );
		$ui   = $this->src( 'assets/css/admin-ui.css' );
		$this->assertStringNotContainsString( 'anpa-mgmt-nav', $mgmt );
		$this->assertStringContainsString( '.anpa-mgmt-tabs .nav-tab-wrapper', $ui );
		$this->assertStringContainsString( '.anpa-mgmt-tabs .subsubsub', $mgmt );
		$this->assertStringContainsString( '.anpa-mgmt-export__list[hidden] { display: none; }', $mgmt );
		$this->assertStringContainsString( '.anpa-mgmt-export__item:focus-visible', $mgmt );
	}
}
