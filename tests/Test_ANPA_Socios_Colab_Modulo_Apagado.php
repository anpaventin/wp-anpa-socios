<?php
/**
 * 1.110.0 (phase 0): with the collaborators module off it stays quiet — the
 * hourly job sends nothing and changes no shop (only the retention purge
 * runs), and the admin-post handlers refuse to act except the settings and
 * the agreement that are needed to turn it on.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Modulo_Apagado extends TestCase {

	const FICHEIROS = array(
		'includes/class-anpa-socios-colab-admin.php',
		'includes/class-anpa-socios-colab-captacion-admin.php',
		'includes/class-anpa-socios-colab-publicacion.php',
		// 1.118.0: «Textos dos materiais» (only printed while the module is on).
		'includes/class-anpa-socios-colab-materiais.php',
	);

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $rel, string $name ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	/**
	 * Every admin-post action of the module => [file, handler].
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	private function accions(): array {
		$out = array();
		foreach ( self::FICHEIROS as $f ) {
			$s = $this->src( $f );
			preg_match_all( "/add_action\( 'admin_post_(anpa_colab_[a-z_]+)', array\( __CLASS__, '(handle_[a-z_]+)' \) \)/", $s, $m, PREG_SET_ORDER );
			foreach ( $m as $x ) {
				$out[ $x[1] ] = array( $f, $x[2] );
			}
			// Publication: the action names are class constants.
			preg_match_all( "/add_action\( 'admin_post_' \. self::(ACCION_[A-Z]+), array\( __CLASS__, '(handle_[a-z_]+)' \) \)/", $s, $m, PREG_SET_ORDER );
			foreach ( $m as $x ) {
				preg_match( "/const " . $x[1] . "\s*=\s*'([a-z_]+)'/", $s, $c );
				$out[ $c[1] ] = array( $f, $x[2] );
			}
		}

		return $out;
	}

	// ── The rule ──────────────────────────────────────────────────────

	public function test_with_the_module_off_only_settings_and_agreement_pass(): void {
		$this->assertSame(
			array( 'anpa_colab_axustes', 'anpa_colab_acordo', 'anpa_colab_adhesion', 'anpa_colab_rexeitamento' ),
			ANPA_Socios_Colab::ACCIONS_CON_MODULO_APAGADO
		);
		foreach ( array_keys( $this->accions() ) as $a ) {
			$this->assertTrue( ANPA_Socios_Colab::accion_permitida( $a, true ), $a . ' works with the module on' );
			$this->assertSame( in_array( $a, ANPA_Socios_Colab::ACCIONS_CON_MODULO_APAGADO, true ), ANPA_Socios_Colab::accion_permitida( $a, false ), $a );
		}
		$this->assertFalse( ANPA_Socios_Colab::accion_permitida( 'anpa_colab_acordo_doc', false ) );
		$this->assertFalse( ANPA_Socios_Colab::accion_permitida( '', false ) );
	}

	public function test_every_handler_is_known_and_the_allowed_ones_exist(): void {
		$accions = $this->accions();
		// 1.120.0: + anpa_colab_anular_uso (the junta cancels a use); not while off.
		// 1.121.0: + anpa_colab_importar, anpa_colab_importar_confirmar; not while off.
		// 1.122.0: + anpa_colab_logos_pendentes; not while off.
		// 1.124.0: + anpa_colab_aspecto_materiais; not while off.
		$this->assertCount( 36, $accions,'a new handler must be added here (and decide whether it works while off)' );
		$this->assertNotContains( 'anpa_colab_anular_uso', ANPA_Socios_Colab::ACCIONS_CON_MODULO_APAGADO );
		$this->assertNotContains( 'anpa_colab_importar', ANPA_Socios_Colab::ACCIONS_CON_MODULO_APAGADO );
		$this->assertNotContains( 'anpa_colab_importar_confirmar', ANPA_Socios_Colab::ACCIONS_CON_MODULO_APAGADO );
		foreach ( ANPA_Socios_Colab::ACCIONS_CON_MODULO_APAGADO as $a ) {
			$this->assertArrayHasKey( $a, $accions, $a );
		}
	}

	public function test_the_allowed_ones_are_exactly_the_forms_printed_while_off(): void {
		$axustes = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'render_vista_axustes' );
		$antes   = substr( $axustes, 0, (int) strpos( $axustes, 'if ( ! $activo ) {' ) );
		$cap     = $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'render_acordo' )
			. $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'render_rexeitamento' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion_Admin::render_acordo( $post );', $antes );
		$this->assertStringContainsString( 'self::render_rexeitamento( $post );', $cap );
		preg_match_all( '/name="action" value="(anpa_colab_[a-z_]+)"/', $antes . $cap, $m );
		$impresas = array_values( array_unique( $m[1] ) );
		sort( $impresas );
		$permitidas = ANPA_Socios_Colab::ACCIONS_CON_MODULO_APAGADO;
		sort( $permitidas );
		$this->assertSame( $permitidas, $impresas );
	}

	// ── Every handler goes through the gate ───────────────────────────

	public function test_every_handler_checks_the_module_with_its_own_action(): void {
		foreach ( $this->accions() as $accion => list( $f, $handler ) ) {
			$h = $this->fn( $f, $handler );
			if ( 'handle_acordo_doc' === $handler ) {
				$this->assertStringContainsString( "ANPA_Socios_Colab_Admin::rexeitar_se_apagado( 'anpa_colab_acordo_doc' );", $h );
				continue;
			}
			$this->assertMatchesRegularExpression( '/self::gard(ar|ia)\( (\'' . $accion . '\'|self::ACCION_[A-Z]+) \);/', $h, $handler . ' is gated with its own action' );
		}
		$a = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'gardar' );
		$this->assertLessThan( strpos( $a, 'self::rexeitar_se_apagado( $accion );' ), strpos( $a, 'check_admin_referer( $accion );' ), 'nonce first, then the module' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Admin::rexeitar_se_apagado( $accion );', $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'gardar' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Admin::rexeitar_se_apagado( $accion );', $this->fn( 'includes/class-anpa-socios-colab-publicacion.php', 'gardia' ) );
		$r = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'rexeitar_se_apagado' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::accion_permitida( $accion, ANPA_Socios_Colab_DB::activo() )', $r );
		$this->assertStringContainsString( "add_query_arg( 'colab_msg', 'modulo_apagado', self::url( 'axustes' ) )", $r );
		$this->assertStringContainsString( 'exit;', $r );
		$this->assertStringContainsString( "'modulo_apagado'        => array( 'warning',", $this->src( 'includes/class-anpa-socios-colab-admin.php' ) );
	}

	// ── The hourly job ────────────────────────────────────────────────

	public function test_hourly_job_sends_nothing_and_changes_no_shop_while_off(): void {
		$svc = 'includes/class-anpa-socios-colab-service.php';
		$a   = $this->fn( $svc, 'aprobar_vencidas' );
		$this->assertLessThan( strpos( $a, 'self::resolver(' ), strpos( $a, '! ANPA_Socios_Colab_DB::activo()' ), 'no automatic approval while off' );
		$this->assertStringContainsString( "if ( ! ANPA_Socios_Colab_DB::activo() ) {\n\t\t\treturn;", $this->fn( $svc, 'limpar_cache_diaria' ) );

		$l = $this->fn( 'includes/class-anpa-socios-colab-db.php', 'limpar_caducados' );
		$this->assertStringContainsString( "if ( self::activo() ) {\n\t\t\t\tANPA_Socios_Colab_Service::rematar_colaboracions();", $l, 'no collaboration ends (nor its email) while off' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::purgar_baixas();', $l, 'the retention purge runs on or off' );

		$this->assertStringStartsWith( "function executar_se_toca(): int {\n\t\tif ( ! self::esquema() || ! ANPA_Socios_Colab_DB::activo()", $this->fn( 'includes/class-anpa-socios-colab-curso.php', 'executar_se_toca' ), 'no course email while off' );
		$this->assertStringContainsString( "if ( ! class_exists( 'ANPA_Socios_Colab_DB' ) || ! ANPA_Socios_Colab_DB::activo() ) {\n\t\t\treturn;", $this->fn( 'includes/class-anpa-socios-colab-publicacion.php', 'executar_se_toca' ), 'no publication while off' );

		// The purge (allowed while off) mails nobody.
		foreach ( array( 'purgar_baixas', 'eliminar_por_retencion', 'depurar_comercio' ) as $f ) {
			$c = $this->fn( $svc, $f );
			foreach ( array( 'wp_mail', 'ANPA_Socios_Email', 'enviar_', 'Telegram', 'avisar' ) as $x ) {
				$this->assertStringNotContainsString( $x, $c, $f . ' must not send (' . $x . ')' );
			}
		}
		// The applications clean-up only deletes expired rows.
		$cap = $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'limpar_caducados' );
		$this->assertStringNotContainsString( 'mail', $cap );
		$this->assertSame( 2, substr_count( $cap, 'DELETE FROM' ) );
	}
}
