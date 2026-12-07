<?php
/**
 * 1.109.0: the life cycle of a collaboration on the screens — the end date
 * of a shop (admin form, shop panel, application form), the removal with a
 * reason, the reactivation, the «Estado» column and the standard rejection
 * message of an application.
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

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion-admin.php';

final class Test_ANPA_Socios_Colab_Ciclo_Admin extends TestCase {

	const ADMIN = 'includes/class-anpa-socios-colab-admin.php';
	const CAP   = 'includes/class-anpa-socios-colab-captacion-admin.php';

	private function src( string $f = self::ADMIN ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $f );
	}

	/**
	 * Body of one method.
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

	private function privado( string $clase, string $nome, array $args ) {
		$m = new ReflectionMethod( $clase, $nome );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invokeArgs( null, $args );
	}

	private function estado( array $col, string $data = '' ): array {
		return $this->privado( 'ANPA_Socios_Colab_Admin', 'texto_estado', array( $col, ANPA_Socios_Colab::motivos_baixa(), $data ) );
	}

	public function test_new_handlers_are_registered_and_gated(): void {
		$reg = $this->fn( 'register' );
		foreach ( array( 'handle_comercio_baixa' => 'anpa_colab_comercio_baixa', 'handle_comercio_reactivar' => 'anpa_colab_comercio_reactivar', 'handle_comercio_estado' => 'anpa_colab_comercio_estado' ) as $h => $nonce ) {
			$this->assertStringContainsString( "add_action( 'admin_post_" . $nonce . "', array( __CLASS__, '" . $h . "' ) );", $reg, $h );
			$this->assertStringStartsWith( 'function ' . $h . "(): void {\n\t\tself::gardar( '" . $nonce . "' );", $this->fn( $h ), $h . ': the gate first' );
		}
		$this->assertStringContainsString( "wp_nonce_field( 'anpa_colab_comercio_baixa' );", $this->fn( 'render_baixa_form' ) );
		$this->assertStringContainsString( "wp_nonce_field( 'anpa_colab_comercio_reactivar' );", $this->fn( 'render_reactivar_form' ) );
		// The old switch stays registered, but its form is no longer printed.
		$this->assertStringNotContainsString( 'value="anpa_colab_comercio_estado"', $this->src() );
		$this->assertStringNotContainsString( "'Desactivar'", $this->src() );

		$cap = $this->fn( 'register', self::CAP );
		$this->assertStringContainsString( "add_action( 'admin_post_anpa_colab_rexeitamento', array( __CLASS__, 'handle_rexeitamento' ) );", $cap );
		$this->assertStringStartsWith( "function handle_rexeitamento(): void {\n\t\tself::gardar( 'anpa_colab_rexeitamento' );", $this->fn( 'handle_rexeitamento', self::CAP ) );
	}

	public function test_removal_needs_a_reason_and_uses_the_service(): void {
		$h = $this->fn( 'handle_comercio_baixa' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_baixa( $in )', $h );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::dar_baixa_comercio( $id, ANPA_Socios_Colab::tipo_de_motivo( $motivo ), $motivo,', $h );
		$this->assertLessThan( strpos( $h, 'dar_baixa_comercio(' ), strpos( $h, "if ( array() !== \$r['erros'] ) {" ), 'checked before anything is done' );
		// What was typed comes back through a per-user transient; only the id travels.
		$this->assertStringContainsString( "set_transient( 'anpa_colab_baixa_form_' . get_current_user_id(), array( 'id' => \$id, 'datos' => \$r['datos'], 'erros' => \$r['erros'] )", $h );
		$this->assertStringContainsString( "self::volver( 'comercio_baixa_campos', 'establecementos', array( 'baixa' => \$id ) );", $h );
		$this->assertStringNotContainsString( "'texto' => \$", substr( $h, (int) strpos( $h, 'self::volver(' ) ), 'no free text in the URL' );
		$this->assertStringContainsString( 'absint(', $h );

		$r = $this->fn( 'handle_comercio_reactivar' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::reactivar_comercio( $id, self::actor() )', $r );

		// The pure rule: a reason of the list; «Outro motivo» needs its text.
		$this->assertArrayHasKey( 'motivo', ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'inventado' ) )['erros'] );
		$this->assertArrayHasKey( 'texto', ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'outro', 'texto' => '' ) )['erros'] );
		$this->assertSame( array(), ANPA_Socios_Colab::limpar_baixa( array( 'motivo' => 'pechou', 'texto' => '' ) )['erros'] );
		$this->assertSame( 'propia', ANPA_Socios_Colab::tipo_de_motivo( 'peticion' ) );
		$this->assertSame( 'xunta', ANPA_Socios_Colab::tipo_de_motivo( 'outro' ) );
	}

	public function test_removal_form_is_accessible_and_needs_no_javascript(): void {
		$f = $this->fn( 'render_baixa_form' );
		foreach ( array( '<details', '<summary>', 'value="anpa_colab_comercio_baixa"', 'name="motivo" required', 'ANPA_Socios_Colab::motivos_baixa()', 'name="texto"', 'ANPA_Socios_Colab::BAIXA_TEXTO_MAX', 'Obrigatorio se escolles “Outro motivo”. Envíase ao establecemento.', 'O establecemento recibirá un correo co motivo e as súas vantaxes deixarán de estar dispoñibles.', 'aria-describedby', 'aria-invalid="true"', 'esc_textarea(', "<label for=\"' . esc_attr( \$base . '-motivo' )" ) as $txt ) {
			$this->assertStringContainsString( $txt, $f, $txt );
		}
		$this->assertStringContainsString( "( array() !== \$garda ? ' open' : '' )", $f, 'open again after an error' );
		$this->assertSame( 500, ANPA_Socios_Colab::BAIXA_TEXTO_MAX );

		$re = $this->fn( 'render_reactivar_form' );
		$this->assertStringContainsString( "esc_html__( 'Reactivar', 'anpa-socios' )", $re );
		$this->assertStringContainsString( 'Dado de baixa pola xunta: non recibe os correos automáticos de comezo de curso.', $re );
		$this->assertStringContainsString( 'if ( $pola_xunta ) {', $re );

		$c = $this->fn( 'render_comercios' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::colaboracion( $c )', $c );
		$this->assertStringContainsString( "self::render_reactivar_form( \$post, (int) \$c['id'], 'xunta' === (string) ( \$col['baixa_tipo'] ?? '' ) );", $c );
		$this->assertStringContainsString( "get_transient( 'anpa_colab_baixa_form_' . get_current_user_id() )", $c );
		$this->assertStringContainsString( "delete_transient( 'anpa_colab_baixa_form_' . get_current_user_id() )", $c );
	}

	public function test_state_column_in_words(): void {
		$this->assertSame( array( 'estado' => 'Activo', 'motivo' => '' ), $this->estado( array( 'activa' => true, 'ata' => '' ) ) );
		$this->assertSame( 'Activo · ata o 30/06/2027', $this->estado( array( 'activa' => true, 'ata' => '2027-06-30' ) )['estado'] );
		$this->assertSame( 'Desactivado', $this->estado( array( 'activa' => false, 'baixa_tipo' => '' ) )['estado'], 'a shop switched off before 1.109.0' );
		$x = $this->estado( array( 'activa' => false, 'baixa_tipo' => 'xunta', 'baixa_motivo' => 'pechou', 'baixa_motivo_texto' => '', 'baixa_texto' => '' ), '3/12/2026' );
		$this->assertSame( 'Baixa pola xunta · 3/12/2026', $x['estado'] );
		$this->assertSame( 'O establecemento pechou ou cambiou de actividade', $x['motivo'], 'the label from the list' );
		$o = $this->estado( array( 'activa' => false, 'baixa_tipo' => 'xunta', 'baixa_motivo' => 'outro', 'baixa_motivo_texto' => 'Outro motivo', 'baixa_texto' => "Non  respondeu\nnunca" ) );
		$this->assertSame( 'Baixa pola xunta', $o['estado'] );
		$this->assertSame( 'Outro motivo: Non respondeu nunca', $o['motivo'] );
		$p = $this->estado( array( 'activa' => false, 'baixa_tipo' => 'propia', 'baixa_motivo' => '', 'baixa_texto' => '' ), '1/12/2026' );
		$this->assertSame( array( 'estado' => 'Baixa propia · 1/12/2026', 'motivo' => '' ), $p );
		$r = $this->estado( array( 'activa' => false, 'baixa_tipo' => 'remate', 'baixa_texto' => 'x' ), '1/7/2027' );
		$this->assertSame( array( 'estado' => 'Colaboración rematada · 1/7/2027', 'motivo' => '' ), $r );
		$longo = $this->estado( array( 'activa' => false, 'baixa_tipo' => 'xunta', 'baixa_motivo' => 'outro', 'baixa_texto' => str_repeat( 'á', 400 ) ) );
		$this->assertSame( 120, mb_strlen( $longo['motivo'] ), 'shortened' );
		$this->assertStringEndsWith( '…', $longo['motivo'] );
		// Printed escaped.
		$c = $this->fn( 'render_comercios' );
		// 1.136.0: the state text is printed through badge() (escaped there), same text.
		$this->assertStringContainsString( "self::badge( \$estado['estado'], \$slug_estado )", $c );
		$this->assertStringContainsString( "'<br><small>' . esc_html( \$estado['motivo'] ) . '</small>'", $c );
	}

	public function test_end_date_in_the_shop_form(): void {
		$c = $this->fn( 'render_comercios' );
		$this->assertStringContainsString( 'name="comercio[colabora_ata]"', $c );
		$this->assertStringContainsString( 'type="date"', $c );
		$this->assertStringContainsString( "esc_html__( 'Colabora ata (opcional)', 'anpa-socios' )", $c );
		$this->assertStringContainsString( 'Baleiro quere dicir sen data de fin. Ao pasar ese día, o establecemento sae da Rede só.', $c );
		$this->assertStringContainsString( "esc_attr( ANPA_Socios_Colab::data( \$v( 'colabora_ata' ) ) )", $c );

		$h = $this->fn( 'handle_comercio' );
		$this->assertLessThan( strpos( $h, 'Service::fixar_remate(' ), strpos( $h, 'Service::gardar_comercio(' ), 'the rest is saved first' );
		$this->assertStringContainsString( 'if ( $ata !== $antes ) {', $h, 'only when it changed' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::fixar_remate( (int) $res, $ata, self::actor() )', $h );
		$this->assertStringContainsString( 'is_wp_error( $fx )', $h );
		$this->assertStringContainsString( "self::volver( 'aviso', 'establecementos', array( 'editar' => (int) \$res ) );", $h, 'only ids in the URL' );
		$this->assertStringContainsString( "set_transient( 'anpa_colab_aviso_' . get_current_user_id()", $this->fn( 'gardar_aviso' ) );
		$this->assertSame( '2027-06-30', $this->privado( 'ANPA_Socios_Colab_Admin', 'ata_de', array( array( 'colabora_ata' => '2027-06-30' ) ) ) );
		$this->assertSame( '', $this->privado( 'ANPA_Socios_Colab_Admin', 'ata_de', array( array( 'colabora_ata' => '0000-00-00' ) ) ) );
		$this->assertSame( '', $this->privado( 'ANPA_Socios_Colab_Admin', 'ata_de', array( null ) ) );
	}

	public function test_notices(): void {
		$av = $this->fn( 'render_aviso' );
		foreach ( array( 'comercio_baixa', 'comercio_baixa_campos', 'comercio_baixa_xa', 'comercio_reactivado', 'comercio_reactivar_xa' ) as $k ) {
			$this->assertStringContainsString( "'" . $k . "'", $av, $k );
			$this->assertSame( $k, sanitize_key( $k ) );
		}
		$this->assertStringContainsString( "if ( 'aviso' === \$k ) {", $av );
		$this->assertStringContainsString( "delete_transient( \$chave );", $av, 'shown once' );
		$this->assertStringContainsString( "array( 'success', 'warning', 'error', 'info' )", $av );
		$this->assertStringContainsString( "esc_html( \$m[ \$k ][1] )", $av );
		$cap = ANPA_Socios_Colab_Captacion_Admin::avisos( array(), '' );
		foreach ( array( 'cap_rexeitamento', 'cap_rexeitamento_orixe', 'cap_rexeitamento_vacio' ) as $k ) {
			$this->assertArrayHasKey( $k, $cap, $k );
		}
	}

	public function test_rejection_starts_from_the_standard_message(): void {
		$card = $this->fn( 'render_solicitude', self::CAP );
		$this->assertStringContainsString( 'esc_textarea( ANPA_Socios_Colab_Captacion::mensaxe_rexeitamento() )', $card );
		$this->assertStringContainsString( "maxlength=\"' . (int) ANPA_Socios_Colab::REXEITAMENTO_MAX . '\"", $card );
		$this->assertStringContainsString( 'Esta é a mensaxe estándar. Podes cambiala antes de enviala.', $card );
		$this->assertStringContainsString( 'name="motivo" rows="2" class="large-text" maxlength="500" required></textarea>', $card, 'corrections keep their own empty box' );
		$this->assertLessThan( strpos( $card, 'value="rexeitar"' ), strpos( $card, 'value="correccions"' ) );
		$this->assertSame( 600, ANPA_Socios_Colab::REXEITAMENTO_MAX );
		$this->assertStringContainsString( "self::motivo_post( 'rexeitar' === \$accion ? ANPA_Socios_Colab::REXEITAMENTO_MAX : 500 )", $this->fn( 'handle_solicitude', self::CAP ) );

		$h = $this->fn( 'handle_rexeitamento', self::CAP );
		$this->assertStringContainsString( "\$texto     = \$restaurar ? '' : self::motivo_post( ANPA_Socios_Colab::REXEITAMENTO_MAX, 'texto' );", $h, '«Restaurar» saves the empty text' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::gardar_mensaxe_rexeitamento( $texto, self::actor() )', $h );
		$this->assertStringContainsString( "'axustes', array(), '#colab-rexeitamento'", $h );

		$f = $this->fn( 'render_rexeitamento', self::CAP );
		foreach ( array( 'Mensaxe estándar de rexeitamento', 'value="anpa_colab_rexeitamento"', 'name="texto"', 'Restaurar o texto por defecto', 'name="restaurar" value="1"', 'formnovalidate', 'esc_textarea( ANPA_Socios_Colab_Captacion::mensaxe_rexeitamento() )' ) as $txt ) {
			$this->assertStringContainsString( $txt, $f, $txt );
		}
		$this->assertStringContainsString( 'self::render_rexeitamento( $post );', $this->fn( 'render_acordo', self::CAP ), 'next to the agreement in Axustes' );
	}

	public function test_application_end_date_on_the_card_and_the_edit_form(): void {
		$this->assertContains( 'colabora_ata', ANPA_Socios_Colab_Captacion_Admin::CAMPOS_SOLICITUDE );
		$card = $this->fn( 'render_solicitude', self::CAP );
		$this->assertStringContainsString( "ANPA_Socios_Colab::texto_colaboracion( (string) \$s['colabora_ata'] )", $card );
		$ed = $this->fn( 'render_solicitude_editar', self::CAP );
		$this->assertStringContainsString( 'name="solicitude[colabora_ata]"', $ed );
		$this->assertStringContainsString( "self::erro_campo( \$erros, 'colabora_ata' )", $ed );
		$this->assertSame( 'Ata o 30/06/2027', ANPA_Socios_Colab::texto_colaboracion( '2027-06-30' ) );
		$this->assertSame( 'Sen data de fin', ANPA_Socios_Colab::texto_colaboracion( '' ) );
	}

	public function test_shop_panel_section(): void {
		$js = $this->src( 'assets/js/colab-portal.js' );
		// 1.119.0: each section is a tab of the panel menu, in this order.
		$this->assertStringContainsString( "{ id: 'vantaxes', sec: seccionOfertas() },\n\t\t\t{ id: 'colaboracion', sec: seccionColaboracion() },\n\t\t\t{ id: 'qr', sec: seccionQr() },", $js );
		foreach ( array( 'A túa colaboración', 'Sen data de fin', 'Colaborar ata', 'Darse de baixa da Rede', 'As túas vantaxes deixarán de estar dispoñibles para as familias. Podes volver cando queiras escribindo á ANPA.', 'Si, darme de baixa', "'aria-expanded'", "'aria-controls'" ) as $txt ) {
			$this->assertStringContainsString( $txt, $js, $txt );
		}
		$this->assertStringContainsString( "api('POST', urls.colaboracion, { ata: ata }, true)", $js );
		$this->assertStringContainsString( "api('POST', urls.baixa, { confirmo: true }, true)", $js );
		$this->assertStringContainsString( "typeof f.ata === 'string'", $js, 'the field error next to the input' );
		$this->assertStringContainsString( 'res.data.baixa !== true', $js );
		$this->assertMatchesRegularExpression( '/sessionEnded\(contacto[\s\S]{0,600}\'success\'\);/', $js, 'the session ends with a clear message' );
		$this->assertStringNotContainsString( 'innerHTML', $js );
		$p = $this->src( 'includes/class-anpa-socios-colab-page.php' );
		$this->assertStringContainsString( "' data-colaboracion-url=\"' . esc_attr( rest_url( \$base . 'me/colaboracion' ) ) . '\"'", $p );
		$this->assertStringContainsString( "' data-baixa-url=\"' . esc_attr( rest_url( \$base . 'me/baixa' ) ) . '\"'", $p );
		$css = $this->src( 'assets/css/colab.css' );
		$this->assertStringContainsString( '.anpa-colab-app .anpa-colab-baixa-confirmar[hidden]', $css );
	}

	public function test_application_form_end_date(): void {
		$js = $this->src( 'assets/js/colab-adhesion.js' );
		$this->assertStringContainsString( "'vantaxe', 'colabora_ata', 'acepta']", $js, 'sent and its errors shown like the other fields' );
		$this->assertStringContainsString( "name: 'colabora_ata', type: 'date'", $js );
		$this->assertStringContainsString( 'attrs: { min: hoxe() }', $js );
		$this->assertStringContainsString( 'Deixao baleiro se non queres pór data de fin. Poderás cambialo despois.', $js );
		$this->assertStringNotContainsString( 'innerHTML', $js );
	}
}
