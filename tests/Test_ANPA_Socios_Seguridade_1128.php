<?php
/**
 * 1.128.0 security hardening (T2): S2 hashed phase-1 token, S3 collaborators
 * `entrar` lockout per address, S4 collaborators `solicitar-codigo` without
 * enumeration, S6 mail sender headers, S7 `init` migration only for admin /
 * cron / WP-CLI, S8 member-area limits by normalised IP and a valid session
 * restore not counting, S14 the warning notice rule in the base stylesheet.
 * (S5, the logo download, is in Test_ANPA_Socios_Colab_Logos_Url.)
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
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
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
if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $v ) {
		return is_string( $v ) ? stripslashes( $v ) : $v;
	}
}
if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( $scheme = 'auth' ) {
		return 'sal-de-proba-' . $scheme;
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $ts = null ) {
		return gmdate( $format, null === $ts ? time() : (int) $ts );
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'remove_action' ) ) {
	function remove_action() {}
}
if ( ! function_exists( 'wp_mail' ) ) {
	/** Same recording stub as Test_ANPA_Socios_Plantillas_Paso3 (whichever file loads first defines it). */
	function wp_mail( $to, $subject, $message, $headers = array() ) {
		$p = new ReflectionProperty( 'ANPA_Socios_Email', 'texto_alternativo' );
		if ( PHP_VERSION_ID < 80100 ) {
			$p->setAccessible( true );
		}
		$GLOBALS['anpa_paso3_mails'][] = array(
			'to'      => $to,
			'subject' => $subject,
			'message' => $message,
			'headers' => (array) $headers,
			'altbody' => (bool) $p->getValue(),
		);
		return true;
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-ip.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-area-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-verificacion-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-rest.php';

/** In-memory $wpdb for the collaborators' codes, the shop, the member and the sessions. */
final class ANPA_Socios_Seg1128_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $insert_id  = 0;
	/** @var array<int,array<string,mixed>> */
	public $codigos = array();
	/** @var array<string,array<string,mixed>> Shops by address. */
	public $comercios = array();
	/** @var array<string,array<string,mixed>> Members by address. */
	public $socios = array();
	/** @var array<string,array<string,mixed>> Area sessions by token digest. */
	public $sesions = array();
	/** @var array<int,array<string,mixed>> Rows inserted in the session tables. */
	public $sesions_novas = array();
	private $seq = 0;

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

	private function email( string $q ): string {
		return preg_match( "/email = '((?:[^'\\\\]|\\\\.)*)'/", $q, $m ) ? stripslashes( $m[1] ) : '';
	}

	public function get_row( $q, $output = null ) {
		if ( false !== strpos( $q, 'anpa_colab_comercios' ) ) {
			return $this->comercios[ $this->email( $q ) ] ?? null;
		}
		if ( false !== strpos( $q, 'anpa_colab_codigos' ) ) {
			$e = $this->email( $q );
			foreach ( array_reverse( $this->codigos, true ) as $r ) {
				if ( $r['email'] === $e && 0 === (int) $r['usado'] ) {
					return $r;
				}
			}
			return null;
		}
		if ( false !== strpos( $q, 'anpa_area_sessions' ) ) {
			return $this->sesions[ (string) preg_replace( "/^.*token_digest = '([0-9a-f]+)'.*$/s", '$1', $q ) ] ?? null;
		}
		if ( false !== strpos( $q, 'anpa_socios' ) ) {
			return $this->socios[ $this->email( $q ) ] ?? null;
		}
		return null;
	}

	public function get_var( $q ) {
		// 1.130.0: the shared limiter fails closed unless GET_LOCK returns 1.
		if ( false !== strpos( (string) $q, 'GET_LOCK' ) ) {
			return 1;
		}
		if ( false !== strpos( $q, 'COUNT(*)' ) && false !== strpos( $q, 'anpa_colab_codigos' ) ) {
			$e = $this->email( $q );
			$n = 0;
			foreach ( $this->codigos as $r ) {
				if ( $r['email'] === $e && (int) $r['creado_ts'] >= time() - 3600 ) {
					++$n;
				}
			}
			return $n;
		}
		return null;
	}

	public function query( $q ) {
		if ( 1 === preg_match( '/SET usado = 1 WHERE email = /', $q ) ) {
			$e = $this->email( $q );
			foreach ( $this->codigos as $k => $r ) {
				if ( $r['email'] === $e ) {
					$this->codigos[ $k ]['usado'] = 1;
				}
			}
			return 1;
		}
		if ( 1 === preg_match( '/SET intentos = intentos \+ 1 WHERE id = (\d+) AND usado = 0 AND intentos < (\d+)/', $q, $m ) ) {
			$k = (int) $m[1];
			if ( isset( $this->codigos[ $k ] ) && 0 === (int) $this->codigos[ $k ]['usado'] && (int) $this->codigos[ $k ]['intentos'] < (int) $m[2] ) {
				++$this->codigos[ $k ]['intentos'];
				return 1;
			}
			return 0;
		}
		if ( 1 === preg_match( '/SET usado = 1 WHERE id = (\d+) AND usado = 0/', $q, $m ) ) {
			$k = (int) $m[1];
			if ( isset( $this->codigos[ $k ] ) && 0 === (int) $this->codigos[ $k ]['usado'] ) {
				$this->codigos[ $k ]['usado'] = 1;
				return 1;
			}
			return 0;
		}
		if ( false !== strpos( $q, 'usage_count = usage_count + 1' ) ) {
			return 1;
		}
		return 1;
	}

	public function insert( $table, $data, $format = null ) {
		if ( false !== strpos( (string) $table, 'anpa_colab_codigos' ) ) {
			$data['id']           = ++$this->seq;
			$this->insert_id      = $data['id'];
			$this->codigos[ $data['id'] ] = $data;
			return 1;
		}
		$this->sesions_novas[] = array( 'table' => $table, 'data' => $data );
		return 1;
	}

	public function delete( $table, $where, $format = null ) {
		return 1;
	}

	/** Stored (still unused) codes of an address. */
	public function activos( string $email ): array {
		return array_values( array_filter( $this->codigos, static fn( $r ) => $r['email'] === $email && 0 === (int) $r['usado'] ) );
	}
}

final class Test_ANPA_Socios_Seguridade_1128 extends TestCase {

	const LOJA = 'loja@example.com';

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Socios_Seg1128_Wpdb */
	private $db;
	/** @var array<string,mixed> */
	private $server_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes   = $GLOBALS['wpdb'] ?? null;
		$this->server_antes = $_SERVER;
		$this->db           = new ANPA_Socios_Seg1128_Wpdb();
		$GLOBALS['wpdb']    = $this->db;
		$GLOBALS['anpa_test_transients'] = array();
		$GLOBALS['anpa_paso3_mails']     = array();
		$_SERVER['REMOTE_ADDR']          = '203.0.113.9';
		$_SERVER['HTTP_USER_AGENT']      = 'PHPUnit';
		update_option( ANPA_Socios_Colab_DB::OPTION_ACTIVO, '1' );
		update_option( ANPA_Socios_Colab_DB::VERSION_OPTION, ANPA_Socios_Colab_DB::DB_VERSION );
		$this->db->comercios[ self::LOJA ] = array(
			'id' => 7, 'nome' => 'Bar Sol', 'email' => self::LOJA, 'responsable' => '', 'telefono' => '', 'url_web' => '',
			'enderezo' => '', 'descricion' => '', 'estado' => 'activo', 'colabora_ata' => '',
		);
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		$_SERVER         = $this->server_antes;
		delete_option( ANPA_Socios_Colab_DB::OPTION_ACTIVO );
		delete_option( ANPA_Socios_Colab_DB::VERSION_OPTION );
		delete_option( ANPA_Socios_Config::OPTION_ASSOCIATION );
		delete_option( ANPA_Socios_Config::OPTION );
		unset( $GLOBALS['anpa_test_transients'], $GLOBALS['anpa_paso3_mails'] );
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function priv( string $class, string $fn ): ReflectionMethod {
		$m = new ReflectionMethod( $class, $fn );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}
		return $m;
	}

	private function peticion( array $params, array $headers = array() ): WP_REST_Request {
		$r          = new WP_REST_Request();
		$r->params  = $params;
		$r->headers = array_change_key_case( $headers, CASE_LOWER );
		return $r;
	}

	private function cola_de_codigos(): array {
		$p = new ReflectionProperty( 'ANPA_Socios_Colab_REST', 'cola_codigos' );
		if ( PHP_VERSION_ID < 80100 ) {
			$p->setAccessible( true );
		}
		return $p->getValue();
	}

	private function pedir_codigo( string $email ): WP_REST_Response {
		$r = ANPA_Socios_Colab_REST::handle_solicitar_codigo( $this->peticion( array( 'email' => $email, '_ts' => time() - 30, 'website' => '' ) ) );
		$this->assertInstanceOf( WP_REST_Response::class, $r );
		return $r;
	}

	private function entrar( string $email, string $codigo ) {
		return ANPA_Socios_Colab_REST::handle_entrar( $this->peticion( array( 'email' => $email, 'codigo' => $codigo ) ) );
	}

	/** A live code «123456» for the shop (as emitted by solicitar-codigo). */
	private function codigo_vivo( string $email = self::LOJA ): void {
		$this->db->insert( 'wp_anpa_colab_codigos', array(
			'email' => $email, 'codigo_hash' => ANPA_Socios_Codigo_Generator::hash_code( '123456' ), 'expira_ts' => time() + 600,
			'intentos' => 0, 'usado' => 0, 'ip' => '203.0.113.9', 'creado_ts' => time(),
		) );
	}

	// ── S2: the phase-1 token is stored under a digest ────────────────

	public function test_s2_phase1_token_is_stored_under_a_digest_not_the_raw_token(): void {
		$chave = ANPA_Socios_Area_Session::chave_token_fase1( 'abc123' );
		$this->assertSame( 1, preg_match( '/^anpa_token_[0-9a-f]{64}$/', $chave ) );
		$this->assertStringNotContainsString( 'abc123', $chave, 'the raw token is not in the transient name' );
		$this->assertSame( $chave, ANPA_Socios_Area_Session::chave_token_fase1( 'abc123' ), 'deterministic' );
		$this->assertNotSame( $chave, ANPA_Socios_Area_Session::chave_token_fase1( 'abc124' ) );
		$this->assertNotSame( $chave, ANPA_Socios_Area_Session::chave_token_fase1( 'abc123', 'outra-chave' ), 'keyed digest' );

		// Single use, 30 min: an old transient named with the raw token no longer opens anything.
		$token_do_correo = $this->priv( 'ANPA_Socios_Area_REST', 'token_do_correo' );
		$GLOBALS['anpa_test_transients']['anpa_token_abc123'] = 'ex@example.com';
		$this->assertFalse( $token_do_correo->invoke( null, 'abc123', 'ex@example.com' ), 'the raw key is not read any more' );
		$this->assertArrayHasKey( 'anpa_token_abc123', $GLOBALS['anpa_test_transients'], 'a refused token is left alone' );
		$GLOBALS['anpa_test_transients'][ $chave ] = 'ex@example.com';
		$this->assertTrue( $token_do_correo->invoke( null, 'abc123', 'ex@example.com' ) );
		$this->assertArrayNotHasKey( $chave, $GLOBALS['anpa_test_transients'], 'consumed' );
		$this->assertFalse( $token_do_correo->invoke( null, 'abc123', 'ex@example.com' ), 'single use' );

		// Every writer and reader goes through the helper: no raw key is built anywhere.
		foreach ( glob( dirname( __DIR__ ) . '/includes/class-anpa-socios-*.php' ) as $f ) {
			$this->assertStringNotContainsString( "'anpa_token_' .", (string) file_get_contents( $f ), basename( $f ) );
		}
		$this->assertStringContainsString( "set_transient( ANPA_Socios_Area_Session::chave_token_fase1( \$token ), \$email, 30 * MINUTE_IN_SECONDS );", $this->src( 'includes/class-anpa-socios-verificacion-rest.php' ) );
	}

	public function test_s2_session_creation_reads_the_token_by_its_digest(): void {
		$this->db->socios['ex@example.com'] = array( 'id' => 1, 'email' => 'ex@example.com', 'nome' => 'Ex', 'apelidos' => '', 'nif' => '', 'telefono' => '', 'estado' => 'activo', 'rol' => 'socio', 'familia_id' => 1, 'rol_familia' => '', 'baixa_estado' => '', 'baixa_solicitada_en' => '', 'creado_en' => '', 'actualizado_en' => '' );
		$GLOBALS['anpa_test_transients']['anpa_token_tok-cru'] = 'ex@example.com';
		$r = ANPA_Socios_Area_REST::handle_create_session( $this->peticion( array( 'token' => 'tok-cru' ) ) );
		$this->assertInstanceOf( WP_Error::class, $r, 'a raw-named transient opens no session' );
		$this->assertSame( 401, $r->get_error_data()['status'] );
		$this->assertSame( array(), $this->db->sesions_novas );

		$GLOBALS['anpa_test_transients'][ ANPA_Socios_Area_Session::chave_token_fase1( 'tok-bo' ) ] = 'ex@example.com';
		$r = ANPA_Socios_Area_REST::handle_create_session( $this->peticion( array( 'token' => 'tok-bo' ) ) );
		$this->assertInstanceOf( WP_REST_Response::class, $r );
		$this->assertSame( 200, $r->get_status() );
		$this->assertCount( 1, $this->db->sesions_novas );
		$this->assertArrayNotHasKey( ANPA_Socios_Area_Session::chave_token_fase1( 'tok-bo' ), $GLOBALS['anpa_test_transients'], 'single use' );
	}

	// ── S3: collaborators `entrar` lockout per address ────────────────

	public function test_s3_entrar_locks_the_address_after_too_many_wrong_codes(): void {
		$this->codigo_vivo();
		$erro = null;
		for ( $i = 0; $i < ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_MAX; $i++ ) {
			$erro = $this->entrar( self::LOJA, '000000' );
			$this->assertInstanceOf( WP_Error::class, $erro );
			$this->assertSame( 'anpa_colab_codigo', $erro->get_error_code(), 'wrong code #' . ( $i + 1 ) );
			$this->assertSame( 400, $erro->get_error_data()['status'] );
			$_SERVER['REMOTE_ADDR'] = '203.0.113.' . ( 10 + $i ); // Another IP each time: only the address counts.
		}
		$antes = $this->db->codigos;

		// Locked: even the RIGHT code is refused, with the limit answer, and nothing moves.
		$r = $this->entrar( self::LOJA, '123456' );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_colab_limite', $r->get_error_code() );
		$this->assertSame( 429, $r->get_error_data()['status'] );
		$this->assertSame( 'Demasiados intentos. Téntao de novo máis tarde.', $r->get_error_message() );
		$this->assertSame( $antes, $this->db->codigos, 'the code row is untouched by a refused attempt' );
		$this->assertSame( array(), $this->db->sesions_novas, 'no session was issued' );
		$this->assertFalse( ANPA_Socios_Verificacion_REST::bloqueado( self::LOJA ), 'the members\' own counter is a different one' );
	}

	public function test_s3_a_right_code_before_the_limit_opens_the_session_and_clears_the_count(): void {
		$this->codigo_vivo();
		$this->assertSame( 'anpa_colab_codigo', $this->entrar( self::LOJA, '000000' )->get_error_code() );
		$this->assertSame( 'anpa_colab_codigo', $this->entrar( self::LOJA, '000001' )->get_error_code() );
		$this->assertNotEmpty( array_filter( array_keys( $GLOBALS['anpa_test_transients'] ), static fn( $k ) => 0 === strpos( (string) $k, 'anpa_vcode_fallos_colab_' ) ), 'failures are counted' );

		$r = $this->entrar( self::LOJA, '123456' );
		$this->assertInstanceOf( WP_REST_Response::class, $r );
		$this->assertSame( 200, $r->get_status() );
		$this->assertArrayHasKey( 'session_token', $r->get_data() );
		$this->assertEmpty( array_filter( array_keys( $GLOBALS['anpa_test_transients'] ), static fn( $k ) => 0 === strpos( (string) $k, 'anpa_vcode_fallos_colab_' ) ), 'the count starts again' );
		$this->assertCount( 1, $this->db->sesions_novas );
	}

	public function test_s3_a_failure_on_an_address_without_a_code_counts_too(): void {
		for ( $i = 0; $i < ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_MAX; $i++ ) {
			$this->assertSame( 'anpa_colab_codigo', $this->entrar( 'allea@example.com', '000000' )->get_error_code() );
		}
		$r = $this->entrar( 'allea@example.com', '000000' );
		$this->assertSame( 'anpa_colab_limite', $r->get_error_code(), 'the same behaviour for any address, shop or not' );
	}

	// ── S4: solicitar-codigo does not tell shop from not-shop ─────────

	public function test_s4_same_answer_and_no_mail_work_before_the_answer(): void {
		$loja   = $this->pedir_codigo( self::LOJA );
		$allea  = $this->pedir_codigo( 'allea@example.com' );
		$mal    = ANPA_Socios_Colab_REST::handle_solicitar_codigo( $this->peticion( array( 'email' => 'allea@example.com', '_ts' => time() - 30, 'website' => 'bot' ) ) );
		$this->assertSame( $loja->get_status(), $allea->get_status() );
		$this->assertSame( $loja->get_data(), $allea->get_data(), 'identical body for a shop and a stranger' );
		$this->assertSame( $loja->get_data(), $mal->get_data() );
		$this->assertSame( array( 'success' => true, 'message' => 'Se o correo é dun comercio colaborador, recibirás un código en breve.' ), $loja->get_data() );
		$this->assertSame( 200, $loja->get_status() );

		// The slow step (the mail) is not part of answering: it waits for shutdown.
		$this->assertSame( array(), $GLOBALS['anpa_paso3_mails'], 'no mail sent while answering' );
		$cola = $this->cola_de_codigos();
		$this->assertCount( 1, $cola, 'only the shop\'s code is queued' );
		$this->assertSame( self::LOJA, $cola[0][0] );
		$this->assertCount( 1, $this->db->activos( self::LOJA ), 'the shop has its code stored' );
		$this->assertSame( array(), $this->db->activos( 'allea@example.com' ), 'a stranger leaves no code behind' );

		ANPA_Socios_Colab_REST::baleirar_codigos();
		$this->assertCount( 1, $GLOBALS['anpa_paso3_mails'], 'the mail goes out at shutdown' );
		$this->assertSame( self::LOJA, $GLOBALS['anpa_paso3_mails'][0]['to'] );
		$this->assertSame( array(), $this->cola_de_codigos(), 'the queue is emptied' );
		ANPA_Socios_Colab_REST::baleirar_codigos();
		$this->assertCount( 1, $GLOBALS['anpa_paso3_mails'], 'nothing is sent twice' );
	}

	public function test_s4_a_stranger_cannot_use_up_a_shops_resends_or_its_live_code(): void {
		$this->codigo_vivo();
		$antes = $this->db->codigos;
		for ( $i = 0; $i < 12; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '198.51.100.' . ( 1 + $i );
			$this->pedir_codigo( 'allea@example.com' );
		}
		$this->assertSame( $antes, $this->db->codigos, 'asking for other addresses touches nothing of the shop' );
		$this->assertSame( 0, $this->db->get_var( "SELECT COUNT(*) FROM wp_anpa_colab_codigos WHERE email = 'allea@example.com'" ) );
	}

	public function test_s4_the_per_address_resend_limit_still_holds_with_the_same_answer(): void {
		for ( $i = 0; $i < ANPA_Socios_Colab_REST::CODIGOS_EMAIL_HORA; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '198.51.100.' . ( 1 + $i );
			$this->pedir_codigo( self::LOJA );
		}
		$n = count( $this->db->codigos );
		$r = $this->pedir_codigo( self::LOJA );
		$this->assertSame( $n, count( $this->db->codigos ), 'over the limit nothing more is stored' );
		$this->assertSame( 200, $r->get_status() );
		$this->assertSame( $this->pedir_codigo( 'allea@example.com' )->get_data(), $r->get_data() );
		$this->assertCount( ANPA_Socios_Colab_REST::CODIGOS_EMAIL_HORA, $this->cola_de_codigos() );
		ANPA_Socios_Colab_REST::baleirar_codigos();
	}

	// ── S6: mail sender headers ───────────────────────────────────────

	public function test_s6_sender_headers_have_no_line_breaks_and_a_valid_address(): void {
		$cabeceiras = $this->priv( 'ANPA_Socios_Email', 'notice_headers' );
		update_option( ANPA_Socios_Config::OPTION_ASSOCIATION, "ANPA Sol\r\nBcc: espia@example.com\nX-Y: 1" );
		update_option( ANPA_Socios_Config::OPTION, 'xunta@example.com' );
		$h = $cabeceiras->invoke( null );
		$this->assertCount( 2, $h );
		foreach ( $h as $linea ) {
			$this->assertSame( 0, preg_match( '/[\r\n\x00]/', $linea ), 'one header, one line' );
			$this->assertStringEndsWith( '<xunta@example.com>', $linea );
		}
		$this->assertStringStartsWith( 'From: ANPA Sol Bcc: espia@example.com X-Y: 1 <', $h[0] );
		$this->assertStringStartsWith( 'Reply-To: ', $h[1] );

		// An address that is not one (a CR/LF smuggled in): no From/Reply-To at all.
		update_option( ANPA_Socios_Config::OPTION, "xunta@example.com\r\nBcc: espia@example.com" );
		$this->assertSame( array(), $cabeceiras->invoke( null ) );
		update_option( ANPA_Socios_Config::OPTION, 'non-e-un-correo' );
		$this->assertSame( array(), $cabeceiras->invoke( null ) );
	}

	public function test_s6_a_normal_identity_is_unchanged(): void {
		$cabeceiras = $this->priv( 'ANPA_Socios_Email', 'notice_headers' );
		update_option( ANPA_Socios_Config::OPTION_ASSOCIATION, 'ANPA Ría de Vigo' );
		update_option( ANPA_Socios_Config::OPTION, 'Xunta@Example.com' );
		$this->assertSame( array( 'From: ANPA Ría de Vigo <xunta@example.com>', 'Reply-To: ANPA Ría de Vigo <xunta@example.com>' ), $cabeceiras->invoke( null ) );
	}

	// ── S7: the init migration fallback ───────────────────────────────

	public function test_s7_init_migration_never_runs_for_an_anonymous_visitor(): void {
		$this->assertFalse( ANPA_Socios_DB::pode_migrar_en_init( false, false, false ), 'front end / REST / anonymous ajax' );
		$this->assertTrue( ANPA_Socios_DB::pode_migrar_en_init( false, true, false ), 'an administrator in the admin' );
		$this->assertTrue( ANPA_Socios_DB::pode_migrar_en_init( false, false, true ), 'cron' );
		$this->assertTrue( ANPA_Socios_DB::pode_migrar_en_init( true, false, false ), 'WP-CLI' );

		$p     = $this->src( 'anpa-socios.php' );
		$init  = (int) strpos( $p, "add_action( 'init', static function () {" );
		$tramo = substr( $p, $init, 1500 );
		$cond  = (int) strpos( $tramo, "ANPA_Socios_DB::pode_migrar_en_init( defined( 'WP_CLI' ) && WP_CLI, is_admin() && current_user_can( 'manage_options' ), wp_doing_cron() )" );
		$this->assertGreaterThan( 0, $cond, 'the hook asks first' );
		$this->assertLessThan( (int) strpos( $tramo, 'set_transient( ' ), $cond, 'before it takes the lock' );
		$this->assertLessThan( (int) strpos( $tramo, 'ANPA_Socios_DB::crear_tabelas();' ), $cond );
	}

	// ── S8: member-area limits by normalised IP; a valid restore is free ─

	private function consumir( string $prefijo, int $max, bool $registrar = true ): bool {
		return (bool) $this->priv( 'ANPA_Socios_Area_REST', 'consume_rate_limit' )->invoke( null, $prefijo, $max, 3600, $registrar );
	}

	public function test_s8_ipv6_addresses_of_one_64_share_one_bucket_ipv4_stays_exact(): void {
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::1';
		$this->assertTrue( $this->consumir( 'rl_', 2 ) );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff:ffff:ffff:ffff';
		$this->assertTrue( $this->consumir( 'rl_', 2 ) );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:abcd::9';
		$this->assertFalse( $this->consumir( 'rl_', 2 ), 'third address of the same /64' );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
		$this->assertTrue( $this->consumir( 'rl_', 2 ), 'another /64 has its own bucket' );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		$this->assertTrue( $this->consumir( 'rl4_', 1 ) );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.8';
		$this->assertTrue( $this->consumir( 'rl4_', 1 ), 'IPv4 as is' );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
		$this->assertFalse( $this->consumir( 'rl4_', 1 ) );

		$this->assertArrayHasKey( 'rl_' . ANPA_Socios_Ip::chave( '2001:db8:1:2::77' ), $GLOBALS['anpa_test_transients'], 'the key is the shared helper\'s' );
		$this->assertArrayHasKey( 'rl4_' . ANPA_Socios_Ip::chave( '203.0.113.7' ), $GLOBALS['anpa_test_transients'] );
	}

	/** A valid area session for a member (token «bo»), as the database would hold it. */
	private function sesion_valida(): void {
		$key = 'sal-de-proba-auth';
		$this->db->socios['ex@example.com'] = array( 'id' => 1, 'email' => 'ex@example.com', 'nome' => 'Ex', 'apelidos' => '', 'nif' => '', 'telefono' => '', 'estado' => 'activo', 'rol' => 'socio', 'familia_id' => 1, 'rol_familia' => '', 'baixa_estado' => '', 'baixa_solicitada_en' => '', 'creado_en' => '', 'actualizado_en' => '' );
		$this->db->sesions[ ANPA_Socios_Area_Session::digest( 'bo', $key ) ] = array(
			'id' => 5, 'token_digest' => ANPA_Socios_Area_Session::digest( 'bo', $key ), 'email' => 'ex@example.com',
			'ua_hash' => ANPA_Socios_Area_Session::ua_hash( 'PHPUnit', $key ), 'usage_count' => 0, 'max_uses' => 100,
			'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 3600 ),
			'created_at' => gmdate( 'Y-m-d H:i:s', time() - 60 ), // 1.130.0: a member row without its issue time is refused.
		);
	}

	private function limites_gardados(): array {
		return array_filter( array_keys( $GLOBALS['anpa_test_transients'] ), static fn( $k ) => 0 === strpos( (string) $k, 'anpa_area_' ) );
	}

	public function test_s8_a_valid_session_restore_never_counts_against_the_limit(): void {
		$this->sesion_valida();
		for ( $i = 0; $i < 80; $i++ ) {
			$r = ANPA_Socios_Area_REST::permission_area_session_status( $this->peticion( array(), array( 'X-Anpa-Area-Token' => 'bo' ) ) );
			$this->assertTrue( $r, 'reload #' . ( $i + 1 ) );
		}
		$this->assertSame( array(), $this->limites_gardados(), 'a valid restore leaves no counter at all' );
	}

	public function test_s8_only_invalid_tokens_count_and_they_lock_the_network_out(): void {
		$this->sesion_valida();
		for ( $i = 0; $i < 60; $i++ ) {
			$r = ANPA_Socios_Area_REST::permission_area_session_status( $this->peticion( array(), array( 'X-Anpa-Area-Token' => 'malo' . $i ) ) );
			$this->assertInstanceOf( WP_Error::class, $r );
			$this->assertSame( 'anpa_area_invalid', $r->get_error_code(), 'invalid #' . ( $i + 1 ) );
			$this->assertSame( 401, $r->get_error_data()['status'] );
		}
		$chave = 'anpa_area_me_rl_' . ANPA_Socios_Ip::chave( '203.0.113.9' );
		$this->assertCount( 60, $GLOBALS['anpa_test_transients'][ $chave ] );

		$r = ANPA_Socios_Area_REST::permission_area_session_status( $this->peticion( array(), array( 'X-Anpa-Area-Token' => 'bo' ) ) );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_area_rate_limited', $r->get_error_code(), 'blocked by what the invalid ones added' );
		$this->assertSame( 429, $r->get_error_data()['status'] );
		$this->assertCount( 60, $GLOBALS['anpa_test_transients'][ $chave ], 'a refused request adds nothing' );
	}

	public function test_s8_the_other_area_routes_keep_counting_every_request(): void {
		$this->sesion_valida();
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertTrue( ANPA_Socios_Area_REST::permission_area_session( $this->peticion( array(), array( 'X-Anpa-Area-Token' => 'bo' ) ) ) );
		}
		$this->assertCount( 3, $GLOBALS['anpa_test_transients'][ 'anpa_area_me_rl_' . ANPA_Socios_Ip::chave( '203.0.113.9' ) ] );
	}

	public function test_s8_session_creation_counts_only_tokens_that_do_not_open_a_session(): void {
		$this->sesion_valida();
		for ( $i = 0; $i < 14; $i++ ) {
			$GLOBALS['anpa_test_transients'][ ANPA_Socios_Area_Session::chave_token_fase1( 'tok' . $i ) ] = 'ex@example.com';
			$r = ANPA_Socios_Area_REST::handle_create_session( $this->peticion( array( 'token' => 'tok' . $i ) ) );
			$this->assertInstanceOf( WP_REST_Response::class, $r, 'family #' . ( $i + 1 ) . ' behind the same IP' );
		}
		$this->assertCount( 14, $this->db->sesions_novas );
		$this->assertSame( array(), $this->limites_gardados(), 'valid logins leave no counter' );

		for ( $i = 0; $i < 10; $i++ ) {
			$r = ANPA_Socios_Area_REST::handle_create_session( $this->peticion( array( 'token' => 'falso' . $i ) ) );
			$this->assertSame( 401, $r->get_error_data()['status'] );
		}
		$r = ANPA_Socios_Area_REST::handle_create_session( $this->peticion( array( 'token' => 'falso-outro' ) ) );
		$this->assertSame( 'anpa_area_rate_limited', $r->get_error_code(), 'ten invalid tokens an hour, then the limit' );
		$this->assertSame( 429, $r->get_error_data()['status'] );
		$this->assertCount( 14, $this->db->sesions_novas, 'nothing was issued meanwhile' );
	}

	// ── S14: the warning notice rule in the base stylesheet ───────────

	public function test_s14_the_warning_notice_rule_is_in_the_base_stylesheet_only(): void {
		$base = $this->src( 'assets/css/anpa-base.css' );
		$area = $this->src( 'assets/css/area.css' );
		$this->assertStringContainsString( "#anpa-area .anpa-area-notice[data-type=\"warning\"],\n#anpa-area .anpa-area-baixa-status {\n\tborder-color: var(--anpa-warning-border);\n\tbackground: var(--anpa-warning-bg);\n\tcolor: var(--anpa-warning-text);\n}", $base );
		$this->assertStringNotContainsString( 'data-type="warning"', $area, 'moved, not copied' );
		$this->assertSame( 1, substr_count( $base, 'data-type="warning"' ) );
	}
}
