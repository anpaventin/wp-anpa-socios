<?php
/**
 * 1.130.0 (S10, T8): lighter and faster. Files the first paint does not need are loaded
 * on first use; independent REST calls go out together; page-lifetime data is fetched once.
 * No behaviour change: every rule below keeps what the page did before.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Rendemento_1130 extends TestCase {

	private function src( string $rel ): string {
		$path = dirname( __DIR__ ) . '/' . $rel;
		$this->assertFileExists( $path );
		return (string) file_get_contents( $path );
	}

	/** Body of a `function name(` in area.js, up to its closing brace at the same indent. */
	private function fn( string $name ): string {
		$s = $this->src( 'assets/js/area.js' );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$ini = (int) strrpos( substr( $s, 0, (int) $i ), "\n" ) + 1;
		$tab = strspn( substr( $s, $ini ), "\t" );
		$j   = strpos( $s, "\n" . str_repeat( "\t", $tab ) . "}\n", (int) $i );
		$this->assertNotFalse( $j, $name );
		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	// ── Assets on /socios/ ────────────────────────────────────────────

	public function test_unified_page_no_longer_enqueues_the_lazy_assets(): void {
		$u = $this->src( 'includes/class-anpa-socios-unified-page.php' );
		$enq = substr( $u, (int) strpos( $u, 'public static function enqueue_assets' ) );
		foreach ( array( "'anpa-socios-asociarse'", 'asociarse.css', 'ANPA_Socios_Cifras_Page::enqueue_style', 'enqueue_dialog', 'colab.css', 'qrcode' ) as $gone ) {
			$this->assertStringNotContainsString( $gone, $enq, $gone . ' is loaded lazily now' );
		}
		// What stays: area, unified, the shared base (needed at first paint: the login and the shell).
		$this->assertSame( 2, substr_count( $enq, 'wp_enqueue_script(' ) );
		$this->assertSame( 2, substr_count( $enq, 'wp_enqueue_style(' ) );
		// The alta form hands its two URLs to unified.js; its data stays available when the script arrives late.
		$this->assertStringContainsString( 'data-lazy-alta-js=', $u );
		$this->assertStringContainsString( 'data-lazy-alta-css=', $u );
		$this->assertStringContainsString( "window.anpaAltaEstrutura = ", $enq );
		$this->assertStringContainsString( "wp_add_inline_script(\n\t\t\t'anpa-socios-unified',", $enq );
	}

	public function test_area_page_no_longer_enqueues_the_lazy_assets(): void {
		$a   = $this->src( 'includes/class-anpa-socios-area-page.php' );
		$enq = substr( $a, (int) strpos( $a, 'public static function enqueue_assets' ), 1800 );
		$this->assertStringNotContainsString( 'Cifras_Page::enqueue_style', $enq );
		$this->assertStringNotContainsString( 'enqueue_dialog', $enq );
		$deps = substr( $a, (int) strpos( $a, 'public static function area_script_deps' ), 600 );
		$this->assertStringNotContainsString( 'admin-table', $deps );
		$this->assertStringNotContainsString( 'anpa-utils', $deps );
		foreach ( array( 'data-lazy-cifras-css', 'data-lazy-empresa-table-js', 'data-lazy-empresa-utils-js' ) as $attr ) {
			$this->assertStringContainsString( $attr . '=', $a, $attr );
		}
		// The details window only while the Extraescolares module is on.
		$this->assertMatchesRegularExpression( '/<\?php if \( \$extra_activo \) : \?>\s*data-lazy-extra-dialog-js=.*?data-lazy-extra-dialog-css=.*?<\?php endif; \?>/s', $a );
	}

	public function test_member_card_assets_come_from_the_module_as_lazy_urls(): void {
		$m = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		$i = (int) strpos( $m, 'public static function area_seccions' );
		$f = substr( $m, $i, 1600 );
		$this->assertStringNotContainsString( 'enqueue_style', $f );
		$this->assertStringContainsString( "'scripts'   => array(),", $f );
		$this->assertStringContainsString( "'data-lazy-carne-css'", $f );
		$this->assertStringContainsString( "'data-lazy-carne-js'", $f );
	}

	public function test_the_helper_builds_a_versioned_url_and_the_helpers_stay_registered_for_admin(): void {
		$as = $this->src( 'includes/class-anpa-socios-assets.php' );
		$this->assertStringContainsString( 'public static function url_diferida( string $rel ): string', $as );
		$this->assertStringContainsString( "add_query_arg( 'ver',", $as );
		// The Xestión page keeps its own registration of the two helpers.
		$this->assertStringContainsString( "'anpa-socios-admin-table'", $this->src( 'includes/class-anpa-socios-admin-management-page.php' ) );
	}

	// ── The lazy loader and its call sites ────────────────────────────

	public function test_the_loader_exists_loads_once_and_is_exposed(): void {
		$js = $this->src( 'assets/js/area.js' );
		$f  = $this->fn( 'loadAsset' );
		$this->assertStringContainsString( 'if (lazyAssets[url]) { return lazyAssets[url]; }', $f, 'one request per URL' );
		$this->assertStringContainsString( "document.createElement('link')", $f );
		$this->assertStringContainsString( "document.createElement('script')", $f );
		$this->assertStringContainsString( 'delete lazyAssets[url]; resolve(false);', $f, 'a failed load can be tried again' );
		$this->assertStringContainsString( 'loadAsset: loadAsset,', $js );
		$this->assertStringContainsString( 'function cargarAlta(altaHost)', $this->src( 'assets/js/unified.js' ) );
	}

	public function test_every_lazy_asset_is_requested_at_its_point_of_use(): void {
		$u = $this->src( 'assets/js/unified.js' );
		$alta = substr( $u, (int) strpos( $u, 'async function cargarAlta' ), 500 );
		$this->assertStringContainsString( 'loadAsset(altaHost.dataset.lazyAltaCss', $alta );
		$this->assertStringContainsString( 'loadAsset(altaHost.dataset.lazyAltaJs', $alta );
		// Called before the form is handed to AnpaAlta, never after.
		$this->assertLessThan( (int) strpos( $u, 'window.AnpaAlta.initAltaForm(altaForm,' ), (int) strpos( $u, 'await cargarAlta(altaHost)' ) );

		$carne = $this->fn( 'cargarOfertasCarne' );
		$this->assertStringContainsString( 'loadAsset(root.dataset.lazyCarneCss', $carne );
		$this->assertStringContainsString( 'loadAsset(root.dataset.lazyCarneJs', $carne );
		$this->assertStringContainsString( 'Promise.all([fetch(root.dataset.carneUrl', $carne, 'the card is drawn only once data and QR are there' );

		$prazas = $this->fn( 'cargarPrazas' );
		foreach ( array( 'lazyExtraDialogCss', 'lazyExtraDialogJs', 'lazyCifrasCss' ) as $k ) {
			$this->assertStringContainsString( 'root.dataset.' . $k, $prazas, $k );
		}
		$this->assertLessThan( (int) strpos( $prazas, 'pintarOcupacion(host' ), (int) strpos( $prazas, 'Promise.all([' ), 'the window is loaded before the rows look for it' );

		$this->assertStringContainsString( 'loadAsset(root.dataset.lazyCifrasCss', $this->fn( 'renderCifras' ) );
		$emp = $this->fn( 'cargarAxudasListaxe' );
		$this->assertStringContainsString( 'lazyEmpresaTableJs', $emp );
		$this->assertStringContainsString( 'lazyEmpresaUtilsJs', $emp );
		$this->assertStringContainsString( 'cargarAxudasListaxe(),', $this->fn( 'loadEmpresaPanel' ) );
	}

	// ── Parallel calls ────────────────────────────────────────────────

	public function test_restore_session_runs_both_calls_together_and_the_token_check_still_gates_the_profile(): void {
		$f = $this->fn( 'restoreSession' );
		$this->assertStringContainsString( 'const [status, profile] = await Promise.all([', $f );
		$this->assertStringContainsString( 'root.dataset.sessionStatusUrl', $f );
		$this->assertStringContainsString( 'root.dataset.profileUrl', $f );
		// The check on session-status comes before anything is stored or painted.
		$all  = (int) strpos( $f, 'Promise.all([' );
		$chk  = (int) strpos( $f, 'if (!status || !status.email) {' );
		$set  = (int) strpos( $f, 'areaToken = stored;' );
		$fill = (int) strpos( $f, 'fillProfile(root, profile);' );
		$this->assertLessThan( $chk, $all );
		$this->assertLessThan( $set, $chk );
		$this->assertLessThan( $fill, $set );
		$this->assertLessThan( $set, (int) strpos( $f, 'clearAreaToken();' ), 'a refused session clears the token before anything is kept' );
		$this->assertStringContainsString( 'fillProfile(root, profile);', $f );
		$this->assertStringContainsString( 'if (!profile) {', $f );
	}

	public function test_independent_loaders_use_promise_all(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertStringContainsString( 'const [banking, fillos] = await Promise.all([', $this->fn( 'cargarApuntarse' ) );
		$this->assertStringContainsString( 'const [list, recuperables] = await Promise.all([', $this->fn( 'loadFillos' ) );
		$this->assertStringContainsString( 'renderRecuperables(recuperables);', $this->fn( 'loadFillos' ) );
		$this->assertStringContainsString( 'const [profile] = await Promise.all([', $this->fn( 'loadEmpresaPanel' ) );
		// The warnings of Inicio ask banking and children together (they were nested before).
		$this->assertStringContainsString( "Promise.all([\n\t\t\t\t\ttokenRequest('GET', root.dataset.profileUrl + '/banking'", $js );
		// The sign-up still stops at the banking gate before the offer is requested.
		$apu = $this->fn( 'cargarApuntarse' );
		$this->assertLessThan( (int) strpos( $apu, 'extraOfertaUrl' ), (int) strpos( $apu, '!banking.banking_complete' ) );
		// The offer depends on the first child, so it stays after the list.
		$this->assertLessThan( (int) strpos( $apu, 'extraOfertaUrl' ), (int) strpos( $apu, 'Promise.all([' ) );
	}

	// ── Cifras once per page ──────────────────────────────────────────

	public function test_cifras_is_fetched_in_one_place_and_reused(): void {
		$js = $this->src( 'assets/js/area.js' );
		$this->assertSame( 1, substr_count( $js, 'fetch(root.dataset.cifrasUrl' ), 'the only fetch of /area/cifras' );
		$c = $this->fn( 'cargarCifras' );
		$this->assertStringContainsString( 'if (cifrasCache.token !== areaToken) { cifrasCache = { token: areaToken, promise: null }; }', $c, 'a new session starts clean' );
		$this->assertStringContainsString( 'if (!cifrasCache.promise) {', $c );
		$this->assertStringContainsString( 'if (r.status === 401) { areaSessionExpired(root); return null; }', $c, 'a 401 still ends the session' );
		$this->assertStringContainsString( "if (!d && cifrasCache.promise === p) { cifrasCache.promise = null; }", $c, 'a failure is not kept' );
		$this->assertStringContainsString( 'cargarCifras()', $this->fn( 'renderCifras' ) );
		$this->assertStringContainsString( 'cargarCifras()', $this->fn( 'cargarPrazas' ) );
	}

	public function test_writes_still_invalidate_what_they_change(): void {
		$js  = $this->src( 'assets/js/area.js' );
		$inv = $this->fn( 'loadExtraescolares' );
		// 1.130.0 invalidations, unchanged.
		$this->assertStringContainsString( 'extraCache.feito.minas = false', $inv );
		$this->assertStringContainsString( 'extraCache.feito.apuntarse = false', $inv );
		// New: the places moved, so the shared figures are dropped too.
		$this->assertStringContainsString( 'cifrasCache.promise = null;', $inv );
		$this->assertGreaterThanOrEqual( 6, substr_count( $js, 'await loadExtraescolares();' ) );
		// Children are re-read after every write.
		$this->assertGreaterThanOrEqual( 2, substr_count( $js, 'await loadFillos();' ) );
		// The banking form still re-reads the stored record after saving.
		$this->assertStringContainsString( "var result = await tokenRequest('PUT', root.dataset.profileUrl + '/banking'", $js );
	}

	public function test_javascript_syntax_is_valid(): void {
		$node = trim( (string) shell_exec( 'node --version 2>&1' ) );
		if ( 0 !== strpos( $node, 'v' ) ) {
			$this->markTestSkipped( 'node is not available' );
		}
		foreach ( array( 'area.js', 'unified.js' ) as $f ) {
			$out = shell_exec( 'node --check ' . escapeshellarg( dirname( __DIR__ ) . '/assets/js/' . $f ) . ' 2>&1' );
			$this->assertSame( '', trim( (string) $out ), $f );
		}
	}
}
