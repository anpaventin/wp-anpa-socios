<?php
/**
 * 1.132.0 S1: the updater never installs a package of this plugin without a valid
 * published SHA-256, nor one whose URL is not the announced one; every refusal is logged.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Same stub and globals as Test_ANPA_Socios_Seguridade_1128_T3 (whichever loads first wins).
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

final class Test_ANPA_Socios_Actualizador_1132 extends TestCase {

	const PAQUETE = 'https://github.com/anpaventin/wp-anpa-socios/releases/download/v1.132.0/wp-anpa-socios-1.132.0.zip';

	private string $log        = '';
	private string $log_antes  = '';
	private array $temporais   = array();

	protected function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-updater.php';
		$this->log       = (string) tempnam( sys_get_temp_dir(), 'anpa-log-' );
		$this->log_antes = (string) ini_get( 'error_log' );
		ini_set( 'error_log', $this->log );
		$GLOBALS['anpa_t3_descargas'] = array();
		unset( $GLOBALS['anpa_t3_ficheiro'] );
		delete_option( 'anpa_socios_update_sha256' );
	}

	protected function tearDown(): void {
		ini_set( 'error_log', $this->log_antes );
		foreach ( array_merge( $this->temporais, array( $this->log ) ) as $f ) {
			if ( is_file( $f ) ) {
				unlink( $f );
			}
		}
		delete_option( 'anpa_socios_update_sha256' );
		unset( $GLOBALS['anpa_t3_descargas'], $GLOBALS['anpa_t3_ficheiro'] );
		parent::tearDown();
	}

	private function info( ?string $sha, string $url = self::PAQUETE ): stdClass {
		$i               = new stdClass();
		$i->download_url = $url;
		$i->version      = '1.132.0';
		if ( null !== $sha ) {
			$i->download_sha256 = $sha;
		}
		return $i;
	}

	private function ficheiro( string $contido ): string {
		$f = (string) tempnam( sys_get_temp_dir(), 'anpa-1132-' );
		file_put_contents( $f, $contido );
		$this->temporais[]           = $f;
		$GLOBALS['anpa_t3_ficheiro'] = $f;
		return $f;
	}

	private function rexistro(): string {
		return (string) file_get_contents( $this->log );
	}

	private function extra(): array {
		return array( 'plugin' => 'anpa-socios/anpa-socios.php' );
	}

	public function test_without_a_published_sha256_the_update_is_refused_and_logged(): void {
		$this->ficheiro( 'zip' );
		ANPA_Socios_Updater::remember_download_sha256( $this->info( null ), array() );
		$r = ANPA_Socios_Updater::verify_download( false, self::PAQUETE, null, $this->extra() );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_update_sha256', $r->get_error_code() );
		$this->assertStringContainsString( 'non ten publicada a pegada (SHA-256)', $r->get_error_message() );
		$this->assertStringContainsString( 'non se instalou nada', $r->get_error_message() );
		$this->assertSame( array(), $GLOBALS['anpa_t3_descargas'], 'nothing is downloaded' );
		$log = $this->rexistro();
		$this->assertStringContainsString( '[anpa-socios]', $log );
		$this->assertStringContainsString( 'sen_pegada', $log );
		$this->assertStringContainsString( '1.132.0', $log );
		$this->assertStringContainsString( self::PAQUETE, $log );
	}

	public function test_the_refusal_log_names_the_offered_version_even_without_a_sha256(): void {
		$this->ficheiro( 'zip' );
		$i          = $this->info( null );
		$i->version = '9.8.7';
		ANPA_Socios_Updater::remember_download_sha256( $i, array() );
		$r = ANPA_Socios_Updater::verify_download( false, self::PAQUETE, null, $this->extra() );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertStringContainsString( 'non ten publicada a pegada (SHA-256)', $r->get_error_message() );
		$log = $this->rexistro();
		$this->assertStringContainsString( 'sen_pegada', $log );
		$this->assertStringContainsString( 'versión 9.8.7', $log );
		$this->assertStringNotContainsString( 'versión ?', $log );
	}

	public function test_a_malformed_sha256_is_refused_and_the_file_deleted(): void {
		$f = $this->ficheiro( 'zip' );
		ANPA_Socios_Updater::remember_download_sha256( $this->info( 'abc' ), array() );
		$r = ANPA_Socios_Updater::verify_download( false, self::PAQUETE, null, $this->extra() );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertFileDoesNotExist( $f );
		$this->assertStringContainsString( '[anpa-socios]', $this->rexistro() );
	}

	public function test_a_package_url_other_than_the_announced_one_is_refused_and_logged(): void {
		$this->ficheiro( 'zip' );
		ANPA_Socios_Updater::remember_download_sha256( $this->info( hash( 'sha256', 'zip' ) ), array() );
		$outro = 'https://github.com/anpaventin/wp-anpa-socios/releases/download/v1.0.0/outro.zip';
		$r     = ANPA_Socios_Updater::verify_download( false, $outro, null, $this->extra() );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_update_sha256', $r->get_error_code() );
		$this->assertStringContainsString( 'non se instalou nada', $r->get_error_message() );
		$this->assertSame( array(), $GLOBALS['anpa_t3_descargas'] );
		$log = $this->rexistro();
		$this->assertStringContainsString( 'url_distinta', $log );
		$this->assertStringContainsString( $outro, $log );
	}

	public function test_a_matching_sha256_is_handed_to_wordpress_without_logging(): void {
		$f = $this->ficheiro( 'zip bo' );
		ANPA_Socios_Updater::remember_download_sha256( $this->info( hash( 'sha256', 'zip bo' ) ), array() );
		$this->assertSame( $f, ANPA_Socios_Updater::verify_download( false, self::PAQUETE, null, $this->extra() ) );
		$this->assertFileExists( $f );
		$this->assertSame( '', $this->rexistro() );
	}

	public function test_a_mismatching_sha256_is_still_refused_and_logged(): void {
		$f = $this->ficheiro( 'zip manipulado' );
		ANPA_Socios_Updater::remember_download_sha256( $this->info( hash( 'sha256', 'orixinal' ) ), array() );
		$this->assertInstanceOf( WP_Error::class, ANPA_Socios_Updater::verify_download( false, self::PAQUETE, null, $this->extra() ) );
		$this->assertFileDoesNotExist( $f );
		$this->assertStringContainsString( 'pegada_non_coincide', $this->rexistro() );
	}

	public function test_another_plugins_package_and_local_files_are_untouched(): void {
		// No hash remembered at all: a foreign plugin must still pass.
		$this->assertFalse( ANPA_Socios_Updater::verify_download( false, 'https://downloads.wordpress.org/plugin/outro.zip', null, array( 'plugin' => 'outro/outro.php' ) ) );
		$this->assertFalse( ANPA_Socios_Updater::verify_download( false, 'https://exemplo.org/tema.zip', null, array( 'theme' => 'tema' ) ) );
		$this->assertFalse( ANPA_Socios_Updater::verify_download( false, 'https://exemplo.org/outro.zip' ) );
		// Manual upload: WordPress hands a local path (never a pre_download of our URL).
		$this->assertFalse( ANPA_Socios_Updater::verify_download( false, '/var/www/uploads/anpa-socios.zip', null, array() ) );
		// An earlier filter's answer is respected, even for our package.
		$this->assertSame( '/x.zip', ANPA_Socios_Updater::verify_download( '/x.zip', self::PAQUETE, null, $this->extra() ) );
		$this->assertSame( array(), $GLOBALS['anpa_t3_descargas'] );
		$this->assertSame( '', $this->rexistro() );
	}

	public function test_the_filter_is_hooked_with_the_hook_extra_argument(): void {
		$s = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-updater.php' );
		$this->assertStringContainsString( "add_filter( 'upgrader_pre_download', array( __CLASS__, 'verify_download' ), 10, 4 );", $s );
	}
}
