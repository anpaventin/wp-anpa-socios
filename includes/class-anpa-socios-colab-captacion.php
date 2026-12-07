<?php
/**
 * Collaborators network (1.109.0): new shops — the public application to
 * join («Quero colaborar»), the collaboration agreement and the junta's
 * contacts registry.
 *
 * - An applicant confirms the email address with a code before the junta
 *   sees anything; the junta always approves by hand, and no shop exists
 *   until it does.
 * - The agreement is versioned: each acceptance keeps its version, hash,
 *   time and person. A new text never asks those who accepted again.
 * - The public answers are the same whether or not the address is already
 *   a shop or an applicant. Codes and tokens are only stored as hashes.
 *
 * @since  1.109.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applications to join, agreement versions and contacts.
 *
 * @since 1.109.0
 */
final class ANPA_Socios_Colab_Captacion {

	/** '1' = the junta opened the public form. */
	const OPTION_ABERTO = 'anpa_colab_adhesion_aberta';

	/** Rejected applications are deleted this many days after the decision. */
	const DIAS_REXEITADAS = 90;

	/** Unverified applications are deleted this many hours after they were sent. */
	const HORAS_SEN_VERIFICAR = 48;

	/** Minutes the email code is valid. */
	const CODIGO_MINUTOS = 30;

	/** Wrong guesses allowed per code. */
	const CODIGO_INTENTOS = 5;

	/** 1.109.0: the junta's own standard rejection message ('' / missing = the default). */
	const OPTION_REXEITAMENTO = 'anpa_colab_msg_rexeitamento';

	/** 1.118.0: the text with {{variables}} of the agreement in force (ANPA_Socios_Colab::acordo_modelo_gardar()). */
	const OPTION_MODELO = 'anpa_colab_acordo_modelo';

	/** 1.117.0: '1' once the contacts of shops that had left were set back to «Contactado». */
	const OPTION_CONTACTOS_1117 = 'anpa_colab_contactos_1117';

	/** States the junta can still decide on. */
	const ABERTAS = array( 'pendente', 'correccions' );

	/** 1.109.0: how a shop accepted the agreement ('' = unknown / none). */
	const MODOS_ACORDO = array( 'web', 'papel' );

	/** 1.109.0: private directory of the plugin under the uploads base dir (never the media library). */
	const DIR_PRIVADO = 'anpa-socios-privado';

	/** 1.109.0: its subdirectory with the signed agreements. */
	const DIR_ACORDOS = 'acordos';

	/** 1.109.0: largest signed document accepted (5 MB). */
	const DOC_MAX_BYTES = 5242880;

	/** 1.109.0: real content types of a signed document => stored extension. */
	const DOC_TIPOS = array( 'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png' );

	/** Columns of an application that may leave this class (never the hashes). */
	const COLUMNAS = 'id, estado, nome, categoria, responsable, cargo, email, telefono, enderezo, provincia, concello, parroquia, lugar, url_web, instagram, logo_id, descricion, vantaxe, colabora_ata, acordo_version, acordo_hash, aceptado_ts, motivo, resolta_ts, resolta_por, comercio_id, contacto_id, creado_ts, actualizado_ts';

	// ── Agreement ─────────────────────────────────────────────────────

	/**
	 * The agreement in force (the newest version), or null when there is none.
	 *
	 * @return array{version:int,texto:string,hash:string,creado_ts:int,creado_por:string}|null
	 */
	public static function acordo_vixente(): ?array {
		global $wpdb;
		if ( ! self::esquema() ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table, no input.
		$row = $wpdb->get_row( 'SELECT version, texto, hash, creado_ts, creado_por FROM ' . ANPA_Socios_Colab_DB::acordos() . ' ORDER BY version DESC LIMIT 1', ARRAY_A );

		return is_array( $row ) ? self::fila_acordo( $row ) : null;
	}

	/**
	 * Every version of the agreement, newest first.
	 *
	 * @return array<int,array{version:int,texto:string,hash:string,creado_ts:int,creado_por:string}>
	 */
	public static function acordos(): array {
		global $wpdb;
		if ( ! self::esquema() ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table, no input.
		$rows = $wpdb->get_results( 'SELECT version, texto, hash, creado_ts, creado_por FROM ' . ANPA_Socios_Colab_DB::acordos() . ' ORDER BY version DESC', ARRAY_A );

		return array_map( array( __CLASS__, 'fila_acordo' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * 1.119.0: one version of the agreement, or null.
	 *
	 * @param  int $version Version.
	 * @return array{version:int,texto:string,hash:string,creado_ts:int,creado_por:string}|null
	 */
	public static function acordo_version( int $version ): ?array {
		global $wpdb;
		if ( $version <= 0 || ! self::esquema() ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT version, texto, hash, creado_ts, creado_por FROM ' . ANPA_Socios_Colab_DB::acordos() . ' WHERE version = %d', $version ), ARRAY_A );

		return is_array( $row ) ? self::fila_acordo( $row ) : null;
	}

	/**
	 * Publishes a new version of the agreement (the junta). Shops that
	 * accepted an older one are not asked again.
	 *
	 * @param  string $texto Raw text.
	 * @param  string $por   Email of the person who publishes it.
	 * @return int|WP_Error New version.
	 */
	public static function publicar_acordo( string $texto, string $por ) {
		global $wpdb;
		$r = ANPA_Socios_Colab::limpar_acordo( $texto );
		if ( '' !== $r['erro'] ) {
			return new WP_Error( 'anpa_colab_acordo_curto', $r['erro'], array( 'status' => 400 ) );
		}
		if ( ! self::esquema() ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$hash  = hash( 'sha256', $r['texto'] );
		$vixor = self::acordo_vixente();
		if ( null !== $vixor && hash_equals( $vixor['hash'], $hash ) ) {
			return new WP_Error( 'anpa_colab_acordo_igual', __( 'O texto é igual ao do acordo en vigor: non se publicou unha versión nova.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$t = ANPA_Socios_Colab_DB::acordos();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table, no input.
		$version = (int) $wpdb->get_var( "SELECT COALESCE(MAX(version), 0) FROM {$t}" ) + 1;
		// The unique key on `version` stops two publications at once from sharing one.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$ok = $wpdb->insert(
			$t,
			array(
				'version'    => $version,
				'texto'      => $r['texto'],
				'hash'       => $hash,
				'creado_ts'  => time(),
				'creado_por' => self::persoa( $por ),
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);
		if ( false === $ok ) {
			return new WP_Error( 'anpa_colab_db', __( 'Non se puido publicar o acordo. Téntao de novo.', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'acordo_colab', (string) $version, 'acordo_publicado' );
		ANPA_Socios_Colab_Service::limpar_cache(); // The directory shows «Quero colaborar» only with an agreement.

		return $version;
	}

	/**
	 * 1.118.0: the association's data the agreement variables take, from
	 * Axustes xerais → Asociación.
	 *
	 * @return array{nome:string,correo:string,nif:string,enderezo:string,rexistro:string}
	 */
	public static function datos_acordo(): array {
		return array(
			'nome'     => ANPA_Socios_Config::association_name(),
			'correo'   => ANPA_Socios_Config::contact_email(),
			'nif'      => ANPA_Socios_Config::association_nif(),
			'enderezo' => ANPA_Socios_Config::association_address(),
			'rexistro' => ANPA_Socios_Config::association_registry(),
		);
	}

	/**
	 * 1.118.0: publishes a text that may carry {{variables}}. They are
	 * resolved now, with today's data, and the version keeps that text: a
	 * later change of the data does not touch it (a new version does). Nothing
	 * is published while a variable lacks its datum or is unknown. The text
	 * with variables is kept (OPTION_MODELO) next to the version it made.
	 *
	 * @param  string $modelo Raw text, with or without variables.
	 * @param  string $por    Email of the person who publishes it.
	 * @return int|WP_Error New version.
	 */
	public static function publicar_modelo( string $modelo, string $por ) {
		$r = ANPA_Socios_Colab::limpar_acordo( $modelo );
		if ( '' !== $r['erro'] ) {
			return new WP_Error( 'anpa_colab_acordo_curto', $r['erro'], array( 'status' => 400 ) );
		}
		$datos  = self::datos_acordo();
		$faltan = ANPA_Socios_Colab::acordo_faltan( $r['texto'], $datos );
		if ( array() !== $faltan ) {
			return new WP_Error( 'anpa_colab_acordo_faltan', self::mensaxe_faltan( $faltan ), array( 'status' => 400, 'faltan' => $faltan ) );
		}
		$texto = ANPA_Socios_Colab::acordo_resolver( $r['texto'], $datos );
		if ( ANPA_Socios_Colab::acordo_ten_variables( $texto ) ) {
			return new WP_Error( 'anpa_colab_acordo_faltan', __( 'Non se publicou: o texto aínda ten algunha variable {{…}} sen substituír.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$lonxitude = function_exists( 'mb_strlen' ) ? mb_strlen( $texto ) : strlen( $texto );
		if ( $lonxitude > ANPA_Socios_Colab::ACORDO_MAX ) {
			/* translators: %d: most characters of the agreement */
			return new WP_Error( 'anpa_colab_acordo_longo', sprintf( __( 'Non se publicou: cos datos da ANPA, o texto pasa de %d caracteres.', 'anpa-socios' ), ANPA_Socios_Colab::ACORDO_MAX ), array( 'status' => 400 ) );
		}
		$v = self::publicar_acordo( $texto, $por );
		// The same text as the one in force: nothing new, but it now has its model.
		if ( ! is_wp_error( $v ) || 'anpa_colab_acordo_igual' === $v->get_error_code() ) {
			$vix   = self::acordo_vixente();
			$model = is_array( $vix ) ? ANPA_Socios_Colab::acordo_modelo_gardar( $vix['hash'], $r['texto'] ) : null;
			if ( null !== $model ) {
				update_option( self::OPTION_MODELO, $model, false );
			} elseif ( ! is_wp_error( $v ) ) {
				delete_option( self::OPTION_MODELO );
			}
		}

		return $v;
	}

	/**
	 * 1.118.0: the text with variables the agreement in force came from, or
	 * null (none kept, or it belongs to another version).
	 *
	 * @param  array<string,mixed>|null $vixente The agreement in force (acordo_vixente()).
	 * @return string|null
	 */
	public static function modelo_vixente( ?array $vixente ): ?string {
		if ( ! is_array( $vixente ) ) {
			return null;
		}
		$m = ANPA_Socios_Colab::acordo_modelo_ler( get_option( self::OPTION_MODELO, null ) );

		return null !== $m && hash_equals( $m['hash'], (string) ( $vixente['hash'] ?? '' ) ) ? $m['modelo'] : null;
	}

	/**
	 * 1.118.0: what is missing to publish, in words (see
	 * ANPA_Socios_Colab::acordo_faltan()).
	 *
	 * @param  array<int,string> $faltan Missing data and unknown variables.
	 * @param  bool              $antes  True: said before publishing (the form); false: after a refused publication.
	 * @return string
	 */
	public static function mensaxe_faltan( array $faltan, bool $antes = false ): string {
		$nomes = array(
			'nome'     => __( 'o nome da asociación', 'anpa-socios' ),
			'correo'   => __( 'o correo de contacto', 'anpa-socios' ),
			'nif'      => __( 'o NIF', 'anpa-socios' ),
			'enderezo' => __( 'o enderezo', 'anpa-socios' ),
			'rexistro' => __( 'os datos de rexistro', 'anpa-socios' ),
		);
		$datos = array();
		$vars  = array();
		foreach ( $faltan as $f ) {
			if ( isset( $nomes[ $f ] ) ) {
				$datos[] = $nomes[ $f ];
			} else {
				$vars[] = (string) $f;
			}
		}
		$out = array();
		if ( array() !== $datos ) {
			$out[] = $antes
				/* translators: %s: list of missing data («o NIF, o enderezo») */
				? sprintf( __( 'Para publicar este texto faltan datos da ANPA: %s. Cóbreos en Axustes xerais → Asociación.', 'anpa-socios' ), implode( ', ', $datos ) )
				/* translators: %s: list of missing data («o NIF, o enderezo») */
				: sprintf( __( 'Non se publicou: o texto usa datos da ANPA que están sen cubrir (%s). Cóbreos en Axustes xerais → Asociación e volve publicar.', 'anpa-socios' ), implode( ', ', $datos ) );
		}
		if ( array() !== $vars ) {
			$out[] = $antes
				/* translators: %s: list of unknown variables («{{x}}») */
				? sprintf( __( 'O texto ten variables que non existen (%s): corríxeas ou bórraas antes de publicar.', 'anpa-socios' ), implode( ', ', $vars ) )
				/* translators: %s: list of unknown variables («{{x}}») */
				: sprintf( __( 'Non se publicou: o texto ten variables que non existen (%s). Corríxeas ou bórraas.', 'anpa-socios' ), implode( ', ', $vars ) );
		}

		return implode( ' ', $out );
	}

	/**
	 * Whether the public form takes applications: the module is on, an
	 * agreement exists and the junta opened the form.
	 *
	 * @return bool
	 */
	public static function solicitudes_abertas(): bool {
		return ANPA_Socios_Colab_DB::activo()
			&& '1' === (string) get_option( self::OPTION_ABERTO, '0' )
			&& null !== self::acordo_vixente();
	}

	/**
	 * Signed stamp for the public form (issued now).
	 *
	 * @return string
	 */
	public static function selo(): string {
		return ANPA_Socios_Colab::selo( time(), self::segredo( 'selo' ) );
	}

	/**
	 * Whether a stamp sent back by the form is genuine and of a good age.
	 *
	 * @param  mixed $selo Stamp.
	 * @return bool
	 */
	public static function selo_valido( $selo ): bool {
		return ANPA_Socios_Colab::selo_valido( $selo, self::segredo( 'selo' ), time() );
	}

	// ── Applications ──────────────────────────────────────────────────

	/**
	 * Stores an application as 'sen_verificar' and emails the code. When the
	 * address already belongs to an active shop nothing is stored: the
	 * address gets a short notice instead, and the answer is the same.
	 *
	 * @param  array<string,mixed> $datos          Fields (ANPA_Socios_Colab::limpar_solicitude()).
	 * @param  int                 $acordo_version Version of the agreement the applicant accepted.
	 * @param  string              $disp           Keyed digest of the device.
	 * @param  callable|null       $logo           1.122.0: makes the logo (an attachment id or a WP_Error); called only when the application is about to be stored.
	 * @return array{token:string}|WP_Error
	 */
	public static function crear_solicitude( array $datos, int $acordo_version, string $disp, ?callable $logo = null ) {
		global $wpdb;
		if ( ! self::solicitudes_abertas() ) {
			return new WP_Error( 'anpa_colab_adhesion_pechada', __( 'A adhesión de novos establecementos non está aberta.', 'anpa-socios' ), array( 'status' => 403 ) );
		}
		$acordo = self::acordo_vixente();
		if ( null === $acordo || $acordo_version !== $acordo['version'] ) {
			return new WP_Error( 'anpa_colab_acordo_cambiou', __( 'O acordo de colaboración cambiou. Recarga a páxina e leo de novo antes de envialo.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$r = ANPA_Socios_Colab::limpar_solicitude( $datos, ANPA_Socios_Colab_Service::hoxe(), true ); // 1.120.0: the shop's own application: category, phone and address required.
		if ( array() !== $r['erros'] ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Revisa os campos marcados.', 'anpa-socios' ), array( 'status' => 400, 'fields' => $r['erros'] ) );
		}
		$d      = $r['datos'];
		$token  = bin2hex( random_bytes( 32 ) );
		$codigo = ANPA_Socios_Codigo_Generator::generate();
		$hash   = ANPA_Socios_Codigo_Generator::hash_code( $codigo ); // Same work on every path.
		if ( null !== ANPA_Socios_Colab_Service::comercio_activo( $d['email'] ) ) {
			self::avisar_xa_colaborador( $d['email'] );
			return array( 'token' => $token );
		}
		$t     = ANPA_Socios_Colab_DB::solicitudes();
		$agora = time();
		// 1.122.0: the image is made last, after every other check; an image
		// error rejects the application with its message.
		$logo_id = 0;
		if ( null !== $logo ) {
			$feito = $logo();
			if ( is_wp_error( $feito ) ) {
				return $feito;
			}
			$logo_id = (int) $feito;
		}
		// Earlier unverified applications of the same address are left alone
		// (anyone can type an address: a stranger must not be able to void the
		// code its owner is about to use). They go when one is confirmed, or
		// by themselves after HORAS_SEN_VERIFICAR.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$ok = $wpdb->insert(
			$t,
			array(
				'estado'           => 'sen_verificar',
				'nome'             => $d['nome'],
				'categoria'        => $d['categoria'],
				'responsable'      => $d['responsable'],
				'cargo'            => $d['cargo'],
				'email'            => $d['email'],
				'telefono'         => $d['telefono'],
				'enderezo'         => $d['enderezo'],
				'provincia'        => (string) ( $d['provincia'] ?? '' ),
				'concello'         => (string) ( $d['concello'] ?? '' ),
				'parroquia'        => (string) ( $d['parroquia'] ?? '' ),
				'lugar'            => (string) ( $d['lugar'] ?? '' ),
				'url_web'          => $d['url_web'],
				'instagram'        => (string) ( $d['instagram'] ?? '' ),
				'logo_id'          => $logo_id,
				'descricion'       => $d['descricion'],
				'vantaxe'          => $d['vantaxe'],
				'colabora_ata'     => $d['colabora_ata'],
				'acordo_version'   => $acordo['version'],
				'acordo_hash'      => $acordo['hash'],
				'aceptado_ts'      => $agora,
				'token_digest'     => hash( 'sha256', $token ),
				'codigo_hash'      => $hash,
				'codigo_expira_ts' => $agora + self::CODIGO_MINUTOS * MINUTE_IN_SECONDS,
				'intentos'         => 0,
				'disp'             => substr( preg_replace( '/[^0-9a-f]/', '', strtolower( $disp ) ), 0, 64 ),
				'creado_ts'        => $agora,
				'actualizado_ts'   => $agora,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%d', '%d', '%s', '%d', '%d' )
		);
		if ( false === $ok ) {
			ANPA_Socios_Colab_Service::descartar_imaxe( $logo_id ); // Made for an application that was not stored.
			return new WP_Error( 'anpa_colab_db', __( 'Non se puido enviar a solicitude. Téntao de novo.', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		self::enviar_codigo( $d['email'], $codigo );

		return array( 'token' => $token );
	}

	/**
	 * Checks the email code of an application. Every failure gets the same
	 * error; a guess is counted before it is checked, in one statement.
	 *
	 * @param  string $token  Token crear_solicitude() returned.
	 * @param  string $codigo Six digits.
	 * @return true|WP_Error
	 */
	public static function verificar_solicitude( string $token, string $codigo ) {
		global $wpdb;
		$erro   = new WP_Error( 'anpa_colab_codigo', __( 'Código incorrecto ou caducado', 'anpa-socios' ), array( 'status' => 400 ) );
		$codigo = (string) preg_replace( '/\D/', '', $codigo );
		$token  = strtolower( trim( $token ) );
		$row    = null;
		if ( 1 === preg_match( '/^[0-9a-f]{64}$/', $token ) && 6 === strlen( $codigo ) && self::esquema() ) {
			$digest = hash( 'sha256', $token );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, token_digest, codigo_hash, codigo_expira_ts, intentos FROM ' . ANPA_Socios_Colab_DB::solicitudes() . " WHERE token_digest = %s AND estado = 'sen_verificar' LIMIT 1", $digest ), ARRAY_A );
			if ( is_array( $row ) && ! hash_equals( (string) $row['token_digest'], $digest ) ) {
				$row = null;
			}
		}
		$agora = time();
		if ( ! is_array( $row ) || '' === (string) $row['codigo_hash'] || (int) $row['codigo_expira_ts'] < $agora || (int) $row['intentos'] >= self::CODIGO_INTENTOS ) {
			ANPA_Socios_Codigo_Generator::verify( '' !== $codigo ? $codigo : '000000', self::hash_baleiro() ); // Same work on every path.
			return $erro;
		}
		$id = (int) $row['id'];
		$t  = ANPA_Socios_Colab_DB::solicitudes();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$contado = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET intentos = intentos + 1 WHERE id = %d AND estado = 'sen_verificar' AND intentos < %d AND codigo_expira_ts >= %d", $id, self::CODIGO_INTENTOS, $agora ) );
		if ( 1 !== (int) $contado || ! ANPA_Socios_Codigo_Generator::verify( $codigo, (string) $row['codigo_hash'] ) ) {
			return $erro;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$feito = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET estado = 'pendente', token_digest = '', codigo_hash = '', codigo_expira_ts = 0, intentos = 0, actualizado_ts = %d WHERE id = %d AND estado = 'sen_verificar'", $agora, $id ) );
		if ( 1 !== (int) $feito ) {
			return $erro;
		}
		$s = self::solicitude( $id );
		if ( null !== $s ) {
			// The address is now proven: this application replaces the open
			// ones the same address had sent before (one per establishment
			// for the junta to decide, never two).
			// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			self::descartar_logos( (array) $wpdb->get_col( $wpdb->prepare( "SELECT logo_id FROM {$t} WHERE email = %s AND id <> %d AND estado IN ('sen_verificar','pendente','correccions')", (string) $s['email'], $id ) ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE email = %s AND id <> %d AND estado IN ('sen_verificar','pendente','correccions')", (string) $s['email'], $id ) );
			// phpcs:enable
			self::vincular_contacto( $s );
			self::avisar_xunta_solicitude( (string) $s['nome'] );
			self::avisar_solicitante_recibida( $s );
		}

		return true;
	}

	/**
	 * Applications, newest first. '' = every state the junta sees (all but
	 * 'sen_verificar').
	 *
	 * @param  string $estado State, or ''.
	 * @return array<int,array<string,mixed>>
	 */
	public static function solicitudes( string $estado = '' ): array {
		global $wpdb;
		if ( ! self::esquema() || ( '' !== $estado && ! isset( ANPA_Socios_Colab::ESTADOS_SOLICITUDE[ $estado ] ) ) ) {
			return array();
		}
		$t = ANPA_Socios_Colab_DB::solicitudes();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, fixed columns.
		$rows = '' === $estado
			? $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLUMNAS . " FROM {$t} WHERE estado <> %s ORDER BY creado_ts DESC, id DESC", 'sen_verificar' ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT ' . self::COLUMNAS . " FROM {$t} WHERE estado = %s ORDER BY creado_ts DESC, id DESC", $estado ), ARRAY_A );
		// phpcs:enable

		return array_map( array( __CLASS__, 'fila_solicitude' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * One application (never its hashes), or null.
	 *
	 * @param  int $id Application id.
	 * @return array<string,mixed>|null
	 */
	public static function solicitude( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 || ! self::esquema() ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, fixed columns.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::COLUMNAS . ' FROM ' . ANPA_Socios_Colab_DB::solicitudes() . ' WHERE id = %d', $id ), ARRAY_A );

		return is_array( $row ) ? self::fila_solicitude( $row ) : null;
	}

	/**
	 * How many applications are in a state.
	 *
	 * @param  string $estado State.
	 * @return int
	 */
	public static function contar_solicitudes( string $estado = 'pendente' ): int {
		global $wpdb;
		if ( ! self::esquema() || ! isset( ANPA_Socios_Colab::ESTADOS_SOLICITUDE[ $estado ] ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ANPA_Socios_Colab_DB::solicitudes() . ' WHERE estado = %s', $estado ) );
	}

	/**
	 * The junta corrects an application it has not decided on yet.
	 *
	 * @param  int                 $id    Application id.
	 * @param  array<string,mixed> $datos Raw fields (cleaned here).
	 * @param  string              $por   Email of the person.
	 * @return true|WP_Error
	 */
	public static function editar_solicitude( int $id, array $datos, string $por ) {
		global $wpdb;
		$s = self::solicitude( $id );
		if ( null === $s ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou a solicitude.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		if ( ! in_array( $s['estado'], self::ABERTAS, true ) ) {
			return new WP_Error( 'anpa_colab_solicitude_resolta', __( 'Esta solicitude xa está resolta e non se pode editar.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		// 1.109.0: an edit that does not send the end date keeps the stored one
		// (dropped when it is already past).
		if ( ! array_key_exists( 'colabora_ata', $datos ) ) {
			$datos['colabora_ata'] = ANPA_Socios_Colab::colaboracion_rematada( (string) $s['colabora_ata'], ANPA_Socios_Colab_Service::hoxe() ) ? '' : (string) $s['colabora_ata'];
		}
		// 1.121.0: and one that does not send the Instagram keeps the stored one.
		if ( ! array_key_exists( 'instagram', $datos ) ) {
			$datos['instagram'] = (string) $s['instagram'];
		}
		// 1.123.0: and one that does not send the place keeps the stored one.
		foreach ( array( 'provincia', 'concello', 'parroquia', 'lugar' ) as $k ) {
			if ( ! array_key_exists( $k, $datos ) ) {
				$datos[ $k ] = (string) $s[ $k ];
			}
		}
		$r = ANPA_Socios_Colab::limpar_solicitude( $datos, ANPA_Socios_Colab_Service::hoxe(), false ); // 1.120.0: the junta's correction: an older application may lack the phone, the address or the category.
		if ( array() !== $r['erros'] ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Revisa os campos marcados.', 'anpa-socios' ), array( 'status' => 400, 'fields' => $r['erros'] ) );
		}
		$d = $r['datos'];
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::solicitudes() . " SET nome = %s, categoria = %s, responsable = %s, cargo = %s, email = %s, telefono = %s, enderezo = %s, provincia = %s, concello = %s, parroquia = %s, lugar = %s, url_web = %s, instagram = %s, descricion = %s, vantaxe = %s, colabora_ata = %s, actualizado_ts = %d WHERE id = %d AND estado IN ('pendente','correccions')", $d['nome'], $d['categoria'], $d['responsable'], $d['cargo'], $d['email'], $d['telefono'], $d['enderezo'], (string) ( $d['provincia'] ?? '' ), (string) ( $d['concello'] ?? '' ), (string) ( $d['parroquia'] ?? '' ), (string) ( $d['lugar'] ?? '' ), $d['url_web'], (string) ( $d['instagram'] ?? '' ), $d['descricion'], $d['vantaxe'], $d['colabora_ata'], time(), $id ) );
		if ( false === $n ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		if ( 1 !== (int) $n ) {
			return new WP_Error( 'anpa_colab_solicitude_resolta', __( 'Esta solicitude xa está resolta e non se pode editar.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'solicitude_colab', (string) $id, 'solicitude_editada' );

		return true;
	}

	/**
	 * Approves an application: creates the shop, keeps its acceptance of the
	 * agreement and welcomes it. The state changes first, in one conditional
	 * statement, so two clicks at once never create two shops; when the shop
	 * cannot be created the application goes back to where it was.
	 *
	 * 1.119.0: the welcome email only when the junta leaves «Enviarlle o
	 * correo de benvida» ticked (ultima_benvida() says whether it went).
	 *
	 * @param  int    $id      Application id.
	 * @param  string $por     Email of the person.
	 * @param  bool   $benvida Send the welcome email.
	 * @return int|WP_Error Shop id.
	 */
	public static function aprobar_solicitude( int $id, string $por, bool $benvida = true ) {
		global $wpdb;
		$s = self::solicitude( $id );
		if ( null === $s ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou a solicitude.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$antes = (string) $s['estado'];
		if ( ! in_array( $antes, self::ABERTAS, true ) ) {
			return new WP_Error( 'anpa_colab_solicitude_resolta', __( 'Esta solicitude xa está resolta.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		// 1.117.0: a shop that left by itself or by its end date and applies
		// again comes back with this application's data and acceptance (the
		// same row, never a second one); one the junta removed is only brought
		// back by the junta, by hand (the application stays open).
		list( $volta, $vello ) = self::volta( (string) $s['email'] );
		if ( 'xunta' === $volta ) {
			return self::erro_baixa_xunta( __( 'Non se aprobou a solicitude', 'anpa-socios' ) );
		}
		// 1.121.0: a shop in the network with that email: refused before anything changes.
		if ( 'activo' === $volta ) {
			return new WP_Error( 'anpa_colab_aprobar', sprintf( /* translators: %s: shop name */ __( 'Non se aprobou a solicitude: xa hai un establecemento colaborador con ese correo («%s»). Corrixe o correo da solicitude ou revisa ese establecemento en Establecementos.', 'anpa-socios' ), self::nome_comercio( $vello ) ), array( 'status' => 409 ) );
		}
		$t     = ANPA_Socios_Colab_DB::solicitudes();
		$agora = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$tomada = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET estado = 'aprobada', resolta_ts = %d, resolta_por = %s, actualizado_ts = %d WHERE id = %d AND estado = %s", $agora, self::persoa( $por ), $agora, $id, $antes ) );
		if ( 1 !== (int) $tomada ) {
			return new WP_Error( 'anpa_colab_solicitude_resolta', __( 'Esta solicitude xa está resolta.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$c = ANPA_Socios_Colab::limpar_comercio(
			array(
				'nome'        => $s['nome'],
				'email'       => $s['email'],
				'categoria'   => $s['categoria'],
				'responsable' => $s['responsable'],
				'telefono'    => $s['telefono'],
				'url_web'     => $s['url_web'],
				'instagram'   => $s['instagram'],
				'enderezo'    => $s['enderezo'],
				'provincia'   => $s['provincia'],
				'concello'    => $s['concello'],
				'parroquia'   => $s['parroquia'],
				'lugar'       => $s['lugar'],
				'descricion'  => $s['descricion'],
			)
		);
		if ( array() !== $c['erros'] ) {
			$comercio = new WP_Error( 'anpa_colab_datos_invalidos', implode( ' ', $c['erros'] ) );
		} elseif ( 'volver' === $volta ) {
			$comercio = ANPA_Socios_Colab_Service::reactivar_comercio( $vello, $por, false )
				? ANPA_Socios_Colab_Service::gardar_comercio( $c['datos'], $vello )
				: new WP_Error( 'anpa_colab_reactivar', __( 'Non se puido reactivar o establecemento. Recarga a páxina e téntao de novo.', 'anpa-socios' ) );
		} else {
			$comercio = ANPA_Socios_Colab_Service::gardar_comercio( $c['datos'] );
		}
		if ( is_wp_error( $comercio ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET estado = %s, resolta_ts = 0, resolta_por = '', actualizado_ts = %d WHERE id = %d AND estado = 'aprobada'", $antes, time(), $id ) );
			$msx = 'anpa_colab_email_dup' === $comercio->get_error_code()
				? __( 'Non se creou o establecemento: xa hai outro comercio con ese correo. Corrixe o correo da solicitude ou revisa ese comercio.', 'anpa-socios' )
				: $comercio->get_error_message();
			return new WP_Error( 'anpa_colab_aprobar', $msx, array( 'status' => 409 ) );
		}
		$comercio = (int) $comercio;
		$persoa   = self::texto_persoa( (string) $s['responsable'], (string) $s['cargo'] );
		// 1.109.0: the end date the applicant asked for, only while it is still valid.
		$ata = ANPA_Socios_Colab::limpar_data_remate( (string) $s['colabora_ata'], ANPA_Socios_Colab_Service::hoxe() );
		// 1.123.0: the place of the address goes to the shop where it has none
		// (a shop that comes back keeps its own); the street is the application's, as before.
		$lugar = self::enderezo_para_comercio( (array) $c['datos'], (array) ANPA_Socios_Colab_Service::comercio( $comercio ) );
		unset( $lugar['enderezo'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$wpdb->update(
			ANPA_Socios_Colab_DB::comercios(),
			array_merge(
				array(
					'responsable'    => $c['datos']['responsable'],
					'telefono'       => $c['datos']['telefono'],
					'url_web'        => $c['datos']['url_web'],
					'instagram'      => (string) ( $c['datos']['instagram'] ?? '' ),
					'enderezo'       => $c['datos']['enderezo'],
					'descricion'     => $c['datos']['descricion'],
					'acordo_version' => (int) $s['acordo_version'],
					'acordo_hash'    => (string) $s['acordo_hash'],
					'acordo_ts'      => (int) $s['aceptado_ts'],
					'acordo_persoa'  => $persoa,
					'acordo_modo'    => 'web',
					'colabora_ata'   => $ata['valor'],
					'actualizado_en' => current_time( 'mysql' ),
				),
				$lugar
			),
			array( 'id' => $comercio ),
			array_merge( array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%s' ), array_fill( 0, count( $lugar ), '%s' ) ),
			array( '%d' )
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET comercio_id = %d, motivo = '' WHERE id = %d", $comercio, $id ) );
		$contacto = (int) $s['contacto_id'] > 0 ? (int) $s['contacto_id'] : self::vincular_contacto( $s );
		if ( $contacto > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::contactos() . " SET estado = 'colaborador', comercio_id = %d, solicitude_id = %d, actualizado_ts = %d WHERE id = %d", $comercio, $id, time(), $contacto ) );
		}
		// 1.122.0: the application's logo (or, without one, its contact's) becomes
		// the shop's logo when the shop has none; the application's is dropped otherwise.
		if ( (int) $s['logo_id'] > 0 ) {
			if ( ! ANPA_Socios_Colab_Service::logo_para_comercio( $comercio, (int) $s['logo_id'] ) ) {
				ANPA_Socios_Colab_Service::descartar_imaxe( (int) $s['logo_id'] );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET logo_id = 0 WHERE id = %d", $id ) );
		} elseif ( $contacto > 0 ) {
			$ct = self::contacto( $contacto );
			if ( is_array( $ct ) ) {
				self::logo_do_contacto_a_comercio( $ct, $comercio );
			}
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'solicitude_colab', (string) $id, 'solicitude_aprobada' );
		$enviada = false;
		if ( $benvida ) {
			$enviada = self::avisar_benvida( $s );
		}
		$linha = $enviada
			? __( 'A xunta aprobou unha solicitude: o establecemento recibiu o correo de benvida.', 'anpa-socios' )
			: __( 'A xunta aprobou unha solicitude: o establecemento aínda non recibiu o correo de benvida.', 'anpa-socios' );
		ANPA_Socios_Colab_Service::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_BAIXAS, '', '', __( 'Novo establecemento colaborador', 'anpa-socios' ), $linha, 'establecementos' );

		return $comercio;
	}

	/**
	 * Rejects an application and tells the applicant (with the reason).
	 *
	 * 1.109.0: `$motivo` is the message the junta sends (usually the standard
	 * one, edited): several lines, up to REXEITAMENTO_MAX characters.
	 *
	 * @param  int    $id     Application id.
	 * @param  string $motivo Message (optional).
	 * @param  string $por    Email of the person.
	 * @return bool
	 */
	public static function rexeitar_solicitude( int $id, string $motivo, string $por ): bool {
		global $wpdb;
		$s = self::solicitude( $id );
		if ( null === $s || ! in_array( $s['estado'], self::ABERTAS, true ) ) {
			return false;
		}
		$motivo = ANPA_Socios_Colab::parrafo( $motivo, ANPA_Socios_Colab::REXEITAMENTO_MAX );
		$agora  = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::solicitudes() . " SET estado = 'rexeitada', motivo = %s, resolta_ts = %d, resolta_por = %s, actualizado_ts = %d WHERE id = %d AND estado IN ('pendente','correccions')", $motivo, $agora, self::persoa( $por ), $agora, $id ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		// 1.122.0: a rejected application keeps no logo.
		self::descartar_logos( array( (int) $s['logo_id'] ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::solicitudes() . ' SET logo_id = 0 WHERE id = %d', $id ) );
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'solicitude_colab', (string) $id, 'solicitude_rexeitada' );
		self::avisar_resolucion( $s, false, $motivo );

		return true;
	}

	/**
	 * 1.109.0: the standard message sent when an application is rejected
	 * (the junta edits it before each sending).
	 *
	 * @return string
	 */
	public static function mensaxe_rexeitamento(): string {
		$m = ANPA_Socios_Colab::parrafo( (string) get_option( self::OPTION_REXEITAMENTO, '' ), ANPA_Socios_Colab::REXEITAMENTO_MAX );

		return '' !== $m ? $m : ANPA_Socios_Colab::mensaxe_rexeitamento_defecto();
	}

	/**
	 * 1.109.0: stores the junta's standard rejection message; '' (or the
	 * default text itself) goes back to the default.
	 *
	 * @param  string $texto Message (plain text, several lines).
	 * @param  string $por   Email of the person.
	 * @return bool
	 */
	public static function gardar_mensaxe_rexeitamento( string $texto, string $por ): bool {
		$texto = ANPA_Socios_Colab::parrafo( $texto, ANPA_Socios_Colab::REXEITAMENTO_MAX );
		if ( '' === $texto || ANPA_Socios_Colab::mensaxe_rexeitamento_defecto() === $texto ) {
			delete_option( self::OPTION_REXEITAMENTO );
		} else {
			update_option( self::OPTION_REXEITAMENTO, $texto, false );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'config_colab', 'rexeitamento', 'mensaxe_rexeitamento_gardada' );

		return true;
	}

	/**
	 * Asks the applicant for corrections (the reason is required) and tells
	 * them by email. The junta then edits the application with the answer.
	 *
	 * @param  int    $id     Application id.
	 * @param  string $motivo What to correct.
	 * @param  string $por    Email of the person.
	 * @return bool
	 */
	public static function pedir_correccions( int $id, string $motivo, string $por ): bool {
		global $wpdb;
		$motivo = ANPA_Socios_Colab::texto( $motivo, 300 );
		$s      = self::solicitude( $id );
		if ( '' === $motivo || null === $s || ! in_array( $s['estado'], self::ABERTAS, true ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::solicitudes() . " SET estado = 'correccions', motivo = %s, actualizado_ts = %d WHERE id = %d AND estado IN ('pendente','correccions')", $motivo, time(), $id ) );
		if ( 1 !== (int) $n ) {
			return false;
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'solicitude_colab', (string) $id, 'solicitude_correccions' );
		self::avisar_resolucion( $s, true, $motivo );

		return true;
	}

	/**
	 * Records that a shop accepted the CURRENT agreement on paper (the junta
	 * types who signed it and when, and may upload the signed document).
	 *
	 * 1.109.0: `acordo_modo` = 'papel'; the date is the day of the signature
	 * (Y-m-d in the site time zone, never in the future; '' = now). The
	 * document is optional; when one is sent and it is not valid nothing is
	 * recorded. A document kept from an earlier acceptance is deleted (it
	 * belonged to that one).
	 *
	 * @param  int                 $comercio_id Shop id.
	 * @param  string              $persoa      Who signed it for the shop.
	 * @param  string              $por         Email of the person who records it.
	 * @param  string              $data        Day of the signature (Y-m-d, '' = now).
	 * @param  array<string,mixed> $ficheiro    One entry of $_FILES (optional).
	 * @param  string              $ligazon     1.110.0: or a link to the signed document kept elsewhere (optional; not with a file).
	 * @return true|WP_Error The message of the error is ready to show.
	 */
	public static function rexistrar_aceptacion( int $comercio_id, string $persoa, string $por, string $data = '', array $ficheiro = array(), string $ligazon = '' ) {
		global $wpdb;
		$persoa = ANPA_Socios_Colab::texto( $persoa, 120 );
		if ( '' === $persoa ) {
			return new WP_Error( 'anpa_colab_persoa', __( 'Escribe o nome da persoa que asinou o acordo.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$acordo = self::acordo_vixente();
		if ( null === $acordo ) {
			return new WP_Error( 'anpa_colab_sen_acordo', __( 'Primeiro hai que publicar o acordo de colaboración.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$c = ANPA_Socios_Colab_Service::comercio( $comercio_id );
		if ( ! is_array( $c ) ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou o establecemento.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$ts = self::ts_sinatura( $data, ANPA_Socios_Colab_Service::hoxe(), wp_timezone(), time() );
		if ( $ts <= 0 ) {
			return new WP_Error( 'anpa_colab_data_sinatura', __( 'A data da sinatura non é válida: ten que ser unha data de hoxe ou anterior.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$lig = self::validar_ligazon( $ligazon, $ficheiro );
		if ( is_wp_error( $lig ) ) {
			return $lig;
		}
		$doc = '';
		if ( self::ficheiro_escollido( $ficheiro ) ) {
			$doc = self::recibir_documento( $ficheiro );
			if ( is_wp_error( $doc ) ) {
				return $doc;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$n = $wpdb->update(
			ANPA_Socios_Colab_DB::comercios(),
			array(
				'acordo_version' => $acordo['version'],
				'acordo_hash'    => $acordo['hash'],
				'acordo_ts'      => $ts,
				'acordo_persoa'  => $persoa,
				'acordo_modo'    => 'papel',
				'acordo_doc'     => $doc,
				'acordo_ligazon' => $lig,
				'actualizado_en' => current_time( 'mysql' ),
			),
			array( 'id' => $comercio_id ),
			array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);
		if ( false === $n ) {
			self::borrar_ficheiro_acordo( $doc );
			return new WP_Error( 'anpa_colab_db', __( 'Non se puido rexistrar a aceptación. Téntao de novo.', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$vello = (string) ( $c['acordo_doc'] ?? '' );
		if ( '' !== $vello && $vello !== $doc ) {
			self::borrar_ficheiro_acordo( $vello );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'comercio_colab', (string) $comercio_id, 'aceptacion_rexistrada' );
		if ( '' !== $doc ) {
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'comercio_colab', (string) $comercio_id, 'acordo_doc_gardado' );
		}
		if ( '' !== $lig ) {
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'comercio_colab', (string) $comercio_id, 'acordo_ligazon_gardada' );
		}

		return true;
	}

	/**
	 * 1.110.0: the link to a signed document sent with a form, checked; a
	 * file and a link at once are refused (the document is one or the other).
	 *
	 * @param  string              $ligazon  Raw link ('' = none).
	 * @param  array<string,mixed> $ficheiro One entry of $_FILES.
	 * @return string|WP_Error The clean link ('' = none).
	 */
	private static function validar_ligazon( string $ligazon, array $ficheiro ) {
		$l = ANPA_Socios_Colab::limpar_ligazon_acordo( $ligazon );
		if ( '' !== $l['erro'] ) {
			return new WP_Error( 'anpa_colab_ligazon', $l['erro'], array( 'status' => 400 ) );
		}
		if ( '' !== $l['valor'] && self::ficheiro_escollido( $ficheiro ) ) {
			return new WP_Error( 'anpa_colab_ligazon_e_ficheiro', __( 'Sube o documento ou escribe a ligazón, non as dúas cousas.', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		return $l['valor'];
	}

	/**
	 * 1.110.0: the link to the signed document of a shop, or '' when there
	 * is none (only a clean https link is ever returned).
	 *
	 * @param  array<string,mixed> $comercio Shop row.
	 * @return string
	 */
	public static function ligazon_acordo( array $comercio ): string {
		return ANPA_Socios_Colab::limpar_ligazon_acordo( $comercio['acordo_ligazon'] ?? '' )['valor'];
	}

	/**
	 * Which version of the agreement a shop accepted (zeros when none).
	 *
	 * 1.109.0: also how ('web', 'papel' or '' = unknown) and whether a signed
	 * document is kept. 1.110.0: or the link to it.
	 *
	 * @param  array<string,mixed> $comercio Shop row.
	 * @return array{version:int,ts:int,persoa:string,modo:string,doc:bool,ligazon:string}
	 */
	public static function aceptacion( array $comercio ): array {
		$modo = (string) ( $comercio['acordo_modo'] ?? '' );

		return array(
			'version' => max( 0, (int) ( $comercio['acordo_version'] ?? 0 ) ),
			'ts'      => max( 0, (int) ( $comercio['acordo_ts'] ?? 0 ) ),
			'persoa'  => (string) ( $comercio['acordo_persoa'] ?? '' ),
			'modo'    => in_array( $modo, self::MODOS_ACORDO, true ) ? $modo : '',
			'doc'     => self::nome_doc_valido( (string) ( $comercio['acordo_doc'] ?? '' ) ),
			'ligazon' => self::ligazon_acordo( $comercio ),
		);
	}

	// ── Signed paper agreement (private files) ────────────────────────

	/**
	 * 1.109.0: stores or replaces the signed document of a shop that accepted
	 * the agreement on paper. The previous file is deleted. 1.110.0: or a link
	 * to it kept elsewhere; saving one removes the other.
	 *
	 * @param  int                 $comercio_id Shop id.
	 * @param  array<string,mixed> $ficheiro    One entry of $_FILES.
	 * @param  string              $por         Email of the person.
	 * @param  string              $ligazon     Link to the document (instead of a file).
	 * @return true|WP_Error
	 */
	public static function gardar_documento_acordo( int $comercio_id, array $ficheiro, string $por, string $ligazon = '' ) {
		global $wpdb;
		$c = ANPA_Socios_Colab_Service::comercio( $comercio_id );
		if ( ! is_array( $c ) ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou o establecemento.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$a = self::aceptacion( $c );
		if ( $a['version'] <= 0 || 'papel' !== $a['modo'] ) {
			return new WP_Error( 'anpa_colab_doc_sen_papel', __( 'Só se pode subir o documento cando o acordo se asinou en papel. Primeiro rexistra a aceptación.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$lig = self::validar_ligazon( $ligazon, $ficheiro );
		if ( is_wp_error( $lig ) ) {
			return $lig;
		}
		if ( '' !== $lig ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::comercios() . " SET acordo_ligazon = %s, acordo_doc = '', actualizado_en = %s WHERE id = %d AND acordo_modo = 'papel' AND acordo_version > 0", $lig, current_time( 'mysql' ), $comercio_id ) );
			if ( 1 !== (int) $n ) {
				return new WP_Error( 'anpa_colab_db', __( 'Non se puido gardar a ligazón. Téntao de novo.', 'anpa-socios' ), array( 'status' => 500 ) );
			}
			self::borrar_ficheiro_acordo( (string) ( $c['acordo_doc'] ?? '' ) );
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'comercio_colab', (string) $comercio_id, 'acordo_ligazon_gardada' );

			return true;
		}
		if ( ! self::ficheiro_escollido( $ficheiro ) ) {
			return new WP_Error( 'anpa_colab_doc_falta', __( 'Escolle o documento asinado que queres subir ou escribe a ligazón onde está gardado.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$doc = self::recibir_documento( $ficheiro );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$n = $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::comercios() . " SET acordo_doc = %s, acordo_ligazon = '', actualizado_en = %s WHERE id = %d AND acordo_modo = 'papel' AND acordo_version > 0", $doc, current_time( 'mysql' ), $comercio_id ) );
		if ( 1 !== (int) $n ) {
			self::borrar_ficheiro_acordo( $doc );
			return new WP_Error( 'anpa_colab_db', __( 'Non se puido gardar o documento. Téntao de novo.', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$vello = (string) ( $c['acordo_doc'] ?? '' );
		if ( '' !== $vello ) {
			self::borrar_ficheiro_acordo( $vello );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'comercio_colab', (string) $comercio_id, '' !== $vello ? 'acordo_doc_substituido' : 'acordo_doc_gardado' );

		return true;
	}

	/**
	 * 1.109.0: the signed document of a shop, or null when there is none or
	 * the file is missing. The path never leaves the server.
	 *
	 * @param  array<string,mixed> $comercio Shop row.
	 * @return array{ruta:string,nome:string,mime:string}|null
	 */
	public static function documento_acordo( array $comercio ): ?array {
		$nome = (string) ( $comercio['acordo_doc'] ?? '' );
		if ( ! self::nome_doc_valido( $nome ) ) {
			return null;
		}
		$dir = self::dir_acordos( false );
		if ( '' === $dir ) {
			return null;
		}
		$ruta = $dir . '/' . $nome;
		if ( ! is_file( $ruta ) || ! is_readable( $ruta ) ) {
			return null;
		}
		$ext   = (string) pathinfo( $nome, PATHINFO_EXTENSION );
		$mimes = array_flip( self::DOC_TIPOS );

		return array(
			'ruta' => $ruta,
			'nome' => self::nome_descarga( (string) ( $comercio['nome'] ?? '' ), $ext ),
			'mime' => (string) ( $mimes[ $ext ] ?? 'application/octet-stream' ),
		);
	}

	/**
	 * 1.109.0: deletes the signed document of a shop (file and column).
	 *
	 * @param  int $comercio_id Shop id.
	 * @return void
	 */
	public static function borrar_documento_acordo( int $comercio_id ): void {
		global $wpdb;
		$c = ANPA_Socios_Colab_Service::comercio( $comercio_id );
		if ( ! is_array( $c ) || ( '' === (string) ( $c['acordo_doc'] ?? '' ) && '' === (string) ( $c['acordo_ligazon'] ?? '' ) ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::comercios() . " SET acordo_doc = '', acordo_ligazon = '' WHERE id = %d", $comercio_id ) );
		self::borrar_ficheiro_acordo( (string) $c['acordo_doc'] );
	}

	/**
	 * 1.109.0: deletes one stored document file by its stored name (used too
	 * when the shop row is already gone). Anything that is not one of our
	 * names is ignored.
	 *
	 * @param  string $nome Stored name (<32 hex>.<ext>).
	 * @return void
	 */
	public static function borrar_ficheiro_acordo( string $nome ): void {
		if ( ! self::nome_doc_valido( $nome ) ) {
			return;
		}
		$dir = self::dir_acordos( false );
		if ( '' !== $dir && is_file( $dir . '/' . $nome ) ) {
			wp_delete_file( $dir . '/' . $nome );
		}
	}

	/**
	 * 1.109.0: deletes the module's private directory with every signed
	 * document (the module wipe). The parent directory goes too when nothing
	 * else is left in it.
	 *
	 * @return void
	 */
	public static function borrar_dir_privado(): void {
		$dir = self::dir_acordos( false );
		if ( '' === $dir ) {
			return;
		}
		$base = dirname( $dir );
		if ( is_dir( $dir ) && ! is_link( $dir ) ) {
			foreach ( (array) scandir( $dir ) as $f ) {
				if ( '.' !== $f && '..' !== $f && ( is_file( $dir . '/' . $f ) || is_link( $dir . '/' . $f ) ) ) {
					wp_delete_file( $dir . '/' . $f );
				}
			}
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- not empty = left.
		}
		if ( ! is_dir( $base ) || is_link( $base ) ) {
			return;
		}
		$resto = array_diff( (array) scandir( $base ), array( '.', '..', 'index.php', '.htaccess' ) );
		if ( array() === $resto ) {
			wp_delete_file( $base . '/index.php' );
			wp_delete_file( $base . '/.htaccess' );
			@rmdir( $base ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- not empty = left.
		}
	}

	/**
	 * 1.109.0: whether a form sent a file in this $_FILES entry (chosen, even
	 * if it failed).
	 *
	 * @param  array<string,mixed> $ficheiro One entry of $_FILES.
	 * @return bool
	 */
	public static function ficheiro_escollido( array $ficheiro ): bool {
		return array() !== $ficheiro && is_scalar( $ficheiro['error'] ?? null ) && UPLOAD_ERR_NO_FILE !== (int) $ficheiro['error'];
	}

	/**
	 * 1.109.0: the moment recorded for a signature typed as a day. Today =
	 * now; an earlier day = its noon in the site time zone; '' = now.
	 *
	 * @param  string       $data  Y-m-d or ''.
	 * @param  string       $hoxe  Today, Y-m-d in the site time zone.
	 * @param  DateTimeZone $tz    Site time zone.
	 * @param  int          $agora Now.
	 * @return int Timestamp, or 0 when the day is not valid or in the future.
	 */
	public static function ts_sinatura( string $data, string $hoxe, DateTimeZone $tz, int $agora ): int {
		$data = trim( $data );
		if ( '' === $data || $data === $hoxe ) {
			return $agora;
		}
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $data, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[1] < 2000 || strcmp( $data, $hoxe ) > 0 ) {
			return 0;
		}
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $data . ' 12:00', $tz );

		return $d instanceof DateTimeImmutable ? min( $agora, $d->getTimestamp() ) : 0;
	}

	/**
	 * 1.109.0: whether a stored document name is one of ours: 32 random hex
	 * characters and an allowed extension (never a path).
	 *
	 * @param  string $nome Stored name.
	 * @return bool
	 */
	public static function nome_doc_valido( string $nome ): bool {
		return 1 === preg_match( '/^[0-9a-f]{32}\.(pdf|jpg|png)$/', $nome );
	}

	/**
	 * 1.109.0: the extension a document is stored with, from its real content
	 * type (finfo) and what WordPress found (both must agree); '' = rejected.
	 *
	 * @param  string $real    Content type read by finfo.
	 * @param  string $wp_tipo Type wp_check_filetype_and_ext() returned.
	 * @return string 'pdf', 'jpg', 'png' or ''.
	 */
	public static function tipo_documento( string $real, string $wp_tipo ): string {
		return isset( self::DOC_TIPOS[ $real ] ) && $wp_tipo === $real ? self::DOC_TIPOS[ $real ] : '';
	}

	/**
	 * 1.109.0: the download name of a shop's signed document:
	 * «acordo-<shop name in plain letters>.<ext>».
	 *
	 * @param  string $nome Shop name.
	 * @param  string $ext  Extension.
	 * @return string
	 */
	public static function nome_descarga( string $nome, string $ext ): string {
		$t = function_exists( 'remove_accents' )
			? remove_accents( $nome )
			: strtr( $nome, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', 'ä' => 'a', 'ë' => 'e', 'ï' => 'i', 'ö' => 'o', 'ü' => 'u', 'â' => 'a', 'ê' => 'e', 'î' => 'i', 'ô' => 'o', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'À' => 'A', 'È' => 'E', 'Ì' => 'I', 'Ò' => 'O', 'Ù' => 'U', 'Ä' => 'A', 'Ë' => 'E', 'Ï' => 'I', 'Ö' => 'O', 'Ü' => 'U', 'Ñ' => 'N', 'Ç' => 'C' ) );
		$t = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $t ) ), '-' );
		$t = trim( substr( $t, 0, 60 ), '-' );
		$e = in_array( $ext, self::DOC_TIPOS, true ) ? $ext : 'pdf';

		return 'acordo-' . ( '' !== $t ? $t : 'establecemento' ) . '.' . $e;
	}

	/**
	 * 1.109.0: the `.htaccess` of the private directory: denies everything
	 * (Apache 2.4 and 2.2). nginx ignores it, which is why the stored names
	 * are random and never printed.
	 *
	 * @return string
	 */
	public static function htaccess_privado(): string {
		return "# ANPA Socios: private files. Never served by the web server.\n"
			. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
			. "<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
	}

	/**
	 * 1.109.0: the directory of the signed documents,
	 * <uploads>/anpa-socios-privado/acordos (outside the media library).
	 * With `$crear` it is created with its protection files.
	 *
	 * @param  bool $crear Create it when missing.
	 * @return string Absolute path without trailing slash, '' = not available.
	 */
	private static function dir_acordos( bool $crear ): string {
		$up = wp_upload_dir( null, false );
		if ( ! is_array( $up ) || ! empty( $up['error'] ) || empty( $up['basedir'] ) ) {
			return '';
		}
		$base = untrailingslashit( wp_normalize_path( (string) $up['basedir'] ) ) . '/' . self::DIR_PRIVADO;
		$dir  = $base . '/' . self::DIR_ACORDOS;
		if ( ! $crear ) {
			return $dir;
		}
		foreach ( array( $base, $dir ) as $d ) {
			if ( ( ! is_dir( $d ) && ! wp_mkdir_p( $d ) ) || ! self::protexer_dir( $d ) ) {
				return '';
			}
		}

		return $dir;
	}

	/**
	 * 1.109.0: writes the `index.php` (silence) and the `.htaccess` (deny
	 * all) of a private directory.
	 *
	 * @param  string $d Directory.
	 * @return bool Whether both are there.
	 */
	private static function protexer_dir( string $d ): bool {
		$index = $d . '/index.php';
		$ht    = $d . '/.htaccess';
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- small fixed files in our own directory.
		if ( ! is_file( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
		if ( ! is_file( $ht ) || self::htaccess_privado() !== (string) file_get_contents( $ht ) ) {
			file_put_contents( $ht, self::htaccess_privado() );
		}
		// phpcs:enable

		return is_file( $index ) && is_file( $ht );
	}

	/**
	 * 1.109.0: checks an uploaded signed document and moves it into the
	 * private directory under a random name. Only PDF, JPG and PNG, at most
	 * DOC_MAX_BYTES, checked by WordPress and by the real content type. The
	 * name the browser sent is used for nothing.
	 *
	 * @param  array<string,mixed> $ficheiro One entry of $_FILES.
	 * @return string|WP_Error Stored name.
	 */
	private static function recibir_documento( array $ficheiro ) {
		$non  = new WP_Error( 'anpa_colab_doc_tipo', __( 'O documento ten que ser un PDF ou unha foto en JPG ou PNG.', 'anpa-socios' ), array( 'status' => 415 ) );
		$gran = new WP_Error( 'anpa_colab_doc_grande', __( 'O documento non pode pasar de 5 MB. Se é unha foto, fai unha de menos calidade ou escanéao en PDF.', 'anpa-socios' ), array( 'status' => 413 ) );
		$erro = (int) ( is_scalar( $ficheiro['error'] ?? null ) ? $ficheiro['error'] : UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_INI_SIZE === $erro || UPLOAD_ERR_FORM_SIZE === $erro ) {
			return $gran;
		}
		$tmp = is_scalar( $ficheiro['tmp_name'] ?? null ) ? (string) $ficheiro['tmp_name'] : '';
		if ( UPLOAD_ERR_OK !== $erro || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			return new WP_Error( 'anpa_colab_doc_non_recibido', __( 'Non se recibiu o documento. Téntao de novo.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$tam = (int) @filesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable = rejected below.
		if ( $tam <= 0 ) {
			return $non;
		}
		if ( $tam > self::DOC_MAX_BYTES ) {
			return $gran;
		}
		if ( ! class_exists( 'finfo' ) ) {
			return new WP_Error( 'anpa_colab_doc_finfo', __( 'Este servidor non pode comprobar o tipo do documento, así que non se gardou. Avisa a quen leva a web.', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$fi   = new finfo( FILEINFO_MIME_TYPE );
		$real = (string) $fi->file( $tmp );
		$ext  = isset( self::DOC_TIPOS[ $real ] ) ? self::DOC_TIPOS[ $real ] : '';
		if ( '' === $ext ) {
			return $non;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		// A fixed name with the extension of the real type: WordPress checks the content against it.
		$ft = wp_check_filetype_and_ext( $tmp, 'documento.' . $ext, array( 'pdf' => 'application/pdf', 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png' ) );
		if ( '' === self::tipo_documento( $real, (string) ( $ft['type'] ?? '' ) ) || empty( $ft['ext'] ) ) {
			return $non;
		}
		$dir = self::dir_acordos( true );
		if ( '' === $dir ) {
			return new WP_Error( 'anpa_colab_doc_dir', __( 'Non se puido gardar o documento. Téntao de novo.', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$nome = bin2hex( random_bytes( 16 ) ) . '.' . $ext;
		if ( ! @move_uploaded_file( $tmp, $dir . '/' . $nome ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- failure handled.
			return new WP_Error( 'anpa_colab_doc_dir', __( 'Non se puido gardar o documento. Téntao de novo.', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		return $nome;
	}

	// ── Contacts registry ─────────────────────────────────────────────

	/**
	 * Contacts, the most recently updated first.
	 *
	 * @param  array<string,mixed> $filtros 'estado' (a slug) and 'texto' (in name, person or email).
	 * @return array<int,array<string,mixed>>
	 */
	public static function contactos( array $filtros = array() ): array {
		global $wpdb;
		if ( ! self::esquema() ) {
			return array();
		}
		$where  = array( '1 = 1' );
		$args   = array();
		$estado = is_scalar( $filtros['estado'] ?? null ) ? (string) $filtros['estado'] : '';
		if ( '' !== $estado ) {
			if ( ! isset( ANPA_Socios_Colab::ESTADOS_CONTACTO[ $estado ] ) ) {
				return array();
			}
			$where[] = 'estado = %s';
			$args[]  = $estado;
		}
		$texto = ANPA_Socios_Colab::texto( $filtros['texto'] ?? '', 100 );
		if ( '' !== $texto ) {
			$like    = '%' . $wpdb->esc_like( $texto ) . '%';
			$where[] = '( nome LIKE %s OR persoa LIKE %s OR email LIKE %s OR nome_norm LIKE %s )';
			array_push( $args, $like, $like, $like, '%' . $wpdb->esc_like( ANPA_Socios_Colab::normalizar_nome( $texto ) ) . '%' );
		}
		$args[] = 1000;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table, placeholders only.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::contactos() . ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY actualizado_ts DESC, id DESC LIMIT %d', $args ), ARRAY_A );

		return self::con_comercio_activo( array_map( array( __CLASS__, 'fila_contacto' ), is_array( $rows ) ? $rows : array() ) );
	}

	/**
	 * 1.134.0: how many contacts are in each state (one GROUP BY query), for
	 * the «Inicio» summary. Only states of ESTADOS_CONTACTO are returned, in
	 * that order and ALL of them (a state with no contact is 0), so the
	 * caller never has to guess which are missing. A row with an unknown
	 * state is not counted.
	 *
	 * @return array<string,int> State slug => contacts.
	 */
	public static function contar_por_estado(): array {
		global $wpdb;
		$out = array_fill_keys( array_keys( ANPA_Socios_Colab::ESTADOS_CONTACTO ), 0 );
		if ( ! self::esquema() ) {
			return $out;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table, no input.
		$rows = $wpdb->get_results( 'SELECT estado, COUNT(*) AS n FROM ' . ANPA_Socios_Colab_DB::contactos() . ' GROUP BY estado', ARRAY_A );
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$estado = (string) ( $r['estado'] ?? '' );
			if ( isset( $out[ $estado ] ) ) {
				$out[ $estado ] = (int) $r['n'];
			}
		}

		return $out;
	}

	/**
	 * 1.117.0: adds `comercio_activo` (whether the linked shop is in the
	 * network) to contact rows, with one query for all of them.
	 *
	 * @param  array<int,array<string,mixed>> $rows Contact rows (fila_contacto()).
	 * @return array<int,array<string,mixed>>
	 */
	private static function con_comercio_activo( array $rows ): array {
		global $wpdb;
		$ids = array();
		foreach ( $rows as $r ) {
			if ( (int) $r['comercio_id'] > 0 ) {
				$ids[ (int) $r['comercio_id'] ] = (int) $r['comercio_id'];
			}
		}
		$activos = array();
		if ( array() !== $ids ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own table; the ids are integers.
			$com = $wpdb->get_col( 'SELECT id FROM ' . ANPA_Socios_Colab_DB::comercios() . " WHERE estado = 'activo' AND id IN ( " . implode( ',', $ids ) . ' )' );
			foreach ( is_array( $com ) ? $com : array() as $id ) {
				$activos[ (int) $id ] = true;
			}
		}
		foreach ( $rows as $k => $r ) {
			$rows[ $k ]['comercio_activo'] = (int) $r['comercio_id'] > 0 && isset( $activos[ (int) $r['comercio_id'] ] );
		}

		return $rows;
	}

	/**
	 * One contact, or null.
	 *
	 * @param  int $id Contact id.
	 * @return array<string,mixed>|null
	 */
	public static function contacto( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 || ! self::esquema() ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ANPA_Socios_Colab_DB::contactos() . ' WHERE id = %d', $id ), ARRAY_A );

		return is_array( $row ) ? self::con_comercio_activo( array( self::fila_contacto( $row ) ) )[0] : null;
	}

	/**
	 * Creates or updates a contact. When no one is named as who contacted
	 * it, a contact that has been contacted keeps `$por`.
	 *
	 * @param  array<string,mixed> $datos Raw fields (ANPA_Socios_Colab::limpar_contacto()).
	 * @param  int                 $id    Contact to update (0 = new).
	 * @param  string              $por   Email of the person.
	 * @return int|WP_Error Contact id.
	 */
	public static function gardar_contacto( array $datos, int $id = 0, string $por = '' ) {
		global $wpdb;
		if ( ! self::esquema() ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$r = ANPA_Socios_Colab::limpar_contacto( $datos, wp_timezone() );
		if ( array() !== $r['erros'] ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Revisa os campos marcados.', 'anpa-socios' ), array( 'status' => 400, 'fields' => $r['erros'] ) );
		}
		$d     = $r['datos'];
		$vello = $id > 0 ? self::contacto( $id ) : null;
		if ( $id > 0 && null === $vello ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou o contacto.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		// 1.121.0: a new contact is never a second row of a shop or of a contact
		// already in the registry (same email or normalised name): nothing is stored.
		if ( null === $vello ) {
			$erro = self::erro_contacto_repetido( (string) $d['nome'], (string) $d['email'] );
			if ( null !== $erro ) {
				return $erro;
			}
		}
		$quen = array_key_exists( 'contactado_por', $d ) ? (string) $d['contactado_por'] : ( null !== $vello ? (string) $vello['contactado_por'] : '' );
		if ( '' === $quen && 'pendente' !== $d['estado'] ) {
			$quen = self::persoa( $por );
		}
		$agora = time();
		$fila  = array(
			'nome'           => (string) $d['nome'],
			'nome_norm'      => ANPA_Socios_Colab::normalizar_nome( (string) $d['nome'] ),
			'categoria'      => (string) $d['categoria'],
			'persoa'         => (string) $d['persoa'],
			'telefono'       => (string) $d['telefono'],
			'email'          => (string) $d['email'],
			'estado'         => (string) $d['estado'],
			'contactado_por' => $quen,
			'contactado_ts'  => (int) $d['contactado_ts'],
			'observacions'   => (string) $d['observacions'],
			'actualizado_ts' => $agora,
		);
		$fmt   = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d' );
		// 1.121.0: the web and the Instagram, when the form sent them (an
		// older form without them keeps the stored ones; a new contact gets '').
		// 1.123.0: and the address (street, province, concello, parish, lugar).
		foreach ( array( 'web', 'instagram', 'enderezo', 'provincia', 'concello', 'parroquia', 'lugar' ) as $k ) {
			if ( array_key_exists( $k, $d ) || null === $vello ) {
				$fila[ $k ] = (string) ( $d[ $k ] ?? '' );
				$fmt[]      = '%s';
			}
		}
		// 1.122.0: the link of the logo and the «Logo para revisar» mark, when sent.
		foreach ( array( 'logo_orixe' => '%s', 'logo_revisar' => '%d' ) as $k => $f ) {
			if ( array_key_exists( $k, $d ) || null === $vello ) {
				$fila[ $k ] = '%d' === $f ? (int) ( $d[ $k ] ?? 0 ) : (string) ( $d[ $k ] ?? '' );
				$fmt[]      = $f;
			}
		}
		if ( null !== $vello ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$ok = $wpdb->update( ANPA_Socios_Colab_DB::contactos(), $fila, array( 'id' => $id ), $fmt, array( '%d' ) );
		} else {
			$fila['creado_ts'] = $agora;
			$fmt[]             = '%d';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
			$ok = $wpdb->insert( ANPA_Socios_Colab_DB::contactos(), $fila, $fmt );
			$id = (int) $wpdb->insert_id;
		}
		if ( false === $ok || $id <= 0 ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		return $id;
	}

	/**
	 * 1.121.0: why a new contact may not be created (a shop or a contact with
	 * the same email or normalised name, see duplicados()), or null.
	 *
	 * @param  string $nome  Business name.
	 * @param  string $email Email ('' = only by name).
	 * @return WP_Error|null
	 */
	private static function erro_contacto_repetido( string $nome, string $email ): ?WP_Error {
		$dups = self::duplicados( $nome, $email );
		foreach ( array( 'comercio', 'contacto' ) as $tipo ) {
			foreach ( $dups as $x ) {
				if ( $tipo !== $x['tipo'] ) {
					continue;
				}
				return 'comercio' === $tipo
					/* translators: %s: shop name */
					? new WP_Error( 'anpa_colab_xa_comercio', sprintf( __( 'Xa é establecemento colaborador: «%s».', 'anpa-socios' ), $x['nome'] ), array( 'status' => 409, 'id' => $x['id'] ) )
					/* translators: %s: contact name */
					: new WP_Error( 'anpa_colab_xa_contacto', sprintf( __( 'Xa está en captación: «%s». Edita ese contacto en vez de crear outro.', 'anpa-socios' ), $x['nome'] ), array( 'status' => 409, 'id' => $x['id'] ) );
			}
		}

		return null;
	}

	/**
	 * 1.110.0: whether a contact is already a collaborating shop (its state,
	 * or the shop it is linked to).
	 *
	 * 1.117.0: a contact linked to a shop that left the network is not (the
	 * rows of contactos() and contacto() say whether the shop is in it, see
	 * ANPA_Socios_Colab::contacto_colaborador()).
	 *
	 * @param  array<string,mixed> $c Contact row.
	 * @return bool
	 */
	public static function contacto_colaborador( array $c ): bool {
		return ANPA_Socios_Colab::contacto_colaborador( $c );
	}

	/**
	 * 1.117.0: the contacts linked to a shop follow it (called by the
	 * service on every removal, purge and reactivation): it left → a contact
	 * marked «Colaborador» is «Contactado» (it keeps the link); it is back →
	 * every linked contact is «Colaborador».
	 *
	 * @param  int  $comercio_id Shop id.
	 * @param  bool $volve       True = the shop is back in the network.
	 * @return void
	 */
	public static function contactos_seguen_comercio( int $comercio_id, bool $volve ): void {
		global $wpdb;
		if ( $comercio_id <= 0 || ! self::esquema() ) {
			return;
		}
		$tc = ANPA_Socios_Colab_DB::contactos();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		if ( $volve ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$tc} SET estado = 'colaborador', actualizado_ts = %d WHERE comercio_id = %d AND estado <> 'colaborador'", time(), $comercio_id ) );
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$tc} SET estado = 'contactado', actualizado_ts = %d WHERE comercio_id = %d AND estado = 'colaborador'", time(), $comercio_id ) );
		}
		// phpcs:enable
	}

	/**
	 * 1.117.0, once (from the module's admin_init): the contacts that until
	 * 1.116.0 stayed «Colaborador» after their shop left the network go back
	 * to «Contactado», as a removal does since 1.117.0.
	 *
	 * @return int Contacts changed.
	 */
	public static function arranxar_contactos_baixas(): int {
		global $wpdb;
		if ( '1' === (string) get_option( self::OPTION_CONTACTOS_1117, '' ) || ! self::esquema() ) {
			return 0;
		}
		$tc = ANPA_Socios_Colab_DB::contactos();
		$tm = ANPA_Socios_Colab_DB::comercios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- own tables, no input.
		$n = $wpdb->query( "UPDATE {$tc} ct JOIN {$tm} c ON c.id = ct.comercio_id SET ct.estado = 'contactado' WHERE ct.estado = 'colaborador' AND ct.comercio_id > 0 AND c.estado = 'inactivo'" );
		if ( false === $n ) {
			return 0;
		}
		update_option( self::OPTION_CONTACTOS_1117, '1', false );

		return (int) $n;
	}

	/**
	 * 1.110.0: turns a contact of the registry into a collaborating shop
	 * («Pasar a establecemento colaborador»): the shop is created with the
	 * contact's name, category, person and phone and the login email given
	 * (the contact's own when it has one), the contact is marked
	 * «Colaborador» and linked to it, and, when asked, the shop gets the
	 * welcome email with the access to its panel. The agreement is then
	 * recorded in Establecementos (column «Acordo»), as for any shop added
	 * by hand.
	 *
	 * @param  int    $id      Contact id.
	 * @param  string $email   Login email of the shop ('' = the contact's).
	 * @param  bool   $benvida Send the welcome email.
	 * @param  string $por     Email of the person.
	 * @return int|WP_Error The new shop id.
	 */
	public static function pasar_a_colaborador( int $id, string $email, bool $benvida, string $por ) {
		global $wpdb;
		$c = self::contacto( $id );
		if ( null === $c ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou o contacto.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		if ( self::contacto_colaborador( $c ) ) {
			return new WP_Error( 'anpa_colab_xa_colaborador', __( 'Este contacto xa é establecemento colaborador.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$email = '' !== trim( $email ) ? $email : (string) ( $c['email'] ?? '' );
		$r     = ANPA_Socios_Colab::limpar_comercio(
			array(
				'nome'        => (string) ( $c['nome'] ?? '' ),
				'email'       => $email,
				'categoria'   => (string) ( $c['categoria'] ?? '' ),
				'responsable' => (string) ( $c['persoa'] ?? '' ),
				'telefono'    => (string) ( $c['telefono'] ?? '' ),
				// 1.121.0: the contact's web and Instagram go to the shop too.
				'url_web'     => (string) ( $c['web'] ?? '' ),
				'instagram'   => (string) ( $c['instagram'] ?? '' ),
				// 1.123.0: and its address.
				'enderezo'    => (string) ( $c['enderezo'] ?? '' ),
				'provincia'   => (string) ( $c['provincia'] ?? '' ),
				'concello'    => (string) ( $c['concello'] ?? '' ),
				'parroquia'   => (string) ( $c['parroquia'] ?? '' ),
				'lugar'       => (string) ( $c['lugar'] ?? '' ),
			)
		);
		if ( array() !== $r['erros'] ) {
			$msx = isset( $r['erros']['email'] )
				? __( 'Para crear o establecemento fai falta un correo válido: é o que usará para entrar no seu panel.', 'anpa-socios' )
				: implode( ' ', array_map( 'strval', $r['erros'] ) );
			return new WP_Error( 'anpa_colab_datos_invalidos', $msx, array( 'status' => 400 ) );
		}
		// 1.117.0: a shop with that email that left by itself or by its end date
		// comes back (the same row, never a second one); one the junta removed
		// is only brought back by the junta, by hand.
		list( $volta, $vello ) = self::volta( (string) $r['datos']['email'] );
		if ( 'xunta' === $volta ) {
			return self::erro_baixa_xunta( __( 'Non se creou o establecemento', 'anpa-socios' ) );
		}
		// 1.121.0: a shop in the network with that email: nothing is stored.
		if ( 'activo' === $volta ) {
			return new WP_Error( 'anpa_colab_pasar', sprintf( /* translators: %s: shop name */ __( 'Non se creou o establecemento: xa hai un establecemento colaborador con ese correo («%s»). Revisa ese establecemento en Establecementos ou usa outro correo.', 'anpa-socios' ), self::nome_comercio( $vello ) ), array( 'status' => 409 ) );
		}
		if ( 'volver' === $volta && ! ANPA_Socios_Colab_Service::reactivar_comercio( $vello, $por, false ) ) {
			return new WP_Error( 'anpa_colab_pasar', __( 'Non se puido reactivar o establecemento. Recarga a páxina e téntao de novo.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$comercio = 'volver' === $volta ? ANPA_Socios_Colab_Service::gardar_comercio( $r['datos'], $vello ) : ANPA_Socios_Colab_Service::gardar_comercio( $r['datos'] );
		if ( is_wp_error( $comercio ) ) {
			$msx = 'anpa_colab_email_dup' === $comercio->get_error_code()
				? __( 'Non se creou o establecemento: xa hai outro comercio con ese correo. Revisa ese comercio en Establecementos ou usa outro correo.', 'anpa-socios' )
				: $comercio->get_error_message();
			return new WP_Error( 'anpa_colab_pasar', $msx, array( 'status' => 409 ) );
		}
		$comercio = (int) $comercio;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- own tables.
		$cambios = array(
			'responsable'    => (string) ( $r['datos']['responsable'] ?? '' ),
			'telefono'       => (string) ( $r['datos']['telefono'] ?? '' ),
			'actualizado_en' => current_time( 'mysql' ),
		);
		// 1.121.0: the contact's web and Instagram, when it has them (a shop
		// that comes back keeps its own otherwise).
		foreach ( array( 'url_web', 'instagram' ) as $k ) {
			if ( '' !== (string) ( $r['datos'][ $k ] ?? '' ) ) {
				$cambios[ $k ] = (string) $r['datos'][ $k ];
			}
		}
		// 1.123.0: the address, only the parts the shop does not have (a shop that comes back keeps its own).
		$cambios = array_merge( $cambios, self::enderezo_para_comercio( (array) $r['datos'], (array) ANPA_Socios_Colab_Service::comercio( $comercio ) ) );
		$wpdb->update( ANPA_Socios_Colab_DB::comercios(), $cambios, array( 'id' => $comercio ), array_fill( 0, count( $cambios ), '%s' ), array( '%d' ) );
		$wpdb->update(
			ANPA_Socios_Colab_DB::contactos(),
			array(
				'estado'         => 'colaborador',
				'comercio_id'    => $comercio,
				'email'          => '' !== (string) ( $c['email'] ?? '' ) ? (string) $c['email'] : (string) $r['datos']['email'],
				'actualizado_ts' => time(),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s', '%d' ),
			array( '%d' )
		);
		// phpcs:enable
		self::logo_do_contacto_a_comercio( $c, $comercio );
		if ( 'volver' !== $volta ) {
			// A shop that came back was audited as «reactivated».
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'comercio_colab', (string) $comercio, 'create' );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $por ), 'admin', 'contacto_colab', (string) $id, 'contacto_colaborador' );
		if ( $benvida ) {
			self::avisar_benvida(
				array(
					'nome'    => (string) $r['datos']['nome'],
					'email'   => (string) $r['datos']['email'],
					'vantaxe' => '',
				)
			);
		}

		return $comercio;
	}

	/**
	 * Deletes a contact.
	 *
	 * @param  int $id Contact id.
	 * @return bool
	 */
	public static function borrar_contacto( int $id ): bool {
		global $wpdb;
		if ( $id <= 0 || ! self::esquema() ) {
			return false;
		}
		$c = self::contacto( $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$n = $wpdb->delete( ANPA_Socios_Colab_DB::contactos(), array( 'id' => $id ), array( '%d' ) );
		if ( (int) $n > 0 ) {
			// 1.122.0: its logo goes too, unless a shop uses it now.
			self::descartar_logos( array( (int) ( $c['logo_id'] ?? 0 ) ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::solicitudes() . ' SET contacto_id = 0 WHERE contacto_id = %d', $id ) );
		}

		return (int) $n > 0;
	}

	/**
	 * Contacts, applications (verified) and shops with the same email or the
	 * same normalised name.
	 *
	 * @param  string $nome             Business name.
	 * @param  string $email            Email ('' = only by name).
	 * @param  int    $excluir_contacto Contact being edited (left out).
	 * @return array<int,array{tipo:string,id:int,nome:string,estado:string}>
	 */
	public static function duplicados( string $nome, string $email, int $excluir_contacto = 0 ): array {
		global $wpdb;
		$norm  = ANPA_Socios_Colab::normalizar_nome( $nome );
		$email = strtolower( ANPA_Socios_Colab::texto( $email, 190 ) );
		if ( ( '' === $norm && '' === $email ) || ! self::esquema() ) {
			return array();
		}
		$igual = static function ( array $r ) use ( $norm, $email ): bool {
			return ( '' !== $email && strtolower( trim( (string) $r['email'] ) ) === $email )
				|| ( '' !== $norm && ANPA_Socios_Colab::normalizar_nome( (string) $r['nome'] ) === $norm );
		};
		$out = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$contactos = $wpdb->get_results( $wpdb->prepare( 'SELECT id, nome, email, estado FROM ' . ANPA_Socios_Colab_DB::contactos() . " WHERE id <> %d AND ( ( nome_norm = %s AND nome_norm <> '' ) OR ( email = %s AND email <> '' ) ) ORDER BY id DESC LIMIT 20", $excluir_contacto, $norm, $email ), ARRAY_A );
		$solicit   = $wpdb->get_results( $wpdb->prepare( 'SELECT id, nome, email, estado FROM ' . ANPA_Socios_Colab_DB::solicitudes() . ' WHERE estado <> %s ORDER BY id DESC LIMIT 500', 'sen_verificar' ), ARRAY_A );
		$comercios = $wpdb->get_results( 'SELECT id, nome, email, estado FROM ' . ANPA_Socios_Colab_DB::comercios() . ' ORDER BY id DESC LIMIT 1000', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input.
		// phpcs:enable
		foreach ( array( 'contacto' => $contactos, 'solicitude' => $solicit, 'comercio' => $comercios ) as $tipo => $rows ) {
			foreach ( is_array( $rows ) ? $rows : array() as $r ) {
				if ( $igual( $r ) ) {
					$out[] = array(
						'tipo'   => $tipo,
						'id'     => (int) $r['id'],
						'nome'   => (string) $r['nome'],
						'estado' => (string) $r['estado'],
					);
				}
			}
		}

		return $out;
	}

	/**
	 * Hourly: removes the unverified applications older than
	 * HORAS_SEN_VERIFICAR and the rejected ones decided more than
	 * DIAS_REXEITADAS days ago.
	 *
	 * @return void
	 */
	public static function limpar_caducados(): void {
		global $wpdb;
		if ( ! self::esquema() ) {
			return;
		}
		$agora = time();
		$t     = ANPA_Socios_Colab_DB::solicitudes();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		// 1.122.0: the logos of the applications that go are deleted with them.
		$a = $agora - self::HORAS_SEN_VERIFICAR * HOUR_IN_SECONDS;
		$b = $agora - self::DIAS_REXEITADAS * DAY_IN_SECONDS;
		self::descartar_logos( (array) $wpdb->get_col( $wpdb->prepare( "SELECT logo_id FROM {$t} WHERE ( estado = 'sen_verificar' AND creado_ts < %d ) OR ( estado = 'rexeitada' AND resolta_ts > 0 AND resolta_ts < %d )", $a, $b ) ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE estado = 'sen_verificar' AND creado_ts < %d", $a ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE estado = 'rexeitada' AND resolta_ts > 0 AND resolta_ts < %d", $b ) );
		// phpcs:enable
	}

	// ── Logos (1.122.0) ───────────────────────────────────────────────

	/** Seconds one request spends downloading logos (a download in progress is finished). */
	const LOGOS_SEGUNDOS = 20;

	/**
	 * Deletes the images of contacts or applications that go (an approved
	 * one, which a shop uses now, is never deleted).
	 *
	 * @param  array<int,mixed> $ids Attachment ids (0 and repeated ones are skipped).
	 * @return void
	 */
	private static function descartar_logos( array $ids ): void {
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( $id > 0 ) {
				ANPA_Socios_Colab_Service::descartar_imaxe( $id );
			}
		}
	}

	/**
	 * 1.123.0: the parts of an address (street, lugar, parish, concello,
	 * province) that go from a contact or an application to a shop: only the
	 * ones the origin has and the shop does not (never over what the shop has).
	 *
	 * @param  array<string,mixed> $orixe    Contact, application or clean data.
	 * @param  array<string,mixed> $comercio Shop row (a missing column counts as empty).
	 * @return array<string,string> Column => value to write.
	 */
	public static function enderezo_para_comercio( array $orixe, array $comercio ): array {
		$out = array();
		foreach ( array( 'enderezo', 'lugar', 'parroquia', 'concello', 'provincia' ) as $k ) {
			$v = trim( (string) ( $orixe[ $k ] ?? '' ) );
			if ( '' !== $v && '' === trim( (string) ( $comercio[ $k ] ?? '' ) ) ) {
				$out[ $k ] = $v;
			}
		}

		return $out;
	}

	/**
	 * The logo of a contact becomes its shop's when the shop has none. A
	 * contact whose link is still pending tries one download now (it keeps
	 * the logo it had if that fails).
	 *
	 * @param  array<string,mixed> $c        Contact row.
	 * @param  int                 $comercio Shop id.
	 * @return void
	 */
	private static function logo_do_contacto_a_comercio( array $c, int $comercio ): void {
		$logo = (int) ( $c['logo_id'] ?? 0 );
		if ( self::logo_pendente( $c ) ) {
			$feito = self::gardar_logo_contacto( (int) $c['id'], array(), (string) $c['logo_orixe'], false );
			if ( true === $feito ) {
				$ct   = self::contacto( (int) $c['id'] );
				$logo = null !== $ct ? (int) $ct['logo_id'] : $logo;
			}
		}
		if ( $logo > 0 ) {
			ANPA_Socios_Colab_Service::logo_para_comercio( $comercio, $logo );
		}
	}

	/**
	 * 1.122.0: whether a contact's logo link is still to download: it has a
	 * link (`logo_orixe`) and either no logo, or a logo that came from a
	 * different source (the attachment meta `_anpa_colab_orixe`; an uploaded
	 * file has none). A contact keeps its old logo until the new one is
	 * downloaded. The source lives on the attachment, so the rule is checked
	 * here rather than in SQL.
	 *
	 * @param  array<string,mixed> $c Contact row (`logo_id`, `logo_orixe`).
	 * @return bool
	 */
	public static function logo_pendente( array $c ): bool {
		$orixe = trim( (string) ( $c['logo_orixe'] ?? '' ) );
		if ( '' === $orixe ) {
			return false;
		}
		$logo = (int) ( $c['logo_id'] ?? 0 );

		return $logo <= 0 || (string) get_post_meta( $logo, ANPA_Socios_Colab_Service::META_ORIXE, true ) !== $orixe;
	}

	/**
	 * The contacts with a pending logo link (logo_pendente()). One query for
	 * the contacts that have a link and one for the meta of their logos.
	 *
	 * @return array<int,array<string,mixed>> Contact rows (id, logo_id, logo_orixe), by id.
	 */
	private static function logos_pendentes(): array {
		global $wpdb;
		if ( ! self::esquema() ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$rows = $wpdb->get_results( 'SELECT id, logo_id, logo_orixe FROM ' . ANPA_Socios_Colab_DB::contactos() . " WHERE logo_orixe <> '' ORDER BY id ASC", ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		$logo = array_filter( array_map( static fn( $r ) => (int) ( $r['logo_id'] ?? 0 ), $rows ) );
		if ( array() !== $logo && function_exists( 'update_postmeta_cache' ) ) {
			update_postmeta_cache( array_values( $logo ) );
		}
		$out = array();
		foreach ( $rows as $r ) {
			if ( self::logo_pendente( $r ) ) {
				$out[ (int) $r['id'] ] = $r;
			}
		}

		return $out;
	}

	/**
	 * The logo of a contact from the junta's form or the import: a new file,
	 * a link (downloaded once, unless the stored logo already came from it)
	 * or none (`$quitar`). The contact is already saved: a failure leaves it
	 * as it is (it keeps the logo it had), with the link kept in
	 * `logo_orixe`, which makes it pending (logo_pendente()) to try again.
	 * The old image is deleted only when a new one replaces it or it is
	 * removed (never one a shop uses). Whenever a new logo is stored,
	 * «Logo para revisar» follows whether it is doubtful, so a good logo
	 * clears the mark.
	 *
	 * @param  int                 $id       Contact id.
	 * @param  array<string,mixed> $ficheiro The uploaded file (array() = none).
	 * @param  string              $url      The link as typed ('' = none).
	 * @param  bool                $quitar   Remove the logo.
	 * @return true|WP_Error
	 */
	public static function gardar_logo_contacto( int $id, array $ficheiro, string $url, bool $quitar ) {
		global $wpdb;
		$c = self::contacto( $id );
		if ( null === $c ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou o contacto.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$vello  = (int) $c['logo_id'];
		$url    = trim( $url );
		$cambio = array();
		$novo   = 0;
		if ( $quitar ) {
			$cambio = array( 'logo_id' => 0, 'logo_orixe' => '', 'logo_revisar' => 0 );
		} elseif ( ANPA_Socios_Colab_Service::ficheiro_escollido_imaxe( $ficheiro ) ) {
			$att = ANPA_Socios_Colab_Service::recibir_imaxe( 0, $ficheiro, (string) $c['nome'], '', false );
			if ( is_wp_error( $att ) ) {
				return $att;
			}
			$novo   = (int) $att;
			$cambio = array( 'logo_id' => $novo, 'logo_orixe' => '' );
		} elseif ( '' !== $url && self::logo_pendente( array( 'logo_id' => $vello, 'logo_orixe' => $url ) ) ) {
			$att = ANPA_Socios_Colab_Service::imaxe_dende_url( $url, (string) $c['nome'], '' );
			if ( is_wp_error( $att ) ) {
				// The link stays (the contact is pending) and keeps what it had.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
				$wpdb->update( ANPA_Socios_Colab_DB::contactos(), array( 'logo_orixe' => $url ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
				return $att;
			}
			$novo   = (int) $att;
			$cambio = array( 'logo_id' => $novo, 'logo_orixe' => $url );
		} else {
			return true;
		}
		if ( $novo > 0 ) {
			$cambio['logo_revisar'] = ANPA_Socios_Colab_Service::imaxe_dubidosa( $novo ) ? 1 : 0;
		}
		$cambio['actualizado_ts'] = time();
		$formatos = array();
		foreach ( $cambio as $v ) {
			$formatos[] = is_int( $v ) ? '%d' : '%s';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$ok = $wpdb->update( ANPA_Socios_Colab_DB::contactos(), $cambio, array( 'id' => $id ), $formatos, array( '%d' ) );
		if ( false === $ok ) {
			ANPA_Socios_Colab_Service::descartar_imaxe( $novo );
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		if ( $vello > 0 && $vello !== $novo ) {
			ANPA_Socios_Colab_Service::descartar_imaxe( $vello );
		}

		return true;
	}

	/**
	 * Contacts whose logo link is still to download (logo_pendente()),
	 * including the ones blocked for six hours after a failure.
	 *
	 * @return int
	 */
	public static function contar_logos_pendentes(): int {
		return count( self::logos_pendentes() );
	}

	/**
	 * Downloads the logos that are still pending (logo_pendente()) until
	 * `$segundos` have passed (a download in progress is finished, so a
	 * request lasts that long plus one download). A contact whose link
	 * failed is not tried again for six hours, so a broken link does not eat
	 * the budget every time; it keeps the logo it had.
	 *
	 * @param  int $segundos Time budget.
	 * @return array{feitos:int,fallados:int,restantes:int,bloqueados:int} Done, failed now, still pending, and pending but blocked by an earlier failure (the ones that failed now included).
	 */
	public static function descargar_logos_pendentes( int $segundos = self::LOGOS_SEGUNDOS ): array {
		$feitos   = 0;
		$fallados = 0;
		$fin      = microtime( true ) + max( 1, $segundos );
		foreach ( self::logos_pendentes() as $id => $c ) {
			if ( microtime( true ) >= $fin ) {
				break;
			}
			if ( false !== get_transient( 'anpa_colab_logo_fallo_' . $id ) ) {
				continue;
			}
			$r = self::gardar_logo_contacto( $id, array(), (string) $c['logo_orixe'], false );
			if ( is_wp_error( $r ) ) {
				// 1.132.0: the failure is recorded under the shared lock; without it the step still runs (a failure is never lost).
				$marca = static function () use ( $id ): bool {
					return set_transient( 'anpa_colab_logo_fallo_' . $id, 1, 6 * HOUR_IN_SECONDS );
				};
				ANPA_Socios_Rate_Limiter::baixo_bloqueo( 'anpa_colab_logo_fallo_' . $id, $marca, $marca );
				++$fallados;
			} else {
				++$feitos;
			}
		}
		$resto      = self::logos_pendentes();
		$bloqueados = 0;
		foreach ( array_keys( $resto ) as $id ) {
			if ( false !== get_transient( 'anpa_colab_logo_fallo_' . $id ) ) {
				++$bloqueados;
			}
		}

		return array( 'feitos' => $feitos, 'fallados' => $fallados, 'restantes' => count( $resto ), 'bloqueados' => $bloqueados );
	}

	// ── Helpers ───────────────────────────────────────────────────────

	/**
	 * Whether the module's tables are at this version (nothing is queried
	 * before an update has created them).
	 *
	 * @return bool
	 */
	private static function esquema(): bool {
		return ANPA_Socios_Colab_DB::DB_VERSION === (string) get_option( ANPA_Socios_Colab_DB::VERSION_OPTION, '' );
	}

	/**
	 * Secret of this file (never stored, never sent).
	 *
	 * @param  string $para What it signs.
	 * @return string
	 */
	private static function segredo( string $para ): string {
		return wp_salt( 'auth' ) . '|anpa_colab_adhesion_' . $para;
	}

	/**
	 * A valid bcrypt hash of nothing anyone knows, so a missing application
	 * costs the same as a wrong code.
	 *
	 * @return string
	 */
	private static function hash_baleiro(): string {
		static $h = null;
		if ( null === $h ) {
			$h = ANPA_Socios_Codigo_Generator::hash_code( bin2hex( random_bytes( 8 ) ) );
		}

		return $h;
	}

	/**
	 * @param  string $por Email or name of a person.
	 * @return string What is stored as «who».
	 */
	private static function persoa( string $por ): string {
		return ANPA_Socios_Colab::texto( strtolower( $por ), 190 );
	}

	/**
	 * «Responsable (cargo)», as the acceptance is recorded on the shop.
	 *
	 * @param  string $responsable Contact person.
	 * @param  string $cargo       Role ('' = none).
	 * @return string
	 */
	private static function texto_persoa( string $responsable, string $cargo ): string {
		$t = '' !== trim( $cargo ) ? $responsable . ' (' . $cargo . ')' : $responsable;

		return ANPA_Socios_Colab::texto( $t, 120 );
	}

	/**
	 * @param  array<string,mixed> $r Agreement row.
	 * @return array{version:int,texto:string,hash:string,creado_ts:int,creado_por:string}
	 */
	private static function fila_acordo( array $r ): array {
		return array(
			'version'    => (int) $r['version'],
			'texto'      => (string) $r['texto'],
			'hash'       => (string) $r['hash'],
			'creado_ts'  => (int) $r['creado_ts'],
			'creado_por' => (string) $r['creado_por'],
		);
	}

	/**
	 * @param  array<string,mixed> $r Application row (COLUMNAS).
	 * @return array<string,mixed>
	 */
	private static function fila_solicitude( array $r ): array {
		foreach ( array( 'id', 'acordo_version', 'aceptado_ts', 'resolta_ts', 'comercio_id', 'contacto_id', 'logo_id', 'creado_ts', 'actualizado_ts' ) as $k ) {
			$r[ $k ] = (int) ( $r[ $k ] ?? 0 );
		}
		foreach ( array( 'estado', 'nome', 'categoria', 'responsable', 'cargo', 'email', 'telefono', 'enderezo', 'provincia', 'concello', 'parroquia', 'lugar', 'url_web', 'instagram', 'descricion', 'vantaxe', 'colabora_ata', 'acordo_hash', 'motivo', 'resolta_por' ) as $k ) {
			$r[ $k ] = (string) ( $r[ $k ] ?? '' );
		}
		unset( $r['token_digest'], $r['codigo_hash'], $r['codigo_expira_ts'], $r['intentos'], $r['disp'] );

		return $r;
	}

	/**
	 * @param  array<string,mixed> $r Contact row.
	 * @return array<string,mixed>
	 */
	private static function fila_contacto( array $r ): array {
		foreach ( array( 'id', 'contactado_ts', 'solicitude_id', 'comercio_id', 'logo_id', 'logo_revisar', 'creado_ts', 'actualizado_ts' ) as $k ) {
			$r[ $k ] = (int) ( $r[ $k ] ?? 0 );
		}
		foreach ( array( 'nome', 'nome_norm', 'categoria', 'persoa', 'telefono', 'email', 'enderezo', 'provincia', 'concello', 'parroquia', 'lugar', 'web', 'instagram', 'logo_orixe', 'estado', 'contactado_por', 'observacions' ) as $k ) {
			$r[ $k ] = (string) ( $r[ $k ] ?? '' );
		}

		return $r;
	}

	/**
	 * 1.117.0: whether a login email already belongs to a shop and what to
	 * do about it (ANPA_Socios_Colab::volta_comercio()).
	 *
	 * @param  string $email Login email.
	 * @return array{0:string,1:int} 'nova', 'volver', 'xunta' or 'activo', and the shop id (0 = none).
	 */
	private static function volta( string $email ): array {
		$c = ANPA_Socios_Colab_Service::comercio_por_email( $email );

		return array( ANPA_Socios_Colab::volta_comercio( $c ), is_array( $c ) ? (int) $c['id'] : 0 );
	}

	/**
	 * 1.121.0: the name of a shop for an error message ('' = not found).
	 *
	 * @param  int $id Shop id.
	 * @return string
	 */
	private static function nome_comercio( int $id ): string {
		$c = $id > 0 ? ANPA_Socios_Colab_Service::comercio( $id ) : null;

		return is_array( $c ) ? (string) $c['nome'] : '';
	}

	/**
	 * 1.117.0: the error the junta sees when the email is of a shop it removed.
	 *
	 * @param  string $que What did not happen («Non se aprobou a solicitude»…).
	 * @return WP_Error
	 */
	private static function erro_baixa_xunta( string $que ): WP_Error {
		/* translators: %s: what did not happen, e.g. «Non se aprobou a solicitude» */
		return new WP_Error( 'anpa_colab_baixa_xunta', sprintf( __( '%s: ese correo é dun establecemento que a xunta deu de baixa. Se queredes que volva á Rede, reactivádeo vós en Establecementos («Reactivar»).', 'anpa-socios' ), $que ), array( 'status' => 409 ) );
	}

	/**
	 * Links a just verified application to the contact with the same email
	 * (the contact becomes «Solicitou a alta»). Never by name alone.
	 *
	 * @param  array<string,mixed> $s Application.
	 * @return int Contact id (0 = none).
	 */
	private static function vincular_contacto( array $s ): int {
		global $wpdb;
		// Only by the confirmed address: a name is something anyone can type in
		// the public form, and it must not relabel the junta's notes about
		// another business. Same names are left to the duplicates warning.
		$email = strtolower( (string) $s['email'] );
		if ( '' === $email ) {
			return 0;
		}
		$tc    = ANPA_Socios_Colab_DB::contactos();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tc} WHERE estado <> 'colaborador' AND email = %s ORDER BY actualizado_ts DESC LIMIT 1", $email ) );
		if ( $id <= 0 ) {
			return 0;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables.
		$wpdb->query( $wpdb->prepare( "UPDATE {$tc} SET estado = 'solicitou', solicitude_id = %d, actualizado_ts = %d WHERE id = %d", (int) $s['id'], time(), $id ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::solicitudes() . ' SET contacto_id = %d WHERE id = %d', $id, (int) $s['id'] ) );
		// phpcs:enable

		return $id;
	}

	// ── Emails ────────────────────────────────────────────────────────

	/**
	 * The code that confirms the applicant's address.
	 *
	 * @param  string $email  Applicant.
	 * @param  string $codigo Six digits.
	 * @return void
	 */
	private static function enviar_codigo( string $email, string $codigo ): void {
		$html = '<h2>' . esc_html__( 'Confirma o teu correo', 'anpa-socios' ) . '</h2>'
			. '<p>' . esc_html__( 'Recibimos a túa solicitude para ser establecemento colaborador. Para enviala á xunta directiva, escribe este código no formulario:', 'anpa-socios' ) . '</p>'
			. '<p style="font-size:28px;font-weight:700;letter-spacing:6px;">' . esc_html( $codigo ) . '</p>'
			/* translators: %d: minutes */
			. '<p>' . esc_html( sprintf( __( 'O código vale durante %d minutos. Se non fuches ti, ignora este correo: sen o código non se envía nada.', 'anpa-socios' ), self::CODIGO_MINUTOS ) ) . '</p>';
		/* translators: %s: association name */
		ANPA_Socios_Email::enviar_simple( $email, sprintf( __( 'Código para confirmar a túa solicitude — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html );
	}

	/**
	 * The address is already an active shop: a short notice with the way into
	 * its panel (nothing else is stored or sent).
	 *
	 * @param  string $email Shop address.
	 * @return void
	 */
	private static function avisar_xa_colaborador( string $email ): void {
		// 1.114.0 (paso 3): template colab_xa_colaborador (same text as before by default).
		ANPA_Socios_Colab_Plantillas::enviar( $email, ANPA_Socios_Colab_Plantillas::xa_colaborador( ANPA_Socios_Colab_Page::url_acceso() ) );
	}

	/**
	 * Tells the junta a verified application is waiting. Only the business name.
	 *
	 * @param  string $nome Business name.
	 * @return void
	 */
	private static function avisar_xunta_solicitude( string $nome ): void {
		$html = '<h2>' . esc_html__( 'Nova solicitude de establecemento colaborador', 'anpa-socios' ) . '</h2>'
			/* translators: %s: business name */
			. '<p>' . esc_html( sprintf( __( '%s solicitou ser establecemento colaborador e confirmou o seu correo. Non se creará ningún establecemento ata que alguén da xunta aprobe a solicitude.', 'anpa-socios' ), $nome ) ) . '</p>'
			. '<p><a href="' . esc_url( ANPA_Socios_Colab_Service::admin_url() ) . '">' . esc_html__( 'Revisar as solicitudes', 'anpa-socios' ) . '</a></p>';
		/* translators: %s: association name */
		ANPA_Socios_Colab_Service::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_SOLICITUDE, sprintf( __( 'Nova solicitude de colaborador — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html, __( 'Nova solicitude dun establecemento para colaborar', 'anpa-socios' ), __( 'Hai unha solicitude nova para revisar en Captación.', 'anpa-socios' ), 'captacion' );
	}

	/**
	 * 1.117.0: tells the junta the public form took too many applications in
	 * a row (the site-wide cap) and is paused, and how to close it. Sent once
	 * per period by the caller; no names or addresses.
	 *
	 * @param  string $periodo 'hora' or 'dia'.
	 * @return void
	 */
	public static function avisar_xunta_tope( string $periodo ): void {
		$dia   = 'dia' === $periodo;
		$pausa = $dia
			/* translators: %d: applications per day */
			? sprintf( __( 'O formulario «Quero colaborar» recibiu %d solicitudes nas últimas 24 horas, moitas máis das habituais. Para evitar abusos (por exemplo, que alguén o use para enviar códigos a correos alleos), deixou de admitir solicitudes novas ata que pasen 24 horas: quen o envíe agora ve a resposta de sempre, pero non se garda nada nin se envía ningún correo.', 'anpa-socios' ), ANPA_Socios_Colab::ADHESION_GLOBAL_DIA )
			/* translators: %d: applications per hour */
			: sprintf( __( 'O formulario «Quero colaborar» recibiu %d solicitudes na última hora, moitas máis das habituais. Para evitar abusos (por exemplo, que alguén o use para enviar códigos a correos alleos), deixou de admitir solicitudes novas ata a hora seguinte: quen o envíe agora ve a resposta de sempre, pero non se garda nada nin se envía ningún correo.', 'anpa-socios' ), ANPA_Socios_Colab::ADHESION_GLOBAL_HORA );
		$html  = '<h2>' . esc_html__( 'Moitas solicitudes seguidas en «Quero colaborar»', 'anpa-socios' ) . '</h2>'
			. '<p>' . esc_html( $pausa ) . '</p>'
			. '<p>' . esc_html__( 'Se parece spam, pecha o formulario en Colaboradores → Axustes → «Admitir solicitudes pola web» e revisa as solicitudes de Captación. Cando se calme, pódese abrir de novo.', 'anpa-socios' ) . '</p>'
			. '<p><a href="' . esc_url( add_query_arg( 'vista', 'axustes', ANPA_Socios_Colab_Service::admin_url() ) . '#colab-acordo' ) . '">' . esc_html__( 'Abrir os axustes', 'anpa-socios' ) . '</a></p>';
		/* translators: %s: association name */
		ANPA_Socios_Colab_Service::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_SOLICITUDE, sprintf( __( 'Formulario «Quero colaborar» en pausa — %s', 'anpa-socios' ), ANPA_Socios_Config::association_name() ), $html, __( 'Moitas solicitudes seguidas en «Quero colaborar»', 'anpa-socios' ), $dia ? __( 'O formulario quedou en pausa 24 horas. Se é spam, pechádeo en Axustes → «Admitir solicitudes pola web».', 'anpa-socios' ) : __( 'O formulario quedou en pausa ata a hora seguinte. Se é spam, pechádeo en Axustes → «Admitir solicitudes pola web».', 'anpa-socios' ), 'axustes' );
	}

	/**
	 * Tells the applicant the junta received the application.
	 *
	 * @param  array<string,mixed> $s Application.
	 * @return void
	 */
	private static function avisar_solicitante_recibida( array $s ): void {
		// 1.114.0 (paso 3): template colab_solicitude_recibida.
		// 1.119.0: with the agreement it accepted attached as a PDF; the
		// temporary file is deleted after the sending, whatever happens, and
		// without a PDF the email goes anyway.
		$pdf = '';
		try {
			$pdf = self::pdf_acordo_solicitude( $s );
		} catch ( \Throwable $e ) {
			$pdf = '';
		}
		ANPA_Socios_Acordo_Pdf::con_adxunto(
			$pdf,
			static function ( array $adxuntos ) use ( $s ) {
				return ANPA_Socios_Colab_Plantillas::enviar( (string) $s['email'], ANPA_Socios_Colab_Plantillas::solicitude_recibida( $s ), array(), '', $adxuntos );
			}
		);
	}

	/**
	 * 1.119.0: the PDF of the agreement an application accepted (the text of
	 * its version, only when its hash still matches) with who accepted it,
	 * when and for which shop; '' when it cannot be made.
	 *
	 * @param  array<string,mixed> $s Application.
	 * @return string PDF bytes or ''.
	 */
	public static function pdf_acordo_solicitude( array $s ): string {
		$a = self::acordo_version( (int) ( $s['acordo_version'] ?? 0 ) );
		if ( null === $a || ! hash_equals( $a['hash'], (string) ( $s['acordo_hash'] ?? '' ) ) ) {
			return '';
		}
		$ts   = (int) ( $s['aceptado_ts'] ?? 0 );
		$data = $ts > 0 ? ( function_exists( 'wp_date' ) ? (string) wp_date( 'd/m/Y', $ts ) : gmdate( 'd/m/Y', $ts ) ) : '';

		return ANPA_Socios_Acordo_Pdf::xerar(
			$a['texto'],
			ANPA_Socios_Acordo_Pdf::frase_aceptacion( $data, self::texto_persoa( (string) ( $s['responsable'] ?? '' ), (string) ( $s['cargo'] ?? '' ) ), (string) ( $s['nome'] ?? '' ) )
		);
	}

	/**
	 * Tells the applicant it was rejected, or what to correct.
	 *
	 * @param  array<string,mixed> $s           Application.
	 * @param  bool                $correccions Corrections asked (false = rejected).
	 * @param  string              $motivo      Reason.
	 * @return void
	 */
	private static function avisar_resolucion( array $s, bool $correccions, string $motivo ): void {
		// 1.114.0 (paso 3): templates colab_solicitude_correccions, _rexeitada and
		// _rexeitada_mensaxe (the junta's message, as written, is the whole body).
		ANPA_Socios_Colab_Plantillas::enviar( (string) $s['email'], ANPA_Socios_Colab_Plantillas::resolucion_solicitude( $correccions, $motivo ) );
	}

	/**
	 * Welcome email of an approved shop: how to enter its panel, that its
	 * first step is to create its advantage there, how the card check works
	 * and that the till QR is private.
	 *
	 * @param  array<string,mixed> $s Application.
	 * @return void
	 */
	public static function avisar_benvida( array $s ): bool {
		// 1.114.0 (paso 3): templates colab_benvida (application approved) and
		// colab_benvida_xunta (added by the junta).
		// 1.119.0: public (also the direct «Engadir comercio»); says whether it went.
		$ok             = ANPA_Socios_Colab_Plantillas::enviar( (string) $s['email'], ANPA_Socios_Colab_Plantillas::benvida( $s, ANPA_Socios_Colab_Page::url_acceso() ) );
		self::$benvida = $ok;
		return $ok;
	}

	/**
	 * 1.119.0: whether the last welcome email of this request went out
	 * (null = none was tried), for the notice after approving or creating.
	 *
	 * @var bool|null
	 */
	private static $benvida = null;

	/**
	 * 1.119.0: the result of the last welcome email of this request.
	 *
	 * @return bool|null True sent, false failed, null not tried.
	 */
	public static function ultima_benvida(): ?bool {
		return self::$benvida;
	}
}
