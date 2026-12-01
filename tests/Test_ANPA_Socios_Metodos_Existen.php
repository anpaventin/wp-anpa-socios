<?php
/**
 * 1.110.0: no class calls one of its own methods that does not exist.
 *
 * A source check over every PHP file of the plugin: each `self::name(` or
 * `static::name(` must have a `function name(` in the same file. It exists
 * because 1.65.0 deleted `grupos_estado_inclue_deshabilitado()` while the
 * 1.40.0 migration kept calling it, and nobody noticed for 45 versions:
 * only an install from scratch (or «Borrar base de datos») ran that path,
 * and it ended in a fatal error.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Metodos_Existen extends TestCase {

	/**
	 * @return array<int,string> PHP files of the plugin (not tests, not vendor).
	 */
	private function ficheiros(): array {
		$raiz = dirname( __DIR__ );
		$out  = array( $raiz . '/anpa-socios.php', $raiz . '/uninstall.php' );
		$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $raiz . '/includes', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( $f->isFile() && 'php' === strtolower( $f->getExtension() ) ) {
				$out[] = $f->getPathname();
			}
		}
		sort( $out );

		return $out;
	}

	public function test_every_own_method_called_is_defined_in_the_same_file(): void {
		$ficheiros = $this->ficheiros();
		$this->assertGreaterThan( 100, count( $ficheiros ), 'the plugin files were found' );
		$faltan = array();
		foreach ( $ficheiros as $f ) {
			$s = (string) file_get_contents( $f );
			preg_match_all( '/function\s+&?\s*([A-Za-z_0-9]+)\s*\(/', $s, $d );
			$definidas = array_flip( $d[1] );
			// A class that extends another may call inherited methods: none does
			// today, so this stays strict; relax it here if that ever changes.
			if ( 1 === preg_match( '/\bclass\s+\w+\s+extends\s+/', $s ) ) {
				continue;
			}
			preg_match_all( '/\b(?:self|static)::([a-z_][A-Za-z_0-9]*)\s*\(/', $s, $m, PREG_OFFSET_CAPTURE );
			foreach ( $m[1] as $c ) {
				if ( ! isset( $definidas[ $c[0] ] ) ) {
					$faltan[] = basename( $f ) . ':' . ( substr_count( $s, "\n", 0, (int) $c[1] ) + 1 ) . ' ' . $c[0] . '()';
				}
			}
		}
		$this->assertSame( array(), $faltan, 'methods called on the own class that do not exist' );
	}

	public function test_the_helper_of_the_1_40_0_migration_is_back(): void {
		$s = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-db.php' );
		$this->assertSame( 1, substr_count( $s, 'private static function grupos_estado_inclue_deshabilitado(): bool {' ) );
		$this->assertSame( 2, substr_count( $s, 'self::grupos_estado_inclue_deshabilitado()' ) );
	}
}
