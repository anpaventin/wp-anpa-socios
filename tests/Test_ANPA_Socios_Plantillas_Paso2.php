<?php
/**
 * 1.114.0 «plantillas paso 2»: the {{name}} editor (converter), the required
 * data, the line diff, the live preview endpoint and the save handler
 * (conversion back, refusal, unchanged detection).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return true;
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) {
		return $GLOBALS['anpa_test_transients'][ $key ] ?? false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $expiration = 0 ) {
		$GLOBALS['anpa_test_transients'][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $key ) {
		unset( $GLOBALS['anpa_test_transients'][ $key ] );
		return true;
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return 7;
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

final class Test_ANPA_Socios_Plantillas_Paso2 extends TestCase {

	use ANPA_Socios_Inspection_Helpers;

	const OPTION = 'anpa_socios_email_templates';

	/** Real values passed to the preview (no WordPress links in the tests). */
	const REAIS = array(
		'association_name' => 'ANPA Proba',
		'contact_email'    => 'xunta@example.org',
		'login_url'        => 'https://example.org/area/',
		'xestion_url'      => 'https://example.org/wp-admin/admin.php?page=anpa-socios-management&section=aprobacions',
	);

	protected function setUp(): void {
		parent::setUp();
		delete_option( self::OPTION );
		delete_option( ANPA_Socios_Config::OPTION_SIGNATURE );
	}

	protected function tearDown(): void {
		delete_option( self::OPTION );
		delete_option( ANPA_Socios_Config::OPTION_SIGNATURE );
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( __DIR__ . '/../' . $rel );
	}

	private function fn( string $src, string $name ): string {
		$i = $this->marker( $src, 'function ' . $name . '(' );
		$j = strpos( $src, "\n\t}\n", $i );
		return substr( $src, $i, (int) $j - $i );
	}

	/** @return array<int,string> */
	private function ids(): array {
		return array_keys( ANPA_Socios_Email_Template_Store::get_all_defaults() );
	}

	private function vars( string $id, string $campo ): array {
		return ANPA_Socios_Email_Template_Store::get_variables( $id )[ $campo ];
	}

	private function chaves( string $texto, array $vars ): string {
		return ANPA_Socios_Plantillas_Conversor::a_chaves( $texto, $vars );
	}

	private function printf( string $texto, array $vars, array $modelos = array() ): string {
		$r = ANPA_Socios_Plantillas_Conversor::a_printf( $texto, $vars, $modelos );
		$this->assertTrue( $r['ok'], (string) ( $r['erro'] ?? '' ) );
		return (string) $r['texto'];
	}

	/** One field rendered through the real renderer, with samples. */
	private function render( string $id, string $campo, string $texto, array $ctx = array() ): string {
		$ctx = array() !== $ctx ? $ctx : ANPA_Socios_Plantillas_Mostras::contexto( $id, ANPA_Socios_Email_Template_Store::get_variables( $id ), self::REAIS );
		$t   = array( 'subject' => '', 'html' => '', 'text' => '' );
		$t[ $campo ] = $texto;
		return ANPA_Socios_Email_Template_Renderer::render( $id, $ctx, $t )[ $campo ];
	}

	/** A context with one unique marker per variable. */
	private function marcas( string $id ): array {
		$out = array();
		foreach ( array_keys( ANPA_Socios_Plantillas_Mostras::contexto( $id, ANPA_Socios_Email_Template_Store::get_variables( $id ) ) ) as $i => $n ) {
			$out[ $n ] = '_url' === substr( $n, -4 ) ? 'https://m' . $i . '.example.org/' : 'MARCA' . $i . 'X';
		}
		return $out;
	}

	// ── Converter: identity over every default ───────────────────────

	public function test_every_default_comes_back_byte_for_byte(): void {
		$n = 0;
		foreach ( $this->ids() as $id ) {
			$d = ANPA_Socios_Email_Template_Store::get_default( $id );
			foreach ( array( 'subject', 'html', 'text' ) as $f ) {
				$v = $this->vars( $id, $f );
				$this->assertStringNotContainsString( '{{', $d[ $f ], 'no default has braces: ' . $id . '.' . $f );
				$c = $this->chaves( $d[ $f ], $v );
				$this->assertStringNotContainsString( '%s', $c, $id . '.' . $f );
				$this->assertSame( 0, preg_match( '/%\d+\$s/', $c ), $id . '.' . $f );
				// As the editor saves it: the stored text and the default are the modelos.
				$this->assertSame( $d[ $f ], $this->printf( $c, $v, array( $d[ $f ], $d[ $f ] ) ), $id . '.' . $f );
				$n++;
			}
		}
		$this->assertSame( 132, $n, '1.114.0 paso 3: 44 core templates' );
	}

	public function test_editing_only_the_words_keeps_every_token_of_a_default(): void {
		foreach ( $this->ids() as $id ) {
			$d = ANPA_Socios_Email_Template_Store::get_default( $id );
			foreach ( array( 'subject', 'html', 'text' ) as $f ) {
				$v = $this->vars( $id, $f );
				$c = 'Ola. ' . $this->chaves( $d[ $f ], $v ) . ' Grazas.';
				$this->assertSame( 'Ola. ' . $d[ $f ] . ' Grazas.', $this->printf( $c, $v, array( $d[ $f ] ) ), $id . '.' . $f . ' (mixed %s / %5$s kept)' );
			}
		}
	}

	public function test_without_modelo_every_default_renders_the_same_and_plain_ones_are_identical(): void {
		$identicos = 0;
		foreach ( $this->ids() as $id ) {
			$d = ANPA_Socios_Email_Template_Store::get_default( $id );
			foreach ( array( 'subject', 'html', 'text' ) as $f ) {
				$v    = $this->vars( $id, $f );
				$volta = $this->printf( $this->chaves( $d[ $f ], $v ), $v );
				$this->assertSame( $this->render( $id, $f, $d[ $f ] ), $this->render( $id, $f, $volta ), $id . '.' . $f . ' (samples)' );
				$this->assertSame( $this->render( $id, $f, $d[ $f ], $this->marcas( $id ) ), $this->render( $id, $f, $volta, $this->marcas( $id ) ), $id . '.' . $f . ' (markers)' );
				// Only %s, using the whole list in order: the canonical form is the same text.
				if ( false === strpos( $d[ $f ], '$s' ) && ANPA_Socios_Plantillas_Conversor::nomes( $this->chaves( $d[ $f ], $v ) ) === $v ) {
					$this->assertSame( $d[ $f ], $volta, $id . '.' . $f );
					$identicos++;
				}
			}
		}
		$this->assertGreaterThan( 90, $identicos );
		// All positional, out of order, unique names: identical as well.
		$o = ANPA_Socios_Email_Template_Store::get_default( 'oferta_extraescolar' );
		$this->assertSame( $o['html'], $this->printf( $this->chaves( $o['html'], $this->vars( 'oferta_extraescolar', 'html' ) ), $this->vars( 'oferta_extraescolar', 'html' ) ) );
	}

	public function test_a_chaves_follows_php_sprintf_for_mixed_tokens(): void {
		$v = array( 'a', 'b', 'c', 'd', 'e' );
		$this->assertSame( '{{a}} {{b}} {{e}} {{c}} 50% %%s', $this->chaves( '%s %s %5$s %s 50%% %%%%s', $v ) );
		$this->assertSame( sprintf( '%s %s %5$s %s', 'A', 'B', 'C', 'D', 'E' ), 'A B E C' );
		$this->assertSame( 'x %9$s y', $this->chaves( 'x %9$s y', $v ), 'out of range: left as it is' );
		$this->assertSame( 'Sen datos: 100%%', $this->chaves( 'Sen datos: 100%%', array() ), 'a field without variables is sent as it is' );
		$this->assertSame( '{{nome}}', ANPA_Socios_Plantillas_Conversor::chave( 'nome' ) );
	}

	public function test_a_printf_forms_and_percent(): void {
		$v = array( 'trimestre', 'association_name' );
		$this->assertSame( 'O %s trimestre — %s', $this->printf( 'O {{trimestre}} trimestre — {{association_name}}', $v ), 'list order once each: %s' );
		$this->assertSame( '%2$s: %1$s', $this->printf( '{{association_name}}: {{trimestre}}', $v ), 'other order: positional' );
		$this->assertSame( 'Só %1$s', $this->printf( 'Só {{trimestre}}', $v ), 'a variable removed: positional' );
		$this->assertSame( '%1$s e %1$s — %2$s', $this->printf( '{{trimestre}} e {{trimestre}} — {{association_name}}', $v ), 'repeated' );
		$this->assertSame( '50%% de %s — %s', $this->printf( '50% de {{ trimestre }} — {{association_name}}', $v ), 'literal % escaped; spaces in braces tolerated' );
		$this->assertSame( 'Sen datos: 100%', $this->printf( 'Sen datos: 100%', array() ), 'no variables: no escaping (sent as it is)' );
		$this->assertSame( '', $this->printf( '', $v ) );
		// Duplicated names in the list (aprobacion: login_url twice).
		$this->assertSame( '<a href="%s">%s</a>', $this->printf( '<a href="{{login_url}}">{{login_url}}</a>', array( 'login_url', 'login_url' ) ) );
		$this->assertSame( '<a href="%1$s">x</a>', $this->printf( '<a href="{{login_url}}">x</a>', array( 'login_url', 'login_url' ) ) );
		$this->assertSame( array( 'a', 'b', 'a' ), ANPA_Socios_Plantillas_Conversor::nomes( '{{a}} x {{ b }} {{a}}' ) );
	}

	public function test_a_printf_errors_are_galician_and_name_the_problem(): void {
		$v = array( 'nome', 'codigo' );
		$e = ANPA_Socios_Plantillas_Conversor::a_printf( 'Ola {{apelido}}', $v );
		$this->assertFalse( $e['ok'] );
		$this->assertStringContainsString( 'Este dato non existe neste correo: {{apelido}}', $e['erro'] );

		$e = ANPA_Socios_Plantillas_Conversor::a_printf( '{{x}} {{y}} {{nome}}', $v );
		$this->assertStringContainsString( 'Estes datos non existen neste correo: {{x}}, {{y}}', $e['erro'] );

		foreach ( array( 'Ola {{nome}', 'Ola {{ nome', 'Ola nome}}', '{{nome}} }}', 'Ola {{}}x{{' ) as $mal ) {
			$e = ANPA_Socios_Plantillas_Conversor::a_printf( $mal, $v );
			$this->assertFalse( $e['ok'], $mal );
			$this->assertStringContainsString( 'chaves mal escritas', (string) ( $e['erro'] ?? '' ), $mal );
		}

		$e = ANPA_Socios_Plantillas_Conversor::a_printf( 'Ola {{nome}}', array() );
		$this->assertStringContainsString( 'Este campo non leva datos variables: quita {{nome}}', $e['erro'] );

		$e = ANPA_Socios_Plantillas_Conversor::a_printf( 'Ola {{Nome}}', $v );
		$this->assertFalse( $e['ok'], 'names are exact' );
		$this->assertTrue( ANPA_Socios_Plantillas_Conversor::a_printf( 'Ola { nome } e }{', $v )['ok'], 'single braces are text' );
	}

	// ── Converter: old customised copies ─────────────────────────────

	/** @return array<string,array{0:string,1:string,2:string}> */
	public function vellas(): array {
		return array(
			'posicional'      => array( 'oferta_extraescolar', 'subject', 'Praza en %1$s para %2$s' ),
			'repetida'        => array( 'matricula_rexeitada', 'html', '<p>%1$s, %1$s: %2$s</p><p>%3$s</p>' ),
			'porcento'        => array( 'matriculas_abertas', 'subject', '100%% aberto o %s trimestre — %s' ),
			'variable_quitada' => array( 'baixa_socio', 'html', '<p>Nome: %s %s</p>' ),
			'mixta'           => array( 'baixa_extraescolar_programada', 'html', '<p>%s %s %s %s %5$s %9$s</p><p>%6$s</p>' ),
			'chaves_literais' => array( 'aprobacion', 'html', '<p>Ola {{nome}}: entra en %s</p>' ),
			'porcento_solto'  => array( 'rexeitamento', 'html', '<p>50% de desconto, escribe a %s</p>' ),
		);
	}

	/**
	 * @dataProvider vellas
	 */
	public function test_old_customised_text_untouched_comes_back_identical( string $id, string $campo, string $vello ): void {
		$v = $this->vars( $id, $campo );
		$d = ANPA_Socios_Email_Template_Store::get_default( $id )[ $campo ];
		$c = $this->chaves( $vello, $v );
		$this->assertSame( $vello, $this->printf( $c, $v, array( $vello, $d ) ), 'byte for byte' );
		$this->assertSame( $vello, $this->printf( str_replace( "\n", "\r\n", $c ), $v, array( $vello, $d ) ), 'CRLF from the browser' );
		$this->assertSame( $this->render( $id, $campo, $vello ), $this->render( $id, $campo, $this->printf( $c, $v, array( $vello, $d ) ) ) );
	}

	/**
	 * @dataProvider vellas
	 */
	public function test_old_customised_text_renders_the_same_without_modelo( string $id, string $campo, string $vello ): void {
		if ( in_array( $vello, array( '<p>Ola {{nome}}: entra en %s</p>', '<p>50% de desconto, escribe a %s</p>' ), true ) ) {
			// Those two only stay as they were untouched (literal braces become a datum;
			// the stray % that made sprintf fall back to the default is escaped).
			$this->assertTrue( true );
			return;
		}
		$v = $this->vars( $id, $campo );
		$volta = $this->printf( $this->chaves( $vello, $v ), $v );
		$this->assertSame( $this->render( $id, $campo, $vello ), $this->render( $id, $campo, $volta ) );
		$this->assertSame( $this->render( $id, $campo, $vello, $this->marcas( $id ) ), $this->render( $id, $campo, $volta, $this->marcas( $id ) ) );
	}

	public function test_old_positional_text_keeps_its_form(): void {
		$this->assertSame( 'Praza en %1$s para %2$s', $this->printf( 'Praza en {{actividade}} para {{alumno}}', $this->vars( 'oferta_extraescolar', 'subject' ) ) );
		$this->assertSame( '100%% aberto o %s trimestre — %s', $this->printf( '100% aberto o {{trimestre}} trimestre — {{association_name}}', $this->vars( 'matriculas_abertas', 'subject' ) ) );
	}

	// ── Required data ────────────────────────────────────────────────

	public function test_required_map_only_names_existing_templates_and_variables(): void {
		$this->assertNotEmpty( ANPA_Socios_Plantillas_Obrigatorias::MAPA );
		foreach ( ANPA_Socios_Plantillas_Obrigatorias::MAPA as $id => $campos ) {
			$this->assertTrue( ANPA_Socios_Email_Template_Store::existe( $id ), $id );
			$d = ANPA_Socios_Email_Template_Store::get_default( $id );
			foreach ( $campos as $campo => $nomes ) {
				$this->assertContains( $campo, array( 'subject', 'html' ), $id );
				$this->assertNotEmpty( $nomes, $id );
				$this->assertSame( array_values( array_unique( $nomes ) ), $nomes, $id );
				foreach ( $nomes as $n ) {
					$this->assertContains( $n, $this->vars( $id, $campo ), $id . '.' . $campo . '.' . $n );
					$this->assertArrayHasKey( $n, ANPA_Socios_Plantillas_Mostras::ETIQUETAS, $n );
				}
				// The default text itself has them all.
				$this->assertSame( array(), ANPA_Socios_Plantillas_Obrigatorias::faltan( $id, $campo, ANPA_Socios_Plantillas_Conversor::nomes( $this->chaves( $d[ $campo ], $this->vars( $id, $campo ) ) ) ), $id );
			}
		}
		$this->assertSame( array( 'codigo' ), ANPA_Socios_Plantillas_Obrigatorias::de( 'verification_code', 'html' ) );
		$this->assertSame( array(), ANPA_Socios_Plantillas_Obrigatorias::de( 'verification_code', 'subject' ) );
		$this->assertSame( array(), ANPA_Socios_Plantillas_Obrigatorias::de( 'non_existe', 'html' ) );
		$this->assertSame( array( 'login_url' ), ANPA_Socios_Plantillas_Obrigatorias::faltan( 'aprobacion', 'html', array() ) );
		$this->assertSame( array( 'grupo' ), ANPA_Socios_Plantillas_Obrigatorias::faltan( 'matricula_alta_aviso', 'html', array( 'alumno', 'actividade' ) ) );
	}

	public function test_every_variable_has_a_label(): void {
		foreach ( $this->ids() as $id ) {
			foreach ( ANPA_Socios_Email_Template_Store::get_variables( $id ) as $lista ) {
				foreach ( $lista as $n ) {
					$this->assertArrayHasKey( $n, ANPA_Socios_Plantillas_Mostras::ETIQUETAS, $n );
				}
			}
		}
		$this->assertSame( 'Ligazón a Aprobacións', ANPA_Socios_Plantillas_Mostras::etiqueta( 'login_url', 'pendente_aprobacion' ) );
		$this->assertSame( 'Ligazón á área de socios/as', ANPA_Socios_Plantillas_Mostras::etiqueta( 'login_url', 'aprobacion' ) );
		$this->assertSame( 'descoñecida', ANPA_Socios_Plantillas_Mostras::etiqueta( 'descoñecida' ) );
		$this->assertSame( '2', ANPA_Socios_Plantillas_Mostras::mostra( 'trimestre', 'matricula_alta_aviso' ) );
	}

	// ── Line diff ────────────────────────────────────────────────────

	public function test_diff_splits_html_blocks_and_marks_changes(): void {
		$this->assertSame( array( '<p>Un</p>', '<p>Dous<br>', 'tres</p>', '<ul>', '<li>a</li>', '</ul>' ), ANPA_Socios_Plantillas_Diferenzas::partir( "<p>Un</p><p>Dous<br>tres</p>\r\n<ul><li>a</li></ul>" ) );
		$d = ANPA_Socios_Plantillas_Diferenzas::linhas( '<p>Un</p><p>Dous</p><p>Tres</p>', '<p>Un</p><p>DOUS</p><p>Tres</p><p>Catro</p>' );
		$this->assertSame(
			array(
				array( '=', '<p>Un</p>' ),
				array( '-', '<p>Dous</p>' ),
				array( '+', '<p>DOUS</p>' ),
				array( '=', '<p>Tres</p>' ),
				array( '+', '<p>Catro</p>' ),
			),
			$d
		);
		$this->assertSame( array( array( '-', 'a' ) ), ANPA_Socios_Plantillas_Diferenzas::linhas( 'a', '' ) );
		$this->assertSame( array( array( '+', 'b' ) ), ANPA_Socios_Plantillas_Diferenzas::linhas( '', 'b' ) );
		$this->assertTrue( ANPA_Socios_Plantillas_Diferenzas::iguais( "<p>a</p>\n<p>b</p>", '<p>a</p><p>b</p>' ) );
		$this->assertFalse( ANPA_Socios_Plantillas_Diferenzas::iguais( '<p>a</p>', '<p>b</p>' ) );
	}

	// ── Live preview endpoint ────────────────────────────────────────

	public function test_preview_guards(): void {
		update_option( self::OPTION, array( 'aprobacion' => array( 'subject' => 'Gardado %s', 'html' => '<p>%s</p>', 'text' => 't', 'modified' => '2026-10-01 10:00:00' ) ) );
		$antes = get_option( self::OPTION );

		$r = ANPA_Socios_Email_Template_Actions::previa( false, true, 'aprobacion', 'A', '<p>{{login_url}}</p>', self::REAIS );
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 403, $r['status'] );
		$this->assertArrayNotHasKey( 'html', $r['datos'] );

		$r = ANPA_Socios_Email_Template_Actions::previa( true, false, 'aprobacion', 'A', '<p>{{login_url}}</p>', self::REAIS );
		$this->assertSame( 403, $r['status'] );
		$this->assertArrayNotHasKey( 'html', $r['datos'] );

		$this->assertSame( 400, ANPA_Socios_Email_Template_Actions::previa( true, true, 'non_existe', 'A', 'B', self::REAIS )['status'] );
		$this->assertSame( 400, ANPA_Socios_Email_Template_Actions::previa( true, true, 'send_from_master', 'A', 'B', self::REAIS )['status'], 'hidden template' );

		$r = ANPA_Socios_Email_Template_Actions::previa( true, true, 'aprobacion', 'A {{association_name}}', '<p>{{nome}}</p>', self::REAIS );
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 200, $r['status'], 'shown inline instead of the preview' );
		$this->assertStringContainsString( 'Texto do correo: Este dato non existe neste correo: {{nome}}', $r['datos']['erro'] );

		$this->assertSame( $antes, get_option( self::OPTION ), 'nothing stored' );

		$a = $this->src( 'includes/class-anpa-socios-email-template-actions.php' );
		$h = $this->fn( $a, 'handle_previa' );
		$this->assertStringContainsString( 'current_user_can( self::CAP )', $h );
		$this->assertStringContainsString( 'wp_verify_nonce( $nonce, self::NONCE_PREVIA )', $h );
		$this->assertStringContainsString( "add_action( 'wp_ajax_' . self::ACTION_PREVIA, array( __CLASS__, 'handle_previa' ) );", $a );
		$this->assertStringNotContainsString( 'wp_ajax_nopriv_', $a );
		$e = $this->src( 'includes/class-anpa-socios-email.php' );
		foreach ( array( $h, $this->fn( $a, 'previa' ), $this->fn( $e, 'previsualizar_plantilla' ) ) as $b ) {
			foreach ( array( 'wp_mail', 'send_from_master', 'Store::save', 'update_option', 'set_transient', 'audit(' ) as $nunca ) {
				$this->assertStringNotContainsString( $nunca, $b, $nunca );
			}
		}
	}

	public function test_preview_renders_the_unsaved_text_like_the_real_send(): void {
		update_option( ANPA_Socios_Config::OPTION_SIGNATURE, 'ANPA Proba · Rúa 1' );
		update_option( self::OPTION, array( 'aprobacion' => array( 'subject' => 'Gardado %s', 'html' => '<p>Gardado %s</p>', 'text' => 't', 'modified' => '2026-10-01 10:00:00' ) ) );
		$antes = get_option( self::OPTION );

		$r = ANPA_Socios_Email_Template_Actions::previa( true, true, 'aprobacion', 'Benvida a {{association_name}} — 100%', '<p>Entra: <a href="{{login_url}}">{{login_url}}</a></p><p></p><script>x</script>', self::REAIS );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( 'Benvida a ANPA Proba — 100%', $r['datos']['subject'] );
		$h = $r['datos']['html'];
		$this->assertStringStartsWith( '<!DOCTYPE html>', $h );
		$this->assertStringContainsString( '<p>Entra: <a href="https://example.org/area/">https://example.org/area/</a></p>', $h );
		$this->assertStringContainsString( 'ANPA Proba · Rúa 1', $h, 'with the signature' );
		$this->assertStringNotContainsString( '<script>', $h );
		$this->assertStringNotContainsString( '<p></p>', $h, 'empty paragraphs dropped as in the send' );
		$this->assertStringNotContainsString( 'Gardado', $h, 'the unsaved text, not the stored one' );
		$this->assertSame( 0, preg_match( '/%(?:\d+\$)?s|\{\{/', $h . $r['datos']['subject'] ) );
		$this->assertSame( '', $r['datos']['avisos'] );
		$this->assertSame( $antes, get_option( self::OPTION ), 'nothing stored' );

		$r = ANPA_Socios_Email_Template_Actions::previa( true, true, 'aprobacion', 'X', '<p>Sen ligazón</p>', self::REAIS );
		$this->assertTrue( $r['ok'] );
		$this->assertStringContainsString( '«Ligazón á área de socios/as» ({{login_url}})', $r['datos']['avisos'], 'warns of a missing required data' );

		// Every default, untouched, previews with no placeholder left.
		foreach ( $this->ids() as $id ) {
			if ( ! ANPA_Socios_Plantillas_Catalogo::visible( $id ) ) {
				continue;
			}
			$d = ANPA_Socios_Email_Template_Store::get_default( $id );
			$r = ANPA_Socios_Email_Template_Actions::previa( true, true, $id, $this->chaves( $d['subject'], $this->vars( $id, 'subject' ) ), $this->chaves( $d['html'], $this->vars( $id, 'html' ) ), self::REAIS );
			$this->assertTrue( $r['ok'], $id );
			$this->assertSame( 0, preg_match( '/%(?:\d+\$)?s|\{\{/', $r['datos']['html'] . $r['datos']['subject'] ), $id );
			$this->assertSame( '', $r['datos']['avisos'], $id );
		}
	}

	// ── Save handler ─────────────────────────────────────────────────

	private function preparar( string $id, string $subject, string $html ): array {
		return ANPA_Socios_Email_Template_Actions::preparar_gardado( $id, $subject, $html, ANPA_Socios_Email_Template_Store::get( $id ) );
	}

	public function test_untouched_save_is_unchanged_for_defaults_and_old_copies(): void {
		foreach ( $this->ids() as $id ) {
			$d = ANPA_Socios_Email_Template_Store::get_default( $id );
			$p = $this->preparar( $id, $this->chaves( $d['subject'], $this->vars( $id, 'subject' ) ), $this->chaves( $d['html'], $this->vars( $id, 'html' ) ) );
			$this->assertSame( 'sen_cambios', $p['estado'], $id );
		}

		// Old-style customised copies: mixed, repeated, %% literal, a variable removed,
		// and one that already lacked a required data (not refused while untouched).
		$vellas = array(
			'baixa_extraescolar_programada' => array( 'Baixa: %s (%s)', '<p>%s %s %s %s %5$s %9$s</p><p>%6$s</p>' ),
			'matricula_rexeitada'           => array( '%3$s: %1$s', '<p>%1$s, %1$s: %2$s</p>' ),
			'matriculas_abertas'            => array( '100%% o %s trimestre — %s', '<p>Abertas %s</p>' . "\n" . '<p>%5$s</p>' ),
			'aprobacion'                    => array( 'Ola — %s', '<p>Xa es socio/a.</p>' ),
		);
		$opt = array();
		foreach ( $vellas as $id => $t ) {
			$opt[ $id ] = array( 'subject' => $t[0], 'html' => $t[1], 'text' => 'vello', 'modified' => '2026-10-01 10:00:00' );
		}
		update_option( self::OPTION, $opt );
		foreach ( $vellas as $id => $t ) {
			$s = $this->chaves( $t[0], $this->vars( $id, 'subject' ) );
			$h = str_replace( "\n", "\r\n", $this->chaves( $t[1], $this->vars( $id, 'html' ) ) );
			$this->assertSame( 'sen_cambios', $this->preparar( $id, $s, $h )['estado'], $id );
		}
		$this->assertSame( $opt, get_option( self::OPTION ), 'nothing stored' );
	}

	public function test_equivalent_but_not_identical_is_unchanged(): void {
		$a = array( 'subject' => 'C %s', 'html' => '<p>%1$s: %2$s</p>', 'text' => '' );
		$this->assertTrue( ANPA_Socios_Email_Template_Actions::equivalentes( 'verification_code', $a, 'C %1$s', '<p>%s: %s</p>' ) );
		$this->assertFalse( ANPA_Socios_Email_Template_Actions::equivalentes( 'verification_code', $a, 'C %s', '<p>%2$s: %1$s</p>' ) );
		// Same text as the samples but without the datum: not the same email.
		$mostra = ANPA_Socios_Plantillas_Mostras::MOSTRAS['nome'];
		$this->assertFalse( ANPA_Socios_Email_Template_Actions::equivalentes( 'verification_code', $a, 'C %s', '<p>' . $mostra . ': %2$s</p>' ) );
	}

	public function test_a_real_change_is_converted_back_and_saved_as_sprintf(): void {
		$p = $this->preparar( 'aprobacion', 'Xa es socio/a de {{association_name}} — 100%', '<p>Entra en <a href="{{login_url}}">a túa área</a>.</p>' );
		$this->assertSame( 'gardar', $p['estado'] );
		$this->assertSame( 'Xa es socio/a de %s — 100%%', $p['subject'] );
		$this->assertSame( '<p>Entra en <a href="%1$s">a túa área</a>.</p>', $p['html'] );
		$this->assertFalse( get_option( self::OPTION ), 'preparar stores nothing' );

		// And once stored, it renders as the junta wrote it.
		$this->assertTrue( ANPA_Socios_Email_Template_Store::save( 'aprobacion', $p['subject'], $p['html'], 'texto' ) );
		$r = ANPA_Socios_Email_Template_Renderer::render( 'aprobacion', array( 'association_name' => 'ANPA', 'login_url' => 'https://example.org/a/' ) );
		$this->assertSame( 'Xa es socio/a de ANPA — 100%', $r['subject'] );
		$this->assertSame( '<p>Entra en <a href="https://example.org/a/">a túa área</a>.</p>', $r['html'] );
	}

	public function test_refused_save_names_the_missing_datum_and_stores_nothing(): void {
		$p = $this->preparar( 'verification_code', 'Código — {{association_name}}', '<p>Ola {{nome}}, o teu código chegará axiña.</p>' );
		$this->assertSame( 'rexeitada', $p['estado'] );
		$this->assertStringContainsString( '«Código de verificación» ({{codigo}})', $p['erro'] );

		$p = $this->preparar( 'matricula_cambio_grupo_aviso', '{{alumno}}', '<p>{{alumno}} cambia en {{actividade}}</p>' );
		$this->assertSame( 'rexeitada', $p['estado'] );
		$this->assertStringContainsString( '«Grupo anterior» ({{grupo_orixe}})', $p['erro'] );
		$this->assertStringContainsString( '«Grupo» ({{grupo}})', $p['erro'] );

		$p = $this->preparar( 'aprobacion', 'Ola {{nome}}', '<p>{{login_url}}</p>' );
		$this->assertSame( 'rexeitada', $p['estado'] );
		$this->assertStringStartsWith( 'Asunto: Este dato non existe neste correo: {{nome}}', $p['erro'] );

		$p = $this->preparar( 'aprobacion', 'Ola', '<p>{{login_url}</p>' );
		$this->assertStringStartsWith( 'Texto do correo: Hai unhas chaves mal escritas', $p['erro'] );

		// The required check looks at the sanitised text (kses keeps the text of a stripped tag).
		$p = $this->preparar( 'verification_code', 'X', '<p>Ola</p><script>{{codigo}}</script>' );
		$this->assertSame( 'gardar', $p['estado'], 'kses keeps the text of a stripped tag' );

		$this->assertFalse( get_option( self::OPTION ), 'nothing stored' );
	}

	public function test_refused_save_keeps_the_typed_text_once(): void {
		$r = new ReflectionMethod( 'ANPA_Socios_Email_Template_Actions', 'gardar_borrador' );
		if ( PHP_VERSION_ID < 80100 ) {
			$r->setAccessible( true );
		}
		$r->invoke( null, 'aprobacion', 'Asunto {{x}}', '<p>O meu texto</p>', 'Motivo' );
		$this->assertSame( array( 'subject' => 'Asunto {{x}}', 'html' => '<p>O meu texto</p>', 'erro' => 'Motivo' ), ANPA_Socios_Email_Template_Actions::tomar_borrador( 'aprobacion' ) );
		$this->assertNull( ANPA_Socios_Email_Template_Actions::tomar_borrador( 'aprobacion' ), 'read once' );
		$this->assertNull( ANPA_Socios_Email_Template_Actions::tomar_borrador( 'rexeitamento' ) );
	}

	public function test_save_handler_order(): void {
		$b = $this->fn( $this->src( 'includes/class-anpa-socios-email-template-actions.php' ), 'handle_save' );
		$prep = $this->marker( $b, 'self::preparar_gardado( $template_id, $subject, $html, $actual )' );
		$bor  = $this->marker( $b, 'self::gardar_borrador( $template_id, $subject, $html, $p[\'erro\'] )' );
		$rex  = $this->marker( $b, "self::redirect_back( 'rexeitada', 'error', \$template_id )" );
		$sen  = $this->marker( $b, 'Store::sen_cambios(' );
		$save = $this->marker( $b, 'Store::save(' );
		$this->assertLessThan( $bor, $prep );
		$this->assertLessThan( $rex, $bor );
		$this->assertLessThan( $sen, $rex );
		$this->assertLessThan( $save, $sen );
		$this->assertStringNotContainsString( 'sanitize_text_field( $subject )', $b, 'sanitised after converting back (in preparar_gardado)' );
		$p = $this->fn( $this->src( 'includes/class-anpa-socios-email-template-actions.php' ), 'preparar_gardado' );
		$this->assertLessThan( $this->marker( $p, 'sanitize_text_field(' ), $this->marker( $p, 'a_printf(' ) );
		$this->assertLessThan( $this->marker( $p, 'Obrigatorias::faltan(' ), $this->marker( $p, 'self::equivalentes(' ), 'unchanged before required' );
	}

	// ── Screen ───────────────────────────────────────────────────────

	public function test_screen_wires_the_editor(): void {
		$p = $this->src( 'includes/class-anpa-socios-email-templates-page.php' );
		$f = $this->fn( $p, 'render_edit_form' );
		$this->assertStringContainsString( 'ANPA_Socios_Plantillas_Conversor::a_chaves( (string) $template[\'html\']', $f );
		$this->assertStringContainsString( 'ANPA_Socios_Email_Template_Actions::tomar_borrador( $id )', $f );
		$this->assertStringContainsString( 'sandbox=""', $f );
		$this->assertStringContainsString( 'id="anpa-plantilla-previa" hidden', $f, 'no preview without JavaScript' );
		$this->assertStringContainsString( 'id="anpa-desfacer" hidden', $f );
		$this->assertStringContainsString( 'data-gardado=', $f );
		$this->assertStringContainsString( 'self::render_orixinal( $orixinal, $gardado )', $f );
		$this->assertStringContainsString( "self::render_variables( \$id, \$vars['subject'] ?? array(), 'subject' );", $f );
		$this->assertStringContainsString( 'data-anpa-var=', $this->fn( $p, 'render_variables' ) );
		$this->assertStringContainsString( "'rexeitada'", $this->fn( $p, 'render_flash' ) );
		$e = $this->fn( $p, 'enqueue_assets' );
		$this->assertStringContainsString( 'current_user_can( self::CAP )', $e );
		$this->assertStringContainsString( 'wp_create_nonce( ANPA_Socios_Email_Template_Actions::NONCE_PREVIA )', $e );
		$this->assertStringContainsString( "add_action( 'admin_enqueue_scripts', array( 'ANPA_Socios_Email_Templates_Page', 'enqueue_assets' ) );", $this->src( 'anpa-socios.php' ) );

		$js = $this->src( 'assets/js/plantillas-editor.js' );
		foreach ( array( 'setTimeout( actualizar, 600 )', 'marco.srcdoc', 'data-gardado', 'cfg.nonce', "'<a href=\"\">'" ) as $k ) {
			$this->assertStringContainsString( $k, $js, $k );
		}
		$this->assertStringNotContainsString( 'innerHTML', $js, 'server text goes in as text, the HTML only into the sandbox' );

		foreach ( array( 'anpa-socios.php', 'tests/bootstrap.php' ) as $file ) {
			foreach ( array( 'conversor', 'obrigatorias', 'diferenzas' ) as $c ) {
				$this->assertStringContainsString( 'class-anpa-socios-plantillas-' . $c . '.php', $this->src( $file ), $file );
			}
		}
	}
}
