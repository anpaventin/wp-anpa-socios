<?php
/**
 * 1.112.0 (menu phase 2): the ground of the setup wizard — the shape of
 * every settings catalogue entry (core, Colaboradores, Extraescolares), the
 * grouping into steps and the rule that decides when to offer it.
 *
 * 1.113.0: the rules of the wizard screen — the order of the steps, «new
 * options since», which entries apply in place and their choices, the stored
 * state, the «show by itself» rule, the notice and the summary (executed).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-asistente.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-curso.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-modulo.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-extraescolares-modulo.php';

final class Test_ANPA_Socios_Asistente extends TestCase {

	const BASE = 'https://exemplo.test/wp-admin/';

	/** @return callable */
	private function url(): callable {
		return static function ( string $p ): string {
			return self::BASE . ltrim( $p, '/' );
		};
	}

	/** @return array<string,array<int,array<string,mixed>>> */
	private function catalogos( bool $colab_activo = false ): array {
		return array(
			'xeral'          => ANPA_Socios_Asistente::catalogo_xeral(
				array(
					'association_name'                  => 'ANPA Proba',
					'master_email'                      => 'xunta@exemplo.test',
					'landing_page_url'                  => '',
					'require_approval'                  => true,
					'clave_bancaria'                    => false,
					'meses_retencion_baixa'             => 9,
					'meses_retencion_baixa_defecto'     => 9,
					'meses_retencion_auditoria'         => 12,
					'meses_retencion_auditoria_defecto' => 12,
					'use_prereleases'                   => false,
				),
				$this->url()
			),
			'colaboradores'  => ANPA_Socios_Colab_Modulo::catalogo( array( 'activo' => $colab_activo, 'horas' => 24, 'difusion' => 'desactivada' ), $this->url() ),
			'extraescolares' => ANPA_Socios_Extraescolares_Modulo::catalogo( array( 'modo' => 'todo_curso', 'horas_defecto' => 24 ), $this->url() ),
		);
	}

	/** @return array<int,array<string,mixed>> */
	private function modulos( bool $colab_activo = false ): array {
		$c = $this->catalogos( $colab_activo );
		return array(
			array( 'id' => 'extraescolares', 'nome' => 'Extraescolares', 'activo' => true, 'opcion_activo' => '', 'entradas' => $c['extraescolares'] ),
			array( 'id' => 'colaboradores', 'nome' => 'Colaboradores', 'activo' => $colab_activo, 'opcion_activo' => 'anpa_colab_activo', 'entradas' => $c['colaboradores'] ),
		);
	}

	/** @return array<int,array<string,mixed>> */
	private function pasos( bool $colab_activo = false ): array {
		return ANPA_Socios_Asistente::pasos( $this->catalogos( $colab_activo )['xeral'], $this->modulos( $colab_activo ) );
	}

	/** @return array<string,mixed> */
	private function por( array $cat, string $clave ): array {
		foreach ( $cat as $e ) {
			if ( $clave === $e['clave'] ) {
				return $e;
			}
		}
		$this->fail( $clave );
	}

	/** @return array<string,mixed> */
	private function entrada( array $extra = array() ): array {
		return array_merge( ANPA_Socios_Asistente::entrada( 'anpa_x', 'G', 'E', 'A.', 'interruptor', false, true, 'M.', self::BASE . 'admin.php?page=anpa-socios-settings' ), $extra );
	}

	public function test_every_entry_has_the_stable_shape(): void {
		foreach ( $this->catalogos() as $nome => $cat ) {
			$this->assertNotEmpty( $cat, $nome );
			$claves = array();
			foreach ( $cat as $e ) {
				$quen = $nome . ':' . ( $e['clave'] ?? '?' );
				$this->assertSame( '', ANPA_Socios_Asistente::problema( $e, self::BASE ), $quen );
				foreach ( ANPA_Socios_Asistente::CLAVES as $k ) {
					$this->assertArrayHasKey( $k, $e, $quen . ' ' . $k );
				}
				$this->assertNotSame( '', trim( $e['etiqueta'] ), $quen );
				$this->assertNotSame( '', trim( $e['axuda'] ), $quen );
				$this->assertNotSame( '', trim( $e['motivo'] ), $quen . ': recommended or not, say why / what to weigh' );
				$this->assertNotSame( '', trim( $e['grupo'] ), $quen );
				$this->assertContains( $e['tipo'], ANPA_Socios_Asistente::TIPOS, $quen );
				$this->assertIsBool( $e['obrigatorio'], $quen );
				$this->assertStringStartsWith( self::BASE . 'admin.php?page=anpa-socios', $e['onde'], $quen . ': a screen of this plugin' );
				// 1.113.0: every entry of that day is the baseline of «new options since»;
				// 1.114.0 added the board roles; 1.118.0 the address, the NIF and the registry entry;
				// 1.120.0 the contact phone.
				$desde = array(
					'xeral:anpa_socios_xunta_directiva'       => '1.114.0',
					'xeral:anpa_socios_contact_email'        => '1.118.0',
					'xeral:anpa_socios_contact_phone'        => '1.120.0',
					'xeral:anpa_socios_association_address'  => '1.118.0',
					'xeral:anpa_socios_association_nif'      => '1.118.0',
					'xeral:anpa_socios_association_registry' => '1.118.0',
				);
				$this->assertSame( $desde[ $quen ] ?? ANPA_Socios_Asistente::DESDE_BASE, $e['desde'], $quen );
				$this->assertSame( '1.113.0', ANPA_Socios_Asistente::DESDE_BASE );
				if ( 'seleccion' === $e['tipo'] ) {
					$this->assertArrayHasKey( 'opcions', $e, $quen );
					if ( null !== $e['recomendado'] ) {
						$this->assertArrayHasKey( $e['recomendado'], $e['opcions'], $quen . ': the recommendation is an option' );
					}
				}
				foreach ( array_diff( array_keys( $e ), ANPA_Socios_Asistente::CLAVES ) as $extra ) {
					$this->assertContains( $extra, ANPA_Socios_Asistente::OPCIONAIS, $quen . ' ' . $extra );
				}
				$this->assertArrayNotHasKey( $e['clave'], $claves, $quen . ' twice' );
				$claves[ $e['clave'] ] = true;
				// One plain sentence: short and ending with a full stop.
				$this->assertLessThanOrEqual( 200, mb_strlen( $e['axuda'] ), $quen );
				$this->assertStringEndsWith( '.', $e['axuda'], $quen );
			}
			$this->assertSame( $cat, ANPA_Socios_Asistente::limpar( $cat, self::BASE ), $nome . ': nothing is dropped' );
		}
		// Every core entry says its step.
		foreach ( $this->catalogos()['xeral'] as $e ) {
			$this->assertContains( $e['paso'] ?? '', ANPA_Socios_Asistente::PASOS_XERAIS, $e['clave'] );
		}
	}

	public function test_the_catalogues_cover_the_settings_of_today(): void {
		$c = $this->catalogos();
		$claves = static function ( array $cat ): array {
			return array_column( $cat, 'clave' );
		};
		foreach ( array( 'anpa_socios_association_name', 'anpa_socios_master_email', 'anpa_socios_landing_page_id', 'anpa_socios_require_approval', 'anpa_socios_avisos_xunta_canles', 'anpa_socios_telegram_chat_id', 'clave_bancaria', 'anpa_socios_meses_retencion_baixa', 'anpa_socios_meses_retencion_auditoria', 'copia_seguridade', 'anpa_socios_use_prereleases' ) as $k ) {
			$this->assertContains( $k, $claves( $c['xeral'] ), $k );
		}
		foreach ( array( 'anpa_colab_activo', 'anpa_colab_horas_aprobacion', 'anpa_colab_caixa_horas', 'anpa_colab_consultas_meses', 'colab_acordo', 'anpa_colab_adhesion_aberta', 'anpa_colab_msg_rexeitamento', 'anpa_colab_pub_modo', 'anpa_colab_curso_correo' ) as $k ) {
			$this->assertContains( $k, $claves( $c['colaboradores'] ), $k );
		}
		foreach ( array( 'anpa_socios_modo_inscricion', 'anpa_socios_matricula_aprobacion_auto', 'anpa_socios_matricula_aprobacion_auto_horas', 'anpa_socios_comedor_email', 'anpa_socios_extraescolares_url', 'anpa_socios_data_inicio_actividades', 'anpa_socios_data_remate_actividades' ) as $k ) {
			$this->assertContains( $k, $claves( $c['extraescolares'] ), $k );
		}
		// Mandatory: what the plugin cannot work without.
		$obrig = array();
		foreach ( $c as $cat ) {
			foreach ( $cat as $e ) {
				if ( $e['obrigatorio'] ) {
					$obrig[] = $e['clave'];
				}
			}
		}
		sort( $obrig );
		$this->assertSame( array( 'anpa_socios_association_name', 'anpa_socios_landing_page_id', 'anpa_socios_master_email', 'clave_bancaria' ), $obrig );
		// The module switch is the module's, in the «Módulos» step, edited in the Módulos tab.
		$sw = $c['colaboradores'][0];
		$this->assertSame( 'anpa_colab_activo', $sw['clave'] );
		$this->assertSame( ANPA_Socios_Asistente::GRUPO_MODULOS, $sw['grupo'] );
		$this->assertSame( self::BASE . 'admin.php?page=anpa-socios-settings&tab=modulos', $sw['onde'] );
		$this->assertFalse( $sw['recomendado'], 'conservative: off until there are shops' );
		$this->assertFalse( $this->por( $c['xeral'], 'anpa_socios_use_prereleases' )['recomendado'] );
		$this->assertTrue( $this->por( $c['xeral'], 'anpa_socios_require_approval' )['recomendado'] );
		$this->assertFalse( $this->por( $c['extraescolares'], 'anpa_socios_matricula_aprobacion_auto' )['recomendado'], 'the junta decides while it can' );
		$this->assertSame( 24, $this->por( $c['colaboradores'], 'anpa_colab_horas_aprobacion' )['recomendado'] );
		$this->assertNull( $this->por( $c['colaboradores'], 'anpa_colab_pub_modo' )['recomendado'], 'no clear recommendation' );
		// 1.113.0: Telegram is only «configured / not configured» (never the token nor the chat).
		$this->assertSame( 'accion', $this->por( $c['xeral'], 'anpa_socios_telegram_chat_id' )['tipo'] );
	}

	public function test_invalid_entries_are_dropped(): void {
		$bo  = ANPA_Socios_Asistente::entrada( 'anpa_x', 'G', 'E', 'A.', 'texto', '', null, 'M.', self::BASE . 'admin.php?page=anpa-socios-settings' );
		$this->assertSame( '', ANPA_Socios_Asistente::problema( $bo, self::BASE ) );
		$mal = array(
			'onde fóra' => array_merge( $bo, array( 'onde' => 'https://outro.test/wp-admin/admin.php?page=anpa-socios-settings' ) ),
			'outro plugin' => array_merge( $bo, array( 'onde' => self::BASE . 'admin.php?page=woocommerce' ) ),
			'tipo'      => array_merge( $bo, array( 'tipo' => 'cor' ) ),
			'etiqueta'  => array_merge( $bo, array( 'etiqueta' => ' ' ) ),
			'motivo'    => array_merge( $bo, array( 'motivo' => '' ) ),
			'clave'     => array_merge( $bo, array( 'clave' => 'Clave Mala' ) ),
			'obrig'     => array_merge( $bo, array( 'obrigatorio' => 1 ) ),
			// 1.113.0.
			'desde'         => array_merge( $bo, array( 'desde' => 'mañá' ) ),
			'paso'          => array_merge( $bo, array( 'paso' => 'Paso Malo' ) ),
			'aplicar fóra'  => array_merge( $bo, array( 'aplicar' => array( 'WP_Filesystem', 'delete' ) ) ),
			'aplicar texto' => array_merge( $bo, array( 'aplicar' => 'update_option' ) ),
			'aplicar 3'     => array_merge( $bo, array( 'aplicar' => array( 'ANPA_Socios_X', 'y', 'z' ) ) ),
		);
		$falta = $bo;
		unset( $falta['valor'] );
		$mal['sen valor'] = $falta;
		$sen_desde = $bo;
		unset( $sen_desde['desde'] );
		$mal['sen desde'] = $sen_desde;
		foreach ( $mal as $k => $e ) {
			$this->assertNotSame( '', ANPA_Socios_Asistente::problema( $e, self::BASE ), $k );
		}
		$this->assertSame( array( $bo ), ANPA_Socios_Asistente::limpar( array_merge( array( $bo, $bo ), array_values( $mal ), array( 'lixo' ) ), self::BASE ) );
		$con = ANPA_Socios_Asistente::con( $bo, array( 'aplicar' => array( 'ANPA_Socios_Admin_Settings', 'aplicar_axuste' ), 'paso' => 'socios', 'lixo' => 1 ) );
		$this->assertArrayNotHasKey( 'lixo', $con );
		$this->assertEquals( array( $con ), ANPA_Socios_Asistente::limpar( array( $con ), self::BASE ), 'the optional keys are kept' );
		$this->assertTrue( ANPA_Socios_Asistente::aplicar_valido( 'modulo' ) );
	}

	public function test_steps_count_the_mandatory_entries_still_unset(): void {
		$cat   = $this->catalogos()['xeral'];
		$pasos = ANPA_Socios_Asistente::agrupar( $cat );
		// 1.113.0: «Recibir versións de proba» belongs to «Seguridade e copias» (one step per theme).
		$this->assertSame( array( 'Asociación', 'Socios', 'Correos e avisos', 'Seguridade e copias' ), array_column( $pasos, 'grupo' ) );
		$this->assertSame( array( 0, 1, 0, 1 ), array_column( $pasos, 'pendentes' ), 'the members page and the banking key' );
		$this->assertSame( array( 'anpa_socios_landing_page_id', 'clave_bancaria' ), ANPA_Socios_Asistente::pendentes( $cat ) );
		foreach ( $pasos as $p ) {
			$this->assertSame( '', $p['modulo'] );
		}
		$this->assertSame( 'colaboradores', ANPA_Socios_Asistente::agrupar( $this->catalogos()['colaboradores'], 'colaboradores' )[0]['modulo'] );
		$this->assertTrue( ANPA_Socios_Asistente::baleiro( '  ' ) );
		$this->assertTrue( ANPA_Socios_Asistente::baleiro( false ) );
		$this->assertFalse( ANPA_Socios_Asistente::baleiro( 0 ), 'zero is a value (e.g. hours)' );
	}

	// ── 1.113.0: the steps ────────────────────────────────────────────

	public function test_one_step_per_theme_then_modules_then_each_module_that_is_on(): void {
		$off = $this->pasos( false );
		$this->assertSame( array( 'asociacion', 'socios', 'correos', 'seguridade', 'modulos', 'modulo_extraescolares' ), array_column( $off, 'id' ) );
		$this->assertSame( array( 'Asociación', 'Socios', 'Correos e avisos', 'Seguridade e copias', 'Módulos', 'Extraescolares' ), array_column( $off, 'grupo' ) );
		$this->assertSame( array( '', '', '', '', '', 'extraescolares' ), array_column( $off, 'modulo' ) );
		$this->assertSame( array( 'anpa_colab_activo' ), array_column( $off[4]['entradas'], 'clave' ), 'the switch is there while the module is off' );
		$on = $this->pasos( true );
		$this->assertSame( array( 'asociacion', 'socios', 'correos', 'seguridade', 'modulos', 'modulo_extraescolares', 'modulo_colaboradores' ), array_column( $on, 'id' ) );
		$colab = $on[6];
		$this->assertNotContains( 'anpa_colab_activo', array_column( $colab['entradas'], 'clave' ), 'the switch only in Módulos' );
		$this->assertSame( array( 'Colaboradores', 'Colaboradores: captación', 'Colaboradores: difusión e correos' ), array_values( array_unique( array_column( $colab['entradas'], 'grupo' ) ) ), 'one step, its groups as sub-headings' );
		$this->assertSame( array( 0, 1, 0, 1, 0, 0, 0 ), array_column( $on, 'pendentes' ) );
		// A core entry without a known step still shows, in a last core step.
		$xeral   = $this->catalogos()['xeral'];
		$xeral[] = ANPA_Socios_Asistente::entrada( 'anpa_novo', 'Outra cousa', 'E', 'A.', 'texto', '', null, 'M.', self::BASE . 'admin.php?page=anpa-socios-settings' );
		$ids     = array_column( ANPA_Socios_Asistente::pasos( $xeral, array() ), 'id' );
		$this->assertSame( array( 'asociacion', 'socios', 'correos', 'seguridade', 'outros' ), $ids );
		$this->assertSame( array(), ANPA_Socios_Asistente::pasos( array(), array( array( 'id' => 'Mal Id', 'activo' => true, 'entradas' => $xeral ) ) ), 'an invalid module is ignored' );
	}

	public function test_where_a_step_is_and_what_comes_next(): void {
		$p = $this->pasos( false );
		$this->assertSame( array( 'id' => 'asociacion', 'indice' => 1, 'total' => 6, 'anterior' => '', 'seguinte' => 'socios' ), ANPA_Socios_Asistente::posicion( $p, '' ), 'a fresh start: step 1' );
		$this->assertSame( array( 'id' => 'correos', 'indice' => 3, 'total' => 6, 'anterior' => 'socios', 'seguinte' => 'seguridade' ), ANPA_Socios_Asistente::posicion( $p, 'correos' ) );
		$this->assertSame( 'fin', ANPA_Socios_Asistente::posicion( $p, 'modulo_extraescolares' )['seguinte'] );
		$this->assertSame( 'asociacion', ANPA_Socios_Asistente::posicion( $p, 'non_existe' )['id'] );
		$this->assertSame( 0, ANPA_Socios_Asistente::posicion( array(), 'x' )['total'] );
		$this->assertSame( 'fin', ANPA_Socios_Asistente::posicion( array(), 'x' )['seguinte'] );
		$this->assertSame( 'Socios', ANPA_Socios_Asistente::paso_por_id( $p, 'socios' )['grupo'] );
		$this->assertNull( ANPA_Socios_Asistente::paso_por_id( $p, 'fin' ) );
	}

	public function test_new_options_since_the_last_time(): void {
		$p     = $this->pasos( false );
		$nova  = ANPA_Socios_Asistente::entrada( 'anpa_socios_nova', 'Socios', 'Nova', 'A.', 'interruptor', false, true, 'M.', self::BASE . 'admin.php?page=anpa-socios-settings', false, '1.114.0' );
		$p[1]['entradas'][] = $nova;
		$todas = ANPA_Socios_Asistente::entradas( $p );
		$this->assertSame( array( 'anpa_socios_contact_email', 'anpa_socios_contact_phone', 'anpa_socios_association_address', 'anpa_socios_association_nif', 'anpa_socios_association_registry', 'anpa_socios_xunta_directiva', 'anpa_socios_nova' ), array_column( ANPA_Socios_Asistente::novas( $todas, '1.113.0' ), 'clave' ) );
		// 1.118.0: a site that last finished the wizard on 1.114.0 is offered the three new fields.
		$this->assertSame( array( 'anpa_socios_contact_email', 'anpa_socios_contact_phone', 'anpa_socios_association_address', 'anpa_socios_association_nif', 'anpa_socios_association_registry' ), array_column( ANPA_Socios_Asistente::novas( $todas, '1.114.0' ), 'clave' ) );
		// 1.120.0: a site that last finished on 1.118.0 is offered only the contact phone.
		$this->assertSame( array( 'anpa_socios_contact_phone' ), array_column( ANPA_Socios_Asistente::novas( $todas, '1.118.0' ), 'clave' ) );
		$this->assertSame( array(), ANPA_Socios_Asistente::novas( $todas, '1.120.0' ) );
		$this->assertCount( count( $todas ), ANPA_Socios_Asistente::novas( $todas, '' ), 'never finished: everything' );
		$this->assertCount( count( $todas ), ANPA_Socios_Asistente::novas( $todas, 'lixo' ) );
		$this->assertSame( array(), ANPA_Socios_Asistente::novas( $todas, '1.200.0' ) );
		$so = ANPA_Socios_Asistente::filtrar_novas( $p, '1.113.0' );
		$this->assertSame( array( 'asociacion', 'socios' ), array_column( $so, 'id' ), 'only the steps that have a new option' );
		$this->assertSame( array( 'anpa_socios_contact_email', 'anpa_socios_contact_phone', 'anpa_socios_association_address', 'anpa_socios_association_nif', 'anpa_socios_association_registry', 'anpa_socios_xunta_directiva' ), array_column( $so[0]['entradas'], 'clave' ), '1.114.0: the board roles; 1.118.0: address, NIF, registry; 1.120.0: phone' );
		$this->assertSame( array( 'anpa_socios_nova' ), array_column( $so[1]['entradas'], 'clave' ) );
		$this->assertSame( 0, $so[1]['pendentes'] );
	}

	public function test_which_entries_apply_in_place(): void {
		$en_sitio = array();
		foreach ( $this->catalogos( true ) as $nome => $cat ) {
			foreach ( $cat as $e ) {
				if ( 'aplicar' === ANPA_Socios_Asistente::modo( $e ) ) {
					$en_sitio[] = $e['clave'];
					$this->assertContains( $e['tipo'], array( 'interruptor', 'numero' ), $e['clave'] . ': only simple switches and numbers' );
					$this->assertNotNull( $e['recomendado'], $e['clave'] . ': applied in place = a clear recommendation' );
					$this->assertFalse( $e['obrigatorio'], $e['clave'] );
				}
			}
		}
		sort( $en_sitio );
		$this->assertSame(
			array(
				'anpa_colab_activo',
				'anpa_colab_caixa_horas',
				'anpa_colab_consultas_meses',
				'anpa_colab_horas_aprobacion',
				'anpa_socios_matricula_aprobacion_auto',
				'anpa_socios_matricula_aprobacion_auto_horas',
				'anpa_socios_meses_retencion_auditoria',
				'anpa_socios_meses_retencion_baixa',
				'anpa_socios_require_approval',
				'anpa_socios_use_prereleases',
			),
			$en_sitio
		);
		// Never in place: a secret, a file, several fields or a decision with consequences.
		$c = $this->catalogos( true );
		foreach ( array( 'clave_bancaria', 'copia_seguridade', 'anpa_socios_telegram_chat_id', 'anpa_socios_avisos_xunta_canles' ) as $k ) {
			$this->assertSame( 'pantalla', ANPA_Socios_Asistente::modo( $this->por( $c['xeral'], $k ) ), $k );
		}
		// 1.114.0: the simple fields of the general steps are printed in the step (their form's own row).
		$campos = array();
		foreach ( $c['xeral'] as $e ) {
			if ( 'campo' === ANPA_Socios_Asistente::modo( $e ) ) {
				$campos[ $e['clave'] ] = $e['campo'];
			}
		}
		$this->assertSame(
			array(
				'anpa_socios_association_name'      => 'association_name',
				'anpa_socios_master_email'          => 'master_email',
				'anpa_socios_contact_email'         => 'contact_email',
				'anpa_socios_contact_phone'         => 'contact_phone',
				'anpa_socios_association_address'   => 'association_address',
				'anpa_socios_association_nif'       => 'association_nif',
				'anpa_socios_association_registry'  => 'association_registry',
				'anpa_socios_menu_name'             => 'menu_name',
				'anpa_socios_default_town'          => 'localizacion',
				'anpa_socios_landing_page_id'       => 'landing_page_id',
				'anpa_socios_google_contacts_email' => 'google_contacts_email',
				'anpa_socios_instrucions_url'       => 'instrucions_url',
				'anpa_socios_email_signature'       => 'email_signature',
			),
			$campos
		);
		foreach ( array( 'colab_acordo', 'anpa_colab_adhesion_aberta', 'anpa_colab_pub_modo', 'anpa_colab_curso_correo' ) as $k ) {
			$this->assertSame( 'pantalla', ANPA_Socios_Asistente::modo( $this->por( $c['colaboradores'], $k ) ), $k );
		}
		$this->assertSame( 'pantalla', ANPA_Socios_Asistente::modo( $this->por( $c['extraescolares'], 'anpa_socios_modo_inscricion' ) ), 'changes the enrolment windows' );
		$this->assertSame( 'modulo', $this->por( $c['colaboradores'], 'anpa_colab_activo' )['aplicar'] );
		$this->assertSame( array( 'ANPA_Socios_Colab_Admin', 'aplicar_axuste' ), $this->por( $c['colaboradores'], 'anpa_colab_caixa_horas' )['aplicar'] );
		$this->assertSame( array( 'ANPA_Socios_Admin_Settings', 'aplicar_axuste' ), $this->por( $c['xeral'], 'anpa_socios_require_approval' )['aplicar'] );
		$this->assertSame( array( 'ANPA_Socios_Admin_Settings', 'aplicar_axuste' ), $this->por( $c['extraescolares'], 'anpa_socios_matricula_aprobacion_auto_horas' )['aplicar'] );
	}

	public function test_the_choices_of_an_entry(): void {
		$d = ANPA_Socios_Asistente::DEIXAR;
		$r = ANPA_Socios_Asistente::RECOMENDADO;
		$apl = array( 'aplicar' => array( 'ANPA_Socios_Admin_Settings', 'aplicar_axuste' ) );
		$this->assertSame( array( $d, $r ), ANPA_Socios_Asistente::escollas( $this->entrada( $apl ) ), 'leave first' );
		$this->assertSame( array( $d ), ANPA_Socios_Asistente::escollas( $this->entrada( array_merge( $apl, array( 'valor' => true ) ) ) ), 'already as recommended' );
		$this->assertSame( array( $d ), ANPA_Socios_Asistente::escollas( $this->entrada() ), 'no setter: only open the screen' );
		$this->assertSame( array( $d ), ANPA_Socios_Asistente::escollas( $this->entrada( array_merge( $apl, array( 'recomendado' => null ) ) ) ) );
		$num = $this->entrada( array_merge( $apl, array( 'tipo' => 'numero', 'valor' => '24', 'recomendado' => 24 ) ) );
		$this->assertSame( array( $d ), ANPA_Socios_Asistente::escollas( $num ), '«24» is 24' );
		// A module switch carries its target: «activar» while off, «apagar» while on.
		$mod = $this->entrada( array( 'aplicar' => 'modulo', 'valor' => false, 'recomendado' => false ) );
		$this->assertSame( array( $d, 'activar' ), ANPA_Socios_Asistente::escollas( $mod ) );
		$this->assertTrue( ANPA_Socios_Asistente::valor_escollido( $mod, 'activar' ) );
		$this->assertNull( ANPA_Socios_Asistente::valor_escollido( $mod, 'recomendado' ), 'a module is never «apply the recommended»' );
		$mod_on = array_merge( $mod, array( 'valor' => true ) );
		$this->assertSame( array( $d, 'apagar' ), ANPA_Socios_Asistente::escollas( $mod_on ) );
		$this->assertFalse( ANPA_Socios_Asistente::valor_escollido( $mod_on, 'apagar' ) );
		// Stale page: rendered off («activar»), switched on in another tab before the POST.
		$this->assertNull( ANPA_Socios_Asistente::valor_escollido( $mod_on, 'activar' ), 'a stale «activar» never turns it off' );
		// Stale page: rendered on («apagar»), switched off elsewhere.
		$this->assertNull( ANPA_Socios_Asistente::valor_escollido( $mod, 'apagar' ), 'a stale «apagar» does nothing' );
		// The value comes from the catalogue; anything not offered changes nothing.
		$e = $this->entrada( $apl );
		$this->assertTrue( ANPA_Socios_Asistente::valor_escollido( $e, 'recomendado' ) );
		$this->assertNull( ANPA_Socios_Asistente::valor_escollido( $e, 'deixar' ) );
		$this->assertNull( ANPA_Socios_Asistente::valor_escollido( $e, 'activar' ), 'not offered' );
		$this->assertNull( ANPA_Socios_Asistente::valor_escollido( $e, array( 'recomendado' ) ) );
		$this->assertNull( ANPA_Socios_Asistente::valor_escollido( $this->entrada(), 'recomendado' ), 'no setter' );
	}

	public function test_the_module_switch_never_recommends_turning_off(): void {
		$sw = $this->catalogos( true )['colaboradores'][0];
		$on = ANPA_Socios_Asistente::interruptor( $sw, true );
		$this->assertNull( $on['recomendado'], 'on: no recommendation' );
		$this->assertStringStartsWith( 'Xa está activado.', $on['motivo'] );
		$this->assertSame( array( 'deixar', 'apagar' ), ANPA_Socios_Asistente::escollas( $on ) );
		$bloq = ANPA_Socios_Asistente::interruptor( $sw, 'Hai comercios esperando.' );
		$this->assertSame( 'Hai comercios esperando.', $bloq['motivo'], 'the reason, as the Módulos card' );
		$this->assertSame( 'pantalla', ANPA_Socios_Asistente::modo( $bloq ) );
		$this->assertSame( array( 'deixar' ), ANPA_Socios_Asistente::escollas( $bloq ), 'no «Apagar»' );
		$off = $this->catalogos( false )['colaboradores'][0];
		$this->assertSame( $off, ANPA_Socios_Asistente::interruptor( $off, true ), 'off: the registry advice as it is' );
		$this->assertSame( array( 'deixar', 'activar' ), ANPA_Socios_Asistente::escollas( $off ) );
		// Through pasos(): the module's fact travels with the module.
		$m = $this->modulos( true );
		$m[1]['pode_apagarse'] = 'Hai comercios esperando.';
		$p = ANPA_Socios_Asistente::paso_por_id( ANPA_Socios_Asistente::pasos( $this->catalogos( true )['xeral'], $m ), 'modulos' );
		$this->assertSame( 'Hai comercios esperando.', $p['entradas'][0]['motivo'] );
		$this->assertNull( ANPA_Socios_Asistente::paso_por_id( $this->pasos( true ), 'modulos' )['entradas'][0]['recomendado'] );
		$this->assertFalse( ANPA_Socios_Asistente::paso_por_id( $this->pasos( false ), 'modulos' )['entradas'][0]['recomendado'], 'off: unchanged' );
	}

	public function test_values_as_the_junta_reads_them(): void {
		$sw = $this->entrada();
		$this->assertSame( 'Activado', ANPA_Socios_Asistente::texto_valor( $sw, true ) );
		$this->assertSame( 'Desactivado', ANPA_Socios_Asistente::texto_valor( $sw, false ) );
		$this->assertSame( 'Apagado', ANPA_Socios_Asistente::texto_valor( $this->entrada( array( 'aplicar' => 'modulo' ) ), false ) );
		$ac = $this->entrada( array( 'tipo' => 'accion' ) );
		$this->assertSame( 'Configurado', ANPA_Socios_Asistente::texto_valor( $ac, true ) );
		$this->assertSame( 'Sen configurar', ANPA_Socios_Asistente::texto_valor( $ac, false ) );
		$this->assertSame( '—', ANPA_Socios_Asistente::texto_valor( $ac, null ) );
		$this->assertSame( '', ANPA_Socios_Asistente::texto_recomendado( $ac ), 'an action: only the reason' );
		$this->assertSame( '12', ANPA_Socios_Asistente::texto_valor( $this->entrada( array( 'tipo' => 'numero' ) ), '12' ) );
		$sel = $this->por( $this->catalogos()['extraescolares'], 'anpa_socios_modo_inscricion' );
		$this->assertSame( 'Inscricións abertas todo o curso', ANPA_Socios_Asistente::texto_valor( $sel, 'todo_curso' ) );
		$tx = $this->entrada( array( 'tipo' => 'texto' ) );
		$this->assertSame( '(baleiro)', ANPA_Socios_Asistente::texto_valor( $tx, ' ' ) );
		$this->assertSame( 'Ola mundo', ANPA_Socios_Asistente::texto_valor( $tx, "<strong>Ola</strong>\n mundo" ) );
		$longo = ANPA_Socios_Asistente::texto_valor( $tx, str_repeat( 'á', 200 ) );
		$this->assertSame( 80, mb_strlen( $longo ) );
		$this->assertStringEndsWith( '…', $longo );
		$this->assertSame( '', ANPA_Socios_Asistente::texto_recomendado( $this->entrada( array( 'recomendado' => null ) ) ) );
		$this->assertSame( 'Activado', ANPA_Socios_Asistente::texto_recomendado( $sw ) );
	}

	// ── 1.113.0: state and when to offer it ───────────────────────────

	public function test_stored_state(): void {
		$baleiro = array( 'feito' => false, 'version' => '', 'saltados' => array(), 'nova' => false, 'aberto' => false, 'descartado' => '' );
		$this->assertSame( $baleiro, ANPA_Socios_Asistente::estado( 'lixo' ) );
		$this->assertSame(
			array( 'feito' => true, 'version' => '1.113.0', 'saltados' => array( 'seguridade' ), 'nova' => false, 'aberto' => true, 'descartado' => 'novas:1.114.0' ),
			ANPA_Socios_Asistente::estado( array( 'feito' => 1, 'version' => '1.113.0', 'saltados' => array( 'seguridade', 'seguridade', 'Mala clave', 3 ), 'nova' => 1, 'aberto' => 1, 'descartado' => 'novas:1.114.0' ) )
		);
		$this->assertFalse( ANPA_Socios_Asistente::estado( array( 'nova' => '1' ) )['nova'], 'only a stored true' );
		$this->assertSame( '', ANPA_Socios_Asistente::estado( array( 'descartado' => '<script>' ) )['descartado'] );
		$this->assertSame( 'anpa_socios_asistente', ANPA_Socios_Asistente::OPCION );
		// Transitions.
		$s = ANPA_Socios_Asistente::saltar( array(), 'socios' );
		$this->assertSame( array( 'socios' ), $s['saltados'] );
		$this->assertSame( array( 'socios' ), ANPA_Socios_Asistente::saltar( $s, 'socios' )['saltados'], 'once' );
		$this->assertSame( array(), ANPA_Socios_Asistente::gardado( $s, 'socios' )['saltados'] );
		$this->assertTrue( ANPA_Socios_Asistente::abrir( array() )['aberto'] );
		$r = ANPA_Socios_Asistente::rematar( array( 'saltados' => array( 'socios' ), 'descartado' => 'revisar', 'nova' => true ), '1.113.0' );
		$this->assertSame( array( 'feito' => true, 'version' => '1.113.0', 'saltados' => array( 'socios' ), 'nova' => true, 'aberto' => true, 'descartado' => '' ), $r );
		$this->assertSame( 'revisar', ANPA_Socios_Asistente::descartar( array(), 'revisar' )['descartado'] );
	}

	public function test_a_new_install_is_a_stored_fact(): void {
		$this->assertTrue( ANPA_Socios_Asistente::instalacion_nova( null, null, false, false ), 'no schema, nothing stored' );
		$this->assertTrue( ANPA_Socios_Asistente::instalacion_nova( false, false, false, false ) );
		$this->assertFalse( ANPA_Socios_Asistente::instalacion_nova( '1.51.0', null, false, false ), 'any earlier version' );
		$this->assertFalse( ANPA_Socios_Asistente::instalacion_nova( '0.1.0', null, false, false ) );
		$this->assertFalse( ANPA_Socios_Asistente::instalacion_nova( null, array( 'feito' => false ), false, false ), 'something already stored' );
		$this->assertFalse( ANPA_Socios_Asistente::instalacion_nova( null, null, true, false ), 'a banking key already exists (half-done install)' );
		$this->assertFalse( ANPA_Socios_Asistente::instalacion_nova( null, null, false, true ), 'members already there (legacy tables)' );
	}

	public function test_it_opens_by_itself_only_on_a_new_install(): void {
		$nova = array( 'nova' => true );
		$this->assertTrue( ANPA_Socios_Asistente::debe_amosarse( $nova, true ), 'new install, banking key done' );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( $nova, false ), 'the banking key setup comes first' );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( array_merge( $nova, array( 'aberto' => true ) ), true ), 'once' );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( array_merge( $nova, array( 'feito' => true ) ), true ) );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( array(), true ), 'an existing site: never by itself' );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( array(), false ), '«no banking key» is not a new install' );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( array( 'nova' => 'si' ), true ) );
	}

	public function test_the_discreet_notice(): void {
		$nova = array( ANPA_Socios_Asistente::entrada( 'anpa_n', 'G', 'E', 'A.', 'texto', '', null, 'M.', self::BASE . 'admin.php?page=anpa-socios-settings', false, '1.114.0' ) );
		$this->assertSame( '', ANPA_Socios_Asistente::aviso( array(), false, array() ), 'not before the banking key setup' );
		$this->assertSame( 'revisar', ANPA_Socios_Asistente::aviso( array(), true, array() ), 'an existing site after the update' );
		$this->assertSame( '', ANPA_Socios_Asistente::aviso( array( 'descartado' => 'revisar' ), true, array() ), 'dismissed is remembered' );
		$feito = array( 'feito' => true, 'version' => '1.113.0' );
		$this->assertSame( '', ANPA_Socios_Asistente::aviso( $feito, true, array() ), 'finished, nothing new' );
		$this->assertSame( 'novas:1.114.0', ANPA_Socios_Asistente::aviso( $feito, true, $nova ), 'an update with new options' );
		$this->assertSame( '', ANPA_Socios_Asistente::aviso( array_merge( $feito, array( 'descartado' => 'novas:1.114.0' ) ), true, $nova ) );
		$nova[] = array_merge( $nova[0], array( 'clave' => 'anpa_m', 'desde' => '1.115.0' ) );
		$this->assertSame( 'novas:1.115.0', ANPA_Socios_Asistente::aviso( array_merge( $feito, array( 'descartado' => 'novas:1.114.0' ) ), true, $nova ), 'a later update asks again' );
		// Only on the plugin's own screens.
		$this->assertTrue( ANPA_Socios_Asistente::pantalla_do_plugin( 'admin.php', 'anpa-socios-settings' ) );
		$this->assertTrue( ANPA_Socios_Asistente::pantalla_do_plugin( 'admin.php', 'anpa-socios-colab' ) );
		$this->assertFalse( ANPA_Socios_Asistente::pantalla_do_plugin( 'admin.php', 'woocommerce' ) );
		$this->assertFalse( ANPA_Socios_Asistente::pantalla_do_plugin( 'admin.php', 'anpa-socios-settings"><script>' ) );
		$this->assertFalse( ANPA_Socios_Asistente::pantalla_do_plugin( 'index.php', '' ), 'not the dashboard' );
		$this->assertFalse( ANPA_Socios_Asistente::pantalla_do_plugin( 'plugins.php', 'anpa-socios-settings' ) );
	}

	public function test_the_summary(): void {
		$p = $this->pasos( false );
		$r = ANPA_Socios_Asistente::resumo( $p, array( array( 'etiqueta' => 'Aprobación', 'antes' => 'Desactivado', 'despois' => 'Activado' ), 'lixo', array( 'etiqueta' => 1 ) ), array( 'seguridade', 'non_existe' ) );
		$this->assertSame( array( array( 'etiqueta' => 'Aprobación', 'antes' => 'Desactivado', 'despois' => 'Activado' ) ), $r['cambios'] );
		$this->assertSame( array( array( 'id' => 'seguridade', 'grupo' => 'Seguridade e copias' ) ), $r['saltados'] );
		$this->assertSame( array( 'anpa_socios_landing_page_id', 'clave_bancaria' ), array_column( $r['pendentes'], 'clave' ) );
		$this->assertSame( self::BASE . 'admin.php?page=anpa-socios-settings&tab=seguranza', $r['pendentes'][1]['onde'], 'with where it is set' );
		$this->assertSame( array(), ANPA_Socios_Asistente::resumo( array(), null, array() )['cambios'] );
	}

	public function test_the_registry_builds_the_steps_for_a_screen(): void {
		$m = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-modulos.php' );
		$i = strpos( $m, 'public static function pasos_asistente(): array {' );
		$p = substr( $m, (int) $i, (int) strpos( $m, "\n\t}\n", (int) $i ) - (int) $i );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::pasos( self::catalogo_xeral(), $modulos )', $p, 'the order lives in the pure lib' );
		$this->assertStringContainsString( '$activo = self::activo( (string) $id );', $p, 'the steps of the modules that are on' );
		$this->assertStringContainsString( "'activo'        => \$activo,", $p );
		$this->assertStringContainsString( "'pode_apagarse' => true === \$pode", $p, 'whether a module that is on can be turned off now' );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_asistente_pasos', \$pasos )", $p );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::limpar( $p[\'entradas\'] ?? array(), self::admin_base() )', $p, 'the filtered steps are validated again' );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::estado( get_option( ANPA_Socios_Asistente::OPCION, array() ) )', $m );
		// 1.113.0: a new install is the stored fact, never «no banking key».
		$this->assertStringNotContainsString( '! ANPA_Socios_Banking_Key::is_configured()', $m );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::debe_amosarse( self::estado_asistente(), ANPA_Socios_Banking_Key::is_configured() )', $m );
		// Shown only by the wizard screen (not by the settings nor the management pages).
		foreach ( array( 'includes/class-anpa-socios-admin-settings.php', 'includes/class-anpa-socios-admin-management-page.php' ) as $f ) {
			$this->assertStringNotContainsString( 'debe_amosarse_asistente', (string) file_get_contents( dirname( __DIR__ ) . '/' . $f ), $f );
		}
		$this->assertStringContainsString( 'ANPA_Socios_Modulos::debe_amosarse_asistente()', (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-asistente-page.php' ) );
		$this->assertStringNotContainsString( 'apply_filters', (string) file_get_contents( dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-asistente.php' ), 'the pure lib stays pure' );
	}
}
