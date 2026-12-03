<?php
/**
 * Collaborators network (1.104.0): the module's own tables and settings.
 *
 * Kept apart from ANPA_Socios_DB on purpose: its own schema version, its own
 * tables (prefix anpa_colab_), nothing shared with the activity companies.
 *
 * @since  1.104.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema and settings of the collaborators module.
 *
 * @since 1.104.0
 */
final class ANPA_Socios_Colab_DB {

	const DB_VERSION     = '1.9.0';
	const VERSION_OPTION = 'anpa_colab_db_version';

	/** 1.106.0: hours a till device stays open before it asks for the QR again. */
	const OPTION_CAIXA_HORAS = 'anpa_colab_caixa_horas';

	/** 1.106.0: months the card checks log is kept (0 = for ever). */
	const OPTION_CONSULTAS_MESES = 'anpa_colab_consultas_meses';

	/** Module switch (off until the junta turns it on). */
	const OPTION_ACTIVO = 'anpa_colab_activo';

	/** Hours until a pending offer approves itself (0 = only by hand). */
	const OPTION_HORAS = 'anpa_colab_horas_aprobacion';

	/** 1.105.0: attachment id of the logo on the member card (0 = site logo). */
	const OPTION_LOGO_CARNE = 'anpa_colab_logo_carne';

	/**
	 * @return string Shops.
	 */
	public static function comercios(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_comercios';
	}

	/**
	 * @return string Offers.
	 */
	public static function ofertas(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_ofertas';
	}

	/**
	 * @return string Shop sessions (same shape as the member sessions).
	 */
	public static function sesions(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_sesions';
	}

	/**
	 * @return string Shop login codes (never shared with members or companies).
	 */
	public static function codigos(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_codigos';
	}

	/**
	 * @return string Member card codes of 1.104.0 (no longer used: only
	 *                emptied and dropped).
	 */
	public static function carnes(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_carnes';
	}

	/**
	 * @return string Uses of an offer (1.105.0). It links a use to a family
	 *                id only so that uses can be subtracted; it is never shown
	 *                to a shop nor exported (the junta sees counts).
	 */
	public static function usos(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_usos';
	}

	/**
	 * @return string Member cards (1.105.0 v2): one row per family with the
	 *                card version and the digest its code is found by.
	 */
	public static function familias(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_familias';
	}

	/**
	 * @return string Card checks and uses log (1.106.0). Linked to a family id
	 *                only for the admin; never shown to a shop. A check is
	 *                «the card was checked» (a possible use), never a sure use.
	 */
	public static function consultas(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_consultas';
	}

	/**
	 * @return string Collaboration agreement versions (1.109.0): every text
	 *                the junta published, never changed afterwards.
	 */
	public static function acordos(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_acordos';
	}

	/**
	 * @return string Applications to join (1.109.0, «Quero colaborar»). The
	 *                code and the token are stored only as hashes; the device
	 *                only as a keyed digest.
	 */
	public static function solicitudes(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_solicitudes';
	}

	/**
	 * @return string Businesses the junta has contacted (1.109.0).
	 */
	public static function contactos(): string {
		global $wpdb;
		return $wpdb->prefix . 'anpa_colab_contactos';
	}

	/**
	 * Hours a till device stays open (1.106.0), 1–720, default 12.
	 *
	 * @return int
	 */
	public static function caixa_horas(): int {
		$h = get_option( self::OPTION_CAIXA_HORAS, null );
		if ( null === $h || '' === $h || false === $h ) {
			return 12;
		}

		return max( 1, min( 720, (int) $h ) );
	}

	/**
	 * Months the card checks log is kept (1.106.0), 0–120, default 24; 0 =
	 * kept for ever.
	 *
	 * @return int
	 */
	public static function consultas_meses(): int {
		$m = get_option( self::OPTION_CONSULTAS_MESES, null );
		if ( null === $m || '' === $m || false === $m ) {
			return 24;
		}

		return max( 0, min( 120, (int) $m ) );
	}

	/**
	 * Brings the schema up to date when the module is on (1.106.0): for the
	 * paths that may run before any admin or REST request after an update
	 * (the public list, the hourly job).
	 *
	 * @return void
	 */
	public static function asegurar(): void {
		if ( self::activo() ) {
			self::instalar();
		}
	}

	/**
	 * Attachment id of the logo on the member card (0 = use the site logo).
	 *
	 * @return int
	 */
	public static function logo_carne_id(): int {
		return max( 0, (int) get_option( self::OPTION_LOGO_CARNE, 0 ) );
	}

	/**
	 * Whether the junta has turned the module on.
	 *
	 * @return bool
	 */
	public static function activo(): bool {
		return '1' === (string) get_option( self::OPTION_ACTIVO, '0' );
	}

	/**
	 * Hours until a pending offer approves itself (0 = only by hand).
	 *
	 * @return int
	 */
	public static function horas_aprobacion(): int {
		$h = get_option( self::OPTION_HORAS, null );
		if ( null === $h || '' === $h ) {
			return ANPA_Socios_Colab::HORAS_APROBACION;
		}

		return max( 0, min( 720, (int) $h ) );
	}

	/**
	 * Creates or updates the tables when the stored version is older.
	 *
	 * @return void
	 */
	public static function instalar(): void {
		if ( self::DB_VERSION === (string) get_option( self::VERSION_OPTION, '' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cc = $wpdb->get_charset_collate();

		dbDelta( 'CREATE TABLE ' . self::comercios() . " (
			id bigint(20) unsigned not null auto_increment,
			nome varchar(120) not null,
			email varchar(190) not null,
			responsable varchar(60) not null default '',
			telefono varchar(30) not null default '',
			url_web varchar(512) not null default '',
			enderezo varchar(200) not null default '',
			provincia varchar(60) not null default '',
			concello varchar(80) not null default '',
			parroquia varchar(80) not null default '',
			lugar varchar(80) not null default '',
			descricion text not null,
			estado varchar(10) not null default 'activo',
			logo_id bigint(20) unsigned not null default 0,
			cubertos tinyint(1) unsigned not null default 0,
			proposta longtext null,
			proposta_ts int(10) unsigned not null default 0,
			proposta_manual tinyint(1) unsigned not null default 0,
			proposta_motivo varchar(300) not null default '',
			qr_version smallint(5) unsigned not null default 1,
			qr_digest char(64) not null default '',
			categoria varchar(24) not null default '',
			acordo_version int(10) unsigned not null default 0,
			acordo_hash char(64) not null default '',
			acordo_ts int(10) unsigned not null default 0,
			acordo_persoa varchar(120) not null default '',
			acordo_modo varchar(6) not null default '',
			acordo_doc varchar(80) not null default '',
			acordo_ligazon varchar(500) not null default '',
			colabora_ata char(10) not null default '',
			baixa_tipo varchar(8) not null default '',
			baixa_motivo varchar(12) not null default '',
			baixa_texto varchar(500) not null default '',
			baixa_ts int(10) unsigned not null default 0,
			baixa_por varchar(190) not null default '',
			correo_curso tinyint(1) unsigned not null default 1,
			curso_avisado varchar(9) not null default '',
			volver_nonce char(32) not null default '',
			depurado tinyint(1) unsigned not null default 0,
			instagram varchar(190) not null default '',
			publicar_telefono tinyint(1) unsigned not null default 0,
			publicar_enderezo tinyint(1) unsigned not null default 0,
			publicar_email tinyint(1) unsigned not null default 0,
			creado_en datetime not null,
			actualizado_en datetime not null,
			unique key email (email),
			key estado (estado),
			key qr_digest (qr_digest),
			key proposta_ts (proposta_ts),
			key categoria (categoria),
			key colabora_ata (colabora_ata),
			PRIMARY KEY  (id)
		) {$cc};" );

		dbDelta( 'CREATE TABLE ' . self::ofertas() . " (
			id bigint(20) unsigned not null auto_increment,
			comercio_id bigint(20) unsigned not null,
			titulo varchar(80) not null,
			desconto varchar(60) not null,
			descricion text not null,
			condicions text not null,
			valida_dende date null default null,
			valida_ata date null default null,
			estado varchar(12) not null default 'pendente',
			motivo varchar(300) not null default '',
			so_manual tinyint(1) unsigned not null default 0,
			enviada_ts int(10) unsigned not null default 0,
			resolta_ts int(10) unsigned not null default 0,
			resolta_por varchar(190) not null default '',
			acumulable tinyint(1) unsigned not null default 0,
			usos_familia smallint(5) unsigned not null default 0,
			imaxe_id bigint(20) unsigned not null default 0,
			publicada_ts int(10) unsigned not null default 0,
			tipo varchar(12) not null default 'outra',
			valor decimal(8,2) not null default 0.00,
			usos_dende_ts int(10) unsigned not null default 0,
			usos_periodo varchar(6) not null default 'total',
			edicion longtext null,
			edicion_ts int(10) unsigned not null default 0,
			edicion_manual tinyint(1) unsigned not null default 0,
			edicion_motivo varchar(300) not null default '',
			creado_en datetime not null,
			actualizado_en datetime not null,
			key comercio_id (comercio_id),
			key estado (estado),
			key edicion_ts (edicion_ts),
			PRIMARY KEY  (id)
		) {$cc};" );

		dbDelta( 'CREATE TABLE ' . self::sesions() . " (
			id bigint(20) unsigned not null auto_increment,
			token_digest char(64) not null,
			email varchar(190) not null,
			ua_hash char(64) not null,
			ip_hash char(64) not null,
			usage_count smallint(5) unsigned not null default 0,
			max_uses smallint(5) unsigned not null default 100,
			expires_at datetime not null,
			created_at datetime not null default CURRENT_TIMESTAMP,
			unique key token_digest (token_digest),
			key email (email),
			key expires_at (expires_at),
			PRIMARY KEY  (id)
		) {$cc};" );

		dbDelta( 'CREATE TABLE ' . self::codigos() . " (
			id bigint(20) unsigned not null auto_increment,
			email varchar(190) not null,
			codigo_hash varchar(255) not null,
			expira_ts int(10) unsigned not null,
			intentos tinyint(2) unsigned not null default 0,
			usado tinyint(1) unsigned not null default 0,
			ip varchar(45) not null default '',
			creado_ts int(10) unsigned not null,
			key email (email),
			key creado_ts (creado_ts),
			PRIMARY KEY  (id)
		) {$cc};" );

		dbDelta( 'CREATE TABLE ' . self::carnes() . " (
			id bigint(20) unsigned not null auto_increment,
			codigo_digest char(64) not null,
			familia_id bigint(20) unsigned not null,
			oferta_id bigint(20) unsigned not null default 0,
			contado tinyint(1) unsigned not null default 0,
			expira_ts int(10) unsigned not null,
			creado_ts int(10) unsigned not null,
			unique key codigo_digest (codigo_digest),
			key familia_id (familia_id),
			key expira_ts (expira_ts),
			PRIMARY KEY  (id)
		) {$cc};" );

		// 1.105.0: one row per use a shop applied. The family id is there only
		// to subtract its uses; an undone use keeps its row with desfeito_ts.
		dbDelta( 'CREATE TABLE ' . self::usos() . " (
			id bigint(20) unsigned not null auto_increment,
			oferta_id bigint(20) unsigned not null,
			comercio_id bigint(20) unsigned not null,
			familia_id bigint(20) unsigned not null default 0,
			creado_ts int(10) unsigned not null,
			desfeito_ts int(10) unsigned not null default 0,
			anulado_por varchar(190) not null default '',
			anulado_motivo varchar(300) not null default '',
			key oferta_id (oferta_id),
			key comercio_id (comercio_id),
			key creado_ts (creado_ts),
			key oferta_familia (oferta_id,familia_id),
			PRIMARY KEY  (id)
		) {$cc};" );

		// 1.105.0 (v2): the permanent card of each family. No code is stored,
		// only the keyed digest of the current one.
		dbDelta( 'CREATE TABLE ' . self::familias() . " (
			id bigint(20) unsigned not null auto_increment,
			familia_id bigint(20) unsigned not null,
			qr_version smallint(5) unsigned not null default 1,
			codigo_digest char(64) not null,
			sen_correo tinyint(1) unsigned not null default 0,
			creado_ts int(10) unsigned not null default 0,
			actualizado_ts int(10) unsigned not null default 0,
			unique key familia_id (familia_id),
			unique key codigo_digest (codigo_digest),
			PRIMARY KEY  (id)
		) {$cc};" );

		// 1.106.0: every card check and use, for the admin only. No code, no
		// raw IP or user agent: `disp` is a keyed digest of both.
		dbDelta( 'CREATE TABLE ' . self::consultas() . " (
			id bigint(20) unsigned not null auto_increment,
			familia_id bigint(20) unsigned not null default 0,
			comercio_id bigint(20) unsigned not null default 0,
			oferta_id bigint(20) unsigned not null default 0,
			tipo varchar(10) not null,
			resultado varchar(10) not null default 'valida',
			orixe varchar(8) not null default 'publica',
			disp char(64) not null default '',
			uso_id bigint(20) unsigned not null default 0,
			creado_ts int(10) unsigned not null,
			key familia_id (familia_id),
			key comercio_id (comercio_id),
			key creado_ts (creado_ts),
			key tipo_creado (tipo,creado_ts),
			PRIMARY KEY  (id)
		) {$cc};" );

		// 1.109.0: every version of the collaboration agreement (never edited).
		dbDelta( 'CREATE TABLE ' . self::acordos() . " (
			id bigint(20) unsigned not null auto_increment,
			version int(10) unsigned not null,
			texto longtext not null,
			hash char(64) not null,
			creado_ts int(10) unsigned not null,
			creado_por varchar(190) not null default '',
			unique key version (version),
			PRIMARY KEY  (id)
		) {$cc};" );

		// 1.109.0: applications to join. Only hashes of the code and the token;
		// `disp` is a keyed digest of IP and user agent, never a raw IP.
		dbDelta( 'CREATE TABLE ' . self::solicitudes() . " (
			id bigint(20) unsigned not null auto_increment,
			estado varchar(14) not null default 'sen_verificar',
			nome varchar(120) not null,
			categoria varchar(24) not null default '',
			responsable varchar(60) not null default '',
			cargo varchar(60) not null default '',
			email varchar(190) not null,
			telefono varchar(30) not null default '',
			enderezo varchar(200) not null default '',
			provincia varchar(60) not null default '',
			concello varchar(80) not null default '',
			parroquia varchar(80) not null default '',
			lugar varchar(80) not null default '',
			url_web varchar(512) not null default '',
			instagram varchar(190) not null default '',
			logo_id bigint(20) unsigned not null default 0,
			descricion text not null,
			vantaxe text not null,
			acordo_version int(10) unsigned not null default 0,
			acordo_hash char(64) not null default '',
			aceptado_ts int(10) unsigned not null default 0,
			token_digest char(64) not null default '',
			codigo_hash varchar(255) not null default '',
			codigo_expira_ts int(10) unsigned not null default 0,
			intentos tinyint(3) unsigned not null default 0,
			disp char(64) not null default '',
			motivo varchar(600) not null default '',
			colabora_ata char(10) not null default '',
			resolta_ts int(10) unsigned not null default 0,
			resolta_por varchar(190) not null default '',
			comercio_id bigint(20) unsigned not null default 0,
			contacto_id bigint(20) unsigned not null default 0,
			creado_ts int(10) unsigned not null,
			actualizado_ts int(10) unsigned not null default 0,
			key estado (estado),
			key email (email),
			key token_digest (token_digest),
			key creado_ts (creado_ts),
			PRIMARY KEY  (id)
		) {$cc};" );

		// 1.109.0: the junta's contacts registry (replaces a spreadsheet).
		dbDelta( 'CREATE TABLE ' . self::contactos() . " (
			id bigint(20) unsigned not null auto_increment,
			nome varchar(120) not null,
			nome_norm varchar(120) not null default '',
			categoria varchar(24) not null default '',
			persoa varchar(60) not null default '',
			telefono varchar(30) not null default '',
			email varchar(190) not null default '',
			enderezo varchar(200) not null default '',
			provincia varchar(60) not null default '',
			concello varchar(80) not null default '',
			parroquia varchar(80) not null default '',
			lugar varchar(80) not null default '',
			web varchar(512) not null default '',
			instagram varchar(190) not null default '',
			logo_id bigint(20) unsigned not null default 0,
			logo_orixe varchar(500) not null default '',
			logo_revisar tinyint(1) unsigned not null default 0,
			estado varchar(14) not null default 'pendente',
			contactado_por varchar(190) not null default '',
			contactado_ts int(10) unsigned not null default 0,
			observacions text not null,
			solicitude_id bigint(20) unsigned not null default 0,
			comercio_id bigint(20) unsigned not null default 0,
			creado_ts int(10) unsigned not null,
			actualizado_ts int(10) unsigned not null default 0,
			key estado (estado),
			key nome_norm (nome_norm),
			key email (email),
			PRIMARY KEY  (id)
		) {$cc};" );

		// The version is recorded only when the schema really is there: if an
		// ALTER failed (a lock, a full disk), the next request tries again
		// instead of leaving every query on the new columns failing for good.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own tables, fixed names.
		$col_oferta   = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::ofertas() . " LIKE 'usos_dende_ts'" );
		$col_periodo  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::ofertas() . " LIKE 'usos_periodo'" );
		$col_comercio = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'categoria'" );
		$col_acordo   = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'acordo_persoa'" );
		$col_baixa    = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'baixa_tipo'" );
		$col_sol_ata  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::solicitudes() . " LIKE 'colabora_ata'" );
		$col_depurado = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'depurado'" );
		$col_modo     = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'acordo_modo'" );
		$col_ligazon  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'acordo_ligazon'" );
		$col_edicion  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::ofertas() . " LIKE 'edicion_motivo'" );
		$col_anulado  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::usos() . " LIKE 'anulado_motivo'" );
		$col_uso_id   = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::consultas() . " LIKE 'uso_id'" );
		$col_insta    = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'instagram'" );
		$col_pub_tel  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'publicar_telefono'" );
		$col_pub_end  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'publicar_enderezo'" );
		$col_pub_mail = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'publicar_email'" );
		$col_sol_ig   = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::solicitudes() . " LIKE 'instagram'" );
		$col_ct_web   = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::contactos() . " LIKE 'web'" );
		$col_ct_ig    = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::contactos() . " LIKE 'instagram'" );
		$col_sol_logo = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::solicitudes() . " LIKE 'logo_id'" );
		$col_ct_logo  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::contactos() . " LIKE 'logo_revisar'" );
		$col_com_lug  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::comercios() . " LIKE 'provincia'" );
		$col_sol_lug  = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::solicitudes() . " LIKE 'provincia'" );
		$col_ct_lug   = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::contactos() . " LIKE 'provincia'" );
		$col_ct_end   = $wpdb->get_var( 'SHOW COLUMNS FROM ' . self::contactos() . " LIKE 'enderezo'" );
		$consultas    = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::consultas() ) ) );
		$acordos      = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::acordos() ) ) );
		$solicitudes  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::solicitudes() ) ) );
		$contactos    = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::contactos() ) ) );
		// phpcs:enable
		if ( null === $col_oferta || null === $col_periodo || null === $col_comercio || null === $col_acordo || self::consultas() !== (string) $consultas ) {
			return;
		}
		if ( self::acordos() !== (string) $acordos || self::solicitudes() !== (string) $solicitudes || self::contactos() !== (string) $contactos ) {
			return;
		}
		if ( null === $col_baixa || null === $col_sol_ata ) {
			return;
		}
		// 1.109.0: the start-of-course email and the retention columns.
		if ( null === $col_depurado ) {
			return;
		}
		// 1.109.0: how the agreement was accepted (web / paper) and the signed document.
		if ( null === $col_modo ) {
			return;
		}
		// 1.110.0: a link to the signed agreement kept elsewhere (Drive…).
		if ( null === $col_ligazon ) {
			return;
		}
		// 1.120.0 (schema 1.6.0): a shop's pending changes to an approved offer,
		// a use cancelled by the junta and the use a log row belongs to. Only
		// columns are added (all with defaults): offers that an older version
		// left pending after an edit stay exactly as they are, pending.
		if ( null === $col_edicion || null === $col_anulado || null === $col_uso_id ) {
			return;
		}
		// 1.121.0 (schema 1.7.0): the Instagram link of shops, applications and
		// contacts, the web of a contact and the shop's switches to show its
		// phone, address and email to the families (off by default).
		if ( null === $col_insta || null === $col_pub_tel || null === $col_pub_end || null === $col_pub_mail || null === $col_sol_ig || null === $col_ct_web || null === $col_ct_ig ) {
			return;
		}
		// 1.122.0 (schema 1.8.0): the logo of applications and contacts (and the
		// link it comes from, and the «Logo para revisar» mark of contacts).
		if ( null === $col_sol_logo || null === $col_ct_logo ) {
			return;
		}
		// 1.123.0 (schema 1.9.0): the structured address (province, concello,
		// parish and lugar) of shops, applications and contacts, and the street
		// line of contacts.
		if ( null === $col_com_lug || null === $col_sol_lug || null === $col_ct_lug || null === $col_ct_end ) {
			return;
		}

		update_option( self::VERSION_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Removes what has expired: sessions, login codes and the 1.104.0 card
	 * codes (none is created any more; they all expired within minutes).
	 * 1.106.0: and the card checks older than consultas_meses() (when > 0).
	 *
	 * @return void
	 */
	public static function limpar_caducados(): void {
		global $wpdb;
		if ( self::DB_VERSION !== (string) get_option( self::VERSION_OPTION, '' ) ) {
			return;
		}
		$agora = time();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables, fixed names.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::sesions() . ' WHERE expires_at < %s', current_time( 'mysql' ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::codigos() . ' WHERE creado_ts < %d', $agora - DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::carnes() . ' WHERE expira_ts < %d', $agora ) );
		// An undone use older than a year is only noise in the counts' table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::usos() . ' WHERE desfeito_ts > 0 AND desfeito_ts < %d', $agora - YEAR_IN_SECONDS ) );
		$meses = self::consultas_meses();
		if ( $meses > 0 ) {
			$corte = ( new DateTimeImmutable( '@' . $agora ) )->modify( '-' . $meses . ' months' )->getTimestamp();
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::consultas() . ' WHERE creado_ts < %d', $corte ) );
		}
		// phpcs:enable
		// 1.109.0: unverified and long-rejected applications to join.
		if ( class_exists( 'ANPA_Socios_Colab_Captacion' ) ) {
			ANPA_Socios_Colab_Captacion::limpar_caducados();
		}
		// 1.109.0: collaborations whose last day has passed leave the network
		// (the version check above guarantees the end-date columns exist).
		if ( class_exists( 'ANPA_Socios_Colab_Service' ) ) {
			// Only while the module is on: with it off nobody is taken out of
			// the network nor mailed (the dates are still honoured by en_vigor()
			// and the job catches up when the module is turned on again).
			if ( self::activo() ) {
				ANPA_Socios_Colab_Service::rematar_colaboracions();
			}
			// 1.109.0: shop data MESES_TRAS_BAIXA months after the removal
			// (retention runs with the module on or off).
			ANPA_Socios_Colab_Service::purgar_baixas();
		}
		// 1.109.0: the start-of-course email, a batch per run once the junta
		// has notified the start of the course.
		if ( class_exists( 'ANPA_Socios_Colab_Curso' ) ) {
			ANPA_Socios_Colab_Curso::executar_se_toca();
		}
	}
}
