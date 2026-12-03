<?php
/**
 * 1.109.0: the junta's side of the recruitment of shops — the «Captación»
 * tab registered through the extension point, the handlers (capability +
 * nonce, back to their tab), the agreement block, the «Acordo» column, the
 * Resumo line and the small pure helpers.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-admin.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion-admin.php';

final class Test_ANPA_Socios_Colab_Captacion_Admin extends TestCase {

	const F = 'includes/class-anpa-socios-colab-captacion-admin.php';

	private function src( string $f = self::F ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $f );
	}

	/**
	 * Body of one method.
	 */
	private function fn( string $nome, string $f = self::F ): string {
		$s    = $this->src( $f );
		$from = strpos( $s, 'function ' . $nome . '(' );
		$this->assertNotFalse( $from, $nome );
		$next = strpos( $s, "\n\t/**", (int) $from );
		$alt  = strpos( $s, "\n\t// ──", (int) $from );
		if ( false !== $alt && ( false === $next || $alt < $next ) ) {
			$next = $alt;
		}

		return substr( $s, (int) $from, ( false === $next ? strlen( $s ) : $next ) - (int) $from );
	}

	private function privado( string $clase, string $nome, array $args ) {
		$m = new ReflectionMethod( $clase, $nome );
		if ( PHP_VERSION_ID < 80100 ) {
			$m->setAccessible( true );
		}

		return $m->invokeArgs( null, $args );
	}

	private function cap( string $nome, array $args ) {
		return $this->privado( 'ANPA_Socios_Colab_Captacion_Admin', $nome, $args );
	}

	/** The admin-post handlers and their nonce actions. */
	private function handlers(): array {
		return array(
			'handle_solicitude'        => 'anpa_colab_solicitude',
			'handle_solicitude_editar' => 'anpa_colab_solicitude_editar',
			'handle_contacto'          => 'anpa_colab_contacto',
			'handle_contacto_borrar'   => 'anpa_colab_contacto_borrar',
			'handle_acordo'            => 'anpa_colab_acordo',
			'handle_adhesion'          => 'anpa_colab_adhesion',
			'handle_aceptacion'        => 'anpa_colab_aceptacion',
			'handle_rexeitamento'      => 'anpa_colab_rexeitamento',
			'handle_acordo_subir'      => 'anpa_colab_acordo_subir',
			// 1.110.0: a contact becomes a collaborating shop.
			'handle_contacto_colaborador' => 'anpa_colab_contacto_colaborador',
			// 1.121.0: «Importar CSV» of contacts (upload + preview, then confirm).
			'handle_importar'           => 'anpa_colab_importar',
			'handle_importar_confirmar' => 'anpa_colab_importar_confirmar',
			// 1.122.0: «Descargar logos pendentes».
			'handle_logos_pendentes'    => 'anpa_colab_logos_pendentes',
		);
	}

	public function test_tab_through_the_extension_point_between_resumo_and_shops(): void {
		$this->assertSame( 'captacion', ANPA_Socios_Colab_Captacion_Admin::VISTA );
		$this->assertSame( 20, ANPA_Socios_Colab_Captacion_Admin::ORDE );
		$reg = $this->fn( 'register' );
		$this->assertStringContainsString( "add_filter( 'anpa_colab_admin_pestanas', array( __CLASS__, 'engadir_pestana' ), 10, 2 );", $reg );
		$this->assertStringContainsString( "add_filter( 'anpa_colab_admin_avisos', array( __CLASS__, 'avisos' ), 10, 2 );", $reg );

		$e = $this->fn( 'engadir_pestana' );
		$this->assertStringContainsString( '! self::disponible()', $e, 'no tab without the service' );
		$this->assertStringContainsString( "'render'    => array( __CLASS__, 'render_pestana' )", $e );
		$this->assertStringContainsString( "'pendentes' => self::pendentes()", $e );
		$this->assertStringContainsString( "contar_solicitudes( 'pendente' )", $this->fn( 'pendentes' ) );
		$this->assertStringContainsString( "class_exists( 'ANPA_Socios_Colab_Captacion' )", $this->fn( 'disponible' ) );

		// Not an array, or the module off: left as it came.
		$this->assertSame( 'x', ANPA_Socios_Colab_Captacion_Admin::engadir_pestana( 'x', true ) );
		$base = $this->privado( 'ANPA_Socios_Colab_Admin', 'pestanas_base', array( true, array() ) );
		$this->assertSame( $base, ANPA_Socios_Colab_Captacion_Admin::engadir_pestana( $base, false ) );

		// The entry it builds is accepted by the admin and lands at the 2nd place.
		$filtrar              = $base;
		$filtrar['captacion'] = array( 'etiqueta' => 'Captación', 'orde' => ANPA_Socios_Colab_Captacion_Admin::ORDE, 'render' => array( 'ANPA_Socios_Colab_Captacion_Admin', 'render_pestana' ), 'pendentes' => 2 );
		$out                  = $this->privado( 'ANPA_Socios_Colab_Admin', 'limpar_pestanas', array( $base, $filtrar ) );
		$this->assertSame( array( 'resumo', 'captacion', 'establecementos', 'vantaxes', 'difusion', 'consultas', 'axustes' ), array_keys( $out ) );
		$this->assertTrue( is_callable( $out['captacion']['render'] ), 'render_pestana is public' );
		if ( ! class_exists( 'ANPA_Socios_Colab_Captacion' ) ) {
			$this->assertSame( $base, ANPA_Socios_Colab_Captacion_Admin::engadir_pestana( $base, true ), 'without the service the tabs stay as they are' );
		}
	}

	public function test_every_handler_is_registered_and_gated(): void {
		$reg = $this->fn( 'register' );
		$g   = $this->fn( 'gardar' );
		$this->assertStringContainsString( 'if ( ! current_user_can( self::CAP ) ) {', $g );
		$this->assertStringContainsString( 'check_admin_referer( $accion );', $g );
		$this->assertLessThan( strpos( $g, 'check_admin_referer' ), strpos( $g, 'current_user_can' ) );
		$this->assertStringContainsString( '! self::disponible()', $g, 'no service: back with a notice, nothing called' );
		$this->assertSame( 'manage_options', ANPA_Socios_Colab_Captacion_Admin::CAP );
		foreach ( $this->handlers() as $h => $nonce ) {
			$this->assertStringContainsString( "add_action( 'admin_post_" . $nonce . "', array( __CLASS__, '" . $h . "' ) );", $reg, $h );
			$fn = $this->fn( $h );
			$this->assertStringStartsWith( 'function ' . $h . "(): void {\n\t\tself::gardar( '" . $nonce . "' );", $fn, $h . ': the gate first' );
			$this->assertStringContainsString( "wp_nonce_field( '" . $nonce . "'", $this->src(), $h . ': its form carries the nonce' );
		}
		// 1.109.0: plus the download of the signed agreement (a GET link whose nonce is bound to the shop).
		$this->assertStringContainsString( "add_action( 'admin_post_anpa_colab_acordo_doc', array( __CLASS__, 'handle_acordo_doc' ) );", $reg );
		$this->assertSame( count( $this->handlers() ) + 1, substr_count( $reg, "add_action( 'admin_post_" ) );
	}

	public function test_handlers_go_back_to_their_tab_without_personal_data(): void {
		$espera = array(
			'handle_solicitude'        => array( 'captacion' ),
			'handle_solicitude_editar' => array( 'captacion' ),
			'handle_contacto'          => array( 'captacion' ),
			'handle_contacto_borrar'   => array( 'captacion' ),
			'handle_acordo'            => array( 'axustes' ),
			'handle_adhesion'          => array( 'axustes' ),
			'handle_aceptacion'        => array( 'establecementos' ),
			'handle_rexeitamento'      => array( 'axustes' ),
			'handle_acordo_subir'      => array( 'establecementos' ),
			'handle_acordo_doc'        => array( 'resumo', 'establecementos' ),
			'handle_contacto_colaborador' => array( 'captacion', 'establecementos' ),
			'handle_importar'           => array( 'captacion' ),
			'handle_importar_confirmar' => array( 'captacion' ),
		);
		foreach ( $espera as $h => $vistas ) {
			$fn = $this->fn( $h );
			preg_match_all( "/self::(?:volver|aviso|fallo)\\( (?:'[a-z_]+'|\\\$[a-z]+|[^,]+, [^,]+), (self::VISTA|'[a-z]+')/", $fn, $m );
			$this->assertNotEmpty( $m[1], $h );
			$tabs = array_values( array_unique( array_map( static function ( string $v ): string {
				return 'self::VISTA' === $v ? 'captacion' : trim( $v, "'" );
			}, $m[1] ) ) );
			$this->assertSame( $vistas, $tabs, $h );
			// Only ids travel in the redirect (1.121.0: or the random key of an import preview, no personal data).
			$this->assertDoesNotMatchRegularExpression( "/array\\( '(?!importar_token')[a-z_]+' => \\\$(?!id\\b)/", (string) preg_replace( '/set_transient\(.*\);/', '', $fn ), $h . ': only ids in the URL (the import rows go to a server-side transient)' );
			$this->assertStringNotContainsString( "'email' =>", $fn, $h );
		}
		$v = $this->fn( 'volver' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Admin::url( $vista )', $v );
		$this->assertStringContainsString( "array( 'colab_msg' => \$msg )", $v );
		$this->assertStringContainsString( 'exit;', $v );
		$this->assertStringContainsString( 'set_transient( \'anpa_colab_cap_aviso_\' . get_current_user_id()', $this->fn( 'aviso' ), 'dynamic texts are kept server-side, not in the URL' );
		$this->assertStringContainsString( '$e->get_error_message()', $this->fn( 'fallo' ), 'the service message is shown' );
	}

	public function test_handlers_use_the_service_and_the_pure_rules(): void {
		$s = $this->fn( 'handle_solicitude' );
		$this->assertStringContainsString( "array( 'aprobar', 'correccions', 'rexeitar' )", $s, 'whitelisted action' );
		// 1.119.0: the welcome email only with «Enviarlle o correo de benvida» ticked.
		$this->assertStringContainsString( "\$benvida = ! empty( \$_POST['benvida'] );", $s );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::aprobar_solicitude( $id, self::actor(), $benvida )', $s );
		$this->assertStringContainsString( "self::clave_benvida( 'cap_aprobada', \$benvida )", $s, 'the notice says whether it went' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::pedir_correccions( $id, $motivo, self::actor() )', $s );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::rexeitar_solicitude( $id, $motivo, self::actor() )', $s );
		$this->assertLessThan( strpos( $s, 'pedir_correccions' ), strpos( $s, "if ( '' === \$motivo ) {" ), 'reason required before asking or rejecting' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_solicitude( self::campos_post( \'solicitude\', self::CAMPOS_SOLICITUDE ), ANPA_Socios_Colab_Service::hoxe() )', $this->fn( 'handle_solicitude_editar' ), 'today from the site time zone' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::editar_solicitude( $id, $datos, self::actor() )', $this->fn( 'handle_solicitude_editar' ) );
		$c = $this->fn( 'handle_contacto' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_contacto( $in, wp_timezone() )', $c );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::gardar_contacto( $datos, $id, self::actor() )', $c );
		$this->assertLessThan( strpos( $c, 'ANPA_Socios_Colab_Captacion::duplicados(' ), strpos( $c, 'gardar_contacto(' ), 'saved first, then warned' );
		$a = $this->fn( 'handle_acordo' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::limpar_acordo( $texto )', $a );
		// 1.118.0: through publicar_modelo(), which resolves the {{variables}} and calls publicar_acordo().
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::publicar_modelo( $limpo, self::actor() )', $a );
		$h = $this->fn( 'handle_adhesion' );
		$this->assertLessThan( strpos( $h, 'update_option(' ), strpos( $h, 'null === ANPA_Socios_Colab_Captacion::acordo_vixente()' ), 'cannot open without an agreement' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::OPTION_ABERTO', $h );
		$r = $this->fn( 'handle_aceptacion' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::rexistrar_aceptacion( $id, $persoa, self::actor(), self::data_post(), self::ficheiro_post(), self::ligazon_post() )', $r );
		$this->assertStringContainsString( 'absint(', $this->fn( 'id_post' ) );
		$this->assertStringContainsString( 'strtolower( (string) $u->user_email )', $this->fn( 'actor' ), 'the actor is the admin e-mail' );
		// The form fields are exactly the ones the pure rules read.
		$this->assertSame( array( 'nome', 'categoria', 'responsable', 'cargo', 'email', 'telefono', 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia', 'url_web', 'instagram', 'descricion', 'vantaxe', 'colabora_ata' ), ANPA_Socios_Colab_Captacion_Admin::CAMPOS_SOLICITUDE );
		$this->assertContains( 'contactado_data', ANPA_Socios_Colab_Captacion_Admin::CAMPOS_CONTACTO );
	}

	public function test_contact_form_fields_clean_through_limpar_contacto(): void {
		$in = array_fill_keys( ANPA_Socios_Colab_Captacion_Admin::CAMPOS_CONTACTO, '' );
		$in = array_merge( $in, array( 'nome' => 'Froitería Ventín', 'estado' => 'contactado', 'contactado_data' => '2026-12-03', 'contactado_por' => 'Ana' ) );
		$r  = ANPA_Socios_Colab::limpar_contacto( $in, new DateTimeZone( 'Europe/Madrid' ) );
		$this->assertSame( array(), $r['erros'] );
		$this->assertSame( '2026-12-03', ( new DateTimeImmutable( '@' . $r['datos']['contactado_ts'] ) )->setTimezone( new DateTimeZone( 'Europe/Madrid' ) )->format( 'Y-m-d' ) );
		$this->assertSame( 'Ana', $r['datos']['contactado_por'] );
		$in['contactado_data'] = '';
		$this->assertSame( 0, ANPA_Socios_Colab::limpar_contacto( $in )['datos']['contactado_ts'], 'no date = not contacted yet' );
	}

	public function test_render_checks_capability_and_escapes(): void {
		$p = $this->fn( 'render_pestana' );
		$this->assertStringStartsWith( "function render_pestana( string \$post ): void {\n\t\tif ( ! current_user_can( self::CAP ) ) {", $p );
		$this->assertLessThan( strpos( $p, 'self::render_solicitudes( $post );' ), strpos( $p, 'current_user_can' ) );
		$this->assertLessThan( strpos( $p, 'self::render_contactos( $post );' ), strpos( $p, 'self::render_solicitudes( $post );' ), 'applications first' );
		$this->assertStringContainsString( 'if ( ! current_user_can( self::CAP ) || ! self::disponible() ) {', $this->fn( 'render_acordo' ) );
		// Plain text with its line breaks, never HTML.
		$this->assertSame( 'a &lt;b&gt;x&lt;/b&gt;<br />' . "\n" . 'c', $this->cap( 'texto_plano', array( "a <b>x</b>\nc" ) ) );
		// 1.117.0: the agreement is drawn with its structure, every piece escaped.
		$this->assertStringContainsString( "ANPA_Socios_Colab::acordo_html( (string) ( \$a['texto'] ?? '' ) )", $this->fn( 'render_acordo' ) );
		$this->assertStringContainsString( 'esc_textarea( $texto )', $this->fn( 'render_acordo' ) );
		$this->assertStringNotContainsString( 'wp_kses', $this->src() );
		// Every echo line is escaped or marked.
		foreach ( explode( "\n", $this->src() ) as $n => $linha ) {
			if ( false === strpos( $linha, 'echo ' ) ) {
				continue;
			}
			// Escaped, marked, or only literals and integer casts.
			$resto = (string) preg_replace( '/\(int\) \$[a-z_]+|count\( \$[a-z_]+ \)/', '', $linha );
			$ok    = false !== strpos( $linha, 'esc_' ) || false !== strpos( $linha, 'phpcs:ignore' ) || ( false === strpos( $resto, '$' ) && false === strpos( $resto, 'self::' ) );
			$this->assertTrue( $ok, 'line ' . ( $n + 1 ) . ' echoes unescaped output' );
		}
	}

	public function test_applications_block(): void {
		$s = $this->fn( 'render_solicitudes' );
		$this->assertLessThan( strpos( $s, "solicitudes( 'correccions' )" ), strpos( $s, "solicitudes( 'pendente' )" ), 'waiting ones first, then corrections' );
		$this->assertStringContainsString( 'self::render_estado_formulario();', $s );
		$this->assertStringContainsString( 'self::render_resoltas();', $s );
		$card = $this->fn( 'render_solicitude' );
		foreach ( array( "'vantaxe'", "'acordo_version'", "'aceptado_ts'", "'creado_ts'", "'cargo'", "'url_web'", 'Xa hai un contacto / establecemento con este nome ou correo', 'value="aprobar"', 'value="correccions"', 'value="rexeitar"', 'required', 'correo de benvida' ) as $txt ) {
			$this->assertStringContainsString( $txt, $card, $txt );
		}
		$e = $this->fn( 'render_estado_formulario' );
		$this->assertStringContainsString( 'acordo_vixente()', $e );
		$this->assertStringContainsString( 'self::aberto()', $e );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Admin::url( 'axustes' )", $e );
		$r = $this->fn( 'render_resoltas' );
		$this->assertStringContainsString( "solicitudes( 'aprobada' )", $r );
		$this->assertStringContainsString( "solicitudes( 'rexeitada' )", $r );
		$this->assertStringContainsString( '<details', $r );
		$this->assertStringContainsString( '90 días', $r );
	}

	public function test_latest_resolved_first_and_capped(): void {
		$filas = array();
		for ( $i = 1; $i <= 60; $i++ ) {
			$filas[] = array( 'id' => $i, 'resolta_ts' => 1000 + ( $i % 7 ) * 10 + $i );
		}
		$filas[] = 'non array';
		$out     = $this->cap( 'ultimas_resoltas', array( $filas ) );
		$this->assertCount( ANPA_Socios_Colab_Captacion_Admin::RESOLTAS_MAX, $out );
		$ts = array_column( $out, 'resolta_ts' );
		$ord = $ts;
		rsort( $ord );
		$this->assertSame( $ord, $ts );
	}

	public function test_duplicates_without_itself_or_its_links(): void {
		$dups = array(
			array( 'tipo' => 'contacto', 'id' => 4, 'nome' => 'Panadaría X', 'estado' => 'contactado' ),
			array( 'tipo' => 'solicitude', 'id' => 9, 'nome' => 'Panadaría X', 'estado' => 'pendente' ),
			array( 'tipo' => 'comercio', 'id' => 2, 'nome' => 'Panadaría X S.L.', 'estado' => 'activo' ),
			array( 'tipo' => 'outro', 'id' => 1, 'nome' => 'x', 'estado' => '' ),
			'lixo',
		);
		// An application: itself (9) and its linked contact (4) are not duplicates.
		$out = $this->cap( 'duplicados_propios', array( $dups, 'solicitude', 9, array( 'contacto_id' => 4, 'comercio_id' => 0 ) ) );
		$this->assertSame( array( 'comercio' ), array_column( $out, 'tipo' ) );
		$this->assertSame( 'establecemento «Panadaría X S.L.»', $this->cap( 'texto_duplicados', array( $out ) ) );
		// A contact linked to shop 2: only the application is left.
		$out = $this->cap( 'duplicados_propios', array( $dups, 'contacto', 4, array( 'solicitude_id' => 0, 'comercio_id' => 2 ) ) );
		$this->assertSame( array( 9 ), array_column( $out, 'id' ) );
		$this->assertSame( array(), $this->cap( 'duplicados_propios', array( null, 'contacto', 1, array() ) ) );
	}

	public function test_contacts_filter_whitelisted_and_never_in_the_url(): void {
		$f = $this->cap( 'filtros_limpos', array( 'contactado', '  Froitería  ' ) );
		$this->assertSame( array( 'estado' => 'contactado', 'texto' => 'Froitería' ), $f );
		$this->assertSame( '', $this->cap( 'filtros_limpos', array( 'inventado', '' ) )['estado'] );
		$this->assertSame( 100, mb_strlen( $this->cap( 'filtros_limpos', array( '', str_repeat( 'á', 300 ) ) )['texto'] ) );
		// 1.123.1: only the state can come from a link; the search text is never sent anywhere.
		$fc = $this->fn( 'estado_inicial_contactos' );
		$this->assertStringContainsString( "sanitize_key( wp_unslash( (string) \$_GET['estado_contacto'] ) )", $fc );
		$this->assertStringContainsString( "self::filtros_limpos( \$estado, '' )['estado']", $fc );
		$this->assertStringNotContainsString( 'texto_contacto', $fc );
		$c = $this->fn( 'render_contactos' );
		// One filter: no server filter form or second search box; the bar of the table filters at once.
		$this->assertStringNotContainsString( 'name="estado_contacto"', $c );
		$this->assertStringNotContainsString( 'name="texto_contacto"', $c );
		$this->assertStringNotContainsString( "__( 'Filtrar', 'anpa-socios' )", $c );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::contactos( array() )', $c );
		$this->assertStringContainsString( 'data-colab-filtro="6"', $c );
		$this->assertStringContainsString( "data-colab-filtro-inicial=\"' . esc_attr( \$inicial )", $c );
		// The green «Colaborador» rows filter as «colaborador» even when their stored state differs.
		$this->assertStringContainsString( "data-filtro=\"' . esc_attr( \$colab ? 'colaborador' : \$estado )", $c );
	}

	public function test_contact_form_and_delete_confirmation(): void {
		$f = $this->fn( 'render_contacto_form' );
		$this->assertStringContainsString( "array( 'contactado_por' => self::nome_actor() )", $f, '«quen contactou» defaults to the admin' );
		$this->assertStringContainsString( 'type="date"', $f );
		$this->assertStringContainsString( 'self::estados_contacto()', $f );
		$b = $this->fn( 'render_contacto_borrar' );
		$this->assertStringContainsString( 'value="anpa_colab_contacto_borrar"', $b );
		$this->assertStringContainsString( "add_query_arg( 'borrar_contacto', \$id, \$aqui ) . '#colab-contacto-borrar'", $this->fn( 'render_contactos' ), 'a confirmation step, no JavaScript' );
		$l = $this->fn( 'ligazons_contacto' );
		$this->assertStringContainsString( "'#colab-solicitude-' . \$sol", $l );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Admin::url( 'establecementos' )", $l );
		$this->assertSame( 'a b c', $this->cap( 'curto', array( "  a\nb c ", 10 ) ) );
		$this->assertSame( 'abcd…', $this->cap( 'curto', array( 'abcdefgh', 5 ) ) );
	}

	public function test_agreement_block_in_settings(): void {
		$a = $this->fn( 'render_acordo' );
		foreach ( array( 'Aínda non hai acordo: o formulario "Quero colaborar" está pechado.', 'value="anpa_colab_acordo"', 'value="anpa_colab_adhesion"', 'Admitir solicitudes pola web', 'ANPA_Socios_Colab_Captacion::acordos()', 'non se lles pide aceptala de novo', 'self::url_formulario()', 'self::SC_ADHESION' ) as $txt ) {
			$this->assertStringContainsString( $txt, $a, $txt );
		}
		$this->assertStringContainsString( 'disabled( is_array( $a ), false, false )', $a, 'cannot be turned on without an agreement' );
		$this->assertSame( 'anpa_colaboradores_adhesion', ANPA_Socios_Colab_Captacion_Admin::SC_ADHESION );
		$this->assertStringContainsString( "method_exists( 'ANPA_Socios_Colab_Page', 'url_adhesion' )", $this->fn( 'url_formulario' ) );
		$x = $this->fn( 'render_vista_axustes', 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( "if ( class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) ) {\n\t\t\tANPA_Socios_Colab_Captacion_Admin::render_acordo( \$post );", $x );
	}

	public function test_agreement_column_and_summary_line(): void {
		$c = $this->fn( 'render_comercios', 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( "class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) && ANPA_Socios_Colab_Captacion_Admin::disponible()", $c );
		$this->assertStringContainsString( "esc_html__( 'Acordo', 'anpa-socios' )", $c );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion_Admin::celda_acordo( $c, $post )', $c );
		$cel = $this->fn( 'celda_acordo' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::aceptacion( $comercio )', $cel );
		$this->assertStringContainsString( "'v' . \$v . ( \$ts > 0 ? ' · ' . wp_date( 'j/n/Y', \$ts )", $cel );
		$this->assertStringContainsString( 'Sen rexistrar', $cel );
		$this->assertStringContainsString( 'Rexistrar aceptación', $cel );
		$this->assertStringContainsString( "wp_nonce_field( 'anpa_colab_aceptacion', '_wpnonce', true, false )", $cel );
		$this->assertStringContainsString( 'name="persoa" maxlength="120" required', $cel );

		$r = $this->fn( 'render_vista_resumo', 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( 'array_unshift( $filas, ANPA_Socios_Colab_Captacion_Admin::fila_resumo() );', $r );
		$fila = ANPA_Socios_Colab_Captacion_Admin::fila_resumo();
		$this->assertCount( 5, $fila, 'same shape as the other Resumo lines' );
		$this->assertSame( 'captacion', $fila[3] );
		$this->assertIsInt( $fila[1] );
	}

	public function test_the_notice_says_what_happened_with_the_welcome_email(): void {
		// 1.119.0: not asked (box unticked): nothing is sent and the notice says so.
		$this->assertSame( 'cap_aprobada_sen_benvida', ANPA_Socios_Colab_Captacion_Admin::clave_benvida( 'cap_aprobada', false ) );
		$this->assertSame( 'cap_colaborador', ANPA_Socios_Colab_Captacion_Admin::clave_benvida( 'cap_colaborador', false ), 'the contact keeps its old notice' );
		$c = $this->fn( 'clave_benvida' );
		$this->assertStringContainsString( "if ( false === ANPA_Socios_Colab_Captacion::ultima_benvida() ) {\n\t\t\treturn \$base . '_benvida_erro';", $c, 'asked and failed: a warning' );
		$this->assertStringContainsString( "return 'cap_colaborador' === \$base ? 'cap_colaborador_benvida' : \$base;", $c, 'asked and sent: the old notices' );
		$m = ANPA_Socios_Colab_Captacion_Admin::avisos( array(), '' );
		foreach ( array( 'cap_aprobada_sen_benvida' => 'success', 'cap_aprobada_benvida_erro' => 'warning', 'cap_colaborador_benvida_erro' => 'warning' ) as $k => $tipo ) {
			$this->assertArrayHasKey( $k, $m, $k );
			$this->assertSame( $tipo, $m[ $k ][0], $k );
			$this->assertSame( $k, sanitize_key( $k ), $k . ' survives sanitize_key()' );
			$this->assertStringContainsString( 'correo de benvida', $m[ $k ][1], $k );
		}
		// The same ticked box in the three ways a shop is created.
		$this->assertSame( '<p><label><input type="checkbox" name="benvida" value="1" checked> Enviarlle o correo de benvida co acceso ao seu panel e a axuda</label></p>', ANPA_Socios_Colab_Captacion_Admin::casa_benvida() );
		$this->assertSame( 3, substr_count( $this->src() . $this->src( 'includes/class-anpa-socios-colab-admin.php' ), '::casa_benvida()' ) );
		// The service: no email unless asked, and the junta is told which.
		$cap = $this->src( 'includes/class-anpa-socios-colab-captacion.php' );
		$this->assertStringContainsString( 'public static function aprobar_solicitude( int $id, string $por, bool $benvida = true )', $cap );
		$this->assertStringContainsString( "\$enviada = false;\n\t\tif ( \$benvida ) {\n\t\t\t\$enviada = self::avisar_benvida( \$s );\n\t\t}", $cap );
	}

	public function test_notices_extend_but_never_replace_the_core_ones(): void {
		$m = ANPA_Socios_Colab_Captacion_Admin::avisos( array(), '' );
		foreach ( array( 'cap_aprobada', 'cap_correccions', 'cap_rexeitada', 'cap_solicitude_editada', 'cap_solicitude_xa', 'cap_motivo', 'cap_campos', 'cap_contacto_gardado', 'cap_contacto_borrado', 'cap_sen_acordo', 'cap_aberto', 'cap_pechado', 'cap_persoa', 'cap_aceptacion', 'cap_non_disponible' ) as $k ) {
			$this->assertArrayHasKey( $k, $m, $k );
			$this->assertSame( $k, sanitize_key( $k ), $k . ' survives sanitize_key()' );
			$this->assertContains( $m[ $k ][0], array( 'success', 'warning', 'error', 'info' ), $k );
		}
		$this->assertStringContainsString( 'correo de benvida', $m['cap_aprobada'][1] );
		$this->assertArrayNotHasKey( 'cap_aviso', $m, 'only when its text is waiting' );
		$this->assertSame( array( 'x' => array( 'success', 'y' ) ), array_intersect_key( ANPA_Socios_Colab_Captacion_Admin::avisos( array( 'x' => array( 'success', 'y' ) ), '' ), array( 'x' => 1 ) ) );
		$av = $this->fn( 'render_aviso', 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( "\$m = array_merge( (array) apply_filters( 'anpa_colab_admin_avisos', array(), \$k ), \$m );", $av, 'the core notices win' );
		$this->assertStringContainsString( "in_array( (string) ( \$a['tipo'] ?? '' ), array( 'success', 'warning', 'error', 'info' ), true )", $this->fn( 'avisos' ) );
	}
}
