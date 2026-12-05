<?php
/**
 * 1.130.0 (S1, L2): the member-area session closes after 2 h without use (each
 * valid call slides the expiry), lasts at most 24 h from issue and has no
 * 100-use cap. The browser mirrors it and any 401 returns to the login.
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

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-ip.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-area-rest.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-rate-limiter.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-verificacion-rest.php';

/** In-memory $wpdb holding area-session rows and one member, applying the session UPDATE. */
final class ANPA_Socios_Sesion1130_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $insert_id  = 0;
	/** @var array<string,array<string,mixed>> Rows by token digest. */
	public $sesions = array();
	/** @var array<int,string> Every sliding UPDATE received. */
	public $updates = array();
	/** @var bool Report 0 rows for the sliding UPDATE whatever it matches (row gone between SELECT and UPDATE). */
	public $forzar_cero = false;
	/** @var bool Pretend the row also vanished for the re-check SELECT. */
	public $fila_desaparece = false;
	/** @var mixed What GET_LOCK answers. */
	public $lock = 1;

	public function prepare( $q, ...$args ) {
		$i = 0;
		return (string) preg_replace_callback( '/%[sd]/', static function ( $m ) use ( &$i, $args ) {
			$v = $args[ $i++ ] ?? '';
			return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'";
		}, (string) $q );
	}

	public function get_row( $q, $output = null ) {
		if ( false !== strpos( $q, 'anpa_area_sessions' ) ) {
			return $this->sesions[ (string) preg_replace( "/^.*token_digest = '([0-9a-f]+)'.*$/s", '$1', $q ) ] ?? null;
		}
		if ( false !== strpos( $q, 'anpa_socios' ) ) {
			return array( 'id' => 1, 'email' => 'ex@example.com', 'nome' => 'Ex', 'apelidos' => '', 'nif' => '', 'telefono' => '', 'estado' => 'activo', 'rol' => 'socio', 'familia_id' => 1, 'rol_familia' => '', 'baixa_estado' => '', 'baixa_solicitada_en' => '', 'creado_en' => '', 'actualizado_en' => '', 'email_sen_confirmar' => 0 );
		}
		return null;
	}

	public function get_var( $q ) {
		if ( 0 === strpos( (string) $q, 'SELECT 1 FROM' ) ) {
			return $this->fila_desaparece ? null : '1';
		}
		return false !== strpos( (string) $q, 'GET_LOCK' ) ? $this->lock : null;
	}

	public function query( $q ) {
		if ( 1 === preg_match( "/UPDATE .*anpa_area_sessions SET usage_count = LEAST\( usage_count \+ 1, (\d+) \), expires_at = '([^']+)' WHERE id = (\d+)/", $q, $m ) ) {
			$this->updates[] = $q;
			if ( $this->forzar_cero ) {
				return 0;
			}
			foreach ( $this->sesions as $k => $r ) {
				if ( (int) $r['id'] === (int) $m[3] ) {
					$this->sesions[ $k ]['usage_count'] = min( (int) $r['usage_count'] + 1, (int) $m[1] );
					$this->sesions[ $k ]['expires_at']  = $m[2];
					return 1;
				}
			}
			return 0;
		}
		return 1;
	}

	public function insert( $table, $data, $format = null ) {
		$data['id']                             = count( $this->sesions ) + 1;
		$this->sesions[ $data['token_digest'] ] = $data;
		return 1;
	}

	public function delete( $table, $where, $format = null ) {
		foreach ( $this->sesions as $k => $r ) {
			if ( (int) $r['id'] === (int) $where['id'] ) {
				unset( $this->sesions[ $k ] );
			}
		}
		return 1;
	}
}

final class Test_ANPA_Socios_Sesion_Inactividade_1130 extends TestCase {

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Socios_Sesion1130_Wpdb */
	private $db;
	/** @var array<string,mixed> */
	private $server_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes   = $GLOBALS['wpdb'] ?? null;
		$this->server_antes = $_SERVER;
		$this->db           = new ANPA_Socios_Sesion1130_Wpdb();
		$GLOBALS['wpdb']    = $this->db;
		$GLOBALS['anpa_test_transients'] = array();
		$_SERVER['REMOTE_ADDR']          = '203.0.113.9';
		$_SERVER['HTTP_USER_AGENT']      = 'PHPUnit';
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		$_SERVER         = $this->server_antes;
		unset( $GLOBALS['anpa_test_transients'] );
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	/** Issues a real member session. */
	private function emitir(): array {
		$r = ANPA_Socios_Area_REST::issue_session( ANPA_Socios_DB::tabela_sesions(), 'ex@example.com' );
		$this->assertIsArray( $r );
		return $r;
	}

	private function chamar( string $token ) {
		$req          = new WP_REST_Request();
		$req->headers = array( 'x-anpa-area-token' => $token );
		return ANPA_Socios_Area_REST::permission_area_session( $req );
	}

	/** The only stored row. */
	private function fila(): array {
		return array_values( $this->db->sesions )[0];
	}

	/** Sets the stored issue time and expiry as if the session was issued / last used that long ago. */
	private function envellecer( int $desde_emision, int $desde_ultimo_uso ): void {
		$k = array_key_first( $this->db->sesions );
		$this->db->sesions[ $k ]['created_at'] = date( 'Y-m-d H:i:s', time() - $desde_emision );
		$this->db->sesions[ $k ]['expires_at'] = date( 'Y-m-d H:i:s', time() - $desde_ultimo_uso + 7200 );
	}

	public function test_issue_session_expires_in_is_two_hours_and_stores_the_issue_time(): void {
		$r = $this->emitir();
		$this->assertSame( 7200, $r['expires_in'] );
		$this->assertSame( 7200, ANPA_Socios_Area_REST::SESSION_IDLE_TTL );
		$this->assertSame( 86400, ANPA_Socios_Area_REST::SESSION_TTL );
		$fila = $this->fila();
		$this->assertEqualsWithDelta( time() + 7200, strtotime( $fila['expires_at'] ), 5 );
		$this->assertEqualsWithDelta( time(), strtotime( $fila['created_at'] ), 5, 'the issue time is stored for the 24 h limit' );
	}

	public function test_a_valid_call_slides_the_idle_expiry_in_the_same_update(): void {
		$t = $this->emitir()['session_token'];
		$this->envellecer( 3600, 3600 ); // issued 1 h ago, last used 1 h ago: 1 h of idle left.
		$this->assertEqualsWithDelta( time() + 3600, strtotime( $this->fila()['expires_at'] ), 5 );

		$this->assertTrue( $this->chamar( $t ) );
		$this->assertCount( 1, $this->db->updates, 'one UPDATE per call' );
		$this->assertStringContainsString( 'usage_count', $this->db->updates[0] );
		$this->assertStringContainsString( 'expires_at', $this->db->updates[0] );
		$this->assertEqualsWithDelta( time() + 7200, strtotime( $this->fila()['expires_at'] ), 5, 'slid back to now + 2 h' );
		$this->assertSame( 1, (int) $this->fila()['usage_count'] );
	}

	public function test_more_than_two_hours_idle_refuses_the_session_and_removes_it(): void {
		$t = $this->emitir()['session_token'];
		$this->envellecer( 3 * 3600, 3 * 3600 ); // last used 3 h ago.
		$r = $this->chamar( $t );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_area_invalid', $r->get_error_code() );
		$this->assertSame( 401, $r->get_error_data()['status'] );
		$this->assertSame( array(), $this->db->sesions );
		$this->assertSame( array(), $this->db->updates, 'a refused call writes nothing' );
	}

	public function test_the_24_hour_limit_holds_even_with_constant_use(): void {
		$t = $this->emitir()['session_token'];
		// Issued 23 h 30 min ago, used a minute ago: inside both limits.
		$this->envellecer( 23 * 3600 + 1800, 60 );
		$this->assertTrue( $this->chamar( $t ) );
		$this->assertEqualsWithDelta( time() + 1800, strtotime( $this->fila()['expires_at'] ), 5, 'the slide stops at issue + 24 h, not now + 2 h' );

		// 25 h after issue, even if used a minute ago: refused.
		$this->envellecer( 25 * 3600, 60 );
		$r = $this->chamar( $t );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_area_invalid', $r->get_error_code() );
		$this->assertSame( array(), $this->db->sesions );
	}

	public function test_many_calls_do_not_expire_the_session(): void {
		$t = $this->emitir()['session_token'];
		for ( $i = 1; $i <= 150; $i++ ) {
			$GLOBALS['anpa_test_transients'] = array(); // the 60/min IP limit is a separate rule (spread over time in real use).
			$this->assertTrue( true === $this->chamar( $t ), 'call #' . $i );
		}
		$this->assertSame( 150, (int) $this->fila()['usage_count'] );
		$this->assertGreaterThan( 150, (int) $this->fila()['max_uses'] );
	}

	public function test_empresa_sessions_keep_the_fixed_24_hours_and_the_cap(): void {
		$r = ANPA_Socios_Area_REST::issue_session( $this->db->prefix . 'anpa_area_sessions_empresas', 'e@example.com' );
		$this->assertSame( 86400, $r['expires_in'] );
		$this->assertSame( 100, $r['max_uses'] );
		$this->assertArrayNotHasKey( 'created_at', $this->fila(), 'the other surfaces are issued as before' );
	}

	public function test_the_browser_clears_the_token_and_returns_to_login_on_any_401(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertMatchesRegularExpression( '/areaCall && response\.status === 401\) \{\s*areaSessionExpired\(root\);\s*return null;/', $js, 'callJson/tokenRequest' );
		$this->assertMatchesRegularExpression( '/function areaSessionExpired\(root\) \{\s*clearAreaToken\(\);/', $js );
		$this->assertStringContainsString( "showSocioLoggedOut(__( 'A túa sesión caducou. Volve entrar.', 'anpa-socios' ), 'error');", $js );
		$this->assertMatchesRegularExpression( '/root\._anpaSessionExpired = function \(\) \{[^}]*areaToken = \'\';/s', $js );
		$this->assertStringContainsString( 'if (r.status === 401) { areaSessionExpired(root); return null; }', $js, 'the direct fetch calls too' );

		$uni = $this->src( 'assets/js/unified.js' );
		$this->assertMatchesRegularExpression( '/token && res\.status === 401\) \{[^}]*clearAllTokens\(\);[^}]*A túa sesión caducou\. Volve entrar\./s', $uni );
	}

	// 1.130.0 (LXC run, check g): «Os meus datos» made no server call, so after expiry it
	// kept showing the stored profile. Opening it now refreshes /area/me, whose 401 returns to login.
	public function test_opening_my_data_asks_the_server_so_an_expired_session_returns_to_login(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertMatchesRegularExpression( "/step === 'profile'\) \{\s*showStep\(root, 'profile'\);(?:\s*\/\/[^
]*)*\s*if \(areaToken && root\.dataset\.profileUrl\) \{\s*tokenRequest\('GET', root\.dataset\.profileUrl, areaToken, null, root\)/s", $js );
	}

	public function test_the_browser_idle_limit_is_two_hours_and_each_call_extends_the_local_expiry(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( 'var IDLE_LIMIT_MS = 2 * 60 * 60 * 1000;', $js );
		$this->assertStringContainsString( 'var SESSION_MAX_MS = 24 * 60 * 60 * 1000;', $js );
		$this->assertMatchesRegularExpression( '/function extendAreaToken\(\) \{.*Math\.min\(Date\.now\(\) \+ IDLE_LIMIT_MS, issued \+ SESSION_MAX_MS\)/s', $js );
		$this->assertMatchesRegularExpression( '/areaCall && response\.ok\) \{\s*extendAreaToken\(\);/', $js );
		$this->assertStringContainsString( 'saveAreaToken(areaToken, session.expires_in || 7200);', $js, 'the server expiry is stored' );
		$this->assertStringContainsString( 'Math.min(Date.now() + 7200000, issued + 86400000)', $this->src( 'assets/js/unified.js' ) );
	}

	private function assertRefusada( $r ): void {
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_area_invalid', $r->get_error_code() );
		$this->assertSame( 401, $r->get_error_data()['status'] );
	}

	public function test_an_update_that_changes_nothing_because_the_row_is_gone_is_refused(): void {
		$t = $this->emitir()['session_token'];
		$this->db->forzar_cero     = true;
		$this->db->fila_desaparece = true;
		$this->assertRefusada( $this->chamar( $t ) );
		$this->assertStringContainsString( 'AND expires_at >', $this->db->updates[0], 'the UPDATE is guarded by the expiry' );
	}

	public function test_a_zero_row_update_on_a_live_row_is_a_noop_not_a_refusal(): void {
		$t = $this->emitir()['session_token'];
		$this->db->forzar_cero = true; // the re-check still finds the row.
		$this->assertTrue( $this->chamar( $t ) );
	}

	public function test_the_last_call_before_the_usage_cap_is_still_accepted(): void {
		$t = $this->emitir()['session_token'];
		$k = array_key_first( $this->db->sesions );
		$this->db->sesions[ $k ]['usage_count'] = ANPA_Socios_Area_REST::SESSION_MEMBER_MAX_USES - 1;
		$this->assertTrue( $this->chamar( $t ) );
		$this->assertSame( ANPA_Socios_Area_REST::SESSION_MEMBER_MAX_USES, (int) $this->fila()['usage_count'] );
	}

	public function test_a_missing_issue_time_is_refused(): void {
		$t = $this->emitir()['session_token'];
		$k = array_key_first( $this->db->sesions );
		$this->db->sesions[ $k ]['created_at'] = null;
		$this->assertRefusada( $this->chamar( $t ) );
		$this->assertSame( array(), $this->db->sesions );
		$this->assertSame( array(), $this->db->updates );
	}

	public function test_an_unparseable_issue_time_is_refused(): void {
		$t = $this->emitir()['session_token'];
		$k = array_key_first( $this->db->sesions );
		$this->db->sesions[ $k ]['created_at'] = 'nonsense';
		$this->assertRefusada( $this->chamar( $t ) );
	}

	public function test_a_row_issued_25_hours_ago_is_refused_even_with_a_fresh_idle_expiry(): void {
		$t = $this->emitir()['session_token'];
		$this->envellecer( 25 * 3600, 60 );
		$this->assertRefusada( $this->chamar( $t ) );
	}

	public function test_a_row_from_before_the_upgrade_is_refused_and_removed(): void {
		$t = $this->emitir()['session_token'];
		$k = array_key_first( $this->db->sesions );
		$this->db->sesions[ $k ]['created_at'] = date( 'Y-m-d H:i:s', time() - 4 * 3600 );
		$this->db->sesions[ $k ]['expires_at'] = date( 'Y-m-d H:i:s', time() + 20 * 3600 ); // issue + 24 h, the old rule.
		$this->assertRefusada( $this->chamar( $t ) );
		$this->assertSame( array(), $this->db->sesions );
		$this->assertSame( array(), $this->db->updates );
	}

	public function test_a_session_issued_by_the_new_code_is_not_locked_out(): void {
		$t = $this->emitir()['session_token'];
		$this->assertTrue( $this->chamar( $t ) );
		$this->assertTrue( $this->chamar( $t ) );
	}

	public function test_the_browser_keeps_30_minutes_idle_for_empresa_and_2_hours_for_members(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( 'var EMPRESA_IDLE_LIMIT_MS = 30 * 60 * 1000;', $js );
		$this->assertStringContainsString( 'var IDLE_LIMIT_MS = 2 * 60 * 60 * 1000;', $js );
		$this->assertMatchesRegularExpression( '/function idleLimitMs\(\) \{\s*return areaToken \? IDLE_LIMIT_MS : EMPRESA_IDLE_LIMIT_MS;/', $js );
		$this->assertStringContainsString( 'setTimeout(idleExpire, idleLimitMs());', $js );
		$this->assertStringContainsString( 'Math.max(0, idleLimitMs() - IDLE_WARN_MS)', $js );
	}

	public function test_a_failed_link_or_confirmation_is_counted_even_without_the_lock(): void {
		foreach ( array( 'includes/class-anpa-socios-acceso.php', 'includes/class-anpa-socios-confirmacion-p2.php' ) as $f ) {
			$this->assertStringContainsString( 'limite_ip_verificacion( $ip, true, true );', $this->src( $f ), $f );
		}
		$this->db->lock = 0;
		$chave          = 'anpa_vcode_ip_' . ANPA_Socios_Ip::chave( '203.0.113.9' );
		$this->assertFalse( ANPA_Socios_Verificacion_REST::limite_ip_verificacion( '203.0.113.9', false ), 'check-only still fails closed without the lock' );
		$this->assertFalse( ANPA_Socios_Verificacion_REST::limite_ip_verificacion( '203.0.113.9' ), 'a plain count fails closed too' );
		$this->assertArrayNotHasKey( $chave, $GLOBALS['anpa_test_transients'] );
		$this->assertTrue( ANPA_Socios_Verificacion_REST::limite_ip_verificacion( '203.0.113.9', true, true ) );
		$this->assertCount( 1, $GLOBALS['anpa_test_transients'][ $chave ], 'the failure is recorded without the lock' );
	}
}
