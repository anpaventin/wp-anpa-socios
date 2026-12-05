<?php
/**
 * REST endpoints for the ANPA Socios personal area.
 *
 * @since  1.1.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles the passwordless member-area REST surface.
 *
 * @since 1.1.0
 */
class ANPA_Socios_Area_REST {

	/**
	 * REST namespace shared by the anpa-socios plugin.
	 *
	 * @since 1.1.0
	 * @var string
	 */
	const REST_NAMESPACE = 'anpa-socios/v1';

	/**
	 * Area-session TTL in seconds.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	const SESSION_TTL = DAY_IN_SECONDS;

	/**
	 * Member-area idle expiry in seconds: every valid authenticated call slides
	 * expires_at to min(now + this, created_at + SESSION_TTL). Only the member
	 * session uses it (empresa and colab keep their fixed 24 h).
	 *
	 * @since 1.130.0
	 * @var int
	 */
	const SESSION_IDLE_TTL = 2 * HOUR_IN_SECONDS;

	/**
	 * 1.130.0: the member session has no use cap (the smallint column maximum is
	 * stored, so it can never bite in normal use). Empresa/colab keep SESSION_MAX_USES.
	 *
	 * @since 1.130.0
	 * @var int
	 */
	const SESSION_MEMBER_MAX_USES = 65535;

	/**
	 * Maximum authenticated member-area calls per session.
	 *
	 * @since 1.1.0
	 * @var int
	 */
	const SESSION_MAX_USES = 100;

	/**
	 * Registers all member-area routes.
	 *
	 * @since  1.1.0
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/area/session',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_create_session' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'token' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ) {
							return is_string( $value ) && '' !== $value && strlen( $value ) <= 64;
						},
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/area/session-status',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => array( __CLASS__, 'handle_session_status' ),
				'permission_callback' => array( __CLASS__, 'permission_area_session_status' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/area/me',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_get_me' ),
					'permission_callback' => array( __CLASS__, 'permission_area_session' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'handle_update_me' ),
					'permission_callback' => array( __CLASS__, 'permission_area_session' ),
					'args'                => array(
						'nome'     => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'apelidos' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'telefono' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'nif' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'email_edit' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_email',
						),
					'email_codigo' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'p2_email_codigo' => array(
							'required'          => false,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'segundo_proxenitor' => array(
							'required'          => false,
							'type'              => 'object',
						),
					),
				),
			)
		);

		// 1.129.0: the magic link of the login email (POST only: a GET never consumes it).
		register_rest_route(
			self::REST_NAMESPACE,
			'/area/enlace',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_enlace' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'token' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ) {
							return is_string( $value ) && '' !== $value && strlen( $value ) <= 64;
						},
					),
				),
			)
		);

		// 1.129.0: the second parent's confirmation link (POST only: a GET never confirms anything).
		register_rest_route(
			self::REST_NAMESPACE,
			'/area/confirmar-p2',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_confirmar_p2' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'token' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ) {
							return is_string( $value ) && '' !== $value && strlen( $value ) <= 64;
						},
					),
				),
			)
		);

		// 1.129.0: «Reenviar confirmación» of the other parent, from the first parent's area.
		register_rest_route(
			self::REST_NAMESPACE,
			'/area/me/proxenitor2/reenviar',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_reenviar_p2' ),
				'permission_callback' => array( __CLASS__, 'permission_area_session' ),
			)
		);

		// 1.129.0: the link of the email-change mail, for a member signed in in this browser.
		register_rest_route(
			self::REST_NAMESPACE,
			'/area/me/enlace-correo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_enlace_correo' ),
				'permission_callback' => array( __CLASS__, 'permission_area_session' ),
				'args'                => array(
					'token' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => static function ( $value ) {
							return is_string( $value ) && '' !== $value && strlen( $value ) <= 64;
						},
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/area/me/session',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'handle_delete_session' ),
				'permission_callback' => array( __CLASS__, 'permission_area_session' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/area/me/banking',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'handle_get_banking' ),
					'permission_callback' => array( __CLASS__, 'permission_area_session' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'handle_put_banking' ),
					'permission_callback' => array( __CLASS__, 'permission_area_session' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/area/me/baixa',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_request_baixa' ),
				'permission_callback' => array( __CLASS__, 'permission_area_session' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/area/me/baixa/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_cancel_baixa' ),
				'permission_callback' => array( __CLASS__, 'permission_area_session' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/area/reactivar',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_reactivar' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'email'   => array( 'required' => true, 'type' => 'string', 'sanitize_callback' => 'sanitize_email' ),
					// 1.117.0: the verification token of a code sent to that address.
					'token'   => array( 'required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'website' => array( 'required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
					'_ts'     => array( 'required' => false, 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);

	}

	/**
	 * POST /area/reactivar { email } — public reactivation request.
	 *
	 * A former member (estado='baixa') asks to come back. This ONLY flips
	 * `baixa`→`pendiente_alta` (an admin must explicitly activate to restore
	 * login) and notifies the junta. Anti-bot + rate-limited. ALWAYS returns
	 * the same generic response (no account enumeration).
	 *
	 * 1.117.0: only with the proof that the address belongs to whoever asks —
	 * the token of a code sent to it and just verified (anpa/v1/verificar-codigo).
	 * Without it nothing changes in the database. The token is single-use.
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function handle_reactivar( WP_REST_Request $request ): WP_REST_Response {
		$honeypot  = (string) $request->get_param( 'website' );
		$ts_raw    = $request->get_param( '_ts' );
		$render_ts = is_numeric( $ts_raw ) ? (int) $ts_raw : null;
		if ( ! ANPA_Socios_Antibot::passes( $honeypot, $render_ts, time() ) ) {
			return self::reactivar_generic();
		}
		if ( ! self::consume_rate_limit( 'anpa_reactivar_rl_', 5, HOUR_IN_SECONDS ) ) {
			return self::reactivar_generic();
		}

		$email = sanitize_email( (string) $request->get_param( 'email' ) );
		if ( ! is_email( $email ) ) {
			return self::reactivar_generic();
		}
		if ( ! self::token_do_correo( (string) $request->get_param( 'token' ), $email ) ) {
			return self::reactivar_generic();
		}

		// Per-email cooldown: avoid repeated junta notifications if an account
		// is flipped back to baixa and re-requested (low-grade abuse guard).
		$cooldown_key = 'anpa_reactivar_cd_' . md5( $email );
		if ( false !== get_transient( $cooldown_key ) ) {
			return self::reactivar_generic();
		}

		global $wpdb;
		self::clear_db_error();
		$updated = $wpdb->update(
			$wpdb->prefix . 'anpa_socios',
			// 1.83.0: baixa_en cleared — a member coming back no longer counts towards the deletion.
			array( 'estado' => 'pendiente_alta', 'actualizado_en' => current_time( 'mysql' ), 'baixa_en' => null ),
			array( 'email' => $email, 'estado' => 'baixa' ),
			array( '%s', '%s', '%s' ),
			array( '%s', '%s' )
		);

		if ( is_int( $updated ) && $updated > 0 ) {
			set_transient( $cooldown_key, 1, DAY_IN_SECONDS );
			ANPA_Socios_Email::enviar_aviso_reactivacion( $email );
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $email ), 'socio', 'socio', strtolower( $email ), 'reactivacion_solicitada' );
		}

		return self::reactivar_generic();
	}

	/**
	 * 1.117.0: whether a verification token (anpa/v1/verificar-codigo) was issued
	 * for this address. A matching token is consumed (single use).
	 *
	 * @param  string $token Token sent by the page.
	 * @param  string $email Address the request is about.
	 * @return bool
	 */
	private static function token_do_correo( string $token, string $email ): bool {
		$token = sanitize_text_field( $token );
		if ( '' === $token || strlen( $token ) > 64 ) {
			return false;
		}
		$verificado = get_transient( ANPA_Socios_Area_Session::chave_token_fase1( $token ) );
		if ( ! is_string( $verificado ) || '' === $verificado || ! hash_equals( strtolower( trim( $verificado ) ), strtolower( trim( $email ) ) ) ) {
			return false;
		}
		delete_transient( ANPA_Socios_Area_Session::chave_token_fase1( $token ) );

		return true;
	}

	/**
	 * Generic reactivation response (no enumeration).
	 *
	 * @since  1.9.0
	 * @return WP_REST_Response
	 */
	private static function reactivar_generic(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => __( __( 'Se a túa conta pode reactivarse, a directiva revisará a túa solicitude e activarate en breve.', 'anpa-socios' ), 'anpa-socios' ),
			),
			200
		);
	}

	/**
	 * Resolves the authenticated socio's id + familia_id by email.
	 *
	 * familia_id defaults to the socio's own id when unset (single-parent /
	 * pre-linkage rows), matching the /alta behaviour.
	 *
	 * @since  1.8.0
	 * @param  string $email Authenticated socio email.
	 * @return array{id:int,familia_id:int}|null
	 */
	private static function resolve_familia( string $email ): ?array {
		global $wpdb;

		$table = $wpdb->prefix . 'anpa_socios';
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, familia_id FROM {$table} WHERE email = %s AND estado = 'activo'", $email ),
			ARRAY_A
		);
		if ( ! is_array( $row ) ) {
			return null;
		}
		$id  = (int) $row['id'];
		$fam = (int) ( $row['familia_id'] ?: $id );

		return array( 'id' => $id, 'familia_id' => $fam );
	}

	/**
	 * GET /area/me/banking — masked view only (never the full IBAN/NIF).
	 *
	 * @since  1.8.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_get_banking( WP_REST_Request $request ) {
		global $wpdb;

		$profile = self::request_profile( $request );
		if ( null === $profile ) {
			return self::invalid_session_error();
		}
		$fam = self::resolve_familia( (string) $profile['email'] );
		if ( null === $fam ) {
			return self::invalid_session_error();
		}

		$dom = ANPA_Socios_DB::tabela_domiciliacions();
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT titular_nome, titular_apelidos, titular_nif_mask, entidade_bancaria, enderezo, poboacion, codigo_postal, iban_last4, lugar_data, autorizacion FROM {$dom} WHERE familia_id = %d",
				$fam['familia_id']
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return new WP_REST_Response( array( 'has_banking' => false, 'banking_complete' => false ), 200 );
		}

		// Masked, non-sensitive view only. NEVER ciphertext, NEVER full IBAN/NIF.
		return new WP_REST_Response(
			array(
				'has_banking'       => true,
				'banking_complete'  => ANPA_Socios_Domiciliacion::row_is_complete( $row ),
				'titular_nome'      => (string) $row['titular_nome'],
				'titular_apelidos'  => (string) $row['titular_apelidos'],
				'titular_nif_mask'  => (string) ( $row['titular_nif_mask'] ?? '' ),
				'entidade_bancaria' => (string) $row['entidade_bancaria'],
				'enderezo'          => (string) ( $row['enderezo'] ?? '' ),
				'poboacion'         => (string) ( $row['poboacion'] ?? '' ),
				'codigo_postal'     => (string) ( $row['codigo_postal'] ?? '' ),
				'lugar_data'        => (string) ( $row['lugar_data'] ?? '' ),
				'iban_mascara'      => ANPA_Socios_Domiciliacion::mask_from_last4( (string) $row['iban_last4'] ),
				'autorizacion'      => (int) $row['autorizacion'],
			),
			200
		);
	}

	/**
	 * PUT /area/me/banking — re-enter ALL banking fields to change them.
	 *
	 * The prior value is never returned to the user; they must re-type
	 * everything. Validates and re-seals to the public key.
	 *
	 * @since  1.8.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_put_banking( WP_REST_Request $request ) {
		$profile = self::request_profile( $request );
		if ( null === $profile ) {
			return self::invalid_session_error();
		}
		$fam = self::resolve_familia( (string) $profile['email'] );
		if ( null === $fam ) {
			return self::invalid_session_error();
		}

		$body = $request->get_json_params();
		$sepa = ANPA_Socios_Alta_Payload::validar_sepa_opcional( is_array( $body ) ? $body : array() );
		if ( ! is_array( $sepa ) ) {
			// null (no data) or 'invalid' -> a change request must carry valid data.
			return new WP_Error( 'anpa_area_invalid_payload', __( 'Datos bancarios inválidos', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		$saved = ANPA_Socios_Domiciliacion::save_sealed( $fam['familia_id'], $sepa );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		// Audit: the fact that banking data changed, never the data itself.
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( (string) $profile['email'] ), 'socio', 'domiciliacion', (string) $fam['familia_id'], 'iban_actualizado' );

		return new WP_REST_Response( array( 'success' => true, 'message' => __( 'Datos bancarios actualizados', 'anpa-socios' ) ), 200 );
	}

	/**
	 * POST /area/me/baixa — the socio requests baixa from the association.
	 *
	 * Sets baixa_estado='solicitada' (the baixa is NOT effective until an
	 * admin confirms it) and notifies the junta. Idempotent: a second
	 * request while one is pending just reports the current state.
	 *
	 * @since  1.8.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_request_baixa( WP_REST_Request $request ) {
		$profile = self::request_profile( $request );
		if ( null === $profile ) {
			return self::invalid_session_error();
		}
		$email = (string) $profile['email'];

		// Admins must keep access: a master account in 'baixa' would be locked
		// out of login (the code-request endpoint only serves active socios).
		if ( 'master' === (string) ( $profile['rol'] ?? '' ) ) {
			return new WP_Error(
				'anpa_area_master_no_baixa',
				'Os administradores non poden solicitar a baixa. Contacta coa ANPA.',
				array( 'status' => 403 )
			);
		}

		// Idempotent: if a request is already pending, report it.
		if ( 'solicitada' === (string) ( $profile['baixa_estado'] ?? 'none' ) ) {
			return new WP_REST_Response(
				array(
					'success'      => true,
					'baixa_estado' => 'solicitada',
					'message'      => __( __( 'A túa solicitude de baixa xa está rexistrada e pendente de confirmación pola directiva.', 'anpa-socios' ), 'anpa-socios' ),
				),
				200
			);
		}

		global $wpdb;

		// Business rule (AGENTS.md): a socio cannot leave while the family unit
		// still has children actively enrolled in extraescolar activities.
		// "Active" = activo | lista_espera | oferta (baixa does not count).
		$fam          = self::resolve_familia( $email );
		$fam_id       = is_array( $fam ) ? (int) $fam['familia_id'] : 0;
		$mat_t        = ANPA_Socios_DB::tabela_matriculas();
		$fil_t        = ANPA_Socios_DB::tabela_fillos();
		$soc_t        = ANPA_Socios_DB::tabela_socios();
		$active_extra = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(1) FROM {$mat_t} m
				 INNER JOIN {$fil_t} f ON f.id = m.fillo_id
				 WHERE f.familia_id = %d
				   AND m.estado IN ( 'activo', 'lista_espera', 'oferta' )",
				$fam_id
			)
		);
		if ( $active_extra > 0 ) {
			return new WP_Error(
				'anpa_baixa_con_extraescolares',
				'Non podes tramitar a baixa mentres a túa unidade familiar teña alumnado matriculado en actividades extraescolares. Da de baixa primeiro esas matrículas ou contacta coa directiva.',
				array( 'status' => 409 )
			);
		}

		$table = $wpdb->prefix . 'anpa_socios';

		self::clear_db_error();
		$updated = $wpdb->update(
			$table,
			array(
				'baixa_estado'        => 'solicitada',
				'baixa_solicitada_en' => current_time( 'mysql' ),
				'actualizado_en'      => current_time( 'mysql' ),
			),
			array(
				'email'  => $email,
				'estado' => 'activo',
			),
			array( '%s', '%s', '%s' ),
			array( '%s', '%s' )
		);

		if ( false === $updated || '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		if ( 0 === (int) $updated ) {
			// No active socio row matched — do not falsely report a pending baixa.
			return new WP_Error(
				'anpa_area_no_activo',
				'A túa conta non está activa, así que non se pode solicitar a baixa.',
				array( 'status' => 409 )
			);
		}

		// Notify the junta. Best-effort: a mail failure must not fail the request.
		ANPA_Socios_Email::enviar_aviso_baixa_socio( $email, (string) $profile['nome'], (string) $profile['apelidos'] );
		// 1.62.0: acknowledge to the member — manual process, a few days, confirmation email will follow.
		ANPA_Socios_Email::enviar_baixa_socio_solicitada( $email, (string) $profile['nome'] );
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $email ), 'socio', 'socio', strtolower( $email ), 'baixa_solicitada' );

		return new WP_REST_Response(
			array(
				'success'      => true,
				'baixa_estado' => 'solicitada',
				'message'      => __( __( 'Solicitude de baixa rexistrada. A baixa será efectiva a fin de curso, tras a confirmación da directiva. Lembra que a cota anual do curso xa xerada non se devolve.', 'anpa-socios' ), 'anpa-socios' ),
			),
			200
		);
	}

	/**
	 * POST /area/me/baixa/cancel — the socio cancels their pending baixa request.
	 *
	 * Only clears a pending request on the AUTHENTICATED active socio. Idempotent:
	 * if there is nothing pending, reports success with the current (none) state.
	 *
	 * @since  1.9.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_cancel_baixa( WP_REST_Request $request ) {
		$profile = self::request_profile( $request );
		if ( null === $profile ) {
			return self::invalid_session_error();
		}
		$email = (string) $profile['email'];

		global $wpdb;
		$table = $wpdb->prefix . 'anpa_socios';

		self::clear_db_error();
		$updated = $wpdb->update(
			$table,
			array(
				'baixa_estado'   => 'none',
				'actualizado_en' => current_time( 'mysql' ),
			),
			array(
				'email'        => $email,
				'estado'       => 'activo',
				'baixa_estado' => 'solicitada',
			),
			array( '%s', '%s' ),
			array( '%s', '%s', '%s' )
		);

		if ( false === $updated || '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		$message = ( 0 === (int) $updated )
			? 'Non tiñas ningunha solicitude de baixa pendente.'
			: 'Solicitude de baixa anulada. Segues sendo socio/a.';
		if ( (int) $updated > 0 ) {
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( $email ), 'socio', 'socio', strtolower( $email ), 'baixa_cancelada' );
		}

		return new WP_REST_Response(
			array(
				'success'      => true,
				'baixa_estado' => 'none',
				'message'      => $message,
			),
			200
		);
	}

	/**
	 * Creates a member-area session from a valid Fase 1 verification token.
	 *
	 * @since  1.1.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_create_session( WP_REST_Request $request ) {
		// 1.128.0: only a token that does not open a session counts against the limit
		// (10/h per network), so several families behind one IP are never locked out.
		if ( ! self::consume_rate_limit( 'anpa_area_session_rl_', 10, HOUR_IN_SECONDS, false ) ) {
			return new WP_Error( 'anpa_area_rate_limited', __( 'Demasiadas solicitudes', 'anpa-socios' ), array( 'status' => 429 ) );
		}

		$fase1_token = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$email       = get_transient( ANPA_Socios_Area_Session::chave_token_fase1( $fase1_token ) );
		if ( false === $email || ! is_string( $email ) || '' === $email ) {
			self::consume_rate_limit( 'anpa_area_session_rl_', 10, HOUR_IN_SECONDS );
			return self::invalid_session_error();
		}

		$profile = self::get_active_profile_by_email( $email );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		if ( null === $profile ) {
			self::consume_rate_limit( 'anpa_area_session_rl_', 10, HOUR_IN_SECONDS );
			return self::invalid_session_error();
		}

		$result = self::issue_session( ANPA_Socios_DB::tabela_sesions(), $profile['email'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		delete_transient( ANPA_Socios_Area_Session::chave_token_fase1( $fase1_token ) );

		return new WP_REST_Response(
			array(
				'session_token' => $result['session_token'],
				'expires_in'    => $result['expires_in'],
				'max_uses'      => $result['max_uses'],
				'email'         => $profile['email'],
			),
			200
		);
	}

	/**
	 * POST /area/enlace — 1.129.0: the magic link of the login email. Same result as
	 * entering the code: the link and its code are one record (using the link uses
	 * up the code), the member's session is issued by issue_session() (bound to the
	 * User-Agent of THIS request) and the answer has the shape of /area/session.
	 *
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_enlace( WP_REST_Request $request ) {
		$email = ANPA_Socios_Acceso::abrir_enlace( (string) $request->get_param( 'token' ), self::get_request_ip(), 'area' );
		if ( is_wp_error( $email ) ) {
			return $email;
		}
		$profile = self::get_active_profile_by_email( $email );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		if ( null === $profile ) {
			return new WP_Error( 'anpa_enlace_invalido', __( 'A ligazón non é válida ou xa non se pode usar. Pide un código novo.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$result = self::issue_session( ANPA_Socios_DB::tabela_sesions(), $profile['email'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'session_token' => $result['session_token'],
				'expires_in'    => $result['expires_in'],
				'max_uses'      => $result['max_uses'],
				'email'         => $profile['email'],
			),
			200
		);
	}

	/**
	 * POST /area/confirmar-p2 — 1.129.0: the button of the interstitial of the second parent's
	 * confirmation link. Confirms the address once; it does NOT sign anybody in (the page then
	 * says «Xa podes entrar» and shows the code form).
	 *
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_confirmar_p2( WP_REST_Request $request ) {
		$email = ANPA_Socios_Confirmacion_P2::confirmar( (string) $request->get_param( 'token' ), self::get_request_ip() );
		if ( is_wp_error( $email ) ) {
			return $email;
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( $email, 'socio', 'socio', $email, 'proxenitor2_confirmado' );

		return new WP_REST_Response( array( 'confirmado' => true, 'email' => $email ), 200 );
	}

	/**
	 * POST /area/me/proxenitor2/reenviar — 1.129.0: the first parent asks for the confirmation
	 * email of the other parent again (limited per second parent and hour).
	 *
	 * @param  WP_REST_Request $request Incoming request (session of the first parent).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_reenviar_p2( WP_REST_Request $request ) {
		$profile = self::request_profile( $request );
		if ( null === $profile ) {
			return self::invalid_session_error();
		}
		$p2 = self::resolve_segundo_proxenitor( $profile );
		if ( ! is_array( $p2 ) || empty( $p2['email'] ) || empty( $p2['email_sen_confirmar'] ) ) {
			return new WP_Error( 'anpa_p2_nada_pendente', __( 'Ese correo non está pendente de confirmar.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$r = ANPA_Socios_Confirmacion_P2::reenviar( (int) $p2['id'], (string) $p2['email'], (string) $p2['nome'] );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		// 1.130.0: recorded like the junta's resend.
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( (string) $profile['email'] ), 'socio', 'socio', (string) $p2['email'], 'proxenitor2_reenvio' );

		return new WP_REST_Response( array( 'enviado' => true ), 200 );
	}

	/**
	 * POST /area/me/enlace-correo — 1.129.0: confirms the pending change of the signed-in
	 * member's login address with the link of the mail, exactly as entering `email_codigo`
	 * does: the same saving routine (handle_update_me) runs with the member's own name
	 * and the pending address, and the link takes the place of the code. A link that is
	 * not the pending one changes nothing.
	 *
	 * @param  WP_REST_Request $request Incoming request (session of the member).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_enlace_correo( WP_REST_Request $request ) {
		$profile = self::request_profile( $request );
		if ( null === $profile ) {
			return self::invalid_session_error();
		}
		$novo = ANPA_Socios_Cambio_Email::enderezo_pendente( (int) $profile['id'] );
		if ( '' === $novo ) {
			return new WP_Error( 'anpa_area_email_code_expired', __( 'A ligazón caducou ou xa non vale. Garda de novo para recibir outra.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$interna = new WP_REST_Request( 'POST', '/anpa-socios/v1/area/me' );
		$interna->set_param( '_anpa_area_profile', $profile );
		$interna->set_param( 'nome', (string) $profile['nome'] );
		$interna->set_param( 'apelidos', (string) $profile['apelidos'] );
		$interna->set_param( 'email_edit', $novo );
		$interna->set_param( 'email_enlace', (string) $request->get_param( 'token' ) );

		return self::handle_update_me( $interna );
	}

	/**
	 * Permission callback for authenticated member-area endpoints.
	 *
	 * Thin wrapper over the canonical session authenticator. On success it
	 * stashes the session id and active socio profile on the request so the
	 * member-area handlers can reuse them.
	 *
	 * @since  1.1.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return true|WP_Error
	 */
	public static function permission_area_session( WP_REST_Request $request ) {
		return self::permiso_sesion( $request, false );
	}

	/**
	 * 1.128.0: permission of the session restore: same checks, but only an
	 * invalid token counts against the rate limit.
	 *
	 * @param  WP_REST_Request $request Incoming request.
	 * @return true|WP_Error
	 */
	public static function permission_area_session_status( WP_REST_Request $request ) {
		return self::permiso_sesion( $request, true );
	}

	/**
	 * @param  WP_REST_Request $request   Incoming request.
	 * @param  bool            $so_fallos Count only invalid sessions.
	 * @return true|WP_Error
	 */
	private static function permiso_sesion( WP_REST_Request $request, bool $so_fallos ) {
		$auth = self::authenticate_area_session( $request, 'anpa_area_me_rl_', null, $so_fallos );
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$request->set_param( '_anpa_area_session_id', $auth['session_id'] );
		$request->set_param( '_anpa_area_profile', $auth['profile'] );

		return true;
	}

	/**
	 * GET|POST /area/session-status — lightweight "am I logged in" check.
	 *
	 * Gated by permission_area_session, so reaching the callback means the
	 * area token is valid. Returns the authenticated socio's basic identity so
	 * the front-end can restore the session and route (email + rol).
	 *
	 * @since  1.22.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function handle_session_status( WP_REST_Request $request ) {
		$profile = $request->get_param( '_anpa_area_profile' );
		$profile = is_array( $profile ) ? $profile : array();

		return new WP_REST_Response(
			array(
				'success'            => true,
				'email'              => (string) ( $profile['email'] ?? '' ),
				'nome'               => (string) ( $profile['nome'] ?? '' ),
				'apelidos'           => (string) ( $profile['apelidos'] ?? '' ),
				'rol'                => (string) ( $profile['rol'] ?? 'socio' ),
				'estado'             => (string) ( $profile['estado'] ?? '' ),
			),
			200
		);
	}

	/**
	 * Canonical area-session authentication, shared by the member area and
	 * any privileged surface (admin/master) that builds on a socio session,
	 * and by the empresa surface via an explicit session context.
	 *
	 * Order is intentionally strict: rate limit, HMAC digest lookup,
	 * User-Agent binding, active principal state, TTL/usage validation, then
	 * an atomic usage_count increment. Any failure after a session row is
	 * identified deletes that row and returns the generic 401. This is the
	 * single source of truth for session validity — callers must NOT
	 * reimplement a weaker check.
	 *
	 * The optional $ctx parameter generalises the validator for different
	 * session tables, token headers, and principal lookups. When omitted it
	 * defaults to the socio context (byte-for-byte equivalent to the
	 * pre-refactor behaviour).
	 *
	 * @since  1.3.0
	 * @param  WP_REST_Request $request   Incoming request.
	 * @param  string          $rl_prefix Rate-limit transient prefix (per surface).
	 * @param  array|null      $ctx       Optional session context descriptor.
	 * @param  bool            $so_fallos 1.128.0: count only invalid sessions against the limit.
	 * @return array{session_id:int,profile:array<string,string>}|WP_Error
	 */
	public static function authenticate_area_session( WP_REST_Request $request, string $rl_prefix, ?array $ctx = null, bool $so_fallos = false ) {
		$ctx = $ctx ?? self::socio_session_context();

		// 1.128.0: with $so_fallos (the session restore) only an invalid session counts
		// against the limit, so a family reloading with a valid session is never locked out.
		if ( ! self::consume_rate_limit( $rl_prefix, 60, MINUTE_IN_SECONDS, ! $so_fallos ) ) {
			return new WP_Error( 'anpa_area_rate_limited', __( 'Demasiadas solicitudes', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$invalida = static function () use ( $so_fallos, $rl_prefix ) {
			if ( $so_fallos ) {
				self::consume_rate_limit( $rl_prefix, 60, MINUTE_IN_SECONDS );
			}

			return self::invalid_session_error();
		};

		$token = self::get_session_token( $request, $ctx['token_header'] );
		if ( '' === $token ) {
			return $invalida();
		}

		global $wpdb;

		$table_name = $ctx['table'];
		$digest     = ANPA_Socios_Area_Session::digest( $token, self::auth_key() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct lookup by indexed token digest is the session-auth contract.
		$session = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_name} WHERE token_digest = %s LIMIT 1",
				$digest
			),
			ARRAY_A
		);

		if ( ! is_array( $session ) ) {
			return $invalida();
		}

		$session_id = (int) $session['id'];

		// Determine the email column (empresa sessions use empresa_email).
		$email_column = isset( $session['empresa_email'] ) ? 'empresa_email' : 'email';

		if ( ! hash_equals( (string) $session['ua_hash'], ANPA_Socios_Area_Session::ua_hash( self::get_user_agent(), self::auth_key() ) ) ) {
			self::delete_session_row( $table_name, $session_id );
			return $invalida();
		}

		$profile = call_user_func( $ctx['principal'], (string) $session[ $email_column ] );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		if ( null === $profile ) {
			self::delete_session_row( $table_name, $session_id );
			return $invalida();
		}

		$validation_session               = $session;
		$validation_session['expires_at'] = strtotime( (string) $session['expires_at'] ) ?: 0;
		$now                              = current_time( 'timestamp' );
		$desliza                          = ! empty( $ctx['idle_ttl'] );
		if ( $desliza ) {
			// Member session: no use cap, and an absolute limit of SESSION_TTL from issue.
			$validation_session['max_uses'] = self::SESSION_MEMBER_MAX_USES;
			// Unknown issue time: fail closed (limit already past), never fall back to the sliding expiry.
			$emitida         = strtotime( (string) ( $session['created_at'] ?? '' ) ) ?: 0;
			$limite_absoluto = $emitida + self::SESSION_TTL;
			// A row whose expiry is further ahead than a slide can ever set was issued before the idle rule
			// (expires_at = issue + 24 h): its last use is unknown, so it is refused and the member logs in once again.
			if ( $limite_absoluto <= $now || $validation_session['expires_at'] > $now + (int) $ctx['idle_ttl'] ) {
				self::delete_session_row( $table_name, $session_id );
				return $invalida();
			}
		}

		if ( ! ANPA_Socios_Area_Session::assert_valid( $validation_session, $now ) ) {
			self::delete_session_row( $table_name, $session_id );
			return $invalida();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- atomic usage increment enforces the session cap race-free.
		self::clear_db_error();
		if ( $desliza ) {
			// One UPDATE: counts the call and slides the idle expiry, never past the absolute limit.
			$nova_caducidade = min( $now + (int) $ctx['idle_ttl'], $limite_absoluto );
			$updated         = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table_name} SET usage_count = LEAST( usage_count + 1, %d ), expires_at = %s WHERE id = %d AND expires_at > %s",
					self::SESSION_MEMBER_MAX_USES,
					date( 'Y-m-d H:i:s', $nova_caducidade ),
					$session_id,
					date( 'Y-m-d H:i:s', $now )
				)
			);
			if ( 0 === $updated ) {
				// 0 rows is also what MySQL reports for a no-op (usage at the cap and the same expiry in the same second):
				// re-check that the row still exists and is unexpired before refusing.
				$existe  = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT 1 FROM {$table_name} WHERE id = %d AND expires_at > %s",
						$session_id,
						date( 'Y-m-d H:i:s', $now )
					)
				);
				$updated = '1' === (string) $existe ? 1 : 0;
			}
		} else {
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table_name} SET usage_count = usage_count + 1 WHERE id = %d AND usage_count < %d",
					$session_id,
					(int) $session['max_uses']
				)
			);
		}

		if ( 1 !== (int) $updated ) {
			self::delete_session_row( $table_name, $session_id );
			return $invalida();
		}

		return array(
			'session_id' => $session_id,
			'profile'    => $profile,
		);
	}

	/**
	 * Returns the default socio session context descriptor.
	 *
	 * When `authenticate_area_session` receives no explicit $ctx, this
	 * context is used — preserving byte-for-byte equivalence with the
	 * pre-refactor hardcoded values.
	 *
	 * @since  1.4.0
	 * @return array{table:string,token_header:string,principal:callable}
	 */
	private static function socio_session_context(): array {
		return array(
			'table'        => ANPA_Socios_DB::tabela_sesions(),
			'token_header' => 'X-Anpa-Area-Token',
			'principal'    => array( __CLASS__, 'get_active_profile_by_email' ),
			'idle_ttl'     => self::SESSION_IDLE_TTL,
		);
	}

	/**
	 * Extracts a session token from the given custom request header.
	 *
	 * Generalises `get_area_token` for arbitrary header names. The socio
	 * context uses 'X-Anpa-Area-Token'; the empresa context uses
	 * 'X-Anpa-Empresa-Token'.
	 *
	 * @since  1.4.0
	 * @param  WP_REST_Request $request      Incoming request.
	 * @param  string          $header_name  HTTP header name.
	 * @return string
	 */
	public static function get_session_token( WP_REST_Request $request, string $header_name ): string {
		$token = $request->get_header( $header_name );
		if ( ! is_string( $token ) || '' === $token ) {
			// Try underscore-normalised fallback (nginx/apache header transform).
			$normalised = str_replace( '-', '_', strtolower( $header_name ) );
			$token      = $request->get_header( $normalised );
		}

		return sanitize_text_field( (string) $token );
	}

	/**
	 * Deletes a session row by id from the given table.
	 *
	 * Generalises the original `delete_session_by_id` for any
	 * session table (socio or empresa).
	 *
	 * @since  1.4.0
	 * @param  string $table      Full table name.
	 * @param  int    $session_id Session row id.
	 * @return void
	 */
	public static function delete_session_row( string $table, int $session_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- explicit server-side session revocation.
		$wpdb->delete(
			$table,
			array( 'id' => $session_id ),
			array( '%d' )
		);
	}

	/**
	 * Issues a new session token into the specified table.
	 *
	 * Generates a cryptographically random 32-byte token, computes its
	 * HMAC digest, UA hash, IP hash, and inserts a session row. Returns
	 * the raw token (shown to the client once) on success.
	 *
	 * Shared by the socio `handle_create_session` and the empresa
	 * session endpoint to avoid duplicating security-relevant issuance
	 * logic.
	 *
	 * @since  1.4.0
	 * @param  string $table Full table name for session insert.
	 * @param  string $email Principal email to bind to the session.
	 * @return array{session_token:string,expires_in:int,max_uses:int}|WP_Error
	 */
	public static function issue_session( string $table, string $email ) {
		try {
			$session_token = bin2hex( random_bytes( 32 ) );
		} catch ( Exception $exception ) {
			return new WP_Error( 'anpa_area_token_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		global $wpdb;

		$es_membro    = ( $table === ANPA_Socios_DB::tabela_sesions() );
		$ttl          = $es_membro ? self::SESSION_IDLE_TTL : self::SESSION_TTL;
		$max_uses     = $es_membro ? self::SESSION_MEMBER_MAX_USES : self::SESSION_MAX_USES;
		$ahora        = current_time( 'timestamp' );
		$expires_at   = date( 'Y-m-d H:i:s', $ahora + $ttl );
		$token_digest = ANPA_Socios_Area_Session::digest( $session_token, self::auth_key() );
		$user_agent   = self::get_user_agent();
		$ip           = self::get_request_ip();

		// Determine the email column name from the table.
		$email_column = ( $table === ANPA_Socios_DB::tabela_sesions_empresas() )
			? 'empresa_email'
			: 'email';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- dedicated session-table write for issued area token.
		self::clear_db_error();
		$inserted = $wpdb->insert(
			$table,
			array(
				'token_digest'  => $token_digest,
				$email_column   => $email,
				'ua_hash'       => ANPA_Socios_Area_Session::ua_hash( $user_agent, self::auth_key() ),
				'ip_hash'       => ANPA_Socios_Area_Session::ip_hash( $ip, self::auth_key() ),
				'usage_count'   => 0,
				'max_uses'      => $max_uses,
				'expires_at'    => $expires_at,
			) + ( $es_membro ? array( 'created_at' => date( 'Y-m-d H:i:s', $ahora ) ) : array() ),
			$es_membro ? array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' ) : array( '%s', '%s', '%s', '%s', '%d', '%d', '%s' )
		);

		if ( false === $inserted || '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		return array(
			'session_token' => $session_token,
			'expires_in'    => $ttl,
			'max_uses'      => $max_uses,
		);
	}

	/**
	 * Handles GET /area/me.
	 *
	 * @since  1.1.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function handle_get_me( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( self::response_profile( $request ), 200 );
	}

	/**
	 * Handles PUT /area/me.
	 *
	 * Saves principal fields (nome, apelidos, telefono, nif, email) and
	 * optionally creates/updates the segundo proxenitor within the same
	 * family. All writes are scoped to the caller's own familia_id.
	 *
	 * @since  1.1.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_update_me( WP_REST_Request $request ) {
		$raw_nome     = sanitize_text_field( (string) $request->get_param( 'nome' ) );
		$raw_apelidos = sanitize_text_field( (string) $request->get_param( 'apelidos' ) );

		// Normalize names before validation (Fase 18 — RF-7 consistency).
		if ( '' !== trim( $raw_nome ) ) {
			$raw_nome = ANPA_Socios_Normalize::title_case( $raw_nome );
		}
		if ( '' !== trim( $raw_apelidos ) ) {
			$raw_apelidos = ANPA_Socios_Normalize::title_case( $raw_apelidos );
		}

		$nome     = ANPA_Socios_Payload::validar_nome( $raw_nome );
		$apelidos = ANPA_Socios_Payload::validar_apelidos( $raw_apelidos );

		if ( null === $nome || null === $apelidos ) {
			return new WP_Error( 'anpa_area_invalid_payload', __( 'Datos inválidos', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		$profile = self::request_profile( $request );
		if ( null === $profile ) {
			return self::invalid_session_error();
		}

		// Resolve familia for scoping.
		$fam = self::resolve_familia( (string) $profile['email'] );
		if ( null === $fam ) {
			return self::invalid_session_error();
		}

		global $wpdb;
		$table_name = $wpdb->prefix . 'anpa_socios';

		// ── Principal fields ───────────────────────────────────────────
		$update_data = array(
			'nome'           => $nome,
			'apelidos'       => $apelidos,
			'actualizado_en' => current_time( 'mysql' ),
		);
		$update_format = array( '%s', '%s', '%s' );

		// Telefono (optional, normalize).
		$raw_telefono = sanitize_text_field( (string) $request->get_param( 'telefono' ) );
		if ( '' !== trim( $raw_telefono ) ) {
			$telefono = ANPA_Socios_Normalize::telefono( $raw_telefono );
			if ( null === $telefono ) {
				return new WP_Error( 'anpa_area_invalid_payload', __( 'Teléfono non válido', 'anpa-socios' ), array( 'status' => 400 ) );
			}
			$update_data['telefono'] = $telefono;
			$update_format[]         = '%s';
		}

		// NIF (optional, normalize).
		$raw_nif = sanitize_text_field( (string) $request->get_param( 'nif' ) );
		if ( '' !== trim( $raw_nif ) ) {
			$nif = ANPA_Socios_Normalize::nif( $raw_nif );
			if ( null === $nif ) {
				return new WP_Error( 'anpa_area_invalid_payload', __( 'NIF/NIE non válido', 'anpa-socios' ), array( 'status' => 400 ) );
			}
			$update_data['nif'] = $nif;
			$update_format[]    = '%s';
		}

		// Email change (optional, UNIQUE integrity enforced).
		$email_pendente = '';
		$raw_email_edit = sanitize_email( (string) $request->get_param( 'email_edit' ) );
		if ( '' !== trim( $raw_email_edit ) ) {
			$new_email = ANPA_Socios_Normalize::email( $raw_email_edit );
			if ( null === $new_email ) {
				return new WP_Error( 'anpa_area_invalid_payload', __( 'Email non válido', 'anpa-socios' ), array( 'status' => 400 ) );
			}
			// Only process if actually different from current.
			if ( $new_email !== strtolower( (string) $profile['email'] ) ) {
				// 1.84.0: same checks as «Cambiar correo» in Xestión (junta address, length…).
				$valida = ANPA_Socios_Cambio_Email::validar( $new_email, (int) $profile['id'], 'email' );
				if ( is_wp_error( $valida ) ) {
					return $valida;
				}
				// 1.55.0: one email, one role.
				$reservado = ANPA_Socios_Email_Ownership::conflito_para_socio( $new_email, 'email' );
				if ( null !== $reservado ) {
					return $reservado;
				}
				// Check UNIQUE constraint before attempting update.
				$existing = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$table_name} WHERE email = %s AND id <> %d LIMIT 1",
						$new_email,
						(int) $profile['id']
					)
				);
				if ( null !== $existing ) {
					return new WP_Error( 'anpa_area_email_taken', __( 'Ese email xa está rexistrado por outro socio/a', 'anpa-socios' ), array( 'status' => 409 ) );
				}
				// 1.102.0: the new address proves itself with a code before the
				// account moves to it. Without a code in the request one is sent and
				// the rest of the form is saved; the email stays as it was.
				$codigo_email = (string) preg_replace( '/\D/', '', (string) $request->get_param( 'email_codigo' ) );
				$enlace_email = (string) $request->get_param( 'email_enlace' ); // 1.129.0: the link of the email, instead of the code.
				if ( '' === $codigo_email && '' === $enlace_email ) {
					$enviado = ANPA_Socios_Cambio_Email::solicitar_codigo( (int) $profile['id'], $new_email );
					if ( is_wp_error( $enviado ) ) {
						return $enviado;
					}
					$email_pendente = $new_email;
				} else {
					$comprobado = '' !== $codigo_email
						? ANPA_Socios_Cambio_Email::comprobar_codigo( (int) $profile['id'], $new_email, $codigo_email )
						: ANPA_Socios_Cambio_Email::comprobar_enlace( (int) $profile['id'], $new_email, $enlace_email );
					if ( is_wp_error( $comprobado ) ) {
						return $comprobado;
					}
					$update_data['email'] = $new_email;
					$update_format[]      = '%s';
				}
			}
		}

		// 1.84.0: an email change and the rows that follow it are written together.
		$cambia_email = isset( $update_data['email'] );
		if ( $cambia_email ) {
			$wpdb->query( 'START TRANSACTION' );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- member profile update is scoped to the authenticated email.
		self::clear_db_error();
		$updated = $wpdb->update(
			$table_name,
			$update_data,
			array(
				'email'  => $profile['email'],
				'estado' => 'activo',
			),
			$update_format,
			array( '%s', '%s' )
		);

		if ( false === $updated || '' !== (string) $wpdb->last_error ) {
			if ( $cambia_email ) {
				$wpdb->query( 'ROLLBACK' );
			}
			return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		if ( $cambia_email ) {
			// The children this family added with the old address follow the new one.
			if ( ! ANPA_Socios_Cambio_Email::aplicar( (string) $profile['email'], (string) $update_data['email'], (int) $fam['familia_id'] ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
			}
			$wpdb->query( 'COMMIT' );
			// 1.102.0: the old address is told, and the change is audited.
			ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( (string) $profile['email'] ), 'socio', 'socio', (string) $update_data['email'], 'email_cambiado' );
			ANPA_Socios_Email::enviar_aviso_cambio_correo( (string) $profile['email'], (string) $update_data['email'] );
		}

		// ── Segundo proxenitor (optional) ──────────────────────────────
		// 1.103.0 (junta decision): both adults of a family may correct each
		// other's data. Whatever one changes is emailed to the other; when the
		// login address is what changed, the notice goes to the OLD address and
		// tells them to contact the association if it is a mistake.
		$p2_input          = $request->get_param( 'segundo_proxenitor' );
		$p2_email_pendente = '';
		if ( is_array( $p2_input ) && ! empty( array_filter( $p2_input ) ) ) {
			$p2_antes = self::resolve_segundo_proxenitor( $profile );
			// 1.105.0: a NEW address for the other parent (changed, or first set)
			// proves itself with a code, like the member's own. Until then the
			// rest of the data is saved and the address stays as it was, so a
			// mistyped or foreign address never gets into the family area.
			$p2_vello = strtolower( trim( (string) ( is_array( $p2_antes ) ? ( $p2_antes['email'] ?? '' ) : '' ) ) );
			$p2_novo  = ANPA_Socios_Normalize::email( sanitize_text_field( (string) ( $p2_input['email'] ?? '' ) ) );
			if ( null !== $p2_novo && $p2_novo !== $p2_vello ) {
				$p2_valida = ANPA_Socios_Cambio_Email::validar( $p2_novo, is_array( $p2_antes ) ? (int) $p2_antes['id'] : 0, 'p2_email' );
				if ( is_wp_error( $p2_valida ) ) {
					return $p2_valida;
				}
				$p2_codigo = (string) preg_replace( '/\D/', '', (string) $request->get_param( 'p2_email_codigo' ) );
				if ( '' === $p2_codigo ) {
					$p2_enviado = ANPA_Socios_Cambio_Email::solicitar_codigo( (int) $profile['id'], $p2_novo, 'p2_' );
					if ( is_wp_error( $p2_enviado ) ) {
						return $p2_enviado;
					}
					$p2_email_pendente = $p2_novo;
					$p2_input['email'] = $p2_vello;
				} else {
					$p2_comprobado = ANPA_Socios_Cambio_Email::comprobar_codigo( (int) $profile['id'], $p2_novo, $p2_codigo, 'p2_' );
					if ( is_wp_error( $p2_comprobado ) ) {
						return $p2_comprobado;
					}
				}
			}
			$p2_result = self::save_segundo_proxenitor( $fam['familia_id'], (int) $fam['id'], $p2_input );
			if ( is_wp_error( $p2_result ) ) {
				return $p2_result;
			}
			$p2_despois = self::resolve_segundo_proxenitor( $profile );
			if ( ! is_array( $p2_antes ) && is_array( $p2_despois ) ) {
				// 1.105.0: a second adult added from the area is on the junta's record.
				ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( (string) ( isset( $update_data['email'] ) ? $update_data['email'] : $profile['email'] ) ), 'socio', 'socio', (string) $p2_despois['id'], 'proxenitor2_engadido' );
			}
			$cambios    = is_array( $p2_antes ) && is_array( $p2_despois ) ? ANPA_Socios_Cambio_Email::cambios( $p2_antes, $p2_despois ) : array();
			if ( array() !== $cambios ) {
				$actor       = strtolower( (string) ( isset( $update_data['email'] ) ? $update_data['email'] : $profile['email'] ) );
				$email_antes = strtolower( trim( (string) ( $p2_antes['email'] ?? '' ) ) );
				$email_agora = strtolower( trim( (string) ( $p2_despois['email'] ?? '' ) ) );
				$cambia_mail = '' !== $email_antes && $email_agora !== $email_antes;
				if ( $cambia_mail ) {
					ANPA_Socios_Admin_Shared::write_audit_actor( $actor, 'socio', 'socio', $email_agora, 'email_cambiado' );
				}
				$destino_aviso = '' !== $email_antes ? $email_antes : $email_agora;
				// 1.129.0: an unconfirmed second parent gets no notice (only the confirmation email).
				$aviso_sen_confirmar = '' !== $email_antes ? ! empty( $p2_antes['email_sen_confirmar'] ) : ANPA_Socios_Confirmacion_P2::sen_confirmar( $email_agora );
				if ( ! $aviso_sen_confirmar ) {
				ANPA_Socios_Email::enviar_aviso_datos_modificados(
					$destino_aviso,
					trim( $nome . ' ' . $apelidos ),
					$cambios,
					$cambia_mail
				);
				}
			}
		}

		// Re-fetch profile to include the updated data.
		$lookup_email = isset( $update_data['email'] ) ? $update_data['email'] : $profile['email'];
		$updated_profile = self::get_active_profile_by_email( $lookup_email );
		if ( is_wp_error( $updated_profile ) ) {
			return $updated_profile;
		}
		if ( null === $updated_profile ) {
			return self::invalid_session_error();
		}

		$resposta = self::format_profile( $updated_profile );
		if ( '' !== $email_pendente ) {
			$resposta['email_pendente'] = $email_pendente;
		}
		if ( '' !== $p2_email_pendente ) {
			$resposta['p2_email_pendente'] = $p2_email_pendente;
		}

		return new WP_REST_Response( $resposta, 200 );
	}

	/**
	 * Creates or updates the 2nd parent within a family group.
	 *
	 * Security: all writes are scoped to the caller's familia_id. A socio
	 * can never modify a member outside their own family.
	 *
	 * Business rule: NIF is mandatory if any 2nd-parent data is provided (RF-3).
	 *
	 * Reused by the admin socios handler (ANPA_Socios_Admin_Socios_Handler)
	 * for the same validation/write logic. The method is family-scoped by its
	 * explicit ($familia_id, $caller_id, $data) params, so it is safe to call
	 * from any authenticated surface.
	 *
	 * @since  1.35.2
	 * @param  int   $familia_id Family group id.
	 * @param  int   $caller_id  Caller's socio id (excluded from lookup).
	 * @param  array $data       Input data (nome, apelidos, email, nif, telefono).
	 * @return true|WP_Error
	 */
	public static function save_segundo_proxenitor( int $familia_id, int $caller_id, array $data ) {
		// Normalize inputs.
		$p2_nome     = isset( $data['nome'] ) ? sanitize_text_field( (string) $data['nome'] ) : '';
		$p2_apelidos = isset( $data['apelidos'] ) ? sanitize_text_field( (string) $data['apelidos'] ) : '';
		$p2_email    = isset( $data['email'] ) ? sanitize_text_field( (string) $data['email'] ) : '';
		$p2_nif      = isset( $data['nif'] ) ? sanitize_text_field( (string) $data['nif'] ) : '';
		$p2_telefono = isset( $data['telefono'] ) ? sanitize_text_field( (string) $data['telefono'] ) : '';

		// Title-case names.
		if ( '' !== trim( $p2_nome ) ) {
			$p2_nome = ANPA_Socios_Normalize::title_case( $p2_nome );
		}
		if ( '' !== trim( $p2_apelidos ) ) {
			$p2_apelidos = ANPA_Socios_Normalize::title_case( $p2_apelidos );
		}

		// NIF mandatory when any data is provided (RF-3).
		$has_any_data = '' !== trim( $p2_nome ) || '' !== trim( $p2_apelidos ) || '' !== trim( $p2_email ) || '' !== trim( $p2_telefono );
		if ( $has_any_data && '' === trim( $p2_nif ) ) {
			return new WP_Error( 'anpa_area_p2_nif_required', __( 'O NIF/NIE do segundo proxenitor é obrigatorio', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		// Validate NIF.
		$nif = null;
		if ( '' !== trim( $p2_nif ) ) {
			$nif = ANPA_Socios_Normalize::nif( $p2_nif );
			if ( null === $nif ) {
				return new WP_Error( 'anpa_area_invalid_payload', __( 'NIF/NIE do segundo proxenitor non válido', 'anpa-socios' ), array( 'status' => 400 ) );
			}
		}

		// Validate email (may be empty — contact-without-login).
		$email = null;
		if ( '' !== trim( $p2_email ) ) {
			$email = ANPA_Socios_Normalize::email( $p2_email );
			if ( null === $email ) {
				return new WP_Error( 'anpa_area_invalid_payload', __( 'Email do segundo proxenitor non válido', 'anpa-socios' ), array( 'status' => 400 ) );
			}
		}

		// Validate telefono (optional).
		$telefono = null;
		if ( '' !== trim( $p2_telefono ) ) {
			$telefono = ANPA_Socios_Normalize::telefono( $p2_telefono );
			if ( null === $telefono ) {
				return new WP_Error( 'anpa_area_invalid_payload', __( 'Teléfono do segundo proxenitor non válido', 'anpa-socios' ), array( 'status' => 400 ) );
			}
		}

		// Validate nome/apelidos.
		$nome_val     = ANPA_Socios_Payload::validar_nome( $p2_nome );
		$apelidos_val = ANPA_Socios_Payload::validar_apelidos( $p2_apelidos );
		if ( null === $nome_val || null === $apelidos_val ) {
			return new WP_Error( 'anpa_area_invalid_payload', __( 'Nome e apelidos do segundo proxenitor son obrigatorios', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . 'anpa_socios';

		// Check if 2nd parent already exists in this family.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- family-scoped lookup.
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, email FROM {$table} WHERE ( familia_id = %d OR id = %d ) AND id <> %d LIMIT 1",
				$familia_id,
				$familia_id,
				$caller_id
			),
			ARRAY_A
		);

		$p2_confirmar = 0; // 1.129.0: id of the row whose new address needs the confirmation email.
		if ( is_array( $existing ) ) {
			// Update existing 2nd parent row.
			$p2_update = array(
				'nome'           => $nome_val,
				'apelidos'       => $apelidos_val,
				'nif'            => $nif,
				'actualizado_en' => current_time( 'mysql' ),
			);
			$p2_format = array( '%s', '%s', '%s', '%s' );

			if ( null !== $telefono ) {
				$p2_update['telefono'] = $telefono;
				$p2_format[]           = '%s';
			}

			// Email update: check UNIQUE if non-null and different.
			if ( null !== $email ) {
				$current_email = $existing['email'] ?? null;
				if ( null === $current_email || strtolower( (string) $current_email ) !== $email ) {
					// 1.84.0: same checks as «Cambiar correo» in Xestión.
					$valida = ANPA_Socios_Cambio_Email::validar( (string) $email, (int) $existing['id'], 'p2_email' );
					if ( is_wp_error( $valida ) ) {
						return $valida;
					}
					$dup = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM {$table} WHERE email = %s AND id <> %d LIMIT 1",
							$email,
							(int) $existing['id']
						)
					);
					if ( null !== $dup ) {
						return new WP_Error( 'anpa_area_email_taken', __( 'Ese email xa está rexistrado por outro socio/a', 'anpa-socios' ), array( 'status' => 409 ) );
					}
					$reservado = ANPA_Socios_Email_Ownership::conflito_para_socio( (string) $email, 'p2_email' );
					if ( null !== $reservado ) {
						return $reservado;
					}
				}
				$p2_update['email'] = $email;
				$p2_format[]        = '%s';
				// 1.129.0: a new or changed address of the second parent has to be confirmed by them.
				if ( null === $current_email || '' === (string) $current_email || strtolower( (string) $current_email ) !== $email ) {
					$p2_update['email_sen_confirmar'] = 1;
					$p2_format[]                      = '%d';
					$p2_confirmar                     = (int) $existing['id'];
				}
			}

			// 1.84.0: a changed 2nd-parent email and the rows that follow it go together.
			$p2_cambia = isset( $p2_update['email'] ) && ! empty( $existing['email'] ) && strtolower( (string) $existing['email'] ) !== (string) $p2_update['email'];
			if ( $p2_cambia ) {
				$wpdb->query( 'START TRANSACTION' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- family-scoped update.
			self::clear_db_error();
			$wpdb->update(
				$table,
				$p2_update,
				array( 'id' => (int) $existing['id'] ), // Found inside the caller's family just above.
				$p2_format,
				array( '%d' )
			);
			if ( '' !== (string) $wpdb->last_error || ( $p2_cambia && ! ANPA_Socios_Cambio_Email::aplicar( (string) $existing['email'], (string) $p2_update['email'], $familia_id ) ) ) {
				if ( $p2_cambia ) {
					$wpdb->query( 'ROLLBACK' );
				}
				return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
			}
			if ( $p2_cambia ) {
				$wpdb->query( 'COMMIT' );
			}
		} else {
			// Create new 2nd parent row (secundario, email may be NULL).
			// Check UNIQUE on email if provided.
			if ( null !== $email ) {
				$dup = $wpdb->get_var(
					$wpdb->prepare( "SELECT id FROM {$table} WHERE email = %s LIMIT 1", $email )
				);
				if ( null !== $dup ) {
					return new WP_Error( 'anpa_area_email_taken', __( 'Ese email xa está rexistrado por outro socio/a', 'anpa-socios' ), array( 'status' => 409 ) );
				}
				$reservado = ANPA_Socios_Email_Ownership::conflito_para_socio( (string) $email, 'p2_email' );
				if ( null !== $reservado ) {
					return $reservado;
				}
			}

			$insert_data = array(
				'nome'           => $nome_val,
				'apelidos'       => $apelidos_val,
				'nif'            => $nif,
				'telefono'       => $telefono,
				'email'          => $email,
				'familia_id'     => $familia_id,
				'rol_familia'    => 'secundario',
				'rol'            => 'socio',
				'estado'         => 'activo',
				'creado_en'      => current_time( 'mysql' ),
				'actualizado_en' => current_time( 'mysql' ),
			);
			$insert_format = array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' );
			// 1.129.0: a new second parent's address has to be confirmed by them.
			if ( null !== $email ) {
				$insert_data['email_sen_confirmar'] = 1;
				$insert_format[]                    = '%d';
			}

			// email may be NULL — handle null format.
			if ( null === $email ) {
				$insert_data['email'] = null;
				// wpdb handles null values.
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- family-scoped insert.
			self::clear_db_error();
			$wpdb->insert( $table, $insert_data, $insert_format );
			if ( '' !== (string) $wpdb->last_error ) {
				return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
			}
			if ( null !== $email ) {
				$p2_confirmar = (int) $wpdb->insert_id;
			}
		}

		// 1.129.0: the confirmation email (the only one that address gets until it confirms).
		if ( $p2_confirmar > 0 && null !== $email ) {
			ANPA_Socios_Confirmacion_P2::enviar( $p2_confirmar, (string) $email, (string) $nome_val );
		}

		return true;
	}

	/**
	 * Handles DELETE /area/me/session.
	 *
	 * @since  1.1.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_delete_session( WP_REST_Request $request ) {
		$session_id = (int) $request->get_param( '_anpa_area_session_id' );
		if ( $session_id <= 0 ) {
			return self::invalid_session_error();
		}

		self::delete_session_row( ANPA_Socios_DB::tabela_sesions(), $session_id );

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Returns a generic invalid-session error.
	 *
	 * @since  1.1.0
	 * @return WP_Error
	 */
	private static function invalid_session_error(): WP_Error {
		return new WP_Error(
			'anpa_area_invalid',
			'Sesión inválida ou caducada',
			array( 'status' => 401 )
		);
	}

	/**
	 * WordPress-boundary auth key provider for pure session helpers.
	 *
	 * @since  1.1.0
	 * @return string
	 */
	private static function auth_key(): string {
		return wp_salt( 'auth' );
	}

	/**
	 * Clears wpdb's last error before a query whose result is checked.
	 *
	 * @since  1.1.0
	 * @return void
	 */
	private static function clear_db_error(): void {
		global $wpdb;

		$wpdb->last_error = '';
	}

	/**
	 * Extracts the member-area token from the custom request header.
	 *
	 * @since  1.1.0
	 * @deprecated 1.4.0 Use get_session_token() instead.
	 * @param  WP_REST_Request $request Incoming request.
	 * @return string
	 */
	private static function get_area_token( WP_REST_Request $request ): string {
		return self::get_session_token( $request, 'X-Anpa-Area-Token' );
	}

	/**
	 * Returns the current request IP using REMOTE_ADDR only.
	 *
	 * @since  1.1.0
	 * @return string
	 */
	private static function get_request_ip(): string {
		if ( empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}

	/**
	 * Returns the current request User-Agent.
	 *
	 * @since  1.1.0
	 * @return string
	 */
	private static function get_user_agent(): string {
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) );
	}

	/**
	 * Applies a transient-backed rate limit for the current request IP.
	 *
	 * @since  1.1.0
	 * @param  string $prefix         Transient key prefix.
	 * @param  int    $max            Maximum requests inside the window.
	 * @param  int    $window_seconds Window size in seconds.
	 * @param  bool   $registrar      1.128.0: false = only check, do not count this request.
	 * @return bool
	 */
	private static function consume_rate_limit( string $prefix, int $max, int $window_seconds, bool $registrar = true ): bool {
		$ip  = self::get_request_ip();
		$key = $prefix . ANPA_Socios_Ip::chave( $ip ); // 1.117.0: IPv6 grouped by /64.

		// 1.129.0: read, check and write as one step (shared named lock).
		return (bool) ANPA_Socios_Rate_Limiter::baixo_bloqueo( $key, static function () use ( $key, $max, $window_seconds, $registrar ): bool {
			$now       = time();
			$stored    = get_transient( $key );
			$history   = is_array( $stored ) ? array_map( 'intval', $stored ) : array();
			$permitted = ANPA_Socios_Rate_Limiter::permitir( $history, $max, $window_seconds, $now );

			if ( ! $permitted ) {
				return false;
			}
			if ( ! $registrar ) {
				return true;
			}

			$history[] = $now;
			set_transient( $key, $history, $window_seconds );

			return true;
		} );
	}

	/**
	 * Loads an active socio profile by email.
	 *
	 * @since  1.1.0
	 * @param  string $email Socio email.
	 * @return array<string,string>|WP_Error|null
	 */
	private static function get_active_profile_by_email( string $email ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'anpa_socios';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct lookup by email checks the authoritative socio state.
		self::clear_db_error();
		$profile = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, email, nome, apelidos, nif, telefono, estado, rol, familia_id, rol_familia, baixa_estado, baixa_solicitada_en, creado_en, actualizado_en, email_sen_confirmar FROM {$table_name} WHERE email = %s LIMIT 1",
				$email
			),
			ARRAY_A
		);

		if ( '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		if ( ! is_array( $profile ) || 'activo' !== (string) $profile['estado'] ) {
			return null;
		}
		// 1.129.0: a second parent whose address is not confirmed has no session and no login.
		if ( 1 === (int) ( $profile['email_sen_confirmar'] ?? 0 ) ) {
			return null;
		}

		return array_map( 'strval', $profile );
	}

	/**
	 * Deletes a session row by id (socio sessions table).
	 *
	 * @since  1.1.0
	 * @deprecated 1.4.0 Use delete_session_row() instead.
	 * @param  int $session_id Session row id.
	 * @return void
	 */
	private static function delete_session_by_id( int $session_id ): void {
		self::delete_session_row( ANPA_Socios_DB::tabela_sesions(), $session_id );
	}

	/**
	 * Returns the authenticated profile attached by the permission callback.
	 *
	 * @since  1.1.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return array<string,string>|null
	 */
	private static function request_profile( WP_REST_Request $request ): ?array {
		$profile = $request->get_param( '_anpa_area_profile' );

		return is_array( $profile ) ? $profile : null;
	}

	/**
	 * Returns the current request profile formatted for API output.
	 *
	 * @since  1.1.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return array<string,string>
	 */
	private static function response_profile( WP_REST_Request $request ): array {
		$profile = self::request_profile( $request );

		return self::format_profile( is_array( $profile ) ? $profile : array() );
	}

	/**
	 * Formats a socio profile for REST responses.
	 *
	 * @since  1.1.0
	 * @param  array<string,string> $profile Raw DB row.
	 * @return array<string,mixed>
	 */
	private static function format_profile( array $profile ): array {
		$formatted = array(
			'email'          => isset( $profile['email'] ) ? (string) $profile['email'] : '',
			'nome'           => isset( $profile['nome'] ) ? (string) $profile['nome'] : '',
			'apelidos'       => isset( $profile['apelidos'] ) ? (string) $profile['apelidos'] : '',
			'telefono'       => isset( $profile['telefono'] ) ? (string) $profile['telefono'] : '',
			'nif'            => isset( $profile['nif'] ) ? (string) $profile['nif'] : '',
			'estado'         => isset( $profile['estado'] ) ? (string) $profile['estado'] : '',
			'rol'            => isset( $profile['rol'] ) ? (string) $profile['rol'] : 'socio',
			'rol_familia'    => isset( $profile['rol_familia'] ) && 'secundario' === (string) $profile['rol_familia'] ? 'secundario' : 'principal',
			'baixa_estado'   => isset( $profile['baixa_estado'] ) ? (string) $profile['baixa_estado'] : 'none',
			'creado_en'      => isset( $profile['creado_en'] ) ? (string) $profile['creado_en'] : '',
			'actualizado_en' => isset( $profile['actualizado_en'] ) ? (string) $profile['actualizado_en'] : '',
		);

		// Resolve the 2nd parent from the same family.
		$segundo = self::resolve_segundo_proxenitor( $profile );
		$formatted['segundo_proxenitor'] = $segundo;

		return $formatted;
	}

	/**
	 * Resolves the second parent in the same family, or null if none exists.
	 *
	 * Family-scoped: looks for the OTHER member of the same familia_id.
	 * Never exposes members outside the caller's family.
	 *
	 * @since  1.35.2
	 * @param  array<string,string> $profile Caller's profile (must include id, familia_id).
	 * @return array<string,string|null>|null
	 */
	private static function resolve_segundo_proxenitor( array $profile ): ?array {
		$caller_id  = (int) ( $profile['id'] ?? 0 );
		$familia_id = (int) ( $profile['familia_id'] ?? 0 );

		if ( $caller_id <= 0 ) {
			return null;
		}
		if ( $familia_id <= 0 ) {
			$familia_id = $caller_id;
		}

		global $wpdb;

		$table = $wpdb->prefix . 'anpa_socios';

		// The other family member: same familia_id but different id.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- family-scoped lookup.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, nome, apelidos, email, nif, telefono, email_sen_confirmar
				 FROM {$table}
				 WHERE ( familia_id = %d OR id = %d )
				   AND id <> %d
				 LIMIT 1",
				$familia_id,
				$familia_id,
				$caller_id
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		return array(
			'id'       => (string) $row['id'],
			'nome'     => (string) ( $row['nome'] ?? '' ),
			'apelidos' => (string) ( $row['apelidos'] ?? '' ),
			'email'    => null !== $row['email'] ? (string) $row['email'] : null,
			'nif'      => (string) ( $row['nif'] ?? '' ),
			'telefono' => (string) ( $row['telefono'] ?? '' ),
			// 1.129.0: «pendente de confirmar» (the first parent's area shows it and offers the resend).
			'email_sen_confirmar' => 1 === (int) ( $row['email_sen_confirmar'] ?? 0 ),
		);
	}
}
