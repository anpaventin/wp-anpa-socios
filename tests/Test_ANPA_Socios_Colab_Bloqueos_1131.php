<?php
/**
 * 1.131.0 (T1): S1 the counter locks of the shop area fail closed; S2 the shop
 * login locks an address after the same number of wrong codes as the member flow.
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
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		private $data;
		public function __construct( string $code = '', string $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
		public function get_error_code(): string { return $this->code; }
		public function get_error_message(): string { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}
if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		public $params  = array();
		public $headers = array();
		public function get_param( $k ) { return $this->params[ $k ] ?? null; }
		public function set_param( $k, $v ) { $this->params[ $k ] = $v; }
		public function get_header( $k ) { return $this->headers[ strtolower( (string) $k ) ] ?? null; }
	}
}
if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		private $data;
		private $status;
		public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
		public function get_data() { return $this->data; }
		public function get_status() { return $this->status; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool { return $thing instanceof WP_Error; }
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
if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) { return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? $email : false; }
}
if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( $scheme = 'auth' ) { return 'sal-de-proba-' . $scheme; }
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() { return new DateTimeZone( 'UTC' ); }
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-ip.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-area-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-verificacion-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-rest.php';

/** $wpdb that answers GET_LOCK as told and records every write. */
final class ANPA_Socios_Bloqueos1131_Wpdb {
	public $prefix    = 'wp_';
	public $insert_id = 0;
	/** @var mixed What GET_LOCK answers (1 = obtained). */
	public $lock = 1;
	/** @var array<int,array<string,mixed>> Login codes by id. */
	public $codigos = array();
	/** @var array<int,string> Every write that ran. */
	public $escritas = array();
	/** @var array<int,string> Lock statements, in order. */
	public $bloqueos = array();

	public function prepare( $q, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return (string) preg_replace_callback( '/%[sd]/', static function ( $m ) use ( &$i, $args ) {
			$v = $args[ $i++ ] ?? '';
			return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'";
		}, (string) $q );
	}

	public function get_var( $q ) {
		if ( false !== strpos( (string) $q, 'RELEASE_LOCK' ) ) {
			$this->bloqueos[] = 'RELEASE';
			return 1;
		}
		if ( false !== strpos( (string) $q, 'GET_LOCK' ) ) {
			$this->bloqueos[] = 'GET';
			return $this->lock;
		}
		return null;
	}

	public function get_row( $q, $output = null ) {
		if ( false !== strpos( $q, 'anpa_colab_codigos' ) ) {
			foreach ( array_reverse( $this->codigos, true ) as $r ) {
				if ( 0 === (int) $r['usado'] ) {
					return $r;
				}
			}
			return null;
		}
		if ( false !== strpos( $q, 'anpa_colab_ofertas' ) ) {
			return array( 'valida_dende' => '2000-01-01', 'valida_ata' => '2999-12-31', 'usos_familia' => 1, 'usos_periodo' => '' );
		}
		return null;
	}

	public function query( $q ) {
		if ( 1 === preg_match( '/SET intentos = intentos \+ 1 WHERE id = (\d+) AND usado = 0 AND intentos < (\d+)/', $q, $m ) ) {
			$k = (int) $m[1];
			if ( isset( $this->codigos[ $k ] ) && (int) $this->codigos[ $k ]['intentos'] < (int) $m[2] ) {
				++$this->codigos[ $k ]['intentos'];
				return 1;
			}
			return 0;
		}
		$this->escritas[] = (string) $q;
		if ( 0 === strpos( ltrim( (string) $q ), 'INSERT' ) ) {
			$this->insert_id = 99;
		}
		return 1;
	}

	public function insert( $table, $data, $format = null ) {
		if ( false !== strpos( (string) $table, 'anpa_colab_codigos' ) ) {
			$data['id']                = count( $this->codigos ) + 1;
			$this->codigos[ $data['id'] ] = $data;
			return 1;
		}
		$this->escritas[] = 'insert:' . $table;
		return 1;
	}

	public function suppress_errors( $on = true ) {
		return false;
	}
}

final class Test_ANPA_Socios_Colab_Bloqueos_1131 extends TestCase {

	const LOJA  = 'loja@example.com';
	const SOCIA = 'familia@example.com';

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Socios_Bloqueos1131_Wpdb */
	private $db;
	/** @var array<string,mixed> */
	private $server_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes   = $GLOBALS['wpdb'] ?? null;
		$this->server_antes = $_SERVER;
		$this->reiniciar();
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		$_SERVER         = $this->server_antes;
		unset( $GLOBALS['anpa_test_transients'] );
		parent::tearDown();
	}

	private function reiniciar(): void {
		$this->db                        = new ANPA_Socios_Bloqueos1131_Wpdb();
		$GLOBALS['wpdb']                 = $this->db;
		$GLOBALS['anpa_test_transients'] = array();
		$_SERVER['REMOTE_ADDR']          = '203.0.113.9';
	}

	private function peticion( array $params ): WP_REST_Request {
		$r         = new WP_REST_Request();
		$r->params = $params;
		return $r;
	}

	private function privado( string $clase, string $metodo, array $args ) {
		$m = new ReflectionMethod( $clase, $metodo );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}
		return $m->invokeArgs( null, $args );
	}

	private function codigo_vivo(): void {
		$this->db->insert( 'wp_anpa_colab_codigos', array(
			'email' => self::LOJA, 'codigo_hash' => ANPA_Socios_Codigo_Generator::hash_code( '123456' ), 'expira_ts' => time() + 600,
			'intentos' => 0, 'usado' => 0, 'ip' => '203.0.113.9', 'creado_ts' => time(),
		) );
	}

	/** Wrong codes /colab/entrar answers «wrong code» (400) before it answers «locked» (429). */
	private function fallos_ata_bloqueo_tenda( bool $con_codigo_vivo, bool $mesma_ip ): int {
		if ( $con_codigo_vivo ) {
			$this->codigo_vivo();
		}
		for ( $i = 1; $i <= 40; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = $mesma_ip ? '203.0.113.9' : '203.0.113.' . ( 10 + $i );
			$r                      = ANPA_Socios_Colab_REST::handle_entrar( $this->peticion( array( 'email' => self::LOJA, 'codigo' => '000000' ) ) );
			if ( 'anpa_colab_limite' === $r->get_error_code() ) {
				return $i - 1;
			}
		}
		return -1;
	}

	/** Wrong codes the member flow counts until the address is blocked. */
	private function fallos_ata_bloqueo_socio(): int {
		for ( $i = 1; $i <= 40; $i++ ) {
			ANPA_Socios_Verificacion_REST::rexistrar_fallo( self::SOCIA );
			if ( ANPA_Socios_Verificacion_REST::bloqueado( self::SOCIA ) ) {
				return $i;
			}
		}
		return -1;
	}

	// ── S2: the shop login locks at the same count as the member flow ──

	public function test_s2_the_shop_login_locks_after_the_same_wrong_codes_as_the_member_flow(): void {
		$socio = $this->fallos_ata_bloqueo_socio();
		$this->assertSame( ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_MAX, $socio, 'member flow: the tenth wrong code blocks' );
		$casos = array( 'live code, one IP' => array( true, true ), 'live code, many IPs' => array( true, false ), 'no code, many IPs' => array( false, false ) );
		foreach ( $casos as $caso => $a ) {
			$this->reiniciar();
			// The member flow blocks ON its 10th failure (that one is still answered as a wrong code): 10 answers of 400, then 429.
			$this->assertSame( $socio, $this->fallos_ata_bloqueo_tenda( $a[0], $a[1] ), 'shop flow, ' . $caso . ': answers the same count of wrong codes as the member flow (blocks on the 10th failure itself, answered as a wrong code)' );
		}
	}

	// ── S1: no lock → refused, nothing written ─────────────────────────

	public function test_s1_limite_refuses_when_the_lock_is_not_obtained(): void {
		foreach ( array( 0, null, '0' ) as $resposta ) {
			$this->db->lock = $resposta;
			$this->assertFalse( $this->privado( 'ANPA_Socios_Colab_REST', 'limite', array( 'anpa_k_1131', 5, 3600 ) ), 'no lock: not allowed' );
			$this->assertArrayNotHasKey( 'anpa_k_1131', $GLOBALS['anpa_test_transients'], 'nothing counted' );
		}
		$this->db->lock = 1;
		$this->assertTrue( $this->privado( 'ANPA_Socios_Colab_REST', 'limite', array( 'anpa_k_1131', 5, 3600 ) ), 'with the lock it still allows' );
		$this->assertCount( 1, $GLOBALS['anpa_test_transients']['anpa_k_1131'] );
	}

	public function test_s1_the_site_wide_application_cap_refuses_without_the_lock_and_writes_nothing(): void {
		$this->db->lock = 0;
		$this->assertFalse( $this->privado( 'ANPA_Socios_Colab_REST', 'tope_global_adhesions', array() ), 'no lock: the application does not go on' );
		$this->assertSame( array(), $GLOBALS['anpa_test_transients'], 'cap and notice untouched' );
		$this->db->lock = 1;
		$this->assertTrue( $this->privado( 'ANPA_Socios_Colab_REST', 'tope_global_adhesions', array() ), 'with the lock a first application passes' );
		$this->assertNotSame( array(), $GLOBALS['anpa_test_transients'] );
	}

	public function test_s1_aplicar_uso_refuses_without_the_lock_and_inserts_nothing(): void {
		$this->db->lock = 0;
		$r              = ANPA_Socios_Colab_Service::aplicar_uso( 7, 3, 5 );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_colab_ocupado', $r->get_error_code(), '1.132.0: not «no uses left»' );
		$this->assertSame( 503, $r->get_error_data()['status'] );
		$this->assertSame( array(), $this->db->escritas, 'no use row written' );
		$this->assertSame( array( 'GET' ), $this->db->bloqueos, 'no release of a lock never taken' );

		$this->db->lock = 1;
		$this->assertSame( 99, ANPA_Socios_Colab_Service::aplicar_uso( 7, 3, 5 ), 'with the lock the use is registered' );
		$this->assertCount( 1, $this->db->escritas );
	}

	public function test_s1_rexistrar_consulta_logs_nothing_without_the_lock(): void {
		$e              = array( 'tipo' => 'consulta', 'resultado' => 'valida', 'orixe' => 'caixa', 'familia_id' => 3, 'comercio_id' => 7, 'oferta_id' => 0 );
		$this->db->lock = null;
		ANPA_Socios_Colab_Service::rexistrar_consulta( $e );
		$this->assertSame( array(), $this->db->escritas, 'no unlocked insert' );
		$this->db->lock = 1;
		ANPA_Socios_Colab_Service::rexistrar_consulta( $e );
		$this->assertCount( 1, $this->db->escritas, 'with the lock the check is logged' );
		$this->assertSame( array( 'GET', 'GET', 'RELEASE' ), $this->db->bloqueos );
	}

	public function test_s1_the_other_log_types_do_not_need_the_lock(): void {
		$this->db->lock = 0;
		ANPA_Socios_Colab_Service::rexistrar_consulta( array( 'tipo' => 'uso', 'resultado' => 'valida', 'familia_id' => 3, 'comercio_id' => 7, 'oferta_id' => 5, 'uso_id' => 9 ) );
		$this->assertCount( 1, $this->db->escritas, 'a plain insert, as before' );
		$this->assertStringContainsString( 'anpa_colab_consultas', $this->db->escritas[0] );
	}
}
