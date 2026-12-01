<?php
/**
 * 1.117.0 (logic review) — collaborators network:
 *
 * - L1: a publication marks announced only the offers that are really in
 *   its post, and only once the post exists (an offer with a future start
 *   is announced in the first publication after it starts, never twice);
 * - L3: the junta's correction approves the offer's image too;
 * - L4: a removed or purged shop's contact goes back to «Contactado» and
 *   comes back to «Colaborador» with the shop;
 * - L6: «Quero colaborar» from a shop that left by itself or by its end
 *   date reactivates that shop; one the junta removed gets a clear message;
 * - L7: the unapproved images of the shops leave the media library on the
 *   full wipe;
 * - admin_init does nothing for a visitor without manage_options.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-db.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-service.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-captacion.php';

// Media library stubs for L7 (only this file defines them).
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		$GLOBALS['anpa_1117_get_posts_args'] = $args;
		$out = array();
		foreach ( (array) ( $GLOBALS['anpa_1117_adxuntos'] ?? array() ) as $id => $meta ) {
			$ok = true;
			foreach ( (array) ( $args['meta_query'] ?? array() ) as $k => $q ) {
				if ( 'relation' === $k || ! is_array( $q ) ) {
					continue;
				}
				$ten = isset( $meta[ $q['key'] ] );
				$ok  = $ok && ( 'EXISTS' === $q['compare'] ? $ten : ! $ten );
			}
			if ( $ok ) {
				$out[] = $id;
			}
		}
		return $out;
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return $GLOBALS['anpa_1117_adxuntos'][ (int) $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'wp_delete_attachment' ) ) {
	function wp_delete_attachment( $id, $force = false ) {
		$GLOBALS['anpa_1117_borrados'][] = (int) $id;
		unset( $GLOBALS['anpa_1117_adxuntos'][ (int) $id ] );
		return (object) array( 'ID' => (int) $id );
	}
}

/**
 * The few $wpdb methods these paths use; it records every statement.
 */
final class ANPA_1117_Fake_Wpdb {
	public $prefix  = 'wp_';
	public $queries = array();
	public $ret     = 1;

	public function prepare( $q, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return preg_replace_callback(
			'/%[ds]/',
			static function ( $m ) use ( &$i, $args ) {
				$v = $args[ $i++ ] ?? '';
				return '%d' === $m[0] ? (string) (int) $v : "'" . $v . "'";
			},
			$q
		);
	}

	public function query( $q ) {
		$this->queries[] = $q;
		return $this->ret;
	}

	public function get_col( $q ) {
		$this->queries[] = $q;
		return array();
	}
}

final class Test_ANPA_Socios_Revision_1117_Colab extends TestCase {

	/** @var mixed */
	private $wpdb_antes;

	protected function setUp(): void {
		parent::setUp();
		$this->wpdb_antes = $GLOBALS['wpdb'] ?? null;
	}

	protected function tearDown(): void {
		$GLOBALS['wpdb'] = $this->wpdb_antes;
		delete_option( ANPA_Socios_Colab_DB::VERSION_OPTION );
		delete_option( ANPA_Socios_Colab_Captacion::OPTION_CONTACTOS_1117 );
		unset( $GLOBALS['anpa_1117_adxuntos'], $GLOBALS['anpa_1117_borrados'], $GLOBALS['anpa_1117_get_posts_args'] );
		parent::tearDown();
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

	private function fake(): ANPA_1117_Fake_Wpdb {
		$f               = new ANPA_1117_Fake_Wpdb();
		$GLOBALS['wpdb'] = $f;
		return $f;
	}

	// ── L1: what a publication announces ──────────────────────────────

	/**
	 * What publicar() does with the offers, on an in-memory table: the
	 * groups are the offers in force today (as publicas() filters them), the
	 * new ones are marked only when the post was created.
	 *
	 * @param  array<int,array<string,mixed>> $ofertas Offers (by id), changed in place.
	 * @param  string                         $hoxe    Y-m-d.
	 * @param  int                            $agora   Unix time of the batch.
	 * @param  bool                           $post_ok Whether the post is created.
	 * @return array<int,int> Offers announced in this run.
	 */
	private function publicar_semanal( array &$ofertas, string $hoxe, int $agora, bool $post_ok = true ): array {
		$grupo = array( 'comercio' => array( 'id' => 1 ), 'ofertas' => array() );
		foreach ( $ofertas as $o ) {
			if ( ANPA_Socios_Colab::APROBADA === $o['estado'] && ANPA_Socios_Colab::vixente( $o['valida_dende'], $o['valida_ata'], $hoxe ) ) {
				$grupo['ofertas'][] = $o;
			}
		}
		$novas = ANPA_Socios_Colab::sen_anunciar( array( $grupo ) );
		if ( array() === $novas || ! $post_ok ) {
			return array();
		}
		foreach ( $novas as $id ) {
			$ofertas[ $id ]['publicada_ts'] = $agora;
		}
		return $novas;
	}

	public function test_future_offer_is_announced_after_it_starts_and_never_twice(): void {
		$ofertas = array(
			1 => array( 'id' => 1, 'estado' => ANPA_Socios_Colab::APROBADA, 'valida_dende' => '', 'valida_ata' => '', 'publicada_ts' => 0 ),
			2 => array( 'id' => 2, 'estado' => ANPA_Socios_Colab::APROBADA, 'valida_dende' => '2026-12-20', 'valida_ata' => '', 'publicada_ts' => 0 ),
		);
		$this->assertSame( array( 1 ), $this->publicar_semanal( $ofertas, '2026-12-03', 100 ), 'the future one is not in the post' );
		$this->assertSame( 0, $ofertas[2]['publicada_ts'], 'and it is not marked' );
		$this->assertSame( array(), $this->publicar_semanal( $ofertas, '2026-12-10', 200 ), 'nothing new: no post' );
		$this->assertSame( array( 2 ), $this->publicar_semanal( $ofertas, '2026-12-24', 300 ), 'new once it starts' );
		$this->assertSame( 300, $ofertas[2]['publicada_ts'] );
		$this->assertSame( 100, $ofertas[1]['publicada_ts'], 'the first one is not announced again' );
		$this->assertSame( array(), $this->publicar_semanal( $ofertas, '2026-12-31', 400 ), 'never twice' );
	}

	public function test_nothing_is_marked_when_no_post_is_created(): void {
		$ofertas = array(
			5 => array( 'id' => 5, 'estado' => ANPA_Socios_Colab::APROBADA, 'valida_dende' => '', 'valida_ata' => '', 'publicada_ts' => 0 ),
		);
		$this->assertSame( array(), $this->publicar_semanal( $ofertas, '2026-12-03', 100, false ) );
		$this->assertSame( 0, $ofertas[5]['publicada_ts'], 'no category / error: still to announce' );
		$this->assertSame( array( 5 ), $this->publicar_semanal( $ofertas, '2026-12-10', 200 ), 'the next publication announces it' );
	}

	public function test_sen_anunciar_takes_each_new_offer_once(): void {
		$grupos = array(
			array( 'ofertas' => array( array( 'id' => 3, 'publicada_ts' => 0 ), array( 'id' => 4, 'publicada_ts' => 99 ) ) ),
			array( 'ofertas' => array( array( 'id' => 7, 'publicada_ts' => 0 ), array( 'id' => 3, 'publicada_ts' => 0 ), array( 'id' => 0 ) ) ),
			array(),
		);
		$this->assertSame( array( 3, 7 ), ANPA_Socios_Colab::sen_anunciar( $grupos ) );
		$this->assertSame( array(), ANPA_Socios_Colab::sen_anunciar( array() ) );
	}

	public function test_sacar_aprobadas_marks_only_the_given_ids(): void {
		$db = $this->fake();
		$this->assertSame( 0, ANPA_Socios_Colab_Service::sacar_aprobadas( 1000, array() ) );
		$this->assertSame( 0, ANPA_Socios_Colab_Service::sacar_aprobadas( 1000, array( 0, -3 ) ) );
		$this->assertSame( array(), $db->queries, 'no id, no statement (never «every approved offer»)' );
		$db->ret = 2;
		$this->assertSame( 2, ANPA_Socios_Colab_Service::sacar_aprobadas( 1000, array( 3, '4', 3, 0 ) ) );
		$this->assertCount( 1, $db->queries );
		$this->assertStringContainsString( "SET publicada_ts = 1000 WHERE estado = 'aprobada' AND publicada_ts = 0 AND id IN ( 3,4 )", $db->queries[0] );
	}

	public function test_publication_marks_after_the_post_exists(): void {
		$p = $this->fn( 'includes/class-anpa-socios-colab-publicacion.php', 'publicar' );
		$this->assertStringContainsString( '$novas = ANPA_Socios_Colab::sen_anunciar( $grupos );', $p );
		$marca = strpos( $p, 'ANPA_Socios_Colab_Service::sacar_aprobadas( $agora, $novas );' );
		$this->assertNotFalse( $marca );
		$this->assertSame( 1, substr_count( $p, 'sacar_aprobadas( $agora' ), 'marked in one place only' );
		foreach ( array( "'sen_novas'", "'sen_ofertas'", "'sen_categoria'", 'wp_insert_post(', "if ( is_wp_error( \$post ) || (int) \$post <= 0 ) {" ) as $antes ) {
			$this->assertLessThan( $marca, strpos( $p, $antes ), $antes . ' comes before the marking' );
		}
		$this->assertLessThan( strpos( $p, 'self::correo_permitido(' ), $marca, 'marked before the email (the post is what announces)' );
		$this->assertLessThan( strpos( $p, '$novas = ANPA_Socios_Colab::sen_anunciar' ), strpos( $p, '$grupos = ANPA_Socios_Colab_Service::publicas();' ), 'new = in the post' );
	}

	// ── L3: the junta's correction approves the image ─────────────────

	public function test_junta_correction_marks_the_image_approved(): void {
		$e   = $this->fn( 'includes/class-anpa-socios-colab-service.php', 'editar_oferta_xunta' );
		$img = strpos( $e, 'self::marcar_imaxe_aprobada( (int) $wpdb->get_var( $wpdb->prepare( "SELECT imaxe_id FROM {$t} WHERE id = %d", $id ) ) );' );
		$this->assertNotFalse( $img, 'as in resolver()' );
		$this->assertLessThan( $img, strpos( $e, 'if ( false === $n ) {' ), 'only after the offer was stored as approved' );
		$this->assertStringContainsString( "'estado'         => ANPA_Socios_Colab::APROBADA,", $e );
	}

	// ── L4: contacts follow their shop ───────────────────────────────

	public function test_a_contact_follows_its_shop(): void {
		$this->assertTrue( ANPA_Socios_Colab::contacto_colaborador( array( 'estado' => 'colaborador' ) ) );
		$this->assertFalse( ANPA_Socios_Colab::contacto_colaborador( array( 'estado' => 'contactado', 'comercio_id' => 0 ) ) );
		$this->assertTrue( ANPA_Socios_Colab::contacto_colaborador( array( 'estado' => 'contactado', 'comercio_id' => 4, 'comercio_activo' => true ) ) );
		$this->assertFalse( ANPA_Socios_Colab::contacto_colaborador( array( 'estado' => 'contactado', 'comercio_id' => 4, 'comercio_activo' => false ) ), 'its shop left: «Pasar a establecemento colaborador» again' );
		$this->assertFalse( ANPA_Socios_Colab::contacto_colaborador( array( 'estado' => 'colaborador', 'comercio_id' => 4, 'comercio_activo' => false ) ), 'a stale «Colaborador» of a shop that left does not count' );
		$this->assertTrue( ANPA_Socios_Colab::contacto_colaborador( array( 'estado' => 'interesado', 'comercio_id' => 4 ) ), 'a row that does not say: the link counts, as before' );
		$this->assertTrue( ANPA_Socios_Colab_Captacion::contacto_colaborador( array( 'estado' => 'interesado', 'comercio_id' => 4, 'comercio_activo' => true ) ) );
		$this->assertArrayHasKey( 'contactado', ANPA_Socios_Colab::ESTADOS_CONTACTO );
	}

	public function test_removal_and_reactivation_move_the_contacts(): void {
		update_option( ANPA_Socios_Colab_DB::VERSION_OPTION, ANPA_Socios_Colab_DB::DB_VERSION );
		$db = $this->fake();
		ANPA_Socios_Colab_Captacion::contactos_seguen_comercio( 9, false );
		ANPA_Socios_Colab_Captacion::contactos_seguen_comercio( 9, true );
		ANPA_Socios_Colab_Captacion::contactos_seguen_comercio( 0, false );
		$this->assertCount( 2, $db->queries );
		$this->assertMatchesRegularExpression( "/SET estado = 'contactado', actualizado_ts = \\d+ WHERE comercio_id = 9 AND estado = 'colaborador'$/", $db->queries[0] );
		$this->assertMatchesRegularExpression( "/SET estado = 'colaborador', actualizado_ts = \\d+ WHERE comercio_id = 9 AND estado <> 'colaborador'$/", $db->queries[1] );

		delete_option( ANPA_Socios_Colab_DB::VERSION_OPTION );
		$db->queries = array();
		ANPA_Socios_Colab_Captacion::contactos_seguen_comercio( 9, false );
		$this->assertSame( array(), $db->queries, 'never on tables at another schema' );
	}

	public function test_every_way_out_and_back_moves_the_contacts(): void {
		$svc = 'includes/class-anpa-socios-colab-service.php';
		$b   = $this->fn( $svc, 'dar_baixa_comercio' );
		$this->assertLessThan( strpos( $b, 'self::contactos_do_comercio( $id, false );' ), strpos( $b, 'if ( 1 !== (int) $n ) {' ), 'junta, own and end date: after the removal is stored' );
		$r = $this->fn( $svc, 'reactivar_comercio' );
		$this->assertLessThan( strpos( $r, 'self::contactos_do_comercio( $id, true );' ), strpos( $r, 'if ( 1 !== (int) $n ) {' ) );
		$this->assertLessThan( strpos( $r, 'if ( ! $avisar ) {' ), strpos( $r, 'self::contactos_do_comercio( $id, true );' ), 'also when nothing is emailed' );
		$this->assertStringContainsString( "self::contactos_do_comercio( \$id, 'activo' === \$estado );", $this->fn( $svc, 'estado_comercio' ), 'the legacy switch too' );
		$this->assertStringContainsString( "SET comercio_id = 0, estado = IF( estado = 'colaborador', 'contactado', estado ) WHERE comercio_id = %d", $this->fn( $svc, 'eliminar_por_retencion' ), 'purge' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::contactos_seguen_comercio( $comercio_id, $volve );', $this->fn( $svc, 'contactos_do_comercio' ) );
		// The row says whether the linked shop is in the network; the junta's list follows.
		$c = 'includes/class-anpa-socios-colab-captacion.php';
		$this->assertStringContainsString( 'return self::con_comercio_activo( array_map(', $this->fn( $c, 'contactos' ) );
		$this->assertStringContainsString( 'self::con_comercio_activo( array( self::fila_contacto( $row ) ) )[0]', $this->fn( $c, 'contacto' ) );
		$this->assertStringContainsString( "WHERE estado = 'activo' AND id IN ( ", $this->fn( $c, 'con_comercio_activo' ) );
		$this->assertStringContainsString( "WHERE estado <> 'colaborador' AND email = %s", $this->fn( $c, 'vincular_contacto' ), 'a «Contactado» contact is linked to a new application again' );
		$l = $this->fn( 'includes/class-anpa-socios-colab-captacion-admin.php', 'ligazons_contacto' );
		$this->assertStringContainsString( 'Foi establecemento colaborador (agora de baixa)', $l );
	}

	public function test_contacts_left_by_older_versions_are_fixed_once(): void {
		update_option( ANPA_Socios_Colab_DB::VERSION_OPTION, ANPA_Socios_Colab_DB::DB_VERSION );
		$db = $this->fake();
		$db->ret = 3;
		$this->assertSame( 3, ANPA_Socios_Colab_Captacion::arranxar_contactos_baixas() );
		$this->assertStringContainsString( "SET ct.estado = 'contactado' WHERE ct.estado = 'colaborador' AND ct.comercio_id > 0 AND c.estado = 'inactivo'", $db->queries[0] );
		$this->assertSame( 0, ANPA_Socios_Colab_Captacion::arranxar_contactos_baixas(), 'once' );
		$this->assertCount( 1, $db->queries );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Captacion::arranxar_contactos_baixas();', $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'admin_init' ) );
	}

	// ── L6: a shop that left applies again ────────────────────────────

	public function test_who_comes_back_by_the_form(): void {
		$this->assertSame( 'nova', ANPA_Socios_Colab::volta_comercio( null ) );
		$this->assertSame( 'activo', ANPA_Socios_Colab::volta_comercio( array( 'estado' => 'activo', 'baixa_tipo' => '' ) ) );
		$this->assertSame( 'volver', ANPA_Socios_Colab::volta_comercio( array( 'estado' => 'inactivo', 'baixa_tipo' => 'propia' ) ) );
		$this->assertSame( 'volver', ANPA_Socios_Colab::volta_comercio( array( 'estado' => 'inactivo', 'baixa_tipo' => 'remate' ) ) );
		$this->assertSame( 'xunta', ANPA_Socios_Colab::volta_comercio( array( 'estado' => 'inactivo', 'baixa_tipo' => 'xunta' ) ), 'never brought back by an application' );
		$this->assertSame( 'xunta', ANPA_Socios_Colab::volta_comercio( array( 'estado' => 'inactivo', 'baixa_tipo' => '' ) ), 'an old removal of unknown kind: by hand' );
	}

	public function test_approving_reactivates_instead_of_a_duplicate(): void {
		$a     = $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'aprobar_solicitude' );
		$volta = strpos( $a, "list( \$volta, \$vello ) = self::volta( (string) \$s['email'] );" );
		$this->assertNotFalse( $volta );
		$this->assertLessThan( strpos( $a, '$tomada = $wpdb->query(' ), strpos( $a, "return self::erro_baixa_xunta( __( 'Non se aprobou a solicitude', 'anpa-socios' ) );" ), 'removed by the junta: refused before the application changes state' );
		$this->assertStringContainsString( "ANPA_Socios_Colab_Service::reactivar_comercio( \$vello, \$por, false )\n\t\t\t\t? ANPA_Socios_Colab_Service::gardar_comercio( \$c['datos'], \$vello )", $a, 'the same row gets the new name, email and category' );
		// The application's data and agreement acceptance are copied the same way for a new or a returning shop.
		$copia = strpos( $a, "'acordo_version' => (int) \$s['acordo_version']," );
		$this->assertLessThan( $copia, strpos( $a, "ANPA_Socios_Colab_Service::reactivar_comercio( \$vello, \$por, false )" ) );
		$this->assertStringContainsString( "'acordo_modo'    => 'web',", $a );
		$this->assertStringContainsString( "SET estado = 'colaborador', comercio_id = %d, solicitude_id = %d", $a );
		$this->assertStringContainsString( 'ese correo é dun establecemento que a xunta deu de baixa', $this->src( 'includes/class-anpa-socios-colab-captacion.php' ) );
		$v = $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'volta' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::comercio_por_email( $email );', $v );
		$this->assertStringContainsString( 'ANPA_Socios_Colab::volta_comercio( $c )', $v );
		// «Pasar a establecemento colaborador» follows the same rule.
		$p = $this->fn( 'includes/class-anpa-socios-colab-captacion.php', 'pasar_a_colaborador' );
		$this->assertStringContainsString( "list( \$volta, \$vello ) = self::volta( (string) \$r['datos']['email'] );", $p );
		$this->assertStringContainsString( "'volver' === \$volta && ! ANPA_Socios_Colab_Service::reactivar_comercio( \$vello, \$por, false )", $p );
	}

	public function test_a_quiet_reactivation_sends_nothing(): void {
		$r = $this->fn( 'includes/class-anpa-socios-colab-service.php', 'reactivar_comercio' );
		$this->assertStringContainsString( 'public static function reactivar_comercio( int $id, string $por, bool $avisar = true ): bool', $this->src( 'includes/class-anpa-socios-colab-service.php' ) );
		$sae = strpos( $r, "if ( ! \$avisar ) {\n\t\t\treturn true;" );
		$this->assertNotFalse( $sae );
		$this->assertLessThan( strpos( $r, 'ANPA_Socios_Colab_Plantillas::enviar(' ), $sae, 'no «reactivated» email: the welcome goes instead' );
		$this->assertLessThan( strpos( $r, 'self::avisar_xunta(' ), $sae );
		$this->assertLessThan( $sae, strpos( $r, "'comercio_reactivado'" ), 'audited all the same' );
	}

	// ── L7: unapproved images on the full wipe ───────────────────────

	public function test_wipe_deletes_only_the_unapproved_shop_images(): void {
		$GLOBALS['anpa_1117_adxuntos'] = array(
			10 => array( '_anpa_colab_comercio' => '3' ),
			11 => array( '_anpa_colab_comercio' => '3', '_anpa_colab_aprobada' => '1' ),
			12 => array(),
			13 => array( '_anpa_colab_comercio' => '4' ),
			14 => array( '_anpa_colab_aprobada' => '1' ),
		);
		$this->assertSame( 2, ANPA_Socios_Colab_Service::borrar_imaxes_sen_aprobar() );
		$this->assertSame( array( 10, 13 ), $GLOBALS['anpa_1117_borrados'] );
		$this->assertSame( array( 11, 12, 14 ), array_keys( $GLOBALS['anpa_1117_adxuntos'] ), 'approved ones (maybe in a post) and other attachments stay' );
		$args = $GLOBALS['anpa_1117_get_posts_args'];
		$this->assertSame( 'attachment', $args['post_type'] );
		$this->assertSame( -1, $args['posts_per_page'] );
		$this->assertSame( 'ids', $args['fields'] );
		$this->assertSame( 0, ANPA_Socios_Colab_Service::borrar_imaxes_sen_aprobar(), 'nothing left' );
	}

	public function test_the_module_answers_the_wipe_hook(): void {
		$this->assertStringContainsString( "add_action( 'anpa_socios_antes_borrar_todo', array( 'ANPA_Socios_Colab_Service', 'borrar_imaxes_sen_aprobar' ), 10, 0 );", $this->src( 'includes/class-anpa-socios-colab-modulo.php' ) );
	}

	// ── admin_init only for an administrator ─────────────────────────

	public function test_admin_init_is_for_administrators_only(): void {
		$a = $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'admin_init' );
		$this->assertStringStartsWith( "function admin_init(): void {\n\t\tif ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {\n\t\t\treturn;\n\t\t}", $a );
		// The update after a plugin update does not depend on it.
		$m = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		$this->assertStringContainsString( "add_action( 'init', array( __CLASS__, 'actualizar' ) );", $m );
		$u = $this->fn( 'includes/class-anpa-socios-colab-modulo.php', 'actualizar' );
		$this->assertStringContainsString( 'self::esquema_ao_dia();', $u );
		$this->assertStringContainsString( 'self::asegurar_cron();', $u );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::asegurar();', $this->fn( 'includes/class-anpa-socios-colab-service.php', 'aprobar_vencidas' ), 'the hourly job updates the schema itself' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::asegurar();', $this->fn( 'includes/class-anpa-socios-colab-service.php', 'publicas' ), 'and so does the public list' );
	}
}
