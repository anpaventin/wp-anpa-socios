<?php
/**
 * 1.119.0: «Rede de colaboradores: procedemento para a xunta directiva», a
 * help section of the module (only while it is on), right before the
 * module's reference section, with an index of anchors, a button that
 * prints only this section and every screen, tab and button it names taken
 * from the code.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-procedemento.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-modulo.php';

final class Test_ANPA_Socios_Colab_Procedemento extends TestCase {

	private const FICHEIRO = 'includes/class-anpa-socios-colab-procedemento.php';

	/** Fake links, one per key of ligazons(). */
	private const LIGAZONS = array(
		'resumo'              => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab',
		'solicitudes'         => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=captacion#colab-solicitudes',
		'contactos'           => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=captacion#colab-contactos',
		'establecementos'     => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=establecementos',
		'vantaxes'            => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=vantaxes',
		'difusion'            => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=difusion#colab-publicacion',
		'consultas'           => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=consultas',
		'materiais'           => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=materiais',
		'materiais_mostrador' => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=materiais#colab-material-mostrador',
		'axustes'             => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=axustes',
		'axustes_acordo'      => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=axustes#colab-acordo',
		'axustes_curso'       => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=axustes#colab-curso',
		'axustes_textos'      => 'https://example.test/wp-admin/admin.php?page=anpa-socios-colab&vista=axustes#colab-materiais-textos',
		'asociacion'          => 'https://example.test/wp-admin/admin.php?page=anpa-socios-settings&tab=asociacion',
		'correos'             => 'https://example.test/wp-admin/admin.php?page=anpa-socios-settings&tab=correos',
	);

	protected function tearDown(): void {
		global $wp_options;
		unset( $wp_options[ ANPA_Socios_Colab_DB::OPTION_ACTIVO ] );
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $rel, string $nome ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $i, $nome );
		$j = strpos( $s, "\n\t}\n", (int) $i );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function html( string $correo = 'xunta@example.org' ): string {
		return ANPA_Socios_Colab_Procedemento::html( self::LIGAZONS, $correo );
	}

	/**
	 * Every PHP and JS source of the plugin but the procedure itself.
	 *
	 * @return string
	 */
	private function fontes(): string {
		$raiz = dirname( __DIR__ );
		$out  = '';
		foreach ( array( $raiz . '/includes', $raiz . '/assets/js' ) as $dir ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
				if ( ! $f->isFile() || ! in_array( $f->getExtension(), array( 'php', 'js' ), true ) || false !== strpos( $f->getPathname(), 'vendor' ) ) {
					continue;
				}
				if ( 'class-anpa-socios-colab-procedemento.php' === $f->getFilename() ) {
					continue;
				}
				$out .= (string) file_get_contents( $f->getPathname() ) . "\n";
			}
		}

		return $out;
	}

	// ── Registration ──────────────────────────────────────────────────

	public function test_only_while_the_module_is_on(): void {
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_DB::OPTION_ACTIVO ] = '0';
		$this->assertSame( array(), ANPA_Socios_Colab_Modulo::axuda_seccions( array() ) );
		$wp_options[ ANPA_Socios_Colab_DB::OPTION_ACTIVO ] = '1';
		$s = ANPA_Socios_Colab_Modulo::axuda_seccions( array() );
		$this->assertArrayHasKey( 'colaboradores-procedemento', $s );
		$this->assertSame( 'Rede de colaboradores: procedemento para a xunta directiva', $s['colaboradores-procedemento']['titulo'] );
		$this->assertSame( 'extraescolares', $s['colaboradores-procedemento']['despois'] );
		$this->assertSame( array( 'ANPA_Socios_Colab_Procedemento', 'render' ), $s['colaboradores-procedemento']['render'] );
		$this->assertTrue( is_callable( $s['colaboradores-procedemento']['render'] ) );
		$this->assertSame( sanitize_key( 'colaboradores-procedemento' ), 'colaboradores-procedemento', 'a slug the core accepts' );
	}

	public function test_the_procedure_comes_right_before_the_reference(): void {
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_DB::OPTION_ACTIVO ] = '1';
		$s = ANPA_Socios_Colab_Modulo::axuda_seccions( array() );
		// The core prints the sections of one base section in the order given.
		$this->assertSame( array( 'colaboradores-procedemento', 'colaboradores', 'colaboradores-carne' ), array_keys( $s ) );
		$k = array_keys( ANPA_Socios_Admin_Nav::docs_indice( $s ) );
		$e = array_search( 'extraescolares', $k, true );
		$this->assertSame( 'colaboradores-procedemento', $k[ $e + 1 ] );
		$this->assertSame( 'colaboradores', $k[ $e + 2 ] );
		$this->assertSame( 'comunicacions', $k[ $e + 3 ] );
		$this->assertStringContainsString( 'foreach ( $modulos as $slug => $s ) {', $this->fn( 'includes/class-anpa-socios-admin-settings.php', 'render_axuda_modulos' ), 'printed in the order of the filter' );
		// The core still does not name the module.
		$this->assertStringNotContainsString( 'procedemento', $this->src( 'includes/class-anpa-socios-admin-settings.php' ) );
		$this->assertStringContainsString( "require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-procedemento.php';\nrequire_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-modulo.php';", $this->src( 'anpa-socios.php' ) );
	}

	public function test_the_reference_keeps_its_summary_and_points_to_the_procedure(): void {
		$r = $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'render_axuda' );
		$i = strpos( $r, "\$h3( __( 'O proceso completo, paso a paso', 'anpa-socios' ) );" );
		$j = strpos( $r, "\$h3( __( 'Que hai en cada pestana', 'anpa-socios' ) );" );
		$this->assertNotFalse( $i );
		$this->assertNotFalse( $j );
		$bloque = substr( $r, (int) $i, (int) $j - (int) $i );
		$this->assertSame( 7, substr_count( $bloque, '$li( __(' ), 'still the 7-line summary' );
		$this->assertStringContainsString( "<a href=\"#' . esc_attr( ANPA_Socios_Colab_Procedemento::ID ) . '\">'", $bloque );
		$this->assertStringContainsString( 'Ver o procedemento', $bloque );
	}

	// ── Index and anchors ─────────────────────────────────────────────

	public function test_index_with_one_anchor_per_part(): void {
		$h = $this->html();
		$a = ANPA_Socios_Colab_Procedemento::apartados();
		$this->assertCount( 14, $a );
		$this->assertStringContainsString( '<nav class="anpa-proc-indice" aria-label="Índice do procedemento"><ol>', $h );
		$ultimo = 0;
		foreach ( $a as $ancora => $titulo ) {
			$this->assertMatchesRegularExpression( '/^colab-proc-[a-z0-9-]+$/', $ancora );
			$this->assertSame( 1, substr_count( $h, 'id="' . $ancora . '"' ), $ancora );
			$this->assertStringContainsString( '<li><a href="#' . $ancora . '">' . esc_html( $titulo ) . '</a></li>', $h );
			$this->assertStringContainsString( '<h3 id="' . $ancora . '">' . esc_html( $titulo ) . '</h3>', $h );
			// The parts follow the index order.
			$pos = strpos( $h, '<h3 id="' . $ancora . '">' );
			$this->assertGreaterThan( $ultimo, $pos, $ancora );
			$ultimo = (int) $pos;
		}
		$this->assertSame( array( 'Que é a Rede e que non é', 'Quen fai que', 'Antes de empezar (unha soa vez)' ), array_slice( array_values( $a ), 0, 3 ) );
		$this->assertSame( 'Decisións que a xunta ten que tomar antes de comezar', end( $a ) );
		// Seven steps.
		$this->assertSame( 7, count( preg_grep( '/^Paso [1-7]\. /', $a ) ) );
	}

	public function test_tables_and_numbered_steps(): void {
		$h = $this->html();
		$this->assertSame( 3, substr_count( $h, '<table class="widefat striped anpa-proc-taboa">' ), 'who does what, the diffusion modes and the incidents' );
		$this->assertStringContainsString( '<th scope="col">Quen</th><th scope="col">Que fai</th><th scope="col">Onde</th>', $h );
		$this->assertStringContainsString( '<th scope="col">Que pasa</th><th scope="col">Que facer</th>', $h );
		$this->assertStringContainsString( '<th scope="row">Desactivada (vén así)</th>', $h );
		// Nine incidents.
		$i = substr( $h, (int) strpos( $h, 'id="colab-proc-incidencias"' ) );
		$i = substr( $i, 0, (int) strpos( $i, '</table>' ) );
		$this->assertSame( 9, substr_count( $i, '<tr><th scope="row">' ) );
		// The steps are numbered lists.
		foreach ( array( 'colab-proc-antes', 'colab-proc-paso-1', 'colab-proc-paso-3', 'colab-proc-paso-4', 'colab-proc-paso-6', 'colab-proc-decisions' ) as $ancora ) {
			$this->assertStringContainsString( 'id="' . $ancora . '">', $h );
			$this->assertSame( 0, strpos( substr( $h, (int) strpos( $h, '</h3>', (int) strpos( $h, 'id="' . $ancora . '"' ) ) + 5 ), '<ol>' ), $ancora );
		}
	}

	public function test_links_to_the_tabs(): void {
		$h = $this->html();
		foreach ( self::LIGAZONS as $k => $url ) {
			if ( 'axustes_textos' === $k ) {
				continue; // Named by the text, no link of its own.
			}
			$this->assertStringContainsString( '<span class="anpa-proc-ir"> <a href="' . esc_url( $url ) . '">', $h, $k );
		}
		// The URLs are the module's tabs and anchors, and the core settings tabs.
		$l = $this->fn( self::FICHEIRO, 'ligazons' );
		foreach ( array( "\$tab( 'captacion', 'colab-solicitudes' )", "\$tab( 'captacion', 'colab-contactos' )", "\$tab( 'difusion', 'colab-publicacion' )", "\$tab( 'materiais', 'colab-material-mostrador' )", "\$tab( 'axustes', 'colab-acordo' )", "\$tab( 'axustes', 'colab-curso' )", "\$xeral( 'asociacion' )", "\$xeral( 'correos' )" ) as $c ) {
			$this->assertStringContainsString( $c, $l );
		}
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Admin::url( $vista )', $l );
		$fontes = $this->fontes();
		foreach ( array( 'colab-solicitudes', 'colab-contactos', 'colab-publicacion', 'colab-material-mostrador', 'colab-acordo', 'colab-curso' ) as $id ) {
			// 1.136.0: a card title carries its anchor as card_open( ..., 'id' ).
			$this->assertTrue( false !== strpos( $fontes, 'id="' . $id . '"' ) || false !== strpos( $fontes, "'" . $id . "' )" ), $id );
		}
		foreach ( array( 'captacion', 'materiais' ) as $vista ) {
			$this->assertStringContainsString( "const VISTA = '" . $vista . "';", $fontes, $vista );
		}
		foreach ( array( 'resumo', 'establecementos', 'vantaxes', 'difusion', 'consultas', 'axustes' ) as $vista ) {
			$this->assertStringContainsString( "'" . $vista . "'", $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'pestanas_base' ), $vista );
		}
		$this->assertStringContainsString( "&tab=correos'", $fontes );
		$this->assertStringContainsString( "&tab=asociacion'", $fontes );
		// A missing link prints no anchor.
		$this->assertStringNotContainsString( '<a href=""', ANPA_Socios_Colab_Procedemento::html( array(), '' ) );
	}

	// ── Print ─────────────────────────────────────────────────────────

	public function test_print_button_prints_only_this_section(): void {
		$h = $this->html();
		$this->assertStringContainsString( '<button type="button" class="button" data-anpa-imprimir-procedemento hidden>Imprimir o procedemento</button>', $h );
		$this->assertStringContainsString( '@media print {', $h );
		$r = 'html.anpa-imprimir-procedemento';
		foreach ( array( '#wpadminbar', '#adminmenumain', '#wpfooter', '.anpa-docs > :not(.anpa-docs-content)', '.anpa-docs-content > :not(#colaboradores-procedemento)', '#colaboradores-procedemento .anpa-proc-accions', '#colaboradores-procedemento .anpa-proc-ir' ) as $sel ) {
			$this->assertStringContainsString( $r . ' ' . $sel, $h, $sel );
		}
		$this->assertStringContainsString( 'display: none !important;', $h );
		// The script: shows the button, marks the root, prints and unmarks. No markup built.
		$js = substr( $h, (int) strpos( $h, '<script>' ) );
		$this->assertStringContainsString( 'boton.hidden = false;', $js );
		$this->assertStringContainsString( 'raiz.classList.add(clase);', $js );
		$this->assertStringContainsString( 'window.print();', $js );
		$this->assertStringContainsString( 'window.addEventListener("afterprint"', $js );
		$this->assertStringContainsString( 'var clase = "anpa-imprimir-procedemento";', $js );
		foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval(' ) as $x ) {
			$this->assertStringNotContainsString( $x, $js, $x );
		}
		$this->assertSame( 'colaboradores-procedemento', ANPA_Socios_Colab_Procedemento::ID );
	}

	// ── Content ───────────────────────────────────────────────────────

	/**
	 * Every «name» the procedure cites is a label in the code (PHP or JS).
	 */
	public function test_every_name_cited_exists_in_the_code(): void {
		$h = html_entity_decode( strip_tags( $this->html( '' ) ), ENT_QUOTES, 'UTF-8' );
		preg_match_all( '/«([^«»]+)»/u', $h, $m );
		$nomes = array_unique( $m[1] );
		$this->assertGreaterThan( 60, count( $nomes ) );
		$fontes = $this->fontes();
		$fora   = array();
		// Names of pages or sections rather than labels: they must at least be cited so elsewhere in the code.
		$conceptos = array( 'Quero colaborar', 'Establecemento colaborador' );
		foreach ( $nomes as $n ) {
			if ( in_array( $n, $conceptos, true ) ) {
				if ( false === strpos( $fontes, '«' . $n . '»' ) ) {
					$fora[] = $n;
				}
				continue;
			}
			if ( false === strpos( $fontes, "'" . $n . "'" ) && false === strpos( $fontes, '"' . $n . '"' ) ) {
				$fora[] = $n;
			}
		}
		$this->assertSame( array(), $fora, 'cited but not found as a label in the code' );
	}

	public function test_tabs_and_screens_named_exist(): void {
		$h    = strip_tags( $this->html() );
		$tabs = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'pestanas_base' );
		foreach ( array( 'Resumo', 'Establecementos', 'Vantaxes', 'Difusión', 'Usos e consultas', 'Axustes' ) as $t ) {
			$this->assertStringContainsString( "__( '" . $t . "', 'anpa-socios' )", $tabs, $t );
		}
		$this->assertStringContainsString( "'etiqueta'  => __( 'Captación', 'anpa-socios' ),", $this->src( 'includes/class-anpa-socios-colab-captacion-admin.php' ) );
		$this->assertStringContainsString( "'etiqueta'  => __( 'Materiais', 'anpa-socios' ),", $this->src( 'includes/class-anpa-socios-colab-materiais.php' ) );
		foreach ( array( 'Captación → Contactos', 'Captación → Solicitudes', 'Axustes xerais → Asociación', 'Axustes xerais → Correos e avisos', 'Extraescolares → Curso e prazos', 'Colaboradores → Materiais', 'Colaboradores → Difusión' ) as $ruta ) {
			$this->assertStringContainsString( $ruta, $h, $ruta );
		}
		// Defaults stated in the text are the ones in the code.
		$this->assertSame( 24, ANPA_Socios_Colab::HORAS_APROBACION );
		$this->assertStringContainsString( '24 horas por defecto; con 0', $h );
		$this->assertStringContainsString( 'return 12;', $this->fn( 'includes/class-anpa-socios-colab-db.php', 'caixa_horas' ) );
		$this->assertStringContainsString( '(12 por defecto)', $h );
		$this->assertStringContainsString( 'return 24;', $this->fn( 'includes/class-anpa-socios-colab-db.php', 'consultas_meses' ) );
		$this->assertStringContainsString( "const MODO_DEFECTO = 'desactivada';", $this->src( 'includes/class-anpa-socios-colab-publicacion.php' ) );
		$this->assertStringContainsString( 'Vén «Desactivada»', $h );
		// 1.119.0: the welcome email is asked with a ticked box in the three ways
		// a shop is created (approval, contact and «Engadir comercio»).
		$this->assertStringContainsString( "if ( \$benvida ) {\n\t\t\t\$enviada = self::avisar_benvida( \$s );", $this->src( 'includes/class-anpa-socios-colab-captacion.php' ) );
		$this->assertStringContainsString( '<input type="checkbox" name="benvida" value="1" checked>', $this->src( 'includes/class-anpa-socios-colab-captacion-admin.php' ) );
		$this->assertStringContainsString( '$benvida = $id <= 0 ? self::benvida_alta( $r[\'datos\'] ) : array();', $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'handle_comercio' ), 'only for a new shop' );
		$this->assertStringContainsString( "empty( \$_POST['benvida'] )", $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'benvida_alta' ) );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion_Admin::casa_benvida()', $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'render_comercios' ) );
		$this->assertStringNotContainsString( 'Por esta vía non se envía correo de benvida', $h );
		$this->assertStringContainsString( 'coa mesma casa do correo de benvida, marcada', $h );
		// 1.120.0: 15 minutes to undo (the till takes them from the server); 6-digit code, 12-character card code.
		$this->assertStringContainsString( "'Se te equivocaches, podes desfacelo ata as %1\$s (%2\$d minutos).'", $this->fontes() );
		$this->assertSame( 15, ANPA_Socios_Colab::minutos_desfacer() );
		$this->assertStringContainsString( 'durante 15 minutos', $h );
		$this->assertStringContainsString( 'o código de 6 cifras', $h );
		$this->assertStringContainsString( "'Son 12 caracteres, debaixo do QR do carné.'", $this->fontes() );
	}

	public function test_escaped_and_no_fixed_email(): void {
		$h = ANPA_Socios_Colab_Procedemento::html( self::LIGAZONS, '<b>x</b>@example.org' );
		$this->assertStringNotContainsString( '<b>x</b>', $h );
		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;@example.org', $h );
		$this->assertStringContainsString( '(agora, xunta@example.org)', $this->html() );
		$this->assertStringNotContainsString( 'agora,', $this->html( '' ), 'no e-mail, no mention' );
		$f = $this->src( self::FICHEIRO );
		$this->assertSame( 0, preg_match( '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[a-z]{2,}/', $f ), 'no fixed e-mail in the source' );
		$this->assertStringContainsString( '(string) ANPA_Socios_Config::contact_email()', $this->fn( self::FICHEIRO, 'render' ) );
		// Every text goes through esc_html(): no raw __() is concatenated into the output.
		$this->assertSame( 0, preg_match( "/\\\$out \.= __\(/", $f ) );
	}
}
