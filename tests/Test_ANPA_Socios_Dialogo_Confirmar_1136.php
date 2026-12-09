<?php
/**
 * 1.136.0 (T6, step 6a): the admin confirmations use the common dialog
 * (anpaConfirmar in assets/js/admin-dialogo.js) instead of window.confirm.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Dialogo_Confirmar_1136 extends TestCase {

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	public function test_shared_module_defines_the_dialog_and_the_promise_helper(): void {
		$js = $this->src( 'assets/js/admin-dialogo.js' );
		$this->assertStringContainsString( 'function anpaDialogo(opts)', $js );
		$this->assertStringContainsString( 'function anpaConfirmar(opts)', $js );
		$this->assertStringContainsString( 'window.anpaDialogo = anpaDialogo;', $js );
		$this->assertStringContainsString( 'window.anpaConfirmar = anpaConfirmar;', $js );
		$this->assertStringContainsString( 'h.textContent = opts.titulo', $js );
		$this->assertStringContainsString( 'corpo.textContent = opts.texto', $js );
		$this->assertStringNotContainsString( 'innerHTML', $js );
		$this->assertStringContainsString( 'd.botons[0].focus();', $js, 'Cancelar gets the initial focus' );
		$this->assertStringContainsString( "{ texto: 'Cancelar' }", $js );
		$this->assertStringContainsString( 'perigo: !!opts.perigo', $js );
		$this->assertStringContainsString( 'anpa-ui-btn--danger', $js );
		// Not a second copy in the page script.
		$this->assertStringNotContainsString( 'function anpaDialogo(', $this->src( 'assets/js/admin-management.js' ) );
	}

	public function test_helper_logic_runs_in_node(): void {
		$node = trim( (string) shell_exec( 'node --version 2>&1' ) );
		if ( 0 !== strpos( $node, 'v' ) ) {
			$this->markTestSkipped( 'node not available' );
		}
		$script = dirname( __DIR__ ) . '/tests/fixtures/dialogo-confirmar-node.js';
		$out    = trim( (string) shell_exec( 'node ' . escapeshellarg( $script ) . ' 2>&1' ) );
		$this->assertSame( 'OK', $out );
	}

	public function test_script_is_enqueued_on_every_plugin_page_and_the_page_script_depends_on_it(): void {
		$s = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$a = strpos( $s, 'public static function enqueue_shared_style' );
		$this->assertNotFalse( $a );
		$fn = substr( $s, $a, 2400 );
		$this->assertStringContainsString( 'is_plugin_page( $page )', $fn );
		$this->assertStringContainsString( "'anpa-socios-admin-dialogo'", $fn );
		$this->assertStringContainsString( "'assets/js/admin-dialogo.js'", $fn );
		$this->assertStringContainsString( 'filemtime( $dialogo )', $fn );
		$this->assertStringContainsString( "'anpa-socios-admin-dialogo' ),", $this->src( 'includes/class-anpa-socios-admin-management-page.php' ) );
		$this->assertStringContainsString( "array( 'anpa-socios-admin-dialogo' )", $this->src( 'includes/class-anpa-socios-colab-publicacion.php' ) );
		$this->assertStringContainsString( "array( 'anpa-socios-admin-dialogo' )", $this->src( 'includes/class-anpa-socios-email-templates-page.php' ) );
	}

	public function test_dialog_css_lives_in_the_shared_sheet(): void {
		$ui = $this->src( 'assets/css/admin-ui.css' );
		$this->assertStringContainsString( '.anpa-mgmt-dialogo { width: min(30rem, calc(100vw - 2rem));', $ui );
		$this->assertStringContainsString( '.anpa-mgmt-dialogo-texto', $ui );
		$this->assertStringNotContainsString( '.anpa-mgmt-dialogo {', $this->src( 'assets/css/admin-management.css' ) );
	}

	public function test_no_native_confirm_left_except_the_fallback_helpers(): void {
		$files = array(
			'assets/js/admin-management.js',
			'assets/js/colab-publicacion-admin.js',
			'assets/js/plantillas-editor.js',
			'includes/class-anpa-socios-estrutura-escolar-page.php',
		);
		foreach ( $files as $f ) {
			$this->assertSame( 1, preg_match_all( '/\bconfirm\s*\(/', $this->src( $f ) ), $f . ': only the fallback helper' );
		}
		foreach ( array( 'admin-settings', 'email-templates-page', 'modulos' ) as $f ) {
			$this->assertStringNotContainsString( 'confirm(', $this->src( 'includes/class-anpa-socios-' . $f . '.php' ), $f );
		}
		$this->assertStringNotContainsString( 'onsubmit="return confirm', $this->src( 'includes/class-anpa-socios-admin-settings.php' ) );
	}

	public function test_management_calls_keep_their_text_and_name_title_and_verb(): void {
		$js = $this->src( 'assets/js/admin-management.js' );
		$this->assertSame( 34, substr_count( $js, 'confirmar({ titulo:' ), 'one per former confirm() of the file' );
		$this->assertStringContainsString( "confirmar({ titulo: 'Eliminar a empresa?', texto: 'Eliminar esta empresa? Esta acci\\u00F3n non se pode desfacer.', aceptar: 'Eliminar', perigo: true }).then(function (ok) {", $js );
		$this->assertStringContainsString( "confirmar({ titulo: 'Eliminar a actividade?', texto: 'Eliminar esta actividade? Esta acción non se pode desfacer.', aceptar: 'Eliminar', perigo: true })", $js );
		$this->assertStringContainsString( "confirmar({ titulo: 'Rexeitar a solicitude de baixa?', texto: 'Rexeitar a solicitude? A matrícula volve a estar activa.', aceptar: 'Rexeitar', perigo: false })", $js );
		$this->assertStringContainsString( "confirmar({ titulo: 'Pechar o grupo por non acadar o mínimo?', texto: 'Pechar o grupo «'", $js );
		$this->assertStringContainsString( "aceptar: 'Pechar o grupo', perigo: true }).then(function (ok) {", $js );
		// The same code path after «yes», behind an early return on «no».
		$this->assertStringContainsString( "if (!ok) { return; }\n\t\t\t\t\t\t\tanpaAdminFetch('empresa/' + row.id, { method: 'DELETE' })", $js );
		// The fallback helper is the only caller of the native confirm.
		$this->assertStringContainsString( "function confirmar(o) {\n\t\tif (typeof window.anpaConfirmar === 'function') { return window.anpaConfirmar(o); }\n\t\treturn Promise.resolve(window.confirm(o.texto));\n\t}", $js );
		// The exception prompts (the course is running) keep both branches.
		$this->assertStringContainsString( "showMessage('Baixa cancelada.', 'info');", $js );
		$this->assertStringContainsString( "showMessage('Baixa non confirmada: segue pendente ata o remate do curso.', 'info');", $js );
		// The activation asks twice: the second dialog only when there are pending enrolments.
		$this->assertStringContainsString( "body.aprobar_pendentes = true;\n\t\t\t\t\t\tactivar();", $js );
	}

	public function test_php_forms_carry_the_text_in_data_attributes(): void {
		$st = $this->src( 'includes/class-anpa-socios-admin-settings.php' );
		$this->assertStringContainsString( 'data-anpa-confirmar="\' . esc_attr( $confirm_msg ) . \'"', $st );
		$this->assertStringContainsString( "'Seguro? Esta acción borra TODOS os datos e non se pode desfacer.'", $st );
		$this->assertStringContainsString( 'data-anpa-confirmar="\' . esc_attr( $confirm ) . \'"', $st );
		$this->assertSame( 1, substr_count( $st, 'data-anpa-confirmar-perigo="1"' ), 'the wipe is danger; the level update is not' );
		$tp = $this->src( 'includes/class-anpa-socios-email-templates-page.php' );
		$this->assertStringContainsString( "data-anpa-confirmar=\"' . esc_attr__( 'Volver ao texto orixinal deste correo? Pérdese o texto editado.', 'anpa-socios' )", $tp );
		$this->assertStringContainsString( "esc_attr__( 'Restaurar', 'anpa-socios' )", $tp );
		$mo = $this->src( 'includes/class-anpa-socios-modulos.php' );
		$this->assertStringContainsString( "data-anpa-confirmar=\"' . esc_attr( \$confirmar )", $mo );
		$this->assertStringContainsString( "esc_attr__( 'Apagar', 'anpa-socios' )", $mo );
		$this->assertStringContainsString( 'data-anpa-confirmar-perigo="1"', $mo );
		$pu = $this->src( 'includes/class-anpa-socios-colab-publicacion.php' );
		$this->assertStringContainsString( 'data-confirmar-titulo=', $pu );
		$this->assertStringContainsString( "esc_attr__( 'Publicar', 'anpa-socios' )", $pu );
	}

	public function test_attribute_handler_resubmits_natively_with_the_submitter_and_a_loop_guard(): void {
		$js = $this->src( 'assets/js/admin-dialogo.js' );
		$this->assertStringContainsString( "var ATTR = 'data-anpa-confirmar';", $js );
		$this->assertStringContainsString( "document.addEventListener('submit'", $js );
		$this->assertStringContainsString( 'if (omitir ||', $js, 'loop guard' );
		$this->assertStringContainsString( 'ev.preventDefault();', $js );
		$this->assertStringContainsString( 'f.requestSubmit(sub || undefined)', $js, 'keeps the name and value of the submitter' );
		$this->assertStringContainsString( "ATTR + '-accion'", $js );
		$this->assertStringContainsString( "ATTR + '-titulo'", $js );
		$this->assertStringContainsString( "hasAttribute(ATTR + '-perigo')", $js );
		$pu = $this->src( 'assets/js/colab-publicacion-admin.js' );
		$this->assertStringContainsString( 'f.requestSubmit( sub || undefined )', $pu );
		$this->assertStringContainsString( 'if ( omitir ||', $pu );
	}

	public function test_estrutura_discard_check_is_async_safe(): void {
		$s = $this->src( 'includes/class-anpa-socios-estrutura-escolar-page.php' );
		$this->assertStringContainsString( 'function confirmDiscardDrafts() {', $s );
		$this->assertStringContainsString( 'return Promise.resolve( true );', $s );
		$this->assertStringNotContainsString( 'if ( ! confirmDiscardDrafts() )', $s, 'a Promise is always truthy: every caller uses .then' );
		$this->assertSame( 3, substr_count( $s, 'confirmDiscardDrafts().then( function( keep ) {' ) );
		$this->assertStringContainsString( 'courseSelect.value = curso;', $s );
		$this->assertStringContainsString( 'messageDeletePersistedHorario', $s );
		$this->assertStringContainsString( 'messageLevelDeletePrompt', $s );
	}

	public function test_plantillas_editor_confirms_with_the_dialog_before_undoing(): void {
		$js = $this->src( 'assets/js/plantillas-editor.js' );
		$this->assertStringContainsString( 'texto: textos.confirmarDesfacer', $js );
		$this->assertStringContainsString( 'if ( ok ) {', $js );
		$tp = $this->src( 'includes/class-anpa-socios-email-templates-page.php' );
		$this->assertStringContainsString( "'confirmarDesfacerAccion'", $tp );
	}

	public function test_public_scripts_never_use_the_admin_helper_directly(): void {
		// 1.137.0: they use AnpaConfirmar (anpa-confirmar.js); only colab-acordo.js reaches the admin
		// anpaConfirmar, through the window of its document (the admin preview).
		foreach ( array( 'area.js', 'colab-portal.js', 'colab-caixa.js' ) as $f ) {
			$this->assertStringNotContainsString( 'anpaConfirmar', $this->src( 'assets/js/' . $f ), $f );
		}
		$this->assertStringContainsString( 'win.anpaConfirmar(o)', $this->src( 'assets/js/colab-acordo.js' ) );
	}
}
