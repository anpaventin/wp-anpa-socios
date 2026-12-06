<?php
/**
 * 1.106.0: collaborators network — advantage types and values, shop
 * categories, offers in force at once, renewed uses, the public card check
 * and the card checks log.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Consultas extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	/**
	 * @param  string $s    Source.
	 * @param  string $from Start marker.
	 * @param  string $to   End marker (after $from).
	 * @return string
	 */
	private function tramo( string $s, string $from, string $to ): string {
		$i = strpos( $s, $from );
		$this->assertNotFalse( $i, $from );
		$j = strpos( $s, $to, (int) $i + strlen( $from ) );
		$this->assertNotFalse( $j, $to );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function base(): array {
		return array( 'titulo' => 'Título bo', 'descricion' => 'Descrición suficiente' );
	}

	public function test_advantage_types_and_values(): void {
		$this->assertSame( array( 'porcentaxe', 'euros', 'prezo', 'agasallo', 'outra' ), ANPA_Socios_Colab::TIPOS );
		$casos = array(
			array( 'porcentaxe', '10', 10.0, '10 %' ),
			array( 'porcentaxe', '7,5', 7.5, '7,5 %' ),
			array( 'porcentaxe', '7.5', 7.5, '7,5 %' ),
			array( 'porcentaxe', 100, 100.0, '100 %' ),
			array( 'euros', '5', 5.0, '5 €' ),
			array( 'euros', '2,5', 2.5, '2,50 €' ),
			array( 'euros', '9999.99', 9999.99, '9999,99 €' ),
			array( 'prezo', ' 12 ', 12.0, 'Prezo especial: 12 €' ),
			array( 'prezo', '12,05', 12.05, 'Prezo especial: 12,05 €' ),
		);
		foreach ( $casos as $c ) {
			$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'tipo' => $c[0], 'valor' => $c[1], 'desconto' => 'texto que se ignora' ) );
			$this->assertSame( array(), $r['erros'], var_export( $c, true ) );
			$this->assertSame( $c[0], $r['datos']['tipo'] );
			$this->assertSame( $c[2], $r['datos']['valor'], var_export( $c, true ) );
			$this->assertSame( $c[3], $r['datos']['desconto'], 'the label is generated, never the typed text' );
		}
		$malos = array(
			array( 'porcentaxe', '0' ),
			array( 'porcentaxe', '100,01' ),
			array( 'porcentaxe', '' ),
			array( 'porcentaxe', null ),
			array( 'porcentaxe', '-5' ),
			array( 'porcentaxe', '5%' ),
			array( 'euros', '0,00' ),
			array( 'euros', '10000' ),
			array( 'prezo', '1.234' ),
			array( 'prezo', array( 3 ) ),
			array( 'prezo', 'doce' ),
		);
		foreach ( $malos as $c ) {
			$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'tipo' => $c[0], 'valor' => $c[1] ) );
			$this->assertSame( array( 'valor' ), array_keys( $r['erros'] ), var_export( $c, true ) );
			$this->assertSame( 0.0, $r['datos']['valor'] );
		}
		foreach ( array( 'agasallo', 'outra' ) as $tipo ) {
			$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'tipo' => $tipo, 'valor' => '25', 'desconto' => ' <b>2x1</b> en cafés ' ) );
			$this->assertSame( array(), $r['erros'], $tipo );
			$this->assertSame( 0.0, $r['datos']['valor'], 'text advantages carry no value' );
			$this->assertSame( '2x1 en cafés', $r['datos']['desconto'] );
			$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'tipo' => $tipo ) );
			$this->assertSame( array( 'desconto' ), array_keys( $r['erros'] ), $tipo . ' needs its text' );
		}
		$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'tipo' => 'regalo', 'desconto' => 'Algo' ) );
		$this->assertSame( array( 'tipo' ), array_keys( $r['erros'] ) );
		$this->assertContains( $r['datos']['tipo'], ANPA_Socios_Colab::TIPOS, 'an unknown type is never stored' );
		$this->assertSame( 'porcentaxe', ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'tipo' => ' PORCENTAXE ', 'valor' => '5' ) )['datos']['tipo'] );
	}

	public function test_type_defaults_are_backwards_compatible(): void {
		$vella = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'desconto' => '2x1' ) );
		$this->assertSame( array(), $vella['erros'] );
		$this->assertSame( 'outra', $vella['datos']['tipo'], 'a client of 1.105 (text only) keeps working' );
		$this->assertSame( '2x1', $vella['datos']['desconto'] );
		$nova = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '15' ) );
		$this->assertSame( array(), $nova['erros'] );
		$this->assertSame( 'porcentaxe', $nova['datos']['tipo'], 'no type and no text = a percentage' );
		$this->assertSame( '15 %', $nova['datos']['desconto'] );
		$this->assertSame( 0, $nova['datos']['usos_familia'], 'unlimited by default' );
		$this->assertSame( 0, ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '15', 'usos_familia' => 'moitos' ) )['datos']['usos_familia'], 'a bad value is never stored as a limit' );
	}

	public function test_advantage_label(): void {
		$this->assertSame( '10 %', ANPA_Socios_Colab::etiqueta_vantaxe( 'porcentaxe', 10.0, '' ) );
		$this->assertSame( '7,5 %', ANPA_Socios_Colab::etiqueta_vantaxe( 'porcentaxe', 7.5, '' ) );
		$this->assertSame( '12,25 %', ANPA_Socios_Colab::etiqueta_vantaxe( 'porcentaxe', 12.25, '' ) );
		$this->assertSame( '5 €', ANPA_Socios_Colab::etiqueta_vantaxe( 'euros', 5.0, '' ) );
		$this->assertSame( '2,50 €', ANPA_Socios_Colab::etiqueta_vantaxe( 'euros', 2.5, '' ) );
		$this->assertSame( 'Prezo especial: 12 €', ANPA_Socios_Colab::etiqueta_vantaxe( 'prezo', 12.0, '' ) );
		$this->assertSame( 'Prezo especial: 0,99 €', ANPA_Socios_Colab::etiqueta_vantaxe( 'prezo', 0.99, '' ) );
		$this->assertSame( 'Un marcapáxinas', ANPA_Socios_Colab::etiqueta_vantaxe( 'agasallo', 0.0, ' Un <i>marcapáxinas</i> ' ) );
		$this->assertSame( '2x1', ANPA_Socios_Colab::etiqueta_vantaxe( 'outra', 3.0, '2x1' ) );
		$this->assertSame( 7.5, ANPA_Socios_Colab::valor( '7,5' ) );
		$this->assertSame( 7.5, ANPA_Socios_Colab::valor( 7.5 ) );
		$this->assertSame( 3.0, ANPA_Socios_Colab::valor( 3 ) );
		$this->assertNull( ANPA_Socios_Colab::valor( '1,234' ) );
		$this->assertNull( ANPA_Socios_Colab::valor( true ) );
	}

	public function test_permanent_offer(): void {
		$this->assertTrue( ANPA_Socios_Colab::permanente( '' ) );
		$this->assertTrue( ANPA_Socios_Colab::permanente( '0000-00-00' ) );
		$this->assertFalse( ANPA_Socios_Colab::permanente( '2027-06-30' ) );
	}

	public function test_shop_categories(): void {
		$c = ANPA_Socios_Colab::categorias();
		$this->assertSame( array( 'alimentacion', 'hostalaria', 'moda', 'libraria', 'xoguetes', 'deporte', 'saude', 'beleza', 'fogar', 'ocio', 'servizos', 'outros' ), array_keys( $c ) );
		$this->assertSame( 'Moda e calzado', $c['moda'] );
		$this->assertSame( 'Outros', $c['outros'] );
		$base = array( 'nome' => 'Tenda', 'email' => 'a@example.com' );
		$this->assertArrayNotHasKey( 'categoria', ANPA_Socios_Colab::limpar_comercio( $base )['datos'], 'not sent = not changed' );
		$r = ANPA_Socios_Colab::limpar_comercio( $base + array( 'categoria' => ' Saude ' ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( 'saude', $r['datos']['categoria'] );
		$this->assertSame( '', ANPA_Socios_Colab::limpar_comercio( $base + array( 'categoria' => '' ) )['datos']['categoria'], 'no category is allowed' );
		foreach ( array( 'farmacia', '<b>moda</b>', array( 'moda' ) ) as $mala ) {
			$m = ANPA_Socios_Colab::limpar_comercio( $base + array( 'categoria' => $mala ) );
			$this->assertSame( array( 'categoria' ), array_keys( $m['erros'] ), var_export( $mala, true ) );
			$this->assertSame( '', $m['datos']['categoria'] );
		}
		$this->assertContains( 'categoria', ANPA_Socios_Colab::campos_perfil(), 'a shop proposes its category like its other data' );
		$p = ANPA_Socios_Colab::limpar_perfil( array( 'nome' => 'Tenda', 'categoria' => 'nada' ) );
		$this->assertSame( array( 'categoria' ), array_keys( $p['erros'] ) );
	}

	public function test_state_labels(): void {
		$this->assertSame( 'Aprobada: en vigor, pendente de anunciar', ANPA_Socios_Colab::etiqueta_estado( ANPA_Socios_Colab::APROBADA, false ) );
		$this->assertSame( 'Aprobada: en vigor', ANPA_Socios_Colab::etiqueta_estado( ANPA_Socios_Colab::APROBADA, true ) );
		$this->assertSame( 'Aprobada: en vigor', ANPA_Socios_Colab::etiqueta_estado( ANPA_Socios_Colab::APROBADA ) );
		$this->assertSame( 'Pendente de aprobación', ANPA_Socios_Colab::etiqueta_estado( ANPA_Socios_Colab::PENDENTE, false ) );
		$this->assertSame( 'Retirada', ANPA_Socios_Colab::etiqueta_estado( ANPA_Socios_Colab::RETIRADA ) );
	}

	/** An approved offer is in force at once; the batch only announces it. */
	public function test_approved_offer_is_in_force_at_once(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		foreach ( array( 'public static function publicas', 'public static function ofertas_caixa', 'public static function aplicar_uso' ) as $f ) {
			$fn = $this->tramo( $s, $f, "\n\t}\n" );
			$this->assertStringNotContainsString( 'publicada_ts > 0', $fn, $f );
		}
		$this->assertStringContainsString( "SET publicada_ts = %d WHERE estado = %s AND publicada_ts = 0 AND id IN ( '", $s, 'the batch still marks what it announced (1.117.0: only that)' );
		$this->assertStringContainsString( "WHERE estado = %s AND publicada_ts = 0', ANPA_Socios_Colab::APROBADA ) );", $s, 'pendentes_de_saida() unchanged' );
		$res = $this->tramo( $s, 'public static function resolver(', 'public static function aprobar_vencidas' );
		$this->assertStringContainsString( "if ( ANPA_Socios_Colab::REXEITADA !== \$estado ) {\n\t\t\tself::limpar_cache();", $res, 'approving changes the public list: the cache goes' );
		$this->assertStringContainsString( '$publica            = ANPA_Socios_Colab::APROBADA === $estado;', $s, 'editing an approved offer takes it off the list' );
		$pub = $this->tramo( $s, 'public static function publicas', "\n\t}\n" );
		foreach ( array( 'c.categoria', 'o.tipo', 'o.valor', "'categoria_texto'", "\$r['permanente']", "\$r['ilimitada']" ) as $k ) {
			$this->assertStringContainsString( $k, $pub, $k );
		}
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::asegurar();', $pub, 'the schema is updated before the first public read' );
	}

	/** Uses are counted per offer and renewed only on purpose. */
	public function test_uses_are_renewed_only_explicitly(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$this->assertStringContainsString( 'x.creado_ts > GREATEST( o.usos_dende_ts,', $this->tramo( $s, 'public static function ofertas_familia', "\n\t}\n" ) );
		$this->assertStringContainsString( 'x.creado_ts > GREATEST( o.usos_dende_ts,', $this->tramo( $s, 'public static function ofertas_caixa', "\n\t}\n" ) );
		$this->assertStringContainsString( 'x.creado_ts > GREATEST( y.usos_dende_ts,', $this->tramo( $s, 'public static function aplicar_uso', "\n\t}\n" ) );
		$ren = $this->tramo( $s, 'public static function renovar_usos( int $oferta_id, string $por ): bool', "\n\t}\n" );
		$this->assertStringContainsString( 'SET usos_dende_ts = %d', $ren );
		$this->assertStringContainsString( "write_audit_actor( strtolower( \$por ), 'admin', 'oferta_colab', (string) \$oferta_id, 'oferta_usos_renovados' )", $ren );
		foreach ( array( 'public static function gardar_oferta', 'private static function reabrir_oferta', 'public static function editar_oferta_xunta' ) as $f ) {
			$this->assertStringNotContainsString( 'usos_dende_ts', $this->tramo( $s, $f, "\n\t}\n" ), $f . ' never renews the uses' );
		}
		$this->assertSame( 2, substr_count( $s, 'self::vantaxe( $d )' ), 'shop and junta both store type and value' );
		$ap = $this->tramo( $s, 'public static function aplicar_uso', "\n\t}\n" );
		$this->assertStringContainsString( "if ( (int) \$fila['usos_familia'] <= 0 ) {", $ap );
		$this->assertStringContainsString( "'Esta vantaxe non ten límite de usos: aplícaa directamente, non hai que rexistrala.'", $ap );
		$this->assertStringContainsString( "array( 'status' => 409 )", $ap );
	}

	/** The log: one statement against double counting, no raw device data, never breaks a request. */
	public function test_checks_log(): void {
		$this->assertSame( 600, ANPA_Socios_Colab::CONSULTA_REPETIDA_SEGUNDOS );
		$s   = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$reg = $this->tramo( $s, 'public static function rexistrar_consulta( array $e ): void', 'public static function consultas(' );
		$this->assertSame( 1, substr_count( $reg, 'INSERT INTO {$t}' ), 'one statement for a check' );
		$this->assertStringContainsString( "FROM DUAL WHERE NOT EXISTS ( SELECT 1 FROM ( SELECT id FROM {\$t} WHERE tipo = 'consulta' AND familia_id = %d AND comercio_id = %d AND resultado = %s AND disp = %s AND creado_ts >= %d LIMIT 1 ) r )", $reg );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::CONSULTA_REPETIDA_SEGUNDOS', $reg );
		$this->assertStringContainsString( "array( 'consulta', 'uso', 'desfeito' )", $reg, 'types are whitelisted' );
		$this->assertStringContainsString( "'non_valida' === (string) ( \$e['resultado'] ?? '' ) ? 'non_valida' : 'valida'", $reg );
		$this->assertStringContainsString( "'caixa' === (string) ( \$e['orixe'] ?? '' ) ? 'caixa' : 'publica'", $reg );
		$this->assertStringContainsString( "preg_match( '/^[0-9a-f]{64}$/', \$disp )", $reg, 'only a digest is stored as the device' );
		$this->assertStringContainsString( 'catch ( Throwable $ex )', $reg, 'the log never breaks the request' );
		$this->assertStringContainsString( "hash_hmac( 'sha256', \$ip . '|' . \$ua, self::segredo( 'disp' ) )", $s );
		// Reads for the admin: everything prepared, limits clamped.
		$lec = $this->tramo( $s, 'public static function consultas(', 'public static function anonimizar_consultas' );
		$this->assertStringContainsString( '$limite = max( 1, min( 500, $limite ) );', $lec );
		$this->assertStringNotContainsString( '$wpdb->get_results( "', $lec, 'no unprepared read' );
		$fil = $this->tramo( $s, 'private static function filtros_consultas', "\n\t}\n" );
		$this->assertStringNotContainsString( '$f[ $k ] .', $fil, 'filter values only as arguments' );
		$this->assertStringContainsString( "'k.' . \$k . ' = %d'", $fil );
		$an = $this->tramo( $s, 'public static function anonimizar_consultas', "\n\t}\n" );
		$this->assertStringContainsString( 'SET familia_id = 0 WHERE familia_id = %d', $an );
		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "const OPTION_CAIXA_HORAS = 'anpa_colab_caixa_horas';", $db );
		$this->assertStringContainsString( "const OPTION_CONSULTAS_MESES = 'anpa_colab_consultas_meses';", $db );
		$this->assertStringContainsString( 'return max( 1, min( 720, (int) $h ) );', $db );
		$this->assertStringContainsString( 'return max( 0, min( 120, (int) $m ) );', $db );
		$this->assertStringContainsString( "'DELETE FROM ' . self::consultas() . ' WHERE creado_ts < %d'", $db );
	}

	/** Flow A: an unidentified phone learns «valid» or «not valid», nothing else. */
	public function test_public_card_check(): void {
		$r = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$this->assertStringContainsString( "'/colab/verificar', array(\n\t\t\t'methods'             => WP_REST_Server::CREATABLE,\n\t\t\t'callback'            => array( __CLASS__, 'handle_verificar' ),\n\t\t\t'permission_callback' => \$publico,", $r );
		$this->assertStringContainsString( "'/colab/publicas', array(\n\t\t\t'methods'             => WP_REST_Server::READABLE,\n\t\t\t'callback'            => array( __CLASS__, 'handle_publicas' ),\n\t\t\t'permission_callback' => \$publico,", $r );
		$this->assertLessThan( strpos( $r, "'/colab/verificar'" ), strpos( $r, 'if ( ! ANPA_Socios_Colab_DB::activo() ) {' ), 'no route while the module is off' );
		$v = $this->tramo( $r, 'public static function handle_verificar', 'public static function handle_publicas' );
		$this->assertStringContainsString( "self::limite_ip( 'anpa_colab_verif_ip_', self::VERIFICAR_IP, 10 * MINUTE_IN_SECONDS )", $v );
		$this->assertStringContainsString( "return new WP_REST_Response( array( 'valida' => \$familia > 0 ), 200 );", $v, 'only valid or not' );
		$this->assertSame( 1, substr_count( $v, 'new WP_REST_Response(' ), 'one answer shape for every code' );
		$this->assertStringContainsString( "self::rexistrar( \$request, 'consulta', \$do_cod, 0, 0, \$familia > 0, 'publica' );", $v );
		$this->assertStringContainsString( 'const VERIFICAR_IP = 30;', $r );
		$this->assertStringContainsString( 'const PUBLICAS_IP = 60;', $r );
		$p = $this->tramo( $r, 'public static function handle_publicas', "\n\t}\n" );
		$this->assertStringContainsString( "self::limite_ip( 'anpa_colab_pub_ip_', self::PUBLICAS_IP, 10 * MINUTE_IN_SECONDS )", $p );
		// 1.121.0: the only email is the shop's own, already gated by publicas() (contacto_publico()),
		// and only as a key when it has a value.
		$this->assertSame( 0, substr_count( $p, "'email'           =>" ) );
		$this->assertSame( 1, substr_count( $p, "'email'" ), 'only in the list of the allowed private fields' );
		$this->assertStringNotContainsString( "'email'           => (string) \$c['email'],", $p );
		foreach ( array( "'familia_id'", 'familia_por_codigo', 'nomes_familia', "'logo_id'", "'imaxe_id'", "'publicada_ts'", "'comercio_id'" ) as $non ) {
			$this->assertStringNotContainsString( $non, $p, $non );
		}
		$this->assertStringContainsString( "'categorias' => ANPA_Socios_Colab::categorias()", $p );
		// The till logs too, with the shop of the till key.
		$f = $this->tramo( $r, 'public static function handle_caixa_familia', 'public static function handle_caixa_aplicar' );
		$this->assertStringContainsString( "self::rexistrar( \$request, 'consulta', \$do_cod, (int) \$tenda['id'], 0, \$familia > 0, 'caixa' );", $f );
		$this->assertStringContainsString( "self::rexistrar( \$request, 'uso', \$familia, (int) \$tenda['id'], \$oferta, true, 'caixa', (int) \$uso );", $r, '1.120.0: the log row carries its use' );
		$this->assertStringContainsString( "self::rexistrar( \$request, 'desfeito', \$familia, (int) \$tenda['id'], ANPA_Socios_Colab_Service::oferta_do_uso( (int) \$tenda['id'], \$uso ), true, 'caixa', \$uso );", $r );
		$reg = $this->tramo( $r, 'private static function rexistrar(', "\n\t}\n" );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::pegada_dispositivo( self::ip(),', $reg, 'the device only as a digest' );
	}

	/** Payloads gain the new fields. */
	public function test_payloads(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		foreach ( array( 'public static function ofertas_familia', 'public static function ofertas_caixa' ) as $f ) {
			$fn = $this->tramo( $s, $f, "\n\t}\n" );
			foreach ( array( "'tipo'", "'ilimitada'", "'permanente'" ) as $k ) {
				$this->assertStringContainsString( $k, $fn, $f . ' ' . $k );
			}
		}
		$r     = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$panel = $this->tramo( $r, 'private static function panel', "\n\t}\n" );
		foreach ( array( "'tipo'", "'valor'        => (float)", "'permanente'", "'categoria'   =>", "'categorias'       => ANPA_Socios_Colab::categorias()", "'caixa_horas'      => ANPA_Socios_Colab_DB::caixa_horas()" ) as $k ) {
			$this->assertStringContainsString( $k, $panel, $k );
		}
	}

	/** A uses limit per day: defaults, one a day by default, bad values. */
	public function test_offer_uses_period(): void {
		$d = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '10' ) );
		$this->assertSame( array(), $d['erros'] );
		$this->assertSame( 'total', $d['datos']['usos_periodo'], 'missing = total' );
		$this->assertSame( 0, $d['datos']['usos_familia'] );
		foreach ( array( '', null, ' TOTAL ' ) as $v ) {
			$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '10', 'usos_familia' => '3', 'usos_periodo' => $v ) );
			$this->assertSame( array(), $r['erros'], var_export( $v, true ) );
			$this->assertSame( 'total', $r['datos']['usos_periodo'], var_export( $v, true ) );
			$this->assertSame( 3, $r['datos']['usos_familia'] );
		}
		foreach ( array( null, '', 0, '0' ) as $usos ) {
			$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '10', 'usos_familia' => $usos, 'usos_periodo' => 'dia' ) );
			$this->assertSame( array(), $r['erros'], var_export( $usos, true ) );
			$this->assertSame( 'dia', $r['datos']['usos_periodo'] );
			$this->assertSame( 1, $r['datos']['usos_familia'], 'a daily limit is one a day by default' );
		}
		$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '10', 'usos_familia' => 2, 'usos_periodo' => 'Dia' ) );
		$this->assertSame( array( 2, 'dia' ), array( $r['datos']['usos_familia'], $r['datos']['usos_periodo'] ) );
		$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '10', 'usos_familia' => 0, 'usos_periodo' => 'total' ) );
		$this->assertSame( array( 0, 'total' ), array( $r['datos']['usos_familia'], $r['datos']['usos_periodo'] ), 'total with 0 is still no limit' );
		foreach ( array( 'semana', 'mes', array( 'dia' ) ) as $malo ) {
			$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '10', 'usos_familia' => '1', 'usos_periodo' => $malo ) );
			$this->assertSame( array( 'usos_periodo' ), array_keys( $r['erros'] ), var_export( $malo, true ) );
			$this->assertSame( 'O período do límite non é válido.', $r['erros']['usos_periodo'] );
			$this->assertSame( 'total', $r['datos']['usos_periodo'] );
		}
		$r = ANPA_Socios_Colab::limpar_oferta( $this->base() + array( 'valor' => '10', 'usos_familia' => 'moitos', 'usos_periodo' => 'dia' ) );
		$this->assertSame( array( 'usos_familia' ), array_keys( $r['erros'] ) );
		$this->assertSame( array( 0, 'total' ), array( $r['datos']['usos_familia'], $r['datos']['usos_periodo'] ), 'a bad number is never stored as a limit' );
		$this->assertSame( array( 'total', 'dia' ), ANPA_Socios_Colab::PERIODOS );
	}

	/** The limit in words, period-aware, everywhere it is shown. */
	public function test_uses_text(): void {
		$this->assertSame( 'Sen límite de usos', ANPA_Socios_Colab::texto_usos( 0 ) );
		$this->assertSame( 'Sen límite de usos', ANPA_Socios_Colab::texto_usos( 0, 'dia' ) );
		$this->assertSame( 'Un uso por familia', ANPA_Socios_Colab::texto_usos( 1 ) );
		$this->assertSame( '3 usos por familia', ANPA_Socios_Colab::texto_usos( 3, 'total' ) );
		$this->assertSame( 'Un uso ao día por familia', ANPA_Socios_Colab::texto_usos( 1, 'dia' ) );
		$this->assertSame( '2 usos ao día por familia', ANPA_Socios_Colab::texto_usos( 2, 'dia' ) );
		$this->assertSame( 'Un uso por familia', ANPA_Socios_Colab::texto_usos( 1, 'semana' ), 'unknown = total' );
		require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab-calendario.php';
		$this->assertSame( 'Un uso ao día por familia', ANPA_Socios_Colab_Calendario::usos_texto( 1, 'dia' ) );
		$this->assertSame( '4 usos ao día por familia', ANPA_Socios_Colab_Calendario::usos_texto( 4, 'dia' ) );
		$this->assertSame( 'Un uso por familia', ANPA_Socios_Colab_Calendario::usos_texto( 1 ) );
		$page = $this->tramo( $this->src( 'includes/class-anpa-socios-colab-page.php' ), 'public static function texto_usos', "\n\t}\n" );
		$this->assertStringContainsString( "string \$periodo = 'total'", $page );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::texto_usos( $usos, $periodo )', $page );
		$this->assertStringContainsString( "self::texto_usos( (int) \$o['usos_familia'], (string) ( \$o['usos_periodo'] ?? 'total' ) )", $this->src( 'includes/class-anpa-socios-colab-page.php' ), 'the public directory' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Calendario::usos_texto( $usos, $per )', $this->src( 'includes/class-anpa-socios-colab-publicacion.php' ), 'the weekly post and email' );
		$this->assertSame( 3, substr_count( $this->src( 'includes/class-anpa-socios-colab-admin.php' ), "ANPA_Socios_Colab_Page::texto_usos( (int) \$o['usos_familia'], (string) ( \$o['usos_periodo'] ?? 'total' ) )" ), 'pending, all offers and renew' );
	}

	/** Local midnight, also on the days the clocks change in Europe/Madrid. */
	public function test_start_of_day(): void {
		$tz = new DateTimeZone( 'Europe/Madrid' );
		$en = static function ( string $local ) use ( $tz ): int {
			return ( new DateTimeImmutable( $local, $tz ) )->getTimestamp();
		};
		$this->assertSame( $en( '2026-11-30 00:00:00' ), ANPA_Socios_Colab::inicio_dia( $en( '2026-11-30 15:20:00' ), $tz ) );
		$this->assertSame( $en( '2026-11-30 00:00:00' ), ANPA_Socios_Colab::inicio_dia( $en( '2026-11-30 00:00:00' ), $tz ), 'midnight is its own day' );
		$this->assertSame( $en( '2026-11-29 00:00:00' ), ANPA_Socios_Colab::inicio_dia( $en( '2026-11-29 23:59:59' ), $tz ) );
		// 29 March 2026: 02:00 → 03:00 (a 23-hour day).
		$this->assertSame( $en( '2026-03-29 00:00:00' ), ANPA_Socios_Colab::inicio_dia( $en( '2026-03-29 22:00:00' ), $tz ) );
		$this->assertSame( 23 * 3600, $en( '2026-03-30 00:00:00' ) - ANPA_Socios_Colab::inicio_dia( $en( '2026-03-29 12:00:00' ), $tz ) );
		// 25 October 2026: 03:00 → 02:00 (a 25-hour day).
		$this->assertSame( $en( '2026-10-25 00:00:00' ), ANPA_Socios_Colab::inicio_dia( $en( '2026-10-25 23:30:00' ), $tz ) );
		$this->assertSame( 25 * 3600, $en( '2026-10-26 00:00:00' ) - ANPA_Socios_Colab::inicio_dia( $en( '2026-10-25 12:00:00' ), $tz ) );
		$this->assertSame( gmmktime( 0, 0, 0, 3, 29, 2026 ) - 3600, ANPA_Socios_Colab::inicio_dia( gmmktime( 12, 0, 0, 3, 29, 2026 ), $tz ), 'CET before the change' );
		$this->assertSame( gmmktime( 0, 0, 0, 10, 25, 2026 ) - 7200, ANPA_Socios_Colab::inicio_dia( gmmktime( 12, 0, 0, 10, 25, 2026 ), $tz ), 'CEST before the change' );
	}

	/** The three counting places count only today for a per-day offer. */
	public function test_per_day_limit_is_counted_in_the_three_places(): void {
		$s   = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$per = "x.creado_ts > GREATEST( o.usos_dende_ts, IF( o.usos_periodo = 'dia', %d, 0 ) )";
		$this->assertStringContainsString( $per, $this->tramo( $s, 'public static function ofertas_familia', "\n\t}\n" ) );
		$this->assertStringContainsString( ', $familia_id, self::dia_dende() ), ARRAY_A );', $this->tramo( $s, 'public static function ofertas_familia', "\n\t}\n" ) );
		$caixa = $this->tramo( $s, 'public static function ofertas_caixa', "\n\t}\n" );
		$this->assertStringContainsString( $per, $caixa );
		$this->assertStringContainsString( '$familia_id, self::dia_dende(), $comercio_id,', $caixa );
		$ap = $this->tramo( $s, 'public static function aplicar_uso', "\n\t}\n" );
		$this->assertStringContainsString( "x.creado_ts > GREATEST( y.usos_dende_ts, IF( y.usos_periodo = 'dia', %d, 0 ) )", $ap );
		$this->assertStringContainsString( '$oferta_id, $familia_id, self::dia_dende(), $oferta_id, $comercio_id,', $ap );
		$this->assertSame( 1, substr_count( $ap, 'INSERT INTO {$u}' ), 'still one statement' );
		$this->assertLessThan( strpos( $ap, 'INSERT INTO {$u}' ), strpos( $ap, 'ANPA_Socios_Rate_Limiter::baixo_bloqueo(' ), '1.131.0: the shared, fail-closed lock wraps the insert' );
		$this->assertStringContainsString( "'Esta familia xa usou hoxe esta vantaxe. Poderá usala de novo mañá.'", $ap );
		$this->assertStringContainsString( "'anpa_colab_sen_usos', \$mensaxe, array( 'status' => 409 )", $ap );
		$this->assertStringContainsString( 'SELECT valida_dende, valida_ata, usos_familia, usos_periodo FROM', $ap );
		$dia = $this->tramo( $s, 'private static function dia_dende', "\n\t}\n" );
		$this->assertStringContainsString( 'return ANPA_Socios_Colab::inicio_dia( time(), wp_timezone() ) - 1;', $dia, 'a use at exactly midnight counts for the new day' );
		$this->assertStringContainsString( "'usos_periodo' => \$periodo", $this->tramo( $s, 'private static function vantaxe', "\n\t}\n" ), 'stored by the shop and the junta' );

		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "usos_periodo varchar(6) not null default 'total',", $db );
		$this->assertStringContainsString( "const DB_VERSION     = '1.9.0';", $db );

		foreach ( array( 'public static function ofertas_familia', 'public static function ofertas_caixa' ) as $f ) {
			$this->assertStringContainsString( "'usos_periodo' =>", $this->tramo( $s, $f, "\n\t}\n" ), $f );
		}
		$this->assertStringContainsString( "\$r['usos_periodo'] =", $this->tramo( $s, 'public static function publicas', "\n\t}\n" ) );
		$r = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$this->assertStringContainsString( "'usos_periodo' => (string) \$o['usos_periodo'],", $this->tramo( $r, 'public static function handle_publicas', "\n\t}\n" ) );
		$this->assertStringContainsString( "'usos_periodo' =>", $this->tramo( $r, 'private static function panel', "\n\t}\n" ) );
	}
}
