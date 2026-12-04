<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * 1.125.0 (menu-unificado, Phase A): one shared stylesheet owns every --anpa-*
 * token and the base button/box/notice rules.
 */
final class Test_ANPA_Socios_Estilos_Base extends TestCase {

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	public function test_the_base_stylesheet_exists_and_is_registered_once(): void {
		$base = $this->src( 'assets/css/anpa-base.css' );
		$this->assertStringContainsString( '--anpa-accent: #2d6a4f;', $base );
		$this->assertStringContainsString( '--anpa-border: var(--theme-border-color, #d9d9d9);', $base, 'the member-area theme fallbacks are the single source' );

		$assets = $this->src( 'includes/class-anpa-socios-assets.php' );
		$this->assertStringContainsString( "const BASE_STYLE = 'anpa-socios-base';", $assets );
		$this->assertSame( 1, substr_count( $assets, 'wp_register_style(' ) );
		$this->assertStringContainsString( "assets/css/anpa-base.css", $assets );
		$this->assertStringContainsString( "includes/class-anpa-socios-assets.php';", $this->src( 'anpa-socios.php' ) );
	}

	public function test_member_area_and_colab_stylesheets_depend_on_the_base(): void {
		$dep = 'array( ANPA_Socios_Assets::base_style() )';
		$this->assertStringContainsString( "'assets/css/area.css', ANPA_SOCIOS_PLUGIN_FILE ),\n\t\t\t" . $dep, $this->src( 'includes/class-anpa-socios-area-page.php' ) );
		$unified = $this->src( 'includes/class-anpa-socios-unified-page.php' );
		$this->assertStringContainsString( "'assets/css/area.css', ANPA_SOCIOS_PLUGIN_FILE ),\n\t\t\t" . $dep, $unified );
		$this->assertStringContainsString( "'assets/css/unified.css', ANPA_SOCIOS_PLUGIN_FILE ),\n\t\t\t" . $dep, $unified );
		$this->assertStringContainsString( "'assets/css/colab.css', ANPA_SOCIOS_PLUGIN_FILE ), " . $dep, $this->src( 'includes/class-anpa-socios-colab-page.php' ) );
	}

	public function test_no_anpa_custom_property_is_defined_in_more_than_one_css_file(): void {
		$owners = array();
		foreach ( (array) glob( dirname( __DIR__ ) . '/assets/css/*.css' ) as $file ) {
			$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $file ) );
			if ( preg_match_all( '/(--anpa-[a-z0-9-]+)\s*:/', $css, $m ) ) {
				foreach ( array_unique( $m[1] ) as $token ) {
					$owners[ $token ][] = basename( $file );
				}
			}
		}
		$this->assertNotEmpty( $owners );
		foreach ( $owners as $token => $files ) {
			$this->assertCount( 1, $files, $token . ' is defined in: ' . implode( ', ', $files ) );
		}
		foreach ( array( '--anpa-accent', '--anpa-border', '--anpa-text', '--anpa-warning-bg', '--anpa-content-width' ) as $token ) {
			$this->assertSame( array( 'anpa-base.css' ), $owners[ $token ] ?? array(), $token );
		}
	}

	public function test_base_rules_are_written_once_with_grouped_selectors(): void {
		$base = $this->src( 'assets/css/anpa-base.css' );
		$this->assertStringContainsString( "#anpa-area button,\n#anpa-area .anpa-area-actions button,\n.anpa-colab-app .anpa-colab-boton {\n\tbackground: var(--anpa-accent);", $base );
		$this->assertStringContainsString( "#anpa-area .anpa-area-card,\n.anpa-colab-app .anpa-colab-tarxeta {", $base );
		$this->assertStringContainsString( ".anpa-colab-app .anpa-colab-aviso {\n\tborder-left-color: var(--anpa-warning-border);", $base );
		// The module files no longer repeat the colours the base owns.
		$colab = $this->src( 'assets/css/colab.css' );
		$this->assertStringNotContainsString( "--anpa-accent: #", $colab );
		$this->assertStringNotContainsString( "\tbackground: var(--anpa-accent);\n\tcolor: var(--anpa-on-accent);\n\tfont: inherit;", $colab );
	}
}
