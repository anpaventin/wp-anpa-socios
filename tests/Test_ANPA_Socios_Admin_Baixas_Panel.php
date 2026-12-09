<?php
/**
 * 1.57.0: Xestión → Socios → Baixas solicitadas — the junta can see and resolve the withdrawal
 * requests families open from the area (member baixa + activity baixa).
 *
 * Before 1.57.0 the confirm endpoints existed but no screen called them and the documentation pointed
 * to a step that was not in the interface.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Admin_Baixas_Panel extends TestCase {

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	public function test_handler_is_loaded_and_registered(): void {
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-baixas-handler.php';", $this->src( 'anpa-socios.php' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Admin_Baixas_Handler::register_routes();', $this->src( 'includes/class-anpa-socios-admin-rest.php' ) );
	}

	public function test_routes_are_master_only_and_cover_list_and_both_rejects(): void {
		$h = $this->src( 'includes/class-anpa-socios-admin-baixas-handler.php' );
		foreach ( array( "'/baixas-pendentes'", "'/socio/(?P<email>[^/]+)/baixa/reject'", "'/matricula/(?P<id>\d+)/baixa/reject'" ) as $route ) {
			$this->assertStringContainsString( $route, $h );
		}
		// 1.91.0: + «Baixa comunicada pola empresa».
		$this->assertStringContainsString( "'/matricula/(?P<id>\d+)/baixa/programar'", $h );
		$this->assertSame( 4, substr_count( $h, "'permission_callback' => array( 'ANPA_Socios_Admin_Shared', 'permission_master' )" ) );
		// Confirmation stays where the side effects live.
		$this->assertStringContainsString( "'/socio/(?P<email>[^/]+)/baixa/confirm'", $this->src( 'includes/class-anpa-socios-admin-socios-handler.php' ) );
		$this->assertStringContainsString( "'/matricula/(?P<id>\d+)/baixa/confirm'", $this->src( 'includes/class-anpa-socios-admin-grupos-handler.php' ) );
	}

	public function test_rejects_are_guarded_by_the_pending_state_and_audited(): void {
		$h = $this->src( 'includes/class-anpa-socios-admin-baixas-handler.php' );
		// Socio: only an active member with a pending request; flag cleared, estado untouched.
		$this->assertStringContainsString( "'baixa_estado' => 'solicitada',", $h );
		$this->assertStringContainsString( "'estado'       => 'activo',", $h );
		$this->assertStringContainsString( "'baixa_estado'   => 'none',", $h );
		// Matrícula: back to activo only from baixa_solicitada.
		$this->assertStringContainsString( "array( 'estado' => 'activo', 'actualizado_en' => current_time( 'mysql' ) ),\n			array( 'id' => \$id, 'estado' => 'baixa_solicitada' ),", $h );
		$this->assertSame( 2, substr_count( $h, "'anpa_admin_no_baixa_request'" ) );
		$this->assertSame( 2, substr_count( $h, "'baixa_reject' )" ) );
	}

	public function test_list_sql_is_pure_ascii_and_builds_the_label_in_php(): void {
		$h = $this->src( 'includes/class-anpa-socios-admin-baixas-handler.php' );
		$this->assertGreaterThan( 0, preg_match_all( '/"\s*SELECT\b.*?"/s', $h, $m ) );
		foreach ( $m[0] as $sql ) {
			$this->assertSame( 1, preg_match( '/^[\x00-\x7F]*$/', $sql ), 'non-ASCII SQL literal: ' . substr( $sql, 0, 100 ) );
		}
		$this->assertStringContainsString( "\$row['curso_completo'] = ANPA_Socios_Admin_Shared::curso_completo(", $h );
		$this->assertStringContainsString( "WHERE s.baixa_estado = 'solicitada' AND s.estado = 'activo' AND s.rol <> 'master'", $h );
		$this->assertStringContainsString( "WHERE m.estado = 'baixa_solicitada'", $h );
	}

	public function test_nav_exposes_the_section_next_to_aprobacions(): void {
		require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-admin-nav.php';
		$sections = ANPA_Socios_Admin_Nav::management_sections();
		// 1.73.0: the member baixas are a block of Operacións → Aprobacións; old links keep working.
		$this->assertArrayNotHasKey( 'baixas', $sections['socios']['sections'] );
		$this->assertArrayHasKey( 'aprobacions', $sections['operacions']['sections'] );
		$this->assertSame( 'aprobacions', ANPA_Socios_Admin_Nav::active_management_section( 'baixas' ) );
	}

	public function test_js_routes_the_section_and_calls_the_four_endpoints(): void {
		$js = $this->src( 'assets/js/admin-management.js' );
		$this->assertStringContainsString( "'baixas': 'aprobacions'", $js );
		$this->assertStringNotContainsString( 'loadBaixas', $js );
		$this->assertStringContainsString( "anpaAdminFetch('baixas-pendentes')", $js );
		$this->assertStringContainsString( 'renderBaixasSocios(baixas);', $js );
		$this->assertStringContainsString( "var path = 'socio/' + encodeURIComponent(s.email || '') + '/baixa/';", $js );
		$this->assertStringContainsString( "var path = 'matricula/' + m.id + '/baixa/';", $js );
		$this->assertSame( 2, substr_count( $js, "act(path + 'confirm'," ) );
		$this->assertSame( 2, substr_count( $js, "act(path + 'reject'," ) );
		$this->assertStringContainsString( 'Baixas de socios/as pendentes (', $js );
		$this->assertStringContainsString( 'Baixas de actividades pendentes (', $js );
		// Every resolution asks for confirmation first. 1.68.1: the member baixas stay in
		// renderBaixas (2 confirms; the 3rd before «Fillos» is the start-of-year email button
		// of Lista Gmail); the activity baixas moved to renderBaixasActividades (2 confirms).
		// 1.136.0: every window.confirm( became confirmar({ titulo: ... }) (the common dialog).
		$start = strpos( $js, 'function renderBaixasSocios(data)' );
		$end   = strpos( $js, '// ── Section: Fillos', $start );
		// 1.79.0: +1 confirm — the exception prompt when the course is running.
		// 1.82.0: +1 — «poñer as baixas a 0» in Lista Gmail (same slice).
		// 1.84.0: +1 — the slice now also holds «Correos masivos» (start-of-year email moved there + prazo de matrículas).
		// 1.93.0: -1 — no separate «prazo de matrículas» send (it is part of the start-of-course email).
		$this->assertSame( 5, substr_count( substr( $js, $start, $end - $start ), 'confirmar({ titulo:' ) );
		$baixas_end = strpos( $js, '// ── Section: Lista Gmail', $start );
		$this->assertSame( 3, substr_count( substr( $js, $start, $baixas_end - $start ), 'confirmar({ titulo:' ) );
		$this->assertStringNotContainsString( 'Baixas de actividades pendentes (', substr( $js, $start, $baixas_end - $start ) );
		$mov_start = strpos( $js, 'function renderBaixasActividades(host, onDone)' );
		$mov_end   = strpos( $js, 'function renderEstadoCurso(host, curso)', $mov_start );
		$this->assertSame( 2, substr_count( substr( $js, $mov_start, $mov_end - $mov_start ), 'confirmar({ titulo:' ) );
		// Xestión → Matrículas renders the three blocks in order: estado, baixas de actividades, listado.
		$cursos = substr( $js, strpos( $js, 'function renderCursos(data)' ), 3000 );
		$this->assertLessThan( strpos( $cursos, 'renderBaixasActividades(baixasHost, reloadMat)' ), strpos( $cursos, "renderEstadoCurso(estadoHost, '')" ) );
		$this->assertLessThan( strpos( $cursos, "h3.textContent = 'Listado de matrículas'" ), strpos( $cursos, 'renderBaixasActividades(baixasHost, reloadMat)' ) );
	}

	public function test_docs_point_to_the_new_panel(): void {
		$docs = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		// 1.62.0 adds the paragraph about the automatic emails on confirm/reject.
		$this->assertSame( 0, substr_count( $docs, 'Baixas solicitadas' ) );
		// 1.73.0: the panel moved to Operacións → Aprobacións.
		$this->assertSame( 0, substr_count( $docs, 'Socios → Baixas de socios' ) );
		// 1.116.0: the «Aprobación de altas» line also names the full route (was «Xestión → Aprobacións»).
		// 1.133.0: the section is now «Socios»: same four lines, new name.
		$this->assertSame( 4, substr_count( $docs, 'Socios → Operacións → Aprobacións' ) );
		$this->assertSame( 0, substr_count( $docs, 'Xestión → Operacións' ) );
		// 1.111.0: Extraescolares has its own entry in the menu.
		$this->assertStringContainsString( 'Extraescolares → Matrículas (baixas de actividades)', $docs );
		$this->assertStringNotContainsString( 'A xunta confírmaa en Xestión → Socios/as;', $docs );
	}
}
