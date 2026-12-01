<?php
/**
 * 1.117.0 (logic review) — email templates:
 *
 * - L2: a template that was only «saved without changes» until 1.113.0
 *   (stored with a `modified` date but a built-in text) goes back to
 *   untouched, once; a real edit is never touched;
 * - L5: «Restaurar» stores the built-in text in the SITE language.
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
// Locale stubs: they only switch when a test asks for it (otherwise they
// behave as a site whose admin uses the site language).
if ( ! function_exists( 'get_locale' ) ) {
	function get_locale() {
		$GLOBALS['anpa_1117_locale'][] = 'get_locale';
		return 'gl_ES';
	}
}
if ( ! function_exists( 'switch_to_locale' ) ) {
	function switch_to_locale( $locale ) {
		$GLOBALS['anpa_1117_locale'][] = 'switch:' . $locale;
		return ! empty( $GLOBALS['anpa_1117_cambia'] );
	}
}
if ( ! function_exists( 'restore_previous_locale' ) ) {
	function restore_previous_locale() {
		$GLOBALS['anpa_1117_locale'][] = 'restore';
		return true;
	}
}

final class Test_ANPA_Socios_Revision_1117_Plantillas extends TestCase {

	const OPTION = 'anpa_socios_email_templates';

	protected function setUp(): void {
		parent::setUp();
		delete_option( self::OPTION );
		delete_option( ANPA_Socios_Email_Template_Migration::MARCAS_OPTION );
		delete_option( ANPA_Socios_Email_Template_Migration::REFRESH_OPTION );
		$GLOBALS['anpa_1117_locale'] = array();
		$GLOBALS['anpa_1117_cambia'] = false;
	}

	protected function tearDown(): void {
		delete_option( self::OPTION );
		delete_option( ANPA_Socios_Email_Template_Migration::MARCAS_OPTION );
		delete_option( ANPA_Socios_Email_Template_Migration::REFRESH_OPTION );
		unset( $GLOBALS['anpa_1117_locale'], $GLOBALS['anpa_1117_cambia'] );
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	/** @return array<string,string> */
	private function marcada( array $t ): array {
		return array( 'subject' => $t['subject'], 'html' => $t['html'], 'text' => $t['text'], 'modified' => '2026-05-10 09:00:00' );
	}

	// ── L2 ───────────────────────────────────────────────────────────

	public function test_only_built_in_texts_lose_the_edited_mark(): void {
		ANPA_Socios_Email_Template_Migration::seed_if_needed();
		$actuais = ANPA_Socios_Email_Template_Store::get_all_defaults();
		$vellos  = ANPA_Socios_Email_Template_Migration::defaults_1113();
		$o       = get_option( self::OPTION );

		// Saved unchanged in 1.113.0: the 1.113.0 text (the browser sent CRLF).
		$o['aprobacion']           = $this->marcada( $vellos['aprobacion'] );
		$o['aprobacion']['text']   = str_replace( "\n", "\r\n", $o['aprobacion']['text'] );
		// Saved unchanged: a text that did not change in 1.114.0.
		$o['baixa_socio_confirmada'] = $this->marcada( $actuais['baixa_socio_confirmada'] );
		// The old shared code email (it decides which code template is sent).
		$o['verification_code']    = $this->marcada( $actuais['verification_code'] );
		// Real edits: one word, one space, the body only.
		$o['rexeitamento']         = $this->marcada( $vellos['rexeitamento'] );
		$o['rexeitamento']['subject'] .= ' ';
		$o['reactivacion']         = $this->marcada( $vellos['reactivacion'] );
		$o['reactivacion']['html'] = '<p>Unha familia (%s) quere volver.</p>';
		$o['baixa_socio']          = $this->marcada( $actuais['baixa_socio'] );
		$o['baixa_socio']['text']  = $actuais['baixa_socio']['text'] . "\nGrazas.";
		update_option( self::OPTION, $o );
		$editadas = array( 'rexeitamento' => $o['rexeitamento'], 'reactivacion' => $o['reactivacion'], 'baixa_socio' => $o['baixa_socio'] );

		$this->assertSame( 3, ANPA_Socios_Email_Template_Migration::quitar_marcas_sen_cambios() );
		$d = get_option( self::OPTION );
		foreach ( array( 'aprobacion', 'baixa_socio_confirmada', 'verification_code' ) as $id ) {
			$this->assertSame( $actuais[ $id ] + array( 'modified' => '' ), $d[ $id ], $id . ': untouched, with the current text' );
			$this->assertFalse( ANPA_Socios_Email_Template_Store::editada( $id ), $id );
		}
		foreach ( $editadas as $id => $t ) {
			$this->assertSame( $t, $d[ $id ], $id . ': a real edit stays byte for byte' );
			$this->assertTrue( ANPA_Socios_Email_Template_Store::editada( $id ) );
		}
		$this->assertSame( '1', get_option( ANPA_Socios_Email_Template_Migration::MARCAS_OPTION ) );

		// Once: a later «edit» that happens to be a built-in text is the junta's choice.
		$d['aprobacion'] = $this->marcada( $vellos['aprobacion'] );
		update_option( self::OPTION, $d );
		$this->assertSame( 0, ANPA_Socios_Email_Template_Migration::quitar_marcas_sen_cambios() );
		$this->assertSame( $d, get_option( self::OPTION ) );
		// Idempotent even without the flag.
		delete_option( ANPA_Socios_Email_Template_Migration::MARCAS_OPTION );
		$d['aprobacion'] = $actuais['aprobacion'] + array( 'modified' => '' );
		update_option( self::OPTION, $d );
		$this->assertSame( 0, ANPA_Socios_Email_Template_Migration::quitar_marcas_sen_cambios() );
		$this->assertSame( $d, get_option( self::OPTION ) );
	}

	public function test_migrate_runs_it_before_the_refresh(): void {
		ANPA_Socios_Email_Template_Migration::seed_if_needed();
		$o               = get_option( self::OPTION );
		$o['aprobacion'] = $this->marcada( ANPA_Socios_Email_Template_Migration::defaults_1113()['aprobacion'] );
		update_option( self::OPTION, $o );
		$r = ANPA_Socios_Email_Template_Migration::migrate();
		$this->assertFalse( $r['seeded'] );
		$this->assertSame( 1, $r['desmarcadas'] );
		$this->assertSame( 0, $r['refreshed'], 'it already carries the current text' );
		$this->assertSame( 0, ANPA_Socios_Email_Template_Migration::migrate()['desmarcadas'] );
		$m = $this->src( 'includes/class-anpa-socios-email-template-migration.php' );
		$this->assertLessThan( strpos( $m, "'refreshed'   => \$seeded ? 0 : self::refresh_unmodified()," ), strpos( $m, '$desmarcadas = $seeded ? 0 : self::quitar_marcas_sen_cambios();' ) );
		// Wired where the template migration already runs on every admin request.
		$this->assertStringContainsString( 'ANPA_Socios_Email_Template_Migration::migrate();', $this->src( 'anpa-socios.php' ) );
	}

	public function test_the_1113_texts_are_the_old_ones_of_the_six_rewritten_templates(): void {
		$vellos  = ANPA_Socios_Email_Template_Migration::defaults_1113();
		$actuais = ANPA_Socios_Email_Template_Store::get_all_defaults();
		$this->assertSame( array( 'baixa_socio', 'reactivacion', 'pendente_aprobacion', 'aprobacion', 'benvida_alta', 'rexeitamento' ), array_keys( $vellos ) );
		foreach ( $vellos as $id => $t ) {
			$this->assertNotSame( $actuais[ $id ], $t, $id . ' changed in 1.114.0' );
			$vars = ANPA_Socios_Email_Template_Store::get_variables( $id );
			foreach ( array( 'subject', 'html', 'text' ) as $k ) {
				// The 1.113.0 HTML wrote «%%s» inside sprintf(): one placeholder survived where two were meant.
				$this->assertLessThanOrEqual( count( $vars[ $k ] ), substr_count( $t[ $k ], '%s' ), $id . ' ' . $k );
				$this->assertGreaterThanOrEqual( 1, substr_count( $t[ $k ], '%s' ), $id . ' ' . $k );
			}
		}
		// Verbatim from the 1.113.0 store (commit 663aaa9), with its sprintf() quirk.
		$this->assertSame( 'Solicitude aprobada — %s', $vellos['aprobacion']['subject'] );
		$this->assertSame( '<p>Parabéns! A túa solicitude de socio foi aprobada.</p><p>Podes acceder á túa área aquí: %s</p>', $vellos['aprobacion']['html'] );
		$this->assertSame( "Parabéns! A túa solicitude de socio foi aprobada.\n\nPodes acceder á tua área aquí:\n%s", $vellos['aprobacion']['text'] );
		$this->assertSame( '<p>Un socio (%s) solicitou a reactivación.</p>', $vellos['reactivacion']['html'] );
		$this->assertSame( "Un novo socio está pendente de aprobación:\n\n%s (%s)\n\nRevisar no panel de administración:\n%s", $vellos['pendente_aprobacion']['text'] );
		$this->assertSame( '<p>Benvido/a a %s! O teu rexistro está completo.</p><p>Accede á túa área de socio: %s</p>', $vellos['benvida_alta']['html'] );
	}

	public function test_built_in_text_comparison(): void {
		$t = array( 'subject' => 'A', 'html' => "<p>B</p>\n<p>C</p>", 'text' => "B\nC" );
		$this->assertTrue( ANPA_Socios_Email_Template_Migration::de_fabrica( array( 'subject' => 'A', 'html' => "<p>B</p>\r\n<p>C</p>", 'text' => "B\r\nC" ), array( null, $t ) ) );
		$this->assertFalse( ANPA_Socios_Email_Template_Migration::de_fabrica( array( 'subject' => 'A ', 'html' => $t['html'], 'text' => $t['text'] ), array( $t ) ) );
		$this->assertFalse( ANPA_Socios_Email_Template_Migration::de_fabrica( array( 'subject' => 'A', 'html' => $t['html'], 'text' => '' ), array( $t ) ) );
		$this->assertFalse( ANPA_Socios_Email_Template_Migration::de_fabrica( $t, array() ) );
	}

	public function test_both_languages_are_compared(): void {
		$GLOBALS['anpa_1117_cambia'] = true;
		update_option( self::OPTION, array( 'aprobacion' => $this->marcada( ANPA_Socios_Email_Template_Migration::defaults_1113()['aprobacion'] ) ) );
		$this->assertSame( 1, ANPA_Socios_Email_Template_Migration::quitar_marcas_sen_cambios() );
		$this->assertSame( array( 'get_locale', 'switch:gl_ES', 'restore' ), $GLOBALS['anpa_1117_locale'], 'the site language, then back' );
	}

	// ── L5 ───────────────────────────────────────────────────────────

	public function test_restore_uses_the_site_language(): void {
		$GLOBALS['anpa_1117_cambia'] = true;
		update_option( self::OPTION, array( 'aprobacion' => array( 'subject' => 'X', 'html' => 'Y', 'text' => 'Z', 'modified' => '2026-01-01 00:00:00' ) ) );
		$this->assertTrue( ANPA_Socios_Email_Template_Store::restore( 'aprobacion' ) );
		$this->assertSame( array( 'get_locale', 'switch:gl_ES', 'restore' ), $GLOBALS['anpa_1117_locale'] );
		$this->assertSame( ANPA_Socios_Email_Template_Store::get_default( 'aprobacion' ) + array( 'modified' => '' ), get_option( self::OPTION )['aprobacion'] );

		// Already the site language: nothing to restore afterwards.
		$GLOBALS['anpa_1117_locale'] = array();
		$GLOBALS['anpa_1117_cambia'] = false;
		$this->assertTrue( ANPA_Socios_Email_Template_Store::restore( 'aprobacion' ) );
		$this->assertSame( array( 'get_locale', 'switch:gl_ES' ), $GLOBALS['anpa_1117_locale'] );

		$s = (string) file_get_contents( dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-email-template-store.php' );
		$i = strpos( $s, 'public static function restore(' );
		$b = substr( $s, (int) $i, (int) strpos( $s, "\n\t}\n", (int) $i ) - (int) $i );
		$this->assertLessThan( strpos( $b, '$default = self::get_default( $id );' ), strpos( $b, 'switch_to_locale( get_locale() )' ) );
		$this->assertLessThan( strpos( $b, 'restore_previous_locale();' ), strpos( $b, '$default = self::get_default( $id );' ) );
	}
}
