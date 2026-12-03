<?php
/**
 * 1.121.0: «Importar CSV» of the contacts registry (Captación) — the pure
 * parsing and mapping (ANPA_Socios_Colab_Importar) and the gates of the
 * admin handlers.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__, 2 ) . '/includes/class-anpa-socios-colab-importar.php';

final class Test_ANPA_Socios_Colab_Importar extends TestCase {

	const ADMIN = 'includes/class-anpa-socios-colab-captacion-admin.php';

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__, 2 ) . '/' . $rel );
	}

	private function fn( string $name, string $rel = self::ADMIN ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function ler( string $csv ): array {
		return ANPA_Socios_Colab_Importar::ler( $csv );
	}

	// ── Parsing ───────────────────────────────────────────────────────

	public function test_reads_comma_file_with_bom_and_quotes(): void {
		$csv = "\xEF\xBB\xBFnome,telefono,email,descricion\n"
			. "\"Café Ames, S.L.\",981 111 111,OLA@cafe.gal,\"Di \"\"ola\"\" e\nadeus\"\n";
		$r   = $this->ler( $csv );
		$this->assertSame( '', $r['erro'] );
		$this->assertCount( 1, $r['filas'] );
		$f = $r['filas'][0];
		$this->assertSame( 2, $f['linha'] );
		$this->assertSame( 'Café Ames, S.L.', $f['datos']['nome'], 'the BOM does not reach the header, the quoted comma stays' );
		$this->assertSame( '981 111 111', $f['datos']['telefono'] );
		$this->assertSame( 'ola@cafe.gal', $f['datos']['email'] );
		$this->assertSame( 'pendente', $f['datos']['estado'] );
		$this->assertSame( array(), $f['erros'] );
		$this->assertStringContainsString( 'Di "ola" e adeus', $f['datos']['observacions'], 'escaped quotes and a line break inside quotes' );
	}

	public function test_semicolon_detected_and_spanish_synonyms(): void {
		$csv = "Nombre;Categoría;Actividad;Persona;Teléfono;Correo;Web;Instagram;Descripción;Observaciones;Fuente\n"
			. "Zapatería Lúa;;Zapatería;Rosa;600 000 000;rosa@lua.es;https://lua.es;@zapaterialua;Calzado infantil;Ver en xaneiro;XEA\n";
		$this->assertSame( ';', ANPA_Socios_Colab_Importar::separador( "a;b;c\n" ) );
		$this->assertSame( ',', ANPA_Socios_Colab_Importar::separador( "a,b;c,d\n" ) );
		$this->assertSame( ',', ANPA_Socios_Colab_Importar::separador( "\"a;b;c\",d\n" ), 'separators inside quotes do not count' );
		$r = $this->ler( $csv );
		$this->assertSame( '', $r['erro'] );
		$d = $r['filas'][0]['datos'];
		$this->assertSame( 'Zapatería Lúa', $d['nome'] );
		$this->assertSame( 'moda', $d['categoria'] );
		$this->assertTrue( $r['filas'][0]['categoria_adivinada'] );
		$this->assertSame( 'Rosa', $d['persoa'] );
		$this->assertSame( 'https://lua.es', $d['web'] );
		$this->assertSame( 'rosa@lua.es', $d['email'] );
		$this->assertSame( "Actividade: Zapatería\nCalzado infantil\nFonte: XEA\nVer en xaneiro", $d['observacions'] );
	}

	public function test_header_names_are_case_and_accent_insensitive(): void {
		foreach ( array(
			'NOME' => 'nome', 'Nombre' => 'nome', 'categoría' => 'categoria', 'ACTIVIDADE' => 'actividade', 'actividad' => 'actividade',
			'Persoa' => 'persoa', 'persona' => 'persoa', 'Contacto' => 'persoa', 'Teléfono' => 'telefono', 'telefono' => 'telefono',
			'E-mail' => 'email', 'correo' => 'email', 'WEB' => 'web', 'Instagram' => 'instagram', 'Descrición' => 'descricion',
			'descripción' => 'descricion', 'descricion' => 'descricion', 'Observacións' => 'observacions', 'observaciones' => 'observacions',
			'Fonte' => 'fonte', 'fuente' => 'fonte', ' nome ' => 'nome', 'outra cousa' => '',
		) as $h => $k ) {
			$this->assertSame( $k, ANPA_Socios_Colab_Importar::columna( $h ), $h );
		}
	}

	public function test_files_rejected_as_a_whole(): void {
		$sen_nome = $this->ler( "telefono,email\n981,a@b.gal\n" );
		$this->assertSame( 'Falta a columna «nome» (ou «nombre») na cabeceira.', $sen_nome['erro'] );
		$this->assertSame( array(), $sen_nome['filas'] );
		$sen_cab = $this->ler( "Café Ames,981 111 111\nBar Sol,981 222 222\n" );
		$this->assertStringStartsWith( 'A primeira fila ten que ser a cabeceira', $sen_cab['erro'] );
		$this->assertSame( 'O ficheiro está baleiro.', $this->ler( "\xEF\xBB\xBF \n" )['erro'] );
		$this->assertSame( 'O ficheiro só ten a cabeceira: non hai ningunha fila para importar.', $this->ler( "nome;email\n;\n" )['erro'] );
		$this->assertStringStartsWith( 'O ficheiro non é un CSV', $this->ler( "PK\x03\x04\0\0binario" )['erro'] );
		$this->assertSame( 'O ficheiro é demasiado grande: como moito 1 MB.', $this->ler( 'nome' . "\n" . str_repeat( 'x', ANPA_Socios_Colab_Importar::MAX_BYTES ) )['erro'] );
		$this->assertSame( 1048576, ANPA_Socios_Colab_Importar::MAX_BYTES );
	}

	public function test_row_limit_500(): void {
		$this->assertSame( 500, ANPA_Socios_Colab_Importar::MAX_FILAS );
		$base = "nome\n";
		for ( $i = 1; $i <= 500; $i++ ) {
			$base .= 'Comercio ' . $i . "\n";
		}
		$ok = $this->ler( $base . "\n\n" );
		$this->assertSame( '', $ok['erro'], 'exactly 500 rows (empty lines not counted)' );
		$this->assertCount( 500, $ok['filas'] );
		$mal = $this->ler( $base . "Comercio 501\n" );
		$this->assertSame( 'O ficheiro ten máis de 500 filas: divídeo en varios ficheiros.', $mal['erro'] );
		$this->assertSame( array(), $mal['filas'] );
	}

	public function test_row_errors_and_repeated_rows(): void {
		$r = $this->ler( "nome;email;telefono\nX;;\nBar Sol;mal@;\nBar Sol;sol@bar.gal;\nOutro;sol@bar.gal;\nLongo;;" . str_repeat( '9', 31 ) . "\n" );
		$this->assertSame( '', $r['erro'] );
		$f = $r['filas'];
		$this->assertSame( array( 'nome' => 'Escribe o nome do establecemento.' ), $f[0]['erros'] );
		$this->assertSame( array( 'erro', 'Erro: Escribe o nome do establecemento.', array() ), ANPA_Socios_Colab_Importar::estado( $f[0] ) );
		$this->assertSame( array( 'email' => 'O correo non é válido.' ), $f[1]['erros'] );
		$this->assertSame( 0, $f[1]['repetida'] );
		$this->assertSame( 0, $f[2]['repetida'], 'a row with an error (line 3) never counts as the first one' );
		$this->assertSame( 4, $f[3]['repetida'], 'same email as line 4' );
		$this->assertArrayHasKey( 'telefono', $f[4]['erros'], 'phone over 30 characters is an error, not cut' );
	}

	public function test_row_repeated_in_the_file_is_an_error_only_the_first_counts(): void {
		$r = $this->ler( "nome;email\nBar Sol;sol@bar.gal\nBAR SOL, S.L.;\nOutro;SOL@bar.gal\nTerceiro;\n" );
		$f = $r['filas'];
		$this->assertSame( array( 'nova', 'Nova', array() ), ANPA_Socios_Colab_Importar::estado( $f[0] ), 'the first one counts' );
		$this->assertSame( array( 'erro', 'Erro: repetida da liña 2', array() ), ANPA_Socios_Colab_Importar::estado( $f[1] ), 'same normalised name' );
		$this->assertSame( array( 'erro', 'Erro: repetida da liña 2', array() ), ANPA_Socios_Colab_Importar::estado( $f[2] ), 'same email' );
		$this->assertSame( array( 'nova', 'Nova', array() ), ANPA_Socios_Colab_Importar::estado( $f[3] ) );
		// A repeated row is an error even when it also matches a contact: it is never imported.
		$this->assertSame( 'erro', ANPA_Socios_Colab_Importar::estado( $f[1], array( array( 'tipo' => 'contacto', 'id' => 4, 'nome' => 'Bar Sol' ) ), array( 'id' => 4, 'nome' => 'Bar Sol' ) )[0] );
	}

	public function test_shop_or_application_clash_is_an_error(): void {
		$fila = $this->ler( "nome;email\nBar Sol;sol@bar.gal\n" )['filas'][0];
		$this->assertSame( array( 'nova', 'Nova', array() ), ANPA_Socios_Colab_Importar::estado( $fila ) );
		$this->assertSame( array( 'erro', 'Erro: xa é establecemento colaborador «Bar do Sol»', array() ), ANPA_Socios_Colab_Importar::estado( $fila, array( array( 'tipo' => 'comercio', 'id' => 9, 'nome' => 'Bar do Sol' ) ) ) );
		$this->assertSame( array( 'erro', 'Erro: xa hai unha solicitude de «Bar Sol»', array() ), ANPA_Socios_Colab_Importar::estado( $fila, array( array( 'tipo' => 'solicitude', 'id' => 3, 'nome' => 'Bar Sol' ) ) ) );
		$this->assertSame(
			'Erro: xa é establecemento colaborador «Bar Sol»',
			ANPA_Socios_Colab_Importar::estado( $fila, array( array( 'tipo' => 'solicitude', 'id' => 3, 'nome' => 'Bar Sol' ), array( 'tipo' => 'comercio', 'id' => 9, 'nome' => 'Bar Sol' ) ), array( 'id' => 1, 'nome' => 'Bar Sol' ) )[1],
			'a shop wins over an application and a contact'
		);
		$this->assertSame( array( 'nova', 'Nova', array() ), ANPA_Socios_Colab_Importar::estado( $fila, array( array( 'tipo' => 'outro', 'nome' => 'X' ) ) ) );
	}

	public function test_contact_match_offers_an_update_with_the_changes(): void {
		$fila     = $this->ler( "nome;categoria;actividade;persoa;telefono;email;web;instagram;fonte\nBar Sol;;Cafetería;Ana;981 222 222;sol@bar.gal;https://sol.gal;@barsol;XEA\n" )['filas'][0];
		$contacto = array( 'id' => 7, 'nome' => 'Bar Sol', 'categoria' => '', 'persoa' => 'Ana', 'telefono' => '981 111 111', 'email' => 'SOL@bar.gal', 'web' => '', 'instagram' => '', 'estado' => 'interesado', 'contactado_por' => 'Xoán', 'contactado_ts' => 1700000000, 'observacions' => 'Falar co dono.', 'solicitude_id' => 0, 'comercio_id' => 0 );
		$st       = ANPA_Socios_Colab_Importar::estado( $fila, array(), $contacto );
		$this->assertSame( 'actualizar', $st[0] );
		$this->assertSame( 'Xa está en captación: «Bar Sol»', $st[1] );
		$this->assertSame(
			array(
				'categoria'    => array( '', 'hostalaria' ),
				'telefono'     => array( '981 111 111', '981 222 222' ),
				'web'          => array( '', 'https://sol.gal' ),
				'instagram'    => array( '', 'https://www.instagram.com/barsol/' ), // 1.121.0: normalised by limpar_contacto().
				'observacions' => array( 'Falar co dono.', "Falar co dono.\nActividade: Cafetería\nFonte: XEA" ),
			),
			$st[2],
			'same name, person and email (any case) are not changes'
		);
		// The full record to save keeps state, who/when contacted and puts the existing notes first.
		$d = ANPA_Socios_Colab_Importar::fusionar( $contacto, $fila );
		$this->assertSame( 'interesado', $d['estado'] );
		$this->assertSame( 'Xoán', $d['contactado_por'] );
		$this->assertSame( 1700000000, $d['contactado_ts'] );
		$this->assertSame( 'SOL@bar.gal', $d['email'] );
		$this->assertSame( '981 222 222', $d['telefono'] );
		$this->assertSame( 'hostalaria', $d['categoria'] );
		$this->assertStringStartsWith( 'Falar co dono.', $d['observacions'] );
		$this->assertArrayNotHasKey( 'solicitude_id', $d, 'links are not passed (gardar_contacto does not touch them)' );
		$this->assertArrayNotHasKey( 'comercio_id', $d );
		$l = ANPA_Socios_Colab::limpar_contacto( $d );
		$this->assertSame( array(), $l['erros'], 'the merged record passes the contact rule' );
		$this->assertSame( 1700000000, $l['datos']['contactado_ts'], 'the date of the contact is kept' );
		$this->assertSame( 'Xoán', $l['datos']['contactado_por'] );

		// A guessed category does not replace a chosen one; a written one does.
		$contacto['categoria'] = 'ocio';
		$this->assertArrayNotHasKey( 'categoria', ANPA_Socios_Colab_Importar::cambios( $contacto, $fila ) );
		$escrita = $this->ler( "nome;categoria\nBar Sol;Hostalaría\n" )['filas'][0];
		$this->assertSame( array( 'ocio', 'hostalaria' ), ANPA_Socios_Colab_Importar::cambios( $contacto, $escrita )['categoria'] );
	}

	public function test_contact_match_without_changes(): void {
		$fila     = $this->ler( "nome;email;telefono\nBar Sol;sol@bar.gal;\n" )['filas'][0];
		$contacto = array( 'id' => 7, 'nome' => 'Bar Sol', 'categoria' => 'hostalaria', 'email' => 'sol@bar.gal', 'telefono' => '981 111 111', 'estado' => 'pendente', 'observacions' => '' );
		$this->assertSame( array( 'sen_cambios', 'Xa está en captación: «Bar Sol» — Sen cambios', array() ), ANPA_Socios_Colab_Importar::estado( $fila, array(), $contacto ), 'an empty phone never blanks one; a guessed «outros» never replaces' );
		$this->assertSame( 'sen_cambios', ANPA_Socios_Colab_Importar::estado( $fila, array( array( 'tipo' => 'contacto', 'id' => 7, 'nome' => 'Bar Sol' ) ) )[0], 'a contact found but gone meanwhile: never created again' );
	}

	public function test_notes_appended_after_the_existing_ones(): void {
		$this->assertSame( 'Vella', ANPA_Socios_Colab_Importar::observacions_engadidas( 'Vella', '' ) );
		$this->assertSame( 'Nova', ANPA_Socios_Colab_Importar::observacions_engadidas( '', 'Nova' ) );
		$this->assertSame( "Vella\nNova", ANPA_Socios_Colab_Importar::observacions_engadidas( 'Vella', 'Nova' ) );
		$this->assertSame( "Vella\nNova", ANPA_Socios_Colab_Importar::observacions_engadidas( "Vella\nNova", 'Nova' ), 'a second import adds nothing' );
		$o = ANPA_Socios_Colab_Importar::observacions_engadidas( str_repeat( 'v', 990 ), 'Fonte: XEA e moito máis texto' );
		$this->assertSame( 1000, mb_strlen( $o ) );
		$this->assertStringStartsWith( str_repeat( 'v', 990 ) . "\nFonte", $o, 'the existing text first, the whole cut at 1000' );
	}

	public function test_confirm_plan_only_ticked_rows_rechecked_now(): void {
		$filas = $this->ler( "nome;email;telefono\nNovo Un;un@x.gal;\nNovo Dous;dous@x.gal;\nBar Sol;sol@bar.gal;981 999 999\nTenda;tenda@x.gal;\nNovo Un;;\nXa;;\n" )['filas'];
		$contacto = array( 'id' => 7, 'nome' => 'Bar Sol', 'categoria' => 'hostalaria', 'email' => 'sol@bar.gal', 'telefono' => '981 111 111', 'estado' => 'contactado', 'contactado_por' => 'Ana', 'contactado_ts' => 1700000000, 'observacions' => 'Nota' );
		// What the preview kept.
		$filas[2]['contacto_id'] = 7;
		$filas[3]['contacto_id'] = 8;
		// The database now: «Novo Dous» became a shop, contact 8 («Tenda») was deleted.
		$agora = function ( array $f ) use ( $contacto ): array {
			$nome = (string) $f['datos']['nome'];
			if ( 'Novo Dous' === $nome ) {
				return array_merge( ANPA_Socios_Colab_Importar::estado( $f, array( array( 'tipo' => 'comercio', 'id' => 2, 'nome' => 'Novo Dous' ) ) ), array( array() ) );
			}
			if ( 'Bar Sol' === $nome ) {
				return array_merge( ANPA_Socios_Colab_Importar::estado( $f, array(), $contacto ), array( $contacto ) );
			}
			return array_merge( ANPA_Socios_Colab_Importar::estado( $f ), array( array() ) );
		};
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::plan( $filas, array(), array(), $agora ), 'nothing ticked = nothing written' );
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::plan( $filas, array(), array( 0 => true, 1 => true ), $agora ), 'a new row ticked as an update does nothing' );
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::plan( $filas, array( 2 => true ), array(), $agora ), 'a contact row is never created again, even if posted as new' );
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::plan( $filas, array( 4 => true ), array( 4 => true ), $agora ), 'a row repeated in the file never passes' );

		$p = ANPA_Socios_Colab_Importar::plan( $filas, array( 0 => true, 1 => true, 5 => true ), array( 2 => true, 3 => true ), $agora );
		$this->assertCount( 3, $p );
		$this->assertSame( array( 'crear', 0 ), array( $p[0][0], $p[0][1] ) );
		$this->assertSame( 'Novo Un', $p[0][2]['nome'] );
		$this->assertSame( 'pendente', $p[0][2]['estado'] );
		$this->assertSame( array( 'actualizar', 7 ), array( $p[1][0], $p[1][1] ), '«Novo Dous» (now a shop) skipped; the contact update goes' );
		$this->assertSame( '981 999 999', $p[1][2]['telefono'] );
		$this->assertSame( 'contactado', $p[1][2]['estado'] );
		// «Tenda» (index 3): its contact is gone and it now looks new, but only its update was ticked: skipped.
		$this->assertSame( array( 'crear', 0 ), array( $p[2][0], $p[2][1] ) );
		$this->assertSame( 'Xa', $p[2][2]['nome'] );

		// The contact matched now is another one than in the preview: skipped.
		$filas[2]['contacto_id'] = 99;
		$this->assertSame( array(), ANPA_Socios_Colab_Importar::plan( $filas, array(), array( 2 => true ), $agora ) );
	}

	// ── Category ──────────────────────────────────────────────────────

	public function test_category_by_slug_or_label(): void {
		$this->assertSame( array( 'hostalaria', false ), ANPA_Socios_Colab_Importar::categoria( 'hostalaria' ) );
		$this->assertSame( array( 'hostalaria', false ), ANPA_Socios_Colab_Importar::categoria( 'HOSTALARIA', 'Librería' ), 'the written one wins' );
		$this->assertSame( array( 'saude', false ), ANPA_Socios_Colab_Importar::categoria( 'Saúde e óptica' ) );
		$this->assertSame( array( 'libraria', false ), ANPA_Socios_Colab_Importar::categoria( 'libraría e papelaría' ) );
		$this->assertSame( array( 'outros', true ), ANPA_Socios_Colab_Importar::categoria( '', '' ) );
		$this->assertSame( array( 'beleza', true ), ANPA_Socios_Colab_Importar::categoria( 'Perruquería', '' ), 'an unknown category is read as an activity' );
	}

	public function test_category_guessed_from_xea_activities(): void {
		$casos = array(
			'Restaurante'                   => 'hostalaria',
			'Bar'                           => 'hostalaria',
			'Cafetería'                     => 'hostalaria',
			'Pizzería'                      => 'hostalaria',
			'Churrería'                     => 'hostalaria',
			'Asador'                        => 'hostalaria',
			'Salón de Peiteado'             => 'beleza',
			'Barbería'                      => 'beleza',
			'Centro de Estética'            => 'beleza',
			'Clínica Dental'                => 'saude',
			'Óptica'                        => 'saude',
			'Fisioterapia'                  => 'saude',
			'Herbolario'                    => 'saude',
			'Centro Terapéutico'            => 'saude',
			'Librería'                      => 'libraria',
			'Papelería'                     => 'libraria',
			'Moda'                          => 'moda',
			'Mercería'                      => 'moda',
			'Xoiería'                       => 'moda',
			'Xoguetaría'                    => 'xoguetes',
			'Golosinas'                     => 'xoguetes',
			'Entrenamento persoal'          => 'deporte',
			'Escola de danza'               => 'deporte',
			'Decoración'                    => 'fogar',
			'Xardinería'                    => 'fogar',
			'Electrodomésticos'             => 'fogar',
			'Cerrajería'                    => 'fogar',
			'Carnicería'                    => 'alimentacion',
			'Panadería'                     => 'alimentacion',
			'Alimentación'                  => 'alimentacion',
			'Parque Infantil'               => 'ocio',
			'Turismo de aventura'           => 'ocio',
			'Xestoría Administrativa'       => 'servizos',
			'Consultoría'                   => 'servizos',
			'Avogados'                      => 'servizos',
			'Axencia de viaxes'             => 'servizos',
			'Inmobiliaria'                  => 'servizos',
			'Informática'                   => 'servizos',
			'Limpezas'                      => 'servizos',
			'Aseguradora'                   => 'servizos',
			'Academia'                      => 'servizos',
			''                              => 'outros',
			'Algo descoñecido'              => 'outros',
		);
		foreach ( $casos as $act => $slug ) {
			$this->assertSame( array( $slug, true ), ANPA_Socios_Colab_Importar::categoria( '', $act ), $act );
		}
		$this->assertSame( 'beleza', ANPA_Socios_Colab_Importar::adivinar( 'Barbería' ), '«bar» is a whole word only' );
		$this->assertSame( 'deporte', ANPA_Socios_Colab_Importar::adivinar( 'Academia de baile' ), 'order: sport before services' );
		foreach ( array_keys( ANPA_Socios_Colab_Importar::PALABRAS ) as $slug ) {
			$this->assertArrayHasKey( $slug, ANPA_Socios_Colab::categorias(), 'every guessed category exists' );
		}
	}

	// ── Notes ─────────────────────────────────────────────────────────

	public function test_notes_built_in_order(): void {
		$this->assertSame( '', ANPA_Socios_Colab_Importar::observacions( '', '', '', '' ) );
		$this->assertSame( 'Fonte: XEA', ANPA_Socios_Colab_Importar::observacions( '', '', ' XEA ', '' ) );
		$this->assertSame(
			"Actividade: Restaurante\nCociña galega\nFonte: XEA https://x.gal/\nChamar pola tarde",
			ANPA_Socios_Colab_Importar::observacions( 'Restaurante', 'Cociña galega', 'XEA https://x.gal/', 'Chamar pola tarde' )
		);
	}

	public function test_notes_limit_cuts_the_description(): void {
		$o = ANPA_Socios_Colab_Importar::observacions( 'Restaurante', str_repeat( 'á', 2000 ), 'XEA', 'Nota' );
		$this->assertSame( 1000, mb_strlen( $o ) );
		$this->assertStringStartsWith( "Actividade: Restaurante\ná", $o );
		$this->assertStringEndsWith( "…\nFonte: XEA\nNota", $o, 'the description is shortened, the source kept' );
		$this->assertSame( 1000, mb_strlen( ANPA_Socios_Colab_Importar::observacions( '', str_repeat( 'x', 1500 ), '', '' ) ) );
		$this->assertSame( 999, mb_strlen( ANPA_Socios_Colab_Importar::observacions( '', str_repeat( 'x', 999 ), '', '' ) ), 'shorter ones are left whole' );
		$this->assertLessThanOrEqual( 1000, mb_strlen( ANPA_Socios_Colab_Importar::observacions( 'A', 'desc', 'F', str_repeat( 'n', 1200 ) ) ) );
		$r = $this->ler( "nome;descricion;fonte\nBar Sol;" . str_repeat( 'd', 1500 ) . ";XEA\n" );
		$this->assertSame( array(), $r['filas'][0]['erros'] );
		$this->assertSame( 1000, mb_strlen( $r['filas'][0]['datos']['observacions'] ) );
	}

	public function test_example_file_reads(): void {
		$r = $this->ler( ANPA_Socios_Colab_Importar::exemplo() );
		$this->assertSame( '', $r['erro'] );
		$this->assertCount( 1, $r['filas'] );
		$this->assertSame( 'hostalaria', $r['filas'][0]['datos']['categoria'] );
		$this->assertNotSame( '', $r['filas'][0]['datos']['instagram'], 'passed on to gardar_contacto()' );
		$this->assertSame( 'https://cafeexemplo.gal', $r['filas'][0]['datos']['web'] );
		$this->assertSame( array(), $r['filas'][0]['erros'] );
		$this->assertSame( 'https://cafeexemplo.gal/logo.png', $r['filas'][0]['datos']['logo_orixe'], '1.122.0: the link of the logo travels with the row' );
		$this->assertStringStartsWith( 'nome;categoria;actividade;persoa;telefono;email;web;instagram;logo;enderezo;lugar;parroquia;concello;provincia;descricion;observacions;fonte', ANPA_Socios_Colab_Importar::exemplo() );
	}

	// ── The admin handlers ────────────────────────────────────────────

	public function test_handlers_registered_and_gated(): void {
		$reg = $this->fn( 'register' );
		foreach ( array( 'handle_importar' => 'anpa_colab_importar', 'handle_importar_confirmar' => 'anpa_colab_importar_confirmar' ) as $h => $nonce ) {
			$this->assertStringContainsString( "add_action( 'admin_post_" . $nonce . "', array( __CLASS__, '" . $h . "' ) );", $reg, $h );
			$fn = $this->fn( $h );
			$this->assertStringStartsWith( 'function ' . $h . "(): void {\n\t\tself::gardar( '" . $nonce . "' );", $fn, $h . ': capability + nonce first' );
			$this->assertStringContainsString( "wp_nonce_field( '" . $nonce . "'", $this->src( self::ADMIN ), $h . ': its form carries the nonce' );
			$this->assertFalse( ANPA_Socios_Colab::accion_permitida( $nonce, false ), $nonce . ' not while the module is off' );
		}
		$this->assertSame( 2, substr_count( $reg, "'admin_post_anpa_colab_importar" ), 'two handlers; the example file is a data: link' );
	}

	public function test_upload_reads_the_file_server_side_and_keeps_rows_in_a_transient(): void {
		$h = $this->fn( 'handle_importar' );
		$this->assertStringContainsString( 'is_uploaded_file( $tmp )', $h );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Importar::MAX_BYTES', $h, 'size checked before reading' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Importar::ler(', $h );
		$this->assertStringContainsString( "wp_generate_password( 20, false, false )", $h, 'a random token' );
		$this->assertStringContainsString( 'set_transient( self::chave_importar( $token ), ', $h );
		$this->assertStringContainsString( '30 * MINUTE_IN_SECONDS', $h );
		$this->assertLessThan( strpos( $h, 'set_transient( self::chave_importar' ), strpos( $h, "if ( '' !== \$r['erro'] ) {" ), 'a rejected file stores nothing' );
		$this->assertStringNotContainsString( 'gardar_contacto', $h, 'step 1 saves no contact' );
		$k = $this->fn( 'chave_importar' );
		$this->assertStringContainsString( 'get_current_user_id()', $k, 'keyed by user' );
		$this->assertStringContainsString( '$token', $k, 'and by token' );
	}

	public function test_confirm_trusts_only_the_transient_and_rechecks_duplicates(): void {
		$h = $this->fn( 'handle_importar_confirmar' );
		$this->assertStringContainsString( 'get_transient( self::chave_importar( $token ) )', $h );
		$this->assertStringContainsString( 'delete_transient( self::chave_importar( $token ) )', $h, 'used once' );
		$this->assertStringNotContainsString( "\$_POST['filas']", $h, 'no row data from the form' );
		$this->assertStringContainsString( "self::indices_post( 'sel' )", $h, 'only the chosen indexes' );
		$this->assertStringContainsString( "self::indices_post( 'actualizar' )", $h );
		$this->assertStringContainsString( 'absint(', $this->fn( 'indices_post' ) );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Importar::plan( \$filas, \$sel, \$act, array( __CLASS__, 'estado_importar' ) )", $h, 'everything checked again at import time' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::gardar_contacto( $datos, $id, self::actor() )', $h, 'create (id 0) or update through the service' );
		$this->assertSame( 2, substr_count( $h, "write_audit_actor( self::actor(), 'admin', 'contacto_colab'" ), 'who imported and who updated' );
		$this->assertStringContainsString( "'import_update'", $h );
		$this->assertStringContainsString( 'Importados %1$d contactos novos; actualizados %2$d; omitidos %3$d.', $h );
		$this->assertStringNotContainsString( "'email' =>", $h, 'no personal data in the URL' );
		$e = $this->fn( 'estado_importar' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::duplicados(', $e );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::contacto(', $e, 'the full record is read before merging' );
		$this->assertStringContainsString( 'self::estado_importar( $fila )', $this->fn( 'handle_importar' ), 'the preview uses the same check' );
		$this->assertStringContainsString( "\$fila['contacto_id'] = (int) ( \$st[3]['id'] ?? 0 );", $this->fn( 'handle_importar' ) );
	}

	public function test_contacts_list_has_the_button_and_the_screen(): void {
		$c = $this->fn( 'render_contactos' );
		$this->assertStringContainsString( "esc_html__( 'Importar CSV', 'anpa-socios' )", $c );
		$p = $this->fn( 'render_importar' );
		$this->assertStringContainsString( 'enctype="multipart/form-data"', $p );
		$this->assertStringContainsString( 'accept=".csv,text/csv"', $p );
		$this->assertStringContainsString( 'value="anpa_colab_importar"', $p );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Importar::exemplo()', $p, 'an example file to download' );
		$v = $this->fn( 'render_importar_vista' );
		$this->assertStringContainsString( 'value="anpa_colab_importar_confirmar"', $v );
		$this->assertStringContainsString( 'name="sel[]" value="\' . (int) $i . \'" class="anpa-colab-importar-sel" checked', $v, 'new rows ticked' );
		$this->assertSame( 1, substr_count( $v, 'name="sel[]"' ) );
		$this->assertStringContainsString( 'name="actualizar[]" value="\' . (int) $i . \'" class="anpa-colab-importar-act" aria-label', $v, 'the update box is not ticked' );
		$this->assertStringContainsString( "esc_html__( 'Actualizar os datos', 'anpa-socios' )", $v );
		$this->assertLessThan( strpos( $v, 'name="actualizar[]"' ), strpos( $v, "if ( 'actualizar' === \$estado ) {" ), 'only when something changes' );
		$this->assertStringNotContainsString( 'disabled', substr( $v, 0, (int) strpos( $v, '<script>' ) ), 'errors have no box at all' );
		$this->assertStringContainsString( ' → ', $v, 'old → new' );
		$this->assertStringContainsString( 'Importar %1$d novos e actualizar %2$d', $v );
		$this->assertStringContainsString( '.replace("%1$d",i).replace("%2$d",u)', $v, 'the counter script follows both boxes' );
	}

	public function test_plugin_loads_the_class(): void {
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-importar.php';", $this->src( 'anpa-socios.php' ) );
	}
}
