<?php
/**
 * 1.114.0 «plantillas paso 1»: the templates screen explains itself, the
 * state and «Restaurar» work, «Envíame unha proba», the automatic plain-text
 * part, the audit rows and six rewritten defaults.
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

final class Test_ANPA_Socios_Plantillas_Paso1 extends TestCase {

	use ANPA_Socios_Inspection_Helpers;

	const OPTION = 'anpa_socios_email_templates';

	protected function setUp(): void {
		parent::setUp();
		delete_option( self::OPTION );
		delete_option( ANPA_Socios_Email_Template_Migration::REFRESH_OPTION );
	}

	protected function tearDown(): void {
		delete_option( self::OPTION );
		delete_option( ANPA_Socios_Email_Template_Migration::REFRESH_OPTION );
		$this->set_flag( false );
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( __DIR__ . '/../' . $rel );
	}

	private function fn( string $src, string $name ): string {
		$i = $this->marker( $src, 'function ' . $name . '(' );
		$j = strpos( $src, "\n\t}\n", $i );
		return substr( $src, $i, (int) $j - $i );
	}

	/** @return array<int,string> */
	private function ids(): array {
		return array_keys( ANPA_Socios_Email_Template_Store::get_all_defaults() );
	}

	private function set_flag( bool $on ): void {
		$p = new ReflectionProperty( 'ANPA_Socios_Email', 'texto_alternativo' );
		if ( PHP_VERSION_ID < 80100 ) {
			$p->setAccessible( true );
		}
		$p->setValue( null, $on );
	}

	/** Every variable each template uses, with sample values. */
	private function render_mostra( string $id ): array {
		$ctx = ANPA_Socios_Plantillas_Mostras::contexto(
			$id,
			ANPA_Socios_Email_Template_Store::get_variables( $id ),
			array( 'association_name' => 'ANPA Proba', 'contact_email' => 'xunta@example.org', 'login_url' => 'https://example.org/area/' )
		);
		return ANPA_Socios_Email_Template_Renderer::render( $id, $ctx );
	}

	// ── Correo_Texto ─────────────────────────────────────────────────

	public function test_plain_text_keeps_paragraphs_links_lists_and_entities(): void {
		$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>X</title><style>p{color:red}</style></head><body>'
			. '<p>Ola:</p><p>Entra na <a href="https://example.org/area/">área de socios/as</a> &amp; mira.</p>'
			. '<p>Ligazón: <a href="https://example.org/">https://example.org</a><br>Correo: <a href="mailto:a@example.org">a@example.org</a></p>'
			. '<ul><li>Un</li><li>Dous</li></ul>'
			. '<hr style="margin-top:24px"><p style="color:#666;white-space:pre-line">ANPA Proba' . "\n" . 'Rúa 1</p>'
			. '</body></html>';
		$t = ANPA_Socios_Correo_Texto::desde_html( $html );

		$this->assertSame(
			"Ola:\n\nEntra na área de socios/as (https://example.org/area/) & mira.\n\nLigazón: https://example.org/\nCorreo: a@example.org\n\n- Un\n- Dous\n\n-- \n\nANPA Proba\nRúa 1",
			$t
		);
		$this->assertStringNotContainsString( 'color:red', $t, 'no styles' );
		$this->assertStringNotContainsString( '<', $t );
	}

	public function test_plain_text_of_empty_html_is_empty_and_anchors_keep_text(): void {
		$this->assertSame( '', ANPA_Socios_Correo_Texto::desde_html( '   ' ) );
		$this->assertSame( 'Arriba', ANPA_Socios_Correo_Texto::desde_html( '<p><a href="#top">Arriba</a></p>' ) );
		$this->assertSame( "Un\n\nDous", ANPA_Socios_Correo_Texto::desde_html( "<p>Un</p>\n\n\n<p>Dous</p>" ) );
	}

	// ── Plantillas_Mostras ───────────────────────────────────────────

	public function test_every_variable_of_every_template_has_a_sample(): void {
		$this->assertCount( 45, $this->ids(), '1.114.0 paso 3: + 4 code emails per audience; 1.129.0: + 1' );
		$nomes = array();
		foreach ( $this->ids() as $id ) {
			foreach ( ANPA_Socios_Email_Template_Store::get_variables( $id ) as $lista ) {
				$nomes = array_merge( $nomes, $lista );
			}
		}
		$this->assertSame( array(), ANPA_Socios_Plantillas_Mostras::sen_mostra( $nomes ) );
	}

	public function test_samples_cover_each_template_and_real_values_win(): void {
		foreach ( $this->ids() as $id ) {
			$vars = ANPA_Socios_Email_Template_Store::get_variables( $id );
			$ctx  = ANPA_Socios_Plantillas_Mostras::contexto( $id, $vars );
			foreach ( $vars as $lista ) {
				foreach ( $lista as $n ) {
					$this->assertArrayHasKey( $n, $ctx, $id );
					$this->assertNotSame( '', trim( $ctx[ $n ] ), $id . '.' . $n );
				}
			}
		}
		$ctx = ANPA_Socios_Plantillas_Mostras::contexto( 'rexeitamento', ANPA_Socios_Email_Template_Store::get_variables( 'rexeitamento' ), array( 'contact_email' => 'real@example.org', 'association_name' => '  ' ) );
		$this->assertSame( 'real@example.org', $ctx['contact_email'], 'the real contact wins' );
		$this->assertSame( ANPA_Socios_Plantillas_Mostras::MOSTRAS['association_name'], $ctx['association_name'], 'an empty real value does not' );
		$ctx = ANPA_Socios_Plantillas_Mostras::contexto( 'matricula_alta_aviso', ANPA_Socios_Email_Template_Store::get_variables( 'matricula_alta_aviso' ) );
		$this->assertSame( '2', $ctx['trimestre'], 'the company notices write «%sº trimestre»' );
	}

	// ── Catalogue ────────────────────────────────────────────────────

	public function test_every_store_template_has_when_who_and_what(): void {
		foreach ( $this->ids() as $id ) {
			$this->assertArrayHasKey( $id, ANPA_Socios_Plantillas_Catalogo::PLANTILLAS, $id );
			$f = ANPA_Socios_Plantillas_Catalogo::ficha( $id );
			foreach ( array( 'titulo', 'cando', 'destinatarios', 'descricion' ) as $k ) {
				$this->assertNotSame( '', trim( $f[ $k ] ), $id . '.' . $k );
			}
			$this->assertSame( ANPA_Socios_Plantillas_Catalogo::PLANTILLAS[ $id ][1], ANPA_Socios_Plantillas_Catalogo::titulo( $id ), 'positions 0/1 kept' );
		}
	}

	public function test_hidden_templates_and_search(): void {
		$this->assertSame( array( 'send_from_master' ), ANPA_Socios_Plantillas_Catalogo::OCULTAS );
		$this->assertFalse( ANPA_Socios_Plantillas_Catalogo::visible( 'send_from_master' ) );
		$this->assertTrue( ANPA_Socios_Plantillas_Catalogo::visible( 'aprobacion' ) );
		$this->assertSame( $this->ids(), ANPA_Socios_Plantillas_Catalogo::filtrar( $this->ids(), '  ' ) );
		foreach ( array( 'oferta_extraescolar', 'oferta_aceptada_xunta', 'oferta_final_lista' ) as $o ) {
			$this->assertContains( $o, ANPA_Socios_Plantillas_Catalogo::filtrar( $this->ids(), 'OFERTA' ), $o );
		}
		$this->assertContains( 'rexeitamento', ANPA_Socios_Plantillas_Catalogo::filtrar( $this->ids(), 'alta non aprobada' ) );
		$this->assertContains( 'aprobacion', ANPA_Socios_Plantillas_Catalogo::filtrar( $this->ids(), 'aprobacions alta' ), 'accents do not matter' );
		$this->assertSame( array(), ANPA_Socios_Plantillas_Catalogo::filtrar( $this->ids(), 'zzzz' ) );
		// 1.114.0 paso 3: through the store (modules that are off, the old code email while untouched).
		$this->assertStringContainsString( 'array( \'ANPA_Socios_Email_Template_Store\', \'na_lista\' )', $this->src( 'includes/class-anpa-socios-email-templates-page.php' ), 'the list hides OCULTAS' );
	}

	public function test_one_title_per_template_in_the_log_and_telegram(): void {
		foreach ( ANPA_Socios_Plantillas_Catalogo::PLANTILLAS as $id => $def ) {
			$this->assertSame( $def[1], ANPA_Socios_Telegram::titulo_masivo( $id ), $id );
			$this->assertSame( $def[1], ANPA_Socios_Correos_Masivos::titulo_tag( $id ), $id );
		}
		// Every tag the mass sends write keeps a readable name.
		$this->assertSame( 'O grupo comeza', ANPA_Socios_Correos_Masivos::titulo_tag( 'grupo_comezo' ) );
		$this->assertSame( 'O grupo comeza: aviso á lista de espera', ANPA_Socios_Correos_Masivos::titulo_tag( 'grupo_espera' ) );
		$this->assertSame( 'Non se forma o grupo', ANPA_Socios_Correos_Masivos::titulo_tag( 'grupo_minimo' ) );
		$this->assertSame( 'Inicio de curso (á conta da xunta)', ANPA_Socios_Correos_Masivos::titulo_tag( 'inicio_curso_xunta' ) );
		$this->assertSame( 'Prazo de matrículas', ANPA_Socios_Correos_Masivos::titulo_tag( 'prazo_matriculas' ) );
		$this->assertSame( 'Ofertas dos colaboradores', ANPA_Socios_Correos_Masivos::titulo_tag( 'colab_semanal' ) );
		$this->assertSame( 'Prazo de matrículas', ANPA_Socios_Telegram::titulo_masivo( 'prazo_matriculas' ) );
	}

	// ── Save / state / restore ───────────────────────────────────────

	public function test_unchanged_save_does_not_mark_as_edited(): void {
		ANPA_Socios_Email_Template_Migration::seed_if_needed();
		$d = ANPA_Socios_Email_Template_Store::get_default( 'aprobacion' );

		$this->assertTrue( ANPA_Socios_Email_Template_Store::save( 'aprobacion', $d['subject'], $d['html'], $d['text'] ) );
		$this->assertSame( '', get_option( self::OPTION )['aprobacion']['modified'] );
		$this->assertFalse( ANPA_Socios_Email_Template_Store::editada( 'aprobacion' ) );
		$this->assertSame( 'Orixinal', ANPA_Socios_Email_Templates_Page::estado( 'aprobacion' ) );

		// A browser sends the textarea with CRLF: still no change.
		$this->assertTrue( ANPA_Socios_Email_Template_Store::sen_cambios( array( 'subject' => 'A', 'html' => "<p>x</p>\n<p>y</p>", 'text' => 'T' ), 'A', "<p>x</p>\r\n<p>y</p>", 'T' ) );
		$this->assertFalse( ANPA_Socios_Email_Template_Store::sen_cambios( array( 'subject' => 'A', 'html' => '<p>x</p>', 'text' => 'T' ), 'B', '<p>x</p>', 'T' ) );

		$this->assertTrue( ANPA_Socios_Email_Template_Store::save( 'aprobacion', 'Outro asunto — %s', $d['html'], $d['text'] ) );
		$this->assertNotSame( '', get_option( self::OPTION )['aprobacion']['modified'] );
		$this->assertTrue( ANPA_Socios_Email_Template_Store::editada( 'aprobacion' ) );
		$this->assertSame( 'Editada', ANPA_Socios_Email_Templates_Page::estado( 'aprobacion' ) );
	}

	public function test_save_handler_keeps_the_stored_plain_text_and_skips_unchanged(): void {
		$b = $this->fn( $this->src( 'includes/class-anpa-socios-email-template-actions.php' ), 'handle_save' );
		$this->assertStringNotContainsString( 'template_text', $b, 'the plain text left the form' );
		$this->assertStringContainsString( "\$text   = (string) ( \$actual['text'] ?? '' );", $b );
		$this->assertLessThan( $this->marker( $b, 'Store::save(' ), $this->marker( $b, 'Store::sen_cambios(' ) );
		$this->assertStringNotContainsString( 'template_text', $this->src( 'includes/class-anpa-socios-email-templates-page.php' ) );
		$this->assertStringNotContainsString( 'Previsualización', $this->src( 'includes/class-anpa-socios-email-templates-page.php' ), 'no raw %s preview' );
	}

	public function test_restore_writes_the_default_as_untouched(): void {
		$this->assertTrue( ANPA_Socios_Email_Template_Store::save( 'rexeitamento', 'Meu asunto', '<p>Meu texto %s</p>', 'x' ) );
		$this->assertTrue( ANPA_Socios_Email_Template_Store::editada( 'rexeitamento' ) );

		$this->assertTrue( ANPA_Socios_Email_Template_Store::restore( 'rexeitamento' ) );
		$d = ANPA_Socios_Email_Template_Store::get_default( 'rexeitamento' );
		$this->assertSame( $d + array( 'modified' => '' ), get_option( self::OPTION )['rexeitamento'], 'kept in the option (the legacy senders need the entry)' );
		$this->assertFalse( ANPA_Socios_Email_Template_Store::editada( 'rexeitamento' ) );
		$this->assertFalse( ANPA_Socios_Email_Template_Store::restore( 'non_existe' ) );
		$this->assertArrayNotHasKey( 'non_existe', get_option( self::OPTION ) );
	}

	public function test_restore_is_a_post_form_to_the_real_handler(): void {
		$a = $this->src( 'includes/class-anpa-socios-email-template-actions.php' );
		$this->assertStringContainsString( "add_action( 'admin_post_' . self::ACTION_RESTORE, array( __CLASS__, 'handle_restore' ) );", $a );
		$this->assertStringContainsString( "const ACTION_RESTORE = 'anpa_restore_template';", $a );
		$r = $this->fn( $a, 'handle_restore' );
		$this->assertStringContainsString( 'self::authorize( self::ACTION_RESTORE )', $r );
		$this->assertStringContainsString( 'ANPA_Socios_Email_Template_Store::restore( $template_id )', $r );
		$this->assertStringContainsString( 'self::audit( $template_id, self::AUDIT_RESTAURADA )', $r );
		$p = $this->fn( $this->src( 'includes/class-anpa-socios-email-templates-page.php' ), 'render_restore_form' );
		$this->assertStringContainsString( '<form method="post"', $p );
		$this->assertStringContainsString( 'wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );', $p );
	}

	// ── «Envíame unha proba» ─────────────────────────────────────────

	public function test_test_send_guards(): void {
		$a = $this->src( 'includes/class-anpa-socios-email-template-actions.php' );
		$this->assertStringContainsString( "add_action( 'admin_post_' . self::ACTION_PROBA, array( __CLASS__, 'handle_proba' ) );", $a );
		$au = $this->fn( $a, 'authorize' );
		$this->assertStringContainsString( 'current_user_can( self::CAP )', $au );
		$this->assertStringContainsString( 'wp_verify_nonce( $nonce, self::NONCE_ACTION )', $au );
		$this->assertStringContainsString( 'ANPA_Socios_Email_Template_Store::na_lista( $template_id )', $au );
		$this->assertSame( 'manage_options', ANPA_Socios_Email_Template_Actions::CAP );

		$h = $this->fn( $a, 'handle_proba' );
		$this->assertStringContainsString( 'self::authorize( self::ACTION_PROBA )', $h );
		$this->assertStringContainsString( 'self::destinatario_proba( self::actor() )', $h, 'only the signed-in admin' );
		$this->assertStringNotContainsString( '$_POST', $h, 'never an address from the form' );
		$this->assertStringContainsString( 'ANPA_Socios_Email::enviar_proba_plantilla( $email, $template_id )', $h );
		$this->assertStringContainsString( "self::redirect_back( \$ok ? 'proba_ok' : 'proba_erro'", $h, 'a notice on return' );
		$this->assertStringContainsString( 'wp_get_current_user()', $this->fn( $a, 'actor' ) );

		$this->assertSame( 'admin@example.org', ANPA_Socios_Email_Template_Actions::destinatario_proba( ' Admin@Example.org ' ) );
		$this->assertSame( '', ANPA_Socios_Email_Template_Actions::destinatario_proba( '' ) );
		$this->assertSame( '', ANPA_Socios_Email_Template_Actions::destinatario_proba( 'non é un correo' ) );

		// Refused before anything is sent.
		$this->assertFalse( ANPA_Socios_Email::enviar_proba_plantilla( 'non-correo', 'aprobacion' ) );
		$this->assertFalse( ANPA_Socios_Email::enviar_proba_plantilla( 'admin@example.org', 'non_existe' ) );
	}

	public function test_test_send_uses_the_stored_template_and_the_real_path(): void {
		$b = $this->fn( $this->src( 'includes/class-anpa-socios-email.php' ), 'enviar_proba_plantilla' );
		$this->assertStringContainsString( 'ANPA_Socios_Email_Template_Renderer::render( $template_id, $context )', $b, 'no template override: the stored one' );
		$this->assertStringContainsString( 'ANPA_Socios_Plantillas_Mostras::contexto( $template_id, $vars, $reais )', $b );
		$this->assertStringContainsString( 'self::reais_mostra( $template_id )', $b );
		$this->assertStringContainsString( 'self::family_context(), self::links_context()', $this->fn( $this->src( 'includes/class-anpa-socios-email.php' ), 'reais_mostra' ), 'real name, contact and links' );
		$this->assertStringContainsString( 'self::send_from_master( $to, self::asunto_proba(', $b, 'signature and plain text included' );
		$this->assertSame( '[PROBA] Benvido/a a ANPA', ANPA_Socios_Email::asunto_proba( 'Benvido/a a ANPA' ) );
		$this->assertStringContainsString( "'plantilla_proba'", $this->src( 'includes/class-anpa-socios-email-template-actions.php' ) );
	}

	public function test_audit_labels(): void {
		$this->assertArrayHasKey( 'plantilla', ANPA_Socios_Auditoria::TIPOS );
		foreach ( array( 'plantilla_gardada', 'plantilla_restaurada', 'plantilla_proba' ) as $k ) {
			$this->assertArrayHasKey( $k, ANPA_Socios_Auditoria::ACCIONS, $k );
		}
		$a = $this->src( 'includes/class-anpa-socios-email-template-actions.php' );
		$this->assertStringContainsString( "ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', self::AUDIT_TIPO, \$template_id, \$accion )", $a );
		$this->assertStringContainsString( 'self::audit( $template_id, self::AUDIT_GARDADA )', $this->fn( $a, 'handle_save' ) );
	}

	// ── Plain-text part (AltBody) ────────────────────────────────────

	public function test_alt_body_only_inside_the_plugins_send(): void {
		$m              = new stdClass();
		$m->ContentType = 'text/html';
		$m->Body        = '<p>Ola:</p><p>Mira <a href="https://example.org/">a web</a>.</p>';
		$m->AltBody     = '';

		$this->set_flag( false );
		ANPA_Socios_Email::engadir_texto_alternativo( $m );
		$this->assertSame( '', $m->AltBody, 'another plugin\'s mail is untouched' );

		$this->set_flag( true );
		ANPA_Socios_Email::engadir_texto_alternativo( $m );
		$this->assertSame( "Ola:\n\nMira a web (https://example.org/).", $m->AltBody );

		$t              = new stdClass();
		$t->ContentType = 'text/plain';
		$t->Body        = 'Só texto';
		$t->AltBody     = '';
		ANPA_Socios_Email::engadir_texto_alternativo( $t );
		$this->assertSame( '', $t->AltBody, 'not for a plain-text message' );
	}

	public function test_alt_body_hook_wraps_only_the_wp_mail_of_send_from_master(): void {
		$src = $this->src( 'includes/class-anpa-socios-email.php' );
		$b   = $this->fn( $src, 'send_from_master' );
		$add = $this->marker( $b, "add_action( 'phpmailer_init', array( __CLASS__, 'engadir_texto_alternativo' ) );" );
		$on  = $this->marker( $b, 'self::$texto_alternativo = true;' );
		$mail = $this->marker( $b, 'wp_mail( $to,' );
		$fin = $this->marker( $b, 'finally' );
		$rem = $this->marker( $b, "remove_action( 'phpmailer_init', array( __CLASS__, 'engadir_texto_alternativo' ) );" );
		$off = $this->marker( $b, 'self::$texto_alternativo = false;' );
		$this->assertLessThan( $mail, $add );
		$this->assertLessThan( $mail, $on );
		$this->assertLessThan( $rem, $fin );
		$this->assertLessThan( $off, $fin );
		$this->assertSame( 1, preg_match_all( "/add_action\\( 'phpmailer_init'/", $src ), 'no permanent hook' );
		$this->assertStringContainsString( 'ANPA_Socios_Correo_Texto::desde_html( $html )', $this->fn( $src, 'engadir_texto_alternativo' ) );
	}

	// ── The six rewritten defaults ───────────────────────────────────

	public function test_six_defaults_have_the_new_texts_and_the_same_variables(): void {
		$s = static function ( string $id ): array {
			return ANPA_Socios_Email_Template_Store::get_default( $id );
		};
		$this->assertSame( 'Nova alta pendente de aprobación — %s', $s( 'pendente_aprobacion' )['subject'] );
		$this->assertStringContainsString( 'Unha familia pediu a alta como socia e agarda a vosa aprobación:', $s( 'pendente_aprobacion' )['html'] );
		$this->assertStringContainsString( '<a href="%s">Revisar en Aprobacións</a>', $s( 'pendente_aprobacion' )['html'] );

		$this->assertSame( 'A túa alta foi aprobada — %s', $s( 'aprobacion' )['subject'] );
		$this->assertStringStartsWith( '<p>Ola:</p><p>A directiva aprobou a túa solicitude: xa es socio/a da asociación. Benvido/a!</p>', $s( 'aprobacion' )['html'] );
		$this->assertStringContainsString( 'Para entrar non hai contrasinal: cada vez enviámosche un código ao teu correo.', $s( 'aprobacion' )['html'] );
		$this->assertStringEndsWith( '<p>Para calquera dúbida, responde a este correo.</p>', $s( 'aprobacion' )['html'] );

		$this->assertSame( 'Benvido/a a %s', $s( 'benvida_alta' )['subject'], 'subject unchanged' );
		$this->assertStringStartsWith( '<p>O teu rexistro en %s está completo: xa es socio/a. Benvido/a!</p>', $s( 'benvida_alta' )['html'] );

		$this->assertSame( 'A túa solicitude de alta — %s', $s( 'rexeitamento' )['subject'] );
		$this->assertSame( '<p>A directiva revisou a túa solicitude de alta como socio/a e, polo de agora, non puido aceptala.</p><p>Se cres que é un erro ou queres coñecer o motivo, escribe a %s e miramos o teu caso.</p>', $s( 'rexeitamento' )['html'] );

		$this->assertSame( 'Solicitude de reactivación de socio/a — %s', $s( 'reactivacion' )['subject'] );
		$this->assertSame( '<p>Unha antiga familia socia pediu volver á asociación e agarda a vosa aprobación:</p><p>Correo: %s</p><p>Podedes revisala en Xestión → Operacións → Aprobacións.</p>', $s( 'reactivacion' )['html'] );

		$this->assertSame( 'Solicitude de baixa de socio/a — %s', $s( 'baixa_socio' )['subject'] );
		$this->assertStringContainsString( 'Mentres non a confirmedes segue sendo socia. Podedes revisala en Xestión → Operacións → Aprobacións.', $s( 'baixa_socio' )['html'] );

		// Positional order of the variables: unchanged (customised copies keep rendering the same).
		$v = static function ( string $id ): array {
			return ANPA_Socios_Email_Template_Store::get_variables( $id );
		};
		$a = array( 'association_name' );
		$this->assertSame( array( 'subject' => $a, 'html' => array( 'nome', 'email_socio', 'login_url' ), 'text' => array( 'nome', 'email_socio', 'login_url' ) ), $v( 'pendente_aprobacion' ) );
		$this->assertSame( array( 'subject' => $a, 'html' => array( 'login_url', 'login_url' ), 'text' => array( 'login_url' ) ), $v( 'aprobacion' ) );
		$this->assertSame( array( 'subject' => $a, 'html' => array( 'association_name', 'login_url', 'login_url' ), 'text' => array( 'association_name', 'login_url' ) ), $v( 'benvida_alta' ) );
		$this->assertSame( array( 'subject' => $a, 'html' => array( 'contact_email' ), 'text' => array( 'contact_email' ) ), $v( 'rexeitamento' ) );
		$this->assertSame( array( 'subject' => $a, 'html' => array( 'email_socio' ), 'text' => array( 'email_socio' ) ), $v( 'reactivacion' ) );
		$this->assertSame( array( 'subject' => $a, 'html' => array( 'nome', 'apelidos', 'email_socio' ), 'text' => array( 'nome', 'apelidos', 'email_socio' ) ), $v( 'baixa_socio' ) );
	}

	public function test_every_default_renders_without_a_stray_placeholder(): void {
		foreach ( $this->ids() as $id ) {
			$r = $this->render_mostra( $id );
			foreach ( array( 'subject', 'html', 'text' ) as $f ) {
				$this->assertSame( 0, preg_match( '/%(?:\d+\$)?[sd]/', $r[ $f ] ), $id . '.' . $f . ': ' . $r[ $f ] );
			}
		}
		$r = $this->render_mostra( 'aprobacion' );
		$this->assertStringContainsString( '<a href="https://example.org/area/">https://example.org/area/</a>', $r['html'], 'the area link is a link now' );
		$r = $this->render_mostra( 'benvida_alta' );
		$this->assertStringContainsString( 'O teu rexistro en ANPA Proba está completo', $r['html'] );
		$this->assertStringContainsString( '<a href="https://example.org/area/">https://example.org/area/</a>', $r['html'] );
		$r = $this->render_mostra( 'rexeitamento' );
		$this->assertStringContainsString( 'escribe a xunta@example.org e miramos', $r['html'] );
		$this->assertSame( 'A túa solicitude de alta — ANPA Proba', $r['subject'] );
	}

	public function test_pendente_links_to_aprobacions(): void {
		$src = $this->src( 'includes/class-anpa-socios-email.php' );
		$b   = $this->fn( $src, 'enviar_aviso_pendente_aprobacion' );
		$this->assertStringContainsString( '$settings_url = self::aprobacions_url();', $b );
		$this->assertStringNotContainsString( 'page=anpa-socios-settings', $b );
		$u = $this->fn( $src, 'aprobacions_url' );
		$this->assertStringContainsString( "self::xestion_url( 'aprobacions' )", $u );
		$this->assertStringContainsString( "admin.php?page=anpa-socios-management&section=aprobacions", $u );
		$this->assertSame( 'aprobacions', ANPA_Socios_Admin_Nav::active_management_section( 'aprobacions' ), 'the real section slug' );
		$this->assertSame( 'xestion', ANPA_Socios_Admin_Nav::paxina_da_seccion( 'aprobacions' ), 'on the Xestión page' );
	}

	public function test_customised_copies_keep_their_text_and_untouched_ones_follow(): void {
		$vello_editado = array( 'subject' => 'Solicitude aprobada — %s', 'html' => '<p>O noso texto: %s</p>', 'text' => 'T %s', 'modified' => '2026-10-01 10:00:00' );
		$vello_intacto = array( 'subject' => 'Actualización da solicitude de socio — %s', 'html' => '<p>Vello %s</p>', 'text' => 'Vello %s', 'modified' => '' );
		update_option( self::OPTION, array( 'aprobacion' => $vello_editado, 'rexeitamento' => $vello_intacto ) );

		$this->assertSame( 1, ANPA_Socios_Email_Template_Migration::refresh_unmodified() );
		$o = get_option( self::OPTION );
		$this->assertSame( $vello_editado, $o['aprobacion'], 'byte for byte' );
		$this->assertSame( ANPA_Socios_Email_Template_Store::get_default( 'rexeitamento' ) + array( 'modified' => '' ), $o['rexeitamento'] );

		// The customised copy renders exactly as before: same variables, same order.
		$r = ANPA_Socios_Email_Template_Renderer::render( 'aprobacion', array( 'association_name' => 'ANPA', 'login_url' => 'https://example.org/a/' ) );
		$this->assertSame( 'Solicitude aprobada — ANPA', $r['subject'] );
		$this->assertSame( '<p>O noso texto: https://example.org/a/</p>', $r['html'] );
	}

	// ── Screen and help ──────────────────────────────────────────────

	public function test_screen_lists_real_variables_and_offers_the_test(): void {
		$p = $this->src( 'includes/class-anpa-socios-email-templates-page.php' );
		$this->assertStringNotContainsString( "'{{'", $p );
		$this->assertStringContainsString( 'self::render_variables( $id, $vars[\'html\'] ?? array() );', $p );
		$this->assertStringContainsString( 'ANPA_Socios_Email_Template_Actions::ACTION_PROBA', $p );
		$this->assertStringContainsString( 'Envíame unha proba', $p );
		$this->assertStringContainsString( 'self::QS_BUSCAR', $p );
		$this->assertStringContainsString( "\$ficha['cando']", $p );
		$this->assertStringContainsString( "\$ficha['destinatarios']", $p );
		$this->assertStringContainsString( "\$ficha['descricion']", $p );
		$this->assertStringNotContainsString( "'<br><code>' . esc_html( \$id )", $p, 'no internal code' );

		$ax = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringNotContainsString( 'teñen vista previa', $ax );
		$this->assertStringContainsString( '«Envíame unha proba» manda o correo gardado só ao teu correo', $ax );
		foreach ( array( 'anpa-socios.php', 'tests/bootstrap.php' ) as $f ) {
			$this->assertStringContainsString( 'class-anpa-socios-plantillas-mostras.php', $this->src( $f ), $f );
			$this->assertStringContainsString( 'class-anpa-socios-correo-texto.php', $this->src( $f ), $f );
		}
	}
}
