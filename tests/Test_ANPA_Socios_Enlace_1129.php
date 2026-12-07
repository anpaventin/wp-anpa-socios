<?php
/**
 * 1.129.0: the magic link of the login emails (members, companies, shops) and of
 * the email-change mail. Link and code are ONE record; only a POST uses it.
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

final class Test_ANPA_Socios_Enlace_1129 extends TestCase {

	const PAXINA = 'https://exemplo.test/socios/';
	const ACCESO = 'https://exemplo.test/colaboradores/acceso/';
	const SOCIA  = 'familia@example.com';
	const EMPRES = 'empresa@example.com';
	const LOJA   = 'loja@example.com';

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
			'anpa_socios_pageurl_' . md5( ANPA_Socios_Colab_Page::SC_ACCESO ) => self::ACCESO,
		);
		$GLOBALS['anpa_paso3_mails'] = array();
		$_SERVER['REMOTE_ADDR']      = '203.0.113.9';
		$_SERVER['HTTP_USER_AGENT']  = 'Navegador-A';
		update_option( ANPA_Socios_Colab_DB::OPTION_ACTIVO, '1' );
		update_option( ANPA_Socios_Colab_DB::VERSION_OPTION, ANPA_Socios_Colab_DB::DB_VERSION );
		delete_option( 'anpa_socios_email_templates' );
		$this->db->socios[ self::SOCIA ]    = array( 'id' => 5, 'email' => self::SOCIA, 'nome' => 'Ana', 'apelidos' => 'Pena', 'nif' => '', 'telefono' => '', 'estado' => 'activo', 'rol' => 'socio', 'familia_id' => 5, 'rol_familia' => 'principal', 'baixa_estado' => 'none', 'baixa_solicitada_en' => '', 'creado_en' => '', 'actualizado_en' => '' );
		$this->db->empresas[ self::EMPRES ] = array( 'id' => 3, 'nome' => 'Empresa SL', 'email' => self::EMPRES, 'responsable' => '', 'telefono' => '', 'url_web' => '', 'estado' => 'activo' );
		$this->db->comercios[ self::LOJA ]  = array( 'id' => 7, 'nome' => 'Bar Sol', 'email' => self::LOJA, 'responsable' => '', 'telefono' => '', 'url_web' => '', 'enderezo' => '', 'descricion' => '', 'estado' => 'activo', 'colabora_ata' => '' );
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		$_SERVER         = $this->server_antes;
		delete_option( ANPA_Socios_Colab_DB::OPTION_ACTIVO );
		delete_option( ANPA_Socios_Colab_DB::VERSION_OPTION );
		delete_option( 'anpa_socios_email_templates' );
		unset( $GLOBALS['anpa_test_transients'], $GLOBALS['anpa_paso3_mails'] );
		parent::tearDown();
	}

	private function peticion( array $params ): WP_REST_Request {
		$r         = new WP_REST_Request();
		$r->params = $params;
		return $r;
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	/** Token of the link in the last mail ('' = none). */
	private function token_do_correo(): string {
		$m = $GLOBALS['anpa_paso3_mails'];
		$m = end( $m ) ?: array( 'message' => '' );
		return 1 === preg_match( '/#anpa_enlace=([A-Za-z0-9_-]{43})/', (string) $m['message'], $r ) ? $r[1] : '';
	}

	private function pedir_membro( string $email = self::SOCIA ): string {
		$this->assertSame( 'enviado', ANPA_Socios_Acceso::emitir_codigo( $email, '203.0.113.9' ) );
		// 1.130.0: the mail goes out on shutdown, not inside the request: run it here.
		ANPA_Socios_Acceso::baleirar_codigos();
		return $this->token_do_correo();
	}

	private function pedir_loja(): string {
		ANPA_Socios_Colab_REST::handle_solicitar_codigo( $this->peticion( array( 'email' => self::LOJA, '_ts' => time() - 30, 'website' => '' ) ) );
		ANPA_Socios_Colab_REST::baleirar_codigos();
		return $this->token_do_correo();
	}

	private function bloquear( string $email, string $ambito = '' ): void {
		$GLOBALS['anpa_test_transients'][ ANPA_Socios_Verificacion_REST::BLOQUEO_PREFIX . $ambito . md5( $email ) ] = time() + 3600;
	}

	// ── The token module ──────────────────────────────────────────────

	public function test_token_is_random_urlsafe_and_only_its_digest_is_stored(): void {
		$a = ANPA_Socios_Enlace::novo_token();
		$this->assertSame( 1, preg_match( '/^[A-Za-z0-9_-]{43}$/', $a ) );
		$this->assertNotSame( $a, ANPA_Socios_Enlace::novo_token() );
		$this->assertTrue( ANPA_Socios_Enlace::gardar( $a, array( 'email' => 'a@example.com', 'ambito' => 'area', 'cod' => 1, 'expira' => time() + 600 ) ) );
		foreach ( array_keys( $GLOBALS['anpa_test_transients'] ) as $k ) {
			$this->assertStringNotContainsString( $a, (string) $k, 'the raw token is not in a storage key' );
		}
		$this->assertStringNotContainsString( $a, serialize( $GLOBALS['anpa_test_transients'] ), 'nor in any stored value' );
		$this->assertSame( 'a@example.com', ANPA_Socios_Enlace::ler( $a )['email'] );
		$this->assertNull( ANPA_Socios_Enlace::ler( 'mal' ) );
	}

	public function test_a_record_past_its_expiry_is_not_stored_nor_read(): void {
		$t = ANPA_Socios_Enlace::novo_token();
		$this->assertFalse( ANPA_Socios_Enlace::gardar( $t, array( 'email' => 'a@example.com', 'ambito' => 'area', 'cod' => 1, 'expira' => time() - 1 ) ) );
		$this->assertNull( ANPA_Socios_Enlace::ler( $t ) );
	}

	public function test_the_link_is_the_access_page_plus_a_fragment_never_a_query_string(): void {
		$t   = $this->pedir_membro();
		$msg = $GLOBALS['anpa_paso3_mails'][0]['message'];
		$this->assertSame( 43, strlen( $t ) );
		$this->assertStringContainsString( self::PAXINA . '#anpa_enlace=' . $t, $msg );
		$this->assertStringNotContainsString( '?anpa_enlace', $msg );
		$this->assertStringNotContainsString( '?' . $t, $msg );
		$this->assertSame( self::PAXINA . '#anpa_enlace=' . $t . '&tipo=empresa', ANPA_Socios_Enlace::url( self::PAXINA, $t, 'empresa' ) );
	}

	// ── Templates ─────────────────────────────────────────────────────

	public function test_a_template_without_the_placeholder_gets_the_block_after_the_body(): void {
		update_option( 'anpa_socios_email_templates', array( 'verification_code_area' => array( 'subject' => 'Texto propio', 'html' => '<p>Boas, o teu código é %s</p>', 'text' => 'Código %s', 'modified' => '2026-12-01 10:00:00' ) ) );
		$url = self::PAXINA . '#anpa_enlace=' . str_repeat( 'a', 43 );
		ANPA_Socios_Email::enviar_codigo( self::SOCIA, '482915', 'area', $url );
		$msg = $GLOBALS['anpa_paso3_mails'][0]['message'];
		$this->assertStringContainsString( 'Texto propio', $GLOBALS['anpa_paso3_mails'][0]['subject'] );
		$this->assertSame( 1, substr_count( $msg, 'href="' . $url . '"' ), 'the button, once' );
		$this->assertGreaterThan( (int) strpos( $msg, '482915' ), (int) strpos( $msg, '#anpa_enlace=' ), 'after the body' );
	}

	public function test_every_code_template_has_the_placeholder_and_the_block_is_escaped(): void {
		foreach ( ANPA_Socios_Plantillas_Codigo::ids() as $id ) {
			if ( 'verification_code_colab' !== $id ) { // The shops' one is contributed by their module (below).
				$this->assertContains( 'enlace_html', ANPA_Socios_Email_Template_Store::get_variables( $id )['html'] ?? array(), $id );
			}
		}
		$colab = ANPA_Socios_Colab_Plantillas::engadir( array() )['verification_code_colab']['html'];
		$this->assertContains( 'enlace_html', $colab[1] );
		$this->assertSame( count( $colab[1] ), preg_match_all( '/%s/', $colab[0] ), 'one slot per variable' );
		$b = ANPA_Socios_Enlace::bloque_html( self::PAXINA . '#anpa_enlace=x"><script>alert(1)</script>' );
		$this->assertStringNotContainsString( '<script>', $b );
		$this->assertSame( '', ANPA_Socios_Enlace::bloque_html( '' ), 'no link, no block' );
	}

	// ── Members ───────────────────────────────────────────────────────

	public function test_member_link_is_opened_by_post_only_and_issues_the_session_bound_to_that_ua(): void {
		$t = $this->pedir_membro();
		$this->assertSame( 1, $this->db->vivos( 'codigos', self::SOCIA ) );
		$this->assertSame( array(), $this->db->sesions, 'the mail alone issued no session' );
		$this->assertNotNull( ANPA_Socios_Enlace::ler( $t ), 'nothing consumed before the POST' );

		$_SERVER['HTTP_USER_AGENT'] = 'Navegador-B';
		$r = ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) );
		$this->assertInstanceOf( WP_REST_Response::class, $r );
		$d = $r->get_data();
		$this->assertSame( array( 'session_token', 'expires_in', 'max_uses', 'email' ), array_keys( $d ) );
		$this->assertSame( self::SOCIA, $d['email'] );
		$this->assertCount( 1, $this->db->sesions );
		$this->assertSame( 'wp_anpa_area_sessions', $this->db->sesions[0]['table'] );
		$this->assertSame( ANPA_Socios_Area_Session::ua_hash( 'Navegador-B', wp_salt( 'auth' ) ), $this->db->sesions[0]['data']['ua_hash'] );
		$this->assertSame( 0, $this->db->vivos( 'codigos', self::SOCIA ), 'using the link used up the code' );
		$this->assertNull( ANPA_Socios_Enlace::ler( $t ) );
	}

	public function test_member_link_cannot_be_used_twice_and_a_wrong_token_changes_nothing(): void {
		$t = $this->pedir_membro();
		$e = ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => str_repeat( 'z', 43 ) ) ) );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 'anpa_enlace_invalido', $e->get_error_code() );
		$this->assertSame( 400, $e->get_error_data()['status'] );
		$this->assertSame( 1, $this->db->vivos( 'codigos', self::SOCIA ), 'the code is untouched' );
		$this->assertCount( 0, $this->db->sesions );
		$this->assertInstanceOf( WP_REST_Response::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertCount( 1, $this->db->sesions, 'no second session' );
	}

	public function test_member_using_the_code_uses_up_the_link(): void {
		$t = $this->pedir_membro();
		$this->db->query( 'UPDATE wp_anpa_codigos_verificacion SET usado = 1 WHERE id = ' . array_key_last( $this->db->codigos ) . ' AND usado = 0' ); // What a right code does.
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertCount( 0, $this->db->sesions );
	}

	public function test_member_asking_for_a_new_code_kills_the_old_link(): void {
		$vello = $this->pedir_membro();
		$novo  = $this->pedir_membro();
		$this->assertNotSame( $vello, $novo );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $vello ) ) ) );
		$this->assertInstanceOf( WP_REST_Response::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $novo ) ) ) );
	}

	public function test_member_link_past_the_code_expiry_is_refused_and_changes_nothing(): void {
		$t = $this->pedir_membro();
		$this->db->codigos[ array_key_last( $this->db->codigos ) ]['expira_en'] = date( 'Y-m-d H:i:s', time() - 5 );
		$e = ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 'anpa_enlace_invalido', $e->get_error_code() );
		$this->assertCount( 0, $this->db->sesions );
		$this->assertSame( 1, $this->db->vivos( 'codigos', self::SOCIA ), 'a late link does not touch the row' );
	}

	/** Verifier advisory 3: a genuine link clicked after its code was used is a late click, not a guess. */
	public function test_a_late_click_on_a_genuine_link_never_locks_the_address(): void {
		for ( $i = 0; $i < 12; $i++ ) {
			$t = $this->pedir_membro();
			$this->db->query( 'UPDATE wp_anpa_codigos_verificacion SET usado = 1 WHERE id = ' . array_key_last( $this->db->codigos ) . ' AND usado = 0' );
			$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		}
		$this->assertFalse( ANPA_Socios_Verificacion_REST::bloqueado( self::SOCIA ), 'late clicks do not lock the address' );
	}

	public function test_a_link_of_another_flow_is_refused_by_this_route_and_not_used_up(): void {
		$t = $this->pedir_membro();
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Empresa_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertSame( 1, $this->db->vivos( 'codigos', self::SOCIA ) );
		$this->assertCount( 0, $this->db->sesions );
	}

	public function test_the_ip_limit_and_the_lockout_apply_to_the_link(): void {
		$t = $this->pedir_membro();
		for ( $i = 0; $i < 20; $i++ ) {
			ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => str_repeat( 'y', 43 ) ) ) );
		}
		$e = ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 429, $e->get_error_data()['status'], 'the per-IP cap of the code check also caps the link' );
		$this->assertCount( 0, $this->db->sesions );

		foreach ( array_keys( $GLOBALS['anpa_test_transients'] ) as $k ) {
			if ( 0 === strpos( (string) $k, 'anpa_vcode_ip_' ) ) {
				unset( $GLOBALS['anpa_test_transients'][ $k ] );
			}
		}
		$this->bloquear( self::SOCIA );
		$e = ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) );
		$this->assertSame( 429, $e->get_error_data()['status'], 'a locked-out address cannot use the link either' );
		$this->assertSame( 1, $this->db->vivos( 'codigos', self::SOCIA ) );
	}

	// ── Companies ─────────────────────────────────────────────────────

	public function test_company_link_uses_the_company_route_and_session_table(): void {
		$t = $this->pedir_membro( self::EMPRES );
		$this->assertStringContainsString( '#anpa_enlace=' . $t . '&tipo=empresa', html_entity_decode( $GLOBALS['anpa_paso3_mails'][0]['message'] ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ), 'the member route refuses it' );
		$_SERVER['HTTP_USER_AGENT'] = 'Navegador-C';
		$r = ANPA_Socios_Empresa_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) );
		$this->assertInstanceOf( WP_REST_Response::class, $r );
		$this->assertSame( array( 'session_token', 'expires_in', 'max_uses', 'email', 'nome' ), array_keys( $r->get_data() ) );
		$this->assertSame( 'wp_anpa_area_sessions_empresas', $this->db->sesions[0]['table'] );
		$this->assertSame( ANPA_Socios_Area_Session::ua_hash( 'Navegador-C', wp_salt( 'auth' ) ), $this->db->sesions[0]['data']['ua_hash'] );
		$this->assertSame( 0, $this->db->vivos( 'codigos', self::EMPRES ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Empresa_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
	}

	public function test_company_code_use_kills_the_link(): void {
		$t = $this->pedir_membro( self::EMPRES );
		$this->db->query( 'UPDATE wp_anpa_codigos_verificacion SET usado = 1 WHERE email = ' . $this->db->prepare( '%s', self::EMPRES ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Empresa_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertCount( 0, $this->db->sesions );
	}

	// ── Shops ─────────────────────────────────────────────────────────

	public function test_shop_link_consumes_the_code_and_issues_the_session_of_that_ua(): void {
		$t = $this->pedir_loja();
		$this->assertSame( 43, strlen( $t ) );
		$this->assertStringContainsString( self::ACCESO . '#anpa_enlace=' . $t, $GLOBALS['anpa_paso3_mails'][0]['message'] );
		$this->assertSame( 1, $this->db->vivos( 'colab', self::LOJA ) );
		$this->assertSame( array(), $this->db->sesions );
		$_SERVER['HTTP_USER_AGENT'] = 'Navegador-D';
		$r = ANPA_Socios_Colab_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) );
		$this->assertInstanceOf( WP_REST_Response::class, $r );
		$this->assertSame( array( 'session_token', 'expires_in' ), array_keys( $r->get_data() ) );
		$this->assertSame( 'wp_anpa_colab_sesions', $this->db->sesions[0]['table'] );
		$this->assertSame( ANPA_Socios_Area_Session::ua_hash( 'Navegador-D', wp_salt( 'auth' ) ), $this->db->sesions[0]['data']['ua_hash'] );
		$this->assertSame( 0, $this->db->vivos( 'colab', self::LOJA ), 'the link used up the code' );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Colab_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ), 'single use' );
	}

	public function test_shop_code_use_kills_the_link_and_a_wrong_link_changes_nothing(): void {
		$t = $this->pedir_loja();
		$e = ANPA_Socios_Colab_REST::handle_enlace( $this->peticion( array( 'token' => str_repeat( 'q', 43 ) ) ) );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 400, $e->get_error_data()['status'] );
		$this->assertSame( 1, $this->db->vivos( 'colab', self::LOJA ) );
		$this->db->query( 'UPDATE wp_anpa_colab_codigos SET usado = 1 WHERE id = ' . array_key_last( $this->db->colab ) . ' AND usado = 0' ); // What «entrar» does.
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Colab_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertSame( array(), $this->db->sesions );
	}

	public function test_shop_link_expires_with_the_code_and_obeys_the_lockout(): void {
		$t = $this->pedir_loja();
		$k = array_key_last( $this->db->colab );
		$this->db->colab[ $k ]['expira_ts'] = time() - 1;
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Colab_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertSame( array(), $this->db->sesions );
		$this->db->colab[ $k ]['expira_ts'] = time() + 600;
		$this->bloquear( self::LOJA, ANPA_Socios_Colab_REST::AMBITO_FALLOS );
		$e = ANPA_Socios_Colab_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) );
		$this->assertSame( 429, $e->get_error_data()['status'] );
		$this->assertSame( 1, $this->db->vivos( 'colab', self::LOJA ), 'locked out: nothing consumed' );
	}

	// ── Email change ──────────────────────────────────────────────────

	public function test_email_change_link_applies_once_and_the_pending_record_holds_only_its_digest(): void {
		$this->assertTrue( ANPA_Socios_Cambio_Email::solicitar_codigo( 5, 'novo@example.com' ) );
		$t = $this->token_do_correo();
		$this->assertSame( 43, strlen( $t ) );
		$this->assertStringContainsString( self::PAXINA . '#anpa_enlace=' . $t . '&tipo=correo', html_entity_decode( $GLOBALS['anpa_paso3_mails'][0]['message'] ) );
		$this->assertStringNotContainsString( $t, serialize( $GLOBALS['anpa_test_transients'] ), 'never stored raw' );
		$this->assertSame( 'novo@example.com', ANPA_Socios_Cambio_Email::enderezo_pendente( 5 ) );
		$this->assertTrue( ANPA_Socios_Cambio_Email::comprobar_enlace( 5, 'novo@example.com', $t ) );
		$this->assertSame( '', ANPA_Socios_Cambio_Email::enderezo_pendente( 5 ), 'the link used up the pending change (and its code)' );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Cambio_Email::comprobar_enlace( 5, 'novo@example.com', $t ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Cambio_Email::comprobar_codigo( 5, 'novo@example.com', '123456' ) );
	}

	public function test_email_change_wrong_link_keeps_the_pending_change_and_the_code_use_kills_the_link(): void {
		ANPA_Socios_Cambio_Email::solicitar_codigo( 5, 'novo@example.com' );
		$t = $this->token_do_correo();
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Cambio_Email::comprobar_enlace( 5, 'novo@example.com', str_repeat( 'k', 43 ) ) );
		$this->assertSame( 'novo@example.com', ANPA_Socios_Cambio_Email::enderezo_pendente( 5 ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Cambio_Email::comprobar_enlace( 5, 'outro@example.com', $t ), 'only the pending address' );
		delete_transient( 'anpa_cambio_email_5' ); // What a right code does: the pending record is used up.
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Cambio_Email::comprobar_enlace( 5, 'novo@example.com', $t ) );
	}

	public function test_email_change_route_applies_the_change_through_the_same_saving_routine_as_the_code(): void {
		$rest = str_replace( "\r\n", "\n", $this->src( 'includes/class-anpa-socios-area-rest.php' ) );
		$this->assertStringContainsString( 'return self::handle_update_me( $interna );', $rest );
		$this->assertStringContainsString( "ANPA_Socios_Cambio_Email::comprobar_enlace( (int) \$profile['id'], \$new_email, \$enlace_email )", $rest );
		$this->assertSame( 1, preg_match( "#'/area/me/enlace-correo'.{0,300}'permission_callback' => array\( __CLASS__, 'permission_area_session' \)#s", $rest ), 'needs the area session' );
	}

	// ── Routes and front end ──────────────────────────────────────────

	public function test_the_routes_are_post_only(): void {
		foreach ( array( 'area-rest' => "'/area/enlace'", 'empresa-rest' => "'/empresa/enlace'", 'colab-rest' => "'/colab/enlace'" ) as $f => $ruta ) {
			$s = $this->src( 'includes/class-anpa-socios-' . $f . '.php' );
			$this->assertSame( 1, preg_match( '#' . preg_quote( $ruta, '#' ) . '.{0,120}CREATABLE#s', $s ), $f . ' is POST only' );
		}
	}

	public function test_front_ends_read_the_fragment_clean_it_at_once_and_only_post_on_click(): void {
		foreach ( array( 'assets/js/unified.js' => 'takeEnlace', 'assets/js/colab-portal.js' => 'tomarEnlace' ) as $f => $fn ) {
			$js = $this->src( $f );
			$this->assertStringContainsString( '#anpa_enlace=', $js );
			$this->assertSame( 1, preg_match( '/function ' . $fn . '\(\).*?history\.replaceState.*?return \{/s', $js ), $f . ': removed from the address bar when read' );
		}
		$u = $this->src( 'assets/js/unified.js' );
		$this->assertStringContainsString( "useBtn.addEventListener('click'", $u );
		$this->assertStringContainsString( 'Confirmar o novo correo', $u );
		$this->assertStringContainsString( 'inicia sesión primeiro', $u );
		$this->assertStringContainsString( "api('POST', urls.enlace", $this->src( 'assets/js/colab-portal.js' ) );
		$this->assertStringContainsString( 'data-enlace-url', $this->src( 'includes/class-anpa-socios-colab-page.php' ) );
		$this->assertStringContainsString( 'data-enlace-url', $this->src( 'includes/class-anpa-socios-unified-page.php' ) );
	}

	// 1.130.0: the plugin version moved on; the 1.129.0 changelog entry stays pinned below.
	public function test_version_and_changelog(): void {
		$this->assertStringContainsString( ' * Version: 1.133.0', $this->src( 'anpa-socios.php' ) );
		$this->assertStringContainsString( "define( 'ANPA_SOCIOS_VERSION', '1.133.0' );", $this->src( 'anpa-socios.php' ) );
		$cl = $this->src( 'CHANGELOG.md' );
		$this->assertMatchesRegularExpression( '/^## \[1\.129\.0\] - (Unreleased|\d{4}-\d{2}-\d{2})\r?$/m', $cl );
		foreach ( array( 'Reenviar código', 'Usar outro correo' ) as $t ) {
			$this->assertStringContainsString( $t, $cl );
		}
	}
}
