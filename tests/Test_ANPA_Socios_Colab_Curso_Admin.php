<?php
/**
 * 1.109.0: the course-start email to the shops on the screens — the
 * «Correo de comezo de curso aos establecementos» block in Axustes (three
 * gated handlers), the «Recibir o correo de comezo de curso» switch of the
 * shop panel and the landing of the two emailed links (#volver= and
 * #sen-correo=) on the shops' access page.
 *
 * The server side (ANPA_Socios_Colab_Curso) is not loaded here: the screens
 * are checked on their source, like the other admin tests.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';

final class Test_ANPA_Socios_Colab_Curso_Admin extends TestCase {

	const ADMIN = 'includes/class-anpa-socios-colab-admin.php';
	const JS    = 'assets/js/colab-portal.js';

	private function src( string $f = self::ADMIN ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $f );
	}

	/**
	 * Body of one PHP method.
	 */
	private function fn( string $nome, string $f = self::ADMIN ): string {
		$s    = $this->src( $f );
		$from = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $from, $nome );
		$next = strpos( $s, "\n\t/**", (int) $from );
		$alt  = strpos( $s, "\n\t// ──", (int) $from );
		if ( false !== $alt && ( false === $next || $alt < $next ) ) {
			$next = $alt;
		}

		return substr( $s, (int) $from, ( false === $next ? strlen( $s ) : $next ) - (int) $from );
	}

	/**
	 * Body of one JS function (up to the next top-level function of the closure).
	 */
	private function js( string $nome ): string {
		$s    = $this->src( self::JS );
		$from = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $from, $nome );
		$next = strpos( $s, "\n\t}\n", (int) $from );

		return substr( $s, (int) $from, ( false === $next ? strlen( $s ) : $next ) - (int) $from );
	}

	public function test_three_handlers_registered_and_gated(): void {
		$reg = $this->fn( 'register' );
		$h   = array(
			'handle_curso_axustes' => 'anpa_colab_curso_axustes',
			'handle_curso_proba'   => 'anpa_colab_curso_proba',
			'handle_curso_enviar'  => 'anpa_colab_curso_enviar',
		);
		foreach ( $h as $metodo => $nonce ) {
			$this->assertStringContainsString( "add_action( 'admin_post_" . $nonce . "', array( __CLASS__, '" . $metodo . "' ) );", $reg, $metodo );
			$corpo = $this->fn( $metodo );
			$this->assertStringStartsWith( 'function ' . $metodo . "(): void {\n\t\tself::gardar( '" . $nonce . "' );", $corpo, $metodo . ': the gate first' );
			$this->assertStringContainsString( 'if ( ! self::curso_disponible() ) {', $corpo, $metodo . ': nothing without the server class' );
			// Every redirect goes back to Axustes, to the block, with a key only.
			$this->assertGreaterThan( 0, (int) preg_match_all( "/self::volver\\( ([^,]+), 'axustes', array\\(\\), self::ANCORA_CURSO \\);/", $corpo, $m ), $metodo );
			$this->assertSame( substr_count( $corpo, 'self::volver( ' ), count( $m[1] ), $metodo . ': every redirect to #colab-curso' );
			$this->assertStringContainsString( "wp_nonce_field( '" . $nonce . "' );", $this->fn( 'render_curso' ), $metodo . ': its form' );
			$this->assertStringContainsString( 'value="' . $nonce . '"', $this->fn( 'render_curso' ) );
		}
		$this->assertSame( '#colab-curso', ANPA_Socios_Colab_Admin::ANCORA_CURSO );
		$this->assertStringContainsString( "return class_exists( 'ANPA_Socios_Colab_Curso' );", $this->fn( 'curso_disponible' ) );
		$this->assertStringContainsString( "wp_safe_redirect( add_query_arg( array_merge( array( 'colab_msg' => \$msg ), \$extra ), self::url( \$vista ) ) . \$ancora );", $this->fn( 'volver' ) );
	}

	public function test_the_handlers_call_the_service_as_agreed(): void {
		$a = $this->fn( 'handle_curso_axustes' );
		$this->assertStringContainsString( "\$on = ! empty( \$_POST['activado'] );", $a );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Curso::activar( $on, self::actor() );', $a );
		$this->assertStringContainsString( "\$on ? 'curso_activado' : 'curso_desactivado'", $a );

		$p = $this->fn( 'handle_curso_proba' );
		$this->assertStringContainsString( "\$tipo = 'volver' === \$tipo ? 'volver' : 'activo';", $p, 'only the two types' );
		$this->assertStringContainsString( '$to   = self::actor();', $p, 'only to the signed-in admin' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Curso::enviar_proba( $to, $tipo )', $p );
		$this->assertStringContainsString( 'is_email( $to )', $p );
		$this->assertStringNotContainsString( "\$_POST['to']", $p );
		$this->assertStringNotContainsString( "\$_POST['email']", $p );

		$e = $this->fn( 'handle_curso_enviar' );
		$this->assertStringContainsString( "\$confirmo = ! empty( \$_POST['confirmo'] );", $e );
		$this->assertStringContainsString( '$curso = (string) ANPA_Socios_Colab_Curso::curso_notificado();', $e );
		$this->assertStringContainsString( "if ( '' === \$curso || \$visto !== \$curso ) {", $e, 'the course the form was showing' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Curso::enviar( $curso, self::actor() )', $e );
		$this->assertLessThan( strpos( $e, 'Curso::enviar(' ), strpos( $e, "'curso_confirmar'" ), 'the box is checked first' );
		$this->assertLessThan( strpos( $e, 'Curso::enviar(' ), strpos( $e, "'curso_sen_curso'" ) );
		foreach ( array( "'activos'", "'invitados'", "'erros'" ) as $k ) {
			$this->assertStringContainsString( '$r[' . $k . ']', $e, $k );
		}
		// The counts travel in the per-user transient, never in the URL.
		$this->assertStringContainsString( 'self::gardar_aviso(', $e );
		$this->assertStringContainsString( "self::volver( 'aviso', 'axustes', array(), self::ANCORA_CURSO );", $e );
	}

	public function test_block_in_axustes_reads_the_state_and_needs_no_javascript(): void {
		$ax = $this->fn( 'render_vista_axustes' );
		$this->assertStringContainsString( 'self::render_curso( $post );', $ax );
		$this->assertLessThan( strpos( $ax, 'self::render_curso(' ), strpos( $ax, 'if ( ! $activo ) {' ), 'only while the module is on' );

		$r = $this->fn( 'render_curso' );
		$this->assertStringStartsWith( "function render_curso( string \$post ): void {\n\t\tif ( ! self::curso_disponible() || ! current_user_can( self::CAP ) ) {\n\t\t\treturn;", $r, 'nothing without the class' );
		foreach ( array( 'activado()', 'curso_notificado()', 'avisado()', 'pendente()', 'destinatarios()', "mostra( \$tipo )" ) as $c ) {
			$this->assertStringContainsString( 'ANPA_Socios_Colab_Curso::' . $c, $r, $c );
		}
		foreach ( array(
			// 1.136.0: the anchor id is the second argument of card_open().
			"'colab-curso' )",
			'Correo de comezo de curso aos establecementos',
			'Notificar comezo do curso',
			'Os dados de baixa pola xunta: non reciben nada.',
			'Quero volver colaborar',
			'Curso xa avisado: %s.',
			'Aínda non se enviou ningún.',
			'Enviarase na próxima hora.',
			'Sairá cando a xunta notifique o comezo do curso.',
			'%d establecementos activos',
			'%d convidados a volver',
			'%d dados de baixa pola xunta (non o reciben)',
			'%d que pediron non recibilo',
			'name="activado" value="1"',
			'Enviar este correo automaticamente ao comezo de cada curso',
			'Ao activalo non se envía nada do curso que xa está en marcha.',
			'aria-describedby="colab-curso-axuda"',
			'Ver o correo para os establecementos activos',
			'Ver o correo de invitación a volver',
			'Enviarme unha proba',
			'<label for="colab-curso-proba-tipo">',
			'<option value="activo">',
			'<option value="volver">',
			'Envía o correo do curso %s a todos os establecementos que aínda non o recibiron.',
			'name="confirmo" value="1" required',
			'Si, enviar agora',
			"esc_attr( \$curso )",
		) as $txt ) {
			$this->assertStringContainsString( $txt, $r, $txt );
		}
		$this->assertSame( 2, substr_count( $r, '<details' ), 'the samples (one loop) and «Enviar agora»' );
		// The send-now form only once a course start was notified, inside <details>.
		$this->assertLessThan( strpos( $r, 'value="anpa_colab_curso_enviar"' ), strpos( $r, "if ( '' !== \$curso ) {" ) );
		$this->assertLessThan( strpos( $r, 'value="anpa_colab_curso_enviar"' ), strpos( $r, "esc_html__( 'Enviar agora', 'anpa-socios' ) . '</strong></summary>'" ) );
		// The sample HTML comes escaped by the server class: printed through wp_kses_post.
		$this->assertStringContainsString( "echo wp_kses_post( (string) ( \$m['html'] ?? '' ) );", $r );
		$this->assertStringContainsString( "esc_html( (string) ( \$m['asunto'] ?? '' ) )", $r );
		$this->assertStringNotContainsString( '<script', $r );
	}

	public function test_notices(): void {
		$av = $this->fn( 'render_aviso' );
		foreach ( array( 'curso_activado', 'curso_desactivado', 'curso_proba', 'curso_proba_erro', 'curso_confirmar', 'curso_sen_curso' ) as $k ) {
			$this->assertStringContainsString( "'" . $k . "'", $av, $k );
			$this->assertSame( $k, sanitize_key( $k ) );
		}
		$this->assertStringContainsString( 'Do curso que xa está en marcha non se envía nada.', $av );
	}

	public function test_shop_panel_switch(): void {
		$js = $this->src( self::JS );
		$this->assertStringContainsString( "correoCurso: root.dataset.correoCursoUrl || ''", $js );
		$this->assertStringContainsString( 'if (urls.correoCurso) { sec.appendChild(campoCorreoCurso()); }', $this->js( 'seccionColaboracion' ) );

		$this->assertStringContainsString( 'panel.comercio.correo_curso === false', $this->js( 'recibeCorreoCurso' ), 'a missing value means yes' );
		$c = $this->js( 'campoCorreoCurso' );
		foreach ( array( "type: 'checkbox'", 'checked: recibeCorreoCurso()', 'Recibir o correo de comezo de curso', "'aria-describedby'", "class: 'anpa-colab-check', attrs: { for: id }", "addEventListener('change'" ) as $txt ) {
			$this->assertStringContainsString( $txt, $c, $txt );
		}
		$g = $this->js( 'gardarCorreoCurso' );
		$this->assertStringContainsString( "api('POST', urls.correoCurso, { recibir: recibir }, true)", $g );
		$this->assertStringContainsString( 'input.disabled = true;', $g, 'busy while saving' );
		$this->assertStringContainsString( 'if (!esPanel(res)) {', $g );
		$this->assertStringContainsString( 'input.checked = !recibir;', $g, 'goes back on failure' );
		$this->assertStringContainsString( 'showMessage(errorMessage(res), \'error\');', $g );
		$this->assertStringContainsString( 'Gardado. Non recibirás o correo de comezo de curso.', $g );

		$p = $this->src( 'includes/class-anpa-socios-colab-page.php' );
		$this->assertStringContainsString( "' data-correo-curso-url=\"' . esc_attr( rest_url( \$base . 'me/correo-curso' ) ) . '\"'", $p );
		$this->assertStringContainsString( "' data-volver-url=\"' . esc_attr( rest_url( \$base . 'volver' ) ) . '\"'", $p );
		$this->assertStringContainsString( '.anpa-colab-app .anpa-colab-correo-curso', $this->src( 'assets/css/colab.css' ) );
	}

	public function test_emailed_links_change_nothing_until_confirmed(): void {
		$js = $this->src( self::JS );
		$t  = $this->js( 'tomarLigazon' );
		$this->assertStringContainsString( '/^#(volver|sen-correo)=(.*)$/', $t );
		$this->assertStringContainsString( "window.history.replaceState(null, '', window.location.pathname + window.location.search)", $t, 'the token leaves the address bar' );
		$this->assertStringContainsString( "m[1] === 'volver' ? 'volver' : 'sen_correo'", $t );
		// Taken before the first screen, and before any request.
		$this->assertLessThan( strpos( $js, 'async function api(' ), strpos( $js, 'var ligazonInicial = tomarLigazon();' ) );
		$this->assertStringContainsString( "volver: root.dataset.volverUrl || ''", $js );

		$r = $this->js( 'renderLigazon' );
		foreach ( array(
			'Volver colaborar coa ANPA',
			'O teu establecemento volverá estar na Rede de colaboradores coas vantaxes que tiña. Ao volver aceptas o acordo de colaboración vixente.',
			'Si, quero volver',
			'Agora non',
			'Deixar de recibir este correo',
			'Non che enviaremos máis o correo de comezo de curso.',
			'Si, non enviar máis',
			'Cancelar',
			'enfocar(h);',
		) as $txt ) {
			$this->assertStringContainsString( $txt, $r, $txt );
		}
		$this->assertStringNotContainsString( 'api(', $r, 'showing the screen sends nothing' );
		$this->assertStringContainsString( 'confirmarLigazon(l)', $r, 'only the confirmation button' );

		$c = $this->js( 'confirmarLigazon' );
		$this->assertStringContainsString( "api('POST', urls.volver, { token: l.token, accion: l.accion }, false)", $c );
		$this->assertStringContainsString( 'res.data.ok !== true', $c );
		$this->assertStringContainsString( "inicio(true, errorMessage(res), 'error');", $c, 'the server message (400 / 429) and the login form' );
		$this->assertStringContainsString( 'Xa estás de novo na Rede. Entra no panel para revisar as túas vantaxes.', $c );

		// The start: the confirmation screen comes before the login form.
		$inicio = substr( $js, (int) strpos( $js, '/* ── Start ──' ) );
		$this->assertStringContainsString( 'if (ligazonInicial && ligazonInicial.token && urls.volver) {', $inicio );
		$this->assertLessThan( strpos( $inicio, 'inicio(false);' ), strpos( $inicio, 'renderLigazon(ligazonInicial);' ) );
		$this->assertStringNotContainsString( 'innerHTML', $js );
	}
}
