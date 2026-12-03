<?php
/**
 * 1.123.0 (S4): structured address of the collaborators module — provincia,
 * concello, parroquia and lugar next to the street line (`enderezo`): the
 * place data of Ames, the defaults from the ANPA settings, the lugar that
 * fills the parish, the length limits, the CSV columns, the conversion that
 * copies the place to an empty shop, the public line and the schema.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-importar.php';

final class Test_ANPA_Socios_Colab_Enderezo extends TestCase {

	private const PARROQUIAS_AMES = array( 'Agrón', 'A Ameixenda', 'Ames', 'Biduído', 'Bugallido', 'Covas', 'Lens', 'Ortoño', 'Piñeiro', 'Tapia', 'Trasmonte' );

	protected function setUp(): void {
		parent::setUp();
		update_option( ANPA_Socios_Config::OPTION_PROVINCE, 'A Coruña' );
		update_option( ANPA_Socios_Config::OPTION_TOWN, 'Ames' );
	}

	protected function tearDown(): void {
		delete_option( ANPA_Socios_Config::OPTION_PROVINCE );
		delete_option( ANPA_Socios_Config::OPTION_TOWN );
		parent::tearDown();
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	// ── The place data ────────────────────────────────────────────────

	public function test_ames_has_its_eleven_parishes_and_the_known_lugares(): void {
		$this->assertSame( self::PARROQUIAS_AMES, ANPA_Socios_Colab::parroquias( 'Ames' ) );
		$this->assertSame( array( 'O Milladoiro' => 'Biduído', 'Bertamiráns' => 'Ortoño' ), ANPA_Socios_Colab::lugares( 'Ames' ) );
		$this->assertSame( self::PARROQUIAS_AMES, ANPA_Socios_Colab::parroquias( ' ames ' ), 'case and spaces do not matter' );
		$this->assertSame( array(), ANPA_Socios_Colab::parroquias( 'Santiago de Compostela' ), 'other concellos: free text' );
		$this->assertSame( array(), ANPA_Socios_Colab::lugares( 'Santiago de Compostela' ) );
	}

	public function test_a_known_lugar_gives_its_parish(): void {
		$this->assertSame( 'Biduído', ANPA_Socios_Colab::parroquia_do_lugar( 'O Milladoiro', 'Ames' ) );
		$this->assertSame( 'Ortoño', ANPA_Socios_Colab::parroquia_do_lugar( 'bertamirans', 'Ames' ), 'accents and case do not matter' );
		$this->assertSame( '', ANPA_Socios_Colab::parroquia_do_lugar( 'Outro sitio', 'Ames' ) );
		$this->assertSame( '', ANPA_Socios_Colab::parroquia_do_lugar( 'O Milladoiro', 'Santiago de Compostela' ) );
		$this->assertSame( 'Biduído', ANPA_Socios_Colab::parroquia_do_lugar( 'O Milladoiro', '' ), 'no concello: the ANPA default (Ames)' );
	}

	public function test_the_defaults_come_from_the_anpa_settings(): void {
		$d = ANPA_Socios_Colab::datos_enderezo();
		$this->assertSame( 'A Coruña', $d['provincia'] );
		$this->assertSame( 'Ames', $d['concello'] );
		$this->assertSame( self::PARROQUIAS_AMES, $d['concellos']['Ames']['parroquias'] );
		$this->assertSame( 'Ortoño', $d['concellos']['Ames']['lugares']['Bertamiráns'] );
		update_option( ANPA_Socios_Config::OPTION_TOWN, 'Brión' );
		update_option( ANPA_Socios_Config::OPTION_PROVINCE, 'Pontevedra' );
		$d = ANPA_Socios_Colab::datos_enderezo();
		$this->assertSame( array( 'Pontevedra', 'Brión' ), array( $d['provincia'], $d['concello'] ) );
	}

	// ── Cleaning ──────────────────────────────────────────────────────

	public function test_the_lugar_fills_an_empty_parish_on_every_clean_path(): void {
		$in = array( 'nome' => 'Bar Sol', 'email' => 'sol@example.com', 'telefono' => '981 123 456', 'enderezo' => 'Rúa Maior 1', 'lugar' => 'O Milladoiro', 'parroquia' => '', 'concello' => 'Ames', 'provincia' => 'A Coruña' );
		$this->assertSame( 'Biduído', ANPA_Socios_Colab::limpar_comercio( $in )['datos']['parroquia'] );
		$this->assertSame( 'Biduído', ANPA_Socios_Colab::limpar_perfil( $in )['datos']['parroquia'] );
		$this->assertSame( 'Biduído', ANPA_Socios_Colab::limpar_contacto( $in )['datos']['parroquia'] );
		$sol = ANPA_Socios_Colab::limpar_solicitude( $in + array( 'responsable' => 'Ana Pérez', 'vantaxe' => 'Un 10 %' ) );
		$this->assertSame( 'Biduído', $sol['datos']['parroquia'] );
		$this->assertSame( 'O Milladoiro', $sol['datos']['lugar'] );
		$this->assertSame( 'Rúa Maior 1', $sol['datos']['enderezo'] );
	}

	public function test_a_written_parish_or_another_concello_is_not_overwritten(): void {
		$base = array( 'nome' => 'Bar Sol', 'email' => 'sol@example.com', 'lugar' => 'O Milladoiro' );
		$this->assertSame( 'Covas', ANPA_Socios_Colab::limpar_comercio( $base + array( 'concello' => 'Ames', 'parroquia' => 'Covas' ) )['datos']['parroquia'], 'what was written stays' );
		$this->assertSame( '', ANPA_Socios_Colab::limpar_comercio( $base + array( 'concello' => 'Santiago', 'parroquia' => '' ) )['datos']['parroquia'], 'only Ames has the map' );
		$this->assertSame( 'Biduído', ANPA_Socios_Colab::limpar_comercio( $base )['datos']['parroquia'], 'no concello sent: the default, Ames' );
		$this->assertSame( '', ANPA_Socios_Colab::limpar_comercio( array_merge( $base, array( 'lugar' => 'Outro sitio', 'parroquia' => '' ) ) )['datos']['parroquia'] );
	}

	public function test_a_form_that_does_not_send_the_place_never_clears_it(): void {
		$r = ANPA_Socios_Colab::limpar_perfil( array( 'nome' => 'Tenda' ) );
		foreach ( array( 'lugar', 'parroquia', 'concello', 'provincia' ) as $k ) {
			$this->assertArrayNotHasKey( $k, $r['datos'], $k );
			$this->assertArrayNotHasKey( $k, ANPA_Socios_Colab::limpar_contacto( array( 'nome' => 'Tenda' ) )['datos'], $k );
		}
		foreach ( array( 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia' ) as $k ) {
			$this->assertContains( $k, ANPA_Socios_Colab::campos_perfil(), $k . ' goes through the shop proposals like the address' );
		}
	}

	public function test_the_length_limits_are_the_columns(): void {
		$in = array( 'nome' => 'Bar Sol', 'email' => 'sol@example.com', 'enderezo' => str_repeat( 'e', 250 ), 'lugar' => str_repeat( 'l', 120 ), 'parroquia' => str_repeat( 'p', 120 ), 'concello' => str_repeat( 'c', 120 ), 'provincia' => str_repeat( 'v', 120 ) );
		foreach ( array( ANPA_Socios_Colab::limpar_comercio( $in ), ANPA_Socios_Colab::limpar_perfil( $in ), ANPA_Socios_Colab::limpar_contacto( $in ) ) as $r ) {
			$this->assertSame( 200, mb_strlen( $r['datos']['enderezo'] ) );
			$this->assertSame( 80, mb_strlen( $r['datos']['lugar'] ) );
			$this->assertSame( 80, mb_strlen( $r['datos']['parroquia'] ) );
			$this->assertSame( 80, mb_strlen( $r['datos']['concello'] ) );
			$this->assertSame( 60, mb_strlen( $r['datos']['provincia'] ) );
		}
		$r = ANPA_Socios_Colab::limpar_comercio( array( 'nome' => 'Bar Sol', 'email' => 'sol@example.com', 'lugar' => '<b>O Milladoiro</b>' ) );
		$this->assertSame( 'O Milladoiro', $r['datos']['lugar'], 'tags are stripped' );
	}

	// ── CSV ───────────────────────────────────────────────────────────

	/** @return array<string,array{0:string,1:string}> */
	public function cabeceiras(): array {
		return array(
			'enderezo'     => array( 'enderezo', 'enderezo' ),
			'direccion'    => array( 'direccion', 'enderezo' ),
			'dirección'    => array( 'Dirección', 'enderezo' ),
			'address'      => array( 'Address', 'enderezo' ),
			'rua'          => array( 'rúa', 'enderezo' ),
			'lugar'        => array( 'lugar', 'lugar' ),
			'localidade'   => array( 'Localidade', 'lugar' ),
			'nucleo'       => array( 'núcleo', 'lugar' ),
			'parroquia'    => array( 'Parroquia', 'parroquia' ),
			'concello'     => array( 'concello', 'concello' ),
			'municipio'    => array( 'Municipio', 'concello' ),
			'ayuntamiento' => array( 'Ayuntamiento', 'concello' ),
			'concelho'     => array( 'concelho', 'concello' ),
			'provincia'    => array( 'Provincia', 'provincia' ),
		);
	}

	/** @dataProvider cabeceiras */
	public function test_the_csv_header_aliases( string $cabeceira, string $columna ): void {
		$this->assertSame( $columna, ANPA_Socios_Colab_Importar::columna( $cabeceira ) );
	}

	public function test_a_csv_row_carries_the_address_and_fills_the_parish(): void {
		$r = ANPA_Socios_Colab_Importar::ler( "nome;direccion;localidade;concello;provincia\nBar Sol;Rúa Maior 1;O Milladoiro;Ames;A Coruña\n" );
		$this->assertSame( '', $r['erro'] );
		$this->assertSame( array(), $r['filas'][0]['erros'] );
		$d = $r['filas'][0]['datos'];
		$this->assertSame( array( 'Rúa Maior 1', 'O Milladoiro', 'Biduído', 'Ames', 'A Coruña' ), array( $d['enderezo'], $d['lugar'], $d['parroquia'], $d['concello'], $d['provincia'] ) );
	}

	public function test_the_example_file_has_the_address_column(): void {
		$r = ANPA_Socios_Colab_Importar::ler( ANPA_Socios_Colab_Importar::exemplo() );
		$this->assertSame( array(), $r['filas'][0]['erros'] );
		$this->assertNotSame( '', $r['filas'][0]['datos']['enderezo'] );
	}

	public function test_an_import_update_with_a_changed_address_is_a_change_and_an_empty_cell_is_not(): void {
		$actual = array( 'nome' => 'Bar Sol', 'estado' => 'pendente', 'observacions' => '', 'enderezo' => 'Rúa Vella 2', 'lugar' => 'Bertamiráns', 'parroquia' => 'Ortoño', 'concello' => 'Ames', 'provincia' => 'A Coruña' );
		$fila   = array( 'datos' => array( 'nome' => 'Bar Sol', 'enderezo' => 'Rúa Nova 5', 'lugar' => 'Bertamiráns', 'parroquia' => 'Ortoño', 'concello' => 'Ames', 'provincia' => 'A Coruña' ), 'contacto_id' => 7 );
		$this->assertSame( array( 'enderezo' => array( 'Rúa Vella 2', 'Rúa Nova 5' ) ), ANPA_Socios_Colab_Importar::cambios( $actual, $fila ), 'only the changed value' );
		$this->assertSame( 'Rúa Nova 5', ANPA_Socios_Colab_Importar::fusionar( $actual, $fila )['enderezo'] );

		$fila['datos'] = array( 'nome' => 'Bar Sol', 'enderezo' => '', 'lugar' => '', 'parroquia' => '', 'concello' => '', 'provincia' => '' );
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::cambios( $actual, $fila ), 'an empty cell never blanks stored data' );
		$f = ANPA_Socios_Colab_Importar::fusionar( $actual, $fila );
		$this->assertSame( array( 'Rúa Vella 2', 'Bertamiráns', 'Ortoño', 'Ames', 'A Coruña' ), array( $f['enderezo'], $f['lugar'], $f['parroquia'], $f['concello'], $f['provincia'] ) );
	}

	public function test_the_plan_updates_the_address_only_when_ticked(): void {
		$actual = array( 'id' => 7, 'nome' => 'Bar Sol', 'estado' => 'pendente', 'observacions' => '', 'lugar' => '', 'parroquia' => '' );
		$filas  = array( array( 'datos' => array( 'nome' => 'Bar Sol', 'lugar' => 'O Milladoiro', 'parroquia' => 'Biduído' ), 'contacto_id' => 7, 'erros' => array() ) );
		$agora  = static fn() => array( 'actualizar', '', array(), $actual );
		$plan   = ANPA_Socios_Colab_Importar::plan( $filas, array(), array( 0 => true ), $agora );
		$this->assertCount( 1, $plan );
		$this->assertSame( array( 'O Milladoiro', 'Biduído' ), array( $plan[0][2]['lugar'], $plan[0][2]['parroquia'] ) );
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::plan( $filas, array(), array(), $agora ) );
	}

	// ── Conversion ────────────────────────────────────────────────────

	public function test_the_place_goes_to_a_shop_that_has_none_and_never_over_its_own(): void {
		$orixe = array( 'enderezo' => 'Rúa Maior 1', 'lugar' => 'O Milladoiro', 'parroquia' => 'Biduído', 'concello' => 'Ames', 'provincia' => 'A Coruña' );
		$this->assertSame( $orixe, ANPA_Socios_Colab_Captacion::enderezo_para_comercio( $orixe, array( 'id' => 3, 'enderezo' => '', 'lugar' => '', 'parroquia' => '', 'concello' => '', 'provincia' => '' ) ), 'an empty shop takes all of it' );
		$this->assertSame( $orixe, ANPA_Socios_Colab_Captacion::enderezo_para_comercio( $orixe, array( 'id' => 3 ) ), 'a shop row without the columns counts as empty' );
		$this->assertSame(
			array( 'parroquia' => 'Biduído', 'provincia' => 'A Coruña' ),
			ANPA_Socios_Colab_Captacion::enderezo_para_comercio( $orixe, array( 'enderezo' => 'Rúa Vella 2', 'lugar' => 'Bertamiráns', 'parroquia' => '', 'concello' => 'Brión', 'provincia' => '' ) ),
			'only the fields the shop does not have'
		);
		$this->assertSame( array(), ANPA_Socios_Colab_Captacion::enderezo_para_comercio( array( 'enderezo' => '', 'lugar' => '' ), array() ), 'nothing to copy' );
		$this->assertSame( array(), ANPA_Socios_Colab_Captacion::enderezo_para_comercio( $orixe, $orixe ), 'same data: nothing to do' );
	}

	// ── The junta's shop form ─────────────────────────────────────────

	public function test_the_junta_saves_the_address_of_a_shop_with_one_update(): void {
		$antes           = $GLOBALS['wpdb'] ?? null;
		$GLOBALS['wpdb'] = new class() {
			public $prefix  = 'wp_';
			public $updates = array();
			public function update( $tabla, $datos, $onde, $f = null, $fw = null ) {
				$this->updates[] = array( $tabla, $datos, $onde );
				return 1;
			}
		};
		try {
			$d = ANPA_Socios_Colab::limpar_comercio( array( 'nome' => 'Bar Sol', 'email' => 'sol@example.com', 'enderezo' => 'Rúa Maior 1', 'lugar' => 'Bertamiráns' ) )['datos'];
			$this->assertTrue( ANPA_Socios_Colab_Service::gardar_enderezo( 4, $d ) );
			$u = $GLOBALS['wpdb']->updates;
			$this->assertCount( 1, $u );
			$this->assertSame( array( 'id' => 4 ), $u[0][2] );
			$this->assertSame( array( 'enderezo' => 'Rúa Maior 1', 'lugar' => 'Bertamiráns', 'parroquia' => 'Ortoño' ), array_intersect_key( $u[0][1], array_flip( array( 'enderezo', 'lugar', 'parroquia' ) ) ) );
			$this->assertArrayNotHasKey( 'concello', $u[0][1], 'a field the form did not send is left alone' );
			$this->assertArrayNotHasKey( 'nome', $u[0][1] );
			$this->assertTrue( ANPA_Socios_Colab_Service::gardar_enderezo( 4, array( 'nome' => 'x' ) ), 'nothing to save is not an error' );
			$this->assertCount( 1, $GLOBALS['wpdb']->updates, 'and writes nothing' );
		} finally {
			$GLOBALS['wpdb'] = $antes;
		}
	}

	// ── What the families see ─────────────────────────────────────────

	public function test_the_public_address_is_street_lugar_and_a_concello_that_is_not_the_default(): void {
		$c = array( 'enderezo' => 'Rúa Maior 1', 'lugar' => 'O Milladoiro', 'concello' => 'Ames', 'publicar_enderezo' => 1 );
		$this->assertSame( 'Rúa Maior 1, O Milladoiro', ANPA_Socios_Colab::contacto_publico( $c )['enderezo'] );
		$this->assertSame( 'Rúa Maior 1, O Milladoiro, Santiago', ANPA_Socios_Colab::contacto_publico( array_merge( $c, array( 'concello' => 'Santiago' ) ) )['enderezo'] );
		$this->assertSame( 'Rúa Maior 1, O Milladoiro', ANPA_Socios_Colab::contacto_publico( array_merge( $c, array( 'concello' => ' ames ' ) ) )['enderezo'], 'the default in other case is the default' );
		$this->assertSame( 'Rúa Maior 1', ANPA_Socios_Colab::contacto_publico( array( 'enderezo' => 'Rúa Maior 1', 'publicar_enderezo' => 1 ) )['enderezo'], 'a shop without a lugar: as before' );
		$this->assertSame( '', ANPA_Socios_Colab::contacto_publico( array_merge( $c, array( 'publicar_enderezo' => 0 ) ) )['enderezo'], 'only when the shop shows its address' );
		$this->assertSame( '', ANPA_Socios_Colab::contacto_publico( array( 'lugar' => 'O Milladoiro', 'concello' => 'Santiago', 'publicar_enderezo' => 1 ) )['enderezo'], 'no street: nothing' );
	}

	public function test_the_public_list_reads_the_place_columns(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$this->assertStringContainsString( 'c.lugar AS c_lugar', $s );
		$this->assertStringContainsString( 'c.concello AS c_concello', $s );
	}

	// ── Schema ────────────────────────────────────────────────────────

	public function test_the_schema_has_the_columns(): void {
		$db = $this->src( 'includes/class-anpa-socios-colab-db.php' );
		$this->assertStringContainsString( "const DB_VERSION     = '1.9.0';", $db );
		$cut = static function ( string $from ) use ( $db ): string {
			$i = (int) strpos( $db, $from );
			return substr( $db, $i, (int) strpos( $db, ') {$cc};', $i ) - $i );
		};
		foreach ( array( 'comercios', 'solicitudes', 'contactos' ) as $t ) {
			$sql = $cut( "dbDelta( 'CREATE TABLE ' . self::{$t}()" );
			foreach ( array( 'provincia varchar(60)', 'concello varchar(80)', 'parroquia varchar(80)', 'lugar varchar(80)', 'enderezo varchar(200)' ) as $col ) {
				$this->assertStringContainsString( $col . " not null default ''", $sql, "$t: $col" );
			}
		}
		$this->assertStringContainsString( "LIKE 'provincia'", $db, 'the version is recorded only when the columns are there' );
	}

	public function test_the_contacts_list_has_a_lugar_column(): void {
		$a = $this->src( 'includes/class-anpa-socios-colab-captacion-admin.php' );
		$this->assertStringContainsString( "esc_html__( 'Lugar', 'anpa-socios' ) . '</th>", $a );
	}
}
