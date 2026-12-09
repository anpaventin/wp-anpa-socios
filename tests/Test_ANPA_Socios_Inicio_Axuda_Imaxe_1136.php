<?php
/**
 * 1.136.0 (T6, S4, step 5): Inicio and Axuda use the common look: the
 * `wrap anpa-cfg` wrapper, the `.anpa-ui-header` (h1, lead, wp-header-end),
 * cards with an h2, badges for the states, no inline <style>, no style=""
 * and no accent literals.
 *
 * Static source checks (the repo's usual style for admin markup).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Inicio_Axuda_Imaxe_1136 extends TestCase {

	private function read( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $rel, string $nome ): string {
		$s = $this->read( $rel );
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $nome );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function inicio(): string {
		return $this->read( 'includes/class-anpa-socios-admin-inicio-page.php' );
	}

	/** The `.anpa-inicio-*` rules of admin-management.css. */
	private function css_inicio(): string {
		$lines = array_filter( explode( "\n", $this->read( 'assets/css/admin-management.css' ) ), static function ( $l ) {
			return false !== strpos( $l, '.anpa-inicio' );
		} );

		return implode( "\n", $lines );
	}

	private function docs(): string {
		return $this->fn( 'includes/class-anpa-socios-admin-settings.php', 'render_docs_page' );
	}

	// ── Inicio ────────────────────────────────────────────────────────

	public function test_inicio_header_is_the_common_one(): void {
		$p = $this->fn( 'includes/class-anpa-socios-admin-inicio-page.php', 'html_pagina' );
		$this->assertStringContainsString( 'wrap anpa-cfg', $p );
		$this->assertStringContainsString( '<div class="anpa-ui-header"><h1>', $p );
		$this->assertStringContainsString( 'anpa-ui-header__lead', $p );
		$this->assertStringContainsString( '<hr class="wp-header-end">', $p );
		$this->assertStringContainsString( 'O máis importante e o pendente de todo o menú ANPA.', $p, 'the lead line is kept' );
		$this->assertStringNotContainsString( 'anpa-mgmt-wrap', $p );
	}

	public function test_inicio_boxes_are_common_cards_with_an_h2(): void {
		$c = $this->fn( 'includes/class-anpa-socios-admin-inicio-page.php', 'html_caixa' );
		$this->assertStringContainsString( 'anpa-ui-card anpa-inicio-caixa', $c );
		$this->assertStringContainsString( 'anpa-ui-card--warn', $c );
		$this->assertStringContainsString( 'anpa-ui-card--ok', $c );
		$this->assertStringContainsString( '<h2 id="anpa-inicio-', $c );
		// The card look is not duplicated any more.
		$css = $this->css_inicio();
		$this->assertMatchesRegularExpression( '/^\.anpa-inicio-caixa \{[^}]*margin: 0;[^}]*\}/m', $css );
		$this->assertDoesNotMatchRegularExpression( '/^\.anpa-inicio-caixa \{[^}]*(background|border|box-shadow)/m', $css );
		$this->assertStringNotContainsString( '.anpa-inicio-caixa--aviso', $css );
		$this->assertStringNotContainsString( '.anpa-inicio-caixa--ok', $css );
		$this->assertStringNotContainsString( 'font-size: 14px', $this->css_cab_h2( $css ) );
	}

	private function css_cab_h2( string $css ): string {
		preg_match( '/^\.anpa-inicio-cab h2 \{[^}]*\}/m', $css, $m );

		return $m[0] ?? '';
	}

	public function test_inicio_pills_are_common_badges(): void {
		$s = $this->inicio();
		$this->assertStringNotContainsString( 'anpa-inicio-etiqueta', $s );
		$this->assertStringNotContainsString( 'anpa-inicio-etiqueta', $this->css_inicio() );
		$this->assertStringContainsString( 'anpa-ui-badge anpa-ui-badge--warn', $this->fn( 'includes/class-anpa-socios-admin-inicio-page.php', 'html_caixa' ) );
		$e = $this->fn( 'includes/class-anpa-socios-admin-inicio-page.php', 'html_estado' );
		$this->assertStringContainsString( 'anpa-ui-badge anpa-ui-badge--', $e );
		$this->assertStringContainsString( "'ok' === \$tono ? 'ok' : 'warn'", $e );
	}

	public function test_inicio_and_colab_callback_have_no_accent_literals_nor_inline_styles(): void {
		foreach ( array( $this->inicio(), $this->css_inicio(), $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'inicio_caixas' ) ) as $src ) {
			$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', $src );
		}
		$this->assertSame( 0, substr_count( $this->inicio(), '<style' ) );
		$this->assertSame( 0, substr_count( $this->inicio(), 'style="' ) );
	}

	public function test_inicio_filters_and_links_are_kept(): void {
		$s = $this->inicio();
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_inicio_caixas', \$out )", $s );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_inicio_cifras_grupos', \$grupos )", $s );
		$this->assertStringContainsString( 'anpa-mgmt-btn anpa-mgmt-btn-secondary', $s, '«Abrir» keeps its button' );
		$this->assertStringContainsString( 'anpa-inicio-ver', $s, '«Ver» keeps its link' );
	}

	// ── Axuda ─────────────────────────────────────────────────────────

	public function test_axuda_header_is_the_common_one(): void {
		$d = $this->docs();
		$this->assertStringContainsString( 'wrap anpa-cfg anpa-docs', $d );
		$this->assertStringContainsString( "self::cabeceira( __( 'Axuda', 'anpa-socios' ), __( 'Guía para a xunta directiva:", $d );
		$this->assertStringNotContainsString( '<h1>', $d );
	}

	public function test_axuda_sections_are_common_cards(): void {
		$d = $this->docs();
		$this->assertStringNotContainsString( 'class="card', $d );
		$this->assertGreaterThanOrEqual( 9, substr_count( $d, 'class="anpa-ui-card"' ), 'index + the eight base sections' );
		$this->assertSame( substr_count( $d, '<section' ), substr_count( $d, '</section>' ) );
		$this->assertSame( substr_count( $d, 'anpa-ui-card__body"' ), substr_count( $d, '</div></section>' ) + substr_count( $d, '</div></nav>' ) );
		$this->assertStringContainsString( 'anpa-ui-table-scroll', $d );
		$this->assertStringContainsString( 'class="anpa-ui-table"', $d );
		$this->assertStringNotContainsString( 'widefat', $d );
		$m = $this->fn( 'includes/class-anpa-socios-admin-settings.php', 'render_axuda_modulos' );
		$this->assertStringContainsString( 'anpa-ui-card', $m );
		$this->assertStringNotContainsString( 'class="card', $m );
	}

	public function test_axuda_has_no_inline_style_nor_accent_literals(): void {
		$s = $this->read( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringNotContainsString( 'function docs_styles', $s );
		$d = $this->docs();
		$this->assertStringNotContainsString( 'docs_styles', $d );
		$this->assertSame( 0, substr_count( $d, '<style' ) );
		$this->assertSame( 0, substr_count( $d, 'style="' ) );
		$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', $d );
		$css = $this->read( 'assets/css/admin-ui.css' );
		$this->assertStringContainsString( '.anpa-docs .anpa-ui-card__body h3', $css );
		$this->assertStringContainsString( '.anpa-docs .anpa-ui-table td:first-child', $css );
	}

	public function test_axuda_print_hook_of_the_procedure_keeps_its_anchors(): void {
		$d = $this->docs();
		$this->assertStringContainsString( '<div class="anpa-docs-content">', $d );
		$this->assertStringContainsString( 'anpa-docs-index', $d );
		$this->assertStringContainsString( "'anpa_socios_axuda_seccions'", $this->read( 'includes/class-anpa-socios-admin-settings.php' ) );
	}
}
