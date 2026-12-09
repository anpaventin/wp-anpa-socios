<?php
/**
 * 1.136.0 (T6, S4): 375px fixes found by the LXC check. Static source checks.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Movil_1136 extends TestCase {

	private function css(): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/admin-ui.css' );
	}

	public function test_table_cells_have_no_fixed_height(): void {
		$css = $this->css();
		$this->assertSame( 1, preg_match( '/^\.anpa-ui-table td \{([^}]*)\}/m', $css, $m ) );
		$this->assertStringNotContainsString( 'height', $m[1], 'a fixed td height makes wrapped buttons spill over the next rows' );
		$this->assertStringContainsString( '.anpa-ui-table tbody tr { height: 44px; min-height: 44px; }', $css, 'rows keep the 44px minimum (table rows grow with content)' );
	}

	public function test_actions_cell_stays_a_table_cell_and_wraps_on_mobile(): void {
		$css = $this->css();
		// .anpa-mgmt-actions is display:flex in admin-management.css; on the table cell it must be a table-cell.
		$this->assertStringContainsString( '.anpa-ui-table td.anpa-ui-table__actions { display: table-cell; }', $css );
		$this->assertMatchesRegularExpression( '/@media \(max-width: 782px\) \{[^@]*\.anpa-ui-table td\.anpa-ui-table__actions \{ white-space: normal; width: auto; \}/', $css );
	}

	public function test_mobile_forms_fit_the_viewport(): void {
		$css = $this->css();
		$this->assertStringContainsString( '.anpa-cfg .anpa-colab-fieldset input.regular-text { min-width: 0; width: 100%; }', $css );
		$this->assertStringContainsString( '.anpa-mgmt-form input, .anpa-mgmt-form select, .anpa-mgmt-form textarea { max-width: 100%; }', $css );
		$js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/admin-management.js' );
		$this->assertStringContainsString( "fillosContainer.className = 'anpa-ui-table-scroll';", $js, 'the fillos table scrolls inside the socio form instead of widening it' );
	}
}
