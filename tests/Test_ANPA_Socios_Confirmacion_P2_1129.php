<?php
/**
 * 1.129.0: confirmation of the second parent's email. A second parent added at
 * sign-up or from the area (or whose address changed) stays «pendente de confirmar»:
 * no login code, no mailings, and the confirmation email is the only one they get.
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
	'lib/class-anpa-socios-ip.php', 'class-anpa-socios-hub-page.php', 'class-anpa-socios-area-rest.php', 'class-anpa-socios-verificacion-rest.php',
	'class-anpa-socios-acceso.php', 'class-anpa-socios-cambio-email.php', 'class-anpa-socios-admin-shared.php', 'class-anpa-socios-admin-socios-handler.php',
	'class-anpa-socios-admin-matriculas-handler.php', 'class-anpa-socios-rest.php',
) as $anpa_f ) {
	require_once dirname( __DIR__ ) . '/includes/' . $anpa_f;
}
require_once __DIR__ . '/fixtures/class-anpa-test-p2-wpdb-1129.php';

final class Test_ANPA_Socios_Confirmacion_P2_1129 extends TestCase {

	const PAXINA = 'https://exemplo.test/socios/';
	const P1     = 'pai@example.com';
	const P2     = 'nai@example.com';

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Socios_P2_1129_Wpdb */
	private $db;
	/** @var array */
	private $server_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes   = $GLOBALS['wpdb'] ?? null;
		$this->server_antes = $_SERVER;
		$this->db           = new ANPA_Socios_P2_1129_Wpdb();
		$GLOBALS['wpdb']    = $this->db;
		$GLOBALS['anpa_test_transients'] = array(
			'anpa_socios_pageurl_' . md5( 'anpa_socios_area' ) => self::PAXINA,
		);
		$GLOBALS['anpa_paso3_mails'] = array();
		$_SERVER['REMOTE_ADDR']      = '203.0.113.9';
		$_SERVER['HTTP_USER_AGENT']  = 'Navegador-A';
		delete_option( 'anpa_socios_email_templates' );
		$this->db->add( 100, self::P1, 100, 'principal' );
	}

	protected function tearDown(): void {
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

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function priv( string $classe, string $metodo, array $args ) {
		$m = new ReflectionMethod( $classe, $metodo );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}
		return $m->invokeArgs( null, $args );
	}

	private function mails(): array {
		return $GLOBALS['anpa_paso3_mails'];
	}

	/** Token of the link in the last mail ('' = none). */
	private function token_do_correo(): string {
		$m = $this->mails();
		$m = end( $m ) ?: array( 'message' => '' );
		return 1 === preg_match( '/#anpa_enlace=([A-Za-z0-9_-]{43})(?:&amp;|&)tipo=confirmar/', (string) $m['message'], $r ) ? $r[1] : '';
	}

	/** A second parent row that is pending confirmation, with its confirmation mail sent. */
	private function p2_pendente(): string {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::enviar( 101, self::P2, 'Nai' ) );
		$t = $this->token_do_correo();
		$this->assertSame( 43, strlen( $t ) );
		return $t;
	}

	private function perfil_p1(): array {
		return array_map( 'strval', $this->db->socios[100] );
	}

	// ── Confirmation state and migration ──────────────────────────────

	public function test_db_version_is_1_52_0_in_both_places(): void {
		$this->assertSame( '1.52.0', ANPA_Socios_DB::DB_VERSION );
		$this->assertStringContainsString( "define( 'ANPA_SOCIOS_DB_VERSION', '1.52.0' )", $this->src( 'anpa-socios.php' ) );
		$this->assertStringContainsString( "version_compare( \$installed_version, '1.52.0', '<' ) && ! self::migrate_to_1_52_0()", $this->src( 'includes/class-anpa-socios-db.php' ) );
	}

	public function test_migration_adds_the_column_with_default_zero_so_every_existing_row_stays_confirmed(): void {
		$this->db->add( 101, self::P2, 100, 'secundario' ); // An existing second parent.
		$this->priv( 'ANPA_Socios_DB', 'migrate_to_1_52_0', array() );
		$alter = array_values( array_filter( $this->db->queries, static fn( $q ) => false !== strpos( $q, 'ALTER TABLE' ) ) );
		$this->assertCount( 1, $alter );
		$this->assertStringContainsString( 'ADD COLUMN email_sen_confirmar tinyint(1) unsigned NOT NULL DEFAULT 0', $alter[0] );
		$this->assertCount( 0, array_filter( $this->db->queries, static fn( $q ) => 0 === strpos( ltrim( $q ), 'UPDATE' ) ), 'no backfill: the default is the confirmed state' );
		$this->assertFalse( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ), 'the existing second parent is confirmed' );
		$this->assertFalse( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P1 ) );
	}

	public function test_migration_is_idempotent(): void {
		$this->db->tem_columna = true;
		$this->assertTrue( $this->priv( 'ANPA_Socios_DB', 'migrate_to_1_52_0', array() ) );
		$this->assertSame( array(), $this->db->queries, 'nothing is altered when the column is there' );
	}

	// ── A new second parent is unconfirmed ────────────────────────────

	public function test_second_parent_added_at_signup_is_unconfirmed_and_the_first_parent_is_not(): void {
		$parent = array( 'nome' => 'Nai', 'apelidos' => 'Rey', 'nif' => '', 'telefono' => '' );
		$this->assertTrue( $this->priv( 'ANPA_Socios_REST', 'upsert_socio', array( self::P2, $parent, 100, true, 'activo' ) ) );
		$id = array_key_last( $this->db->socios );
		$this->assertSame( self::P2, $this->db->socios[ $id ]['email'] );
		$this->assertSame( 1, (int) $this->db->socios[ $id ]['email_sen_confirmar'] );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ) );

		$this->db->queries = array();
		$this->priv( 'ANPA_Socios_REST', 'upsert_socio', array( self::P1, $parent, null, false, 'activo' ) );
		$this->assertStringNotContainsString( 'email_sen_confirmar', implode( ' ', $this->db->queries ), 'parent 1: the column is never written' );
		$this->assertFalse( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P1 ) );
	}

	public function test_signup_sends_the_confirmation_to_the_new_second_parent_and_to_nobody_else(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		ANPA_Socios_Confirmacion_P2::enviar_se_pendente( self::P2, 100 );
		$this->assertCount( 1, $this->mails() );
		$this->assertSame( self::P2, $this->mails()[0]['to'] );
		$this->assertStringContainsString( 'Confirma o teu correo', $this->mails()[0]['subject'] );
		$this->assertStringContainsString( 'Confirmar o meu correo', $this->mails()[0]['message'] );
		$this->assertStringContainsString( 'Caduca en 72 horas', $this->mails()[0]['message'] );
		$this->assertStringContainsString( self::PAXINA . '#anpa_enlace=' . $this->token_do_correo() . '&amp;tipo=confirmar', $this->mails()[0]['message'] );

		// An address that already belonged to a member (confirmed, or of another family) gets nothing.
		$GLOBALS['anpa_paso3_mails'] = array();
		$this->db->add( 102, 'outra@example.com', 200, 'secundario', 0 );
		ANPA_Socios_Confirmacion_P2::enviar_se_pendente( 'outra@example.com', 100 );
		$this->db->add( 103, 'allea@example.com', 300, 'secundario', 1 );
		ANPA_Socios_Confirmacion_P2::enviar_se_pendente( 'allea@example.com', 100 );
		$this->assertSame( array(), $this->mails() );
	}

	public function test_signup_code_no_longer_sends_the_welcome_to_the_second_parent(): void {
		$s = $this->src( 'includes/class-anpa-socios-rest.php' );
		$this->assertStringContainsString( 'ANPA_Socios_Confirmacion_P2::enviar_se_pendente( (string) $clean[\'parent2\'][\'email\'], $familia_id );', $s );
		$this->assertSame( 1, substr_count( $s, 'ANPA_Socios_Email::enviar_benvida_alta(' ), 'only the first parent gets the welcome' );
	}

	public function test_second_parent_added_from_the_area_is_unconfirmed_and_gets_only_the_confirmation(): void {
		$r = ANPA_Socios_Area_REST::save_segundo_proxenitor( 100, 100, array( 'nome' => 'nai', 'apelidos' => 'rey', 'email' => self::P2, 'nif' => '12345678Z' ) );
		$this->assertTrue( $r );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ) );
		$this->assertCount( 1, $this->mails() );
		$this->assertSame( self::P2, $this->mails()[0]['to'] );
		$this->assertStringContainsString( 'tipo=confirmar', $this->mails()[0]['message'] );
		$this->assertFalse( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P1 ), 'the first parent is untouched' );
	}

	public function test_a_second_parent_without_email_has_nothing_to_confirm(): void {
		$r = ANPA_Socios_Area_REST::save_segundo_proxenitor( 100, 100, array( 'nome' => 'nai', 'apelidos' => 'rey', 'nif' => '12345678Z' ) );
		$this->assertTrue( $r );
		$this->assertSame( array(), $this->mails() );
		$p2 = end( $this->db->socios );
		$this->assertSame( 0, (int) ( $p2['email_sen_confirmar'] ?? 0 ) );
	}

	public function test_changing_the_second_parent_email_from_the_area_makes_it_unconfirmed_again(): void {
		$this->db->add( 101, self::P2, 100, 'secundario' ); // Confirmed (pre-existing).
		$r = ANPA_Socios_Area_REST::save_segundo_proxenitor( 100, 100, array( 'nome' => 'nai', 'apelidos' => 'rey', 'email' => 'nova@example.com', 'nif' => '12345678Z' ) );
		$this->assertTrue( $r );
		$this->assertSame( 'nova@example.com', $this->db->socios[101]['email'] );
		$this->assertSame( 1, (int) $this->db->socios[101]['email_sen_confirmar'] );
		$this->assertCount( 1, $this->mails() );
		$this->assertSame( 'nova@example.com', $this->mails()[0]['to'] );
	}

	public function test_saving_other_data_of_a_confirmed_second_parent_keeps_it_confirmed_and_sends_nothing(): void {
		$this->db->add( 101, self::P2, 100, 'secundario' );
		$r = ANPA_Socios_Area_REST::save_segundo_proxenitor( 100, 100, array( 'nome' => 'nai', 'apelidos' => 'nova', 'email' => self::P2, 'nif' => '12345678Z' ) );
		$this->assertTrue( $r );
		$this->assertSame( 0, (int) $this->db->socios[101]['email_sen_confirmar'] );
		$this->assertSame( array(), $this->mails() );
	}

	// ── No login for an unconfirmed second parent ─────────────────────

	public function test_unconfirmed_second_parent_gets_no_code_and_the_same_answer_as_a_non_member(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		$non_member = ANPA_Socios_Acceso::emitir_codigo( 'descoñecido@example.com', '203.0.113.9' );
		$this->assertSame( 'enviado', $non_member );
		$antes_codigos = count( $this->db->codigos );
		$this->assertSame( 1, $antes_codigos, 'a non-member got the sign-up code' );

		$GLOBALS['anpa_paso3_mails'] = array();
		$this->assertSame( $non_member, ANPA_Socios_Acceso::emitir_codigo( self::P2, '203.0.113.9' ), 'the same answer' );
		$this->assertSame( 0, $this->db->vivos( self::P2 ), 'no code stored' );
		$this->assertSame( array(), $this->mails(), 'no email sent: the confirmation is the only one' );
	}

	public function test_unconfirmed_second_parent_is_not_a_member_for_the_flow_and_has_no_profile(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		$this->assertSame( 'alta', ANPA_Socios_Acceso::destino( self::P2 ), 'the same destination as an unknown address' );
		$this->assertNull( $this->priv( 'ANPA_Socios_Area_REST', 'get_active_profile_by_email', array( self::P2 ) ), 'no session can be opened for them' );
	}

	public function test_a_session_token_of_an_unconfirmed_address_is_refused(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		$GLOBALS['anpa_test_transients'][ ANPA_Socios_Area_Session::chave_token_fase1( 'tok' ) ] = self::P2;
		$e = ANPA_Socios_Area_REST::handle_create_session( $this->peticion( array( 'token' => 'tok' ) ) );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( array(), $this->db->sesions );
	}

	public function test_first_parent_and_confirmed_second_parent_log_in_as_before(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 0 );
		foreach ( array( self::P1, self::P2 ) as $e ) {
			$this->assertSame( 'enviado', ANPA_Socios_Acceso::emitir_codigo( $e, '203.0.113.9' ) );
			$this->assertSame( 1, $this->db->vivos( $e ), $e );
			$this->assertSame( 'area', ANPA_Socios_Acceso::destino( $e ) );
			$this->assertIsArray( $this->priv( 'ANPA_Socios_Area_REST', 'get_active_profile_by_email', array( $e ) ) );
		}
	}

	// ── No mailings ───────────────────────────────────────────────────

	public function test_mass_mail_and_notice_recipients_leave_out_the_unconfirmed_second_parent(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		$this->assertSame( array( self::P1 ), ANPA_Socios_DB::emails_socios_activos() );
		$this->assertSame( array( self::P1 ), ANPA_Socios_Admin_Trimestres_Handler_Alias::activos() );
		$this->assertSame( array( self::P1 ), ANPA_Socios_Admin_Matriculas_Handler::familia_emails_por_fillo( 7 ), 'the notices of a pupil (offers, enrolment, baixa, group notices)' );

		$this->db->socios[101]['email_sen_confirmar'] = 0; // Once confirmed they receive them again.
		$this->assertEqualsCanonicalizing( array( self::P1, self::P2 ), ANPA_Socios_DB::emails_socios_activos() );
		$this->assertEqualsCanonicalizing( array( self::P1, self::P2 ), ANPA_Socios_Admin_Matriculas_Handler::familia_emails_por_fillo( 7 ) );
	}

	public function test_every_other_place_that_mails_the_family_filters_the_flag(): void {
		$g = $this->src( 'includes/class-anpa-socios-admin-contactos-google-handler.php' );
		$this->assertSame( 3, substr_count( $g, "estado = 'activo' AND rol <> 'master' AND email <> '' AND email_sen_confirmar = 0" ), 'Gmail list: export, deleted-ones check, pending changes' );
		$this->assertStringContainsString( "email <> '' AND email_sen_confirmar = 0", $this->src( 'includes/class-anpa-socios-admin-correos-handler.php' ), 'the count shown before a mass send' );
		$this->assertStringContainsString( 'ANPA_Socios_Confirmacion_P2::sen_confirmar( $sibling )', $this->src( 'includes/class-anpa-socios-admin-approvals-handler.php' ), 'the approval cascade' );
		$this->assertStringContainsString( "! empty( \$m['email_sen_confirmar'] )", $this->src( 'includes/class-anpa-socios-baixa-familia.php' ), 'the baixa confirmation' );
		$this->assertStringContainsString( '$aviso_sen_confirmar', $this->src( 'includes/class-anpa-socios-area-rest.php' ), 'the «datos modificados» notice' );
	}

	/** Verifier T1b: the activity baixa notices go to the pupil's socio_email, which an email change can point at an unconfirmed P2. */
	public function test_activity_baixa_notices_to_an_unconfirmed_second_parent_are_not_sent(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		$this->assertFalse( ANPA_Socios_Email::enviar_baixa_extraescolar_rexeitada( self::P2, 'Nena Proba', 'Xadrez' ), 'rejected baixa' );
		$this->assertFalse( ANPA_Socios_Email::enviar_baixa_extraescolar_confirmada( self::P2, 'Nena Proba', 'Xadrez', '1 de xaneiro' ), 'confirmed baixa' );
		$this->assertStringContainsString( "'' !== \$one && ! ANPA_Socios_Confirmacion_P2::sen_confirmar( \$one )", $this->src( 'includes/class-anpa-socios-admin-matriculas-handler.php' ), 'the pupil fallback address is filtered too' );
	}

	/** Verifier T1b advisory: the resend counter runs under the shared lock. */
	/** 1.130.0: the first confirmation mail counts towards the hourly cap (ENVIOS_HORA mails in total). */
	public function test_the_first_mail_counts_towards_the_hourly_cap(): void {
		$this->p2_pendente();
		$pet = $this->peticion( array( '_anpa_area_profile' => $this->perfil_p1() ) );
		for ( $i = 2; $i <= ANPA_Socios_Confirmacion_P2::ENVIOS_HORA; $i++ ) {
			$this->assertInstanceOf( WP_REST_Response::class, ANPA_Socios_Area_REST::handle_reenviar_p2( $pet ) );
		}
		$e = ANPA_Socios_Area_REST::handle_reenviar_p2( $pet );
		$this->assertInstanceOf( WP_Error::class, $e, 'cap reached including the first mail' );
		$this->assertSame( 429, $e->get_error_data()['status'] );
	}

	/** 1.130.0 (T9 c): signup first mail + 2 resends -> the 3rd resend is 429; the resend counts once, not twice. */
	public function test_first_mail_plus_two_resends_then_the_third_resend_is_429(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		ANPA_Socios_Confirmacion_P2::enviar_se_pendente( self::P2, 100 );
		$this->assertCount( 1, $this->mails() );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::reenviar( 101, self::P2, 'Nai' ) );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::reenviar( 101, self::P2, 'Nai' ) );
		$this->assertCount( 3, $this->mails() );
		$e = ANPA_Socios_Confirmacion_P2::reenviar( 101, self::P2, 'Nai' );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 429, $e->get_error_data()['status'] );
		$this->assertCount( 3, $this->mails(), 'the refused one sent nothing' );
	}

	/** 1.130.0 (T9 c): without a first mail the resends alone fill the cap: 3 pass, the 4th is 429. */
	public function test_four_resends_without_a_first_mail_the_fourth_is_429(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		for ( $i = 1; $i <= ANPA_Socios_Confirmacion_P2::ENVIOS_HORA; $i++ ) {
			$this->assertTrue( ANPA_Socios_Confirmacion_P2::reenviar( 101, self::P2, 'Nai' ), 'resend ' . $i );
		}
		$e = ANPA_Socios_Confirmacion_P2::reenviar( 101, self::P2, 'Nai' );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 429, $e->get_error_data()['status'] );
		$this->assertCount( ANPA_Socios_Confirmacion_P2::ENVIOS_HORA, $this->mails() );
	}

	/** 1.130.0 (T9 f): the family's resend leaves an audit row, like the junta's. */
	public function test_the_family_resend_writes_a_proxenitor2_reenvio_audit_row(): void {
		$this->p2_pendente();
		$pet = $this->peticion( array( '_anpa_area_profile' => $this->perfil_p1() ) );
		$this->assertInstanceOf( WP_REST_Response::class, ANPA_Socios_Area_REST::handle_reenviar_p2( $pet ) );
		$fila = end( $this->db->audit );
		$this->assertSame( 'proxenitor2_reenvio', $fila['accion'] );
		$n = count( $this->db->audit );
		$this->db->add( 102, 'outro@example.com', 100, 'secundario', 0 );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_reenviar_p2( $this->peticion( array() ) ) );
		$this->assertCount( $n, $this->db->audit, 'a refused resend writes no row' );
	}

	/** 1.130.0 (T9 a): /area/cifras sends baixas to the master only; the JS skips the tile without it. */
	public function test_area_cifras_baixas_only_for_master(): void {
		foreach ( array( 'class-anpa-socios-cifras-page.php', 'class-anpa-socios-extraescolares-modulo.php', 'class-anpa-socios-curso-activo.php' ) as $f ) {
			require_once dirname( __DIR__ ) . '/includes/' . $f;
		}
		if ( ! function_exists( 'get_option' ) ) {
			function get_option( $k, $d = false ) { return $d; }
		}
		$GLOBALS['anpa_test_transients'][ ANPA_Socios_Cifras_Page::CACHE_KEY . md5( '' ) ] = array(
			'curso' => '', 'publicas' => array( 'familias' => 5, 'alumnado' => 7 ),
			'socios' => array( 'altas' => 2, 'baixas' => 4, 'espera' => 1 ),
			'prazas' => array(), 'actividades' => array(), 'actualizado' => '',
		);
		$socio = ANPA_Socios_Cifras_Page::handle_area( $this->peticion( array( '_anpa_area_profile' => array( 'rol' => 'socio' ) ) ) )->get_data();
		$this->assertArrayNotHasKey( 'baixas', $socio );
		$sen = ANPA_Socios_Cifras_Page::handle_area( $this->peticion( array() ) )->get_data();
		$this->assertArrayNotHasKey( 'baixas', $sen, 'no profile -> no baixas' );
		$master = ANPA_Socios_Cifras_Page::handle_area( $this->peticion( array( '_anpa_area_profile' => array( 'rol' => 'master' ) ) ) )->get_data();
		$this->assertSame( 4, $master['baixas'] );
		$this->assertSame( 2, $master['altas'] );
		$this->assertStringContainsString( 'if (data.baixas !== undefined)', $this->src( 'assets/js/area.js' ) );
	}

	/** 1.130.0: the signup rate limit runs under the shared lock. */
	public function test_the_signup_rate_limit_uses_the_shared_lock(): void {
		$src = $this->src( 'includes/class-anpa-socios-rest.php' );
		$this->assertMatchesRegularExpression( '/function consume_alta_rate_limit\(\)[\s\S]{0,400}baixo_bloqueo\(/', $src );
	}

	public function test_the_resend_counter_uses_the_shared_lock(): void {
		$this->assertMatchesRegularExpression( '/baixo_bloqueo\(\s*\$chave/', $this->src( 'includes/class-anpa-socios-confirmacion-p2.php' ) );
	}

	public function test_the_welcome_and_notices_to_the_second_parent_are_not_sent_while_pending(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ) );
		$a = $this->src( 'includes/class-anpa-socios-area-rest.php' );
		$this->assertStringContainsString( "! empty( \$p2_antes['email_sen_confirmar'] )", $a );
	}

	// ── The link ──────────────────────────────────────────────────────

	public function test_the_link_lasts_72_hours_and_only_a_digest_is_stored(): void {
		$t = $this->p2_pendente();
		$r = ANPA_Socios_Enlace::ler( $t );
		$this->assertSame( 'confirmar', $r['ambito'] );
		$this->assertSame( 101, $r['cod'] );
		$this->assertEqualsWithDelta( time() + 259200, $r['expira'], 5 );
		$this->assertSame( 259200, ANPA_Socios_Confirmacion_P2::TTL );
		$this->assertStringNotContainsString( $t, serialize( $GLOBALS['anpa_test_transients'] ), 'the raw token is stored nowhere' );
		foreach ( array_keys( $GLOBALS['anpa_test_transients'] ) as $k ) {
			$this->assertStringNotContainsString( $t, (string) $k );
		}
	}

	public function test_opening_the_page_does_nothing_without_the_post(): void {
		$t = $this->p2_pendente();
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ), 'the mail alone confirmed nothing' );
		$this->assertNotNull( ANPA_Socios_Enlace::ler( $t ), 'reading the link does not use it up' );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ) );
		$a = $this->src( 'includes/class-anpa-socios-area-rest.php' );
		$this->assertMatchesRegularExpression( "#'/area/confirmar-p2',\s*array\(\s*'methods'\s*=>\s*WP_REST_Server::CREATABLE#", $a, 'POST only' );
		$js = $this->src( 'assets/js/unified.js' );
		$this->assertStringContainsString( "(empresa|correo|confirmar)", $js );
		$this->assertStringContainsString( 'apiPost(url, { token: token }', $js, 'only the button posts' );
	}

	public function test_the_post_confirms_once_and_does_not_log_anybody_in(): void {
		$t = $this->p2_pendente();
		$r = ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => $t ) ) );
		$this->assertInstanceOf( WP_REST_Response::class, $r );
		$this->assertSame( array( 'confirmado' => true, 'email' => self::P2 ), $r->get_data() );
		$this->assertFalse( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ) );
		$this->assertSame( array(), $this->db->sesions, 'no session: they are invited to sign in' );
		$this->assertSame( 0, $this->db->vivos( self::P2 ) );
		$this->assertNull( ANPA_Socios_Enlace::ler( $t ) );
		$this->assertSame( 'proxenitor2_confirmado', end( $this->db->audit )['accion'] ?? '' );

		$e = ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => $t ) ) );
		$this->assertInstanceOf( WP_Error::class, $e, 'single use' );
		$this->assertSame( 'anpa_enlace_invalido', $e->get_error_code() );
		$this->assertSame( 400, $e->get_error_data()['status'] );

		// Now they sign in with a code like any member.
		$this->assertSame( 'enviado', ANPA_Socios_Acceso::emitir_codigo( self::P2, '203.0.113.9' ) );
		$this->assertSame( 1, $this->db->vivos( self::P2 ) );
		$this->assertSame( 'area', ANPA_Socios_Acceso::destino( self::P2 ) );
	}

	public function test_a_link_past_72_hours_confirms_nothing(): void {
		$t = $this->p2_pendente();
		foreach ( $GLOBALS['anpa_test_transients'] as $k => $v ) {
			if ( 0 === strpos( (string) $k, ANPA_Socios_Enlace::PREFIXO ) ) {
				$GLOBALS['anpa_test_transients'][ $k ]['expira'] = time() - 1;
			}
		}
		$e = ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => $t ) ) );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 'anpa_enlace_invalido', $e->get_error_code() );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ), 'still pending' );
	}

	public function test_a_wrong_token_a_login_link_and_a_link_of_another_address_change_nothing(): void {
		$t = $this->p2_pendente();
		$e = ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => str_repeat( 'z', 43 ) ) ) );
		$this->assertSame( 'anpa_enlace_invalido', $e->get_error_code() );
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::sen_confirmar( self::P2 ) );

		// A login link of a member is not accepted by this route (and the route of the login refuses this one).
		$login = ANPA_Socios_Enlace::novo_token();
		ANPA_Socios_Enlace::gardar( $login, array( 'email' => self::P1, 'ambito' => 'area', 'cod' => 100, 'expira' => time() + 600 ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => $login ) ) ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_enlace( $this->peticion( array( 'token' => $t ) ) ), 'a confirmation link never opens a session' );
		$this->assertSame( array(), $this->db->sesions );
		$this->assertNotNull( ANPA_Socios_Enlace::ler( $t ), 'not used up by the refused calls' );

		// The address changed after the mail: the old link confirms nothing.
		$this->db->socios[101]['email'] = 'nova@example.com';
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => $t ) ) ) );
		$this->assertSame( 1, (int) $this->db->socios[101]['email_sen_confirmar'] );
	}

	public function test_a_new_link_kills_the_old_one(): void {
		$vello = $this->p2_pendente();
		$this->assertTrue( ANPA_Socios_Confirmacion_P2::enviar( 101, self::P2, 'Nai' ) );
		$novo = $this->token_do_correo();
		$this->assertNotSame( $vello, $novo );
		$this->assertNull( ANPA_Socios_Enlace::ler( $vello ) );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => $vello ) ) ) );
		$this->assertInstanceOf( WP_REST_Response::class, ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => $novo ) ) ) );
	}

	// ── The template ──────────────────────────────────────────────────

	public function test_the_template_is_registered_editable_in_galician_with_the_link_block(): void {
		$id = 'confirmacion_segundo_proxenitor';
		$d  = ANPA_Socios_Email_Template_Store::get_default( $id );
		$this->assertStringContainsString( 'Confirma o teu correo', $d['subject'] );
		$this->assertContains( 'enlace_html', ANPA_Socios_Email_Template_Store::get_variables( $id )['html'] );
		$this->assertSame( array( 'enlace_html' ), ANPA_Socios_Plantillas_Obrigatorias::de( $id, 'html' ) );
		$this->assertSame( 'socios', ANPA_Socios_Plantillas_Catalogo::ficha( $id )['grupo'] );
		$this->assertNotSame( 'outros', ANPA_Socios_Plantillas_Catalogo::ficha( $id )['grupo'] );
		$this->assertSame( array(), ANPA_Socios_Plantillas_Mostras::sen_mostra( ANPA_Socios_Email_Template_Store::get_variables( $id )['html'], $id ) );

		// A copy edited without the placeholder still carries the button.
		update_option( 'anpa_socios_email_templates', array( $id => array( 'subject' => 'Texto propio', 'html' => '<p>Boas</p>', 'text' => 'Boas', 'modified' => '2026-12-01 10:00:00' ) ) );
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		ANPA_Socios_Confirmacion_P2::enviar( 101, self::P2 );
		$this->assertStringContainsString( 'Texto propio', $this->mails()[0]['subject'] );
		$this->assertStringContainsString( 'Confirmar o meu correo', $this->mails()[0]['message'] );
		$this->assertSame( 1, substr_count( $this->mails()[0]['message'], 'tipo=confirmar"' ), 'the button once' );
	}

	// ── Resend ────────────────────────────────────────────────────────

	public function test_the_first_parent_resends_from_the_area_with_a_limit(): void {
		$vello = $this->p2_pendente();
		$GLOBALS['anpa_paso3_mails'] = array();
		$pet = $this->peticion( array( '_anpa_area_profile' => $this->perfil_p1() ) );
		// 1.130.0: the first mail already counts, so ENVIOS_HORA - 1 resends are left in the hour.
		for ( $i = 2; $i <= ANPA_Socios_Confirmacion_P2::ENVIOS_HORA; $i++ ) {
			$r = ANPA_Socios_Area_REST::handle_reenviar_p2( $pet );
			$this->assertInstanceOf( WP_REST_Response::class, $r, 'send ' . $i );
			$this->assertSame( array( 'enviado' => true ), $r->get_data() );
		}
		$this->assertCount( ANPA_Socios_Confirmacion_P2::ENVIOS_HORA - 1, $this->mails() );
		$this->assertSame( self::P2, $this->mails()[0]['to'] );
		$this->assertNull( ANPA_Socios_Enlace::ler( $vello ), 'the old link stopped working' );

		$e = ANPA_Socios_Area_REST::handle_reenviar_p2( $pet );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 'anpa_area_rate_limited', $e->get_error_code() );
		$this->assertSame( 429, $e->get_error_data()['status'] );
		$this->assertCount( ANPA_Socios_Confirmacion_P2::ENVIOS_HORA - 1, $this->mails(), 'the refused one sent nothing' );
	}

	public function test_resend_from_the_area_is_refused_when_nothing_is_pending_or_there_is_no_session(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 0 );
		$e = ANPA_Socios_Area_REST::handle_reenviar_p2( $this->peticion( array( '_anpa_area_profile' => $this->perfil_p1() ) ) );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 'anpa_p2_nada_pendente', $e->get_error_code() );
		$this->assertSame( 409, $e->get_error_data()['status'] );
		$this->assertSame( array(), $this->mails() );
		$this->assertSame( 401, ANPA_Socios_Area_REST::handle_reenviar_p2( $this->peticion( array() ) )->get_error_data()['status'] );
		$this->assertStringContainsString( "'/area/me/proxenitor2/reenviar'", $this->src( 'includes/class-anpa-socios-area-rest.php' ) );
	}

	public function test_the_area_shows_the_pending_state_and_the_button(): void {
		$this->db->add( 101, self::P2, 100, 'secundario', 1 );
		$p = $this->priv( 'ANPA_Socios_Area_REST', 'format_profile', array( $this->perfil_p1() ) );
		$this->assertTrue( $p['segundo_proxenitor']['email_sen_confirmar'] );
		$this->db->socios[101]['email_sen_confirmar'] = 0;
		$p = $this->priv( 'ANPA_Socios_Area_REST', 'format_profile', array( $this->perfil_p1() ) );
		$this->assertFalse( $p['segundo_proxenitor']['email_sen_confirmar'] );
		$page = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$this->assertStringContainsString( 'data-p2-pendente', $page );
		$this->assertStringContainsString( 'Pendente de confirmar', $page );
		$this->assertStringContainsString( 'Reenviar confirmación', $page );
		$this->assertStringContainsString( 'data-p2-reenviar-url', $page );
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( 'p2.email_sen_confirmar', $js );
		$this->assertStringContainsString( 'proxenitor2-reenviar', $js );
	}

	public function test_the_junta_resends_from_the_admin_with_the_same_limit_and_an_audit_row(): void {
		$this->p2_pendente();
		$GLOBALS['anpa_paso3_mails'] = array();
		$pet = $this->peticion( array( 'email' => rawurlencode( self::P1 ), ANPA_Socios_Admin_Shared::REQ_PARAM_EMAIL => 'admin@example.com', ANPA_Socios_Admin_Shared::REQ_PARAM_ROL => 'admin_wp' ) );
		$r   = ANPA_Socios_Admin_Socios_Handler::reenviar_confirmacion_p2( $pet );
		$this->assertInstanceOf( WP_REST_Response::class, $r );
		$this->assertSame( array( 'enviado' => true, 'email' => self::P2 ), $r->get_data() );
		$this->assertCount( 1, $this->mails() );
		$this->assertSame( 'proxenitor2_reenvio', end( $this->db->audit )['accion'] );
		$this->assertStringContainsString( "'proxenitor2_reenvio'", $this->src( 'includes/lib/class-anpa-socios-auditoria.php' ) );

		// 1.130.0: first mail + this resend already count; the rest of the hourly cap remains.
		for ( $i = 3; $i <= ANPA_Socios_Confirmacion_P2::ENVIOS_HORA; $i++ ) {
			$this->assertInstanceOf( WP_REST_Response::class, ANPA_Socios_Admin_Socios_Handler::reenviar_confirmacion_p2( $pet ) );
		}
		$e = ANPA_Socios_Admin_Socios_Handler::reenviar_confirmacion_p2( $pet );
		$this->assertInstanceOf( WP_Error::class, $e );
		$this->assertSame( 429, $e->get_error_data()['status'] );
	}

	public function test_the_admin_resend_refuses_a_confirmed_or_missing_second_parent_and_sends_nothing(): void {
		$sen = $this->peticion( array( 'email' => self::P1 ) );
		$e   = ANPA_Socios_Admin_Socios_Handler::reenviar_confirmacion_p2( $sen );
		$this->assertSame( 409, $e->get_error_data()['status'], 'no second parent' );
		$this->db->add( 101, self::P2, 100, 'secundario', 0 );
		$this->assertSame( 409, ANPA_Socios_Admin_Socios_Handler::reenviar_confirmacion_p2( $sen )->get_error_data()['status'], 'already confirmed' );
		$this->assertSame( 404, ANPA_Socios_Admin_Socios_Handler::reenviar_confirmacion_p2( $this->peticion( array( 'email' => 'ninguen@example.com' ) ) )->get_error_data()['status'] );
		$this->assertSame( 400, ANPA_Socios_Admin_Socios_Handler::reenviar_confirmacion_p2( $this->peticion( array( 'email' => 'non-e-correo' ) ) )->get_error_data()['status'] );
		$this->assertSame( array(), $this->mails() );
	}

	public function test_the_admin_route_is_master_only_and_the_screen_uses_the_nonce_helper(): void {
		$h = $this->src( 'includes/class-anpa-socios-admin-socios-handler.php' );
		$this->assertMatchesRegularExpression( "#'/socio/\(\?P<email>\[\^/\]\+\)/p2/reenviar', array\(\s*'methods'\s*=>\s*WP_REST_Server::CREATABLE,\s*'callback'\s*=>\s*array\( __CLASS__, 'reenviar_confirmacion_p2' \),\s*'permission_callback'\s*=>\s*array\( 'ANPA_Socios_Admin_Shared', 'permission_master' \)#", $h );
		$js = $this->src( 'assets/js/admin-management.js' );
		$this->assertStringContainsString( "'/p2/reenviar', { method: 'POST'", $js );
		$this->assertStringContainsString( "headers = { 'X-WP-Nonce': nonce }", $js, 'anpaAdminFetch sends the REST nonce' );
		$this->assertStringContainsString( 'pendente de confirmar', $js );
		$this->assertStringNotContainsString( 'admin_post_anpa_p2', $h . $this->src( 'includes/class-anpa-socios-confirmacion-p2.php' ), 'not an admin-post handler' );
	}

	public function test_the_admin_screen_gets_the_state_in_the_detail_and_the_list(): void {
		$h = $this->src( 'includes/class-anpa-socios-admin-socios-handler.php' );
		$this->assertSame( 2, substr_count( $h, "'email_sen_confirmar' => 1 === (int)" ) , 'detail and list' );
		$this->assertStringContainsString( 'email_sen_confirmar FROM {$table} WHERE rol', $h );
	}

	public function test_help_and_changelog_explain_it_in_galician(): void {
		$c = $this->src( 'CHANGELOG.md' );
		$this->assertStringContainsString( 'Segundo proxenitor/titor', $c );
		$this->assertStringContainsString( 'pendente de confirmar', $c );
		$this->assertStringContainsString( '72 horas', $c );
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringContainsString( 'confirmacion_segundo_proxenitor', $s );
		$this->assertStringContainsString( 'Reenviar confirmación', $s );
	}
}

/** Thin alias so the test reads the trimesters handler's recipients without loading that handler. */
final class ANPA_Socios_Admin_Trimestres_Handler_Alias {
	public static function activos(): array {
		return ANPA_Socios_DB::emails_socios_activos();
	}

	// ── 1.130.0 (T9d): only a failed confirmation uses the per-IP budget ──

	public function test_130_confirmations_do_not_consume_the_ip_limit_but_failed_ones_do(): void {
		$chave = 'anpa_vcode_ip_' . ANPA_Socios_Ip::chave( '203.0.113.9' );
		for ( $i = 0; $i < 22; $i++ ) {
			$this->db->socios = array();
			$this->db->add( 100, self::P1, 100, 'principal' );
			$GLOBALS['anpa_paso3_mails'] = array();
			$t = $this->p2_pendente();
			$r = ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => $t ) ) );
			$this->assertInstanceOf( WP_REST_Response::class, $r, 'confirmation #' . $i . ' (22 > the 20/h of the code check)' );
			unset( $GLOBALS['anpa_test_transients']['anpa_p2_reenvio_101'] ); // Keep the resend cap out of this test.
		}
		$this->assertArrayNotHasKey( $chave, $GLOBALS['anpa_test_transients'], 'successful confirmations count nothing' );

		for ( $i = 0; $i < 20; $i++ ) {
			$e = ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => str_repeat( 'z', 43 ) ) ) );
			$this->assertSame( 400, $e->get_error_data()['status'] );
		}
		$this->assertCount( 20, $GLOBALS['anpa_test_transients'][ $chave ], 'every failed attempt counts' );
		$e = ANPA_Socios_Area_REST::handle_confirmar_p2( $this->peticion( array( 'token' => str_repeat( 'z', 43 ) ) ) );
		$this->assertSame( 429, $e->get_error_data()['status'] );
	}
}
