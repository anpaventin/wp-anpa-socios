<?php
/**
 * 1.132.0 (T2): S2 the remaining read-modify-write counters run under the shared
 * lock (limits refuse without it, failures are still recorded); S3 a lock that
 * does not answer on «apply use» is not «no uses left»; S4 dead code is gone.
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
if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ) { return trim( (string) $email ); }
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
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $message, $headers = array() ) {
		$GLOBALS['anpa_1132_mails'][] = $to;
		return true;
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-ip.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-hub-page.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-page.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-publicacion.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-area-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-verificacion-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-acceso.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-cambio-email.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-banking-key.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-rest.php';

/** $wpdb that answers GET_LOCK as told (0 for the counter keys in $negados) and records writes. */
final class ANPA_Socios_Endurecemento1132_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	/** @var array<int,string> Counter keys whose lock is not obtained. */
	public $negados = array();
	/** @var array<int,string> Counter keys whose lock was asked for. */
	public $pedidos = array();
	/** @var array<int,array<string,mixed>> Every update(). */
	public $updates = array();
	/** @var array<int,string> Every query() write. */
	public $escritas = array();
	public $insert_id = 0;
	/** @var int What query() answers (0 = the insert added no row). */
	public $filas = 1;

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
		if ( 1 === preg_match( "/GET_LOCK\( 'anpa_lim_([0-9a-f]{32})'/", (string) $q, $m ) ) {
			$this->pedidos[] = $m[1];
			foreach ( $this->negados as $chave ) {
				if ( md5( $chave ) === $m[1] ) {
					return 0;
				}
			}
			return 1;
		}
		return 1;
	}

	public function get_row( $q, $output = null ) {
		if ( false !== strpos( $q, 'anpa_colab_ofertas' ) ) {
			return array( 'valida_dende' => '2000-01-01', 'valida_ata' => '2999-12-31', 'usos_familia' => 1, 'usos_periodo' => '' );
		}
		return null;
	}

	public function update( $table, $data, $where, $f = null, $fw = null ) {
		$this->updates[] = array( $table, $data, $where );
		return 1;
	}

	public function insert( $table, $data, $format = null ) {
		return 1;
	}

	public function query( $q ) {
		$this->escritas[] = (string) $q;
		if ( 0 === strpos( ltrim( (string) $q ), 'INSERT' ) ) {
			$this->insert_id = 99;
		}
		return $this->filas;
	}
}

final class Test_ANPA_Socios_Endurecemento_1132 extends TestCase {

	const SOCIA = 'familia@example.com';

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Socios_Endurecemento1132_Wpdb */
	private $db;
	/** @var array<string,mixed> */
	private $server_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes                = $GLOBALS['wpdb'] ?? null;
		$this->server_antes              = $_SERVER;
		$this->db                        = new ANPA_Socios_Endurecemento1132_Wpdb();
		$GLOBALS['wpdb']                 = $this->db;
		$GLOBALS['anpa_test_transients'] = array();
		$GLOBALS['anpa_1132_mails']      = array();
		$_SERVER['REMOTE_ADDR']          = '203.0.113.9';
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		$_SERVER         = $this->server_antes;
		unset( $GLOBALS['anpa_test_transients'], $GLOBALS['anpa_1132_mails'] );
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	// ── S2: email change, send counter (limit: refuses without the lock) ──

	public function test_s2_email_change_send_counter_refuses_without_the_lock_and_counts_nothing(): void {
		$this->db->negados = array( 'anpa_cambio_email_n_5' );
		$r                 = ANPA_Socios_Cambio_Email::solicitar_codigo( 5, 'novo@example.com' );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_area_rate_limited', $r->get_error_code() );
		$this->assertSame( 429, $r->get_error_data()['status'] );
		$this->assertSame( array(), $GLOBALS['anpa_test_transients'], 'nothing counted, no pending change stored' );
		$this->assertSame( array(), $GLOBALS['anpa_1132_mails'], 'no mail' );
	}

	public function test_s2_email_change_with_the_lock_still_counts_and_still_stops_at_the_limit(): void {
		$this->assertTrue( ANPA_Socios_Cambio_Email::solicitar_codigo( 5, 'novo@example.com' ) );
		$this->assertSame( 1, $GLOBALS['anpa_test_transients']['anpa_cambio_email_n_5'] );
		$GLOBALS['anpa_test_transients']['anpa_cambio_email_n_5'] = ANPA_Socios_Cambio_Email::CODIGO_ENVIOS_HORA;
		$r = ANPA_Socios_Cambio_Email::solicitar_codigo( 5, 'novo@example.com' );
		$this->assertSame( 'anpa_area_rate_limited', $r->get_error_code() );
		$this->assertSame( ANPA_Socios_Cambio_Email::CODIGO_ENVIOS_HORA, $GLOBALS['anpa_test_transients']['anpa_cambio_email_n_5'] );
	}

	// ── S2: reactivation cooldown (limit: nothing changes without the lock) ──

	private function reactivar(): WP_REST_Response {
		$token = str_repeat( 'a', 43 );
		set_transient( ANPA_Socios_Area_Session::chave_token_fase1( $token ), self::SOCIA, 600 );
		$r         = new WP_REST_Request();
		$r->params = array( 'email' => self::SOCIA, 'token' => $token, 'website' => '', '_ts' => time() - 30 );
		return ANPA_Socios_Area_REST::handle_reactivar( $r );
	}

	public function test_s2_the_reactivation_cooldown_refuses_without_the_lock_and_changes_nothing(): void {
		$this->db->negados = array( 'anpa_reactivar_cd_' . md5( self::SOCIA ) );
		$r                 = $this->reactivar();
		$this->assertTrue( $r->get_data()['success'], 'same generic answer' );
		$this->assertSame( array(), $this->db->updates, 'the member is not flipped' );
		$this->assertArrayNotHasKey( 'anpa_reactivar_cd_' . md5( self::SOCIA ), $GLOBALS['anpa_test_transients'] );
		$this->assertSame( array(), $GLOBALS['anpa_1132_mails'], 'the junta is not notified' );
	}

	public function test_s2_the_reactivation_with_the_lock_changes_once_and_sets_the_cooldown(): void {
		$this->reactivar();
		$this->assertCount( 1, $this->db->updates );
		$this->assertSame( 1, $GLOBALS['anpa_test_transients']['anpa_reactivar_cd_' . md5( self::SOCIA )] );
		$this->reactivar();
		$this->assertCount( 1, $this->db->updates, 'inside the cooldown nothing changes again' );
	}

	// ── S2: banking-key attempts (failure: still counted without the lock) ──

	public function test_s2_a_wrong_passphrase_is_counted_even_when_the_lock_is_not_obtained(): void {
		$this->db->negados = array( ANPA_Socios_Banking_Key::PASSPHRASE_SITE_KEY );
		ANPA_Socios_Banking_Key::passphrase_failed( 'd@example.com' );
		$this->assertSame( 1, $GLOBALS['anpa_test_transients'][ ANPA_Socios_Banking_Key::passphrase_lock_key( 'd@example.com' ) ] );
		$this->assertSame( 1, $GLOBALS['anpa_test_transients'][ ANPA_Socios_Banking_Key::PASSPHRASE_SITE_KEY ] );
		$this->assertContains( md5( ANPA_Socios_Banking_Key::PASSPHRASE_SITE_KEY ), $this->db->pedidos, 'the lock was asked for' );
	}

	public function test_s2_the_passphrase_limit_check_refuses_at_the_limit_whatever_the_lock(): void {
		$this->db->negados = array( ANPA_Socios_Banking_Key::PASSPHRASE_SITE_KEY );
		for ( $i = 0; $i < ANPA_Socios_Banking_Key::PASSPHRASE_MAX_FAILS; $i++ ) {
			ANPA_Socios_Banking_Key::passphrase_failed( 'd@example.com' );
		}
		$this->assertTrue( ANPA_Socios_Banking_Key::passphrase_locked( 'd@example.com' ), 'blocked after the fifth wrong passphrase' );
		$this->assertFalse( ANPA_Socios_Banking_Key::passphrase_locked( 'otro@example.com' ) );
		ANPA_Socios_Banking_Key::passphrase_succeeded( 'd@example.com' );
		$this->assertFalse( ANPA_Socios_Banking_Key::passphrase_locked( 'd@example.com' ), 'a right passphrase still clears it' );
	}

	// ── S3: the lock did not answer on «apply use» ──

	public function test_s3_aplicar_uso_without_the_lock_says_try_again_not_no_uses_left(): void {
		$this->db->negados = array( 'anpa_colab_uso_5_3' );
		$r                 = ANPA_Socios_Colab_Service::aplicar_uso( 7, 3, 5 );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_colab_ocupado', $r->get_error_code() );
		$this->assertSame( 503, $r->get_error_data()['status'] );
		$this->assertSame( 'Non se puido rexistrar agora. Téntao de novo nun momento.', $r->get_error_message() );
		$this->assertSame( array(), $this->db->escritas, 'no use row written' );
	}

	public function test_s3_the_real_no_uses_left_keeps_its_message_and_a_use_is_still_registered(): void {
		$this->assertSame( 99, ANPA_Socios_Colab_Service::aplicar_uso( 7, 3, 5 ) );
		$this->db->filas = 0;
		$r               = ANPA_Socios_Colab_Service::aplicar_uso( 7, 3, 5 );
		$this->assertSame( 'anpa_colab_sen_usos', $r->get_error_code() );
		$this->assertSame( 409, $r->get_error_data()['status'] );
		$this->assertSame( 'Esta familia xa non ten usos desta oferta.', $r->get_error_message() );
	}

	// ── S4: dead code is gone ──

	public function test_s4_the_unreachable_mail_error_branch_is_gone(): void {
		$this->assertStringNotContainsString( "'erro_correo' ===", $this->src( 'includes/class-anpa-socios-rest.php' ) );
		$this->assertStringNotContainsString( 'anpa_socios_mail_error', $this->src( 'includes/class-anpa-socios-rest.php' ) );
	}

	public function test_s4_the_deprecated_functions_without_callers_are_gone(): void {
		$this->assertFalse( method_exists( 'ANPA_Socios_Area_REST', 'get_area_token' ) );
		$this->assertFalse( method_exists( 'ANPA_Socios_Area_REST', 'delete_session_by_id' ) );
		$this->assertFalse( method_exists( 'ANPA_Socios_Colab_Page', 'url_verificar' ) );
		$this->assertFalse( method_exists( 'ANPA_Socios_Colab_Publicacion', 'sempre' ) );
	}

	public function test_s4_the_functions_that_replaced_them_stay(): void {
		$this->assertTrue( method_exists( 'ANPA_Socios_Area_REST', 'delete_session_row' ) );
		$this->assertTrue( method_exists( 'ANPA_Socios_Area_REST', 'get_session_token' ) );
		$this->assertTrue( method_exists( 'ANPA_Socios_Colab_Page', 'url_caixa' ) );
	}
}
