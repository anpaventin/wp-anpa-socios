<?php
/**
 * 1.128.0 security hardening (T3): S9 reactivation state, S10 update package
 * checksum, S11 future offers are not announced, S12 uninstall removes the shop
 * images, S13 atomic collaborator limit / encrypted Telegram token / passphrase
 * attempts / crypto key notice, S16 backup restore checks, S17 import report
 * without innerHTML, S18 nginx note, and the company session limit (S8 aligned).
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
if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ) {
		return trim( (string) $email );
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
// Update download and file helpers.
if ( ! function_exists( 'download_url' ) ) {
	function download_url( $url ) {
		$GLOBALS['anpa_t3_descargas'][] = $url;
		return $GLOBALS['anpa_t3_ficheiro'] ?? new WP_Error( 'sen_ficheiro', 'sen ficheiro' );
	}
}
if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( $f ) {
		if ( is_file( $f ) || is_link( $f ) ) {
			unlink( $f );
		}
	}
}
// Media library stubs shared with Test_ANPA_Socios_Revision_1117_Colab (same semantics).
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		$GLOBALS['anpa_1117_get_posts_args'] = $args;
		$out = array();
		foreach ( (array) ( $GLOBALS['anpa_1117_adxuntos'] ?? array() ) as $id => $meta ) {
			$ok = true;
			foreach ( (array) ( $args['meta_query'] ?? array() ) as $k => $q ) {
				if ( 'relation' === $k || ! is_array( $q ) ) {
					continue;
				}
				$ten = isset( $meta[ $q['key'] ] );
				$ok  = $ok && ( 'EXISTS' === $q['compare'] ? $ten : ! $ten );
			}
			if ( $ok ) {
				$out[] = $id;
			}
		}
		return $out;
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return $GLOBALS['anpa_1117_adxuntos'][ (int) $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'wp_delete_attachment' ) ) {
	function wp_delete_attachment( $id, $force = false ) {
		$GLOBALS['anpa_1117_borrados'][] = (int) $id;
		unset( $GLOBALS['anpa_1117_adxuntos'][ (int) $id ] );
		return (object) array( 'ID' => (int) $id );
	}
}
if ( ! function_exists( 'wp_upload_dir' ) ) {
	function wp_upload_dir( $time = null, $create_dir = true, $refresh = false ) {
		return array( 'basedir' => (string) ( $GLOBALS['anpa_test_uploads'] ?? '' ), 'error' => false );
	}
}
if ( ! function_exists( '_get_cron_array' ) ) {
	function _get_cron_array() {
		return isset( $GLOBALS['anpa_test_cron'] ) && is_array( $GLOBALS['anpa_test_cron'] ) ? $GLOBALS['anpa_test_cron'] : array();
	}
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) {
		$GLOBALS['anpa_test_cache_borrado'][] = $group . ':' . $key;
		return true;
	}
}
if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite() {
		return false;
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-ip.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-area-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-rest.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-shared.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-banking-key.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-updater.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-management-page.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php';

/** In-memory $wpdb: records the statements and answers the few reads these paths make. */
final class ANPA_Socios_Seg1128_T3_Wpdb {
	public $prefix     = 'wp_';
	public $options    = 'wp_options';
	public $last_error = '';
	/** @var array<int,string> Named-lock statements, in order. */
	public $log = array();
	/** @var array<int,string> */
	public $queries = array();
	/** @var array<int,array<string,mixed>> */
	public $updates = array();
	/** @var array<int,array<string,mixed>> */
	public $inserts = array();
	/** @var array<string,mixed>|null Company row returned for anpa_empresas. */
	public $empresa = null;
	/** @var callable|null Called when a lock is taken (simulates a parallel request). */
	public $ao_bloquear = null;
	public $ret = 1;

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
		if ( false !== strpos( $q, 'GET_LOCK' ) ) {
			$this->log[] = 'GET_LOCK ' . $q;
			if ( null !== $this->ao_bloquear ) {
				( $this->ao_bloquear )();
			}
			return 1;
		}
		if ( false !== strpos( $q, 'RELEASE_LOCK' ) ) {
			$this->log[] = 'RELEASE_LOCK ' . $q;
			return 1;
		}
		return null;
	}

	public function get_row( $q, $output = null ) {
		if ( false !== strpos( $q, 'anpa_empresas' ) ) {
			return $this->empresa;
		}
		return null;
	}

	public function query( $q ) {
		$this->queries[] = $q;
		return $this->ret;
	}

	public function update( $table, $data, $where, $f = null, $wf = null ) {
		$this->updates[] = array( 'table' => $table, 'data' => $data, 'where' => $where );
		return 1;
	}

	public function insert( $table, $data, $format = null ) {
		$this->inserts[] = array( 'table' => $table, 'data' => $data );
		return 1;
	}

	public function get_col( $q ) {
		$this->queries[] = $q;
		return array();
	}

	public function esc_like( $t ) {
		return addcslashes( (string) $t, '_%\\' );
	}
}

final class Test_ANPA_Socios_Seguridade_1128_T3 extends TestCase {

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Socios_Seg1128_T3_Wpdb */
	private $db;
	/** @var array<string,mixed> */
	private $server_antes;
	/** @var array<int,string> Temporary files to remove. */
	private $temporais = array();

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes   = $GLOBALS['wpdb'] ?? null;
		$this->server_antes = $_SERVER;
		$this->db           = new ANPA_Socios_Seg1128_T3_Wpdb();
		$GLOBALS['wpdb']    = $this->db;
		$GLOBALS['anpa_test_transients'] = array();
		$GLOBALS['anpa_paso3_mails']     = array();
		$GLOBALS['anpa_t3_descargas']    = array();
		unset( $GLOBALS['anpa_t3_ficheiro'] );
		$_SERVER['REMOTE_ADDR']          = '203.0.113.9';
		$_SERVER['HTTP_USER_AGENT']      = 'PHPUnit';
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		$_SERVER         = $this->server_antes;
		foreach ( array( ANPA_Socios_Config::OPTION_TELEGRAM_TOKEN, ANPA_Socios_Config::OPTION_APPROVAL, 'anpa_socios_update_sha256' ) as $o ) {
			delete_option( $o );
		}
		foreach ( $this->temporais as $f ) {
			if ( is_file( $f ) ) {
				unlink( $f );
			}
		}
		$this->temporais = array();
		unset( $GLOBALS['anpa_test_transients'], $GLOBALS['anpa_paso3_mails'], $GLOBALS['anpa_t3_descargas'], $GLOBALS['anpa_t3_ficheiro'], $GLOBALS['anpa_1117_adxuntos'], $GLOBALS['anpa_1117_borrados'], $GLOBALS['anpa_test_uploads'] );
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

	/** Body of a function in a source file (up to the next method docblock). */
	private function fn( string $rel, string $nome ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t/**", (int) $i );
		return substr( $s, (int) $i, false === $j ? null : $j - (int) $i );
	}

	private function peticion( array $params ): WP_REST_Request {
		$r         = new WP_REST_Request();
		$r->params = $params;
		return $r;
	}

	private function ficheiro_temporal( string $contido ): string {
		$f = tempnam( sys_get_temp_dir(), 'anpa-t3-' );
		file_put_contents( $f, $contido );
		$this->temporais[] = $f;
		return $f;
	}

	// ── S9: reactivation never activates without the approval step ────

	/** @return array<string,array{0:string}> */
	public static function axustes_de_aprobacion(): array {
		return array( 'approval required' => array( '1' ), 'approval off' => array( '0' ) );
	}

	/**
	 * @dataProvider axustes_de_aprobacion
	 */
	public function test_s9_reactivation_only_moves_baixa_to_pendiente_alta( string $require_approval ): void {
		update_option( ANPA_Socios_Config::OPTION_APPROVAL, $require_approval );
		$email = 'familia@example.com';
		$GLOBALS['anpa_test_transients'][ ANPA_Socios_Area_Session::chave_token_fase1( 'tok-ok' ) ] = $email;
		$r = ANPA_Socios_Area_REST::handle_reactivar( $this->peticion( array( 'email' => $email, 'token' => 'tok-ok', '_ts' => time() - 30, 'website' => '' ) ) );
		$this->assertSame( 200, $r->get_status() );
		$this->assertCount( 1, $this->db->updates );
		$u = $this->db->updates[0];
		$this->assertSame( 'wp_anpa_socios', $u['table'] );
		$this->assertSame( 'pendiente_alta', $u['data']['estado'], 'never «activo»: an admin (or the approval) activates' );
		$this->assertNull( $u['data']['baixa_en'] );
		$this->assertSame( array( 'email' => $email, 'estado' => 'baixa' ), $u['where'], 'only a member in baixa' );
		$this->assertArrayNotHasKey( 'rol', $u['data'] );
		$this->assertFalse( get_transient( ANPA_Socios_Area_Session::chave_token_fase1( 'tok-ok' ) ), 'single-use token' );
	}

	public function test_s9_without_the_proof_of_the_address_nothing_changes(): void {
		update_option( ANPA_Socios_Config::OPTION_APPROVAL, '1' );
		foreach ( array( 'sen-token', 'tok-de-outro' ) as $token ) {
			$GLOBALS['anpa_test_transients'][ ANPA_Socios_Area_Session::chave_token_fase1( 'tok-de-outro' ) ] = 'outra@example.com';
			$r = ANPA_Socios_Area_REST::handle_reactivar( $this->peticion( array( 'email' => 'familia@example.com', 'token' => $token, '_ts' => time() - 30, 'website' => '' ) ) );
			$this->assertSame( 200, $r->get_status(), 'the same generic answer' );
		}
		$this->assertSame( array(), $this->db->updates );
		$this->assertSame( array(), $this->db->inserts );
	}

	public function test_s9_the_alta_that_follows_parks_the_family_when_approval_is_required(): void {
		$rest = $this->src( 'includes/class-anpa-socios-rest.php' );
		$this->assertStringContainsString( "\$needs_approval  = ANPA_Socios_Config::require_approval() && ! \$is_master_email;", $rest );
		$this->assertStringContainsString( "\$owner_estado    = \$needs_approval ? 'pendente_aprobacion' : 'activo';", $rest );
		$this->assertStringContainsString( "in_array( \$estado, array( 'activo', 'pendente_aprobacion' ), true ) ? \$estado : 'activo'", $rest, 'upsert never writes anything else' );
	}

	// ── S10: update package checksum ─────────────────────────────────

	const PAQUETE = 'https://github.com/anpaventin/wp-anpa-socios/releases/download/v1.128.0/wp-anpa-socios-1.128.0.zip';

	private function info( ?string $sha ): stdClass {
		$i               = new stdClass();
		$i->download_url = self::PAQUETE;
		if ( null !== $sha ) {
			$i->download_sha256 = $sha;
		}
		return $i;
	}

	public function test_s10_a_download_that_matches_the_published_sha256_is_handed_to_wordpress(): void {
		$f                           = $this->ficheiro_temporal( 'zip de proba' );
		$GLOBALS['anpa_t3_ficheiro'] = $f;
		$info                        = $this->info( strtoupper( hash( 'sha256', 'zip de proba' ) ) );
		$this->assertSame( $info, ANPA_Socios_Updater::remember_download_sha256( $info, array() ), 'the info goes on untouched' );
		$this->assertSame( $f, ANPA_Socios_Updater::verify_download( false, self::PAQUETE ) );
		$this->assertSame( array( self::PAQUETE ), $GLOBALS['anpa_t3_descargas'] );
		$this->assertFileExists( $f, 'a good package is kept for the install' );
	}

	public function test_s10_a_mismatch_refuses_the_update_with_a_plain_galician_error(): void {
		$f                           = $this->ficheiro_temporal( 'zip manipulado' );
		$GLOBALS['anpa_t3_ficheiro'] = $f;
		ANPA_Socios_Updater::remember_download_sha256( $this->info( hash( 'sha256', 'zip orixinal' ) ), array() );
		$r = ANPA_Socios_Updater::verify_download( false, self::PAQUETE );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_update_sha256', $r->get_error_code() );
		$this->assertStringContainsString( 'non se instalou nada', $r->get_error_message() );
		$this->assertFileDoesNotExist( $f, 'the rejected package is deleted' );
	}

	public function test_s10_a_malformed_published_value_also_refuses(): void {
		$f                           = $this->ficheiro_temporal( 'zip' );
		$GLOBALS['anpa_t3_ficheiro'] = $f;
		ANPA_Socios_Updater::remember_download_sha256( $this->info( 'abc' ), array() );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Updater::verify_download( false, self::PAQUETE ) );
		$this->assertFileDoesNotExist( $f );
	}

	public function test_s10_without_the_field_or_for_another_package_the_behaviour_is_the_old_one(): void {
		$GLOBALS['anpa_t3_ficheiro'] = $this->ficheiro_temporal( 'zip' );
		ANPA_Socios_Updater::remember_download_sha256( $this->info( null ), array() );
		// 1.132.0: «no sha256 published» used to install unchecked (assertFalse); now our package is refused (see Test_ANPA_Socios_Actualizador_1132).
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Updater::verify_download( false, self::PAQUETE ), 'no sha256 published: refused' );
		ANPA_Socios_Updater::remember_download_sha256( $this->info( hash( 'sha256', 'x' ) ), array() );
		$this->assertFalse( ANPA_Socios_Updater::verify_download( false, 'https://exemplo.org/outro.zip' ), 'a package that is not ours' );
		$this->assertSame( '/tmp/x.zip', ANPA_Socios_Updater::verify_download( '/tmp/x.zip', self::PAQUETE ), 'an earlier filter already answered' );
		$this->assertSame( array(), $GLOBALS['anpa_t3_descargas'], 'nothing was downloaded by us' );
		// A newer JSON without the field forgets the old value.
		ANPA_Socios_Updater::remember_download_sha256( $this->info( null ), array() );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Updater::verify_download( false, self::PAQUETE ), '1.132.0: forgetting the hash now means refusing our package' );
		$this->assertNull( ANPA_Socios_Updater::remember_download_sha256( null, array() ) );
	}

	public function test_s10_the_filters_are_hooked_with_the_slug(): void {
		$s = $this->src( 'includes/class-anpa-socios-updater.php' );
		$this->assertStringContainsString( "add_filter( 'puc_request_info_result-' . self::SLUG, array( __CLASS__, 'remember_download_sha256' ), 11, 2 );", $s );
		$this->assertStringContainsString( "add_filter( 'upgrader_pre_download', array( __CLASS__, 'verify_download' ), 10, 4 );", $s ); // 1.132.0: 4 args (hook_extra).
	}

	// ── S11: a future offer is not announced yet ─────────────────────

	public function test_s11_sacar_aprobadas_leaves_offers_that_start_later_unmarked(): void {
		$agora         = 1700000000; // 2023-11-14.
		$this->db->ret = 1;
		$this->assertSame( 1, ANPA_Socios_Colab_Service::sacar_aprobadas( $agora, array( 3, 4 ) ) );
		$this->assertCount( 1, $this->db->queries );
		$q = $this->db->queries[0];
		$this->assertStringContainsString( "SET publicada_ts = {$agora} WHERE estado = 'aprobada' AND publicada_ts = 0 AND id IN ( 3,4 )", $q );
		$this->assertStringContainsString( "AND ( valida_dende IS NULL OR valida_dende <= '2023-11-14' )", $q, 'starts today or before, or has no start date' );
		$this->db->queries = array();
		$this->assertSame( 0, ANPA_Socios_Colab_Service::sacar_aprobadas( $agora, array() ) );
		$this->assertSame( array(), $this->db->queries, 'no id, no statement' );
	}

	// ── S12: uninstall removes the shop images ───────────────────────

	public function test_s12_uninstall_deletes_every_image_the_shops_uploaded(): void {
		$GLOBALS['anpa_1117_adxuntos'] = array(
			10 => array( '_anpa_colab_comercio' => '3' ),
			11 => array( '_anpa_colab_comercio' => '3', '_anpa_colab_aprobada' => '1' ),
			12 => array(),
			13 => array( '_anpa_colab_aprobada' => '1' ),
		);
		$GLOBALS['anpa_1117_borrados'] = array();
		$GLOBALS['anpa_test_uploads']  = '';
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'anpa-socios/anpa-socios.php' );
		}
		require dirname( __DIR__ ) . '/uninstall.php';
		$this->assertSame( array( 10, 11 ), $GLOBALS['anpa_1117_borrados'], 'approved logos too; other attachments never' );
		$this->assertSame( array( 12, 13 ), array_keys( $GLOBALS['anpa_1117_adxuntos'] ) );
		$meta = $GLOBALS['anpa_1117_get_posts_args']['meta_query'];
		$this->assertCount( 1, $meta );
		$this->assertSame( '_anpa_colab_comercio', $meta[0]['key'] );
		$this->assertSame( 'attachment', $GLOBALS['anpa_1117_get_posts_args']['post_type'] );
	}

	public function test_s12_the_help_says_what_deleting_the_plugin_removes(): void {
		$h = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringContainsString( 'Ao borrar o plugin desde WordPress (Plugins → Borrar) bórrase o mesmo', $h );
		$this->assertStringContainsString( 'todas as imaxes que os establecementos subiron á mediateca', $h );
	}

	// ── S13: collaborator limit under a named lock ───────────────────

	private function limite( string $chave, int $max, int $segundos = 600 ): bool {
		return (bool) $this->priv( 'ANPA_Socios_Colab_REST', 'limite' )->invoke( null, $chave, $max, $segundos );
	}

	public function test_s13_limite_reads_and_writes_the_counter_under_one_named_lock(): void {
		$this->assertTrue( $this->limite( 'anpa_colab_x', 2 ) );
		$this->assertTrue( $this->limite( 'anpa_colab_x', 2 ) );
		$this->assertFalse( $this->limite( 'anpa_colab_x', 2 ), 'the third is over the limit' );
		$this->assertCount( 2, $GLOBALS['anpa_test_transients']['anpa_colab_x'], 'a refused request is not counted' );
		$this->assertCount( 6, $this->db->log, 'a lock and its release around each call, also the refused one' );
		$nomes = array();
		foreach ( $this->db->log as $i => $linha ) {
			$this->assertStringStartsWith( 0 === $i % 2 ? 'GET_LOCK' : 'RELEASE_LOCK', $linha );
			preg_match( "/LOCK\( '([^']+)'/", $linha, $m );
			$nomes[ $i ] = $m[1];
			$this->assertLessThanOrEqual( 64, strlen( $m[1] ), 'MySQL lock names are at most 64 characters' );
		}
		$this->assertSame( $nomes[0], $nomes[1], 'the same lock name taken and released' );
		$this->assertSame( 1, count( array_unique( $nomes ) ) );
	}

	public function test_s13_a_request_that_slipped_in_before_the_lock_is_seen(): void {
		// A parallel request writes its timestamp while we wait for the lock:
		// the count must be read after the lock, so the limit of 1 holds.
		$this->db->ao_bloquear = static function () {
			$GLOBALS['anpa_test_transients']['anpa_colab_corrida'] = array( time() );
		};
		$this->assertFalse( $this->limite( 'anpa_colab_corrida', 1 ) );
		$this->assertCount( 1, $GLOBALS['anpa_test_transients']['anpa_colab_corrida'], 'unchanged by the refused request' );
	}

	public function test_s13_the_adhesion_path_uses_limite_and_has_no_lock_of_its_own(): void {
		$f = $this->fn( 'includes/class-anpa-socios-colab-rest.php', 'handle_adhesion_enviar' );
		$this->assertStringContainsString( 'self::limite( $chave, self::ADHESION_EMAIL_DIA, DAY_IN_SECONDS )', $f );
		$this->assertStringNotContainsString( 'GET_LOCK', $f, 'the lock lives in limite() only' );
		$l = $this->fn( 'includes/class-anpa-socios-colab-rest.php', 'limite' );
		// 1.129.0: the lock moved to the shared helper; limite() reads and writes inside it.
		$this->assertStringNotContainsString( 'GET_LOCK', $l, 'the lock lives in the shared helper' );
		$this->assertLessThan( strpos( $l, 'get_transient( $chave )' ), strpos( $l, 'ANPA_Socios_Rate_Limiter::baixo_bloqueo(' ) );
		$this->assertLessThan( strpos( $l, 'set_transient(' ), strpos( $l, 'ANPA_Socios_Rate_Limiter::baixo_bloqueo(' ) );
		$h = $this->fn( 'includes/lib/class-anpa-socios-rate-limiter.php', 'baixo_bloqueo' );
		$this->assertLessThan( strpos( $h, '$paso()' ), strpos( $h, 'GET_LOCK' ) );
		$this->assertGreaterThan( strpos( $h, '$paso()' ), strpos( $h, 'RELEASE_LOCK' ) );
	}

	// ── S13: Telegram token encrypted ────────────────────────────────

	const TOKEN = '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsaw';

	public function test_s13_the_saved_token_is_encrypted_and_read_back(): void {
		$this->assertTrue( ANPA_Socios_Config::telegram_token_gardar( self::TOKEN ) );
		$gardado = (string) get_option( ANPA_Socios_Config::OPTION_TELEGRAM_TOKEN );
		$this->assertStringStartsWith( 'enc1:', $gardado );
		$this->assertStringNotContainsString( 'AAHdqTcv', $gardado );
		$this->assertStringNotContainsString( '123456789', $gardado );
		$this->assertSame( array( 'token' => self::TOKEN, 'orixe' => 'axustes' ), ANPA_Socios_Config::telegram_bot() );
		// Two saves of the same token never give the same stored text (fresh nonce).
		ANPA_Socios_Config::telegram_token_gardar( self::TOKEN );
		$this->assertNotSame( $gardado, (string) get_option( ANPA_Socios_Config::OPTION_TELEGRAM_TOKEN ) );
	}

	public function test_s13_a_token_saved_in_clear_by_an_older_version_is_migrated_on_read(): void {
		update_option( ANPA_Socios_Config::OPTION_TELEGRAM_TOKEN, self::TOKEN );
		$this->assertSame( array( 'token' => self::TOKEN, 'orixe' => 'axustes' ), ANPA_Socios_Config::telegram_bot(), 'still works' );
		$gardado = (string) get_option( ANPA_Socios_Config::OPTION_TELEGRAM_TOKEN );
		$this->assertStringStartsWith( 'enc1:', $gardado, 'now stored encrypted' );
		$this->assertStringNotContainsString( 'AAHdqTcv', $gardado );
		$this->assertSame( self::TOKEN, ANPA_Socios_Config::telegram_bot()['token'], 'and still readable' );
	}

	public function test_s13_a_damaged_encrypted_token_reads_as_no_token_and_is_never_shown(): void {
		update_option( ANPA_Socios_Config::OPTION_TELEGRAM_TOKEN, 'enc1:' . base64_encode( 'curto' ) . ':' . base64_encode( 'lixo' ) );
		$this->assertSame( array( 'token' => '', 'orixe' => '' ), ANPA_Socios_Config::telegram_bot() );
		update_option( ANPA_Socios_Config::OPTION_TELEGRAM_TOKEN, 'enc1:sen-separador' );
		$this->assertSame( '', ANPA_Socios_Config::telegram_bot()['token'] );
	}

	public function test_s13_the_settings_form_saves_through_the_encrypting_helper_only(): void {
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringContainsString( 'ANPA_Socios_Config::telegram_token_gardar( $token )', $s );
		$this->assertStringNotContainsString( 'update_option( ANPA_Socios_Config::OPTION_TELEGRAM_TOKEN', $s );
		$this->assertStringContainsString( "'telegram_token_non_cifrado'", $s );
	}

	// ── S13: backup passphrase attempts (already limited: pinned) ────

	public function test_s13_five_wrong_passphrases_lock_the_admin_for_fifteen_minutes(): void {
		$this->assertSame( 5, ANPA_Socios_Banking_Key::PASSPHRASE_MAX_FAILS );
		$this->assertSame( 900, ANPA_Socios_Banking_Key::PASSPHRASE_LOCK_SECONDS );
		for ( $i = 1; $i <= 4; $i++ ) {
			ANPA_Socios_Banking_Key::passphrase_failed( 'admin@example.com' );
			$this->assertFalse( ANPA_Socios_Banking_Key::passphrase_locked( 'admin@example.com' ), "after {$i}" );
		}
		ANPA_Socios_Banking_Key::passphrase_failed( 'admin@example.com' );
		$this->assertTrue( ANPA_Socios_Banking_Key::passphrase_locked( 'admin@example.com' ) );
		$this->assertFalse( ANPA_Socios_Banking_Key::passphrase_locked( 'outra@example.com' ), 'per user' );
		ANPA_Socios_Banking_Key::passphrase_succeeded( 'admin@example.com' );
		$this->assertFalse( ANPA_Socios_Banking_Key::passphrase_locked( 'admin@example.com' ), 'a right one clears it' );
	}

	// ── S13: notice when the key falls back to the salts ─────────────

	public function test_s13_the_notice_names_the_constant_and_says_how_to_define_it(): void {
		$this->assertFalse( defined( 'ANPA_SOCIOS_DATA_KEY' ), 'these tests run on the salt fallback' );
		$this->assertTrue( ANPA_Socios_Crypto::using_fallback_key() );
		ob_start();
		$this->priv( 'ANPA_Socios_Admin_Settings', 'render_aviso_clave' )->invoke( null );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringContainsString( 'A clave dos datos cifrados non está definida.', $html );
		$this->assertStringContainsString( "define( 'ANPA_SOCIOS_DATA_KEY'", $html );
		$this->assertStringContainsString( 'wp-config.php', $html );
		$this->assertStringContainsString( 'openssl rand -hex 32', $html );
	}

	public function test_s13_the_notice_is_printed_by_the_settings_page_only(): void {
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertSame( 1, substr_count( $s, 'self::render_aviso_clave();' ) );
		$p = $this->fn( 'includes/class-anpa-socios-admin-settings.php', 'render_settings_page' );
		$this->assertStringContainsString( 'self::render_aviso_clave();', $p );
		$this->assertStringNotContainsString( 'render_aviso_clave', $this->src( 'anpa-socios.php' ) );
		$this->assertStringNotContainsString( "'admin_notices'", $this->fn( 'includes/class-anpa-socios-admin-settings.php', 'render_aviso_clave' ) );
	}

	// ── S16: backup restore ──────────────────────────────────────────

	public function test_s16_only_an_anpabak_of_a_sane_size_on_disk_may_be_read(): void {
		$bo      = $this->ficheiro_temporal( 'contido' );
		$baleiro = $this->ficheiro_temporal( '' );
		$f       = static function ( string $nome, string $tmp, int $max = 100 ): string {
			return ANPA_Socios_Admin_Settings::erro_ficheiro_restore( $nome, $tmp, $max );
		};
		$this->assertSame( '', $f( 'anpa-copia-2026.anpabak', $bo ) );
		$this->assertSame( '', $f( 'COPIA.ANPABAK', $bo ), 'case-insensitive' );
		$this->assertSame( 'restore_ext', $f( 'copia.zip', $bo ) );
		$this->assertSame( 'restore_ext', $f( 'copia.anpabak.php', $bo ) );
		$this->assertSame( 'restore_ext', $f( 'anpabak', $bo ), 'a name without extension' );
		$this->assertSame( 'restore_err', $f( 'copia.anpabak', $baleiro ), 'empty file' );
		$this->assertSame( 'restore_err', $f( 'copia.anpabak', $bo, 3 ), 'bigger than the cap on disk' );
		$this->assertSame( 'restore_err', $f( 'copia.anpabak', '/non/existe.tmp' ), 'no file' );
	}

	public function test_s16_the_restore_checks_the_lockout_before_reading_anything_of_the_upload(): void {
		$r       = $this->fn( 'includes/class-anpa-socios-admin-settings.php', 'handle_restore' );
		$bloqueo = strpos( $r, 'ANPA_Socios_Banking_Key::passphrase_locked( $actor )' );
		$this->assertNotFalse( $bloqueo );
		$this->assertLessThan( strpos( $r, 'erro_ficheiro_restore(' ), $bloqueo );
		$this->assertLessThan( strpos( $r, 'file_get_contents(' ), strpos( $r, 'erro_ficheiro_restore(' ) );
		$this->assertStringNotContainsString( "\$_FILES['backup_file']['size']", $r, 'the size the client declared is not trusted' );
		$this->assertStringContainsString( "'anpa_socios_restore_max_bytes'", $r );
		$this->assertStringContainsString( "'restore_ext'    => array( 'error',", $this->src( 'includes/class-anpa-socios-admin-settings.php' ) );
	}

	// ── S17: import report without innerHTML ─────────────────────────

	public function test_s17_the_import_report_writes_the_server_counts_as_text(): void {
		$js = $this->src( 'assets/js/admin-management.js' );
		foreach ( array( 'renderImportReport', 'renderImportResult' ) as $fn ) {
			$i = strpos( $js, 'function ' . $fn . '(' );
			$this->assertNotFalse( $i, $fn );
			$j    = strpos( $js, "\n\tfunction ", (int) $i + 10 );
			$body = substr( $js, (int) $i, (int) $j - (int) $i );
			$this->assertStringNotContainsString( 'innerHTML', $body, $fn );
			$this->assertStringContainsString( 'createTextNode', $body, $fn );
		}
		$this->assertStringContainsString( "'Total filas:'", $js );
		$this->assertStringContainsString( "'Inseridos:'", $js );
	}

	// ── S18: nginx note ──────────────────────────────────────────────

	public function test_s18_the_help_documents_the_nginx_rule_for_the_private_directory(): void {
		$h = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		$this->assertStringContainsString( 'Con nginx, que ignora o .htaccess', $h );
		$this->assertStringContainsString( 'location ^~ /wp-content/uploads/anpa-socios-privado/ { deny all; }', $h );
		$this->assertStringContainsString( 'uploads/anpa-socios-privado', $h );
	}

	// ── Company session: S8 aligned ──────────────────────────────────

	public function test_company_session_creation_counts_only_tokens_that_do_not_open_a_session(): void {
		$this->db->empresa = array( 'id' => 4, 'nome' => 'Empresa', 'email' => 'emp@example.com', 'responsable' => '', 'telefono' => '', 'url_web' => '', 'estado' => 'activo' );
		for ( $i = 0; $i < 14; $i++ ) {
			$GLOBALS['anpa_test_transients'][ ANPA_Socios_Area_Session::chave_token_fase1( 'tok' . $i ) ] = 'emp@example.com';
			$r = ANPA_Socios_Empresa_REST::handle_create_session( $this->peticion( array( 'token' => 'tok' . $i ) ) );
			$this->assertInstanceOf( WP_REST_Response::class, $r, 'login #' . ( $i + 1 ) . ' behind the same IP' );
			$this->assertFalse( get_transient( ANPA_Socios_Area_Session::chave_token_fase1( 'tok' . $i ) ), 'single use' );
		}
		$this->assertCount( 14, $this->db->inserts );
		$contadores = array_filter( array_keys( $GLOBALS['anpa_test_transients'] ), static fn( $k ) => 0 === strpos( (string) $k, 'anpa_empresa_session_rl_' ) );
		$this->assertSame( array(), $contadores, 'valid logins leave no counter' );

		for ( $i = 0; $i < 10; $i++ ) {
			$r = ANPA_Socios_Empresa_REST::handle_create_session( $this->peticion( array( 'token' => 'falso' . $i ) ) );
			$this->assertSame( 401, $r->get_error_data()['status'] );
		}
		$r = ANPA_Socios_Empresa_REST::handle_create_session( $this->peticion( array( 'token' => 'falso-outro' ) ) );
		$this->assertSame( 'anpa_area_rate_limited', $r->get_error_code(), 'ten invalid tokens an hour, then the limit' );
		$this->assertSame( 429, $r->get_error_data()['status'] );
		$this->assertCount( 14, $this->db->inserts, 'nothing was issued meanwhile' );
	}

	public function test_company_session_with_a_valid_token_of_an_inactive_company_counts(): void {
		$this->db->empresa = array( 'id' => 4, 'nome' => 'Empresa', 'email' => 'emp@example.com', 'responsable' => '', 'telefono' => '', 'url_web' => '', 'estado' => 'baixa' );
		$GLOBALS['anpa_test_transients'][ ANPA_Socios_Area_Session::chave_token_fase1( 'tok' ) ] = 'emp@example.com';
		$r = ANPA_Socios_Empresa_REST::handle_create_session( $this->peticion( array( 'token' => 'tok' ) ) );
		$this->assertSame( 401, $r->get_error_data()['status'] );
		$chave = 'anpa_empresa_session_rl_' . ANPA_Socios_Ip::chave( '203.0.113.9' );
		$this->assertCount( 1, $GLOBALS['anpa_test_transients'][ $chave ] );
		$this->assertSame( array(), $this->db->inserts );
	}
}
