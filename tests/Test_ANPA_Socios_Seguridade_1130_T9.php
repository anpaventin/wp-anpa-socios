<?php
/**
 * 1.130.0 (T9 b, d): the login-code mails go out after the answer (member and company),
 * the company code request has a per-IP cap, and a successful magic link does not use
 * up the per-IP budget of the code check (only failed attempts do).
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
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
}
if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( $scheme = 'auth' ) { return 'sal-de-proba-' . $scheme; }
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $ts = null ) { return gmdate( $format, null === $ts ? time() : (int) $ts ); }
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'remove_action' ) ) {
	function remove_action() {}
}
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $message, $headers = array() ) {
		$p = new ReflectionProperty( 'ANPA_Socios_Email', 'texto_alternativo' );
		if ( PHP_VERSION_ID < 80100 ) {
			$p->setAccessible( true );
		}
		$GLOBALS['anpa_paso3_mails'][] = array( 'to' => $to, 'subject' => $subject, 'message' => $message, 'headers' => (array) $headers, 'altbody' => (bool) $p->getValue() );
		return true;
	}
}

foreach ( array(
	'lib/class-anpa-socios-ip.php', 'lib/class-anpa-socios-colab.php', 'class-anpa-socios-colab-db.php', 'class-anpa-socios-colab-service.php',
	'class-anpa-socios-hub-page.php', 'class-anpa-socios-colab-page.php', 'class-anpa-socios-area-rest.php', 'class-anpa-socios-verificacion-rest.php',
	'class-anpa-socios-colab-rest.php', 'class-anpa-socios-colab-plantillas.php', 'class-anpa-socios-acceso.php', 'class-anpa-socios-cambio-email.php', 'class-anpa-socios-empresa-rest.php',
) as $anpa_f ) {
	require_once dirname( __DIR__ ) . '/includes/' . $anpa_f;
}
require_once __DIR__ . '/fixtures/class-anpa-test-enlace-wpdb-1129.php';

final class Test_ANPA_Socios_Seguridade_1130_T9 extends TestCase {

	const PAXINA = 'https://exemplo.test/socios/';
	const SOCIA  = 'familia@example.com';
	const EMPRES = 'empresa@example.com';
	const IP     = '203.0.113.9';

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Socios_Enlace1129_Wpdb */
	private $db;
	/** @var array */
	private $server_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes   = $GLOBALS['wpdb'] ?? null;
		$this->server_antes = $_SERVER;
		$this->db           = new ANPA_Socios_Enlace1129_Wpdb();
		$GLOBALS['wpdb']    = $this->db;
		$GLOBALS['anpa_test_transients'] = array(
			'anpa_socios_pageurl_' . md5( 'anpa_socios_area' ) => self::PAXINA,
		);
		$GLOBALS['anpa_paso3_mails'] = array();
		$_SERVER['REMOTE_ADDR']      = self::IP;
		$_SERVER['HTTP_USER_AGENT']  = 'Navegador-A';
		delete_option( 'anpa_socios_email_templates' );
		$this->db->socios[ self::SOCIA ]    = array( 'id' => 5, 'email' => self::SOCIA, 'nome' => 'Ana', 'apelidos' => 'Pena', 'nif' => '', 'telefono' => '', 'estado' => 'activo', 'rol' => 'socio', 'familia_id' => 5, 'rol_familia' => 'principal', 'baixa_estado' => 'none', 'baixa_solicitada_en' => '', 'creado_en' => '', 'actualizado_en' => '' );
		$this->db->empresas[ self::EMPRES ] = array( 'id' => 3, 'nome' => 'Empresa SL', 'email' => self::EMPRES, 'responsable' => '', 'telefono' => '', 'url_web' => '', 'estado' => 'activo' );
		// The queue is static: start every test with it empty.
		ANPA_Socios_Acceso::baleirar_codigos();
		$GLOBALS['anpa_paso3_mails'] = array();
	}

	protected function tearDown(): void {
		ANPA_Socios_Acceso::baleirar_codigos();
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		$_SERVER         = $this->server_antes;
		delete_option( 'anpa_socios_email_templates' );
		unset( $GLOBALS['anpa_test_transients'], $GLOBALS['anpa_paso3_mails'] );
		parent::tearDown();
	}

	private function peticion( array $params ): WP_REST_Request {
		$r         = new WP_REST_Request();
		$r->params = $params;
		return $r;
	}

	private function pedir_empresa( string $email ) {
		return ANPA_Socios_Empresa_REST::handle_solicitar_codigo( $this->peticion( array( 'email' => $email, '_ts' => time() - 30, 'website' => '' ) ) );
	}

	private function token_do_correo(): string {
		$m = $GLOBALS['anpa_paso3_mails'];
		$m = end( $m ) ?: array( 'message' => '' );
		return 1 === preg_match( '/#anpa_enlace=([A-Za-z0-9_-]{43})/', (string) $m['message'], $r ) ? $r[1] : '';
	}

	private function ip_historial(): array {
		$h = $GLOBALS['anpa_test_transients']['anpa_vcode_ip_' . ANPA_Socios_Ip::chave( self::IP )] ?? array();
		return is_array( $h ) ? $h : array();
	}

	// ── b: the mail goes out after the answer ─────────────────────────

	public function test_member_code_mail_is_not_sent_in_the_request_and_goes_out_on_shutdown(): void {
		$this->assertSame( 'enviado', ANPA_Socios_Acceso::emitir_codigo( self::SOCIA, self::IP ) );
		$this->assertSame( array(), $GLOBALS['anpa_paso3_mails'], 'no mail while answering' );
		$this->assertSame( 1, $this->db->vivos( 'codigos', self::SOCIA ), 'the code is stored inside the request' );

		ANPA_Socios_Acceso::baleirar_codigos();
		$this->assertCount( 1, $GLOBALS['anpa_paso3_mails'], 'the mail goes out at shutdown' );
		$this->assertSame( self::SOCIA, $GLOBALS['anpa_paso3_mails'][0]['to'] );
		$this->assertSame( 43, strlen( $this->token_do_correo() ), 'the mail carries the magic link' );

		ANPA_Socios_Acceso::baleirar_codigos();
		$this->assertCount( 1, $GLOBALS['anpa_paso3_mails'], 'nothing is sent twice' );
	}

	public function test_member_path_and_unconfirmed_second_parent_path_give_the_same_answer_and_no_mail_in_the_request(): void {
		// The unconfirmed-P2 path used to return before any mail work; now the real path does no mail work either.
		$real = ANPA_Socios_Acceso::emitir_codigo( self::SOCIA, self::IP );
		$this->db->socios['p2@example.com'] = array_merge( $this->db->socios[ self::SOCIA ], array( 'id' => 6, 'email' => 'p2@example.com', 'rol_familia' => 'secundario', 'email_sen_confirmar' => 1 ) );
		$p2   = ANPA_Socios_Acceso::emitir_codigo( 'p2@example.com', self::IP );
		$this->assertSame( 'enviado', $real );
		$this->assertSame( $real, $p2, 'the same answer on both paths' );
		$this->assertSame( array(), $GLOBALS['anpa_paso3_mails'], 'neither request sent a mail' );
		ANPA_Socios_Acceso::baleirar_codigos();
		$this->assertCount( 1, $GLOBALS['anpa_paso3_mails'], 'only the real path mails, after the answer' );
		$this->assertSame( self::SOCIA, $GLOBALS['anpa_paso3_mails'][0]['to'] );
	}

	public function test_company_code_mail_is_not_sent_in_the_request_and_goes_out_on_shutdown(): void {
		$real = $this->pedir_empresa( self::EMPRES );
		$fake = $this->pedir_empresa( 'allea@example.com' );
		$this->assertSame( 200, $real->get_status() );
		$this->assertSame( $real->get_status(), $fake->get_status() );
		$this->assertSame( $real->get_data(), $fake->get_data(), 'identical answer for a company and a stranger' );
		$this->assertSame( array( 'success' => true, 'message' => 'Se o email está rexistrado, recibirás un código en breve' ), $real->get_data() );
		$this->assertSame( array(), $GLOBALS['anpa_paso3_mails'], 'no mail while answering: the real path costs what the dummy one does' );
		$this->assertSame( 1, $this->db->vivos( 'codigos', self::EMPRES ), 'the code is stored inside the request' );

		ANPA_Socios_Acceso::baleirar_codigos();
		$this->assertCount( 1, $GLOBALS['anpa_paso3_mails'], 'the mail goes out at shutdown' );
		$this->assertSame( self::EMPRES, $GLOBALS['anpa_paso3_mails'][0]['to'] );
		$this->assertStringContainsString( 'tipo=empresa', html_entity_decode( $GLOBALS['anpa_paso3_mails'][0]['message'] ), 'with the company magic link' );
	}

	public function test_company_code_requests_have_a_per_ip_cap_across_addresses_with_the_same_answer(): void {
		for ( $i = 0; $i < ANPA_Socios_Acceso::CODIGOS_IP_HORA; $i++ ) {
			$this->assertSame( 200, $this->pedir_empresa( 'alleo' . $i . '@example.com' )->get_status() );
		}
		$r = $this->pedir_empresa( self::EMPRES );
		$this->assertSame( 200, $r->get_status(), 'the same generic answer when capped' );
		$this->assertSame( array( 'success' => true, 'message' => 'Se o email está rexistrado, recibirás un código en breve' ), $r->get_data() );
		$this->assertSame( 0, $this->db->vivos( 'codigos', self::EMPRES ), 'no code issued past the cap' );
		ANPA_Socios_Acceso::baleirar_codigos();
		$this->assertSame( array(), $GLOBALS['anpa_paso3_mails'], 'and no mail' );

		$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
		$this->pedir_empresa( self::EMPRES );
		$this->assertSame( 1, $this->db->vivos( 'codigos', self::EMPRES ), 'another IP is not affected' );
	}

	public function test_company_per_ip_cap_is_the_same_counter_as_the_member_code_requests(): void {
		for ( $i = 0; $i < ANPA_Socios_Acceso::CODIGOS_IP_HORA; $i++ ) {
			$this->pedir_empresa( 'alleo' . $i . '@example.com' );
		}
		$this->assertSame( 'limitado', ANPA_Socios_Acceso::emitir_codigo( self::SOCIA, self::IP ), 'one budget per IP for both routes' );
	}

	// ── d: only failed link attempts use the per-IP budget ────────────

	public function test_successful_member_links_do_not_consume_the_ip_limit(): void {
		for ( $i = 0; $i < 25; $i++ ) {
			ANPA_Socios_Acceso::emitir_codigo( self::SOCIA, '198.51.100.' . ( 1 + $i ) );
			ANPA_Socios_Acceso::baleirar_codigos();
			$t = $this->token_do_correo();
			$r = ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) );
			$this->assertInstanceOf( WP_REST_Response::class, $r, 'link #' . $i . ' opens (25 > the 20/h of the code check)' );
		}
		$this->assertSame( array(), $this->ip_historial(), 'a successful link counts nothing' );
	}

	public function test_successful_company_links_do_not_consume_the_ip_limit(): void {
		for ( $i = 0; $i < 22; $i++ ) {
			// Keep the code-request cap (a different counter) out of this test.
			unset( $GLOBALS['anpa_test_transients']['anpa_codigo_ip_' . ANPA_Socios_Ip::chave( self::IP )] );
			$this->pedir_empresa( self::EMPRES );
			ANPA_Socios_Acceso::baleirar_codigos();
			$r = ANPA_Socios_Empresa_REST::handle_enlace( $this->peticion( array( 'token' => $this->token_do_correo() ) ) );
			$this->assertInstanceOf( WP_REST_Response::class, $r, 'link #' . $i );
		}
		$this->assertSame( array(), $this->ip_historial() );
	}

	public function test_failed_link_attempts_consume_the_ip_limit_and_then_the_ip_is_refused(): void {
		for ( $i = 0; $i < 20; $i++ ) {
			$e = ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => str_repeat( 'y', 43 ) ) ) );
			$this->assertSame( 400, $e->get_error_data()['status'], 'attempt #' . $i );
		}
		$this->assertCount( 20, $this->ip_historial(), 'every failed attempt counted once' );
		$e = ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => str_repeat( 'y', 43 ) ) ) );
		$this->assertSame( 429, $e->get_error_data()['status'] );
		$this->assertCount( 20, $this->ip_historial(), 'a refused request is not counted' );
	}

	public function test_a_failed_company_link_counts_too_and_the_code_check_still_counts_every_attempt(): void {
		ANPA_Socios_Empresa_REST::handle_enlace( $this->peticion( array( 'token' => str_repeat( 'y', 43 ) ) ) );
		$this->assertCount( 1, $this->ip_historial() );
		$this->assertTrue( ANPA_Socios_Verificacion_REST::limite_ip_verificacion( self::IP ) );
		$this->assertCount( 2, $this->ip_historial(), 'the plain code check still counts every attempt' );
		$this->assertTrue( ANPA_Socios_Verificacion_REST::limite_ip_verificacion( self::IP, false ) );
		$this->assertCount( 2, $this->ip_historial(), 'check-only mode counts nothing' );
	}

	public function test_a_late_click_on_a_genuine_link_does_not_consume_the_ip_limit(): void {
		ANPA_Socios_Acceso::emitir_codigo( self::SOCIA, '198.51.100.1' );
		ANPA_Socios_Acceso::baleirar_codigos();
		$t = $this->token_do_correo();
		$this->db->query( 'UPDATE wp_anpa_codigos_verificacion SET usado = 1 WHERE id = ' . array_key_last( $this->db->codigos ) . ' AND usado = 0' );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertSame( array(), $this->ip_historial() );
	}
}
