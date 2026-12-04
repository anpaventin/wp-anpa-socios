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

	public function test_member_nav_markup_is_a_tablist_built_from_the_menu(): void {
		$php = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$this->assertStringContainsString( '<nav class="anpa-area-nav anpa-pestanas" data-area-nav data-area-tabs', $php );
		// 1.127.0: the tabs come from ANPA_Socios_Area_Menu (order and variants: Test_ANPA_Socios_Menu_Modulos).
		$this->assertStringContainsString( 'ANPA_Socios_Area_Menu::entradas(', $php );
		$this->assertStringContainsString( 'role="tab" aria-selected="false" aria-controls="anpa-area-panel-', $php );
		foreach ( array( 'inicio' => 'panel', 'extraescolares' => 'extraescolares', 'fillos' => 'fillos', 'carne' => 'carne', 'datos' => 'profile', 'conta' => 'banking' ) as $id => $step ) {
			$this->assertStringContainsString( 'id="anpa-area-panel-' . $id . '" data-step="' . $step . '"', $php, 'the panel the tab controls: ' . $id );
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

	/** Rule block of the shared bar in anpa-base.css (1.129.0, S8). */
	private function bar_rule(): string {
		$base = str_replace( "\r\n", "\n", $this->src( 'assets/css/anpa-base.css' ) );
		$this->assertSame( 1, preg_match( '/\.anpa-colab-app \.anpa-colab-pestanas,\n#anpa-area \.anpa-pestanas \{(.*?)\n\}/s', $base, $m ) );
		return $m[1];
	}

	public function test_the_tab_ring_is_not_clipped_by_the_scrolling_bar(): void {
		$rule = $this->bar_rule();
		$this->assertStringContainsString( 'overflow-x: auto;', $rule, 'the bar still scrolls sideways' );
		// The ring is 3px + 2px offset: the bar leaves room on all four sides (padding) and gives it back (margin).
		$this->assertStringContainsString( 'padding: 0.4rem;', $rule );
		$this->assertStringContainsString( 'margin: -0.4rem -0.4rem 0.6rem;', $rule );
		$base = $this->src( 'assets/css/anpa-base.css' );
		$this->assertStringContainsString( 'outline: 3px solid var(--anpa-focus-ring);', $base );
		$this->assertStringContainsString( 'outline-offset: 2px;', $base );
		// No narrow-screen override that would take the room away again.
		$this->assertStringNotContainsString( 'padding-inline: 0.25rem', $base );
		$this->assertStringNotContainsString( 'padding-inline: 0.25rem', $this->src( 'assets/css/colab.css' ) );
	}

	public function test_there_is_no_grey_rule_under_the_tab_bar(): void {
		$this->assertStringNotContainsString( 'border-bottom', $this->bar_rule() );
	}
}
