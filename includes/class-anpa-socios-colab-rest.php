<?php
/**
 * Collaborators network (1.104.0): REST routes.
 *
 * - Shops sign in with email + code (own codes and sessions), propose their
 *   own data and logo and manage their own offers. The shop is always the one
 *   of the session, never of the request.
 * - The till (caixa, 1.105.0 v2) works with the shop's key in a header and
 *   the family's card code: it learns «valid family» and that family's
 *   remaining offers at this shop, nothing else.
 * - A member (area session) gets the family's permanent card.
 * - 1.106.0: anyone may check a card without being a shop (/colab/verificar:
 *   only «valid» or «not valid») and read the public list (/colab/publicas).
 *   Every check and use is logged for the admin (see
 *   ANPA_Socios_Colab_Service::rexistrar_consulta()).
 * - 1.109.0: a business applies to join (/colab/adhesion) and confirms its
 *   email with a code (/colab/adhesion/verificar); see
 *   ANPA_Socios_Colab_Captacion. The signed links of the start-of-course
 *   email come back to /colab/volver; see ANPA_Socios_Colab_Curso.
 *
 * @since  1.104.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST surface of the collaborators module.
 *
 * @since 1.104.0
 */
final class ANPA_Socios_Colab_REST {

	const NS = 'anpa-socios/v1';

	/** Shop session header. */
	const TOKEN_HEADER = 'X-Anpa-Colab-Token';

	/** Till header: the shop key from its QR (1.105.0 v2). */
	const CAIXA_HEADER = 'X-Anpa-Colab-Caixa';

	/** Wrong guesses allowed per login code. */
	const CODIGO_INTENTOS = 5;

	/** Login codes one address may be sent per hour, whatever the IP. */
	const CODIGOS_EMAIL_HORA = 10;

	/** 1.128.0: scope of the wrong-code counter, apart from the members' one. */
	const AMBITO_FALLOS = 'colab_';

	/** Till requests one shop may make in ten minutes. */
	const CAIXA_COMERCIO = 120;

	/** Till requests one IP may make in ten minutes. */
	const CAIXA_IP = 60;

	/** 1.106.0: public card checks one IP may make in ten minutes. */
	const VERIFICAR_IP = 30;

	/** 1.106.0: public list reads one IP may make in ten minutes. */
	const PUBLICAS_IP = 60;

	/** 1.109.0: reads of the application form one IP may make in ten minutes. */
	const ADHESION_LER_IP = 60;

	/** 1.109.0: applications one IP may send per hour. */
	const ADHESION_IP_HORA = 5;

	/** 1.109.0: applications one email address may send per day. */
	const ADHESION_EMAIL_DIA = 3;

	/** 1.117.0: history of the site-wide cap of new applications. */
	const TOPE_GLOBAL_TRANSIENT = 'anpa_colab_adh_global';

	/** 1.109.0: email code checks one IP may make in ten minutes. */
	const ADHESION_VERIFICAR_IP = 20;

	/** 1.109.0: «come back» links one IP may send in ten minutes. */
	const VOLVER_IP = 20;

	/**
	 * Routes. Nothing is registered while the module is off.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		if ( ! ANPA_Socios_Colab_DB::activo() ) {
			return;
		}
		ANPA_Socios_Colab_DB::instalar(); // No-op unless the schema is older.
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'non_gardar' ), 10, 3 );
		$publico = '__return_true';
		$tenda   = array( __CLASS__, 'permission_comercio' );
		$caixa   = array( __CLASS__, 'permission_caixa' );
		$area    = array( 'ANPA_Socios_Area_REST', 'permission_area_session' );
		$texto   = array( 'type' => 'string', 'required' => false );

		register_rest_route( self::NS, '/colab/solicitar-codigo', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_solicitar_codigo' ),
			'permission_callback' => $publico,
			'args'                => array(
				'email'   => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email' ),
				'website' => $texto,
				'_ts'     => $texto,
			),
		) );
		register_rest_route( self::NS, '/colab/entrar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_entrar' ),
			'permission_callback' => $publico,
			'args'                => array(
				'email'  => array( 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email' ),
				'codigo' => array( 'type' => 'string', 'required' => true ),
			),
		) );
		// 1.129.0: the magic link of the login email (POST only: a GET never consumes it).
		register_rest_route( self::NS, '/colab/enlace', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_enlace' ),
			'permission_callback' => $publico,
			'args'                => array(
				'token' => array( 'type' => 'string', 'required' => true, 'validate_callback' => static function ( $v ) {
					return is_string( $v ) && '' !== $v && strlen( $v ) <= 64;
				} ),
			),
		) );
		register_rest_route( self::NS, '/colab/me', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_me' ),
				'permission_callback' => $tenda,
			),
			array(
				'methods'             => 'PUT',
				'callback'            => array( __CLASS__, 'handle_propor' ),
				'permission_callback' => $tenda,
			),
		) );
		register_rest_route( self::NS, '/colab/me/session', array(
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'handle_sair' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/me/logo', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_logo' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/me/proposta', array(
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'handle_retirar_proposta' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/me/qr', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_renovar_qr' ),
			'permission_callback' => $tenda,
		) );
		// 1.109.0: the shop sets the end of its collaboration, or leaves.
		register_rest_route( self::NS, '/colab/me/colaboracion', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_colaboracion' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/me/baixa', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_baixa' ),
			'permission_callback' => $tenda,
		) );
		// 1.109.0: the shop wants (or not) the start-of-course email.
		register_rest_route( self::NS, '/colab/me/correo-curso', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_correo_curso' ),
			'permission_callback' => $tenda,
		) );
		// 1.121.0: the shop shows (or not) its phone, address and email to the families.
		register_rest_route( self::NS, '/colab/me/publicar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_publicar' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/ofertas', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_gardar_oferta' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/ofertas/(?P<id>\d+)', array(
			'methods'             => WP_REST_Server::EDITABLE,
			'callback'            => array( __CLASS__, 'handle_gardar_oferta' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/ofertas/(?P<id>\d+)/retirar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_retirar_oferta' ),
			'permission_callback' => $tenda,
		) );
		// 1.120.0: the pending changes of an approved offer (cancel them, or
		// withdraw the version in force and wait for their approval).
		register_rest_route( self::NS, '/colab/ofertas/(?P<id>\d+)/cambios', array(
			'methods'             => WP_REST_Server::DELETABLE,
			'callback'            => array( __CLASS__, 'handle_cancelar_cambios' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/ofertas/(?P<id>\d+)/cambios/retirar-actual', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_retirar_actual' ),
			'permission_callback' => $tenda,
		) );
		register_rest_route( self::NS, '/colab/ofertas/(?P<id>\d+)/imaxe', array(
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_imaxe_oferta' ),
				'permission_callback' => $tenda,
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'handle_quitar_imaxe_oferta' ),
				'permission_callback' => $tenda,
			),
		) );

		// 1.106.0: anyone (a shop's phone, not identified) checks a card, and reads the public list.
		register_rest_route( self::NS, '/colab/verificar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_verificar' ),
			'permission_callback' => $publico,
		) );
		register_rest_route( self::NS, '/colab/publicas', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'handle_publicas' ),
			'permission_callback' => $publico,
		) );

		// 1.109.0: «Quero colaborar» — a business applies to join (no upload anywhere).
		register_rest_route( self::NS, '/colab/adhesion', array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_adhesion' ),
				'permission_callback' => $publico,
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_adhesion_enviar' ),
				'permission_callback' => $publico,
			),
		) );
		register_rest_route( self::NS, '/colab/adhesion/verificar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_adhesion_verificar' ),
			'permission_callback' => $publico,
		) );
		// 1.109.0: the signed links of the start-of-course email (token in the
		// page's URL fragment, sent here only with a POST).
		register_rest_route( self::NS, '/colab/volver', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_volver' ),
			'permission_callback' => $publico,
		) );

		// Till (point of sale). Codes only in the header and in POST bodies.
		register_rest_route( self::NS, '/colab/caixa', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'handle_caixa' ),
			'permission_callback' => $caixa,
		) );
		register_rest_route( self::NS, '/colab/caixa/familia', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_caixa_familia' ),
			'permission_callback' => $caixa,
		) );
		register_rest_route( self::NS, '/colab/caixa/aplicar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_caixa_aplicar' ),
			'permission_callback' => $caixa,
		) );
		register_rest_route( self::NS, '/colab/caixa/desfacer', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_caixa_desfacer' ),
			'permission_callback' => $caixa,
		) );

		// Member area: the family's own card.
		register_rest_route( self::NS, '/area/carne', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'handle_carne' ),
			'permission_callback' => $area,
		) );
		register_rest_route( self::NS, '/area/carne/renovar', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_renovar_carne' ),
			'permission_callback' => $area,
		) );
		register_rest_route( self::NS, '/area/carne/ofertas', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'handle_ofertas_carne' ),
			'permission_callback' => $area,
		) );
		register_rest_route( self::NS, '/area/carne/correo', array(
			'methods'             => 'PUT',
			'callback'            => array( __CLASS__, 'handle_correo_carne' ),
			'permission_callback' => $area,
		) );
	}

	/**
	 * Every answer of the module's routes (errors included) is no-store.
	 *
	 * @param  WP_HTTP_Response $result  Response.
	 * @param  WP_REST_Server   $server  Server.
	 * @param  WP_REST_Request  $request Request.
	 * @return WP_HTTP_Response
	 */
	public static function non_gardar( $result, $server, $request ) {
		unset( $server );
		$ruta = $request instanceof WP_REST_Request ? (string) $request->get_route() : '';
		if ( $result instanceof WP_HTTP_Response && ( 0 === strpos( $ruta, '/' . self::NS . '/colab/' ) || 0 === strpos( $ruta, '/' . self::NS . '/area/carne' ) ) ) {
			$result->header( 'Cache-Control', 'no-store, private' );
		}

		return $result;
	}

	/**
	 * Shop session gate (canonical authenticator, shop context).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission_comercio( WP_REST_Request $request ) {
		$auth = ANPA_Socios_Area_REST::authenticate_area_session(
			$request,
			'anpa_colab_me_rl_',
			array(
				'table'        => ANPA_Socios_Colab_DB::sesions(),
				'token_header' => self::TOKEN_HEADER,
				'principal'    => array( 'ANPA_Socios_Colab_Service', 'comercio_activo' ),
			)
		);
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}
		$request->set_param( '_anpa_colab_session_id', $auth['session_id'] );
		$request->set_param( '_anpa_colab_comercio', $auth['profile'] );

		return true;
	}

	/**
	 * Till gate: the shop key in the header, of an ACTIVE shop. Limited per IP
	 * and per shop; any bad key gets the same 401.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function permission_caixa( WP_REST_Request $request ) {
		$limite = new WP_Error( 'anpa_colab_limite', __( 'Demasiadas peticións. Agarda uns minutos.', 'anpa-socios' ), array( 'status' => 429 ) );
		if ( ! self::limite_ip( 'anpa_colab_caixa_ip_', self::CAIXA_IP, 10 * MINUTE_IN_SECONDS ) ) {
			return $limite;
		}
		$clave    = ANPA_Socios_Colab::normalizar_codigo( (string) $request->get_header( self::CAIXA_HEADER ), ANPA_Socios_Colab::CLAVE_LONXITUDE );
		$comercio = ANPA_Socios_Colab_Service::comercio_por_clave( $clave );
		if ( null === $comercio ) {
			return new WP_Error( 'anpa_colab_caixa_clave', __( 'Este dispositivo non ten a clave dun comercio activo. Escanea de novo o QR do teu comercio.', 'anpa-socios' ), array( 'status' => 401 ) );
		}
		if ( ! self::limite( 'anpa_colab_caixa_c_' . $comercio['id'], self::CAIXA_COMERCIO, 10 * MINUTE_IN_SECONDS ) ) {
			return $limite;
		}
		$request->set_param( '_anpa_colab_caixa', $comercio );

		return true;
	}

	/**
	 * POST /colab/solicitar-codigo — a login code for an ACTIVE shop. Always the
	 * same answer, whether or not the address is a shop.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_solicitar_codigo( WP_REST_Request $request ) {
		global $wpdb;
		$xenerica = new WP_REST_Response( array( 'success' => true, 'message' => __( 'Se o correo é dun comercio colaborador, recibirás un código en breve.', 'anpa-socios' ) ), 200 );
		$email    = strtolower( trim( (string) $request->get_param( 'email' ) ) );
		$ts       = $request->get_param( '_ts' );
		if ( ! is_email( $email ) || ! ANPA_Socios_Antibot::passes( (string) $request->get_param( 'website' ), is_numeric( $ts ) ? (int) $ts : null, time() ) ) {
			return $xenerica;
		}
		if ( ! self::limite_ip( 'anpa_colab_cod_ip_', 10, HOUR_IN_SECONDS ) ) {
			return $xenerica;
		}
		$t = ANPA_Socios_Colab_DB::codigos();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$recentes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE email = %s AND creado_ts >= %d", $email, time() - HOUR_IN_SECONDS ) );
		$comercio = ANPA_Socios_Colab_Service::comercio_activo( $email );
		if ( null === $comercio || $recentes >= self::CODIGOS_EMAIL_HORA ) {
			ANPA_Socios_Codigo_Generator::hash_code( ANPA_Socios_Codigo_Generator::generate() ); // Same work on every path.
			return $xenerica;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET usado = 1 WHERE email = %s AND usado = 0", $email ) );
		$codigo = ANPA_Socios_Codigo_Generator::generate();
		$expira = ANPA_Socios_Codigo_Generator::expiry( time() );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$ok = $wpdb->insert(
			$t,
			array(
				'email'       => $email,
				'codigo_hash' => ANPA_Socios_Codigo_Generator::hash_code( $codigo ),
				'expira_ts'   => $expira,
				'intentos'    => 0,
				'usado'       => 0,
				'ip'          => self::ip(),
				'creado_ts'   => time(),
			),
			array( '%s', '%s', '%d', '%d', '%d', '%s', '%d' )
		);
		if ( false !== $ok ) {
			// 1.129.0: the link of this code (one record with it); the URL goes in the queued mail.
			$enlace = ANPA_Socios_Enlace::para_codigo( $email, (int) $wpdb->insert_id, $expira, 'colab' );
			self::enviar_codigo_tras_resposta( $email, $codigo, $enlace );
		}

		return $xenerica;
	}

	/**
	 * Codes waiting for the end of the request (1.128.0). The mail of a shop's
	 * code is the slow step; sending it after the answer keeps the time of the
	 * answer the same for a shop and for any other address.
	 *
	 * @var array<int,array{0:string,1:string}>
	 */
	private static $cola_codigos = array();

	/**
	 * Queues the login-code mail; it goes out on shutdown.
	 *
	 * @param  string $email  Shop address.
	 * @param  string $codigo Plain code (never logged).
	 * @param  string $enlace Magic-link URL of this code ('' = none).
	 * @return void
	 */
	private static function enviar_codigo_tras_resposta( string $email, string $codigo, string $enlace = '' ): void {
		self::$cola_codigos[] = array( $email, $codigo, $enlace );
		if ( 1 === count( self::$cola_codigos ) ) {
			add_action( 'shutdown', array( __CLASS__, 'baleirar_codigos' ), 100 );
		}
	}

	/**
	 * shutdown: sends the queued login codes. With PHP-FPM the answer is handed
	 * to the browser first.
	 *
	 * @return void
	 */
	public static function baleirar_codigos(): void {
		$cola               = self::$cola_codigos;
		self::$cola_codigos = array();
		if ( array() === $cola ) {
			return;
		}
		if ( function_exists( 'fastcgi_finish_request' ) && doing_action( 'shutdown' ) ) {
			try {
				fastcgi_finish_request();
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		foreach ( $cola as list( $email, $codigo, $enlace ) ) {
			ANPA_Socios_Email::enviar_codigo( $email, $codigo, 'colab', $enlace );
		}
	}

	/**
	 * POST /colab/entrar — checks the code and opens the shop session. The
	 * guess is counted before it is checked, in one statement.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_entrar( WP_REST_Request $request ) {
		global $wpdb;
		$erro   = new WP_Error( 'anpa_colab_codigo', __( 'Código incorrecto ou caducado. Pide un novo.', 'anpa-socios' ), array( 'status' => 400 ) );
		$email  = strtolower( trim( (string) $request->get_param( 'email' ) ) );
		$codigo = (string) preg_replace( '/\D/', '', (string) $request->get_param( 'codigo' ) );
		if ( ! self::limite_ip( 'anpa_colab_ent_ip_', 20, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'anpa_colab_limite', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		if ( ! is_email( $email ) || 6 !== strlen( $codigo ) ) {
			return $erro;
		}
		// 1.128.0: wrong codes are also counted per ADDRESS across all its codes, like
		// the member flow (ANPA_Socios_Verificacion_REST): too many and every code for
		// it is refused for a while. Any valid address counts, shop or not.
		if ( ANPA_Socios_Verificacion_REST::bloqueado( $email, self::AMBITO_FALLOS ) ) {
			return new WP_Error( 'anpa_colab_limite', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$t = ANPA_Socios_Colab_DB::codigos();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, codigo_hash, expira_ts FROM {$t} WHERE email = %s AND usado = 0 ORDER BY id DESC LIMIT 1", $email ), ARRAY_A );
		if ( ! is_array( $row ) || (int) $row['expira_ts'] < time() ) {
			ANPA_Socios_Codigo_Generator::hash_code( $codigo );
			ANPA_Socios_Verificacion_REST::rexistrar_fallo( $email, self::AMBITO_FALLOS );
			return $erro;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$contado = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET intentos = intentos + 1 WHERE id = %d AND usado = 0 AND intentos < %d", (int) $row['id'], self::CODIGO_INTENTOS ) );
		if ( 1 !== (int) $contado || ! ANPA_Socios_Codigo_Generator::verify( $codigo, (string) $row['codigo_hash'] ) ) {
			ANPA_Socios_Verificacion_REST::rexistrar_fallo( $email, self::AMBITO_FALLOS );
			return $erro;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$usado = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET usado = 1 WHERE id = %d AND usado = 0", (int) $row['id'] ) );
		if ( 1 !== (int) $usado || null === ANPA_Socios_Colab_Service::comercio_activo( $email ) ) {
			return $erro;
		}
		ANPA_Socios_Verificacion_REST::limpar_fallos( $email, self::AMBITO_FALLOS );
		$sesion = ANPA_Socios_Area_REST::issue_session( ANPA_Socios_Colab_DB::sesions(), $email );
		if ( is_wp_error( $sesion ) ) {
			return $sesion;
		}

		return new WP_REST_Response( array( 'session_token' => $sesion['session_token'], 'expires_in' => $sesion['expires_in'] ), 200 );
	}

	/**
	 * POST /colab/enlace — 1.129.0: the magic link of the login email. The link and
	 * its code are one record: the link is checked with the same limits as the code
	 * (per IP, per-address lockout) and the code row it was issued with is used up
	 * in one statement. The session is issued as in handle_entrar() (User-Agent of
	 * THIS request) and the answer has the same shape.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_enlace( WP_REST_Request $request ) {
		global $wpdb;
		$erro  = new WP_Error( 'anpa_colab_enlace', __( 'A ligazón non é válida ou xa non se pode usar. Pide un código novo.', 'anpa-socios' ), array( 'status' => 400 ) );
		$token = (string) $request->get_param( 'token' );
		if ( ! self::limite_ip( 'anpa_colab_ent_ip_', 20, HOUR_IN_SECONDS ) ) {
			return new WP_Error( 'anpa_colab_limite', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$rex = ANPA_Socios_Enlace::ler( $token );
		if ( null === $rex || 'colab' !== $rex['ambito'] ) {
			return $erro;
		}
		$email = $rex['email'];
		if ( ANPA_Socios_Verificacion_REST::bloqueado( $email, self::AMBITO_FALLOS ) ) {
			return new WP_Error( 'anpa_colab_limite', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$t = ANPA_Socios_Colab_DB::codigos();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, expira_ts FROM {$t} WHERE id = %d AND email = %s AND usado = 0", $rex['cod'], $email ), ARRAY_A );
		if ( ! is_array( $row ) || (int) $row['expira_ts'] < time() ) {
			ANPA_Socios_Verificacion_REST::rexistrar_fallo( $email, self::AMBITO_FALLOS );
			return $erro;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table.
		$usado = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET usado = 1 WHERE id = %d AND usado = 0", (int) $row['id'] ) );
		if ( 1 !== (int) $usado || null === ANPA_Socios_Colab_Service::comercio_activo( $email ) ) {
			return $erro;
		}
		ANPA_Socios_Enlace::borrar( $token );
		ANPA_Socios_Verificacion_REST::limpar_fallos( $email, self::AMBITO_FALLOS );
		$sesion = ANPA_Socios_Area_REST::issue_session( ANPA_Socios_Colab_DB::sesions(), $email );
		if ( is_wp_error( $sesion ) ) {
			return $sesion;
		}

		return new WP_REST_Response( array( 'session_token' => $sesion['session_token'], 'expires_in' => $sesion['expires_in'] ), 200 );
	}

	/**
	 * GET /colab/me — the shop, its proposal, its till QR and its offers.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_me( WP_REST_Request $request ) {
		return new WP_REST_Response( self::panel( self::id_comercio( $request ) ), 200 );
	}

	/**
	 * PUT /colab/me — the shop proposes its data (never the login email).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_propor( WP_REST_Request $request ) {
		$id   = self::id_comercio( $request );
		$body = $request->get_json_params();
		$r    = ANPA_Socios_Colab::limpar_perfil( is_array( $body ) ? $body : array() );
		if ( array() !== $r['erros'] ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Revisa os campos marcados.', 'anpa-socios' ), array( 'status' => 400, 'fields' => $r['erros'] ) );
		}
		$ok = ANPA_Socios_Colab_Service::propor_datos( $id, $r['datos'] );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		return new WP_REST_Response( self::panel( $id ), 200 );
	}

	/**
	 * POST /colab/me/logo — multipart field `logo`: the proposal's new logo.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_logo( WP_REST_Request $request ) {
		$id    = self::id_comercio( $request );
		$c     = ANPA_Socios_Colab_Service::comercio( $id );
		$att   = self::imaxe_da_peticion( $request, 'logo', $id, (string) ( $c['nome'] ?? '' ), (string) $id );
		if ( is_wp_error( $att ) ) {
			return $att;
		}
		$ok = ANPA_Socios_Colab_Service::propor_logo( $id, $att );
		if ( is_wp_error( $ok ) ) {
			wp_delete_attachment( $att, true ); // Just uploaded and not used.
			return $ok;
		}

		return new WP_REST_Response( self::panel( $id ), 200 );
	}

	/**
	 * DELETE /colab/me/proposta — the shop withdraws its proposal.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_retirar_proposta( WP_REST_Request $request ) {
		$id = self::id_comercio( $request );
		if ( ! ANPA_Socios_Colab_Service::retirar_proposta( $id ) ) {
			return new WP_Error( 'anpa_colab_sen_proposta', __( 'Non hai datos pendentes que retirar.', 'anpa-socios' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response( self::panel( $id ), 200 );
	}

	/**
	 * POST /colab/me/qr — a new till QR (the old one stops working).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_renovar_qr( WP_REST_Request $request ) {
		$id = self::id_comercio( $request );
		if ( ! ANPA_Socios_Colab_Service::renovar_qr( $id ) ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$c = (array) $request->get_param( '_anpa_colab_comercio' );
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( (string) ( $c['email'] ?? '' ) ), 'comercio', 'comercio_colab', (string) $id, 'qr_comercio_renovado' );

		return new WP_REST_Response( self::panel( $id ), 200 );
	}

	/**
	 * POST /colab/me/colaboracion {ata} — 1.109.0: the shop sets the last day
	 * of its collaboration ('' = no end date). The junta is told.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_colaboracion( WP_REST_Request $request ) {
		$id  = self::id_comercio( $request );
		$c   = (array) $request->get_param( '_anpa_colab_comercio' );
		$ata = self::corpo( $request, 'ata' );
		if ( null !== $ata && ! is_scalar( $ata ) ) {
			$ata = 'x'; // Not a date: the same field error as any bad value.
		}
		$ok = ANPA_Socios_Colab_Service::fixar_remate( $id, null === $ata ? '' : (string) $ata, strtolower( (string) ( $c['email'] ?? '' ) ), 'comercio' );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		return new WP_REST_Response( self::panel( $id ), 200 );
	}

	/**
	 * POST /colab/me/baixa {confirmo: true} — 1.109.0: the shop leaves the
	 * network. The service closes its sessions and emails it and the junta.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_baixa( WP_REST_Request $request ) {
		if ( true !== self::corpo( $request, 'confirmo' ) ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Confirma que queres dar de baixa o teu comercio.', 'anpa-socios' ), array( 'status' => 400, 'fields' => array( 'confirmo' => __( 'Confirma que queres dar de baixa o teu comercio.', 'anpa-socios' ) ) ) );
		}
		$id = self::id_comercio( $request );
		$c  = (array) $request->get_param( '_anpa_colab_comercio' );
		if ( ! ANPA_Socios_Colab_Service::dar_baixa_comercio( $id, 'propia', 'peticion', '', strtolower( (string) ( $c['email'] ?? '' ) ) ) ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response( array( 'baixa' => true ), 200 );
	}

	/**
	 * POST /colab/me/correo-curso {recibir: true|false} — 1.109.0: whether the
	 * shop gets the start-of-course email.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_correo_curso( WP_REST_Request $request ) {
		$recibir = self::corpo( $request, 'recibir' );
		if ( ! is_bool( $recibir ) ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Indica se queres recibir o correo.', 'anpa-socios' ), array( 'status' => 400, 'fields' => array( 'recibir' => __( 'Indica se queres recibir o correo.', 'anpa-socios' ) ) ) );
		}
		$id = self::id_comercio( $request );
		$c  = (array) $request->get_param( '_anpa_colab_comercio' );
		if ( ! ANPA_Socios_Colab_Curso::recibir( $id, $recibir, strtolower( (string) ( $c['email'] ?? '' ) ) ) ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response( self::panel( $id ), 200 );
	}

	/**
	 * POST /colab/me/publicar {publicar_telefono?, publicar_enderezo?,
	 * publicar_email?: true|false} — 1.121.0: what of its contact the shop
	 * shows to the families. Saved at once (no review by the junta); a
	 * switch not sent stays as it is, and anything but true/false changes
	 * nothing.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_publicar( WP_REST_Request $request ) {
		$valores = array();
		foreach ( array_keys( ANPA_Socios_Colab::PUBLICAR ) as $k ) {
			$v = self::corpo( $request, $k );
			if ( null === $v ) {
				continue;
			}
			if ( ! is_bool( $v ) ) {
				return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Indica se queres amosar ese dato ás familias.', 'anpa-socios' ), array( 'status' => 400, 'fields' => array( $k => __( 'Indica se queres amosar ese dato ás familias.', 'anpa-socios' ) ) ) );
			}
			$valores[ $k ] = $v;
		}
		if ( array() === $valores ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Indica se queres amosar ese dato ás familias.', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		$id = self::id_comercio( $request );
		$c  = (array) $request->get_param( '_anpa_colab_comercio' );
		if ( ! ANPA_Socios_Colab_Service::gardar_publicar( $id, $valores, strtolower( (string) ( $c['email'] ?? '' ) ), 'comercio' ) ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response( self::panel( $id ), 200 );
	}

	/**
	 * DELETE /colab/me/session — signs the shop out.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_sair( WP_REST_Request $request ) {
		ANPA_Socios_Area_REST::delete_session_row( ANPA_Socios_Colab_DB::sesions(), (int) $request->get_param( '_anpa_colab_session_id' ) );

		return new WP_REST_Response( null, 204 );
	}

	/**
	 * POST /colab/ofertas and PUT /colab/ofertas/<id> — creates or edits an
	 * offer of the signed-in shop. It always ends pending. The image is never
	 * taken from here (see /imaxe).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_gardar_oferta( WP_REST_Request $request ) {
		$c    = (array) $request->get_param( '_anpa_colab_comercio' );
		$body = $request->get_json_params();
		$r    = ANPA_Socios_Colab::limpar_oferta( is_array( $body ) ? $body : array() );
		if ( array() !== $r['erros'] ) {
			return new WP_Error( 'anpa_colab_oferta_invalida', __( 'Revisa os campos marcados.', 'anpa-socios' ), array( 'status' => 400, 'fields' => $r['erros'] ) );
		}
		$id = ANPA_Socios_Colab_Service::gardar_oferta( (int) $c['id'], $r['datos'], (int) $request->get_param( 'id' ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$panel           = self::panel( (int) $c['id'] );
		$panel['gardada'] = (int) $id;

		return new WP_REST_Response( $panel, 200 );
	}

	/**
	 * POST /colab/ofertas/<id>/imaxe — multipart field `imaxe`.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_imaxe_oferta( WP_REST_Request $request ) {
		$c      = (array) $request->get_param( '_anpa_colab_comercio' );
		$id     = (int) $c['id'];
		$oferta = (int) $request->get_param( 'id' );
		if ( ! self::oferta_propia( $id, $oferta ) ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou a oferta.', 'anpa-socios' ), array( 'status' => 404 ) );
		}
		$att   = self::imaxe_da_peticion( $request, 'imaxe', $id, (string) ( $c['nome'] ?? '' ), (string) $id );
		if ( is_wp_error( $att ) ) {
			return $att;
		}
		$ok = ANPA_Socios_Colab_Service::imaxe_oferta( $id, $oferta, $att );
		if ( is_wp_error( $ok ) ) {
			wp_delete_attachment( $att, true ); // Just uploaded and not used.
			return $ok;
		}

		return new WP_REST_Response( self::panel( $id ), 200 );
	}

	/**
	 * DELETE /colab/ofertas/<id>/imaxe — the offer shows the shop logo again.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_quitar_imaxe_oferta( WP_REST_Request $request ) {
		$c  = (array) $request->get_param( '_anpa_colab_comercio' );
		$ok = ANPA_Socios_Colab_Service::imaxe_oferta( (int) $c['id'], (int) $request->get_param( 'id' ), 0 );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		return new WP_REST_Response( self::panel( (int) $c['id'] ), 200 );
	}

	/**
	 * DELETE /colab/ofertas/<id>/cambios — 1.120.0: the shop drops the
	 * pending changes of an approved offer; it stays as it is in force.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_cancelar_cambios( WP_REST_Request $request ) {
		$c = (array) $request->get_param( '_anpa_colab_comercio' );
		if ( ! ANPA_Socios_Colab_Service::cancelar_edicion( (int) $c['id'], (int) $request->get_param( 'id' ) ) ) {
			return new WP_Error( 'anpa_colab_sen_cambios', __( 'Esta oferta non ten cambios pendentes.', 'anpa-socios' ), array( 'status' => 409 ) );
		}

		return new WP_REST_Response( self::panel( (int) $c['id'] ), 200 );
	}

	/**
	 * POST /colab/ofertas/<id>/cambios/retirar-actual — 1.120.0: the version
	 * in force stops being shown now and the pending changes wait for the
	 * junta as a pending offer (same id, same uses).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_retirar_actual( WP_REST_Request $request ) {
		$c = (array) $request->get_param( '_anpa_colab_comercio' );
		if ( ! ANPA_Socios_Colab_Service::retirar_vixente( (int) $c['id'], (int) $request->get_param( 'id' ) ) ) {
			return new WP_Error( 'anpa_colab_sen_cambios', __( 'Non se puido retirar: esta oferta xa non ten cambios pendentes ou cambiou de estado. Recarga a páxina.', 'anpa-socios' ), array( 'status' => 409 ) );
		}

		return new WP_REST_Response( self::panel( (int) $c['id'] ), 200 );
	}

	/**
	 * POST /colab/ofertas/<id>/retirar — the shop withdraws its own offer.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_retirar_oferta( WP_REST_Request $request ) {
		$c = (array) $request->get_param( '_anpa_colab_comercio' );
		if ( ! ANPA_Socios_Colab_Service::retirar_oferta( (int) $c['id'], (int) $request->get_param( 'id' ) ) ) {
			return new WP_Error( 'anpa_colab_non_atopada', __( 'Non se atopou a oferta.', 'anpa-socios' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response( self::panel( (int) $c['id'] ), 200 );
	}

	/**
	 * GET /colab/caixa — which shop this device is the till of, and (1.106.0)
	 * how many hours the device stays open.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_caixa( WP_REST_Request $request ) {
		$tenda = (array) $request->get_param( '_anpa_colab_caixa' );

		return new WP_REST_Response( array( 'comercio' => (string) $tenda['nome'], 'horas' => ANPA_Socios_Colab_DB::caixa_horas() ), 200 );
	}

	/**
	 * POST /colab/caixa/familia {codigo} — valid member family, and its
	 * remaining offers at THIS shop. Nothing else about the family. 1.106.0:
	 * the check is logged (a possible use, never a sure one).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle_caixa_familia( WP_REST_Request $request ) {
		$tenda   = (array) $request->get_param( '_anpa_colab_caixa' );
		$do_cod  = self::familia_do_codigo( $request );
		$familia = self::familia_valida( $request, $do_cod );
		self::rexistrar( $request, 'consulta', $do_cod, (int) $tenda['id'], 0, $familia > 0, 'caixa' );

		return new WP_REST_Response(
			array(
				'valida'  => $familia > 0,
				'ofertas' => $familia > 0 ? ANPA_Socios_Colab_Service::ofertas_caixa( (int) $tenda['id'], $familia ) : array(),
			),
			200
		);
	}

	/**
	 * POST /colab/caixa/aplicar {codigo, oferta_id} — subtracts one use.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_caixa_aplicar( WP_REST_Request $request ) {
		$tenda   = (array) $request->get_param( '_anpa_colab_caixa' );
		$familia = self::familia_valida( $request );
		if ( $familia <= 0 ) {
			return self::erro_familia();
		}
		$oferta = (int) self::corpo( $request, 'oferta_id' );
		$uso    = ANPA_Socios_Colab_Service::aplicar_uso( (int) $tenda['id'], $familia, $oferta );
		if ( is_wp_error( $uso ) ) {
			return $uso;
		}
		self::rexistrar( $request, 'uso', $familia, (int) $tenda['id'], $oferta, true, 'caixa', (int) $uso );

		return new WP_REST_Response(
			array(
				'aplicada' => true,
				'uso_id'   => $uso,
				'ofertas'  => ANPA_Socios_Colab_Service::ofertas_caixa( (int) $tenda['id'], $familia ),
			),
			200
		);
	}

	/**
	 * POST /colab/caixa/desfacer {codigo, uso_id} — undoes a use this shop
	 * applied to this family in the last ANPA_Socios_Colab::DESFACER_SEGUNDOS
	 * (1.120.0: 15 minutes). After that, the message says to ask the ANPA to
	 * cancel it, with its contact email and phone.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_caixa_desfacer( WP_REST_Request $request ) {
		$tenda   = (array) $request->get_param( '_anpa_colab_caixa' );
		$familia = self::familia_valida( $request );
		if ( $familia <= 0 ) {
			return self::erro_familia();
		}
		$uso = (int) self::corpo( $request, 'uso_id' );
		if ( ! ANPA_Socios_Colab_Service::desfacer_uso( (int) $tenda['id'], $familia, $uso ) ) {
			$por = ANPA_Socios_Colab_Service::motivo_non_desfacer( (int) $tenda['id'], $familia, $uso );
			if ( 'desfeito' === $por ) {
				return new WP_Error( 'anpa_colab_non_desfacer', __( 'Este uso xa estaba desfeito: a familia xa o recuperou.', 'anpa-socios' ), array( 'status' => 409 ) );
			}
			return new WP_Error( 'anpa_colab_non_desfacer', self::texto_prazo_desfacer(), array( 'status' => 409 ) );
		}
		self::rexistrar( $request, 'desfeito', $familia, (int) $tenda['id'], ANPA_Socios_Colab_Service::oferta_do_uso( (int) $tenda['id'], $uso ), true, 'caixa', $uso );

		return new WP_REST_Response(
			array(
				'desfeito' => true,
				'ofertas'  => ANPA_Socios_Colab_Service::ofertas_caixa( (int) $tenda['id'], $familia ),
			),
			200
		);
	}

	/**
	 * 1.120.0: «Xa pasaron 15 minutos. Pídelle á ANPA que anule este uso.»
	 * with the ANPA's contact email and, when there is one, its phone.
	 *
	 * @return string
	 */
	public static function texto_prazo_desfacer(): string {
		$min   = ANPA_Socios_Colab::minutos_desfacer();
		/* translators: %d: minutes */
		$texto = sprintf( _n( 'Xa pasou %d minuto. Pídelle á ANPA que anule este uso.', 'Xa pasaron %d minutos. Pídelle á ANPA que anule este uso.', $min, 'anpa-socios' ), $min );
		$tel   = ANPA_Socios_Config::contact_phone_text();

		return $texto . ' ' . ( '' !== $tel
			/* translators: 1: contact email, 2: contact phone */
			? sprintf( __( 'Contacto: %1$s · teléfono %2$s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email(), $tel )
			/* translators: %s: contact email */
			: sprintf( __( 'Contacto: %s.', 'anpa-socios' ), ANPA_Socios_Config::contact_email() ) );
	}

	/**
	 * GET /area/carne — the family's permanent card.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_carne( WP_REST_Request $request ) {
		$familia = self::familia_area( $request );
		if ( $familia <= 0 ) {
			return self::erro_sen_carne();
		}

		return self::resposta_carne( $familia );
	}

	/**
	 * POST /area/carne/renovar — a new card (the old QR stops working).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_renovar_carne( WP_REST_Request $request ) {
		$familia = self::familia_area( $request );
		if ( $familia <= 0 || ! ANPA_Socios_Colab_Service::renovar_carne( $familia ) ) {
			return self::erro_sen_carne();
		}
		$p = (array) $request->get_param( '_anpa_area_profile' );
		ANPA_Socios_Admin_Shared::write_audit_actor( strtolower( (string) ( $p['email'] ?? '' ) ), 'socio', 'familia', (string) $familia, 'carne_renovado' );

		return self::resposta_carne( $familia );
	}

	/**
	 * GET /area/carne/ofertas — every published offer in force with the
	 * family's remaining uses.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_ofertas_carne( WP_REST_Request $request ) {
		$familia = self::familia_area( $request );
		if ( $familia <= 0 ) {
			return self::erro_sen_carne();
		}

		return new WP_REST_Response( array( 'ofertas' => ANPA_Socios_Colab_Service::ofertas_familia( $familia ) ), 200 );
	}

	/**
	 * PUT /area/carne/correo {recibir} — the weekly offers email on or off.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_correo_carne( WP_REST_Request $request ) {
		$familia = self::familia_area( $request );
		if ( $familia <= 0 ) {
			return self::erro_sen_carne();
		}
		$recibir = ANPA_Socios_Colab::si( self::corpo( $request, 'recibir' ) );
		if ( ! ANPA_Socios_Colab_Service::recibir_correo( $familia, $recibir ) ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		return new WP_REST_Response( array( 'recibir_correo' => $recibir ), 200 );
	}

	/**
	 * POST /colab/verificar {codigo} — 1.106.0: anyone (a shop's phone, not
	 * identified) checks a card. The answer is ONLY whether the code is of a
	 * family that is a member now, with the same shape for an unknown code
	 * and a former member. Limited per IP; the check is logged.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_verificar( WP_REST_Request $request ) {
		if ( ! self::limite_ip( 'anpa_colab_verif_ip_', self::VERIFICAR_IP, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'anpa_colab_limite', __( 'Demasiadas peticións. Agarda uns minutos.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$do_cod  = self::familia_do_codigo( $request );
		$familia = self::familia_valida( $request, $do_cod );
		self::rexistrar( $request, 'consulta', $do_cod, 0, 0, $familia > 0, 'publica' );

		return new WP_REST_Response( array( 'valida' => $familia > 0 ), 200 );
	}

	/**
	 * GET /colab/publicas — 1.106.0: the public list (the same shops and
	 * offers as the public page) for the card check screen. Only public
	 * information: no email, nothing of any family. Limited per IP.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_publicas( WP_REST_Request $request ) {
		unset( $request );
		if ( ! self::limite_ip( 'anpa_colab_pub_ip_', self::PUBLICAS_IP, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'anpa_colab_limite', __( 'Demasiadas peticións. Agarda uns minutos.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$comercios = array();
		foreach ( ANPA_Socios_Colab_Service::publicas() as $g ) {
			$c       = (array) $g['comercio'];
			$ofertas = array();
			foreach ( (array) $g['ofertas'] as $o ) {
				$ofertas[] = array(
					'id'           => (int) $o['id'],
					'titulo'       => (string) $o['titulo'],
					'desconto'     => (string) $o['desconto'],
					'tipo'         => (string) $o['tipo'],
					'descricion'   => (string) $o['descricion'],
					'condicions'   => (string) $o['condicions'],
					'valida_dende' => (string) $o['valida_dende'],
					'valida_ata'   => (string) $o['valida_ata'],
					'permanente'   => (bool) $o['permanente'],
					'acumulable'   => (bool) $o['acumulable'],
					'usos_familia' => (int) $o['usos_familia'],
					'usos_periodo' => (string) $o['usos_periodo'],
					'ilimitada'    => (bool) $o['ilimitada'],
					'imaxe_url'    => (string) $o['imaxe_url'],
				);
			}
			$comercios[] = array(
				'id'              => (int) $c['id'],
				'nome'            => (string) $c['nome'],
				'categoria'       => (string) $c['categoria'],
				'categoria_texto' => (string) $c['categoria_texto'],
				// 1.119.0: no phone nor address (not public data of the shop).
				// 1.121.0: unless the shop allows each one ('' otherwise, publicas()).
				'url_web'         => (string) $c['url_web'],
				'instagram'       => (string) $c['instagram'],
				'descricion'      => (string) $c['descricion'],
				'logo_url'        => (string) $c['logo_url'],
				'ofertas'         => $ofertas,
			);
			// 1.121.0: phone, address and email only when the shop allows each
			// one (publicas() blanks them otherwise): absent keys, not empty ones.
			$n = count( $comercios ) - 1;
			foreach ( array( 'telefono', 'enderezo', 'email' ) as $k ) {
				if ( '' !== (string) ( $c[ $k ] ?? '' ) ) {
					$comercios[ $n ][ $k ] = (string) $c[ $k ];
				}
			}
		}

		return new WP_REST_Response( array( 'comercios' => $comercios, 'categorias' => ANPA_Socios_Colab::categorias() ), 200 );
	}

	/**
	 * GET /colab/adhesion — 1.109.0: what the «Quero colaborar» form needs:
	 * whether it is open, the agreement in force, the categories and a
	 * signed stamp the form sends back. Limited per IP.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_adhesion( WP_REST_Request $request ) {
		unset( $request );
		if ( ! self::limite_ip( 'anpa_colab_adh_ler_ip_', self::ADHESION_LER_IP, 10 * MINUTE_IN_SECONDS ) ) {
			return self::erro_limite();
		}
		$aberta = ANPA_Socios_Colab_Captacion::solicitudes_abertas();
		$acordo = $aberta ? ANPA_Socios_Colab_Captacion::acordo_vixente() : null;

		return new WP_REST_Response(
			array(
				'aberta'     => null !== $acordo,
				'acordo'     => null !== $acordo ? array( 'version' => (int) $acordo['version'], 'texto' => (string) $acordo['texto'] ) : null,
				'categorias' => ANPA_Socios_Colab::categorias(),
				// 1.123.0: the ANPA's province and concello (the defaults of the address) and the parishes and lugares by concello.
				'enderezo'   => ANPA_Socios_Colab::datos_enderezo(),
				'selo'       => ANPA_Socios_Colab_Captacion::selo(),
			),
			200
		);
	}

	/**
	 * POST /colab/adhesion — 1.109.0: a business sends its application. The
	 * answer is the same whether or not the address is already a shop or an
	 * applicant: `{ token }` and nothing else. A filled honeypot gets that
	 * same answer and nothing happens; a bad or too new / too old stamp gets
	 * one generic 422. 1.117.0: fields that look like spam get the usual field
	 * errors, and over the site-wide cap the answer is again that same one.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_adhesion_enviar( WP_REST_Request $request ) {
		if ( ! self::limite_ip( 'anpa_colab_adh_ip_', self::ADHESION_IP_HORA, HOUR_IN_SECONDS ) ) {
			return self::erro_limite();
		}
		$body   = $request->get_json_params();
		$body   = is_array( $body ) ? $body : (array) $request->get_body_params();
		$trampa = $body['web_empresa'] ?? '';
		if ( ! is_scalar( $trampa ) || '' !== trim( (string) $trampa ) ) {
			ANPA_Socios_Codigo_Generator::hash_code( ANPA_Socios_Codigo_Generator::generate() ); // Same work as a real one.
			return new WP_REST_Response( array( 'token' => bin2hex( random_bytes( 32 ) ) ), 200 );
		}
		if ( ! ANPA_Socios_Colab_Captacion::selo_valido( $body['selo'] ?? '' ) ) {
			return new WP_Error( 'anpa_colab_adhesion_invalida', __( 'Non se puido enviar a solicitude. Recarga a páxina e téntao de novo.', 'anpa-socios' ), array( 'status' => 422 ) );
		}
		// 1.109.0: optional colabora_ata. 1.120.0: category, phone (a Spanish number) and address required.
		$r    = ANPA_Socios_Colab::limpar_solicitude( $body, ANPA_Socios_Colab_Service::hoxe(), true );
		// 1.117.0: links, markup, repeated text and odd names, read on the raw fields.
		$erro = $r['erros'] + ANPA_Socios_Colab::spam_solicitude( $body );
		if ( true !== ( $body['acepta'] ?? null ) && ! ANPA_Socios_Colab::si( $body['acepta'] ?? false ) ) {
			$erro['acepta'] = __( 'Para enviar a solicitude tes que ler e aceptar o acordo de colaboración.', 'anpa-socios' );
		}
		if ( array() !== $erro ) {
			return new WP_Error( 'anpa_colab_datos_invalidos', __( 'Revisa os campos marcados.', 'anpa-socios' ), array( 'status' => 400, 'fields' => $erro ) );
		}
		$chave = 'anpa_colab_adh_em_' . substr( hash_hmac( 'sha256', $r['datos']['email'], wp_salt( 'nonce' ) ), 0, 32 );
		// The per-address counter is read and written as one step inside limite():
		// parallel requests must not push more mails to one address than the limit.
		$pasa = self::limite( $chave, self::ADHESION_EMAIL_DIA, DAY_IN_SECONDS );
		if ( ! $pasa ) {
			return self::erro_limite();
		}
		// 1.117.0: the site-wide cap (many IPs at once). Over it, the usual
		// answer and nothing else: no row, no email to the address.
		if ( ! self::tope_global_adhesions() ) {
			ANPA_Socios_Codigo_Generator::hash_code( ANPA_Socios_Codigo_Generator::generate() ); // Same work as a real one.
			return new WP_REST_Response( array( 'token' => bin2hex( random_bytes( 32 ) ) ), 200 );
		}
		$version = is_numeric( $body['acordo_version'] ?? null ) ? (int) $body['acordo_version'] : 0;
		$disp    = ANPA_Socios_Colab_Service::pegada_dispositivo( self::ip(), (string) $request->get_header( 'user_agent' ) );
		// 1.122.0: the optional logo (a file or a link), made only when the
		// application is about to be stored and counted per network, not per shop.
		$ficheiros = $request->get_file_params();
		$logo      = null;
		$logo_url  = is_scalar( $body['logo_url'] ?? null ) ? trim( (string) $body['logo_url'] ) : '';
		$chave_ip  = self::chave_ip( self::ip() );
		if ( isset( $ficheiros['logo'] ) ) {
			$logo = static function () use ( $ficheiros, $r, $chave_ip ) {
				return ANPA_Socios_Colab_Service::recibir_imaxe( 0, $ficheiros['logo'], (string) $r['datos']['nome'], 'adh_' . $chave_ip );
			};
		} elseif ( '' !== $logo_url ) {
			$logo = static function () use ( $logo_url, $r, $chave_ip ) {
				return ANPA_Socios_Colab_Service::imaxe_dende_url( $logo_url, (string) $r['datos']['nome'], 'adh_' . $chave_ip );
			};
		}
		$res = ANPA_Socios_Colab_Captacion::crear_solicitude( $r['datos'], $version, $disp, $logo );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response( array( 'token' => (string) $res['token'] ), 200 );
	}

	/**
	 * POST /colab/adhesion/verificar {token, codigo} — 1.109.0: confirms the
	 * applicant's address. One generic error for every failure.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_adhesion_verificar( WP_REST_Request $request ) {
		if ( ! self::limite_ip( 'anpa_colab_adh_ver_ip_', self::ADHESION_VERIFICAR_IP, 10 * MINUTE_IN_SECONDS ) ) {
			return self::erro_limite();
		}
		$token  = self::corpo( $request, 'token' );
		$codigo = self::corpo( $request, 'codigo' );
		$ok     = ANPA_Socios_Colab_Captacion::verificar_solicitude( is_scalar( $token ) ? (string) $token : '', is_scalar( $codigo ) ? (string) $codigo : '' );
		if ( is_wp_error( $ok ) ) {
			return new WP_Error( 'anpa_colab_codigo', __( 'Código incorrecto ou caducado', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * POST /colab/volver {token, accion} — 1.109.0: a signed link of the
	 * start-of-course email («volver» or «sen_correo»). One generic error for
	 * every failure.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_volver( WP_REST_Request $request ) {
		if ( ! self::limite_ip( 'anpa_colab_volver_ip_', self::VOLVER_IP, 10 * MINUTE_IN_SECONDS ) ) {
			return self::erro_limite();
		}
		$token  = self::corpo( $request, 'token' );
		$accion = self::corpo( $request, 'accion' );
		$accion = is_string( $accion ) && in_array( $accion, ANPA_Socios_Colab::ACCIONS_VOLVER, true ) ? $accion : '';
		$ok     = ANPA_Socios_Colab_Curso::volver( is_string( $token ) ? $token : '', $accion );
		if ( true !== $ok ) {
			return new WP_Error( 'anpa_colab_ligazon', __( 'Esta ligazón xa non vale. Se precisas axuda, escribe á ANPA.', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		return new WP_REST_Response( array( 'ok' => true, 'accion' => $accion ), 200 );
	}

	/**
	 * @return WP_Error Too many requests (the same answer as the till's).
	 */
	private static function erro_limite(): WP_Error {
		return new WP_Error( 'anpa_colab_limite', __( 'Demasiadas peticións. Agarda uns minutos.', 'anpa-socios' ), array( 'status' => 429 ) );
	}

	/**
	 * The card payload. The adults' names are the family's own data, only for
	 * its own card; the code goes after «#» (never sent to a server by a browser).
	 *
	 * @param  int $familia Family id (member).
	 * @return WP_REST_Response|WP_Error
	 */
	private static function resposta_carne( int $familia ) {
		$carne = ANPA_Socios_Colab_Service::carne( $familia );
		if ( null === $carne ) {
			return new WP_Error( 'anpa_colab_db', __( 'Erro interno', 'anpa-socios' ), array( 'status' => 500 ) );
		}
		$paxina = ANPA_Socios_Colab_Page::url_caixa();

		return new WP_REST_Response(
			array(
				'codigo'         => ANPA_Socios_Colab::formatar_codigo( $carne['codigo'] ),
				'url'            => '' !== $paxina ? $paxina . '#f=' . $carne['codigo'] : '',
				'asociacion'     => (string) ANPA_Socios_Config::association_name(),
				'logo_url'       => ANPA_Socios_Colab_Service::logo_carne_url(),
				'adultos'        => ANPA_Socios_Colab_Service::nomes_familia( $familia ),
				'curso'          => (string) ANPA_Socios_Curso_Activo::get(),
				'recibir_correo' => $carne['recibir_correo'],
			),
			200
		);
	}

	/**
	 * What the shop panel shows: the shop's own data, its proposal, its till
	 * QR and its offers.
	 *
	 * @param  int $id Shop id (from the session).
	 * @return array<string,mixed>
	 */
	private static function panel( int $id ): array {
		$c = ANPA_Socios_Colab_Service::comercio( $id );
		if ( null === $c ) {
			return array();
		}
		ANPA_Socios_Colab_Service::asegurar_qr( $c );
		$ofertas = array();
		$usos    = ANPA_Socios_Colab_Service::usos( (int) $c['id'] );
		$lote    = ANPA_Socios_Colab_Service::texto_lote( ANPA_Socios_Colab_Service::seguinte_lote( time() ) );
		foreach ( ANPA_Socios_Colab_Service::ofertas_de( (int) $c['id'] ) as $o ) {
			// 1.106.0: an approved offer is in force at once; `publicada` = already
			// announced, `sae_o` = when it will be announced (1.107.0: a sentence
			// without a date when nothing publishes by itself).
			$publicada = ANPA_Socios_Colab::APROBADA === (string) $o['estado'] && (int) $o['publicada_ts'] > 0;
			// 1.120.0: the changes waiting for the junta (pending, or not approved with the reason).
			$ed      = ANPA_Socios_Colab::APROBADA === (string) $o['estado'] ? ANPA_Socios_Colab_Service::edicion( $o ) : null;
			$cambios = null;
			if ( null !== $ed ) {
				$cambios = array(
					'pendente'   => (int) $o['edicion_ts'] > 0,
					'campos'     => array_merge( $ed['campos'], array( 'acumulable' => 1 === (int) $ed['campos']['acumulable'], 'permanente' => ANPA_Socios_Colab::permanente( (string) $ed['campos']['valida_ata'] ) ) ),
					'imaxe_url'  => ANPA_Socios_Colab_Service::imaxe_url( (int) $ed['campos']['imaxe_id'] ),
					'enviada_ts' => (int) $ed['enviada_ts'],
					'manual'     => 1 === (int) ( $o['edicion_manual'] ?? 0 ),
					'motivo'     => (string) ( $o['edicion_motivo'] ?? '' ),
				);
				unset( $cambios['campos']['imaxe_id'] );
			}
			$ofertas[] = array(
				'id'           => (int) $o['id'],
				'titulo'       => (string) $o['titulo'],
				'desconto'     => (string) $o['desconto'],
				'tipo'         => in_array( (string) ( $o['tipo'] ?? '' ), ANPA_Socios_Colab::TIPOS, true ) ? (string) $o['tipo'] : 'outra',
				'valor'        => (float) ( $o['valor'] ?? 0 ),
				'permanente'   => ANPA_Socios_Colab::permanente( (string) $o['valida_ata'] ),
				'descricion'   => (string) $o['descricion'],
				'condicions'   => (string) $o['condicions'],
				'valida_dende' => (string) $o['valida_dende'],
				'valida_ata'   => (string) $o['valida_ata'],
				'acumulable'   => 1 === (int) $o['acumulable'],
				'usos_familia' => (int) $o['usos_familia'],
				'usos_periodo' => ( 'dia' === (string) ( $o['usos_periodo'] ?? 'total' ) && (int) $o['usos_familia'] > 0 ) ? 'dia' : 'total',
				'imaxe_url'    => ANPA_Socios_Colab_Service::imaxe_url( (int) $o['imaxe_id'] ),
				'estado'       => (string) $o['estado'],
				'estado_texto' => ANPA_Socios_Colab::etiqueta_estado( (string) $o['estado'], $publicada ),
				'publicada'    => $publicada,
				'sae_o'        => ( ANPA_Socios_Colab::APROBADA === (string) $o['estado'] && ! $publicada ) ? $lote : '',
				'motivo'       => (string) $o['motivo'],
				'so_manual'    => 1 === (int) ( $o['so_manual'] ?? 0 ),
				'usos'         => (int) ( $usos[ (int) $o['id'] ]['total'] ?? 0 ),
				'usos_mes'     => (int) ( $usos[ (int) $o['id'] ]['mes'] ?? 0 ),
				'cambios'      => $cambios,
			);
		}
		$p        = ANPA_Socios_Colab_Service::proposta( $c );
		$proposta = null;
		if ( null !== $p ) {
			$proposta = array(
				'estado'     => (int) $c['proposta_ts'] > 0 ? ANPA_Socios_Colab::PENDENTE : ANPA_Socios_Colab::REXEITADA,
				'campos'     => $p['campos'],
				'logo_url'   => ANPA_Socios_Colab_Service::imaxe_url( $p['logo_id'] ),
				'enviada_ts' => $p['enviada_ts'],
				'manual'     => 1 === (int) $c['proposta_manual'],
				'motivo'     => (string) $c['proposta_motivo'],
			);
		}
		$caixa = ANPA_Socios_Colab_Page::url_caixa();
		$clave = ANPA_Socios_Colab_Service::clave_comercio( $c );

		return array(
			'comercio'         => array(
				'nome'        => (string) $c['nome'],
				'email'       => (string) $c['email'],
				'responsable' => (string) $c['responsable'],
				'telefono'    => (string) $c['telefono'],
				'url_web'     => (string) $c['url_web'],
				'instagram'   => (string) ( $c['instagram'] ?? '' ),
				'enderezo'    => (string) $c['enderezo'],
				// 1.123.0: where the shop is (the street is `enderezo`).
				'lugar'       => (string) ( $c['lugar'] ?? '' ),
				'parroquia'   => (string) ( $c['parroquia'] ?? '' ),
				'concello'    => (string) ( $c['concello'] ?? '' ),
				'provincia'   => (string) ( $c['provincia'] ?? '' ),
				'descricion'  => (string) $c['descricion'],
				'categoria'   => (string) ( $c['categoria'] ?? '' ),
				'logo_url'    => ANPA_Socios_Colab_Service::imaxe_url( (int) $c['logo_id'] ),
				'cubertos'    => 1 === (int) $c['cubertos'],
				// 1.109.0: the last day of the collaboration ('' = no end date).
				'colabora_ata'       => ANPA_Socios_Colab::data( (string) ( $c['colabora_ata'] ?? '' ) ),
				'colaboracion_texto' => ANPA_Socios_Colab::texto_colaboracion( (string) ( $c['colabora_ata'] ?? '' ) ),
				// 1.109.0: whether it gets the start-of-course email.
				'correo_curso'       => 0 !== (int) ( $c['correo_curso'] ?? 1 ),
				// 1.121.0: what of its contact the shop shows to the families.
				'publicar_telefono'  => 1 === (int) ( $c['publicar_telefono'] ?? 0 ),
				'publicar_enderezo'  => 1 === (int) ( $c['publicar_enderezo'] ?? 0 ),
				'publicar_email'     => 1 === (int) ( $c['publicar_email'] ?? 0 ),
			),
			'categorias'       => ANPA_Socios_Colab::categorias(),
			// 1.123.0: the ANPA's province and concello (the defaults of a new address) and the parishes and lugares by concello.
			'enderezo_datos'   => ANPA_Socios_Colab::datos_enderezo(),
			'proposta'         => $proposta,
			'caixa'            => array(
				'url'   => $caixa,
				'clave' => $clave,
				'qr'    => '' !== $caixa ? $caixa . '#k=' . $clave : '',
			),
			'ofertas'          => $ofertas,
			'horas_aprobacion' => ANPA_Socios_Colab_DB::horas_aprobacion(),
			'caixa_horas'      => ANPA_Socios_Colab_DB::caixa_horas(),
			'max_ofertas'      => ANPA_Socios_Colab::MAX_OFERTAS,
			'max_descricion'   => ANPA_Socios_Colab::MAX_DESCRICION,
			'seguinte_envio'   => $lote,
			// 1.120.0: how to reach the ANPA (the phone only when there is one).
			'contacto_anpa'    => array(
				'email'    => ANPA_Socios_Config::contact_email(),
				'telefono' => ANPA_Socios_Config::contact_phone_text(),
			),
		);
	}

	/**
	 * @param  WP_REST_Request $request Request.
	 * @return int Shop id of the session.
	 */
	private static function id_comercio( WP_REST_Request $request ): int {
		$c = (array) $request->get_param( '_anpa_colab_comercio' );

		return (int) ( $c['id'] ?? 0 );
	}

	/**
	 * Whether an offer belongs to the shop and is not withdrawn (checked before an upload).
	 *
	 * @param  int $comercio_id Shop id.
	 * @param  int $id          Offer id.
	 * @return bool
	 */
	private static function oferta_propia( int $comercio_id, int $id ): bool {
		foreach ( ANPA_Socios_Colab_Service::ofertas_de( $comercio_id ) as $o ) {
			if ( (int) $o['id'] === $id ) {
				return ANPA_Socios_Colab::RETIRADA !== (string) $o['estado'];
			}
		}

		return false;
	}

	/**
	 * 1.122.0: the image of a shop request: the uploaded file `<campo>` or, without
	 * one, the link `<campo>_url` (downloaded once). Both pass the same checks.
	 *
	 * @param  WP_REST_Request $request      Request.
	 * @param  string          $campo        Field of the file.
	 * @param  int             $comercio_id  Shop id.
	 * @param  string          $titulo       Title of the image.
	 * @param  string          $chave_limite What the hourly limit counts by.
	 * @return int|WP_Error Attachment id.
	 */
	private static function imaxe_da_peticion( WP_REST_Request $request, string $campo, int $comercio_id, string $titulo, string $chave_limite ) {
		$files = $request->get_file_params();
		$url   = self::corpo( $request, $campo . '_url' );
		$url   = is_scalar( $url ) ? trim( (string) $url ) : '';
		if ( '' !== $url && ! isset( $files[ $campo ] ) ) {
			return ANPA_Socios_Colab_Service::imaxe_dende_url( $url, $titulo, $chave_limite, $comercio_id );
		}

		return ANPA_Socios_Colab_Service::recibir_imaxe( $comercio_id, $files[ $campo ] ?? null, $titulo, $chave_limite );
	}

	/**
	 * A field of the JSON body (or form body). Never from the query string.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @param  string          $k       Field.
	 * @return mixed
	 */
	private static function corpo( WP_REST_Request $request, string $k ) {
		$j = $request->get_json_params();
		if ( is_array( $j ) && array_key_exists( $k, $j ) ) {
			return $j[ $k ];
		}
		$b = $request->get_body_params();

		return is_array( $b ) && array_key_exists( $k, $b ) ? $b[ $k ] : null;
	}

	/**
	 * Family of the card code in the body, if it is a member now (0 otherwise).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @param  int|null        $do_cod  1.106.0: family the code maps to, when already looked up.
	 * @return int
	 */
	private static function familia_valida( WP_REST_Request $request, ?int $do_cod = null ): int {
		$familia = null !== $do_cod ? $do_cod : self::familia_do_codigo( $request );
		// The membership query runs for an unknown code too, so the answer to
		// «not valid» takes the same work whether the card ever existed or not.
		$de_alta = ANPA_Socios_Colab_Service::familia_de_alta( max( 1, $familia ) );

		return ( $familia > 0 && $de_alta ) ? $familia : 0;
	}

	/**
	 * Family the card code in the body maps to, member or not (0 = unknown
	 * code). Only for the checks log; never answered to anyone.
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return int
	 */
	private static function familia_do_codigo( WP_REST_Request $request ): int {
		$codigo = ANPA_Socios_Colab::normalizar_codigo( self::corpo( $request, 'codigo' ) );

		return ANPA_Socios_Colab_Service::familia_por_codigo( $codigo );
	}

	/**
	 * Logs a card check, a use or an undone use (1.106.0). The device is
	 * stored only as a keyed digest of its IP and user agent.
	 *
	 * @param  WP_REST_Request $request  Request.
	 * @param  string          $tipo     'consulta', 'uso' or 'desfeito'.
	 * @param  int             $familia  Family the code maps to (0 = unknown).
	 * @param  int             $comercio Shop of the till (0 = public check).
	 * @param  int             $oferta   Offer (0 = none).
	 * @param  bool            $valida   The card was valid.
	 * @param  string          $orixe    'caixa' or 'publica'.
	 * @param  int             $uso_id   1.120.0: the use of a 'uso' or 'desfeito' row (0 = none).
	 * @return void
	 */
	private static function rexistrar( WP_REST_Request $request, string $tipo, int $familia, int $comercio, int $oferta, bool $valida, string $orixe, int $uso_id = 0 ): void {
		ANPA_Socios_Colab_Service::rexistrar_consulta(
			array(
				'familia_id'  => $familia,
				'comercio_id' => $comercio,
				'oferta_id'   => $oferta,
				'tipo'        => $tipo,
				'resultado'   => $valida ? 'valida' : 'non_valida',
				'orixe'       => $orixe,
				'uso_id'      => $uso_id,
				'disp'        => ANPA_Socios_Colab_Service::pegada_dispositivo( self::ip(), (string) $request->get_header( 'user_agent' ) ),
			)
		);
	}

	/**
	 * Family of the signed-in member, if it is a member now (0 otherwise).
	 *
	 * @param  WP_REST_Request $request Request.
	 * @return int
	 */
	private static function familia_area( WP_REST_Request $request ): int {
		$p       = (array) $request->get_param( '_anpa_area_profile' );
		$familia = (int) ( ! empty( $p['familia_id'] ) ? $p['familia_id'] : ( $p['id'] ?? 0 ) );

		return ( $familia > 0 && ANPA_Socios_Colab_Service::familia_de_alta( $familia ) ) ? $familia : 0;
	}

	/**
	 * @return WP_Error The code is not of a member family.
	 */
	private static function erro_familia(): WP_Error {
		return new WP_Error( 'anpa_colab_familia_non_valida', __( 'Este carné non é dunha familia socia.', 'anpa-socios' ), array( 'status' => 403 ) );
	}

	/**
	 * @return WP_Error No card for this member.
	 */
	private static function erro_sen_carne(): WP_Error {
		return new WP_Error( 'anpa_colab_sen_carne', __( 'Non se puido xerar o carné.', 'anpa-socios' ), array( 'status' => 403 ) );
	}

	/**
	 * @return string REMOTE_ADDR only (no proxy headers).
	 */
	private static function ip(): string {
		return empty( $_SERVER['REMOTE_ADDR'] ) ? '' : sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}

	/**
	 * Transient-backed limit per IP.
	 *
	 * @param  string $prefix   Transient prefix.
	 * @param  int    $max      Requests allowed in the window.
	 * @param  int    $segundos Window in seconds.
	 * @return bool True when the request may go on.
	 */
	private static function limite_ip( string $prefix, int $max, int $segundos ): bool {
		return self::limite( $prefix . self::chave_ip( self::ip() ), $max, $segundos );
	}

	/**
	 * What a per-IP limit is keyed by (1.106.0): a keyed digest, so the
	 * transient name does not give the address away, of the address itself
	 * for IPv4 and of its /64 network for IPv6 (one device owns a whole /64,
	 * so limiting single IPv6 addresses limits nothing).
	 *
	 * @param  string $ip Address as the server saw it.
	 * @return string 32 hex characters.
	 */
	public static function chave_ip( string $ip ): string {
		// 1.128.0: the core's own grouping (ANPA_Socios_Ip), the same keys as before.
		return ANPA_Socios_Ip::chave( $ip );
	}

	/**
	 * 1.117.0: counts one new application against the site-wide cap
	 * (ANPA_Socios_Colab::tope_adhesions()), read and written under one named
	 * lock. Over the cap, the junta gets ONE notice per period.
	 *
	 * @return bool True when the application may go on.
	 */
	private static function tope_global_adhesions(): bool {
		global $wpdb;
		$lock = 'anpa_colab_adh_global';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- named lock, no table.
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 3 )', $lock ) );
		$hist = get_transient( self::TOPE_GLOBAL_TRANSIENT );
		$r    = ANPA_Socios_Colab::tope_adhesions( is_array( $hist ) ? $hist : array(), time() );
		set_transient( self::TOPE_GLOBAL_TRANSIENT, $r['hist'], DAY_IN_SECONDS );
		$avisar = false;
		if ( ! $r['pasa'] ) {
			$chave = self::TOPE_GLOBAL_TRANSIENT . '_aviso_' . $r['periodo'];
			if ( false === get_transient( $chave ) ) {
				set_transient( $chave, 1, 'dia' === $r['periodo'] ? DAY_IN_SECONDS : HOUR_IN_SECONDS );
				$avisar = true;
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- named lock, no table.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		if ( $avisar ) {
			ANPA_Socios_Colab_Captacion::avisar_xunta_tope( $r['periodo'] );
		}

		return $r['pasa'];
	}

	/**
	 * Transient-backed sliding-window limit.
	 *
	 * 1.128.0: the read, the check and the write of the counter happen under
	 * one named lock (the same GET_LOCK pattern as the site-wide application
	 * cap), so a burst of parallel requests cannot all read the same count and
	 * overshoot the limit.
	 *
	 * @param  string $chave    Transient key.
	 * @param  int    $max      Requests allowed in the window.
	 * @param  int    $segundos Window in seconds.
	 * @return bool True when the request may go on.
	 */
	private static function limite( string $chave, int $max, int $segundos ): bool {
		global $wpdb;
		$lock = 'anpa_colab_lim_' . md5( $chave ); // Lock names are at most 64 characters.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- named lock, no table.
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 3 )', $lock ) );
		$agora = time();
		$hist  = get_transient( $chave );
		$hist  = is_array( $hist ) ? array_map( 'intval', $hist ) : array();
		$pasa  = ANPA_Socios_Rate_Limiter::permitir( $hist, $max, $segundos, $agora );
		if ( $pasa ) {
			$hist[] = $agora;
			set_transient( $chave, array_values( array_filter( $hist, static function ( $ts ) use ( $agora, $segundos ) {
				return $ts >= $agora - $segundos;
			} ) ), $segundos );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- named lock, no table.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );

		return $pasa;
	}
}
