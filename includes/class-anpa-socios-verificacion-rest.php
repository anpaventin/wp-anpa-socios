<?php
/**
 * Absorbed email-verification module (fase13b).
 *
 * Serves the `anpa/v1/solicitar-codigo` and `anpa/v1/verificar-codigo` routes
 * that were previously provided by the standalone `anpa-verificacion` plugin
 * (Fase 1). The request/response contracts are preserved byte-for-byte so the
 * unified area login and the alta flow keep working unchanged.
 *
 * DOUBLE-REGISTRATION GUARD: these routes are only registered when the legacy
 * `anpa-verificacion` plugin is NOT active (see ANPA_Socios_Verificacion_Guard).
 * While the legacy plugin is active it keeps serving them; once it is
 * deactivated, this module takes over seamlessly.
 *
 * @since  1.26.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST handler for the absorbed verification routes.
 *
 * @since 1.26.0
 */
final class ANPA_Socios_Verificacion_REST {

	const NAMESPACE = 'anpa/v1';

	/**
	 * Registers the verification routes.
	 *
	 * @since  1.26.0
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route( self::NAMESPACE, '/solicitar-codigo', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_solicitar_codigo' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'email' => array( 'required' => true, 'sanitize_callback' => 'sanitize_email' ),
			),
		) );

		register_rest_route( self::NAMESPACE, '/verificar-codigo', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'handle_verificar_codigo' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'email'  => array( 'required' => true, 'sanitize_callback' => 'sanitize_email' ),
				'codigo' => array( 'required' => true, 'sanitize_callback' => array( __CLASS__, 'sanitize_codigo' ) ),
			),
		) );
	}

	/**
	 * Strips everything except digits from a code.
	 *
	 * @param  mixed $value Raw input.
	 * @return string
	 */
	public static function sanitize_codigo( $value ): string {
		return preg_replace( '/[^0-9]/', '', (string) $value );
	}

	/**
	 * Generic success response (no account-existence oracle).
	 *
	 * @return WP_REST_Response
	 */
	private static function resposta_xenerica() {
		return rest_ensure_response( array(
			'success' => true,
			'message' => __( __( 'Se o email está rexistrado, recibirás un código en breve', 'anpa-socios' ), 'anpa-socios' ),
		) );
	}

	/**
	 * REMOTE_ADDR only (no spoofable proxy headers).
	 *
	 * @return string
	 */
	private static function get_request_ip(): string {
		if ( empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}

	/**
	 * Codes one address may be sent per hour, whatever the IP asking (1.102.0).
	 * 1.117.0: 20 → 6 (a family asking two or three times in a row still gets
	 * through; every code invalidates the previous one, so more is no use).
	 */
	const CODIGOS_EMAIL_HORA = 6;

	/** Transient prefixes of the per-address wrong-code counter and block (1.117.0). */
	const FALLOS_PREFIX  = 'anpa_vcode_fallos_';
	const BLOQUEO_PREFIX = 'anpa_vcode_bloqueo_';

	/**
	 * 1.102.0: cap on codes per ADDRESS across every IP. The per-IP limits alone
	 * let many IPs ask for fresh codes for one address, each with its own five
	 * guesses. Shared by the member, sign-up and company code requests (one table).
	 *
	 * @param  string $email Address the code would go to.
	 * @return bool True when no more codes may be issued for it this hour.
	 */
	public static function limite_email_superado( string $email ): bool {
		global $wpdb;
		$tabela = $wpdb->prefix . 'anpa_codigos_verificacion';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- rate-limit count on the codes table.
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tabela} WHERE email = %s AND creado_en >= DATE_SUB(NOW(), INTERVAL 1 HOUR)", $email ) );

		return $n >= self::CODIGOS_EMAIL_HORA;
	}

	/**
	 * POST /anpa/v1/solicitar-codigo — sends a code to the address.
	 *
	 * Before 1.117.0 only active members got one; now any valid address does
	 * (ANPA_Socios_Acceso::emitir_codigo), always with the same answer.
	 *
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_solicitar_codigo( WP_REST_Request $request ) {
		$email = (string) $request->get_param( 'email' );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', __( 'Email non válido', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		// 1.117.0: every valid address gets a code (wording of its audience), so
		// neither the answer nor its time tells whether it is a member. Where the
		// person goes is said only after the code is verified («destino»).
		ANPA_Socios_Acceso::emitir_codigo( $email, self::get_request_ip() );

		return self::resposta_xenerica();
	}

	/**
	 * POST /anpa/v1/verificar-codigo — validates the code and issues a token.
	 *
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_verificar_codigo( WP_REST_Request $request ) {
		global $wpdb;

		$email  = (string) $request->get_param( 'email' );
		$codigo = (string) $request->get_param( 'codigo' );

		if ( ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', __( 'Email non válido', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		if ( ! preg_match( '/^[0-9]{6}$/', $codigo ) ) {
			return new WP_Error( 'invalid_code', __( 'Código non válido', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		$ip = self::get_request_ip();
		if ( '' === $ip ) {
			return new WP_Error( 'origin_unknown', __( 'Non se puido determinar a orixe da solicitude', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		if ( ! self::limite_ip_verificacion( $ip ) ) {
			return new WP_Error( 'too_many_requests', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}

		// 1.117.0: wrong codes are also counted per ADDRESS across all its codes
		// (FALLOS_CODIGO_MAX in 24 h → every code for it refused for an hour). The
		// answer is the same for any address, member or not.
		if ( self::bloqueado( $email ) ) {
			return new WP_Error( 'too_many_requests', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}

		$tabela = $wpdb->prefix . 'anpa_codigos_verificacion';
		$row    = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$tabela} WHERE email = %s AND usado = 0 ORDER BY id DESC LIMIT 1",
			$email
		) );

		if ( ! $row ) {
			ANPA_Socios_Codigo_Generator::hash_code( $codigo ); // timing equalisation.
			self::rexistrar_fallo( $email );
			return new WP_Error( 'invalid_code', __( 'Código incorrecto', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		if ( ANPA_Socios_Codigo_Generator::is_expired( (int) strtotime( (string) $row->expira_en ) ) ) {
			return new WP_Error( 'code_expired', __( 'Código expirado, solicita un novo', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		// 1.102.0: the guess is counted BEFORE it is checked, in one statement, so
		// requests sent at the same time cannot share the same remaining attempt.
		$contado = $wpdb->query( $wpdb->prepare( "UPDATE {$tabela} SET intentos = intentos + 1 WHERE id = %d AND usado = 0 AND intentos < 5", $row->id ) );
		if ( 1 !== (int) $contado ) {
			return new WP_Error( 'code_expired', __( 'Código expirado, solicita un novo', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		if ( ! ANPA_Socios_Codigo_Generator::verify( $codigo, (string) $row->codigo_hash ) ) {
			self::rexistrar_fallo( $email );
			return new WP_Error( 'invalid_code', __( 'Código incorrecto', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		// Single use: only the request that flips the row gets the token.
		$usado = $wpdb->query( $wpdb->prepare( "UPDATE {$tabela} SET usado = 1 WHERE id = %d AND usado = 0", $row->id ) );
		if ( 1 !== (int) $usado ) {
			return new WP_Error( 'invalid_code', __( 'Código incorrecto', 'anpa-socios' ), array( 'status' => 400 ) );
		}

		self::limpar_fallos( $email );

		$token = wp_generate_password( 32, false );
		set_transient( ANPA_Socios_Area_Session::chave_token_fase1( $token ), $email, 30 * MINUTE_IN_SECONDS );

		// 1.77.0: the address is proved; say whether it opens the company/canteen panel
		// so the page does not depend on what this browser stored when asking for the code.
		return rest_ensure_response( array(
			'success' => true,
			'token'   => $token,
			'fluxo'   => self::fluxo_verificado( $email ),
			// 1.117.0: where the verified address goes (area, empresa, alta, inactivo,
			// pendente_aprobacion, baixa_pendente); the preflight no longer says it.
			'destino' => ANPA_Socios_Acceso::destino( $email ),
		) );
	}

	/**
	 * Per-IP limit of code checks (20 per hour; IPv6 grouped by /64, ANPA_Socios_Ip).
	 * Counts the attempt. Shared by the code check and, since 1.129.0, the magic
	 * link (ANPA_Socios_Acceso::abrir_enlace), so both ways in have the same limit.
	 *
	 * 1.130.0: with $registrar = false it only checks (the magic link and the P2
	 * confirmation count only their FAILED attempts, like /area/session).
	 *
	 * @param  string $ip        Request IP.
	 * @param  bool   $registrar False = only check, do not count this attempt.
	 * @param  bool   $contar_sen_bloqueo True = a counted failure is still recorded when the lock is not obtained.
	 * @return bool True when the attempt may go on.
	 */
	public static function limite_ip_verificacion( string $ip, bool $registrar = true, bool $contar_sen_bloqueo = false ): bool {
		$rl_key = 'anpa_vcode_ip_' . ANPA_Socios_Ip::chave( $ip );

		// 1.129.0: read, check and write as one step (shared named lock).
		$paso = static function () use ( $rl_key, $registrar ): bool {
			$rl_attempts = get_transient( $rl_key );
			$rl_attempts = is_array( $rl_attempts ) ? array_map( 'intval', $rl_attempts ) : array();
			if ( ! ANPA_Socios_Rate_Limiter::permitir( $rl_attempts, 20, 3600 ) ) {
				return false;
			}
			if ( ! $registrar ) {
				return true;
			}
			$cutoff      = time() - 3600;
			$rl_attempts = array_values( array_filter(
				array_merge( $rl_attempts, array( time() ) ),
				static function ( $ts ) use ( $cutoff ) {
					return $ts >= $cutoff;
				}
			) );
			set_transient( $rl_key, $rl_attempts, HOUR_IN_SECONDS );

			return true;
		};
		// 1.130.0: a recorded failure (contar_sen_bloqueo) is still counted, unlocked, when the lock is not obtained.
		return (bool) ANPA_Socios_Rate_Limiter::baixo_bloqueo( $rl_key, $paso, $registrar && $contar_sen_bloqueo ? $paso : null );
	}

	/**
	 * Transient suffix of an address (lower-cased, hashed: no address in option names).
	 *
	 * @param  string $email Address.
	 * @return string
	 */
	private static function chave_email( string $email ): string {
		return md5( strtolower( trim( $email ) ) );
	}

	/**
	 * Clears the wrong-code counter of an address after a right code.
	 *
	 * @param  string $email  Address.
	 * @param  string $ambito Counter scope ('' = the member flow; the collaborators use their own).
	 * @return void
	 */
	public static function limpar_fallos( string $email, string $ambito = '' ): void {
		delete_transient( self::FALLOS_PREFIX . $ambito . self::chave_email( $email ) );
	}

	/**
	 * Whether the address is blocked after too many wrong codes (1.117.0).
	 *
	 * @param  string $email  Address.
	 * @param  string $ambito Counter scope ('' = the member flow).
	 * @return bool
	 */
	public static function bloqueado( string $email, string $ambito = '' ): bool {
		return false !== get_transient( self::BLOQUEO_PREFIX . $ambito . self::chave_email( $email ) );
	}

	/**
	 * Counts a wrong code for the address; blocks it when the limit is reached.
	 *
	 * @param  string $email  Address.
	 * @param  string $ambito Counter scope ('' = the member flow; the collaborators use their own).
	 * @return void
	 */
	public static function rexistrar_fallo( string $email, string $ambito = '' ): void {
		$chave = $ambito . self::chave_email( $email );
		// 1.129.0: read, check and write as one step (shared named lock).
		$paso  = static function () use ( $chave ): void {
			$agora  = time();
			$fallos = get_transient( self::FALLOS_PREFIX . $chave );
			$fallos = ANPA_Socios_Rate_Limiter::recentes( is_array( $fallos ) ? $fallos : array(), ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_XANELA, $agora );
			$fallos[] = $agora;
			if ( ANPA_Socios_Rate_Limiter::fallos_codigo_superados( $fallos, $agora ) ) {
				set_transient( self::BLOQUEO_PREFIX . $chave, 1, ANPA_Socios_Rate_Limiter::BLOQUEO_CODIGO );
				delete_transient( self::FALLOS_PREFIX . $chave );
				return;
			}
			set_transient( self::FALLOS_PREFIX . $chave, $fallos, ANPA_Socios_Rate_Limiter::FALLOS_CODIGO_XANELA );
		};
		// 1.130.0: without the lock the failure is still counted (unlocked): dropping it would let guesses go free.
		ANPA_Socios_Rate_Limiter::baixo_bloqueo( self::FALLOS_PREFIX . $chave, $paso, $paso );
	}

	/**
	 * 'empresa' for the canteen account or an active company (they win over a
	 * member with the same address), '' otherwise.
	 *
	 * @since  1.77.0
	 * @param  string $email Verified email.
	 * @return string
	 */
	private static function fluxo_verificado( string $email ): string {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( ANPA_Socios_Config::is_comedor_email( $email ) ) {
			return 'empresa';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup after a verified code.
		$estado = $wpdb->get_var( $wpdb->prepare( 'SELECT estado FROM ' . ANPA_Socios_DB::tabela_empresas() . ' WHERE LOWER(email) = %s LIMIT 1', $email ) );
		return 'activo' === $estado ? 'empresa' : '';
	}
}
