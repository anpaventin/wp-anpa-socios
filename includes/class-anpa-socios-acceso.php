<?php
/**
 * Entry to the members' area without an account oracle (1.117.0).
 *
 * Before 1.117.0 the public preflight (POST /area/preflight) told anyone whether
 * an address was a member, a former member, pending, a company or unknown, and
 * the login code was only emailed to active members (so the time of the answer
 * told it too). Now:
 *
 *  1. The preflight answers the same for every address («ask for a code»).
 *  2. Every code request (anpa/v1/solicitar-codigo and
 *     anpa-socios/v1/solicitar-codigo-alta) goes through emitir_codigo(): a
 *     valid address ALWAYS gets a code, with the wording of its audience
 *     (access for members and companies, sign-up for anyone else).
 *  3. Where the person goes (destino()) is only told after the code is
 *     verified (anpa/v1/verificar-codigo → «destino»), to the owner of the
 *     address.
 *
 * The company code route (anpa-socios/v1/empresa/solicitar-codigo) keeps its
 * own behaviour for old pages; the current pages no longer call it.
 *
 * @since   1.117.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared code issuing and the post-verification destination.
 *
 * @since 1.117.0
 */
final class ANPA_Socios_Acceso {

	/** What the preflight answers for every address. */
	const PREFLIGHT_NEXT = 'codigo';

	/** Codes one IP (IPv6: its /64) may ask for per hour, whatever the address. */
	const CODIGOS_IP_HORA = 30;

	/** Possible destinations after a verified code. */
	const DESTINOS = array( 'empresa', 'area', 'baixa_pendente', 'pendente_aprobacion', 'inactivo', 'alta' );

	/**
	 * Where a verified address goes. Only for an address whose code was just
	 * verified (or for server-side decisions that never reach the visitor).
	 *
	 * @param  string $email Address.
	 * @return string One of DESTINOS.
	 */
	public static function destino( string $email ): string {
		$email = strtolower( trim( $email ) );
		if ( ! is_email( $email ) ) {
			return 'alta';
		}

		return ANPA_Socios_Flow::next( self::flags( $email ) );
	}

	/**
	 * Wording of the code email for a destination. Pure.
	 *
	 * @param  string $destino One of DESTINOS.
	 * @return string Audience of the code email (ANPA_Socios_Plantillas_Codigo).
	 */
	public static function contexto_correo( string $destino ): string {
		if ( 'empresa' === $destino ) {
			return 'empresa';
		}
		if ( 'alta' === $destino ) {
			return 'alta';
		}

		return 'area';
	}

	/**
	 * Issues a code for ANY valid address: rate limits, one active code per
	 * address (the previous unused ones are invalidated), stored hashed, emailed.
	 * The work done is the same whether the address is known or not.
	 *
	 * @param  string $email Valid address (the caller checked is_email()).
	 * @param  string $ip    Request IP (REMOTE_ADDR).
	 * @return string 'enviado', 'limitado' or 'erro_bd' (no 'erro_correo' since 1.130.0: the mail goes out after the answer).
	 */
	public static function emitir_codigo( string $email, string $ip ): string {
		global $wpdb;

		$tabela = $wpdb->prefix . 'anpa_codigos_verificacion';

		// Per address + IP (shared code table), per address across every IP, per IP across every address.
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- rate-limit lookup on the shared codes table.
		$timestamps = $wpdb->get_col( $wpdb->prepare( "SELECT UNIX_TIMESTAMP(creado_en) FROM {$tabela} WHERE email = %s AND ip = %s AND creado_en >= DATE_SUB(NOW(), INTERVAL 1 HOUR)", $email, $ip ) );
		if ( '' !== (string) $wpdb->last_error ) {
			return 'erro_bd';
		}
		$timestamps = array_map( 'intval', is_array( $timestamps ) ? $timestamps : array() );
		if ( ! ANPA_Socios_Rate_Limiter::permitir( $timestamps, ANPA_Socios_Rate_Limiter::INTENTOS_ACCESO_HORA, HOUR_IN_SECONDS ) || ANPA_Socios_Verificacion_REST::limite_email_superado( $email ) || ! self::consumir_ip( $ip ) ) {
			return 'limitado';
		}

		$destino  = self::destino( $email );
		$contexto = self::contexto_correo( $destino );
		$codigo   = ANPA_Socios_Codigo_Generator::generate();
		$hash     = ANPA_Socios_Codigo_Generator::hash_code( $codigo );
		$expira   = date( 'Y-m-d H:i:s', ANPA_Socios_Codigo_Generator::expiry( time() ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- same clock as the other code writers.

		// 1.129.0: a second parent who has not confirmed the address gets no code: nothing is stored
		// or sent (the work above was the same as for any address and the answer is the same generic
		// one); the only email that address receives is the confirmation of the address.
		if ( ANPA_Socios_Confirmacion_P2::sen_confirmar( $email ) ) {
			return 'enviado';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- transaction keeps invalidation + insert atomic.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return 'erro_bd';
		}
		// One active code per address, whoever issued the previous one.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- shared-table invalidation.
		$invalidados = $wpdb->query( $wpdb->prepare( "UPDATE {$tabela} SET usado = 1 WHERE email = %s AND usado = 0", $email ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- shared verification-code table.
		$inserted = false !== $invalidados ? $wpdb->insert(
			$tabela,
			array( 'email' => $email, 'codigo_hash' => $hash, 'expira_en' => $expira, 'intentos' => 0, 'usado' => 0, 'ip' => $ip ),
			array( '%s', '%s', '%s', '%d', '%d', '%s' )
		) : false;
		$codigo_id = (int) $wpdb->insert_id;
		if ( false === $inserted ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return 'erro_bd';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- commit of the invalidation + insert.
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return 'erro_bd';
		}

		// 1.129.0: the magic link of this code (one record with it), only for an address
		// that has somewhere to log in: a member or a company. A new applicant, a former
		// member or a pending one gets the code alone.
		$enlace = '';
		if ( 'empresa' === $destino || in_array( $destino, array( 'area', 'baixa_pendente' ), true ) ) {
			$enlace = ANPA_Socios_Enlace::para_codigo( $email, $codigo_id, ANPA_Socios_Codigo_Generator::expiry( time() ), 'empresa' === $destino ? 'empresa' : 'area' );
		}
		// 1.130.0: the mail (the slow step) goes out after the answer, so a real send and the
		// pending-second-parent path above answer in the same time. A failed send cannot change
		// the answer any more ('erro_correo' is no longer returned); it is logged at shutdown.
		self::enviar_tras_resposta( $email, $codigo, $contexto, $enlace );

		return 'enviado';
	}

	/**
	 * Codes waiting for the end of the request (1.130.0).
	 *
	 * @var array<int,array{0:string,1:string,2:string,3:string}>
	 */
	private static $cola = array();

	/**
	 * Queues a login-code mail; it goes out on shutdown (also used by the company flow).
	 *
	 * @param  string $email    Address.
	 * @param  string $codigo   Plain code (never logged).
	 * @param  string $contexto Audience of the wording.
	 * @param  string $enlace   Magic-link URL of this code ('' = none).
	 * @return void
	 */
	public static function enviar_tras_resposta( string $email, string $codigo, string $contexto, string $enlace = '' ): void {
		self::$cola[] = array( $email, $codigo, $contexto, $enlace );
		if ( 1 === count( self::$cola ) ) {
			add_action( 'shutdown', array( __CLASS__, 'baleirar_codigos' ), 100 );
		}
	}

	/**
	 * shutdown: sends the queued login codes. With PHP-FPM the answer is handed to the browser first.
	 *
	 * @return void
	 */
	public static function baleirar_codigos(): void {
		$cola       = self::$cola;
		self::$cola = array();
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
		foreach ( $cola as list( $email, $codigo, $contexto, $enlace ) ) {
			if ( ! ANPA_Socios_Email::enviar_codigo( $email, $codigo, $contexto, $enlace ) ) {
				error_log( '[anpa-socios] code email failed (wp_mail)' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- operational SMTP failure signal; no email/code is logged.
			}
		}
	}

	/**
	 * 1.129.0: opens a magic link of the member or company flow: the same limits as
	 * the code check (per IP, and the per-address lockout), then the link is checked
	 * and, in ONE statement, the code row it was issued with is used up. That is the
	 * only thing that consumes the link, and it uses up the code too.
	 *
	 * @param  string $token  Raw token from the request body.
	 * @param  string $ip     Request IP.
	 * @param  string $ambito 'area' (members) or 'empresa' (companies).
	 * @return string|WP_Error The address the code was sent to, or the error to answer.
	 */
	public static function abrir_enlace( string $token, string $ip, string $ambito ) {
		global $wpdb;

		if ( '' === $ip ) {
			return new WP_Error( 'origin_unknown', __( 'Non se puido determinar a orixe da solicitude', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		// 1.130.0: only a failed attempt (a token that is not a real link) uses up the per-IP budget.
		if ( ! ANPA_Socios_Verificacion_REST::limite_ip_verificacion( $ip, false ) ) {
			return new WP_Error( 'too_many_requests', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$erro = new WP_Error( 'anpa_enlace_invalido', __( 'A ligazón non é válida ou xa non se pode usar. Pide un código novo.', 'anpa-socios' ), array( 'status' => 400 ) );
		$rex  = ANPA_Socios_Enlace::ler( $token );
		if ( null === $rex || $ambito !== $rex['ambito'] ) {
			ANPA_Socios_Verificacion_REST::limite_ip_verificacion( $ip, true, true );
			return $erro;
		}
		$email = $rex['email'];
		if ( ANPA_Socios_Verificacion_REST::bloqueado( $email ) ) {
			return new WP_Error( 'too_many_requests', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$tabela = $wpdb->prefix . 'anpa_codigos_verificacion';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- shared verification-code table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, expira_en FROM {$tabela} WHERE id = %d AND email = %s AND usado = 0", $rex['cod'], $email ) );
		if ( ! $row || ANPA_Socios_Codigo_Generator::is_expired( (int) strtotime( (string) $row->expira_en ) ) ) {
			// A genuine link (its digest matched) whose code is already used or expired is a late click, not a guess: no failure counted.
			return $erro;
		}
		// Single use: only the request that flips the row gets in.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- shared verification-code table.
		if ( 1 !== (int) $wpdb->query( $wpdb->prepare( "UPDATE {$tabela} SET usado = 1 WHERE id = %d AND usado = 0", (int) $row->id ) ) ) {
			return $erro;
		}
		ANPA_Socios_Enlace::borrar( $token );
		ANPA_Socios_Verificacion_REST::limpar_fallos( $email );

		return $email;
	}

	/**
	 * Per-IP cap on code requests whatever the address (keyed by ANPA_Socios_Ip).
	 *
	 * @param  string $ip Request IP.
	 * @return bool True when the request may go on.
	 */
	public static function consumir_ip( string $ip ): bool {
		$chave = 'anpa_codigo_ip_' . ANPA_Socios_Ip::chave( $ip );

		// 1.130.0: public (the company flow shares the cap) and under the shared lock like the other counters.
		return (bool) ANPA_Socios_Rate_Limiter::baixo_bloqueo( $chave, static function () use ( $chave ): bool {
			$agora = time();
			$hist  = get_transient( $chave );
			$hist  = is_array( $hist ) ? array_map( 'intval', $hist ) : array();
			if ( ! ANPA_Socios_Rate_Limiter::permitir( $hist, self::CODIGOS_IP_HORA, HOUR_IN_SECONDS, $agora ) ) {
				return false;
			}
			$hist[] = $agora;
			set_transient( $chave, ANPA_Socios_Rate_Limiter::recentes( $hist, HOUR_IN_SECONDS, $agora ), HOUR_IN_SECONDS );

			return true;
		} );
	}

	/**
	 * Member/company flags of an address for ANPA_Socios_Flow::next() (the
	 * lookup the preflight did before 1.117.0).
	 *
	 * @param  string $email Lower-cased address.
	 * @return array<string,string>
	 */
	private static function flags( string $email ): array {
		global $wpdb;

		$flags = array();

		// 1.56.0: the canteen account (Axustes) uses the company flow. Since 1.77.0
		// Flow::next() gives it (and any active company) priority over a member.
		if ( ANPA_Socios_Config::is_comedor_email( $email ) ) {
			$flags['empresa'] = 'activo';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, estado, baixa_estado, email_sen_confirmar FROM {$wpdb->prefix}anpa_socios WHERE email = %s LIMIT 1", $email ), ARRAY_A );
		// 1.129.0: a second parent whose address is not confirmed counts as a non-member (the same answer).
		if ( is_array( $row ) && 1 !== (int) ( $row['email_sen_confirmar'] ?? 0 ) ) {
			$estado = (string) $row['estado'];
			if ( in_array( $estado, ANPA_Socios_Flow::FLAG_VALUES, true ) ) {
				$flags['socio'] = $estado;
			}
			// A pending baixa request: the area offers to cancel it.
			if ( 'activo' === $estado && 'solicitada' === (string) ( $row['baixa_estado'] ?? '' ) ) {
				$flags['socio_baixa'] = 'solicitada';
			}
		}

		// 1.77.0: an active company wins over a member with the same address.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup.
		$emp_estado = $wpdb->get_var( $wpdb->prepare( 'SELECT estado FROM ' . ANPA_Socios_DB::tabela_empresas() . ' WHERE email = %s LIMIT 1', $email ) );
		if ( is_string( $emp_estado ) && in_array( $emp_estado, ANPA_Socios_Flow::FLAG_VALUES, true ) && ! isset( $flags['empresa'] ) ) {
			$flags['empresa'] = $emp_estado;
		}

		return $flags;
	}
}
