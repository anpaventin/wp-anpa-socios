<?php
/**
 * 1.129.0 (S6a): every transient counter reads, checks and writes under the ONE
 * shared named lock (ANPA_Socios_Rate_Limiter::baixo_bloqueo), released on every path.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

foreach ( array( 'HOUR_IN_SECONDS' => 3600, 'MINUTE_IN_SECONDS' => 60, 'DAY_IN_SECONDS' => 86400 ) as $anpa_c => $anpa_v ) {
	if ( ! defined( $anpa_c ) ) {
		define( $anpa_c, $anpa_v );
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) { return $GLOBALS['anpa_test_transients'][ $key ] ?? false; }
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $key, $value, $expiration = 0 ) { $GLOBALS['anpa_test_transients'][ $key ] = $value; return true; }
}
if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $key ) { unset( $GLOBALS['anpa_test_transients'][ $key ] ); return true; }
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-ip.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-rate-limiter.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-verificacion-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-area-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-empresa-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-rest.php';

/** Records the named-lock statements and what the counters held when each ran. */
class ANPA_Socios_Contadores1129_Wpdb {
	public $prefix = 'wp_';
	/** @var array<int,string> */
	public $log = array();
	/** @var array<int,string> Lock names, in order. */
	public $nomes = array();
	/** @var callable|null Runs when a lock is taken (a parallel request). */
	public $ao_bloquear = null;
	/** @var array<int,mixed> Transients snapshot at each RELEASE_LOCK. */
	public $ao_liberar = array();
	/** @var mixed What GET_LOCK answers (1 = obtained; 1.130.0 tests use 0 and null). */
	public $lock = 1;

	public function prepare( $q, ...$args ) {
		$this->nomes[] = (string) ( $args[0] ?? '' );
		return (string) $q;
	}

	public function get_var( $q ) {
		if ( false !== strpos( $q, 'RELEASE_LOCK' ) ) {
			$this->log[]        = 'RELEASE';
			$this->ao_liberar[] = $GLOBALS['anpa_test_transients'] ?? array();
		} elseif ( false !== strpos( $q, 'GET_LOCK' ) ) {
			$this->log[] = 'GET';
			if ( null !== $this->ao_bloquear ) {
				( $this->ao_bloquear )();
			}
			return $this->lock;
		}
		return 1;
	}
}

final class Test_ANPA_Socios_Contadores_Atomicos_1129 extends TestCase {

	const IP = '203.0.113.9';

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Socios_Contadores1129_Wpdb */
	private $db;
	/** @var array */
	private $server_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes   = $GLOBALS['wpdb'] ?? null;
		$this->server_antes = $_SERVER;
		$this->db           = new ANPA_Socios_Contadores1129_Wpdb();
		$GLOBALS['wpdb']    = $this->db;
		$GLOBALS['anpa_test_transients'] = array();
		$_SERVER['REMOTE_ADDR'] = self::IP;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		$_SERVER         = $this->server_antes;
		unset( $GLOBALS['anpa_test_transients'] );
		parent::tearDown();
	}

	private function privado( string $clase, string $metodo, array $args ) {
		$m = new ReflectionMethod( $clase, $metodo );
		$m->setAccessible( true );
		return $m->invokeArgs( null, $args );
	}

	/** @return array<string,array> Each counter: the key it writes, a call that counts once, and whether a second call is refused. */
	private function contadores(): array {
		$ip = ANPA_Socios_Ip::chave( self::IP );
		return array(
			'area'     => array( 'anpa_k_area_' . $ip, function () { return $this->privado( 'ANPA_Socios_Area_REST', 'consume_rate_limit', array( 'anpa_k_area_', 1, 3600 ) ); } ),
			'empresa'  => array( 'anpa_k_emp_' . $ip, function () { return $this->privado( 'ANPA_Socios_Empresa_REST', 'consume_rate_limit', array( 'anpa_k_emp_', 1, 3600 ) ); } ),
			'colab'    => array( 'anpa_k_colab', function () { return $this->privado( 'ANPA_Socios_Colab_REST', 'limite', array( 'anpa_k_colab', 1, 3600 ) ); } ),
			'verif_ip' => array( 'anpa_vcode_ip_' . $ip, function () { return ANPA_Socios_Verificacion_REST::limite_ip_verificacion( self::IP ); } ),
		);
	}

	public function test_each_counter_takes_the_lock_around_its_write_and_releases_it(): void {
		foreach ( $this->contadores() as $nome => $c ) {
			list( $chave, $chamar ) = $c;
			$this->db->log        = array();
			$this->db->ao_liberar = array();
			$GLOBALS['anpa_test_transients'] = array();
			$this->assertTrue( $chamar(), $nome );
			$this->assertSame( array( 'GET', 'RELEASE' ), $this->db->log, $nome . ': one lock, then its release' );
			$this->assertArrayHasKey( $chave, $this->db->ao_liberar[0], $nome . ': the counter is already written when the lock is released' );
		}
	}

	public function test_each_counter_reads_after_the_lock_so_a_parallel_request_is_seen(): void {
		foreach ( $this->contadores() as $nome => $c ) {
			list( $chave, $chamar ) = $c;
			$GLOBALS['anpa_test_transients'] = array();
			$this->db->log                   = array();
			$cheo                            = 'verif_ip' === $nome ? 20 : 1;
			$this->db->ao_bloquear           = static function () use ( $chave, $cheo ) {
				$GLOBALS['anpa_test_transients'][ $chave ] = array_fill( 0, $cheo, time() );
			};
			$this->assertFalse( $chamar(), $nome . ': refused, the other request got in first' );
			$this->assertSame( array( 'GET', 'RELEASE' ), $this->db->log, $nome . ': released on the refused path' );
			$this->assertCount( $cheo, $GLOBALS['anpa_test_transients'][ $chave ], $nome . ': a refused request is not counted' );
		}
	}

	public function test_the_check_only_path_of_the_member_counters_also_releases(): void {
		$ip = ANPA_Socios_Ip::chave( self::IP );
		foreach ( array( 'ANPA_Socios_Area_REST', 'ANPA_Socios_Empresa_REST' ) as $clase ) {
			$this->db->log = array();
			$this->assertTrue( $this->privado( $clase, 'consume_rate_limit', array( 'anpa_k_so_', 1, 3600, false ) ) );
			$this->assertArrayNotHasKey( 'anpa_k_so_' . $ip, $GLOBALS['anpa_test_transients'], 'only checks, does not count' );
			$this->assertSame( array( 'GET', 'RELEASE' ), $this->db->log, $clase );
		}
	}

	public function test_the_failed_attempt_counter_is_atomic_and_keeps_its_behaviour(): void {
		$email = 'familia@example.com';
		$chave = ANPA_Socios_Verificacion_REST::FALLOS_PREFIX . md5( $email );
		ANPA_Socios_Verificacion_REST::rexistrar_fallo( $email );
		$this->assertSame( array( 'GET', 'RELEASE' ), $this->db->log );
		$this->assertArrayHasKey( $chave, $this->db->ao_liberar[0], 'written before the release' );
		for ( $i = 1; $i < ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_MAX; $i++ ) {
			ANPA_Socios_Verificacion_REST::rexistrar_fallo( $email );
		}
		$this->assertTrue( ANPA_Socios_Verificacion_REST::bloqueado( $email ), 'the tenth wrong code blocks the address' );
		$this->assertCount( 2 * ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_MAX, $this->db->log, 'every call locks and releases' );
	}

	public function test_a_failure_seen_before_the_lock_is_counted_after_it(): void {
		$email = 'familia@example.com';
		$chave = ANPA_Socios_Verificacion_REST::FALLOS_PREFIX . md5( $email );
		$this->db->ao_bloquear = static function () use ( $chave ) {
			$GLOBALS['anpa_test_transients'][ $chave ] = array_fill( 0, ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_MAX - 1, time() );
		};
		ANPA_Socios_Verificacion_REST::rexistrar_fallo( $email );
		$this->assertTrue( ANPA_Socios_Verificacion_REST::bloqueado( $email ), 'the parallel failures count: the tenth blocks' );
	}

	public function test_the_helper_releases_the_lock_when_the_step_throws(): void {
		try {
			ANPA_Socios_Rate_Limiter::baixo_bloqueo( 'k', static function () { throw new RuntimeException( 'x' ); } );
			$this->fail( 'the exception goes on' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( array( 'GET', 'RELEASE' ), $this->db->log );
		}
	}

	public function test_the_lock_name_is_at_most_64_characters_and_the_result_is_returned(): void {
		$this->assertSame( 'ok', ANPA_Socios_Rate_Limiter::baixo_bloqueo( str_repeat( 'x', 300 ), static function () { return 'ok'; } ) );
		$this->assertCount( 2, $this->db->nomes );
		$this->assertSame( $this->db->nomes[0], $this->db->nomes[1], 'the same lock taken and released' );
		$this->assertLessThanOrEqual( 64, strlen( $this->db->nomes[0] ) );
	}

	public function test_all_counters_use_the_shared_helper_and_colab_has_no_lock_of_its_own(): void {
		foreach ( array( 'area-rest', 'empresa-rest', 'verificacion-rest', 'colab-rest' ) as $f ) {
			$s = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-' . $f . '.php' );
			$this->assertStringContainsString( 'ANPA_Socios_Rate_Limiter::baixo_bloqueo(', $s, $f );
		}
		$colab = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-rest.php' );
		$i     = strpos( $colab, 'function limite(' );
		$this->assertNotFalse( $i );
		$this->assertStringNotContainsString( 'GET_LOCK', substr( $colab, (int) $i, 900 ), 'limite() has no lock of its own' );
	}

	// ── 1.130.0 (T9e): GET_LOCK not obtained = fail closed ────────────

	public function test_130_every_counter_refuses_and_writes_nothing_when_the_lock_is_not_obtained(): void {
		foreach ( array( 0, null ) as $resposta ) {
			foreach ( $this->contadores() as $nome => $c ) {
				list( $chave, $chamar ) = $c;
				$GLOBALS['anpa_test_transients'] = array();
				$this->db->log  = array();
				$this->db->lock = $resposta;
				$this->assertFalse( $chamar(), $nome . ': refused (the 429 path), not run unlocked' );
				$this->assertArrayNotHasKey( $chave, $GLOBALS['anpa_test_transients'], $nome . ': nothing counted' );
				$this->assertSame( array( 'GET' ), $this->db->log, $nome . ': a lock never taken is not released' );
			}
		}
	}

	public function test_130_the_member_ip_counter_of_the_code_requests_refuses_without_the_lock(): void {
		$this->db->lock = 0;
		$this->assertFalse( ANPA_Socios_Acceso::consumir_ip( self::IP ) );
		$this->assertSame( array(), $GLOBALS['anpa_test_transients'] );
		$this->db->lock = 1;
		$this->assertTrue( ANPA_Socios_Acceso::consumir_ip( self::IP ) );
		$this->assertArrayHasKey( 'anpa_codigo_ip_' . ANPA_Socios_Ip::chave( self::IP ), $GLOBALS['anpa_test_transients'] );
	}

	public function test_130_a_failure_is_still_counted_when_the_lock_is_not_obtained(): void {
		$email = 'familia@example.com';
		$chave = ANPA_Socios_Verificacion_REST::FALLOS_PREFIX . md5( $email );
		$this->db->lock = 0;
		ANPA_Socios_Verificacion_REST::rexistrar_fallo( $email );
		$this->assertCount( 1, $GLOBALS['anpa_test_transients'][ $chave ], 'the wrong code is recorded even without the lock' );
		for ( $i = 1; $i < ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_MAX; $i++ ) {
			ANPA_Socios_Verificacion_REST::rexistrar_fallo( $email );
		}
		$this->assertTrue( ANPA_Socios_Verificacion_REST::bloqueado( $email ), 'and the tenth still blocks the address' );
	}

	public function test_130_the_helper_returns_null_or_the_fallback_when_the_lock_is_not_obtained(): void {
		$this->db->lock = 0;
		$correu = false;
		$this->assertNull( ANPA_Socios_Rate_Limiter::baixo_bloqueo( 'k', static function () use ( &$correu ) { $correu = true; return true; } ) );
		$this->assertFalse( $correu, 'the step does not run' );
		$this->assertSame( 'alt', ANPA_Socios_Rate_Limiter::baixo_bloqueo( 'k', static function () { return 'paso'; }, static function () { return 'alt'; } ) );
		$this->db->lock = 1;
		$this->assertSame( 'paso', ANPA_Socios_Rate_Limiter::baixo_bloqueo( 'k', static function () { return 'paso'; }, static function () { return 'alt'; } ) );
	}
}
