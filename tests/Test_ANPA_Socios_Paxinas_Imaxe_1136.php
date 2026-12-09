<?php
/**
 * 1.136.0 (T6, S4, step 4b): Módulos, Estrutura escolar, Asistente, Xunta
 * directiva and Plantillas dos correos use the common look: cards with an h2,
 * tables in the scroll wrapper, status badges, no inline <style>, no style=""
 * and no accent literals (all of it lives in assets/css/admin-ui.css).
 *
 * Static source checks (the repo's usual style for admin markup).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Paxinas_Imaxe_1136 extends TestCase {

	private const FICHEIROS = array(
		'modulos'    => 'includes/class-anpa-socios-modulos.php',
		'estrutura'  => 'includes/class-anpa-socios-estrutura-escolar-page.php',
		'asistente'  => 'includes/class-anpa-socios-asistente-page.php',
		'xunta'      => 'includes/class-anpa-socios-xunta-directiva-page.php',
		'plantillas' => 'includes/class-anpa-socios-email-templates-page.php',
	);

	private function src( string $clave ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . self::FICHEIROS[ $clave ] );
	}

	private function css(): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/admin-ui.css' );
	}

	private function fn( string $clave, string $nome ): string {
		$s = $this->src( $clave );
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $nome );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	/** @return array<string,array{0:string}> */
	public static function ficheiros(): array {
		$r = array();
		foreach ( array_keys( self::FICHEIROS ) as $k ) {
			$r[ $k ] = array( $k );
		}

		return $r;
	}

	/** @dataProvider ficheiros */
	public function test_no_accent_literals( string $k ): void {
		$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', $this->src( $k ) );
	}

	/** @dataProvider ficheiros */
	public function test_no_inline_style_block( string $k ): void {
		$this->assertSame( 0, substr_count( $this->src( $k ), '<style' ), $k );
	}

	/** @dataProvider ficheiros */
	public function test_no_style_attributes_since_none_of_these_screens_prints_a_dynamic_value( string $k ): void {
		$this->assertSame( 0, substr_count( $this->src( $k ), 'style="' ), $k );
		$this->assertSame( 0, substr_count( $this->src( $k ), 'style=\\\'' ), $k );
	}

	/** @dataProvider ficheiros */
	public function test_no_widefat_tables_left( string $k ): void {
		$this->assertStringNotContainsString( 'widefat', $this->src( $k ), $k );
	}

	public function test_modulos_cards_and_state_badge(): void {
		$s = $this->src( 'modulos' );
		$t = $this->fn( 'modulos', 'render_tarxeta' );
		$this->assertStringContainsString( '<section class="anpa-ui-card anpa-modulo" id="modulo-', $t );
		$this->assertStringContainsString( '<h2>', $t );
		$this->assertStringContainsString( 'anpa-ui-badge anpa-ui-badge--', $t );
		$this->assertStringContainsString( "'ok'", $t, 'active / always active' );
		$this->assertStringContainsString( "'neutral'", $t, 'off' );
		foreach ( array( "'Sempre activo'", "'Apagado'", "'Activo'" ) as $txt ) {
			$this->assertStringContainsString( $txt, $t, 'the text of the state is kept' );
		}
		$this->assertStringContainsString( 'esc_html( $textos[ $estado ] )', $t );
		$this->assertStringContainsString( 'anpa-ui-card', $this->fn( 'modulos', 'render_tab' ), 'the intro is a card too' );
		$this->assertStringNotContainsString( 'class="card', $s );
		// Behaviour unchanged: same confirm, nonce and action.
		// 1.136.0: the confirm moved to data-anpa-confirmar (common dialog); same text.
		$this->assertStringContainsString( 'data-anpa-confirmar="', $t );
		$this->assertStringContainsString( "wp_nonce_field( self::ACCION . '_' . \$id );", $t );
		$css = $this->css();
		$this->assertStringContainsString( '.anpa-modulos', $css );
		$this->assertStringContainsString( '.anpa-ui-badge--ok', $css );
	}

	public function test_modulos_off_page_keeps_its_notice_and_one_primary_button(): void {
		$a = $this->fn( 'modulos', 'render_apagado' );
		$this->assertStringContainsString( 'notice notice-warning inline anpa-ui-w-860', $a );
		$this->assertSame( 1, substr_count( $a, 'button-primary' ) );
		$this->assertMatchesRegularExpression( '/\.anpa-ui-w-860\s*\{[^}]*max-width:\s*860px/', $this->css() );
	}

	public function test_estrutura_sections_are_cards_with_tables_in_the_scroll_wrapper(): void {
		$s = $this->src( 'estrutura' );
		$this->assertSame( 2, substr_count( $s, '<section class="anpa-ui-card" aria-labelledby="est-' ) );
		$this->assertSame( 2, preg_match_all( '/<h2 id="est-(horarios|niveis)-title">/', $s ) );
		$this->assertStringNotContainsString( 'est-editor-card', $s );
		$this->assertSame( 2, substr_count( $s, '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table">' ) );
		$this->assertSame( 2, substr_count( $s, '</tbody></table></div>' ) );
		// JS hooks kept.
		foreach ( array( 'est-horarios-body', 'est-niveis-body', 'anpa-est-gardar-horarios', 'anpa-est-gardar-niveis', 'anpa-est-add-horario', 'anpa-est-add-nivel', 'data-horario-row', 'data-nivel-row', 'est-eliminar-horario', 'est-eliminar-nivel', 'est-horario-select', 'est-nivel-ultima', 'anpa-estrutura-editor', 'est-status' ) as $h ) {
			$this->assertStringContainsString( $h, $s, $h );
		}
		// Destructive row buttons, in the PHP rows and in the JS that adds rows.
		$this->assertSame( 2, substr_count( $s, 'button button-small button-link-delete est-eliminar-horario' ) );
		$this->assertSame( 2, substr_count( $s, 'button button-small button-link-delete est-eliminar-nivel' ) );
		$this->assertSame( 2, substr_count( $s, 'button-primary' ), 'one primary per card' );
		// 1.136.0: confirmDiscardDrafts() asks through the common dialog (confirmar()).
		$this->assertStringContainsString( 'texto: messageDiscardDrafts', $s );
		$css = $this->css();
		$this->assertStringContainsString( '#anpa-estrutura-editor .anpa-required', $css );
		$this->assertStringContainsString( '#anpa-estrutura-editor .est-actions', $css );
		$this->assertStringContainsString( '@media (max-width: 782px)', $css );
	}

	public function test_asistente_cards_header_and_styles_in_the_shared_sheet(): void {
		$s = $this->src( 'asistente' );
		$this->assertStringNotContainsString( 'function estilos', $s );
		$this->assertStringNotContainsString( 'self::estilos()', $s );
		$this->assertStringNotContainsString( 'class="card', $s );
		$this->assertSame( 2, substr_count( $s, '<section class="anpa-ui-card anpa-asistente-paso">' ), 'a step and the summary' );
		$this->assertStringContainsString( 'anpa-ui-header', $this->fn( 'asistente', 'render_page' ) );
		$this->assertStringContainsString( 'wp-header-end', $this->fn( 'asistente', 'render_page' ) );
		$this->assertStringContainsString( 'anpa-ui-card', $this->fn( 'asistente', 'render_bloque' ) );
		// Hooks of the floating window and the step form stay.
		foreach ( array( 'anpa-asistente-form', 'data-paso', 'data-volver', 'anpa-asistente-abrir', 'data-incrustado', 'anpa-xanela-pechar', 'anpa-asistente-xanela', 'anpa-sr-pestana', 'name="accion" value="gardar"', 'name="accion" value="saltar" formnovalidate' ) as $h ) {
			$this->assertStringContainsString( $h, $s, $h );
		}
		$this->assertStringContainsString( 'notice notice-info inline', $s, 'WP notices stay' );
		$css = $this->css();
		foreach ( array( '.anpa-asistente-progreso ol', '.anpa-asistente-valores', '.anpa-asistente-xanela::backdrop', '.anpa-asistente-aviso form' ) as $sel ) {
			$this->assertStringContainsString( $sel, $css, $sel );
		}
	}

	public function test_xunta_table_sits_in_a_real_scroll_wrapper(): void {
		$s = $this->src( 'xunta' );
		$this->assertStringContainsString( '<div class="anpa-ui-table-scroll anpa-ui-w-760"><table class="anpa-ui-table">', $s );
		$this->assertStringContainsString( '</tbody></table></div>', $s );
		$this->assertStringContainsString( 'name="cargos[', $s );
		$this->assertStringContainsString( 'anpa_save_xunta_directiva', $s );
		$this->assertSame( 1, substr_count( $s, 'submit_button(' ) );
		// The display:block trick on the bare table (LXC fixes) is gone.
		$this->assertStringNotContainsString( 'form.anpa-form > table', $this->css() );
	}

	public function test_plantillas_cards_badge_and_scroll_wrapper(): void {
		$s = $this->src( 'plantillas' );
		$l = $this->fn( 'plantillas', 'render_list' );
		$this->assertStringContainsString( '<section class="anpa-ui-card"><h2>', $l );
		$this->assertStringContainsString( '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table anpa-plantillas-taboa">', $l );
		$this->assertStringContainsString( '</tbody></table></div>', $l );
		$this->assertStringContainsString( "anpa-ui-badge--' . ( ANPA_Socios_Email_Template_Store::editada( \$id ) ? 'ok' : 'neutral' )", $l, 'Editada = ok, Orixinal = neutral' );
		$this->assertStringContainsString( 'self::estado( $id )', $l, 'the text of the state is kept' );
		$r = $this->fn( 'plantillas', 'render_restore_form' );
		$this->assertStringContainsString( 'button button-small button-link-delete', $r );
		// 1.136.0: the confirm moved to data-anpa-confirmar (common dialog); same text.
		$this->assertStringContainsString( 'data-anpa-confirmar="', $r );
		$e = $this->fn( 'plantillas', 'render_edit_form' );
		$this->assertGreaterThanOrEqual( 3, substr_count( $e, 'anpa-ui-card' ), 'form, preview and test send' );
		$this->assertSame( 1, substr_count( $e, 'button-primary' ), 'one primary in the edit form' );
		foreach ( array( 'anpa-plantilla-form', 'anpa-plantilla-previa', 'anpa-previa-marco', 'anpa-previa-asunto', 'anpa-previa-erro', 'anpa-previa-aviso', 'anpa-desfacer', 'anpa-plantilla-estado', 'template_subject', 'template_html', 'data-gardado' ) as $h ) {
			$this->assertStringContainsString( $h, $e, $h );
		}
		$this->assertStringContainsString( 'notice notice-error inline', $e, 'WP notices stay' );
		$css = $this->css();
		foreach ( array( '.anpa-chips', '.anpa-chip-exemplo', '#anpa-plantilla-previa iframe', '.anpa-dif', '.anpa-orixinal pre', '.anpa-plantillas-taboa' ) as $sel ) {
			$this->assertStringContainsString( $sel, $css, $sel );
		}
	}
}
