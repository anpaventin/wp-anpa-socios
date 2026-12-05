<?php
/**
 * 1.130.0 (S2, S3, S5, S6, S7): Inicio is light (greeting, warnings, short
 * instructions, ANPA figures); Extraescolares has three sub-tabs.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Inicio_Extraescolares_1130 extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-area-menu.php';
	}

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	private function inicio(): string {
		$php = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$ini = (int) strpos( $php, 'id="anpa-area-panel-inicio"' );
		$fin = (int) strpos( $php, 'id="anpa-area-panel-carne"' );
		$this->assertGreaterThan( $ini, $fin );
		return substr( $php, $ini, $fin - $ini );
	}

	private function extraPanel(): string {
		$php = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$ini = (int) strpos( $php, 'id="anpa-area-panel-extraescolares"' );
		$this->assertGreaterThan( 0, $ini );
		$fin = (int) strpos( $php, '<?php endif; ?>', $ini );
		return substr( $php, $ini, $fin - $ini );
	}

	/** Body of a function nested in the area.js closure. */
	private function js( string $name ): string {
		$s = $this->src( 'assets/js/area.js' );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );
		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	// ── Inicio ────────────────────────────────────────────────────────

	public function test_inicio_has_no_enrolled_list_nor_occupancy_but_keeps_the_rest(): void {
		$inicio = $this->inicio();
		$this->assertStringNotContainsString( 'data-panel-matriculas', $inicio );
		$this->assertStringNotContainsString( 'data-panel-ocupacion', $inicio );
		$this->assertStringNotContainsString( 'data-panel-extra-title', $inicio );
		foreach ( array( 'data-panel-saudo', 'data-panel-baixa', 'data-panel-banking-missing', 'data-panel-cifras-section', 'data-panel-cifras>' ) as $k ) {
			$this->assertStringContainsString( $k, $inicio, $k );
		}
		$this->assertStringContainsString( 'data-panel-instrucions', $inicio );
		// renderPanel no longer fills the enrolled list nor the occupancy.
		$panel = $this->js( 'renderPanel' );
		$this->assertStringNotContainsString( 'renderMatriculas', $panel );
		$this->assertStringNotContainsString( 'data-panel-ocupacion', $this->src( 'assets/js/area.js' ) );
	}

	public function test_instructions_follow_the_tabs_that_are_shown(): void {
		$todo = ANPA_Socios_Area_Menu::instrucions( ANPA_Socios_Area_Menu::entradas( true, true ) );
		$this->assertSame(
			array( 'Extraescolares', 'Fillos/as', 'Carné e colaboradores', 'Os meus datos / Conta / IBAN' ),
			array_column( $todo, 'etiqueta' )
		);
		foreach ( $todo as $linha ) {
			$this->assertNotSame( '', $linha['texto'] );
		}

		$sen_extra = ANPA_Socios_Area_Menu::instrucions( ANPA_Socios_Area_Menu::entradas( false, true ) );
		$this->assertSame( array( 'Fillos/as', 'Carné e colaboradores', 'Os meus datos / Conta / IBAN' ), array_column( $sen_extra, 'etiqueta' ) );

		$sen_colab = ANPA_Socios_Area_Menu::instrucions( ANPA_Socios_Area_Menu::entradas( true, false ) );
		$this->assertSame( array( 'Extraescolares', 'Fillos/as', 'Os meus datos / Conta / IBAN' ), array_column( $sen_colab, 'etiqueta' ) );

		$minimo = ANPA_Socios_Area_Menu::instrucions( ANPA_Socios_Area_Menu::entradas( false, false ) );
		$this->assertSame( array( 'Fillos/as', 'Os meus datos / Conta / IBAN' ), array_column( $minimo, 'etiqueta' ) );

		// Inicio prints them from the same menu the bar uses.
		$this->assertStringContainsString( 'ANPA_Socios_Area_Menu::instrucions( $menu_area )', $this->inicio() );
	}

	// ── Extraescolares sub-tabs ───────────────────────────────────────

	public function test_extraescolares_panel_has_three_subtabs_in_order(): void {
		$p = $this->extraPanel();
		$this->assertStringContainsString( 'data-extra-tabs', $p );
		$this->assertStringContainsString( 'class="anpa-pestanas anpa-pestanas--sub"', $p );
		$this->assertSame( 3, preg_match_all( '/data-subtab="([a-z]+)"[^>]*>(.*?)<\/button>/', $p, $m ) );
		$this->assertSame( array( 'minas', 'prazas', 'apuntarse' ), $m[1] );
		$this->assertSame(
			array( "<?php esc_html_e( 'As miñas actividades', 'anpa-socios' ); ?>", "<?php esc_html_e( 'Actividades e prazas', 'anpa-socios' ); ?>", "<?php esc_html_e( 'Apuntarse', 'anpa-socios' ); ?>" ),
			$m[2]
		);
		// Content hooks of each sub-tab, in order, the first one visible.
		$a = strpos( $p, 'data-extra-subpanel="minas"' );
		$b = strpos( $p, 'data-extra-subpanel="prazas"' );
		$c = strpos( $p, 'data-extra-subpanel="apuntarse"' );
		$this->assertLessThan( $b, $a );
		$this->assertLessThan( $c, $b );
		$this->assertStringContainsString( 'data-extra-matriculas', substr( $p, (int) $a, (int) $b - (int) $a ) );
		$this->assertStringContainsString( 'data-extra-prazas', substr( $p, (int) $b, (int) $c - (int) $b ) );
		$this->assertStringContainsString( 'data-extra-enrol', substr( $p, (int) $c ) );
		$this->assertStringNotContainsString( 'hidden', substr( $p, (int) $a, (int) strpos( $p, '>', (int) $a ) - (int) $a ) );
		$this->assertStringContainsString( 'data-extra-subpanel="prazas" hidden', $p );
		$this->assertStringContainsString( 'data-extra-subpanel="apuntarse" hidden', $p );
	}

	public function test_subtab_ids_do_not_clash_with_the_main_hash(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( "id: 'extraescolares-' + b.dataset.subtab", $js );
		$this->assertStringContainsString( "EXTRA_SUBS = ['minas', 'prazas', 'apuntarse']", $js );
		// The shared component accepts hyphenated ids (#extraescolares-prazas).
		$past = $this->src( 'assets/js/anpa-pestanas.js' );
		$this->assertStringContainsString( '[a-z]+(?:-[a-z]+)*', $past );
		// A sub-hash opens the main Extraescolares tab.
		$this->assertStringContainsString( "id = 'extraescolares'", $this->js( 'abrirInicio' ) );
		$this->assertStringContainsString( "navigateArea('extraescolares'", $js );
		// The main tab opens the sub-tab named in the address.
		$this->assertStringContainsString( 'abrirExtraescolares();', $this->js( 'navigateArea' ) );
	}

	public function test_each_subtab_loads_its_data_when_first_opened_and_caches_it(): void {
		$js = $this->src( 'assets/js/area.js' );
		$sub = $this->js( 'cargarSubExtra' );
		$this->assertStringContainsString( 'if (extraCache.feito[sub]) { return; }', $sub );
		$this->assertStringContainsString( 'cargarPrazas()', $sub );
		$this->assertStringContainsString( 'cargarApuntarse()', $sub );
		$this->assertStringContainsString( 'cargarMinas()', $sub );
		// The sub-tab bar loads on choosing; nothing else fetches the three of them together.
		$this->assertStringContainsString( 'alEscoller: function () { cargarSubExtra(extraSubActual()); }', $js );
		$this->assertStringNotContainsString( 'cargarPrazas()', $this->js( 'abrirExtraescolares' ) );
		// Each loader reads only its own data.
		$this->assertStringContainsString( 'extraMatriculasUrl', $this->js( 'cargarMinas' ) );
		$this->assertStringNotContainsString( 'cifrasUrl', $this->js( 'cargarMinas' ) );
		$this->assertStringContainsString( 'cifrasUrl', $this->js( 'cargarPrazas' ) );
		$this->assertStringNotContainsString( 'extraMatriculasUrl', $this->js( 'cargarPrazas' ) );
		$this->assertStringContainsString( 'pintarOcupacion(host, data.actividades)', $this->js( 'cargarPrazas' ) );
		// Sign-up form behind the banking gate.
		$apu = $this->src( 'assets/js/area.js' );
		$i   = (int) strpos( $apu, 'async function cargarApuntarse()' );
		$tr  = substr( $apu, $i, (int) strpos( $apu, 'function renderMatriculas(', $i ) - $i );
		$this->assertStringContainsString( '!banking.banking_complete', $tr );
		$this->assertStringContainsString( 'renderEnrolForm(enrolEl, oferta, fillosList)', $tr );
		$this->assertLessThan( (int) strpos( $tr, 'renderEnrolForm(' ), (int) strpos( $tr, '!banking.banking_complete' ) );
	}

	public function test_enrol_baixa_accept_reject_invalidate_the_list(): void {
		$js = $this->src( 'assets/js/area.js' );
		$inv = $this->js( 'loadExtraescolares' );
		$this->assertStringContainsString( 'extraCache.feito.minas = false', $inv );
		$this->assertStringContainsString( 'extraCache.feito.apuntarse = false', $inv );
		// The five actions (accept, reject, baixa, retirar, anular) and the enrol form all call it.
		$this->assertGreaterThanOrEqual( 6, substr_count( $js, 'await loadExtraescolares();' ) );
	}

	public function test_occupancy_rows_carry_the_activity_id_hook(): void {
		$oc = $this->js( 'pintarOcupacion' );
		$this->assertSame( 2, substr_count( $oc, "setAttribute('data-actividade-id', String(a.id))" ) );
		$cifras = $this->src( 'includes/class-anpa-socios-cifras-page.php' );
		$this->assertStringContainsString( "array( 'id' => \$aid, 'nome' =>", $cifras );
		// The cached figures changed shape: the old cache is not reused.
		$this->assertStringContainsString( "CACHE_KEY = 'anpa_socios_cifras_v4_'", $cifras );
	}

	public function test_sub_bar_reuses_the_main_tab_classes_with_a_smaller_modifier(): void {
		$css = $this->src( 'assets/css/anpa-base.css' );
		$this->assertStringContainsString( '#anpa-area .anpa-pestanas--sub .anpa-pestana', $css );
		// The bar keeps its sideways scroll from the shared rule.
		$this->assertStringContainsString( 'overflow-x: auto;', $css );
	}
}
