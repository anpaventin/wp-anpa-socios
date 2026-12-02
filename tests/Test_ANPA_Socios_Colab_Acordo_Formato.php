<?php
/**
 * 1.117.0: how the collaboration agreement is drawn — the first line as the
 * title, «N. Title.» clauses and «**bold**» — from the same plain text that
 * is stored, hashed and versioned as before. The PHP parser and its JS twin
 * (assets/js/colab-acordo.js) share the cases in fixtures/acordo-casos.json.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Acordo_Formato extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $rel, string $nome ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	/** @return array<int,array{nome:string,texto:string,bloques:array,sen_marcas:string}> */
	private function casos(): array {
		$c = json_decode( $this->src( 'tests/fixtures/acordo-casos.json' ), true );
		$this->assertIsArray( $c );

		return $c;
	}

	// ── The parser ────────────────────────────────────────────────────

	public function test_shared_cases(): void {
		$casos = $this->casos();
		$this->assertGreaterThanOrEqual( 20, count( $casos ) );
		foreach ( $casos as $c ) {
			$this->assertSame( $c['bloques'], ANPA_Socios_Colab::acordo_bloques( $c['texto'] ), $c['nome'] );
			$this->assertSame( $c['sen_marcas'], ANPA_Socios_Colab::acordo_sen_marcas( $c['texto'] ), $c['nome'] );
		}
	}

	public function test_title_clauses_and_closing_line(): void {
		$t = "Acordo de colaboración\n\nEste acordo regula a colaboración.\n\n1. Obxecto. O establecemento **ofrece vantaxes** ás familias.\n\n7. Sen custo. **A adhesión é gratuíta.**\n\nContacto da ANPA: xunta@example.org";
		$b = ANPA_Socios_Colab::acordo_bloques( $t );
		$this->assertSame( array( 'titulo', 'paragrafo', 'clausula', 'clausula', 'paragrafo' ), array_column( $b, 'tipo' ) );
		$this->assertSame( array( '1', 'Obxecto' ), array( $b[2]['numero'], $b[2]['titulo'] ) );
		$this->assertSame(
			array(
				array( 'texto' => 'O establecemento ', 'forte' => false ),
				array( 'texto' => 'ofrece vantaxes', 'forte' => true ),
				array( 'texto' => ' ás familias.', 'forte' => false ),
			),
			$b[2]['anacos']
		);
		$this->assertSame( 'Contacto da ANPA: xunta@example.org', $b[4]['anacos'][0]['texto'] );
	}

	public function test_agreement_without_marks_gets_its_structure(): void {
		// An agreement published before 1.117.0 (no asterisks) is drawn better as it is.
		$t = "Acordo\n\n1. Obxecto. Texto.\n\n2. Alta. Máis texto.";
		$this->assertSame( array( 'titulo', 'clausula', 'clausula' ), array_column( ANPA_Socios_Colab::acordo_bloques( $t ), 'tipo' ) );
		$this->assertSame( $t, ANPA_Socios_Colab::acordo_sen_marcas( $t ) );
	}

	public function test_unclosed_and_empty_marks_stay_literal(): void {
		foreach ( array( 'a **b', 'a **** b', 'a ** ** b', "a **b\nc** d" ) as $t ) {
			foreach ( ANPA_Socios_Colab::acordo_bloques( "Título\n\n" . $t ) as $bloque ) {
				foreach ( $bloque['anacos'] as $a ) {
					$this->assertFalse( $a['forte'], $t );
				}
			}
		}
	}

	// ── HTML ──────────────────────────────────────────────────────────

	public function test_html_escapes_everything(): void {
		$h = ANPA_Socios_Colab::acordo_html( "<b>Acordo</b> & \"x\"\n\n1. <i>Obxecto</i>. **<script>alert(1)</script>** 'a'\nliña dous" );
		$this->assertStringNotContainsString( '<script', $h );
		$this->assertStringNotContainsString( '<b>', $h );
		$this->assertStringNotContainsString( '<i>', $h );
		$this->assertStringContainsString( '<h4 class="anpa-acordo-titulo">&lt;b&gt;Acordo&lt;/b&gt; &amp; &quot;x&quot;</h4>', $h );
		$this->assertStringContainsString( '<p class="anpa-acordo-clausula"><strong class="anpa-acordo-clausula-titulo">1. &lt;i&gt;Obxecto&lt;/i&gt;.</strong> <strong>&lt;script&gt;alert(1)&lt;/script&gt;</strong> &#039;a&#039;<br>liña dous</p>', $h );
		// Only these tags are ever written.
		preg_match_all( '/<\/?([a-z0-9]+)/', $h, $m );
		$this->assertSame( array(), array_diff( array_unique( $m[1] ), array( 'div', 'h4', 'p', 'strong', 'br' ) ) );
		$this->assertSame( '', ANPA_Socios_Colab::acordo_html( " \n\n " ) );
	}

	public function test_html_of_the_sample_agreement(): void {
		$t = "Acordo de colaboración\n\nIntro.\n\n" . implode( "\n\n", array_map( static function ( int $n ): string {
			return $n . '. Cláusula ' . $n . '. Texto con **negra ' . $n . '**.';
		}, range( 1, 12 ) ) ) . "\n\nContacto da ANPA: x@example.org";
		$h = ANPA_Socios_Colab::acordo_html( $t );
		$this->assertSame( 12, substr_count( $h, '<p class="anpa-acordo-clausula">' ) );
		$this->assertSame( 2, substr_count( $h, '<p class="anpa-acordo-parrafo">' ) );
		$this->assertStringContainsString( '<strong class="anpa-acordo-clausula-titulo">12. Cláusula 12.</strong> Texto con <strong>negra 12</strong>.', $h );
		$this->assertStringNotContainsString( '**', $h );
	}

	// ── Storage: unchanged ────────────────────────────────────────────

	public function test_cleaning_keeps_the_marks_and_a_mark_is_a_new_text(): void {
		$base = trim( str_repeat( 'Texto do acordo de colaboración. ', 8 ) );
		$con  = ANPA_Socios_Colab::limpar_acordo( "Acordo\n\n1. Obxecto. **" . $base . '**' );
		$sen  = ANPA_Socios_Colab::limpar_acordo( "Acordo\n\n1. Obxecto. " . $base );
		$this->assertSame( '', $con['erro'] );
		$this->assertStringContainsString( '**' . $base . '**', $con['texto'] );
		// The hash is of the stored text: adding asterisks is a new version; drawing it does not change it.
		$this->assertNotSame( hash( 'sha256', $con['texto'] ), hash( 'sha256', $sen['texto'] ) );
		$this->assertStringContainsString( 'hash( \'sha256\', $r[\'texto\'] )', $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'publicar_acordo' ) );
		$this->assertStringNotContainsString( 'acordo_html', $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'publicar_acordo' ) );
		// strip_tags (and sanitize_textarea_field in WordPress) never touch «*».
		$this->assertSame( 'a **b** c', ANPA_Socios_Colab::parrafo( 'a **b** c', 100 ) );
	}

	// ── Where it is shown ─────────────────────────────────────────────

	public function test_js_twin_builds_nodes_only(): void {
		$js = $this->src( 'assets/js/colab-acordo.js' );
		foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval(' ) as $mal ) {
			$this->assertStringNotContainsString( $mal, $js, $mal );
		}
		$this->assertStringContainsString( 'module.exports = api;', $js, 'testable in node without a DOM' );
		$this->assertStringContainsString( 'var TITULO_CLAUSULA_MAX = ' . ANPA_Socios_Colab::ACORDO_TITULO_CLAUSULA_MAX . ';', $js );
		$this->assertStringContainsString( "t.textContent = b.numero + '. ' + b.titulo + '.';", $js );
	}

	public function test_public_form_uses_the_renderer(): void {
		$js = $this->src( 'assets/js/colab-adhesion.js' );
		$this->assertStringContainsString( 'window.anpaColabAcordo.pintar(estado.acordo.texto, document)', $js );
		// 1.120.0: the agreement opens in a dialog labelled by its title.
		$this->assertStringContainsString( "attrs: { 'aria-labelledby': id + '-titulo', role: DIALOGO_NATIVO ? null : 'region' }", $js );
		$this->assertStringNotContainsString( 'innerHTML', $js );
		$page = $this->src( 'includes/class-anpa-socios-colab-page.php' );
		$this->assertStringContainsString( "self::enqueue_script( 'anpa-colab-adhesion', 'assets/js/colab-adhesion.js', array( self::registrar_acordo() ) );", $page );
		$css = $this->src( 'assets/css/colab.css' );
		$this->assertStringContainsString( '.anpa-colab-app .anpa-colab-acordo-texto .anpa-acordo-titulo', $css );
		$this->assertStringContainsString( ".anpa-colab-app .anpa-colab-acordo-texto:focus-visible", $css );
		$this->assertMatchesRegularExpression( '/\.anpa-colab-app \.anpa-colab-acordo-texto \{[^}]*font-size: 1rem;/', $css, '16 px body on phones' );
	}

	public function test_admin_shows_structure_versions_and_preview(): void {
		$r = $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'render_acordo' );
		$this->assertStringContainsString( "ANPA_Socios_Colab::acordo_html( (string) ( \$a['texto'] ?? '' ) )", $r );
		$this->assertStringContainsString( "ANPA_Socios_Colab::acordo_html( (string) ( \$v['texto'] ?? '' ) )", $r, 'older versions too' );
		$this->assertStringContainsString( 'Para resaltar algo, ponlle dous asteriscos a cada lado: **así**. A primeira liña é o título e cada cláusula empeza por “1. Título.”', $r );
		$this->assertStringContainsString( 'data-anpa-acordo-vista="colab-acordo-texto"', $r );
		$this->assertStringContainsString( 'wp_enqueue_script( ANPA_Socios_Colab_Page::registrar_acordo() );', $r );
		$this->assertStringContainsString( 'esc_textarea( $texto )', $r, 'the textarea keeps the raw text' );
	}

	public function test_help_and_changelog(): void {
		$this->assertStringContainsString( 'dous asteriscos a cada lado (**así**)', $this->src( 'includes/class-anpa-socios-colab-modulo.php' ) );
		$ch = $this->src( 'CHANGELOG.md' );
		$i  = strpos( $ch, '## [1.117.0]' );
		$j  = strpos( $ch, "\n## [", (int) $i + 5 );
		$e  = substr( $ch, (int) $i, (int) $j - (int) $i );
		$this->assertLessThan( strpos( $e, '### Security' ), strpos( $e, '### Added' ) );
		$this->assertStringContainsString( 'acordo de colaboración', $e );
	}
}
