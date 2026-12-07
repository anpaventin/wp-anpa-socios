<?php
/**
 * Collaborators network (1.104.0): data access, approvals and notices.
 *
 * 1.105.0 (v2): shop data as proposals, offer images and logos, the
 * permanent family card, the shop key and the point-of-sale operations.
 *
 * @since  1.104.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shops, offers, approvals, cards and uses.
 *
 * @since 1.104.0
 */
final class ANPA_Socios_Colab_Service {

	/** Admin page slug (Colaboradores). */
	const ADMIN_SLUG = 'anpa-socios-colab';

	/** 1.106.0: local day (Y-m-d) the public list's page cache was last cleared. */
	const OPTION_CACHE_DIA = 'anpa_colab_cache_dia';

	/** Images (logo or offer) a shop may upload per hour. */
	const SUBIDAS_HORA = 10;

	/** Largest image a shop may upload, in bytes. */
	const MAX_BYTES_IMAXE = 3145728;

	/** 1.128.0: redirects followed by hand when an image is downloaded from a link. */
	const MAX_SALTOS_IMAXE = 3;

	/** Longest side of a stored image, in pixels. */
	const LADO_IMAXE = 800;

	/** Attachment meta: id of the shop that uploaded it (only those are ever deleted). */
	const META_COMERCIO = '_anpa_colab_comercio';

	/** Attachment meta: the image was approved once (it may be in a post: never deleted). */
	const META_APROBADA = '_anpa_colab_aprobada';

	/** 1.122.0: attachment meta: the link the image was downloaded from. */
	const META_ORIXE = '_anpa_colab_orixe';

	/** 1.122.0: attachment meta: loaded as doubtful (a screenshot or very wide). */
	const META_DUBIDOSA = '_anpa_colab_dubidosa';

	/**
	 * 1.120.0: seconds around a log row logged before 1.120.0 (no use id) in
	 * which its use is looked for (the use is inserted just before the row).
	 */
	const USO_MARXE_SEGUNDOS = 5;

	/**
	 * Read of the members table #1: is anyone of this family a member right
	 * now? Read-only, returns nothing but yes or no.
	 *
	 * @param  int $familia_id Family id.
	 * @return bool
	 */
	public static function familia_de_alta( int $familia_id ): bool {
		global $wpdb;
		if ( $familia_id <= 0 ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only membership check.
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ANPA_Socios_DB::tabela_socios() . " WHERE COALESCE(NULLIF(familia_id, 0), id) = %d AND estado = 'activo' AND rol <> 'master'", $familia_id ) );

		return $n > 0;
	}

	/**
	 * Read of the members table #2 (1.105.0 v2): names and surnames of the
	 * family's adults, only for the family's own card. Read-only.
	 *
	 * @param  int $familia_id Family id.
	 * @return array<int,string>
	 */
	public static function nomes_familia( int $familia_id ): array {
		global $wpdb;
		if ( $familia_id <= 0 ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- read-only, family-scoped.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT nome, apelidos FROM ' . ANPA_Socios_DB::tabela_socios() . " WHERE COALESCE(NULLIF(familia_id, 0), id) = %d AND estado = 'activo' AND rol <> 'master' ORDER BY ( rol_familia = 'secundario' ) ASC, id ASC LIMIT 2", $familia_id ), ARRAY_A );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$n = trim( ANPA_Socios_Colab::texto( (string) ( $r['nome'] ?? '' ) . ' ' . (string) ( $r['apelidos'] ?? '' ), 160 ) );
			if ( '' !== $n ) {
				$out[] = $n;
			}
		}

		return $out;
	}

	// ── Shops ─────────────────────────────────────────────────────────

	/**
	 * Active shop by email (the session principal), or null.
	 *
	 * @param  string $email Shop email.
	 * @return array<string,mixed>|null
	 */
	public static function comercio_activo( string $email ) {
		global $wpdb;
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, nome, email, responsable, telefono, url_web, enderezo, descricion, estado, colabora_ata FROM ' . ANPA_Socios_Colab_DB::comercios() . ' WHERE email = %s LIMIT 1', strtolower( trim( $email ) ) ), ARRAY_A );

		return ( is_array( $row ) && self::en_vigor( $row ) ) ? $row : null;
	}

	/**
	 * 1.109.0: whether a shop is in the network right now: active and its
	 * collaboration not past its last day (even before the hourly job takes
	 * it out). Every public read that decides it uses this.
	 *
	 * @param  array<string,mixed> $c Shop row (estado, colabora_ata).
	 * @return bool
	 */
	public static function en_vigor( array $c ): bool {
		return 'activo' === (string) ( $c['estado'] ?? '' )
			&& ! ANPA_Socios_Colab::colaboracion_rematada( (string) ( $c['colabora_ata'] ?? '' ), self::hoxe() );
	}

	/**
	 * 1.109.0: today in the site time zone.
	 *
	 * @return string Y-m-d.
	 */
	public static function hoxe(): string {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * A shop by id, whatever its state.
	 *
	 * @param  int $id Shop id.
	 * @return array<string,mixed>|null
	 */
	public static function comercio( int $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::comercios() . ' WHERE id = %d', $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * 1.117.0: the shop with this login email, whatever its state, or null.
	 *
	 * @param  string $email Login email.
	 * @return array<string,mixed>|null
	 */
	public static function comercio_por_email( string $email ) {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( '' === $email ) {
			return null;
		}
		// 1.121.0: case-insensitive and trimmed, like every duplicate check of the module.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::comercios() . ' WHERE LOWER( TRIM( email ) ) = %s ORDER BY id ASC LIMIT 1', $email ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Every shop, by name.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function comercios(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- own table, no input.
		$rows = $wpdb->get_results( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::comercios() . ' ORDER BY nome ASC', ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Creates a shop or changes its name / login email (junta only). Every
	 * other datum is the shop's own, sent as a proposal.
	 *
	 * 1.106.0: also the category, when `$d` has it (limpar_comercio() only
	 * returns it when the form sent it, so an edit without it keeps it).
	 *
	 * @param  array<string,string> $d  Clean fields (ANPA_Socios_Colab::limpar_comercio); nome, email and categoria are used.
	 * @param  int                  $id Shop to update (0 = new).
	 * @return int|WP_Error Shop id.
	 */
	public static function gardar_comercio( array $d, int $id = 0 ) {
		global $wpdb;
		$t = ANPA_Socios_Colab_DB::comercios();
		// 1.121.0: the same email in other case or with spaces is the same shop.
		$d['email'] = strtolower( trim( (string) $d['email'] ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$outro = $wpdb->get_row( $wpdb->prepare( "SELECT id, nome FROM {$t} WHERE LOWER( TRIM( email ) ) = %s AND id <> %d LIMIT 1", $d['email'], $id ), ARRAY_A );
		if ( is_array( $outro ) ) {
			/* translators: %s: name of the shop that has that email */
			return new WP_Error( 'anpa_colab_email_dup', sprintf( __( 'Xa hai un establecemento con ese correo («%s»). Non se gardou nada: usa outro correo ou edita ese establecemento.', 'anpa-socios' ), (string) $outro['nome'] ), array( 'status' => 409, 'nome' => (string) $outro['nome'] ) );
		}
		$agora = current_time( 'mysql' );
		$datos = array(
			'nome'           => $d['nome'],
			'email'          => $d['email'],
			'actualizado_en' => $agora,
		);
		if ( array_key_exists( 'categoria', $d ) ) {
			$cat                = (string) $d['categoria'];
			$datos['categoria'] = isset( ANPA_Socios_Colab::categorias()[ $cat ] ) ? $cat : '';
		}
		if ( $id > 0 ) {
			$vello = self::comercio( $id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$ok = $wpdb->update( $t, $datos, array( 'id' => $id ) );
			if ( false !== $ok && is_array( $vello ) && strtolower( (string) $vello['email'] ) !== $d['email'] ) {
				// A new address signs in again; the old one loses its sessions and codes.
				self::pechar_sesions( (string) $vello['email'] );
			}
			if ( false !== $ok && is_array( $vello ) && ( (string) $vello['nome'] !== $d['nome'] || ( isset( $datos['categoria'] ) && (string) ( $vello['categoria'] ?? '' ) !== $datos['categoria'] ) ) ) {
				self::limpar_cache(); // The name and the category are on the public list.
			}
		} else {
			$datos = array_merge(
				$datos,
				array(
					'responsable' => '',
					'telefono'    => '',
					'url_web'     => '',
					'enderezo'    => '',
					'descricion'  => '',
					'estado'      => 'activo',
					'qr_version'  => 1,
					'creado_en'   => $agora,
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$ok = $wpdb->insert( $t, $datos );
			$id = (int) $wpdb->insert_id;
			if ( false !== $ok && $id > 0 ) {
				self::asegurar_qr( array( 'id' => $id, 'qr_version' => 1, 'qr_digest' => '' ) );
			}
		}
		if ( false === $ok || $id <= 0 ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ) );
		}

		return $id;
	}

	/**
	 * 1.123.0: the junta saves the address of a shop (street, lugar, parish,
	 * concello, province), only the fields `$d` has (a form without them keeps
	 * the stored ones). The shop's own changes go through proposals instead.
	 *
	 * @param  int                  $id Shop id.
	 * @param  array<string,string> $d  Clean fields (ANPA_Socios_Colab::limpar_comercio()).
	 * @return bool
	 */
	public static function gardar_enderezo( int $id, array $d ): bool {
		global $wpdb;
		$datos = array();
		foreach ( array( 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia' ) as $k ) {
			if ( array_key_exists( $k, $d ) ) {
				$datos[ $k ] = (string) $d[ $k ];
			}
		}
		if ( array() === $datos || $id <= 0 ) {
			return true;
		}
		$datos['actualizado_en'] = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$ok = $wpdb->update( ANPA_Socios_Colab_DB::comercios(), $datos, array( 'id' => $id ) );
		self::limpar_cache(); // The address may be on the public list.

		return false !== $ok;
	}

	/**
	 * 1.121.0: what of its contact a shop shows to the families (its panel or
	 * the junta). Saved at once, not as a proposal: they are switches, not
	 * data. Only the switches in `$valores` change; the public list is
	 * cleared from the cache when one does.
	 *
	 * @param  int                $id      Shop id.
	 * @param  array<string,bool> $valores publicar_telefono / publicar_enderezo / publicar_email => on.
	 * @param  string             $por     Email of who changed it.
	 * @param  string             $tipo    Audit actor type ('comercio' or 'admin').
	 * @return bool
	 */
	public static function gardar_publicar( int $id, array $valores, string $por, string $tipo = 'admin' ): bool {
		global $wpdb;
		$datos = array();
		foreach ( array_keys( ANPA_Socios_Colab::PUBLICAR ) as $k ) {
			if ( array_key_exists( $k, $valores ) ) {
				$datos[ $k ] = $valores[ $k ] ? 1 : 0;
			}
		}
		$vello = $id > 0 ? self::comercio( $id ) : null;
		if ( null === $vello || array() === $datos ) {
			return false;
		}
		$cambia = false;
		foreach ( $datos as $k => $v ) {
			$cambia = $cambia || (int) ( $vello[ $k ] ?? 0 ) !== $v;
		}
		if ( ! $cambia ) {
			return true;
		}
		$fmt                     = array_fill( 0, count( $datos ), '%d' );
		$datos['actualizado_en'] = current_time( 'mysql' );
		$fmt[]                   = '%s';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$n = $wpdb->update( ANPA_Socios_Colab_DB::comercios(), $datos, array( 'id' => $id ), $fmt, array( '%d' ) );
		if ( false === $n ) {
			return false;
		}
		self::limpar_cache(); // The public list shows them.
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), $tipo, 'comercio_colab', (string) $id, 'contacto_publico' );

		return true;
	}

	/**
	 * Activates or deactivates a shop. A deactivated shop cannot sign in, its
	 * key stops working at the till and its offers leave the public list.
	 *
	 * 1.109.0: legacy path (the admin uses dar_baixa_comercio() and
	 * reactivar_comercio()). 'activo' empties the removal columns like
	 * reactivar_comercio() (no email); 'inactivo' of an active shop records a
	 * removal by the junta without a reason and sends no email.
	 *
	 * @param  int    $id     Shop id.
	 * @param  string $estado 'activo' or 'inactivo'.
	 * @return bool
	 */
	public static function estado_comercio( int $id, string $estado ): bool {
		global $wpdb;
		$estado = 'activo' === $estado ? 'activo' : 'inactivo';
		$c      = self::comercio( $id );
		if ( null === $c ) {
			return false;
		}
		$datos = array( 'estado' => $estado, 'actualizado_en' => current_time( 'mysql' ) );
		if ( 'activo' === $estado ) {
			$datos = array_merge( $datos, self::sen_baixa( $c ) );
		} elseif ( 'activo' === (string) $c['estado'] ) {
			$datos = array_merge( $datos, array( 'baixa_tipo' => 'xunta', 'baixa_motivo' => '', 'baixa_texto' => '', 'baixa_ts' => time(), 'baixa_por' => '' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$ok = false !== $wpdb->update( ANPA_Socios_Colab_DB::comercios(), $datos, array( 'id' => $id ) );
		if ( $ok && 'inactivo' === $estado ) {
			self::pechar_sesions( (string) $c['email'] );
		}
		if ( $ok && $estado !== (string) $c['estado'] ) {
			self::contactos_do_comercio( $id, 'activo' === $estado );
		}
		self::limpar_cache();

		return $ok;
	}

	/**
	 * 1.117.0: the contacts of the registry linked to a shop follow it: when
	 * it leaves the network (any removal) a contact marked «Colaborador» goes
	 * back to «Contactado» (it was contacted and collaborated; it no longer
	 * does) and keeps the link, so «Pasar a establecemento colaborador» and
	 * the link of a new application work again; when the shop comes back,
	 * they are «Colaborador» again. Best-effort: never throws.
	 *
	 * @param  int  $comercio_id Shop id.
	 * @param  bool $volve       True = the shop is back in the network.
	 * @return void
	 */
	private static function contactos_do_comercio( int $comercio_id, bool $volve ): void {
		if ( $comercio_id <= 0 || ! class_exists( 'ANPA_Socios_Colab_Captacion' ) ) {
			return;
		}
		try {
			ANPA_Socios_Colab_Captacion::contactos_seguen_comercio( $comercio_id, $volve );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	// ── Collaboration period and removals (1.109.0) ───────────────────

	/**
	 * Sets (or clears) the last day of a shop's collaboration.
	 *
	 * @param  int    $id   Shop id.
	 * @param  string $ata  Last day included, 'Y-m-d', or '' (no end date).
	 * @param  string $por  Admin or shop email.
	 * @param  string $quen 'admin' or 'comercio' (then the junta is told).
	 * @return true|WP_Error
	 */
	public static function fixar_remate( int $id, string $ata, string $por, string $quen = 'admin' ) {
		global $wpdb;
		$c = self::comercio( $id );
		if ( null === $c ) {
			return new WP_Error( 'anpa_colab_non_existe', __( 'Non existe ese comercio.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$r = ANPA_Socios_Colab::limpar_data_remate( $ata, self::hoxe() );
		if ( '' !== $r['erro'] ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', $r['erro'], array( 'status' => 400, 'fields' => array( 'ata' => $r['erro'] ) ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$ok = $wpdb->update( ANPA_Socios_Colab_DB::comercios(), array( 'colabora_ata' => $r['valor'], 'actualizado_en' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		if ( false === $ok ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$propio = 'comercio' === $quen;
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), $propio ? 'comercio' : 'admin', 'comercio_colab', (string) $id, 'remate_fixado' );
		self::limpar_cache();
		// One notice a day per shop at most: the panel must not be a way to
		// fill the junta's inbox.
		if ( $propio && (string) ( $c['colabora_ata'] ?? '' ) !== $r['valor'] && false === get_transient( 'anpa_colab_remate_aviso_' . $id ) ) {
			set_transient( 'anpa_colab_remate_aviso_' . $id, 1, DAY_IN_SECONDS );
			self::avisar_xunta_remate( (string) $c['nome'], $r['valor'] );
		}

		return true;
	}

	/**
	 * Takes a shop out of the network: it can no longer sign in, its till key
	 * stops working and its offers leave the public list. The shop is always
	 * told by email.
	 *
	 * @param  int    $id     Shop id.
	 * @param  string $tipo   One of ANPA_Socios_Colab::TIPOS_BAIXA.
	 * @param  string $motivo Slug of ANPA_Socios_Colab::motivos_baixa() or ''.
	 * @param  string $texto  Written reason (plain text) or ''.
	 * @param  string $por    Admin email, the shop's own email or 'auto'.
	 * @return bool True when this call removed the shop.
	 */
	public static function dar_baixa_comercio( int $id, string $tipo, string $motivo, string $texto, string $por ): bool {
		global $wpdb;
		if ( ! in_array( $tipo, ANPA_Socios_Colab::TIPOS_BAIXA, true ) ) {
			return false;
		}
		$c = self::comercio( $id );
		if ( null === $c || 'activo' !== (string) $c['estado'] ) {
			return false;
		}
		$motivo = isset( ANPA_Socios_Colab::motivos_baixa()[ $motivo ] ) ? $motivo : '';
		$texto  = ANPA_Socios_Colab::texto( $texto, ANPA_Socios_Colab::BAIXA_TEXTO_MAX );
		$por    = strtolower( trim( $por ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; only from the active state.
		$n = $wpdb->update(
			ANPA_Socios_Colab_DB::comercios(),
			array(
				'estado'         => 'inactivo',
				'baixa_tipo'     => $tipo,
				'baixa_motivo'   => $motivo,
				'baixa_texto'    => $texto,
				'baixa_ts'       => time(),
				'baixa_por'      => ANPA_Socios_Colab::texto( $por, 190 ),
				'actualizado_en' => current_time( 'mysql' ),
			),
			array( 'id' => $id, 'estado' => 'activo' )
		);
		if ( 1 !== (int) $n ) {
			return false;
		}
		self::pechar_sesions( (string) $c['email'] );
		self::limpar_cache();
		self::contactos_do_comercio( $id, false );
		$propio = '' !== $por && strtolower( (string) $c['email'] ) === $por;
		if ( 'auto' === $por ) {
			ANPA_Socios_Admin_Shared::write_audit_actor( 'sistema', 'sistema', 'comercio_colab', (string) $id, 'comercio_baixa_' . $tipo );
		} else {
			ANPA_Socios_Admin_Shared::write_audit_actor( $por, $propio ? 'comercio' : 'admin', 'comercio_colab', (string) $id, 'comercio_baixa_' . $tipo );
		}
		self::avisar_comercio_baixa( $c, $tipo, $motivo, $texto );
		if ( 'propia' === $tipo && $propio ) {
			self::avisar_xunta_baixa( (string) $c['nome'] );
		}
		if ( 'xunta' === $tipo ) {
			self::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS, '', '', __( 'A xunta deu de baixa un establecemento colaborador', 'anpa-socios' ), __( 'O establecemento recibiu o correo co motivo e as súas vantaxes xa non están dispoñibles.', 'anpa-socios' ), 'establecementos' );
		} elseif ( 'remate' === $tipo ) {
			$html = '<h2>' . esc_html__( 'Rematou a colaboración dun establecemento', 'anpa-socios' ) . '</h2>'
				/* translators: %s: shop name */
				. '<p>' . esc_html( sprintf( __( '%s chegou á data de fin da súa colaboración e saíu da Rede. Recibiu un correo e as súas vantaxes xa non están dispoñibles.', 'anpa-socios' ), (string) $c['nome'] ) ) . '</p>'
				. '<p><a href="' . esc_url( self::admin_url() ) . '">' . esc_html__( 'Ver os establecementos', 'anpa-socios' ) . '</a></p>';
			/* translators: %s: association name */
			self::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS, sprintf( __( 'Rematou a colaboración dun establecemento — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html, __( 'Rematou a colaboración dun establecemento', 'anpa-socios' ), __( 'Chegou a súa data de fin e saíu da Rede.', 'anpa-socios' ), 'establecementos' );
		}

		return true;
	}

	/**
	 * Brings a removed shop back: active, without removal data, and without
	 * an end date that has already passed.
	 *
	 * 1.109.0: `$por` 'ligazon' = the shop came back itself with the signed
	 * link of the start-of-course email (audited as the shop, other email).
	 *
	 * 1.117.0: the contacts of the registry linked to the shop are
	 * «Colaborador» again. `$avisar` false: no email to the shop and no
	 * notice to the junta (an approved application or «Pasar a establecemento
	 * colaborador» that brings the shop back send their own).
	 *
	 * @param  int    $id     Shop id.
	 * @param  string $por    Admin email, or 'ligazon'.
	 * @param  bool   $avisar Send the «reactivated» email and the junta notice.
	 * @return bool True when this call reactivated the shop.
	 */
	public static function reactivar_comercio( int $id, string $por, bool $avisar = true ): bool {
		global $wpdb;
		$c = self::comercio( $id );
		if ( null === $c || 'inactivo' !== (string) $c['estado'] ) {
			return false;
		}
		$ligazon = 'ligazon' === $por;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; only from the inactive state.
		$n = $wpdb->update(
			ANPA_Socios_Colab_DB::comercios(),
			array_merge( array( 'estado' => 'activo', 'actualizado_en' => current_time( 'mysql' ) ), self::sen_baixa( $c ) ),
			array( 'id' => $id, 'estado' => 'inactivo' )
		);
		if ( 1 !== (int) $n ) {
			return false;
		}
		if ( $ligazon ) {
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( (string) $c['email'] ), 'comercio', 'comercio_colab', (string) $id, 'comercio_reactivado' );
		} else {
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'comercio_colab', (string) $id, 'comercio_reactivado' );
		}
		self::limpar_cache();
		self::contactos_do_comercio( $id, true );
		if ( ! $avisar ) {
			return true;
		}
		// 1.114.0 (paso 3): templates colab_reactivado_ligazon / colab_reactivado_xunta.
		ANPA_Socios_Colab_Plantillas::enviar( (string) $c['email'], ANPA_Socios_Colab_Plantillas::reactivado( $ligazon ) );
		if ( ! $ligazon ) {
			self::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS, '', '', __( 'A xunta reactivou un establecemento colaborador', 'anpa-socios' ), __( 'Volve estar na Rede coas vantaxes que tiña.', 'anpa-socios' ), 'establecementos' );
		}

		return true;
	}

	/**
	 * Takes out every active shop whose collaboration is past its last day
	 * (from the module's hourly clean-up; at most 50 per run).
	 *
	 * @return int Shops taken out.
	 */
	public static function rematar_colaboracions(): int {
		global $wpdb;
		$hoxe = self::hoxe();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, colabora_ata FROM ' . ANPA_Socios_Colab_DB::comercios() . " WHERE estado = 'activo' AND colabora_ata <> '' AND colabora_ata < %s ORDER BY id ASC LIMIT 50", $hoxe ), ARRAY_A );
		$n    = 0;
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( ANPA_Socios_Colab::colaboracion_rematada( (string) $r['colabora_ata'], $hoxe ) && self::dar_baixa_comercio( (int) $r['id'], 'remate', '', '', 'auto' ) ) {
				++$n;
			}
		}

		return $n;
	}

	/**
	 * 1.109.0: retention. ANPA_Socios_Colab::MESES_TRAS_BAIXA months after a
	 * removal (hourly, at most 20 shops per run):
	 *
	 * - a shop that left by itself or by its end date is deleted with what
	 *   belongs only to it: offers, the module's own unapproved images, its
	 *   sessions and login codes, its proposal and its applications to join;
	 *   registry contacts keep their row without the link. The uses and checks
	 *   logs keep their rows (a shop id, no personal data);
	 * - a shop the junta removed keeps only its name, email, category, state,
	 *   the removal and the agreement version it accepted (so the junta still
	 *   recognises it if it applies again); its offers go and `depurado` = 1.
	 *
	 * 1.109.0: both delete the signed paper agreement (private file).
	 *
	 * A legacy inactive shop without a removal time is never touched.
	 *
	 * @return int Shops processed.
	 */
	public static function purgar_baixas(): int {
		global $wpdb;
		$corte = ANPA_Socios_Colab::corte_retencion( time() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::comercios() . " WHERE estado = 'inactivo' AND baixa_ts > 0 AND baixa_ts < %d AND depurado = 0 AND baixa_tipo IN ( 'xunta', 'propia', 'remate' ) ORDER BY baixa_ts ASC, id ASC LIMIT 20", $corte ), ARRAY_A );
		$n    = 0;
		foreach ( is_array( $rows ) ? $rows : array() as $c ) {
			if ( ! ANPA_Socios_Colab::retencion_vencida( (int) $c['baixa_ts'], time() ) ) {
				continue;
			}
			$ok = 'xunta' === (string) $c['baixa_tipo'] ? self::depurar_comercio( $c ) : self::eliminar_por_retencion( $c );
			if ( $ok ) {
				++$n;
			}
		}

		return $n;
	}

	/**
	 * 1.109.0: deletes a shop that left by itself, MESES_TRAS_BAIXA months later.
	 *
	 * @param  array<string,mixed> $c Shop row.
	 * @return bool True when this call deleted it.
	 */
	private static function eliminar_por_retencion( array $c ): bool {
		global $wpdb;
		$id      = (int) $c['id'];
		$ofertas = self::ofertas_de( $id );
		// One conditional statement: a shop reactivated meanwhile is never deleted.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ANPA_Socios_Colab_DB::comercios() . " WHERE id = %d AND estado = 'inactivo' AND depurado = 0 AND baixa_ts = %d", $id, (int) $c['baixa_ts'] ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		self::borrar_ofertas_comercio( $id, $ofertas );
		self::borrar_imaxes_comercio( $c );
		self::borrar_documento_acordo( $c );
		self::pechar_sesions( (string) $c['email'] );
		$s  = ANPA_Socios_Colab_DB::solicitudes();
		$ct = ANPA_Socios_Colab_DB::contactos();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own tables; the ids are integers.
		$sol = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$s} WHERE comercio_id = %d", $id ) );
		$sol = array_values( array_filter( array_map( 'intval', is_array( $sol ) ? $sol : array() ) ) );
		if ( array() !== $sol ) {
			$lista = implode( ',', $sol );
			$wpdb->query( "UPDATE {$ct} SET solicitude_id = 0 WHERE solicitude_id IN ( {$lista} )" );
			$wpdb->query( "DELETE FROM {$s} WHERE id IN ( {$lista} )" );
		}
		// 1.117.0: a contact still marked «Colaborador» is «Contactado» once its shop is gone.
		$wpdb->query( $wpdb->prepare( "UPDATE {$ct} SET comercio_id = 0, estado = IF( estado = 'colaborador', 'contactado', estado ) WHERE comercio_id = %d", $id ) );
		// phpcs:enable
		ANPA_Socios_Admin_Shared::write_audit_actor( 'sistema', 'sistema', 'comercio_colab', (string) $id, 'comercio_eliminado_retencion' );
		self::limpar_cache();

		return true;
	}

	/**
	 * 1.109.0: reduces a shop the junta removed to what lets the junta
	 * recognise it, MESES_TRAS_BAIXA months later.
	 *
	 * @param  array<string,mixed> $c Shop row.
	 * @return bool True when this call reduced it.
	 */
	private static function depurar_comercio( array $c ): bool {
		global $wpdb;
		$id      = (int) $c['id'];
		$ofertas = self::ofertas_de( $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; only from the state read.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::comercios() . " SET responsable = '', telefono = '', url_web = '', instagram = '', publicar_telefono = 0, publicar_enderezo = 0, publicar_email = 0, enderezo = '', lugar = '', parroquia = '', concello = '', provincia = '', descricion = '', logo_id = 0, cubertos = 0, proposta = NULL, proposta_ts = 0, proposta_manual = 0, proposta_motivo = '', acordo_persoa = '', acordo_doc = '', acordo_ligazon = '', volver_nonce = '', depurado = 1, actualizado_en = %s WHERE id = %d AND estado = 'inactivo' AND depurado = 0 AND baixa_ts = %d", current_time( 'mysql' ), $id, (int) $c['baixa_ts'] ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		self::borrar_ofertas_comercio( $id, $ofertas );
		self::borrar_imaxes_comercio( $c );
		self::borrar_documento_acordo( $c );
		self::pechar_sesions( (string) $c['email'] );
		// Its applications to join carry the contact person's data.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ANPA_Socios_Colab_DB::solicitudes() . ' WHERE comercio_id = %d', $id ) );
		ANPA_Socios_Admin_Shared::write_audit_actor( 'sistema', 'sistema', 'comercio_colab', (string) $id, 'comercio_depurado' );

		return true;
	}

	/**
	 * 1.109.0: deletes the signed paper agreement of a shop (a private file
	 * with a signature and a name), by the name read before its row changed.
	 *
	 * @param  array<string,mixed> $c Shop row.
	 * @return void
	 */
	private static function borrar_documento_acordo( array $c ): void {
		$doc = (string) ( $c['acordo_doc'] ?? '' );
		if ( '' !== $doc && class_exists( 'ANPA_Socios_Colab_Captacion' ) ) {
			ANPA_Socios_Colab_Captacion::borrar_ficheiro_acordo( $doc );
		}
	}

	/**
	 * Deletes the offers of a shop and their images (only the module's own
	 * unapproved uploads: an approved one may be in a published post).
	 *
	 * @param  int                             $id      Shop id.
	 * @param  array<int,array<string,mixed>> $ofertas Its offers, read before.
	 * @return void
	 */
	private static function borrar_ofertas_comercio( int $id, array $ofertas ): void {
		global $wpdb;
		foreach ( $ofertas as $o ) {
			self::borrar_imaxe_non_aprobada( (int) ( $o['imaxe_id'] ?? 0 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$wpdb->delete( ANPA_Socios_Colab_DB::ofertas(), array( 'comercio_id' => $id ), array( '%d' ) );
	}

	/**
	 * The logo of a shop and the one of its proposal (the module's helper
	 * keeps an approved image, which may be in a published post).
	 *
	 * @param  array<string,mixed> $c Shop row (before).
	 * @return void
	 */
	private static function borrar_imaxes_comercio( array $c ): void {
		$p = self::proposta( $c );
		self::borrar_imaxe_non_aprobada( (int) ( $c['logo_id'] ?? 0 ) );
		if ( null !== $p && $p['logo_id'] > 0 && $p['logo_id'] !== (int) ( $c['logo_id'] ?? 0 ) ) {
			self::borrar_imaxe_non_aprobada( $p['logo_id'] );
		}
	}

	/**
	 * The collaboration period and the removal of a shop, for the panels.
	 *
	 * @param  array<string,mixed> $c Shop row.
	 * @return array{activa:bool,ata:string,texto:string,baixa_tipo:string,baixa_motivo:string,baixa_motivo_texto:string,baixa_texto:string,baixa_ts:int,pode_volver:bool}
	 */
	public static function colaboracion( array $c ): array {
		$ata     = ANPA_Socios_Colab::data( (string) ( $c['colabora_ata'] ?? '' ) );
		$tipo    = in_array( (string) ( $c['baixa_tipo'] ?? '' ), ANPA_Socios_Colab::TIPOS_BAIXA, true ) ? (string) $c['baixa_tipo'] : '';
		$motivo  = (string) ( $c['baixa_motivo'] ?? '' );
		$motivos = ANPA_Socios_Colab::motivos_baixa();
		$activa  = 'activo' === (string) ( $c['estado'] ?? '' );

		return array(
			'activa'             => $activa,
			'ata'                => $ata,
			'texto'              => ANPA_Socios_Colab::texto_colaboracion( $ata ),
			'baixa_tipo'         => $tipo,
			'baixa_motivo'       => isset( $motivos[ $motivo ] ) ? $motivo : '',
			'baixa_motivo_texto' => (string) ( $motivos[ $motivo ] ?? '' ),
			'baixa_texto'        => (string) ( $c['baixa_texto'] ?? '' ),
			'baixa_ts'           => (int) ( $c['baixa_ts'] ?? 0 ),
			'pode_volver'        => ! $activa && in_array( $tipo, array( 'propia', 'remate' ), true ),
		);
	}

	/**
	 * Columns that undo a removal (and drop an end date already past).
	 *
	 * @param  array<string,mixed> $c Shop row.
	 * @return array<string,string|int>
	 */
	private static function sen_baixa( array $c ): array {
		$datos = array( 'baixa_tipo' => '', 'baixa_motivo' => '', 'baixa_texto' => '', 'baixa_ts' => 0, 'baixa_por' => '' );
		// 1.109.0: a pending «come back» link stops working, and a shop whose
		// data was reduced by the retention is a normal shop again.
		$datos['volver_nonce'] = '';
		$datos['depurado']     = 0;
		if ( ANPA_Socios_Colab::colaboracion_rematada( (string) ( $c['colabora_ata'] ?? '' ), self::hoxe() ) ) {
			$datos['colabora_ata'] = '';
		}

		return $datos;
	}

	/**
	 * Removes the sessions and login codes of a shop address.
	 *
	 * @param  string $email Shop email.
	 * @return void
	 */
	public static function pechar_sesions( string $email ): void {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own tables.
		$wpdb->delete( ANPA_Socios_Colab_DB::sesions(), array( 'email' => $email ), array( '%s' ) );
		$wpdb->delete( ANPA_Socios_Colab_DB::codigos(), array( 'email' => $email ), array( '%s' ) );
		// phpcs:enable
	}

	// ── Shop data proposals ───────────────────────────────────────────

	/**
	 * The shop's proposal (pending or not approved), or null.
	 *
	 * @param  array<string,mixed> $c Shop row.
	 * @return array{campos:array<string,string>,logo_id:int,enviada_ts:int}|null
	 */
	public static function proposta( array $c ) {
		$j = json_decode( (string) ( $c['proposta'] ?? '' ), true );
		if ( ! is_array( $j ) ) {
			return null;
		}
		$campos = array();
		foreach ( ANPA_Socios_Colab::campos_perfil() as $k ) {
			$campos[ $k ] = isset( $j['campos'][ $k ] ) && is_scalar( $j['campos'][ $k ] ) ? (string) $j['campos'][ $k ] : (string) ( $c[ $k ] ?? '' );
		}

		return array(
			'campos'     => $campos,
			'logo_id'    => max( 0, (int) ( $j['logo_id'] ?? 0 ) ),
			'enviada_ts' => max( 0, (int) ( $j['enviada_ts'] ?? 0 ) ),
		);
	}

	/**
	 * Shops with a proposal waiting for the junta, oldest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function propostas_pendentes(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- own table, no input.
		$rows = $wpdb->get_results( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::comercios() . ' WHERE proposta_ts > 0 ORDER BY proposta_ts ASC, id ASC', ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The shop proposes its data. Until the junta (or the hours rule) approves
	 * it, the public list keeps the last approved version.
	 *
	 * @param  int                  $comercio_id Shop id (from the session).
	 * @param  array<string,string> $campos      Clean fields (ANPA_Socios_Colab::limpar_perfil).
	 * @return true|WP_Error
	 */
	public static function propor_datos( int $comercio_id, array $campos ) {
		$c = self::comercio( $comercio_id );
		if ( null === $c ) {
			return new WP_Error( 'anpa_colab_non_atopado', __( 'Non se atopou o comercio.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		if ( ! self::contar_gardado( $comercio_id ) ) {
			return self::erro_limite();
		}
		$p           = self::proposta( $c ) ?? array( 'logo_id' => (int) $c['logo_id'] );
		$antes       = (array) ( $p['campos'] ?? array() );
		$p['campos'] = array();
		foreach ( ANPA_Socios_Colab::campos_perfil() as $k ) {
			// 1.106.0: a field not sent (an older client without `categoria`) keeps its value.
			$p['campos'][ $k ] = array_key_exists( $k, $campos ) ? (string) $campos[ $k ] : (string) ( $antes[ $k ] ?? $c[ $k ] ?? '' );
		}

		return self::gardar_proposta( $c, $p );
	}

	/**
	 * A new logo for the shop's proposal (the attachment comes from recibir_imaxe()).
	 *
	 * @param  int $comercio_id   Shop id (from the session).
	 * @param  int $attachment_id Re-encoded image.
	 * @return true|WP_Error
	 */
	public static function propor_logo( int $comercio_id, int $attachment_id ) {
		$c = self::comercio( $comercio_id );
		if ( null === $c ) {
			return new WP_Error( 'anpa_colab_non_atopado', __( 'Non se atopou o comercio.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$p = self::proposta( $c );
		if ( null === $p ) {
			$p = array( 'campos' => array(), 'logo_id' => (int) $c['logo_id'] );
			foreach ( ANPA_Socios_Colab::campos_perfil() as $k ) {
				$p['campos'][ $k ] = (string) ( $c[ $k ] ?? '' );
			}
		}
		$vello        = (int) $p['logo_id'];
		$p['logo_id'] = $attachment_id;
		$r            = self::gardar_proposta( $c, $p );
		if ( true === $r && $vello > 0 && $vello !== $attachment_id && $vello !== (int) $c['logo_id'] ) {
			self::borrar_imaxe_non_aprobada( $vello );
		}

		return $r;
	}

	/**
	 * The shop withdraws its proposal (pending or not approved).
	 *
	 * @param  int $comercio_id Shop id (from the session).
	 * @return bool
	 */
	public static function retirar_proposta( int $comercio_id ): bool {
		global $wpdb;
		$c = self::comercio( $comercio_id );
		$p = null === $c ? null : self::proposta( $c );
		if ( null === $p ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::comercios() . " SET proposta = NULL, proposta_ts = 0, proposta_motivo = '', actualizado_en = %s WHERE id = %d", current_time( 'mysql' ), $comercio_id ) );
		if ( $p['logo_id'] > 0 && $p['logo_id'] !== (int) $c['logo_id'] ) {
			self::borrar_imaxe_non_aprobada( $p['logo_id'] );
		}

		return false !== $n;
	}

	/**
	 * Approves or rejects the shop's PENDING proposal (junta or the hours rule).
	 * One conditional statement on the version read, so the cron and an admin
	 * cannot both resolve it and an admin never resolves a version they did not see.
	 *
	 * @param  int    $id      Shop id.
	 * @param  bool   $aprobar Approve (true) or not (false).
	 * @param  string $por     An admin email or 'auto'.
	 * @param  string $motivo  Reason shown to the shop (rejections).
	 * @param  int    $vista   `proposta_ts` of the version the junta saw (0 = any).
	 * @return bool True when this call changed the shop.
	 */
	public static function resolver_proposta( int $id, bool $aprobar, string $por, string $motivo = '', int $vista = 0 ): bool {
		global $wpdb;
		$c = self::comercio( $id );
		if ( null === $c || (int) $c['proposta_ts'] <= 0 ) {
			return false;
		}
		$version = (int) $c['proposta_ts'];
		if ( $vista > 0 && $vista !== $version ) {
			return false;
		}
		$p = self::proposta( $c );
		if ( null === $p ) {
			return false;
		}
		$motivo = ANPA_Socios_Colab::texto( $motivo, 300 );
		if ( $aprobar ) {
			$datos = array_merge(
				$p['campos'],
				array(
					'logo_id'         => $p['logo_id'],
					'cubertos'        => 1,
					'proposta'        => null,
					'proposta_ts'     => 0,
					'proposta_manual' => 0,
					'proposta_motivo' => '',
					'actualizado_en'  => current_time( 'mysql' ),
				)
			);
		} else {
			$datos = array(
				'proposta_ts'     => 0,
				'proposta_manual' => 1,
				'proposta_motivo' => $motivo,
				'actualizado_en'  => current_time( 'mysql' ),
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; only from the version read.
		$n = $wpdb->update( ANPA_Socios_Colab_DB::comercios(), $datos, array( 'id' => $id, 'proposta_ts' => $version ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		if ( $aprobar ) {
			self::marcar_imaxe_aprobada( $p['logo_id'] );
			self::limpar_cache();
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( 'auto' === $por ? 'sistema' : strtolower( $por ), 'auto' === $por ? 'sistema' : 'admin', 'comercio_colab', (string) $id, $aprobar ? 'proposta_aprobada' : 'proposta_rexeitada' );
		self::avisar_comercio_proposta( $c, $aprobar, $motivo );

		return true;
	}

	// ── Shop key (QR at the till) ─────────────────────────────────────

	/**
	 * The shop's key (what its QR carries after «#k=»).
	 *
	 * @param  array<string,mixed> $c Shop row (id, qr_version).
	 * @return string
	 */
	public static function clave_comercio( array $c ): string {
		return ANPA_Socios_Colab::clave_comercio( (int) $c['id'], max( 1, (int) ( $c['qr_version'] ?? 1 ) ), self::segredo( 'comercio' ) );
	}

	/**
	 * Makes sure the stored lookup digest matches the shop's current key
	 * (new shops, shops from 1.104.0, or after the site salts changed).
	 *
	 * @param  array<string,mixed> $c Shop row (id, qr_version, qr_digest).
	 * @return void
	 */
	public static function asegurar_qr( array $c ): void {
		global $wpdb;
		$d = ANPA_Socios_Colab::digest( self::clave_comercio( $c ), self::segredo( 'caixa' ) );
		if ( hash_equals( $d, (string) ( $c['qr_digest'] ?? '' ) ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$wpdb->update( ANPA_Socios_Colab_DB::comercios(), array( 'qr_digest' => $d ), array( 'id' => (int) $c['id'] ) );
	}

	/**
	 * A new shop key: the old QR stops working.
	 *
	 * @param  int $id Shop id (from the session).
	 * @return bool
	 */
	public static function renovar_qr( int $id ): bool {
		global $wpdb;
		$c = self::comercio( $id );
		if ( null === $c ) {
			return false;
		}
		$vella = max( 1, (int) $c['qr_version'] );
		$nova  = $vella >= 65535 ? 1 : $vella + 1;
		$d     = ANPA_Socios_Colab::digest( self::clave_comercio( array( 'id' => $id, 'qr_version' => $nova ) ), self::segredo( 'caixa' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; only from the version read.
		$n = $wpdb->update( ANPA_Socios_Colab_DB::comercios(), array( 'qr_version' => $nova, 'qr_digest' => $d ), array( 'id' => $id, 'qr_version' => $vella ) );

		return 1 === (int) $n;
	}

	/**
	 * The ACTIVE shop a till key belongs to, or null. Found through the keyed
	 * digest of the key (never the key itself), then compared in constant time.
	 *
	 * @param  string $clave Key, stored form ('' = none).
	 * @return array{id:int,nome:string}|null
	 */
	public static function comercio_por_clave( string $clave ) {
		global $wpdb;
		$d = ANPA_Socios_Colab::digest( '' !== $clave ? $clave : 'x', self::segredo( 'caixa' ) );
		if ( '' === $clave || ! ANPA_Socios_Colab_DB::activo() ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, nome, estado, colabora_ata, qr_digest FROM ' . ANPA_Socios_Colab_DB::comercios() . ' WHERE qr_digest = %s LIMIT 1', $d ), ARRAY_A );
		if ( ! is_array( $row ) || ! hash_equals( (string) $row['qr_digest'], $d ) || ! self::en_vigor( $row ) ) {
			return null;
		}

		return array( 'id' => (int) $row['id'], 'nome' => (string) $row['nome'] );
	}

	// ── Family card ───────────────────────────────────────────────────

	/**
	 * The family's card (created on first call): its current code and settings.
	 *
	 * @param  int $familia_id Family id.
	 * @return array{codigo:string,version:int,recibir_correo:bool}|null
	 */
	public static function carne( int $familia_id ) {
		global $wpdb;
		if ( $familia_id <= 0 ) {
			return null;
		}
		$t   = ANPA_Socios_Colab_DB::familias();
		$row = self::fila_carne( $familia_id );
		if ( null === $row ) {
			$codigo = ANPA_Socios_Colab::codigo_familia( $familia_id, 1, self::segredo( 'familia' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; two first calls at once create one row.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} ( familia_id, qr_version, codigo_digest, sen_correo, creado_ts, actualizado_ts ) VALUES ( %d, 1, %s, 0, %d, %d )", $familia_id, ANPA_Socios_Colab::digest( $codigo, self::segredo( 'carne' ) ), time(), time() ) );
			$row = self::fila_carne( $familia_id );
			if ( null === $row ) {
				return null;
			}
		}
		$version = max( 1, (int) $row['qr_version'] );
		$codigo  = ANPA_Socios_Colab::codigo_familia( $familia_id, $version, self::segredo( 'familia' ) );
		$d       = ANPA_Socios_Colab::digest( $codigo, self::segredo( 'carne' ) );
		if ( ! hash_equals( $d, (string) $row['codigo_digest'] ) ) {
			// The site salts changed: the code is derived again, keep finding it.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$wpdb->update( $t, array( 'codigo_digest' => $d, 'actualizado_ts' => time() ), array( 'familia_id' => $familia_id ) );
		}

		return array(
			'codigo'         => $codigo,
			'version'        => $version,
			'recibir_correo' => 1 !== (int) $row['sen_correo'],
		);
	}

	/**
	 * A new card for the family: the old QR stops working.
	 *
	 * @param  int $familia_id Family id.
	 * @return bool
	 */
	public static function renovar_carne( int $familia_id ): bool {
		global $wpdb;
		if ( null === self::carne( $familia_id ) ) {
			return false;
		}
		$row   = self::fila_carne( $familia_id );
		$vella = max( 1, (int) ( $row['qr_version'] ?? 1 ) );
		$nova  = $vella >= 65535 ? 1 : $vella + 1;
		$d     = ANPA_Socios_Colab::digest( ANPA_Socios_Colab::codigo_familia( $familia_id, $nova, self::segredo( 'familia' ) ), self::segredo( 'carne' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; only from the version read.
		$n = $wpdb->update( ANPA_Socios_Colab_DB::familias(), array( 'qr_version' => $nova, 'codigo_digest' => $d, 'actualizado_ts' => time() ), array( 'familia_id' => $familia_id, 'qr_version' => $vella ) );

		return 1 === (int) $n;
	}

	/**
	 * Family id a card code belongs to (0 = unknown code). Says nothing about
	 * whether the family is a member: see familia_de_alta().
	 *
	 * @param  string $codigo Code, stored form ('' = none).
	 * @return int
	 */
	public static function familia_por_codigo( string $codigo ): int {
		global $wpdb;
		$d = ANPA_Socios_Colab::digest( '' !== $codigo ? $codigo : 'x', self::segredo( 'carne' ) );
		if ( '' === $codigo ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT familia_id, codigo_digest FROM ' . ANPA_Socios_Colab_DB::familias() . ' WHERE codigo_digest = %s LIMIT 1', $d ), ARRAY_A );
		if ( ! is_array( $row ) || ! hash_equals( (string) $row['codigo_digest'], $d ) ) {
			return 0;
		}

		return (int) $row['familia_id'];
	}

	/**
	 * The family receives (or not) the weekly offers email.
	 *
	 * @param  int  $familia_id Family id.
	 * @param  bool $recibir    True = receive it.
	 * @return bool
	 */
	public static function recibir_correo( int $familia_id, bool $recibir ): bool {
		global $wpdb;
		if ( null === self::carne( $familia_id ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		return false !== $wpdb->update( ANPA_Socios_Colab_DB::familias(), array( 'sen_correo' => $recibir ? 0 : 1, 'actualizado_ts' => time() ), array( 'familia_id' => $familia_id ) );
	}

	/**
	 * Families that asked not to receive the weekly offers email.
	 *
	 * @return array<int,int> Family ids.
	 */
	public static function familias_sen_correo(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- own table, no input.
		$ids = $wpdb->get_col( 'SELECT familia_id FROM ' . ANPA_Socios_Colab_DB::familias() . ' WHERE sen_correo = 1' );

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	// ── Offers ────────────────────────────────────────────────────────

	/**
	 * Offers of one shop, newest first.
	 *
	 * @param  int $comercio_id Shop id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function ofertas_de( int $comercio_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::ofertas() . ' WHERE comercio_id = %d ORDER BY id DESC', $comercio_id ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Offers with their shop name, for the junta (optionally one state).
	 *
	 * @param  string $estado State filter ('' = all).
	 * @return array<int,array<string,mixed>>
	 */
	public static function ofertas( string $estado = '' ): array {
		global $wpdb;
		$o   = ANPA_Socios_Colab_DB::ofertas();
		$c   = ANPA_Socios_Colab_DB::comercios();
		$sql = "SELECT o.*, c.nome AS comercio_nome, c.email AS comercio_email, c.estado AS comercio_estado, c.logo_id AS comercio_logo_id FROM {$o} o JOIN {$c} c ON c.id = o.comercio_id";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables; the state is a whitelisted value.
		if ( in_array( $estado, ANPA_Socios_Colab::ESTADOS, true ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( $sql . ' WHERE o.estado = %s ORDER BY o.enviada_ts ASC, o.id ASC', $estado ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $sql . ' ORDER BY o.id DESC LIMIT 500', ARRAY_A );
		}
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Creates or edits an offer of a shop. It always goes (back) to pending:
	 * an edited offer leaves the public list until it is approved again and
	 * goes out in a batch again.
	 *
	 * 1.105.0: an offer the junta did not approve never publishes itself when
	 * it is sent again, nor do the new offers of a shop the junta turned down
	 * in the last days: those wait for a person (`so_manual`). A shop may save
	 * a limited number of times per hour.
	 *
	 * 1.120.0: an edit of an APPROVED offer no longer takes it off: the
	 * version in force stays (public list, card, till, uses) and the changes
	 * wait apart as «cambios pendentes» (see propor_edicion()). Any other
	 * offer (pending, not approved) is edited in place as before.
	 *
	 * @param  int                      $comercio_id Shop id (from the session, never from the request).
	 * @param  array<string,string|int> $d           Clean fields (ANPA_Socios_Colab::limpar_oferta).
	 * @param  int                      $id          Offer to edit (0 = new).
	 * @return int|WP_Error Offer id.
	 */
	public static function gardar_oferta( int $comercio_id, array $d, int $id = 0 ) {
		global $wpdb;
		$t = ANPA_Socios_Colab_DB::ofertas();
		if ( ! self::contar_gardado( $comercio_id ) ) {
			return self::erro_limite();
		}
		$datos = array_merge(
			array(
				'titulo'       => (string) $d['titulo'],
				'desconto'     => (string) $d['desconto'],
				'descricion'   => (string) $d['descricion'],
				'condicions'   => (string) $d['condicions'],
				'valida_dende' => '' !== $d['valida_dende'] ? $d['valida_dende'] : null,
				'valida_ata'   => '' !== $d['valida_ata'] ? $d['valida_ata'] : null,
				'acumulable'   => (int) ( $d['acumulable'] ?? 0 ) === 1 ? 1 : 0,
				'usos_familia' => max( 0, min( ANPA_Socios_Colab::MAX_USOS_FAMILIA, (int) ( $d['usos_familia'] ?? 0 ) ) ),
			),
			self::vantaxe( $d )
		);
		if ( $id > 0 ) {
			// 1.120.0: an approved offer keeps the version in force; the changes wait apart.
			$edicion = self::propor_edicion( $comercio_id, $id, $datos );
			if ( null !== $edicion ) {
				if ( is_wp_error( $edicion ) ) {
					return $edicion;
				}
				if ( 'sen_cambios' !== $edicion ) {
					self::avisar_xunta_oferta( $comercio_id, (string) $d['titulo'], true );
				}
				return $id;
			}
			$fila = self::reabrir_oferta( $comercio_id, $id, $datos );
			if ( is_wp_error( $fila ) ) {
				return $fila;
			}
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$vivas = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE comercio_id = %d AND estado <> %s", $comercio_id, ANPA_Socios_Colab::RETIRADA ) );
			if ( $vivas >= ANPA_Socios_Colab::MAX_OFERTAS ) {
				return new WP_Error( 'anpa_colab_max_ofertas', __( 'Xa tes o máximo de ofertas. Retira algunha antes de crear outra.', 'anpa-socios' ), array( 'status' => 409 ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$negadas = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE comercio_id = %d AND estado IN ( %s, %s ) AND resolta_por NOT IN ( '', 'comercio', 'auto' ) AND resolta_ts >= %d", $comercio_id, ANPA_Socios_Colab::REXEITADA, ANPA_Socios_Colab::RETIRADA, time() - ANPA_Socios_Colab::DIAS_SO_MANUAL * DAY_IN_SECONDS ) );
			$agora   = current_time( 'mysql' );
			$datos   = array_merge(
				$datos,
				array(
					'estado'         => ANPA_Socios_Colab::PENDENTE,
					'motivo'         => '',
					'enviada_ts'     => time(),
					'resolta_ts'     => 0,
					'resolta_por'    => '',
					'publicada_ts'   => 0,
					'imaxe_id'       => 0,
					'so_manual'      => $negadas > 0 ? 1 : 0,
					'comercio_id'    => $comercio_id,
					'creado_en'      => $agora,
					'actualizado_en' => $agora,
				)
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			if ( false === $wpdb->insert( $t, $datos ) ) {
				return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
			}
			$id = (int) $wpdb->insert_id;
		}
		self::avisar_xunta_oferta( $comercio_id, (string) $d['titulo'] );

		return $id;
	}

	/**
	 * Sets (or with 0 removes) the image of an offer. Like any edit, the offer
	 * goes back to pending, and it counts against the saves per hour.
	 *
	 * @param  int $comercio_id   Shop id (from the session).
	 * @param  int $id            Offer id.
	 * @param  int $attachment_id Re-encoded image (0 = remove).
	 * @return true|WP_Error
	 */
	public static function imaxe_oferta( int $comercio_id, int $id, int $attachment_id ) {
		if ( ! self::contar_gardado( $comercio_id ) ) {
			return self::erro_limite();
		}
		// 1.120.0: on an approved offer the image is one more pending change.
		$edicion = self::propor_edicion( $comercio_id, $id, array( 'imaxe_id' => max( 0, $attachment_id ) ) );
		if ( null !== $edicion ) {
			if ( is_wp_error( $edicion ) ) {
				return $edicion;
			}
			if ( 'sen_cambios' !== $edicion ) {
				$o = self::oferta_comercio( $comercio_id, $id );
				$e = null !== $o ? self::edicion( $o ) : null;
				self::avisar_xunta_oferta( $comercio_id, null !== $e ? (string) $e['campos']['titulo'] : '', true );
			}
			return true;
		}
		$fila = self::reabrir_oferta( $comercio_id, $id, array( 'imaxe_id' => max( 0, $attachment_id ) ) );
		if ( is_wp_error( $fila ) ) {
			return $fila;
		}
		$vella = (int) $fila['imaxe_id'];
		if ( $vella > 0 && $vella !== $attachment_id ) {
			self::borrar_imaxe_non_aprobada( $vella );
		}
		self::avisar_xunta_oferta( $comercio_id, (string) $fila['titulo'] );

		return true;
	}

	/**
	 * Writes changes to an offer of the shop and puts it back to pending, only
	 * from the state just read (if the junta withdrew or resolved it meanwhile,
	 * this edit does not bring it back).
	 *
	 * @param  int                 $comercio_id Shop id.
	 * @param  int                 $id          Offer id.
	 * @param  array<string,mixed> $cambios     Columns to change.
	 * @return array<string,mixed>|WP_Error The row as it was before.
	 */
	private static function reabrir_oferta( int $comercio_id, int $id, array $cambios ) {
		global $wpdb;
		$t = ANPA_Socios_Colab_DB::ofertas();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; scoped to the shop.
		$fila   = $wpdb->get_row( $wpdb->prepare( "SELECT estado, so_manual, imaxe_id, publicada_ts, titulo FROM {$t} WHERE id = %d AND comercio_id = %d", $id, $comercio_id ), ARRAY_A );
		$estado = is_array( $fila ) ? (string) $fila['estado'] : null;
		if ( null === $estado ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou a oferta.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		// A withdrawn offer stays withdrawn (it no longer counts for the limit).
		if ( ANPA_Socios_Colab::RETIRADA === (string) $estado ) {
			return new WP_Error( 'anpa_colab_retirada', __( 'Unha oferta retirada non se pode cambiar. Crea unha nova.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		// 1.106.0: an approved offer is in force (on the public list) whether or not it was announced.
		$publica            = ANPA_Socios_Colab::APROBADA === $estado;
		$datos              = array_merge(
			$cambios,
			array(
				'estado'         => ANPA_Socios_Colab::PENDENTE,
				'motivo'         => '',
				'enviada_ts'     => time(),
				'resolta_ts'     => 0,
				'resolta_por'    => '',
				'publicada_ts'   => 0,
				'actualizado_en' => current_time( 'mysql' ),
			)
		);
		$datos['so_manual'] = ( ANPA_Socios_Colab::REXEITADA === $estado || 1 === (int) $fila['so_manual'] ) ? 1 : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; scoped to the shop.
		$n = $wpdb->update( $t, $datos, array( 'id' => $id, 'comercio_id' => $comercio_id, 'estado' => $estado ) );
		if ( false === $n ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		if ( 0 === (int) $n ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; scoped to the shop.
			$agora_estado = (string) $wpdb->get_var( $wpdb->prepare( "SELECT estado FROM {$t} WHERE id = %d AND comercio_id = %d", $id, $comercio_id ) );
			if ( $agora_estado !== $estado && ANPA_Socios_Colab::PENDENTE !== $agora_estado ) {
				return new WP_Error( 'anpa_colab_cambiou', __( 'A oferta cambiou de estado mentres a editabas. Recarga a páxina.', 'anpa-socios' ), array( 'status' => 409 ) );
			}
		}
		if ( $publica ) {
			self::limpar_cache(); // Only an offer that was on the public list changes it.
		}

		return $fila;
	}

	/**
	 * A shop withdraws one of its offers.
	 *
	 * @param  int $comercio_id Shop id (from the session).
	 * @param  int $id          Offer id.
	 * @return bool
	 */
	public static function retirar_oferta( int $comercio_id, int $id ): bool {
		global $wpdb;
		$antes = self::oferta_comercio( $comercio_id, $id );
		// 1.120.0: a withdrawn offer keeps no pending changes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; scoped to the shop.
		$n = $wpdb->update(
			ANPA_Socios_Colab_DB::ofertas(),
			array( 'estado' => ANPA_Socios_Colab::RETIRADA, 'resolta_ts' => time(), 'resolta_por' => 'comercio', 'edicion' => null, 'edicion_ts' => 0, 'edicion_motivo' => '', 'actualizado_en' => current_time( 'mysql' ) ),
			array( 'id' => $id, 'comercio_id' => $comercio_id )
		);
		self::limpar_cache();
		if ( false !== $n && $n > 0 && null !== $antes ) {
			self::soltar_imaxe_edicion( $antes );
		}

		return false !== $n && $n > 0;
	}

	// ── 1.120.0: a shop's changes to an approved offer ───────────────────

	/**
	 * One offer of one shop (any state), or null.
	 *
	 * @param  int $comercio_id Shop id.
	 * @param  int $id          Offer id.
	 * @return array<string,mixed>|null
	 */
	private static function oferta_comercio( int $comercio_id, int $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; scoped to the shop.
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::ofertas() . ' WHERE id = %d AND comercio_id = %d', $id, $comercio_id ), ARRAY_A );

		return is_array( $r ) ? $r : null;
	}

	/**
	 * The pending changes of an offer row (pending or not approved), or null.
	 *
	 * @param  array<string,mixed> $o Offer row.
	 * @return array{campos:array<string,string|int|float>,enviada_ts:int}|null
	 */
	public static function edicion( array $o ) {
		return ANPA_Socios_Colab::edicion_ler( $o['edicion'] ?? null, $o );
	}

	/**
	 * Approved offers with changes waiting for the junta, oldest first, with
	 * their shop name.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function edicions_pendentes(): array {
		global $wpdb;
		$o = ANPA_Socios_Colab_DB::ofertas();
		$c = ANPA_Socios_Colab_DB::comercios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT o.*, c.nome AS comercio_nome, c.email AS comercio_email, c.estado AS comercio_estado, c.logo_id AS comercio_logo_id FROM {$o} o JOIN {$c} c ON c.id = o.comercio_id WHERE o.estado = %s AND o.edicion_ts > 0 ORDER BY o.edicion_ts ASC, o.id ASC", ANPA_Socios_Colab::APROBADA ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The shop edits an APPROVED offer: the version in force does not change
	 * (it stays on the public list, on the card, at the till and its uses
	 * keep counting on the same id) and the changes are stored apart in
	 * `edicion` until the junta (or the hours rule) approves them. Editing
	 * again replaces the pending changes and gives them a new version stamp,
	 * so the junta never approves a version it did not see. Changes equal to
	 * the version in force drop the pending ones ('sen_cambios').
	 *
	 * @param  int                 $comercio_id Shop id (from the session).
	 * @param  int                 $id          Offer id.
	 * @param  array<string,mixed> $cambios     Edition fields that change (others keep the pending or current value).
	 * @return true|string|WP_Error|null Null = the offer is not approved (edit it in place);
	 *                                   'sen_cambios' = nothing differs from the version in force.
	 */
	private static function propor_edicion( int $comercio_id, int $id, array $cambios ) {
		global $wpdb;
		$fila = self::oferta_comercio( $comercio_id, $id );
		if ( null === $fila || ! ANPA_Socios_Colab::edita_con_cambios_pendentes( (string) $fila['estado'] ) ) {
			return null;
		}
		$previa = self::edicion( $fila );
		$base   = null !== $previa ? $previa['campos'] : ANPA_Socios_Colab::campos_edicion( $fila );
		$campos = ANPA_Socios_Colab::campos_edicion( array_merge( $base, array_intersect_key( $cambios, array_flip( ANPA_Socios_Colab::CAMPOS_EDICION ) ) ) );
		$t      = ANPA_Socios_Colab_DB::ofertas();
		$donde  = array( 'id' => $id, 'comercio_id' => $comercio_id, 'estado' => ANPA_Socios_Colab::APROBADA );
		if ( array() === ANPA_Socios_Colab::diferenzas_edicion( $fila, $campos ) ) {
			// Back to what is in force: nothing waits any more.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; scoped to the shop.
			$n = $wpdb->update( $t, array( 'edicion' => null, 'edicion_ts' => 0, 'edicion_motivo' => '', 'actualizado_en' => current_time( 'mysql' ) ), $donde );
			if ( false === $n ) {
				return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
			}
			self::soltar_imaxe_edicion( $fila );
			return 'sen_cambios';
		}
		// A new version always gets a new stamp (also after a rejection, when edicion_ts is 0).
		$ts = max( time(), (int) $fila['edicion_ts'] + 1, null !== $previa ? $previa['enviada_ts'] + 1 : 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; only from the approved state just read.
		$n = $wpdb->update( $t, array( 'edicion' => ANPA_Socios_Colab::edicion_json( $campos, $ts ), 'edicion_ts' => $ts, 'edicion_motivo' => '', 'actualizado_en' => current_time( 'mysql' ) ), $donde );
		if ( false === $n ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		if ( 1 !== (int) $n ) {
			return new WP_Error( 'anpa_colab_cambiou', __( 'A oferta cambiou de estado mentres a editabas. Recarga a páxina.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		// The image of earlier pending changes, if this one replaces it.
		$vella = null !== $previa ? (int) $previa['campos']['imaxe_id'] : 0;
		if ( $vella > 0 && $vella !== (int) $campos['imaxe_id'] && $vella !== (int) $fila['imaxe_id'] ) {
			self::borrar_imaxe_non_aprobada( $vella );
		}

		return true;
	}

	/**
	 * The shop drops its pending changes (pending or not approved): the
	 * offer stays as it is in force.
	 *
	 * @param  int $comercio_id Shop id (from the session).
	 * @param  int $id          Offer id.
	 * @return bool
	 */
	public static function cancelar_edicion( int $comercio_id, int $id ): bool {
		global $wpdb;
		$fila = self::oferta_comercio( $comercio_id, $id );
		if ( null === $fila || null === self::edicion( $fila ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; scoped to the shop, only the version read.
		$n = $wpdb->update(
			ANPA_Socios_Colab_DB::ofertas(),
			array( 'edicion' => null, 'edicion_ts' => 0, 'edicion_motivo' => '', 'actualizado_en' => current_time( 'mysql' ) ),
			array( 'id' => $id, 'comercio_id' => $comercio_id, 'edicion_ts' => (int) $fila['edicion_ts'] )
		);
		if ( 1 !== (int) $n ) {
			return false;
		}
		self::soltar_imaxe_edicion( $fila );

		return true;
	}

	/**
	 * «Retirar agora a vantaxe actual e agardar á aprobación»: the version in
	 * force leaves the public list, the card and the till at once, and the
	 * pending changes become the offer, pending (as an edit did before
	 * 1.120.0). When the junta approves it, it is in force again with the new
	 * data, with the same id and its uses. Its waiting time for the hours
	 * rule still counts from when the changes were sent.
	 *
	 * @param  int $comercio_id Shop id (from the session).
	 * @param  int $id          Offer id.
	 * @return bool
	 */
	public static function retirar_vixente( int $comercio_id, int $id ): bool {
		global $wpdb;
		$fila = self::oferta_comercio( $comercio_id, $id );
		if ( null === $fila || ANPA_Socios_Colab::APROBADA !== (string) $fila['estado'] || (int) $fila['edicion_ts'] <= 0 ) {
			return false;
		}
		$e = self::edicion( $fila );
		if ( null === $e ) {
			return false;
		}
		$datos = array_merge(
			ANPA_Socios_Colab::edicion_columnas( $e['campos'] ),
			array(
				'estado'         => ANPA_Socios_Colab::PENDENTE,
				'motivo'         => '',
				'enviada_ts'     => (int) $fila['edicion_ts'],
				'resolta_ts'     => 0,
				'resolta_por'    => '',
				'publicada_ts'   => 0,
				'so_manual'      => 1 === (int) $fila['edicion_manual'] ? 1 : 0,
				'edicion'        => null,
				'edicion_ts'     => 0,
				'edicion_manual' => 0,
				'edicion_motivo' => '',
				'actualizado_en' => current_time( 'mysql' ),
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; scoped to the shop, only the version read.
		$n = $wpdb->update( ANPA_Socios_Colab_DB::ofertas(), $datos, array( 'id' => $id, 'comercio_id' => $comercio_id, 'estado' => ANPA_Socios_Colab::APROBADA, 'edicion_ts' => (int) $fila['edicion_ts'] ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		self::limpar_cache();

		return true;
	}

	/**
	 * Approves or rejects the PENDING changes of an approved offer (junta or
	 * the hours rule), only the version read (one conditional statement, as
	 * resolver_proposta()).
	 *
	 * Approved: the changes become the offer in force at once, with the same
	 * id. Uses limit rule: approving never renews the uses. They keep
	 * counting since the last «Renovar usos» and the new limit applies to
	 * them; a family that already used more than a lower new limit has none
	 * left until the junta renews them, and a change between «per day» and
	 * «in total» counts the same uses with the new rule. The announcement
	 * state does not change (an announced offer is not announced again).
	 * Rejected: the offer stays as it was in force; the changes stay visible
	 * to the shop with the reason and any new edit waits for a person.
	 *
	 * @param  int    $id      Offer id.
	 * @param  bool   $aprobar Approve (true) or not (false).
	 * @param  string $por     An admin email or 'auto'.
	 * @param  string $motivo  Reason shown to the shop (rejections).
	 * @param  int    $vista   `edicion_ts` of the version the junta saw (0 = any).
	 * @return bool True when this call changed the offer.
	 */
	public static function resolver_edicion( int $id, bool $aprobar, string $por, string $motivo = '', int $vista = 0 ): bool {
		global $wpdb;
		$t = ANPA_Socios_Colab_DB::ofertas();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$fila = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A );
		if ( ! is_array( $fila ) || ANPA_Socios_Colab::APROBADA !== (string) $fila['estado'] || (int) $fila['edicion_ts'] <= 0 ) {
			return false;
		}
		$version = (int) $fila['edicion_ts'];
		if ( $vista > 0 && $vista !== $version ) {
			return false;
		}
		$e = self::edicion( $fila );
		if ( null === $e ) {
			return false;
		}
		$motivo = ANPA_Socios_Colab::texto( $motivo, 300 );
		$agora  = current_time( 'mysql' );
		if ( $aprobar ) {
			$datos = array_merge(
				ANPA_Socios_Colab::edicion_columnas( $e['campos'] ),
				array(
					'motivo'         => '',
					'resolta_ts'     => time(),
					'resolta_por'    => $por,
					'edicion'        => null,
					'edicion_ts'     => 0,
					'edicion_manual' => 0,
					'edicion_motivo' => '',
					'actualizado_en' => $agora,
				)
			);
		} else {
			$datos = array( 'edicion_ts' => 0, 'edicion_manual' => 1, 'edicion_motivo' => $motivo, 'actualizado_en' => $agora );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table; only from the version read.
		$n = $wpdb->update( $t, $datos, array( 'id' => $id, 'estado' => ANPA_Socios_Colab::APROBADA, 'edicion_ts' => $version ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		if ( $aprobar ) {
			self::marcar_imaxe_aprobada( (int) $e['campos']['imaxe_id'] );
			self::limpar_cache();
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( 'auto' === $por ? 'sistema' : strtolower( $por ), 'auto' === $por ? 'sistema' : 'admin', 'oferta_colab', (string) $id, $aprobar ? 'oferta_cambios_aprobados' : 'oferta_cambios_rexeitados' );
		self::avisar_comercio_cambios( (int) $fila['comercio_id'], $aprobar ? (string) $e['campos']['titulo'] : (string) $fila['titulo'], $aprobar, $motivo );

		return true;
	}

	/**
	 * Deletes the image of an offer's pending changes when it is not the one
	 * in force (it was never approved).
	 *
	 * @param  array<string,mixed> $fila Offer row (before the change).
	 * @return void
	 */
	private static function soltar_imaxe_edicion( array $fila ): void {
		$e = self::edicion( $fila );
		if ( null === $e ) {
			return;
		}
		$img = (int) $e['campos']['imaxe_id'];
		if ( $img > 0 && $img !== (int) $fila['imaxe_id'] ) {
			self::borrar_imaxe_non_aprobada( $img );
		}
	}

	/**
	 * Approves or rejects a PENDING offer, or withdraws any offer (junta).
	 * The state changes in one statement, so the cron and an admin cannot both
	 * resolve the same offer. 1.106.0: an approved offer is in force at once;
	 * the next weekly batch (sacar_aprobadas()) only announces it.
	 *
	 * @param  int    $id     Offer id.
	 * @param  string $estado ANPA_Socios_Colab::APROBADA, REXEITADA or RETIRADA.
	 * @param  string $por    Who resolved it: an admin email or 'auto'.
	 * @param  string $motivo Reason shown to the shop (rejections).
	 * @param  int    $vista  1.105.0: `enviada_ts` of the version the junta was
	 *                        looking at (0 = any). If the shop edited the offer
	 *                        meanwhile, nothing is approved or rejected.
	 * @return bool True when this call changed the offer.
	 */
	public static function resolver( int $id, string $estado, string $por, string $motivo = '', int $vista = 0 ): bool {
		global $wpdb;
		if ( ! in_array( $estado, array( ANPA_Socios_Colab::APROBADA, ANPA_Socios_Colab::REXEITADA, ANPA_Socios_Colab::RETIRADA ), true ) ) {
			return false;
		}
		$t      = ANPA_Socios_Colab_DB::ofertas();
		$motivo = ANPA_Socios_Colab::texto( $motivo, 300 );
		$agora  = current_time( 'mysql' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		if ( ANPA_Socios_Colab::RETIRADA === $estado ) {
			// 1.120.0: a withdrawn offer keeps no pending changes (their image goes after the update).
			$antes = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A );
			$n     = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET estado = %s, motivo = %s, resolta_ts = %d, resolta_por = %s, edicion = NULL, edicion_ts = 0, edicion_motivo = '', actualizado_en = %s WHERE id = %d AND estado <> %s", $estado, $motivo, time(), $por, $agora, $id, $estado ) );
			if ( 1 === (int) $n && is_array( $antes ) ) {
				self::soltar_imaxe_edicion( $antes );
			}
		} else {
			$so_esta = $vista > 0 ? $wpdb->prepare( ' AND enviada_ts = %d', $vista ) : '';
			$manual  = ANPA_Socios_Colab::APROBADA === $estado ? ', so_manual = 0' : '';
			$n       = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET estado = %s, motivo = %s, resolta_ts = %d, resolta_por = %s, actualizado_en = %s{$manual} WHERE id = %d AND estado = %s", $estado, $motivo, time(), $por, $agora, $id, ANPA_Socios_Colab::PENDENTE ) . $so_esta );
		}
		// phpcs:enable
		if ( 1 !== (int) $n ) {
			return false;
		}
		if ( ANPA_Socios_Colab::REXEITADA !== $estado ) {
			self::limpar_cache(); // Approving puts it on the public list, withdrawing takes it off; rejecting a pending one changes nothing.
		}
		if ( ANPA_Socios_Colab::APROBADA === $estado ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			self::marcar_imaxe_aprobada( (int) $wpdb->get_var( $wpdb->prepare( "SELECT imaxe_id FROM {$t} WHERE id = %d", $id ) ) );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( 'auto' === $por ? 'sistema' : strtolower( $por ), 'auto' === $por ? 'sistema' : 'admin', 'oferta_colab', (string) $id, 'oferta_' . $estado );
		self::avisar_comercio_resolucion( $id, $estado, $motivo, 'auto' === $por );

		return true;
	}

	/**
	 * Hourly: approves the pending offers and shop data proposals that waited
	 * the configured hours (never those that wait for a person). 1.120.0: and
	 * the pending changes of approved offers, by the same rule.
	 *
	 * @return int Offers, changes and proposals approved.
	 */
	public static function aprobar_vencidas(): int {
		global $wpdb;
		ANPA_Socios_Colab_DB::asegurar(); // 1.106.0: the cron may run before any admin request after an update.
		ANPA_Socios_Colab_DB::limpar_caducados();
		self::limpar_cache_diaria();
		$horas = ANPA_Socios_Colab_DB::horas_aprobacion();
		if ( ! ANPA_Socios_Colab_DB::activo() || $horas <= 0 ) {
			return 0;
		}
		$agora = time();
		$o     = ANPA_Socios_Colab_DB::ofertas();
		$c     = ANPA_Socios_Colab_DB::comercios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT o.id, o.enviada_ts FROM {$o} o JOIN {$c} c ON c.id = o.comercio_id WHERE o.estado = %s AND o.so_manual = 0 AND c.estado = 'activo' AND o.enviada_ts > 0 AND o.enviada_ts <= %d ORDER BY o.id ASC LIMIT 50", ANPA_Socios_Colab::PENDENTE, $agora - $horas * 3600 ), ARRAY_A );
		$n    = 0;
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( ANPA_Socios_Colab::aprobacion_vencida( (int) $r['enviada_ts'], $horas, $agora ) && self::resolver( (int) $r['id'], ANPA_Socios_Colab::APROBADA, 'auto' ) ) {
				++$n;
			}
		}
		// 1.120.0: changes to an approved offer, the same rule; changes sent again
		// after a rejection wait for a person (`edicion_manual`).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$eds = $wpdb->get_results( $wpdb->prepare( "SELECT o.id, o.edicion_ts FROM {$o} o JOIN {$c} c ON c.id = o.comercio_id WHERE o.estado = %s AND o.edicion_ts > 0 AND o.edicion_manual = 0 AND c.estado = 'activo' AND o.edicion_ts <= %d ORDER BY o.id ASC LIMIT 50", ANPA_Socios_Colab::APROBADA, $agora - $horas * 3600 ), ARRAY_A );
		foreach ( is_array( $eds ) ? $eds : array() as $r ) {
			if ( ANPA_Socios_Colab::aprobacion_vencida( (int) $r['edicion_ts'], $horas, $agora ) && self::resolver_edicion( (int) $r['id'], true, 'auto', '', (int) $r['edicion_ts'] ) ) {
				++$n;
			}
		}
		// Shop data: the same rule; a proposal sent again after a rejection waits for a person.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$props = $wpdb->get_results( $wpdb->prepare( "SELECT id, proposta_ts FROM {$c} WHERE proposta_ts > 0 AND proposta_manual = 0 AND estado = 'activo' AND proposta_ts <= %d ORDER BY id ASC LIMIT 50", $agora - $horas * 3600 ), ARRAY_A );
		foreach ( is_array( $props ) ? $props : array() as $r ) {
			if ( ANPA_Socios_Colab::aprobacion_vencida( (int) $r['proposta_ts'], $horas, $agora ) && self::resolver_proposta( (int) $r['id'], true, 'auto', '', (int) $r['proposta_ts'] ) ) {
				++$n;
			}
		}

		return $n;
	}

	/**
	 * Called by the publication once its post exists: the offers that really
	 * went out in it are marked announced.
	 *
	 * 1.117.0: only the ids given (ANPA_Socios_Colab::sen_anunciar() of the
	 * groups that were published). Until 1.116.0 every approved offer was
	 * marked, also one not in force yet (future start date: not in the post)
	 * and also when no post was created, so it was never announced.
	 *
	 * 1.128.0: an offer whose start date is still in the future is never marked,
	 * not even if its id is given: it is announced when it starts.
	 *
	 * @param  int            $agora Batch time (Unix).
	 * @param  array<int,int> $ids   Offers in the post that were not announced.
	 * @return int Offers marked.
	 */
	public static function sacar_aprobadas( int $agora, array $ids ): int {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static function ( int $id ): bool {
			return $id > 0;
		} ) ) );
		if ( array() === $ids ) {
			return 0;
		}
		// 1.128.0: an offer that starts later is not announced yet: it goes out when it starts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table; the ids are integers.
		$n = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::ofertas() . ' SET publicada_ts = %d WHERE estado = %s AND publicada_ts = 0 AND id IN ( ' . implode( ',', $ids ) . ' ) AND ( valida_dende IS NULL OR valida_dende <= %s )', max( 1, $agora ), ANPA_Socios_Colab::APROBADA, wp_date( 'Y-m-d', $agora ) ) );
		if ( $n > 0 ) {
			self::limpar_cache();
		}

		return max( 0, $n );
	}

	/**
	 * Approved offers that have not gone out in a publication yet.
	 *
	 * @return int
	 */
	public static function pendentes_de_saida(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ANPA_Socios_Colab_DB::ofertas() . ' WHERE estado = %s AND publicada_ts = 0', ANPA_Socios_Colab::APROBADA ) );
	}

	/**
	 * The junta corrects an offer, whatever its state. The result is an
	 * APPROVED offer: a withdrawn, rejected or expired one comes back this way.
	 * It is in force at once if its dates allow (1.106.0); one that was never
	 * announced is announced in the next publication. The uses already
	 * counted stay (see renovar_usos()). The shop is told.
	 *
	 * @param  int                      $id  Offer id.
	 * @param  array<string,string|int> $d   Clean fields (ANPA_Socios_Colab::limpar_oferta).
	 * @param  string                   $por Admin email.
	 * @return true|WP_Error
	 */
	public static function editar_oferta_xunta( int $id, array $d, string $por ) {
		global $wpdb;
		$t = ANPA_Socios_Colab_DB::ofertas();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$antes = $wpdb->get_var( $wpdb->prepare( "SELECT estado FROM {$t} WHERE id = %d", $id ) );
		if ( null === $antes ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou a oferta.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$n = $wpdb->update(
			$t,
			array_merge(
				array(
					'titulo'         => (string) $d['titulo'],
					'desconto'       => (string) $d['desconto'],
					'descricion'     => (string) $d['descricion'],
					'condicions'     => (string) $d['condicions'],
					'valida_dende'   => '' !== $d['valida_dende'] ? $d['valida_dende'] : null,
					'valida_ata'     => '' !== $d['valida_ata'] ? $d['valida_ata'] : null,
					'acumulable'     => (int) ( $d['acumulable'] ?? 0 ) === 1 ? 1 : 0,
					'usos_familia'   => max( 0, min( ANPA_Socios_Colab::MAX_USOS_FAMILIA, (int) ( $d['usos_familia'] ?? 0 ) ) ),
					'estado'         => ANPA_Socios_Colab::APROBADA,
					'motivo'         => '',
					'so_manual'      => 0,
					'resolta_ts'     => time(),
					'resolta_por'    => $por,
					'actualizado_en' => current_time( 'mysql' ),
				),
				self::vantaxe( $d )
			),
			array( 'id' => $id )
		);
		if ( false === $n ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		// 1.117.0: the result is approved, as in resolver(): its image may now be
		// in a published post, so it must never be deleted as an unapproved upload.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		self::marcar_imaxe_aprobada( (int) $wpdb->get_var( $wpdb->prepare( "SELECT imaxe_id FROM {$t} WHERE id = %d", $id ) ) );
		self::limpar_cache();
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'oferta_colab', (string) $id, ANPA_Socios_Colab::APROBADA === (string) $antes ? 'oferta_editada_xunta' : 'oferta_recuperada' );
		self::avisar_comercio_edicion( $id );

		return true;
	}

	/**
	 * The junta renews the uses of an offer (1.106.0): from now on every
	 * family has all its uses again. Uses are counted per offer id, so an
	 * edit never renews them; only this does. The old uses stay in the
	 * table (they still count in the statistics).
	 *
	 * @param  int    $oferta_id Offer id.
	 * @param  string $por       Admin email.
	 * @return bool
	 */
	public static function renovar_usos( int $oferta_id, string $por ): bool {
		global $wpdb;
		$t = ANPA_Socios_Colab_DB::ofertas();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		if ( $oferta_id <= 0 || null === $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE id = %d", $oferta_id ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		// Only an offer with a limit has uses to renew. Uses count from the
		// second AFTER this one (strict «>» where they are counted), so a use
		// applied in this same second belongs to the period that just ended.
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET usos_dende_ts = %d, actualizado_en = %s WHERE id = %d AND usos_familia > 0", time(), current_time( 'mysql' ), $oferta_id ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'oferta_colab', (string) $oferta_id, 'oferta_usos_renovados' );

		return true;
	}

	/**
	 * The advantage columns of an offer (1.106.0), and what its uses limit
	 * counts (`usos_periodo`: 'dia' only for an offer with a limit).
	 *
	 * @param  array<string,mixed> $d Clean fields (ANPA_Socios_Colab::limpar_oferta).
	 * @return array{tipo:string,valor:float,usos_periodo:string}
	 */
	private static function vantaxe( array $d ): array {
		$tipo = (string) ( $d['tipo'] ?? 'outra' );
		if ( ! in_array( $tipo, ANPA_Socios_Colab::TIPOS, true ) ) {
			$tipo = 'outra';
		}
		$valor   = in_array( $tipo, array( 'porcentaxe', 'euros', 'prezo' ), true ) ? round( max( 0.0, min( ANPA_Socios_Colab::MAX_EUROS, (float) ( $d['valor'] ?? 0 ) ) ), 2 ) : 0.0;
		$periodo = ( 'dia' === (string) ( $d['usos_periodo'] ?? 'total' ) && (int) ( $d['usos_familia'] ?? 0 ) > 0 ) ? 'dia' : 'total';

		return array( 'tipo' => $tipo, 'valor' => $valor, 'usos_periodo' => $periodo );
	}

	/**
	 * Unix time after which a family's uses count today for a per-day offer
	 * (1.106.0): one second before local midnight, so a use at exactly 00:00
	 * belongs to the new day (uses are compared with a strict «>»).
	 *
	 * @return int
	 */
	private static function dia_dende(): int {
		return ANPA_Socios_Colab::inicio_dia( time(), wp_timezone() ) - 1;
	}

	/**
	 * Tells the shop the junta changed one of its offers.
	 *
	 * @param  int $id Offer id.
	 * @return void
	 */
	private static function avisar_comercio_edicion( int $id ): void {
		global $wpdb;
		$o = ANPA_Socios_Colab_DB::ofertas();
		$c = ANPA_Socios_Colab_DB::comercios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT o.titulo, c.email, c.estado FROM {$o} o JOIN {$c} c ON c.id = o.comercio_id WHERE o.id = %d", $id ), ARRAY_A );
		if ( ! is_array( $r ) || 'activo' !== (string) $r['estado'] ) {
			return;
		}
		// 1.114.0 (paso 3): template colab_oferta_editada.
		ANPA_Socios_Colab_Plantillas::enviar( (string) $r['email'], ANPA_Socios_Colab_Plantillas::oferta_editada( (string) $r['titulo'] ) );
	}

	/**
	 * Unix time of the next scheduled publication. The publication class
	 * decides it when present (1.107.0: 0 when nothing publishes by itself —
	 * mode «desactivada» or no month marked); otherwise Thursday 16:00 in the
	 * site timezone.
	 *
	 * @param  int $agora Reference time.
	 * @return int
	 */
	public static function seguinte_lote( int $agora ): int {
		if ( class_exists( 'ANPA_Socios_Colab_Publicacion' ) && method_exists( 'ANPA_Socios_Colab_Publicacion', 'seguinte_saida' ) ) {
			return (int) ANPA_Socios_Colab_Publicacion::seguinte_saida( $agora );
		}

		return ANPA_Socios_Colab::proximo_lote( $agora, 4, 16, 0, wp_timezone() );
	}

	/**
	 * When an approved offer is announced, in words («Anunciarase na web o
	 * xoves 3 ás 16:00»). Since 1.106.0 the offer is valid from its approval:
	 * this is only the web post and the email. 1.107.0: with no scheduled
	 * moment ($ts <= 0) the junta announces it when it publishes by hand.
	 *
	 * @param  int $ts Batch time (0 = none).
	 * @return string No final full stop.
	 */
	public static function texto_lote( int $ts ): string {
		if ( $ts <= 0 ) {
			return __( 'A xunta anunciaraa na web cando publique as novidades', 'anpa-socios' );
		}
		/* translators: 1: weekday, 2: day of the month, 3: time */
		return sprintf( __( 'Anunciarase na web o %1$s %2$s ás %3$s', 'anpa-socios' ), wp_date( 'l', $ts ), wp_date( 'j', $ts ), wp_date( 'H:i', $ts ) );
	}

	/**
	 * Active shops with their approved offers in force today, for the public
	 * list and the weekly batch. 1.106.0: an approved offer is in force at
	 * once, announced or not (`publicada_ts` only says it was announced).
	 *
	 * 1.106.0 added keys: comercio categoria / categoria_texto; offer tipo,
	 * valor (float), permanente (bool), ilimitada (bool) and usos_periodo
	 * ('total' or 'dia').
	 *
	 * 1.119.0: the shop's phone and address are not read (they are its contact
	 * with the ANPA, not public), and url_web is only a valid http(s) address.
	 *
	 * 1.121.0: comercio telefono / enderezo / email only when the shop switched
	 * each one on (ANPA_Socios_Colab::contacto_publico(), '' otherwise) and its
	 * instagram; the raw columns never reach the offers.
	 *
	 * @return array<int,array{comercio:array<string,mixed>,ofertas:array<int,array<string,mixed>>}>
	 */
	public static function publicas(): array {
		global $wpdb;
		ANPA_Socios_Colab_DB::asegurar(); // The public page may be the first request after an update.
		$o = ANPA_Socios_Colab_DB::ofertas();
		$c = ANPA_Socios_Colab_DB::comercios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT o.id, o.titulo, o.desconto, o.tipo, o.valor, o.descricion, o.condicions, o.valida_dende, o.valida_ata, o.acumulable, o.usos_familia, o.usos_periodo, o.imaxe_id, o.publicada_ts, c.id AS comercio_id, c.nome, c.categoria, c.url_web, c.instagram, c.telefono AS c_telefono, c.enderezo AS c_enderezo, c.lugar AS c_lugar, c.concello AS c_concello, c.email AS c_email, c.publicar_telefono, c.publicar_enderezo, c.publicar_email, c.descricion AS comercio_descricion, c.logo_id, c.estado AS comercio_estado, c.colabora_ata FROM {$o} o JOIN {$c} c ON c.id = o.comercio_id WHERE o.estado = %s AND c.estado = 'activo' ORDER BY c.nome ASC, o.id DESC", ANPA_Socios_Colab::APROBADA ), ARRAY_A );
		$hoxe = current_time( 'Y-m-d' );
		$cats = ANPA_Socios_Colab::categorias();
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( ! ANPA_Socios_Colab::vixente( (string) $r['valida_dende'], (string) $r['valida_ata'], $hoxe ) ) {
				continue;
			}
			// 1.109.0: a collaboration past its last day is out before the hourly job runs.
			if ( ! self::en_vigor( array( 'estado' => $r['comercio_estado'], 'colabora_ata' => $r['colabora_ata'] ) ) ) {
				continue;
			}
			// 1.121.0: the shop's contact as it allows it to be seen; the raw
			// columns leave the row here and never reach an offer.
			$pub = ANPA_Socios_Colab::contacto_publico(
				array(
					'telefono'          => $r['c_telefono'],
					'enderezo'          => $r['c_enderezo'],
					'lugar'             => $r['c_lugar'],
					'concello'          => $r['c_concello'],
					'email'             => $r['c_email'],
					'publicar_telefono' => $r['publicar_telefono'],
					'publicar_enderezo' => $r['publicar_enderezo'],
					'publicar_email'    => $r['publicar_email'],
					'url_web'           => $r['url_web'],
					'instagram'         => $r['instagram'],
				)
			);
			unset( $r['comercio_estado'], $r['colabora_ata'], $r['c_telefono'], $r['c_enderezo'], $r['c_lugar'], $r['c_concello'], $r['c_email'], $r['publicar_telefono'], $r['publicar_enderezo'], $r['publicar_email'], $r['instagram'] );
			$cid = (int) $r['comercio_id'];
			if ( ! isset( $out[ $cid ] ) ) {
				$out[ $cid ] = array(
					'comercio' => array(
						'id'              => $cid,
						'nome'            => (string) $r['nome'],
						// 1.119.0: only a valid http(s) web. 1.121.0: the phone, the address
						// and the email only when the shop allows it (contacto_publico()).
						'url_web'         => $pub['url_web'],
						'instagram'       => $pub['instagram'],
						'telefono'        => $pub['telefono'],
						'enderezo'        => $pub['enderezo'],
						'email'           => $pub['email'],
						// What the shop allows: every renderer gates on it again
						// (ANPA_Socios_Colab::contacto_publico()), never on the values alone.
						'publicar_telefono' => '' !== $pub['telefono'],
						'publicar_enderezo' => '' !== $pub['enderezo'],
						'publicar_email'    => '' !== $pub['email'],
						'descricion'      => (string) $r['comercio_descricion'],
						'logo_id'         => (int) $r['logo_id'],
						'logo_url'        => self::imaxe_url( (int) $r['logo_id'] ),
						'categoria'       => isset( $cats[ (string) $r['categoria'] ] ) ? (string) $r['categoria'] : '',
						'categoria_texto' => (string) ( $cats[ (string) $r['categoria'] ] ?? '' ),
					),
					'ofertas'  => array(),
				);
			}
			$r['tipo']         = in_array( (string) $r['tipo'], ANPA_Socios_Colab::TIPOS, true ) ? (string) $r['tipo'] : 'outra';
			$r['valor']        = (float) $r['valor'];
			$r['permanente']   = ANPA_Socios_Colab::permanente( (string) $r['valida_ata'] );
			$r['ilimitada']    = (int) $r['usos_familia'] <= 0;
			$r['acumulable']   = 1 === (int) $r['acumulable'];
			$r['usos_familia'] = (int) $r['usos_familia'];
			$r['usos_periodo'] = ( 'dia' === (string) $r['usos_periodo'] && $r['usos_familia'] > 0 ) ? 'dia' : 'total';
			$r['imaxe_id']     = (int) $r['imaxe_id'];
			$r['publicada_ts'] = (int) $r['publicada_ts'];
			$r['imaxe_url']    = self::imaxe_url( (int) $r['imaxe_id'] );
			$r['logo_url']     = $out[ $cid ]['comercio']['logo_url'];
			$out[ $cid ]['ofertas'][] = $r;
		}

		return array_values( $out );
	}

	/**
	 * 1.135.0: SQL condition of a shop in the network right now, the same one
	 * en_vigor() decides: active and its collaboration not past its last day.
	 * One `%s` placeholder: today (hoxe()).
	 *
	 * @param  string $a Table alias of the shops.
	 * @return string
	 */
	private static function sql_comercio_en_vigor( string $a ): string {
		return "{$a}.estado = 'activo' AND ( {$a}.colabora_ata = '' OR {$a}.colabora_ata = '0000-00-00' OR {$a}.colabora_ata >= %s )";
	}

	/**
	 * 1.135.0: shops collaborating now: active and in force (en_vigor()), the
	 * network the public list is drawn from. Not candidates, captación
	 * contacts, applications nor shops that left.
	 *
	 * @return int
	 */
	public static function contar_comercios_vixentes(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ANPA_Socios_Colab_DB::comercios() . ' c WHERE ' . self::sql_comercio_en_vigor( 'c' ), self::hoxe() ) );
	}

	/**
	 * 1.135.0: offers published and valid today, as publicas() lists them:
	 * approved, of a shop in force, and inside their dates (vixente()).
	 *
	 * @return int
	 */
	public static function contar_ofertas_activas(): int {
		global $wpdb;
		$hoxe = current_time( 'Y-m-d' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ANPA_Socios_Colab_DB::ofertas() . ' o JOIN ' . ANPA_Socios_Colab_DB::comercios() . " c ON c.id = o.comercio_id WHERE o.estado = %s AND " . self::sql_comercio_en_vigor( 'c' ) . " AND ( o.valida_dende IS NULL OR o.valida_dende = '0000-00-00' OR o.valida_dende <= %s ) AND ( o.valida_ata IS NULL OR o.valida_ata = '0000-00-00' OR o.valida_ata >= %s )", ANPA_Socios_Colab::APROBADA, self::hoxe(), $hoxe, $hoxe ) );
	}

	/**
	 * Every offer in force with the family's remaining uses (member area).
	 * 1.106.0: only the uses since the junta last renewed them count; for a
	 * per-day offer (`usos_periodo` 'dia') only today's, so `usados`,
	 * `restan` and `disponible` refer to today.
	 *
	 * @param  int $familia_id Family id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function ofertas_familia( int $familia_id ): array {
		global $wpdb;
		$u = ANPA_Socios_Colab_DB::usos();
		$o = ANPA_Socios_Colab_DB::ofertas();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables, family-scoped counts.
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT x.oferta_id, COUNT(*) AS n FROM {$u} x JOIN {$o} o ON o.id = x.oferta_id WHERE x.familia_id = %d AND x.desfeito_ts = 0 AND x.creado_ts > GREATEST( o.usos_dende_ts, IF( o.usos_periodo = 'dia', %d, 0 ) ) GROUP BY x.oferta_id", $familia_id, self::dia_dende() ), ARRAY_A );
		$usados = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$usados[ (int) $r['oferta_id'] ] = (int) $r['n'];
		}
		$out = array();
		foreach ( self::publicas() as $g ) {
			foreach ( $g['ofertas'] as $o ) {
				$u     = $usados[ (int) $o['id'] ] ?? 0;
				$resta = ANPA_Socios_Colab::restan( (int) $o['usos_familia'], $u );
				$out[] = array(
					'id'           => (int) $o['id'],
					'titulo'       => (string) $o['titulo'],
					'desconto'     => (string) $o['desconto'],
					'tipo'         => (string) $o['tipo'],
					'ilimitada'    => (bool) $o['ilimitada'],
					'permanente'   => (bool) $o['permanente'],
					'descricion'   => (string) $o['descricion'],
					'condicions'   => (string) $o['condicions'],
					'valida_ata'   => (string) $o['valida_ata'],
					'acumulable'   => (bool) $o['acumulable'],
					'usos_familia' => (int) $o['usos_familia'],
					'usos_periodo' => (string) $o['usos_periodo'],
					'usados'       => $u,
					'restan'       => $resta,
					'disponible'   => null === $resta || $resta > 0,
					// 1.119.0: the offer's own image only; the shop's logo goes next to
					// its name, which links to its web. No phone nor address.
					'imaxe_url'    => (string) $o['imaxe_url'],
					'comercio'     => (string) $g['comercio']['nome'],
					'logo_url'     => (string) $g['comercio']['logo_url'],
					'web'          => (string) $g['comercio']['url_web'],
					'categoria'    => (string) $g['comercio']['categoria_texto'],
					// 1.121.0: the shop's Instagram, and its phone, address and email
					// only when it allows it ('' otherwise; publicas()).
					'instagram'    => (string) $g['comercio']['instagram'],
					'telefono'     => (string) $g['comercio']['telefono'],
					'enderezo'     => (string) $g['comercio']['enderezo'],
					'email'        => (string) $g['comercio']['email'],
				);
			}
		}

		return $out;
	}

	// ── Point of sale (caixa) ─────────────────────────────────────────

	/**
	 * This shop's approved offers in force today with the family's uses.
	 * Nothing about the family but how many uses it has left. 1.106.0: in
	 * force without waiting for the announcement; only the uses since the
	 * junta last renewed them count (for a per-day offer, only today's).
	 *
	 * @param  int $comercio_id Shop id (from the till key).
	 * @param  int $familia_id  Family id (from the card code, already checked).
	 * @return array<int,array<string,mixed>>
	 */
	public static function ofertas_caixa( int $comercio_id, int $familia_id ): array {
		global $wpdb;
		$o = ANPA_Socios_Colab_DB::ofertas();
		$u = ANPA_Socios_Colab_DB::usos();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT o.id, o.titulo, o.desconto, o.tipo, o.descricion, o.condicions, o.valida_dende, o.valida_ata, o.acumulable, o.usos_familia, o.usos_periodo, ( SELECT COUNT(*) FROM {$u} x WHERE x.oferta_id = o.id AND x.familia_id = %d AND x.desfeito_ts = 0 AND x.creado_ts > GREATEST( o.usos_dende_ts, IF( o.usos_periodo = 'dia', %d, 0 ) ) ) AS usados FROM {$o} o WHERE o.comercio_id = %d AND o.estado = %s ORDER BY o.id DESC", $familia_id, self::dia_dende(), $comercio_id, ANPA_Socios_Colab::APROBADA ), ARRAY_A );
		$hoxe = current_time( 'Y-m-d' );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			if ( ! ANPA_Socios_Colab::vixente( (string) $r['valida_dende'], (string) $r['valida_ata'], $hoxe ) ) {
				continue;
			}
			$resta = ANPA_Socios_Colab::restan( (int) $r['usos_familia'], (int) $r['usados'] );
			$out[] = array(
				'id'           => (int) $r['id'],
				'titulo'       => (string) $r['titulo'],
				'desconto'     => (string) $r['desconto'],
				'tipo'         => in_array( (string) $r['tipo'], ANPA_Socios_Colab::TIPOS, true ) ? (string) $r['tipo'] : 'outra',
				'ilimitada'    => (int) $r['usos_familia'] <= 0,
				'permanente'   => ANPA_Socios_Colab::permanente( (string) $r['valida_ata'] ),
				'descricion'   => (string) $r['descricion'],
				'condicions'   => (string) $r['condicions'],
				'acumulable'   => 1 === (int) $r['acumulable'],
				'usos_familia' => (int) $r['usos_familia'],
				'usos_periodo' => ( 'dia' === (string) $r['usos_periodo'] && (int) $r['usos_familia'] > 0 ) ? 'dia' : 'total',
				'usados'       => (int) $r['usados'],
				'restan'       => $resta,
				'disponible'   => null === $resta || $resta > 0,
			);
		}

		return $out;
	}

	/**
	 * Applies one use of an offer for a family. The limit check and the insert
	 * are ONE statement (plus a named lock), so two taps at once never count
	 * past the limit.
	 *
	 * 1.106.0: in force without waiting for the announcement; an unlimited
	 * offer is not registered (409 anpa_colab_ilimitada); only the uses
	 * since the junta last renewed them count. A per-day offer counts only
	 * today's uses, still in the same single statement.
	 *
	 * @param  int $comercio_id Shop id (from the till key).
	 * @param  int $familia_id  Family id (already checked as a member).
	 * @param  int $oferta_id   Offer id.
	 * @return int|WP_Error Use id.
	 */
	public static function aplicar_uso( int $comercio_id, int $familia_id, int $oferta_id ) {
		global $wpdb;
		$o = ANPA_Socios_Colab_DB::ofertas();
		$u = ANPA_Socios_Colab_DB::usos();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$fila = $wpdb->get_row( $wpdb->prepare( "SELECT valida_dende, valida_ata, usos_familia, usos_periodo FROM {$o} WHERE id = %d AND comercio_id = %d AND estado = %s", $oferta_id, $comercio_id, ANPA_Socios_Colab::APROBADA ), ARRAY_A );
		if ( $familia_id <= 0 || ! is_array( $fila ) || ! ANPA_Socios_Colab::vixente( (string) $fila['valida_dende'], (string) $fila['valida_ata'], current_time( 'Y-m-d' ) ) ) {
			return new WP_Error( 'anpa_colab_oferta_non_disponible', __( 'Esa oferta non está dispoñible neste comercio.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		if ( (int) $fila['usos_familia'] <= 0 ) {
			return new WP_Error( 'anpa_colab_ilimitada', __( 'Esta vantaxe non ten límite de usos: aplícaa directamente, non hai que rexistrala.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		// 1.131.0: fails closed (shared helper): without the lock nothing is inserted and the
		// existing «no uses» refusal below is the answer.
		$res = ANPA_Socios_Rate_Limiter::baixo_bloqueo( 'anpa_colab_uso_' . $oferta_id . '_' . $familia_id, static function () use ( $wpdb, $u, $o, $familia_id, $oferta_id, $comercio_id ): array {
			// The count stays a derived table, so MySQL reads the uses before inserting into them.
			$n  = $wpdb->query( $wpdb->prepare( "INSERT INTO {$u} ( oferta_id, comercio_id, familia_id, creado_ts, desfeito_ts ) SELECT o.id, o.comercio_id, %d, %d, 0 FROM {$o} o, ( SELECT COUNT(*) AS usados FROM {$u} x JOIN {$o} y ON y.id = x.oferta_id WHERE x.oferta_id = %d AND x.familia_id = %d AND x.desfeito_ts = 0 AND x.creado_ts > GREATEST( y.usos_dende_ts, IF( y.usos_periodo = 'dia', %d, 0 ) ) ) k WHERE o.id = %d AND o.comercio_id = %d AND o.estado = %s AND o.usos_familia > 0 AND k.usados < o.usos_familia", $familia_id, time(), $oferta_id, $familia_id, self::dia_dende(), $oferta_id, $comercio_id, ANPA_Socios_Colab::APROBADA ) );
			return array( $n, (int) $wpdb->insert_id );
		} );
		if ( ! is_array( $res ) ) {
			// 1.132.0: the lock did not answer: nothing was registered, and it is not «no uses left».
			return new WP_Error( 'anpa_colab_ocupado', __( 'Non se puido rexistrar agora. Téntao de novo nun momento.', 'anpa-socios' ), array( 'status' => 503 ) );
		}
		$n  = $res[0];
		$id = $res[1];
		// phpcs:enable
		if ( 1 !== (int) $n || $id <= 0 ) {
			$mensaxe = 'dia' === (string) $fila['usos_periodo']
				? __( 'Esta familia xa usou hoxe esta vantaxe. Poderá usala de novo mañá.', 'anpa-socios' )
				: __( 'Esta familia xa non ten usos desta oferta.', 'anpa-socios' );
			return new WP_Error( 'anpa_colab_sen_usos', $mensaxe, array( 'status' => 409 ) );
		}

		return $id;
	}

	/**
	 * Undoes a use this same shop applied to this same family in the last
	 * ANPA_Socios_Colab::DESFACER_SEGUNDOS (1.120.0: 15 minutes; the row
	 * stays, marked as undone).
	 *
	 * @param  int $comercio_id Shop id (from the till key).
	 * @param  int $familia_id  Family id (from the card code).
	 * @param  int $uso_id      Use id.
	 * @param  int $agora       1.120.0: reference time (0 = now).
	 * @return bool
	 */
	public static function desfacer_uso( int $comercio_id, int $familia_id, int $uso_id, int $agora = 0 ): bool {
		global $wpdb;
		$agora = $agora > 0 ? $agora : time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; scoped to the shop and the family.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::usos() . ' SET desfeito_ts = %d WHERE id = %d AND comercio_id = %d AND familia_id = %d AND desfeito_ts = 0 AND creado_ts >= %d', $agora, $uso_id, $comercio_id, $familia_id, $agora - ANPA_Socios_Colab::DESFACER_SEGUNDOS ) );

		return 1 === (int) $n;
	}

	/**
	 * 1.120.0: why a use of this shop and family could not be undone:
	 * 'desfeito' (already undone or cancelled), 'prazo' (the time is over)
	 * or 'non_atopado'. Nothing about the family is read but this use.
	 *
	 * @param  int $comercio_id Shop id (from the till key).
	 * @param  int $familia_id  Family id (from the card code).
	 * @param  int $uso_id      Use id.
	 * @param  int $agora       Reference time (0 = now).
	 * @return string
	 */
	public static function motivo_non_desfacer( int $comercio_id, int $familia_id, int $uso_id, int $agora = 0 ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; scoped to the shop and the family.
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT creado_ts, desfeito_ts FROM ' . ANPA_Socios_Colab_DB::usos() . ' WHERE id = %d AND comercio_id = %d AND familia_id = %d', $uso_id, $comercio_id, $familia_id ), ARRAY_A );
		if ( ! is_array( $r ) ) {
			return 'non_atopado';
		}
		if ( (int) $r['desfeito_ts'] > 0 ) {
			return 'desfeito';
		}

		return ANPA_Socios_Colab::pode_desfacer( (int) $r['creado_ts'], $agora > 0 ? $agora : time() ) ? '' : 'prazo';
	}

	/**
	 * 1.120.0: one use for the junta (the «Anular este uso» confirmation):
	 * shop, offer, family number and times. Admin only.
	 *
	 * @param  int $uso_id Use id.
	 * @return array{id:int,oferta_id:int,oferta_titulo:string,comercio_id:int,comercio_nome:string,familia_id:int,creado_ts:int,desfeito_ts:int,anulado_por:string,anulado_motivo:string}|null
	 */
	public static function uso( int $uso_id ) {
		global $wpdb;
		$u = ANPA_Socios_Colab_DB::usos();
		$o = ANPA_Socios_Colab_DB::ofertas();
		$c = ANPA_Socios_Colab_DB::comercios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT x.*, COALESCE(o.titulo, '') AS oferta_titulo, COALESCE(c.nome, '') AS comercio_nome FROM {$u} x LEFT JOIN {$o} o ON o.id = x.oferta_id LEFT JOIN {$c} c ON c.id = x.comercio_id WHERE x.id = %d", $uso_id ), ARRAY_A );
		if ( ! is_array( $r ) ) {
			return null;
		}

		return array(
			'id'             => (int) $r['id'],
			'oferta_id'      => (int) $r['oferta_id'],
			'oferta_titulo'  => (string) $r['oferta_titulo'],
			'comercio_id'    => (int) $r['comercio_id'],
			'comercio_nome'  => (string) $r['comercio_nome'],
			'familia_id'     => (int) $r['familia_id'],
			'creado_ts'      => (int) $r['creado_ts'],
			'desfeito_ts'    => (int) $r['desfeito_ts'],
			'anulado_por'    => (string) ( $r['anulado_por'] ?? '' ),
			'anulado_motivo' => (string) ( $r['anulado_motivo'] ?? '' ),
		);
	}

	/**
	 * 1.120.0: the junta cancels a use applied by mistake, with no time
	 * limit: the family gets that use back (the same mechanics as undoing it
	 * at the till: the row stays, marked undone) and the row says who
	 * cancelled it and when. Only a use applied and not undone; one
	 * statement, so two clicks never cancel twice. Audited. The shop and
	 * the family are not told (no family data goes anywhere).
	 *
	 * @param  int    $uso_id Use id.
	 * @param  string $por    Admin email.
	 * @param  string $motivo Optional reason (kept with the use, for the junta only).
	 * @param  int    $agora  Reference time (0 = now).
	 * @return bool True when this call cancelled it.
	 */
	public static function anular_uso( int $uso_id, string $por, string $motivo = '', int $agora = 0 ): bool {
		global $wpdb;
		$por = strtolower( trim( $por ) );
		if ( $uso_id <= 0 || '' === $por ) {
			return false;
		}
		$agora  = $agora > 0 ? $agora : time();
		$motivo = ANPA_Socios_Colab::texto( $motivo, ANPA_Socios_Colab::MOTIVO_ANULACION_MAX );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::usos() . ' SET desfeito_ts = %d, anulado_por = %s, anulado_motivo = %s WHERE id = %d AND desfeito_ts = 0', $agora, $por, $motivo, $uso_id ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( $por, 'admin', 'uso_colab', (string) $uso_id, 'uso_anulado' );

		return true;
	}

	/**
	 * Offer of a use this shop applied (1.106.0, for the checks log), or 0.
	 *
	 * @param  int $comercio_id Shop id (from the till key).
	 * @param  int $uso_id      Use id.
	 * @return int
	 */
	public static function oferta_do_uso( int $comercio_id, int $uso_id ): int {
		global $wpdb;
		if ( $uso_id <= 0 ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; scoped to the shop.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT oferta_id FROM ' . ANPA_Socios_Colab_DB::usos() . ' WHERE id = %d AND comercio_id = %d', $uso_id, $comercio_id ) );
	}

	// ── Card checks log (1.106.0) ─────────────────────────────────────

	/**
	 * Keyed digest of a device (IP and user agent): the same device gives the
	 * same digest, and neither the IP nor the user agent can be read back.
	 *
	 * @param  string $ip IP address.
	 * @param  string $ua User agent.
	 * @return string 64 hex characters.
	 */
	public static function pegada_dispositivo( string $ip, string $ua ): string {
		return hash_hmac( 'sha256', $ip . '|' . $ua, self::segredo( 'disp' ) );
	}

	/**
	 * Logs a card check («the card was checked, a possible use»), a use or
	 * an undone use. A check identical to one in the last
	 * CONSULTA_REPETIDA_SEGUNDOS (same family, shop, result and device) is
	 * not logged again, decided in the same statement as the insert. It never
	 * throws nor breaks the request it is called from.
	 *
	 * @param  array<string,mixed> $e familia_id, comercio_id, oferta_id, tipo ('consulta' | 'uso' | 'desfeito'),
	 *                                resultado ('valida' | 'non_valida'), orixe ('publica' | 'caixa'), disp,
	 *                                uso_id (1.120.0: the use a 'uso' or 'desfeito' row is about).
	 * @return void
	 */
	public static function rexistrar_consulta( array $e ): void {
		global $wpdb;
		$suppress = null;
		try {
			$tipo = (string) ( $e['tipo'] ?? '' );
			if ( ! in_array( $tipo, array( 'consulta', 'uso', 'desfeito' ), true ) ) {
				return;
			}
			$resultado = 'non_valida' === (string) ( $e['resultado'] ?? '' ) ? 'non_valida' : 'valida';
			$orixe     = 'caixa' === (string) ( $e['orixe'] ?? '' ) ? 'caixa' : 'publica';
			$disp      = strtolower( (string) ( $e['disp'] ?? '' ) );
			$disp      = 1 === preg_match( '/^[0-9a-f]{64}$/', $disp ) ? $disp : '';
			$familia   = max( 0, (int) ( $e['familia_id'] ?? 0 ) );
			$comercio  = max( 0, (int) ( $e['comercio_id'] ?? 0 ) );
			$oferta    = max( 0, (int) ( $e['oferta_id'] ?? 0 ) );
			$uso_id    = 'consulta' === $tipo ? 0 : max( 0, (int) ( $e['uso_id'] ?? 0 ) );
			$agora     = time();
			$t         = ANPA_Socios_Colab_DB::consultas();
			$suppress  = $wpdb->suppress_errors( true );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, fixed name.
			if ( 'consulta' === $tipo ) {
				// 1.131.0: fails closed (shared helper): without the lock the check is NOT logged (no
				// unlocked insert that could repeat an identical row); the check itself is unaffected.
				ANPA_Socios_Rate_Limiter::baixo_bloqueo( 'anpa_colab_cons_' . md5( $familia . '|' . $comercio . '|' . $resultado . '|' . $disp ), static function () use ( $wpdb, $t, $familia, $comercio, $oferta, $resultado, $orixe, $disp, $agora ): void {
					// One statement: insert only when no identical check is in the window.
					// The inner select is a derived table (as in aplicar_uso()), so MySQL
					// reads the insert's own table before writing to it.
					$wpdb->query( $wpdb->prepare( "INSERT INTO {$t} ( familia_id, comercio_id, oferta_id, tipo, resultado, orixe, disp, creado_ts ) SELECT %d, %d, %d, 'consulta', %s, %s, %s, %d FROM DUAL WHERE NOT EXISTS ( SELECT 1 FROM ( SELECT id FROM {$t} WHERE tipo = 'consulta' AND familia_id = %d AND comercio_id = %d AND resultado = %s AND disp = %s AND creado_ts >= %d LIMIT 1 ) r )", $familia, $comercio, $oferta, $resultado, $orixe, $disp, $agora, $familia, $comercio, $resultado, $disp, $agora - ANPA_Socios_Colab::CONSULTA_REPETIDA_SEGUNDOS ) );
				} );
			} else {
				$wpdb->insert(
					$t,
					array( 'familia_id' => $familia, 'comercio_id' => $comercio, 'oferta_id' => $oferta, 'tipo' => $tipo, 'resultado' => $resultado, 'orixe' => $orixe, 'disp' => $disp, 'uso_id' => $uso_id, 'creado_ts' => $agora ),
					array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d' )
				);
			}
			// phpcs:enable
		} catch ( Throwable $ex ) {
			unset( $ex ); // The log must never break the check or the use.
		} finally {
			if ( null !== $suppress ) {
				$wpdb->suppress_errors( $suppress );
			}
		}
	}

	/**
	 * The card checks log for the admin, newest first.
	 *
	 * @param  array<string,mixed> $filtros  familia_id, comercio_id, oferta_id, tipo, resultado, dende_ts, ata_ts (all optional).
	 * @param  int                 $limite   Rows (1–500).
	 * @param  int                 $offset   Rows to skip.
	 * 1.120.0: a 'uso' row also carries its use (`uso_id`, 0 = not found) and
	 * that use's state (`uso_estado`: 'activo', 'desfeito' or 'anulado', ''
	 * for other rows) with who cancelled it and when. Rows logged before
	 * 1.120.0 carry no use id: the use of the same offer, shop and family
	 * applied within USO_MARXE_SEGUNDOS of the row is taken (an active one
	 * first).
	 *
	 * @return array<int,array{id:int,familia_id:int,comercio_id:int,comercio_nome:string,oferta_id:int,oferta_titulo:string,tipo:string,resultado:string,orixe:string,creado_ts:int,uso_id:int,uso_estado:string,anulado_por:string,anulado_ts:int}>
	 */
	public static function consultas( array $filtros = array(), int $limite = 50, int $offset = 0 ): array {
		global $wpdb;
		$t      = ANPA_Socios_Colab_DB::consultas();
		$c      = ANPA_Socios_Colab_DB::comercios();
		$o      = ANPA_Socios_Colab_DB::ofertas();
		$u      = ANPA_Socios_Colab_DB::usos();
		$w      = self::filtros_consultas( $filtros );
		$limite = max( 1, min( 500, $limite ) );
		$offset = max( 0, $offset );
		$marxe  = self::USO_MARXE_SEGUNDOS;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own tables; the WHERE is built from placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT k.id, k.familia_id, k.comercio_id, COALESCE(c.nome, '') AS comercio_nome, k.oferta_id, COALESCE(o.titulo, '') AS oferta_titulo, k.tipo, k.resultado, k.orixe, k.creado_ts, IF( k.tipo = 'uso', IF( k.uso_id > 0, k.uso_id, COALESCE( ( SELECT x.id FROM {$u} x WHERE x.oferta_id = k.oferta_id AND x.comercio_id = k.comercio_id AND x.familia_id = k.familia_id AND k.familia_id > 0 AND x.creado_ts BETWEEN k.creado_ts - {$marxe} AND k.creado_ts + {$marxe} ORDER BY x.desfeito_ts ASC, ABS( CAST( x.creado_ts AS SIGNED ) - CAST( k.creado_ts AS SIGNED ) ) ASC, x.id ASC LIMIT 1 ), 0 ) ), 0 ) AS uso_ligado FROM {$t} k LEFT JOIN {$c} c ON c.id = k.comercio_id AND k.comercio_id > 0 LEFT JOIN {$o} o ON o.id = k.oferta_id AND k.oferta_id > 0 WHERE {$w['sql']} ORDER BY k.creado_ts DESC, k.id DESC LIMIT %d OFFSET %d", array_merge( $w['args'], array( $limite, $offset ) ) ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		// The state of the linked uses, in one read.
		$ids = array_values( array_unique( array_filter( array_map( static function ( $r ) {
			return (int) ( $r['uso_ligado'] ?? 0 );
		}, $rows ) ) ) );
		$estados = array();
		if ( array() !== $ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table; the ids are integers.
			$us = $wpdb->get_results( 'SELECT id, desfeito_ts, anulado_por FROM ' . $u . ' WHERE id IN ( ' . implode( ',', array_map( 'intval', $ids ) ) . ' )', ARRAY_A );
			foreach ( is_array( $us ) ? $us : array() as $x ) {
				$estados[ (int) $x['id'] ] = $x;
			}
		}
		$out = array();
		foreach ( $rows as $r ) {
			$uso    = (int) ( $r['uso_ligado'] ?? 0 );
			$x      = $estados[ $uso ] ?? null;
			$estado = '';
			if ( null !== $x ) {
				$estado = (int) $x['desfeito_ts'] <= 0 ? 'activo' : ( '' !== (string) $x['anulado_por'] ? 'anulado' : 'desfeito' );
			}
			$out[] = array(
				'id'            => (int) $r['id'],
				'familia_id'    => (int) $r['familia_id'],
				'comercio_id'   => (int) $r['comercio_id'],
				'comercio_nome' => (int) $r['comercio_id'] > 0 ? (string) $r['comercio_nome'] : '',
				'oferta_id'     => (int) $r['oferta_id'],
				'oferta_titulo' => (int) $r['oferta_id'] > 0 ? (string) $r['oferta_titulo'] : '',
				'tipo'          => (string) $r['tipo'],
				'resultado'     => (string) $r['resultado'],
				'orixe'         => (string) $r['orixe'],
				'creado_ts'     => (int) $r['creado_ts'],
				'uso_id'        => null !== $x ? $uso : 0,
				'uso_estado'    => $estado,
				'anulado_por'   => 'anulado' === $estado ? (string) $x['anulado_por'] : '',
				'anulado_ts'    => 'anulado' === $estado ? (int) $x['desfeito_ts'] : 0,
			);
		}

		return $out;
	}

	/**
	 * Rows of the card checks log that match the filters.
	 *
	 * @param  array<string,mixed> $filtros Same as consultas().
	 * @return int
	 */
	public static function consultas_total( array $filtros = array() ): int {
		global $wpdb;
		$t = ANPA_Socios_Colab_DB::consultas();
		$w = self::filtros_consultas( $filtros );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table; the WHERE is built from placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} k WHERE {$w['sql']}", $w['args'] ) );
	}

	/**
	 * Figures of the card checks log between two moments (both included).
	 *
	 * `consultas` counts every check (valid or not); `familias` the distinct
	 * families with a valid check or a use; `por_dia` covers every day of the
	 * range in the site timezone (only the days with data when it spans more
	 * than 1000 days).
	 *
	 * @param  int $dende_ts From (Unix).
	 * @param  int $ata_ts   To (Unix).
	 * @return array{consultas:int,validas:int,non_validas:int,usos:int,desfeitos:int,familias:int,por_comercio:array<int,array{comercio_id:int,nome:string,consultas:int,usos:int}>,por_dia:array<string,array{consultas:int,usos:int}>}
	 */
	public static function estatisticas_consultas( int $dende_ts, int $ata_ts ): array {
		global $wpdb;
		$dende_ts = max( 0, $dende_ts );
		$ata_ts   = max( $dende_ts, $ata_ts );
		$t        = ANPA_Socios_Colab_DB::consultas();
		$c        = ANPA_Socios_Colab_DB::comercios();
		$out      = array( 'consultas' => 0, 'validas' => 0, 'non_validas' => 0, 'usos' => 0, 'desfeitos' => 0, 'familias' => 0, 'por_comercio' => array(), 'por_dia' => array() );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$tot = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(tipo = 'consulta') AS consultas, SUM(tipo = 'consulta' AND resultado = 'valida') AS validas, SUM(tipo = 'consulta' AND resultado = 'non_valida') AS non_validas, SUM(tipo = 'uso') AS usos, SUM(tipo = 'desfeito') AS desfeitos, COUNT(DISTINCT CASE WHEN familia_id > 0 AND ( ( tipo = 'consulta' AND resultado = 'valida' ) OR tipo = 'uso' ) THEN familia_id END) AS familias FROM {$t} WHERE creado_ts BETWEEN %d AND %d", $dende_ts, $ata_ts ), ARRAY_A );
		$com = $wpdb->get_results( $wpdb->prepare( "SELECT k.comercio_id, COALESCE(c.nome, '') AS nome, SUM(k.tipo = 'consulta') AS consultas, SUM(k.tipo = 'uso') AS usos FROM {$t} k LEFT JOIN {$c} c ON c.id = k.comercio_id AND k.comercio_id > 0 WHERE k.creado_ts BETWEEN %d AND %d GROUP BY k.comercio_id, c.nome ORDER BY consultas DESC, k.comercio_id ASC", $dende_ts, $ata_ts ), ARRAY_A );
		// Quarter-hour buckets, turned into local days in PHP (any timezone offset falls on a quarter hour).
		$dia = $wpdb->get_results( $wpdb->prepare( "SELECT FLOOR(creado_ts / 900) AS b, SUM(tipo = 'consulta') AS consultas, SUM(tipo = 'uso') AS usos FROM {$t} WHERE creado_ts BETWEEN %d AND %d GROUP BY b", $dende_ts, $ata_ts ), ARRAY_A );
		// phpcs:enable
		if ( is_array( $tot ) ) {
			foreach ( array( 'consultas', 'validas', 'non_validas', 'usos', 'desfeitos', 'familias' ) as $k ) {
				$out[ $k ] = (int) ( $tot[ $k ] ?? 0 );
			}
		}
		foreach ( is_array( $com ) ? $com : array() as $r ) {
			$out['por_comercio'][] = array(
				'comercio_id' => (int) $r['comercio_id'],
				'nome'        => (int) $r['comercio_id'] > 0 ? (string) $r['nome'] : '',
				'consultas'   => (int) $r['consultas'],
				'usos'        => (int) $r['usos'],
			);
		}
		$tz = wp_timezone();
		if ( $ata_ts - $dende_ts <= 1000 * DAY_IN_SECONDS ) {
			$d   = ( new DateTimeImmutable( '@' . $dende_ts ) )->setTimezone( $tz )->setTime( 0, 0 );
			$fin = ( new DateTimeImmutable( '@' . $ata_ts ) )->setTimezone( $tz )->format( 'Y-m-d' );
			while ( $d->format( 'Y-m-d' ) <= $fin ) {
				$out['por_dia'][ $d->format( 'Y-m-d' ) ] = array( 'consultas' => 0, 'usos' => 0 );
				$d = $d->modify( '+1 day' );
			}
		}
		foreach ( is_array( $dia ) ? $dia : array() as $r ) {
			$ymd = ( new DateTimeImmutable( '@' . ( (int) $r['b'] * 900 ) ) )->setTimezone( $tz )->format( 'Y-m-d' );
			if ( ! isset( $out['por_dia'][ $ymd ] ) ) {
				$out['por_dia'][ $ymd ] = array( 'consultas' => 0, 'usos' => 0 );
			}
			$out['por_dia'][ $ymd ]['consultas'] += (int) $r['consultas'];
			$out['por_dia'][ $ymd ]['usos']      += (int) $r['usos'];
		}
		ksort( $out['por_dia'] );

		return $out;
	}

	/**
	 * Unlinks a family from the card checks log (when it leaves for good):
	 * its rows stay for the counts with familia_id 0.
	 *
	 * @param  int $familia_id Family id.
	 * @return int Rows changed.
	 */
	public static function anonimizar_consultas( int $familia_id ): int {
		global $wpdb;
		if ( $familia_id <= 0 ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::consultas() . ' SET familia_id = 0 WHERE familia_id = %d', $familia_id ) );

		return false === $n ? 0 : (int) $n;
	}

	/**
	 * Forgets a family that is deleted for good (1.106.0): its log rows and
	 * its uses stay for the counts but point to nobody, and its card row is
	 * removed, so an old card or a screenshot scanned later is an unknown
	 * code (it can no longer be linked to the family, nor become valid for a
	 * new family that happened to get the same id).
	 *
	 * Runs no schema change and never fails the caller: the results of its
	 * three statements are not checked.
	 *
	 * @param  int $familia_id Family id.
	 * @return void
	 */
	public static function esquecer_familia( int $familia_id ): void {
		global $wpdb;
		if ( $familia_id <= 0 ) {
			return;
		}
		self::anonimizar_consultas( $familia_id );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::usos() . ' SET familia_id = 0 WHERE familia_id = %d', $familia_id ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ANPA_Socios_Colab_DB::familias() . ' WHERE familia_id = %d', $familia_id ) );
		// phpcs:enable
	}

	/**
	 * Clears the page cache of the public list once per local day (1.106.0).
	 * An offer is in force by its dates, and the cached page would otherwise
	 * keep yesterday's answer: an offer that starts today missing, one that
	 * ended yesterday still shown. Called from the hourly job.
	 *
	 * @return void
	 */
	public static function limpar_cache_diaria(): void {
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			return;
		}
		$hoxe = current_time( 'Y-m-d' );
		if ( $hoxe === (string) get_option( self::OPTION_CACHE_DIA, '' ) ) {
			return;
		}
		update_option( self::OPTION_CACHE_DIA, $hoxe, false );
		self::limpar_cache();
	}

	/**
	 * WHERE of the log filters, with placeholders only.
	 *
	 * @param  array<string,mixed> $f Filters (see consultas()).
	 * @return array{sql:string,args:array<int,int|string>}
	 */
	private static function filtros_consultas( array $f ): array {
		$sql  = array( '1 = %d' );
		$args = array( 1 );
		foreach ( array( 'familia_id', 'comercio_id', 'oferta_id' ) as $k ) {
			if ( isset( $f[ $k ] ) && '' !== $f[ $k ] && is_numeric( $f[ $k ] ) ) {
				$sql[]  = 'k.' . $k . ' = %d';
				$args[] = max( 0, (int) $f[ $k ] );
			}
		}
		if ( isset( $f['tipo'] ) && in_array( (string) $f['tipo'], array( 'consulta', 'uso', 'desfeito' ), true ) ) {
			$sql[]  = 'k.tipo = %s';
			$args[] = (string) $f['tipo'];
		}
		if ( isset( $f['resultado'] ) && in_array( (string) $f['resultado'], array( 'valida', 'non_valida' ), true ) ) {
			$sql[]  = 'k.resultado = %s';
			$args[] = (string) $f['resultado'];
		}
		if ( isset( $f['dende_ts'] ) && is_numeric( $f['dende_ts'] ) && (int) $f['dende_ts'] > 0 ) {
			$sql[]  = 'k.creado_ts >= %d';
			$args[] = (int) $f['dende_ts'];
		}
		if ( isset( $f['ata_ts'] ) && is_numeric( $f['ata_ts'] ) && (int) $f['ata_ts'] > 0 ) {
			$sql[]  = 'k.creado_ts <= %d';
			$args[] = (int) $f['ata_ts'];
		}

		return array( 'sql' => implode( ' AND ', $sql ), 'args' => $args );
	}

	/**
	 * Uses per offer that were not undone: total and in the last 30 days.
	 *
	 * @since  1.105.0
	 * @param  int $comercio_id One shop only (0 = every shop).
	 * @return array<int,array{total:int,mes:int}> Keyed by offer id.
	 */
	public static function usos( int $comercio_id = 0 ): array {
		global $wpdb;
		$t     = ANPA_Socios_Colab_DB::usos();
		$dende = time() - 30 * DAY_IN_SECONDS;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		if ( $comercio_id > 0 ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT oferta_id, COUNT(*) AS total, SUM(creado_ts >= %d) AS mes FROM {$t} WHERE comercio_id = %d AND desfeito_ts = 0 GROUP BY oferta_id", $dende, $comercio_id ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT oferta_id, COUNT(*) AS total, SUM(creado_ts >= %d) AS mes FROM {$t} WHERE desfeito_ts = 0 GROUP BY oferta_id", $dende ), ARRAY_A );
		}
		// phpcs:enable
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$out[ (int) $r['oferta_id'] ] = array( 'total' => (int) $r['total'], 'mes' => (int) $r['mes'] );
		}

		return $out;
	}

	// ── Images ────────────────────────────────────────────────────────

	/**
	 * Takes an uploaded logo or offer image: at most 3 MB, only JPEG / PNG /
	 * WebP (checked by name and by content), ALWAYS decoded and re-encoded (at
	 * most 800×800, metadata dropped) and only the re-encoded file is stored,
	 * as an attachment with no parent. This is the upload gate (a real
	 * uploaded file, the hourly limit); the rest is crear_imaxe(), shared with
	 * the images that come from a link.
	 *
	 * @param  int    $comercio_id  Shop id (from the session; 0 for a contact or an application).
	 * @param  mixed  $ficheiro     One entry of the request's file params.
	 * @param  string $titulo       Attachment title (the shop name).
	 * @param  string $chave_limite 1.122.0: what the hourly limit counts by ('' = the shop id).
	 * @param  bool   $limitar      1.122.0: false only on the junta's own screens (behind a capability check).
	 * @return int|WP_Error Attachment id.
	 */
	public static function recibir_imaxe( int $comercio_id, $ficheiro, string $titulo, string $chave_limite = '', bool $limitar = true ) {
		if ( ! is_array( $ficheiro ) || UPLOAD_ERR_OK !== (int) ( $ficheiro['error'] ?? UPLOAD_ERR_NO_FILE ) || empty( $ficheiro['tmp_name'] ) || ! is_uploaded_file( (string) $ficheiro['tmp_name'] ) ) {
			return new WP_Error( 'anpa_colab_imaxe', __( 'Non se recibiu a imaxe. Téntao de novo.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		if ( $limitar ) {
			$chave = 'anpa_colab_subidas_' . ( '' !== $chave_limite ? $chave_limite : (string) $comercio_id );
			$feito = (int) get_transient( $chave );
			if ( $feito >= self::SUBIDAS_HORA ) {
				return new WP_Error( 'anpa_colab_limite', __( 'Demasiadas imaxes seguidas. Téntao de novo dentro dunha hora.', 'anpa-socios' ), array( 'status' => 429 ) );
			}
			set_transient( $chave, $feito + 1, HOUR_IN_SECONDS );
		}

		return self::crear_imaxe( $comercio_id, (string) $ficheiro['tmp_name'], (string) ( $ficheiro['name'] ?? '' ), $titulo, '' );
	}

	/**
	 * 1.122.0: the image behind a link, downloaded ONCE and handled exactly
	 * like an upload (same checks, reduced to 800 px, metadata dropped, same
	 * moderation by the junta). Only http / https, wp_safe_remote_get(), at
	 * most MAX_BYTES_IMAXE; the temporary file is always deleted. The link is
	 * kept as attachment meta so the image can be downloaded again.
	 *
	 * @param  string $url          Image link.
	 * @param  string $titulo       Attachment title.
	 * @param  string $chave_limite What the hourly limit counts by (the same counter as the uploads); '' = not limited (junta screens, behind a capability check).
	 * @param  int    $comercio_id  Shop that owns it (0 = none yet: a contact or an application).
	 * @return int|WP_Error Attachment id.
	 */
	public static function imaxe_dende_url( string $url, string $titulo, string $chave_limite, int $comercio_id = 0 ) {
		$url = trim( $url );
		if ( '' === ANPA_Socios_Colab::web_publica( $url ) || strlen( $url ) > ANPA_Socios_Colab::LIGAZON_IMAXE_MAX ) {
			return new WP_Error( 'anpa_colab_imaxe', __( 'O enlace á imaxe ten que comezar por http:// ou https://.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		if ( '' !== $chave_limite ) {
			$chave = 'anpa_colab_subidas_' . $chave_limite;
			$feito = (int) get_transient( $chave );
			if ( $feito >= self::SUBIDAS_HORA ) {
				return new WP_Error( 'anpa_colab_limite', __( 'Demasiadas imaxes seguidas. Téntao de novo dentro dunha hora.', 'anpa-socios' ), array( 'status' => 429 ) );
			}
			set_transient( $chave, $feito + 1, HOUR_IN_SECONDS );
		}
		$non = new WP_Error( 'anpa_colab_imaxe', __( 'Non se puido descargar a imaxe do enlace. Comproba que o enlace leva a unha imaxe pública.', 'anpa-socios' ), array( 'status' => 422 ) );
		$res = self::descargar_publica( $url );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return $non;
		}
		$corpo = (string) wp_remote_retrieve_body( $res );
		if ( strlen( $corpo ) > self::MAX_BYTES_IMAXE ) {
			return new WP_Error( 'anpa_colab_imaxe_grande', __( 'A imaxe non pode pasar de 3 MB.', 'anpa-socios' ), array( 'status' => 413 ) );
		}
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = wp_tempnam( 'logo' );
		if ( ! is_string( $tmp ) || '' === $tmp ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		try {
			if ( '' === $corpo || false === file_put_contents( $tmp, $corpo ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- the temporary file of the download.
				return $non;
			}
			// The link's name may have no (or a wrong) extension: the name given to the checks carries the real type.
			$gi   = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not an image = rejected.
			$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' )[ is_array( $gi ) ? (string) ( $gi['mime'] ?? '' ) : '' ] ?? '';
			$nome = (string) wp_basename( (string) parse_url( $url, PHP_URL_PATH ) );

			return self::crear_imaxe( $comercio_id, $tmp, '' !== $ext ? 'imaxe.' . $ext : $nome, $titulo, $url, $nome );
		} finally {
			wp_delete_file( $tmp );
		}
	}

	/**
	 * 1.128.0: GET of a public link that never reaches the site's own network.
	 * Redirects are not followed by the HTTP API: each hop (the first link and
	 * up to MAX_SALTOS_IMAXE redirects) is checked with wp_http_validate_url()
	 * AND against the addresses its host resolves to (private, loopback,
	 * link-local and reserved ranges refused), so a redirect or a host that
	 * answers with an internal address is not fetched.
	 *
	 * @param  string $url Link (http / https).
	 * @return array|WP_Error Final response, or an error when a hop is refused or fails.
	 */
	private static function descargar_publica( string $url ) {
		for ( $salto = 0; $salto <= self::MAX_SALTOS_IMAXE; $salto++ ) {
			if ( ! self::url_publica( $url ) ) {
				return new WP_Error( 'anpa_colab_url_interna', 'Enlace non público' );
			}
			$res = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 10,
					'redirection'         => 0,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => self::MAX_BYTES_IMAXE + 1,
					'headers'             => array( 'Accept' => 'image/jpeg,image/png,image/webp' ),
				)
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$codigo = (int) wp_remote_retrieve_response_code( $res );
			if ( ! in_array( $codigo, array( 301, 302, 303, 307, 308 ), true ) ) {
				return $res;
			}
			$destino = trim( (string) wp_remote_retrieve_header( $res, 'location' ) );
			if ( '' !== $destino && '/' === $destino[0] && '/' !== ( $destino[1] ?? '' ) ) {
				$p       = parse_url( $url );
				$destino = (string) ( $p['scheme'] ?? '' ) . '://' . (string) ( $p['host'] ?? '' ) . ( isset( $p['port'] ) ? ':' . (int) $p['port'] : '' ) . $destino;
			}
			$url = $destino;
		}

		return new WP_Error( 'anpa_colab_url_saltos', 'Demasiadas redireccións' );
	}

	/**
	 * Whether a link may be fetched: http(s), accepted by WordPress and every
	 * address of its host public. Pure apart from the DNS lookup.
	 *
	 * @param  string $url Link.
	 * @return bool
	 */
	public static function url_publica( string $url ): bool {
		if ( '' === ANPA_Socios_Colab::web_publica( $url ) || false === wp_http_validate_url( $url ) ) {
			return false;
		}
		$ips = self::ips_do_host( (string) parse_url( $url, PHP_URL_HOST ) );
		if ( array() === $ips ) {
			return false;
		}
		foreach ( $ips as $ip ) {
			if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
			// IPv4-mapped (::ffff:a.b.c.d) is judged as its IPv4 address.
			$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- already validated above.
			if ( is_string( $bin ) && 16 === strlen( $bin ) && "\0\0\0\0\0\0\0\0\0\0\xff\xff" === substr( $bin, 0, 12 )
				&& false === filter_var( (string) inet_ntop( substr( $bin, 12 ) ), FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
			// Link-local (fe80::/10) and unique-local (fc00::/7) IPv6 are not in every PHP version's lists.
			if ( is_string( $bin ) && 16 === strlen( $bin ) && ( ( 0xfe === ord( $bin[0] ) && 0x80 === ( ord( $bin[1] ) & 0xc0 ) ) || 0xfc === ( ord( $bin[0] ) & 0xfe ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Test seam: replaces the DNS lookup (host => addresses). Null = the real one.
	 *
	 * @var callable|null
	 */
	private static $resolutor = null;

	/**
	 * Installs (or, with null, removes) the test resolver.
	 *
	 * @param  callable|null $resolutor fn( string $host ): string[].
	 * @return void
	 */
	public static function probar_resolutor( ?callable $resolutor ): void {
		self::$resolutor = $resolutor;
	}

	/**
	 * Addresses (A and AAAA) a host name resolves to; an IP literal is itself.
	 *
	 * @param  string $host Host of a link.
	 * @return string[] Empty when it does not resolve.
	 */
	public static function ips_do_host( string $host ): array {
		$host = trim( $host, '[]' );
		if ( '' === $host ) {
			return array();
		}
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}
		if ( null !== self::$resolutor ) {
			return array_map( 'strval', (array) call_user_func( self::$resolutor, $host ) );
		}
		$v4    = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a name that does not resolve is refused.
		$ips   = is_array( $v4 ) ? $v4 : array();
		$aaaa  = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- same.
		foreach ( is_array( $aaaa ) ? $aaaa : array() as $r ) {
			if ( ! empty( $r['ipv6'] ) ) {
				$ips[] = (string) $r['ipv6'];
			}
		}

		return $ips;
	}

	/**
	 * 1.122.0: whether the image was loaded as doubtful: more than twice as
	 * wide as tall, or a file name that looks like a screenshot.
	 *
	 * @param  int $id Attachment id.
	 * @return bool
	 */
	public static function imaxe_dubidosa( int $id ): bool {
		return $id > 0 && '' !== (string) get_post_meta( $id, self::META_DUBIDOSA, true );
	}

	/**
	 * The validation, re-encoding and attachment of one image file, whatever
	 * its origin (an upload or a download).
	 *
	 * @param  int    $comercio_id Shop that owns it (0 = none yet).
	 * @param  string $tmp         File to read (never kept).
	 * @param  string $nome        Name whose extension is checked.
	 * @param  string $titulo      Attachment title.
	 * @param  string $orixe       Link it was downloaded from ('' = an upload).
	 * @param  string $nome_orixe  Name the doubtful check reads ('' = `$nome`).
	 * @return int|WP_Error Attachment id.
	 */
	private static function crear_imaxe( int $comercio_id, string $tmp, string $nome, string $titulo, string $orixe, string $nome_orixe = '' ) {
		$non = new WP_Error( 'anpa_colab_imaxe', __( 'A imaxe ten que ser JPG, PNG ou WebP.', 'anpa-socios' ), array( 'status' => 415 ) );
		$tam = (int) @filesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable = rejected below.
		if ( $tam <= 0 || $tam > self::MAX_BYTES_IMAXE ) {
			return new WP_Error( 'anpa_colab_imaxe_grande', __( 'A imaxe non pode pasar de 3 MB.', 'anpa-socios' ), array( 'status' => 413 ) );
		}
		$tipos = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
		$ft    = wp_check_filetype_and_ext( $tmp, sanitize_file_name( $nome ), array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp' ) );
		$gi    = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not an image = rejected.
		if ( empty( $ft['type'] ) || ! isset( $tipos[ (string) $ft['type'] ] ) || ! is_array( $gi ) || (string) ( $gi['mime'] ?? '' ) !== (string) $ft['type'] ) {
			return $non;
		}
		$w = (int) $gi[0];
		$h = (int) $gi[1];
		if ( $w < 1 || $h < 1 || $w * $h > 40000000 ) {
			return $non;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		// GD decodes to pixels and writes a new file: nothing of the original
		// (metadata, extra chunks, trailing data) survives.
		$so_gd = static function ( $editores ) {
			return in_array( 'WP_Image_Editor_GD', (array) $editores, true ) ? array( 'WP_Image_Editor_GD' ) : $editores;
		};
		add_filter( 'wp_image_editors', $so_gd );
		$ed = wp_get_image_editor( $tmp );
		if ( is_wp_error( $ed ) ) {
			remove_filter( 'wp_image_editors', $so_gd );
			return $non;
		}
		if ( $w > self::LADO_IMAXE || $h > self::LADO_IMAXE ) {
			$rs = $ed->resize( self::LADO_IMAXE, self::LADO_IMAXE, false );
			if ( is_wp_error( $rs ) ) {
				remove_filter( 'wp_image_editors', $so_gd );
				return $non;
			}
		}
		$ed->set_quality( 82 );
		$mime = (string) $ft['type'];
		if ( 'image/webp' === $mime && ! $ed::supports_mime_type( 'image/webp' ) ) {
			$mime = 'image/jpeg';
		}
		$up = wp_upload_dir();
		if ( ! empty( $up['error'] ) ) {
			remove_filter( 'wp_image_editors', $so_gd );
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$nome_novo = wp_unique_filename( $up['path'], 'colab-' . strtolower( wp_generate_password( 12, false, false ) ) . '.' . $tipos[ $mime ] );
		$saved     = $ed->save( trailingslashit( $up['path'] ) . $nome_novo, $mime );
		remove_filter( 'wp_image_editors', $so_gd );
		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$att = wp_insert_attachment(
			array(
				'post_mime_type' => (string) $saved['mime-type'],
				'post_title'     => ANPA_Socios_Colab::texto( $titulo, 120 ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			(string) $saved['path'],
			0,
			true
		);
		if ( is_wp_error( $att ) || (int) $att <= 0 ) {
			wp_delete_file( (string) $saved['path'] );
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		update_post_meta( (int) $att, self::META_COMERCIO, $comercio_id );
		if ( '' !== $orixe ) {
			update_post_meta( (int) $att, self::META_ORIXE, $orixe );
		}
		// 1.122.0: loaded anyway, but marked for the junta to look at.
		if ( ANPA_Socios_Colab::imaxe_dubidosa( $w, $h, '' !== $nome_orixe ? $nome_orixe : $nome ) ) {
			update_post_meta( (int) $att, self::META_DUBIDOSA, 1 );
		}
		wp_update_attachment_metadata( (int) $att, wp_generate_attachment_metadata( (int) $att, (string) $saved['path'] ) );

		return (int) $att;
	}

	/**
	 * 1.122.0: the logo of a contact or an application becomes the logo of a
	 * shop that has none yet: the shop owns it and it is approved (the junta
	 * approved the conversion). A shop that already has a logo keeps it.
	 *
	 * @param  int $comercio_id Shop id.
	 * @param  int $attachment  Attachment id of the contact's or application's logo.
	 * @return bool Whether the shop took it.
	 */
	public static function logo_para_comercio( int $comercio_id, int $attachment ): bool {
		global $wpdb;
		$c = $attachment > 0 ? self::comercio( $comercio_id ) : null;
		if ( null === $c || (int) $c['logo_id'] > 0 || '' === (string) get_post_meta( $attachment, self::META_COMERCIO, true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$ok = $wpdb->update( ANPA_Socios_Colab_DB::comercios(), array( 'logo_id' => $attachment, 'actualizado_en' => current_time( 'mysql' ) ), array( 'id' => $comercio_id ), array( '%d', '%s' ), array( '%d' ) );
		if ( false === $ok ) {
			return false;
		}
		update_post_meta( $attachment, self::META_COMERCIO, $comercio_id );
		update_post_meta( $attachment, self::META_APROBADA, 1 );
		self::limpar_cache();

		return true;
	}

	/**
	 * 1.122.0: whether the form sent a file (a chosen one, even a failed upload).
	 *
	 * @param  array<string,mixed> $ficheiro Entry of the file params.
	 * @return bool
	 */
	public static function ficheiro_escollido_imaxe( array $ficheiro ): bool {
		return array() !== $ficheiro && is_scalar( $ficheiro['error'] ?? null ) && UPLOAD_ERR_NO_FILE !== (int) $ficheiro['error'];
	}

	/**
	 * 1.122.0: deletes the image of a contact or an application that no shop
	 * uses (never an approved one, never anything that is not the module's own).
	 *
	 * @param  int $id Attachment id.
	 * @return void
	 */
	public static function descartar_imaxe( int $id ): void {
		self::borrar_imaxe_non_aprobada( $id );
	}

	/**
	 * URL of an attachment, or ''.
	 *
	 * @param  int    $id   Attachment id.
	 * @param  string $size Image size.
	 * @return string
	 */
	public static function imaxe_url( int $id, string $size = 'medium' ): string {
		if ( $id <= 0 ) {
			return '';
		}
		$u = wp_get_attachment_image_url( $id, $size );

		return is_string( $u ) ? $u : '';
	}

	/**
	 * Logo on the member card: the one the junta chose; otherwise the site
	 * icon (1.106.0: the round logo the website already uses, which is the
	 * one that fits the card's round frame) and, without it, the site logo.
	 *
	 * @return string URL or ''.
	 */
	public static function logo_carne_url(): string {
		$u = self::imaxe_url( ANPA_Socios_Colab_DB::logo_carne_id(), 'medium' );
		if ( '' === $u && function_exists( 'get_site_icon_url' ) ) {
			$u = (string) get_site_icon_url( 512 );
		}
		if ( '' === $u ) {
			$u = self::imaxe_url( (int) get_theme_mod( 'custom_logo', 0 ), 'medium' );
		}

		return $u;
	}

	/**
	 * Deletes an image a shop uploaded that was never approved (only the
	 * module's own uploads, never any other attachment).
	 *
	 * @param  int $id Attachment id.
	 * @return void
	 */
	private static function borrar_imaxe_non_aprobada( int $id ): void {
		if ( $id <= 0 || '' === (string) get_post_meta( $id, self::META_COMERCIO, true ) || '' !== (string) get_post_meta( $id, self::META_APROBADA, true ) ) {
			return;
		}
		wp_delete_attachment( $id, true );
	}

	/**
	 * 1.117.0: deletes from the media library every image a shop uploaded
	 * that was never approved (meta `_anpa_colab_comercio` and no
	 * `_anpa_colab_aprobada`), for the full wipe of the plugin's data. An
	 * approved one may be in a published post and is kept; any other
	 * attachment is never touched. Each one is checked again before it goes.
	 *
	 * @return int Images deleted.
	 */
	public static function borrar_imaxes_sen_aprobar(): int {
		if ( ! function_exists( 'get_posts' ) || ! function_exists( 'wp_delete_attachment' ) ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-off, irreversible wipe.
				'meta_query'       => array(
					'relation' => 'AND',
					array( 'key' => self::META_COMERCIO, 'compare' => 'EXISTS' ),
					array( 'key' => self::META_APROBADA, 'compare' => 'NOT EXISTS' ),
				),
			)
		);
		$n = 0;
		foreach ( is_array( $ids ) ? $ids : array() as $id ) {
			$id = (int) $id;
			if ( $id <= 0 || '' === (string) get_post_meta( $id, self::META_COMERCIO, true ) || '' !== (string) get_post_meta( $id, self::META_APROBADA, true ) ) {
				continue;
			}
			if ( wp_delete_attachment( $id, true ) ) {
				++$n;
			}
		}

		return $n;
	}

	/**
	 * Marks one of the module's images as approved (it may then be in a post).
	 *
	 * @param  int $id Attachment id.
	 * @return void
	 */
	private static function marcar_imaxe_aprobada( int $id ): void {
		if ( $id > 0 && '' !== (string) get_post_meta( $id, self::META_COMERCIO, true ) ) {
			update_post_meta( $id, self::META_APROBADA, 1 );
		}
	}

	// ── Helpers ───────────────────────────────────────────────────────

	/**
	 * 1.109.0: one notice of the module to the junta, by the channels ticked
	 * in Axustes xerais → Correos e avisos: the email (with the details) to
	 * the junta's inbox and/or a Telegram message, which only ever carries
	 * the fixed title, a line without names and the link to the tab.
	 * Best-effort: never throws.
	 *
	 * @param  string $aviso_id ANPA_Socios_Avisos_Xunta notice id.
	 * @param  string $asunto   Email subject.
	 * @param  string $html     Escaped email body ('' = no email for this event).
	 * @param  string $titulo   Telegram title (no names).
	 * @param  string $linha    Telegram line (no names).
	 * @param  string $vista    Tab of ANPA → Colaboradores the link opens ('' = Resumo).
	 * @return void
	 */
	public static function avisar_xunta( string $aviso_id, string $asunto, string $html, string $titulo, string $linha, string $vista = '' ): void {
		$correo = true;
		try {
			if ( class_exists( 'ANPA_Socios_Avisos_Xunta' ) ) {
				$correo = ANPA_Socios_Config::aviso_xunta( $aviso_id, ANPA_Socios_Avisos_Xunta::CORREO );
			}
		} catch ( \Throwable $e ) {
			$correo = true;
		}
		if ( $correo && '' !== $html ) {
			ANPA_Socios_Email::enviar_simple( ANPA_Socios_Config::master_email(), $asunto, $html );
		}
		if ( ! class_exists( 'ANPA_Socios_Telegram_Xunta' ) ) {
			return;
		}
		try {
			$url = '' === $vista ? self::admin_url() : add_query_arg( 'vista', $vista, self::admin_url() );
			ANPA_Socios_Telegram_Xunta::avisar( $aviso_id, $titulo, $linha, $url );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * URL of the junta's Colaboradores page.
	 *
	 * @return string
	 */
	public static function admin_url(): string {
		return admin_url( 'admin.php?page=' . self::ADMIN_SLUG );
	}

	/**
	 * The public list is on a cached page: drop the page cache when it changes.
	 *
	 * @return void
	 */
	public static function limpar_cache(): void {
		if ( class_exists( 'Cache_Enabler' ) && method_exists( 'Cache_Enabler', 'clear_complete_cache' ) ) {
			Cache_Enabler::clear_complete_cache();
		}
	}

	/**
	 * Secret a code is derived or looked up with (never stored, never sent).
	 *
	 * @param  string $para 'familia' / 'carne' (family code / its lookup) or
	 *                      'comercio' / 'caixa' (shop key / its lookup) or
	 *                      'disp' (device digest of the checks log, 1.106.0).
	 * @return string
	 */
	private static function segredo( string $para ): string {
		return wp_salt( 'auth' ) . '|anpa_colab_' . $para;
	}

	/**
	 * @param  int $familia_id Family id.
	 * @return array<string,mixed>|null
	 */
	private static function fila_carne( int $familia_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT qr_version, codigo_digest, sen_correo FROM ' . ANPA_Socios_Colab_DB::familias() . ' WHERE familia_id = %d', $familia_id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Counts one save of a shop (offers, images, data); false over the limit.
	 *
	 * @param  int $comercio_id Shop id.
	 * @return bool
	 */
	private static function contar_gardado( int $comercio_id ): bool {
		$chave = 'anpa_colab_gardados_' . $comercio_id;
		$feito = (int) get_transient( $chave );
		if ( $feito >= ANPA_Socios_Colab::GARDADOS_HORA ) {
			return false;
		}
		set_transient( $chave, $feito + 1, HOUR_IN_SECONDS );

		return true;
	}

	/**
	 * @return WP_Error Too many saves.
	 */
	private static function erro_limite(): WP_Error {
		return new WP_Error( 'anpa_colab_limite', __( 'Demasiados cambios seguidos. Téntao de novo dentro dunha hora.', 'anpa-socios' ), array( 'status' => 429 ) );
	}

	/**
	 * Stores a proposal and tells the junta.
	 *
	 * @param  array<string,mixed> $c Shop row.
	 * @param  array<string,mixed> $p Proposal (campos, logo_id).
	 * @return true|WP_Error
	 */
	private static function gardar_proposta( array $c, array $p ) {
		global $wpdb;
		// A new version always gets a new stamp, so the junta never approves one it did not see.
		$ts               = max( time(), (int) $c['proposta_ts'] + 1 );
		$p['enviada_ts']  = $ts;
		$json             = wp_json_encode( array( 'campos' => $p['campos'], 'logo_id' => (int) $p['logo_id'], 'enviada_ts' => $ts ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$n = $wpdb->update(
			ANPA_Socios_Colab_DB::comercios(),
			array( 'proposta' => (string) $json, 'proposta_ts' => $ts, 'proposta_motivo' => '', 'actualizado_en' => current_time( 'mysql' ) ),
			array( 'id' => (int) $c['id'] )
		);
		if ( false === $n ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		self::avisar_xunta_proposta( (string) $c['nome'], 1 === (int) $c['proposta_manual'] );

		return true;
	}

	/**
	 * Tells the junta a shop sent (or changed) its data or logo.
	 *
	 * @param  string $nome   Shop name (approved).
	 * @param  bool   $manual The proposal waits for a person.
	 * @return void
	 */
	private static function avisar_xunta_proposta( string $nome, bool $manual ): void {
		$horas = ANPA_Socios_Colab_DB::horas_aprobacion();
		$prazo = ( $horas > 0 && ! $manual )
			/* translators: %d: hours */
			? sprintf( __( 'Se ninguén os revisa, aprobaranse sós en %d horas.', 'anpa-socios' ), $horas )
			: __( 'Non se aprobarán ata que alguén da xunta os revise.', 'anpa-socios' );
		$html  = '<h2>' . esc_html__( 'Datos dun comercio colaborador pendentes', 'anpa-socios' ) . '</h2>'
			/* translators: %s: shop name */
			. '<p>' . esc_html( sprintf( __( '%s enviou os seus datos ou o seu logo.', 'anpa-socios' ), $nome ) ) . ' ' . esc_html( $prazo ) . '</p>'
			. '<p><a href="' . esc_url( self::admin_url() ) . '">' . esc_html__( 'Revisar os datos pendentes', 'anpa-socios' ) . '</a></p>';
		/* translators: %s: association name */
		self::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_DATOS, sprintf( __( 'Datos de colaborador pendentes — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html, __( 'Datos dun establecemento colaborador pendentes de aprobar', 'anpa-socios' ), __( 'Un establecemento cambiou os seus datos ou o seu logo.', 'anpa-socios' ), 'establecementos' );
	}

	/**
	 * Tells the shop what happened to its data proposal.
	 *
	 * @param  array<string,mixed> $c       Shop row (before).
	 * @param  bool                $aprobar Approved.
	 * @param  string              $motivo  Reason (rejections).
	 * @return void
	 */
	private static function avisar_comercio_proposta( array $c, bool $aprobar, string $motivo ): void {
		if ( 'activo' !== (string) $c['estado'] ) {
			return;
		}
		// 1.114.0 (paso 3): templates colab_datos_aprobados / colab_datos_rexeitados.
		ANPA_Socios_Colab_Plantillas::enviar( (string) $c['email'], ANPA_Socios_Colab_Plantillas::datos( $aprobar, $motivo ) );
	}

	/**
	 * Tells the junta a shop sent (or edited) an offer. No shop data beyond its name.
	 *
	 * @param  int    $comercio_id Shop id.
	 * @param  string $titulo      Offer title.
	 * @param  bool   $cambios     1.120.0: changes to an approved offer (it stays in force meanwhile).
	 * @return void
	 */
	private static function avisar_xunta_oferta( int $comercio_id, string $titulo, bool $cambios = false ): void {
		$c     = self::comercio( $comercio_id );
		$nome  = is_array( $c ) ? (string) $c['nome'] : '';
		$horas = ANPA_Socios_Colab_DB::horas_aprobacion();
		$prazo = $horas > 0
			/* translators: %d: hours */
			? sprintf( __( 'Se ninguén a revisa, aprobarase soa en %d horas e entrará en vigor nese momento.', 'anpa-socios' ), $horas )
			: __( 'Non se publicará ata que alguén da xunta a aprobe.', 'anpa-socios' );
		$html  = '<h2>' . esc_html__( 'Nova oferta dun comercio colaborador', 'anpa-socios' ) . '</h2>'
			/* translators: 1: shop name, 2: offer title */
			. '<p>' . esc_html( sprintf( __( '%1$s enviou a oferta «%2$s».', 'anpa-socios' ), $nome, $titulo ) ) . ' ' . esc_html( $prazo ) . '</p>'
			. '<p><a href="' . esc_url( self::admin_url() ) . '">' . esc_html__( 'Revisar as ofertas pendentes', 'anpa-socios' ) . '</a></p>';
		if ( $cambios ) {
			$prazo = $horas > 0
				/* translators: %d: hours */
				? sprintf( __( 'Se ninguén os revisa, aprobaranse sós en %d horas.', 'anpa-socios' ), $horas )
				: __( 'Non se aplicarán ata que alguén da xunta os aprobe.', 'anpa-socios' );
			$html  = '<h2>' . esc_html__( 'Cambios nunha vantaxe dun comercio colaborador', 'anpa-socios' ) . '</h2>'
				/* translators: 1: shop name, 2: offer title */
				. '<p>' . esc_html( sprintf( __( '%1$s enviou cambios na vantaxe «%2$s». Mentres tanto, as familias seguen vendo a vantaxe como estaba.', 'anpa-socios' ), $nome, $titulo ) ) . ' ' . esc_html( $prazo ) . '</p>'
				. '<p><a href="' . esc_url( add_query_arg( 'vista', 'vantaxes', self::admin_url() ) ) . '">' . esc_html__( 'Revisar os cambios pendentes', 'anpa-socios' ) . '</a></p>';
		}
		/* translators: %s: association name */
		self::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_OFERTA, sprintf( __( 'Nova oferta de colaborador pendente — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html, __( 'Vantaxe dun establecemento colaborador pendente de aprobar', 'anpa-socios' ), __( 'Hai unha vantaxe nova ou cambiada para revisar.', 'anpa-socios' ), 'vantaxes' );
	}

	/**
	 * 1.120.0: tells the shop what happened to its changes to an approved offer.
	 *
	 * @param  int    $comercio_id Shop id.
	 * @param  string $titulo      Offer title (the new one when approved).
	 * @param  bool   $aprobar     Approved.
	 * @param  string $motivo      Reason (rejections).
	 * @return void
	 */
	private static function avisar_comercio_cambios( int $comercio_id, string $titulo, bool $aprobar, string $motivo ): void {
		$c = self::comercio( $comercio_id );
		if ( ! is_array( $c ) || 'activo' !== (string) $c['estado'] ) {
			return;
		}
		ANPA_Socios_Colab_Plantillas::enviar( (string) $c['email'], ANPA_Socios_Colab_Plantillas::oferta_cambios( $aprobar, $titulo, $motivo ) );
	}

	/**
	 * Tells the shop what happened to its offer.
	 *
	 * @param  int    $id     Offer id.
	 * @param  string $estado New state.
	 * @param  string $motivo Reason (rejections).
	 * @param  bool   $auto   Approved by the hours rule.
	 * @return void
	 */
	private static function avisar_comercio_resolucion( int $id, string $estado, string $motivo, bool $auto ): void {
		global $wpdb;
		$o = ANPA_Socios_Colab_DB::ofertas();
		$c = ANPA_Socios_Colab_DB::comercios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT o.titulo, o.resolta_por, c.email, c.estado FROM {$o} o JOIN {$c} c ON c.id = o.comercio_id WHERE o.id = %d", $id ), ARRAY_A );
		if ( ! is_array( $r ) || 'activo' !== (string) $r['estado'] ) {
			return;
		}
		// 1.114.0 (paso 3): templates colab_oferta_aprobada / _rexeitada / _retirada.
		$anuncio = ANPA_Socios_Colab::APROBADA === $estado ? self::texto_lote( self::seguinte_lote( time() ) ) : '';
		$tipo    = ANPA_Socios_Colab::APROBADA === $estado ? 'aprobada' : ( ANPA_Socios_Colab::REXEITADA === $estado ? 'rexeitada' : 'retirada' );
		unset( $auto );
		ANPA_Socios_Colab_Plantillas::enviar( (string) $r['email'], ANPA_Socios_Colab_Plantillas::oferta( $tipo, (string) $r['titulo'], $anuncio, $motivo ) );
	}

	/**
	 * 1.109.0: tells the shop it is out of the network (and why, when the
	 * junta took it out).
	 *
	 * @param  array<string,mixed> $c      Shop row (before).
	 * @param  string              $tipo   One of ANPA_Socios_Colab::TIPOS_BAIXA.
	 * @param  string              $motivo Slug of motivos_baixa() or ''.
	 * @param  string              $texto  Written reason or ''.
	 * @return void
	 */
	private static function avisar_comercio_baixa( array $c, string $tipo, string $motivo, string $texto ): void {
		// 1.114.0 (paso 3): templates colab_baixa_xunta, _propia, _remate and _remate_sen_data.
		$label = 'xunta' === $tipo ? (string) ( ANPA_Socios_Colab::motivos_baixa()[ $motivo ] ?? '' ) : '';
		$ata   = in_array( $tipo, array( 'xunta', 'propia' ), true ) ? '' : ANPA_Socios_Colab::data( (string) ( $c['colabora_ata'] ?? '' ) );
		ANPA_Socios_Colab_Plantillas::enviar( (string) $c['email'], ANPA_Socios_Colab_Plantillas::baixa( in_array( $tipo, array( 'xunta', 'propia' ), true ) ? $tipo : 'remate', $label, $texto, $ata ) );
	}

	/**
	 * 1.109.0: tells the junta a shop left the network from its panel.
	 *
	 * @param  string $nome Shop name.
	 * @return void
	 */
	private static function avisar_xunta_baixa( string $nome ): void {
		$html = '<h2>' . esc_html__( 'Un comercio deixou a Rede de Colaboradores', 'anpa-socios' ) . '</h2>'
			/* translators: %s: shop name */
			. '<p>' . esc_html( sprintf( __( '%s deu de baixa o seu comercio desde o panel. As súas vantaxes xa non están dispoñibles.', 'anpa-socios' ), $nome ) ) . '</p>'
			. '<p><a href="' . esc_url( self::admin_url() ) . '">' . esc_html__( 'Ver os establecementos', 'anpa-socios' ) . '</a></p>';
		/* translators: %s: association name */
		self::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS, sprintf( __( 'Baixa dun colaborador — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html, __( 'Baixa dun establecemento colaborador', 'anpa-socios' ), __( 'Un establecemento deuse de baixa da Rede dende o seu panel.', 'anpa-socios' ), 'establecementos' );
	}

	/**
	 * 1.109.0: tells the junta a shop changed the end date of its collaboration.
	 *
	 * @param  string $nome Shop name.
	 * @param  string $ata  New last day ('' = no end date).
	 * @return void
	 */
	private static function avisar_xunta_remate( string $nome, string $ata ): void {
		$html = '<h2>' . esc_html__( 'Un comercio cambiou a data de fin da súa colaboración', 'anpa-socios' ) . '</h2>'
			/* translators: 1: shop name, 2: «Sen data de fin» or «Ata o 30/06/2027» */
			. '<p>' . esc_html( sprintf( __( '%1$s cambiou o período da súa colaboración: %2$s.', 'anpa-socios' ), $nome, ANPA_Socios_Colab::texto_colaboracion( $ata ) ) ) . '</p>'
			. '<p><a href="' . esc_url( self::admin_url() ) . '">' . esc_html__( 'Ver os establecementos', 'anpa-socios' ) . '</a></p>';
		/* translators: %s: association name */
		self::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS, sprintf( __( 'Data de fin dun colaborador — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html, __( 'Data de fin dun establecemento colaborador', 'anpa-socios' ), __( 'Un establecemento cambiou a data ata a que colabora.', 'anpa-socios' ), 'establecementos' );
	}
}
