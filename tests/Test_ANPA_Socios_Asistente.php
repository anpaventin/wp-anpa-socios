<?php
/**
 * 1.112.0 (menu phase 2): the ground of the future setup wizard — the shape
 * of every settings catalogue entry (core, Colaboradores, Extraescolares),
 * the grouping into steps and the rule that decides when to offer it.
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
	private function catalogos(): array {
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
			'colaboradores'  => ANPA_Socios_Colab_Modulo::catalogo( array( 'activo' => false, 'horas' => 24, 'difusion' => 'desactivada' ), $this->url() ),
			'extraescolares' => ANPA_Socios_Extraescolares_Modulo::catalogo( array( 'modo' => 'todo_curso', 'horas_defecto' => 24 ), $this->url() ),
		);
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
				if ( 'seleccion' === $e['tipo'] ) {
					$this->assertArrayHasKey( 'opcions', $e, $quen );
					if ( null !== $e['recomendado'] ) {
						$this->assertArrayHasKey( $e['recomendado'], $e['opcions'], $quen . ': the recommendation is an option' );
					}
				}
				$this->assertArrayNotHasKey( $e['clave'], $claves, $quen . ' twice' );
				$claves[ $e['clave'] ] = true;
				// One plain sentence: short and ending with a full stop.
				$this->assertLessThanOrEqual( 200, mb_strlen( $e['axuda'] ), $quen );
				$this->assertStringEndsWith( '.', $e['axuda'], $quen );
			}
			$this->assertSame( $cat, ANPA_Socios_Asistente::limpar( $cat, self::BASE ), $nome . ': nothing is dropped' );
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
		);
		$falta = $bo;
		unset( $falta['valor'] );
		$mal['sen valor'] = $falta;
		foreach ( $mal as $k => $e ) {
			$this->assertNotSame( '', ANPA_Socios_Asistente::problema( $e, self::BASE ), $k );
		}
		$this->assertSame( array( $bo ), ANPA_Socios_Asistente::limpar( array_merge( array( $bo, $bo ), array_values( $mal ), array( 'lixo' ) ), self::BASE ) );
	}

	public function test_steps_count_the_mandatory_entries_still_unset(): void {
		$cat   = $this->catalogos()['xeral'];
		$pasos = ANPA_Socios_Asistente::agrupar( $cat );
		$this->assertSame( array( 'Asociación', 'Socios', 'Correos e avisos', 'Seguridade e copias', 'Actualizacións' ), array_column( $pasos, 'grupo' ) );
		$this->assertSame( array( 0, 1, 0, 1, 0 ), array_column( $pasos, 'pendentes' ), 'the members page and the banking key' );
		$this->assertSame( array( 'anpa_socios_landing_page_id', 'clave_bancaria' ), ANPA_Socios_Asistente::pendentes( $cat ) );
		foreach ( $pasos as $p ) {
			$this->assertSame( '', $p['modulo'] );
		}
		$this->assertSame( 'colaboradores', ANPA_Socios_Asistente::agrupar( $this->catalogos()['colaboradores'], 'colaboradores' )[0]['modulo'] );
		$this->assertTrue( ANPA_Socios_Asistente::baleiro( '  ' ) );
		$this->assertTrue( ANPA_Socios_Asistente::baleiro( false ) );
		$this->assertFalse( ANPA_Socios_Asistente::baleiro( 0 ), 'zero is a value (e.g. hours)' );
	}

	public function test_stored_state_and_when_to_offer_the_wizard(): void {
		$this->assertSame( array( 'feito' => false, 'version' => '', 'saltados' => array() ), ANPA_Socios_Asistente::estado( 'lixo' ) );
		$this->assertSame(
			array( 'feito' => true, 'version' => '1.113.0', 'saltados' => array( 'clave_bancaria' ) ),
			ANPA_Socios_Asistente::estado( array( 'feito' => 1, 'version' => '1.113.0', 'saltados' => array( 'clave_bancaria', 'clave_bancaria', 'Mala clave', 3 ) ) )
		);
		$nada = array();
		$feito = array( 'feito' => true, 'version' => '1.113.0', 'saltados' => array() );
		$this->assertTrue( ANPA_Socios_Asistente::debe_amosarse( $nada, true, array() ), 'new install' );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( $feito, true, array() ), 'finished' );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( $nada, false, array() ), 'an existing site with everything set' );
		$this->assertTrue( ANPA_Socios_Asistente::debe_amosarse( $feito, false, array( 'clave_bancaria' ) ), 'a mandatory setting went missing' );
		$this->assertFalse( ANPA_Socios_Asistente::debe_amosarse( array_merge( $feito, array( 'saltados' => array( 'clave_bancaria' ) ) ), false, array( 'clave_bancaria' ) ), 'the junta chose to skip it' );
		$this->assertTrue( ANPA_Socios_Asistente::debe_amosarse( array( 'saltados' => array( 'clave_bancaria' ) ), false, array( 'clave_bancaria', 'anpa_socios_landing_page_id' ) ) );
		$this->assertSame( 'anpa_socios_asistente', ANPA_Socios_Asistente::OPCION );
	}

	public function test_the_registry_builds_the_steps_for_a_screen(): void {
		$m = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-modulos.php' );
		$i = strpos( $m, 'public static function pasos_asistente(): array {' );
		$p = substr( $m, (int) $i, (int) strpos( $m, "\n\t}\n", (int) $i ) - (int) $i );
		$this->assertLessThan( strpos( $p, 'ANPA_Socios_Asistente::GRUPO_MODULOS' ), strpos( $p, 'self::catalogo_xeral()' ), 'core first' );
		$this->assertStringContainsString( 'if ( self::activo( (string) $id ) ) {', $p, 'the steps of the modules that are on' );
		$this->assertStringContainsString( "apply_filters( 'anpa_socios_asistente_pasos', \$pasos )", $p );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::limpar( $p[\'entradas\'] ?? array(), self::admin_base() )', $p, 'the filtered steps are validated again' );
		$this->assertStringContainsString( 'ANPA_Socios_Asistente::estado( get_option( ANPA_Socios_Asistente::OPCION, array() ) )', $m );
		$this->assertStringContainsString( '! ANPA_Socios_Banking_Key::is_configured()', $m, 'a new install = setup not done' );
		// Nothing is shown yet.
		foreach ( array( 'includes/class-anpa-socios-admin-settings.php', 'includes/class-anpa-socios-admin-management-page.php' ) as $f ) {
			$this->assertStringNotContainsString( 'debe_amosarse_asistente', (string) file_get_contents( dirname( __DIR__ ) . '/' . $f ), $f );
		}
	}
}
