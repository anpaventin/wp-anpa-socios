<?php
/**
 * 1.113.0: the setup wizard screen (source assertions; the rules are
 * executed in Test_ANPA_Socios_Asistente): the hidden page, capability and
 * nonce on every action, the same setters as the settings screens, no
 * secret, the notice only on the plugin's screens, the entry points and the
 * «new install» fact recorded at activation.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Asistente_Page extends TestCase {

	const PAGE = 'includes/class-anpa-socios-asistente-page.php';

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

	public function test_a_hidden_page_with_the_menu_kept_open(): void {
		$s = $this->src( self::PAGE );
		$this->assertStringContainsString( "const SLUG = 'anpa-socios-asistente';", $s );
		$m = $this->fn( self::PAGE, 'register_menu' );
		// 1.114.0: hung from options.php (never listed, still reachable); removing
		// it from the plugin menu made WordPress refuse the page.
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Settings::ocultar_do_menu( self::SLUG );', $m );
		$this->assertStringNotContainsString( 'remove_submenu_page(', $m );
		$this->assertStringContainsString( 'self::CAP,', $m );
		$this->assertStringContainsString( "add_filter( 'parent_file', array( __CLASS__, 'menu_pai' ) );", $m );
		$this->assertStringContainsString( "add_filter( 'submenu_file', array( __CLASS__, 'menu_fillo' ) );", $m );
		$this->assertStringContainsString( "\$title = __( 'Asistente de configuración', 'anpa-socios' );", $this->fn( self::PAGE, 'menu_pai' ), 'a proper page title' );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Settings::SETTINGS_SLUG', $this->fn( self::PAGE, 'menu_fillo' ), '«Axustes xerais» highlighted' );
		$this->assertStringContainsString( "const CAP = 'manage_options';", $s );
		$this->assertSame( 'anpa-socios-asistente', ANPA_Socios_Admin_Nav::paxina_slug( 'asistente' ) );
	}

	public function test_every_action_checks_capability_and_nonce(): void {
		$r = $this->fn( self::PAGE, 'register' );
		$this->assertStringContainsString( "add_action( 'admin_post_' . self::ACCION, array( __CLASS__, 'handle_paso' ) );", $r );
		$this->assertStringContainsString( "add_action( 'admin_post_' . self::ACCION_DESCARTAR, array( __CLASS__, 'handle_descartar' ) );", $r );
		$h = $this->fn( self::PAGE, 'handle_paso' );
		$this->assertLessThan( strpos( $h, "check_admin_referer( self::ACCION . '_' . \$id );" ), strpos( $h, 'current_user_can( self::CAP )' ) );
		foreach ( array( 'ANPA_Socios_Modulos::aplicar_entrada(', 'self::gardar_estado(', '$_POST[\'escolla\']' ) as $x ) {
			$this->assertLessThan( strpos( $h, $x ), strpos( $h, 'check_admin_referer(' ), $x . ' after the nonce' );
		}
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::valor_escollido( $e, $raw )', $h, 'the value comes from the catalogue' );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::paso_por_id( $pasos_agora, $id )', $h, 'only the entries of that step' );
		$this->assertStringNotContainsString( 'update_option(', $h, 'never a second way of writing an option' );
		$this->assertStringContainsString( "set_transient( self::TRANSIENT_ERROS . \$uid, \$erros, 5 * MINUTE_IN_SECONDS );", $h, 'texts travel in a per-user transient' );
		$this->assertStringContainsString( "self::volver( self::url( \$seg, \$so, \$msg ) );", $h, 'only ids and message keys in the URL' );
		$d = $this->fn( self::PAGE, 'handle_descartar' );
		$this->assertLessThan( strpos( $d, 'check_admin_referer( self::ACCION_DESCARTAR );' ), strpos( $d, 'current_user_can( self::CAP )' ) );
		$this->assertStringContainsString( '$aviso = self::aviso_actual();', $d, 'the notice is computed, never taken from the request' );
		$this->assertStringContainsString( "ANPA_Socios_Asistente::pantalla_do_plugin( 'admin.php', \$volver )", $d, 'back only to a plugin screen' );
		$u = $this->fn( self::PAGE, 'url' );
		$this->assertStringContainsString( "add_query_arg( \$args, admin_url( 'admin.php' ) )", $u );
		$this->assertStringContainsString( 'wp_die(', $this->fn( self::PAGE, 'render_page' ) );
	}

	public function test_it_saves_through_the_settings_setters(): void {
		$a = $this->fn( 'includes/class-anpa-socios-modulos.php', 'aplicar_entrada' );
		$this->assertStringContainsString( 'self::cambiar( (string) $id, (bool) $valor, $por )', $a, 'a module through the registry switch' );
		$this->assertStringContainsString( "call_user_func( \$e['aplicar'], \$valor, (string) \$e['clave'] )", $a );
		$this->assertStringNotContainsString( 'update_option(', $a );
		$this->assertLessThan( strpos( $a, "'aplicar' !== ANPA_Socios_Asistente::modo( \$e )" ), strpos( $a, 'current_user_can( self::CAP )' ), 'defence in depth' );
		$set = 'includes/class-anpa-socios-admin-settings.php';
		$ap  = $this->fn( $set, 'aplicar_axuste' );
		foreach ( array( 'OPTION_APPROVAL' => 'gardar_aprobacion_socios', 'OPTION_USE_PRERELEASES' => 'gardar_prereleases', 'OPTION_MATRICULA_AUTO' => 'gardar_matricula_auto', 'OPTION_MATRICULA_AUTO_HORAS' => 'gardar_matricula_horas', 'OPTION_MESES_BAIXA' => 'gardar_meses_retencion', 'OPTION_MESES_AUDITORIA' => 'gardar_meses_retencion' ) as $op => $setter ) {
			$this->assertStringContainsString( 'case ANPA_Socios_Config::' . $op . ':', $ap, $op );
			$this->assertStringContainsString( 'self::' . $setter . '(', $ap, $setter );
		}
		$this->assertStringNotContainsString( 'update_option(', $ap );
		$this->assertStringContainsString( 'current_user_can( self::CAP )', $ap );
		// The forms use the very same writers.
		$h = $this->fn( $set, 'gardar_axustes' );
		$this->assertStringContainsString( "self::gardar_aprobacion_socios( ! empty( \$post['require_approval'] ) );", $h );
		$this->assertStringContainsString( "self::gardar_prereleases( ! empty( \$post['use_prereleases'] ) );", $h );
		$this->assertStringContainsString( "self::gardar_matricula_auto( ! empty( \$post['matricula_aprobacion_auto'] ) );", $h );
		$this->assertStringContainsString( "self::gardar_matricula_horas( wp_unslash( \$post['matricula_aprobacion_horas'] ) );", $h );
		$this->assertStringContainsString( 'ANPA_Socios_Config::sanitize_horas( $raw )', $this->fn( $set, 'gardar_matricula_horas' ) );
		$c = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'aplicar_axuste' );
		$this->assertStringContainsString( 'self::numero_axuste( $clave, $valor )', $c, 'the clamp of the form' );
		$this->assertStringContainsString( "'colab_axustes'", $c, 'the audit line of the form' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::limpar_cache();', $c );
	}

	public function test_the_screen_is_plain_accessible_forms(): void {
		$e = $this->fn( self::PAGE, 'render_entrada' );
		$this->assertStringContainsString( '<fieldset class="anpa-asistente-opcion"', $e );
		$this->assertStringContainsString( "'<legend>' . esc_html( (string) \$e['etiqueta'] ) . '</legend>'", $e );
		$this->assertStringContainsString( "<label for=\"' . esc_attr( \$id ) . '\">'", $e, 'real labels' );
		$this->assertStringContainsString( 'checked( 0 === $i, true, false )', $e, '«Deixar como está» (the first choice) is the default' );
		$this->assertStringContainsString( "__( 'Deixar como está', 'anpa-socios' )", $e );
		$this->assertStringContainsString( "__( 'Aplicar o recomendado (%s)', 'anpa-socios' )", $e );
		$this->assertStringContainsString( 'self::boton_pantalla( (string) $e[\'onde\'], (string) $e[\'etiqueta\'],', $e, '1.114.0: the screen, in the floating window' );
		$b = $this->fn( self::PAGE, 'boton_pantalla' );
		$this->assertStringContainsString( 'target="_blank" rel="noopener noreferrer"', $b, 'without JavaScript the screen opens in a new tab' );
		$this->assertStringContainsString( "esc_html__( '(ábrese nunha pestana nova)', 'anpa-socios' )", $b );
		$this->assertStringContainsString( 'ANPA_Socios_Incrustado::engadir( $onde )', $b, 'the window shows the same screen, embedded' );
		$this->assertStringContainsString( "'Agora'", $e );
		$this->assertStringContainsString( "'Recomendado'", $e );
		$p = $this->fn( self::PAGE, 'render_progreso' );
		$this->assertStringContainsString( 'aria-current="step"', $p );
		$s = $this->fn( self::PAGE, 'render_paso' );
		$this->assertStringContainsString( "__( 'Paso %1\$d de %2\$d: %3\$s', 'anpa-socios' )", $s );
		foreach ( array( "'Volver'", "'Gardar e seguir'", "'Saltar este paso'", "wp_nonce_field( self::ACCION . '_' . \$paso['id'] );" ) as $x ) {
			$this->assertStringContainsString( $x, $s, $x );
		}
		$r = $this->fn( self::PAGE, 'render_resumo' );
		$this->assertStringContainsString( "self::url( \$s['id'], \$so )", $r, 'skipped steps keep the mode' );
		$hp = $this->fn( self::PAGE, 'handle_paso' );
		$this->assertStringNotContainsString( "self::volver( self::url( '', \$so ) );", $hp, 'a vanished step is not a fresh start' );
		$v = $this->fn( self::PAGE, 'aviso_actual' );
		$this->assertLessThan( strpos( $v, 'ANPA_Socios_Modulos::pasos_asistente()' ), strpos( $v, "ANPA_SOCIOS_VERSION !== \$estado['version']" ), 'no catalogue when finished at this version' );
		$this->assertStringContainsString( 'null === self::$novas', $v, 'once per request' );
		foreach ( array( "'O que se cambiou'", "'O obrigatorio que aínda falta'", "'Rematar'", "'Abrir onde se configura'", 'ANPA_Socios_Asistente::resumo(' ) as $x ) {
			$this->assertStringContainsString( $x, $r, $x );
		}
		// 1.114.0: JavaScript only for the floating window (render_xanela); the forms work without it.
		$this->assertSame( 1, substr_count( $this->src( self::PAGE ), '<script' ), 'only the floating window' );
		$this->assertStringContainsString( '<script', $this->fn( self::PAGE, 'render_xanela' ) );
		$this->assertStringNotContainsString( 'onsubmit', $this->src( self::PAGE ) );
	}

	public function test_no_secret_is_read_or_shown(): void {
		$s = $this->src( self::PAGE );
		foreach ( array( 'wrapped_secret', 'telegram_bot', 'OPTION_TELEGRAM_TOKEN', 'passphrase', 'telegram_chat_id()' ) as $x ) {
			$this->assertStringNotContainsString( $x, $s, $x );
		}
		$v = $this->fn( 'includes/class-anpa-socios-modulos.php', 'valores_xerais' );
		$this->assertStringContainsString( "'telegram_configurado'              => ANPA_Socios_Telegram_Xunta::configurado(),", $v );
		$this->assertStringNotContainsString( 'telegram_chat_id', $v );
		$this->assertStringContainsString( "'clave_bancaria'                    => ANPA_Socios_Banking_Key::is_configured(),", $v );
	}

	public function test_the_notice_only_on_the_plugin_screens(): void {
		$a = $this->fn( self::PAGE, 'render_aviso' );
		$this->assertLessThan( strpos( $a, 'self::aviso_actual()' ), strpos( $a, 'ANPA_Socios_Asistente::pantalla_do_plugin( (string) $pagenow, $page )' ) );
		$this->assertStringContainsString( 'self::SLUG === $page', $a, 'not on the wizard itself' );
		$this->assertStringContainsString( 'wp_nonce_field( self::ACCION_DESCARTAR );', $a );
		$this->assertStringContainsString( "'Non amosar máis este aviso'", $a );
		$this->assertStringNotContainsString( 'is-dismissible', $a, 'a dismissal that is remembered, not a cross that forgets' );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::SO_NOVAS', $a, 'after an update with new options: review only those' );
		$o = $this->fn( self::PAGE, 'abrir_so' );
		$this->assertStringContainsString( 'ANPA_Socios_Modulos::debe_amosarse_asistente()', $o );
		$this->assertLessThan( strpos( $o, 'wp_safe_redirect( self::url() );' ), strpos( $o, 'self::gardar_estado( ANPA_Socios_Asistente::abrir(' ), 'recorded before the redirect: once' );
		$this->assertStringContainsString( "'GET' !== \$_SERVER['REQUEST_METHOD']", $o );
	}

	public function test_new_install_recorded_before_the_tables_exist(): void {
		$p = $this->src( 'anpa-socios.php' );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-asistente-page.php';", $p );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente_Page::register();', $p );
		$this->assertLessThan(
			strpos( $p, "register_activation_hook( __FILE__, array( 'ANPA_Socios_DB', 'crear_tabelas' ) );" ),
			strpos( $p, "register_activation_hook( __FILE__, array( 'ANPA_Socios_Asistente_Page', 'ao_activar' ) );" ),
			'before the schema version is written'
		);
		$a = $this->fn( self::PAGE, 'ao_activar' );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::instalacion_nova( get_option( ANPA_Socios_DB::VERSION_OPTION, null ), $gardado, $clave, $socios )', $a );
		$this->assertStringContainsString( 'get_option( ANPA_Socios_Banking_Key::OPTION_PUBKEY, null )', $a );
		$this->assertStringContainsString( 'ANPA_Socios_DB::tabela_socios()', $a );
		$this->assertLessThan( strpos( $a, 'update_option(' ), strpos( $a, 'return;' ), 'an existing site: nothing written' );
		$g = $this->fn( self::PAGE, 'gardar_estado' );
		$this->assertLessThan( strpos( $g, 'update_option(' ), strpos( $g, 'return;' ), 'stored only when it changes' );
	}

	public function test_entry_points(): void {
		$set = 'includes/class-anpa-socios-admin-settings.php';
		$this->assertStringContainsString( 'ANPA_Socios_Asistente_Page::render_bloque();', $this->fn( $set, 'render_estado_actualizacions' ) );
		$this->assertStringContainsString( "'Lanzar o asistente'", $this->fn( self::PAGE, 'render_bloque' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente_Page::url()', $this->fn( 'includes/class-anpa-socios-modulos.php', 'render_tab' ) );
		$this->assertStringContainsString( "'Lanzar o asistente'", $this->fn( 'includes/class-anpa-socios-modulos.php', 'render_tab' ) );
		$this->assertStringContainsString( '$map += ANPA_Socios_Asistente_Page::avisos();', $this->src( $set ) );
		$r = $this->fn( $set, 'render_setup_result' );
		$this->assertStringContainsString( 'esc_url( ANPA_Socios_Asistente_Page::url() )', $r, 'after the first-install setup' );
		$this->assertLessThan( strpos( $r, 'ANPA_Socios_Asistente_Page::url()' ), strpos( $r, "'Frase da clave bancaria'" ), 'the phrase is still shown first, once' );
		$d = $this->fn( $set, 'render_docs_page' );
		$this->assertStringContainsString( 'Asistente de configuración: repasa a configuración nun paso por tema', $d );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente_Page::url()', $d );
	}
}
