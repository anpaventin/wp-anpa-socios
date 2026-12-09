<?php
/**
 * 1.137.0 (T14): dead code removed: the legacy #anpa-mgmt-message container,
 * admin-compact.css and renderGrupoMatriculas(). Static source tests.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Limpeza_1137 extends TestCase {

	/** @return string[] Files under a directory of the plugin (relative dir). */
	private function files( string $dir ): array {
		$out = array();
		$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/' . $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( $f->isFile() ) {
				$out[] = $f->getPathname();
			}
		}
		return $out;
	}

	/** @param string[] $dirs */
	private function assertAbsent( string $needle, array $dirs ): void {
		foreach ( $dirs as $dir ) {
			foreach ( $this->files( $dir ) as $path ) {
				$this->assertStringNotContainsString( $needle, (string) file_get_contents( $path ), $path );
			}
		}
	}

	public function test_the_legacy_message_container_is_gone(): void {
		$this->assertAbsent( 'anpa-mgmt-message', array( 'includes', 'assets' ) );
	}

	public function test_admin_compact_css_is_gone_and_unreferenced(): void {
		$this->assertFileDoesNotExist( dirname( __DIR__ ) . '/assets/css/admin-compact.css' );
		$this->assertAbsent( 'admin-compact', array( 'includes', 'assets' ) );
		$this->assertStringNotContainsString( 'admin-compact', (string) file_get_contents( dirname( __DIR__ ) . '/anpa-socios.php' ) );
	}

	public function test_render_grupo_matriculas_is_gone(): void {
		$this->assertAbsent( 'renderGrupoMatriculas', array( 'assets' ) );
	}

	public function test_toast_still_works_without_the_legacy_element(): void {
		$js = (string) file_get_contents( dirname( __DIR__ ) . '/assets/js/admin-management.js' );
		$this->assertStringContainsString( "toastEl.className = 'anpa-ui-toast';", $js );
		$this->assertStringContainsString( "if (!text) { return; }", $js );
	}
}
