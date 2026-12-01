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
	 * @return string 'enviado', 'limitado', 'erro_bd' or 'erro_correo'.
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

		$contexto = self::contexto_correo( self::destino( $email ) );
		$codigo   = ANPA_Socios_Codigo_Generator::generate();
		$hash     = ANPA_Socios_Codigo_Generator::hash_code( $codigo );
		$expira   = date( 'Y-m-d H:i:s', ANPA_Socios_Codigo_Generator::expiry( time() ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- same clock as the other code writers.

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
		if ( false === $inserted ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return 'erro_bd';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- commit of the invalidation + insert.
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return 'erro_bd';
		}

		if ( ! ANPA_Socios_Email::enviar_codigo( $email, $codigo, $contexto ) ) {
			error_log( '[anpa-socios] code email failed (wp_mail)' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- operational SMTP failure signal; no email/code is logged.
			return 'erro_correo';
		}

		return 'enviado';
	}

	/**
	 * Per-IP cap on code requests whatever the address (keyed by ANPA_Socios_Ip).
	 *
	 * @param  string $ip Request IP.
	 * @return bool True when the request may go on.
	 */
	private static function consumir_ip( string $ip ): bool {
		$agora = time();
		$chave = 'anpa_codigo_ip_' . ANPA_Socios_Ip::chave( $ip );
		$hist  = get_transient( $chave );
		$hist  = is_array( $hist ) ? array_map( 'intval', $hist ) : array();
		if ( ! ANPA_Socios_Rate_Limiter::permitir( $hist, self::CODIGOS_IP_HORA, HOUR_IN_SECONDS, $agora ) ) {
			return false;
		}
		$hist[] = $agora;
		set_transient( $chave, ANPA_Socios_Rate_Limiter::recentes( $hist, HOUR_IN_SECONDS, $agora ), HOUR_IN_SECONDS );

		return true;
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
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, estado, baixa_estado FROM {$wpdb->prefix}anpa_socios WHERE email = %s LIMIT 1", $email ), ARRAY_A );
		if ( is_array( $row ) ) {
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
