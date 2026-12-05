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

/** In-memory $wpdb holding area-session rows and one member, applying the session UPDATE. */
final class ANPA_Socios_Sesion1130_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $insert_id  = 0;
	/** @var array<string,array<string,mixed>> Rows by token digest. */
	public $sesions = array();
	/** @var array<int,string> Every sliding UPDATE received. */
	public $updates = array();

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
		return false !== strpos( (string) $q, 'GET_LOCK' ) ? 1 : null;
	}

	public function query( $q ) {
		if ( 1 === preg_match( "/UPDATE .*anpa_area_sessions SET usage_count = LEAST\( usage_count \+ 1, (\d+) \), expires_at = '([^']+)' WHERE id = (\d+)/", $q, $m ) ) {
			$this->updates[] = $q;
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

	public function test_the_browser_idle_limit_is_two_hours_and_each_call_extends_the_local_expiry(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( 'var IDLE_LIMIT_MS = 2 * 60 * 60 * 1000;', $js );
		$this->assertStringContainsString( 'var SESSION_MAX_MS = 24 * 60 * 60 * 1000;', $js );
		$this->assertMatchesRegularExpression( '/function extendAreaToken\(\) \{.*Math\.min\(Date\.now\(\) \+ IDLE_LIMIT_MS, issued \+ SESSION_MAX_MS\)/s', $js );
		$this->assertMatchesRegularExpression( '/areaCall && response\.ok\) \{\s*extendAreaToken\(\);/', $js );
		$this->assertStringContainsString( 'saveAreaToken(areaToken, session.expires_in || 7200);', $js, 'the server expiry is stored' );
		$this->assertStringContainsString( 'Math.min(Date.now() + 7200000, issued + 86400000)', $this->src( 'assets/js/unified.js' ) );
	}
}
