<?php
/**
 * 1.136.0 (T6, S4, step 2): Axustes xerais and Contidos da web use the common
 * look: header + lead, section cards (anpa-ui-card), no inline styles, no
 * accent literals, and the orange h2 bar of admin_styles() is gone.
 *
 * Static source checks (the repo's usual style for admin markup).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Axustes_Imaxe_1136 extends TestCase {

	private function src(): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php' );
	}

	private function css(): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/admin-ui.css' );
	}

	/** The settings screens, i.e. everything before the «Axuda» page. */
	private function pantallas(): string {
		$s = $this->src();
		$i = strpos( $s, 'public static function render_docs_page' );
		$this->assertNotFalse( $i );

		return substr( $s, 0, (int) $i );
	}

	private function fn( string $nome ): string {
		$s = $this->src();
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $nome );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	public function test_no_accent_literals_in_the_settings_file(): void {
		$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', $this->src() );
	}

	public function test_no_inline_style_attributes_are_left(): void {
		// No dynamic value is printed in these screens, so no style="" is kept.
		$this->assertSame( 0, substr_count( $this->src(), 'style="' ) );
		$this->assertSame( 0, substr_count( $this->src(), "style=\\\"" ) );
	}

	public function test_section_headings_are_cards(): void {
		$s    = $this->pantallas();
		$s    = str_replace( $this->fn( 'card_open' ), '', $s );
		$this->assertSame( 0, preg_match( '/(echo|printf)\( \'<h2/', $s ), 'every section h2 goes through card_open()' );
		$this->assertStringContainsString( 'anpa-ui-card', $this->fn( 'card_open' ) );
		foreach ( array( 'render_config_asociacion', 'render_config_socios', 'render_config_correos', 'render_avisos_xunta', 'render_tab_cursos', 'render_tab_localizacion', 'render_tab_contenido', 'render_subsection_retencion', 'render_subsection_copias', 'render_subsection_ferramentas', 'render_subsection_actualizacions', 'render_tab_xeral', 'render_config_extraescolares' ) as $f ) {
			$this->assertStringContainsString( 'self::card_open(', $this->fn( $f ), $f );
			$this->assertStringContainsString( 'self::card_close();', $this->fn( $f ), $f );
		}
	}

	public function test_both_pages_have_header_with_lead(): void {
		$this->assertStringContainsString( 'anpa-ui-header', $this->fn( 'cabeceira' ) );
		$this->assertStringContainsString( 'anpa-ui-header__lead', $this->fn( 'cabeceira' ) );
		$this->assertStringContainsString( 'wp-header-end', $this->fn( 'cabeceira' ), 'WP keeps placing its notices after the header' );
		$this->assertStringContainsString( "self::cabeceira( __( 'Axustes xerais', 'anpa-socios' )", $this->fn( 'render_settings_page' ) );
		$this->assertStringContainsString( "self::cabeceira( __( 'Contidos da web', 'anpa-socios' )", $this->fn( 'render_contidos_page' ) );
	}

	public function test_tabs_stay_the_wp_nav_tab_wrapper(): void {
		$this->assertStringContainsString( 'class="nav-tab-wrapper"', $this->fn( 'render_tabs' ) );
		$this->assertStringContainsString( 'class="nav-tab-wrapper"', $this->fn( 'render_contidos_page' ) );
		$this->assertStringContainsString( 'nav-tab-active', $this->fn( 'render_tabs' ) );
	}

	public function test_orange_h2_bar_is_gone_and_styles_live_in_the_shared_sheet(): void {
		$s = $this->src();
		$this->assertStringNotContainsString( 'function admin_styles', $s );
		$this->assertStringNotContainsString( 'admin_styles()', $s );
		$this->assertStringNotContainsString( 'h2:not(.nav-tab-wrapper)', $s );
		$this->assertStringNotContainsString( 'border-left: 4px solid', $this->pantallas() );
		$css = $this->css();
		$this->assertDoesNotMatchRegularExpression( '/\.anpa-cfg h2:not/', $css );
		foreach ( array( '.anpa-ui-stack', '.anpa-ui-help', '.anpa-cfg .nav-tab-active', '.anpa-cfg .anpa-ui-card .form-table', '.anpa-section-link', '.anpa-cfg .notice-success' ) as $sel ) {
			$this->assertStringContainsString( $sel, $css, $sel );
		}
	}

	public function test_danger_zone_is_the_zona_sensible_card_with_one_destructive_button(): void {
		$f = $this->fn( 'render_subsection_copias' );
		$this->assertStringContainsString( "self::card_open( __( 'Zona sensible', 'anpa-socios' ), 'warn' )", $f );
		$this->assertStringContainsString( 'button-link-delete', $f );
		$this->assertStringContainsString( 'anpa_socios_wipe', $f, 'same action and nonce' );
	}

	public function test_no_form_has_two_primary_buttons(): void {
		foreach ( explode( "echo '<form", $this->pantallas() ) as $i => $trozo ) {
			if ( 0 === $i ) {
				continue;
			}
			$fin        = strpos( $trozo, "echo '</form>'" );
			$formulario = false === $fin ? $trozo : substr( $trozo, 0, (int) $fin );
			$this->assertLessThanOrEqual( 1, substr_count( $formulario, ", 'primary'" ) + substr_count( $formulario, 'button-primary' ), substr( $formulario, 0, 90 ) );
		}
	}

	public function test_destructive_row_buttons_keep_the_class_the_scripts_use(): void {
		$s = $this->src();
		foreach ( array( 'anpa-remove-doc', 'anpa-remove-link', 'anpa-remove-item' ) as $c ) {
			$this->assertStringContainsString( 'button-link-delete ' . $c, $s, $c );
		}
	}

	/** Step 2 visual fixes (LXC check): the editable tables scroll inside the card. */
	public function test_contidos_tables_sit_in_a_scroll_wrapper_and_keep_their_tbody_for_the_scripts(): void {
		foreach ( array( 'render_documentos_form' => 'anpa-documentos-table', 'render_enlaces_form' => 'anpa-enlaces-table', 'render_comedor_items_form' => 'anpa-comedor-table', 'render_libros_items_form' => 'anpa-libros-table' ) as $fn => $tabla ) {
			$f = $this->fn( $fn );
			$this->assertStringContainsString( '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table ' . $tabla . '">', $f, $fn );
			$this->assertStringContainsString( '</tbody></table></div>', $f, $fn );
			$this->assertStringContainsString( 'document.querySelector(".' . $tabla . ' tbody")', $f, 'new rows go into the same tbody' );
		}
		// 1.136.0 (step 4b): the Xunta directiva table now has its own .anpa-ui-table-scroll
		// wrapper (see Test_ANPA_Socios_Paxinas_Imaxe_1136), so the display:block CSS trick is gone.
		$this->assertStringNotContainsString( 'form.anpa-form > table.widefat', $this->css() );
		$css = $this->css();
		$this->assertMatchesRegularExpression( '/\.anpa-ui-table-scroll\s*\{[^}]*overflow-x:\s*auto/', $css );
		$this->assertMatchesRegularExpression( '/anpa-libros-table input[^{]*\{[^}]*min-width:\s*90px/', $css );
		$this->assertMatchesRegularExpression( '/input\.regular-text[^{]*\{[^}]*min-width:\s*200px/', $css );
	}

	public function test_contidos_sub_labels_are_sub_headings_with_one_class(): void {
		foreach ( array( 'render_documentos_form', 'render_enlaces_form', 'render_comedor_items_form', 'render_libros_items_form' ) as $fn ) {
			$this->assertStringContainsString( "echo '<h3 class=\"anpa-ui-subhead\">'", $this->fn( $fn ), $fn );
		}
		$this->assertStringContainsString( '<h3 class="anpa-ui-subhead">%s</h3>', $this->fn( 'render_tab_contenido' ) );
		$this->assertMatchesRegularExpression( '/\.anpa-cfg h3\.anpa-ui-subhead\s*\{[^}]*font-size:\s*13px;[^}]*font-weight:\s*600/', $this->css() );
	}

	public function test_zona_sensible_warn_rule_wins_inside_anpa_cfg(): void {
		$this->assertMatchesRegularExpression( '/\.anpa-cfg \.anpa-ui-card--warn\s*\{[^}]*border-top-color:\s*var\(--anpa-admin-warn\)/', $this->css() );
	}

	public function test_tabs_wrap_at_600px_and_the_restore_file_input_has_a_label_in_a_form_row(): void {
		$this->assertMatchesRegularExpression( '/@media \(max-width: 600px\)\s*\{[^@]*\.anpa-cfg \.nav-tab-wrapper\s*\{[^}]*flex-wrap:\s*wrap/', $this->css() );
		$this->assertStringContainsString( '<tr><th scope="row"><label for="rs-file">', $this->fn( 'render_subsection_copias' ) );
	}
}
