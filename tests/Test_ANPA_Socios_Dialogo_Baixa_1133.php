<?php
/**
 * 1.133.0: reusable admin dialog (anpaDialogo), the one-button «Baixa» of the company baixa,
 * and the «Xestión» → «Socios» rename of the section.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Dialogo_Baixa_1133 extends TestCase {

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	private function slice( string $src, string $from, string $to ): string {
		$a = strpos( $src, $from );
		$this->assertNotFalse( $a, $from );
		$b = strpos( $src, $to, $a + 1 );
		$this->assertNotFalse( $b, $to );
		return substr( $src, $a, $b - $a );
	}

	private function dialogo(): string {
		// 1.136.0: the helper moved to assets/js/admin-dialogo.js (shared by every admin screen).
		return $this->slice( $this->src( 'assets/js/admin-dialogo.js' ), 'function anpaDialogo(opts) {', '// «Cancelar» (secondary' );
	}

	private function baixa(): string {
		return $this->slice( $this->src( 'assets/js/admin-management.js' ), 'function baixaEmpresaBtn(m, actividade, onDone) {', '// ── 1.68.1: Baixas de actividades pendentes' );
	}

	public function test_dialog_helper_is_a_native_dialog_with_esc_backdrop_focus_and_text_content(): void {
		$d = $this->dialogo();
		$this->assertStringContainsString( "document.createElement('dialog')", $d );
		$this->assertStringContainsString( 'dlg.showModal()', $d );
		$this->assertStringContainsString( "setAttribute('aria-labelledby', h.id)", $d );
		$this->assertStringContainsString( "addEventListener('cancel'", $d, 'Esc (native)' );
		$this->assertStringContainsString( "e.key === 'Escape'", $d, 'Esc (overlay fallback)' );
		$this->assertStringContainsString( 'if (e.target === dlg) { pechar(); }', $d, 'backdrop click' );
		$this->assertStringContainsString( 'primeiro.focus()', $d );
		$this->assertStringContainsString( 'opener.focus()', $d, 'focus returns to the opener' );
		$this->assertStringContainsString( 'h.textContent = opts.titulo', $d );
		$this->assertStringContainsString( 'b.textContent = a.texto', $d );
		$this->assertStringContainsString( 'window.anpaDialogo = anpaDialogo;', $this->src( 'assets/js/admin-dialogo.js' ) );
		$this->assertStringContainsString( 'window.anpaDialogo({', $this->baixa(), 'the baixa dialog uses the shared one' );
		$this->assertStringNotContainsString( 'innerHTML', $d );
	}

	public function test_dialog_css_fits_small_screens_and_reuses_the_buttons(): void {
		// 1.136.0: the dialog rules moved to admin-ui.css (loaded on every plugin screen).
		$css = $this->src( 'assets/css/admin-ui.css' );
		$this->assertStringContainsString( '.anpa-mgmt-dialogo { width: min(30rem, calc(100vw - 2rem));', $css );
		$this->assertStringContainsString( '.anpa-mgmt-dialogo::backdrop', $css );
		$this->assertStringNotContainsString( 'anpa-baixa-empresa-escolla', $css, 'the inline chooser is gone' );
	}

	public function test_baixa_button_is_single_and_named(): void {
		$b = $this->baixa();
		$this->assertStringContainsString( "btn.textContent = 'Baixa';", $b );
		$this->assertStringContainsString( "btn.title = 'Baixa comunicada pola empresa';", $b );
		$this->assertStringContainsString( "btn.setAttribute('aria-label', 'Baixa comunicada pola empresa');", $b );
		$this->assertStringContainsString( 'return btn;', $b );
		$this->assertStringNotContainsString( 'anpa-baixa-empresa-escolla', $b );
	}

	public function test_dialog_carries_title_pupil_line_options_and_explanation(): void {
		$b = $this->baixa();
		$this->assertStringContainsString( "titulo: 'Baixa comunicada pola empresa'", $b );
		$this->assertStringContainsString( "(actividade ? ' \u00B7 ' + actividade : '') + (m.curso_completo ? ' (' + m.curso_completo + ')' : '')", $b );
		$this->assertStringContainsString( "[['xa', 'Efectiva xa'], ['fin', 'Ao remate do trimestre']]", $b );
		// The text matches ANPA_Socios_Baixa_Programada_Service::programar() and efectivar().
		$this->assertStringContainsString( 'Ao rexistrar av\u00EDsase \u00E1 familia (con copia \u00E1 xunta) e \u00E1 empresa; \u00E1s 24 horas confírmase e m\u00E1ndanse os avisos definitivos \u00E1 familia, \u00E1 empresa e ao comedor.', $b );
		$this->assertStringContainsString( 'segue na actividade ata o \u00FAltimo d\u00EDa do trimestre (se o grupo non comezou, a baixa \u00E9 inmediata)', $b );
		$s = $this->src( 'includes/class-anpa-socios-baixa-programada-service.php' );
		$this->assertStringContainsString( 'enviar_baixa_extraescolar_programada(', $s );
		$this->assertStringContainsString( "avisar_empresa( \$id, 'matricula_baixa_programada_aviso'", $s );
		$this->assertStringContainsString( "avisar_empresa_comedor( \$id, ANPA_Socios_Aviso_Matricula::PLANTILLA_BAIXA", $s );
		$this->assertSame( 24, ANPA_Socios_Baixa_Programada::PRAZO_HORAS );
	}

	public function test_rexistrar_is_disabled_until_an_option_is_chosen_and_posts_the_same_request(): void {
		$b = $this->baixa();
		$this->assertStringContainsString( "{ texto: 'Cancelar' }", $b );
		$this->assertStringContainsString( "{ texto: 'Rexistrar', primaria: true, desactivada: true,", $b );
		$this->assertStringContainsString( "r.addEventListener('change', function () { dlg.botons[1].disabled = false; });", $b );
		$this->assertStringContainsString( "anpaAdminFetch('matricula/' + m.id + '/baixa/programar', { method: 'POST', body: { efecto: sel.value } })", $b );
		$this->assertStringContainsString( "showMessage(msg, atencion ? 'warning' : 'success');", $b );
		$this->assertStringContainsString( "showMessage(e.message, 'error')", $b );
		$this->assertStringContainsString( 'pechar();', $b );
		$this->assertStringContainsString( 'if (onDone) { onDone(); }', $b );
	}

	public function test_no_window_confirm_in_the_company_baixa(): void {
		$this->assertStringNotContainsString( 'window.confirm', $this->baixa() );
	}

	public function test_section_is_called_socios_but_the_menu_name_is_unchanged(): void {
		$m = $this->src( 'includes/class-anpa-socios-admin-management-page.php' );
		$this->assertSame( 2, substr_count( $m, "esc_html__( 'Socios', 'anpa-socios' )," ), 'submenu label and page title' );
		// 1.136.0: the h1 is built in the common header (.anpa-ui-header); same text.
		$this->assertStringContainsString( "\$extra ? __( 'Extraescolares', 'anpa-socios' ) : __( 'Socios', 'anpa-socios' );", $m );
		$this->assertStringContainsString( "<h1>' . esc_html( \$titulo ) . '</h1>", $m );
		$this->assertStringNotContainsString( "__( 'Xestión', 'anpa-socios' )", $m );
		$st = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		// 1.134.0: the overview cards of Axustes were replaced by «Inicio», which names the section by its real route.
		$this->assertStringContainsString( "'Socios → Operacións → Aprobacións'", $this->src( 'includes/class-anpa-socios-admin-inicio-page.php' ) );
		$this->assertStringNotContainsString( 'Xestión →', $st );
		$this->assertStringContainsString( 'Socios → Operacións → Aprobacións', $st );
		$js = $this->src( 'assets/js/admin-management.js' );
		$this->assertStringNotContainsString( 'Xestión →', $js );
		$this->assertStringContainsString( 'Socios → Operacións → Aprobacións', $js );
		$this->assertStringContainsString( "'Xestión ANPA'", $this->src( 'includes/class-anpa-socios-config.php' ) );
	}
}
