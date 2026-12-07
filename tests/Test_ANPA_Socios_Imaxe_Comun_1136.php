<?php
/**
 * 1.136.0 (T6, S4): shared accent variables and the common component layer
 * (`anpa-ui-*`) in admin-ui.css, enqueued on every plugin admin screen.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Imaxe_Comun_1136 extends TestCase {

	private function css( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/' . $name );
	}

	public function test_accent_variables_defined_once_with_alias(): void {
		$css = $this->css( 'admin-ui.css' );
		$this->assertSame( 1, preg_match_all( '/--anpa-admin-brand:\s*#e67e22\s*;/i', $css ) );
		$this->assertSame( 1, preg_match_all( '/--anpa-admin-warn:\s*#d98300\s*;/i', $css ) );
		$this->assertMatchesRegularExpression( '/--anpa-admin-accent:\s*var\(--anpa-admin-brand,\s*#e67e22\)\s*;/', $this->css( 'admin-compact.css' ) );
	}

	public function test_no_accent_literals_outside_the_definitions(): void {
		foreach ( array( 'admin-ui.css', 'admin-management.css', 'colab-admin.css' ) as $file ) {
			$css = preg_replace( '/--anpa-admin-(brand|warn):\s*#[0-9a-f]{6}\s*;/i', '', $this->css( $file ) );
			$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', (string) $css, $file );
		}
	}

	public function test_component_classes_exist_in_shared_sheet(): void {
		$css     = $this->css( 'admin-ui.css' );
		$classes = array(
			'anpa-ui-header', 'anpa-ui-card', 'anpa-ui-btn', 'anpa-ui-btn--primary', 'anpa-ui-btn--danger',
			'anpa-ui-btn--link', 'anpa-ui-btn--sm', 'anpa-ui-notice', 'anpa-ui-notice--ok', 'anpa-ui-notice--warn',
			'anpa-ui-notice--err', 'anpa-ui-notice--info', 'anpa-ui-toast', 'anpa-ui-badge', 'anpa-ui-badge--ok',
			'anpa-ui-badge--warn', 'anpa-ui-badge--err', 'anpa-ui-badge--neutral', 'anpa-ui-table',
			'anpa-ui-table__actions', 'anpa-ui-empty', 'anpa-ui-row',
		);
		foreach ( $classes as $class ) {
			$this->assertStringContainsString( '.' . $class, $css, $class );
		}
		$this->assertStringContainsString( ':focus-visible', $css );
		$this->assertStringContainsString( 'min-height: 44px', $css );
		$this->assertStringContainsString( '220px', $css );
	}

	public function test_dialog_buttons_share_the_btn_rules(): void {
		$this->assertMatchesRegularExpression( '/\.anpa-mgmt-dialogo-accions button[^{]*\{/', $this->css( 'admin-ui.css' ) );
	}

	private function php( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	public function test_shared_sheet_is_enqueued_and_hooked(): void {
		$php = $this->php( 'includes/class-anpa-socios-admin-settings.php' );
		require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php';
		$this->assertTrue( method_exists( 'ANPA_Socios_Admin_Settings', 'enqueue_shared_style' ) );
		$this->assertStringContainsString( "add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_shared_style' ) )", $php );
		$this->assertStringContainsString( "'anpa-socios-admin-ui'", $php );
		$this->assertStringContainsString( 'assets/css/admin-ui.css', $php );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Nav::is_plugin_page(', $php );
		$this->assertFileExists( dirname( __DIR__ ) . '/assets/css/admin-ui.css' );
	}

	public function test_screen_gate_covers_every_plugin_page(): void {
		// Inicio, Socios, Extraescolares, Colaboradores, Contidos, Axustes, Axuda.
		foreach ( array( 'anpa-socios', 'anpa-socios-management', 'anpa-socios-extraescolares', 'anpa-socios-colab', 'anpa-socios-contidos', 'anpa-socios-settings', 'anpa-socios-docs' ) as $slug ) {
			$this->assertTrue( ANPA_Socios_Admin_Nav::is_plugin_page( $slug ), $slug );
		}
		foreach ( array( '', 'options-general', 'anpa-other', 'plugins' ) as $slug ) {
			$this->assertFalse( ANPA_Socios_Admin_Nav::is_plugin_page( $slug ), $slug );
		}
	}

	public function test_admin_sheets_depend_on_the_shared_one(): void {
		foreach ( array( 'includes/class-anpa-socios-admin-inicio-page.php', 'includes/class-anpa-socios-admin-management-page.php' ) as $file ) {
			$this->assertMatchesRegularExpression( "/admin-management\.css',\s*array\( 'anpa-socios-admin-ui' \)/", $this->php( $file ), $file );
		}
		$this->assertStringContainsString( "colab-admin.css', ANPA_SOCIOS_PLUGIN_FILE ), array( 'anpa-socios-admin-ui' )", $this->php( 'includes/class-anpa-socios-colab-admin.php' ) );
	}
}
