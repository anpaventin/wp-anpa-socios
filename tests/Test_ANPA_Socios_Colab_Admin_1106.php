<?php
/**
 * 1.106.0: the junta's side of the collaborators network — the «Usos e
 * consultas» view, its CSV, the new settings, the shop category, the kind
 * of advantage and «Renovar usos».
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';

final class Test_ANPA_Socios_Colab_Admin_1106 extends TestCase {

	private function src(): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php' );
	}

	/**
	 * Body of one method of the admin class.
	 */
	private function fn( string $nome ): string {
		$s    = $this->src();
		$from = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $from, $nome );
		$next = strpos( $s, "\n\t/**", (int) $from );

		return substr( $s, (int) $from, ( false === $next ? strlen( $s ) : $next ) - (int) $from );
	}

	private function privado( string $nome, array $args ) {
		$m = new ReflectionMethod( 'ANPA_Socios_Colab_Admin', $nome );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invokeArgs( null, $args );
	}

	public function test_new_handlers_are_gated(): void {
		$s = $this->src();
		$this->assertStringContainsString( "add_action( 'admin_post_anpa_colab_renovar_usos', array( __CLASS__, 'handle_renovar_usos' ) );", $s );
		$this->assertStringContainsString( "add_action( 'admin_post_anpa_colab_consultas_csv', array( __CLASS__, 'handle_consultas_csv' ) );", $s );
		$this->assertStringContainsString( "self::gardar( 'anpa_colab_renovar_usos' );", $this->fn( 'handle_renovar_usos' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::renovar_usos( $id, self::actor() )', $this->fn( 'handle_renovar_usos' ) );
		$this->assertStringContainsString( "self::gardar( 'anpa_colab_consultas_csv' );", $this->fn( 'handle_consultas_csv' ) );
		$this->assertSame( substr_count( $s, 'public static function handle_' ), substr_count( $s, 'self::gardar( ' ), 'every handler checks capability and nonce' );
		$this->assertStringContainsString( "wp_nonce_field( 'anpa_colab_renovar_usos' );", $s );
		$this->assertStringContainsString( "'anpa_colab_consultas_csv' );", $this->fn( 'render_consultas' ), 'the CSV link carries a nonce' );
		$this->assertStringContainsString( 'if ( ! current_user_can( self::CAP ) ) {', $this->fn( 'render_consultas' ) );
	}

	public function test_csv_is_safe_and_carries_no_email(): void {
		$fn = $this->fn( 'handle_consultas_csv' );
		$this->assertStringContainsString( 'nocache_headers();', $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Csv::UTF8_BOM', $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Csv::row(', $fn, 'cells go through the formula guard' );
		$this->assertStringContainsString( 'self::CONSULTAS_CSV_MAX, 0 )', $fn );
		$this->assertSame( 5000, ANPA_Socios_Colab_Admin::CONSULTAS_CSV_MAX );
		$this->assertSame( 50, ANPA_Socios_Colab_Admin::CONSULTAS_PAXINA );
		$this->assertStringNotContainsString( 'email', strtolower( $fn ), 'no email column' );
		$this->assertSame( 8, substr_count( $fn, "__( '" ) - 1, 'eight columns (plus the unknown-code label)' );

		$fila = ANPA_Socios_Csv::row( array( '=HYPERLINK("x")', '+1', '-2', '@SUM(A1)', "\tx", "\rx", 'Ana' ) );
		$this->assertSame( "\"'=HYPERLINK(\"\"x\"\")\",\"'+1\",\"'-2\",\"'@SUM(A1)\",\"'\tx\",\"'\rx\",\"Ana\"\r\n", $fila );
	}

	public function test_log_never_shows_family_emails(): void {
		$fn = $this->fn( 'render_consultas' );
		$this->assertStringNotContainsString( "['email']", $fn );
		$this->assertStringContainsString( 'self::nomes( $familia )', $fn );
		$this->assertStringContainsString( "__( 'familia nº %d', 'anpa-socios' )", $fn );
		$this->assertStringContainsString( "esc_html__( 'Código non recoñecido', 'anpa-socios' )", $fn );
		// The email lookup returns the family id only, prepared.
		$lookup = $this->fn( 'familia_por_email' );
		$this->assertStringContainsString( "\$wpdb->prepare( 'SELECT COALESCE(NULLIF(familia_id, 0), id) FROM ' . ANPA_Socios_DB::tabela_socios() . \" WHERE email = %s", $lookup );
		$this->assertStringContainsString( 'is_email( $email )', $lookup );
		// Links carry the family number, never the email typed.
		$filtros = $this->fn( 'filtros_consultas' );
		$this->assertStringContainsString( "\$args['familia']       = \$familia;", $filtros );
		$this->assertStringNotContainsString( "\$args['familia']       = \$familia_txt", $filtros );
	}

	/** 1.120.0: «Anular este uso» from the log: a confirmation, a nonce, the handler. */
	public function test_cancel_a_use_from_the_log(): void {
		$fn = $this->fn( 'render_consultas' );
		$this->assertStringContainsString( "self::render_anular_uso( \$f['args'], \$base );", $fn );
		$this->assertStringContainsString( 'self::celda_uso( $c, $base )', $fn );
		$cel = $this->fn( 'celda_uso' );
		$this->assertStringContainsString( "if ( 'uso' !== (string) ( \$c['tipo'] ?? '' ) || \$uso <= 0 ) {", $cel, 'only a use row with its use' );
		$this->assertStringContainsString( "esc_html__( 'Anular este uso', 'anpa-socios' )", $cel );
		$this->assertSame( 1, substr_count( $cel, "'Anular este uso'" ), 'only while the use still counts' );
		$conf = $this->fn( 'render_anular_uso' );
		$this->assertStringContainsString( '<input type="hidden" name="action" value="anpa_colab_anular_uso">', $conf );
		$this->assertStringContainsString( "wp_nonce_field( 'anpa_colab_anular_uso' );", $conf );
		$this->assertStringContainsString( "if ( null === \$u || (int) \$u['desfeito_ts'] > 0 ) {", $conf, 'nothing to confirm for an undone use' );
		$this->assertStringNotContainsString( "['email']", $conf, 'no family email' );
		$h = $this->fn( 'handle_anular_uso' );
		$this->assertStringStartsWith( "function handle_anular_uso(): void {\n\t\tself::gardar( 'anpa_colab_anular_uso' );", ltrim( $h ), 'capability and nonce first' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::anular_uso( $id, self::actor(), $motivo )', $h );
	}

	public function test_filters_are_whitelisted(): void {
		$fn = $this->fn( 'filtros_consultas' );
		$this->assertStringContainsString( "in_array( \$tipo, array( 'consulta', 'uso', 'desfeito' ), true )", $fn );
		$this->assertStringContainsString( "in_array( \$resultado, array( 'valida', 'non_valida' ), true )", $fn );
		$this->assertStringContainsString( "absint( \$g( 'comercio' ) )", $fn );
		$this->assertStringContainsString( "ANPA_Socios_Colab::data( \$g( 'dende' ) )", $fn );
		$this->assertStringContainsString( 'time() - 29 * DAY_IN_SECONDS', $fn, 'last 30 days by default' );
	}

	public function test_labels_of_a_check(): void {
		$this->assertSame( 'Consulta do carné (posible uso)', $this->privado( 'etiqueta_consulta', array( 'tipo', 'consulta' ) ) );
		$this->assertSame( 'Uso aplicado', $this->privado( 'etiqueta_consulta', array( 'tipo', 'uso' ) ) );
		$this->assertSame( 'Uso desfeito', $this->privado( 'etiqueta_consulta', array( 'tipo', 'desfeito' ) ) );
		$this->assertSame( 'Carné válido', $this->privado( 'etiqueta_consulta', array( 'resultado', 'valida' ) ) );
		$this->assertSame( 'Carné non válido', $this->privado( 'etiqueta_consulta', array( 'resultado', 'non_valida' ) ) );
		$this->assertSame( 'Sen identificar o comercio', $this->privado( 'etiqueta_consulta', array( 'orixe', 'publica' ) ) );
		$this->assertSame( 'Caixa do comercio', $this->privado( 'etiqueta_consulta', array( 'orixe', 'caixa' ) ) );
		$this->assertSame( 'Sen identificar', $this->privado( 'nome_comercio', array( array( 'comercio_id' => 0, 'comercio_nome' => '' ) ) ) );
		$this->assertSame( 'Froitas Ana', $this->privado( 'nome_comercio', array( array( 'comercio_id' => 3, 'comercio_nome' => 'Froitas Ana' ) ) ) );
	}

	public function test_kinds_of_advantage_follow_the_rules(): void {
		$tipos = $this->privado( 'tipos_vantaxe', array() );
		$this->assertSame( ANPA_Socios_Colab::TIPOS, array_keys( $tipos ) );
		$this->assertSame( 'Porcentaxe de desconto', $tipos['porcentaxe'] );
		$this->assertSame( 'Outra vantaxe', $tipos['outra'] );
		$ed = $this->fn( 'render_oferta_editar' );
		$this->assertStringContainsString( 'name="oferta[tipo]"', $ed );
		$this->assertStringContainsString( 'name="oferta[valor]"', $ed );
		$this->assertStringContainsString( "esc_html__( 'Sen límite', 'anpa-socios' )", $ed );
		$this->assertStringContainsString( "get_transient( 'anpa_colab_oferta_form_' . get_current_user_id() )", $ed, 'errors come back to the form' );
		$this->assertStringContainsString( "set_transient( 'anpa_colab_oferta_form_' . get_current_user_id()", $this->fn( 'handle_oferta_editar' ) );
	}

	public function test_settings_are_clamped(): void {
		$fn = $this->fn( 'handle_axustes' );
		// 1.113.0: the clamps live in numero_axuste(), shared with the setup wizard.
		$this->assertStringContainsString( "self::numero_axuste( ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS, wp_unslash( \$_POST['caixa_horas'] ) )", $fn );
		$this->assertStringContainsString( "self::numero_axuste( ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES, wp_unslash( \$_POST['consultas_meses'] ) )", $fn );
		$this->assertStringContainsString( "self::numero_axuste( ANPA_Socios_Colab_DB::OPTION_HORAS, wp_unslash( \$_POST['horas'] ) )", $fn );
		$n = $this->fn( 'numero_axuste' );
		$this->assertStringContainsString( 'return max( 1, min( 720, $n ) );', $n );
		$this->assertStringContainsString( 'return max( 0, min( 120, $n ) );', $n );
		$this->assertStringContainsString( 'return max( 0, min( 720, $n ) );', $n );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS, $caixa, false', $fn );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES, $meses, false', $fn );
	}

	public function test_shop_category_is_whitelisted(): void {
		$fn = $this->fn( 'handle_comercio' );
		$this->assertStringContainsString( "array_key_exists( \$cat, ANPA_Socios_Colab::categorias() ) ? \$cat : ''", $fn );
		$this->assertStringContainsString( 'name="comercio[categoria]"', $this->fn( 'render_comercios' ) );
	}

	public function test_renew_only_limited_offers_and_announced_wording(): void {
		$of = $this->fn( 'render_ofertas' );
		$this->assertStringContainsString( "\$limite = (int) \$o['usos_familia'] > 0;", $of );
		$this->assertStringContainsString( "__( 'Anunciada o %s', 'anpa-socios' )", $of );
		$this->assertStringContainsString( "__( 'Pendente de anunciar', 'anpa-socios' )", $of );
		$this->assertStringNotContainsString( '(dende o %s)', $of );
		$re = $this->fn( 'render_renovar' );
		$this->assertStringContainsString( "(int) \$o['usos_familia'] <= 0", $re );
		$this->assertStringContainsString( 'As familias que xa a usaron poderán usala de novo. Non se borra o historial.', $re );
	}
}
