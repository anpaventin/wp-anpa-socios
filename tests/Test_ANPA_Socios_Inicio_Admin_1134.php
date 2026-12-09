<?php
/**
 * 1.134.0 (S3, S7): «Inicio», the first page of the plugin menu — pendentes da
 * xunta, cifras, colaboradores (with the captación contacts per state) and
 * estado do sistema (with the date of the last backup and the plugin update).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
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
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $a, $b = '', $c = '' ) {
		$args = is_array( $a ) ? $a : array( (string) $a => $b );
		$url  = is_array( $a ) ? (string) $b : (string) $c;
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $ts = null ) {
		return gmdate( $format, null === $ts ? time() : (int) $ts );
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
if ( ! function_exists( 'add_menu_page' ) ) {
	function add_menu_page( ...$args ) {
		$GLOBALS['anpa_socios_admin_nav_menu_calls'][] = $args;
		return 'toplevel_page_' . (string) $args[3];
	}
}
if ( ! function_exists( 'add_submenu_page' ) ) {
	function add_submenu_page( ...$args ) {
		$GLOBALS['anpa_socios_admin_nav_submenu_calls'][] = $args;
		return false;
	}
}
if ( ! function_exists( 'remove_submenu_page' ) ) {
	function remove_submenu_page( ...$args ) {
		$GLOBALS['anpa_socios_admin_nav_removed_submenus'][] = $args;
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-modulos-regras.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-asistente.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-curso-activo.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-extraescolares-modulo.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-approvals-handler.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-contactos-google-handler.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-cifras-page.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-modulos.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-asistente-page.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-management-page.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-settings.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-inicio-page.php';

/**
 * A $wpdb that answers the queries Inicio reads, by their table and wording,
 * and records every query so a test can count them.
 */
final class ANPA_Inicio_Fake_Wpdb {
	public $prefix = 'wp_';
	/** @var array<string,int> */
	public $n = array( 'socios' => 0, 'matriculas' => 0, 'baixas' => 0, 'baixas_act' => 0, 'solicitudes' => 0 );
	/** @var array<int,string> */
	public $emails = array();
	/** @var array<int,array<string,mixed>> */
	public $contactos_por_estado = array();
	public $ofertas_pendentes = 0;
	public $edicions = 0;
	public $logos = 0;
	/** @var int 1.135.0: shops in force / offers active, answered to the colab count queries. */
	public $comercios_vixentes = 0;
	public $ofertas_activas    = 0;
	/** @var array<int,string> */
	public $consultas = array();

	public function prepare( $q, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return preg_replace_callback(
			'/%[ds]/',
			static function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ] ?? '';
				return '%d' === $m[0] ? (string) (int) $v : "'" . $v . "'";
			},
			$q
		);
	}

	public function get_var( $q ) {
		$this->consultas[] = $q;
		if ( false !== strpos( $q, 'SELECT curso_escolar' ) ) {
			return '2026/2027';
		}
		if ( false !== strpos( $q, "m.estado = 'baixa_solicitada'" ) ) {
			return $this->n['baixas_act'];
		}
		if ( false !== strpos( $q, "baixa_estado = 'solicitada'" ) ) {
			return $this->n['baixas'];
		}
		if ( false !== strpos( $q, 'wp_anpa_matriculas WHERE estado' ) ) {
			return $this->n['matriculas'];
		}
		if ( false !== strpos( $q, 'wp_anpa_socios WHERE estado' ) ) {
			return $this->n['socios'];
		}
		if ( false !== strpos( $q, 'FROM wp_anpa_colab_ofertas o JOIN' ) ) {
			return $this->ofertas_activas;
		}
		if ( false !== strpos( $q, 'FROM wp_anpa_colab_comercios c WHERE' ) ) {
			return $this->comercios_vixentes;
		}
		if ( false !== strpos( $q, 'wp_anpa_colab_solicitudes' ) ) {
			return $this->n['solicitudes'];
		}
		return 0;
	}

	public function get_col( $q ) {
		$this->consultas[] = $q;
		return $this->emails;
	}

	public function get_results( $q, $output = null ) {
		$this->consultas[] = $q;
		if ( false !== strpos( $q, 'GROUP BY estado' ) ) {
			return $this->contactos_por_estado;
		}
		if ( false !== strpos( $q, 'logo_orixe' ) ) {
			return array_map( static fn( $i ) => array( 'id' => $i + 1, 'logo_id' => 0, 'logo_orixe' => 'https://x.test/l' . $i . '.png' ), range( 0, max( 0, $this->logos - 1 ) ) ) ?: array();
		}
		if ( false !== strpos( $q, 'edicion_ts > 0' ) ) {
			return array_fill( 0, $this->edicions, array( 'id' => 1 ) );
		}
		if ( false !== strpos( $q, "WHERE o.estado = 'pendente'" ) ) {
			return array_fill( 0, $this->ofertas_pendentes, array( 'id' => 1 ) );
		}
		return array();
	}

	public function query( $q ) {
		$this->consultas[] = 'WRITE ' . $q;
		return 0;
	}
}

final class Test_ANPA_Socios_Inicio_Admin_1134 extends TestCase {

	/** @var mixed */
	private $wpdb_antes;
	/** @var array<string,mixed> */
	private $opcions_antes;

	protected function setUp(): void {
		parent::setUp();
		global $wp_options;
		$this->wpdb_antes    = $GLOBALS['wpdb'] ?? null;
		$this->opcions_antes = (array) $wp_options;
		$wp_options          = array( ANPA_Socios_Colab_DB::VERSION_OPTION => ANPA_Socios_Colab_DB::DB_VERSION );
		$GLOBALS['anpa_test_transients'] = array();
		$GLOBALS['wpdb']                 = new ANPA_Inicio_Fake_Wpdb();
		// The cached figures of the active course (datos() reads them before it calculates anything).
		$GLOBALS['anpa_test_transients'][ ANPA_Socios_Cifras_Page::CACHE_KEY . md5( '2026/2027' ) ] = array(
			'curso'    => '2026/2027',
			'publicas' => array( 'familias' => 148, 'alumnado' => 211, 'inscricions' => 187 ),
			'socios'   => array( 'altas' => 0, 'baixas' => 0, 'espera' => 9 ),
			'prazas'   => array( 'prazas_libres' => 23 ),
		);
	}

	protected function tearDown(): void {
		global $wp_options;
		$GLOBALS['wpdb']                 = $this->wpdb_antes;
		$wp_options                      = $this->opcions_antes;
		$GLOBALS['anpa_test_transients'] = array();
		parent::tearDown();
	}

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	private function fn( string $rel, string $name ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );
		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	/** @return array<string,array<string,mixed>> Boxes by id. */
	private function caixas_por_id(): array {
		$out = array();
		foreach ( $this->caixas_con_modulos() as $c ) {
			$out[ $c['id'] ] = $c;
		}
		return $out;
	}

	/**
	 * The registry as WordPress serves it: the bootstrap stub of apply_filters()
	 * answers nothing, so the module's filter is applied here by hand.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function caixas_con_modulos(): array {
		return (array) ANPA_Socios_Colab_Admin::inicio_caixas( ANPA_Socios_Admin_Inicio_Page::caixas() );
	}

	/** @param array<int,array<string,mixed>> $filas */
	private function por_etiqueta( array $filas, string $label ): array {
		foreach ( $filas as $f ) {
			if ( $label === $f['label'] ) {
				return $f;
			}
		}
		$this->fail( 'No row «' . $label . '»' );
	}

	/**
	 * 1.135.0: the figure groups as WordPress serves them (the bootstrap stub of
	 * apply_filters() answers nothing, so the module's filter is applied by hand).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function grupos_cifras(): array {
		return (array) ANPA_Socios_Colab_Admin::inicio_cifras_grupos( ANPA_Socios_Admin_Inicio_Page::filas_cifras() );
	}

	/** @return array<int,array<string,mixed>> Rows of every group, flat (1.135.0). */
	private function cifras_planas( array $grupos ): array {
		$out = array();
		foreach ( $grupos as $g ) {
			$out = array_merge( $out, $g['filas'] );
		}
		return $out;
	}

	private function activar_colab( bool $on ): void {
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_DB::OPTION_ACTIVO ] = $on ? '1' : '0';
	}

	private function activar_extraescolares( bool $on ): void {
		global $wp_options;
		$wp_options[ ANPA_Socios_Extraescolares_Modulo::OPTION_ACTIVO ] = $on ? '1' : '0';
	}

	// ── Menu ──────────────────────────────────────────────────────────

	public function test_inicio_is_the_first_submenu_the_top_level_opens_it_and_socios_is_second(): void {
		$GLOBALS['anpa_socios_admin_nav_menu_calls']       = array();
		$GLOBALS['anpa_socios_admin_nav_submenu_calls']    = array();
		$GLOBALS['anpa_socios_admin_nav_removed_submenus'] = array();

		ANPA_Socios_Admin_Settings::register_menu();

		$this->assertCount( 1, $GLOBALS['anpa_socios_admin_nav_menu_calls'] );
		$top = $GLOBALS['anpa_socios_admin_nav_menu_calls'][0];
		$this->assertSame( 'manage_options', $top[2] );
		$this->assertSame( 'anpa-socios', $top[3] );
		$this->assertSame( array( 'ANPA_Socios_Admin_Inicio_Page', 'render' ), $top[4], 'the top level renders Inicio' );

		$sub = $GLOBALS['anpa_socios_admin_nav_submenu_calls'];
		$this->assertSame( 'anpa-socios', $sub[0][0] );
		$this->assertSame( 'Inicio', $sub[0][2] );
		$this->assertSame( 'manage_options', $sub[0][3] );
		$this->assertSame( 'anpa-socios', $sub[0][4], 'same slug as the top level: WordPress lists it first' );
		$this->assertSame( array( 'ANPA_Socios_Admin_Inicio_Page', 'render' ), $sub[0][5] );
		$this->assertSame( 'Socios', $sub[1][2] );
		$this->assertSame( 'anpa-socios-management', $sub[1][4], 'the old links to page=anpa-socios-management keep working' );
		$this->assertSame( array(), $GLOBALS['anpa_socios_admin_nav_removed_submenus'], 'the top-level entry is no longer removed from the submenu' );
	}

	public function test_the_redirect_and_the_old_overview_cards_are_gone(): void {
		$settings = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringNotContainsString( 'redirect_overview', $settings );
		$this->assertStringNotContainsString( 'render_overview_page', $settings );
		$this->assertStringNotContainsString( 'Este plugin centraliza', $settings );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-inicio-page.php';", $this->src( 'anpa-socios.php' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Inicio_Page::register();', $this->src( 'anpa-socios.php' ) );
	}

	// ── Registry and capability ───────────────────────────────────────

	public function test_every_box_is_present_with_its_title_callback_and_capability(): void {
		$this->activar_colab( true );
		$c = $this->caixas_por_id();
		$this->assertSame( array( 'pendentes', 'cifras', 'colaboradores', 'estado' ), array_keys( $c ) );
		$titulos = array(
			'pendentes'     => 'Pendentes da xunta',
			'cifras'        => 'Cifras da ANPA',
			'colaboradores' => 'Colaboradores',
			'estado'        => 'Estado do sistema',
		);
		foreach ( $c as $id => $caixa ) {
			$this->assertSame( $titulos[ $id ], $caixa['titulo'], $id );
			$this->assertTrue( is_callable( $caixa['callback'] ), $id );
			$this->assertSame( 'manage_options', $caixa['capability'], $id );
		}
		$this->assertSame( 'full', $c['pendentes']['span'] );
		$this->assertTrue( is_callable( $c['colaboradores']['ligazon'] ) );
		$this->assertSame( 'Abrir', ANPA_Socios_Colab_Admin::inicio_ligazon()[0] );
		$this->assertStringContainsString( 'page=anpa-socios-colab', ANPA_Socios_Colab_Admin::inicio_ligazon()[1] );
		$this->assertStringContainsString( "add_filter( 'anpa_socios_inicio_caixas', array( __CLASS__, 'inicio_caixas' ) );", $this->src( 'includes/class-anpa-socios-colab-admin.php' ) );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_inicio_caixas', \$out )", $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' ) );
		$this->assertStringNotContainsString( 'ANPA_Socios_Colab_', $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' ), 'the core never names a module class' );
	}

	public function test_a_box_is_only_for_who_has_its_capability(): void {
		$this->activar_colab( true );
		$caixas = $this->caixas_con_modulos();
		$ninguen = ANPA_Socios_Admin_Inicio_Page::caixas_visibles( $caixas, static fn( $cap ) => false );
		$this->assertSame( array(), $ninguen );
		$admin = ANPA_Socios_Admin_Inicio_Page::caixas_visibles( $caixas, static fn( $cap ) => 'manage_options' === $cap );
		$this->assertCount( 4, $admin );
		$caixas[1]['capability'] = 'outra_capacidade';
		$sen = ANPA_Socios_Admin_Inicio_Page::caixas_visibles( $caixas, static fn( $cap ) => 'manage_options' === $cap );
		$this->assertSame( array( 'pendentes', 'colaboradores', 'estado' ), array_column( $sen, 'id' ) );
		// The page itself needs the capability, like the other admin pages.
		$render = $this->fn( 'includes/class-anpa-socios-admin-inicio-page.php', 'render' );
		$this->assertStringContainsString( "current_user_can( self::CAP )", $render );
		$this->assertStringContainsString( 'wp_die(', $render );
	}

	public function test_colaboradores_is_hidden_while_its_module_is_off(): void {
		$this->activar_colab( false );
		$this->assertSame( array( 'pendentes', 'cifras', 'estado' ), array_column( $this->caixas_con_modulos(), 'id' ) );
		$this->activar_colab( true );
		$this->assertSame( array( 'pendentes', 'cifras', 'colaboradores', 'estado' ), array_column( $this->caixas_con_modulos(), 'id' ), 'before the system box, which closes the page' );
	}

	// ── Pendentes da xunta ────────────────────────────────────────────

	private function pendentes( array $n, int $gmail = 0 ): void {
		$GLOBALS['wpdb']->n      = $n + $GLOBALS['wpdb']->n;
		$GLOBALS['wpdb']->emails = array_map( static fn( $i ) => 'a' . $i . '@x.test', range( 1, max( 1, $gmail ) ) );
		if ( 0 === $gmail ) {
			$GLOBALS['wpdb']->emails = array();
		}
	}

	public function test_pendentes_counts_come_from_contas_pendentes_and_cambios_pendentes_with_exact_links(): void {
		$this->activar_extraescolares( true );
		$this->pendentes( array( 'socios' => 3, 'matriculas' => 2, 'baixas' => 1, 'baixas_act' => 2 ), 4 );
		$filas = ANPA_Socios_Admin_Inicio_Page::filas_pendentes();

		$this->assertSame(
			array( 'Altas de socios por aprobar', 'Matrículas fóra de prazo por aprobar', 'Baixas de socios solicitadas', 'Baixas de extraescolares pendentes', 'Cambios por exportar á Lista Gmail' ),
			array_column( $filas, 'label' )
		);
		$this->assertSame( array( 3, 2, 1, 2, 4 ), array_column( $filas, 'valor' ) );
		$this->assertSame( 'Socios → Operacións → Aprobacións', $filas[0]['route'] );
		$this->assertSame( 'Extraescolares → Matrículas', $filas[3]['route'] );
		$this->assertSame( 'Socios → Operacións → Lista Gmail', $filas[4]['route'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=anpa-socios-management&section=aprobacions', $filas[0]['url'] );
		$this->assertSame( $filas[0]['url'], $filas[1]['url'] );
		$this->assertSame( $filas[0]['url'], $filas[2]['url'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=anpa-socios-extraescolares&section=matriculas', $filas[3]['url'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=anpa-socios-management&section=lista-gmail', $filas[4]['url'] );
	}

	public function test_the_extraescolares_row_is_hidden_while_that_module_is_off(): void {
		$this->activar_extraescolares( false );
		$this->pendentes( array( 'baixas_act' => 7 ) );
		$etiquetas = array_column( ANPA_Socios_Admin_Inicio_Page::filas_pendentes(), 'label' );
		$this->assertNotContains( 'Baixas de extraescolares pendentes', $etiquetas );
		$this->assertCount( 4, $etiquetas );
		// 1.135.0: filas_cifras() returns labelled groups; the figures are the same.
		$cifras = array_column( $this->cifras_planas( ANPA_Socios_Admin_Inicio_Page::filas_cifras() ), 'label' );
		$this->assertSame( array( 'Familias socias', 'Alumnado' ), $cifras, 'no extraescolares figure either' );
	}

	public function test_pendentes_shows_the_badge_and_a_revisar_link_per_row_with_something_waiting(): void {
		$this->activar_extraescolares( true );
		$this->pendentes( array( 'socios' => 3, 'matriculas' => 0, 'baixas' => 0, 'baixas_act' => 0 ), 0 );
		$c    = $this->caixas_por_id()['pendentes'];
		$html = ANPA_Socios_Admin_Inicio_Page::html_caixa( $c, ANPA_Socios_Admin_Inicio_Page::filas_pendentes() );

		$this->assertStringContainsString( '3 por atender', $html );
		// 1.136.0: the box accent is the common card modifier (was anpa-inicio-caixa--aviso).
		$this->assertStringContainsString( 'anpa-ui-card--warn', $html );
		$this->assertStringNotContainsString( 'Nada pendente', $html );
		// Zero rows stay, muted and without button; the one with something has a real link.
		$this->assertSame( 5, substr_count( $html, 'class="anpa-inicio-fila anpa-inicio-fila--grande"' ) );
		$this->assertSame( 4, substr_count( $html, 'anpa-inicio-n anpa-inicio-n--cero' ) );
		$this->assertSame( 1, substr_count( $html, '>Revisar</a>' ) );
		$this->assertStringContainsString( '<a class="anpa-mgmt-btn" href="https://example.test/wp-admin/admin.php?page=anpa-socios-management&section=aprobacions">Revisar</a>', $html );
	}

	public function test_nothing_pending_shows_the_green_state_without_rows_or_badge(): void {
		$this->activar_extraescolares( true );
		$this->pendentes( array( 'socios' => 0, 'matriculas' => 0, 'baixas' => 0, 'baixas_act' => 0 ), 0 );
		$html = ANPA_Socios_Admin_Inicio_Page::html_caixa( $this->caixas_por_id()['pendentes'], ANPA_Socios_Admin_Inicio_Page::filas_pendentes() );

		// 1.136.0: the box accent is the common card modifier (was anpa-inicio-caixa--ok).
		$this->assertStringContainsString( 'anpa-ui-card--ok', $html );
		$this->assertStringContainsString( '<strong>Nada pendente</strong>', $html );
		$this->assertStringContainsString( 'Non hai altas, baixas, matrículas nin cambios de Lista Gmail por atender.', $html );
		$this->assertStringNotContainsString( 'por atender</span>', $html );
		$this->assertStringNotContainsString( 'Revisar', $html );
		$this->assertStringNotContainsString( 'anpa-inicio-fila', $html );
	}

	public function test_there_is_no_trimestres_por_pechar_and_no_design_tag(): void {
		$this->activar_extraescolares( true );
		$this->activar_colab( true );
		$this->pendentes( array( 'socios' => 1 ), 1 );
		$GLOBALS['wp_options']['anpa_socios_ultima_copia'] = 1796639400;
		// The system box needs the whole plugin loaded (module registry); its rows are covered below with data.
		$caixas = array();
		foreach ( $this->caixas_con_modulos() as $c ) {
			if ( 'estado' === $c['id'] ) {
				$c['callback'] = array( $this, 'filas_estado_de_proba' );
			}
			if ( 'colaboradores' === $c['id'] ) {
				$c['callback'] = static fn() => array();
			}
			$caixas[] = $c;
		}
		$html = ANPA_Socios_Admin_Inicio_Page::html_pagina( $caixas );
		$this->assertStringContainsString( 'Pendentes da xunta', $html );
		$this->assertStringContainsString( 'Estado do sistema', $html );
		$this->assertStringNotContainsString( 'Trimestres por pechar', $html );
		$this->assertStringNotContainsString( 'sen fonte', $html );
		$this->assertStringNotContainsString( 'confirmar', $html );
		$php = $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' );
		$this->assertStringNotContainsString( 'Trimestres por pechar', $php );
		$this->assertStringNotContainsString( 'sen fonte', $php );
		$this->assertStringNotContainsString( 'pendentes_ids', $php );
	}

	/** @return array<int,array<string,mixed>> */
	public function filas_estado_de_proba(): array {
		return ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado() );
	}

	// ── Cifras ────────────────────────────────────────────────────────

	public function test_cifras_are_the_real_numbers_of_the_active_course_without_the_menos_de_5_mask(): void {
		$this->activar_extraescolares( true );
		$key = ANPA_Socios_Cifras_Page::CACHE_KEY . md5( '2026/2027' );
		$GLOBALS['anpa_test_transients'][ $key ] = array(
			'curso'    => '2026/2027',
			'publicas' => array( 'familias' => 3, 'alumnado' => 4, 'inscricions' => 2 ),
			'socios'   => array( 'altas' => 0, 'baixas' => 0, 'espera' => 1 ),
			'prazas'   => ANPA_Socios_Cifras::prazas( array( array( 'max_pupilos' => 10, 'activos' => 7 ), array( 'max_pupilos' => 4, 'activos' => 4 ) ) ),
		);
		// 1.135.0: the same five figures, now in the groups Socios and Extraescolares.
		$filas = ANPA_Socios_Admin_Inicio_Page::filas_cifras();
		$this->assertSame(
			array( 'Familias socias', 'Alumnado', 'Inscricións', 'Prazas libres', 'Lista de espera' ),
			array_column( $this->cifras_planas( $filas ), 'label' )
		);
		$this->assertSame( array( '3', '4', '2', '3', '1' ), array_column( $this->cifras_planas( $filas ), 'valor' ), 'real small numbers, free places from ANPA_Socios_Cifras::prazas()' );
		$this->assertSame( 'Curso 2026/2027', ANPA_Socios_Admin_Inicio_Page::nota_cifras() );

		$html = ANPA_Socios_Admin_Inicio_Page::html_caixa( $this->caixas_por_id()['cifras'], $filas );
		$this->assertStringNotContainsString( 'menos de', $html );
		$this->assertStringContainsString( '<dt>Familias socias</dt><dd>3</dd>', $html );
		$this->assertStringContainsString( 'Curso 2026/2027', $html );
		// The public formatting is never called by Inicio.
		$this->assertStringNotContainsString( 'valor_publico', $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' ) );
		$this->assertStringNotContainsString( 'Cifras::items', $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' ) );
	}

	// ── Colaboradores ─────────────────────────────────────────────────

	public function test_captacion_contacts_are_counted_per_state_with_one_group_by_and_zero_states_listed(): void {
		$w = $GLOBALS['wpdb'];
		$w->contactos_por_estado = array(
			array( 'estado' => 'contactado', 'n' => '5' ),
			array( 'estado' => 'interesado', 'n' => '2' ),
			array( 'estado' => 'inventado', 'n' => '9' ),
		);
		$por = ANPA_Socios_Colab_Captacion::contar_por_estado();

		$this->assertSame( array( 'pendente', 'contactado', 'interesado', 'non_interesado', 'solicitou', 'colaborador' ), array_keys( $por ), 'every state of the tab, in its order' );
		$this->assertSame( array( 0, 5, 2, 0, 0, 0 ), array_values( $por ), 'no state is missing; an unknown one is not counted' );
		$grupo = array_filter( $w->consultas, static fn( $q ) => false !== strpos( $q, 'GROUP BY estado' ) );
		$this->assertCount( 1, $w->consultas, 'one query' );
		$this->assertCount( 1, $grupo );
		$this->assertStringContainsString( 'FROM wp_anpa_colab_contactos GROUP BY estado', (string) reset( $grupo ) );
	}

	public function test_captacion_count_is_all_zero_and_queries_nothing_before_the_module_schema_exists(): void {
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_DB::VERSION_OPTION ] = '';
		$por = ANPA_Socios_Colab_Captacion::contar_por_estado();
		$this->assertSame( array( 0, 0, 0, 0, 0, 0 ), array_values( $por ) );
		$this->assertSame( array(), $GLOBALS['wpdb']->consultas );
	}

	/**
	 * Captacion_Admin::pendentes() keeps its count for the request (static), so this is the one
	 * test that reads the Colaboradores rows with data.
	 */
	public function test_colaboradores_rows_read_the_named_functions_and_link_each_state_to_the_captacion_tab(): void {
		$this->activar_colab( true );
		$w                       = $GLOBALS['wpdb'];
		$w->n['solicitudes']     = 2;
		$w->ofertas_pendentes    = 2;
		$w->edicions             = 1;
		$w->logos                = 4;
		$w->contactos_por_estado = array( array( 'estado' => 'pendente', 'n' => '6' ), array( 'estado' => 'colaborador', 'n' => '1' ) );

		$filas = ANPA_Socios_Colab_Admin::inicio_filas();
		$this->assertSame( array( 'Novas solicitudes', 'Vantaxes por revisar', 'Logos por descargar', 'Contactos de captación' ), array_column( $filas, 'label' ) );
		$this->assertSame( ANPA_Socios_Colab_Captacion_Admin::pendentes(), $filas[0]['valor'], 'Captacion_Admin::pendentes() (read once per request)' );
		$this->assertSame( 3, $filas[1]['valor'], 'pending offers plus pending edits, as the Resumo' );
		$this->assertSame( 4, $filas[2]['valor'] );
		$this->assertSame( 7, $filas[3]['valor'] );
		// The tab URLs are the module's own (url() builds them; another test file's add_query_arg stub may be the one loaded).
		$this->assertSame( ANPA_Socios_Colab_Admin::url( 'captacion' ), $filas[0]['url'] );
		$this->assertSame( ANPA_Socios_Colab_Admin::url( 'vantaxes' ), $filas[1]['url'] );

		$estados = $filas[3]['estados'];
		$this->assertSame( array( 'Pendente de contactar', 'Contactado', 'Interesado', 'Non interesado', 'Solicitou a alta', 'Colaborador' ), array_column( $estados, 'label' ) );
		$this->assertSame( array( 6, 0, 0, 0, 0, 1 ), array_column( $estados, 'valor' ) );
		$this->assertStringContainsString( 'estado_contacto', $estados[0]['url'] );
		$this->assertStringContainsString( 'pendente', $estados[0]['url'] );
		$this->assertStringEndsWith( '#colab-contactos', $estados[0]['url'] );

		$html = ANPA_Socios_Admin_Inicio_Page::html_caixa( $this->caixas_por_id()['colaboradores'], $filas );
		$this->assertStringContainsString( 'Contactos de captación', $html );
		$this->assertSame( 4, substr_count( $html, 'anpa-inicio-estados--cero' ), 'the four states with no contact are muted but listed' );
		$this->assertStringContainsString( '>Pendente de contactar</a> <strong>6</strong>', $html );
		$this->assertStringContainsString( '>Contactado</a> <strong>0</strong>', $html );
		$this->assertStringContainsString( '>Abrir</a>', $html );
	}

	// ── 1.135.0: «Cifras da ANPA» in groups ───────────────────────────

	public function test_cifras_come_in_labelled_groups_socios_extraescolares_and_colaboradores(): void {
		$this->activar_extraescolares( true );
		$this->activar_colab( true );
		$GLOBALS['wpdb']->comercios_vixentes = 12;
		$GLOBALS['wpdb']->ofertas_activas    = 1234;
		$grupos = $this->grupos_cifras();

		$this->assertSame( array( 'socios', 'extraescolares', 'colaboradores' ), array_column( $grupos, 'id' ) );
		$this->assertSame( array( 'Socios', 'Extraescolares', 'Colaboradores' ), array_column( $grupos, 'titulo' ) );
		$this->assertSame( array( 'Familias socias', 'Alumnado' ), array_column( $grupos[0]['filas'], 'label' ) );
		$this->assertSame( array( '148', '211' ), array_column( $grupos[0]['filas'], 'valor' ) );
		$this->assertSame( array( 'Inscricións', 'Prazas libres', 'Lista de espera' ), array_column( $grupos[1]['filas'], 'label' ) );
		$this->assertSame( array( '187', '23', '9' ), array_column( $grupos[1]['filas'], 'valor' ) );
		$this->assertSame( array( 'Empresas colaboradoras', 'Ofertas activas' ), array_column( $grupos[2]['filas'], 'label' ) );
		$this->assertSame( array( '12', '1.234' ), array_column( $grupos[2]['filas'], 'valor' ) );

		$html = ANPA_Socios_Admin_Inicio_Page::html_caixa( $this->caixas_por_id()['cifras'], $grupos );
		$this->assertSame( 1, substr_count( $html, 'id="anpa-inicio-cifras"' ), 'one block' );
		$this->assertStringContainsString( 'Curso 2026/2027', $html, 'the course name stays' );
		$this->assertStringContainsString( '<h3 class="anpa-inicio-grupo-titulo">Socios</h3><dl class="anpa-inicio-cifras"><div><dt>Familias socias</dt><dd>148</dd></div><div><dt>Alumnado</dt><dd>211</dd></div></dl>', $html );
		$this->assertStringContainsString( '<h3 class="anpa-inicio-grupo-titulo">Extraescolares</h3>', $html );
		$this->assertStringContainsString( '<h3 class="anpa-inicio-grupo-titulo">Colaboradores</h3><dl class="anpa-inicio-cifras"><div><dt>Empresas colaboradoras</dt><dd>12</dd></div><div><dt>Ofertas activas</dt><dd>1.234</dd></div></dl>', $html );
		$this->assertSame( 3, substr_count( $html, '<h3 class="anpa-inicio-grupo-titulo">' ) );
	}

	public function test_the_extraescolares_group_disappears_whole_while_that_module_is_off(): void {
		$this->activar_extraescolares( false );
		$this->activar_colab( false );
		$grupos = $this->grupos_cifras();
		$this->assertSame( array( 'socios' ), array_column( $grupos, 'id' ) );
		$html = ANPA_Socios_Admin_Inicio_Page::html_caixa( $this->caixas_por_id()['cifras'], $grupos );
		$this->assertStringContainsString( '>Socios</h3>', $html );
		$this->assertStringNotContainsString( 'Extraescolares', $html );
		$this->assertStringNotContainsString( 'Inscricións', $html );
		$this->assertStringNotContainsString( 'Lista de espera', $html );
	}

	public function test_the_colaboradores_group_is_added_only_with_the_colab_module_on(): void {
		$this->activar_extraescolares( true );
		$this->activar_colab( false );
		$GLOBALS['wpdb']->consultas = array();
		$this->assertSame( array( 'socios', 'extraescolares' ), array_column( $this->grupos_cifras(), 'id' ) );
		$this->assertSame( array(), preg_grep( '/anpa_colab_/', $GLOBALS['wpdb']->consultas ), 'module off: no colab query' );
		$this->activar_colab( true );
		$this->assertSame( array( 'socios', 'extraescolares', 'colaboradores' ), array_column( $this->grupos_cifras(), 'id' ) );
		// A filter answer that is not an array leaves the groups alone.
		$this->assertSame( 'x', ANPA_Socios_Colab_Admin::inicio_cifras_grupos( 'x' ) );
	}

	public function test_the_colab_figures_come_from_the_service_counts_and_the_filter_mirrors_the_boxes_one(): void {
		$this->activar_colab( true );
		$w                     = $GLOBALS['wpdb'];
		$w->comercios_vixentes = 7;
		$w->ofertas_activas    = 5;
		$w->consultas          = array();
		$this->assertSame( 7, ANPA_Socios_Colab_Service::contar_comercios_vixentes() );
		$this->assertSame( 5, ANPA_Socios_Colab_Service::contar_ofertas_activas() );
		$g = ANPA_Socios_Colab_Admin::inicio_cifras_grupos( array() );
		$this->assertSame( array( '7', '5' ), array_column( $g[0]['filas'], 'valor' ) );

		$admin = $this->src( 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( "add_filter( 'anpa_socios_inicio_cifras_grupos', array( __CLASS__, 'inicio_cifras_grupos' ) );", $admin );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::contar_comercios_vixentes()', $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'inicio_cifras_grupos' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::contar_ofertas_activas()', $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'inicio_cifras_grupos' ) );
		$core = $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_inicio_cifras_grupos', \$grupos )", $core );
		$this->assertStringNotContainsString( 'ANPA_Socios_Colab_', $core, 'the core never names a module class' );
	}

	public function test_the_colab_counts_use_the_same_active_definition_as_the_public_list(): void {
		$w = $GLOBALS['wpdb'];
		$w->consultas = array();
		ANPA_Socios_Colab_Service::contar_comercios_vixentes();
		ANPA_Socios_Colab_Service::contar_ofertas_activas();
		$hoxe_c = ANPA_Socios_Colab_Service::hoxe();
		$hoxe_o = current_time( 'Y-m-d' );
		$q      = $w->consultas;
		$this->assertCount( 2, $q, 'one COUNT query each' );

		// Shops: estado = activo and the end date not past (en_vigor() / colaboracion_rematada()).
		$this->assertSame(
			"SELECT COUNT(*) FROM wp_anpa_colab_comercios c WHERE c.estado = 'activo' AND ( c.colabora_ata = '' OR c.colabora_ata = '0000-00-00' OR c.colabora_ata >= '" . $hoxe_c . "' )",
			$q[0]
		);
		// Offers: approved, of a shop in force, and inside their dates (publicas() + vixente()).
		$this->assertSame(
			"SELECT COUNT(*) FROM wp_anpa_colab_ofertas o JOIN wp_anpa_colab_comercios c ON c.id = o.comercio_id WHERE o.estado = '" . ANPA_Socios_Colab::APROBADA . "' AND c.estado = 'activo' AND ( c.colabora_ata = '' OR c.colabora_ata = '0000-00-00' OR c.colabora_ata >= '" . $hoxe_c . "' ) AND ( o.valida_dende IS NULL OR o.valida_dende = '0000-00-00' OR o.valida_dende <= '" . $hoxe_o . "' ) AND ( o.valida_ata IS NULL OR o.valida_ata = '0000-00-00' OR o.valida_ata >= '" . $hoxe_o . "' )",
			$q[1]
		);

		// The public list is drawn from the same pieces: approved offers of active shops, vixente() and en_vigor().
		$publicas = $this->fn( 'includes/class-anpa-socios-colab-service.php', 'publicas' );
		$this->assertStringContainsString( "WHERE o.estado = %s AND c.estado = 'activo'", $publicas );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::vixente( (string) $r[\'valida_dende\'], (string) $r[\'valida_ata\'], $hoxe )', $publicas );
		$this->assertStringContainsString( 'self::en_vigor(', $publicas );
		$this->assertStringContainsString( "'activo' === (string) ( \$c['estado'] ?? '' )", $this->fn( 'includes/class-anpa-socios-colab-service.php', 'en_vigor' ) );
		$this->assertStringContainsString( 'colaboracion_rematada(', $this->fn( 'includes/class-anpa-socios-colab-service.php', 'en_vigor' ) );

		// The conditions behave as those functions on the boundary days.
		$this->assertTrue( ANPA_Socios_Colab_Service::en_vigor( array( 'estado' => 'activo', 'colabora_ata' => $hoxe_c ) ), 'last day included (>=)' );
		$this->assertFalse( ANPA_Socios_Colab_Service::en_vigor( array( 'estado' => 'activo', 'colabora_ata' => '2000-01-01' ) ) );
		$this->assertTrue( ANPA_Socios_Colab::vixente( '', $hoxe_o, $hoxe_o ), 'last day included (>=)' );
		$this->assertTrue( ANPA_Socios_Colab::vixente( $hoxe_o, '', $hoxe_o ), 'first day included (<=)' );
	}

	// ── Estado do sistema ─────────────────────────────────────────────

	/** @return array<string,mixed> */
	private function estado( array $extra = array() ): array {
		return $extra + array(
			'faltan'          => 0,
			'clave'           => true,
			'copia_ts'        => 0,
			'nova_version'    => '',
			'modulos_activos' => 4,
			'modulos_total'   => 6,
		);
	}

	public function test_required_settings_row_says_how_many_are_missing_with_a_link_to_the_assistant_or_completa(): void {
		$f = $this->por_etiqueta( ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado( array( 'faltan' => 2 ) ) ), 'Configuración obrigatoria' );
		$this->assertSame( 'Faltan 2 axustes', $f['valor'] );
		$this->assertSame( 'aviso', $f['tone'] );
		$this->assertSame( 'https://example.test/wp-admin/admin.php?page=anpa-socios-asistente', $f['url'] );
		$un = $this->por_etiqueta( ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado( array( 'faltan' => 1 ) ) ), 'Configuración obrigatoria' );
		$this->assertSame( 'Faltan 1 axuste', $un['valor'] );
		$ok = $this->por_etiqueta( ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado() ), 'Configuración obrigatoria' );
		$this->assertSame( 'Completa', $ok['valor'] );
		$this->assertSame( 'ok', $ok['tone'] );
	}

	public function test_state_rows_read_the_named_sources(): void {
		$d = $this->fn( 'includes/class-anpa-socios-admin-inicio-page.php', 'datos_estado' );
		$this->assertStringContainsString( 'ANPA_Socios_Modulos::pendentes_obrigatorios()', $d );
		$this->assertStringContainsString( 'ANPA_Socios_Banking_Key::is_configured()', $d );
		$this->assertStringContainsString( "get_site_transient( 'update_plugins' )", $d );
		$this->assertStringContainsString( 'ANPA_Socios_Modulos::todos()', $d );
		$this->assertStringContainsString( 'ANPA_Socios_Modulos::activo(', $d );
		$this->assertStringContainsString( 'get_option( self::OPTION_ULTIMA_COPIA, 0 )', $d );
		$this->assertStringNotContainsString( 'plugins_api', $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' ) );
		$this->assertStringNotContainsString( 'wp_remote', $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' ) );
	}

	public function test_banking_key_and_modules_rows(): void {
		$filas = ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado() );
		$this->assertSame( 'Configurada', $this->por_etiqueta( $filas, 'Clave bancaria' )['valor'] );
		$sen = ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado( array( 'clave' => false ) ) );
		$this->assertSame( 'Sen configurar', $this->por_etiqueta( $sen, 'Clave bancaria' )['valor'] );
		$this->assertSame( '4 de 6', $this->por_etiqueta( $filas, 'Módulos activos' )['valor'] );
	}

	public function test_last_backup_row_shows_the_formatted_date_or_the_aun_non_text_with_a_link(): void {
		$ts    = gmmktime( 10, 30, 0, 12, 7, 2026 );
		$filas = ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado( array( 'copia_ts' => $ts ) ) );
		$f     = $this->por_etiqueta( $filas, 'Última copia de seguridade' );
		$this->assertSame( '07/12/2026 10:30', $f['valor'] );
		$this->assertSame( '07/12/2026 10:30', ANPA_Socios_Admin_Inicio_Page::data_copia( $ts ) );
		$this->assertStringContainsString( 'page=anpa-socios-settings', $f['url'] );
		$this->assertStringContainsString( 'tab=seguranza', $f['url'] );

		$nunca = $this->por_etiqueta( ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado() ), 'Última copia de seguridade' );
		$this->assertSame( 'Aínda non se fixo ningunha', $nunca['valor'] );
		$this->assertStringContainsString( 'tab=seguranza', $nunca['url'] );
		$html = ANPA_Socios_Admin_Inicio_Page::html_caixa( $this->caixas_por_id()['estado'], ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado() ) );
		$this->assertStringContainsString( 'Aínda non se fixo ningunha', $html );
	}

	public function test_the_backup_date_is_saved_when_a_backup_is_built_and_served_and_nothing_else_is_stored(): void {
		$this->assertSame( 'anpa_socios_ultima_copia', ANPA_Socios_Admin_Inicio_Page::OPTION_ULTIMA_COPIA );
		$b = $this->fn( 'includes/class-anpa-socios-admin-settings.php', 'handle_backup' );
		$guarda = strpos( $b, 'update_option( ANPA_Socios_Admin_Inicio_Page::OPTION_ULTIMA_COPIA, time(), false );' );
		$this->assertNotFalse( $guarda, 'saved with autoload off' );
		$this->assertSame( 1, substr_count( $b, 'update_option(' ), 'nothing else is stored' );
		// After the backup was built without error, before it is sent.
		$this->assertGreaterThan( (int) strpos( $b, 'ANPA_Socios_Backup::build( $pass )' ), $guarda );
		$this->assertGreaterThan( (int) strpos( $b, 'if ( is_wp_error( $blob ) )' ), $guarda );
		$this->assertLessThan( (int) strpos( $b, "header( 'Content-Type: application/octet-stream' )" ), $guarda );
		// A failed build (wrong passphrase) returns through redirect_msg() first.
		$this->assertLessThan( $guarda, (int) strpos( $b, "self::redirect_msg( 'bak_err' );" ) );
	}

	public function test_the_update_row_reads_the_wordpress_transient(): void {
		$base = 'anpa-socios/anpa-socios.php';
		$t    = (object) array( 'response' => array( $base => (object) array( 'new_version' => '1.134.0' ), 'otro/otro.php' => (object) array( 'new_version' => '9.0.0' ) ) );
		$this->assertSame( '1.134.0', ANPA_Socios_Admin_Inicio_Page::version_nova( $t, $base, '1.133.0' ) );
		$this->assertSame( '', ANPA_Socios_Admin_Inicio_Page::version_nova( $t, $base, '1.134.0' ), 'same version: up to date' );
		$this->assertSame( '', ANPA_Socios_Admin_Inicio_Page::version_nova( $t, $base, '1.135.0' ) );
		$this->assertSame( '', ANPA_Socios_Admin_Inicio_Page::version_nova( $t, 'sen/plugin.php', '1.133.0' ), 'another plugin is not ours' );
		$this->assertSame( '', ANPA_Socios_Admin_Inicio_Page::version_nova( false, $base, '1.133.0' ), 'no transient yet' );
		$this->assertSame( '', ANPA_Socios_Admin_Inicio_Page::version_nova( (object) array(), $base, '1.133.0' ) );

		$nova = $this->por_etiqueta( ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado( array( 'nova_version' => '1.134.0' ) ) ), 'Actualización do plugin' );
		$this->assertSame( 'Dispoñible 1.134.0', $nova['valor'] );
		$this->assertSame( 'https://example.test/wp-admin/plugins.php', $nova['url'] );
		$ao_dia = $this->por_etiqueta( ANPA_Socios_Admin_Inicio_Page::filas_estado_de( $this->estado() ), 'Actualización do plugin' );
		$this->assertSame( 'Ao día', $ao_dia['valor'] );
	}

	// ── Output ────────────────────────────────────────────────────────

	public function test_output_is_escaped(): void {
		$this->assertSame( '&lt;b&gt;', esc_html( '<b>' ), 'the test stub escapes' );
		$mala  = '<script>alert(1)</script>';
		$caixa = array( 'id' => 'x"><b>', 'titulo' => $mala, 'layout' => 'lista', 'span' => 'half', 'ligazon' => static fn() => array( $mala, 'javascript:alert(1)' ) );
		$filas = array( array( 'label' => $mala, 'valor' => 1, 'route' => $mala, 'url' => 'https://example.test/a?x="><i>', 'accion' => true, 'estados' => array( array( 'label' => $mala, 'valor' => 1, 'url' => 'https://example.test/b' ) ) ) );
		$html  = ANPA_Socios_Admin_Inicio_Page::html_caixa( $caixa, $filas );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );

		$estado = ANPA_Socios_Admin_Inicio_Page::html_caixa( array( 'id' => 'estado', 'titulo' => 'E', 'layout' => 'estado', 'span' => 'half' ), array( array( 'label' => $mala, 'valor' => $mala, 'tone' => 'aviso', 'route' => $mala, 'url' => 'https://example.test/c' ) ) );
		$this->assertStringNotContainsString( '<script>', $estado );
		$cifras = ANPA_Socios_Admin_Inicio_Page::html_caixa( array( 'id' => 'cifras', 'titulo' => 'C', 'layout' => 'cifras', 'span' => 'full' ), array( array( 'id' => 'x"><b>', 'titulo' => $mala, 'filas' => array( array( 'label' => $mala, 'valor' => $mala ) ) ) ) );
		// 1.135.0: the figures come in groups; the group id and title are escaped too.
		$this->assertStringNotContainsString( '<script>', $cifras );
		$this->assertStringNotContainsString( '<b>', $cifras );
	}

	public function test_the_stylesheet_has_the_stacked_375_layout_and_a_visible_focus(): void {
		$css = $this->src( 'assets/css/admin-management.css' );
		$this->assertStringContainsString( '.anpa-inicio-grella { display: grid; grid-template-columns: 1fr 1fr;', $css );
		$mobil = substr( $css, (int) strrpos( $css, '@media (max-width: 782px) {', (int) strpos( $css, '.anpa-inicio-grella' ) ) );
		$this->assertStringContainsString( '.anpa-inicio-grella { grid-template-columns: 1fr; }', $mobil );
		$this->assertStringContainsString( '.anpa-inicio a:focus-visible { outline: 2px solid #2271b1;', $css );
		// 1.135.0: the strip of five figures (repeat(5, 1fr)) became groups that wrap; at 375 they stack.
		$this->assertStringContainsString( '.anpa-inicio-grupos { display: flex; flex-wrap: wrap;', $css );
		$this->assertStringContainsString( '.anpa-inicio-grupos { flex-direction: column; }', $mobil );
		$this->assertStringContainsString( 'text-transform: uppercase', substr( $css, (int) strpos( $css, '.anpa-inicio-grupo-titulo' ), 300 ) );
		$this->assertStringNotContainsString( 'dashed', substr( $css, (int) strpos( $css, '1.134.0: «Inicio»' ) ) );
	}
}
