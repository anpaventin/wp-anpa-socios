<?php
/**
 * 1.137.0 (T12): the public confirmations (member area, shop panel, till and the
 * agreement editor) use the in-page dialog (assets/js/anpa-confirmar.js) instead of
 * window.confirm, keeping the same texts and a native fallback.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Confirmar_Publico_1137 extends TestCase {

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	public function test_dialog_module_exposes_the_promise_helper_and_never_overrides_the_admin_one(): void {
		$js = $this->src( 'assets/js/anpa-confirmar.js' );
		$this->assertStringContainsString( 'window.AnpaConfirmar = { abrir: abrir };', $js );
		$this->assertStringNotContainsString( 'window.anpaConfirmar =', $js );
		$this->assertStringContainsString( "document.createElement('dialog')", $js );
		$this->assertStringContainsString( 'dlg.showModal();', $js );
		$this->assertStringContainsString( 'cancelar.focus();', $js, 'Cancelar gets the initial focus' );
		$this->assertStringContainsString( "dlg.addEventListener('cancel'", $js, 'Esc' );
		$this->assertStringContainsString( 'e.target === dlg', $js, 'backdrop' );
		$this->assertStringContainsString( "setAttribute('aria-labelledby'", $js );
		$this->assertStringContainsString( "setAttribute('aria-describedby'", $js );
		$this->assertStringContainsString( 'h.textContent = opts.titulo', $js );
		$this->assertStringContainsString( 'p.textContent = texto;', $js );
		$this->assertStringContainsString( 'opener.focus()', $js );
		$this->assertStringNotContainsString( 'innerHTML', $js );
		$this->assertStringContainsString( "i18n.__(s, 'anpa-socios')", $js );
	}

	public function test_native_fallback_lives_only_in_the_dialog_module(): void {
		$js = $this->src( 'assets/js/anpa-confirmar.js' );
		$this->assertSame( 1, preg_match_all( '/window\.confirm\(/', $js ), 'one native call, in nativo()' );
		$this->assertStringContainsString( "typeof window.HTMLDialogElement === 'undefined'", $js );
		$this->assertStringContainsString( "typeof dlg.showModal !== 'function'", $js );
		$this->assertStringContainsString( 'nativo(texto).then(resolve);', $js, 'an error while opening asks natively' );
		foreach ( array( 'area', 'colab-portal', 'colab-caixa', 'colab-acordo' ) as $f ) {
			$this->assertSame( 0, preg_match( '/\bconfirm\s*\(/', $this->src( 'assets/js/' . $f . '.js' ) ), $f . '.js has no confirm() left' );
		}
	}

	public function test_dialog_behaviour_runs_in_node(): void {
		$node = trim( (string) shell_exec( 'node --version 2>&1' ) );
		if ( 0 !== strpos( $node, 'v' ) ) {
			$this->markTestSkipped( 'node not available' );
		}
		$script = dirname( __DIR__ ) . '/tests/fixtures/confirmar-publico-node.js';
		$out    = trim( (string) shell_exec( 'node ' . escapeshellarg( $script ) . ' 2>&1' ) );
		$this->assertSame( 'OK', $out );
	}

	public function test_member_area_calls_keep_their_text_and_name_title_and_verb(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertSame( 6, substr_count( $js, 'window.AnpaConfirmar.abrir(' ) );
		$this->assertStringContainsString( "titulo: __( 'Renovar o carné?', 'anpa-socios' ), texto: __( 'Se renovas o carné, o QR e o código actuais deixan de funcionar (tamén os impresos ou descargados). Renovalo agora?', 'anpa-socios' ), aceptar: __( 'Renovar carné', 'anpa-socios' ), perigo: true", $js );
		$this->assertStringContainsString( "texto: warning, aceptar: __( 'Solicitar baixa', 'anpa-socios' ), perigo: true", $js );
		$this->assertStringContainsString( "'Queres continuar?';", $js );
		$this->assertStringContainsString( "texto: __( 'Rexeitar esta praza? Segues na lista de espera, pero pasas ao final, e a praza ofrécese á seguinte familia.', 'anpa-socios' ), aceptar: __( 'Rexeitar praza', 'anpa-socios' ), perigo: true", $js );
		$this->assertStringContainsString( "texto: 'Solicitar a baixa desta actividade?', aceptar: __( 'Solicitar baixa', 'anpa-socios' ), perigo: true", $js );
		$this->assertStringContainsString( "texto: __( 'Retirar a solicitude de matrícula? Non se garda ningunha praza.', 'anpa-socios' ), aceptar: __( 'Retirar solicitude', 'anpa-socios' ), perigo: true", $js );
		$this->assertStringContainsString( "texto: 'Seguro que queres dar de baixa este fillo/a?', aceptar: __( 'Dar de baixa', 'anpa-socios' ), perigo: true", $js );
		// The click handlers stay async and the action stays after the early return on «no».
		$this->assertStringContainsString( "}))) { return; }\n\t\t\t\t\t\tconst done = await tokenRequest('POST', base + '/oferta/rexeitar'", $js );
		$this->assertStringContainsString( "}))) {\n\t\t\t\treturn;\n\t\t\t}\n\t\t\tconst datos = await tokenRequest('POST', root.dataset.carneRenovarUrl", $js );
	}

	public function test_shop_panel_calls_keep_their_text_and_name_title_and_verb(): void {
		$js = $this->src( 'assets/js/colab-portal.js' );
		$this->assertSame( 4, substr_count( $js, 'window.AnpaConfirmar.abrir(' ) );
		$this->assertStringContainsString( "texto: __( 'Seguro que queres retirar os cambios enviados? A web seguirá amosando os datos aprobados.', 'anpa-socios' ), aceptar: __( 'Retirar cambios', 'anpa-socios' ), perigo: true", $js );
		$this->assertStringContainsString( 'texto: pregunta, aceptar: aceptar, perigo: true', $js );
		$this->assertStringContainsString( "__( 'A versión antiga deixará de verse na web e na caixa ata que a xunta aprobe os cambios. Seguir?', 'anpa-socios' ),", $js );
		$this->assertStringContainsString( "__( 'Retirar versión antiga', 'anpa-socios' )", $js );
		$this->assertStringContainsString( "__( 'Seguro que queres descartar os cambios? A web seguirá amosando os datos aprobados.', 'anpa-socios' ),", $js );
		$this->assertStringContainsString( "__( 'Descartar cambios', 'anpa-socios' )", $js );
		$this->assertStringContainsString( "texto: sprintf( __( 'Seguro que queres retirar a oferta «%s»? Deixará de verse na web e de poder usarse.', 'anpa-socios' ), o.titulo || '' ), aceptar: __( 'Retirar oferta', 'anpa-socios' ), perigo: true", $js );
		$this->assertStringContainsString( "texto: __( 'Se renovas o QR, o actual deixa de funcionar e terás que escanear o novo en todos os dispositivos da caixa. Renovalo agora?', 'anpa-socios' ), aceptar: __( 'Renovar QR', 'anpa-socios' ), perigo: true", $js );
	}

	public function test_till_calls_keep_their_text_and_stay_reversible(): void {
		$js = $this->src( 'assets/js/colab-caixa.js' );
		$this->assertSame( 2, substr_count( $js, 'window.AnpaConfirmar.abrir(' ) );
		$this->assertStringContainsString( 'async function pecharCaixa()', $js );
		$this->assertStringContainsString( "texto: __( 'Este dispositivo deixará de ser a caixa do comercio ata que escanees de novo o seu QR. Pechar a caixa?', 'anpa-socios' ), aceptar: __( 'Pechar caixa', 'anpa-socios' ), perigo: false", $js );
		$this->assertStringContainsString( "__( 'Desfacer o uso de «%s»? A familia recupera ese uso.', 'anpa-socios' ), u.titulo ), aceptar: __( 'Desfacer uso', 'anpa-socios' ), perigo: false", $js );
	}

	public function test_agreement_editor_uses_the_window_of_its_document(): void {
		$js = $this->src( 'assets/js/colab-acordo.js' );
		$this->assertStringContainsString( "if (typeof win.anpaConfirmar === 'function') { return win.anpaConfirmar(o); }", $js, 'admin preview: the admin dialog' );
		$this->assertStringContainsString( "if (win.AnpaConfirmar && typeof win.AnpaConfirmar.abrir === 'function') { return win.AnpaConfirmar.abrir(o); }", $js );
		$this->assertStringContainsString( 'preguntar(doc.defaultView || window, {', $js );
		$this->assertStringContainsString( "aceptar: 'Restaurar texto'", $js );
		$this->assertStringContainsString( "data-anpa-acordo-confirmar", $js );
		$this->assertStringContainsString( 'ev.preventDefault();', $js, 'preventDefault before asking' );
		$this->assertLessThan( strpos( $js, 'preguntar(doc.defaultView' ), strpos( $js, 'ev.preventDefault();' ) );
	}

	public function test_script_is_a_dependency_where_it_is_used_and_only_there(): void {
		$as = $this->src( 'includes/class-anpa-socios-assets.php' );
		$this->assertStringContainsString( "const CONFIRM_SCRIPT = 'anpa-socios-confirmar';", $as );
		$this->assertStringContainsString( 'public static function confirmar_script(): string', $as );
		$this->assertStringContainsString( "'assets/js/anpa-confirmar.js'", $as );
		// area.js (member area page and unified page share the list) and the two shop scripts.
		$this->assertStringContainsString( '$deps[] = ANPA_Socios_Assets::confirmar_script();', $this->src( 'includes/class-anpa-socios-area-page.php' ) );
		$cp = $this->src( 'includes/class-anpa-socios-colab-page.php' );
		$this->assertSame( 2, substr_count( $cp, 'ANPA_Socios_Assets::confirmar_script()' ), 'portal and till' );
		$this->assertStringContainsString( "self::enqueue_script( 'anpa-colab-caixa', 'assets/js/colab-caixa.js', \$deps );", $cp );
		// Not enqueued anywhere else, nor in the agreement script (admin or public form).
		$this->assertStringNotContainsString( 'confirmar_script', $this->src( 'includes/class-anpa-socios-unified-page.php' ) );
		$this->assertStringNotContainsString( 'anpa-confirmar', $this->src( 'includes/class-anpa-socios-colab-captacion-admin.php' ) );
	}

	public function test_dialog_look_lives_in_the_base_sheet_and_defines_no_token(): void {
		$css = $this->src( 'assets/css/anpa-base.css' );
		$this->assertStringContainsString( "#anpa-area,\n.anpa-confirmar,\n.anpa-colab-app,", $css, 'the dialog takes the tokens of the base' );
		$this->assertStringContainsString( '.anpa-confirmar .anpa-confirmar-btn--perigo {', $css );
		$this->assertStringContainsString( 'background: var(--anpa-danger);', $css );
		$this->assertStringContainsString( '.anpa-confirmar::backdrop', $css );
		$this->assertStringContainsString( '@media (max-width: 480px) {', $css );
		$a   = strpos( $css, '/* ── Confirmation dialog' );
		$this->assertNotFalse( $a );
		$this->assertDoesNotMatchRegularExpression( '/--anpa-[a-z0-9-]+\s*:/', substr( $css, $a ), 'no token redefined by the dialog' );
	}
}
