<?php
/**
 * 1.109.0: the collaboration agreement accepted on paper — who signed it,
 * the day, the optional signed document kept in a private directory (never
 * the media library, never a URL), its download, and where it is deleted.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'wp_upload_dir' ) ) {
	function wp_upload_dir( $time = null, $create_dir = true, $refresh = false ) {
		return array( 'basedir' => (string) ( $GLOBALS['anpa_test_uploads'] ?? '' ), 'error' => false );
	}
}
if ( ! function_exists( 'wp_normalize_path' ) ) {
	function wp_normalize_path( $p ) {
		return str_replace( '\\', '/', (string) $p );
	}
}
if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $p ) {
		return rtrim( (string) $p, '/\\' );
	}
}
if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $d ) {
		return is_dir( $d ) || mkdir( $d, 0755, true );
	}
}
if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( $f ) {
		if ( is_file( $f ) || is_link( $f ) ) {
			unlink( $f );
		}
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-modulo.php';

final class Test_ANPA_Socios_Colab_Acordo_Papel extends TestCase {

	const CAP   = 'includes/class-anpa-socios-colab-captacion.php';
	const ADMIN = 'includes/class-anpa-socios-colab-captacion-admin.php';
	const COLAB = 'includes/class-anpa-socios-colab-admin.php';

	/** @var string */
	private $up = '';

	protected function setUp(): void {
		$this->up                    = str_replace( '\\', '/', sys_get_temp_dir() ) . '/anpa-acordo-' . bin2hex( random_bytes( 4 ) );
		$GLOBALS['anpa_test_uploads'] = $this->up;
		mkdir( $this->up, 0755, true );
	}

	protected function tearDown(): void {
		$this->borrar( $this->up );
		unset( $GLOBALS['anpa_test_uploads'] );
	}

	private function borrar( string $d ): void {
		if ( ! is_dir( $d ) ) {
			return;
		}
		foreach ( array_diff( (array) scandir( $d ), array( '.', '..' ) ) as $f ) {
			is_dir( $d . '/' . $f ) ? $this->borrar( $d . '/' . $f ) : unlink( $d . '/' . $f );
		}
		rmdir( $d );
	}

	private function src( string $f ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $f );
	}

	/** Body of one method (up to its closing brace at one tab). */
	private function fn( string $nome, string $f = self::CAP ): string {
		$s    = $this->src( $f );
		$from = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $from, $nome );
		$to = strpos( $s, "\n\t}\n", (int) $from );

		return substr( $s, (int) $from, (int) $to - (int) $from );
	}

	private function privado( string $clase, string $nome, array $args ) {
		$m = new ReflectionMethod( $clase, $nome );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invokeArgs( null, $args );
	}

	// ── Pure rules ────────────────────────────────────────────────────

	public function test_signature_day(): void {
		$tz    = new DateTimeZone( 'Europe/Madrid' );
		$agora = 1796040000; // 2026-11-30 in Madrid.
		$hoxe  = '2026-11-30';
		$this->assertSame( $agora, ANPA_Socios_Colab_Captacion::ts_sinatura( '', $hoxe, $tz, $agora ), "'' = now" );
		$this->assertSame( $agora, ANPA_Socios_Colab_Captacion::ts_sinatura( $hoxe, $hoxe, $tz, $agora ), 'today = now' );
		$ts = ANPA_Socios_Colab_Captacion::ts_sinatura( '2026-11-02', $hoxe, $tz, $agora );
		$this->assertSame( '2026-11-02 12:00', ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz )->format( 'Y-m-d H:i' ), 'an earlier day = its noon in the site time zone' );
		foreach ( array( '2026-12-01', '2027-01-01', '2026-02-30', '30/11/2026', 'x', '1999-12-31', '2026-11-3' ) as $mal ) {
			$this->assertSame( 0, ANPA_Socios_Colab_Captacion::ts_sinatura( $mal, $hoxe, $tz, $agora ), $mal );
		}
	}

	public function test_stored_names_types_and_download_name(): void {
		$this->assertTrue( ANPA_Socios_Colab_Captacion::nome_doc_valido( str_repeat( 'a1', 16 ) . '.pdf' ) );
		$this->assertTrue( ANPA_Socios_Colab_Captacion::nome_doc_valido( str_repeat( 'f', 32 ) . '.png' ) );
		foreach ( array( '', 'acordo.pdf', str_repeat( 'a', 32 ) . '.php', str_repeat( 'a', 31 ) . '.pdf', '../' . str_repeat( 'a', 32 ) . '.pdf', str_repeat( 'A', 32 ) . '.pdf', str_repeat( 'a', 32 ) . '.jpeg', str_repeat( 'a', 32 ) . '.pdf/x' ) as $mal ) {
			$this->assertFalse( ANPA_Socios_Colab_Captacion::nome_doc_valido( $mal ), $mal );
		}
		$this->assertSame( array( 'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png' ), ANPA_Socios_Colab_Captacion::DOC_TIPOS );
		$this->assertSame( 5 * 1024 * 1024, ANPA_Socios_Colab_Captacion::DOC_MAX_BYTES );
		$this->assertSame( 'pdf', ANPA_Socios_Colab_Captacion::tipo_documento( 'application/pdf', 'application/pdf' ) );
		$this->assertSame( 'jpg', ANPA_Socios_Colab_Captacion::tipo_documento( 'image/jpeg', 'image/jpeg' ) );
		$this->assertSame( '', ANPA_Socios_Colab_Captacion::tipo_documento( 'image/png', 'image/jpeg' ), 'both checks must agree' );
		$this->assertSame( '', ANPA_Socios_Colab_Captacion::tipo_documento( 'text/html', 'text/html' ) );
		$this->assertSame( '', ANPA_Socios_Colab_Captacion::tipo_documento( 'image/svg+xml', 'image/svg+xml' ) );
		$this->assertSame( 'acordo-panaderia-perez-s-l.pdf', ANPA_Socios_Colab_Captacion::nome_descarga( 'Panadería Pérez, S.L.', 'pdf' ) );
		$this->assertSame( 'acordo-establecemento.png', ANPA_Socios_Colab_Captacion::nome_descarga( '«»', 'png' ) );
		$this->assertSame( 'acordo-x.pdf', ANPA_Socios_Colab_Captacion::nome_descarga( 'x', 'exe' ), 'only an allowed extension' );
		$this->assertLessThanOrEqual( strlen( 'acordo-.pdf' ) + 60, strlen( ANPA_Socios_Colab_Captacion::nome_descarga( str_repeat( 'Ventín ', 40 ), 'pdf' ) ) );
		$this->assertMatchesRegularExpression( '/^acordo-[a-z0-9-]+\.(pdf|jpg|png)$/', ANPA_Socios_Colab_Captacion::nome_descarga( "a\"b\r\nc;d", 'jpg' ), 'safe in a header' );
	}

	public function test_acceptance_reports_mode_and_document(): void {
		$doc = str_repeat( 'b', 32 ) . '.pdf';
		$a   = ANPA_Socios_Colab_Captacion::aceptacion( array( 'acordo_version' => 2, 'acordo_ts' => 5, 'acordo_persoa' => 'Ana', 'acordo_modo' => 'papel', 'acordo_doc' => $doc ) );
		$this->assertSame( array( 'version' => 2, 'ts' => 5, 'persoa' => 'Ana', 'modo' => 'papel', 'doc' => true, 'ligazon' => '' ), $a );
		$b = ANPA_Socios_Colab_Captacion::aceptacion( array( 'acordo_version' => 1, 'acordo_modo' => 'outro', 'acordo_doc' => '../x.pdf' ) );
		$this->assertSame( '', $b['modo'] );
		$this->assertFalse( $b['doc'] );
		$this->assertSame( array( 'version' => 0, 'ts' => 0, 'persoa' => '', 'modo' => '', 'doc' => false, 'ligazon' => '' ), ANPA_Socios_Colab_Captacion::aceptacion( array() ) );
		$this->assertSame( array( 'web', 'papel' ), ANPA_Socios_Colab_Captacion::MODOS_ACORDO );
		$this->assertTrue( ANPA_Socios_Colab_Captacion::ficheiro_escollido( array( 'tmp_name' => '/tmp/x', 'error' => UPLOAD_ERR_OK ) ) );
		$this->assertTrue( ANPA_Socios_Colab_Captacion::ficheiro_escollido( array( 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE ) ), 'chosen but too big: reported, not ignored' );
		$this->assertFalse( ANPA_Socios_Colab_Captacion::ficheiro_escollido( array( 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE ) ) );
		$this->assertFalse( ANPA_Socios_Colab_Captacion::ficheiro_escollido( array() ) );
	}

	// ── Private storage ───────────────────────────────────────────────

	public function test_private_directory_is_created_protected(): void {
		$dir = $this->privado( 'ANPA_Socios_Colab_Captacion', 'dir_acordos', array( false ) );
		$this->assertSame( $this->up . '/anpa-socios-privado/acordos', $dir );
		$this->assertDirectoryDoesNotExist( $dir, 'not created just to read' );
		$dir = $this->privado( 'ANPA_Socios_Colab_Captacion', 'dir_acordos', array( true ) );
		foreach ( array( $this->up . '/anpa-socios-privado', $dir ) as $d ) {
			$this->assertFileExists( $d . '/index.php' );
			$this->assertStringContainsString( 'Silence', (string) file_get_contents( $d . '/index.php' ) );
			$this->assertSame( ANPA_Socios_Colab_Captacion::htaccess_privado(), (string) file_get_contents( $d . '/.htaccess' ) );
		}
		$ht = ANPA_Socios_Colab_Captacion::htaccess_privado();
		$this->assertStringContainsString( 'Require all denied', $ht, 'Apache 2.4' );
		$this->assertStringContainsString( 'Deny from all', $ht, 'Apache 2.2' );
		$this->assertStringContainsString( '<IfModule !mod_authz_core.c>', $ht );
		// A tampered .htaccess is written again.
		file_put_contents( $dir . '/.htaccess', 'Allow from all' );
		$this->privado( 'ANPA_Socios_Colab_Captacion', 'dir_acordos', array( true ) );
		$this->assertSame( $ht, (string) file_get_contents( $dir . '/.htaccess' ) );
		$GLOBALS['anpa_test_uploads'] = '';
		$this->assertSame( '', $this->privado( 'ANPA_Socios_Colab_Captacion', 'dir_acordos', array( true ) ), 'no uploads dir = not available' );
	}

	public function test_document_lookup_and_deletion(): void {
		$dir  = $this->privado( 'ANPA_Socios_Colab_Captacion', 'dir_acordos', array( true ) );
		$nome = str_repeat( 'c', 32 ) . '.png';
		file_put_contents( $dir . '/' . $nome, 'x' );
		$d = ANPA_Socios_Colab_Captacion::documento_acordo( array( 'nome' => 'Froitería Ventín', 'acordo_doc' => $nome ) );
		$this->assertSame( array( 'ruta' => $dir . '/' . $nome, 'nome' => 'acordo-froiteria-ventin.png', 'mime' => 'image/png' ), $d );
		$this->assertNull( ANPA_Socios_Colab_Captacion::documento_acordo( array( 'acordo_doc' => '' ) ) );
		$this->assertNull( ANPA_Socios_Colab_Captacion::documento_acordo( array( 'acordo_doc' => str_repeat( 'd', 32 ) . '.pdf' ) ), 'missing file' );
		$this->assertNull( ANPA_Socios_Colab_Captacion::documento_acordo( array( 'acordo_doc' => '../../wp-config.php' ) ), 'never a path' );

		// Anything that is not one of our names is left alone.
		file_put_contents( $dir . '/outro.txt', 'x' );
		ANPA_Socios_Colab_Captacion::borrar_ficheiro_acordo( 'outro.txt' );
		$this->assertFileExists( $dir . '/outro.txt' );
		ANPA_Socios_Colab_Captacion::borrar_ficheiro_acordo( $nome );
		$this->assertFileDoesNotExist( $dir . '/' . $nome );
		ANPA_Socios_Colab_Captacion::borrar_ficheiro_acordo( '' ); // No error.

		// The module wipe: the whole private directory goes.
		file_put_contents( $dir . '/' . $nome, 'x' );
		ANPA_Socios_Colab_Captacion::borrar_dir_privado();
		$this->assertDirectoryDoesNotExist( $dir );
		$this->assertDirectoryDoesNotExist( $this->up . '/anpa-socios-privado' );
		ANPA_Socios_Colab_Captacion::borrar_dir_privado(); // Nothing left: no error.
	}

	public function test_wipe_keeps_a_parent_with_other_contents(): void {
		$dir = $this->privado( 'ANPA_Socios_Colab_Captacion', 'dir_acordos', array( true ) );
		mkdir( $this->up . '/anpa-socios-privado/outro' );
		ANPA_Socios_Colab_Captacion::borrar_dir_privado();
		$this->assertDirectoryDoesNotExist( $dir );
		$this->assertFileExists( $this->up . '/anpa-socios-privado/.htaccess', 'still protecting what else is there' );
	}

	public function test_upload_is_checked_before_it_is_moved(): void {
		$r = $this->fn( 'recibir_documento' );
		foreach ( array( 'UPLOAD_ERR_INI_SIZE === $erro', 'is_uploaded_file( $tmp )', 'self::DOC_MAX_BYTES', "class_exists( 'finfo' )", 'new finfo( FILEINFO_MIME_TYPE )', "wp_check_filetype_and_ext( \$tmp, 'documento.' . \$ext,", 'self::tipo_documento( $real,', 'bin2hex( random_bytes( 16 ) )', 'move_uploaded_file( $tmp, $dir' ) as $k ) {
			$this->assertStringContainsString( $k, $r, $k );
		}
		$this->assertLessThan( strpos( $r, 'move_uploaded_file' ), strpos( $r, 'wp_check_filetype_and_ext' ) );
		$this->assertLessThan( strpos( $r, 'move_uploaded_file' ), strpos( $r, '$fi->file( $tmp )' ) );
		$this->assertStringNotContainsString( "\$ficheiro['name']", $r, 'the browser name is used for nothing' );
		$this->assertStringNotContainsString( 'wp_insert_attachment', $this->src( self::CAP ), 'never the media library' );
		foreach ( array( 'O documento ten que ser un PDF ou unha foto en JPG ou PNG.', 'O documento non pode pasar de 5 MB.' ) as $t ) {
			$this->assertStringContainsString( $t, $r );
		}
	}

	// ── Service ───────────────────────────────────────────────────────

	public function test_paper_acceptance_records_the_current_version(): void {
		$f = $this->fn( 'rexistrar_aceptacion' );
		$this->assertStringContainsString( "string \$data = '', array \$ficheiro = array(), string \$ligazon = '' ) {", $f );
		foreach ( array( 'self::acordo_vixente();', "'acordo_modo'    => 'papel',", "'acordo_doc'     => \$doc,", "'acordo_ts'      => \$ts,", 'self::ts_sinatura( $data, ANPA_Socios_Colab_Service::hoxe(), wp_timezone(), time() )', "'aceptacion_rexistrada' );", "'acordo_doc_gardado' );", 'self::borrar_ficheiro_acordo( $vello );', 'return new WP_Error(' ) as $k ) {
			$this->assertStringContainsString( $k, $f, $k );
		}
		$this->assertLessThan( strpos( $f, '$wpdb->update(' ), strpos( $f, 'self::recibir_documento( $ficheiro )' ), 'an invalid file records nothing' );
		$this->assertStringContainsString( "if ( false === \$n ) {\n\t\t\tself::borrar_ficheiro_acordo( \$doc );", $f, 'no orphan file when the row fails' );

		$g = $this->fn( 'gardar_documento_acordo' );
		$this->assertStringContainsString( "'papel' !== \$a['modo']", $g, 'only for a paper acceptance' );
		$this->assertStringContainsString( "AND acordo_modo = 'papel' AND acordo_version > 0", $g );
		$this->assertStringContainsString( "'' !== \$vello ? 'acordo_doc_substituido' : 'acordo_doc_gardado'", $g );
		$this->assertLessThan( strpos( $g, 'self::borrar_ficheiro_acordo( $vello );' ), strpos( $g, '$wpdb->query(' ), 'the old file goes once the new one is recorded' );

		$this->assertStringContainsString( "SET acordo_doc = '', acordo_ligazon = '' WHERE id = %d", $this->fn( 'borrar_documento_acordo' ) );
		$this->assertStringContainsString( 'self::nome_doc_valido( $nome )', $this->fn( 'borrar_ficheiro_acordo' ) );
	}

	public function test_web_paths_record_web(): void {
		$this->assertStringContainsString( "'acordo_modo'    => 'web',", $this->fn( 'aprobar_solicitude' ) );
		$v = $this->fn( 'volver', 'includes/class-anpa-socios-colab-curso.php' );
		$this->assertStringContainsString( "'acordo_modo'    => 'web',", $v );
		$this->assertStringContainsString( "'acordo_doc'     => '',", $v );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Captacion::borrar_ficheiro_acordo( (string) ( \$c['acordo_doc'] ?? '' ) );", $v );
	}

	public function test_schema(): void {
		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "const DB_VERSION     = '1.7.0';", $db );
		$this->assertStringContainsString( "acordo_modo varchar(6) not null default '',", $db );
		$this->assertStringContainsString( "acordo_doc varchar(80) not null default '',", $db );
		$i = $this->fn( 'instalar', 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "LIKE 'acordo_modo'", $i );
		$this->assertLessThan( strpos( $i, 'update_option( self::VERSION_OPTION' ), strpos( $i, 'null === $col_modo' ) );
	}

	public function test_file_deleted_with_the_shop_wipe_and_uninstall(): void {
		$s = 'includes/class-anpa-socios-colab-service.php';
		$this->assertStringContainsString( 'self::borrar_documento_acordo( $c );', $this->fn( 'eliminar_por_retencion', $s ) );
		$d = $this->fn( 'depurar_comercio', $s );
		$this->assertStringContainsString( 'self::borrar_documento_acordo( $c );', $d );
		$this->assertStringContainsString( "acordo_doc = ''", $d );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Captacion::borrar_ficheiro_acordo( \$doc );", $this->fn( 'borrar_documento_acordo', $s ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::borrar_dir_privado();', $this->fn( 'wipe', 'includes/class-anpa-socios-backup.php' ) );
		$u = $this->src( 'uninstall.php' );
		$this->assertStringContainsString( "'/anpa-socios-privado'", $u );
		$this->assertStringContainsString( "\$privado . '/acordos'", $u );
		$this->assertStringContainsString( '! is_link( $privado )', $u, 'never follows a link' );
	}

	// ── wp-admin ──────────────────────────────────────────────────────

	public function test_download_handler(): void {
		$reg = $this->fn( 'register', self::ADMIN );
		$this->assertStringContainsString( "add_action( 'admin_post_anpa_colab_acordo_doc', array( __CLASS__, 'handle_acordo_doc' ) );", $reg );
		$this->assertStringContainsString( "add_action( 'admin_post_anpa_colab_acordo_subir', array( __CLASS__, 'handle_acordo_subir' ) );", $reg );
		$h = $this->fn( 'handle_acordo_doc', self::ADMIN );
		$this->assertStringStartsWith( "function handle_acordo_doc(): void {\n\t\tif ( ! current_user_can( self::CAP ) ) {", $h );
		$this->assertStringContainsString( 'check_admin_referer( self::nonce_doc( $id ) );', $h );
		$this->assertSame( 'anpa_colab_acordo_doc_7', ANPA_Socios_Colab_Captacion_Admin::nonce_doc( 7 ), 'bound to the shop' );
		foreach ( array( 'ANPA_Socios_Colab_Captacion::documento_acordo( $c )', "self::volver( 'cap_doc_non', 'establecementos'", "'acordo_doc_visto' );", 'nocache_headers();', "header( 'Content-Type: ' . \$doc['mime'] );", "header( 'Content-Disposition: attachment; filename=\"' . \$doc['nome'] . '\"' );", "header( 'X-Content-Type-Options: nosniff' );", 'no-store', "readfile( \$doc['ruta'] );", 'exit;' ) as $k ) {
			$this->assertStringContainsString( $k, $h, $k );
		}
		$this->assertLessThan( strpos( $h, 'readfile' ), strpos( $h, 'check_admin_referer' ) );
		$u = $this->fn( 'url_doc', self::ADMIN );
		$this->assertStringContainsString( "'action'   => 'anpa_colab_acordo_doc',", $u );
		$this->assertStringContainsString( "'id'       => \$id,", $u );
		$this->assertStringContainsString( 'wp_create_nonce( self::nonce_doc( $id ) )', $u );
		$this->assertStringNotContainsString( 'acordo_doc\']', $u, 'no stored name in the URL' );
	}

	public function test_upload_and_acceptance_handlers(): void {
		$s = $this->fn( 'handle_acordo_subir', self::ADMIN );
		$this->assertStringStartsWith( "function handle_acordo_subir(): void {\n\t\tself::gardar( 'anpa_colab_acordo_subir' );", $s );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::gardar_documento_acordo( $id, self::ficheiro_post(), self::actor(), self::ligazon_post() )', $s );
		$this->assertStringContainsString( "self::volver( 'cap_doc_gardado', 'establecementos'", $s );
		$a = $this->fn( 'handle_aceptacion', self::ADMIN );
		$this->assertStringContainsString( 'if ( true !== $r ) {', $a, 'a WP_Error is not a success' );
		$this->assertStringContainsString( "self::fallo( \$r, 'establecementos', array(), \$ancora );", $a );
		$fp = $this->fn( 'ficheiro_post', self::ADMIN );
		$this->assertStringNotContainsString( "'name'", $fp, 'the browser name is not passed on' );
		$this->assertStringContainsString( "is_scalar( \$f['tmp_name'] ?? null )", $fp, 'a single file, never a list' );
		$m = ANPA_Socios_Colab_Captacion_Admin::avisos( array(), '' );
		foreach ( array( 'cap_doc_gardado', 'cap_doc_non' ) as $k ) {
			$this->assertArrayHasKey( $k, $m );
			$this->assertMatchesRegularExpression( '/^[a-z0-9_]+$/', $k, 'survives sanitize_key()' );
		}
	}

	public function test_agreement_cell(): void {
		$c = $this->fn( 'celda_acordo', self::ADMIN );
		foreach ( array( "'web'   => __( 'na web', 'anpa-socios' ),", "'papel' => __( 'en papel', 'anpa-socios' ),", "esc_html__( 'Ver o documento', 'anpa-socios' )", "__( 'Substituír', 'anpa-socios' )", "__( 'Subir o documento asinado', 'anpa-socios' )", 'self::url_doc( $id )', 'enctype="multipart/form-data"', 'name="data"', 'max="', "__( 'Documento asinado (opcional)', 'anpa-socios' )" ) as $k ) {
			$this->assertStringContainsString( $k, $c, $k );
		}
		$f = $this->fn( 'form_documento', self::ADMIN );
		$this->assertStringContainsString( 'value="anpa_colab_acordo_subir"', $f );
		$this->assertStringContainsString( "wp_nonce_field( 'anpa_colab_acordo_subir', '_wpnonce', true, false )", $f );
		$this->assertStringContainsString( 'enctype="multipart/form-data"', $f );
		$d = $this->fn( 'campo_documento', self::ADMIN );
		$this->assertStringContainsString( 'type="file"', $d );
		$this->assertStringContainsString( 'PDF, JPG ou PNG, 5 MB como máximo. Gárdase de forma privada: só a administración pode velo.', $d );
	}

	public function test_shop_form_fieldset_and_handler(): void {
		$r = $this->fn( 'render_comercios', self::COLAB );
		$this->assertStringContainsString( '<form method="post" action="\' . $post . \'" enctype="multipart/form-data"><input type="hidden" name="action" value="anpa_colab_comercio">', $r );
		$this->assertStringContainsString( 'self::acordo_papel_aplica( $editar )', $r );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion_Admin::fieldset_acordo_papel(', $r );
		$fs = $this->fn( 'fieldset_acordo_papel', self::ADMIN );
		foreach ( array( 'Acordo de colaboración', 'Asinou o acordo en papel', 'Persoa que o asinou', 'Data da sinatura', 'name="acordo[si]"', 'name="acordo[persoa]"', 'maxlength="120"', 'name="acordo[data]"', 'type="date"', "'acordo_documento'", "__( 'Documento asinado (opcional)', 'anpa-socios' )" ) as $k ) {
			$this->assertStringContainsString( $k, $fs, $k );
		}
		$ap = $this->fn( 'acordo_papel_aplica', self::COLAB );
		$this->assertStringContainsString( 'null === ANPA_Socios_Colab_Captacion::acordo_vixente()', $ap );
		$this->assertStringContainsString( "0 === (int) ANPA_Socios_Colab_Captacion::aceptacion( \$c )['version']", $ap, 'only shops without an acceptance' );

		$h = $this->fn( 'handle_comercio', self::COLAB );
		$this->assertLessThan( strpos( $h, 'Service::gardar_comercio(' ), strpos( $h, 'self::erros_acordo_papel( $papel )' ), 'a missing name is caught before anything is saved' );
		$this->assertLessThan( strpos( $h, 'ANPA_Socios_Colab_Captacion::rexistrar_aceptacion(' ), strpos( $h, 'Service::gardar_comercio(' ), 'the shop first' );
		$this->assertStringContainsString( 'if ( true === $ac ) {', $h );
		$this->assertStringContainsString( 'Gardouse o comercio, pero non a aceptación do acordo en papel', $h, 'an error keeps the shop and says so' );
		$this->assertStringContainsString( "self::volver( \$papel_ok ? 'comercio_acordo' : 'comercio', 'establecementos' );", $h );
		$this->assertStringContainsString( "'comercio_acordo'", $this->fn( 'render_aviso', self::COLAB ) );
		$e = $this->fn( 'erros_acordo_papel', self::COLAB );
		$this->assertStringContainsString( "'acordo_persoa'", $e );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::ts_sinatura(', $e );
	}

	public function test_audit_labels(): void {
		foreach ( array( 'acordo_doc_gardado', 'acordo_doc_substituido', 'acordo_doc_visto' ) as $k ) {
			// 1.112.0: the module's labels moved to the module.
			$this->assertArrayHasKey( $k, ANPA_Socios_Colab_Modulo::ETIQUETAS_AUDITORIA, $k );
			$this->assertArrayNotHasKey( $k, ANPA_Socios_Auditoria::ACCIONS, $k );
			$this->assertLessThanOrEqual( 40, strlen( $k ), 'fits the audit column' );
		}
	}

	public function test_nothing_private_printed(): void {
		foreach ( array( self::ADMIN, self::COLAB ) as $f ) {
			$s = $this->src( $f );
			$this->assertStringNotContainsString( "['ruta']", str_replace( "readfile( \$doc['ruta'] )", '', str_replace( "filesize( \$doc['ruta'] )", '', $s ) ), $f . ': the path is only read to stream it' );
			$this->assertStringNotContainsString( "esc_html( (string) ( \$comercio['acordo_doc']", $s );
		}
	}
}
