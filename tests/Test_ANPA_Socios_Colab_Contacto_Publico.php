<?php
/**
 * 1.121.0 (S3): the shop's contact on the public page, the REST list, the
 * member card and the publication: the phone, the address and the email
 * only when the shop switched each one on; the web and the Instagram
 * always when present.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-page.php';
if ( ! class_exists( 'ANPA_Socios_Admin_Shared' ) ) {
	require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-admin-shared.php';
}

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = 'default' ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $ts = null ) {
		return gmdate( $format, null === $ts ? time() : (int) $ts );
	}
}
if ( ! function_exists( 'wp_get_attachment_image_url' ) ) {
	function wp_get_attachment_image_url( $id, $size = 'medium' ) {
		return false;
	}
}

/** One offer row of publicas()'s join, whatever the test puts in it. */
final class ANPA_Contacto_Fake_Wpdb {
	public $prefix = 'wp_';
	/** @var array<int,array<string,mixed>> */
	public $rows = array();
	/** @var array<int,string> */
	public $sql = array();

	public function prepare( $q, ...$args ) {
		return $q;
	}

	public function get_results( $q, $output = null ) {
		$this->sql[] = $q;
		return $this->rows;
	}

	/** @var array<string,mixed>|null The shop comercio() reads. */
	public $comercio = null;
	/** @var array<int,array> */
	public $updates = array();
	/** @var array<int,array> */
	public $inserts = array();

	public function get_row( $q, $output = null ) {
		return $this->comercio;
	}

	public function update( $t, $d, $w, $f = null, $wf = null ) {
		$this->updates[] = array( $t, $d, $w, $f );
		return 1;
	}

	public function insert( $t, $d, $f = null ) {
		$this->inserts[] = array( $t, $d );
		return 1;
	}
}

final class Test_ANPA_Socios_Colab_Contacto_Publico extends TestCase {

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Contacto_Fake_Wpdb */
	private $db;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes = $GLOBALS['wpdb'] ?? null;
		$this->db         = new ANPA_Contacto_Fake_Wpdb();
		$GLOBALS['wpdb']  = $this->db;
		delete_option( ANPA_Socios_Colab_DB::OPTION_ACTIVO ); // asegurar() does nothing.
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fila( array $c ): array {
		return array_merge(
			array(
				'id' => 1, 'titulo' => 'Oferta', 'desconto' => '10 %', 'tipo' => 'porcentaxe', 'valor' => '10', 'descricion' => '', 'condicions' => '',
				'valida_dende' => '', 'valida_ata' => '', 'acumulable' => 0, 'usos_familia' => 0, 'usos_periodo' => 'total', 'imaxe_id' => 0, 'publicada_ts' => 0,
				'comercio_id' => 5, 'nome' => 'Tenda Lúa', 'categoria' => '', 'url_web' => '', 'instagram' => '',
				'c_telefono' => '981 123 456', 'c_enderezo' => 'Rúa do Sol 1', 'c_lugar' => '', 'c_concello' => '', 'c_email' => 'tenda@lua.gal',
				'publicar_telefono' => 0, 'publicar_enderezo' => 0, 'publicar_email' => 0,
				'comercio_descricion' => '', 'logo_id' => 0, 'comercio_estado' => 'activo', 'colabora_ata' => '',
			),
			$c
		);
	}

	// ── The rule ──────────────────────────────────────────────────────

	public function test_each_datum_only_when_the_shop_allows_it(): void {
		$c = array( 'telefono' => '981 123 456', 'enderezo' => 'Rúa do Sol 1', 'email' => 'tenda@lua.gal', 'url_web' => 'https://lua.gal', 'instagram' => 'https://www.instagram.com/tendalua/' );
		$this->assertSame( array( 'telefono' => '', 'enderezo' => '', 'email' => '', 'url_web' => 'https://lua.gal', 'instagram' => 'https://www.instagram.com/tendalua/' ), ANPA_Socios_Colab::contacto_publico( $c ), 'off by default' );
		$this->assertSame( '981 123 456', ANPA_Socios_Colab::contacto_publico( $c + array( 'publicar_telefono' => '1' ) )['telefono'] );
		$this->assertSame( array( '', 'Rúa do Sol 1', '' ), array_values( array_slice( ANPA_Socios_Colab::contacto_publico( $c + array( 'publicar_enderezo' => 1 ) ), 0, 3 ) ) );
		$this->assertSame( 'tenda@lua.gal', ANPA_Socios_Colab::contacto_publico( $c + array( 'publicar_email' => 1 ) )['email'] );
		$this->assertSame( '', ANPA_Socios_Colab::contacto_publico( array( 'email' => 'non é correo', 'publicar_email' => 1 ) )['email'] );
		$this->assertSame( '', ANPA_Socios_Colab::contacto_publico( array( 'url_web' => 'javascript:alert(1)', 'instagram' => 'https://evil.example/x' ) )['url_web'] );
		$this->assertSame( '', ANPA_Socios_Colab::contacto_publico( array( 'instagram' => 'https://evil.example/x' ) )['instagram'] );
		$this->assertSame( 'tel:981123456', ANPA_Socios_Colab::tel_href( '981 123 456' ) );
		$this->assertSame( 'tel:+34981123456', ANPA_Socios_Colab::tel_href( '+34 981 123 456' ) );
		$this->assertSame( '', ANPA_Socios_Colab::tel_href( 'chamar' ) );
	}

	// ── publicas(): what every public output gets ─────────────────────

	public function test_the_public_list_never_carries_what_the_shop_did_not_allow(): void {
		$this->db->rows = array( $this->fila( array() ) );
		$g              = ANPA_Socios_Colab_Service::publicas();
		$c              = $g[0]['comercio'];
		$this->assertSame( '', $c['telefono'] );
		$this->assertSame( '', $c['enderezo'] );
		$this->assertSame( '', $c['email'] );
		$this->assertFalse( $c['publicar_telefono'] );
		$todo = json_encode( $g, JSON_UNESCAPED_UNICODE );
		foreach ( array( '981 123 456', 'Rúa do Sol', 'tenda@lua.gal', 'c_telefono', 'c_enderezo', 'c_email', 'publicar_' . 'enderezo":1' ) as $non ) {
			$this->assertStringNotContainsString( $non, $todo, $non . ' leaks' );
		}
		$this->assertArrayNotHasKey( 'c_telefono', $g[0]['ofertas'][0], 'the raw columns never reach an offer' );
		$this->assertArrayNotHasKey( 'publicar_email', $g[0]['ofertas'][0] );
	}

	public function test_the_public_list_carries_what_the_shop_allowed(): void {
		$this->db->rows = array( $this->fila( array( 'publicar_telefono' => 1, 'publicar_email' => '1', 'url_web' => 'https://lua.gal', 'instagram' => 'https://www.instagram.com/tendalua/' ) ) );
		$c              = ANPA_Socios_Colab_Service::publicas()[0]['comercio'];
		$this->assertSame( '981 123 456', $c['telefono'] );
		$this->assertSame( '', $c['enderezo'], 'the address stays private' );
		$this->assertSame( 'tenda@lua.gal', $c['email'] );
		$this->assertSame( 'https://lua.gal', $c['url_web'] );
		$this->assertSame( 'https://www.instagram.com/tendalua/', $c['instagram'] );
	}

	// ── The switches ──────────────────────────────────────────────────

	public function test_the_switches_are_saved_at_once_and_only_those_sent(): void {
		$this->db->comercio = array( 'id' => 5, 'publicar_telefono' => 0, 'publicar_enderezo' => 1, 'publicar_email' => 0 );
		$this->assertTrue( ANPA_Socios_Colab_Service::gardar_publicar( 5, array( 'publicar_telefono' => true, 'outra' => true ), 'tenda@lua.gal', 'comercio' ) );
		$this->assertCount( 1, $this->db->updates );
		list( $t, $d, $w, $f ) = $this->db->updates[0];
		$this->assertSame( 'wp_anpa_colab_comercios', $t );
		$this->assertSame( array( 'publicar_telefono', 'actualizado_en' ), array_keys( $d ), 'only the switch sent; nothing else' );
		$this->assertSame( 1, $d['publicar_telefono'] );
		$this->assertSame( array( 'id' => 5 ), $w );
		$this->assertSame( array( '%d', '%s' ), $f );
		$this->assertSame( array( 'wp_anpa_audit_log', 'tenda@lua.gal', 'comercio', 'comercio_colab', '5', 'contacto_publico' ), array( $this->db->inserts[0][0], $this->db->inserts[0][1]['actor_email'], $this->db->inserts[0][1]['actor_tipo'], $this->db->inserts[0][1]['target_tipo'], $this->db->inserts[0][1]['target_id'], $this->db->inserts[0][1]['accion'] ), 'audited' );
		// Nothing changes: nothing is written.
		$this->db->updates = array();
		$this->db->inserts = array();
		$this->assertTrue( ANPA_Socios_Colab_Service::gardar_publicar( 5, array( 'publicar_enderezo' => true ), 'tenda@lua.gal', 'comercio' ) );
		$this->assertSame( array(), $this->db->updates );
		// No shop or nothing to save: false, nothing written.
		$this->assertFalse( ANPA_Socios_Colab_Service::gardar_publicar( 5, array(), 'x', 'comercio' ) );
		$this->db->comercio = null;
		$this->assertFalse( ANPA_Socios_Colab_Service::gardar_publicar( 9, array( 'publicar_email' => true ), 'x', 'comercio' ) );
		$this->assertSame( array(), $this->db->updates );
		$this->assertSame( array(), $this->db->inserts );
	}

	public function test_the_panel_route_and_the_admin_form_set_them(): void {
		$r = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$this->assertStringContainsString( "register_rest_route( self::NS, '/colab/me/publicar', array(\n\t\t\t'methods'             => WP_REST_Server::CREATABLE,\n\t\t\t'callback'            => array( __CLASS__, 'handle_publicar' ),\n\t\t\t'permission_callback' => \$tenda,", $r, 'only the signed-in shop' );
		$i = (int) strpos( $r, 'public static function handle_publicar(' );
		$h = substr( $r, $i, (int) strpos( $r, "\n\t}\n", $i ) - $i );
		$this->assertStringContainsString( 'if ( ! is_bool( $v ) ) {', $h, 'anything but true/false changes nothing' );
		$this->assertLessThan( strpos( $h, 'gardar_publicar(' ), strpos( $h, 'if ( array() === $valores ) {' ) );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Service::gardar_publicar( \$id, \$valores, strtolower( (string) ( \$c['email'] ?? '' ) ), 'comercio' )", $h );
		$this->assertStringContainsString( "'publicar_telefono'  => 1 === (int) ( \$c['publicar_telefono'] ?? 0 ),", $r, 'the panel says how they are' );
		$this->assertStringContainsString( "' data-publicar-url=\"' . esc_attr( rest_url( \$base . 'me/publicar' ) ) . '\"'", $this->src( 'includes/class-anpa-socios-colab-page.php' ) );
		$js = $this->src( 'assets/js/colab-portal.js' );
		$this->assertStringContainsString( "res = await api('POST', urls.publicar, corpo, true);", $js );
		$this->assertStringContainsString( "publicar_telefono: __( 'Amosar o teléfono ás familias', 'anpa-socios' ),", $js );
		$this->assertStringContainsString( "publicar_enderezo: __( 'Amosar o enderezo ás familias', 'anpa-socios' ),", $js );
		$this->assertStringContainsString( "publicar_email: __( 'Amosar o correo ás familias', 'anpa-socios' ),", $js );
		$a = $this->src( 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Service::gardar_publicar( (int) \$res, \$pub, self::actor(), 'admin' )", $a );
		$this->assertStringContainsString( "if ( \$id > 0 && ! empty( \$cru['publicar_form'] ) ) {", $a, 'a new shop or another form never clears them' );
		$this->assertStringContainsString( "<input type=\"checkbox\" name=\"comercio[' . esc_attr( \$k ) . ']\" value=\"1\"' . checked( 1 === (int) ( \$c[ \$k ] ?? 0 ), true, false ) . '>", $a );
	}

	// ── The page ──────────────────────────────────────────────────────

	public function test_the_contact_button_shows_only_what_is_public(): void {
		$c = array( 'nome' => 'Tenda <Lúa>', 'telefono' => '981 123 456', 'enderezo' => 'Rúa do Sol 1', 'email' => 'tenda@lua.gal', 'publicar_telefono' => true, 'publicar_enderezo' => false, 'publicar_email' => true, 'url_web' => 'https://www.lua.gal/', 'instagram' => 'https://www.instagram.com/tendalua/' );
		$h = ANPA_Socios_Colab_Page::contacto_comercio( $c );
		$this->assertStringStartsWith( '<details class="anpa-colab-contacto"><summary class="anpa-colab-contacto-boton" aria-label="Ver os datos de contacto de Tenda &lt;Lúa&gt;" title="Datos de contacto"><svg class="anpa-colab-icona"', $h );
		$this->assertStringContainsString( '<a href="tel:981123456">981 123 456</a>', $h );
		$this->assertStringContainsString( '<a href="mailto:tenda@lua.gal">tenda@lua.gal</a>', $h );
		$this->assertStringNotContainsString( 'Rúa do Sol', $h, 'the address is not allowed' );
		$this->assertStringContainsString( '<a href="https://www.lua.gal/" rel="noopener noreferrer" target="_blank">lua.gal</a>', $h );
		$this->assertStringContainsString( '<a href="https://www.instagram.com/tendalua/" rel="noopener noreferrer" target="_blank" aria-label="Instagram: @tendalua (ábrese nunha lapela nova)"><svg', $h );
		$this->assertStringContainsString( '<span>@tendalua</span></a>', $h );
		$this->assertStringEndsWith( '</ul></details>', $h );
		// The shop allows nothing and has neither web nor Instagram: no button.
		$this->assertSame( '', ANPA_Socios_Colab_Page::contacto_comercio( array( 'nome' => 'Tenda', 'telefono' => '981 123 456', 'enderezo' => 'Rúa', 'email' => 'a@b.gal' ) ) );
		// Only the web: the button is there.
		$this->assertStringContainsString( 'anpa-colab-contacto-web', ANPA_Socios_Colab_Page::contacto_comercio( array( 'nome' => 'Tenda', 'url_web' => 'https://lua.gal' ) ) );
	}

	public function test_the_list_puts_the_button_in_the_shop_head(): void {
		$l = $this->src( 'includes/class-anpa-socios-colab-page.php' );
		$this->assertStringContainsString( "\$lista .= self::cabeceira_comercio( \$c, \$cat_texto ) . \$contacto;", $l );
		$this->assertStringContainsString( "<header' . ( '' !== \$contacto ? ' class=\"anpa-colab-con-contacto\"' : '' ) . '>'", $l );
		$css = $this->src( 'assets/css/colab.css' );
		$this->assertStringContainsString( '.anpa-colab-lista .anpa-colab-comercio .anpa-colab-contacto > summary.anpa-colab-contacto-boton {', $css );
		$this->assertMatchesRegularExpression( '/summary\.anpa-colab-contacto-boton \{[^}]*width: 2\.75rem;[^}]*height: 2\.75rem;/', $css, 'a 44px target' );
		$this->assertStringContainsString( 'summary.anpa-colab-contacto-boton:focus-visible {', $css );
	}

	// ── REST, member card, publication ─────────────────────────────────

	public function test_rest_and_member_card_take_only_what_publicas_let_through(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$i = (int) strpos( $s, 'public static function handle_publicas(' );
		$p = substr( $s, $i, (int) strpos( $s, "\n\t}\n", $i ) - $i );
		$this->assertMatchesRegularExpression( "/'instagram'\s+=> \(string\) \\\$c\['instagram'\],/", $p, 'instagram' );
		// 1.121.0: the private ones only as keys when publicas() let a value through.
		$this->assertStringContainsString( "foreach ( array( 'telefono', 'enderezo', 'email' ) as \$k ) {", $p );
		$this->assertStringContainsString( "if ( '' !== (string) ( \$c[ \$k ] ?? '' ) ) {", $p );
		foreach ( array( 'telefono', 'enderezo', 'email' ) as $k ) {
			$this->assertDoesNotMatchRegularExpression( "/'" . $k . "'\s+=> \(string\) \\\$c\['" . $k . "'\],/", $p, $k . ' never unconditionally' );
		}
		$this->assertStringNotContainsString( 'comercio(', $p, 'never the shop row' );
		$area = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( 'var contactoTenda = carneContacto(o);', $area );
		$this->assertStringContainsString( "item('anpa-carne-oferta-instagram', insta, 'Instagram ' + usuario, true,", $area );
		$this->assertStringNotContainsString( 'innerHTML', substr( $area, (int) strpos( $area, 'function carneContacto(' ), 2500 ) );
	}

	public function test_the_publication_shows_the_allowed_contact(): void {
		if ( ! class_exists( 'ANPA_Socios_Colab_Publicacion' ) ) {
			require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab-calendario.php';
			require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-publicacion.php';
		}
		$c = array( 'telefono' => '981 123 456', 'enderezo' => 'Rúa do Sol 1', 'email' => 'tenda@lua.gal', 'publicar_enderezo' => true, 'instagram' => 'https://www.instagram.com/tendalua/' );
		$h = ANPA_Socios_Colab_Publicacion::contacto_html( $c );
		$this->assertStringContainsString( 'Enderezo: Rúa do Sol 1', $h );
		$this->assertStringContainsString( 'Instagram: <a href="https://www.instagram.com/tendalua/" rel="noopener noreferrer" target="_blank">@tendalua</a>', $h );
		$this->assertStringNotContainsString( '981', $h );
		$this->assertStringNotContainsString( 'tenda@lua.gal', $h );
		$this->assertSame( '', ANPA_Socios_Colab_Publicacion::contacto_html( array( 'telefono' => '981 123 456', 'email' => 'tenda@lua.gal' ) ) );
	}
}
