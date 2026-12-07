<?php
/**
 * 1.123.0 (S1, S2): the Colaboradores lists sort, search and paginate on the
 * client with the Xestión helpers (colab-taboa.js over admin-table.js).
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Colab_Taboa extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function node(): string {
		if ( ! function_exists( 'shell_exec' ) ) {
			return '';
		}
		$w = (string) shell_exec( ( '\\' === DIRECTORY_SEPARATOR ? 'where node 2>NUL' : 'command -v node 2>/dev/null' ) );
		$l = trim( (string) strtok( $w, "\r\n" ) );

		return '' !== $l && is_file( $l ) ? $l : '';
	}

	public function test_pure_logic_in_node(): void {
		$node = $this->node();
		if ( '' === $node ) {
			$this->markTestSkipped( 'node is not available' );
		}
		$script = "var t=require(process.argv[1]+'/assets/js/colab-taboa.js');"
			. "var f=[{texto:'Café Ánxela',chaves:['Café',5]},{texto:'Bar Sol',chaves:['Bar',10]},{texto:'Zapatos',chaves:['Zapatos',2]}];"
			. "var r={a:t.chaveOrde('1700000000','x'),b:t.chaveOrde(null,' Ola '),c:t.chaveOrde('','Ola'),d:t.chaveOrde('2025-01-02','x'),"
			. "e:t.coincide('Café Ánxela','cafe anxela'),g:t.coincide('Bar Sol','cafe'),h:t.coincide('Bar Sol',''),"
			. "i:t.preparar(f,'',1,'asc').map(function(x){return x.chaves[0];}),"
			. "j:t.preparar(f,'',1,'desc').map(function(x){return x.chaves[0];}),"
			. "k:t.preparar(f,'zap',null,'asc').map(function(x){return x.chaves[0];}),"
			. "l:f.length,"
			. "m:t.preparar([{texto:'A',chaves:['A'],filtro:'colaborador'},{texto:'B',chaves:['B'],filtro:'pendente'},{texto:'C',chaves:['C'],filtro:'colaborador'}],'',0,'desc','colaborador').map(function(x){return x.chaves[0];}),"
			. "n:t.preparar([{texto:'A',chaves:['A'],filtro:'colaborador'},{texto:'B',chaves:['B'],filtro:'pendente'}],'b',null,'asc','').map(function(x){return x.chaves[0];}),"
			. "o:t.preparar([{texto:'A',chaves:['A'],filtro:'colaborador'}],'',null,'asc','pendente').length};process.stdout.write(JSON.stringify(r));";
		$out = shell_exec( escapeshellarg( $node ) . ' -e ' . escapeshellarg( $script ) . ' ' . escapeshellarg( dirname( __DIR__ ) ) );
		$this->assertSame(
			array(
				'a' => 1700000000,
				'b' => 'Ola',
				'c' => 'Ola',
				'd' => '2025-01-02',
				'e' => true,
				'g' => false,
				'h' => true,
				'i' => array( 'Zapatos', 'Café', 'Bar' ),
				'j' => array( 'Bar', 'Café', 'Zapatos' ),
				'k' => array( 'Zapatos' ),
				'l' => 3,
				// 1.123.1: the state select filters at once, together with the search.
				'm' => array( 'C', 'A' ),
				'n' => array( 'B' ),
				'o' => 0,
			),
			json_decode( (string) $out, true )
		);
	}

	public function test_enhancer_reuses_the_standard_list_pieces(): void {
		$js = $this->src( 'assets/js/colab-taboa.js' );
		$this->assertStringContainsString( 'taboa.sortRows(', $js );
		$this->assertStringContainsString( 'taboa.pageSlice(', $js );
		$this->assertStringContainsString( "classList.add('anpa-sortable')", $js );
		$this->assertStringContainsString( "'Buscar\u2026'", $js );
		$this->assertStringContainsString( "[['10', '10'], ['50', '50'], ['100', '100'], ['0', 'Todos']]", $js );
		$this->assertStringContainsString( "hasAttribute('data-sen-orde')", $js );
		$this->assertStringContainsString( "getAttribute('data-orde')", $js );
		$this->assertStringNotContainsString( 'innerHTML', $js );
	}

	public function test_the_five_tables_carry_the_attribute(): void {
		$cap = $this->src( 'includes/class-anpa-socios-colab-captacion-admin.php' );
		$adm = $this->src( 'includes/class-anpa-socios-colab-admin.php' );
		// 1.136.0: no inline max-width; common table in its scroll wrapper, hook kept.
		$this->assertStringContainsString( '<table class="anpa-ui-table" data-colab-taboa data-colab-filtro="6"', $cap, 'contactos' );
		$this->assertStringContainsString( '<table class="anpa-ui-table" data-colab-taboa><thead>', $cap, 'resoltas' );
		// 1.136.0: no inline max-width; the common table class (in its scroll wrapper) instead.
		$this->assertStringContainsString( '<table class="anpa-ui-table" data-colab-taboa><thead><tr><th>\' . esc_html__( \'Comercio\'', $adm );
		$this->assertStringContainsString( '<table class="anpa-ui-table" data-colab-taboa><thead><tr><th data-sen-orde></th><th>\' . esc_html__( \'Oferta\'', $adm );
		$this->assertStringContainsString( 'data-sen-orde></th></tr></thead>', $cap, 'actions column of contactos is not sortable' );
		$this->assertStringContainsString( 'data-sen-orde></th></tr></thead>', $adm, 'actions columns are not sortable' );
		$this->assertStringContainsString( 'data-orde="\' . (int) $cando . \'"', $cap, 'contact date sorts by timestamp' );
		$this->assertStringContainsString( 'data-orde="\' . (int) ( $s[\'resolta_ts\']', $cap, 'resolved date sorts by timestamp' );
	}

	public function test_consultas_stays_server_paginated(): void {
		$adm = $this->src( 'includes/class-anpa-socios-colab-admin.php' );
		$pos = strpos( $adm, 'private static function render_consultas' );
		$this->assertNotFalse( $pos );
		$this->assertStringNotContainsString( 'data-colab-taboa', substr( $adm, (int) $pos, 6000 ) );
	}

	public function test_script_enqueued_with_the_admin_table_dependency(): void {
		$adm = $this->src( 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( "'anpa-socios-colab-taboa', plugins_url( 'assets/js/colab-taboa.js', ANPA_SOCIOS_PLUGIN_FILE ), array( 'anpa-socios-admin-table' )", $adm );
		$this->assertStringContainsString( "'anpa-socios-admin-table', plugins_url( 'assets/js/admin-table.js'", $adm );
		$this->assertStringContainsString( "assets/css/colab-admin.css", $adm );
		$this->assertFileExists( dirname( __DIR__ ) . '/assets/css/colab-admin.css' );
	}
}
