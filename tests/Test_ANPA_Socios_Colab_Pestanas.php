<?php
/**
 * 1.108.0: the tabs of ANPA → Colaboradores — their order, the fallback for
 * an unknown `vista`, the diffusion section only in «Difusión», each handler
 * back to its tab and the extension point for «Captación».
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

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';

final class Test_ANPA_Socios_Colab_Pestanas extends TestCase {

	private function src( string $f = 'includes/class-anpa-socios-colab-admin.php' ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $f );
	}

	/**
	 * Body of one method of the admin class.
	 */
	private function fn( string $nome, string $f = 'includes/class-anpa-socios-colab-admin.php' ): string {
		$s    = $this->src( $f );
		$from = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $from, $nome );
		$next = strpos( $s, "\n\t/**", (int) $from );

		return substr( $s, (int) $from, ( false === $next ? strlen( $s ) : $next ) - (int) $from );
	}

	private function privado( string $nome, array $args ) {
		$m = new ReflectionMethod( 'ANPA_Socios_Colab_Admin', $nome );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invokeArgs( null, $args );
	}

	private function base( bool $activo, array $contas = array() ): array {
		return $this->privado( 'pestanas_base', array( $activo, $contas ) );
	}

	public function test_tabs_follow_the_process(): void {
		$p = $this->base( true, array( 'ofertas' => 2, 'propostas' => 1 ) );
		$this->assertSame( array( 'resumo', 'establecementos', 'vantaxes', 'difusion', 'consultas', 'axustes' ), array_keys( $p ) );
		$this->assertSame(
			array( 'Resumo', 'Establecementos', 'Vantaxes', 'Difusión', 'Usos e consultas', 'Axustes' ),
			array_values( array_map( static function ( array $t ): string { return $t['etiqueta']; }, $p ) )
		);
		$ordes = array_column( $p, 'orde' );
		$sorted = $ordes;
		sort( $sorted );
		$this->assertSame( $sorted, $ordes, 'the order numbers match the order shown' );
		$this->assertSame( 1, $p['establecementos']['pendentes'], 'shop data waiting' );
		$this->assertSame( 2, $p['vantaxes']['pendentes'], 'offers waiting' );
		$this->assertSame( 0, $p['resumo']['pendentes'] );
		$this->assertSame( 'resumo', ANPA_Socios_Colab_Admin::VISTA_DEFECTO );
		foreach ( $p as $k => $t ) {
			$this->assertSame( array( 'ANPA_Socios_Colab_Admin', 'render_vista_' . $k ), $t['render'], $k );
		}
		// The sorted list (no extra tab) is the same list.
		$this->assertSame( array_keys( $p ), array_keys( $this->privado( 'limpar_pestanas', array( $p, $p ) ) ) );
	}

	public function test_module_off_shows_only_summary_and_settings(): void {
		$p = $this->base( false, array( 'ofertas' => 5, 'propostas' => 5 ) );
		$this->assertSame( array( 'resumo', 'axustes' ), array_keys( $p ) );
		$this->assertStringContainsString( "if ( ! \$activo ) {\n\t\t\treturn \$base;", $this->fn( 'pestanas' ), 'no filter while the module is off' );
		$r = $this->fn( 'render_vista_resumo' );
		$this->assertStringContainsString( 'if ( ! ANPA_Socios_Colab_DB::activo() ) {', $r );
		// 1.112.0: the switch is in Axustes xerais → Módulos.
		$this->assertStringContainsString( 'ANPA_Socios_Modulos::url_modulos()', $r, 'the notice links to Axustes xerais → Módulos' );
		$this->assertSame( 'resumo', $this->privado( 'vista', array( 'vantaxes', $p ) ), 'a hidden tab falls back to Resumo' );
		$this->assertSame( 'axustes', $this->privado( 'vista', array( 'axustes', $p ) ) );
	}

	public function test_unknown_view_falls_back_to_summary(): void {
		$p = $this->base( true );
		foreach ( array( '', 'nada', 'captacion', 'axustes2', 'resumo' ) as $pedida ) {
			$this->assertSame( 'resumo', $this->privado( 'vista', array( $pedida, $p ) ), $pedida );
		}
		foreach ( array_keys( $p ) as $k ) {
			$this->assertSame( $k, $this->privado( 'vista', array( $k, $p ) ) );
		}
		$this->assertSame( 'consultas', $this->privado( 'vista', array( 'Consultas', $p ) ), 'read with sanitize_key' );
		$page = $this->fn( 'render_page' );
		$this->assertStringContainsString( "self::vista( isset( \$_GET['vista'] )", $page );
		$this->assertStringContainsString( 'sanitize_key( $pedida )', $this->fn( 'vista' ) );
		$this->assertStringContainsString( 'isset( $pestanas[ $k ] ) ) ? $k : self::VISTA_DEFECTO', $this->fn( 'vista' ) );
	}

	public function test_page_checks_capability_before_any_tab(): void {
		$page = $this->fn( 'render_page' );
		$cap  = strpos( $page, 'if ( ! current_user_can( self::CAP ) ) {' );
		$this->assertNotFalse( $cap );
		$this->assertGreaterThan( $cap, strpos( $page, 'self::pestanas( $activo )' ) );
		$this->assertGreaterThan( $cap, strpos( $page, "call_user_func( \$pestanas[ \$vista ]['render'], \$post );" ) );
		$this->assertSame( 1, substr_count( $this->src(), 'call_user_func(' ), 'tabs are printed from render_page() only' );
	}

	public function test_diffusion_only_in_its_tab(): void {
		$a = $this->src();
		$this->assertSame( 1, substr_count( $a, "do_action( 'anpa_colab_admin_seccions', \$post );" ) );
		$this->assertStringContainsString( "do_action( 'anpa_colab_admin_seccions', \$post );", $this->fn( 'render_vista_difusion' ) );
		$this->assertStringNotContainsString( 'render_seccion', $a, 'never called directly' );
		$p = $this->base( true );
		$this->assertSame( array( 'ANPA_Socios_Colab_Admin', 'render_vista_difusion' ), $p['difusion']['render'] );
		foreach ( array( 'resumo', 'establecementos', 'vantaxes', 'consultas', 'axustes' ) as $k ) {
			$this->assertStringNotContainsString( 'anpa_colab_admin_seccions', $this->fn( 'render_vista_' . $k ), $k );
		}
	}

	public function test_sections_moved_to_their_tabs(): void {
		$e = $this->fn( 'render_vista_establecementos' );
		$this->assertStringContainsString( 'self::render_propostas( $post );', $e );
		$this->assertStringContainsString( 'self::render_comercios( $post );', $e );
		$v = $this->fn( 'render_vista_vantaxes' );
		$this->assertLessThan( strpos( $v, 'self::render_oferta_editar( $post );' ), strpos( $v, 'self::render_pendentes( $post );' ) );
		$this->assertLessThan( strpos( $v, 'self::render_ofertas( $post );' ), strpos( $v, 'self::render_oferta_editar( $post );' ) );
		$this->assertStringContainsString( 'self::render_renovar( $post, $todas );', $this->fn( 'render_ofertas' ) );
		$this->assertStringContainsString( 'self::render_consultas();', $this->fn( 'render_vista_consultas' ) );
		$x = $this->fn( 'render_vista_axustes' );
		$this->assertStringContainsString( '<input type="hidden" name="action" value="anpa_colab_axustes">', $x );
		$this->assertStringContainsString( 'name="logo_carne"', $x );
		// 1.136.0: the section heading is a card (card_open), not an h2 echoed in place.
		$this->assertStringContainsString( "card_open( __( 'Páxinas', 'anpa-socios' ) )", $x );
		// Each section is printed once, from its tab.
		foreach ( array( 'render_propostas', 'render_pendentes', 'render_comercios', 'render_oferta_editar', 'render_ofertas', 'render_consultas' ) as $f ) {
			$this->assertSame( 1, substr_count( $this->src(), 'self::' . $f . '(' ), $f );
		}
	}

	public function test_handlers_go_back_to_their_tab(): void {
		$espera = array(
			'handle_axustes'            => array( 'axustes' ),
			'handle_comercio'           => array( 'establecementos' ),
			'handle_comercio_estado'    => array( 'establecementos' ),
			'handle_comercio_baixa'     => array( 'establecementos' ),
			'handle_comercio_reactivar' => array( 'establecementos' ),
			'handle_proposta'           => array( 'establecementos' ),
			'handle_oferta'             => array( 'vantaxes' ),
			'handle_oferta_editar'      => array( 'vantaxes' ),
			'handle_renovar_usos'       => array( 'vantaxes' ),
			// 1.109.0: the course-start email block, back to Axustes #colab-curso.
			'handle_curso_axustes'      => array( 'axustes' ),
			'handle_curso_proba'        => array( 'axustes' ),
			'handle_curso_enviar'       => array( 'axustes' ),
		);
		$total = 0;
		foreach ( $espera as $h => $vistas ) {
			$fn = $this->fn( $h );
			$this->assertGreaterThan( 0, (int) preg_match_all( '/self::volver\( [^,]+, \'([a-z_]+)\'/', $fn, $m ), $h );
			$this->assertSame( $vistas, array_values( array_unique( $m[1] ) ), $h );
			$this->assertSame( substr_count( $fn, 'self::volver( ' ), count( $m[1] ), $h . ': every redirect names its tab' );
			$total += count( $m[1] );
		}
		$this->assertSame( $total, substr_count( $this->src(), 'self::volver( ' ), 'no redirect without a tab' );
		$this->assertStringContainsString( "private static function volver( string \$msg, string \$vista, array \$extra = array(), string \$ancora = '' ): void {", $this->src() );
		$this->assertStringContainsString( 'self::url( $vista )', $this->fn( 'volver' ) );
		$this->assertStringContainsString( "self::volver( 'oferta_campos', 'vantaxes', array( 'oferta' => \$id ) );", $this->fn( 'handle_oferta_editar' ) );
		$this->assertStringContainsString( "self::volver( 'comercio_erro', 'establecementos', \$id > 0 ? array( 'editar' => \$id ) : array() );", $this->fn( 'handle_comercio' ) );
		// The log filter and its CSV stay on «Usos e consultas».
		$this->assertStringContainsString( "\$args = array( 'vista' => 'consultas' );", $this->fn( 'handle_consultas_filtrar' ) );
		$this->assertStringContainsString( "\$args    = array( 'vista' => 'consultas', 'dende' => \$dende, 'ata' => \$ata );", $this->fn( 'filtros_consultas' ) );
		// The diffusion handlers go back to «Difusión».
		$pub = 'includes/class-anpa-socios-colab-publicacion.php';
		$this->assertStringContainsString( "const VISTA = 'difusion';", $this->src( $pub ) );
		$this->assertStringContainsString( "add_query_arg( array( self::QS_MSG => \$msg, 'vista' => self::VISTA ), admin_url( 'admin.php?page=anpa-socios-colab' ) ) . '#colab-publicacion'", $this->fn( 'volver', $pub ) );
		$this->assertArrayHasKey( 'difusion', $this->base( true ) );
	}

	public function test_links_land_on_the_right_tab(): void {
		$this->assertStringContainsString( "add_query_arg( 'editar', (int) \$c['id'], self::url( 'establecementos' ) ) ) . '#colab-comercio\"", $this->fn( 'render_comercios' ) );
		$of = $this->fn( 'render_ofertas' );
		$this->assertStringContainsString( "add_query_arg( 'oferta', (int) \$o['id'], self::url( 'vantaxes' ) ) . '#colab-oferta-editar'", $of );
		$this->assertStringContainsString( "add_query_arg( 'renovar', (int) \$o['id'], self::url( 'vantaxes' ) ) . '#colab-renovar'", $of );
		$this->assertStringContainsString( "esc_url( self::url( 'vantaxes' ) ) . '\">' . esc_html__( 'Cancelar'", $this->fn( 'render_oferta_editar' ) );
		$this->assertStringContainsString( "esc_url( self::url( 'vantaxes' ) ) . '\">' . esc_html__( 'Cancelar'", $this->fn( 'render_renovar' ) );
		$u = $this->fn( 'url' );
		$this->assertStringContainsString( "add_query_arg( 'vista', \$vista, \$base )", $u );
		$this->assertStringContainsString( "( '' === \$vista || self::VISTA_DEFECTO === \$vista ) ? \$base", $u, 'Resumo is the bare page (e-mail links land there)' );
		$r = $this->fn( 'render_vista_resumo' );
		foreach ( array( 'vantaxes', 'establecementos', 'difusion', 'consultas' ) as $k ) {
			$this->assertStringContainsString( "'" . $k . "'", $r, 'Resumo links to ' . $k );
		}
		$this->assertStringContainsString( "__( 'Difusión desactivada', 'anpa-socios' )", $this->fn( 'texto_difusion' ) );
	}

	public function test_counter_on_the_label(): void {
		$sen = $this->privado( 'etiqueta_pestana', array( array( 'etiqueta' => 'Vantaxes', 'pendentes' => 0 ) ) );
		$this->assertSame( 'Vantaxes', $sen );
		$con = $this->privado( 'etiqueta_pestana', array( array( 'etiqueta' => 'Vantaxes', 'pendentes' => 2 ) ) );
		// 1.136.0: the counter is an anpa-ui-badge (number visible, text for screen readers).
		$this->assertStringStartsWith( 'Vantaxes <span class="anpa-ui-badge anpa-ui-badge--warn"><span aria-hidden="true">2</span>', $con );
		$this->assertStringContainsString( '<span class="screen-reader-text">(2 pendentes)</span>', $con );
		$un = $this->privado( 'etiqueta_pestana', array( array( 'etiqueta' => 'Establecementos', 'pendentes' => 1 ) ) );
		$this->assertStringContainsString( '(1 pendente)', $un );
	}

	public function test_captacion_only_through_the_extension_point(): void {
		$base = $this->base( true );
		$this->assertArrayNotHasKey( 'captacion', $base );
		$this->assertStringNotContainsString( "'captacion' =>", $this->src(), 'not built in this release' );
		$this->assertStringContainsString( "apply_filters( 'anpa_colab_admin_pestanas', \$base, \$activo )", $this->fn( 'pestanas' ) );

		$render  = static function ( string $post ): void {};
		$filtrar = $base;
		$filtrar['captacion'] = array( 'etiqueta' => 'Captación', 'orde' => 20, 'render' => $render, 'pendentes' => 3 );
		$out = $this->privado( 'limpar_pestanas', array( $base, $filtrar ) );
		$this->assertSame( array( 'resumo', 'captacion', 'establecementos', 'vantaxes', 'difusion', 'consultas', 'axustes' ), array_keys( $out ) );
		$this->assertSame( 3, $out['captacion']['pendentes'] );
		$this->assertSame( $render, $out['captacion']['render'] );
		$this->assertSame( 'captacion', $this->privado( 'vista', array( 'captacion', $out ) ) );

		// Invalid entries are dropped; core tabs cannot be replaced or removed.
		$malo = array(
			'resumo'     => array( 'etiqueta' => 'Outro', 'orde' => 99, 'render' => $render ),
			'Mal Nome'   => array( 'etiqueta' => 'X', 'render' => $render ),
			'sen_render' => array( 'etiqueta' => 'X', 'render' => 'non_existe_esta_funcion' ),
			'sen_nome'   => array( 'etiqueta' => '', 'render' => $render ),
			'non_array'  => 'x',
		);
		$out = $this->privado( 'limpar_pestanas', array( $base, $malo ) );
		$this->assertSame( array_keys( $base ), array_keys( $out ) );
		$this->assertSame( 'Resumo', $out['resumo']['etiqueta'] );
		$this->assertSame( array_keys( $base ), array_keys( $this->privado( 'limpar_pestanas', array( $base, null ) ) ), 'a filter returning nothing keeps the core tabs' );
		$sen_orde = $this->privado( 'limpar_pestanas', array( $base, array( 'outra' => array( 'etiqueta' => 'Outra', 'render' => $render ) ) ) );
		$this->assertSame( 'outra', array_key_last( $sen_orde ), 'without an order, after the core tabs' );
	}
}

