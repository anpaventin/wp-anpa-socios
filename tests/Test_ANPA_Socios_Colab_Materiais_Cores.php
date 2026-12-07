<?php
/**
 * 1.124.0: colour palettes and the background image of the printable
 * materials (Colaboradores → Axustes, next to «Textos dos materiais»): the
 * palette whitelist, the contrast rule over every palette (the theme's too),
 * the colours and images in the config of the tab and of the shop panel, the
 * image validation, the guard, the backup and the engine (node).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-materiais.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-backup.php';

if ( ! function_exists( 'get_post_mime_type' ) ) {
	function get_post_mime_type( $id ) {
		return $GLOBALS['anpa_test_adjuntos'][ (int) $id ]['mime'] ?? false;
	}
}
if ( ! function_exists( 'get_attached_file' ) ) {
	function get_attached_file( $id ) {
		return $GLOBALS['anpa_test_adjuntos'][ (int) $id ]['file'] ?? false;
	}
}
if ( ! function_exists( 'wp_get_attachment_url' ) ) {
	function wp_get_attachment_url( $id ) {
		return 'https://exemplo.gal/wp-content/uploads/imaxe-' . (int) $id . '.jpg';
	}
}
if ( ! function_exists( 'get_theme_mod' ) ) {
	function get_theme_mod( $name, $default = false ) {
		return $default;
	}
}
if ( ! function_exists( 'wp_get_global_settings' ) ) {
	function wp_get_global_settings( $path = array() ) {
		return $GLOBALS['anpa_test_tema'] ?? array();
	}
}

final class Test_ANPA_Socios_Colab_Materiais_Cores extends TestCase {

	const MATERIAIS = 'includes/class-anpa-socios-colab-materiais.php';
	const MOTOR     = 'assets/js/colab-distintivo.js';

	/** @var array<int,string> Temp files made by a test. */
	private array $temporais = array();

	protected function setUp(): void {
		unset( $GLOBALS['anpa_test_tema'], $GLOBALS['anpa_test_adjuntos'] );
	}

	protected function tearDown(): void {
		global $wp_options;
		unset( $wp_options[ ANPA_Socios_Colab_Materiais::OPT_ASPECTO ], $GLOBALS['anpa_test_tema'], $GLOBALS['anpa_test_adjuntos'] );
		foreach ( $this->temporais as $f ) {
			if ( is_file( $f ) ) {
				unlink( $f );
			}
		}
		$this->temporais = array();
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

	private function backup( string $name, ...$args ) {
		$m = ( new ReflectionClass( ANPA_Socios_Backup::class ) )->getMethod( $name );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invoke( null, ...$args );
	}

	/** WCAG 2.x contrast, written here on purpose (independent of the class). */
	private function contraste( string $a, string $b ): float {
		$l = static function ( string $h ): float {
			$c = array_map(
				static function ( string $x ): float {
					$v = hexdec( $x ) / 255;
					return $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
				},
				array( substr( $h, 1, 2 ), substr( $h, 3, 2 ), substr( $h, 5, 2 ) )
			);
			return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		};
		$x = $l( $a );
		$y = $l( $b );

		return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
	}

	/** The five pairs of the contrast rule (S2). */
	private function assertContrasteDaPaleta( array $c, string $que ): void {
		$this->assertSame( array( 'principal', 'escuro', 'acento', 'fondo', 'suave', 'texto' ), array_keys( $c ), $que );
		foreach ( $c as $k => $h ) {
			$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $h, $que . ' ' . $k );
		}
		$this->assertGreaterThanOrEqual( 4.5, $this->contraste( $c['principal'], '#ffffff' ), $que . ': principal on white' );
		$this->assertGreaterThanOrEqual( 4.5, $this->contraste( $c['escuro'], $c['fondo'] ), $que . ': escuro on fondo' );
		$this->assertGreaterThanOrEqual( 4.5, $this->contraste( $c['acento'], $c['fondo'] ), $que . ': acento on fondo' );
		$this->assertGreaterThanOrEqual( 4.5, $this->contraste( $c['texto'], $c['fondo'] ), $que . ': texto on fondo' );
		$this->assertGreaterThanOrEqual( 4.5, $this->contraste( $c['escuro'], $c['suave'] ), $que . ': escuro on suave' );
	}

	private function tema( array $cores ): void {
		$p = array();
		foreach ( $cores as $i => $h ) {
			$p[] = array( 'name' => 'C' . $i, 'slug' => 'c' . $i, 'color' => $h );
		}
		$GLOBALS['anpa_test_tema'] = array( 'theme' => $p );
	}

	private function adxunto( int $id, string $mime, int $bytes ): void {
		$f = tempnam( sys_get_temp_dir(), 'anpa' );
		file_put_contents( $f, str_repeat( 'x', $bytes ) );
		$this->temporais[]                      = $f;
		$GLOBALS['anpa_test_adjuntos'][ $id ] = array( 'mime' => $mime, 'file' => $f );
	}

	private function pezas( ?array $cores = null, array $propias = array(), string $ctx = 'admin' ): array {
		$imx = array();
		foreach ( ANPA_Socios_Colab_Materiais::IMAXES as $k => $f ) {
			$imx[ $k ] = 'https://exemplo.gal/img/' . $f;
		}

		return ANPA_Socios_Colab_Materiais::config_pezas( 'ANPA', '', 'https://exemplo.gal/q/', 'exemplo.gal', 'a@exemplo.gal', $imx, ANPA_Socios_Colab_Materiais::valores( array() ), $ctx, $cores, $propias );
	}

	// ── The palettes ──────────────────────────────────────────────────

	public function test_the_palettes_and_the_current_one_is_the_default(): void {
		$p = ANPA_Socios_Colab_Materiais::paletas();
		$this->assertSame( array( 'actual', 'marino', 'tomate', 'petroleo', 'carbon' ), array_keys( $p ), 'no theme palette without theme colours' );
		$this->assertSame( 'Verde e terracota (a actual)', $p['actual']['etiqueta'] );
		$this->assertSame( 'Azul mariño e mostaza', $p['marino']['etiqueta'] );
		$this->assertSame( 'Vermello e crema', $p['tomate']['etiqueta'] );
		$this->assertSame( 'Petróleo e coral', $p['petroleo']['etiqueta'] );
		$this->assertSame( 'Negro e amarelo (alto contraste)', $p['carbon']['etiqueta'] );
		$this->assertSame(
			array( 'principal' => '#1d4f42', 'escuro' => '#153d34', 'acento' => '#a0492f', 'fondo' => '#f8f0e4', 'suave' => '#bfe3f7', 'texto' => '#1f1f1f' ),
			$p['actual']['cores']
		);
		$this->assertSame( $p['actual']['cores'], ANPA_Socios_Colab_Materiais::cores_actuais(), 'nothing saved: the current one' );
		// The engine's own colours are the same ones.
		$js = $this->src( self::MOTOR );
		foreach ( array( 'verde' => 'principal', 'verdeEscuro' => 'escuro', 'terracota' => 'acento', 'crema' => 'fondo', 'pilula' => 'suave', 'texto' => 'texto' ) as $rol => $k ) {
			$this->assertStringContainsString( "\t\t" . $rol . ": '" . $p['actual']['cores'][ $k ] . "',", $js, $rol );
		}
	}

	public function test_every_palette_meets_the_contrast_rule(): void {
		foreach ( ANPA_Socios_Colab_Materiais::paletas() as $k => $d ) {
			$this->assertContrasteDaPaleta( $d['cores'], $k );
		}
		// The theme's one, for several themes (dark, light, pale and grey principals).
		$casos = array(
			'azul'     => array( '#0073aa', '#d54e21', '#ffffff' ),
			'amarelo'  => array( '#ffd200', '#ff6900', '#fcb900' ),
			'claro'    => array( '#7fffd4', '#ffb6c1' ),
			'escuro'   => array( '#0b1d3a', '#e63946' ),
			'sen_acento' => array( '#2e7d32' ),
			'abreviado' => array( '#369', '#c60' ),
		);
		foreach ( $casos as $nome => $cores ) {
			$this->tema( $cores );
			$p = ANPA_Socios_Colab_Materiais::paletas();
			$this->assertArrayHasKey( 'tema', $p, $nome );
			$this->assertSame( 'Cores do tema', $p['tema']['etiqueta'] );
			$this->assertContrasteDaPaleta( $p['tema']['cores'], 'tema ' . $nome );
		}
	}

	public function test_the_theme_palette_is_offered_only_when_usable(): void {
		foreach ( array( array(), array( '#ffffff', '#000000', '#cccccc' ), array( 'var(--x)', 'rgb(1,2,3)', 'azul' ) ) as $cores ) {
			$this->tema( $cores );
			$this->assertArrayNotHasKey( 'tema', ANPA_Socios_Colab_Materiais::paletas(), json_encode( $cores ) );
		}
		$GLOBALS['anpa_test_tema'] = 'non é unha lista';
		$this->assertArrayNotHasKey( 'tema', ANPA_Socios_Colab_Materiais::paletas() );
		// The default origin is the fallback when the theme has no colours.
		$GLOBALS['anpa_test_tema'] = array( 'theme' => array(), 'default' => array( array( 'slug' => 'a', 'color' => '#0693e3' ) ) );
		$this->assertArrayHasKey( 'tema', ANPA_Socios_Colab_Materiais::paletas() );
	}

	public function test_the_palette_is_whitelisted(): void {
		$c = 'ANPA_Socios_Colab_Materiais';
		$this->assertSame( 'marino', $c::limpar_paleta( 'marino' ) );
		foreach ( array( 'descoñecida', '', ' marino', 'MARINO', 5, null, array( 'marino' ), "marino\0", '../x' ) as $mal ) {
			$this->assertSame( 'actual', $c::limpar_paleta( $mal ), json_encode( $mal ) );
		}
		// A theme palette that is not there gives the current one, saved or posted.
		$this->assertSame( 'actual', $c::limpar_paleta( 'tema' ) );
		global $wp_options;
		$wp_options[ $c::OPT_ASPECTO ] = array( 'paleta' => 'tema' );
		$this->assertSame( 'actual', $c::paleta_gardada() );
		$this->assertSame( $c::paletas()['actual']['cores'], $c::cores_actuais() );
		$this->tema( array( '#0073aa', '#d54e21' ) );
		$this->assertSame( 'tema', $c::limpar_paleta( 'tema' ) );
		$this->assertSame( 'tema', $c::paleta_gardada() );
		$this->assertSame( $c::paletas()['tema']['cores'], $c::cores_actuais() );
		$wp_options[ $c::OPT_ASPECTO ] = array( 'paleta' => 'marino', 'ruido' => 1 );
		$this->assertSame( $c::paletas()['marino']['cores'], $c::cores_actuais() );
		$wp_options[ $c::OPT_ASPECTO ] = 'lixo';
		$this->assertSame( 'actual', $c::paleta_gardada() );
	}

	// ── The colours in the config ─────────────────────────────────────

	public function test_the_config_carries_the_colours_in_the_tab_and_the_panel(): void {
		global $wp_options;
		$c = 'ANPA_Socios_Colab_Materiais';
		$marino = $c::paletas()['marino']['cores'];
		$actual = $c::paletas()['actual']['cores'];
		foreach ( array( 'admin', 'panel' ) as $ctx ) {
			$this->assertSame( $actual, $c::config( 'A', '', 'https://e.gal/v/', 'e.gal', $ctx )['cores'], 'badge ' . $ctx . ' default' );
			$this->assertSame( $actual, $this->pezas( null, array(), $ctx )['cores'], 'pieces ' . $ctx . ' default' );
		}
		$wp_options[ $c::OPT_ASPECTO ] = array( 'paleta' => 'marino' );
		foreach ( array( 'admin', 'panel' ) as $ctx ) {
			$this->assertSame( $marino, $c::config( 'A', '', 'https://e.gal/v/', 'e.gal', $ctx )['cores'], 'badge ' . $ctx . ' saved' );
			$this->assertSame( $marino, $this->pezas( null, array(), $ctx )['cores'], 'pieces ' . $ctx . ' saved' );
		}
		$this->assertSame( $c::paletas()['tomate']['cores'], $c::config( 'A', '', 'https://e.gal/v/', 'e.gal', 'admin', null, $c::paletas()['tomate']['cores'] )['cores'], 'given colours win' );
		// The panel's counter sheet comes from config_pezas_actual(), which gives no colours of its own: the site's.
		$this->assertStringContainsString( "\$config['mostrador'] = self::config_pezas_actual( 'panel' );", $this->fn( self::MATERIAIS, 'config_actual' ) );
		$this->assertStringNotContainsString( 'cores', $this->fn( self::MATERIAIS, 'config_pezas_actual' ) );
		// A colour that is not a plain hex never reaches the engine.
		$mal = $this->pezas( array( 'principal' => 'red;"><x', 'escuro' => '#14273F' ) );
		$this->assertSame( $actual, $mal['cores'] );
	}

	public function test_the_custom_images_replace_the_cartel_and_the_redes_ones(): void {
		$d = $this->pezas();
		$this->assertSame( array(), $d['imaxes_propias'] );
		$this->assertSame( 'https://exemplo.gal/img/cartel.png', $d['imaxes']['cartel'] );
		$p = $this->pezas( null, array( 'cartel' => 'https://exemplo.gal/up/a.jpg', 'redes' => 'javascript:alert(1)', 'icona_carne' => 'https://exemplo.gal/up/b.jpg' ) );
		$this->assertSame( 'https://exemplo.gal/up/a.jpg', $p['imaxes']['cartel'] );
		$this->assertSame( array( 'cartel' ), $p['imaxes_propias'], 'only the two backgrounds, only safe URLs' );
		$this->assertSame( 'https://exemplo.gal/img/redes.png', $p['imaxes']['redes'] );
		$this->assertSame( 'https://exemplo.gal/img/icona-carne.png', $p['imaxes']['icona_carne'] );
		// The shop panel only has the counter sheet: no backgrounds there.
		$q = $this->pezas( null, array( 'cartel' => 'https://exemplo.gal/up/a.jpg' ), 'panel' );
		$this->assertArrayNotHasKey( 'cartel', $q['imaxes'] );
		$this->assertSame( array(), $q['imaxes_propias'] );
		// The stored ids become URLs; none stored, none given.
		global $wp_options;
		$c = 'ANPA_Socios_Colab_Materiais';
		$this->assertSame( array(), $c::imaxes_propias() );
		$wp_options[ $c::OPT_ASPECTO ] = array( 'cartel' => 7 );
		$u = $c::imaxes_propias();
		$this->assertSame( array( 'cartel' ), array_keys( $u ) );
		$this->assertMatchesRegularExpression( '#^https?://#', $u['cartel'] );
	}

	// ── The image ─────────────────────────────────────────────────────

	public function test_the_image_must_be_jpg_png_or_webp_and_at_most_3_mb(): void {
		$c = 'ANPA_Socios_Colab_Materiais';
		$this->assertSame( 3 * 1024 * 1024, $c::IMAXE_MAX );
		foreach ( array( 'image/jpeg', 'image/png', 'image/webp' ) as $m ) {
			$this->assertSame( '', $c::erro_imaxe_dados( $m, 1000 ), $m );
		}
		foreach ( array( 'image/gif', 'image/svg+xml', 'application/pdf', 'text/html', '' ) as $m ) {
			$this->assertSame( 'tipo', $c::erro_imaxe_dados( $m, 1000 ), $m );
		}
		$this->assertSame( '', $c::erro_imaxe_dados( 'image/png', 3 * 1024 * 1024 ), 'exactly 3 MB is fine' );
		$this->assertSame( 'peso', $c::erro_imaxe_dados( 'image/png', 3 * 1024 * 1024 + 1 ) );

		$this->adxunto( 11, 'image/jpeg', 2000 );
		$this->adxunto( 12, 'image/gif', 2000 );
		$this->adxunto( 13, 'image/png', 3 * 1024 * 1024 + 1 );
		$this->assertSame( '', $c::erro_imaxe( 0 ), '0 = the default image' );
		$this->assertSame( '', $c::erro_imaxe( 11 ) );
		$this->assertSame( 'tipo', $c::erro_imaxe( 12 ) );
		$this->assertSame( 'peso', $c::erro_imaxe( 13 ) );
		$this->assertSame( 'tipo', $c::erro_imaxe( 99 ), 'not an attachment' );
	}

	public function test_a_refused_image_saves_nothing_and_the_reset_goes_back_to_the_default(): void {
		global $wp_options;
		$c = 'ANPA_Socios_Colab_Materiais';
		$this->adxunto( 11, 'image/jpeg', 2000 );
		$this->adxunto( 12, 'image/gif', 2000 );
		$this->adxunto( 13, 'image/png', 3 * 1024 * 1024 + 1 );

		$ok = $c::preparar_aspecto( array( 'paleta' => 'marino', 'imaxe_cartel' => '11', 'imaxe_redes' => '11' ) );
		$this->assertSame( '', $ok['erro'] );
		$this->assertSame( array( 'paleta' => 'marino', 'cartel' => 11, 'redes' => 11 ), $ok['aspecto'] );

		$tipo = $c::preparar_aspecto( array( 'paleta' => 'marino', 'imaxe_cartel' => '12' ) );
		$this->assertSame( 'tipo', $tipo['erro'] );
		$this->assertSame( array(), $tipo['aspecto'] );
		$peso = $c::preparar_aspecto( array( 'imaxe_redes' => '13' ) );
		$this->assertSame( 'peso', $peso['erro'] );
		$this->assertSame( array(), $peso['aspecto'] );

		// Reset: 0 (or empty or junk) = the default; the current palette is not stored at all.
		$this->assertSame( array(), $c::preparar_aspecto( array( 'paleta' => 'actual', 'imaxe_cartel' => '0', 'imaxe_redes' => '' ) )['aspecto'] );
		$this->assertSame( array(), $c::preparar_aspecto( array( 'paleta' => 'nada', 'imaxe_cartel' => '-4', 'imaxe_redes' => 'abc' ) )['aspecto'] );
		$this->assertSame( array(), $c::preparar_aspecto( array() )['aspecto'] );
		$this->assertSame( array( 'paleta' => 'marino' ), $c::preparar_aspecto( array( 'paleta' => 'marino', 'imaxe_cartel' => array( '11' ) ) )['aspecto'] );
		// What is stored is read back cleaned.
		$wp_options[ $c::OPT_ASPECTO ] = array( 'paleta' => 'marino', 'cartel' => 11, 'redes' => 0, 'x' => 1 );
		$this->assertSame( array( 'paleta' => 'marino', 'cartel' => 11 ), $c::aspecto_gardado() );
		$wp_options[ $c::OPT_ASPECTO ] = array();
		$this->assertSame( array(), $c::imaxes_propias(), 'reset: the default images again' );
		$this->assertSame( $c::paletas()['actual']['cores'], $c::cores_actuais() );
	}

	// ── The guard, the form and the notices ───────────────────────────

	public function test_saving_checks_capability_nonce_and_module(): void {
		$c = 'ANPA_Socios_Colab_Materiais';
		$this->assertSame( 'anpa_colab_materiais_aspecto', $c::OPT_ASPECTO );
		$this->assertSame( 'anpa_colab_aspecto_materiais', $c::ACCION_ASPECTO );
		$r = $this->fn( self::MATERIAIS, 'register' );
		$this->assertStringContainsString( "add_action( 'admin_post_' . self::ACCION_ASPECTO, array( __CLASS__, 'handle_aspecto' ) );", $r );
		$this->assertStringContainsString( "add_filter( 'anpa_colab_admin_avisos', array( __CLASS__, 'avisos_aspecto' ) );", $r );
		$h = $this->fn( self::MATERIAIS, 'handle_aspecto' );
		$this->assertSame( 0, strpos( substr( $h, strpos( $h, '{' ) + 1 ), "\n\t\tself::gardia(" ), 'the gate comes first' );
		$this->assertStringContainsString( 'self::gardia( self::ACCION_ASPECTO );', $h );
		$this->assertLessThan( strpos( $h, 'update_option(' ), strpos( $h, 'self::gardia( self::ACCION_ASPECTO );' ) );
		$this->assertStringContainsString( 'update_option( self::OPT_ASPECTO, $r[\'aspecto\'], false );', $h, 'one option, no autoload' );
		$this->assertStringContainsString( "if ( '' === \$r['erro'] ) {", $h, 'a refused image saves nothing' );
		$this->assertStringContainsString( 'wp_unslash( $_POST )', $h );
		$this->assertStringContainsString( 'write_audit_actor( self::actor(), \'admin\', \'colaboradores\', \'materiais\', \'colab_materiais_aspecto\' );', $h );
		$this->assertStringContainsString( "add_query_arg( 'colab_msg', ", $h );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Admin::url( 'axustes' ) ) . '#' . self::ANCORA_ASPECTO", $h );
		$this->assertFalse( ANPA_Socios_Colab::accion_permitida( $c::ACCION_ASPECTO, false ), 'nothing is saved while the module is off' );
		$g = $this->fn( self::MATERIAIS, 'gardia' );
		$this->assertLessThan( strpos( $g, 'check_admin_referer( $accion );' ), strpos( $g, 'current_user_can( self::CAP )' ) );
		$this->assertLessThan( strpos( $g, 'rexeitar_se_apagado( $accion );' ), strpos( $g, 'check_admin_referer( $accion );' ) );
	}

	public function test_the_notices(): void {
		$c = 'ANPA_Socios_Colab_Materiais';
		$a = $c::avisos_aspecto( array( 'x' => array( 'a', 'b' ) ) );
		$this->assertSame( array( 'a', 'b' ), $a['x'] );
		$this->assertSame( array( 'success', 'Cores e imaxes dos materiais gardadas.' ), $a['materiais_aspecto'] );
		$this->assertSame( 'error', $a['materiais_aspecto_tipo'][0] );
		$this->assertSame( 'A imaxe ten que ser un JPG, un PNG ou un WebP da mediateca. Non se gardou nada.', $a['materiais_aspecto_tipo'][1] );
		$this->assertSame( 'error', $a['materiais_aspecto_peso'][0] );
		$this->assertSame( 'A imaxe pesa máis de 3 MB. Escolle outra máis lixeira (ou redúcea na mediateca). Non se gardou nada.', $a['materiais_aspecto_peso'][1] );
		$this->assertSame( array(), $c::avisos_aspecto( 'lixo' )['x'] ?? array() );
	}

	public function test_the_block_in_axustes_shows_swatches(): void {
		$a = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'render_vista_axustes' );
		$t = strpos( $a, 'ANPA_Socios_Colab_Materiais::render_textos( $post );' );
		$p = strpos( $a, 'ANPA_Socios_Colab_Materiais::render_aspecto( $post );' );
		$this->assertNotFalse( $p );
		$this->assertGreaterThan( $t, $p, 'next to the texts' );
		$this->assertGreaterThan( strpos( $a, 'if ( ! $activo ) {' ), $p, 'only while the module is on' );
		$r = $this->fn( self::MATERIAIS, 'render_aspecto' );
		$this->assertStringContainsString( "if ( ! current_user_can( self::CAP ) ) {\n\t\t\treturn;", $r );
		$this->assertStringContainsString( 'wp_nonce_field( self::ACCION_ASPECTO );', $r );
		$this->assertStringContainsString( "name=\"action\" value=\"' . esc_attr( self::ACCION_ASPECTO ) . '\"", $r );
		// 1.136.0: the h2 and its anchor id come from the shared card (card_open).
		$this->assertStringContainsString( "ANPA_Socios_Colab_Admin::card_open( __( 'Cores e imaxe dos materiais', 'anpa-socios' ), self::ANCORA_ASPECTO );", $r );
		$this->assertStringContainsString( 'type="radio" name="paleta"', $r );
		$this->assertStringContainsString( 'anpa-colab-mostra', $r, 'swatches' );
		$this->assertStringContainsString( 'data-colab-media="', $r, 'media library picker' );
		$this->assertStringContainsString( "name=\"imaxe_' . esc_attr( \$k ) . '\"", $r, 'cartel and redes' );
		$this->assertStringContainsString( 'esc_attr( $hex )', $r, 'every colour escaped where it is printed' );
		$this->assertStringContainsString( "esc_html( \$d['etiqueta'] )", $r );
		$this->assertStringContainsString( '.anpa-colab-mostra', $this->src( 'assets/css/colab-admin.css' ) );
		$t = $this->fn( self::MATERIAIS, 'render_pestana' );
		$this->assertStringContainsString( 'self::ANCORA_ASPECTO', $t, 'the tab links to it' );
	}

	// ── Backup ────────────────────────────────────────────────────────

	public function test_the_choice_travels_in_the_backup(): void {
		$o = ANPA_Socios_Colab_Materiais::OPT_ASPECTO;
		$this->assertContains( $o, ANPA_Socios_Backup::OPCIONS_COLAB );
		$this->assertSame( $o, ANPA_Socios_Backup::OPCION_ASPECTO_MATERIAIS );
		$json = json_encode( array( 'paleta' => 'marino', 'cartel' => 7, 'redes' => 8, 'x' => 'y' ) );
		$out  = $this->backup( 'normalize_colab_option', $o, $json );
		$this->assertSame( array( 'paleta' => 'marino' ), json_decode( (string) $out, true ), 'the media of another site is not carried' );
		$this->assertNull( $this->backup( 'normalize_colab_option', $o, 'non é json' ) );
		$this->assertNull( $this->backup( 'normalize_colab_option', $o, '{}' ) );
		$this->assertNull( $this->backup( 'normalize_colab_option', $o, json_encode( array( 'paleta' => '../x"' ) ) ) );
		$this->assertNull( $this->backup( 'normalize_colab_option', $o, json_encode( array( 'paleta' => array( 'a' ) ) ) ) );
		$this->assertNull( $this->backup( 'normalize_colab_option', $o, array( 'paleta' => 'marino' ) ), 'only the JSON form' );

		$r = $this->backup( 'normalize_restore_options', array( 'menu_name' => 'A', 'colab' => array( $o => $json ) ), 9 );
		$this->assertSame( array( $o => (string) $out ), $r['colab'] );
		$this->assertNull( $this->backup( 'normalize_restore_options', array( 'colab' => array( $o => $json ) ), 8 )['colab'] );
		$w = $this->fn( 'includes/class-anpa-socios-backup.php', 'restore_options' );
		$this->assertStringContainsString( "self::OPCION_ASPECTO_MATERIAIS === \$key ) && null !== \$value ) {\n\t\t\t\t\t\$value = json_decode( (string) \$value, true );", $w );
		// Exported as JSON, like the texts.
		$this->assertStringContainsString( 'wp_json_encode( $value )', $this->fn( 'includes/class-anpa-socios-backup.php', 'backup_options' ) );
		// Restored value is read through the palette whitelist again.
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_Materiais::OPT_ASPECTO ] = json_decode( (string) $out, true );
		$this->assertSame( 'marino', ANPA_Socios_Colab_Materiais::paleta_gardada() );
		// And the full wipe lists it.
		$b = $this->src( 'includes/class-anpa-socios-backup.php' );
		$i = strpos( $b, "'anpa_colab_pub_correo_mes'," );
		$this->assertStringContainsString( 'self::OPCION_ASPECTO_MATERIAIS,', substr( $b, (int) $i, 400 ) );
	}

	// ── The engine (node) ─────────────────────────────────────────────

	private function node(): string {
		if ( ! function_exists( 'shell_exec' ) ) {
			return '';
		}
		$w = (string) shell_exec( ( '\\' === DIRECTORY_SEPARATOR ? 'where node 2>NUL' : 'command -v node 2>/dev/null' ) );
		$l = trim( (string) strtok( $w, "\r\n" ) );

		return '' !== $l && is_file( $l ) ? $l : '';
	}

	public function test_the_engine_draws_with_the_colours_and_images_of_the_config(): void {
		$node = $this->node();
		if ( '' === $node ) {
			$this->markTestSkipped( 'node is not available' );
		}
		$c      = 'ANPA_Socios_Colab_Materiais';
		$marino = $c::paletas()['marino']['cores'];
		$actual = $c::paletas()['actual']['cores'];
		$base   = $this->pezas();
		$insig  = $c::config( 'ANPA', '', 'https://exemplo.gal/q/', 'exemplo.gal' );
		$datos  = array(
			'pezas'      => $base,
			'pezas_mar'  => $this->pezas( $marino ),
			'pezas_img'  => $this->pezas( null, array( 'cartel' => 'https://exemplo.gal/a.jpg', 'redes' => 'https://exemplo.gal/b.jpg' ) ),
			'pezas_mal'  => array_merge( $base, array( 'cores' => array( 'principal' => 'red"><x', 'escuro' => 'url(x)' ) ) ),
			'pezas_sen'  => array_diff_key( $base, array( 'cores' => 1, 'imaxes_propias' => 1 ) ),
			'insignia'   => $insig,
			'insig_mar'  => array_merge( $insig, array( 'cores' => $marino ) ),
			'insig_sen'  => array_diff_key( $insig, array( 'cores' => 1 ) ),
		);
		$f = tempnam( sys_get_temp_dir(), 'anpa' );
		$this->temporais[] = $f;
		file_put_contents( $f, json_encode( $datos ) );
		$script = "global.window={qrcode:require(process.argv[1]+'/assets/js/vendor/qrcode-generator.js')};require(process.argv[1]+'/assets/js/colab-distintivo.js');var t=global.window.AnpaColabDistintivo;var d=JSON.parse(require('fs').readFileSync(process.argv[2],'utf8'));"
			. "var img={src:'data:image/png;base64,AAAA'};var rec={logo:null,imx:{cartel:img,redes:img}};"
			. "var q=function(s){return s.replace(/anpa-(mat|dist)-logo-\\d+/g,'ID');};"
			. "var r={};"
			. "r.cartel=q(t.svgPeza('cartel','cartel_a4',d.pezas,rec,null));r.cartelSen=q(t.svgPeza('cartel','cartel_a4',d.pezas_sen,rec,null));"
			. "r.cartelMar=q(t.svgPeza('cartel','cartel_a4',d.pezas_mar,rec,null));r.cartelImg=q(t.svgPeza('cartel','cartel_a4',d.pezas_img,rec,null));"
			. "r.cartelMal=q(t.svgPeza('cartel','cartel_a4',d.pezas_mal,rec,null));r.cartelDepois=q(t.svgPeza('cartel','cartel_a4',d.pezas,rec,null));"
			. "r.redes=q(t.svgPeza('redes','redes',d.pezas,rec,null));r.redesImg=q(t.svgPeza('redes','redes',d.pezas_img,rec,null));"
			. "r.mostrador=q(t.svgPeza('mostrador','mostrador',d.pezas,{logo:null,imx:{}},null));r.mostradorSen=q(t.svgPeza('mostrador','mostrador',d.pezas_sen,{logo:null,imx:{}},null));r.mostradorMar=q(t.svgPeza('mostrador','mostrador',d.pezas_mar,{logo:null,imx:{}},null));"
			. "r.a5=q(t.svgDistintivo('a5',d.insignia,null,null));r.a5Sen=q(t.svgDistintivo('a5',d.insig_sen,null,null));r.a5Mar=q(t.svgDistintivo('a5',d.insig_mar,null,null));"
			. "r.cad=q(t.svgDistintivo('cadrado',d.insignia,null,null));r.cadMar=q(t.svgDistintivo('cadrado',d.insig_mar,null,null));r.a5Depois=q(t.svgDistintivo('a5',d.insignia,null,null));"
			. "process.stdout.write(JSON.stringify(r));";
		$out = shell_exec( escapeshellarg( $node ) . ' -e ' . escapeshellarg( $script ) . ' ' . escapeshellarg( dirname( __DIR__ ) ) . ' ' . escapeshellarg( $f ) );
		$r   = json_decode( (string) $out, true );
		$this->assertIsArray( $r, (string) $out );
		foreach ( array( 'cartel', 'redes', 'mostrador', 'a5', 'cad' ) as $k ) {
			$this->assertStringStartsWith( '<svg', $r[ $k ], $k );
		}
		// The default output is the same with the colours given or not.
		$this->assertSame( $r['cartelSen'], $r['cartel'] );
		$this->assertSame( $r['mostradorSen'], $r['mostrador'] );
		$this->assertSame( $r['a5Sen'], $r['a5'] );
		$this->assertSame( $r['cartel'], $r['cartelDepois'], 'a palette does not leak into the next drawing' );
		$this->assertSame( $r['a5'], $r['a5Depois'] );
		foreach ( array( 'cartel', 'mostrador', 'a5', 'cad' ) as $k ) {
			$this->assertStringContainsString( $actual['principal'], $r[ $k ], $k . ' default principal' );
			$this->assertStringContainsString( $actual['escuro'], $r[ $k ], $k . ' default escuro' );
			$this->assertStringContainsString( 'fill="#ffffff"', $r[ $k ] . 'fill="#ffffff"', $k );
		}
		$this->assertStringContainsString( $actual['fondo'], $r['cartel'] );
		$this->assertStringContainsString( $actual['suave'], $r['mostrador'] );
		$this->assertStringContainsString( $actual['acento'], $r['a5'] );
		// Other colours: every role is replaced, none of the old ones is left.
		foreach ( array( 'cartelMar' => 'cartel', 'mostradorMar' => 'mostrador', 'a5Mar' => 'a5', 'cadMar' => 'cad' ) as $k => $base_k ) {
			foreach ( array( 'principal', 'escuro' ) as $rol ) {
				$this->assertStringContainsString( $marino[ $rol ], $r[ $k ], $k . ' ' . $rol );
				$this->assertStringNotContainsString( $actual[ $rol ], $r[ $k ], $k . ' ' . $rol );
			}
			$this->assertStringNotContainsString( $actual['acento'], $r[ $k ], $k );
			$this->assertNotSame( $r[ $base_k ], $r[ $k ] );
		}
		$this->assertStringContainsString( $marino['fondo'], $r['cartelMar'] );
		$this->assertStringContainsString( $marino['suave'], $r['mostradorMar'] );
		$this->assertStringContainsString( $marino['acento'], $r['a5Mar'] );
		// A colour that is not a plain hex falls back to the default one.
		$this->assertStringNotContainsString( 'red"', $r['cartelMal'] );
		$this->assertStringNotContainsString( 'url(x)', $r['cartelMal'] );
		$this->assertSame( $r['cartel'], $r['cartelMal'] );
		// The default illustration keeps today's exact drawing; a custom one covers its slot.
		$this->assertStringContainsString( 'height="315" preserveAspectRatio="none"', $r['cartel'] );
		$this->assertStringNotContainsString( 'xMidYMid slice', $r['cartel'] );
		$this->assertStringContainsString( 'width="210" height="297" preserveAspectRatio="xMidYMid slice"', $r['cartelImg'] );
		$this->assertStringNotContainsString( 'preserveAspectRatio="none"', $r['cartelImg'] );
		$this->assertStringContainsString( 'width="1080" height="1350" preserveAspectRatio="xMidYMid slice"', $r['redes'] );
		$this->assertStringContainsString( 'width="1080" height="1350" preserveAspectRatio="xMidYMid slice"', $r['redesImg'] );
	}

	public function test_the_engine_reads_the_colours_from_the_config(): void {
		$js = $this->src( self::MOTOR );
		$this->assertStringContainsString( 'function aplicarCores(cfg)', $js );
		$this->assertStringContainsString( 'cfg.cores', $this->fn( self::MOTOR, 'corDe' ) );
		$this->assertStringContainsString( 'aplicarCores(cfg);', $this->fn( self::MOTOR, 'svgDistintivo' ) );
		$this->assertStringContainsString( 'aplicarCores(cfg);', $this->fn( self::MOTOR, 'svgPeza' ) );
		$this->assertStringContainsString( "ilustracion(rec.imx.cartel, 0, 0, W, 315, 'none')", $js, 'the default drawing is untouched' );
	}
}
