<?php
/**
 * 1.109.0: collaborators network — «Quero colaborar» (applications to join),
 * the collaboration agreement and the contacts registry.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Captacion extends TestCase {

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

	private function fn( string $nome ): string {
		return $this->tramo( $this->src( 'includes/class-anpa-socios-colab-captacion.php' ), 'function ' . $nome . '(', "\n\t}\n" );
	}

	private function solicitude(): array {
		return array(
			'nome'        => ' Panadería  <b>Pérez</b> ',
			'categoria'   => 'alimentacion',
			'responsable' => 'Ana Pérez',
			'cargo'       => 'Titular',
			'email'       => ' Ana@Example.COM ',
			'telefono'    => '600 000 000',
			'enderezo'    => 'Rúa Nova 1',
			'url_web'     => 'https://example.com',
			'descricion'  => "Pan de leña.\r\n\r\n\r\nDesde 1950.",
			'vantaxe'     => '10 % en todo',
		);
	}

	// ── Pure rules ────────────────────────────────────────────────────

	public function test_state_lists(): void {
		$this->assertSame(
			array(
				'sen_verificar' => 'Sen verificar o correo',
				'pendente'      => 'Pendente de revisar',
				'correccions'   => 'Pedíronse correccións',
				'aprobada'      => 'Aprobada',
				'rexeitada'     => 'Rexeitada',
			),
			ANPA_Socios_Colab::ESTADOS_SOLICITUDE
		);
		$this->assertSame(
			array(
				'pendente'       => 'Pendente de contactar',
				'contactado'     => 'Contactado',
				'interesado'     => 'Interesado',
				'non_interesado' => 'Non interesado',
				'solicitou'      => 'Solicitou a alta',
				'colaborador'    => 'Colaborador',
			),
			ANPA_Socios_Colab::ESTADOS_CONTACTO
		);
		foreach ( array_keys( ANPA_Socios_Colab::ESTADOS_SOLICITUDE ) as $k ) {
			$this->assertLessThanOrEqual( 14, strlen( $k ), 'estado varchar(14)' );
		}
		foreach ( array_keys( ANPA_Socios_Colab::ESTADOS_CONTACTO ) as $k ) {
			$this->assertLessThanOrEqual( 14, strlen( $k ), 'estado varchar(14)' );
		}
	}

	public function test_application_is_cleaned(): void {
		$r = ANPA_Socios_Colab::limpar_solicitude( $this->solicitude() );
		$this->assertSame( array(), $r['erros'] );
		$d = $r['datos'];
		$this->assertSame( array( 'nome', 'categoria', 'responsable', 'cargo', 'email', 'telefono', 'enderezo', 'url_web', 'descricion', 'vantaxe', 'colabora_ata' ), array_keys( $d ) );
		$this->assertSame( '', $d['colabora_ata'], '1.109.0: no end date by default' );
		$this->assertSame( 'Panadería Pérez', $d['nome'] );
		$this->assertSame( 'ana@example.com', $d['email'] );
		$this->assertSame( "Pan de leña.\n\nDesde 1950.", $d['descricion'] );
		$this->assertSame( 'Titular', $d['cargo'] );

		$sen = $this->solicitude();
		unset( $sen['categoria'], $sen['cargo'], $sen['telefono'], $sen['enderezo'], $sen['url_web'], $sen['descricion'] );
		$r = ANPA_Socios_Colab::limpar_solicitude( $sen );
		$this->assertSame( array(), $r['erros'], 'only name, person, email and advantage are required' );
		$this->assertSame( '', $r['datos']['categoria'] );
	}

	public function test_application_errors_by_field(): void {
		$r = ANPA_Socios_Colab::limpar_solicitude( array() );
		$this->assertEqualsCanonicalizing( array( 'nome', 'responsable', 'email', 'vantaxe' ), array_keys( $r['erros'] ) );

		$malos = array(
			'nome'        => 'X',
			'categoria'   => 'non-existe',
			'responsable' => 'A',
			'email'       => 'non-e-correo',
			'url_web'     => 'javascript:alert(1)',
			'vantaxe'     => '10 %',
		);
		$r = ANPA_Socios_Colab::limpar_solicitude( array_merge( $this->solicitude(), $malos ) );
		$this->assertEqualsCanonicalizing( array_keys( $malos ), array_keys( $r['erros'] ) );

		$r = ANPA_Socios_Colab::limpar_solicitude( array_merge( $this->solicitude(), array( 'descricion' => str_repeat( 'a', 900 ), 'vantaxe' => str_repeat( 'b', 900 ), 'cargo' => str_repeat( 'c', 90 ) ) ) );
		$this->assertSame( 400, mb_strlen( $r['datos']['descricion'] ) );
		$this->assertSame( 400, mb_strlen( $r['datos']['vantaxe'] ) );
		$this->assertSame( 60, mb_strlen( $r['datos']['cargo'] ) );
		$this->assertSame( array( 'categoria' ), array_keys( ANPA_Socios_Colab::limpar_solicitude( array_merge( $this->solicitude(), array( 'categoria' => array( 'x' ) ) ) )['erros'] ) );
	}

	public function test_contact_is_cleaned(): void {
		$r = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar Central' ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( 'pendente', $r['datos']['estado'], 'default state' );
		$this->assertSame( 0, $r['datos']['contactado_ts'] );
		$this->assertSame( '', $r['datos']['email'], 'email optional' );
		$this->assertArrayNotHasKey( 'contactado_por', $r['datos'] );

		$r = ANPA_Socios_Colab::limpar_contacto(
			array(
				'nome'           => 'Bar Central',
				'categoria'      => 'hostalaria',
				'persoa'         => 'Xan',
				'telefono'       => '981 000 000',
				'email'          => 'BAR@example.com',
				'estado'         => 'interesado',
				'contactado_ts'  => '2026-11-30',
				'observacions'   => "Liña 1\nLiña 2",
				'contactado_por' => 'Marta',
			),
			new DateTimeZone( 'Europe/Madrid' )
		);
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( 'bar@example.com', $r['datos']['email'] );
		$this->assertSame( 'interesado', $r['datos']['estado'] );
		$this->assertSame( ( new DateTimeImmutable( '2026-11-30 00:00:00', new DateTimeZone( 'Europe/Madrid' ) ) )->getTimestamp(), $r['datos']['contactado_ts'] );
		$this->assertSame( "Liña 1\nLiña 2", $r['datos']['observacions'] );
		$this->assertSame( 'Marta', $r['datos']['contactado_por'] );

		$r = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => '', 'email' => 'mal', 'estado' => 'outro', 'contactado_ts' => '2026-02-30', 'categoria' => 'nada' ) );
		$this->assertEqualsCanonicalizing( array( 'nome', 'email', 'estado', 'contactado_ts', 'categoria' ), array_keys( $r['erros'] ) );
		$this->assertSame( 'pendente', $r['datos']['estado'] );
		$this->assertSame( 0, $r['datos']['contactado_ts'] );

		$r = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar', 'observacions' => str_repeat( 'o', 1500 ) ) );
		$this->assertSame( 1000, mb_strlen( $r['datos']['observacions'] ) );
		$this->assertSame( 1764460800, ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar', 'contactado_ts' => 1764460800 ) )['datos']['contactado_ts'] );
	}

	public function test_names_are_normalised_for_duplicates(): void {
		$casos = array(
			'Panadería Pérez, S.L.'      => 'panaderia perez',
			'PANADERIA PEREZ SL'         => 'panaderia perez',
			'Panadería  Pérez S.L.U.'    => 'panaderia perez',
			'Panadería Pérez, s.a.'      => 'panaderia perez',
			'Óptica Ñúñez S.Coop.'       => 'optica nunez',
			'Café-Bar «O Recuncho» C.B.' => 'cafe bar o recuncho',
			'Talleres Sa Lu, S.L.L.'     => 'talleres sa lu',
			'SL'                         => 'sl',
			'  '                         => '',
		);
		foreach ( $casos as $in => $esperado ) {
			$this->assertSame( $esperado, ANPA_Socios_Colab::normalizar_nome( $in ), $in );
		}
		$this->assertSame( ANPA_Socios_Colab::normalizar_nome( 'Ferraxería O Castro' ), ANPA_Socios_Colab::normalizar_nome( 'FERRAXERIA O CASTRO, S.L.' ) );
	}

	public function test_agreement_text(): void {
		$curto = ANPA_Socios_Colab::limpar_acordo( 'Curto' );
		$this->assertNotSame( '', $curto['erro'] );

		$texto = "<p>Primeira cláusula.</p>\r\n\r\n\r\n" . str_repeat( 'Texto do acordo. ', 20 ) . "\nÚltima liña.";
		$r     = ANPA_Socios_Colab::limpar_acordo( $texto );
		$this->assertSame( '', $r['erro'] );
		$this->assertStringNotContainsString( '<p>', $r['texto'], 'plain text only' );
		$this->assertStringContainsString( "Primeira cláusula.\n\nTexto", $r['texto'], 'line breaks kept' );
		$this->assertStringContainsString( "\nÚltima liña.", $r['texto'] );

		$r = ANPA_Socios_Colab::limpar_acordo( str_repeat( 'x', 30000 ) );
		$this->assertSame( 20000, mb_strlen( $r['texto'] ) );
		$this->assertSame( '', ANPA_Socios_Colab::limpar_acordo( str_repeat( 'á', 200 ) )['erro'], '200 characters, not bytes' );
		$this->assertNotSame( '', ANPA_Socios_Colab::limpar_acordo( str_repeat( 'á', 199 ) )['erro'] );
	}

	public function test_signed_stamp(): void {
		$s     = 'segredo';
		$agora = 1764460800;
		$selo  = ANPA_Socios_Colab::selo( $agora - 60, $s );
		$this->assertTrue( ANPA_Socios_Colab::selo_valido( $selo, $s, $agora ) );
		$this->assertFalse( ANPA_Socios_Colab::selo_valido( $selo, 'outro', $agora ), 'other secret' );
		$this->assertFalse( ANPA_Socios_Colab::selo_valido( ANPA_Socios_Colab::selo( $agora - 4, $s ), $s, $agora ), 'younger than 5 seconds' );
		$this->assertTrue( ANPA_Socios_Colab::selo_valido( ANPA_Socios_Colab::selo( $agora - 5, $s ), $s, $agora ) );
		$this->assertTrue( ANPA_Socios_Colab::selo_valido( ANPA_Socios_Colab::selo( $agora - 7200, $s ), $s, $agora ) );
		$this->assertFalse( ANPA_Socios_Colab::selo_valido( ANPA_Socios_Colab::selo( $agora - 7201, $s ), $s, $agora ), 'older than 2 hours' );
		$this->assertFalse( ANPA_Socios_Colab::selo_valido( ANPA_Socios_Colab::selo( $agora + 60, $s ), $s, $agora ), 'from the future' );
		list( $ts, $mac ) = explode( '.', $selo );
		$this->assertFalse( ANPA_Socios_Colab::selo_valido( ( (int) $ts - 100 ) . '.' . $mac, $s, $agora ), 'the time is signed' );
		foreach ( array( '', null, array(), 'abc', '123.', '123.' . str_repeat( 'z', 64 ) ) as $malo ) {
			$this->assertFalse( ANPA_Socios_Colab::selo_valido( $malo, $s, $agora ) );
		}
	}

	// ── Schema ────────────────────────────────────────────────────────

	public function test_schema(): void {
		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "const DB_VERSION     = '1.8.0';", $db );
		foreach ( array( 'acordos', 'solicitudes', 'contactos' ) as $t ) {
			$this->assertStringContainsString( "public static function {$t}(): string {", $db );
			$this->assertStringContainsString( "return \$wpdb->prefix . 'anpa_colab_{$t}';", $db );
		}
		$cut = static function ( string $from ) use ( $db ): string {
			$i = (int) strpos( $db, $from );
			return substr( $db, $i, (int) strpos( $db, ') {$cc};', $i ) - $i );
		};
		$ac = $cut( "dbDelta( 'CREATE TABLE ' . self::acordos()" );
		foreach ( array( 'version int(10) unsigned not null,', 'texto longtext not null,', 'hash char(64) not null,', 'unique key version (version)' ) as $c ) {
			$this->assertStringContainsString( $c, $ac );
		}
		$so = $cut( "dbDelta( 'CREATE TABLE ' . self::solicitudes()" );
		foreach ( array( "estado varchar(14) not null default 'sen_verificar',", 'token_digest char(64)', 'codigo_hash varchar(255)', 'codigo_expira_ts int(10) unsigned', 'intentos tinyint(3) unsigned not null default 0,', "disp char(64) not null default '',", "motivo varchar(600) not null default '',", "colabora_ata char(10) not null default '',", 'acordo_hash char(64)', 'vantaxe text not null,', 'key estado (estado)', 'key email (email)', 'key token_digest (token_digest)', 'key creado_ts (creado_ts)' ) as $c ) {
			$this->assertStringContainsString( $c, $so );
		}
		foreach ( array( ' ip ', 'ip_', 'codigo varchar', 'token varchar', 'token char' ) as $c ) {
			$this->assertStringNotContainsString( $c, $so, 'no raw IP, code or token' );
		}
		$co = $cut( "dbDelta( 'CREATE TABLE ' . self::contactos()" );
		foreach ( array( 'nome_norm varchar(120)', "estado varchar(14) not null default 'pendente',", 'observacions text not null,', 'key nome_norm (nome_norm)', 'key email (email)', 'key estado (estado)' ) as $c ) {
			$this->assertStringContainsString( $c, $co );
		}
		$cm = $cut( "dbDelta( 'CREATE TABLE ' . self::comercios()" );
		foreach ( array( 'acordo_version int(10) unsigned not null default 0,', "acordo_hash char(64) not null default '',", 'acordo_ts int(10) unsigned not null default 0,', "acordo_persoa varchar(120) not null default ''," ) as $c ) {
			$this->assertStringContainsString( $c, $cm );
		}
		$ins = $this->tramo( $db, 'public static function instalar', "\n\t}\n" );
		$this->assertStringContainsString( "LIKE 'acordo_persoa'", $ins, 'the version waits for the new columns' );
		foreach ( array( 'acordos', 'solicitudes', 'contactos' ) as $t ) {
			$this->assertStringContainsString( "self::{$t}() !== (string) \${$t}", $ins, $t );
		}
		$this->assertLessThan( strpos( $ins, 'update_option( self::VERSION_OPTION' ), strpos( $ins, "self::contactos() !== (string) \$contactos" ) );
	}

	public function test_wipe_and_loading(): void {
		$b = $this->src( 'includes/class-anpa-socios-backup.php' );
		$this->assertStringContainsString( "'consultas', 'acordos', 'solicitudes', 'contactos' )", $b );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::OPTION_ABERTO,', $b );
		$c = $this->src( 'includes/class-anpa-socios-colab-captacion.php' );
		$this->assertStringContainsString( "const OPTION_ABERTO = 'anpa_colab_adhesion_aberta';", $c );
		$this->assertStringContainsString( 'const DIAS_REXEITADAS = 90;', $c );
		$this->assertStringContainsString( 'const HORAS_SEN_VERIFICAR = 48;', $c );
		$this->assertSame( 1, substr_count( $c, "get_option( self::OPTION_ABERTO, '0' )" ), 'one of the two options of the file' );
		$this->assertSame( 1, substr_count( $c, "get_option( self::OPTION_REXEITAMENTO, '' )" ), '1.109.0: the standard rejection message' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::OPTION_REXEITAMENTO,', $b, 'wiped with the module' );
		// 1.117.0: + the one-time flag of the contacts fix (an anpa_* option: the
		// wipe's final sweep and the uninstall remove it).
		$this->assertSame( 1, substr_count( $c, "get_option( self::OPTION_CONTACTOS_1117, '' )" ) );
		// 1.118.0: + the text with variables of the agreement in force (wiped and carried by the backup).
		$this->assertSame( 1, substr_count( $c, 'get_option( self::OPTION_MODELO, null )' ) );
		$this->assertStringContainsString( "'anpa_colab_acordo_modelo',", $b );
		$this->assertSame( 4, substr_count( $c, 'get_option(' ) - substr_count( $c, 'get_option( ANPA_Socios_Colab_DB::VERSION_OPTION' ) );

		$m = $this->src( 'anpa-socios.php' );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-captacion.php';", $m );
		$this->assertStringContainsString( "if ( file_exists( ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-captacion-admin.php' ) ) {", $m );
		// 1.112.0: the module class (not the main file) registers the classes and the hooks.
		$mod = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		$this->assertStringContainsString( "if ( class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) ) {\n\t\t\tANPA_Socios_Colab_Captacion_Admin::register();", $mod );
		$this->assertStringContainsString( "add_action( 'update_option_' . ANPA_Socios_Colab_Captacion::OPTION_ABERTO, array( 'ANPA_Socios_Colab_Service', 'limpar_cache' ), 10, 0 );", $mod, 'opening the form clears the directory cache' );
	}

	// ── Service ───────────────────────────────────────────────────────

	public function test_uniform_answer_for_an_existing_shop(): void {
		$fn = $this->fn( 'crear_solicitude' );
		$this->assertStringContainsString( "if ( ! self::solicitudes_abertas() ) {", $fn );
		$this->assertStringContainsString( "\$acordo_version !== \$acordo['version']", $fn );
		$shop = $this->tramo( $fn, 'if ( null !== ANPA_Socios_Colab_Service::comercio_activo( $d[\'email\'] ) ) {', '}' );
		$this->assertStringContainsString( "self::avisar_xa_colaborador( \$d['email'] );", $shop );
		$this->assertStringContainsString( "return array( 'token' => \$token );", $shop, 'the same answer as a real application' );
		$this->assertStringNotContainsString( 'insert', $shop, 'nothing is stored for a shop' );
		$this->assertLessThan( strpos( $fn, 'comercio_activo(' ), strpos( $fn, 'ANPA_Socios_Codigo_Generator::hash_code( $codigo )' ), 'the same hashing work on both paths' );
		$this->assertSame( 2, substr_count( $fn, "return array( 'token' => \$token );" ) );
		$this->assertStringContainsString( "'token_digest'     => hash( 'sha256', \$token ),", $fn, 'only the token hash is stored' );
		$this->assertStringContainsString( "'codigo_hash'      => \$hash,", $fn, 'only the code hash is stored' );
		$this->assertStringContainsString( "self::CODIGO_MINUTOS * MINUTE_IN_SECONDS", $fn );
		$this->assertStringContainsString( "'estado'           => 'sen_verificar',", $fn );
		$this->assertStringContainsString( "self::enviar_codigo( \$d['email'], \$codigo );", $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Email::enviar_simple(', $this->fn( 'enviar_codigo' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Page::url_acceso()', $this->fn( 'avisar_xa_colaborador' ) );

		$c = $this->src( 'includes/class-anpa-socios-colab-captacion.php' );
		$this->assertStringContainsString( 'const CODIGO_MINUTOS = 30;', $c );
		$this->assertStringContainsString( 'const CODIGO_INTENTOS = 5;', $c );
		$this->assertStringNotContainsString( 'token_digest, codigo_hash', $this->tramo( $c, 'const COLUMNAS', ';' ), 'the hashes never leave the class' );
		$this->assertStringNotContainsString( 'error_log', $c, 'nothing personal in logs' );
	}

	public function test_code_is_checked_atomically_and_in_constant_time(): void {
		$fn = $this->fn( 'verificar_solicitude' );
		$this->assertSame( 1, substr_count( $fn, "new WP_Error( 'anpa_colab_codigo'" ), 'one single error' );
		$this->assertStringContainsString( "hash_equals( (string) \$row['token_digest'], \$digest )", $fn );
		$this->assertStringContainsString( "self::hash_baleiro()", $fn, 'an unknown token costs the same as a wrong code' );
		$this->assertStringContainsString( "SET intentos = intentos + 1 WHERE id = %d AND estado = 'sen_verificar' AND intentos < %d AND codigo_expira_ts >= %d", $fn );
		$this->assertLessThan( strpos( $fn, 'ANPA_Socios_Codigo_Generator::verify( $codigo,' ), strpos( $fn, 'intentos = intentos + 1' ), 'counted before it is checked' );
		$this->assertStringContainsString( "SET estado = 'pendente', token_digest = '', codigo_hash = '', codigo_expira_ts = 0, intentos = 0", $fn );
		$this->assertStringContainsString( "WHERE id = %d AND estado = 'sen_verificar'\", \$agora, \$id", $fn );
		foreach ( array( 'self::vincular_contacto( $s );', 'self::avisar_xunta_solicitude(', 'self::avisar_solicitante_recibida( $s );' ) as $c ) {
			$this->assertStringContainsString( $c, $fn );
		}
		$v = $this->fn( 'vincular_contacto' );
		$this->assertStringContainsString( "SET estado = 'solicitou'", $v );
		// By the confirmed address only: a name typed in the public form must
		// never relabel the junta's notes about another business.
		$this->assertStringContainsString( "WHERE estado <> 'colaborador' AND email = %s", $v );
		$this->assertStringNotContainsString( 'nome_norm', $v );
		// A new application never voids the unverified ones of that address;
		// they are replaced only once the address is confirmed.
		$this->assertStringNotContainsString( 'DELETE FROM', $this->fn( 'crear_solicitude' ) );
		$this->assertStringContainsString( "AND id <> %d AND estado IN ('sen_verificar','pendente','correccions')", $fn );
	}

	public function test_approval_takes_the_application_with_one_conditional_update(): void {
		$fn = $this->fn( 'aprobar_solicitude' );
		$this->assertStringContainsString( "SET estado = 'aprobada', resolta_ts = %d, resolta_por = %s, actualizado_ts = %d WHERE id = %d AND estado = %s", $fn );
		$this->assertStringContainsString( 'if ( 1 !== (int) $tomada ) {', $fn );
		$this->assertLessThan( strpos( $fn, 'ANPA_Socios_Colab_Service::gardar_comercio(' ), strpos( $fn, 'if ( 1 !== (int) $tomada ) {' ), 'the state is taken before the shop exists' );
		$this->assertStringContainsString( "WHERE id = %d AND estado = 'aprobada'\", \$antes,", $fn, 'goes back when the shop cannot be created' );
		$this->assertStringContainsString( "'anpa_colab_email_dup' === \$comercio->get_error_code()", $fn );
		foreach ( array( "'acordo_version' => (int) \$s['acordo_version'],", "'acordo_hash'    => (string) \$s['acordo_hash'],", "'acordo_ts'      => (int) \$s['aceptado_ts'],", "'acordo_persoa'  => \$persoa," ) as $c ) {
			$this->assertStringContainsString( $c, $fn );
		}
		$this->assertStringContainsString( "SET estado = 'colaborador', comercio_id = %d", $fn );
		$this->assertStringContainsString( "'solicitude_colab', (string) \$id, 'solicitude_aprobada' );", $fn );
		$this->assertStringContainsString( 'self::avisar_benvida( $s );', $fn );
		$b = $this->fn( 'avisar_benvida' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Page::url_acceso()', $b );
		// 1.114.0 paso 3: the text is the template colab_benvida (ANPA_Socios_Colab_Plantillas).
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Plantillas::benvida( $s, ', $b );
		$pl = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-plantillas.php' );
		$this->assertStringContainsString( "(string) ( \$s['vantaxe'] ?? '' )", $pl, 'quotes what it proposed' );
		$this->assertStringContainsString( 'é privado', $pl, 'the till QR is private' );

		$this->assertStringContainsString( "' (' . \$cargo . ')'", $this->fn( 'texto_persoa' ) );
		foreach ( array( 'rexeitar_solicitude' => 'solicitude_rexeitada', 'pedir_correccions' => 'solicitude_correccions' ) as $f => $accion ) {
			$s = $this->fn( $f );
			$this->assertStringContainsString( "WHERE id = %d AND estado IN ('pendente','correccions')", $s, $f );
			$this->assertStringContainsString( "'" . $accion . "' );", $s, $f );
			$this->assertStringContainsString( 'self::avisar_resolucion( $s, ', $s, $f );
		}
		$this->assertStringContainsString( "'acordo_colab', (string) \$version, 'acordo_publicado' );", $this->fn( 'publicar_acordo' ) );
		$this->assertStringContainsString( "'aceptacion_rexistrada' );", $this->fn( 'rexistrar_aceptacion' ) );
		$this->assertStringContainsString( 'self::acordo_vixente();', $this->fn( 'rexistrar_aceptacion' ), 'the CURRENT version' );
		$this->assertStringContainsString( "WHERE id = %d AND estado IN ('pendente','correccions')", $this->fn( 'editar_solicitude' ) );
	}

	public function test_agreement_versions(): void {
		$fn = $this->fn( 'publicar_acordo' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_acordo( $texto );', $fn );
		$this->assertStringContainsString( "hash( 'sha256', \$r['texto'] )", $fn );
		$this->assertStringContainsString( "hash_equals( \$vixor['hash'], \$hash )", $fn, 'an identical text is not a new version' );
		$this->assertStringContainsString( 'COALESCE(MAX(version), 0)', $fn );
		$this->assertStringContainsString( "ORDER BY version DESC LIMIT 1", $this->fn( 'acordo_vixente' ) );
		$ab = $this->fn( 'solicitudes_abertas' );
		foreach ( array( 'ANPA_Socios_Colab_DB::activo()', "'1' === (string) get_option( self::OPTION_ABERTO, '0' )", 'null !== self::acordo_vixente()' ) as $c ) {
			$this->assertStringContainsString( $c, $ab );
		}
	}

	public function test_clean_up(): void {
		$fn = $this->fn( 'limpar_caducados' );
		$this->assertStringContainsString( "WHERE estado = 'sen_verificar' AND creado_ts < %d\", \$a )", $fn );
		$this->assertStringContainsString( "WHERE estado = 'rexeitada' AND resolta_ts > 0 AND resolta_ts < %d\", \$b )", $fn );
		$this->assertStringContainsString( '$a = $agora - self::HORAS_SEN_VERIFICAR * HOUR_IN_SECONDS;', $fn );
		$this->assertStringContainsString( '$b = $agora - self::DIAS_REXEITADAS * DAY_IN_SECONDS;', $fn );
		$this->assertStringContainsString( 'self::descartar_logos(', $fn, '1.122.0: their logos go with them' );
		$db = $this->tramo( $this->src( 'includes/class-anpa-socios-colab-db.php' ), 'public static function limpar_caducados', "\n\t}\n" );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::limpar_caducados();', $db, 'from the module\'s hourly clean-up' );
	}

	// ── REST ──────────────────────────────────────────────────────────

	public function test_routes_and_limits(): void {
		$r   = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$reg = $this->tramo( $r, 'public static function register_routes', "\n\t}\n" );
		$this->assertLessThan( strpos( $reg, "'/colab/adhesion'" ), strpos( $reg, 'if ( ! ANPA_Socios_Colab_DB::activo() ) {' ), 'only while the module is on' );
		$this->assertStringContainsString( "register_rest_route( self::NS, '/colab/adhesion', array(", $reg );
		$this->assertStringContainsString( "register_rest_route( self::NS, '/colab/adhesion/verificar', array(", $reg );
		$this->assertStringContainsString( "0 === strpos( \$ruta, '/' . self::NS . '/colab/' )", $this->tramo( $r, 'public static function non_gardar', "\n\t}\n" ), 'no-store covers the new routes' );

		foreach ( array( 'const ADHESION_LER_IP = 60;', 'const ADHESION_IP_HORA = 5;', 'const ADHESION_EMAIL_DIA = 3;', 'const ADHESION_VERIFICAR_IP = 20;' ) as $c ) {
			$this->assertStringContainsString( $c, $r );
		}
		$this->assertStringContainsString( "self::limite_ip( 'anpa_colab_adh_ler_ip_', self::ADHESION_LER_IP, 10 * MINUTE_IN_SECONDS )", $this->tramo( $r, 'public static function handle_adhesion(', "\n\t}\n" ) );
		$env = $this->tramo( $r, 'public static function handle_adhesion_enviar', "\n\t}\n" );
		$this->assertStringContainsString( "self::limite_ip( 'anpa_colab_adh_ip_', self::ADHESION_IP_HORA, HOUR_IN_SECONDS )", $env );
		$this->assertStringContainsString( 'self::limite( $chave, self::ADHESION_EMAIL_DIA, DAY_IN_SECONDS )', $env );
		$this->assertStringContainsString( "hash_hmac( 'sha256', \$r['datos']['email'], wp_salt( 'nonce' ) )", $env, 'no address in a transient name' );
		$this->assertStringContainsString( "self::limite_ip( 'anpa_colab_adh_ver_ip_', self::ADHESION_VERIFICAR_IP, 10 * MINUTE_IN_SECONDS )", $this->tramo( $r, 'public static function handle_adhesion_verificar', "\n\t}\n" ) );
		$this->assertStringContainsString( "'anpa_colab_limite', __( 'Demasiadas peticións. Agarda uns minutos.', 'anpa-socios' ), array( 'status' => 429 )", $this->tramo( $r, 'private static function erro_limite', "\n\t}\n" ), 'the same 429 as the till' );
	}

	public function test_honeypot_and_seal(): void {
		$r   = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$env = $this->tramo( $r, 'public static function handle_adhesion_enviar', "\n\t}\n" );
		$hp  = $this->tramo( $env, "\$trampa = \$body['web_empresa'] ?? '';", "\t\t}\n" );
		$this->assertStringContainsString( "return new WP_REST_Response( array( 'token' => bin2hex( random_bytes( 32 ) ) ), 200 );", $hp, 'a filled honeypot looks like a success' );
		$this->assertStringNotContainsString( 'crear_solicitude', $hp );
		$this->assertLessThan( strpos( $env, 'selo_valido' ), strpos( $env, "\$body['web_empresa']" ) );
		$this->assertStringContainsString( "'anpa_colab_adhesion_invalida', __( 'Non se puido enviar a solicitude. Recarga a páxina e téntao de novo.', 'anpa-socios' ), array( 'status' => 422 )", $env );
		$this->assertStringContainsString( "array( 'status' => 400, 'fields' => \$erro )", $env, 'field errors keyed by field' );
		$this->assertStringContainsString( "\$erro['acepta']", $env );
		$this->assertStringContainsString( "return new WP_REST_Response( array( 'token' => (string) \$res['token'] ), 200 );", $env, 'only the token' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::pegada_dispositivo( self::ip(),', $env, 'the device as a keyed digest' );

		$get = $this->tramo( $r, 'public static function handle_adhesion(', "\n\t}\n" );
		foreach ( array( "'aberta'", "'acordo'", "'categorias'", "'selo'       => ANPA_Socios_Colab_Captacion::selo()," ) as $k ) {
			$this->assertStringContainsString( $k, $get );
		}
		$this->assertStringContainsString( "array( 'version' => (int) \$acordo['version'], 'texto' => (string) \$acordo['texto'] )", $get );

		$ver = $this->tramo( $r, 'public static function handle_adhesion_verificar', "\n\t}\n" );
		$this->assertStringContainsString( "new WP_Error( 'anpa_colab_codigo', __( 'Código incorrecto ou caducado', 'anpa-socios' ), array( 'status' => 400 ) )", $ver );
		$this->assertStringContainsString( "array( 'ok' => true )", $ver );

		$c = $this->src( 'includes/class-anpa-socios-colab-captacion.php' );
		$this->assertStringContainsString( "ANPA_Socios_Colab::selo_valido( \$selo, self::segredo( 'selo' ), time() )", $c );
		$this->assertStringContainsString( 'const SELO_MIN_SEGUNDOS = 5;', $this->src( 'includes/lib/class-anpa-socios-colab.php' ) );
		$this->assertStringContainsString( 'const SELO_MAX_SEGUNDOS = 7200;', $this->src( 'includes/lib/class-anpa-socios-colab.php' ) );
	}

	// ── Public page ───────────────────────────────────────────────────

	public function test_public_page(): void {
		$p = $this->src( 'includes/class-anpa-socios-colab-page.php' );
		$this->assertStringContainsString( "const SC_ADHESION  = 'anpa_colaboradores_adhesion';", $p );
		$this->assertStringContainsString( "add_shortcode( self::SC_ADHESION, array( __CLASS__, 'render_adhesion' ) );", $p );
		$this->assertStringContainsString( 'return ANPA_Socios_Hub_Page::find_page_url( self::SC_ADHESION );', $this->tramo( $p, 'public static function url_adhesion', "\n\t}\n" ) );
		$ra = $this->tramo( $p, 'public static function render_adhesion', "\n\t}\n" );
		$this->assertStringContainsString( 'ANPA_Socios_Non_Cachear::marcar();', $ra );
		$this->assertStringContainsString( 'A adhesión de novos establecementos aínda non está aberta.', $ra );
		$this->assertLessThan( strpos( $ra, 'id="anpa-colab-adhesion"' ), strpos( $ra, 'ANPA_Socios_Colab_Captacion::solicitudes_abertas()' ), 'no form while closed' );
		// 1.117.0: with the agreement renderer (colab-acordo.js) as a dependency.
		$this->assertStringContainsString( "self::enqueue_script( 'anpa-colab-adhesion', 'assets/js/colab-adhesion.js', array( self::registrar_acordo() ) );", $p );
		$cta = $this->tramo( $p, 'private static function ligazon_adhesion', "\n\t}\n" );
		$this->assertStringContainsString( "class_exists( 'ANPA_Socios_Colab_Captacion' )", $cta );
		$this->assertStringContainsString( 'Tes un negocio?', $cta );
		$this->assertStringContainsString( 'Quero colaborar', $cta );
		$this->assertSame( 2, substr_count( $this->tramo( $p, 'public static function render_lista', "\n\t}\n" ), 'self::ligazon_adhesion()' ), 'list and empty state' );

		$js = $this->src( 'assets/js/colab-adhesion.js' );
		$this->assertStringNotContainsString( 'innerHTML', $js );
		$this->assertStringContainsString( "name: 'web_empresa'", $js );
		$this->assertStringContainsString( "'aria-live': 'polite'", $js );
		// 1.120.0: «Lin e acepto o %s», where %s is the link that opens the agreement.
		$this->assertStringContainsString( "__( 'Lin e acepto o %s', 'anpa-socios' )", $js );
		$this->assertStringContainsString( 'Escribe o código de 6 díxitos que che enviamos a %s.', $js );
		$this->assertStringContainsString( "autocomplete: 'one-time-code'", $js );
		// 1.122.0: the optional logo goes as multipart only when a file was chosen.
		$this->assertStringContainsString( "formData.append('logo', logoFicheiro", $js );
		$this->assertStringContainsString( '.anpa-colab-acordo-texto', $this->src( 'assets/css/colab.css' ) );
	}
}
