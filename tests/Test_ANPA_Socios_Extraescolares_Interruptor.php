<?php
/**
 * 1.127.0 (menu-unificado, Phase C): the Extraescolares module has a switch in
 * Axustes xerais → Módulos, default ON, and when it is off it behaves like the
 * collaborators module off: no admin menu entry (the registry's neutral page
 * answers the old URL), no REST routes, public shortcodes say «non dispoñible»,
 * nothing is deleted.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Extraescolares_Interruptor extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		global $wp_options;
		unset( $wp_options['anpa_extraescolares_activo'] );
		require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-extraescolares-modulo.php';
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

	// ── The switch: default ON, stored like the collaborators one ─────

	public function test_default_is_on_so_existing_sites_keep_working(): void {
		$this->assertSame( 'anpa_extraescolares_activo', ANPA_Socios_Extraescolares_Modulo::OPTION_ACTIVO );
		$this->assertTrue( ANPA_Socios_Extraescolares_Modulo::activo(), 'never saved = on' );
	}

	public function test_the_stored_value_turns_it_off_and_on(): void {
		global $wp_options;
		$wp_options['anpa_extraescolares_activo'] = '0';
		$this->assertFalse( ANPA_Socios_Extraescolares_Modulo::activo() );
		$wp_options['anpa_extraescolares_activo'] = '1';
		$this->assertTrue( ANPA_Socios_Extraescolares_Modulo::activo() );
		$wp_options['anpa_extraescolares_activo'] = '';
		$this->assertTrue( ANPA_Socios_Extraescolares_Modulo::activo(), 'an empty value falls back to the default (on)' );
	}

	public function test_the_registry_definition_has_the_switch_like_the_collaborators_one(): void {
		$e = $this->src( 'includes/class-anpa-socios-extraescolares-modulo.php' );
		$this->assertStringContainsString( "'opcion_activo' => self::OPTION_ACTIVO,", $e );
		$this->assertStringContainsString( "'por_defecto'   => true,", $e );
		$this->assertStringContainsString( "'pode_apagarse' => '__return_true',", $e );
		$this->assertStringContainsString( "'ao_acender'    => array( __CLASS__, 'ao_acender' ),", $e );
		$this->assertStringContainsString( "'ao_apagar'     => array( __CLASS__, 'ao_apagar' ),", $e );
		$this->assertStringNotContainsString( 'chega nunha versión seguinte', $e );
		$this->assertStringNotContainsString( "'opcion_activo' => '',", $e );
		$this->assertStringContainsString( 'self::OPTION_ACTIVO', $this->fn( 'includes/class-anpa-socios-extraescolares-modulo.php', 'opcions' ) );
	}

	public function test_turning_it_off_keeps_every_table_and_option(): void {
		$off = $this->fn( 'includes/class-anpa-socios-extraescolares-modulo.php', 'ao_apagar' );
		$on  = $this->fn( 'includes/class-anpa-socios-extraescolares-modulo.php', 'ao_acender' );
		foreach ( array( '$wpdb', 'DROP', 'DELETE', 'delete_option', 'TRUNCATE' ) as $t ) {
			$this->assertStringNotContainsString( $t, $off, $t );
			$this->assertStringNotContainsString( $t, $on, $t );
		}
		$this->assertStringContainsString( 'ANPA_Socios_Extraescolar_Offers::desprogramar()', $off );
		$this->assertStringContainsString( 'ANPA_Socios_Extraescolar_Offers::programar()', $on );
		// The full wipe resets the switch with the other options.
		$this->assertStringContainsString( 'ANPA_Socios_Extraescolares_Modulo::OPTION_ACTIVO', $this->src( 'includes/class-anpa-socios-backup.php' ) );
	}

	public function test_the_hourly_event_is_not_rescheduled_while_off(): void {
		$db = $this->fn( 'includes/class-anpa-socios-db.php', 'crear_tabelas' );
		$this->assertStringContainsString( 'ANPA_Socios_Extraescolares_Modulo::activo()', $db );
		$this->assertLessThan( strpos( $db, 'ANPA_Socios_Extraescolar_Offers::programar();' ), strpos( $db, 'ANPA_Socios_Extraescolares_Modulo::activo()' ) );
	}

	// ── Off = like the collaborators module off ───────────────────────

	public function test_no_rest_routes_while_off(): void {
		$guarda = "if ( ! ANPA_Socios_Extraescolares_Modulo::activo() ) {\n\t\t\treturn;\n\t\t}";
		$this->assertStringContainsString( $guarda, $this->fn( 'includes/class-anpa-socios-extraescolares-rest.php', 'register_routes' ) );
		$this->assertStringContainsString( $guarda, $this->fn( 'includes/class-anpa-socios-empresa-rest.php', 'register_routes' ) );
		// Same wording as the collaborators module.
		$this->assertStringContainsString( 'if ( ! ANPA_Socios_Colab_DB::activo() ) {', $this->fn( 'includes/class-anpa-socios-colab-rest.php', 'register_routes' ) );
		// The admin routes that only serve Extraescolares pages.
		$admin = $this->fn( 'includes/class-anpa-socios-admin-rest.php', 'register_routes' );
		$g     = strpos( $admin, 'ANPA_Socios_Extraescolares_Modulo::activo()' );
		$this->assertNotFalse( $g );
		foreach ( array( 'Empresas', 'Actividades', 'Grupos', 'Matriculas', 'Trimestres' ) as $h ) {
			$this->assertGreaterThan( $g, strpos( $admin, 'ANPA_Socios_Admin_' . $h . '_Handler::register_routes();' ), $h );
		}
		// Shared admin routes (socios, fillos, approvals, cursos…) stay outside the guard.
		foreach ( array( 'Socios', 'Fillos', 'Approvals', 'Cursos' ) as $h ) {
			$this->assertLessThan( $g, strpos( $admin, 'ANPA_Socios_Admin_' . $h . '_Handler::register_routes();' ), $h );
		}
	}

	public function test_the_admin_menu_entry_is_left_out_while_off_and_the_registry_answers_the_old_url(): void {
		$m = $this->fn( 'includes/class-anpa-socios-admin-management-page.php', 'register_menu' );
		$g = strpos( $m, 'ANPA_Socios_Extraescolares_Modulo::activo()' );
		$this->assertNotFalse( $g );
		$this->assertLessThan( $g, strpos( $m, 'self::MANAGEMENT_SLUG,' ), 'Xestión stays' );
		$this->assertGreaterThan( $g, strpos( $m, 'self::EXTRAESCOLARES_SLUG,' ) );
		$this->assertStringContainsString( "'menu'          => array( self::SLUG ),", $this->src( 'includes/class-anpa-socios-extraescolares-modulo.php' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Settings::ocultar_do_menu( $slug );', $this->src( 'includes/class-anpa-socios-modulos.php' ) );
		// 1.134.0: the overview cards became «Inicio»; its extraescolares row and figures follow the same switch.
		$inicio = $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' );
		$this->assertGreaterThanOrEqual( 2, substr_count( $inicio, 'ANPA_Socios_Extraescolares_Modulo::activo()' ) );
	}

	public function test_public_shortcodes_say_not_available_while_off(): void {
		foreach ( array( 'render', 'render_ofertadas' ) as $f ) {
			$b = $this->fn( 'includes/class-anpa-socios-extraescolares-page.php', $f );
			$this->assertStringContainsString( "if ( ! ANPA_Socios_Extraescolares_Modulo::activo() ) {\n\t\t\treturn ANPA_Socios_Modulos::aviso_publico();", $b, $f );
		}
	}

	public function test_inicio_figures_leave_out_extraescolares_while_off(): void {
		$c = $this->fn( 'includes/class-anpa-socios-cifras-page.php', 'handle_area' );
		$this->assertStringContainsString( 'ANPA_Socios_Extraescolares_Modulo::activo()', $c );
		$this->assertStringContainsString( "'extraescolares' =>", $c );
		$this->assertStringContainsString( 'data.extraescolares === false', $this->src( 'assets/js/area.js' ) );
	}

	// ── No new admin-post handler: the collaborators count is unchanged ─

	public function test_the_switch_adds_no_admin_post_handler(): void {
		$this->assertStringNotContainsString( 'admin_post_', $this->src( 'includes/class-anpa-socios-extraescolares-modulo.php' ) );
		$h = $this->fn( 'includes/class-anpa-socios-modulos.php', 'handle_cambiar' );
		$this->assertStringContainsString( 'check_admin_referer( self::ACCION', $h );
		$this->assertStringContainsString( 'self::cambiar(', $h );
	}

	public function test_the_help_text_no_longer_says_extraescolares_is_always_on(): void {
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringNotContainsString( 'Extraescolares está sempre activo', $s );
		$this->assertStringContainsString( 'Extraescolares vén activado', $s );
	}
}
