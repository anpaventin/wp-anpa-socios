<?php
/**
 * 1.92.0: catalogue of the junta notices and their channels (Axustes →
 * Xeral → Avisos á xunta).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/lib/class-anpa-socios-avisos-xunta.php';
require_once __DIR__ . '/../includes/class-anpa-socios-colab-modulo.php';

final class Test_ANPA_Socios_Avisos_Xunta extends TestCase {

	public function test_catalogue_lists_every_notice_in_order(): void {
		// 1.112.0: the core catalogue only; the collaborators' notices come from their module.
		$this->assertSame(
			array( 'alta_socio', 'reactivacion_socio', 'baixa_socio', 'matricula_pendente', 'oferta_aceptada', 'baixa_extraescolar', 'baixa_empresa', 'resumo_semanal', 'inicio_curso', 'avisos_empresa', 'correos_masivos' ),
			array_keys( ANPA_Socios_Avisos_Xunta::catalogo() )
		);
		$this->assertSame(
			array( 'colab_solicitude', 'colab_oferta', 'colab_datos', 'colab_baixas', 'colab_correos' ),
			array_keys( ANPA_Socios_Colab_Modulo::avisos_xunta() )
		);
		$todo = ANPA_Socios_Avisos_Xunta::con_modulos( ANPA_Socios_Avisos_Xunta::catalogo() + ANPA_Socios_Colab_Modulo::avisos_xunta() );
		$this->assertSame( array_merge( array_keys( ANPA_Socios_Avisos_Xunta::catalogo() ), array_keys( ANPA_Socios_Colab_Modulo::avisos_xunta() ) ), array_keys( $todo ), 'the module notices after the core ones' );
		foreach ( $todo as $id => $def ) {
			$this->assertArrayHasKey( $def['grupo'], ANPA_Socios_Avisos_Xunta::grupos(), $id );
			$this->assertNotSame( '', $def['titulo'], $id );
		}
		foreach ( ANPA_Socios_Avisos_Xunta::catalogo() as $id => $def ) {
			$this->assertArrayHasKey( $def['grupo'], ANPA_Socios_Avisos_Xunta::grupos(), $id );
			$this->assertNotSame( '', $def['titulo'], $id );
		}
	}

	public function test_approvals_go_by_email_and_telegram_by_default(): void {
		$canles = ANPA_Socios_Avisos_Xunta::canles( null );
		foreach ( ANPA_Socios_Avisos_Xunta::catalogo() as $id => $def ) {
			if ( ANPA_Socios_Avisos_Xunta::GRUPO_APROBACIONS === $def['grupo'] ) {
				$this->assertSame( array( 'correo' => true, 'telegram' => true ), $canles[ $id ], $id );
			}
		}
		// The two enrolment approvals that were never notified before 1.92.0.
		$this->assertTrue( ANPA_Socios_Avisos_Xunta::activo( $canles, 'matricula_pendente', 'correo' ) );
		$this->assertTrue( ANPA_Socios_Avisos_Xunta::activo( $canles, 'oferta_aceptada', 'telegram' ) );
	}

	public function test_old_mode_todo_keeps_telegram_for_the_mass_emails(): void {
		$avisos = ANPA_Socios_Avisos_Xunta::canles( array(), 'avisos' );
		$todo   = ANPA_Socios_Avisos_Xunta::canles( array(), 'todo' );
		foreach ( array( 'inicio_curso', 'avisos_empresa', 'correos_masivos' ) as $id ) {
			$this->assertSame( array( 'correo' => true, 'telegram' => false ), $avisos[ $id ], $id );
			$this->assertSame( array( 'correo' => true, 'telegram' => true ), $todo[ $id ], $id );
		}
		$this->assertTrue( $avisos['resumo_semanal']['telegram'] );
	}

	public function test_saved_channels_win_and_fixed_emails_stay_on(): void {
		$canles = ANPA_Socios_Avisos_Xunta::canles(
			array(
				'matricula_pendente' => array( 'correo' => false, 'telegram' => true ),
				'baixa_socio'        => array( 'correo' => true, 'telegram' => false ),
				'correos_masivos'    => array( 'correo' => false, 'telegram' => true ),
				'descoñecido'        => array( 'correo' => true ),
				'alta_socio'         => 'lixo',
			),
			'todo'
		);
		$this->assertSame( array( 'correo' => false, 'telegram' => true ), $canles['matricula_pendente'] );
		$this->assertSame( array( 'correo' => true, 'telegram' => false ), $canles['baixa_socio'] );
		$this->assertSame( array( 'correo' => true, 'telegram' => true ), $canles['correos_masivos'], 'the mass email cannot lose its email' );
		$this->assertSame( array( 'correo' => true, 'telegram' => true ), $canles['alta_socio'] );
		$this->assertArrayNotHasKey( 'descoñecido', $canles );
		$this->assertFalse( ANPA_Socios_Avisos_Xunta::activo( $canles, 'descoñecido', 'correo' ) );
	}

	public function test_form_writes_explicit_booleans_for_every_notice(): void {
		$out = ANPA_Socios_Avisos_Xunta::desde_formulario(
			array(
				'matricula_pendente' => array( 'telegram' => '1' ),
				'baixa_socio'        => array( 'correo' => '1', 'telegram' => '1' ),
				'inicio_curso'       => array(),
				'inxectado'          => array( 'correo' => '1' ),
			)
		);
		$this->assertSame( array_keys( ANPA_Socios_Avisos_Xunta::catalogo() ), array_keys( $out ) );
		$this->assertSame( array( 'correo' => false, 'telegram' => true ), $out['matricula_pendente'] );
		$this->assertSame( array( 'correo' => true, 'telegram' => true ), $out['baixa_socio'] );
		$this->assertSame( array( 'correo' => true, 'telegram' => false ), $out['inicio_curso'] );
		$this->assertSame( array( 'correo' => false, 'telegram' => false ), $out['alta_socio'], 'unticked = absent from the POST' );
		$this->assertSame( $out, ANPA_Socios_Avisos_Xunta::canles( $out, 'todo' ), 'a saved table is read back as is' );
		$this->assertSame( array( 'correo' => true, 'telegram' => false ), ANPA_Socios_Avisos_Xunta::desde_formulario( 'x' )['correos_masivos'] );
	}

	public function test_mass_email_notice_from_the_template(): void {
		foreach ( array( 'matricula_alta_aviso', 'matricula_baixa_aviso', 'matricula_cambio_grupo_aviso', 'matricula_baixa_programada_aviso', 'matricula_baixa_anulada_aviso' ) as $t ) {
			$this->assertSame( 'avisos_empresa', ANPA_Socios_Avisos_Xunta::id_masivo( $t ), $t );
		}
		foreach ( array( 'prazo_matriculas', 'inicio_curso', 'grupo_comezo_trimestre', 'matricula_pendente', 'fin_curso' ) as $t ) {
			$this->assertSame( 'correos_masivos', ANPA_Socios_Avisos_Xunta::id_masivo( $t ), $t );
		}
	}

	/**
	 * 1.109.0: every junta notice of the collaborators network goes through
	 * one helper that honours the channels of the table (email and Telegram).
	 */
	public function test_collaborators_notices_use_the_channels_of_the_table(): void {
		$dir = dirname( __DIR__ ) . '/includes/';
		$svc = (string) file_get_contents( $dir . 'class-anpa-socios-colab-service.php' );
		$i   = strpos( $svc, 'public static function avisar_xunta(' );
		$this->assertNotFalse( $i );
		$fn  = substr( $svc, (int) $i, (int) strpos( $svc, "\n\t}\n", (int) $i ) - (int) $i );
		$this->assertStringContainsString( 'ANPA_Socios_Config::aviso_xunta( $aviso_id, ANPA_Socios_Avisos_Xunta::CORREO )', $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Telegram_Xunta::avisar( $aviso_id, $titulo, $linha, $url )', $fn );
		$this->assertStringContainsString( "if ( \$correo && '' !== \$html ) {", $fn, 'no email when the event has no body' );
		// Nothing else in the module writes straight to the junta's inbox (the
		// diffusion keeps the junta as the visible recipient of the family email).
		$this->assertSame( 1, substr_count( $svc, 'enviar_simple( ANPA_Socios_Config::master_email()' ) );
		foreach ( array( 'class-anpa-socios-colab-captacion.php', 'class-anpa-socios-colab-curso.php', 'class-anpa-socios-colab-publicacion.php', 'class-anpa-socios-colab-rest.php' ) as $f ) {
			$this->assertStringNotContainsString( 'enviar_simple( ANPA_Socios_Config::master_email()', (string) file_get_contents( $dir . $f ), $f );
		}
		// Each event names a notice of the catalogue.
		$todo = $svc . file_get_contents( $dir . 'class-anpa-socios-colab-captacion.php' ) . file_get_contents( $dir . 'class-anpa-socios-colab-curso.php' ) . file_get_contents( $dir . 'class-anpa-socios-colab-publicacion.php' );
		// 1.112.0: the notice ids are constants of the module, and its catalogue holds them.
		$cat = ANPA_Socios_Avisos_Xunta::con_modulos( ANPA_Socios_Avisos_Xunta::catalogo() + ANPA_Socios_Colab_Modulo::avisos_xunta() );
		// 1.117.0: AVISO_SOLICITUDE also carries the «form paused» notice (site-wide cap).
		foreach ( array( 'AVISO_SOLICITUDE' => 2, 'AVISO_OFERTA' => 1, 'AVISO_DATOS' => 1, 'AVISO_BAIXAS' => 7, 'AVISO_CORREOS' => 2 ) as $c => $n ) {
			$this->assertSame( $n, substr_count( $todo, 'avisar_xunta( ANPA_Socios_Colab_Modulo::' . $c . ',' ), $c );
			$this->assertTrue( ANPA_Socios_Avisos_Xunta::existe( constant( 'ANPA_Socios_Colab_Modulo::' . $c ), $cat ), $c );
			$this->assertFalse( ANPA_Socios_Avisos_Xunta::existe( constant( 'ANPA_Socios_Colab_Modulo::' . $c ) ), $c . ' is not in the core catalogue' );
		}
		$this->assertSame( 0, substr_count( $todo, 'ANPA_Socios_Avisos_Xunta::COLAB_' ) );
		$canles = ANPA_Socios_Avisos_Xunta::canles( null, '', $cat );
		$this->assertSame( array( 'correo' => false, 'telegram' => true ), $canles['colab_correos'], 'summaries: Telegram only by default' );
		// Telegram lines are fixed texts: no variable with a name ever reaches them.
		$this->assertSame( 0, preg_match( '/avisar_xunta\( ANPA_Socios_Colab_Modulo::AVISO_(?:SOLICITUDE|OFERTA|DATOS|BAIXAS),[^\n]*\$html, [^\n]*\$(?:nome|c\[|s\[)[^\n]*\);/', $todo ) );
	}

	public function test_junta_templates_exist_with_their_variables(): void {
		// 1.93.0: + the group's state with the numbers and the automatic approval line.
		$vars = array( 'alumno', 'actividade', 'grupo', 'email_socio', 'xestion_url', 'estado_grupo', 'aprobacion_automatica' );
		foreach ( array( 'matricula_pendente_xunta', 'oferta_aceptada_xunta' ) as $id ) {
			$v = ANPA_Socios_Email_Template_Store::get_variables( $id );
			$this->assertSame( $vars, $v['html'], $id );
			$this->assertSame( $vars, $v['text'], $id );
			$this->assertSame( array( 'alumno', 'actividade', 'association_name' ), $v['subject'], $id );
		}
	}
}
