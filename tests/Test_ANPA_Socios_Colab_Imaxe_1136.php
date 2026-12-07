<?php
/**
 * 1.136.0 (T6, S4, step 3a): Colaboradores (main admin file) uses the common
 * look: header + lead, section cards, anpa-ui tables with the scroll wrapper,
 * estado badges, no inline styles (only the dynamic thumbnail size), no accent
 * literals. Behaviour, ids and data-* hooks of the scripts stay.
 *
 * Static source checks (the repo's usual style for admin markup).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';

final class Test_ANPA_Socios_Colab_Imaxe_1136 extends TestCase {

	private function src(): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php' );
	}

	private function css( string $f ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/' . $f );
	}

	private function fn( string $nome ): string {
		$s = $this->src();
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $nome );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function privado( string $nome, array $args ) {
		$m = new ReflectionMethod( 'ANPA_Socios_Colab_Admin', $nome );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invokeArgs( null, $args );
	}

	public function test_no_accent_literals(): void {
		$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', $this->src() );
		$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', $this->css( 'colab-admin.css' ) );
	}

	public function test_only_the_dynamic_thumbnail_size_is_left_inline(): void {
		$s = $this->src();
		// The thumbnail side is a runtime value (miniatura( $url, $lado )).
		$this->assertLessThanOrEqual( 1, substr_count( $s, 'style="' ) );
		$this->assertStringContainsString( 'style="max-width:\' . (int) $lado', $this->fn( 'miniatura' ) );
		$this->assertSame( 0, substr_count( str_replace( $this->fn( 'miniatura' ), '', $s ), 'style="' ) );
	}

	public function test_header_has_the_h1_and_a_lead_and_the_page_uses_the_common_scope(): void {
		$c = $this->fn( 'cabeceira' );
		$this->assertStringContainsString( 'anpa-ui-header', $c );
		$this->assertStringContainsString( 'anpa-ui-header__lead', $c );
		$this->assertStringContainsString( '<h1>', $c );
		$this->assertStringContainsString( 'wp-header-end', $c );
		$p = $this->fn( 'render_page' );
		$this->assertStringContainsString( '<div class="wrap anpa-cfg">', $p, 'same scope as Axustes: tabs, notices and form rows come from admin-ui.css' );
		$this->assertStringContainsString( "self::cabeceira( __( 'Rede de colaboradores', 'anpa-socios' ), __( 'Comercios que ofrecen vantaxes ás familias socias.', 'anpa-socios' ) )", $p );
		$this->assertStringContainsString( 'class="nav-tab-wrapper"', $p );
		$this->assertStringContainsString( 'nav-tab-active', $p );
		$this->assertStringNotContainsString( '<h1>', str_replace( $c, '', $this->src() ), 'one h1, in the helper' );
	}

	public function test_tab_counter_is_a_badge_with_text(): void {
		$sen = $this->privado( 'etiqueta_pestana', array( array( 'etiqueta' => 'Vantaxes', 'pendentes' => 0 ) ) );
		$this->assertSame( 'Vantaxes', $sen );
		$con = $this->privado( 'etiqueta_pestana', array( array( 'etiqueta' => 'Vantaxes', 'pendentes' => 2 ) ) );
		$this->assertStringContainsString( '<span class="anpa-ui-badge anpa-ui-badge--warn">', $con );
		$this->assertStringContainsString( '<span class="screen-reader-text">(2 pendentes)</span>', $con );
	}

	public function test_every_section_is_a_card_and_cards_are_closed_on_early_returns(): void {
		$s = $this->src();
		$this->assertStringContainsString( 'anpa-ui-card', $this->fn( 'card_open' ) );
		$this->assertStringContainsString( '</div></section>', $this->fn( 'card_close' ) );
		$this->assertSame( 0, preg_match( "/echo '<h2/", str_replace( $this->fn( 'card_open' ), '', $s ) ), 'no ad-hoc h2 outside card_open()' );
		foreach ( array( 'render_vista_resumo' => 2, 'render_vista_axustes' => 2, 'render_curso' => 1, 'render_propostas' => 1, 'render_pendentes' => 1, 'render_cambios_pendentes' => 1, 'render_comercios' => 2, 'render_oferta_editar' => 1, 'render_ofertas' => 1, 'render_consultas' => 1 ) as $f => $min ) {
			$b = $this->fn( $f );
			$this->assertGreaterThanOrEqual( $min, substr_count( $b, 'self::card_open(' ), $f );
			$this->assertGreaterThanOrEqual( $min, substr_count( $b, 'self::card_close();' ), $f );
		}
		// The early returns of the sections close the card first.
		$this->assertMatchesRegularExpression( '/Non hai datos de comercios pendentes[^;]*;\s*self::card_close\(\);\s*return;/', $this->fn( 'render_propostas' ) );
		$this->assertMatchesRegularExpression( '/Non hai ofertas pendentes[^;]*;\s*self::card_close\(\);\s*return;/', $this->fn( 'render_pendentes' ) );
		$this->assertMatchesRegularExpression( '/Aínda non hai ofertas[^;]*;\s*self::card_close\(\);\s*return;/', $this->fn( 'render_ofertas' ) );
	}

	public function test_anchors_the_handlers_redirect_to_survive(): void {
		$s = $this->src();
		$this->assertStringContainsString( "'colab-curso'", $this->fn( 'render_curso' ) );
		$this->assertStringContainsString( "'colab-comercio'", $this->fn( 'render_comercios' ) );
		$this->assertStringContainsString( "'colab-oferta-editar'", $this->fn( 'render_oferta_editar' ) );
		$this->assertStringContainsString( '<h2\' . ( \'\' !== $id ? \' id="\' . esc_attr( $id ) . \'"\' : \'\' ) . \'>', $this->fn( 'card_open' ), 'the id stays on the h2' );
		$this->assertStringContainsString( 'id="colab-comercio-', $s );
		$this->assertStringContainsString( 'id="colab-renovar"', $s );
		$this->assertStringContainsString( 'id="colab-anular-uso"', $s );
	}

	public function test_tables_use_the_common_table_inside_the_scroll_wrapper(): void {
		$s = $this->src();
		$this->assertStringNotContainsString( 'widefat', $s );
		$this->assertStringNotContainsString( 'striped', $s );
		$tabelas = substr_count( $s, '<table class="anpa-ui-table' );
		$this->assertGreaterThanOrEqual( 10, $tabelas );
		$this->assertSame( $tabelas, preg_match_all( '/<div class="anpa-ui-table-scroll[^"]*"><table class="anpa-ui-table/', $s ), 'every table in its scroll wrapper' );
		$this->assertSame( $tabelas, substr_count( $s, '</tbody></table></div>' ), 'and every wrapper closed' );
		// The sortable lists keep the attribute the script reads.
		$this->assertSame( 2, substr_count( $s, ' data-colab-taboa>' ) );
		$this->assertStringContainsString( 'data-colab-taboa><thead><tr><th>\' . esc_html__( \'Comercio\'', $s );
		$this->assertStringContainsString( 'data-colab-taboa><thead><tr><th data-sen-orde></th><th>\' . esc_html__( \'Oferta\'', $s );
	}

	public function test_estado_badge_mapping(): void {
		foreach ( array( 'activo' => 'ok', 'aprobada' => 'ok', 'pendente' => 'warn', 'pendente_revision' => 'warn', 'rexeitada' => 'err', 'baixa' => 'err', 'caducada' => 'err', 'retirada' => 'neutral', 'desactivado' => 'neutral', '' => 'neutral' ) as $slug => $tipo ) {
			$this->assertSame( $tipo, $this->privado( 'tipo_badge', array( $slug ) ), $slug );
		}
		$h = $this->privado( 'badge', array( 'Activo · ata o 1/6/2027', 'activo' ) );
		$this->assertSame( '<span class="anpa-ui-badge anpa-ui-badge--ok"><span aria-hidden="true">✓</span> Activo · ata o 1/6/2027</span>', $h, 'keeps its text, with a mark' );
		$this->assertStringContainsString( 'anpa-ui-badge--err"><span aria-hidden="true">✕</span> Baixa propia', $this->privado( 'badge', array( 'Baixa propia', 'baixa' ) ) );
		$this->assertStringContainsString( 'anpa-ui-badge--warn"><span aria-hidden="true">!</span> Pendente', $this->privado( 'badge', array( 'Pendente', 'pendente' ) ) );
		$this->assertSame( '<span class="anpa-ui-badge anpa-ui-badge--neutral">Retirada</span>', $this->privado( 'badge', array( 'Retirada', 'retirada' ) ) );
		$this->assertStringContainsString( 'Mal &lt;b&gt;', $this->privado( 'badge', array( 'Mal <b>', 'x' ) ), 'escaped' );
	}

	public function test_estado_columns_print_badges(): void {
		$c = $this->fn( 'render_comercios' );
		$this->assertStringContainsString( 'self::badge( $estado[\'estado\']', $c );
		$o = $this->fn( 'render_ofertas' );
		$this->assertStringContainsString( 'self::badge( $estado, (string) $o[\'estado\'] )', $o );
		$u = $this->fn( 'celda_uso' );
		$this->assertStringContainsString( "self::badge( __( 'Conta', 'anpa-socios' ), 'activo' )", $u );
	}

	public function test_destructive_actions_use_the_danger_link_and_rejections_too(): void {
		$s = $this->src();
		$this->assertMatchesRegularExpression( '/class="button button-small button-link-delete">\' \. esc_html__\( \'Dar de baixa\'/', $this->fn( 'render_baixa_form' ) );
		$this->assertStringContainsString( 'value="retirar" class="button button-small button-link-delete"', $this->fn( 'render_ofertas' ) );
		$this->assertStringContainsString( 'class="button button-small button-link-delete" href="\' . esc_url( add_query_arg( \'anular\'', $s );
		$this->assertSame( 3, substr_count( $s, 'class="button button-link-delete">\' . esc_html__( \'Non aprobar' ), 'the three rejections' );
	}

	public function test_no_form_has_two_primary_buttons(): void {
		$s = $this->src();
		foreach ( explode( '<form', $s ) as $i => $trozo ) {
			if ( 0 === $i ) {
				continue;
			}
			$fin        = strpos( $trozo, '</form>' );
			$formulario = false === $fin ? $trozo : substr( $trozo, 0, (int) $fin );
			$this->assertLessThanOrEqual( 1, substr_count( $formulario, ", 'primary'" ) + substr_count( $formulario, 'button-primary' ), substr( $formulario, 0, 90 ) );
		}
		// Saving a shop is the primary of its form.
		$this->assertStringContainsString( "__( 'Engadir comercio', 'anpa-socios' ), 'primary', 'submit', false )", $this->fn( 'render_comercios' ) );
	}

	public function test_hooks_the_scripts_and_redirects_read_are_untouched(): void {
		$s = $this->src();
		foreach ( array( 'data-colab-media="colab-logo-carne"', 'id="colab-logo-carne"', 'name="logo_carne"', 'id="colab-comercio-', 'value="anpa_colab_comercio_baixa"', 'value="anpa_colab_comercio_reactivar"', 'value="anpa_colab_oferta"', 'value="anpa_colab_anular_uso"', 'value="anpa_colab_renovar_usos"', 'data-orde="', 'class="button-link anpa-colab-editar-imaxe"', 'is-dismissible' ) as $h ) {
			$this->assertStringContainsString( $h, $s, $h );
		}
		$this->assertStringContainsString( 'notice notice-warning inline', $s, 'notices stay WP' );
	}

	public function test_shared_and_colab_classes_exist(): void {
		$ui = $this->css( 'admin-ui.css' );
		$this->assertStringContainsString( '.anpa-ui-num', $ui );
		$this->assertMatchesRegularExpression( '/\.anpa-ui-empty/', $ui );
		$c = $this->css( 'colab-admin.css' );
		foreach ( array( '.anpa-colab-item', '.anpa-colab-cambia', '.anpa-colab-kv', '.anpa-colab-estreita', '.anpa-colab-inline', '.anpa-colab-baixa', '.anpa-colab-logo-carne', '.anpa-colab-detalle', '.anpa-colab-lista', '.anpa-colab-filtros', '.anpa-colab-imaxe-dta', '.anpa-colab-bloque', '.anpa-colab-bloque-l', '.anpa-colab-mostra-correo', '.anpa-colab-mini', '.anpa-colab-familia' ) as $sel ) {
			$this->assertStringContainsString( $sel, $c, $sel );
		}
		foreach ( array_filter( explode( "\n", $this->src() ) ) as $l ) {
			if ( preg_match_all( '/anpa-colab-[a-z0-9-]+/', $l, $m ) ) {
				foreach ( $m[0] as $cl ) {
					if ( in_array( $cl, array( 'anpa-colab-editar-imaxe', 'anpa-colab-comercio' ), true ) ) {
						continue;
					}
					$this->assertStringContainsString( '.' . $cl, $c . $ui, $cl . ' is styled' );
				}
			}
		}
	}
}
