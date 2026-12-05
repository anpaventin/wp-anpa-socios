<?php
/**
 * 1.127.0 (menu-unificado, Phase C): the member-area tab bar is built from the
 * modules that are on; «Carné e colaboradores» has its own tab (#carne); Inicio
 * is a summary without shortcuts that repeat the tabs.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Menu_Modulos extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		$f = dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-area-menu.php';
		$this->assertFileExists( $f );
		require_once $f;
	}

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	private function fn( string $rel, string $name ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );
		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	/** Body of a function nested in the area.js closure (two tabs deep). */
	private function js( string $name ): string {
		$s = $this->src( 'assets/js/area.js' );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "
		}
", (int) $i );
		$this->assertNotFalse( $j, $name );
		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function inicio( string $php ): string {
		$ini = (int) strpos( $php, 'id="anpa-area-panel-inicio"' );
		$fin = (int) strpos( $php, 'id="anpa-area-panel-carne"' );
		$this->assertGreaterThan( $ini, $fin, 'the carné panel follows Inicio' );
		return substr( $php, $ini, $fin - $ini );
	}

	// ── Order for each module combination ─────────────────────────────

	public function test_both_modules_on_gives_the_full_order(): void {
		$m = ANPA_Socios_Area_Menu::entradas( true, true );
		$this->assertSame( array( 'panel', 'extraescolares', 'fillos', 'carne', 'profile', 'banking' ), array_column( $m, 'step' ) );
		$this->assertSame( array( 'inicio', 'extraescolares', 'fillos', 'carne', 'datos', 'conta' ), array_column( $m, 'id' ) );
		$this->assertSame( array( 'Inicio', 'Extraescolares', 'Fillos/as', 'Carné e colaboradores', 'Os meus datos', 'Conta / IBAN' ), array_column( $m, 'etiqueta' ) );
	}

	public function test_extraescolares_off_has_no_extraescolares_tab(): void {
		$m = ANPA_Socios_Area_Menu::entradas( false, true );
		$this->assertSame( array( 'inicio', 'fillos', 'carne', 'datos', 'conta' ), array_column( $m, 'id' ) );
	}

	public function test_colaboradores_off_has_no_carne_tab(): void {
		$m = ANPA_Socios_Area_Menu::entradas( true, false );
		$this->assertSame( array( 'inicio', 'extraescolares', 'fillos', 'datos', 'conta' ), array_column( $m, 'id' ) );
	}

	public function test_both_modules_off_keeps_only_the_core_tabs(): void {
		$m = ANPA_Socios_Area_Menu::entradas( false, false );
		$this->assertSame( array( 'inicio', 'fillos', 'datos', 'conta' ), array_column( $m, 'id' ) );
	}

	public function test_the_area_page_builds_the_bar_from_the_menu_and_the_active_modules(): void {
		$php = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$this->assertStringContainsString( 'ANPA_Socios_Area_Menu::entradas(', $php );
		$this->assertStringContainsString( 'ANPA_Socios_Extraescolares_Modulo::activo()', $php );
		$this->assertStringContainsString( "isset( \$seccions_modulos['carne'] )", $php );
		$this->assertStringContainsString( '<nav class="anpa-area-nav anpa-pestanas" data-area-nav data-area-tabs', $php );
		$this->assertStringContainsString( 'role="tab" aria-selected="false" aria-controls="anpa-area-panel-', $php );
		// The Extraescolares panel is only printed while the module is on.
		$a = strpos( $php, 'id="anpa-area-panel-extraescolares" data-step="extraescolares"' );
		$this->assertNotFalse( $a );
		$this->assertStringContainsString( '$extra_activo', substr( $php, (int) $a - 200, 200 ) );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-area-menu.php';", $this->src( 'anpa-socios.php' ) );
	}

	// ── The carné tab ─────────────────────────────────────────────────

	public function test_the_carne_panel_is_its_own_tab_fed_by_the_colaboradores_module(): void {
		$php = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$this->assertStringContainsString( 'id="anpa-area-panel-carne" data-step="carne"', $php );
		// Inicio no longer prints the modules' panels: the card is rendered once, in its tab.
		$inicio = $this->inicio( $php );
		$this->assertStringNotContainsString( "\$seccion_modulo['html']", $inicio );
		$this->assertStringNotContainsString( 'data-panel-carne', $inicio );
		$carne = substr( $php, (int) strpos( $php, 'id="anpa-area-panel-carne"' ), 900 );
		$this->assertStringContainsString( "\$seccions_modulos['carne']['html']", $carne );
		// The renderer is the existing one (no second copy of the card), and the module off prints nothing.
		$m = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		$this->assertSame( 1, substr_count( $m, 'data-panel-carne-section' ) );
		$this->assertStringContainsString( "if ( ! self::activo() || ! is_array( \$seccions ) ) {\n\t\t\treturn \$seccions;", $m );
		// The link to the directory sits in the carné panel, from the module.
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Page::url_directorio()', $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'html_carne' ) );
	}

	public function test_the_js_fills_the_carne_when_its_tab_opens_and_not_from_inicio(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( "carne: 'carne'", $js );
		$this->assertStringNotContainsString( 'cargarOfertasCarne()', $this->js( 'renderPanel' ) );
		$nav = $this->js( 'navigateArea' );
		$this->assertStringContainsString( "step === 'carne'", $nav );
		$this->assertStringContainsString( 'cargarOfertasCarne()', $nav );
		// Only the tabs that exist count as addresses (a module that is off has none).
		$this->assertStringContainsString( 'NAV_STEPS[id] = b.dataset.nav', $js );
	}

	// ── Inicio is a summary ───────────────────────────────────────────

	public function test_inicio_has_no_shortcuts_that_repeat_the_tabs(): void {
		$php    = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$inicio = $this->inicio( $php );
		$this->assertStringNotContainsString( 'data-nav=', $inicio );
		$this->assertStringNotContainsString( 'anpa-area-panel-shortcuts', $inicio );
		$this->assertStringNotContainsString( 'data-panel-extra-actions', $inicio );
		$this->assertStringNotContainsString( 'Nova matrícula', $inicio );
		// 1.130.0: the enrolled list (data-panel-matriculas) moved to Extraescolares.
		$this->assertStringNotContainsString( 'data-panel-matriculas', $inicio );
		foreach ( array( 'data-panel-saudo', 'data-panel-baixa', 'data-panel-banking-missing', 'data-panel-cifras' ) as $k ) {
			$this->assertStringContainsString( $k, $inicio, $k );
		}
		$this->assertStringNotContainsString( 'anpa-area-panel-shortcuts', $this->src( 'assets/css/area.css' ) );
		$this->assertStringNotContainsString( 'data-panel-extra-actions', $this->src( 'assets/js/area.js' ) );
	}

	public function test_inicio_warnings_link_to_their_tab_through_the_shared_component(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( 'navTabs.escoller(', $this->js( 'irAPestana' ) );
		$p = $this->js( 'renderPanel' );
		$this->assertStringContainsString( "irAPestana('banking')", $p );
		$this->assertStringContainsString( "irAPestana('fillos')", $p );
		$this->assertStringNotContainsString( 'navigateArea(', $p, 'warnings never bypass the component' );
		$this->assertStringNotContainsString( "navigateArea('banking')", $js );
		$this->assertStringNotContainsString( "navigateArea('fillos')", $js );
	}

	public function test_inicio_without_extraescolares_shows_no_extraescolares_content(): void {
		$p = $this->js( 'renderPanel' );
		$this->assertStringContainsString( "root.dataset.moduloExtraescolares === '0'", $p );
		$this->assertStringContainsString( 'data-modulo-extraescolares=', $this->src( 'includes/class-anpa-socios-area-page.php' ) );
	}
}
