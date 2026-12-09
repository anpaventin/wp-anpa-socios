<?php
/**
 * 1.118.0: the factory text of the collaboration agreement and its
 * {{variables}}: the association's data (name, contact email, NIF, address,
 * registry entry) come from Axustes xerais → Asociación and are put in the
 * text when it is published, so every version keeps the data of that day.
 * The JS twin of the substitution (assets/js/colab-acordo.js) shares the
 * cases in fixtures/acordo-variables.json.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-backup.php';

final class Test_ANPA_Socios_Colab_Acordo_Fabrica extends TestCase {

	private const DATOS = array(
		'nome'     => 'ANPA As Brañas',
		'correo'   => 'xunta@example.org',
		'nif'      => 'G15140486',
		'enderezo' => 'CEP de Ventín, Rúa da Escola 1, 15000 Ventín',
		'rexistro' => 'Rexistro de Asociacións da Xunta de Galicia, número 1985/001574-1',
	);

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

	private function datos( array $cambios = array() ): array {
		return array_merge( self::DATOS, $cambios );
	}

	// ── The factory text ──────────────────────────────────────────────

	public function test_factory_text_is_the_model_word_for_word(): void {
		$f = ANPA_Socios_Colab::acordo_fabrica();
		$this->assertSame( rtrim( $this->src( 'tests/fixtures/acordo-fabrica.txt' ), "\n" ), $f );
		// Already clean: what is stored is exactly this.
		$r = ANPA_Socios_Colab::limpar_acordo( $f );
		$this->assertSame( '', $r['erro'] );
		$this->assertSame( $f, $r['texto'] );
		// Title, introduction, the 12 clauses and the contact line.
		$tipos = array_column( ANPA_Socios_Colab::acordo_bloques( $f ), 'tipo' );
		$this->assertSame( array_merge( array( 'titulo', 'paragrafo' ), array_fill( 0, 12, 'clausula' ), array( 'paragrafo' ) ), $tipos );
		$this->assertStringStartsWith( 'Acordo de colaboración coa Rede de colaboradores da {{anpa_nome}}', $f );
		$this->assertStringEndsWith( 'Contacto da ANPA: {{anpa_correo}}', $f );
		$this->assertStringContainsString( 'entre a {{anpa_nome}}{{anpa_datos}} (a ANPA)', $f );
		// Translatable: one string per block.
		$this->assertSame( 15, substr_count( $this->fn( 'includes/lib/class-anpa-socios-colab.php', 'acordo_fabrica' ), "__( '" ) );
	}

	public function test_factory_text_resolved_with_the_three_data(): void {
		$t = ANPA_Socios_Colab::acordo_resolver( ANPA_Socios_Colab::acordo_fabrica(), self::DATOS );
		$this->assertStringStartsWith( "Acordo de colaboración coa Rede de colaboradores da ANPA As Brañas\n\n", $t );
		$this->assertStringContainsString( 'Este acordo regula a colaboración entre a ANPA As Brañas, con NIF G15140486, inscrita no Rexistro de Asociacións da Xunta de Galicia, número 1985/001574-1, e con enderezo en CEP de Ventín, Rúa da Escola 1, 15000 Ventín (a ANPA) e o establecemento', $t );
		$this->assertStringContainsString( 'exércense escribindo a xunta@example.org;', $t );
		$this->assertStringEndsWith( 'Contacto da ANPA: xunta@example.org', $t );
		$this->assertFalse( ANPA_Socios_Colab::acordo_ten_variables( $t ) );
		$this->assertSame( array(), ANPA_Socios_Colab::acordo_faltan( ANPA_Socios_Colab::acordo_fabrica(), self::DATOS ) );
	}

	// ── {{anpa_datos}} ────────────────────────────────────────────────

	public function test_data_phrase_for_zero_to_three_data(): void {
		$rex = 'Rexistro de Asociacións da Xunta de Galicia, número 1985/001574-1';
		$f   = static function ( string $n, string $r, string $e ): string {
			return ANPA_Socios_Colab::acordo_frase_datos( $n, $r, $e );
		};
		$this->assertSame( '', $f( '', '', '' ) );
		$this->assertSame( ', con NIF G1', $f( 'G1', '', '' ) );
		$this->assertSame( ', inscrita no ' . $rex, $f( '', $rex, '' ) );
		$this->assertSame( ', con enderezo en Rúa 1', $f( '', '', 'Rúa 1' ) );
		$this->assertSame( ', con NIF G1 e con enderezo en Rúa 1', $f( 'G1', '', 'Rúa 1' ) );
		$this->assertSame( ', con NIF G1 e inscrita no ' . $rex, $f( 'G1', $rex, '' ) );
		$this->assertSame( ', inscrita no ' . $rex . ' e con enderezo en Rúa 1', $f( '', $rex, 'Rúa 1' ) );
		$this->assertSame( ', con NIF G15140486, inscrita no ' . $rex . ', e con enderezo en CEP de Ventín, Rúa 1', $f( 'G15140486', $rex, 'CEP de Ventín, Rúa 1' ) );
		// The article fits only a text starting with «Rexistro» (any case).
		$this->assertSame( ', inscrita no rexistro provincial, número 7', $f( '', 'rexistro provincial, número 7', '' ) );
		$this->assertSame( ', inscrita: Xunta de Galicia, número 7', $f( '', 'Xunta de Galicia, número 7', '' ) );
	}

	public function test_values_are_one_clean_line(): void {
		$this->assertSame( 'ANPA As Brañas', ANPA_Socios_Colab::acordo_valor( "  ANPA\n**As**  <b>Brañas</b>\t" ) );
		$this->assertSame( 'ab', ANPA_Socios_Colab::acordo_valor( '{{a}}b' ) );
		$this->assertSame( '', ANPA_Socios_Colab::acordo_valor( array( 'x' ) ) );
		$this->assertSame( ANPA_Socios_Colab::ACORDO_VALOR_MAX, mb_strlen( ANPA_Socios_Colab::acordo_valor( str_repeat( 'á', 500 ) ) ) );
		// Only the variables with a value; the phrase with whatever data there are.
		$v = ANPA_Socios_Colab::acordo_valores( array( 'nome' => 'A', 'correo' => 'c@example.org', 'nif' => ' ', 'enderezo' => 'Rúa 1' ) );
		$this->assertSame( array( 'anpa_nome' => 'A', 'anpa_correo' => 'c@example.org', 'anpa_enderezo' => 'Rúa 1', 'anpa_datos' => ', con enderezo en Rúa 1' ), $v );
		$this->assertSame( array(), ANPA_Socios_Colab::acordo_valores( array() ) );
		// A value can never bring a variable, a bold mark or a line break into the text.
		$t = ANPA_Socios_Colab::acordo_resolver( '{{anpa_nome}}', array( 'nome' => "**{{anpa_nif}}**\n\n1. Falso." ) );
		$this->assertSame( 'anpa_nif 1. Falso.', $t );
	}

	// ── Substitution: PHP and its JS twin ─────────────────────────────

	/** @return array<int,array{nome:string,texto:string,valores:array,resultado:string}> */
	private function casos(): array {
		$c = json_decode( $this->src( 'tests/fixtures/acordo-variables.json' ), true );
		$this->assertIsArray( $c );

		return $c;
	}

	public function test_shared_substitution_cases(): void {
		$casos = $this->casos();
		$this->assertGreaterThanOrEqual( 15, count( $casos ) );
		foreach ( $casos as $c ) {
			$this->assertSame( $c['resultado'], ANPA_Socios_Colab::acordo_substituir( $c['texto'], $c['valores'] ), $c['nome'] );
		}
	}

	public function test_js_twin_gives_the_same_results(): void {
		$node = $this->node();
		if ( '' === $node ) {
			$this->markTestSkipped( 'node is not available' );
		}
		$dir    = dirname( __DIR__ );
		// Single quotes only: escapeshellarg() drops double quotes on Windows.
		$script = "var a=require(process.argv[1]+'/assets/js/colab-acordo.js');"
			. "var c=JSON.parse(require('fs').readFileSync(process.argv[1]+'/tests/fixtures/acordo-variables.json','utf8'));"
			. 'process.stdout.write(JSON.stringify(c.map(function(x){return a.resolver(x.texto,x.valores);})));';
		$out = shell_exec( escapeshellarg( $node ) . ' -e ' . escapeshellarg( $script ) . ' ' . escapeshellarg( $dir ) );
		$this->assertIsString( $out );
		$this->assertSame( array_column( $this->casos(), 'resultado' ), json_decode( (string) $out, true ) );
	}

	private function node(): string {
		if ( ! function_exists( 'shell_exec' ) ) {
			return '';
		}
		$w = (string) shell_exec( ( '\\' === DIRECTORY_SEPARATOR ? 'where node 2>NUL' : 'command -v node 2>/dev/null' ) );
		$l = trim( (string) strtok( $w, "\r\n" ) );

		return '' !== $l && is_file( $l ) ? $l : '';
	}

	public function test_js_twin_knows_the_same_variables(): void {
		$js = $this->src( 'assets/js/colab-acordo.js' );
		$this->assertStringContainsString( "var VARIABLES = ['" . implode( "', '", array_keys( ANPA_Socios_Colab::ACORDO_VARIABLES ) ) . "'];", $js );
		$this->assertStringContainsString( 'var RE_VARIABLE = ' . trim( ANPA_Socios_Colab::ACORDO_RE_VARIABLE ) . 'g;', $js );
		$this->assertStringContainsString( 'saida.appendChild(pintar(resolver(area.value, valores), doc));', $js, 'the preview shows the data of today' );
		$this->assertStringContainsString( 'resolver: resolver,', $js );
		foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'eval(' ) as $mal ) {
			$this->assertStringNotContainsString( $mal, $js, $mal );
		}
	}

	// ── What stops a publication ──────────────────────────────────────

	public function test_missing_data_and_unknown_variables(): void {
		$f = ANPA_Socios_Colab::acordo_fabrica();
		$this->assertSame( array( 'nif' ), ANPA_Socios_Colab::acordo_faltan( $f, $this->datos( array( 'nif' => '' ) ) ) );
		$this->assertSame( array( 'nif', 'enderezo' ), ANPA_Socios_Colab::acordo_faltan( $f, $this->datos( array( 'nif' => '', 'enderezo' => '  ' ) ) ) );
		$this->assertSame( array(), ANPA_Socios_Colab::acordo_faltan( $f, $this->datos( array( 'rexistro' => '' ) ) ), 'the registry entry is optional' );
		$this->assertSame( array( 'rexistro' ), ANPA_Socios_Colab::acordo_faltan( 'Inscrita: {{anpa_rexistro}}.', $this->datos( array( 'rexistro' => '' ) ) ), 'unless the text asks for it on its own' );
		$this->assertSame( array( '{{anpa_presidenta}}', '{{}}' ), ANPA_Socios_Colab::acordo_faltan( '{{anpa_presidenta}} {{ ANPA_NOME }} {{}}', self::DATOS ) );
		$this->assertSame( array(), ANPA_Socios_Colab::acordo_faltan( 'Sen variables. { a } {b}', array() ) );
		$this->assertTrue( ANPA_Socios_Colab::acordo_ten_variables( '{{x}}' ) );
		$this->assertFalse( ANPA_Socios_Colab::acordo_ten_variables( "{{x\n}}" ) );
	}

	public function test_publishing_resolves_first_and_freezes_the_text(): void {
		$p = $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'publicar_modelo' );
		$i = array(
			'limpar'   => strpos( $p, 'ANPA_Socios_Colab::limpar_acordo( $modelo )' ),
			'faltan'   => strpos( $p, 'ANPA_Socios_Colab::acordo_faltan( $r[\'texto\'], $datos )' ),
			'resolver' => strpos( $p, 'ANPA_Socios_Colab::acordo_resolver( $r[\'texto\'], $datos )' ),
			'quedan'   => strpos( $p, 'ANPA_Socios_Colab::acordo_ten_variables( $texto )' ),
			'longo'    => strpos( $p, 'ANPA_Socios_Colab::ACORDO_MAX' ),
			'publicar' => strpos( $p, 'self::publicar_acordo( $texto, $por )' ),
			'modelo'   => strpos( $p, 'update_option( self::OPTION_MODELO, $model, false )' ),
		);
		foreach ( $i as $k => $pos ) {
			$this->assertNotFalse( $pos, $k );
		}
		$this->assertSame( array_keys( $i ), array_keys( ( static function ( array $a ): array {
			asort( $a );
			return $a;
		} )( $i ) ), 'clean, check, resolve, publish, then keep the model' );
		$this->assertStringContainsString( "'anpa_colab_acordo_faltan'", $p );
		$this->assertStringContainsString( 'delete_option( self::OPTION_MODELO )', $p, 'a text without variables has no model' );
		// The data come from the general settings.
		$d = $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'datos_acordo' );
		foreach ( array( 'association_name()', 'contact_email()', 'association_nif()', 'association_address()', 'association_registry()' ) as $g ) {
			$this->assertStringContainsString( 'ANPA_Socios_Config::' . $g, $d );
		}
		// The stored version is still plain text + hash: publicar_acordo() is unchanged.
		$this->assertStringNotContainsString( 'acordo_resolver', $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'publicar_acordo' ) );
		// The model only counts for the version it made.
		$this->assertStringContainsString( "hash_equals( \$m['hash'], (string) ( \$vixente['hash'] ?? '' ) )", $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'modelo_vixente' ) );
	}

	public function test_stored_model_round_trip(): void {
		$h = hash( 'sha256', 'x' );
		$j = ANPA_Socios_Colab::acordo_modelo_gardar( $h, "Acordo da {{anpa_nome}}\n\n\n\ntexto" );
		$this->assertIsString( $j );
		$this->assertSame( array( 'hash' => $h, 'modelo' => "Acordo da {{anpa_nome}}\n\ntexto" ), ANPA_Socios_Colab::acordo_modelo_ler( $j ) );
		$this->assertNull( ANPA_Socios_Colab::acordo_modelo_gardar( $h, 'Sen variables' ) );
		$this->assertNull( ANPA_Socios_Colab::acordo_modelo_gardar( 'abc', '{{anpa_nome}}' ) );
		foreach ( array( null, '', 'lixo', '[]', '{"hash":"' . $h . '","modelo":"sen"}', '{"hash":"x","modelo":"{{anpa_nome}}"}', '{"hash":1,"modelo":"{{anpa_nome}}"}' ) as $mal ) {
			$this->assertNull( ANPA_Socios_Colab::acordo_modelo_ler( $mal ), (string) $mal );
		}
	}

	// ── The screen ────────────────────────────────────────────────────

	public function test_screen_offers_the_factory_text_variables_and_restore(): void {
		$r = $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'render_acordo' );
		$this->assertStringContainsString( "\$texto = is_array( \$a ) ? (string) ( \$a['texto'] ?? '' ) : \$fabrica;", $r, 'no agreement yet: the factory text' );
		$this->assertStringContainsString( '$texto = $modelo;', $r, 'the version in force: its text with variables' );
		$this->assertLessThan( strpos( $r, '$texto = $modelo;' ), strpos( $r, 'if ( is_string( $texto ) ) {' ), 'what was typed comes back first' );
		$this->assertStringContainsString( 'data-anpa-acordo-valores="\' . esc_attr( (string) wp_json_encode( (object) $valores ) )', $r );
		$this->assertStringContainsString( 'name="orixinal" value="1" class="button" formnovalidate data-anpa-acordo-orixinal="colab-acordo-texto" data-anpa-acordo-texto="\' . esc_attr( $fabrica )', $r );
		$this->assertStringContainsString( 'Restablecer o texto orixinal', $r );
		$this->assertStringContainsString( 'Os datos da ANPA cambiaron dende que se publicou este acordo. Se queres que o acordo os recolla, publica unha versión nova.', $r );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Captacion::mensaxe_faltan( \$faltan, true )", $r );
		$this->assertStringContainsString( "'&tab=asociacion'", $r );
		$this->assertStringContainsString( 'self::render_variables_acordo( $datos, $valores, $url_asoc );', $r );
		$v = $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'render_variables_acordo' );
		$this->assertStringContainsString( 'data-anpa-acordo-var="\' . esc_attr( $var )', $v );
		$this->assertStringContainsString( "esc_html__( '(sen cubrir)', 'anpa-socios' )", $v );
		// Without JavaScript: the same form, the same nonce; it never publishes.
		$h = $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'handle_acordo' );
		$o = strpos( $h, "if ( ! empty( \$_POST['orixinal'] ) ) {" );
		$this->assertNotFalse( $o );
		$this->assertLessThan( $o, strpos( $h, "self::gardar( 'anpa_colab_acordo' );" ) );
		$this->assertLessThan( strpos( $h, 'publicar_modelo(' ), $o );
		$bloque = substr( $h, (int) $o, (int) strpos( $h, "\n\t\t}\n", (int) $o ) - (int) $o );
		$this->assertStringContainsString( 'set_transient( $chave, ANPA_Socios_Colab::acordo_fabrica(), 5 * MINUTE_IN_SECONDS );', $bloque );
		$this->assertStringContainsString( 'self::aviso(', $bloque, 'and goes back (aviso() exits)' );
		$this->assertStringNotContainsString( 'publicar', $bloque );
		// The public form still needs an agreement published by the junta.
		$this->assertStringContainsString( '&& null !== self::acordo_vixente();', $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'solicitudes_abertas' ) );
	}

	public function test_js_restore_asks_before_losing_changes(): void {
		$js = $this->src( 'assets/js/colab-acordo.js' );
		$this->assertStringContainsString( "ev.preventDefault();", $js );
		// 1.137.0: asked through the dialog of the document's window (admin or public).
		$this->assertStringContainsString( "if (area.value === area.defaultValue || pregunta === '') { poñer(); return; }", $js );
		$this->assertStringContainsString( "preguntar(doc.defaultView || window, {", $js );
		$this->assertStringContainsString( "inserir(doc, area, '{' + '{' + b.getAttribute('data-anpa-acordo-var') + '}' + '}');", $js );
	}

	// ── Axustes xerais → Asociación ───────────────────────────────────

	public function test_nif_and_registry_cleaning(): void {
		$this->assertSame( 'G15140486', ANPA_Socios_Config::limpar_nif( ' g-15.140 486 ' ) );
		$this->assertSame( 12, strlen( ANPA_Socios_Config::limpar_nif( str_repeat( 'A1', 20 ) ) ) );
		$this->assertSame( 'B12', ANPA_Socios_Config::limpar_nif( '<b>B</b>1_2' ) );
		foreach ( array( 'G15140486', 'B1234567J', '12345678Z' ) as $ok ) {
			$this->assertTrue( ANPA_Socios_Config::nif_formato_valido( $ok ), $ok );
		}
		foreach ( array( '', 'G1514048', '123456789', 'GG1234567', '1234567Z', 'G151404861' ) as $mal ) {
			$this->assertFalse( ANPA_Socios_Config::nif_formato_valido( $mal ), $mal );
		}
		$this->assertSame( 'Rexistro de Asociacións, número 1', ANPA_Socios_Config::limpar_rexistro( "  Rexistro de <i>Asociacións</i>,\nnúmero 1 " ) );
		$this->assertSame( ANPA_Socios_Config::REGISTRY_MAX, mb_strlen( ANPA_Socios_Config::limpar_rexistro( str_repeat( 'ñ', 400 ) ) ) );
		$this->assertSame( 'anpa_socios_association_nif', ANPA_Socios_Config::OPTION_NIF );
		$this->assertSame( 'anpa_socios_association_registry', ANPA_Socios_Config::OPTION_REGISTRY );
	}

	public function test_settings_fields_save_and_warn(): void {
		$f = 'includes/class-anpa-socios-admin-settings.php';
		$g = $this->fn( $f, 'gardar_axustes' );
		$this->assertStringContainsString( "if ( array_key_exists( 'association_address', \$post ) ) {", $g );
		$this->assertStringContainsString( "ANPA_Socios_Config::limpar_nif( sanitize_text_field( (string) wp_unslash( \$post['association_nif'] ) ) )", $g );
		$this->assertStringContainsString( "\$msg = 'nif_formato';", $g, 'saved anyway, with a warning' );
		$this->assertLessThan( strpos( $g, "\$msg = 'nif_formato';" ), strpos( $g, 'update_option( ANPA_Socios_Config::OPTION_NIF, $nif );' ) );
		$this->assertStringContainsString( "'nif_formato'            => array( 'warning',", $this->fn( $f, 'mensaxes' ) );
		$c = $this->fn( $f, 'fila_campo' );
		foreach ( array( 'association_address', 'association_nif', 'association_registry' ) as $campo ) {
			$this->assertStringContainsString( "case '" . $campo . "':", $c );
			$this->assertStringContainsString( 'name="' . $campo . '"', $c );
			$this->assertStringContainsString( "'" . $campo . "'", $this->fn( $f, 'render_config_asociacion' ) );
		}
		$this->assertStringContainsString( 'maxlength="%d"', $c );
		// The general help names the fields, not the module.
		$axuda = $this->fn( $f, 'render_docs_page' );
		$this->assertStringContainsString( 'enderezo, NIF e datos de rexistro', $axuda );
	}

	public function test_contact_email_field(): void {
		$f = 'includes/class-anpa-socios-admin-settings.php';
		$g = $this->fn( $f, 'gardar_axustes' );
		$c = strpos( $g, "if ( array_key_exists( 'contact_email', \$post ) ) {" );
		$this->assertNotFalse( $c );
		$bloque = substr( $g, (int) $c, (int) strpos( $g, "if ( array_key_exists( 'association_address'", (int) $c ) - (int) $c );
		$this->assertStringContainsString( 'delete_option( ANPA_Socios_Config::OPTION_CONTACT_EMAIL );', $bloque, 'empty = the root admin\'s' );
		$this->assertStringContainsString( "! is_email( \$contacto ) ) {\n\t\t\t\t\$msg = 'contact_email_invalid';", $bloque, 'an invalid one is not saved' );
		$this->assertStringContainsString( "'contact_email_invalid'  => array( 'error',", $this->fn( $f, 'mensaxes' ) );
		$fila = $this->fn( $f, 'fila_campo' );
		$this->assertStringContainsString( 'name="contact_email" id="cfg-contact" type="email"', $fila );
		$this->assertStringContainsString( 'Se o deixas baleiro úsase o do administrador raíz.', $fila );
		$this->assertStringContainsString( "'contact_email', 'contact_phone', 'association_address'", $this->fn( $f, 'render_config_asociacion' ), '1.120.0: the phone right after the email' );
		$this->assertStringContainsString( "self::entrada( 'anpa_socios_contact_email'", $this->src( 'includes/lib/class-anpa-socios-asistente.php' ) );
		$this->assertStringContainsString( "'1.118.0' ), false, 'contact_email' ),", $this->src( 'includes/lib/class-anpa-socios-asistente.php' ) );
		// The agreement takes {{anpa_correo}} from it, and says when it falls back to the root admin's.
		$this->assertStringContainsString( "'correo'   => ANPA_Socios_Config::contact_email(),", $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'datos_acordo' ) );
		$this->assertStringContainsString( "esc_url( \$url_asoc . '#cfg-contact' )", $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'render_variables_acordo' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Config::OPTION_CONTACT_EMAIL,', $this->src( 'includes/class-anpa-socios-backup.php' ), 'already wiped' );
	}

	public function test_backup_lists(): void {
		$b = $this->src( 'includes/class-anpa-socios-backup.php' );
		// The backup carries neither the name nor the address: not these either.
		$this->assertStringNotContainsString( 'OPTION_NIF', $this->fn( 'includes/class-anpa-socios-backup.php', 'backup_options' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Config::OPTION_NIF,', $b, 'the wipe removes them' );
		$this->assertStringContainsString( 'ANPA_Socios_Config::OPTION_REGISTRY,', $b );
		$this->assertContains( 'anpa_colab_acordo_modelo', ANPA_Socios_Backup::OPCIONS_COLAB );
		$m      = ( new ReflectionClass( ANPA_Socios_Backup::class ) )->getMethod( 'normalize_colab_option' );
		$h      = hash( 'sha256', 'x' );
		$modelo = ANPA_Socios_Colab::acordo_modelo_gardar( $h, 'A {{anpa_nome}} <b>x</b>' );
		$this->assertSame( ANPA_Socios_Colab::acordo_modelo_gardar( $h, 'A {{anpa_nome}} x' ), $m->invoke( null, 'anpa_colab_acordo_modelo', $modelo ) );
		$this->assertNull( $m->invoke( null, 'anpa_colab_acordo_modelo', 'lixo' ) );
	}

	public function test_wizard_offers_the_new_fields(): void {
		$a = $this->src( 'includes/lib/class-anpa-socios-asistente.php' );
		$v = $this->src( 'includes/class-anpa-socios-modulos.php' );
		foreach ( array( 'address', 'nif', 'registry' ) as $k ) {
			$this->assertStringContainsString( "self::entrada( 'anpa_socios_association_" . $k . "'", $a );
			$this->assertStringContainsString( "'1.118.0' ), false, 'association_" . $k . "' ),", $a, 'printed in the step, new since 1.118.0' );
			$this->assertMatchesRegularExpression( "/'association_" . $k . "'\s+=> ANPA_Socios_Config::association_" . $k . "\(\),/", $v );
		}
		$this->assertStringContainsString( 'Fai falta para o acordo de colaboración', $a, 'says why' );
	}

	// ── Help and changelog ────────────────────────────────────────────

	public function test_help_and_changelog(): void {
		$m = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		$this->assertStringContainsString( 'Restablecer o texto orixinal', $m );
		$this->assertStringContainsString( 'As variables substitúense ao publicar', $m );
		$ch = $this->src( 'CHANGELOG.md' );
		$i  = strpos( $ch, '## [1.118.0] - 2026-12-02' );
		$this->assertNotFalse( $i );
		$e = substr( $ch, (int) $i, (int) strpos( $ch, "\n## [", (int) $i + 5 ) - (int) $i );
		$this->assertStringContainsString( 'acordo de colaboración', $e );
		$this->assertStringContainsString( 'NIF', $e );
	}
}
