<?php
/**
 * 1.112.0: the texts of a module definition are resolved when they are
 * shown, not when the module registers.
 *
 * Modules register while the plugin loads, before WordPress may load the
 * translations; asking for a translated text there raises the «translation
 * loading was triggered too early» notice (WordPress 6.7+). Found on the
 * test container when the first build of the registry was installed.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-modulos-regras.php';

final class Test_ANPA_Socios_Modulos_Textos extends TestCase {

	public function test_texts_may_be_closures_and_are_not_called_at_registration(): void {
		$chamadas = 0;
		$def      = ANPA_Socios_Modulos_Regras::normalizar(
			'proba',
			array(
				'nome'        => static function () use ( &$chamadas ) {
					++$chamadas;
					return ' Nome de proba ';
				},
				'descricion'  => static function () use ( &$chamadas ) {
					++$chamadas;
					return 'Descrición de proba.';
				},
				'recomendado' => array(
					'valor'  => true,
					'motivo' => static function () use ( &$chamadas ) {
						++$chamadas;
						return 'Porque si.';
					},
				),
			)
		);
		$this->assertIsArray( $def );
		$this->assertSame( 0, $chamadas, 'registering asks for no text' );
		$t = ANPA_Socios_Modulos_Regras::textos( $def );
		$this->assertSame( 3, $chamadas );
		$this->assertSame( 'Nome de proba', $t['nome'] );
		$this->assertSame( 'Descrición de proba.', $t['descricion'] );
		$this->assertSame( 'Porque si.', $t['recomendado']['motivo'] );
		$this->assertTrue( $t['recomendado']['valor'] );
	}

	public function test_plain_strings_still_work_and_are_never_taken_for_function_names(): void {
		// «date» and «time» are PHP functions: as texts they must stay texts.
		$def = ANPA_Socios_Modulos_Regras::normalizar( 'proba', array( 'nome' => 'date', 'descricion' => 'time' ) );
		$this->assertIsArray( $def );
		$t = ANPA_Socios_Modulos_Regras::textos( $def );
		$this->assertSame( 'date', $t['nome'] );
		$this->assertSame( 'time', $t['descricion'] );
		$this->assertSame( '', $t['recomendado']['motivo'] );
	}

	public function test_a_definition_without_name_or_description_is_refused(): void {
		$this->assertSame( 'nome', ANPA_Socios_Modulos_Regras::normalizar( 'proba', array( 'descricion' => 'x' ) ) );
		$this->assertSame( 'nome', ANPA_Socios_Modulos_Regras::normalizar( 'proba', array( 'nome' => 12, 'descricion' => 'x' ) ) );
		$this->assertSame( 'descricion', ANPA_Socios_Modulos_Regras::normalizar( 'proba', array( 'nome' => 'x', 'descricion' => '  ' ) ) );
	}

	public function test_a_closure_that_gives_nothing_falls_back_to_the_id(): void {
		$def = ANPA_Socios_Modulos_Regras::normalizar( 'proba', array( 'nome' => static function () { return ''; }, 'descricion' => static function () { return null; } ) );
		$this->assertIsArray( $def );
		$t = ANPA_Socios_Modulos_Regras::textos( $def );
		$this->assertSame( 'proba', $t['nome'] );
		$this->assertSame( '', $t['descricion'] );
	}

	public function test_the_two_modules_register_without_asking_for_a_translation(): void {
		foreach ( array( 'includes/class-anpa-socios-colab-modulo.php', 'includes/class-anpa-socios-extraescolares-modulo.php' ) as $f ) {
			$s = (string) file_get_contents( dirname( __DIR__ ) . '/' . $f );
			$a = strpos( $s, 'public static function rexistrar(): void {' );
			$this->assertNotFalse( $a, $f );
			$b    = strpos( $s, "\n\t}\n", (int) $a );
			$bloc = substr( $s, (int) $a, (int) $b - (int) $a );
			// Every translated text of the definition sits inside a closure.
			$this->assertSame( 0, preg_match( "/=>\\s*__\\(/", $bloc ), $f . ': a text is translated while registering' );
			$this->assertSame( 3, substr_count( $bloc, 'static function () {' ), $f );
		}
		// The rules read the definition as registered; only what is shown resolves the texts.
		$r = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-modulos.php' );
		$a = strpos( $r, 'public static function activo( string $id ): bool {' );
		$this->assertNotFalse( $a );
		$this->assertStringContainsString( '$def = self::bruta( $id );', substr( $r, (int) $a, 200 ) );
	}
}
