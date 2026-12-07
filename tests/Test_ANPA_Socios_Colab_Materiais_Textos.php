<?php
/**
 * 1.118.0: the printable materials of the collaborators network — the
 * recruiting poster, the counter sheet and the image for networks in the
 * «Materiais» tab, and every text of every piece (the badge too) editable
 * in Axustes («Textos dos materiais»): one catalogue, one option with only
 * the changed texts, the contact data always from the settings, the
 * escaping, the engine that fits every text and the backup.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-materiais.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-backup.php';

final class Test_ANPA_Socios_Colab_Materiais_Textos extends TestCase {

	const MATERIAIS = 'includes/class-anpa-socios-colab-materiais.php';
	const MOTOR     = 'assets/js/colab-distintivo.js';
	const BACKUP    = 'includes/class-anpa-socios-backup.php';

	/** The keys of the catalogue, in the order of the form. */
	const CLAVES = array(
		'distintivo_titular',
		'distintivo_vantaxes',
		'distintivo_carne',
		'distintivo_consulta',
		'captacion_rede',
		'captacion_titular',
		'cartel_subtitulo',
		'cartel_etiqueta_1',
		'cartel_etiqueta_2',
		'cartel_etiqueta_3',
		'cartel_chamada',
		'cartel_escanea',
		'cartel_condicions',
		'redes_subtitulo',
		'mostrador_titulo',
		'mostrador_paso_1_titulo',
		'mostrador_paso_1_texto',
		'mostrador_paso_2_titulo',
		'mostrador_paso_2_texto',
		'mostrador_paso_3_titulo',
		'mostrador_paso_3_texto',
		'mostrador_nota_1',
		'mostrador_nota_2',
		'mostrador_nota_3',
		'mostrador_nota_4',
		'mostrador_dubidas',
	);

	protected function tearDown(): void {
		global $wp_options;
		unset( $wp_options[ ANPA_Socios_Colab_Materiais::OPT_TEXTOS ] );
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $rel, string $name ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	private function backup( string $name, ...$args ) {
		$m = ( new ReflectionClass( ANPA_Socios_Backup::class ) )->getMethod( $name );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invoke( null, ...$args );
	}

	/** A configuration of the pieces with fixed data. */
	private function pezas( array $valores = array(), string $contexto = 'admin', string $correo = 'xunta@anpa-exemplo.gal' ): array {
		$imx = array();
		foreach ( ANPA_Socios_Colab_Materiais::IMAXES as $k => $f ) {
			$imx[ $k ] = 'https://anpa-exemplo.gal/wp-content/plugins/anpa-socios/assets/img/colab/materiais/' . $f;
		}

		return ANPA_Socios_Colab_Materiais::config_pezas( 'ANPA Proba', 'https://anpa-exemplo.gal/logo.png', 'https://anpa-exemplo.gal/quero-colaborar/', 'anpa-exemplo.gal', $correo, $imx, ANPA_Socios_Colab_Materiais::valores( $valores ), $contexto );
	}

	// ── The catalogue ─────────────────────────────────────────────────

	public function test_catalogue_defines_every_text_once(): void {
		$c = ANPA_Socios_Colab_Materiais::catalogo();
		$this->assertSame( self::CLAVES, array_keys( $c ) );
		$pezas = ANPA_Socios_Colab_Materiais::pezas();
		$this->assertSame( array( 'distintivo', 'captacion', 'mostrador' ), array_keys( $pezas ) );
		$etiquetas = array();
		foreach ( $c as $k => $d ) {
			$this->assertSame( array( 'peza', 'etiqueta', 'defecto', 'max', 'linhas' ), array_keys( $d ), $k );
			$this->assertArrayHasKey( $d['peza'], $pezas, $k );
			$prefixos = 'captacion' === $d['peza'] ? '(captacion|cartel|redes)' : $d['peza'];
			$this->assertMatchesRegularExpression( '/^' . $prefixos . '_[a-z0-9_]+$/', $k, $k . ': the key says its piece' );
			$this->assertNotSame( '', trim( $d['etiqueta'] ), $k );
			$this->assertNotSame( '', trim( $d['defecto'] ), $k );
			$this->assertGreaterThanOrEqual( 20, $d['max'], $k );
			$this->assertLessThanOrEqual( 160, $d['max'], $k );
			$this->assertGreaterThanOrEqual( mb_strlen( $d['defecto'] ), $d['max'], $k . ': the factory text fits its own limit' );
			$this->assertContains( $d['linhas'], array( 1, 2, 3 ), $k );
			$etiquetas[ $d['peza'] . '|' . $d['etiqueta'] ] = true;
		}
		$this->assertCount( count( $c ), $etiquetas, 'no two fields with the same label in a group' );
	}

	public function test_factory_texts_are_the_design_ones(): void {
		$v = ANPA_Socios_Colab_Materiais::valores( array() );
		$esperado = array(
			'distintivo_titular'      => 'Establecemento colaborador',
			'distintivo_vantaxes'     => 'Vantaxes para as familias socias da ANPA',
			'distintivo_carne'        => 'Amosa o teu carné de socio/a',
			'distintivo_consulta'     => 'Consulta aquí as vantaxes',
			'captacion_rede'          => 'Rede de colaboradores',
			'captacion_titular'       => 'Tes un negocio na contorna?',
			'cartel_subtitulo'        => 'Faite establecemento colaborador da ANPA e chega ás familias do cole',
			'cartel_etiqueta_1'       => 'Adhesión gratuíta',
			'cartel_etiqueta_2'       => 'Ti decides a vantaxe',
			'cartel_etiqueta_3'       => 'Saes na web da ANPA',
			'cartel_chamada'          => 'Quero colaborar',
			'cartel_escanea'          => 'Escanea o código ou escríbenos',
			'cartel_condicions'       => 'Sen cotas, comisións, doazóns nin achegas. Podes darte de baixa cando queiras.',
			'redes_subtitulo'         => 'Faite establecemento colaborador da ANPA: é gratis',
			'mostrador_titulo'        => 'Como comprobar o carné',
			'mostrador_paso_1_titulo' => 'Pide o carné de socio/a',
			'mostrador_paso_1_texto'  => 'A familia ensínao no móbil ou impreso.',
			'mostrador_paso_2_titulo' => 'Escanea o código QR',
			'mostrador_paso_2_texto'  => 'Coa cámara do teu móbil. Non hai que instalar nada.',
			'mostrador_paso_3_titulo' => 'Aplica a vantaxe',
			'mostrador_paso_3_texto'  => 'Só se na pantalla sae «Familia socia válida».',
			'mostrador_nota_1'        => 'Non verás nomes nin datos da familia: é así a propósito.',
			'mostrador_nota_2'        => 'Se o carné non é válido, non apliques a vantaxe. A familia pode abrir o seu carné actual na área de socios.',
			'mostrador_nota_3'        => 'Se a túa vantaxe ten límite de usos, abre antes a caixa co teu QR privado e preme «Aplicar».',
			'mostrador_nota_4'        => 'Para cambiar a vantaxe ou os teus datos, entra no teu panel co teu correo.',
			'mostrador_dubidas'       => 'Dúbidas:',
		);
		$this->assertSame( $esperado, $v );
		$this->assertSame( $v, ANPA_Socios_Colab_Materiais::valores(), 'without the option: the factory texts' );
	}

	public function test_factory_texts_reuse_the_plugin_strings(): void {
		$c = $this->fn( self::MATERIAIS, 'catalogo' );
		// The same translatable strings the plugin already has elsewhere.
		$usos = array(
			"__( 'Rede de colaboradores', 'anpa-socios' )" => 'includes/class-anpa-socios-colab-admin.php',
			"__( 'Quero colaborar', 'anpa-socios' )"       => 'includes/class-anpa-socios-colab-page.php',
			"__( 'Familia socia válida', 'anpa-socios' )"  => 'assets/js/colab-caixa.js',
			"__( 'Aplicar', 'anpa-socios' )"               => 'assets/js/colab-caixa.js',
			"__( 'Establecemento colaborador', 'anpa-socios' )" => 'includes/class-anpa-socios-colab-materiais.php',
		);
		foreach ( $usos as $cadea => $ficheiro ) {
			$this->assertStringContainsString( $cadea, $c, $cadea );
			$this->assertStringContainsString( str_replace( '__( ', '', rtrim( $cadea, ' )' ) ), $this->src( $ficheiro ), $cadea . ' exists in ' . $ficheiro );
		}
		// The badge texts are no longer written twice.
		$t = $this->fn( self::MATERIAIS, 'textos' );
		$this->assertStringNotContainsString( "__( 'Establecemento colaborador', 'anpa-socios' )", $t );
		$this->assertStringContainsString( "'titular'         => (string) ( \$v['distintivo_titular'] ?? '' ),", $t );
	}

	public function test_no_contact_data_inside_the_texts(): void {
		foreach ( ANPA_Socios_Colab_Materiais::catalogo() as $k => $d ) {
			$this->assertStringNotContainsString( '@', $d['defecto'], $k );
			$this->assertDoesNotMatchRegularExpression( '#https?://|www\.|\.(es|gal|org|com)\b#i', $d['defecto'], $k );
			$this->assertStringNotContainsString( '%', $d['defecto'], $k . ': no placeholder left' );
		}
		foreach ( array( 'correo', 'email', 'asociacion', 'nome', 'logo', 'web', 'dominio', 'url' ) as $x ) {
			$this->assertArrayNotHasKey( $x, ANPA_Socios_Colab_Materiais::catalogo() );
		}
	}

	// ── Saving and cleaning ───────────────────────────────────────────

	public function test_plain_text_is_cleaned_and_cut(): void {
		$this->assertSame( 'Ola mundo', ANPA_Socios_Colab_Materiais::limpar_texto( "  <b>Ola</b>\n\t mundo  ", 40 ) );
		$this->assertSame( 'a b', ANPA_Socios_Colab_Materiais::limpar_texto( "a\x00\x07b", 40 ) );
		$this->assertSame( '', ANPA_Socios_Colab_Materiais::limpar_texto( array( 'x' ), 40 ) );
		$this->assertSame( '', ANPA_Socios_Colab_Materiais::limpar_texto( null, 40 ) );
		$this->assertStringNotContainsString( '<', ANPA_Socios_Colab_Materiais::limpar_texto( '<script>alert(1)</script>', 40 ) );
		$this->assertStringNotContainsString( '<', ANPA_Socios_Colab_Materiais::limpar_texto( '<img src=x onerror=alert(1)>Texto', 40 ) );
		$this->assertSame( 10, mb_strlen( ANPA_Socios_Colab_Materiais::limpar_texto( str_repeat( 'á', 30 ), 10 ) ) );
		$this->assertSame( 'Dúbidas: «ben» & ti', ANPA_Socios_Colab_Materiais::limpar_texto( 'Dúbidas: «ben» & ti', 40 ), 'plain characters stay as they are (escaped only when printed)' );
	}

	public function test_only_changed_known_texts_are_kept(): void {
		$c   = ANPA_Socios_Colab_Materiais::catalogo();
		$out = ANPA_Socios_Colab_Materiais::limpar_envio(
			array(
				'captacion_titular'  => ' Tes unha tenda? ',
				'cartel_chamada'     => $c['cartel_chamada']['defecto'],
				'cartel_escanea'     => '   ',
				'mostrador_dubidas'  => array( 'x' ),
				'correo'             => 'outro@exemplo.gal',
				'distintivo_titular' => str_repeat( 'Moi longo ', 20 ),
				'mostrador_nota_1'   => "<em>Nota</em>\ncon salto",
			)
		);
		$this->assertSame( array( 'distintivo_titular', 'captacion_titular', 'mostrador_nota_1' ), array_keys( $out ), 'catalogue order; unknown, empty, array and factory values dropped' );
		$this->assertSame( 'Tes unha tenda?', $out['captacion_titular'] );
		$this->assertSame( 'Nota con salto', $out['mostrador_nota_1'] );
		$this->assertLessThanOrEqual( $c['distintivo_titular']['max'], mb_strlen( $out['distintivo_titular'] ) );
		$this->assertSame( array(), ANPA_Socios_Colab_Materiais::limpar_envio( 'texto' ) );
		$this->assertSame( array(), ANPA_Socios_Colab_Materiais::limpar_envio( null ) );
		// Every field is cut at its own limit.
		$todo = array();
		foreach ( $c as $k => $d ) {
			$todo[ $k ] = str_repeat( 'x', $d['max'] + 50 );
		}
		foreach ( ANPA_Socios_Colab_Materiais::limpar_envio( $todo ) as $k => $t ) {
			$this->assertSame( $c[ $k ]['max'], mb_strlen( $t ), $k );
		}
	}

	public function test_stored_texts_are_read_back_cleaned(): void {
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_Materiais::OPT_TEXTOS ] = array(
			'cartel_chamada'  => 'Únete á Rede',
			'redes_subtitulo' => '<b>É gratis</b>',
			'inventado'       => 'x',
			'mostrador_titulo' => '',
		);
		$this->assertSame( array( 'cartel_chamada' => 'Únete á Rede', 'redes_subtitulo' => 'É gratis' ), ANPA_Socios_Colab_Materiais::textos_gardados() );
		$v = ANPA_Socios_Colab_Materiais::valores();
		$this->assertSame( 'Únete á Rede', $v['cartel_chamada'] );
		$this->assertSame( 'Como comprobar o carné', $v['mostrador_titulo'], 'an empty one is the factory text' );
		$this->assertSame( self::CLAVES, array_keys( $v ) );
		$wp_options[ ANPA_Socios_Colab_Materiais::OPT_TEXTOS ] = 'non é un array';
		$this->assertSame( array(), ANPA_Socios_Colab_Materiais::textos_gardados() );
	}

	public function test_the_badge_uses_the_edited_texts_in_the_tab_and_the_panel(): void {
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_Materiais::OPT_TEXTOS ] = array( 'distintivo_titular' => 'Comercio amigo', 'distintivo_consulta' => 'Mira as vantaxes' );
		foreach ( array( 'admin', 'panel' ) as $ctx ) {
			$c = ANPA_Socios_Colab_Materiais::config( 'ANPA', '', 'https://e.gal/v/', 'e.gal', $ctx );
			$this->assertSame( 'Comercio amigo', $c['textos']['titular'], $ctx );
			$this->assertSame( 'Mira as vantaxes', $c['textos']['consulta'], $ctx );
			$this->assertSame( 'Amosa o teu carné de socio/a', $c['textos']['carne'], $ctx );
		}
		$this->assertSame( 'Outro', ANPA_Socios_Colab_Materiais::textos( 'admin', array( 'distintivo_titular' => 'Outro' ) )['titular'] );
	}

	public function test_saving_checks_capability_nonce_and_module(): void {
		$r = $this->fn( self::MATERIAIS, 'register' );
		$this->assertStringContainsString( "add_action( 'admin_post_' . self::ACCION_TEXTOS, array( __CLASS__, 'handle_textos' ) );", $r );
		$this->assertStringContainsString( "add_filter( 'anpa_colab_admin_avisos', array( __CLASS__, 'avisos' ) );", $r );
		$this->assertSame( 'anpa_colab_textos_materiais', ANPA_Socios_Colab_Materiais::ACCION_TEXTOS );
		$this->assertSame( 'anpa_colab_materiais_textos', ANPA_Socios_Colab_Materiais::OPT_TEXTOS );
		$h = $this->fn( self::MATERIAIS, 'handle_textos' );
		$gardia = strpos( $h, 'self::gardia( self::ACCION_TEXTOS );' );
		$this->assertSame( 0, strpos( substr( $h, strpos( $h, '{' ) + 1 ), "\n\t\tself::gardia(" ), 'the gate comes first' );
		$this->assertLessThan( strpos( $h, 'update_option(' ), $gardia );
		$this->assertStringContainsString( 'update_option( self::OPT_TEXTOS, self::limpar_envio( (array) $in ), false );', $h, 'one option, cleaned, no autoload' );
		$this->assertStringContainsString( 'wp_unslash( $_POST[\'textos\'] )', $h );
		$this->assertStringContainsString( "add_query_arg( 'colab_msg', self::AVISO_TEXTOS, ANPA_Socios_Colab_Admin::url( 'axustes' ) ) . '#' . self::ANCORA_TEXTOS", $h );
		$this->assertStringContainsString( 'write_audit_actor(', $h );
		$g = $this->fn( self::MATERIAIS, 'gardia' );
		$this->assertLessThan( strpos( $g, 'check_admin_referer( $accion );' ), strpos( $g, 'current_user_can( self::CAP )' ) );
		$this->assertLessThan( strpos( $g, 'ANPA_Socios_Colab_Admin::rexeitar_se_apagado( $accion );' ), strpos( $g, 'check_admin_referer( $accion );' ) );
		$this->assertFalse( ANPA_Socios_Colab::accion_permitida( ANPA_Socios_Colab_Materiais::ACCION_TEXTOS, false ), 'nothing is saved while the module is off' );
		$this->assertSame( array( 'x' => array( 'a', 'b' ), 'materiais_textos' => array( 'success', 'Textos dos materiais gardados.' ) ), ANPA_Socios_Colab_Materiais::avisos( array( 'x' => array( 'a', 'b' ) ) ) );
	}

	public function test_the_block_in_axustes(): void {
		$a = $this->fn( 'includes/class-anpa-socios-colab-admin.php', 'render_vista_axustes' );
		$p = strpos( $a, 'ANPA_Socios_Colab_Materiais::render_textos( $post );' );
		$this->assertNotFalse( $p );
		$this->assertGreaterThan( strpos( $a, 'if ( ! $activo ) {' ), $p, 'only while the module is on (like the tab)' );
		$r = $this->fn( self::MATERIAIS, 'render_textos' );
		$this->assertStringContainsString( "if ( ! current_user_can( self::CAP ) ) {\n\t\t\treturn;", $r );
		$this->assertStringContainsString( 'wp_nonce_field( self::ACCION_TEXTOS );', $r );
		$this->assertStringContainsString( "name=\"action\" value=\"' . esc_attr( self::ACCION_TEXTOS ) . '\"", $r );
		// 1.136.0: the h2 and its anchor id come from the shared card (card_open).
		$this->assertStringContainsString( "ANPA_Socios_Colab_Admin::card_open( __( 'Textos dos materiais', 'anpa-socios' ), self::ANCORA_TEXTOS );", $r );
		// Every value escaped where it is printed; the factory text as help and placeholder.
		$this->assertStringContainsString( "placeholder=\"' . esc_attr( \$d['defecto'] ) . '\"", $r );
		$this->assertStringContainsString( "maxlength=\"' . (int) \$d['max'] . '\"", $r );
		$this->assertStringContainsString( "value=\"' . esc_attr( \$valor ) . '\"", $r );
		$this->assertStringContainsString( 'esc_textarea( $valor )', $r );
		$this->assertStringContainsString( "esc_html( \$d['etiqueta'] )", $r );
		$this->assertStringContainsString( "sprintf( __( 'De fábrica: «%1\$s». Ata %2\$d caracteres.', 'anpa-socios' ), \$d['defecto'], (int) \$d['max'] )", $r );
		$this->assertStringContainsString( 'foreach ( self::pezas() as $peza => $titulo ) {', $r, 'grouped by piece' );
		// The tab links to it.
		$t = $this->fn( self::MATERIAIS, 'render_pestana' );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Admin::url( 'axustes' ) . '#' . self::ANCORA_TEXTOS", $t );
		$this->assertStringContainsString( "esc_html__( 'Cambiar os textos', 'anpa-socios' )", $t );
	}

	// ── The contact data come from the settings ───────────────────────

	public function test_contact_data_come_from_the_settings(): void {
		$a = $this->fn( self::MATERIAIS, 'config_pezas_actual' );
		foreach ( array(
			'ANPA_Socios_Config::association_name()',
			'ANPA_Socios_Colab_Service::logo_carne_url()',
			'self::url_cartel( ANPA_Socios_Colab_Page::url_adhesion(), ANPA_Socios_Colab_Page::url_directorio() )',
			"self::dominio( home_url( '/' ) )",
			'ANPA_Socios_Config::contact_email()',
			'self::imaxes_url()',
			'self::valores()',
		) as $s ) {
			$this->assertStringContainsString( $s, $a, $s );
		}
		// No new setting for any of them.
		$m = $this->src( self::MATERIAIS );
		$this->assertSame( 2, preg_match_all( "/const OPT_[A-Z_]+\s*=/", $m ), 'two options: the texts and (1.124.0) the colours and images' );
		$this->assertStringNotContainsString( 'get_option( ANPA_Socios_Config', $m );

		// A stored text named like a contact field changes nothing.
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_Materiais::OPT_TEXTOS ] = array( 'correo' => 'falso@exemplo.gal', 'dominio' => 'falso.gal', 'asociacion' => 'Outra' );
		$c = $this->pezas( ANPA_Socios_Colab_Materiais::textos_gardados() );
		$this->assertSame( 'xunta@anpa-exemplo.gal', $c['correo'] );
		$this->assertSame( 'anpa-exemplo.gal', $c['dominio'] );
		$this->assertSame( 'ANPA Proba', $c['asociacion'] );
		$this->assertArrayNotHasKey( 'correo', $c['textos'] );
		$this->assertSame( '', $this->pezas( array(), 'admin', 'non é un correo' )['correo'] );
		$this->assertSame( '', $this->pezas( array(), 'admin', '' )['correo'] );
	}

	public function test_poster_address_and_the_printed_address(): void {
		$this->assertSame( 'https://a.gal/quero/', ANPA_Socios_Colab_Materiais::url_cartel( 'https://a.gal/quero/', 'https://a.gal/dir/' ) );
		$this->assertSame( 'https://a.gal/dir/', ANPA_Socios_Colab_Materiais::url_cartel( '', 'https://a.gal/dir/' ), 'without «Quero colaborar», the directory' );
		$this->assertSame( '', ANPA_Socios_Colab_Materiais::url_cartel( 'javascript:x', '' ) );
		$this->assertSame( 'anpaventin.es/colaboradores', ANPA_Socios_Colab_Materiais::enderezo_curto( 'https://AnpaVentin.es/colaboradores/' ) );
		$this->assertSame( 'a.gal/quero/colaborar', ANPA_Socios_Colab_Materiais::enderezo_curto( 'https://a.gal/quero/colaborar/?x=1' ) );
		$this->assertSame( 'a.gal', ANPA_Socios_Colab_Materiais::enderezo_curto( 'https://a.gal/' ) );
		$this->assertSame( 'a.gal', ANPA_Socios_Colab_Materiais::enderezo_curto( 'https://a.gal/<b>"' ), 'an odd path: only the host' );
		$this->assertSame( '', ANPA_Socios_Colab_Materiais::enderezo_curto( '/so-ruta' ) );
	}

	// ── The configuration of the pieces ───────────────────────────────

	public function test_formats_and_sizes(): void {
		$f = ANPA_Socios_Colab_Materiais::FORMATOS_PEZAS;
		$this->assertSame( array( 'cartel_a4', 'cartel_a3', 'mostrador', 'redes' ), array_keys( $f ) );
		$this->assertSame( array( 210, 297, 2480, 3508, 300 ), array_values( $f['cartel_a4'] ) );
		$this->assertSame( array( 297, 420, 2923, 4134, 250 ), array_values( $f['cartel_a3'] ) );
		$this->assertSame( array( 105, 148, 1240, 1748, 300 ), array_values( $f['mostrador'] ) );
		$this->assertSame( array( 'ancho_px' => 1080, 'alto_px' => 1350 ), $f['redes'] );
		foreach ( array( 'cartel_a4', 'cartel_a3', 'mostrador' ) as $k ) {
			$this->assertSame( (int) round( $f[ $k ]['ancho_mm'] * $f[ $k ]['ppp'] / 25.4 ), $f[ $k ]['ancho_px'], $k );
			$this->assertSame( (int) round( $f[ $k ]['alto_mm'] * $f[ $k ]['ppp'] / 25.4 ), $f[ $k ]['alto_px'], $k );
			$this->assertLessThan( 16777216, $f[ $k ]['ancho_px'] * $f[ $k ]['alto_px'], $k . ': under the smallest canvas limit (16.7 Mpx)' );
		}
		$this->assertEqualsWithDelta( 297 / 210, 420 / 297, 0.001, 'A3 is A4 scaled: one drawing for both' );
		foreach ( ANPA_Socios_Colab_Materiais::IMAXES as $k => $file ) {
			$this->assertFileExists( dirname( __DIR__ ) . '/assets/img/colab/materiais/' . $file, $k );
		}
		$this->assertSame( array( 1024, 1536 ), array_slice( (array) getimagesize( dirname( __DIR__ ) . '/assets/img/colab/materiais/cartel.png' ), 0, 2 ), 'the poster illustration is 2:3' );
	}

	public function test_config_of_the_pieces(): void {
		$c = $this->pezas( array( 'cartel_chamada' => 'Únete' ) );
		$this->assertSame( array( 'asociacion', 'logo', 'url', 'enderezo', 'dominio', 'correo', 'imaxes', 'formatos', 'boton', 'aviso', 'textos', 'cores', 'imaxes_propias' ), array_keys( $c ) );
		$this->assertSame( 'https://anpa-exemplo.gal/quero-colaborar/', $c['url'] );
		$this->assertSame( 'anpa-exemplo.gal/quero-colaborar', $c['enderezo'] );
		$this->assertSame( ANPA_Socios_Colab_Materiais::FORMATOS_PEZAS, $c['formatos'] );
		$this->assertSame( array_keys( ANPA_Socios_Colab_Materiais::IMAXES ), array_keys( $c['imaxes'] ) );
		$this->assertSame( 'Únete', $c['textos']['cartel_chamada'] );
		foreach ( self::CLAVES as $k ) {
			$this->assertArrayHasKey( $k, $c['textos'] );
		}
		foreach ( array( 'png', 'svg', 'imprimir', 'preparando', 'formato_cartel_a4', 'formato_cartel_a3', 'formato_mostrador', 'formato_redes', 'vista_cartel', 'vista_mostrador', 'vista_redes', 'titulo_impresion_cartel', 'titulo_impresion_mostrador', 'sen_logo', 'sen_imaxe', 'erro_qr', 'erro_png', 'erro_imprimir' ) as $k ) {
			$this->assertNotSame( '', (string) ( $c['textos'][ $k ] ?? '' ), $k );
		}
		$this->assertSame( 'button', $c['boton'] );

		// The shop panel only gets the counter sheet.
		$p = $this->pezas( array(), 'panel' );
		$this->assertSame( '', $p['url'] );
		$this->assertSame( array( 'mostrador' ), array_keys( $p['formatos'] ) );
		$this->assertSame( array( 'icona_carne', 'icona_escanear', 'icona_desconto' ), array_keys( $p['imaxes'] ) );
		foreach ( array_keys( $p['textos'] ) as $k ) {
			$this->assertDoesNotMatchRegularExpression( '/^(distintivo|cartel|redes)_/', $k );
		}
		$this->assertArrayHasKey( 'captacion_rede', $p['textos'], 'the line of its header' );
		$this->assertSame( 'anpa-colab-boton anpa-colab-boton--secundario', $p['boton'] );
		$this->assertStringNotContainsString( 'Axustes', $p['textos']['sen_logo'], 'a shop cannot change the logo' );
		$this->assertNotSame( '', $p['textos']['bloque_axuda'] );

		// Unsafe addresses never reach the page.
		$mal = ANPA_Socios_Colab_Materiais::config_pezas( 'A', 'javascript:alert(1)', 'data:text/html,x', 'x', 'a@b.gal', array( 'cartel' => 'javascript:x' ), array() );
		$this->assertSame( '', $mal['logo'] );
		$this->assertSame( '', $mal['url'] );
		$this->assertSame( '', $mal['imaxes']['cartel'] );
		$this->assertSame( '', $mal['imaxes']['redes'] );
		$this->assertSame( 'Rede de colaboradores', $mal['textos']['captacion_rede'], 'a missing text is the factory one' );

		$actual = $this->fn( self::MATERIAIS, 'config_actual' );
		$this->assertStringContainsString( "\$config['mostrador'] = self::config_pezas_actual( 'panel' );", $actual );
		$this->assertStringContainsString( "plugins_url( 'assets/img/colab/materiais/' . \$f, ANPA_SOCIOS_PLUGIN_FILE )", $this->fn( self::MATERIAIS, 'imaxes_url' ) );
	}

	public function test_the_pieces_in_the_tab(): void {
		$r = $this->fn( self::MATERIAIS, 'render_pestana' );
		$this->assertStringContainsString( 'self::render_pezas( $url_adh, $url_dir );', $r );
		$this->assertLessThan( strpos( $r, "card_open( __( 'Só os códigos QR', 'anpa-socios' ) )" ), strpos( $r, 'self::render_pezas(' ), 'under the badge, above the bare QR codes' );
		$p = $this->fn( self::MATERIAIS, 'render_pezas' );
		foreach ( array( "\$host( 'cartel', \$pezas );", "\$host( 'mostrador', \$pezas );", "\$host( 'redes', \$pezas );" ) as $s ) {
			$this->assertStringContainsString( $s, $p, $s );
		}
		$this->assertSame( 2, substr_count( $p, "if ( '' === \$pezas['url'] ) {\n\t\t\tself::aviso_falta( ANPA_Socios_Colab_Page::SC_ADHESION, \$falta );" ), 'a notice instead of the buttons without a page' );
		$this->assertStringContainsString( "data-anpa-distintivo=\"peza\" data-peza=\"' . esc_attr( \$peza ) . '\" data-config=\"' . self::atributo( \$pezas ) . '\"", $p );
		$this->assertStringContainsString( "self::config_pezas_actual( 'admin' )", $p );
	}

	// ── Escaping ──────────────────────────────────────────────────────

	public function test_config_attribute_of_the_pieces_is_escaped(): void {
		$c = $this->pezas( array( 'cartel_chamada' => '"><script>alert(1)</script>&\'' ) );
		$c['asociacion'] = '"><svg onload=alert(1)>&amp;\'';
		$a = ANPA_Socios_Colab_Materiais::atributo( $c );
		foreach ( array( '<', '>', '"', "'" ) as $x ) {
			$this->assertStringNotContainsString( $x, $a, $x );
		}
		$this->assertSame( $c, json_decode( html_entity_decode( $a, ENT_QUOTES, 'UTF-8' ), true ) );
		$this->assertStringNotContainsString( '<script', ANPA_Socios_Colab_Materiais::limpar_envio( array( 'cartel_chamada' => '<script>x</script>Ola' ) )['cartel_chamada'] );
	}

	public function test_engine_escapes_and_has_no_fixed_texts(): void {
		$js = $this->src( self::MOTOR );
		foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'eval(', 'new Function' ) as $mal ) {
			$this->assertStringNotContainsString( $mal, $js, $mal );
		}
		// The texts of the materials are never written in the engine.
		foreach ( ANPA_Socios_Colab_Materiais::catalogo() as $k => $d ) {
			$this->assertStringNotContainsString( "'" . $d['defecto'] . "'", $js, $k );
		}
		foreach ( array( "'Descargar PNG'", "'Dúbidas:'", "'Quero colaborar'", 'anpaventin', 'xunta.directiva' ) as $t ) {
			$this->assertStringNotContainsString( $t, $js, $t );
		}
		// Every drawn text and every embedded image go through escXml().
		$this->assertStringContainsString( "'\">' + escXml(l) + '</text>'", $this->fn( self::MOTOR, 'linhasTexto' ) );
		$i = $this->fn( self::MOTOR, 'ilustracion' );
		$this->assertStringContainsString( 'if (!img || !DATA_LOGO.test(img.src)) { return \'\'; }', $i, 'only image data URIs' );
		$this->assertStringContainsString( 'var href = escXml(img.src);', $i );
		$this->assertStringContainsString( "linhasTexto({ linhas: [String(i + 1)], tam: nd * 0.62 }", $this->fn( self::MOTOR, 'debuxoMostrador' ) );
		// Only the three pieces; a key from the page never reaches the prototype.
		$this->assertStringContainsString( 'Object.prototype.hasOwnProperty.call(PEZAS, String(tipo))', $this->fn( self::MOTOR, 'definicion' ) );
		$this->assertStringContainsString( "} else if (tipo === 'peza') {\n\t\t\t\tmontarPeza(nodo, cfg, nodo.getAttribute('data-peza'));", $this->fn( self::MOTOR, 'iniciar' ) );
	}

	// ── The engine fits every text ────────────────────────────────────

	public function test_every_text_place_is_fitted(): void {
		$js = $this->src( self::MOTOR );
		$ax = $this->fn( self::MOTOR, 'axustar' );
		// Smaller before cut: a size is kept only when it fits and cuts no more texts than the smallest one.
		$this->assertStringContainsString( 'if (r.cabe && cortes <= cortesMin) { return r.svg; }', $ax );
		$this->assertStringContainsString( 'if (cortado) { cortes += 1; }', $this->fn( self::MOTOR, 'partir' ) );
		$this->assertStringContainsString( "bU = partir(String(cfg.dominio || ''), max - 68,", $this->fn( self::MOTOR, 'debuxoRedes' ), 'an address too long for the pill gives way to the website, never cut' );
		$this->assertStringContainsString( 'return Math.max(min, v * s);', $this->fn( self::MOTOR, 'mx' ), 'never below the readable minimum' );
		$this->assertStringContainsString( "return s.replace(/\\s+$/, '') + '…';", $this->fn( self::MOTOR, 'recortar' ), 'the last resort: «…»' );
		// Each piece says whether everything stayed inside its area.
		$this->assertStringContainsString( 'return { svg: o, cabe: y <= 100 && hF <= H - pe - 5 };', $this->fn( self::MOTOR, 'debuxoCartel' ), 'above the houses; the band texts inside the band' );
		$this->assertStringContainsString( 'return { svg: o, cabe: y <= 640 };', $this->fn( self::MOTOR, 'debuxoRedes' ) );
		$this->assertStringContainsString( 'return { svg: o, cabe: y <= pe - 1 && hCab <= altoCab - 2 };', $this->fn( self::MOTOR, 'debuxoMostrador' ) );
		// The QR is never under a text: the band texts start right of it.
		$this->assertStringContainsString( 'var x0 = 14 + lado + 8;', $this->fn( self::MOTOR, 'debuxoCartel' ) );
		// Every text place is limited in lines (catalogue: linhas).
		$c = ANPA_Socios_Colab_Materiais::catalogo();
		foreach ( array(
			'captacion_titular' => "partir(texto(cfg, 'captacion_titular'), max, mx(16, 10, s), 10, 2, 700, SERIF)",
			'cartel_subtitulo'  => "partir(texto(cfg, 'cartel_subtitulo'), max, mx(6.3, 5, s), 5, 3, 600)",
			'cartel_chamada'    => "partir(texto(cfg, 'cartel_chamada'), w, mx(9.5, 7, s), 7, 1, 800)",
			'cartel_condicions' => "partir(texto(cfg, 'cartel_condicions'), w, mx(3.7, 3, s), 3, 2, 400)",
			'redes_subtitulo'   => "partir(texto(cfg, 'redes_subtitulo'), max, mx(38, 28, s), 28, 3, 600)",
		) as $k => $s ) {
			$this->assertStringContainsString( $s, $js, $k );
			$this->assertSame( 1, preg_match( '/, (\d), \d+(, SERIF)?\)$/', $s, $mm ), $k );
			$this->assertSame( $c[ $k ]['linhas'], (int) $mm[1], $k . ': same lines as the catalogue' );
		}
	}

	/** 1.120.1: the poster and the image for networks start at the top left, as the campaign design. */
	public function test_poster_and_network_header_from_the_left(): void {
		$f = $this->fn( self::MOTOR, 'cabeceiraFila' );
		$this->assertStringContainsString( 'logoSvg(logo, esq + r, cy, r, ids.logo)', $f, 'the logo at the top left' );
		$this->assertStringContainsString( "linhasDende(bN, dir, top + hR, COR.verdeEscuro, 700, 'end', 1.25)", $f, 'the names right aligned on the same row' );
		$this->assertStringContainsString( "'<line x1=\"' + n(esq) + '\" y1=\"' + n(y) + '\" x2=\"' + n(dir) + '\"", $f, 'a thin rule under them' );
		$c = $this->fn( self::MOTOR, 'debuxoCartel' );
		$this->assertStringContainsString( "var esq = 14;
		var dir = W - 14;", $c, '14 mm margins' );
		$this->assertStringContainsString( "], esq, cab.abaixo + 8 * g, 'start');", $c, 'title and subtitle left aligned' );
		$this->assertStringContainsString( "[bT, COR.verde, 700, 1.08, 0, halo + FONTE_SERIF],", $c, 'serif title' );
		$this->assertStringContainsString( 'filaPilulas(etiquetas, esq,', $c );
		$this->assertStringContainsString( "o += '<rect x=\"0\" y=\"' + pe + '\" width=\"' + W + '\" height=\"' + (H - pe) + '\" fill=\"' + COR.verde + '\"/>';", $c, 'the green band stays' );
		$r = $this->fn( self::MOTOR, 'debuxoRedes' );
		$this->assertStringContainsString( "var esq = 64;
		var dir = W - 64;", $r, '64 px margins' );
		$this->assertStringContainsString( "], esq, cab.abaixo + 48 * g, 'start');", $r );
		$this->assertStringContainsString( "[bT, COR.verde, 700, 1.06, 0, FONTE_SERIF],", $r );
		$this->assertStringContainsString( 'caixaTexto(bU, esq, y, wU, hU, COR.verde, COR.branco, 700)', $r, 'the address pill from the left' );
		$this->assertStringContainsString( 'var x = esq;', $this->fn( self::MOTOR, 'filaPilulas' ) );
		$this->assertStringNotContainsString( 'cabeceiraDereita', $this->src( self::MOTOR ) );
	}

	public function test_png_sizes_print_and_the_shop_panel(): void {
		$m = $this->fn( self::MOTOR, 'montarPeza' );
		$this->assertStringContainsString( 'pngDeSvg(svgPeza(tipo, k, cfg, rec, { w: f.ancho_px, h: f.alto_px }), f.ancho_px, f.alto_px)', $m, 'PNG at the size given by PHP' );
		$this->assertStringContainsString( 'return f.ppp ? conPpp(b, f.ppp) : b;', $m );
		$this->assertStringContainsString( 'if (f.ancho_mm) {', $m, 'the image for networks: PNG only' );
		$this->assertStringContainsString( "imprimir(svgPeza(tipo, k, cfg, rec, null), f.ancho_mm, f.alto_mm, texto(cfg, def.titulo))", $m );
		$this->assertStringContainsString( "if (falta) { notas.push(texto(cfg, 'sen_imaxe')); }", $m, 'a missing illustration: a notice, never a broken piece' );
		$this->assertStringContainsString( 'cargarLogo(imaxes[k])', $m, 'illustrations read like the logo (same origin, data URI)' );
		$this->assertStringContainsString( "cabeceiraSvg(f.ancho_mm, f.alto_mm, '210 297', px)", $this->fn( self::MOTOR, 'svgPeza' ), 'A4 and A3: the same drawing' );
		$portal = $this->src( 'assets/js/colab-portal.js' );
		$this->assertStringContainsString( "motor.montarPeza(hostFolla, folla, 'mostrador')", $portal );
		$this->assertStringContainsString( 'var folla = distintivo.mostrador;', $portal );
	}

	// ── Backup and wipe ───────────────────────────────────────────────

	public function test_the_texts_travel_in_the_backup(): void {
		$this->assertContains( ANPA_Socios_Colab_Materiais::OPT_TEXTOS, ANPA_Socios_Backup::OPCIONS_COLAB );
		$this->assertSame( ANPA_Socios_Colab_Materiais::OPT_TEXTOS, ANPA_Socios_Backup::OPCION_TEXTOS_MATERIAIS );
		$this->assertStringContainsString( '$value = array() !== $value ? (string) wp_json_encode( $value ) : null;', $this->fn( self::BACKUP, 'backup_options' ) );

		$json = json_encode( array( 'cartel_chamada' => ' <b>Únete</b> ', 'Mal-Clave' => 'x', 'baleiro' => '  ', 'lista' => array( 1 ) ) );
		$out  = $this->backup( 'normalize_colab_option', ANPA_Socios_Backup::OPCION_TEXTOS_MATERIAIS, $json );
		$this->assertSame( array( 'cartel_chamada' => 'Únete' ), json_decode( (string) $out, true ) );
		$this->assertNull( $this->backup( 'normalize_colab_option', ANPA_Socios_Backup::OPCION_TEXTOS_MATERIAIS, 'non é json' ) );
		$this->assertNull( $this->backup( 'normalize_colab_option', ANPA_Socios_Backup::OPCION_TEXTOS_MATERIAIS, '{}' ) );
		$this->assertNull( $this->backup( 'normalize_colab_option', ANPA_Socios_Backup::OPCION_TEXTOS_MATERIAIS, array( 'cartel_chamada' => 'x' ) ), 'only the JSON form' );
		$moitos = array();
		for ( $i = 0; $i < 100; $i++ ) {
			$moitos[ 'k' . $i ] = str_repeat( 'á', 900 );
		}
		$m = json_decode( (string) $this->backup( 'normalize_colab_option', ANPA_Socios_Backup::OPCION_TEXTOS_MATERIAIS, json_encode( $moitos ) ), true );
		$this->assertCount( ANPA_Socios_Backup::OPCION_TEXTOS_MATERIAIS_MAX, $m );
		$this->assertSame( ANPA_Socios_Backup::OPCION_TEXTO_MAX, mb_strlen( $m['k0'] ) );

		// v9 restore: carried with the other module settings; an older one leaves it alone.
		$r = $this->backup( 'normalize_restore_options', array( 'menu_name' => 'A', 'colab' => array( 'anpa_colab_materiais_textos' => $json ) ), 9 );
		$this->assertSame( array( 'anpa_colab_materiais_textos' => (string) $out ), $r['colab'] );
		$this->assertNull( $this->backup( 'normalize_restore_options', array( 'colab' => array( 'anpa_colab_materiais_textos' => $json ) ), 8 )['colab'] );
		// Written back as an array, inside the transaction.
		$w = $this->fn( self::BACKUP, 'restore_options' );
		$this->assertStringContainsString( "if ( ( self::OPCION_TEXTOS_MATERIAIS === \$key || self::OPCION_ASPECTO_MATERIAIS === \$key ) && null !== \$value ) {\n\t\t\t\t\t\$value = json_decode( (string) \$value, true );", $w );
		$this->assertStringContainsString( 'private static function write_option( string $key, $value, string $autoload ): bool {', $this->src( self::BACKUP ) );
		// And the stored option is read through the catalogue again.
		global $wp_options;
		$wp_options[ ANPA_Socios_Colab_Materiais::OPT_TEXTOS ] = json_decode( (string) $out, true );
		$this->assertSame( array( 'cartel_chamada' => 'Únete' ), ANPA_Socios_Colab_Materiais::textos_gardados() );
	}

	public function test_the_full_wipe_removes_the_texts(): void {
		$b = $this->src( self::BACKUP );
		$i = strpos( $b, "'anpa_colab_pub_correo_mes'," );
		$this->assertNotFalse( $i );
		$this->assertStringContainsString( 'self::OPCION_TEXTOS_MATERIAIS,', substr( $b, (int) $i, 200 ), 'in the named list of the wipe' );
		$this->assertSame( 0, strpos( ANPA_Socios_Colab_Materiais::OPT_TEXTOS, 'anpa_' ), 'and the anpa_* sweep of the uninstall covers it' );
	}

	// ── Help ──────────────────────────────────────────────────────────

	public function test_help_explains_the_pieces_and_the_texts(): void {
		$h = $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'render_axuda' );
		foreach ( array( 'Cartel de captación de establecementos, en A4 e A3', 'Folla de mostrador «Como comprobar o carné», en A6', 'Imaxe para redes sociais (1080 × 1350 px, só PNG)', 'Axustes → «Textos dos materiais»', 'saen dos Axustes xerais', 'o «Logo do carné»', 'textos dos materiais e as páxinas' ) as $s ) {
			$this->assertStringContainsString( $s, $h, $s );
		}
	}
}
