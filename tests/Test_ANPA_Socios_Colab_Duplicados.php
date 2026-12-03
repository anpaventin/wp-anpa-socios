<?php
/**
 * 1.121.0 (S1b): no shop is created twice with the same email, and the
 * captación registry never gets a second contact of a shop or of a
 * contact already there. Every refusal stores nothing.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php';

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private string $code;
		private string $message;
		private $data;
		public function __construct( string $code = '', string $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
		public function get_error_code(): string { return $this->code; }
		public function get_error_message(): string { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
	}
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() {
		return new DateTimeZone( 'Europe/Madrid' );
	}
}

/**
 * An in-memory $wpdb for the three tables these paths read; every write is
 * recorded (and applied to the rows) so a test can prove nothing was stored.
 */
final class ANPA_Dup_Fake_Wpdb {
	public $prefix    = 'wp_';
	public $insert_id = 0;
	/** @var array<string,array<int,array<string,mixed>>> */
	public $taboas = array( 'comercios' => array(), 'solicitudes' => array(), 'contactos' => array() );
	/** @var array<int,string> */
	public $escritas = array();
	/** @var array<int,mixed> */
	private $args = array();

	public function prepare( $q, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$this->args = $args;
		$i          = 0;
		return preg_replace_callback(
			'/%[ds]/',
			static function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ] ?? '';
				return '%d' === $m[0] ? (string) (int) $v : "'" . $v . "'";
			},
			$q
		);
	}

	private function taboa( string $q ): string {
		foreach ( array_keys( $this->taboas ) as $t ) {
			if ( false !== strpos( $q, 'wp_anpa_colab_' . $t ) ) {
				return $t;
			}
		}
		return '';
	}

	public function get_row( $q, $output = null ) {
		$t = $this->taboa( $q );
		foreach ( $this->taboas[ $t ] ?? array() as $r ) {
			if ( preg_match( '/id <> (\d+)/', $q, $m ) && (int) $r['id'] === (int) $m[1] ) {
				continue;
			}
			if ( preg_match( '/WHERE id = (\d+)/', $q, $m ) && (int) $r['id'] === (int) $m[1] ) {
				return $r;
			}
			if ( false !== strpos( $q, 'LOWER( TRIM( email ) ) = ' ) && strtolower( trim( (string) $r['email'] ) ) === (string) $this->args[0] ) {
				return $r;
			}
			if ( false !== strpos( $q, 'WHERE email = ' ) && (string) $r['email'] === (string) $this->args[0] ) {
				return $r;
			}
		}
		return null;
	}

	public function get_var( $q ) {
		$r = $this->get_row( $q );
		return is_array( $r ) ? reset( $r ) : null;
	}

	public function get_results( $q, $output = null ) {
		return array_values( $this->taboas[ $this->taboa( $q ) ] ?? array() );
	}

	public function get_col( $q ) {
		return array();
	}

	/** @var array<int,array> */
	public $datos = array();

	public function insert( $t, $d, $f = null ) {
		$this->datos[]    = array( $t, $d, $f );
		$this->escritas[] = 'INSERT ' . $t;
		$this->insert_id  = 99;
		return 1;
	}

	public function update( $t, $d, $w, $f = null, $wf = null ) {
		$this->datos[]    = array( $t, $d, $f );
		$this->escritas[] = 'UPDATE ' . $t;
		return 1;
	}

	public function delete( $t, $w, $f = null ) {
		$this->escritas[] = 'DELETE ' . $t;
		return 1;
	}

	public function query( $q ) {
		$this->escritas[] = $q;
		return 1;
	}
}

final class Test_ANPA_Socios_Colab_Duplicados extends TestCase {

	/** @var mixed */
	private $wpdb_antes;
	/** @var ANPA_Dup_Fake_Wpdb */
	private $db;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes = $GLOBALS['wpdb'] ?? null;
		$this->db         = new ANPA_Dup_Fake_Wpdb();
		$this->db->taboas['comercios'][] = array( 'id' => 7, 'nome' => 'Tenda Lúa', 'email' => ' Tenda@Lua.gal', 'estado' => 'activo', 'baixa_tipo' => '' );
		$GLOBALS['wpdb'] = $this->db;
		update_option( ANPA_Socios_Colab_DB::VERSION_OPTION, ANPA_Socios_Colab_DB::DB_VERSION );
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		delete_option( ANPA_Socios_Colab_DB::VERSION_OPTION );
		parent::tearDown();
	}

	private function solicitude( string $email ): array {
		return array(
			'id' => 3, 'estado' => 'pendente', 'nome' => 'Tenda Nova', 'categoria' => '', 'responsable' => 'Ana', 'cargo' => '',
			'email' => $email, 'telefono' => '981 123 456', 'enderezo' => 'Rúa 1', 'url_web' => '', 'instagram' => '', 'descricion' => '',
			'vantaxe' => '', 'colabora_ata' => '', 'acordo_version' => 1, 'acordo_hash' => 'h', 'aceptado_ts' => 1, 'motivo' => '',
			'resolta_ts' => 0, 'resolta_por' => '', 'comercio_id' => 0, 'contacto_id' => 0, 'creado_ts' => 1, 'actualizado_ts' => 1,
		);
	}

	public function test_a_new_shop_with_the_email_of_a_shop_is_refused_and_nothing_is_stored(): void {
		$r = ANPA_Socios_Colab_Service::gardar_comercio( array( 'nome' => 'Outra', 'email' => 'tenda@lua.gal', 'categoria' => '' ) );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_colab_email_dup', $r->get_error_code() );
		$this->assertSame( 'Xa hai un establecemento con ese correo («Tenda Lúa»). Non se gardou nada: usa outro correo ou edita ese establecemento.', $r->get_error_message() );
		$this->assertSame( array(), $this->db->escritas );
		// The shop itself keeps its own email when edited.
		$this->assertSame( 7, ANPA_Socios_Colab_Service::gardar_comercio( array( 'nome' => 'Tenda Lúa', 'email' => 'tenda@lua.gal' ), 7 ) );
	}

	public function test_approving_an_application_of_a_shop_in_the_network_stores_nothing(): void {
		$this->db->taboas['solicitudes'][] = $this->solicitude( 'TENDA@lua.gal' );
		$r = ANPA_Socios_Colab_Captacion::aprobar_solicitude( 3, 'xunta@example.com', false );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_colab_aprobar', $r->get_error_code() );
		$this->assertSame( 'Non se aprobou a solicitude: xa hai un establecemento colaborador con ese correo («Tenda Lúa»). Corrixe o correo da solicitude ou revisa ese establecemento en Establecementos.', $r->get_error_message() );
		$this->assertSame( array(), $this->db->escritas, 'the application keeps its state, no shop is created' );
	}

	public function test_passing_a_contact_with_the_email_of_a_shop_stores_nothing(): void {
		$this->db->taboas['contactos'][] = array( 'id' => 5, 'nome' => 'Tenda Lúa Dous', 'nome_norm' => 'tenda lua dous', 'categoria' => '', 'persoa' => '', 'telefono' => '', 'email' => '', 'estado' => 'interesado', 'contactado_por' => '', 'observacions' => '', 'comercio_id' => 0 );
		$r = ANPA_Socios_Colab_Captacion::pasar_a_colaborador( 5, ' Tenda@LUA.gal ', false, 'xunta@example.com' );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( 'anpa_colab_pasar', $r->get_error_code() );
		$this->assertSame( 'Non se creou o establecemento: xa hai un establecemento colaborador con ese correo («Tenda Lúa»). Revisa ese establecemento en Establecementos ou usa outro correo.', $r->get_error_message() );
		$this->assertSame( array(), $this->db->escritas );
	}

	public function test_a_new_contact_of_a_shop_is_refused(): void {
		foreach ( array( array( 'nome' => 'Bar Novo', 'email' => 'TENDA@lua.gal' ), array( 'nome' => 'TENDA LUA, S.L.', 'email' => '' ) ) as $in ) {
			$r = ANPA_Socios_Colab_Captacion::gardar_contacto( $in, 0, 'xunta@example.com' );
			$this->assertInstanceOf( WP_Error::class, $r );
			$this->assertSame( 'anpa_colab_xa_comercio', $r->get_error_code() );
			$this->assertSame( 'Xa é establecemento colaborador: «Tenda Lúa».', $r->get_error_message() );
			$this->assertSame( 409, $r->get_error_data()['status'] );
		}
		$this->assertSame( array(), $this->db->escritas );
	}

	public function test_a_new_contact_already_in_captacion_is_refused(): void {
		$this->db->taboas['contactos'][] = array( 'id' => 5, 'nome' => 'Froitería Ventín', 'nome_norm' => 'froiteria ventin', 'email' => 'ola@ventin.gal', 'estado' => 'contactado' );
		foreach ( array( array( 'nome' => 'FROITERIA VENTIN S.L.' ), array( 'nome' => 'Outro nome', 'email' => ' Ola@Ventin.gal' ) ) as $in ) {
			$r = ANPA_Socios_Colab_Captacion::gardar_contacto( $in, 0, 'xunta@example.com' );
			$this->assertInstanceOf( WP_Error::class, $r );
			$this->assertSame( 'anpa_colab_xa_contacto', $r->get_error_code() );
			$this->assertSame( 'Xa está en captación: «Froitería Ventín». Edita ese contacto en vez de crear outro.', $r->get_error_message() );
		}
		$this->assertSame( array(), $this->db->escritas );
		// Editing that contact is not a duplicate of itself; a new different one is saved.
		$this->db->taboas['contactos'][0] += array( 'categoria' => '', 'persoa' => '', 'telefono' => '', 'contactado_por' => '', 'observacions' => '', 'comercio_id' => 0 );
		$this->assertSame( 5, ANPA_Socios_Colab_Captacion::gardar_contacto( array( 'nome' => 'Froitería Ventín', 'email' => 'ola@ventin.gal' ), 5, 'xunta@example.com' ) );
		$this->assertSame( 99, ANPA_Socios_Colab_Captacion::gardar_contacto( array( 'nome' => 'Panadería Sol' ), 0, 'xunta@example.com' ) );
	}

	// ── 1.121.0 (S2): the contact's web and Instagram ────────────────

	public function test_a_contact_stores_its_web_and_instagram(): void {
		$this->assertSame( 99, ANPA_Socios_Colab_Captacion::gardar_contacto( array( 'nome' => 'Panadería Sol', 'web' => 'https://sol.gal', 'instagram' => '@PanSol' ), 0, 'xunta@example.com' ) );
		list( $t, $d, $f ) = $this->db->datos[0];
		$this->assertSame( 'wp_anpa_colab_contactos', $t );
		$this->assertSame( 'https://sol.gal', $d['web'] );
		$this->assertSame( 'https://www.instagram.com/pansol/', $d['instagram'] );
		$this->assertCount( count( $d ), $f, 'one format per column' );
		// A new contact without them gets ''.
		$this->db->datos = array();
		ANPA_Socios_Colab_Captacion::gardar_contacto( array( 'nome' => 'Froitería Nova' ), 0, 'xunta@example.com' );
		$this->assertSame( array( '', '' ), array( $this->db->datos[0][1]['web'], $this->db->datos[0][1]['instagram'] ) );
	}

	public function test_an_invalid_web_or_instagram_stores_nothing(): void {
		$r = ANPA_Socios_Colab_Captacion::gardar_contacto( array( 'nome' => 'Panadería Sol', 'web' => 'sol.gal', 'instagram' => 'pan sol' ), 0, 'xunta@example.com' );
		$this->assertInstanceOf( WP_Error::class, $r );
		$this->assertSame( array( 'web', 'instagram' ), array_keys( $r->get_error_data()['fields'] ) );
		$this->assertSame( array(), $this->db->escritas );
	}

	public function test_an_edit_without_them_keeps_the_stored_ones(): void {
		$this->db->taboas['contactos'][] = array( 'id' => 5, 'nome' => 'Froitería Ventín', 'nome_norm' => 'froiteria ventin', 'categoria' => '', 'persoa' => '', 'telefono' => '', 'email' => '', 'web' => 'https://ventin.gal', 'instagram' => 'https://www.instagram.com/ventin/', 'estado' => 'pendente', 'contactado_por' => '', 'observacions' => '', 'comercio_id' => 0 );
		$this->assertSame( 5, ANPA_Socios_Colab_Captacion::gardar_contacto( array( 'nome' => 'Froitería Ventín' ), 5, 'xunta@example.com' ) );
		$this->assertArrayNotHasKey( 'web', $this->db->datos[0][1] );
		$this->assertArrayNotHasKey( 'instagram', $this->db->datos[0][1] );
		$this->assertSame( 5, ANPA_Socios_Colab_Captacion::gardar_contacto( array( 'nome' => 'Froitería Ventín', 'web' => '', 'instagram' => '' ), 5, 'xunta@example.com' ) );
		$this->assertSame( array( '', '' ), array( $this->db->datos[1][1]['web'], $this->db->datos[1][1]['instagram'] ), 'emptied on purpose' );
	}

	public function test_applications_carry_their_instagram_to_the_shop(): void {
		$c = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php' );
		$this->assertStringContainsString( "'instagram'        => (string) ( \$d['instagram'] ?? '' ),", $c, 'stored with the application' );
		$this->assertStringContainsString( 'url_web = %s, instagram = %s, descricion = %s', $c, 'the junta corrects it' );
		$this->assertStringContainsString( "'instagram'   => \$s['instagram'],", $c, 'approving cleans it as shop data' );
		$this->assertStringContainsString( "'instagram'      => (string) ( \$c['datos']['instagram'] ?? '' ),", $c, 'and copies it to the shop' );
		$this->assertStringContainsString( "'url_web'     => (string) ( \$c['web'] ?? '' ),", $c, 'a contact passes its web to its shop' );
		$this->assertStringContainsString( 'enderezo, provincia, concello, parroquia, lugar, url_web, instagram, logo_id, descricion', $c, 'read back (COLUMNAS)' );
	}

	public function test_the_admin_form_shows_the_refusal_on_the_email(): void {
		$h = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( "'erros' => array( 'email' => \$res->get_error_message() )", $h );
	}
}
