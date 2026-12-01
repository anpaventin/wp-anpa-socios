<?php
/**
 * 1.111.0: what the independent review of the menu reorganisation found —
 * buttons and forms that still pointed to the place things used to be.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-correos-masivos.php';

final class Test_ANPA_Socios_Menu_Fase1_Revision extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	public function test_mass_emails_that_change_the_course_point_to_curso_e_prazos(): void {
		$onde = array();
		foreach ( ANPA_Socios_Correos_Masivos::catalogo() as $c ) {
			$onde[ $c['id'] ] = $c['onde'];
		}
		foreach ( array( 'comezo_curso', 'ventas', 'fin_curso' ) as $id ) {
			$this->assertSame( 'curso-prazos', $onde[ $id ], $id );
		}
		// The management app knows how to name and open that place.
		$this->assertStringContainsString( "'curso-prazos': 'Extraescolares → Curso e prazos'", $this->src( 'assets/js/admin-management.js' ) );
	}

	public function test_forms_go_back_to_the_screen_they_are_on(): void {
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		// «Aplicar» of the child-level update: Curso e centro → Ferramentas.
		$i = strpos( $s, 'name="action" value="anpa_socios_apply_child_levels"' );
		$this->assertNotFalse( $i );
		$form = substr( $s, (int) $i, 400 );
		$this->assertStringContainsString( 'name="tab" value="curso-centro"', $form );
		$this->assertStringContainsString( 'name="section" value="ferramentas"', $form );
		// The update channel: Estado e actualizacións.
		$i = strpos( $s, 'name="anpa_prerelease_form" value="1"' );
		$this->assertNotFalse( $i );
		$this->assertStringContainsString( 'name="tab" value="estado"', substr( $s, (int) $i, 200 ) );
	}

	public function test_templates_page_keeps_the_menu_open_and_has_a_title(): void {
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringContainsString( "add_filter( 'parent_file', array( __CLASS__, 'menu_pai_das_plantillas' ) );", $s );
		$this->assertStringContainsString( "add_filter( 'submenu_file', array( __CLASS__, 'menu_fillo_das_plantillas' ) );", $s );
		$this->assertStringContainsString( 'return self::na_paxina_de_plantillas() ? self::SETTINGS_SLUG : $submenu_file;', $s );
	}

	public function test_links_sent_on_to_the_other_page_are_encoded(): void {
		$s = $this->src( 'includes/class-anpa-socios-admin-management-page.php' );
		$i = strpos( $s, 'function redirect_seccion_doutra_paxina(' );
		$this->assertNotFalse( $i );
		$fn = substr( $s, (int) $i, 1400 );
		$this->assertStringContainsString( 'if ( is_scalar( $v ) ) {', $fn );
		$this->assertStringContainsString( 'rawurlencode( sanitize_text_field( (string) $v ) )', $fn );
		$this->assertStringContainsString( 'wp_safe_redirect(', $fn );
	}
}
