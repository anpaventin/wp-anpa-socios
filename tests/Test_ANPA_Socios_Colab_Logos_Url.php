<?php
/**
 * 1.122.0: behaviour of the logo links — the download (imaxe_dende_url),
 * the pending rule of a contact's link, the CSV `logo` column and the shop
 * taking a logo only when it has none.
 *
 * The WordPress functions are stubbed behind function_exists() guards and
 * use the same globals as the stubs other test files define
 * (`anpa_test_transients`, `anpa_1117_adxuntos`), so the order the files
 * load in does not matter.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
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
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return $GLOBALS['anpa_1117_adxuntos'][ (int) $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $key, $value ) {
		$GLOBALS['anpa_1117_adxuntos'][ (int) $id ][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	function wp_safe_remote_get( $url, $args = array() ) {
		$GLOBALS['anpa_logos_url']['pedidos'][] = array( $url, $args );
		if ( ! empty( $GLOBALS['anpa_logos_url']['cola'] ) ) {
			return array_shift( $GLOBALS['anpa_logos_url']['cola'] );
		}
		return $GLOBALS['anpa_logos_url']['resposta'] ?? new WP_Error( 'sen_resposta', 'sen resposta' );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $r ) {
		return is_array( $r ) ? ( $r['response']['code'] ?? '' ) : '';
	}
}
if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
	function wp_remote_retrieve_header( $r, $header ) {
		return is_array( $r ) ? ( $r['headers'][ strtolower( (string) $header ) ] ?? '' ) : '';
	}
}
if ( ! function_exists( 'wp_http_validate_url' ) ) {
	/** Stub: http(s) with a host (the real one adds checks; the plugin's own address checks are what is tested). */
	function wp_http_validate_url( $url ) {
		$p = parse_url( (string) $url );
		return is_array( $p ) && in_array( strtolower( (string) ( $p['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) && ! empty( $p['host'] ) ? $url : false;
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $r ) {
		return is_array( $r ) ? ( $r['body'] ?? '' ) : '';
	}
}
if ( ! function_exists( 'wp_tempnam' ) ) {
	function wp_tempnam( $name = '', $dir = '' ) {
		$f = tempnam( sys_get_temp_dir(), 'anpalogo' );
		$GLOBALS['anpa_logos_url']['temporais'][] = $f;
		return $f;
	}
}
if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( $f ) {
		if ( is_file( $f ) || is_link( $f ) ) {
			unlink( $f );
		}
	}
}
if ( ! function_exists( 'wp_basename' ) ) {
	function wp_basename( $path, $suffix = '' ) {
		return basename( (string) $path, $suffix );
	}
}
if ( ! function_exists( 'sanitize_file_name' ) ) {
	function sanitize_file_name( $n ) {
		return (string) $n;
	}
}
if ( ! function_exists( 'wp_check_filetype_and_ext' ) ) {
	function wp_check_filetype_and_ext( $file, $name, $mimes = null ) {
		return array( 'ext' => false, 'type' => false, 'proper_filename' => false );
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-importar.php';

/**
 * The few $wpdb calls these paths make, over in-memory contacts and shops.
 */
final class ANPA_Logos_Url_Fake_Wpdb {
	public $prefix    = 'wp_';
	public $contactos = array();
	public $comercios = array();
	public $updates   = array();
	/** @var mixed What GET_LOCK answers (1 = obtained). */
	public $lock      = 1;

	public function get_var( $q ) {
		return false !== strpos( (string) $q, 'GET_LOCK' ) ? $this->lock : 1;
	}

	public function prepare( $q, ...$args ) {
		return $q . '|' . implode( ',', array_map( 'strval', $args ) );
	}

	public function get_row( $q, $output = ARRAY_A ) {
		$id = (int) substr( $q, (int) strrpos( $q, '|' ) + 1 );
		if ( false !== strpos( $q, 'anpa_colab_contactos' ) ) {
			return $this->contactos[ $id ] ?? null;
		}
		return $this->comercios[ $id ] ?? null;
	}

	public function get_results( $q, $output = ARRAY_A ) {
		return array_values( array_filter( $this->contactos, static fn( $c ) => '' !== (string) $c['logo_orixe'] ) );
	}

	public function get_col( $q ) {
		return array();
	}

	public function update( $tabla, $datos, $onde, $f = null, $fw = null ) {
		$this->updates[] = array( $tabla, $datos, $onde );
		$id              = (int) $onde['id'];
		if ( false !== strpos( $tabla, 'contactos' ) ) {
			$this->contactos[ $id ] = array_merge( $this->contactos[ $id ], $datos );
		} else {
			$this->comercios[ $id ] = array_merge( $this->comercios[ $id ], $datos );
		}
		return 1;
	}
}

final class Test_ANPA_Socios_Colab_Logos_Url extends TestCase {

	/** @var mixed */
	private $wpdb_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb']  = new ANPA_Logos_Url_Fake_Wpdb();
		$GLOBALS['anpa_logos_url']       = array( 'pedidos' => array(), 'temporais' => array() );
		$GLOBALS['anpa_test_transients'] = array();
		$GLOBALS['anpa_1117_adxuntos']   = array();
		update_option( ANPA_Socios_Colab_DB::VERSION_OPTION, ANPA_Socios_Colab_DB::DB_VERSION );
		// 1.128.0: no real DNS in the tests; every name is public unless a test says otherwise.
		ANPA_Socios_Colab_Service::probar_resolutor( static fn( string $host ): array => $GLOBALS['anpa_logos_url']['dns'][ $host ] ?? array( '93.184.216.34' ) );
	}

	protected function tearDown(): void {
		ANPA_Socios_Colab_Service::probar_resolutor( null );
		foreach ( (array) ( $GLOBALS['anpa_logos_url']['temporais'] ?? array() ) as $f ) {
			if ( is_file( $f ) ) {
				unlink( $f );
			}
		}
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		delete_option( ANPA_Socios_Colab_DB::VERSION_OPTION );
		unset( $GLOBALS['anpa_logos_url'], $GLOBALS['anpa_test_transients'], $GLOBALS['anpa_1117_adxuntos'] );
		parent::tearDown();
	}

	private function resposta( int $codigo, string $corpo = '' ): void {
		$GLOBALS['anpa_logos_url']['resposta'] = array( 'response' => array( 'code' => $codigo ), 'body' => $corpo );
	}

	private function pedidos(): array {
		return $GLOBALS['anpa_logos_url']['pedidos'];
	}

	/** A contact row as the database returns it. */
	private function contacto( int $id, int $logo_id, string $orixe ): void {
		$GLOBALS['wpdb']->contactos[ $id ] = array(
			'id' => $id, 'nome' => 'Bar Sol', 'logo_id' => $logo_id, 'logo_orixe' => $orixe, 'logo_revisar' => 0,
			'comercio_id' => 0, 'contactado_ts' => 0, 'solicitude_id' => 0, 'creado_ts' => 1, 'actualizado_ts' => 1,
		);
	}

	private function orixe_do_logo( int $id, string $orixe ): void {
		$GLOBALS['anpa_1117_adxuntos'][ $id ][ ANPA_Socios_Colab_Service::META_ORIXE ] = $orixe;
	}

	// ── The download ──────────────────────────────────────────────────

	/** @return array<string,array{0:string}> */
	public function ligazons_que_non_son_http(): array {
		return array( 'ftp' => array( 'ftp://x.gal/logo.png' ), 'file' => array( 'file:///etc/passwd' ), 'sen host' => array( 'http:///logo.png' ) );
	}

	/** @dataProvider ligazons_que_non_son_http */
	public function test_a_link_that_is_not_http_is_rejected_without_a_request( string $url ): void {
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( $url, 'Bar Sol', '' );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_colab_imaxe', $r->get_error_code() );
		$this->assertSame( 400, $r->get_error_data()['status'] );
		$this->assertSame( array(), $this->pedidos() );
	}

	public function test_the_request_has_the_timeout_redirects_and_size_limit(): void {
		$this->resposta( 404 );
		ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
		$this->assertCount( 1, $this->pedidos() );
		list( $url, $args ) = $this->pedidos()[0];
		$this->assertSame( 'https://x.gal/logo.png', $url );
		$this->assertSame( 10, $args['timeout'] );
		$this->assertSame( 0, $args['redirection'], '1.128.0: redirects are followed by hand, each one checked' );
		$this->assertTrue( $args['reject_unsafe_urls'] );
		$this->assertSame( ANPA_Socios_Colab_Service::MAX_BYTES_IMAXE + 1, $args['limit_response_size'] );
	}

	// ── 1.128.0 (S5): never the site's own network ────────────────────

	/** @return array<string,array{0:string}> */
	public function ligazons_internas(): array {
		return array(
			'loopback'       => array( 'http://127.0.0.1/logo.png' ),
			'private 10'     => array( 'http://10.0.0.5/logo.png' ),
			'private 192'    => array( 'https://192.168.0.1/logo.png' ),
			'private 172'    => array( 'http://172.16.3.4/logo.png' ),
			'metadata'       => array( 'http://169.254.169.254/latest/meta-data' ),
			'unspecified'    => array( 'http://0.0.0.0/logo.png' ),
			'ipv6 loopback'  => array( 'http://[::1]/logo.png' ),
			'ipv6 link'      => array( 'http://[fe80::1]/logo.png' ),
			'ipv6 unique'    => array( 'http://[fc00::1]/logo.png' ),
			'ipv4-mapped'    => array( 'http://[::ffff:10.0.0.1]/logo.png' ),
			'name to local'  => array( 'http://interno.gal/logo.png' ),
			'name mixed'     => array( 'http://mesturado.gal/logo.png' ),
		);
	}

	/** @dataProvider ligazons_internas */
	public function test_a_link_to_an_internal_address_is_not_fetched( string $url ): void {
		$GLOBALS['anpa_logos_url']['dns'] = array( 'interno.gal' => array( '127.0.0.1' ), 'mesturado.gal' => array( '93.184.216.34', '10.1.2.3' ) );
		$this->resposta( 200, 'imaxe' );
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( $url, 'Bar Sol', '' );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_colab_imaxe', $r->get_error_code() );
		$this->assertSame( 422, $r->get_error_data()['status'] );
		$this->assertSame( 'Non se puido descargar a imaxe do enlace. Comproba que o enlace leva a unha imaxe pública.', $r->get_error_message(), 'same message as any other failed download' );
		$this->assertSame( array(), $this->pedidos(), 'no request left the server' );
		$this->assertSame( array(), $GLOBALS['anpa_logos_url']['temporais'], 'nothing was written' );
	}

	public function test_a_name_that_does_not_resolve_is_not_fetched(): void {
		$GLOBALS['anpa_logos_url']['dns'] = array( 'nonexiste.gal' => array() );
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://nonexiste.gal/logo.png', 'Bar Sol', '' );
		$this->assertSame( 422, $r->get_error_data()['status'] );
		$this->assertSame( array(), $this->pedidos() );
	}

	private function redireccion( string $destino, int $codigo = 302 ): array {
		return array( 'response' => array( 'code' => $codigo ), 'headers' => array( 'location' => $destino ), 'body' => '' );
	}

	public function test_a_redirect_to_an_internal_address_is_not_followed(): void {
		$GLOBALS['anpa_logos_url']['dns'] = array( 'rebinding.gal' => array( '192.168.1.20' ) );
		foreach ( array( 'http://169.254.169.254/latest', 'http://127.0.0.1:8080/x.png', 'https://rebinding.gal/logo.png' ) as $destino ) {
			$GLOBALS['anpa_logos_url']['pedidos'] = array();
			$GLOBALS['anpa_logos_url']['cola']    = array( $this->redireccion( $destino ), array( 'response' => array( 'code' => 200 ), 'body' => 'imaxe' ) );
			$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
			$this->assertInstanceOf( WP_Error::class, $r, $destino );
			$this->assertSame( 422, $r->get_error_data()['status'], $destino );
			$this->assertCount( 1, $this->pedidos(), 'only the public first link was asked: ' . $destino );
			$this->assertSame( array(), $GLOBALS['anpa_logos_url']['temporais'], 'nothing was written' );
		}
	}

	public function test_public_redirects_are_followed_by_hand_up_to_three(): void {
		$GLOBALS['anpa_logos_url']['cola'] = array(
			$this->redireccion( 'https://y.gal/a.png', 301 ),
			$this->redireccion( '/b.png', 307 ),
			$this->redireccion( 'https://z.gal:8443/c.png', 308 ),
			array( 'response' => array( 'code' => 200 ), 'body' => '<html>non é unha imaxe</html>' ),
		);
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
		$this->assertSame( 415, $r->get_error_data()['status'], 'the last answer was read and checked as an image' );
		$this->assertSame( array( 'https://x.gal/logo.png', 'https://y.gal/a.png', 'https://y.gal/b.png', 'https://z.gal:8443/c.png' ), array_column( $this->pedidos(), 0 ), 'a relative Location is resolved against the hop' );
		foreach ( $this->pedidos() as $p ) {
			$this->assertSame( 0, $p[1]['redirection'], 'the HTTP API never follows by itself' );
			$this->assertTrue( $p[1]['reject_unsafe_urls'] );
			$this->assertSame( ANPA_Socios_Colab_Service::MAX_BYTES_IMAXE + 1, $p[1]['limit_response_size'] );
		}
	}

	public function test_a_fourth_redirect_is_refused(): void {
		$GLOBALS['anpa_logos_url']['cola'] = array_fill( 0, 6, $this->redireccion( 'https://y.gal/a.png' ) );
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
		$this->assertSame( 422, $r->get_error_data()['status'] );
		$this->assertCount( 4, $this->pedidos(), 'the first link and three redirects, no more' );
		$this->assertSame( array(), $GLOBALS['anpa_logos_url']['temporais'] );
	}

	public function test_a_wp_error_and_a_404_are_a_422(): void {
		$GLOBALS['anpa_logos_url']['resposta'] = new WP_Error( 'http_request_failed', 'timeout' );
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
		$this->assertSame( 'anpa_colab_imaxe', $r->get_error_code() );
		$this->assertSame( 422, $r->get_error_data()['status'] );
		$this->resposta( 404 );
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
		$this->assertSame( 422, $r->get_error_data()['status'] );
		$this->assertSame( array(), $GLOBALS['anpa_logos_url']['temporais'], 'nothing was written' );
	}

	public function test_a_body_over_2_mb_is_a_413(): void {
		$this->resposta( 200, str_repeat( 'a', ANPA_Socios_Colab_Service::MAX_BYTES_IMAXE + 1 ) );
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
		$this->assertSame( 'anpa_colab_imaxe_grande', $r->get_error_code() );
		$this->assertSame( 413, $r->get_error_data()['status'] );
	}

	public function test_html_is_a_415_and_the_temporary_file_is_deleted(): void {
		$this->resposta( 200, '<html><body>Non es unha imaxe</body></html>' );
		$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 415, $r->get_error_data()['status'] );
		$this->assertCount( 1, $GLOBALS['anpa_logos_url']['temporais'], 'the body went through a temporary file' );
		$this->assertFileDoesNotExist( $GLOBALS['anpa_logos_url']['temporais'][0] );
	}

	public function test_the_hourly_limit_counts_by_key_and_an_empty_key_counts_nothing(): void {
		$this->resposta( 404 );
		for ( $i = 0; $i < ANPA_Socios_Colab_Service::SUBIDAS_HORA; $i++ ) {
			$r = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', 'adh_ip' );
			$this->assertSame( 'anpa_colab_imaxe', $r->get_error_code() );
		}
		$antes = count( $this->pedidos() );
		$r     = ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', 'adh_ip' );
		$this->assertSame( 'anpa_colab_limite', $r->get_error_code() );
		$this->assertSame( 429, $r->get_error_data()['status'] );
		$this->assertCount( $antes, $this->pedidos(), 'no request over the limit' );

		$GLOBALS['anpa_test_transients'] = array();
		ANPA_Socios_Colab_Service::imaxe_dende_url( 'https://x.gal/logo.png', 'Bar Sol', '' );
		$this->assertSame( array(), $GLOBALS['anpa_test_transients'], 'the junta screens keep no counter' );
	}

	// ── CSV column ────────────────────────────────────────────────────

	/** @return array<string,array{0:string}> */
	public function cabeceiras_do_logo(): array {
		return array( 'logo' => array( 'logo' ), 'Logotipo' => array( 'Logotipo' ), 'logo_url' => array( 'logo_url' ), 'Logo URL' => array( 'Logo URL' ), 'imaxe' => array( 'imaxe' ), 'imagen' => array( 'imagen' ) );
	}

	/** @dataProvider cabeceiras_do_logo */
	public function test_the_csv_header_aliases_map_to_logo( string $cabeceira ): void {
		$r = ANPA_Socios_Colab_Importar::ler( "nome;{$cabeceira}\nBar Sol;https://x.gal/logo.png\n" );
		$this->assertSame( '', $r['erro'] );
		$this->assertSame( 'https://x.gal/logo.png', $r['filas'][0]['datos']['logo_orixe'] );
	}

	public function test_an_import_update_with_a_changed_logo_link_is_a_change(): void {
		$actual = array( 'nome' => 'Bar Sol', 'logo_orixe' => 'https://x.gal/vello.png', 'estado' => 'pendente', 'observacions' => '' );
		$fila   = array( 'datos' => array( 'nome' => 'Bar Sol', 'logo_orixe' => 'https://x.gal/novo.png' ), 'contacto_id' => 7 );
		$this->assertSame( array( 'logo_orixe' => array( 'https://x.gal/vello.png', 'https://x.gal/novo.png' ) ), ANPA_Socios_Colab_Importar::cambios( $actual, $fila ) );
		$this->assertSame( 'https://x.gal/novo.png', ANPA_Socios_Colab_Importar::fusionar( $actual, $fila )['logo_orixe'] );

		$fila['datos']['logo_orixe'] = 'https://x.gal/vello.png';
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::cambios( $actual, $fila ), 'same link: nothing changes' );
		$fila['datos']['logo_orixe'] = '';
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::cambios( $actual, $fila ), 'no link in the file keeps the stored one' );
	}

	public function test_the_plan_updates_the_logo_link_only_when_ticked(): void {
		$actual = array( 'id' => 7, 'nome' => 'Bar Sol', 'logo_orixe' => 'https://x.gal/vello.png', 'estado' => 'pendente', 'observacions' => '' );
		$filas  = array( array( 'datos' => array( 'nome' => 'Bar Sol', 'logo_orixe' => 'https://x.gal/novo.png' ), 'contacto_id' => 7, 'erros' => array() ) );
		$agora  = static fn() => array( 'actualizar', '', array(), $actual );
		$plan   = ANPA_Socios_Colab_Importar::plan( $filas, array(), array( 0 => true ), $agora );
		$this->assertCount( 1, $plan );
		$this->assertSame( 'actualizar', $plan[0][0] );
		$this->assertSame( 7, $plan[0][1] );
		$this->assertSame( 'https://x.gal/novo.png', $plan[0][2]['logo_orixe'] );
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::plan( $filas, array(), array(), $agora ), 'not ticked: nothing' );
	}

	// ── The pending rule ──────────────────────────────────────────────

	public function test_pending_means_a_link_that_is_not_the_source_of_the_current_logo(): void {
		$this->orixe_do_logo( 5, 'https://x.gal/vello.png' );
		$p = static fn( int $logo, string $orixe ) => ANPA_Socios_Colab_Captacion::logo_pendente( array( 'logo_id' => $logo, 'logo_orixe' => $orixe ) );
		$this->assertFalse( $p( 0, '' ), 'no link' );
		$this->assertTrue( $p( 0, 'https://x.gal/novo.png' ), 'a link and no logo' );
		$this->assertTrue( $p( 5, 'https://x.gal/novo.png' ), 'a link that is not the source of the logo it has' );
		$this->assertFalse( $p( 5, 'https://x.gal/vello.png' ), 'the logo came from this link' );
		$this->assertTrue( $p( 6, 'https://x.gal/novo.png' ), 'an uploaded file has no source: the link is still to download' );
	}

	public function test_the_count_follows_the_rule(): void {
		$this->orixe_do_logo( 5, 'https://x.gal/a.png' );
		$this->contacto( 1, 0, 'https://x.gal/a.png' );  // No logo: pending.
		$this->contacto( 2, 5, 'https://x.gal/a.png' );  // Logo from that link: done.
		$this->contacto( 3, 5, 'https://x.gal/b.png' );  // New link over an old logo: pending.
		$this->contacto( 4, 0, '' );                      // Nothing.
		$this->assertSame( 2, ANPA_Socios_Colab_Captacion::contar_logos_pendentes() );
	}

	public function test_a_failed_link_keeps_the_old_logo_and_stays_pending_then_is_blocked(): void {
		$this->orixe_do_logo( 5, 'https://x.gal/vello.png' );
		$this->contacto( 3, 5, 'https://x.gal/novo.png' );
		$this->resposta( 404 );

		$r = ANPA_Socios_Colab_Captacion::descargar_logos_pendentes();
		$this->assertSame( array( 'feitos' => 0, 'fallados' => 1, 'restantes' => 1, 'bloqueados' => 1 ), $r );
		$this->assertSame( 5, $GLOBALS['wpdb']->contactos[3]['logo_id'], 'the old logo is still there' );
		$this->assertSame( 'https://x.gal/novo.png', $GLOBALS['wpdb']->contactos[3]['logo_orixe'], 'and the link is kept to retry' );
		foreach ( $GLOBALS['wpdb']->updates as $u ) {
			$this->assertArrayNotHasKey( 'logo_id', $u[1], 'no update touched the logo' );
		}
		$this->assertSame( 1, ANPA_Socios_Colab_Captacion::contar_logos_pendentes() );

		// Within six hours it is not tried again, and it is reported as blocked.
		$pedidos = count( $this->pedidos() );
		$r       = ANPA_Socios_Colab_Captacion::descargar_logos_pendentes();
		$this->assertSame( array( 'feitos' => 0, 'fallados' => 0, 'restantes' => 1, 'bloqueados' => 1 ), $r );
		$this->assertCount( $pedidos, $this->pedidos(), 'no request while blocked' );
	}

	public function test_1132_a_failed_link_is_still_blocked_when_the_lock_is_not_obtained(): void {
		$this->contacto( 3, 0, 'https://x.gal/novo.png' );
		$GLOBALS['wpdb']->lock = 0;
		$this->resposta( 404 );
		$r = ANPA_Socios_Colab_Captacion::descargar_logos_pendentes();
		$this->assertSame( array( 'feitos' => 0, 'fallados' => 1, 'restantes' => 1, 'bloqueados' => 1 ), $r, 'the failure is recorded without the lock' );
		$this->assertSame( 1, $GLOBALS['anpa_test_transients']['anpa_colab_logo_fallo_3'] );
	}

	public function test_a_pending_contact_that_is_not_blocked_is_not_counted_as_blocked(): void {
		$this->contacto( 1, 0, 'https://x.gal/a.png' );
		$this->contacto( 2, 0, 'https://x.gal/b.png' );
		set_transient( 'anpa_colab_logo_fallo_2', 1, 6 * HOUR_IN_SECONDS );
		$this->resposta( 404 );
		$r = ANPA_Socios_Colab_Captacion::descargar_logos_pendentes();
		$this->assertSame( 1, $r['fallados'], 'only the unblocked one was tried' );
		$this->assertSame( 2, $r['restantes'] );
		$this->assertSame( 2, $r['bloqueados'] );
	}

	// ── The shop takes a logo only when it has none ───────────────────

	public function test_a_shop_that_has_a_logo_keeps_it(): void {
		$GLOBALS['wpdb']->comercios[9] = array( 'id' => 9, 'logo_id' => 77 );
		$GLOBALS['anpa_1117_adxuntos'][50][ ANPA_Socios_Colab_Service::META_COMERCIO ] = 0;
		$this->assertFalse( ANPA_Socios_Colab_Service::logo_para_comercio( 9, 50 ) );
		$this->assertSame( 77, $GLOBALS['wpdb']->comercios[9]['logo_id'] );
		$this->assertSame( array(), $GLOBALS['wpdb']->updates );
		$this->assertSame( 0, $GLOBALS['anpa_1117_adxuntos'][50][ ANPA_Socios_Colab_Service::META_COMERCIO ], 'the image stays the contact\'s' );
	}

	public function test_a_shop_without_a_logo_takes_it_and_approves_it(): void {
		$GLOBALS['wpdb']->comercios[9] = array( 'id' => 9, 'logo_id' => 0 );
		$GLOBALS['anpa_1117_adxuntos'][50][ ANPA_Socios_Colab_Service::META_COMERCIO ] = 0;
		$this->assertTrue( ANPA_Socios_Colab_Service::logo_para_comercio( 9, 50 ) );
		$this->assertSame( 50, $GLOBALS['wpdb']->comercios[9]['logo_id'] );
		$this->assertSame( 9, $GLOBALS['anpa_1117_adxuntos'][50][ ANPA_Socios_Colab_Service::META_COMERCIO ] );
		$this->assertSame( 1, $GLOBALS['anpa_1117_adxuntos'][50][ ANPA_Socios_Colab_Service::META_APROBADA ] );
	}
}
