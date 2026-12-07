<?php
/**
 * 1.133.0 (S6, S5): «Familias» group tab, real navigation routes in notices and emails,
 * «Revisión semanal de aprobacións» subject, and the Matrículas listing refresh after
 * «Rexeitar» / «Confirmar».
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Nomes_Rutas_1133 extends TestCase {

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	public function test_inner_group_tab_is_familias_with_same_slug_and_sections(): void {
		$s = ANPA_Socios_Admin_Nav::management_sections();
		$this->assertSame( 'Familias', $s['socios']['label'] );
		$this->assertSame( array( 'socios' => 'Socios/as', 'fillos' => 'Fillos/as' ), $s['socios']['sections'] );
		$this->assertSame( 'Socios', ANPA_Socios_Admin_Nav::native_management_page()['menu_label'] );
	}

	public function test_routes_name_the_real_path_in_each_changed_file(): void {
		$casos = array(
			'includes/class-anpa-socios-admin-settings.php'          => 'vive en Socios → Familias → Socios/as',
			'includes/lib/class-anpa-socios-email-template-store.php' => 'Podedes revisala en Socios → Operacións → Aprobacións.',
			'includes/lib/class-anpa-socios-plantillas-catalogo.php'  => 'Cando a directiva aproba unha alta en Socios → Operacións → Aprobacións.',
			'includes/lib/class-anpa-socios-aviso-semanal.php'        => 'deberían cambialo en Socios → Familias → Socios/as',
			'includes/class-anpa-socios-season-service.php'           => 'ir a Extraescolares → Matrículas',
			'includes/class-anpa-socios-admin-grupos-handler.php'     => 'pecha o prazo en Extraescolares → Matrículas antes de avisar',
		);
		foreach ( $casos as $rel => $texto ) {
			$this->assertStringContainsString( $texto, $this->src( $rel ), $rel );
			$this->assertStringNotContainsString( 'Xestión →', preg_replace( '#^\s*(//|\*|/\*\*).*$#m', '', $this->src( $rel ) ), $rel );
		}
	}

	public function test_weekly_review_subject_is_aprobacions_everywhere(): void {
		$store = $this->src( 'includes/lib/class-anpa-socios-email-template-store.php' );
		$this->assertStringContainsString( "'Revisión semanal de aprobacións: aprobacións pendentes (%s) — %s'", $store );
		$this->assertStringContainsString( 'Resumo semanal de Socios → Operacións → Aprobacións:', $store );
		$this->assertStringContainsString( "'Revisión semanal de aprobacións'", $this->src( 'includes/class-anpa-socios-email.php' ) );
		$this->assertStringContainsString( "'Revisión semanal de aprobacións (luns ás 10:00)'", $this->src( 'includes/lib/class-anpa-socios-avisos-xunta.php' ) );
		foreach ( array( 'includes/lib/class-anpa-socios-email-template-store.php', 'includes/class-anpa-socios-email.php', 'includes/lib/class-anpa-socios-avisos-xunta.php' ) as $rel ) {
			$this->assertStringNotContainsString( 'Revisión semanal de Xestión', $this->src( $rel ), $rel );
		}
	}

	public function test_panel_de_xestion_anpa_is_kept_in_emails(): void {
		$e = $this->src( 'includes/class-anpa-socios-email.php' );
		$this->assertSame( 3, substr_count( $e, 'no panel de Xestión ANPA' ) );
		$this->assertStringContainsString( 'na sección de Xestión ANPA da área de socios', $e );
	}

	public function test_reject_and_confirm_success_reload_the_matriculas_listing(): void {
		$js = $this->src( 'assets/js/admin-management.js' );
		// The Matrículas screen passes the listing reload (the one «Ver matrículas» uses) to the baixas block.
		$this->assertStringContainsString( 'var reloadMat = function () { if (matCursoSelect) { loadMat(matCursoSelect.value); } };', $js );
		$this->assertStringContainsString( 'renderBaixasActividades(baixasHost, reloadMat);', $js );
		$a = strpos( $js, 'function renderBaixasActividades(host, onDone) {' );
		$this->assertNotFalse( $a );
		$b = strpos( $js, '// ── 1.68.0: Estado do curso', $a );
		$fn = substr( $js, $a, $b - $a );
		$ok = strpos( $fn, "showMessage(okMsg + mail" );
		$this->assertNotFalse( $ok );
		// The reload is in the success branch of act() (used by confirm and reject), before the catch.
		$this->assertStringContainsString( "if (typeof onDone === 'function') { onDone(); }", substr( $fn, $ok, strpos( $fn, '.catch(', $ok ) - $ok ) );
		$this->assertStringContainsString( "act(path + 'reject'", $fn );
		$this->assertStringContainsString( "act(path + 'confirm'", $fn );
	}
}
