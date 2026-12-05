<?php
/**
 * REST endpoints for the empresa authenticated surface.
 *
 * Reuses the canonical session validator from ANPA_Socios_Area_REST
 * with an empresa-specific session context (different table, header,
 * and principal lookup). No weaker gate is introduced.
 *
 * @since  1.4.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles the empresa REST endpoints.
 *
 * @since 1.4.0
 */
class ANPA_Socios_Empresa_REST {

	/**
	 * REST namespace shared by the anpa-socios plugin.
	 *
	 * @since 1.4.0
	 * @var string
	 */
	const REST_NAMESPACE = 'anpa-socios/v1';

	/**
	 * Registers all empresa routes.
	 *
	 * @since  1.4.0
	 * @return void
	 */
	public static function register_routes(): void {
		// 1.127.0: no routes while the module is off (as the collaborators module).
		if ( ! ANPA_Socios_Extraescolares_Modulo::activo() ) {
			return;
		}
		// 1.103.0: token-authenticated JSON must not be stored by caches.
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'engadir_no_store' ), 10, 3 );

		register_rest_route(
			self::REST_NAMESPACE,
			'/empresa/solicitar-codigo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_solicitar_codigo' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'email'   => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
					'website' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'_ts'     => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/empresa/session',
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

		// 1.129.0: the magic link of the login email (POST only: a GET never consumes it).
		register_rest_route(
			self::REST_NAMESPACE,
			'/empresa/enlace',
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

		register_rest_route(
			self::REST_NAMESPACE,
			'/empresa/me',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_get_me' ),
				'permission_callback' => array( __CLASS__, 'permission_empresa' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/empresa/me/session',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'handle_delete_session' ),
				'permission_callback' => array( __CLASS__, 'permission_empresa' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/empresa/me/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_export' ),
				'permission_callback' => array( __CLASS__, 'permission_empresa' ),
			)
		);
	}

	/**
	 * Whether a REST route belongs to the plugin's namespaces, whose
	 * responses carry personal data for sessions WordPress does not know.
	 *
	 * @since  1.103.0
	 * @param  string $route Request route, e.g. '/anpa-socios/v1/area/me'.
	 * @return bool
	 */
	public static function ruta_sen_cache( string $route ): bool {
		foreach ( array( '/anpa-socios/v1', '/anpa/v1' ) as $ns ) {
			if ( $route === $ns || 0 === strpos( $route, $ns . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * rest_post_dispatch: adds `Cache-Control: no-store, private` to the
	 * plugin's responses unless they already set Cache-Control.
	 *
	 * @since  1.103.0
	 * @param  mixed           $response Response.
	 * @param  WP_REST_Server  $server   Server.
	 * @param  WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function engadir_no_store( $response, $server, $request ) {
		if ( ! $response instanceof WP_HTTP_Response || ! $request instanceof WP_REST_Request ) {
			return $response;
		}
		if ( ! self::ruta_sen_cache( (string) $request->get_route() ) ) {
			return $response;
		}
		foreach ( array_keys( $response->get_headers() ) as $name ) {
			if ( 0 === strcasecmp( (string) $name, 'Cache-Control' ) ) {
				return $response;
			}
		}
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	// ──────────────────────────────────────────────
	// Permission gate
	// ──────────────────────────────────────────────

	/**
	 * Permission callback for authenticated empresa endpoints.
	 *
	 * Delegates to the canonical session authenticator with the empresa
	 * session context. On success stashes the session id and active
	 * empresa profile on the request.
	 *
	 * @since  1.4.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return true|WP_Error
	 */
	public static function permission_empresa( WP_REST_Request $request ) {
		$auth = ANPA_Socios_Area_REST::authenticate_area_session(
			$request,
			'anpa_empresa_me_rl_',
			self::empresa_session_context()
		);
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$request->set_param( '_anpa_empresa_session_id', $auth['session_id'] );
		$request->set_param( '_anpa_empresa_profile', $auth['profile'] );

		return true;
	}

	/**
	 * Returns the empresa session context descriptor for the canonical
	 * session authenticator.
	 *
	 * @since  1.4.0
	 * @return array{table:string,token_header:string,principal:callable}
	 */
	private static function empresa_session_context(): array {
		return array(
			'table'        => ANPA_Socios_DB::tabela_sesions_empresas(),
			'token_header' => 'X-Anpa-Empresa-Token',
			'principal'    => array( __CLASS__, 'load_active_empresa' ),
		);
	}

	/**
	 * Loads an active empresa profile by email.
	 *
	 * Used as the principal callable by the session authenticator.
	 * Returns null when no active empresa exists (generic 401 by the
	 * authenticator — never reveals empresa membership).
	 *
	 * @since  1.4.0
	 * @param  string $email Empresa email.
	 * @return array<string,mixed>|WP_Error|null
	 */
	public static function load_active_empresa( string $email ) {
		global $wpdb;

		// 1.56.0: the canteen account is not a row in anpa_empresas; it is the email set in Axustes.
		if ( ANPA_Socios_Config::is_comedor_email( $email ) ) {
			return self::comedor_profile( $email );
		}

		$table_name = ANPA_Socios_DB::tabela_empresas();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- direct lookup by email checks authoritative empresa state.
		$wpdb->last_error = '';
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, nome, email, responsable, telefono, url_web, estado FROM {$table_name} WHERE email = %s LIMIT 1",
				$email
			),
			ARRAY_A
		);

		if ( '' !== (string) $wpdb->last_error ) {
			return new WP_Error( 'anpa_area_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		if ( ! is_array( $row ) || 'activo' !== (string) $row['estado'] ) {
			return null;
		}

		return $row;
	}

	/**
	 * Synthetic principal for the canteen account (1.56.0). id 0 = every company.
	 *
	 * @param  string $email Configured canteen email.
	 * @return array<string,mixed>
	 */
	public static function comedor_profile( string $email ): array {
		return array(
			'id'          => 0,
			'nome'        => __( 'Comedor escolar', 'anpa-socios' ),
			'email'       => strtolower( trim( $email ) ),
			'responsable' => '',
			'telefono'    => '',
			'url_web'     => '',
			'estado'      => 'activo',
			'tipo'        => 'comedor',
		);
	}

	/**
	 * @param  array<string,mixed>|null $profile Authenticated principal.
	 * @return bool True for the canteen account.
	 */
	public static function is_comedor_profile( $profile ): bool {
		return is_array( $profile ) && 'comedor' === (string) ( $profile['tipo'] ?? '' );
	}

	// ──────────────────────────────────────────────
	// Handlers
	// ──────────────────────────────────────────────

	/**
	 * Handles POST /empresa/solicitar-codigo — empresa passwordless code request.
	 *
	 * Mirrors the privacy and storage contract of anpa-verificacion's
	 * handle_solicitar_codigo (same shared table `wp_anpa_codigos_verificacion`
	 * consumed by `anpa/v1/verificar-codigo`). Key guarantees:
	 *  - Table-based rate limit: 10 codes per email+IP per hour (1.78.0).
	 *  - Active empresa lookup (WHERE estado='activo').
	 *  - Invalidate old unused codes before inserting a new one.
	 *  - Bcrypt hash stored (compatible with password_verify).
	 *  - Dummy bcrypt on not-found path to equalise timing.
	 *  - Always returns generic 200 (no information leak).
	 *
	 * @since  1.4.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_solicitar_codigo( WP_REST_Request $request ) {
		global $wpdb;

		$email = (string) $request->get_param( 'email' );

		// Step 1: validate email format.
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', 'Email non válido', array( 'status' => 400 ) );
		}

		// Anti-bot: honeypot + time-trap. On detection, return the same
		// generic success response (no oracle — indistinguishable from real).
		$honeypot  = (string) $request->get_param( 'website' );
		$ts_raw    = $request->get_param( '_ts' );
		$render_ts = is_numeric( $ts_raw ) ? (int) $ts_raw : null;
		if ( ! ANPA_Socios_Antibot::passes( $honeypot, $render_ts, time() ) ) {
			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => 'Se o email está rexistrado, recibirás un código en breve',
				),
				200
			);
		}

		$tabela_codigos = $wpdb->prefix . 'anpa_codigos_verificacion';
		$ip             = self::get_request_ip();

		// Step 2: table-based rate limit — 10 codes/h by email+IP (1.78.0).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- rate-limit query on shared codes table.
		$timestamps = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT UNIX_TIMESTAMP(creado_en) FROM {$tabela_codigos} "
				. 'WHERE email = %s AND ip = %s '
				. 'AND creado_en >= DATE_SUB(NOW(), INTERVAL 1 HOUR)',
				$email,
				$ip
			)
		);
		$timestamps = array_map( 'intval', is_array( $timestamps ) ? $timestamps : array() );

		// 1.102.0: also a cap per address across every IP.
		if ( ! ANPA_Socios_Rate_Limiter::permitir( $timestamps, ANPA_Socios_Rate_Limiter::INTENTOS_ACCESO_HORA, 3600 ) || ANPA_Socios_Verificacion_REST::limite_email_superado( $email ) || ! ANPA_Socios_Acceso::consumir_ip( $ip ) ) {
			// 1.130.0: also the per-IP cap across addresses (the member flow's, ANPA_Socios_Acceso::consumir_ip).
			// Rate-limited: return the same generic response (no info leak).
			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => 'Se o email está rexistrado, recibirás un código en breve',
				),
				200
			);
		}

		// Step 3: look up active empresa.
		$empresa_table = ANPA_Socios_DB::tabela_empresas();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- lookup by email for empresa existence.
		$empresa = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id FROM {$empresa_table} WHERE email = %s AND estado = %s LIMIT 1",
				$email,
				'activo'
			)
		);

		if ( ! $empresa && ANPA_Socios_Config::is_comedor_email( $email ) ) {
			// 1.56.0: canteen account (Axustes) — same code path as a company.
			$empresa = (object) array( 'id' => 0 );
		}

		if ( $empresa ) {
			// Step 4: real path — active empresa found.
			// Invalidate old unused codes for this email.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- invalidate prior codes.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$tabela_codigos} SET usado = 1 WHERE email = %s AND usado = 0",
					$email
				)
			);

			$codigo = ANPA_Socios_Codigo_Generator::generate();
			$hash   = ANPA_Socios_Codigo_Generator::hash_code( $codigo );
			$expira = gmdate( 'Y-m-d H:i:s', ANPA_Socios_Codigo_Generator::expiry( time() ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- INSERT verification code row.
			$inserted = $wpdb->insert(
				$tabela_codigos,
				array(
					'email'       => $email,
					'codigo_hash' => $hash,
					'expira_en'   => $expira,
					'intentos'    => 0,
					'usado'       => 0,
					'ip'          => $ip,
				),
				array( '%s', '%s', '%s', '%d', '%d', '%s' )
			);

			if ( false !== $inserted ) {
				// 1.129.0: the link of this code (one record with it).
				$enlace = ANPA_Socios_Enlace::para_codigo( $email, (int) $wpdb->insert_id, ANPA_Socios_Codigo_Generator::expiry( time() ), 'empresa' );
				// 1.130.0: the mail goes out after the answer, so this path takes the time of the dummy one.
				ANPA_Socios_Acceso::enviar_tras_resposta( $email, $codigo, 'empresa', $enlace );
			}
		} else {
			// Step 5: dummy path — one bcrypt to match timing.
			ANPA_Socios_Codigo_Generator::hash_code( ANPA_Socios_Codigo_Generator::generate() );
		}

		// Step 6: generic success response (both paths).
		return new WP_REST_Response(
			array(
				'success' => true,
				'message' => 'Se o email está rexistrado, recibirás un código en breve',
			),
			200
		);
	}

	/**
	 * Handles POST /empresa/enlace — 1.129.0: the magic link of the login email, as
	 * entering the code does (ANPA_Socios_Acceso::abrir_enlace uses up the code and
	 * checks the same limits), then the company session is issued like /empresa/session.
	 *
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_enlace( WP_REST_Request $request ) {
		$email = ANPA_Socios_Acceso::abrir_enlace( (string) $request->get_param( 'token' ), self::get_request_ip(), 'empresa' );
		if ( is_wp_error( $email ) ) {
			return $email;
		}
		$profile = self::load_active_empresa( $email );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		if ( null === $profile ) {
			return new WP_Error( 'anpa_enlace_invalido', __( 'A ligazón non é válida ou xa non se pode usar. Pide un código novo.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$result = ANPA_Socios_Area_REST::issue_session( ANPA_Socios_DB::tabela_sesions_empresas(), (string) $profile['email'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			array(
				'session_token' => $result['session_token'],
				'expires_in'    => $result['expires_in'],
				'max_uses'      => $result['max_uses'],
				'email'         => (string) $profile['email'],
				'nome'          => (string) $profile['nome'],
			),
			200
		);
	}

	/**
	 * Handles POST /empresa/session — passwordless login for empresa.
	 *
	 * Reuses the Fase 1 email→code→token chain. The Fase 1 transient
	 * binds the token to an email; we verify the email belongs to an
	 * active empresa before issuing the session.
	 *
	 * NOTE (UX follow-up): the code-request email currently uses socio
	 * "alta"-worded copy. A neutral subject/body should be added in a
	 * future UX PR (non-blocking, non-auth).
	 *
	 * @since  1.4.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_create_session( WP_REST_Request $request ) {
		// 1.128.0: as in the member area, only a token that does not open a session counts
		// against the limit (10/h per network).
		if ( ! self::consume_rate_limit( 'anpa_empresa_session_rl_', 10, HOUR_IN_SECONDS, false ) ) {
			return new WP_Error( 'anpa_area_rate_limited', __( 'Demasiadas solicitudes', 'anpa-socios' ), array( 'status' => 429 ) );
		}

		$fase1_token = sanitize_text_field( (string) $request->get_param( 'token' ) );
		$email       = get_transient( ANPA_Socios_Area_Session::chave_token_fase1( $fase1_token ) );
		if ( false === $email || ! is_string( $email ) || '' === $email ) {
			self::consume_rate_limit( 'anpa_empresa_session_rl_', 10, HOUR_IN_SECONDS );
			return self::invalid_session_error();
		}

		$profile = self::load_active_empresa( $email );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		if ( null === $profile ) {
			self::consume_rate_limit( 'anpa_empresa_session_rl_', 10, HOUR_IN_SECONDS );
			return self::invalid_session_error();
		}

		$result = ANPA_Socios_Area_REST::issue_session(
			ANPA_Socios_DB::tabela_sesions_empresas(),
			(string) $profile['email']
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		delete_transient( ANPA_Socios_Area_Session::chave_token_fase1( $fase1_token ) );

		return new WP_REST_Response(
			array(
				'session_token' => $result['session_token'],
				'expires_in'    => $result['expires_in'],
				'max_uses'      => $result['max_uses'],
				'email'         => (string) $profile['email'],
				'nome'          => (string) $profile['nome'],
			),
			200
		);
	}

	/**
	 * Handles GET /empresa/me.
	 *
	 * @since  1.4.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function handle_get_me( WP_REST_Request $request ): WP_REST_Response {
		$profile = $request->get_param( '_anpa_empresa_profile' );
		$profile = is_array( $profile ) ? $profile : array();
		$out     = ANPA_Socios_Empresa_View::public_empresa( $profile );

		// 1.55.0: the panel shows the company's offer and pupils for the active course.
		global $wpdb;
		$empresa_id = (int) ( $profile['id'] ?? 0 );
		$curso      = ANPA_Socios_Curso_Activo::get();
		$out['url_web']       = (string) ( $profile['url_web'] ?? '' );
		$out['curso_escolar'] = (string) $curso;
		$out['actividades']   = array();
		$out['alumnos']       = array();
		$out['totais']        = array( 'activo' => 0, 'lista_espera' => 0, 'oferta' => 0, 'baixa_solicitada' => 0, 'pendente_aprobacion' => 0, 'baixa' => 0 );
		// 1.60.0: trimester + enrolment window, so the reader knows whether the list can still change.
		$out['matriculas']    = ANPA_Socios_Matricula_Gate::aviso_listado(
			null !== $curso ? ANPA_Socios_Matricula_Gate_Repo::para_curso( (string) $curso ) : ANPA_Socios_Matricula_Gate::avaliar( null, array() )
		);
		// 1.56.0: the canteen account sees every company (empresa_id 0) and only active enrolments.
		$comedor       = self::is_comedor_profile( $profile );
		$out['tipo']   = $comedor ? 'comedor' : 'empresa';
		if ( ( $empresa_id > 0 || $comedor ) && null !== $curso ) {
			$act_t = ANPA_Socios_DB::tabela_actividades();
			$gru_t = ANPA_Socios_DB::tabela_grupos();
			$mat_t = ANPA_Socios_DB::tabela_matriculas();
			$emp_t = ANPA_Socios_DB::tabela_empresas();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- scoped to the authenticated company.
			$grupos = $wpdb->get_results( $wpdb->prepare(
				"SELECT a.id AS actividad_id, a.nome AS actividade, a.estado AS actividade_estado, COALESCE(e.nome, '') AS empresa_nome, g.id AS grupo_id, g.nome AS grupo, g.horario, g.franxa, g.dias, g.estado AS grupo_estado, g.min_pupilos, g.max_pupilos,
				        SUM(m.estado = 'activo') AS activos, SUM(m.estado = 'lista_espera') AS lista_espera, SUM(m.estado = 'oferta') AS ofertas, SUM(m.estado = 'baixa_solicitada') AS baixas_solicitadas, SUM(m.estado = 'pendente_aprobacion') AS pendentes, SUM(m.estado = 'baixa') AS baixas
				 FROM {$act_t} a
				 INNER JOIN {$gru_t} g ON g.actividad_id = a.id AND g.curso_escolar = %s
				 LEFT JOIN {$mat_t} m ON m.grupo_id = g.id
				 LEFT JOIN {$emp_t} e ON e.id = a.empresa_id
				 WHERE ( %d = 0 OR a.empresa_id = %d )
				 GROUP BY a.id, g.id
				 ORDER BY a.nome, g.nome",
				$curso,
				$empresa_id,
				$empresa_id
			), ARRAY_A );
			$acts = array();
			foreach ( is_array( $grupos ) ? $grupos : array() as $g ) {
				$aid = (int) $g['actividad_id'];
				if ( ! isset( $acts[ $aid ] ) ) {
					$acts[ $aid ] = array( 'id' => $aid, 'nome' => (string) $g['actividade'], 'estado' => (string) $g['actividade_estado'], 'empresa' => (string) $g['empresa_nome'], 'grupos' => array() );
				}
				$acts[ $aid ]['grupos'][] = array(
					'id'            => (int) $g['grupo_id'],
					'nome'          => (string) $g['grupo'],
					'horario_label' => ANPA_Socios_Grupo_Serie::horario_label( (string) $g['horario'] ),
					'franxa'        => (string) $g['franxa'],
					'dias'          => (string) $g['dias'],
					'estado'        => (string) $g['grupo_estado'],
					'estado_label'  => ANPA_Socios_Grupo_Serie::estado_label( (string) $g['grupo_estado'] ),
					'min_pupilos'   => (int) $g['min_pupilos'],
					'max_pupilos'   => (int) $g['max_pupilos'],
					'activos'       => (int) $g['activos'],
					'lista_espera'  => (int) $g['lista_espera'],
					'ofertas'       => (int) $g['ofertas'],
					'baixas_solicitadas' => (int) $g['baixas_solicitadas'],
					'pendentes'     => (int) $g['pendentes'],
					'baixas'        => (int) $g['baixas'],
				);
			}
			$out['actividades'] = array_values( $acts );
			$rows = ANPA_Socios_Alumnos_Export::rows_panel_empresa( $empresa_id, $curso, $comedor );
			foreach ( is_array( $rows ) ? $rows : array() as $r ) {
				$estado = (string) $r['estado'];
				if ( isset( $out['totais'][ $estado ] ) ) {
					$out['totais'][ $estado ]++;
				}
				$out['alumnos'][] = array(
					'actividade' => (string) $r['actividade_nome'],
					'grupo'      => (string) $r['grupo_nome'],
					'horario'    => ANPA_Socios_Grupo_Serie::horario_label( (string) $r['horario'] ),
					'franxa'     => (string) $r['franxa'],
					'dias'       => (string) $r['dias'],
					'nome'       => (string) $r['nome'],
					'apelidos'   => (string) $r['apelidos'],
					'curso'      => (string) $r['curso'],
					'aula'       => (string) $r['aula'],
					'estado'     => $estado,
					'trimestre'  => (int) $r['trimestre'],
					// 1.93.0: when a baixa took (or takes) effect, and the state as the export shows it.
					'baixa_efectiva' => (string) ( $r['baixa_efectiva'] ?? '' ),
					'estado_label'   => ANPA_Socios_Listado_Empresa::estado_fila( $r ),
					// 1.70.0: both parents' contact (the 2nd one empty when the family has none).
					'proxenitor1_nome'     => (string) ( $r['proxenitor1_nome'] ?? '' ),
					'proxenitor1_apelidos' => (string) ( $r['proxenitor1_apelidos'] ?? '' ),
					'proxenitor1_telefono' => (string) ( $r['proxenitor1_telefono'] ?? '' ),
					'proxenitor1_email'    => (string) ( $r['proxenitor1_email'] ?? '' ),
					'proxenitor2_nome'     => (string) ( $r['proxenitor2_nome'] ?? '' ),
					'proxenitor2_apelidos' => (string) ( $r['proxenitor2_apelidos'] ?? '' ),
					'proxenitor2_telefono' => (string) ( $r['proxenitor2_telefono'] ?? '' ),
					'proxenitor2_email'    => (string) ( $r['proxenitor2_email'] ?? '' ),
					// 1.56.0: options and authorisations chosen by the family.
					'empresa'                    => (string) ( $r['empresa_nome'] ?? '' ),
					'autorizacion_comedor'       => (string) ( $r['autorizacion_comedor'] ?? 'na' ),
					'tarde_transicion'           => (string) ( $r['tarde_transicion'] ?? 'na' ),
					'tardes_divertidas_continua' => (int) ( $r['tardes_divertidas_continua'] ?? 0 ),
					'recollida_autorizada'       => (int) ( $r['recollida_autorizada'] ?? 0 ),
					'cesion_datos_empresa'       => (int) ( $r['cesion_datos_empresa'] ?? 0 ),
				);
			}
		}

		return new WP_REST_Response( $out, 200 );
	}

	/**
	 * Handles DELETE /empresa/me/session — logout.
	 *
	 * @since  1.4.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_delete_session( WP_REST_Request $request ) {
		$session_id = (int) $request->get_param( '_anpa_empresa_session_id' );
		if ( $session_id <= 0 ) {
			return self::invalid_session_error();
		}

		ANPA_Socios_Area_REST::delete_session_row(
			ANPA_Socios_DB::tabela_sesions_empresas(),
			$session_id
		);

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Handles GET /empresa/me/export.
	 *
	 * Returns a CSV file with all active alumnos enrolled in activities
	 * owned by this empresa.
	 *
	 * @since  1.5.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_export( WP_REST_Request $request ) {
		$profile    = $request->get_param( '_anpa_empresa_profile' );
		$empresa_id = is_array( $profile ) && isset( $profile['id'] ) ? (int) $profile['id'] : 0;

		// 1.56.1: the canteen account has id 0 on purpose (every company).
		if ( $empresa_id <= 0 && ! self::is_comedor_profile( $profile ) ) {
			return new WP_Error( 'anpa_empresa_db_error', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		// 1.74.0: spreadsheet in the panel's format — one file per activity for a company,
		// the complete list for the canteen.
		if ( 'ods' === sanitize_key( (string) $request->get_param( 'formato' ) ) ) {
			return self::export_ods( $request, is_array( $profile ) ? $profile : array(), $empresa_id );
		}

		// 1.55.0: ?ambito=activos (default) | todos — the current course's groups only.
		$ambito  = sanitize_key( (string) $request->get_param( 'ambito' ) );
		$comedor = self::is_comedor_profile( $profile );
		// 1.56.0: the canteen list is always the full active list (never baixas), across every company.
		$todos   = ! $comedor && ( 'todos' === $ambito );
		$rows    = ANPA_Socios_Alumnos_Export::rows_panel_empresa( $empresa_id, ANPA_Socios_Curso_Activo::get(), ! $todos );
		if ( null === $rows ) {
			return new WP_Error( 'anpa_empresa_db_error', 'Erro interno ao exportar', array( 'status' => 500 ) );
		}

		$columns  = $comedor ? ANPA_Socios_Alumnos_Export::columns_panel_comedor() : ANPA_Socios_Alumnos_Export::columns_panel_empresa();
		$csv      = ANPA_Socios_Csv::document( $columns, $rows );
		$filename = $comedor ? 'alumnos-comedor.csv' : ( $todos ? 'alumnos-empresa-todos.csv' : 'alumnos-empresa-activos.csv' );

		// Audit the export action.
		$empresa_email = is_array( $profile ) && isset( $profile['email'] ) ? (string) $profile['email'] : '';
		ANPA_Socios_Admin_Shared::write_audit_actor(
			$empresa_email,
			'empresa',
			'export',
			(string) count( $rows ),
			$comedor ? 'export_alumnos_comedor' : ( $todos ? 'export_alumnos_empresa_todos' : 'export_alumnos_empresa' )
		);

		$response = new WP_REST_Response( null, 200 );
		$response->set_headers( array(
			'Content-Type'        => 'text/csv; charset=utf-8',
			'Content-Disposition' => 'attachment; filename="' . $filename . '"',
			'Content-Length'      => (string) strlen( $csv ),
			'Cache-Control'       => 'no-store',
		) );

		// Override REST JSON serialization: send raw CSV via filter.
		add_filter( 'rest_pre_serve_request', function ( $served, $result ) use ( $csv ) {
			if ( $result instanceof WP_HTTP_Response ) {
				$headers = $result->get_headers();
				if ( isset( $headers['Content-Type'] ) && 0 === strpos( $headers['Content-Type'], 'text/csv' ) ) {
					foreach ( $headers as $key => $value ) {
						header( "$key: $value" );
					}
					echo $csv;
					return true;
				}
			}
			return $served;
		}, 10, 2 );

		return $response;
	}

	/**
	 * GET /empresa/me/export?formato=ods[&actividad_id=N] (1.74.0).
	 *
	 * Company: one activity of its own (404 otherwise), every state, as the panel
	 * shows it. Canteen: every company's active pupils. File name: «Empresa -
	 * Actividade - data.ods» / «Comedor - Listado completo - data.ods».
	 *
	 * @param  WP_REST_Request     $request    Incoming request.
	 * @param  array<string,mixed> $profile    Authenticated principal.
	 * @param  int                 $empresa_id Company id (0 for the canteen).
	 * @return WP_REST_Response|WP_Error
	 */
	private static function export_ods( WP_REST_Request $request, array $profile, int $empresa_id ) {
		global $wpdb;
		$comedor = self::is_comedor_profile( $profile );
		$curso   = ANPA_Socios_Curso_Activo::get();
		if ( $comedor ) {
			$rows   = ANPA_Socios_Alumnos_Export::rows_panel_empresa( 0, $curso, true );
			$folla  = __( 'Listado completo', 'anpa-socios' );
			$partes = array( __( 'Comedor', 'anpa-socios' ), __( 'Listado completo', 'anpa-socios' ) );
		} else {
			$act_id = (int) $request->get_param( 'actividad_id' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- ownership check scoped to the authenticated company.
			$act = $act_id > 0 ? $wpdb->get_row( $wpdb->prepare( 'SELECT id, nome FROM ' . ANPA_Socios_DB::tabela_actividades() . ' WHERE id = %d AND empresa_id = %d', $act_id, $empresa_id ), ARRAY_A ) : null;
			if ( ! is_array( $act ) ) {
				return new WP_Error( 'anpa_empresa_actividade', __( 'Actividade non atopada', 'anpa-socios' ), array( 'status' => 404 ) );
			}
			$todas = ANPA_Socios_Alumnos_Export::rows_panel_empresa( $empresa_id, $curso, false );
			$rows  = null === $todas ? null : array_values( array_filter( $todas, static function ( array $r ) use ( $act_id ): bool {
				return (int) ( $r['actividad_id'] ?? 0 ) === $act_id;
			} ) );
			$folla  = (string) $act['nome'];
			$partes = array( (string) ( $profile['nome'] ?? '' ), (string) $act['nome'] );
		}
		if ( null === $rows ) {
			return new WP_Error( 'anpa_empresa_db_error', 'Erro interno ao exportar', array( 'status' => 500 ) );
		}
		$filas = array();
		foreach ( $rows as $r ) {
			$filas[] = ANPA_Socios_Listado_Empresa::fila( $r, $comedor );
		}
		$bytes = ANPA_Socios_Ods::documento( array( array( 'nome' => $folla, 'cabeceira' => ANPA_Socios_Listado_Empresa::cabeceira( $comedor ), 'filas' => $filas ) ) );
		if ( null === $bytes ) {
			return new WP_Error( 'anpa_empresa_ods', __( 'Non se puido xerar a folla de cálculo neste servidor. Descarga o CSV.', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		ANPA_Socios_Admin_Shared::write_audit_actor( (string) ( $profile['email'] ?? '' ), 'empresa', 'export', (string) count( $rows ), $comedor ? 'export_ods_comedor' : 'export_ods_empresa' );
		return ANPA_Socios_Descarga::resposta( $bytes, ANPA_Socios_Ods::MIME, ANPA_Socios_Listado_Empresa::nome_ficheiro( $partes, current_time( 'Y-m-d' ), 'ods' ) );
	}

	// ──────────────────────────────────────────────
	// Internal helpers
	// ──────────────────────────────────────────────

	/**
	 * Returns a generic invalid-session error.
	 *
	 * @since  1.4.0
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
	 * Applies a transient-backed rate limit for the current request IP.
	 *
	 * @since  1.4.0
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
	 * Returns the current request IP using REMOTE_ADDR only.
	 *
	 * @since  1.4.0
	 * @return string
	 */
	private static function get_request_ip(): string {
		if ( empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}
}
