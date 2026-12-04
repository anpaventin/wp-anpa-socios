<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 1.126.0 (menu-unificado, Phase B): the shop panel and the member area share
 * one tab-navigation component; «Pechar sesión» is a single control at the top.
 */
final class Test_ANPA_Socios_Pestanas extends TestCase {

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	public function test_the_component_is_registered_once_and_both_pages_depend_on_it(): void {
		$assets = $this->src( 'includes/class-anpa-socios-assets.php' );
		$this->assertSame( 1, substr_count( $assets, 'wp_register_script(' ) );
		$this->assertStringContainsString( "const TABS_SCRIPT = 'anpa-socios-pestanas';", $assets );
		$this->assertStringContainsString( 'assets/js/anpa-pestanas.js', $assets );
		$this->assertStringContainsString( 'ANPA_Socios_Assets::tabs_script()', $this->src( 'includes/class-anpa-socios-area-page.php' ), 'member area (and the unified page through area_script_deps)' );
		$this->assertStringContainsString( 'ANPA_Socios_Assets::tabs_script()', $this->src( 'includes/class-anpa-socios-colab-page.php' ), 'shop panel' );
	}

	public function test_the_component_covers_roles_keys_hash_and_back_button(): void {
		$js = $this->src( 'assets/js/anpa-pestanas.js' );
		foreach ( array( "'tablist'", "'tab'", "'tabpanel'", "'aria-selected'", 'p.tab.tabIndex', "'ArrowLeft'", "'ArrowRight'", "'Home'", "'End'", "addEventListener('hashchange'", "addEventListener('popstate'", 'pushState(' ) as $t ) {
			$this->assertStringContainsString( $t, $js, $t );
		}
	}

	public function test_colab_portal_has_no_tablist_implementation_of_its_own(): void {
		$js = $this->src( 'assets/js/colab-portal.js' );
		foreach ( array( "role: 'tablist'", "role: 'tab'", "role: 'tabpanel'", "'aria-selected'", "'ArrowRight'", "'Home'", "addEventListener('hashchange'", 'popstate' ) as $t ) {
			$this->assertStringNotContainsString( $t, $js, $t );
		}
		$this->assertStringContainsString( 'window.AnpaPestanas.montar(', $js );
	}

	public function test_member_nav_markup_is_a_tablist_in_the_same_order(): void {
		$php = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$this->assertStringContainsString( '<nav class="anpa-area-nav anpa-pestanas" data-area-nav data-area-tabs', $php );
		$order = array(
			'panel'          => array( 'inicio', 'Inicio' ),
			'extraescolares' => array( 'extraescolares', 'Extraescolares' ),
			'fillos'         => array( 'fillos', 'Fillos/as' ),
			'profile'        => array( 'datos', 'Os meus datos' ),
			'banking'        => array( 'conta', 'Conta / IBAN' ),
		);
		$last = 0;
		foreach ( $order as $step => $info ) {
			list( $id, $label ) = $info;
			$tab = 'role="tab" aria-selected="false" aria-controls="anpa-area-panel-' . $id . '" data-nav="' . $step . '"><?php esc_html_e( \'' . $label . '\'';
			$pos = strpos( $php, $tab );
			$this->assertNotFalse( $pos, $step );
			$this->assertGreaterThan( $last, $pos, 'order: ' . $step );
			$last = (int) $pos;
			$this->assertStringContainsString( 'id="anpa-area-panel-' . $id . '" data-step="' . $step . '"', $php, 'the panel the tab controls' );
		}
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( 'window.AnpaPestanas.montar(', $js );
		$this->assertStringContainsString( "padrao: 'inicio'", $js );
	}

	public function test_the_member_area_renders_a_single_logout_at_the_top(): void {
		$php = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$this->assertSame( 1, substr_count( $php, "esc_html_e( 'Pechar sesión'" ) );
		$this->assertSame( 1, substr_count( $php, 'data-action="header-logout"' ) );
		$this->assertStringNotContainsString( 'data-action="empresa-logout"', $php );
		$this->assertStringNotContainsString( 'empresa-logout"]', $this->src( 'assets/js/area.js' ) );
		// Top of the header, before the tab bar, next to «Conectada/o como».
		$this->assertLessThan( strpos( $php, 'data-area-tabs' ), strpos( $php, 'data-action="header-logout"' ) );
		$this->assertLessThan( strpos( $php, 'data-action="header-logout"' ), strpos( $php, 'data-session-email' ) );
	}

	public function test_shared_tab_styles_live_in_the_base_stylesheet(): void {
		$base = $this->src( 'assets/css/anpa-base.css' );
		$this->assertStringContainsString( ".anpa-colab-app .anpa-colab-pestana[aria-selected=\"true\"],\n#anpa-area .anpa-pestanas .anpa-pestana[aria-selected=\"true\"] {", $base );
		$this->assertStringNotContainsString( 'anpa-colab-pestana[aria-selected', $this->src( 'assets/css/colab.css' ) );
		$this->assertStringNotContainsString( 'anpa-area-nav-btn', $this->src( 'assets/css/area.css' ) );
	}
}
