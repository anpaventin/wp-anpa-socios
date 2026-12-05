<?php
/**
 * 1.114.0 «plantillas paso 3»: templates contributed by the modules through
 * one seam (`anpa_socios_plantillas`), the collaborators' emails as editable
 * templates whose defaults are the old emails byte for byte, and the code
 * email split by audience with the fallback to a customised old one.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return true;
	}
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
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'remove_action' ) ) {
	function remove_action() {}
}
if ( ! function_exists( 'wp_mail' ) ) {
	/**
	 * Test stub: records the mail and whether the plugin's plain-text part
	 * (AltBody) is switched on while it is being sent.
	 */
	function wp_mail( $to, $subject, $message, $headers = array() ) {
		$p = new ReflectionProperty( 'ANPA_Socios_Email', 'texto_alternativo' );
		if ( PHP_VERSION_ID < 80100 ) {
			$p->setAccessible( true );
		}
		$GLOBALS['anpa_paso3_mails'][] = array(
			'to'      => $to,
			'subject' => $subject,
			'message' => $message,
			'headers' => (array) $headers,
			'altbody' => (bool) $p->getValue(),
		);
		return true;
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab-calendario.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-publicacion.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-plantillas.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-shared.php';
require_once __DIR__ . '/fixtures/class-anpa-test-colab-correos-1113.php';

final class Test_ANPA_Socios_Plantillas_Paso3 extends TestCase {

	use ANPA_Socios_Inspection_Helpers;

	const OPTION = 'anpa_socios_email_templates';

	/** @var bool */
	private $colab_on = true;

	/** @var mixed */
	private $wpdb_antes;

	protected function setUp(): void {
		parent::setUp();
		delete_option( self::OPTION );
		$GLOBALS['anpa_paso3_mails'] = array();
		$this->colab_on              = true;
		$this->con_colab();
		$this->wpdb_antes = $GLOBALS['wpdb'] ?? null;
	}

	protected function tearDown(): void {
		ANPA_Socios_Plantillas_Modulos::probar( null, null );
		delete_option( self::OPTION );
		$GLOBALS['anpa_paso3_mails'] = array();
		$GLOBALS['wpdb']             = $this->wpdb_antes;
		parent::tearDown();
	}

	/** The collaborators' contribution, with the switch of this test. */
	private function con_colab(): void {
		$yo = $this;
		ANPA_Socios_Plantillas_Modulos::probar(
			static function (): array {
				return ANPA_Socios_Colab_Plantillas::engadir( array() );
			},
			function ( string $m ) use ( $yo ): bool {
				return 'colaboradores' === $m && $yo->colab_on;
			}
		);
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	/** A one-template module «proba». */
	private function modulo_proba( bool $on, array $extra = array() ): void {
		ANPA_Socios_Plantillas_Modulos::probar(
			static function () use ( $extra ): array {
				return array_merge(
					array(
						'proba_aviso' => array(
							'modulo'        => 'proba',
							'grupo_titulo'  => 'Módulo de proba',
							'subject'       => array( 'Aviso — %s', array( 'association_name' ) ),
							'html'          => array( '<p>Ola, %s: %s</p>', array( 'nome', 'cousa_proba' ) ),
							'text'          => array( 'Ola, %s: %s', array( 'nome', 'cousa_proba' ) ),
							'titulo'        => 'Aviso de proba',
							'cando'         => 'Cando se proba.',
							'destinatarios' => 'Quen proba.',
							'descricion'    => 'Un aviso de proba.',
							'mostras'       => array( 'cousa_proba' => 'unha cousa' ),
							'etiquetas'     => array( 'cousa_proba' => 'A cousa' ),
							'obrigatorias'  => array( 'html' => array( 'cousa_proba' ) ),
						),
					),
					$extra
				);
			},
			static function ( string $m ) use ( $on ): bool {
				return 'proba' === $m && $on;
			}
		);
	}

	// ── The seam ──────────────────────────────────────────────────────

	public function test_a_module_that_is_on_contributes_listed_editable_templates(): void {
		$this->modulo_proba( true );
		$st = 'ANPA_Socios_Email_Template_Store';
		$this->assertTrue( $st::existe( 'proba_aviso' ) );
		$this->assertTrue( $st::na_lista( 'proba_aviso' ) );
		$this->assertArrayHasKey( 'proba_aviso', $st::get_all() );
		$this->assertSame( array( 'subject' => array( 'association_name' ), 'html' => array( 'nome', 'cousa_proba' ), 'text' => array( 'nome', 'cousa_proba' ) ), $st::get_variables( 'proba_aviso' ) );
		$f = ANPA_Socios_Plantillas_Catalogo::ficha( 'proba_aviso' );
		$this->assertSame( array( 'grupo' => 'proba', 'titulo' => 'Aviso de proba', 'cando' => 'Cando se proba.', 'destinatarios' => 'Quen proba.', 'descricion' => 'Un aviso de proba.' ), $f );
		$g = ANPA_Socios_Plantillas_Catalogo::agrupar( array( 'aprobacion', 'proba_aviso' ) );
		$this->assertSame( array( 'socios', 'proba' ), array_keys( $g ) );
		$this->assertSame( 'Módulo de proba', $g['proba']['titulo'] );
		$this->assertSame( array( 'proba_aviso' ), ANPA_Socios_Plantillas_Catalogo::filtrar( array( 'aprobacion', 'proba_aviso' ), 'aviso de proba' ) );
		$this->assertSame( 'unha cousa', ANPA_Socios_Plantillas_Mostras::contexto( 'proba_aviso', $st::get_variables( 'proba_aviso' ) )['cousa_proba'] );
		$this->assertSame( 'A cousa', ANPA_Socios_Plantillas_Mostras::etiqueta( 'cousa_proba', 'proba_aviso' ) );
		$this->assertSame( array(), ANPA_Socios_Plantillas_Mostras::sen_mostra( array( 'cousa_proba', 'nome' ), 'proba_aviso' ) );
		$this->assertSame( array( 'cousa_proba' ), ANPA_Socios_Plantillas_Obrigatorias::de( 'proba_aviso', 'html' ) );

		$this->assertTrue( $st::save( 'proba_aviso', 'Outro — %s', '<p>Ola, %s: %s!</p>', 'x' ) );
		$this->assertTrue( $st::editada( 'proba_aviso' ) );
		$this->assertSame( 'Outro — %s', $st::get( 'proba_aviso' )['subject'] );
		$this->assertTrue( $st::restore( 'proba_aviso' ) );
		$this->assertSame( 'Aviso — %s', $st::get( 'proba_aviso' )['subject'] );
		$p = ANPA_Socios_Email_Template_Actions::previa( true, true, 'proba_aviso', 'Aviso {{association_name}}', '<p>{{nome}} {{cousa_proba}}</p>', array( 'association_name' => 'ANPA Proba' ) );
		$this->assertTrue( $p['ok'] );
		$this->assertSame( 'Aviso ANPA Proba', $p['datos']['subject'] );
		$this->assertStringContainsString( 'unha cousa', $p['datos']['html'], 'the module sample' );
	}

	public function test_a_module_that_is_off_hides_and_refuses_its_templates_and_keeps_what_is_stored(): void {
		$gardada = array( 'subject' => 'Gardado', 'html' => '<p>Gardado %s %s</p>', 'text' => 'g', 'modified' => '2026-11-30 10:00:00' );
		update_option( self::OPTION, array( 'proba_aviso' => $gardada ) );
		$this->modulo_proba( false );
		$st = 'ANPA_Socios_Email_Template_Store';
		$this->assertFalse( $st::existe( 'proba_aviso' ) );
		$this->assertFalse( $st::na_lista( 'proba_aviso' ) );
		$this->assertArrayNotHasKey( 'proba_aviso', $st::get_all() );
		$this->assertArrayNotHasKey( 'proba_aviso', ANPA_Socios_Plantillas_Catalogo::todas() );
		$this->assertSame( array(), $st::get_variables( 'proba_aviso' ) );
		$this->assertSame( array(), ANPA_Socios_Plantillas_Obrigatorias::de( 'proba_aviso', 'html' ) );
		$this->assertSame( 'cousa_proba', ANPA_Socios_Plantillas_Mostras::etiqueta( 'cousa_proba', 'proba_aviso' ), 'no label while off' );
		$this->assertTrue( ANPA_Socios_Plantillas_Modulos::apagada( 'proba_aviso' ) );
		$this->assertFalse( ANPA_Socios_Plantillas_Modulos::apagada( 'aprobacion' ), 'a core template is never «off»' );

		$this->assertFalse( $st::save( 'proba_aviso', 'Novo', '<p>Novo</p>', '' ), 'save refused' );
		$this->assertFalse( $st::restore( 'proba_aviso' ), 'restore refused' );
		$this->assertFalse( ANPA_Socios_Email::enviar_proba_plantilla( 'admin@example.org', 'proba_aviso' ), 'test send refused' );
		$this->assertSame( array(), $GLOBALS['anpa_paso3_mails'] );
		$this->assertSame( array( 'subject' => '', 'html' => '' ), ANPA_Socios_Email::previsualizar_plantilla( 'proba_aviso', 'x', '<p>x</p>' ) );
		$this->assertSame( 400, ANPA_Socios_Email_Template_Actions::previa( true, true, 'proba_aviso', 'x', '<p>x</p>' )['status'], 'preview refused' );
		$this->assertSame( array( 'proba_aviso' => $gardada ), get_option( self::OPTION ), 'what is stored stays as it was' );

		// The handlers refuse it in authorize() (existe()) and the screen does not open it.
		$this->assertStringContainsString( "! ANPA_Socios_Email_Template_Store::na_lista( \$template_id ) ) {\n\t\t\twp_die( esc_html__( 'Plantilla non válida.'", $this->src( 'includes/class-anpa-socios-email-template-actions.php' ) );
		$this->assertStringContainsString( "'' !== \$edit_id && ANPA_Socios_Email_Template_Store::na_lista( \$edit_id )", $this->src( 'includes/class-anpa-socios-email-templates-page.php' ) );

		// Turned on again: the junta's text is there.
		$this->modulo_proba( true );
		$this->assertSame( 'Gardado', $st::get( 'proba_aviso' )['subject'] );
	}

	public function test_invalid_contributions_and_core_ids_are_ignored(): void {
		$this->modulo_proba(
			true,
			array(
				'aprobacion'  => array( 'modulo' => 'proba', 'subject' => array( 'X', array() ), 'html' => array( '<p>X</p>', array() ), 'text' => array( 'X', array() ) ),
				'proba_mal_1' => array( 'modulo' => 'proba', 'subject' => array( 'X', array() ), 'html' => array( '<p>X</p>', array( 'mal-nome' ) ), 'text' => array( 'X', array() ) ),
				'proba_mal_2' => array( 'modulo' => '', 'subject' => array( 'X', array() ), 'html' => array( '<p>X</p>', array() ), 'text' => array( 'X', array() ) ),
				'proba_mal_3' => array( 'modulo' => 'proba', 'subject' => array( 'X', array() ), 'html' => '<p>X</p>' ),
				'Proba Mal'   => array( 'modulo' => 'proba', 'subject' => array( 'X', array() ), 'html' => array( '<p>X</p>', array() ), 'text' => array( 'X', array() ) ),
			)
		);
		$this->assertSame( array( 'proba_aviso' ), array_keys( ANPA_Socios_Plantillas_Modulos::todas() ) );
		$this->assertStringContainsString( 'A túa alta foi aprobada', ANPA_Socios_Email_Template_Store::get_default( 'aprobacion' )['subject'], 'the core keeps its own text' );
		$this->assertSame( 'socios', ANPA_Socios_Plantillas_Catalogo::ficha( 'aprobacion' )['grupo'] );
	}

	public function test_core_variable_lists_and_texts_do_not_change_with_the_modules(): void {
		ANPA_Socios_Plantillas_Modulos::probar( static function (): array { return array(); }, null );
		$antes = array();
		foreach ( ANPA_Socios_Email_Template_Store::get_all_defaults() as $id => $d ) {
			$antes[ $id ] = array( $d, ANPA_Socios_Email_Template_Store::get_variables( $id ) );
		}
		$this->assertCount( 45, $antes );
		$this->con_colab();
		foreach ( $antes as $id => $a ) {
			$this->assertSame( $a, array( ANPA_Socios_Email_Template_Store::get_default( $id ), ANPA_Socios_Email_Template_Store::get_variables( $id ) ), $id );
		}
		$this->assertSame( array_keys( $antes ), array_slice( array_keys( ANPA_Socios_Email_Template_Store::get_all_defaults() ), 0, 45 ), 'the core first, in its order' );
	}

	public function test_an_untouched_copy_of_a_module_template_follows_the_default(): void {
		update_option( self::OPTION, array( 'colab_oferta_editada' => array( 'subject' => 'Texto vello — %s', 'html' => '<p>vello %s %s</p>', 'text' => 'v', 'modified' => '' ) ) );
		$this->assertSame( ANPA_Socios_Email_Template_Store::get_default( 'colab_oferta_editada' )['subject'], ANPA_Socios_Email_Template_Store::get( 'colab_oferta_editada' )['subject'] );
		update_option( self::OPTION, array( 'colab_oferta_editada' => array( 'subject' => 'Editado — %s', 'html' => '<p>ed %s %s</p>', 'text' => 'v', 'modified' => '2026-12-01 10:00:00' ) ) );
		$this->assertSame( 'Editado — %s', ANPA_Socios_Email_Template_Store::get( 'colab_oferta_editada' )['subject'] );
	}

	public function test_the_filter_is_applied_in_one_place_and_the_module_hooks_it(): void {
		$this->assertStringContainsString( 'apply_filters( self::FILTRO, array() )', $this->src( 'includes/lib/class-anpa-socios-plantillas-modulos.php' ) );
		$this->assertSame( 'anpa_socios_plantillas', ANPA_Socios_Plantillas_Modulos::FILTRO );
		$this->assertStringContainsString( "add_filter( ANPA_Socios_Plantillas_Modulos::FILTRO, array( 'ANPA_Socios_Colab_Plantillas', 'engadir' ) );", $this->src( 'includes/class-anpa-socios-colab-modulo.php' ) );
		foreach ( array( 'class-anpa-socios-email-template-store.php', 'class-anpa-socios-plantillas-catalogo.php', 'class-anpa-socios-plantillas-mostras.php', 'class-anpa-socios-plantillas-obrigatorias.php' ) as $f ) {
			$s = $this->src( 'includes/lib/' . $f );
			$this->assertStringNotContainsString( 'apply_filters', $s, $f . ' reads the seam, never the filter' );
			$this->assertStringContainsString( 'ANPA_Socios_Plantillas_Modulos::', $s, $f );
		}
		foreach ( array( 'anpa-socios.php', 'tests/bootstrap.php' ) as $f ) {
			$s = $this->src( $f );
			$this->assertStringContainsString( 'class-anpa-socios-plantillas-modulos.php', $s, $f );
			$this->assertStringContainsString( 'class-anpa-socios-plantillas-codigo.php', $s, $f );
		}
		$this->assertStringContainsString( 'class-anpa-socios-colab-plantillas.php', $this->src( 'anpa-socios.php' ) );
	}

	// ── Every merged template is complete ─────────────────────────────

	public function test_every_merged_template_has_catalogue_samples_and_valid_required_data(): void {
		$ids = array_keys( ANPA_Socios_Email_Template_Store::get_all_defaults() );
		// 1.120.0: + the two answers to a shop's changes of an offer in force.
		$this->assertCount( 45 + 25, $ids, '45 core + 25 of the collaborators' );
		foreach ( $ids as $id ) {
			$f = ANPA_Socios_Plantillas_Catalogo::ficha( $id );
			$this->assertNotSame( 'outros', $f['grupo'], $id );
			$this->assertNotSame( $id, $f['titulo'], $id . ' has a title' );
			if ( 'send_from_master' !== $id ) {
				$this->assertNotSame( '', $f['cando'], $id );
				$this->assertNotSame( '', $f['destinatarios'], $id );
				$this->assertNotSame( '', $f['descricion'], $id );
			}
			$vars  = ANPA_Socios_Email_Template_Store::get_variables( $id );
			$nomes = array_merge( $vars['subject'], $vars['html'], $vars['text'] );
			$this->assertSame( array(), ANPA_Socios_Plantillas_Mostras::sen_mostra( $nomes, $id ), $id . ' samples' );
			foreach ( array( 'subject', 'html', 'text' ) as $campo ) {
				foreach ( ANPA_Socios_Plantillas_Obrigatorias::de( $id, $campo ) as $o ) {
					$this->assertContains( $o, $vars[ $campo ], $id . '.' . $campo . ' requires a variable it has' );
				}
				$d = ANPA_Socios_Email_Template_Store::get_default( $id )[ $campo ];
				// 1.120.0: the shop is no longer told the agreement version, but the
				// variable keeps its place (templates the junta edited still render).
				$sen = ( 'colab_solicitude_recibida' === $id && 'subject' !== $campo ) ? array( 'acordo_version' ) : array();
				$this->assertSame( count( array_diff( $vars[ $campo ], $sen ) ), preg_match_all( '/%(?:\d+\$)?s/', $d ), $id . '.' . $campo . ' placeholders' );
			}
		}
		foreach ( ANPA_Socios_Plantillas_Codigo::ids() as $id ) {
			$this->assertSame( array( 'codigo' ), ANPA_Socios_Plantillas_Obrigatorias::de( $id, 'html' ), $id );
		}
		$this->assertSame( 'colaboradores', ANPA_Socios_Plantillas_Catalogo::ficha( 'colab_difusion' )['grupo'] );
		$g = ANPA_Socios_Plantillas_Catalogo::agrupar( $ids );
		$this->assertSame( 'Colaboradores', $g['colaboradores']['titulo'] );
		$this->assertArrayNotHasKey( 'outros', $g );
	}

	public function test_every_colab_default_comes_back_byte_for_byte_through_the_editor_and_renders_without_stray_placeholders(): void {
		$n = 0;
		foreach ( array_keys( ANPA_Socios_Colab_Plantillas::definicions() ) as $id ) {
			$this->assertTrue( 'verification_code_colab' === $id || 0 === strpos( $id, 'colab_' ), $id );
			$d    = ANPA_Socios_Email_Template_Store::get_default( $id );
			$vars = ANPA_Socios_Email_Template_Store::get_variables( $id );
			foreach ( array( 'subject', 'html', 'text' ) as $f ) {
				$c = ANPA_Socios_Plantillas_Conversor::a_chaves( $d[ $f ], $vars[ $f ] );
				$r = ANPA_Socios_Plantillas_Conversor::a_printf( $c, $vars[ $f ], array( $d[ $f ], $d[ $f ] ) );
				$this->assertTrue( ! empty( $r['ok'] ) && $d[ $f ] === $r['texto'], $id . '.' . $f );
				++$n;
			}
			$m = ANPA_Socios_Email::render_plantilla( $id, ANPA_Socios_Plantillas_Mostras::contexto( $id, $vars ) );
			$this->assertSame( 0, preg_match( '/%(?:\d+\$)?[sd]|ANPABLOQUE/', $m['subject'] . $m['html'] ), $id );
			$this->assertNotSame( '', trim( $m['subject'] ), $id );
		}
		$this->assertSame( 75, $n, '25 colab templates x 3 fields' );
	}

	// ── Collaborators: snapshots against the 1.113.0 builders ─────────

	/** @return array<string,array{0:array,1:array}> name => [old, new pair] */
	private function casos(): array {
		$o    = 'ANPA_Test_Colab_Correos_1113';
		$p    = 'ANPA_Socios_Colab_Plantillas';
		$url  = 'https://example.org/colaboradores/acceso/?a=1&b=2';
		$nome = 'Café & "Bar" O\'Neill <b>';
		$s    = array( 'id' => 7, 'nome' => $nome, 'email' => 'tenda+x@example.com', 'vantaxe' => '10 % <em>en</em> libros', 'acordo_version' => '3' );
		$s0   = array( 'id' => 0, 'nome' => 'Froitaría Rosa', 'email' => 'rosa@example.com', 'vantaxe' => '', 'acordo_version' => 1 );
		$mot  = "Falta o logo & a \"data\"\nDúas liñas";
		$msg  = "Grazas polo voso interese.\n\nPolo momento a rede está completa.\nUnha liña máis\n\n\nFin <b>.";
		$lote = 'Anunciarase na web o xoves 3 ás 16:00';
		$label = (string) ( array_values( ANPA_Socios_Colab::motivos_baixa() )[0] ?? 'Outro' );
		$slug  = (string) ( array_keys( ANPA_Socios_Colab::motivos_baixa() )[0] ?? '' );
		$vant  = array( array( 'titulo' => 'Libros <i>novos</i>', 'desconto' => '5 %' ), array( 'titulo' => 'Agasallo', 'desconto' => '' ) );
		$com   = array( 'id' => 3, 'nome' => $nome, 'colabora_ata' => '2027-06-30' );
		$com0  = array( 'id' => 3, 'nome' => 'Tenda', 'colabora_ata' => '' );
		$grupos = array(
			array(
				'comercio' => array( 'nome' => 'Tenda <b>A</b>', 'logo_url' => 'https://example.com/logo.png', 'url_web' => 'https://tenda.example/?x=1&y=2', 'enderezo' => 'Rúa & 1' ),
				'ofertas'  => array(
					array( 'titulo' => 'Oferta "1"', 'desconto' => '10 %', 'descricion' => "Liña 1\nLiña 2", 'condicions' => 'Só & sempre', 'usos_familia' => 0, 'acumulable' => 1, 'valida_ata' => '2027-06-30' ),
					array( 'titulo' => 'Oferta 2', 'desconto' => '2x1', 'imaxe_url' => 'javascript:alert(1)', 'usos_familia' => 2, 'usos_periodo' => 'dia', 'valida_ata' => '2028-01-15' ),
				),
			),
			array( 'comercio' => array( 'nome' => 'Libraría' ), 'ofertas' => array( array( 'titulo' => 'Libros', 'desconto' => '5 %' ) ) ),
		);
		$cal = array( 'titulo' => 'Vantaxes de "Nadal" & máis', 'intro' => 'Intro <b>con</b> & cousas' );

		$c = array();
		foreach ( array( 'url' => $url, 'sen_url' => '' ) as $k => $u ) {
			$c[ 'xa_colaborador_' . $k ] = array( $o::avisar_xa_colaborador( $u ), $p::xa_colaborador( $u ) );
			// 1.119.0: the welcome email changed on purpose (intro, three first
			// steps, link to the panel's «Axuda»): checked against benvida_119().
			$c[ 'benvida_' . $k ]        = array( $this->benvida_119( $s, $u ), $p::benvida( $s, $u ) );
			$c[ 'benvida_xunta_' . $k ]  = array( $this->benvida_119( $s0, $u ), $p::benvida( $s0, $u ) );
		}
		// 1.120.0: the only requested change: the shop is no longer told the version.
		$c['recibida']        = array( $this->sen_version( $o::avisar_solicitante_recibida( $s ), 3 ), $p::solicitude_recibida( $s ) );
		$c['recibida_int']    = array( $this->sen_version( $o::avisar_solicitante_recibida( $s0 ), 1 ), $p::solicitude_recibida( $s0 ) );
		$c['correccions']     = array( $o::avisar_resolucion( $s, true, $mot ), $p::resolucion_solicitude( true, $mot ) );
		$c['correccions_sen'] = array( $o::avisar_resolucion( $s, true, '' ), $p::resolucion_solicitude( true, '' ) );
		$c['rexeitada']       = array( $o::avisar_resolucion( $s, false, '' ), $p::resolucion_solicitude( false, '' ) );
		$c['rexeitada_msg']   = array( $o::avisar_resolucion( $s, false, $msg ), $p::resolucion_solicitude( false, $msg ) );
		foreach ( array( true, false ) as $b ) {
			$k                        = $b ? 'si' : 'non';
			$c[ 'reactivado_' . $k ]  = array( $o::reactivar_comercio( $b ), $p::reactivado( $b ) );
			$c[ 'datos_' . $k ]       = array( $o::avisar_comercio_proposta( $b, $mot ), $p::datos( $b, $mot ) );
			$c[ 'datos_sen_' . $k ]   = array( $o::avisar_comercio_proposta( $b, '' ), $p::datos( $b, '' ) );
		}
		$c['editada'] = array( $o::avisar_comercio_edicion( array( 'titulo' => $nome ) ), $p::oferta_editada( $nome ) );
		foreach ( array( 'aprobada', 'rexeitada', 'retirada' ) as $e ) {
			$c[ 'oferta_' . $e ]       = array( $o::avisar_comercio_resolucion( array( 'titulo' => $nome ), $e, $mot, $lote ), $p::oferta( $e, $nome, 'aprobada' === $e ? $lote : '', $mot ) );
			$c[ 'oferta_sen_' . $e ]   = array( $o::avisar_comercio_resolucion( array( 'titulo' => 'X' ), $e, '', $lote ), $p::oferta( $e, 'X', 'aprobada' === $e ? $lote : '', '' ) );
		}
		$c['baixa_xunta']      = array( $o::avisar_comercio_baixa( $com, 'xunta', $slug, 'Texto & "xunta"' ), $p::baixa( 'xunta', $label, 'Texto & "xunta"', '' ) );
		$c['baixa_xunta_sen']  = array( $o::avisar_comercio_baixa( $com, 'xunta', 'non_existe', '' ), $p::baixa( 'xunta', '', '', '' ) );
		$c['baixa_propia']     = array( $o::avisar_comercio_baixa( $com, 'propia', '', '' ), $p::baixa( 'propia', '', '', '' ) );
		$c['baixa_remate']     = array( $o::avisar_comercio_baixa( $com, 'remate', '', '' ), $p::baixa( 'remate', '', '', '2027-06-30' ) );
		$c['baixa_remate_sen'] = array( $o::avisar_comercio_baixa( $com0, 'remate', '', '' ), $p::baixa( 'remate', '', '', '' ) );
		foreach ( array( 'panel' => $url, 'sen_panel' => '' ) as $k => $u ) {
			foreach ( array( 'inicio' => '2026-10-01', 'sen_inicio' => '' ) as $ki => $ini ) {
				$c[ 'curso_activo_' . $k . '_' . $ki ]    = array( array( $o::asunto( 'activo', '2026/2027' ), $o::html_activo( $com, $vant, '2026/2027', $ini, $u ) ), $p::curso_activo( $com, $vant, '2026/2027', $ini, $u ) );
				$c[ 'curso_activo_sen_' . $k . '_' . $ki ] = array( array( $o::asunto( 'activo', '2026/2027' ), $o::html_activo( $com0, array(), '2026/2027', $ini, $u ) ), $p::curso_activo( $com0, array(), '2026/2027', $ini, $u ) );
			}
		}
		$tok = 'https://example.org/colaboradores/acceso/#volver=abc.def';
		$sen = 'https://example.org/colaboradores/acceso/#sen-correo=ghi.jkl';
		foreach ( array( array( $tok, $sen, true ), array( '', '', false ), array( $tok, '', false ), array( '', $sen, true ) ) as $i => $v ) {
			$c[ 'curso_volver_' . $i ] = array( array( $o::asunto( 'volver', '2026/2027' ), $o::html_volver( $com, '2026/2027', '2026-10-01', $v[0], $v[1], $v[2], 30 ) ), $p::curso_volver( $com, '2026/2027', '2026-10-01', $v[0], $v[1], $v[2], 30 ) );
		}
		foreach ( array( array( 'https://t.me/canle', 'https://example.com/area/' ), array( '', '' ), array( '', 'https://example.com/area/?a=1&b=2' ) ) as $i => $v ) {
			// 1.119.0: the shop head changed on purpose (logo next to the linked
			// name, category tag, no address): the email must still be the
			// fixture's wrapper around what the post builder renders now.
			$vello                 = $o::correo_html( $grupos, $cal, 2027, $v[0], $v[1] );
			$vello[1]              = '<h1 style="font-size:22px">' . esc_html( (string) $cal['titulo'] ) . '</h1>' . ANPA_Socios_Colab_Publicacion::contido_html( $grupos, $cal, 2027, $v[0], true, $v[1] );
			$c[ 'difusion_' . $i ] = array( $vello, $p::difusion( ANPA_Socios_Colab_Publicacion::ofertas_html( $grupos, 2027 ), $cal, $v[0], ANPA_Socios_Colab_Publicacion::url_segura( $v[1] ) ) );
		}
		return $c;
	}

	/**
	 * 1.120.0: the 1.113.0 «recibida» email with its version sentence as it
	 * is now («Aceptaches o acordo de colaboración.»); the rest byte for byte.
	 *
	 * @param  array{0:string,1:string} $vello Old subject and HTML.
	 * @param  int                      $v     Version the old email named.
	 * @return array{0:string,1:string}
	 */
	private function sen_version( array $vello, int $v ): array {
		$antes = '<p>Aceptaches a versión ' . $v . ' do acordo de colaboración.</p>';
		$this->assertSame( 1, substr_count( (string) $vello[1], $antes ), 'the old email named the version' );
		$vello[1] = str_replace( $antes, '<p>Aceptaches o acordo de colaboración.</p>', (string) $vello[1] );
		return $vello;
	}

	/**
	 * 1.119.0: the welcome email as it is sent now (what avisar_benvida() of
	 * the frozen 1.113.0 fixture built, rewritten with the new content).
	 *
	 * @return array{0:string,1:string} Subject and HTML.
	 */
	private function benvida_119( array $s, string $url ): array {
		$titulo = 'Benvida á rede de establecementos colaboradores';
		$html   = '<h2>' . esc_html( $titulo ) . '</h2>'
			. '<p>' . esc_html( sprintf( ! empty( $s['id'] ) ? 'A xunta directiva aprobou a solicitude de %s. Xa es establecemento colaborador.' : 'A xunta directiva deu de alta a %s na rede. Xa es establecemento colaborador.', (string) $s['nome'] ) ) . '</p>'
			. '<p>A Rede de Colaboradores dá a coñecer o teu establecemento ás familias socias da ANPA: ti ofreces unha vantaxe e elas ensinan o seu carné de socio/a para usala.</p>'
			. '<h3>Como entrar</h3>'
			. '<p>' . esc_html( sprintf( 'Entra no teu panel co correo %s: cada vez enviámosche un código para entrar, sen contrasinais.', (string) $s['email'] ) ) . '</p>';
		if ( '' !== $url ) {
			$html .= '<p><a href="' . esc_url( $url ) . '">Entrar no panel do establecemento</a></p>';
		}
		$html .= '<h3>Os tres primeiros pasos</h3>'
			. '<ol><li>Completa os datos do teu establecemento e o logo.</li>'
			. '<li>Crea a túa primeira vantaxe para as familias socias.</li>'
			. '<li>Agarda a aprobación: a xunta revísaa e avísate por correo.</li></ol>';
		if ( '' !== (string) $s['vantaxe'] ) {
			$html .= '<p>' . esc_html( sprintf( 'Na solicitude propuxeches: «%s».', (string) $s['vantaxe'] ) ) . '</p>';
		}
		$html .= '<p>No teu panel tes a axuda paso a paso: como comprobar o carné no mostrador, o distintivo para o escaparate e todo o demais.</p>';
		if ( '' !== $url ) {
			$html .= '<p><a href="' . esc_url( explode( '#', $url, 2 )[0] . '#axuda' ) . '">Ver a axuda do panel</a></p>';
		}
		$html .= '<p>O QR de caixa que tes no panel é privado: é a clave do teu establecemento. Non o publiques nin o compartas fóra do teu persoal.</p>'
			. '<p>' . esc_html( sprintf( 'Para calquera dúbida, escribe a %s.', ANPA_Socios_Config::contact_email() ) ) . '</p>';
		return array( $titulo . ' — ' . ANPA_Socios_Config::association_name(), $html );
	}

	public function test_the_welcome_email_links_to_the_panel_and_its_help(): void {
		$url = 'https://example.org/colaboradores/acceso/';
		$m   = ANPA_Socios_Colab_Plantillas::render( ANPA_Socios_Colab_Plantillas::benvida( array( 'id' => 0, 'nome' => 'Tenda', 'email' => 'tenda@example.com', 'vantaxe' => '' ), $url ) );
		$this->assertStringContainsString( '<a href="https://example.org/colaboradores/acceso/">Entrar no panel do establecemento</a>', $m['html'] );
		$this->assertStringContainsString( '<a href="https://example.org/colaboradores/acceso/#axuda">Ver a axuda do panel</a>', $m['html'] );
		$this->assertStringContainsString( 'Os tres primeiros pasos', $m['html'] );
		$sen = ANPA_Socios_Colab_Plantillas::render( ANPA_Socios_Colab_Plantillas::benvida( array( 'id' => 0, 'nome' => 'Tenda', 'email' => 'tenda@example.com', 'vantaxe' => '' ), '' ) );
		$this->assertStringNotContainsString( '#axuda', $sen['html'], 'no help link without the panel page' );
		$this->assertStringNotContainsString( '<a ', $sen['html'] );
	}

	public function test_the_offers_show_the_shop_without_phone_nor_address(): void {
		$grupos = array(
			array(
				'comercio' => array( 'nome' => 'Tenda <b>A</b>', 'logo_url' => 'https://example.com/logo.png', 'url_web' => 'https://tenda.example/', 'enderezo' => 'Rúa & 1', 'telefono' => '600 000 000', 'categoria_texto' => 'Libraría' ),
				'ofertas'  => array( array( 'titulo' => 'Oferta', 'desconto' => '10 %' ) ),
			),
			array( 'comercio' => array( 'nome' => 'Sen web' ), 'ofertas' => array( array( 'titulo' => 'Libros', 'desconto' => '5 %' ) ) ),
		);
		$h = ANPA_Socios_Colab_Publicacion::ofertas_html( $grupos, 2027 );
		$this->assertStringNotContainsString( 'Rúa', $h );
		$this->assertStringNotContainsString( '600 000 000', $h );
		$this->assertStringNotContainsString( 'Páxina web', $h );
		$this->assertStringContainsString( '<a href="https://tenda.example/" rel="noopener noreferrer" target="_blank" style="vertical-align:middle">Tenda &lt;b&gt;A&lt;/b&gt;</a>', $h, 'the name links to the web' );
		$this->assertStringContainsString( '<img src="https://example.com/logo.png" alt=""', $h, 'the logo next to the name' );
		$this->assertSame( 1, substr_count( $h, 'https://example.com/logo.png' ), 'the logo is not repeated as the offer image' );
		$this->assertStringContainsString( 'font-size:12px;font-weight:600;line-height:1.6">Libraría</span>', $h, 'the category as a small tag' );
		$this->assertStringContainsString( '<span style="vertical-align:middle">Sen web</span>', $h, 'no web: plain name' );
	}

	public function test_colab_template_defaults_reproduce_the_old_emails_byte_for_byte(): void {
		$casos = $this->casos();
		$this->assertGreaterThanOrEqual( 40, count( $casos ) );
		$usadas = array();
		foreach ( $casos as $nome => $caso ) {
			list( $vello, $par ) = $caso;
			$novo = ANPA_Socios_Colab_Plantillas::render( $par );
			$this->assertSame( (string) $vello[0], $novo['subject'], $nome . ' subject' );
			$this->assertSame( (string) $vello[1], $novo['html'], $nome . ' html' );
			$usadas[ $par[0] ] = true;
		}
		$todas = array_keys( ANPA_Socios_Colab_Plantillas::definicions() );
		// 1.120.0: the two answers to a shop's changes are new (no 1.113.0 email to match);
		// test_the_answers_to_the_changes_of_an_offer_in_force pins them.
		$this->assertSame( array( 'verification_code_colab', 'colab_oferta_cambios_aprobados', 'colab_oferta_cambios_rexeitados' ), array_values( array_diff( $todas, array_keys( $usadas ) ) ), 'every colab email but the code and the 1.120.0 ones is covered' );
	}

	/** 1.120.0: the answers to the changes a shop sent to an offer in force. */
	public function test_the_answers_to_the_changes_of_an_offer_in_force(): void {
		$p = 'ANPA_Socios_Colab_Plantillas';
		$this->assertSame( array( 'colab_oferta_cambios_aprobados', array( 'oferta' => 'X' ) ), $p::oferta_cambios( true, 'X', 'ignorado' ) );
		$this->assertSame( array( 'colab_oferta_cambios_rexeitados', array( 'oferta' => 'X', 'motivo_frase' => 'Motivo: Falta' ) ), $p::oferta_cambios( false, 'X', 'Falta' ) );
		$correo = esc_html( ANPA_Socios_Config::contact_email() );
		$si     = ANPA_Socios_Colab_Plantillas::render( $p::oferta_cambios( true, 'Libros & cia', '' ) );
		$this->assertStringStartsWith( 'Os cambios da túa vantaxe están aprobados — ', $si['subject'] );
		$this->assertStringContainsString( 'na vantaxe «Libros &amp; cia». Desde agora as familias xa a ven cos datos novos.', $si['html'] );
		$this->assertStringContainsString( 'Para calquera dúbida, escribe a ' . $correo . '.', $si['html'] );
		$non = ANPA_Socios_Colab_Plantillas::render( $p::oferta_cambios( false, 'Libros', 'Falta <b>o logo</b>' ) );
		$this->assertStringStartsWith( 'Os cambios da túa vantaxe non se aprobaron — ', $non['subject'] );
		$this->assertStringContainsString( 'A vantaxe segue en vigor como estaba.', $non['html'] );
		$this->assertStringContainsString( '<p>Motivo: Falta &lt;b&gt;o logo&lt;/b&gt;</p>', $non['html'], 'the reason escaped' );
		$sen = ANPA_Socios_Colab_Plantillas::render( $p::oferta_cambios( false, 'Libros', '' ) );
		$this->assertStringNotContainsString( 'Motivo:', $sen['html'] );
	}

	public function test_with_the_module_off_the_built_in_default_is_still_sent_identically(): void {
		$this->colab_on = false;
		$this->assertFalse( ANPA_Socios_Email_Template_Store::existe( 'colab_benvida' ) );
		foreach ( $this->casos() as $nome => $caso ) {
			$novo = ANPA_Socios_Colab_Plantillas::render( $caso[1] );
			$this->assertSame( (string) $caso[0][1], $novo['html'], $nome );
		}
	}

	public function test_a_customised_colab_template_is_what_is_sent(): void {
		ANPA_Socios_Email_Template_Store::save( 'colab_oferta_editada', 'Cambiamos «%s» — %s', '<p>Cambiamos «%s». Dúbidas: %s</p>', '' );
		$this->assertTrue( ANPA_Socios_Email_Template_Store::editada( 'colab_oferta_editada' ) );
		$m = ANPA_Socios_Colab_Plantillas::render( ANPA_Socios_Colab_Plantillas::oferta_editada( 'Libros & cia' ) );
		$this->assertSame( '<p>Cambiamos «Libros &amp; cia». Dúbidas: ' . esc_html( ANPA_Socios_Config::contact_email() ) . '</p>', $m['html'] );
	}

	public function test_code_blocks_survive_the_filter_and_their_text_goes_to_plain_fields(): void {
		$this->assertTrue( ANPA_Socios_Email_Template_Renderer::e_bloque( 'ofertas_html' ) );
		$this->assertFalse( ANPA_Socios_Email_Template_Renderer::e_bloque( 'login_url' ) );
		$r = ANPA_Socios_Email_Template_Renderer::render(
			'x',
			array( 'a_html' => '<div style="color:red" data-x="1"><script>no</script>ok</div>', 'b' => '<b>t</b>' ),
			array( 'subject' => '%s %s', 'html' => '<p>%s</p>%s<script>x</script>', 'text' => '%s' ),
			array( 'subject' => array( 'a_html', 'b' ), 'html' => array( 'b', 'a_html' ), 'text' => array( 'a_html' ) )
		);
		$this->assertSame( '<p>&lt;b&gt;t&lt;/b&gt;</p><div style="color:red" data-x="1"><script>no</script>ok</div>x', $r['html'], 'the block untouched, the template filtered' );
		$this->assertSame( 'nook t', $r['subject'] );
		$this->assertSame( 'nook', $r['text'] );
	}

	// ── Sending: plain-text part and the Bcc batches ──────────────────

	public function test_colab_sends_go_through_the_plugin_path_with_the_plain_text_part(): void {
		$ok = ANPA_Socios_Colab_Plantillas::enviar( 'tenda@example.com', ANPA_Socios_Colab_Plantillas::reactivado( true ) );
		$this->assertTrue( $ok );
		$this->assertCount( 1, $GLOBALS['anpa_paso3_mails'] );
		$m = $GLOBALS['anpa_paso3_mails'][0];
		$this->assertTrue( $m['altbody'], 'the AltBody hook is on during the send' );
		$this->assertSame( 'tenda@example.com', $m['to'] );
		$this->assertSame( 'Grazas por volver á Rede de Colaboradores — ' . ANPA_Socios_Config::association_name(), $m['subject'] );
		$this->assertStringStartsWith( '<!DOCTYPE html>', $m['message'] );
		$this->assertStringContainsString( '<h2>Grazas por volver á Rede de Colaboradores</h2>', $m['message'] );
		$this->assertSame( 'From: ' . ANPA_Socios_Config::association_name() . ' <' . ANPA_Socios_Config::master_email() . '>', $m['headers'][0] );

		$this->assertFalse( ANPA_Socios_Colab_Plantillas::enviar( 'tenda@example.com', array( 'colab_non_existe', array() ) ), 'an unknown template sends nothing' );
		$this->assertFalse( ANPA_Socios_Colab_Plantillas::enviar( 'non-e-un-correo', ANPA_Socios_Colab_Plantillas::reactivado( true ) ) );
		$this->assertCount( 1, $GLOBALS['anpa_paso3_mails'] );
	}

	public function test_the_families_email_keeps_its_bcc_batches_and_gets_the_plain_text_part(): void {
		$GLOBALS['wpdb'] = new class() {
			public $prefix = 'wp_';
			public $rows   = array();
			public function insert( $t, $row, $f = null ) {
				$this->rows[] = array( $t, $row );
				return 1;
			}
		};
		$dest = array();
		for ( $i = 0; $i < ANPA_Socios_Envio_Masivo::TAMANO_LOTE + 3; $i++ ) {
			$dest[] = 'familia' . $i . '@example.com';
		}
		$correo = ANPA_Socios_Colab_Plantillas::render( ANPA_Socios_Colab_Plantillas::difusion( '<div>ofertas</div>', array( 'titulo' => 'Vantaxes', 'intro' => 'Intro' ), '', '' ) );
		$m = new ReflectionMethod( 'ANPA_Socios_Colab_Publicacion', 'enviar_correos' );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}
		$r = $m->invoke( null, $correo, false, $dest );
		$this->assertSame( 2, (int) $r['lotes'] );
		$this->assertSame( count( $dest ), (int) $r['enviados'] );
		$mails = $GLOBALS['anpa_paso3_mails'];
		$this->assertCount( 2, $mails );
		$todos = array();
		foreach ( $mails as $mail ) {
			$this->assertSame( ANPA_Socios_Config::master_email(), $mail['to'], 'visible recipient: the junta' );
			$this->assertSame( 'Vantaxes', $mail['subject'] );
			$this->assertTrue( $mail['altbody'] );
			$this->assertStringContainsString( '<h1 style="font-size:22px">Vantaxes</h1>', $mail['message'] );
			$bcc = array_values( array_filter( $mail['headers'], static function ( $h ): bool {
				return 0 === stripos( (string) $h, 'Bcc:' );
			} ) );
			$this->assertCount( 1, $bcc );
			$todos = array_merge( $todos, array_map( 'trim', explode( ',', substr( $bcc[0], 4 ) ) ) );
		}
		$this->assertSame( $dest, $todos, 'every family once, in batches' );
		$this->assertCount( 1, $GLOBALS['wpdb']->rows, 'one audit row for the mass email' );
	}

	// ── The code email by audience ────────────────────────────────────

	public function test_audiences_of_the_code_email(): void {
		$c = 'ANPA_Socios_Plantillas_Codigo';
		$this->assertSame( 'area', $c::audiencia( 'verificacion' ) );
		$this->assertSame( 'alta', $c::audiencia( 'alta' ) );
		$this->assertSame( 'alta', $c::audiencia( '' ) );
		$this->assertSame( 'cambio_correo', $c::audiencia( 'cambio_correo' ) );
		$this->assertSame( 'verification_code_empresa', $c::id( 'empresa' ) );
		$this->assertSame( array( 'verification_code_area', 'verification_code_alta', 'verification_code_empresa', 'verification_code_colab', 'verification_code_cambio_correo' ), $c::ids() );
		$this->assertSame( 'verification_code', $c::escoller( 'area', true, false ), 'customised old + untouched new: the old one' );
		$this->assertSame( 'verification_code_area', $c::escoller( 'area', true, true ) );
		$this->assertSame( 'verification_code_area', $c::escoller( 'area', false, false ) );
		$this->assertSame( 'verification_code_area', $c::escoller( 'area', false, true ) );
	}

	public function test_every_caller_picks_its_audience(): void {
		foreach ( array(
			// 1.117.0: the member and sign-up code routes share ANPA_Socios_Acceso, which picks
			// the audience from where the address goes ('area', 'empresa' or 'alta').
			'includes/class-anpa-socios-acceso.php'            => "ANPA_Socios_Email::enviar_codigo( \$email, \$codigo, \$contexto, \$enlace )",
			// 1.130.0: the company mail is queued through Acceso (sent on shutdown, with the audience given here).
			'includes/class-anpa-socios-empresa-rest.php'      => "ANPA_Socios_Acceso::enviar_tras_resposta( \$email, \$codigo, 'empresa', \$enlace );",
			'includes/class-anpa-socios-colab-rest.php'        => "ANPA_Socios_Email::enviar_codigo( \$email, \$codigo, 'colab', \$enlace );",
			'includes/class-anpa-socios-cambio-email.php'      => "ANPA_Socios_Email::enviar_codigo( \$novo, \$codigo, 'cambio_correo', \$enlace )",
		) as $f => $linha ) {
			$s = $this->src( $f );
			$this->assertStringContainsString( $linha, $s, $f );
			$this->assertSame( false !== strpos( $f, 'empresa-rest' ) ? 0 : 1, substr_count( $s, 'enviar_codigo(' ), $f . ': one call' );
		}
	}

	public function test_each_audience_gets_its_own_email_with_a_proper_greeting(): void {
		$esperado = array(
			'area'          => 'O teu código para entrar na área de socios/as — ',
			'alta'          => 'O teu código para facerte socio/a — ',
			'empresa'       => 'O código para entrar no panel das empresas — ',
			'colab'         => 'O código para entrar no panel do teu establecemento — ',
			'cambio_correo' => 'Confirma o novo correo da túa conta — ',
		);
		foreach ( $esperado as $aud => $asunto ) {
			$GLOBALS['anpa_paso3_mails'] = array();
			$this->assertTrue( ANPA_Socios_Email::enviar_codigo( 'persoa@example.com', '482915', $aud ) );
			$m = $GLOBALS['anpa_paso3_mails'][0];
			$this->assertSame( $asunto . ANPA_Socios_Config::association_name(), $m['subject'], $aud );
			$this->assertStringContainsString( '<p><strong>482915</strong></p>', $m['message'], $aud );
			$this->assertStringContainsString( '<p>Ola:</p>', $m['message'], $aud );
			$this->assertStringNotContainsString( 'persoa@example.com', $m['message'], $aud . ': the address is not the greeting' );
			$this->assertTrue( $m['altbody'], $aud );
		}
		// Old contexts still work.
		$GLOBALS['anpa_paso3_mails'] = array();
		ANPA_Socios_Email::enviar_codigo( 'persoa@example.com', '111111', 'verificacion' );
		ANPA_Socios_Email::enviar_codigo( 'persoa@example.com', '222222' );
		$this->assertStringStartsWith( $esperado['area'], $GLOBALS['anpa_paso3_mails'][0]['subject'] );
		$this->assertStringStartsWith( $esperado['alta'], $GLOBALS['anpa_paso3_mails'][1]['subject'] );
	}

	public function test_a_customised_old_code_email_keeps_being_sent_where_the_new_one_is_untouched(): void {
		update_option( self::OPTION, array(
			'verification_code'      => array( 'subject' => 'CÓDIGO PROPIO %s', 'html' => '<p>Boas %s, o código: %s</p>', 'text' => '', 'modified' => '2026-10-01 09:00:00' ),
			'verification_code_alta' => array( 'subject' => 'Alta propia %s', 'html' => '<p>Alta: %s %s</p>', 'text' => '', 'modified' => '2026-12-01 09:00:00' ),
		) );
		$st = 'ANPA_Socios_Email_Template_Store';
		$this->assertSame( 'verification_code', $st::plantilla_codigo( 'area' ) );
		$this->assertSame( 'verification_code_alta', $st::plantilla_codigo( 'alta' ), 'its own one was edited' );
		$this->assertSame( 'verification_code', $st::plantilla_codigo( 'colab' ) );

		ANPA_Socios_Email::enviar_codigo( 'persoa@example.com', '482915', 'area' );
		ANPA_Socios_Email::enviar_codigo( 'persoa@example.com', '482915', 'alta' );
		$a = $GLOBALS['anpa_paso3_mails'];
		$this->assertSame( 'CÓDIGO PROPIO ' . ANPA_Socios_Config::association_name(), $a[0]['subject'], 'the junta\'s text did not disappear' );
		$this->assertStringContainsString( '<p>Boas persoa@example.com, o código: 482915</p>', $a[0]['message'], 'exactly as before (it greeted with the address)' );
		$this->assertSame( 'Alta propia ' . ANPA_Socios_Config::association_name(), $a[1]['subject'] );

		// The old one is listed while customised; untouched it is hidden.
		$this->assertTrue( $st::na_lista( 'verification_code' ) );
		$this->assertStringContainsString( 'Só se usa onde', ANPA_Socios_Plantillas_Catalogo::ficha( 'verification_code' )['cando'] );
		$this->assertTrue( $st::restore( 'verification_code' ) );
		$this->assertFalse( $st::na_lista( 'verification_code' ) );
		$this->assertSame( 'verification_code_area', $st::plantilla_codigo( 'area' ) );
		$this->assertFalse( ANPA_Socios_Plantillas_Catalogo::visible( 'verification_code' ) );
		$this->assertTrue( ANPA_Socios_Plantillas_Catalogo::visible( 'verification_code', true ) );
		$this->assertFalse( ANPA_Socios_Plantillas_Catalogo::visible( 'send_from_master', true ) );
	}

	public function test_the_shop_code_falls_back_to_the_old_email_while_the_module_is_off(): void {
		$this->colab_on = false;
		$this->assertSame( 'verification_code', ANPA_Socios_Email_Template_Store::plantilla_codigo( 'colab' ) );
		$this->assertTrue( ANPA_Socios_Email::enviar_codigo( 'tenda@example.com', '482915', 'colab' ) );
		$this->assertStringContainsString( '482915', $GLOBALS['anpa_paso3_mails'][0]['message'] );
		$this->colab_on = true;
		$this->assertSame( 'verification_code_colab', ANPA_Socios_Email_Template_Store::plantilla_codigo( 'colab' ) );
	}

	// ── Changelog and help ────────────────────────────────────────────

	public function test_changelog_and_help_explain_paso3(): void {
		$cl = $this->src( 'CHANGELOG.md' );
		$i  = strpos( $cl, '## [1.114.0]' );
		$j  = strpos( $cl, '## [1.113.0]' );
		$e  = substr( $cl, (int) $i, (int) $j - (int) $i );
		$this->assertStringContainsString( 'Colaboradores', $e );
		$this->assertStringContainsString( 'código', $e );
		$ax = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringContainsString( 'os correos aos establecementos e ás familias da Rede', $ax );
	}
	public function test_contributions_are_built_once_per_request_and_reset_by_probar(): void {
		$n = 0;
		ANPA_Socios_Plantillas_Modulos::probar(
			static function () use ( &$n ): array {
				++$n;
				return ANPA_Socios_Colab_Plantillas::engadir( array() );
			},
			static function (): bool {
				return true;
			}
		);
		ANPA_Socios_Plantillas_Modulos::todas();
		ANPA_Socios_Email_Template_Store::existe( 'colab_oferta_aprobada' );
		ANPA_Socios_Email_Template_Store::get_variables( 'aprobacion' );
		$this->assertSame( 1, $n, 'one build, then the cache' );
		$this->con_colab();
		ANPA_Socios_Plantillas_Modulos::todas();
		$this->assertSame( 1, $n, 'probar() resets the cache (the new source is used, not the old one)' );
	}

	public function test_forms_only_accept_listed_templates(): void {
		$au = $this->src( 'includes/class-anpa-socios-email-template-actions.php' );
		$this->assertStringContainsString( '! ANPA_Socios_Email_Template_Store::na_lista( $template_id ) ) {', $au );
		$this->assertFalse( ANPA_Socios_Email_Template_Store::na_lista( 'verification_code' ), 'the untouched old code template is hidden, so a crafted POST is refused' );
		$this->assertFalse( ANPA_Socios_Email_Template_Store::na_lista( 'send_from_master' ) );
		$this->assertTrue( ANPA_Socios_Email_Template_Store::na_lista( 'verification_code_area' ) );
	}
}
