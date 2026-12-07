<?php
/**
 * 1.136.0 (T6 step 1b, S4): showMessage() renders the common toast
 * (.anpa-ui-toast > .anpa-ui-notice) and buildTable() uses the common table,
 * empty-state and badge classes. Static JS-source tests, like the rest of the suite.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Toast_Taboa_1136 extends TestCase {

	private function asset( string $rel ): string {
		return str_replace( "\r\n", "\n", (string) file_get_contents( dirname( __DIR__ ) . '/assets/' . $rel ) );
	}

	/** Source between two markers of admin-management.js. */
	private function slice( string $from, string $to ): string {
		$js    = $this->asset( 'js/admin-management.js' );
		$start = strpos( $js, $from );
		$this->assertNotFalse( $start, $from );
		$end = strpos( $js, $to, $start );
		$this->assertNotFalse( $end, $to );
		return substr( $js, $start, $end - $start );
	}

	private function show_message(): string {
		return $this->slice( 'function showMessage(', 'function clearMessage(' );
	}

	public function test_toast_container_is_created_once_and_appended_to_body(): void {
		$js = $this->asset( 'js/admin-management.js' );
		$this->assertStringContainsString( 'function getToastContainer(', $js );
		$fn = $this->slice( 'function getToastContainer(', 'function showMessage(' );
		$this->assertStringContainsString( "'anpa-ui-toast'", $fn );
		$this->assertStringContainsString( 'document.body.appendChild(', $fn );
		$this->assertMatchesRegularExpression( '/if \(!toastEl[^)]*\)/', $fn, 'Created once, then reused.' );
		$this->assertSame( 1, substr_count( $js, "'anpa-ui-toast'" ) );
	}

	public function test_show_message_keeps_its_signature(): void {
		$this->assertStringContainsString( 'function showMessage(text, type) {', $this->asset( 'js/admin-management.js' ) );
	}

	public function test_notice_type_mapping_and_roles(): void {
		$fn  = $this->show_message();
		$all = $this->asset( 'js/admin-management.js' );
		foreach ( array( "success: 'ok'", "info: 'info'", "warning: 'warn'", "error: 'err'" ) as $pair ) {
			$this->assertStringContainsString( $pair, $all );
		}
		$this->assertStringContainsString( "'anpa-ui-notice anpa-ui-notice--' +", $fn );
		$this->assertStringContainsString( "setAttribute('role', persistent ? 'alert' : 'status')", $fn );
		$this->assertMatchesRegularExpression( "/persistent = [^;]*'warn'[^;]*'err'|persistent = [^;]*'err'[^;]*'warn'/", $fn, 'Warnings and errors are the persistent ones (role=alert).' );
	}

	public function test_only_success_and_info_auto_hide_after_five_seconds(): void {
		$fn = $this->show_message();
		$this->assertSame( 1, substr_count( $fn, 'setTimeout(' ) );
		$this->assertStringContainsString( '5000', $fn );
		$this->assertMatchesRegularExpression( '/if \(!persistent\) \{[^}]*setTimeout\(/', $fn, 'The timer only exists on the non-persistent branch.' );
	}

	public function test_persistent_messages_get_a_pechar_close_button(): void {
		$fn = $this->show_message();
		$this->assertMatchesRegularExpression( '/if \(persistent\) \{[^}]*createElement\(\'button\'\)/s', $fn );
		$this->assertStringContainsString( "setAttribute('aria-label', 'Pechar')", $fn );
		$this->assertStringContainsString( "setAttribute('type', 'button')", $fn );
		$this->assertStringContainsString( "addEventListener('click'", $fn );
		$this->assertStringContainsString( 'removeChild(', $fn );
	}

	public function test_message_text_goes_in_through_text_content_only(): void {
		$fn = $this->show_message();
		$this->assertStringContainsString( '.textContent = text', $fn );
		$this->assertStringNotContainsString( 'innerHTML', $fn );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $fn );
	}

	public function test_empty_text_creates_no_toast_and_messages_stack(): void {
		$fn = $this->show_message();
		$this->assertMatchesRegularExpression( '/if \(!text\) \{[^\n]*return; \}/', $fn );
		$this->assertStringContainsString( 'appendChild(notice)', $fn );
	}

	public function test_legacy_in_page_element_is_kept_but_no_longer_written(): void {
		$js = $this->asset( 'js/admin-management.js' );
		$this->assertStringContainsString( "document.getElementById('anpa-mgmt-message')", $js );
		$this->assertStringNotContainsString( 'msgEl.setAttribute', $js );
		$this->assertStringContainsString( 'id="anpa-mgmt-message" class="anpa-mgmt-message"', (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-management-page.php' ) );
	}

	public function test_toast_close_button_style_exists_without_new_motion(): void {
		$css = $this->asset( 'css/admin-ui.css' );
		$this->assertStringContainsString( '.anpa-ui-notice__close', $css );
		$this->assertStringContainsString( '.anpa-ui-notice__text', $css );
		$this->assertStringNotContainsString( 'transition', $css, 'No animation, so prefers-reduced-motion needs nothing.' );
	}

	public function test_build_table_adds_common_classes_and_keeps_the_old_ones(): void {
		$fn = $this->slice( 'function buildTable(', '* Prepends a grouped header row' );
		$this->assertStringContainsString( "table.className = 'anpa-mgmt-table anpa-ui-table';", $fn );
		$this->assertStringContainsString( "actionsTd.className = 'anpa-mgmt-actions anpa-ui-table__actions';", $fn );
		$this->assertStringContainsString( 'tr._actionsCell = actionsTd;', $fn );
		$this->assertStringContainsString( 'function buildTable(rows, cols, sortState, onSortClick, rowDecorator, options) {', $fn );
	}

	public function test_empty_state_uses_common_class_and_keeps_text_and_old_class(): void {
		$fn = $this->slice( 'function emptyEl(', 'function showLoading(' );
		$this->assertStringContainsString( "'anpa-mgmt-empty anpa-ui-empty'", $fn );
		$this->assertStringContainsString( 'p.textContent = text;', $fn );
	}

	public function test_badge_is_opt_in_per_column_and_text_stays_visible(): void {
		$fn = $this->slice( 'function buildTable(', '* Prepends a grouped header row' );
		$this->assertStringContainsString( 'options && options.badge', $fn );
		$this->assertStringContainsString( "'anpa-ui-badge anpa-ui-badge--' +", $fn );
		$this->assertStringContainsString( 'badge.textContent = td.textContent', $fn );
		$this->assertStringNotContainsString( 'innerHTML', $fn );
	}

	public function test_badge_mapping_of_known_status_values(): void {
		$tbl = $this->asset( 'js/admin-table.js' );
		$this->assertStringContainsString( 'function badgeType(', $tbl );
		$this->assertStringContainsString( 'badgeType: badgeType', $tbl );
		$this->assertMatchesRegularExpression( "/activo: 'ok'.*aprobada: 'ok'.*confirmada: 'ok'/s", $tbl );
		$this->assertStringContainsString( "pendente: 'warn'", $tbl );
		$this->assertMatchesRegularExpression( "/baixa: 'err'.*rexeitada: 'err'/s", $tbl );
		$this->assertStringContainsString( "'neutral'", $tbl );
		$this->assertStringContainsString( 'AnpaAdminTable.badgeType', str_replace( 'tbl.badgeType', 'AnpaAdminTable.badgeType', $this->asset( 'js/admin-management.js' ) ) );
	}

	public function test_badge_mapping_runs_in_node(): void {
		$node = trim( (string) shell_exec( 'node --version 2>&1' ) );
		if ( 0 !== strpos( $node, 'v' ) ) {
			$this->markTestSkipped( 'node not available' );
		}
		$file = dirname( __DIR__ ) . '/assets/js/admin-table.js';
		$code = 'const t=require(' . json_encode( $file ) . ');'
			. 'console.log(JSON.stringify(["activo","Aprobada","confirmada","pendente","baixa","rexeitada","outro","",null].map(t.badgeType)));';
		$base   = tempnam( sys_get_temp_dir(), 'anpa' );
		$script = $base . '.js';
		file_put_contents( $script, $code );
		$out = trim( (string) shell_exec( 'node ' . escapeshellarg( $script ) . ' 2>&1' ) );
		unlink( $script );
		unlink( $base );
		$this->assertSame( '["ok","ok","ok","warn","err","err","neutral","neutral","neutral"]', $out );
	}

	public function test_sort_and_page_helpers_still_exported(): void {
		$tbl = $this->asset( 'js/admin-table.js' );
		$this->assertStringContainsString( 'return { sortRows: sortRows, pageSlice: pageSlice, badgeType: badgeType };', $tbl );
	}
}
