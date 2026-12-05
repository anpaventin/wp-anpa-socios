<?php
/**
 * 1.130.0 (S2, S3, S5, S6, S7): Inicio is light (greeting, warnings, short
 * instructions, ANPA figures); Extraescolares has three sub-tabs.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $key ) { return $GLOBALS['anpa_test_transients'][ $key ] ?? false; }
}
if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		public $params  = array();
		public $headers = array();
		public function get_param( $k ) { return $this->params[ $k ] ?? null; }
		public function set_param( $k, $v ) { $this->params[ $k ] = $v; }
		public function get_header( $k ) { return $this->headers[ strtolower( (string) $k ) ] ?? null; }
	}
}
if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		private $data;
		private $status;
		public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
		public function get_data() { return $this->data; }
		public function get_status() { return $this->status; }
	}
}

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
		// The cached figures changed shape (v5, 1.130.0: activity details added, S4): the old cache is not reused.
		$this->assertStringContainsString( "CACHE_KEY = 'anpa_socios_cifras_v5_'", $cifras );
	}

	public function test_sub_bar_reuses_the_main_tab_classes_with_a_smaller_modifier(): void {
		$css = $this->src( 'assets/css/anpa-base.css' );
		$this->assertStringContainsString( '#anpa-area .anpa-pestanas--sub .anpa-pestana', $css );
		// The bar keeps its sideways scroll from the shared rule.
		$this->assertStringContainsString( 'overflow-x: auto;', $css );
	}

	// ── S4: activity details from «Actividades e prazas» ──────────────

	public function test_cifras_response_carries_the_public_details_and_nothing_private(): void {
		foreach ( array( 'class-anpa-socios-cifras-page.php', 'class-anpa-socios-extraescolares-modulo.php', 'class-anpa-socios-curso-activo.php' ) as $f ) {
			require_once dirname( __DIR__ ) . '/includes/' . $f;
		}
		if ( ! function_exists( 'get_option' ) ) {
			function get_option( $k, $d = false ) { return $d; }
		}
		$act = array(
			'id' => 7, 'nome' => 'Xadrez', 'sen_inscricion' => false, 'publica' => true, 'inscritos' => 3, 'prazas' => 10,
			'sen_limite' => false, 'espera' => 0, 'grupos' => array(),
			'descripcion' => 'Aprender xadrez', 'prezo' => '12,00 €/mes', 'datas' => 'Do 1 ao 2', 'empresa_nome' => 'Clube', 'empresa_url' => 'https://clube.example/',
		);
		$GLOBALS['anpa_test_transients'][ ANPA_Socios_Cifras_Page::CACHE_KEY . md5( '' ) ] = array(
			'curso' => '', 'publicas' => array( 'familias' => 5, 'alumnado' => 7 ),
			'socios' => array( 'altas' => 2, 'baixas' => 4, 'espera' => 1 ),
			'prazas' => array(), 'actividades' => array( $act ), 'actualizado' => '',
		);
		$antes = $GLOBALS['wpdb'] ?? null;
		// No active course in the stub: the cached figures above are served as they are.
		$GLOBALS['wpdb'] = new class() {
			public $prefix = 'wp_';
			public function get_var( $q ) { return null; }
		};
		try {
			$data = ANPA_Socios_Cifras_Page::handle_area( new WP_REST_Request() )->get_data();
		} finally {
			$GLOBALS['wpdb'] = $antes;
		}
		$this->assertSame( 'Aprender xadrez', $data['actividades'][0]['descripcion'] );
		$this->assertSame( '12,00 €/mes', $data['actividades'][0]['prezo'] );
		$this->assertSame( 'Clube', $data['actividades'][0]['empresa_nome'] );
		$this->assertSame( 'https://clube.example/', $data['actividades'][0]['empresa_url'] );

		// The query behind the new fields reads only public columns: no empresa email/phone, no notes.
		$src = $this->src( 'includes/class-anpa-socios-cifras-page.php' );
		$this->assertStringContainsString( 'SELECT a.id, a.descripcion, a.custo, a.datas_propias, a.data_inicio, a.data_remate, e.nome AS empresa_nome, e.url_web', $src );
		$this->assertStringContainsString( "esc_url_raw( (string) ( \$d['url_web'] ?? '' ), array( 'http', 'https' ) )", $src );
		$this->assertStringNotContainsString( 'e.email', $src );
		$this->assertStringNotContainsString( 'notas', $src );
		$this->assertStringContainsString( 'public static function price_label(', $this->src( 'includes/class-anpa-socios-extraescolares-page.php' ) );
	}

	public function test_activity_rows_are_buttons_wired_to_the_details_window(): void {
		$oc = $this->js( 'pintarOcupacion' );
		$this->assertStringContainsString( "el('button', 'anpa-cifras-act-nome anpa-cifras-act-abrir', a.nome)", $oc );
		$this->assertStringContainsString( "btnNome.type = 'button';", $oc );
		$this->assertStringContainsString( "btnNome.setAttribute('aria-haspopup', 'dialog');", $oc );
		$this->assertStringContainsString( "'Ver os detalles de %s'", $oc );
		$this->assertStringContainsString( "list.addEventListener('click'", $oc );
		$this->assertStringContainsString( 'window.AnpaExtraDialog.abrirActividade({', $oc );
		// Everything is built with textContent / DOM nodes, never innerHTML.
		$this->assertStringNotContainsString( 'innerHTML', $oc );
		$this->assertStringNotContainsString( 'insertAdjacentHTML', $oc );
		$this->assertStringContainsString( "/^https?:\/\//i.test(a.empresa_url)", $oc, 'only http(s) company links' );
		$this->assertStringContainsString( "emp.rel = 'noopener';", $oc );

		$css = $this->src( 'assets/css/cifras.css' );
		$this->assertStringContainsString( '.anpa-cifras-act-abrir:focus-visible { outline:', $css );
	}

	public function test_the_details_window_is_shared_not_copied_into_the_area(): void {
		$ex = $this->src( 'assets/js/extraescolares.js' );
		$this->assertStringContainsString( 'window.AnpaExtraDialog = { abrirActividade: abrirActividade };', $ex );
		// The public cards go through the same builder.
		$this->assertStringContainsString( 'abrirActividade({', $this->src( 'assets/js/extraescolares.js' ) );
		$this->assertSame( 1, substr_count( $ex, 'dialog.showModal();' ) );
		$this->assertStringNotContainsString( 'innerHTML', $ex );
		$area = $this->src( 'assets/js/area.js' );
		$this->assertStringNotContainsString( 'showModal', $area );
		$this->assertStringNotContainsString( "createElement('dialog')", $area );

		// 1.130.0 (T8): the window is no longer enqueued with the page (enqueue_dialog() is gone): the area
		// shell hands over its versioned URLs (data-lazy-extra-dialog-*, only while the module is on) and
		// area.js loads them when «Actividades e prazas» opens.
		$page = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$this->assertStringContainsString( 'data-lazy-extra-dialog-js=', $page );
		$this->assertStringContainsString( 'data-lazy-extra-dialog-css=', $page );
		$this->assertStringNotContainsString( 'enqueue_dialog', $page );
		$this->assertStringNotContainsString( 'enqueue_dialog', $this->src( 'includes/class-anpa-socios-unified-page.php' ) );
		$this->assertStringNotContainsString( 'function enqueue_dialog', $this->src( 'includes/class-anpa-socios-extraescolares-page.php' ) );
	}
}
