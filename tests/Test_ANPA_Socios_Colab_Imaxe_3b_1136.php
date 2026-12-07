<?php
/**
 * 1.136.0 (T6, S4, step 3b): the rest of the Colaboradores admin renderers
 * (Captación, Difusión, Materiais) use the common look: section cards,
 * anpa-ui tables in the scroll wrapper, no inline styles (only the dynamic
 * ones), no accent literals. Public pages and emails (Publicacion::contido_html,
 * ofertas_html, contacto_html; Plantillas; Captacion mails) are untouched.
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

final class Test_ANPA_Socios_Colab_Imaxe_3b_1136 extends TestCase {

	private function src( string $f ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-' . $f . '.php' );
	}

	private function css( string $f ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/assets/css/' . $f );
	}

	/** Source of a method, from its declaration to its closing brace. */
	private function fn( string $f, string $nome ): string {
		$s = $this->src( $f );
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $nome );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	/** @return array<string,array{0:string}> */
	public static function ficheiros(): array {
		return array(
			'captacion-admin' => array( 'captacion-admin' ),
			'publicacion'     => array( 'publicacion' ),
			'materiais'       => array( 'materiais' ),
			'plantillas'      => array( 'plantillas' ),
			'captacion'       => array( 'captacion' ),
		);
	}

	/** @dataProvider ficheiros */
	public function test_no_accent_literals( string $f ): void {
		$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', $this->src( $f ) );
	}

	public function test_no_accent_literals_in_the_css(): void {
		$this->assertDoesNotMatchRegularExpression( '/#e67e22|#d98300/i', $this->css( 'colab-admin.css' ) );
	}

	public function test_inline_styles_are_only_the_dynamic_ones(): void {
		// Captación: only the logo thumbnail side (a runtime value).
		$ca = $this->src( 'captacion-admin' );
		$this->assertLessThanOrEqual( 1, substr_count( $ca, 'style="' ) );
		$this->assertStringContainsString( 'style="max-width:\' . (int) $lado', $ca );
		// Materiais: only the palette swatch colour (a runtime value).
		$ma = $this->src( 'materiais' );
		$this->assertLessThanOrEqual( 1, substr_count( $ma, 'style="' ) );
		$this->assertStringContainsString( 'style="background:\' . esc_attr( $hex )', $ma );
		// Publicación: the admin methods keep only the theme preview hidden when there is no image.
		$pu  = $this->src( 'publicacion' );
		$ini = strpos( $pu, 'public static function render_seccion' );
		$this->assertNotFalse( $ini );
		$admin = substr( $pu, (int) $ini );
		$this->assertLessThanOrEqual( 1, substr_count( $admin, 'style="' ) );
		$this->assertStringContainsString( 'style="display:none"', $admin, 'shown/hidden by colab-publicacion-admin.js' );
	}

	public function test_emails_and_public_output_keep_their_inline_styles(): void {
		// Mail clients ignore stylesheets: these stay exactly as they were.
		$pu = $this->src( 'publicacion' );
		$this->assertSame( 17, substr_count( substr( $pu, 0, (int) strpos( $pu, 'public static function render_seccion' ) ), 'style="' ) );
		$this->assertSame( 13, substr_count( $this->src( 'plantillas' ), 'style="' ) );
		$this->assertSame( 1, substr_count( $this->src( 'captacion' ), 'style="' ) );
	}

	public function test_sections_are_cards_and_every_card_is_closed(): void {
		foreach ( array( 'captacion-admin', 'publicacion', 'materiais' ) as $f ) {
			$s      = $this->src( $f );
			$abre   = substr_count( $s, 'ANPA_Socios_Colab_Admin::card_open(' );
			$fecha  = substr_count( $s, 'ANPA_Socios_Colab_Admin::card_close();' );
			$this->assertGreaterThanOrEqual( 4, $abre, $f );
			// Captación also closes before its early returns (so closes >= opens there).
			$this->assertGreaterThanOrEqual( $abre, $fecha, $f );
			$this->assertDoesNotMatchRegularExpression( "/echo '<h2/", $s, $f . ': no ad-hoc h2' );
		}
		$ma = $this->src( 'materiais' );
		$this->assertStringContainsString( "card_open( __( 'Textos dos materiais', 'anpa-socios' ), self::ANCORA_TEXTOS )", $ma, 'the anchor the redirects use' );
		$this->assertStringContainsString( "card_open( __( 'Cores e imaxe dos materiais', 'anpa-socios' ), self::ANCORA_ASPECTO )", $ma );
		$this->assertStringContainsString( "'colab-material-cartel'", $ma );
		$this->assertStringContainsString( "card_open( __( 'Difusión das vantaxes', 'anpa-socios' ), 'colab-publicacion' )", $this->src( 'publicacion' ), 'anchor of the Procedemento link' );
	}

	public function test_the_card_helpers_are_public_for_the_other_colab_classes(): void {
		foreach ( array( 'card_open', 'card_close', 'badge' ) as $m ) {
			$r = new ReflectionMethod( 'ANPA_Socios_Colab_Admin', $m );
			$this->assertTrue( $r->isPublic() && $r->isStatic(), $m );
		}
	}

	public function test_tables_use_the_common_table_inside_the_scroll_wrapper(): void {
		foreach ( array( 'captacion-admin', 'publicacion', 'materiais' ) as $f ) {
			$s = $this->src( $f );
			$this->assertStringNotContainsString( 'widefat', $s, $f );
			$this->assertStringNotContainsString( 'striped', $s, $f );
			$n = substr_count( $s, '<table class="anpa-ui-table' );
			$this->assertSame( $n, preg_match_all( '/<div class="anpa-ui-table-scroll[^"]*"><table class="anpa-ui-table/', $s ), $f . ': every table in its wrapper' );
			$this->assertSame( $n, substr_count( $s, '</tbody></table></div>' ), $f . ': and every wrapper closed' );
		}
		$this->assertSame( 4, substr_count( $this->src( 'publicacion' ), '<table class="anpa-ui-table' ), 'Meses, Próximas, Campañas, Temas' );
		$this->assertGreaterThanOrEqual( 3, substr_count( $this->src( 'captacion-admin' ), '<table class="anpa-ui-table' ) );
	}

	public function test_the_five_sortable_tables_carry_the_script_attribute(): void {
		$cap = $this->src( 'captacion-admin' );
		$adm = $this->src( 'admin' );
		$this->assertStringContainsString( '<table class="anpa-ui-table" data-colab-taboa data-colab-filtro="6" data-colab-filtro-etiqueta=', $cap, 'contactos' );
		$this->assertStringContainsString( '<table class="anpa-ui-table" data-colab-taboa><thead><tr><th>\' . esc_html__( \'Establecemento\'', $cap, 'resoltas' );
		$this->assertSame( 2, preg_match_all( '/data-colab-taboa[ >]/', $cap ), 'two in captación' );
		$this->assertSame( 2, substr_count( $adm, ' data-colab-taboa>' ), 'comercios and ofertas' );
	}

	public function test_collaborator_rows_stand_out_by_class_not_inline_style(): void {
		$l = $this->fn( 'captacion-admin', 'render_contactos' );
		$this->assertStringContainsString( 'class="anpa-colab-contacto-colaborador"', $l );
		$this->assertStringNotContainsString( 'background:#d8f3dc', $l );
		$this->assertStringContainsString( 'anpa-colab-marca-colab', $l, 'the legend swatch' );
		$c = $this->css( 'colab-admin.css' );
		$this->assertStringContainsString( '.anpa-colab-contacto-colaborador td { background: #edfaef; }', $c );
		$this->assertStringContainsString( '.anpa-colab-contacto-colaborador > :first-child { box-shadow: inset 4px 0 0 #00a32a; }', $c );
		$this->assertStringContainsString( '.anpa-colab-marca-colab {', $c );
	}

	public function test_estado_columns_print_badges(): void {
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Admin::badge( $etiq, $colab ? \'activo\' : $estado )', $this->fn( 'captacion-admin', 'render_contactos' ) );
	}

	public function test_js_hooks_ids_and_actions_are_untouched(): void {
		$pu = $this->src( 'publicacion' );
		foreach ( array( 'anpa-colab-pub-escoller', 'anpa-colab-pub-restaurar', 'anpa-colab-pub-limpar', 'anpa-colab-pub-agora', '-previa" src="', 'data-orixinal=', 'data-confirmar=', 'checked( $modo, $k', 'self::ACCION_AXUSTES', 'self::ACCION_PREVIA', 'self::ACCION_PROBA', 'self::ACCION_AGORA', 'self::ACCION_ESPECIAL' ) as $h ) {
			$this->assertStringContainsString( $h, $pu, $h );
		}
		$ma = $this->src( 'materiais' );
		foreach ( array( 'data-anpa-distintivo="distintivo"', 'data-anpa-distintivo="peza"', 'data-anpa-distintivo="qr"', 'data-colab-media="', 'class="anpa-colab-paletas"', 'anpa-colab-qr-url-', 'self::ACCION_TEXTOS', 'self::ACCION_ASPECTO' ) as $h ) {
			$this->assertStringContainsString( $h, $ma, $h );
		}
		$ca = $this->src( 'captacion-admin' );
		foreach ( array( 'id="colab-contacto-', 'colab-importar-boton', 'anpa-colab-importar-sel', 'anpa-colab-importar-act', 'value="anpa_colab_contacto_colaborador"', 'id="colab-acordo-papel"', 'data-anpa-acordo-vista="colab-acordo-texto"', 'id="colab-acordo-texto"' ) as $h ) {
			$this->assertStringContainsString( $h, $ca, $h );
		}
	}

	public function test_destructive_actions_keep_the_danger_link_and_one_primary_per_form(): void {
		$this->assertStringContainsString( 'button button-small button-link-delete" href="\' . esc_url( add_query_arg( \'borrar_contacto\'', $this->fn( 'captacion-admin', 'render_contactos' ) );
		foreach ( array( 'captacion-admin', 'publicacion', 'materiais' ) as $f ) {
			foreach ( explode( '<form', $this->src( $f ) ) as $i => $trozo ) {
				if ( 0 === $i ) {
					continue;
				}
				$fin = strpos( $trozo, '</form>' );
				$frm = false === $fin ? $trozo : substr( $trozo, 0, (int) $fin );
				$this->assertLessThanOrEqual( 1, substr_count( $frm, ", 'primary'" ) + substr_count( $frm, 'button-primary' ), $f . ': ' . substr( $frm, 0, 90 ) );
			}
		}
	}

	public function test_notices_stay_wp_notices_and_new_classes_are_styled(): void {
		$this->assertStringContainsString( 'notice notice-warning inline', $this->src( 'captacion-admin' ) );
		$this->assertStringContainsString( 'notice notice-info inline', $this->src( 'materiais' ) );
		$this->assertStringContainsString( 'is-dismissible', $this->src( 'publicacion' ) );
		$css = $this->css( 'colab-admin.css' ) . $this->css( 'admin-ui.css' );
		// Script hooks and classes owned by the public stylesheet need no admin rule.
		$sen = array( 'anpa-colab-pub-escoller', 'anpa-colab-pub-restaurar', 'anpa-colab-pub-limpar', 'anpa-colab-pub-agora', 'anpa-colab-importar-sel', 'anpa-colab-importar-act', 'anpa-colab-distintivo', 'anpa-colab-editar-imaxe', 'anpa-colab-boton', 'anpa-colab-boton--secundario', 'anpa-colab-aviso', 'anpa-colab-pub-comercio', 'anpa-colab-pub-oferta', 'anpa-colab-pub-contacto', 'anpa-colab-publicacion-admin', 'anpa-colab-qr-url-', 'anpa-colab-qr-url', 'anpa-colab-paletas' );
		foreach ( array( 'captacion-admin', 'publicacion', 'materiais' ) as $f ) {
			preg_match_all( '/anpa-colab-[a-z0-9]+(?:-[a-z0-9]+)*/', $this->src( $f ), $m );
			foreach ( array_unique( $m[0] ) as $cl ) {
				if ( in_array( $cl, $sen, true ) ) {
					continue;
				}
				$this->assertStringContainsString( '.' . $cl, $css, $f . ': ' . $cl . ' is styled' );
			}
		}
	}
}
