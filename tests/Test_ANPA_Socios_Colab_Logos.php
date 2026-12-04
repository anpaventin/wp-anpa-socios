<?php
/**
 * 1.122.0: logos by link — schema 1.8.0, the pure rules, and the wiring of
 * the contact and application logos (carried to the shop, cleaned up on
 * delete, reject and purge), the junta form, the CSV column, the public
 * form and the shop panel.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';

final class Test_ANPA_Socios_Colab_Logos extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $rel, string $name ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	// ── Schema 1.8.0 ──────────────────────────────────────────────────

	public function test_schema_1_8_0_has_the_logo_columns(): void {
		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "const DB_VERSION     = '1.9.0';", $db );
		$ct = substr( $db, (int) strpos( $db, "dbDelta( 'CREATE TABLE ' . self::contactos()" ) );
		$ct = substr( $ct, 0, (int) strpos( $ct, 'PRIMARY KEY' ) );
		foreach ( array( 'logo_id bigint(20) unsigned not null default 0', "logo_orixe varchar(500) not null default ''", 'logo_revisar tinyint(1) unsigned not null default 0' ) as $col ) {
			$this->assertStringContainsString( $col, $ct, 'contactos: ' . $col );
		}
		$this->assertStringContainsString( "SHOW COLUMNS FROM ' . self::solicitudes() . \" LIKE 'logo_id'\"", $db, 'the stamp is not enough: the columns are checked' );
		$this->assertStringContainsString( "SHOW COLUMNS FROM ' . self::contactos() . \" LIKE 'logo_revisar'\"", $db );
	}

	// ── Pure rules ────────────────────────────────────────────────────

	public function test_a_doubtful_logo_is_wide_or_looks_like_a_screenshot(): void {
		$this->assertFalse( ANPA_Socios_Colab::imaxe_dubidosa( 400, 400, 'logo.png' ) );
		$this->assertFalse( ANPA_Socios_Colab::imaxe_dubidosa( 800, 400, 'logo.png' ), 'twice as wide is still fine' );
		$this->assertTrue( ANPA_Socios_Colab::imaxe_dubidosa( 801, 400, 'logo.png' ) );
		$this->assertTrue( ANPA_Socios_Colab::imaxe_dubidosa( 300, 300, 'Captura de pantalla.png' ) );
		$this->assertTrue( ANPA_Socios_Colab::imaxe_dubidosa( 300, 300, 'WhatsApp Image.jpeg' ) );
	}

	public function test_the_contact_keeps_a_valid_logo_link_and_the_review_mark(): void {
		$r = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar Sol', 'logo_orixe' => ' https://x.gal/logo.png ', 'logo_revisar' => '1' ) );
		$this->assertSame( 'https://x.gal/logo.png', $r['datos']['logo_orixe'] );
		$this->assertSame( 1, $r['datos']['logo_revisar'] );
		$this->assertArrayNotHasKey( 'logo_orixe', $r['erros'] );

		$r = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar Sol', 'logo_orixe' => 'javascript:alert(1)' ) );
		$this->assertArrayHasKey( 'logo_orixe', $r['erros'], 'only http(s)' );

		$r = ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Bar Sol' ) );
		$this->assertArrayNotHasKey( 'logo_orixe', $r['datos'], 'not sent: left as stored' );
		$this->assertArrayNotHasKey( 'logo_revisar', $r['datos'] );
	}

	// ── Service ───────────────────────────────────────────────────────

	public function test_the_link_is_downloaded_once_through_the_same_checks(): void {
		$s   = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$url = $this->fn( 'includes/class-anpa-socios-colab-service.php', 'imaxe_dende_url' );
		// 1.128.0: the request itself lives in descargar_publica() (every hop checked), still wp_safe_remote_get().
		$this->assertStringContainsString( 'self::descargar_publica( $url )', $url );
		$this->assertStringContainsString( 'wp_safe_remote_get(', $this->fn( 'includes/class-anpa-socios-colab-service.php', 'descargar_publica' ) );
		$this->assertStringNotContainsString( 'wp_remote_get(', $url );
		$this->assertStringContainsString( 'self::crear_imaxe(', $url, 'the validation of an upload' );
		$this->assertStringContainsString( 'wp_delete_file(', $url, 'the temporary file always goes' );
		$this->assertStringContainsString( 'self::MAX_BYTES_IMAXE', $url );
		$this->assertStringNotContainsString( 'wp_remote_get(', $s );
		$this->assertStringContainsString( 'const META_ORIXE', $s );
	}

	public function test_a_logo_only_fills_a_shop_that_has_none(): void {
		$fn = $this->fn( 'includes/class-anpa-socios-colab-service.php', 'logo_para_comercio' );
		$this->assertStringContainsString( 'logo_id', $fn );
		$this->assertStringContainsString( 'META_COMERCIO', $fn );
		$this->assertStringContainsString( 'META_APROBADA', $fn );
	}

	// ── Contacts and applications ─────────────────────────────────────

	public function test_logos_are_carried_to_the_shop(): void {
		$c = 'includes/class-anpa-socios-colab-captacion.php';
		$this->assertStringContainsString( 'self::logo_do_contacto_a_comercio( $c, $comercio );', $this->fn( $c, 'pasar_a_colaborador' ) );
		$ap = $this->fn( $c, 'aprobar_solicitude' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::logo_para_comercio(', $ap );
		$this->assertStringContainsString( 'self::logo_do_contacto_a_comercio(', $ap, 'a contact logo when the application has none' );
	}

	public function test_logos_are_cleaned_up(): void {
		$c = 'includes/class-anpa-socios-colab-captacion.php';
		foreach ( array( 'rexeitar_solicitude', 'borrar_contacto', 'limpar_caducados' ) as $f ) {
			$this->assertStringContainsString( 'descartar_logos(', $this->fn( $c, $f ), $f );
		}
		$this->assertStringContainsString( 'descartar_imaxe(', $this->fn( $c, 'descartar_logos' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::descartar_imaxe( $logo_id )', $this->fn( $c, 'crear_solicitude' ), 'an application that was not stored leaves no image' );
	}

	public function test_the_pending_download_has_a_time_budget(): void {
		$c  = 'includes/class-anpa-socios-colab-captacion.php';
		$fn = $this->fn( $c, 'descargar_logos_pendentes' );
		$this->assertStringContainsString( 'microtime( true ) >= $fin', $fn );
		$this->assertStringContainsString( "'restantes'", $fn );
		$this->assertStringContainsString( 'const LOGOS_SEGUNDOS = 20;', $this->src( $c ) );
	}

	// ── Admin ─────────────────────────────────────────────────────────

	public function test_the_contact_form_takes_a_file_or_a_link(): void {
		$a    = 'includes/class-anpa-socios-colab-captacion-admin.php';
		$form = $this->fn( $a, 'render_contacto_form' );
		$this->assertStringContainsString( 'enctype="multipart/form-data"', $form );
		$this->assertStringContainsString( 'name="logo_ficheiro"', $form );
		$this->assertStringContainsString( 'name="contacto[logo_orixe]"', $form );
		$this->assertStringContainsString( 'name="contacto[logo_quitar]"', $form );
		$this->assertStringContainsString( 'Logo para revisar', $form );
		$this->assertStringContainsString( 'gardar_logo_contacto(', $this->fn( $a, 'handle_contacto' ) );
	}

	public function test_the_pending_button_is_gated(): void {
		$a  = 'includes/class-anpa-socios-colab-captacion-admin.php';
		$fn = $this->fn( $a, 'handle_logos_pendentes' );
		$this->assertStringStartsWith( "function handle_logos_pendentes(): void {\n\t\tself::gardar( 'anpa_colab_logos_pendentes' );", $fn );
		$s = $this->src( $a );
		$this->assertStringContainsString( "wp_nonce_field( 'anpa_colab_logos_pendentes' )", $s );
		$this->assertStringContainsString( 'Descargar logos pendentes', $s );
		$this->assertStringContainsString( "add_action( 'admin_post_anpa_colab_logos_pendentes'", $s );
	}

	public function test_the_csv_logo_column(): void {
		$i = $this->src( 'includes/class-anpa-socios-colab-importar.php' );
		$this->assertStringContainsString( "'logo'         => array( 'logo'", $i );
		$this->assertStringContainsString( "'logo_orixe'   => (string) ( \$raw['logo'] ?? '' )", $i );
		$this->assertStringContainsString( "'instagram', 'logo_orixe', 'enderezo'", $i, 'an update may change it' );
		$conf = $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'handle_importar_confirmar' );
		$this->assertStringContainsString( 'logos_tras_importar(', $conf );
	}

	// ── Public form and shop panel ────────────────────────────────────

	public function test_the_public_form_sends_a_file_or_a_link(): void {
		$js = $this->src( 'assets/js/colab-adhesion.js' );
		$this->assertStringContainsString( 'body instanceof FormData', $js );
		$this->assertStringContainsString( "name: 'logo_url'", $js );
		$this->assertStringContainsString( "formData.append('logo', logoFicheiro", $js );
		$r   = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$env = $this->fn( 'includes/class-anpa-socios-colab-rest.php', 'handle_adhesion_enviar' );
		$this->assertStringContainsString( 'get_file_params()', $env );
		$this->assertStringContainsString( "'adh_' . \$chave_ip", $env, 'the hourly image limit is per network' );
		$this->assertLessThan( strpos( $env, 'crear_solicitude(' ), strpos( $env, 'tope_global_adhesions()' ), 'no image work over the site cap' );
		$this->assertStringContainsString( 'imaxe_dende_url(', $r );
	}

	public function test_the_shop_panel_accepts_a_link(): void {
		$js = $this->src( 'assets/js/colab-portal.js' );
		$this->assertStringContainsString( "corpoUrl[nomeCampo + '_url'] = ficheiro;", $js );
		$this->assertStringContainsString( "name: opts.name + '_url'", $js );
		$r = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$this->assertStringContainsString( "\$campo . '_url'", $r );
	}

	// ── Review fixes ──────────────────────────────────────────────────

	public function test_the_junta_sees_the_logo_in_the_application_and_the_contact_list(): void {
		$a   = 'includes/class-anpa-socios-colab-captacion-admin.php';
		$sol = $this->fn( $a, 'render_solicitude' );
		$this->assertStringContainsString( "__( 'Logo', 'anpa-socios' )", $sol );
		$this->assertStringContainsString( "self::logo_html( (int) ( \$s['logo_id'] ?? 0 ), 96 )", $sol );
		$this->assertStringContainsString( 'Sen logo', $this->fn( $a, 'logo_html' ) );
		$this->assertStringContainsString( "imaxe_url( \$id, 'thumbnail' )", $this->fn( $a, 'logo_html' ) );
		$lista = $this->fn( $a, 'render_contactos' );
		$this->assertStringContainsString( "self::logo_html( (int) ( \$c['logo_id'] ?? 0 ), 32, false )", $lista );
		$this->assertLessThan( strpos( $lista, "esc_html( (string) ( \$c['nome']" ), strpos( $lista, 'self::logo_html(' ), 'the thumbnail comes before the name' );
		$this->assertStringContainsString( 'Logo para revisar', $this->fn( $a, 'ligazons_contacto' ) );
	}

	public function test_the_import_preview_shows_the_logo_link_with_a_label(): void {
		$v = $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'render_importar_vista' );
		$this->assertStringContainsString( "'logo_orixe'   => __( 'Logo (enlace)', 'anpa-socios' )", $v );
		$this->assertStringContainsString( "self::logo_ligazon( (string) ( \$d['logo_orixe'] ?? '' ) )", $v );
		$this->assertStringContainsString( "esc_html__( 'Logo', 'anpa-socios' ) . '</th>", $v );
	}

	public function test_the_contact_save_makes_one_notice_and_the_pending_report_separates_blocked_links(): void {
		$a  = 'includes/class-anpa-socios-colab-captacion-admin.php';
		$ct = $this->fn( $a, 'handle_contacto' );
		$this->assertSame( 1, substr_count( $ct, "self::aviso( 'warning'" ), 'both warnings in one redirect' );
		$this->assertStringNotContainsString( 'deixar_logo_pendente', $this->src( $a ) );
		$pen = $this->fn( $a, 'handle_logos_pendentes' );
		$this->assertStringContainsString( "\$r['bloqueados'] > 0", $pen );
		$this->assertStringContainsString( 'dentro de 6 horas', $pen );
		$this->assertStringContainsString( "\$r['restantes'] > \$r['bloqueados']", $pen, 'the button message only when something is not blocked' );
	}

	public function test_the_logo_review_mark_follows_every_stored_logo(): void {
		$fn = $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'gardar_logo_contacto' );
		$this->assertStringContainsString( "\$cambio['logo_revisar'] = ANPA_Socios_Colab_Service::imaxe_dubidosa( \$novo ) ? 1 : 0;", $fn );
		$this->assertStringNotContainsString( 'deixar_logo_pendente', $this->src( 'includes/class-anpa-socios-colab-captacion.php' ) );
	}

	public function test_the_public_form_checks_the_logo_and_keeps_the_form_on_an_image_error(): void {
		$js = $this->src( 'assets/js/colab-adhesion.js' );
		$this->assertStringContainsString( 'LOGO_MAX_BYTES = 3 * 1024 * 1024', $js );
		$this->assertStringContainsString( "['image/jpeg', 'image/png', 'image/webp']", $js );
		$this->assertStringContainsString( 'comezar por http:// ou https://', $js );
		$i = strpos( $js, "codigo.indexOf('anpa_colab_imaxe') === 0" );
		$this->assertNotFalse( $i );
		$this->assertLessThan( strpos( $js, 'res.status === 409 || res.status === 422' ), $i, 'an image error is handled before the «stamp expired» branch' );
		$bloque = substr( $js, (int) $i, 300 );
		$this->assertStringNotContainsString( 'cargar()', $bloque, 'the form is not read again' );
	}
}
