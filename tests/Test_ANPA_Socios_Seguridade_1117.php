<?php
/**
 * 1.117.0 security fixes: an alta never deletes another family, the area entry
 * no longer tells an anonymous visitor whether an address is known, the
 * reactivation needs a verified code, tighter attempt limits (IPv6 by /64,
 * wrong codes counted per address), no email in the alta URL, restore accepts
 * only real columns, a site-wide banking passphrase lock and no heavy
 * migrations from anonymous admin-ajax/admin-post requests.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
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
if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-ip.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-acceso.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-preflight-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-retencion-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-backup.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-banking-key.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-shared.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-area-rest.php';

/** Minimal $wpdb that records every statement and answers from fixed rows. */
final class ANPA_Socios_Seg1117_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	/** @var array<int,string> */
	public $sql = array();
	/** @var array<string,mixed>|null Row returned by get_row(). */
	public $row = null;
	/** @var mixed Value returned by get_var(). */
	public $var = null;
	/** @var array<int,array<string,mixed>> Rows inserted. */
	public $inserts = array();

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$query = str_replace( array( '%s', '%d' ), array( "'%s'", '%d' ), (string) $query );
		return vsprintf( $query, $args );
	}

	public function get_row( $sql, $output = null ) {
		$this->sql[] = (string) $sql;
		return $this->row;
	}

	public function get_var( $sql ) {
		// 1.130.0: the shared limiter fails closed unless GET_LOCK returns 1.
		if ( false !== strpos( (string) $sql, 'GET_LOCK' ) ) {
			return 1;
		}
		$this->sql[] = (string) $sql;
		return $this->var;
	}

	public function query( $sql ) {
		$this->sql[] = (string) $sql;
		return 1;
	}

	public function delete( $table, $where, $format = null ) {
		$this->sql[] = 'DELETE FROM ' . $table;
		return 1;
	}

	public function insert( $table, $data, $format = null ) {
		$this->inserts[] = array( 'table' => $table, 'data' => $data );
		return 1;
	}

	/** Statements that change data. */
	public function escritas(): array {
		return array_values( array_filter( $this->sql, static function ( $q ) {
			return 1 === preg_match( '/^\s*(DELETE|UPDATE|INSERT)/i', $q );
		} ) );
	}
}

final class Test_ANPA_Socios_Seguridade_1117 extends TestCase {

	/** @var mixed */
	private $wpdb_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes = $GLOBALS['wpdb'] ?? null;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		delete_transient( ANPA_Socios_Banking_Key::PASSPHRASE_SITE_KEY );
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function body( string $src, string $fn ): string {
		$i = strpos( $src, 'function ' . $fn . '(' );
		$this->assertNotFalse( $i, $fn );
		$j = strpos( $src, "\n\t}\n", (int) $i );
		return substr( $src, (int) $i, (int) $j - (int) $i );
	}

	private function priv( string $class, string $fn ): ReflectionMethod {
		$m = new ReflectionMethod( $class, $fn );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}
		return $m;
	}

	// ── S1: an alta never deletes another family ───────────────────────

	public function test_alta_never_deletes_another_family_in_baixa(): void {
		$db      = new ANPA_Socios_Seg1117_Wpdb();
		$db->row = array( 'id' => 70, 'email' => 'ex@example.com', 'familia_id' => 70, 'estado' => 'baixa', 'rol' => 'socio' );
		$db->var = 0; // nobody of that family is still a member.
		$GLOBALS['wpdb'] = $db;

		$this->assertTrue( ANPA_Socios_Retencion_Service::purgar_baixa_para_alta( 'Ex@Example.com', 12 ), 'the alta goes on' );
		$this->assertSame( array(), $db->escritas(), 'nothing deleted, moved or reactivated' );
	}

	public function test_alta_still_cleans_the_same_familys_old_row(): void {
		$db      = new ANPA_Socios_Seg1117_Wpdb();
		$db->row = array( 'id' => 13, 'email' => 'p2@example.com', 'familia_id' => 12, 'estado' => 'baixa', 'rol' => 'socio' );
		$GLOBALS['wpdb'] = $db;

		$this->assertTrue( ANPA_Socios_Retencion_Service::purgar_baixa_para_alta( 'p2@example.com', 12 ) );
		$borrado = implode( "\n", $db->escritas() );
		$this->assertStringContainsString( "WHERE id = 13 AND estado = 'baixa' AND rol <> 'master'", $borrado, 'only that person' );
	}

	public function test_second_parent_upsert_leaves_an_existing_row_alone(): void {
		$r = $this->src( 'includes/class-anpa-socios-rest.php' );
		$u = $this->body( $r, 'upsert_socio' );
		$this->assertStringContainsString( 'ON DUPLICATE KEY UPDATE email = email', $u, 'INSERT-only for the 2nd parent: no reassignment, no reactivation' );
		$this->assertStringContainsString( "self::upsert_socio( \$clean['parent2']['email'], \$clean['parent2'], \$familia_id, true, \$owner_estado )", $r );
		$this->assertSame( 1, substr_count( $this->src( 'includes/class-anpa-socios-rest.php' ) . $this->src( 'includes/class-anpa-socios-area-rest.php' ), 'purgar_baixa_para_alta(' ), 'only the alta calls it' );
	}

	// ── S2: no account oracle before the code ─────────────────────────

	public function test_preflight_answers_the_same_for_everyone(): void {
		$r = ANPA_Socios_Preflight_REST::resposta();
		$this->assertSame( array( 'success' => true, 'message' => 'Continúa', 'next' => 'codigo' ), $r );
		$h = $this->body( $this->src( 'includes/class-anpa-socios-preflight-rest.php' ), 'handle_preflight' );
		$this->assertStringNotContainsString( '$wpdb', $h, 'no lookup, so no timing difference either' );
		$this->assertStringNotContainsString( 'get_param', $h );
	}

	public function test_destination_is_decided_from_the_address_after_the_code(): void {
		$db = new ANPA_Socios_Seg1117_Wpdb();
		$GLOBALS['wpdb'] = $db;
		$casos = array(
			'alta'                => array( null, null ),
			'area'                => array( array( 'id' => 1, 'estado' => 'activo', 'baixa_estado' => '' ), null ),
			'baixa_pendente'      => array( array( 'id' => 1, 'estado' => 'activo', 'baixa_estado' => 'solicitada' ), null ),
			'inactivo'            => array( array( 'id' => 1, 'estado' => 'baixa', 'baixa_estado' => '' ), null ),
			'pendente_aprobacion' => array( array( 'id' => 1, 'estado' => 'pendente_aprobacion', 'baixa_estado' => '' ), null ),
			'empresa'             => array( array( 'id' => 1, 'estado' => 'activo', 'baixa_estado' => '' ), 'activo' ),
		);
		foreach ( $casos as $esperado => $c ) {
			$db->row = $c[0];
			$db->var = $c[1];
			$this->assertSame( $esperado, ANPA_Socios_Acceso::destino( 'persoa@example.com' ), $esperado );
			$this->assertContains( $esperado, ANPA_Socios_Acceso::DESTINOS );
		}
		$this->assertSame( 'alta', ANPA_Socios_Acceso::destino( 'non é un correo' ) );
	}

	public function test_code_email_wording_per_destination(): void {
		$this->assertSame( 'area', ANPA_Socios_Acceso::contexto_correo( 'area' ) );
		$this->assertSame( 'area', ANPA_Socios_Acceso::contexto_correo( 'baixa_pendente' ) );
		$this->assertSame( 'area', ANPA_Socios_Acceso::contexto_correo( 'inactivo' ) );
		$this->assertSame( 'area', ANPA_Socios_Acceso::contexto_correo( 'pendente_aprobacion' ) );
		$this->assertSame( 'empresa', ANPA_Socios_Acceso::contexto_correo( 'empresa' ) );
		$this->assertSame( 'alta', ANPA_Socios_Acceso::contexto_correo( 'alta' ) );
	}

	public function test_every_valid_address_gets_a_code_and_the_same_answer(): void {
		$a = $this->body( $this->src( 'includes/class-anpa-socios-acceso.php' ), 'emitir_codigo' );
		// 1.130.0: emitir_codigo queues the mail (sent on shutdown by baleirar_codigos), it no longer sends inside the request.
		$this->assertSame( 1, substr_count( $a, 'self::enviar_tras_resposta(' ) );
		$this->assertSame( 0, substr_count( $a, 'ANPA_Socios_Email::enviar_codigo(' ) );
		$this->assertSame( 1, substr_count( $this->body( $this->src( 'includes/class-anpa-socios-acceso.php' ), 'baleirar_codigos' ), 'ANPA_Socios_Email::enviar_codigo(' ) );
		$this->assertStringNotContainsString( "if ( 'alta'", $a, 'the code is sent whatever the destination' );
		$this->assertStringContainsString( 'SET usado = 1 WHERE email = %s AND usado = 0', $a, 'one active code per address' );
		$v = $this->body( $this->src( 'includes/class-anpa-socios-verificacion-rest.php' ), 'handle_solicitar_codigo' );
		$this->assertStringNotContainsString( "'activo'", $v, 'no member-only branch any more' );
		$this->assertStringContainsString( 'ANPA_Socios_Acceso::emitir_codigo( $email, self::get_request_ip() );', $v );
		$this->assertStringContainsString( 'return self::resposta_xenerica();', $v );
		$this->assertStringContainsString( "'destino' => ANPA_Socios_Acceso::destino( \$email )", $this->src( 'includes/class-anpa-socios-verificacion-rest.php' ) );
		// Pre-season: companies and the canteen still get in through the gated routes.
		$this->assertStringContainsString( "'empresa' === ANPA_Socios_Acceso::destino( \$email )", $this->src( 'includes/class-anpa-socios-preseason-guard.php' ) );
	}

	public function test_pages_ask_for_a_code_first_and_route_after_it(): void {
		$u = $this->src( 'assets/js/unified.js' );
		$this->assertStringNotContainsString( 'cfg.preflightUrl', $u );
		$this->assertStringContainsString( "typeof result.destino === 'string'", $u );
		foreach ( array( "destino === 'inactivo'", "destino === 'pendente_aprobacion'", "destino === 'area' || destino === 'baixa_pendente'", "destino === 'empresa' || result.fluxo === 'empresa'" ) as $c ) {
			$this->assertStringContainsString( $c, $u );
		}
		$a = $this->src( 'assets/js/area.js' );
		$this->assertStringNotContainsString( 'root.dataset.preflightUrl', $a );
		$this->assertStringContainsString( "typeof verified.destino === 'string'", $a );
		$s = $this->src( 'assets/js/asociarse.js' );
		$this->assertStringNotContainsString( 'preflightUrl', $s );
		$this->assertStringContainsString( "if (result.destino === 'area' || result.destino === 'baixa_pendente' || result.destino === 'empresa') {", $s, 'the «already a member» bridge comes after the code' );
	}

	// ── S3: reactivation only with a verified code ────────────────────

	public function test_reactivation_needs_the_token_of_that_address(): void {
		$m = $this->priv( 'ANPA_Socios_Area_REST', 'token_do_correo' );
		$chave_token = ANPA_Socios_Area_Session::chave_token_fase1( 'abc123' ); // 1.128.0: stored under a digest of the token.
		$GLOBALS['anpa_test_transients'][ $chave_token ] = 'Ex@Example.com';
		$this->assertFalse( $m->invoke( null, '', 'ex@example.com' ), 'no token' );
		$this->assertFalse( $m->invoke( null, 'outro', 'ex@example.com' ), 'unknown token' );
		$this->assertFalse( $m->invoke( null, 'abc123', 'outra@example.com' ), 'token of another address' );
		$this->assertArrayHasKey( $chave_token, $GLOBALS['anpa_test_transients'], 'a refused attempt does not burn the token' );
		$this->assertTrue( $m->invoke( null, 'abc123', ' EX@example.com' ) );
		$this->assertFalse( $m->invoke( null, 'abc123', 'ex@example.com' ), 'single use' );

		$h      = $this->body( $this->src( 'includes/class-anpa-socios-area-rest.php' ), 'handle_reactivar' );
		$token  = strpos( $h, "self::token_do_correo( (string) \$request->get_param( 'token' ), \$email )" );
		$update = strpos( $h, '$wpdb->update(' );
		$this->assertNotFalse( $token );
		$this->assertLessThan( (int) $update, (int) $token, 'checked before anything changes' );
		$this->assertStringContainsString( 'return self::reactivar_generic();', substr( $h, (int) $token, 200 ), 'same neutral answer' );
		$this->assertStringContainsString( 'token: token', $this->src( 'assets/js/unified.js' ) );
		$this->assertStringContainsString( '{ email, token, website, _ts }', $this->src( 'assets/js/area.js' ) );
	}

	// ── S4: attempt limits ─────────────────────────────────────────────

	public function test_ipv6_is_grouped_by_64_and_ipv4_stays_itself(): void {
		$this->assertSame( '203.0.113.7', ANPA_Socios_Ip::rede( '203.0.113.7' ) );
		$this->assertSame( '203.0.113.7', ANPA_Socios_Ip::rede( '::ffff:203.0.113.7' ), 'IPv4-mapped' );
		$this->assertSame( '20010db800010002/64', ANPA_Socios_Ip::rede( '2001:db8:1:2:aaaa::1' ) );
		$this->assertSame( ANPA_Socios_Ip::chave( '2001:db8:1:2::1', 's' ), ANPA_Socios_Ip::chave( '2001:db8:1:2:ffff:ffff:ffff:ffff', 's' ), 'one /64, one bucket' );
		$this->assertNotSame( ANPA_Socios_Ip::chave( '2001:db8:1:2::1', 's' ), ANPA_Socios_Ip::chave( '2001:db8:1:3::1', 's' ) );
		$this->assertNotSame( ANPA_Socios_Ip::chave( '203.0.113.7', 's' ), ANPA_Socios_Ip::chave( '203.0.113.8', 's' ) );
		$this->assertSame( 1, preg_match( '/^[0-9a-f]{32}$/', ANPA_Socios_Ip::chave( '203.0.113.7', 's' ) ) );
		$this->assertNotSame( ANPA_Socios_Ip::chave( '203.0.113.7', 'a' ), ANPA_Socios_Ip::chave( '203.0.113.7', 'b' ), 'keyed digest' );
		$this->assertSame( 'non-ip', ANPA_Socios_Ip::rede( 'non-ip' ) );
	}

	public function test_core_ip_limits_no_longer_hash_the_full_address(): void {
		foreach ( array( 'includes/class-anpa-socios-rest.php', 'includes/class-anpa-socios-area-rest.php', 'includes/class-anpa-socios-empresa-rest.php', 'includes/class-anpa-socios-verificacion-rest.php', 'includes/class-anpa-socios-preflight-rest.php', 'includes/class-anpa-socios-acceso.php' ) as $f ) {
			$s = $this->src( $f );
			$this->assertSame( 0, preg_match( '/md5\(\s*\$ip\s*\)/', $s ), $f );
			$this->assertStringNotContainsString( 'Colab', $s, $f . ': the core does not depend on the module' );
		}
	}

	public function test_wrong_codes_are_counted_per_address_across_codes(): void {
		$this->assertSame( 10, ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_MAX );
		$now   = 2_000_000;
		$nove  = array_fill( 0, 9, $now - 600 );
		$dez   = array_fill( 0, 10, $now - 600 );
		$vello = array_fill( 0, 10, $now - 86400 - 1 );
		$this->assertFalse( ANPA_Socios_Rate_Limiter::fallos_codigo_superados( $nove, $now ) );
		$this->assertTrue( ANPA_Socios_Rate_Limiter::fallos_codigo_superados( $dez, $now ) );
		$this->assertFalse( ANPA_Socios_Rate_Limiter::fallos_codigo_superados( $vello, $now ), 'older than 24 h' );
		$this->assertSame( array( $now - 10 ), ANPA_Socios_Rate_Limiter::recentes( array( $now - 90000, $now - 10 ), 86400, $now ) );
		$this->assertSame( 3600, ANPA_Socios_Rate_Limiter::BLOQUEO_CODIGO );

		$v       = $this->src( 'includes/class-anpa-socios-verificacion-rest.php' );
		$h       = $this->body( $v, 'handle_verificar_codigo' );
		$bloqueo = strpos( $h, 'if ( self::bloqueado( $email ) ) {' );
		$this->assertNotFalse( $bloqueo );
		$this->assertLessThan( (int) strpos( $h, 'ANPA_Socios_Codigo_Generator::verify(' ), (int) $bloqueo, 'a blocked address is refused even with the right code' );
		$this->assertSame( 2, substr_count( $h, 'self::rexistrar_fallo( $email );' ), 'no code and wrong code' );
		$this->assertStringContainsString( "'Demasiados intentos. Téntao de novo máis tarde.'", substr( $h, (int) $bloqueo, 300 ), 'same neutral answer as the IP limit' );
		$this->assertSame( 1, preg_match( '/const CODIGOS_EMAIL_HORA = 6;/', $v ), 'a few codes in a row still pass' );
		$this->assertSame( 30, ANPA_Socios_Acceso::CODIGOS_IP_HORA );
	}

	// ── S5: no email in the alta URL ───────────────────────────────────

	public function test_email_goes_to_the_alta_page_in_session_storage(): void {
		$u = $this->src( 'assets/js/unified.js' );
		$this->assertStringNotContainsString( "'email=' + encodeURIComponent(email)", $u );
		$this->assertStringContainsString( "sessionStorage.setItem('anpa_alta_email', email);", $u );
		$this->assertStringContainsString( "'#anpa_email=' + encodeURIComponent(email)", $u, 'fallback in the fragment, never sent to the server' );
		$s = $this->src( 'assets/js/asociarse.js' );
		$this->assertStringContainsString( "sessionStorage.getItem('anpa_alta_email')", $s );
		$this->assertStringContainsString( "hash.indexOf('#anpa_email=') === 0", $s );
	}

	// ── A1: restore accepts only real columns ──────────────────────────

	public function test_restore_rows_may_only_carry_real_columns(): void {
		$m    = $this->priv( 'ANPA_Socios_Backup', 'columna_non_valida' );
		$cols = array( 'id', 'email', 'nome' );
		$this->assertNull( $m->invoke( null, array( 'id' => 1, 'email' => 'a@example.com' ), $cols ) );
		$this->assertNull( $m->invoke( null, array(), $cols ) );
		$this->assertSame( 'apelidos', $m->invoke( null, array( 'id' => 1, 'apelidos' => 'x' ), $cols ), 'unknown column' );
		$this->assertSame( 'nome`=1,`x', $m->invoke( null, array( 'nome`=1,`x' => 'y' ), array( 'nome`=1,`x' ) ), 'never a name outside [a-z0-9_]' );
		$this->assertSame( 'Email', $m->invoke( null, array( 'Email' => 'a' ), $cols ) );
		$this->assertSame( '0', $m->invoke( null, array( 'x' ), $cols ), 'numeric key' );
		$this->assertSame( 'nome??1?x', $this->priv( 'ANPA_Socios_Backup', 'nome_visible' )->invoke( null, 'nome`)1;x' ), 'shown escaped' );

		// The retired columns of old backups are dropped before the check.
		$norm = $this->priv( 'ANPA_Socios_Backup', 'normalize_restore_row' );
		$row  = $norm->invoke( null, 'niveis', array( 'id' => 1, 'horario_comedor_id' => 3 ), 7 );
		$this->assertNull( $m->invoke( null, $row, array( 'id' ) ) );

		$r      = $this->body( $this->src( 'includes/class-anpa-socios-backup.php' ), 'restore' );
		$check  = strpos( $r, '$mala = self::columna_non_valida( $row, $columnas[ $table ] );' );
		$insert = strpos( $r, '$wpdb->insert( $table, $row )' );
		$this->assertNotFalse( $check );
		$this->assertLessThan( (int) $insert, (int) $check );
		$this->assertStringContainsString( 'SHOW COLUMNS FROM {$table}', $r, 'read once per table' );
		$this->assertStringContainsString( "\$wpdb->query( 'ROLLBACK' );", substr( $r, (int) $check, 300 ), 'nothing is kept' );
	}

	// ── A2: site-wide passphrase lock ──────────────────────────────────

	public function test_passphrase_is_locked_for_everyone_after_fifteen_failures(): void {
		$db = new ANPA_Socios_Seg1117_Wpdb();
		$GLOBALS['wpdb'] = $db;
		delete_transient( ANPA_Socios_Banking_Key::PASSPHRASE_SITE_KEY );
		$this->assertSame( 15, ANPA_Socios_Banking_Key::PASSPHRASE_SITE_MAX_FAILS );

		// Three admins, four failures each: nobody reaches the per-person limit.
		$actores = array( 'a@example.com', 'b@example.com', 'c@example.com' );
		foreach ( $actores as $actor ) {
			for ( $i = 0; $i < 4; $i++ ) {
				ANPA_Socios_Banking_Key::passphrase_failed( $actor );
			}
		}
		$this->assertFalse( ANPA_Socios_Banking_Key::passphrase_locked( 'outra@example.com' ), '12 failures: still open' );
		ANPA_Socios_Banking_Key::passphrase_failed( 'd@example.com' );
		ANPA_Socios_Banking_Key::passphrase_failed( 'd@example.com' );
		$this->assertSame( array(), $db->inserts, 'no audit row before the lock' );
		ANPA_Socios_Banking_Key::passphrase_failed( 'd@example.com' );
		$this->assertTrue( ANPA_Socios_Banking_Key::passphrase_locked( 'outra@example.com' ), 'locked for everyone' );
		ANPA_Socios_Banking_Key::passphrase_succeeded( 'a@example.com' );
		$this->assertTrue( ANPA_Socios_Banking_Key::passphrase_locked( 'a@example.com' ), 'a right passphrase elsewhere does not open it' );

		$this->assertCount( 1, $db->inserts, 'recorded once' );
		$fila = $db->inserts[0]['data'];
		$this->assertSame( 'frase_bloqueo_sitio', $fila['accion'] );
		$this->assertSame( 'Frase da clave bancaria bloqueada para todos (demasiados intentos fallidos)', ANPA_Socios_Auditoria::etiqueta( 'frase_bloqueo_sitio', 'clave_bancaria' ) );

		foreach ( $actores as $actor ) {
			ANPA_Socios_Banking_Key::passphrase_succeeded( $actor );
		}
		ANPA_Socios_Banking_Key::passphrase_succeeded( 'd@example.com' );
	}

	// ── A3: no heavy work from anonymous admin-ajax/admin-post ─────────

	public function test_migrations_need_an_admin_or_an_outdated_schema(): void {
		$p     = $this->src( 'anpa-socios.php' );
		$admin = strpos( $p, "add_action( 'admin_init', static function () {\n\tif ( ! current_user_can( 'manage_options' ) ) {\n\t\treturn;\n\t}" );
		$this->assertNotFalse( $admin, 'admin_init leaves early for anyone else' );
		$this->assertLessThan( (int) strpos( $p, 'ANPA_Socios_DB::crear_tabelas();', (int) $admin ), (int) $admin );
		$init = strpos( $p, "add_action( 'init', static function () {\n" );
		$this->assertNotFalse( $init, 'fallback for a site without admin visits' );
		$tramo = substr( $p, (int) $init, 1400 );
		$this->assertStringContainsString( "get_transient( 'anpa_socios_migracion_en_curso' )", $tramo, 'one run at a time' );
		$this->assertStringContainsString( 'ANPA_Socios_DB::crear_tabelas();', $tramo );
		$this->assertStringContainsString( "register_activation_hook( __FILE__, array( 'ANPA_Socios_DB', 'crear_tabelas' ) );", $p );
	}
}
