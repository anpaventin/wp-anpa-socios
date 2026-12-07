<?php
/**
 * 1.112.0 (menu phase 2): the module registry — its pure rules, the core
 * hooks the modules answer, the collaborators module wired by itself (own
 * hourly event, no direct core → module call) and Axustes xerais → Módulos.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-modulos-regras.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-asistente.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-avisos-xunta.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-modulo.php';

final class Test_ANPA_Socios_Modulos extends TestCase {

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

	/** @return array<string,mixed> */
	private function def( array $extra = array() ): array {
		return array_merge(
			array(
				'nome'          => 'Proba',
				'descricion'    => 'Un módulo de proba.',
				'orde'          => 20,
				'opcion_activo' => 'anpa_proba_activo',
				'por_defecto'   => false,
				'recomendado'   => array( 'valor' => false, 'motivo' => 'Porque si.' ),
				'menu'          => array( 'anpa-socios-proba', 'outro-plugin', 'anpa-socios-proba' ),
				'ao_acender'    => 'strlen',
				'axustes'       => 'non_existe_esta_funcion',
			),
			$extra
		);
	}

	// ── Pure rules ────────────────────────────────────────────────────

	public function test_a_definition_is_validated_and_completed(): void {
		$n = ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def() );
		$this->assertIsArray( $n );
		$this->assertSame( 'proba', $n['id'] );
		$this->assertSame( 20, $n['orde'] );
		$this->assertSame( array( 'anpa-socios-proba' ), $n['menu'], 'only plugin slugs, once' );
		$this->assertSame( 'strlen', $n['ao_acender'] );
		$this->assertNull( $n['axustes'], 'not callable = none' );
		$this->assertNull( $n['ao_apagar'] );
		foreach ( ANPA_Socios_Modulos_Regras::CALLABLES as $k ) {
			$this->assertArrayHasKey( $k, $n, $k );
		}
		$this->assertSame( 'id', ANPA_Socios_Modulos_Regras::normalizar( 'Proba!', $this->def() ) );
		$this->assertSame( 'nome', ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def( array( 'nome' => ' ' ) ) ) );
		$this->assertSame( 'descricion', ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def( array( 'descricion' => '' ) ) ) );
		$this->assertSame( 'opcion_activo', ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def( array( 'opcion_activo' => 'blogname' ) ) ), 'never an option outside the plugin' );
		$sempre = ANPA_Socios_Modulos_Regras::normalizar( 'sempre', $this->def( array( 'opcion_activo' => '', 'por_defecto' => false ) ) );
		$this->assertTrue( $sempre['por_defecto'], 'no switch = always on' );
	}

	public function test_modules_are_ordered_by_order_then_id(): void {
		$d = array();
		foreach ( array( 'zeta' => 10, 'beta' => 30, 'alfa' => 10 ) as $id => $orde ) {
			$d[ $id ] = ANPA_Socios_Modulos_Regras::normalizar( $id, $this->def( array( 'orde' => $orde ) ) );
		}
		$this->assertSame( array( 'alfa', 'zeta', 'beta' ), array_keys( ANPA_Socios_Modulos_Regras::ordenar( $d ) ) );
	}

	public function test_state_and_default_of_a_switch(): void {
		$off = ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def() );
		$on  = ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def( array( 'por_defecto' => true ) ) );
		$sem = ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def( array( 'opcion_activo' => '' ) ) );
		$this->assertFalse( ANPA_Socios_Modulos_Regras::activo( $off, null ), 'never saved: the default' );
		$this->assertTrue( ANPA_Socios_Modulos_Regras::activo( $on, null ) );
		$this->assertTrue( ANPA_Socios_Modulos_Regras::activo( $off, '1' ) );
		$this->assertFalse( ANPA_Socios_Modulos_Regras::activo( $on, '0' ) );
		$this->assertTrue( ANPA_Socios_Modulos_Regras::activo( $sem, '0' ), 'no switch: always on' );
		$this->assertSame( 'apagado', ANPA_Socios_Modulos_Regras::estado( $off, false ) );
		$this->assertSame( 'activo', ANPA_Socios_Modulos_Regras::estado( $off, true ) );
		$this->assertSame( 'sempre', ANPA_Socios_Modulos_Regras::estado( $sem, true ) );
	}

	public function test_whether_a_switch_may_change(): void {
		$d   = ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def() );
		$sem = ANPA_Socios_Modulos_Regras::normalizar( 'proba', $this->def( array( 'opcion_activo' => '' ) ) );
		$this->assertSame( 'xa', ANPA_Socios_Modulos_Regras::cambio( $d, true, true ) );
		$this->assertSame( 'xa', ANPA_Socios_Modulos_Regras::cambio( $d, false, false, 'Non' ) );
		$this->assertSame( 'cambiar', ANPA_Socios_Modulos_Regras::cambio( $d, false, true, 'ignorado ao acender' ) );
		$this->assertSame( 'cambiar', ANPA_Socios_Modulos_Regras::cambio( $d, true, false, true ) );
		$this->assertSame( 'Hai comercios esperando.', ANPA_Socios_Modulos_Regras::cambio( $d, true, false, ' Hai comercios esperando. ' ) );
		$this->assertNotSame( 'cambiar', ANPA_Socios_Modulos_Regras::cambio( $d, true, false, false ), 'anything but true refuses' );
		$frase = 'O interruptor de Extraescolares chega nunha versión seguinte.';
		$this->assertSame( $frase, ANPA_Socios_Modulos_Regras::cambio( $sem, true, false, $frase ) );
		$this->assertSame( $frase, ANPA_Socios_Modulos_Regras::cambio( $sem, true, true, $frase ), 'no switch: never changes' );
		$this->assertNotSame( 'cambiar', ANPA_Socios_Modulos_Regras::cambio( $sem, true, false, true ) );
	}

	public function test_exactly_one_hourly_event_while_on(): void {
		$crons = array(
			100 => array( 'anpa_colab_cada_hora' => array( 'a' => array() ), 'outro' => array( 'b' => array() ) ),
			200 => array( 'anpa_colab_cada_hora' => array( 'c' => array() ) ),
			'version' => 2,
		);
		$this->assertSame( 2, ANPA_Socios_Modulos_Regras::eventos( $crons, 'anpa_colab_cada_hora' ) );
		$this->assertSame( 1, ANPA_Socios_Modulos_Regras::eventos( $crons, 'outro' ) );
		$this->assertSame( 0, ANPA_Socios_Modulos_Regras::eventos( 'lixo', 'outro' ) );
		$this->assertSame( 'programar', ANPA_Socios_Modulos_Regras::accion_cron( true, 0 ) );
		$this->assertSame( 'nada', ANPA_Socios_Modulos_Regras::accion_cron( true, 1 ) );
		$this->assertSame( 'reprogramar', ANPA_Socios_Modulos_Regras::accion_cron( true, 2 ), 'a double scheduling is undone' );
		$this->assertSame( 'quitar', ANPA_Socios_Modulos_Regras::accion_cron( false, 1 ) );
		$this->assertSame( 'nada', ANPA_Socios_Modulos_Regras::accion_cron( false, 0 ) );
	}

	// ── Pure libs stay pure; the filters are applied by their callers ─

	public function test_notices_catalogue_takes_module_entries_and_keeps_the_core(): void {
		$core = ANPA_Socios_Avisos_Xunta::catalogo();
		$out  = ANPA_Socios_Avisos_Xunta::con_modulos(
			array(
				'alta_socio' => array( 'grupo' => 'informacion', 'titulo' => 'Inxectado', 'por_defecto' => array() ),
				'novo'       => array( 'grupo' => 'aprobacions', 'titulo' => 'Novo aviso', 'por_defecto' => array( 'correo' => 1 ) ),
				'sen_titulo' => array( 'grupo' => 'aprobacions', 'titulo' => '', 'por_defecto' => array() ),
				'mal_grupo'  => array( 'grupo' => 'outro', 'titulo' => 'X', 'por_defecto' => array() ),
				'Maiúscula'  => array( 'grupo' => 'aprobacions', 'titulo' => 'X', 'por_defecto' => array() ),
			)
		);
		$this->assertSame( $core['alta_socio'], $out['alta_socio'], 'a core notice cannot be replaced' );
		$this->assertSame( array( 'correo' => true, 'telegram' => false ), $out['novo']['por_defecto'] );
		$this->assertSame( array_merge( array_keys( $core ), array( 'novo' ) ), array_keys( $out ) );
		$this->assertSame( $core, ANPA_Socios_Avisos_Xunta::con_modulos( null ), 'what the test stub of apply_filters returns' );
		// Saving the table while a module is off keeps the module's channels.
		$gardado = array( 'colab_oferta' => array( 'correo' => false, 'telegram' => true ), 'alta_socio' => array( 'correo' => true, 'telegram' => true ) );
		$novo    = ANPA_Socios_Avisos_Xunta::desde_formulario( array( 'alta_socio' => array( 'correo' => '1' ) ) );
		$todo    = ANPA_Socios_Avisos_Xunta::conservar( $gardado, $novo );
		$this->assertSame( array( 'correo' => false, 'telegram' => true ), $todo['colab_oferta'] );
		$this->assertSame( array( 'correo' => true, 'telegram' => false ), $todo['alta_socio'], 'the form wins for what was on the page' );
		$this->assertSame( $novo, ANPA_Socios_Avisos_Xunta::conservar( 'x', $novo ) );
		$this->assertStringNotContainsString( 'apply_filters', $this->src( 'includes/lib/class-anpa-socios-avisos-xunta.php' ) );
		$this->assertStringNotContainsString( 'colab', strtolower( $this->src( 'includes/lib/class-anpa-socios-avisos-xunta.php' ) ), 'no module in the core list' );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_avisos_xunta_catalogo', \$core )", $this->src( 'includes/class-anpa-socios-config.php' ) );
	}

	public function test_audit_labels_of_the_modules_come_from_the_filter(): void {
		$extra = ANPA_Socios_Auditoria::etiquetas_extra( array( 'colab_axustes' => 'Axustes gardados', 'Mal' => 'x', 'baleira' => ' ', 7 => 'x' ) );
		$this->assertSame( array( 'colab_axustes' => 'Axustes gardados' ), $extra );
		$this->assertSame( array(), ANPA_Socios_Auditoria::etiquetas_extra( null ) );
		$this->assertSame( 'Axustes gardados', ANPA_Socios_Auditoria::etiqueta( 'colab_axustes', 'colaboradores', $extra ) );
		$this->assertSame( 'Colab axustes', ANPA_Socios_Auditoria::etiqueta( 'colab_axustes' ), 'module off: the readable code' );
		$this->assertSame( 'Baixa rexeitada', ANPA_Socios_Auditoria::etiqueta( 'baixa_reject', '', array( 'baixa_reject' => 'Outra' ) ), 'the core wins' );
		$this->assertSame( 'Módulo activado', ANPA_Socios_Auditoria::etiqueta( 'modulo_activado', 'modulo' ) );
		$this->assertSame( 'Módulo', ANPA_Socios_Auditoria::tipo_label( 'modulo' ) );
		// The module's labels are not repeated in the core list.
		foreach ( array_keys( ANPA_Socios_Colab_Modulo::ETIQUETAS_AUDITORIA ) as $k ) {
			$this->assertArrayNotHasKey( $k, ANPA_Socios_Auditoria::ACCIONS, $k );
			$this->assertLessThanOrEqual( 40, strlen( $k ), 'fits the audit column' );
		}
		$this->assertStringNotContainsString( 'apply_filters', $this->src( 'includes/lib/class-anpa-socios-auditoria.php' ) );
		$r = $this->src( 'includes/class-anpa-socios-admin-reports-handler.php' );
		$this->assertStringContainsString( "ANPA_Socios_Auditoria::etiquetas_extra( apply_filters( 'anpa_socios_auditoria_etiquetas', array() ) )", $r );
		$this->assertStringContainsString( "ANPA_Socios_Auditoria::etiqueta( (string) \$r['accion'], \$tipo, \$extra ),", $r );
	}

	public function test_no_cache_pages_of_the_modules_come_from_the_filter(): void {
		$this->assertNotContains( 'anpa_colaboradores_caixa', ANPA_Socios_Non_Cachear::SHORTCODES );
		$todos = ANPA_Socios_Non_Cachear::con_modulos( array_merge( ANPA_Socios_Non_Cachear::SHORTCODES, ANPA_Socios_Colab_Modulo::SEN_CACHE, array( 'Mal tag', 3 ) ) );
		$this->assertSame( array_merge( ANPA_Socios_Non_Cachear::SHORTCODES, ANPA_Socios_Colab_Modulo::SEN_CACHE ), $todos );
		$this->assertSame( ANPA_Socios_Non_Cachear::SHORTCODES, ANPA_Socios_Non_Cachear::con_modulos( null ) );
		$this->assertTrue( ANPA_Socios_Non_Cachear::contido_vivo( '[anpa_colaboradores_caixa]', $todos ) );
		$this->assertFalse( ANPA_Socios_Non_Cachear::contido_vivo( '[anpa_colaboradores_caixa]' ), 'module off: cacheable (it prints nothing)' );
		$this->assertStringContainsString( 'self::contido_vivo( (string) $post->post_content, self::shortcodes() )', $this->src( 'includes/lib/class-anpa-socios-non-cachear.php' ) );
	}

	public function test_help_sections_of_the_modules_go_after_their_base_section(): void {
		$this->assertArrayNotHasKey( 'colaboradores', ANPA_Socios_Admin_Nav::docs_sections() );
		$i = ANPA_Socios_Admin_Nav::docs_indice(
			array(
				'colaboradores' => array( 'titulo' => 'Rede', 'despois' => 'extraescolares' ),
				'outro'         => array( 'titulo' => 'Outro', 'despois' => 'non-existe' ),
			)
		);
		$k = array_keys( $i );
		$this->assertSame( 'colaboradores', $k[ array_search( 'extraescolares', $k, true ) + 1 ] );
		$this->assertSame( 'outro', end( $k ), 'an unknown base section: at the end' );
		$this->assertSame( 'checklist-admins', ANPA_Socios_Admin_Nav::docs_despois( 'x' ) );
		$this->assertSame( array_keys( ANPA_Socios_Admin_Nav::docs_sections() ), array_keys( ANPA_Socios_Admin_Nav::docs_indice( array() ) ) );
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_axuda_seccions', array() )", $s );
		$this->assertStringNotContainsString( 'id="colaboradores"', $s, 'the section moved to the module' );
		$this->assertStringContainsString( "self::render_axuda_modulos( \$modulos, 'extraescolares' );", $s );
		$this->assertStringContainsString( 'Axustes xerais → Módulos:', $s, 'the help explains the tab' );
		$this->assertStringContainsString( "'despois' => 'extraescolares',", $this->src( 'includes/class-anpa-socios-colab-modulo.php' ) );
		$this->assertStringContainsString( "\$h3( __( 'Carné e comprobación no comercio', 'anpa-socios' ) );", $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'render_axuda' ) );
	}

	// ── No direct core → module calls ─────────────────────────────────

	public function test_the_core_never_names_a_module_class(): void {
		$raiz  = dirname( __DIR__ );
		$files = array( $raiz . '/anpa-socios.php', $raiz . '/uninstall.php' );
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $raiz . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $f ) {
			if ( $f->isFile() && 'php' === $f->getExtension() ) {
				$files[] = $f->getPathname();
			}
		}
		$fora = array();
		foreach ( $files as $f ) {
			$b = basename( $f );
			// The module's own files, and the backup/wipe that names the tables directly (phase 0).
			if ( 0 === strpos( $b, 'class-anpa-socios-colab' ) || 'class-anpa-socios-backup.php' === $b ) {
				continue;
			}
			if ( false !== strpos( (string) file_get_contents( $f ), 'ANPA_Socios_Colab_' ) ) {
				$fora[] = $b;
			}
		}
		$this->assertSame( array(), $fora, 'core files calling the collaborators module' );
		$this->assertStringNotContainsString( 'ANPA_Socios_Admin_Trimestres_Handler', $this->src( 'includes/class-anpa-socios-colab-publicacion.php' ), 'the members list comes from the core' );
		$this->assertStringContainsString( 'return ANPA_Socios_DB::emails_socios_activos();', $this->fn( 'includes/class-anpa-socios-admin-trimestres-handler.php', 'socios_activos_emails' ) );
	}

	public function test_the_core_hooks_exist_with_their_names(): void {
		$this->assertStringContainsString( "do_action( 'anpa_socios_antes_eliminar_familia', (int) \$context['familia_id'] );", $this->src( 'includes/class-anpa-socios-admin-eliminar-handler.php' ) );
		$this->assertStringContainsString( "do_action( 'anpa_socios_curso_notificado', \$curso );", $this->fn( 'includes/class-anpa-socios-admin-trimestres-handler.php', 'aviso_comezo_curso' ) );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_area_seccions', array() )", $this->src( 'includes/class-anpa-socios-area-page.php' ) );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_paxinas_sen_cache', self::SHORTCODES )", $this->src( 'includes/lib/class-anpa-socios-non-cachear.php' ) );
		$m = $this->src( 'includes/class-anpa-socios-modulos.php' );
		$this->assertStringContainsString( "do_action( 'anpa_socios_modulo_cambiado', \$id, \$on );", $m );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_asistente_pasos', \$pasos )", $m );
		$this->assertStringContainsString( "const HOOK_REXISTRAR = 'anpa_socios_modulos_rexistrar';", $m );
		// The module answers every one of them.
		$mod = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		foreach ( array( 'anpa_socios_avisos_xunta_catalogo', 'anpa_socios_auditoria_etiquetas', 'anpa_socios_axuda_seccions', 'anpa_socios_paxinas_sen_cache', 'anpa_socios_area_seccions' ) as $f ) {
			$this->assertStringContainsString( "add_filter( '" . $f . "',", $mod, $f );
		}
		foreach ( array( 'anpa_socios_antes_eliminar_familia', 'anpa_socios_curso_notificado', 'anpa_socios_modulo_cambiado', 'anpa_socios_desactivar_plugin', 'anpa_socios_activar_plugin' ) as $a ) {
			$this->assertStringContainsString( "add_action( '" . $a . "',", $mod, $a );
		}
		$this->assertStringContainsString( "add_action( 'anpa_socios_modulos_rexistrar', array( 'ANPA_Socios_Colab_Modulo', 'rexistrar' ) );", $mod );
		$this->assertStringContainsString( "add_action( 'anpa_socios_modulos_rexistrar', array( 'ANPA_Socios_Extraescolares_Modulo', 'rexistrar' ) );", $this->src( 'includes/class-anpa-socios-extraescolares-modulo.php' ) );
		// Each filter answer checks the state at call time (a switch in the same request counts).
		foreach ( array( 'avisos_xunta_catalogo', 'paxinas_sen_cache', 'axuda_seccions', 'area_seccions' ) as $f ) {
			$this->assertStringContainsString( 'self::activo()', $this->fn( 'includes/class-anpa-socios-colab-modulo.php', $f ), $f );
		}
		// The audit labels are the exception: they only name what already
		// happened, so the log of a module that was turned off stays readable.
		$this->assertStringNotContainsString( 'self::activo()', $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'auditoria_etiquetas' ) );
		// After a switch the event follows the stored state, and the wiring
		// version is recorded only when the event is as it must be.
		$this->assertStringContainsString( 'self::asegurar_cron();', $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'ao_cambiar' ) );
		$act = $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'actualizar' );
		$this->assertStringContainsString( 'self::esquema_ao_dia();', $act );
		$this->assertStringContainsString( 'if ( ( self::activo() ? 1 : 0 ) === $n ) {', $act );
		// The registry checks the switch really was stored before recording it.
		$this->assertStringContainsString( "if ( ( \$on ? '1' : '0' ) !== (string) get_option( \$opcion, '' ) ) {", $this->src( 'includes/class-anpa-socios-modulos.php' ) );
	}

	public function test_main_file_loads_the_registry_and_lets_modules_register(): void {
		$p = $this->src( 'anpa-socios.php' );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-modulos.php';", $p );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-modulos-regras.php';", $p );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-asistente.php';", $p );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-extraescolares-modulo.php';", $p );
		$this->assertStringContainsString( 'ANPA_Socios_Modulos::iniciar();', $p );
		$this->assertStringContainsString( "register_deactivation_hook( __FILE__, array( 'ANPA_Socios_Modulos', 'ao_desactivar_plugin' ) );", $p );
		$this->assertStringContainsString( "register_activation_hook( __FILE__, array( 'ANPA_Socios_Modulos', 'ao_activar_plugin' ) );", $p );
		$this->assertLessThan( strpos( $p, 'ANPA_Socios_Modulos::iniciar();' ), strpos( $p, "class-anpa-socios-colab-modulo.php'" ), 'files first, then the registration' );
		// 1.130.0: version bump.
		$this->assertStringContainsString( "define( 'ANPA_SOCIOS_VERSION', '1.132.0' );", $p );
		$this->assertStringContainsString( ' * Version: 1.132.0', $p );
	}

	// ── The collaborators module boots itself ─────────────────────────

	public function test_own_hourly_event_scheduled_once_and_removed_when_off(): void {
		$f = 'includes/class-anpa-socios-colab-modulo.php';
		$this->assertStringContainsString( "const CRON_HOOK = 'anpa_colab_cada_hora';", $this->src( $f ) );
		$c = $this->fn( $f, 'cada_hora' );
		$this->assertLessThan( strpos( $c, 'aprobar_vencidas' ), strpos( $c, 'if ( ! self::activo() ) {' ) );
		$this->assertLessThan( strpos( $c, 'ANPA_Socios_Colab_Publicacion::executar_se_toca();' ), strpos( $c, 'ANPA_Socios_Colab_Service::aprobar_vencidas();' ), 'approvals first, then the publication' );
		$p = $this->fn( $f, 'programar' );
		$this->assertStringContainsString( 'ANPA_Socios_Modulos_Regras::eventos( function_exists( \'_get_cron_array\' ) ? _get_cron_array() : array(), self::CRON_HOOK )', $p );
		$this->assertStringContainsString( "if ( 'reprogramar' === \$a ) {\n\t\t\twp_clear_scheduled_hook( self::CRON_HOOK );", $p );
		$this->assertSame( 1, substr_count( $this->src( $f ), 'wp_schedule_event(' ), 'one place schedules it' );
		$this->assertStringContainsString( 'self::desprogramar();', $this->fn( $f, 'ao_apagar' ) );
		$this->assertStringContainsString( 'self::programar();', $this->fn( $f, 'ao_acender' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::instalar();', $this->fn( $f, 'ao_acender' ) );
		$this->assertStringContainsString( 'wp_clear_scheduled_hook( self::CRON_HOOK );', $this->fn( $f, 'desprogramar' ) );
		// After an update (even with no admin visit), once: the version gate on init.
		$u = $this->fn( $f, 'actualizar' );
		$this->assertStringContainsString( 'self::asegurar_cron();', $u );
		$this->assertStringContainsString( 'update_option( self::OPTION_VERSION, self::VERSION, true );', $u );
		$this->assertStringContainsString( "add_action( 'init', array( __CLASS__, 'actualizar' ) );", $this->src( $f ) );
		// The extracurricular hourly hook no longer carries the module.
		$main = $this->src( 'anpa-socios.php' );
		$this->assertStringNotContainsString( 'aprobar_vencidas', $main );
		$this->assertStringNotContainsString( 'executar_se_toca', $main );
		// The wipe clears it too (the module comes back off).
		$this->assertStringContainsString( "wp_clear_scheduled_hook( 'anpa_colab_cada_hora' );", $this->src( 'includes/class-anpa-socios-backup.php' ) );
	}

	public function test_retention_runs_daily_from_the_core_while_off(): void {
		$f = 'includes/class-anpa-socios-colab-modulo.php';
		$this->assertStringContainsString( "add_action( ANPA_Socios_Retencion_Service::CRON_HOOK, array( __CLASS__, 'retencion_diaria' ), 20 );", $this->src( $f ) );
		$r = $this->fn( $f, 'retencion_diaria' );
		$this->assertStringContainsString( "if ( self::activo() ) {\n\t\t\treturn;", $r, 'on: the hourly event does it' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::limpar_caducados();', $r );
		$this->assertStringContainsString( "const CRON_HOOK = 'anpa_socios_retencion_diaria';", $this->src( 'includes/class-anpa-socios-retencion-service.php' ) );
	}

	public function test_module_off_hides_its_menu_and_its_pages_are_neutral(): void {
		$r = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'register_menu' );
		$this->assertLessThan( strpos( $r, 'add_submenu_page(' ), strpos( $r, 'if ( ! ANPA_Socios_Colab_DB::activo() ) {' ) );
		$m = $this->src( 'includes/class-anpa-socios-modulos.php' );
		$this->assertStringContainsString( 'Este módulo está apagado. Pódese activar en Axustes xerais → Módulos.', $m );
		$this->assertStringContainsString( 'Esta sección non está dispoñible agora.', $m );
		$this->assertStringContainsString( "add_action( 'admin_menu', array( __CLASS__, 'paxinas_apagadas' ), self::MENU_PRIORITY );", $m );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Settings::ocultar_do_menu( $slug );', $this->fn( 'includes/class-anpa-socios-modulos.php', 'paxinas_apagadas' ), 'out of the menu, still reachable (1.114.0)' );
		$this->assertStringNotContainsString( 'remove_submenu_page(', $this->fn( 'includes/class-anpa-socios-modulos.php', 'paxinas_apagadas' ) );
		$page = $this->src( 'includes/class-anpa-socios-colab-page.php' );
		$this->assertSame( 2, substr_count( $page, 'return ANPA_Socios_Modulos::aviso_publico();' ), 'the public list and «Quero colaborar»' );
		foreach ( array( 'render_acceso', 'render_caixa' ) as $f ) {
			$this->assertStringContainsString( "if ( ! ANPA_Socios_Colab_DB::activo() ) {\n\t\t\treturn '';", $this->fn( 'includes/class-anpa-socios-colab-page.php', $f ), $f . ' is private: nothing' );
		}
		$this->assertStringContainsString( "if ( ! ANPA_Socios_Colab_DB::activo() ) {\n\t\t\treturn;", $this->fn( 'includes/class-anpa-socios-colab-rest.php', 'register_routes' ), 'no route while off' );
	}

	public function test_the_switch_left_the_module_settings(): void {
		$h = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'handle_axustes' );
		$this->assertStringNotContainsString( "\$_POST['activo']", $h );
		$this->assertStringNotContainsString( 'OPTION_ACTIVO', $h );
		$this->assertStringContainsString( "'colab_axustes' );", $h );
		$v = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'render_vista_axustes' );
		$this->assertStringNotContainsString( 'name="activo"', $v );
		$this->assertStringContainsString( 'ANPA_Socios_Modulos::url_modulos()', $v );
		$this->assertStringContainsString( 'Axustes xerais → Módulos', $v );
		$this->assertStringContainsString( "'opcion_activo' => ANPA_Socios_Colab_DB::OPTION_ACTIVO,", $this->src( 'includes/class-anpa-socios-colab-modulo.php' ) );
		$this->assertStringContainsString( "const OPTION_ACTIVO = 'anpa_colab_activo';", $this->src( 'includes/class-anpa-socios-colab-db.php' ), 'the option name of existing sites' );
	}

	public function test_modules_tab_switch_needs_capability_and_nonce(): void {
		$h = $this->fn( 'includes/class-anpa-socios-modulos.php', 'handle_cambiar' );
		$this->assertLessThan( strpos( $h, 'check_admin_referer( self::ACCION . \'_\' . $id );' ), strpos( $h, 'current_user_can( self::CAP )' ) );
		$this->assertLessThan( strpos( $h, 'self::cambiar(' ), strpos( $h, 'check_admin_referer(' ) );
		$this->assertStringContainsString( "array( 'anpa_msg' => \$msg )", $h, 'only a message key and the id in the URL' );
		$t = $this->fn( 'includes/class-anpa-socios-modulos.php', 'render_tarxeta' );
		$this->assertStringContainsString( "wp_nonce_field( self::ACCION . '_' . \$id );", $t );
		$this->assertStringContainsString( "'Sempre activo'", $t );
		$this->assertStringContainsString( "'Apagado'", $t );
		$this->assertStringContainsString( "'Activo'", $t );
		$c = $this->fn( 'includes/class-anpa-socios-modulos.php', 'cambiar' );
		$this->assertLessThan( strpos( $c, "update_option( \$opcion, '1', false );" ), strpos( $c, "call_user_func( \$def['ao_acender'] );" ), 'on: set up first' );
		$this->assertLessThan( strpos( $c, "call_user_func( \$def['ao_apagar'] );" ), strpos( $c, "update_option( \$opcion, '0', false );" ), 'off: stored first' );
		$this->assertStringContainsString( "'modulo_activado' : 'modulo_apagado'", $c );
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringContainsString( "case 'modulos':\n\t\t\t\t// 1.112.0: the switches of the modules, in one place.\n\t\t\t\tANPA_Socios_Modulos::render_tab();", $s );
		$this->assertStringContainsString( '$map += ANPA_Socios_Modulos::avisos();', $s );
	}

	public function test_extraescolares_has_its_switch_default_on(): void {
		require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-extraescolares-modulo.php';
		$e = $this->src( 'includes/class-anpa-socios-extraescolares-modulo.php' );
		$this->assertStringContainsString( "'opcion_activo' => self::OPTION_ACTIVO,", $e );
		$this->assertStringContainsString( "'menu'          => array( self::SLUG ),", $e );
		$this->assertStringContainsString( "const SLUG = 'anpa-socios-extraescolares';", $e );
	}

	public function test_the_members_card_comes_from_the_module(): void {
		$a = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$this->assertStringNotContainsString( 'data-panel-carne-section', $a );
		// 1.127.0: the card has its own tab; the page prints the module's html once, inside it.
		$this->assertStringContainsString( "echo \$seccions_modulos['carne']['html'];", $a );
		$this->assertStringContainsString( 'self::atributos_modulos( $seccions_modulos )', $a );
		$m = $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'area_seccions' );
		foreach ( array( 'data-carne-url', 'data-carne-ofertas-url', 'data-carne-renovar-url', 'data-carne-correo-url' ) as $k ) {
			$this->assertStringContainsString( "'" . $k . "'", $m, $k );
		}
		// 1.130.0 (T8): the QR generator and colab.css are no longer enqueued with the page: the module hands
		// their versioned URLs over as data-lazy-carne-* and area.js loads them when the card opens.
		$this->assertStringContainsString( "'data-lazy-carne-js'", $m );
		$this->assertStringContainsString( "ANPA_Socios_Assets::url_diferida( 'assets/js/vendor/qrcode-generator.js' )", $m );
		$this->assertStringContainsString( "ANPA_Socios_Assets::url_diferida( 'assets/css/colab.css' )", $m );
		$this->assertStringNotContainsString( 'ANPA_Socios_Colab_Page::enqueue_style()', $m );
		$this->assertStringContainsString( 'data-panel-carne-section', $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'html_carne' ) );
	}

	public function test_wipe_and_uninstall_list_the_new_options(): void {
		$b = $this->src( 'includes/class-anpa-socios-backup.php' );
		foreach ( array( "'anpa_socios_asistente',", "'anpa_colab_curso_notificado',", "'anpa_colab_modulo_version'," ) as $o ) {
			$this->assertStringContainsString( $o, $b, $o );
		}
		$u = $this->src( 'uninstall.php' );
		$this->assertStringContainsString( 'anpa_socios_asistente', $u );
		$this->assertStringContainsString( "0 === strpos( \$hook, 'anpa' )", $u, 'the module event goes with the anpa* sweep' );
	}
}
