<?php
/**
 * 1.114.0: the setup wizard changes settings without leaving it.
 *
 * - The embedded mode (ANPA_Socios_Incrustado, executed): the flag, the
 *   plugin screens only, and the flag kept on the redirect after a save.
 * - The fields of the general steps printed in the step (`campo`,
 *   executed rules + source): one row per field shared with the settings
 *   screen, saved through that screen's own writers, only their names.
 * - The first step checks the WordPress plugins the site needs (executed
 *   rules + source).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-asistente.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-incrustado.php';

final class Test_ANPA_Socios_Asistente_Xanela extends TestCase {

	const BASE     = 'https://exemplo.test/wp-admin/';
	const PAGE     = 'includes/class-anpa-socios-asistente-page.php';
	const SETTINGS = 'includes/class-anpa-socios-admin-settings.php';
	const EMBED    = 'includes/class-anpa-socios-incrustado-page.php';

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
		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	// ── Embedded mode ──────────────────────────────────────────────────

	public function test_the_flag_and_the_plugin_screens(): void {
		$this->assertTrue( ANPA_Socios_Incrustado::pedido( '1' ) );
		foreach ( array( '0', '', 'si', 1, true, null, array( '1' ) ) as $x ) {
			$this->assertFalse( ANPA_Socios_Incrustado::pedido( $x ) );
		}
		$this->assertTrue( ANPA_Socios_Incrustado::pantalla_do_plugin( self::BASE . 'admin.php?page=anpa-socios-settings&tab=correos', self::BASE ) );
		$this->assertTrue( ANPA_Socios_Incrustado::pantalla_do_plugin( self::BASE . 'admin.php?page=anpa-socios', self::BASE ) );
		foreach ( array(
			self::BASE . 'admin.php?page=wp-mail-smtp',
			self::BASE . 'options-general.php?page=anpa-socios-settings',
			'https://outro.test/wp-admin/admin.php?page=anpa-socios-settings',
			self::BASE . 'admin.php?page=anpa-socios-settings<script>',
			self::BASE . 'admin.php?tab=x',
		) as $u ) {
			$this->assertFalse( ANPA_Socios_Incrustado::pantalla_do_plugin( $u, self::BASE ), $u );
		}
		$this->assertFalse( ANPA_Socios_Incrustado::pantalla_do_plugin( self::BASE . 'admin.php?page=anpa-socios', '' ) );
	}

	public function test_the_flag_is_added_before_the_fragment_once(): void {
		$u = self::BASE . 'admin.php?page=anpa-socios-settings&tab=socios';
		$this->assertSame( $u . '&anpa_incrustado=1', ANPA_Socios_Incrustado::engadir( $u ) );
		$this->assertSame( $u . '&anpa_incrustado=1#cfg-google', ANPA_Socios_Incrustado::engadir( $u . '#cfg-google' ) );
		$this->assertSame( $u . '&anpa_incrustado=1', ANPA_Socios_Incrustado::engadir( $u . '&anpa_incrustado=1' ), 'never twice' );
		$this->assertSame( 'https://exemplo.test/x?anpa_incrustado=1', ANPA_Socios_Incrustado::engadir( 'https://exemplo.test/x' ) );
		$this->assertTrue( ANPA_Socios_Incrustado::marcada( ANPA_Socios_Incrustado::engadir( $u ) ) );
		$this->assertFalse( ANPA_Socios_Incrustado::marcada( $u ) );
	}

	public function test_a_save_from_the_window_goes_back_to_the_window(): void {
		$ref  = self::BASE . 'admin.php?page=anpa-socios-settings&tab=correos&anpa_incrustado=1';
		$volt = self::BASE . 'admin.php?page=anpa-socios-settings&anpa_msg=settings_saved&tab=correos';
		$this->assertSame( $volt . '&anpa_incrustado=1', ANPA_Socios_Incrustado::manter( $volt, $ref, self::BASE ) );
		// Not from the window, or not back to a plugin screen: untouched.
		$this->assertSame( $volt, ANPA_Socios_Incrustado::manter( $volt, self::BASE . 'admin.php?page=anpa-socios-settings&tab=correos', self::BASE ) );
		$this->assertSame( $volt, ANPA_Socios_Incrustado::manter( $volt, '', self::BASE ) );
		$fora = self::BASE . 'plugins.php?activate=true';
		$this->assertSame( $fora, ANPA_Socios_Incrustado::manter( $fora, $ref, self::BASE ) );
		$ext = 'https://malo.test/wp-admin/admin.php?page=anpa-socios';
		$this->assertSame( $ext, ANPA_Socios_Incrustado::manter( $ext, $ref, self::BASE ) );
	}

	public function test_the_embedded_screen_is_the_same_screen_without_the_admin_around(): void {
		$s = $this->src( self::EMBED );
		$this->assertStringContainsString( "add_filter( 'wp_redirect', array( __CLASS__, 'manter_na_redireccion' ), 20 );", $s );
		$a = $this->fn( self::EMBED, 'activo' );
		$this->assertStringContainsString( "'admin.php' !== (string) \$pagenow", $a );
		$this->assertStringContainsString( 'ANPA_Socios_Incrustado::PATRON_PAGE', $a, 'only the plugin screens' );
		$this->assertStringContainsString( 'ANPA_Socios_Incrustado::manter( $location,', $this->fn( self::EMBED, 'manter_na_redireccion' ) );
		$e = $this->fn( self::EMBED, 'estilos' );
		$this->assertLessThan( strpos( $e, '<style' ), strpos( $e, 'self::activo()' ) );
		foreach ( array( '#wpadminbar', '#adminmenumain', '#wpfooter' ) as $x ) {
			$this->assertStringContainsString( $x, $e, $x );
		}
		$j = $this->fn( self::EMBED, 'script' );
		$this->assertLessThan( strpos( $j, '<script' ), strpos( $j, 'self::activo()' ) );
		$this->assertStringContainsString( "a.target='_blank'", $j, 'other links leave the window' );
		// Nothing in it changes what is allowed: no capability, nonce or handler of its own.
		$this->assertStringNotContainsString( 'admin_post_', $s );
		$this->assertStringNotContainsString( 'update_option', $s );
		$p = $this->src( 'anpa-socios.php' );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-incrustado.php';", $p );
		$this->assertStringContainsString( 'ANPA_Socios_Incrustado_Page::register();', $p );
		$this->assertStringContainsString( 'ANPA_Socios_Incrustado_Page::activo()', $this->fn( self::PAGE, 'abrir_so' ), 'the wizard never opens itself inside the window' );
	}

	public function test_the_floating_window(): void {
		$x = $this->fn( self::PAGE, 'render_xanela' );
		$this->assertStringContainsString( '<dialog class="anpa-asistente-xanela"', $x );
		$this->assertStringContainsString( "aria-labelledby=\"anpa-asistente-xanela-titulo\"", $x );
		$this->assertStringContainsString( "'Pechar e volver ao asistente'", $x );
		$this->assertStringContainsString( "typeof d.showModal!=='function'", $x, 'without <dialog> the link opens a tab' );
		$this->assertStringContainsString( 'sessionStorage', $x, 'the choices of the step are kept' );
		$this->assertStringContainsString( 'el.defaultValue===x[4]', $x, 'a field saved in the window is not overwritten by the draft' );
		$this->assertStringContainsString( "fm.getAttribute('data-volver')", $x, 'reloads the step, never a fresh start' );
		$this->assertStringContainsString( 'self::render_xanela();', $this->fn( self::PAGE, 'render_page' ) );
		$this->assertStringContainsString( "data-volver=\"' . esc_url( self::url( \$paso['id'], \$so ) ) . '\"", $this->fn( self::PAGE, 'render_paso' ) );
		$this->assertStringContainsString( 'self::boton_pantalla( $p[\'onde\'], $p[\'etiqueta\'],', $this->fn( self::PAGE, 'render_resumo' ), 'the summary too' );
	}

	// ── The fields printed in the step ─────────────────────────────────

	/** @return array<string,mixed> */
	private function paso(): array {
		$e = static function ( string $clave, string $tipo, $valor, array $extra ): array {
			return ANPA_Socios_Asistente::con( ANPA_Socios_Asistente::entrada( $clave, 'Asociación', 'Etiqueta ' . $clave, 'Axuda.', $tipo, $valor, null, 'Motivo.', self::BASE . 'admin.php?page=anpa-socios-settings&tab=asociacion' ), $extra );
		};

		return array(
			'id'       => 'asociacion',
			'grupo'    => 'Asociación',
			'modulo'   => '',
			'entradas' => array(
				$e( 'anpa_socios_association_name', 'texto', 'ANPA Vella', array( 'campo' => 'association_name' ) ),
				$e( 'anpa_socios_menu_name', 'texto', '', array( 'campo' => 'menu_name' ) ),
				$e( 'anpa_socios_default_town', 'texto', 'Ventín', array( 'campo' => 'localizacion' ) ),
				$e( 'anpa_socios_require_approval', 'interruptor', true, array( 'campo' => 'x_aplicar', 'aplicar' => array( 'ANPA_Socios_Admin_Settings', 'aplicar_axuste' ) ) ),
				$e( 'outro', 'accion', null, array( 'campo' => 'association_name' ) ),
			),
		);
	}

	public function test_which_entries_print_their_field(): void {
		$p = $this->paso();
		$this->assertSame( 'campo', ANPA_Socios_Asistente::modo( $p['entradas'][0] ) );
		$this->assertSame( 'aplicar', ANPA_Socios_Asistente::modo( $p['entradas'][3] ), 'an entry with `aplicar` keeps its choices' );
		$this->assertSame( array( 'association_name', 'menu_name', 'localizacion' ), ANPA_Socios_Asistente::campos( $p ), 'each field once' );
		$this->assertSame( array( ANPA_Socios_Asistente::DEIXAR ), ANPA_Socios_Asistente::escollas( $p['entradas'][0] ), 'no radio choices for a field' );
		$this->assertNull( ANPA_Socios_Asistente::valor_escollido( $p['entradas'][0], ANPA_Socios_Asistente::RECOMENDADO ) );
		// A malformed `campo` makes the entry invalid.
		$mal = $p['entradas'][0];
		$mal['campo'] = 'Non vale!';
		$this->assertSame( 'campo', ANPA_Socios_Asistente::problema( $mal, self::BASE ) );
		$this->assertSame( array(), ANPA_Socios_Asistente::limpar( array( $mal ), self::BASE ) );
		$this->assertSame( 'association_name', ANPA_Socios_Asistente::limpar( array( $p['entradas'][0] ), self::BASE )[0]['campo'], 'kept by limpar()' );
	}

	public function test_what_changed_in_the_fields(): void {
		$antes   = $this->paso();
		$despois = $antes['entradas'];
		$despois[0]['valor'] = 'ANPA Nova';
		$despois[1]['valor'] = '';
		$despois[2]['valor'] = 'Ventín';
		$despois[3]['valor'] = false;
		$this->assertSame(
			array( array( 'etiqueta' => 'Etiqueta anpa_socios_association_name', 'antes' => 'ANPA Vella', 'despois' => 'ANPA Nova' ) ),
			ANPA_Socios_Asistente::cambios_campos( $antes, $despois ),
			'only the fields that changed (the switch is reported by its own setter)'
		);
		$this->assertSame( array(), ANPA_Socios_Asistente::cambios_campos( $antes, $antes['entradas'] ) );
		$this->assertSame( array(), ANPA_Socios_Asistente::cambios_campos( $antes, array() ) );
	}

	public function test_one_row_per_field_shared_with_the_settings_screen(): void {
		$f = $this->fn( self::SETTINGS, 'fila_campo' );
		foreach ( array( 'master_email', 'association_name', 'menu_name', 'localizacion', 'google_contacts_email', 'instrucions_url', 'landing_page_id', 'email_signature' ) as $c ) {
			$this->assertStringContainsString( "case '" . $c . "':", $f, $c );
			$this->assertStringContainsString( "'" . $c . "' ", $this->src( self::SETTINGS ), 'in CAMPOS: ' . $c );
		}
		$r = $this->fn( self::SETTINGS, 'render_campo' );
		$this->assertLessThan( strpos( $r, 'self::fila_campo( $campo );' ), strpos( $r, 'current_user_can( self::CAP )' ) );
		$g = $this->fn( self::SETTINGS, 'gardar_campos' );
		$this->assertLessThan( strpos( $g, 'self::gardar_axustes(' ), strpos( $g, 'current_user_can( self::CAP )' ), 'defence in depth' );
		$this->assertStringContainsString( 'list( $escritor, $nomes ) = self::CAMPOS[ $campo ];', $g, 'only the names of the printed fields' );
		$this->assertStringContainsString( 'self::gardar_localizacion( $por[\'localizacion\'] )', $g );
		$this->assertStringNotContainsString( 'update_option', $g, 'never a second way of writing an option' );
		$this->assertStringContainsString( "'master_email_invalid'", $this->fn( self::SETTINGS, 'gardar_axustes' ), 'an invalid root email is no longer silent' );
	}

	public function test_the_wizard_prints_and_saves_the_fields(): void {
		$e = $this->fn( self::PAGE, 'render_entrada' );
		$this->assertStringContainsString( "ANPA_Socios_Admin_Settings::render_campo( (string) \$e['campo'] );", $e );
		$this->assertLessThan( strpos( $e, 'render_campo(' ), strpos( $e, 'ANPA_Socios_Admin_Settings::campo_existe(' ) );
		$h = $this->fn( self::PAGE, 'handle_paso' );
		$this->assertLessThan( strpos( $h, 'ANPA_Socios_Admin_Settings::gardar_campos(' ), strpos( $h, "check_admin_referer( self::ACCION . '_' . \$id );" ), 'after the nonce' );
		$this->assertLessThan( strpos( $h, 'ANPA_Socios_Admin_Settings::gardar_campos(' ), strpos( $h, "if ( 'saltar' === \$accion ) {" ), 'skipping never saves' );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::campos( $paso )', $h, 'only the fields of that step' );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::cambios_campos(', $h, 'the summary lists them' );
	}

	// ── The WordPress plugins ──────────────────────────────────────────

	public function test_the_plugin_list_is_well_formed(): void {
		$ids = array();
		foreach ( ANPA_Socios_Asistente::plugins_wp() as $p ) {
			foreach ( array( 'id', 'nome', 'ficheiro', 'alternativas', 'nivel', 'para', 'como', 'buscar', 'axustes' ) as $k ) {
				$this->assertArrayHasKey( $k, $p, $k );
			}
			$this->assertMatchesRegularExpression( '/^[a-z0-9-]+\/[a-z0-9_-]+\.php$/', $p['ficheiro'] );
			$this->assertContains( $p['nivel'], array( ANPA_Socios_Asistente::PLUGIN_NECESARIO, ANPA_Socios_Asistente::PLUGIN_RECOMENDADO ) );
			$this->assertNotEmpty( $p['como'], 'how to install and set it up' );
			$this->assertTrue( '' === $p['axustes'] || 0 === strpos( $p['axustes'], 'admin.php?' ) );
			$ids[] = $p['id'];
		}
		$this->assertSame( $ids, array_values( array_unique( $ids ) ) );
		$this->assertContains( 'smtp', $ids, 'every email of the site depends on it' );
	}

	public function test_the_state_of_a_plugin(): void {
		$this->assertSame( ANPA_Socios_Asistente::PLUGIN_FALTA, ANPA_Socios_Asistente::estado_plugin( false, false, null ) );
		$this->assertSame( ANPA_Socios_Asistente::PLUGIN_FALTA, ANPA_Socios_Asistente::estado_plugin( false, true, true ) );
		$this->assertSame( ANPA_Socios_Asistente::PLUGIN_INACTIVO, ANPA_Socios_Asistente::estado_plugin( true, false, false ) );
		$this->assertSame( ANPA_Socios_Asistente::PLUGIN_SEN_CONFIGURAR, ANPA_Socios_Asistente::estado_plugin( true, true, false ) );
		$this->assertSame( ANPA_Socios_Asistente::PLUGIN_LISTO, ANPA_Socios_Asistente::estado_plugin( true, true, true ) );
		$this->assertSame( ANPA_Socios_Asistente::PLUGIN_LISTO, ANPA_Socios_Asistente::estado_plugin( true, true, null ), 'nothing to tell = ready' );
		$lista = array(
			array( 'id' => 'a', 'nivel' => ANPA_Socios_Asistente::PLUGIN_NECESARIO ),
			array( 'id' => 'b', 'nivel' => ANPA_Socios_Asistente::PLUGIN_RECOMENDADO ),
			array( 'id' => 'c', 'nivel' => ANPA_Socios_Asistente::PLUGIN_NECESARIO ),
		);
		$pend = ANPA_Socios_Asistente::plugins_pendentes( $lista, array( 'a' => ANPA_Socios_Asistente::PLUGIN_SEN_CONFIGURAR, 'b' => ANPA_Socios_Asistente::PLUGIN_FALTA, 'c' => ANPA_Socios_Asistente::PLUGIN_LISTO ) );
		$this->assertSame( array( 'a' ), array_column( $pend, 'id' ), 'only the needed ones not ready' );
		$this->assertSame( array( 'a', 'c' ), array_column( ANPA_Socios_Asistente::plugins_pendentes( $lista, array() ), 'id' ), 'unknown = missing' );
	}

	public function test_the_plugins_step_comes_first_and_guides(): void {
		$p = $this->fn( self::PAGE, 'pasos' );
		$this->assertStringContainsString( 'array_unshift(', $p );
		$this->assertLessThan( strpos( $p, 'array_unshift(' ), strpos( $p, 'return ANPA_Socios_Asistente::filtrar_novas(' ), 'not in «only the new options»' );
		$e = $this->fn( self::PAGE, 'estados_plugins' );
		$this->assertStringContainsString( 'is_plugin_active( $ficheiro )', $e, 'an alternative covers the need' );
		$this->assertStringContainsString( 'get_plugins()', $e );
		$this->assertStringContainsString( "'mail' !== \$mailer", $this->fn( self::PAGE, 'smtp_configurado' ), 'PHP mail() is not a mail service' );
		$r = $this->fn( self::PAGE, 'render_plugins' );
		$this->assertStringContainsString( "current_user_can( 'install_plugins' )", $r );
		$this->assertStringContainsString( "current_user_can( 'activate_plugins' )", $r );
		$this->assertStringContainsString( "wp_nonce_url( add_query_arg( array( 'action' => 'activate', 'plugin' => \$ficheiro ), admin_url( 'plugins.php' ) ), 'activate-plugin_' . \$ficheiro )", $r );
		$this->assertStringContainsString( "'Comprobar de novo'", $r );
		$this->assertStringContainsString( 'self::render_plugins( $so );', $this->fn( self::PAGE, 'render_paso' ) );
		$this->assertStringContainsString( 'self::plugins_pendentes()', $this->fn( self::PAGE, 'render_resumo' ), 'the summary lists the missing ones' );
	}

	// ── Board roles ────────────────────────────────────────────────────

	public function test_the_board_roles_are_in_the_association_step(): void {
		$url = static function ( string $p ): string {
			return self::BASE . ltrim( $p, '/' );
		};
		foreach ( array( false => 'Sen configurar', true => 'Configurado' ) as $hai => $texto ) {
			$cat = ANPA_Socios_Asistente::limpar( ANPA_Socios_Asistente::catalogo_xeral( array( 'xunta_directiva' => (bool) $hai ), $url ), self::BASE );
			$e   = array_values( array_filter( $cat, static function ( $x ) { return 'anpa_socios_xunta_directiva' === $x['clave']; } ) );
			$this->assertCount( 1, $e );
			$e = $e[0];
			$this->assertSame( 'asociacion', $e['paso'] );
			$this->assertSame( 'accion', $e['tipo'] );
			$this->assertSame( 'pantalla', ANPA_Socios_Asistente::modo( $e ), 'a list: the real screen opens in the window' );
			$this->assertSame( self::BASE . 'admin.php?page=anpa-socios-contidos&section=xunta-directiva', $e['onde'] );
			$this->assertTrue( ANPA_Socios_Incrustado::pantalla_do_plugin( $e['onde'], self::BASE ) );
			$this->assertSame( '1.114.0', $e['desde'], 'also shown to sites that already finished the wizard' );
			$this->assertFalse( $e['obrigatorio'] );
			$this->assertSame( $texto, ANPA_Socios_Asistente::texto_valor( $e, $e['valor'] ) );
		}
		$this->assertStringContainsString( "'xunta_directiva'                   => array() !== ANPA_Socios_Xunta_Directiva_Page::cargos()", $this->src( 'includes/class-anpa-socios-modulos.php' ), 'only whether there is a role' );
	}

	public function test_the_board_tab_comes_first(): void {
		$this->assertSame( 'xunta-directiva', array_key_first( ANPA_Socios_Admin_Nav::contidos_sections() ) );
		$this->assertSame( 'xunta-directiva', ANPA_Socios_Admin_Nav::active_contidos_section( '' ), 'the section that opens by default' );
		$this->assertSame( 'transporte', ANPA_Socios_Admin_Nav::active_contidos_section( 'transporte' ) );
	}
}
