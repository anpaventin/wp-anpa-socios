<?php
/**
 * 1.115.0: the collaborators module after a restored backup (its hourly event
 * follows the restored switch in the same request, through a core action)
 * and the «Materiais» tab with the generic «Establecemento colaborador»
 * badge (tab only while the module is on, its place, the formats, the
 * addresses, the escaping, the shared engine and the shop panel block).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
// A small in-memory WP-Cron and object cache for the restore test.
if ( ! function_exists( '_get_cron_array' ) ) {
	function _get_cron_array() {
		return isset( $GLOBALS['anpa_test_cron'] ) && is_array( $GLOBALS['anpa_test_cron'] ) ? $GLOBALS['anpa_test_cron'] : array();
	}
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( $ts, $recurrence, $hook, $args = array() ) {
		$GLOBALS['anpa_test_cron'][ (int) $ts ][ $hook ][ md5( serialize( $args ) . count( _get_cron_array() ) ) ] = array( 'schedule' => $recurrence, 'args' => $args );
		return true;
	}
}
if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( $hook ) {
		$n = 0;
		foreach ( _get_cron_array() as $ts => $eventos ) {
			if ( isset( $eventos[ $hook ] ) ) {
				$n += count( $eventos[ $hook ] );
				unset( $GLOBALS['anpa_test_cron'][ $ts ][ $hook ] );
			}
		}
		return $n;
	}
}
if ( ! function_exists( 'wp_cache_delete' ) ) {
	function wp_cache_delete( $key, $group = '' ) {
		$GLOBALS['anpa_test_cache_borrado'][] = $group . ':' . $key;
		return true;
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-modulos-regras.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-modulo.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-materiais.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-backup.php';

final class Test_ANPA_Socios_Colab_Materiais extends TestCase {

	const MATERIAIS = 'includes/class-anpa-socios-colab-materiais.php';
	const MODULO    = 'includes/class-anpa-socios-colab-modulo.php';
	const MOTOR     = 'assets/js/colab-distintivo.js';

	protected function setUp(): void {
		$GLOBALS['anpa_test_cron']          = array();
		$GLOBALS['anpa_test_cache_borrado'] = array();
	}

	protected function tearDown(): void {
		global $wp_options;
		unset( $wp_options['anpa_colab_activo'] );
		$GLOBALS['anpa_test_cron'] = array();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $rel, string $name ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function privado( string $clase, string $nome, array $args ) {
		$m = new ReflectionMethod( $clase, $nome );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invokeArgs( null, $args );
	}

	private function eventos(): int {
		return ANPA_Socios_Modulos_Regras::eventos( _get_cron_array(), ANPA_Socios_Colab_Modulo::CRON_HOOK );
	}

	// ── A. The hourly event after a restored backup ───────────────────

	public function test_the_restore_announces_itself_only_after_the_commit(): void {
		$r = $this->fn( 'includes/class-anpa-socios-backup.php', 'restore' );
		$this->assertSame( 1, substr_count( $r, "do_action( 'anpa_socios_copia_restaurada', \$backup_version );" ) );
		$accion = strpos( $r, "do_action( 'anpa_socios_copia_restaurada'" );
		$this->assertGreaterThan( strpos( $r, "query( 'COMMIT' )" ), $accion, 'only once the data are stored' );
		$this->assertGreaterThan( strpos( $r, 'self::restore_options( $restore_options )' ), $accion );
		$this->assertLessThan( strrpos( $r, 'return true;' ), $accion );
		$this->assertLessThan( strpos( $r, 'if ( ! empty( $ambiguous ) ) {' ), $accion, 'a «partial» restore is stored too' );
		// Every early return (refused or rolled back) comes before it.
		$this->assertSame( false, strpos( substr( $r, 0, (int) $accion ), 'do_action(' ), 'no announcement on a failed restore' );
		$b = $this->src( 'includes/class-anpa-socios-backup.php' );
		$this->assertStringNotContainsString( 'ANPA_Socios_Colab_Modulo', $b, 'the core never calls the module class' );
		// The restore drops the cached copies of every option it writes.
		$w = $this->fn( 'includes/class-anpa-socios-backup.php', 'write_option' );
		foreach ( array( "wp_cache_delete( \$key, 'options' );", "wp_cache_delete( 'alloptions', 'options' );", "wp_cache_delete( 'notoptions', 'options' );" ) as $c ) {
			$this->assertStringContainsString( $c, $w );
		}
		$this->assertContains( 'anpa_colab_activo', ANPA_Socios_Backup::OPCIONS_COLAB, 'the switch travels in the backup' );
	}

	public function test_the_module_answers_the_restore(): void {
		$c = $this->fn( self::MODULO, 'conectar' );
		$this->assertStringContainsString( "add_action( 'anpa_socios_copia_restaurada', array( __CLASS__, 'copia_restaurada' ), 10, 0 );", $c );
		$f = $this->fn( self::MODULO, 'copia_restaurada' );
		$this->assertStringContainsString( 'self::asegurar_cron();', $f );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::limpar_cache();', $f );
		$this->assertLessThan( strpos( $f, 'self::asegurar_cron();' ), strpos( $f, "wp_cache_delete( ANPA_Socios_Colab_DB::OPTION_ACTIVO, 'options' );" ), 'the switch is read fresh' );
		$this->assertTrue( is_callable( array( 'ANPA_Socios_Colab_Modulo', 'copia_restaurada' ) ) );
	}

	public function test_restored_on_leaves_exactly_one_event(): void {
		global $wp_options;
		$wp_options['anpa_colab_activo'] = '1';
		$this->assertSame( 0, $this->eventos(), 'the wipe removed it' );
		ANPA_Socios_Colab_Modulo::copia_restaurada();
		$this->assertSame( 1, $this->eventos() );
		ANPA_Socios_Colab_Modulo::copia_restaurada();
		$this->assertSame( 1, $this->eventos(), 'never a second copy' );
		$this->assertContains( 'options:anpa_colab_activo', $GLOBALS['anpa_test_cache_borrado'] );
		// Two copies (two requests at once) become one.
		wp_schedule_event( time() + 99, 'hourly', ANPA_Socios_Colab_Modulo::CRON_HOOK );
		$this->assertSame( 2, $this->eventos() );
		ANPA_Socios_Colab_Modulo::copia_restaurada();
		$this->assertSame( 1, $this->eventos() );
	}

	public function test_restored_off_leaves_no_event(): void {
		global $wp_options;
		wp_schedule_event( time() + 60, 'hourly', ANPA_Socios_Colab_Modulo::CRON_HOOK );
		$wp_options['anpa_colab_activo'] = '0';
		ANPA_Socios_Colab_Modulo::copia_restaurada();
		$this->assertSame( 0, $this->eventos() );
		unset( $wp_options['anpa_colab_activo'] );
		wp_schedule_event( time() + 60, 'hourly', ANPA_Socios_Colab_Modulo::CRON_HOOK );
		ANPA_Socios_Colab_Modulo::copia_restaurada();
		$this->assertSame( 0, $this->eventos(), 'a backup without the switch: the module is off' );
	}

	// ── B. The «Materiais» tab ────────────────────────────────────────

	public function test_tab_only_while_the_module_is_on(): void {
		$this->assertSame( array(), ANPA_Socios_Colab_Materiais::engadir_pestana( array(), false ) );
		$this->assertSame( 'x', ANPA_Socios_Colab_Materiais::engadir_pestana( 'x', true ) );
		$p = ANPA_Socios_Colab_Materiais::engadir_pestana( array(), true );
		$this->assertSame( array( 'materiais' ), array_keys( $p ) );
		$this->assertSame( 'Materiais', $p['materiais']['etiqueta'] );
		$this->assertSame( 65, $p['materiais']['orde'] );
		$this->assertSame( 0, $p['materiais']['pendentes'] );
		$this->assertSame( array( 'ANPA_Socios_Colab_Materiais', 'render_pestana' ), $p['materiais']['render'] );
		$this->assertTrue( is_callable( $p['materiais']['render'] ) );
		// The admin page only runs the filter while the module is on.
		$this->assertStringContainsString( "if ( ! \$activo ) {\n\t\t\treturn \$base;", $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'pestanas' ) );
		$this->assertSame( array( 'resumo', 'axustes' ), array_keys( $this->privado( 'ANPA_Socios_Colab_Admin', 'pestanas_base', array( false, array() ) ) ) );
	}

	public function test_tab_sits_between_uses_and_settings(): void {
		$base  = $this->privado( 'ANPA_Socios_Colab_Admin', 'pestanas_base', array( true, array() ) );
		$todas = $this->privado( 'ANPA_Socios_Colab_Admin', 'limpar_pestanas', array( $base, ANPA_Socios_Colab_Materiais::engadir_pestana( $base, true ) ) );
		$this->assertSame( array( 'resumo', 'establecementos', 'vantaxes', 'difusion', 'consultas', 'materiais', 'axustes' ), array_keys( $todas ) );
		$this->assertSame( 'materiais', $this->privado( 'ANPA_Socios_Colab_Admin', 'vista', array( 'materiais', $todas ) ) );
		$this->assertSame( 'resumo', $this->privado( 'ANPA_Socios_Colab_Admin', 'vista', array( 'materiais', $base ) ), 'without the class the tab does not exist' );
	}

	public function test_the_module_loads_and_hooks_the_tab(): void {
		$p = $this->src( 'anpa-socios.php' );
		$carga = strpos( $p, "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-materiais.php';" );
		$this->assertNotFalse( $carga );
		$this->assertLessThan( strpos( $p, "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-modulo.php';" ), $carga );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Materiais::register();', $this->fn( self::MODULO, 'conectar' ) );
		$this->assertStringContainsString( "add_filter( 'anpa_colab_admin_pestanas', array( __CLASS__, 'engadir_pestana' ), 10, 2 );", $this->fn( self::MATERIAIS, 'register' ) );
		$r = $this->fn( self::MATERIAIS, 'render_pestana' );
		$this->assertStringContainsString( "if ( ! current_user_can( self::CAP ) ) {\n\t\t\treturn;", $r, 'same capability as the other tabs' );
		$this->assertSame( 'manage_options', ANPA_Socios_Colab_Materiais::CAP );
		$this->assertSame( ANPA_Socios_Colab_Admin::CAP, ANPA_Socios_Colab_Materiais::CAP );
		// 1.118.0: the texts are saved from Axustes («Textos dos materiais»), never from this tab.
		$this->assertStringNotContainsString( '<form', $r, 'nothing is saved from this tab' );
		$this->assertStringNotContainsString( '<form', $this->fn( self::MATERIAIS, 'render_pezas' ) );
	}

	public function test_formats_and_300_dpi_sizes(): void {
		$f = ANPA_Socios_Colab_Materiais::FORMATOS;
		$this->assertSame( array( 'a5', 'cadrado' ), array_keys( $f ) );
		$this->assertSame( array( 148, 210 ), array( $f['a5']['ancho_mm'], $f['a5']['alto_mm'] ) );
		$this->assertSame( array( 120, 120 ), array( $f['cadrado']['ancho_mm'], $f['cadrado']['alto_mm'] ) );
		$this->assertSame( array( 1748, 2480 ), array( $f['a5']['ancho_px'], $f['a5']['alto_px'] ) );
		$this->assertSame( array( 1417, 1417 ), array( $f['cadrado']['ancho_px'], $f['cadrado']['alto_px'] ) );
		foreach ( $f as $k => $d ) {
			$this->assertSame( (int) round( $d['ancho_mm'] * 300 / 25.4 ), $d['ancho_px'], $k );
			$this->assertSame( (int) round( $d['alto_mm'] * 300 / 25.4 ), $d['alto_px'], $k );
		}
		$this->assertGreaterThanOrEqual( 1200, ANPA_Socios_Colab_Materiais::QR_PX_MIN );
	}

	public function test_domain_under_the_qr(): void {
		$this->assertSame( 'www.anpa-exemplo.gal', ANPA_Socios_Colab_Materiais::dominio( 'https://WWW.anpa-exemplo.gal/' ) );
		$this->assertSame( 'anpa.example.org', ANPA_Socios_Colab_Materiais::dominio( ' http://anpa.example.org/vantaxes/?x=1 ' ) );
		$this->assertSame( '', ANPA_Socios_Colab_Materiais::dominio( '' ) );
		$this->assertSame( '', ANPA_Socios_Colab_Materiais::dominio( '/so-un-camiño' ) );
		$this->assertSame( '', ANPA_Socios_Colab_Materiais::dominio( 'https://exa"mple.org/' ) );
	}

	public function test_config_carries_only_safe_addresses_and_translated_texts(): void {
		$c = ANPA_Socios_Colab_Materiais::config( ' ANPA Proba ', 'https://exemplo.gal/logo.png', 'https://exemplo.gal/vantaxes/', 'exemplo.gal' );
		$this->assertSame( 'ANPA Proba', $c['asociacion'] );
		$this->assertSame( 'https://exemplo.gal/logo.png', $c['logo'] );
		$this->assertSame( 'https://exemplo.gal/vantaxes/', $c['url'] );
		$this->assertSame( ANPA_Socios_Colab_Materiais::FORMATOS, $c['formatos'] );
		$this->assertSame( 'button', $c['boton'] );
		foreach ( array( 'titular', 'vantaxes', 'carne', 'consulta', 'a5', 'cadrado', 'png', 'svg', 'imprimir', 'vista_previa', 'vista_qr', 'sen_logo', 'erro_qr', 'erro_png', 'erro_imprimir', 'titulo_impresion', 'preparando' ) as $k ) {
			$this->assertNotSame( '', (string) ( $c['textos'][ $k ] ?? '' ), $k );
		}
		$this->assertSame( 'Establecemento colaborador', $c['textos']['titular'] );
		$this->assertSame( 'Vantaxes para as familias socias da ANPA', $c['textos']['vantaxes'] );
		$this->assertSame( 'Amosa o teu carné de socio/a', $c['textos']['carne'] );
		$this->assertSame( 'Consulta aquí as vantaxes', $c['textos']['consulta'] );
		$this->assertArrayNotHasKey( 'bloque_titulo', $c['textos'] );

		$mal = ANPA_Socios_Colab_Materiais::config( 'A', 'javascript:alert(1)', 'data:text/html,x', 'x' );
		$this->assertSame( '', $mal['logo'] );
		$this->assertSame( '', $mal['url'], 'no QR without a web address' );

		$panel = ANPA_Socios_Colab_Materiais::config( 'A', '', 'https://e.gal/v/', 'e.gal', 'panel' );
		$this->assertSame( 'O teu distintivo', $panel['textos']['bloque_titulo'] );
		$this->assertNotSame( '', $panel['textos']['bloque_axuda'] );
		$this->assertSame( 'anpa-colab-boton anpa-colab-boton--secundario', $panel['boton'] );
		$this->assertStringNotContainsString( 'Axustes', $panel['textos']['sen_logo'], 'a shop cannot change the logo' );

		// The badge carries no data of a shop or a family.
		$this->assertSame( array( 'asociacion', 'logo', 'url', 'dominio', 'formatos', 'qr_px', 'boton', 'aviso', 'textos', 'cores' ), array_keys( $c ) );
		$actual = $this->fn( self::MATERIAIS, 'config_actual' );
		foreach ( array( 'ANPA_Socios_Config::association_name()', 'ANPA_Socios_Colab_Service::logo_carne_url()', 'ANPA_Socios_Colab_Page::url_directorio()', "self::dominio( home_url( '/' ) )" ) as $s ) {
			$this->assertStringContainsString( $s, $actual );
		}
	}

	public function test_config_attribute_is_escaped(): void {
		$c = ANPA_Socios_Colab_Materiais::config( '"><script>alert(1)</script>&amp;\'', '', 'https://e.gal/v/', 'e.gal' );
		$a = ANPA_Socios_Colab_Materiais::atributo( $c );
		$this->assertStringNotContainsString( '<', $a );
		$this->assertStringNotContainsString( '>', $a );
		$this->assertStringNotContainsString( '"', $a );
		$this->assertStringNotContainsString( "'", $a );
		$this->assertSame( $c, json_decode( html_entity_decode( $a, ENT_QUOTES, 'UTF-8' ), true ), 'the page reads back the same configuration' );
		$this->assertStringContainsString( 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT', $this->fn( self::MATERIAIS, 'atributo' ) );
		$r = $this->fn( self::MATERIAIS, 'render_pestana' );
		$this->assertSame( 2, substr_count( $r, "data-config=\"' . self::atributo( \$config ) . '\"" ) );
		$this->assertStringContainsString( "data-qr-url=\"' . esc_attr( \$url ) . '\"", $r );
		$this->assertStringContainsString( "readonly value=\"' . esc_attr( \$url ) . '\"", $r );
	}

	public function test_both_addresses_and_missing_pages(): void {
		$r = $this->fn( self::MATERIAIS, 'render_pestana' );
		$this->assertStringContainsString( '$url_dir = ANPA_Socios_Colab_Page::url_directorio();', $r );
		$this->assertStringContainsString( '$url_adh = ANPA_Socios_Colab_Page::url_adhesion();', $r );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Page::SC_LISTA', $r );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Page::SC_ADHESION', $r );
		// A missing page: a notice with the way to create it, never a broken button.
		$this->assertSame( 2, substr_count( $r, 'self::aviso_falta(' ) );
		$this->assertStringContainsString( "if ( '' === \$url ) {\n\t\t\t\tself::aviso_falta( \$q[2], \$q[4] );\n\t\t\t\tcontinue;", $r );
		$this->assertStringContainsString( "if ( '' === \$config['url'] ) {", $r );
		$a = $this->fn( self::MATERIAIS, 'aviso_falta' );
		$this->assertStringContainsString( "admin_url( 'post-new.php?post_type=page' )", $a );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Admin::url( 'axustes' )", $a );
		// Without JavaScript: what is needed, and the addresses are printed by the server.
		$this->assertStringContainsString( '<noscript>', $r );
		$this->assertStringContainsString( 'fai falta JavaScript', $r );
		$this->assertStringContainsString( 'wp_enqueue_script( self::rexistrar_script() );', $r );
		$this->assertStringContainsString( 'array( ANPA_Socios_Colab_Page::registrar_qr() )', $this->fn( self::MATERIAIS, 'rexistrar_script' ) );
	}

	// ── The shared engine (assets/js/colab-distintivo.js) ─────────────

	public function test_engine_builds_markup_safely(): void {
		$js = $this->src( self::MOTOR );
		foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'eval(', 'new Function' ) as $mal ) {
			$this->assertStringNotContainsString( $mal, $js, $mal );
		}
		$e = $this->fn( self::MOTOR, 'escXml' );
		foreach ( array( "/&/g, '&amp;'", "/</g, '&lt;'", "/>/g, '&gt;'", "/\"/g, '&quot;'", "/'/g, '&apos;'" ) as $s ) {
			$this->assertStringContainsString( $s, $e );
		}
		$this->assertStringContainsString( '\'">\' + escXml(l) + \'</text>\'', $this->fn( self::MOTOR, 'linhasTexto' ), 'every drawn text is escaped' );
		$this->assertStringContainsString( 'var href = escXml(logo.src);', $this->fn( self::MOTOR, 'logoSvg' ) );
		$this->assertStringContainsString( "global.qrcode(0, 'M')", $this->fn( self::MOTOR, 'matrizQr' ), 'error correction level M' );
		// No visible text is hard-coded: all of them come from PHP.
		foreach ( array( "'Establecemento colaborador'", "'Descargar PNG'", "'Imprimir'", "'Consulta aquí as vantaxes'" ) as $t ) {
			$this->assertStringNotContainsString( $t, $js, $t );
		}
		$this->assertStringNotContainsString( 'wp.i18n', $js );
	}

	public function test_engine_sizes_qr_print_and_logo(): void {
		$js = $this->src( self::MOTOR );
		// QR boxes: 60–80 mm in A5 and 45–52 mm in the square, so the modules
		// are at least 30 mm (A5) and 28 mm (square) for any URL.
		// 1.118.0: the texts are editable, so the drawing is fitted (corpoA5/corpoCadrado
		// call axustar() with sizes scaled by `s`, never below 75 %).
		$this->assertStringContainsString( 'return axustar(function (s) { return debuxoA5(cfg, q, logo, ids, s); }, 0.75);', $this->fn( self::MOTOR, 'corpoA5' ) );
		$this->assertStringContainsString( 'return axustar(function (s) { return debuxoCadrado(cfg, q, logo, ids, s); }, 0.75);', $this->fn( self::MOTOR, 'corpoCadrado' ) );
		// 1.120.1: both formats are one drawing (debuxoInsignia) with the sizes of each.
		$this->assertStringContainsString( 'return debuxoInsignia(cfg, q, logo, ids, s, INSIGNIA_A5);', $this->fn( self::MOTOR, 'debuxoA5' ) );
		$this->assertStringContainsString( 'return debuxoInsignia(cfg, q, logo, ids, s, INSIGNIA_CADRADO);', $this->fn( self::MOTOR, 'debuxoCadrado' ) );
		$ins = $this->fn( self::MOTOR, 'debuxoInsignia' );
		$this->assertStringContainsString( 'var lado = Math.max(d.qMin, Math.min(d.qMax, resto));', $ins );
		$this->assertStringContainsString( 'o += caixaQr(q, (W - lado) / 2, y, lado, d.qPad);', $ins, 'the QR centred' );
		$this->assertStringContainsString( 'return { svg: o, cabe: resto >= d.qMin };', $ins );
		$this->assertStringContainsString( 'qMin: 60, qMax: 76, qPad: 2,', $js );
		$this->assertStringContainsString( 'qMin: 38, qMax: 44, qPad: 1.5,', $js );
		foreach ( array( 21, 25, 29, 33, 41, 57 ) as $n ) {
			$this->assertGreaterThanOrEqual( 30.0, $n * ( 60 - 4 ) / ( $n + 8 ), 'A5, ' . $n . ' modules' );
			$this->assertGreaterThanOrEqual( 25.0, $n * ( 38 - 3 ) / ( $n + 8 ), 'square, ' . $n . ' modules' );
		}
		// Every editable text of the badge keeps a place (the card reminder too, small).
		foreach ( array( "texto(cfg, 'titular'), max, d.titulo * s,", "texto(cfg, 'vantaxes'), max, d.vantaxes * s,", "texto(cfg, 'carne'), max, d.carne * s,", "texto(cfg, 'consulta'), max, d.consulta * s,", "String(cfg.dominio || ''), max, d.dominio," ) as $t ) {
			$this->assertStringContainsString( $t, $ins, $t );
		}
		// Readable at full size: A5 ≥ 5.4 mm under the title, the square ≥ 3.2 mm.
		$this->assertStringContainsString( 'titulo: 12.5, vantaxes: 6, carne: 5.4, consulta: 6.4, dominio: 6,', $js );
		$this->assertStringContainsString( 'titulo: 7.6, vantaxes: 3.6, carne: 3.2, consulta: 3.6, dominio: 3.6,', $js );
		$this->assertStringContainsString( 'var mod = interior / (q.n + 8);', $this->fn( self::MOTOR, 'caixaQr' ), 'quiet zone of four modules' );
		$p = $this->fn( self::MOTOR, 'imprimir' );
		$this->assertStringContainsString( "'@page{size:' + w + ' ' + h + ';margin:0}'", $p );
		$this->assertStringContainsString( "<title>' + escXml(titulo) + '</title>", $p );
		$this->assertStringContainsString( 'pngDeSvg(svgDistintivo(k, cfg, logo, { w: f.ancho_px, h: f.alto_px }), f.ancho_px, f.alto_px)', $js, 'PNG at the size given by PHP' );
		$this->assertStringContainsString( 'return conPpp(blob, 300);', $this->fn( self::MOTOR, 'con300ppp' ) );
		$this->assertStringContainsString( 'var ppm = Math.round(ppp / 0.0254);', $this->fn( self::MOTOR, 'conPpp' ) );
		$this->assertSame( 11811, (int) round( 300 / 0.0254 ), '300 dpi in pixels per metre' );
		$l = $this->fn( self::MOTOR, 'cargarLogo' );
		$this->assertStringContainsString( ".catch(function () { return null; });", $l, 'a logo that fails never breaks the badge' );
		$this->assertStringContainsString( "credentials: mesma ? 'same-origin' : 'omit'", $l );
		$this->assertStringContainsString( "if (urlSegura(cfg.logo) && !logo) { aviso(avisos, cfg, texto(cfg, 'sen_logo')); }", $this->fn( self::MOTOR, 'montar' ) );
	}

	/** 1.120.1: the badge as the campaign sticker. */
	public function test_badge_is_drawn_as_the_campaign_sticker(): void {
		$js  = $this->src( self::MOTOR );
		$ins = $this->fn( self::MOTOR, 'debuxoInsignia' );
		// White, a thin rounded dark green border, no green header band.
		$m = $this->fn( self::MOTOR, 'marcoSvg' );
		$this->assertStringContainsString( "' fill=\"none\" stroke=\"' + COR.verde + '\"", $m );
		$this->assertStringNotContainsString( 'altoCab', $m );
		$this->assertStringContainsString( 'var o = marcoSvg(W, H, m, d.r);', $ins );
		// The logo centred at the top (the name in its place without a logo).
		$this->assertStringContainsString( 'if (logo) { return logoSvg(logo, W / 2, arriba + r, r, ids.logo); }', $this->fn( self::MOTOR, 'logoCentro' ) );
		// The network line between two terracotta lines; the shop icon in terracotta, drawn as paths.
		$this->assertStringContainsString( "terracota: '#a0492f',", $js );
		$r = $this->fn( self::MOTOR, 'etiquetaRede' );
		$this->assertSame( 2, substr_count( $r, "'<line x1=\"'" ) );
		$this->assertStringContainsString( "' stroke=\"' + COR.terracota + '\"", $r );
		$this->assertStringContainsString( "String(t || '').toUpperCase()", $r );
		$this->assertStringContainsString( "o += etiquetaRede(texto(cfg, 'rede'),", $ins );
		$i = $this->fn( self::MOTOR, 'iconaTenda' );
		$this->assertStringContainsString( "fill=\"none\" stroke=\"' + COR.terracota + '\"", $i );
		$this->assertGreaterThanOrEqual( 5, substr_count( $i, "'<path d=\"" ) );
		$this->assertStringNotContainsString( '<image', $i, 'no new image file' );
		$this->assertStringContainsString( 'o += iconaTenda((W - wI) / 2, y, wI);', $ins );
		// The big title in a bold serif, measured in the same font.
		$this->assertStringContainsString( "var SERIF = \"Georgia, 'Times New Roman', Times, serif\";", $js );
		$this->assertStringContainsString( "partir(texto(cfg, 'titular'), max, d.titulo * s, d.titulo * 0.75 * s, 2, 700, SERIF)", $ins );
		$this->assertStringContainsString( "o += linhasDende(bT, W / 2, y, COR.verde, 700, 'middle', 1.04, FONTE_SERIF);", $ins );
		$this->assertStringContainsString( "medidor.font = peso + ' 100px ' + (fam || SANS);", $this->fn( self::MOTOR, 'ancho' ) );
		// The network line is the editable «Rede de colaboradores» text, never written in the engine.
		$c = ANPA_Socios_Colab_Materiais::config( 'ANPA', '', 'https://e.gal/v/', 'e.gal' );
		$this->assertSame( 'Rede de colaboradores', $c['textos']['rede'] );
		$this->assertSame( 'Outra rede', ANPA_Socios_Colab_Materiais::textos( 'admin', array( 'captacion_rede' => 'Outra rede' ) )['rede'] );
	}

	// ── The shop panel block and the help ─────────────────────────────

	public function test_shop_panel_block_uses_the_same_engine(): void {
		$page = 'includes/class-anpa-socios-colab-page.php';
		$this->assertStringContainsString( '. self::atributo_distintivo()', $this->fn( $page, 'render_acceso' ) );
		$a = $this->fn( $page, 'atributo_distintivo' );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Materiais::config_actual( 'panel' )", $a );
		$this->assertStringContainsString( "' data-distintivo=\"' . ANPA_Socios_Colab_Materiais::atributo( \$config ) . '\"'", $a );
		$this->assertStringContainsString( '$deps[] = ANPA_Socios_Colab_Materiais::rexistrar_script();', $this->fn( $page, 'enqueue_assets' ) );
		$portal = $this->src( 'assets/js/colab-portal.js' );
		$this->assertStringContainsString( "{ id: 'qr', sec: seccionQr() },\n\t\t\t{ id: 'materiais', sec: seccionDistintivo() },", $portal, 'only in the panel of a signed-in shop (1.119.0: its own tab)' );
		$this->assertStringContainsString( 'motor.montar(host, distintivo)', $portal );
		$this->assertStringContainsString( "JSON.parse(root.dataset.distintivo || 'null')", $portal );
		$this->assertStringNotContainsString( 'register_rest_route', $this->src( self::MATERIAIS ), 'no new REST route' );
	}

	public function test_help_mentions_the_materials(): void {
		$h = $this->fn( self::MODULO, 'render_axuda' );
		$this->assertStringContainsString( 'Usos e consultas, Materiais e Axustes', $h );
		$this->assertStringContainsString( 'Materiais: distintivo, cartel, folla de mostrador e imaxe para redes', $h );
	}
}
