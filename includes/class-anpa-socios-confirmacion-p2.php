<?php
/**
 * 1.129.0: confirmation of the second parent's email.
 *
 * A second parent added (at sign-up or from the area) or whose address was
 * changed stays «pendente de confirmar» until they press the button of the
 * emailed link: until then they cannot sign in (no code is issued, no session
 * is opened), they get no mailing, and the confirmation email is the only one
 * they receive. The first parent is not affected, and every second parent that
 * existed before this version counts as confirmed (the column defaults to 0).
 *
 * The link is the one of ANPA_Socios_Enlace (random token, only its keyed digest
 * is stored, fragment URL, interstitial page with a POST button), with a life of
 * 72 hours. Opening the page never confirms anything: only the POST does, once.
 *
 * @since   1.129.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pending state, link, confirmation and resend of a second parent's address.
 *
 * @since 1.129.0
 */
final class ANPA_Socios_Confirmacion_P2 {

	/** Life of the confirmation link: 72 hours. */
	const TTL = 259200;

	/** Confirmation emails that may be sent per second parent and hour (first send included). */
	const ENVIOS_HORA = 3;

	/** Record kind in ANPA_Socios_Enlace (it never opens a session). */
	const AMBITO = 'confirmar';

	/**
	 * Whether the member with this address is a second parent whose address is not confirmed.
	 *
	 * @param  string $email Address.
	 * @return bool
	 */
	public static function sen_confirmar( string $email ): bool {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		if ( '' === $email ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT email_sen_confirmar FROM ' . ANPA_Socios_DB::tabela_socios() . ' WHERE email = %s LIMIT 1', $email ), ARRAY_A );

		return is_array( $row ) && 1 === (int) ( $row['email_sen_confirmar'] ?? 0 );
	}

	/**
	 * Sends the confirmation email with a new link (the previous link of this member stops working).
	 *
	 * @param  int    $socio_id Second parent's member id.
	 * @param  string $email    Address to confirm.
	 * @param  string $nome     First name (greeting).
	 * @param  bool   $contar   False when the caller already recorded this send (reenviar does, under its lock).
	 * @return bool True when the email was accepted.
	 */
	public static function enviar( int $socio_id, string $email, string $nome = '', bool $contar = true ): bool {
		$email  = strtolower( trim( $email ) );
		$pagina = ANPA_Socios_Enlace::pagina( 'area' );
		if ( $socio_id < 1 || '' === $email || '' === $pagina ) {
			return false;
		}
		$vello = get_transient( 'anpa_p2_conf_' . $socio_id );
		if ( is_string( $vello ) && '' !== $vello ) {
			delete_transient( ANPA_Socios_Enlace::PREFIXO . $vello );
		}
		$token = ANPA_Socios_Enlace::novo_token();
		if ( ! ANPA_Socios_Enlace::gardar( $token, array( 'email' => $email, 'ambito' => self::AMBITO, 'cod' => $socio_id, 'expira' => time() + self::TTL ) ) ) {
			return false;
		}
		set_transient( 'anpa_p2_conf_' . $socio_id, ANPA_Socios_Enlace::digest( $token ), self::TTL );
		if ( $contar ) {
			self::contar_envio( $socio_id ); // 1.130.0: the first mail counts towards the hourly cap too.
		}

		return ANPA_Socios_Email::enviar_confirmacion_segundo_proxenitor( $email, $nome, ANPA_Socios_Enlace::url( $pagina, $token, self::AMBITO ) );
	}

	/**
	 * Sign-up: sends the confirmation to the second parent's row that the alta just
	 * created in this family, and only to it (an address that already belonged to a
	 * member is left untouched and gets nothing).
	 *
	 * @param  string $email      Second parent's address.
	 * @param  int    $familia_id Family of the alta.
	 * @return void
	 */
	public static function enviar_se_pendente( string $email, int $familia_id ): void {
		global $wpdb;
		$email = strtolower( trim( $email ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only lookup of the row just inserted.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, nome, familia_id, email_sen_confirmar FROM ' . ANPA_Socios_DB::tabela_socios() . ' WHERE email = %s LIMIT 1', $email ), ARRAY_A );
		if ( is_array( $row ) && 1 === (int) ( $row['email_sen_confirmar'] ?? 0 ) && (int) ( $row['familia_id'] ?? 0 ) === $familia_id ) {
			self::enviar( (int) $row['id'], $email, (string) ( $row['nome'] ?? '' ) );
		}
	}

	/**
	 * Resend (first parent's area, or the junta): limited to ENVIOS_HORA per second parent and hour.
	 *
	 * @param  int    $socio_id Second parent's member id.
	 * @param  string $email    Their address.
	 * @param  string $nome     First name.
	 * @return true|WP_Error
	 */
	public static function reenviar( int $socio_id, string $email, string $nome = '' ) {
		if ( ! self::sen_confirmar( $email ) ) {
			return new WP_Error( 'anpa_p2_nada_pendente', __( 'Ese correo non está pendente de confirmar.', 'anpa-socios' ), array( 'status' => 409 ) );
		}
		$chave    = 'anpa_p2_reenvio_' . $socio_id;
		$admitido = ANPA_Socios_Rate_Limiter::baixo_bloqueo(
			$chave,
			static function () use ( $chave ): bool {
				$hist = get_transient( $chave );
				$hist = is_array( $hist ) ? array_map( 'intval', $hist ) : array();
				$agora = time();
				if ( ! ANPA_Socios_Rate_Limiter::permitir( $hist, self::ENVIOS_HORA, HOUR_IN_SECONDS, $agora ) ) {
					return false;
				}
				// 1.130.0: check and record in the same locked step (no gap between two concurrent resends).
				$hist[] = $agora;
				set_transient( $chave, ANPA_Socios_Rate_Limiter::recentes( $hist, HOUR_IN_SECONDS, $agora ), HOUR_IN_SECONDS );
				return true;
			}
		);
		if ( ! $admitido ) {
			return new WP_Error( 'anpa_area_rate_limited', __( 'Xa se enviou o correo varias veces. Agarda un pouco e téntao de novo.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		if ( ! self::enviar( $socio_id, $email, $nome, false ) ) {
			return new WP_Error( 'anpa_area_email_send_failed', __( 'Non se puido enviar o correo. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 500 ) );
		}

		return true;
	}

	/**
	 * Records one confirmation mail of this second parent in the hourly history (under the shared lock).
	 *
	 * @param  int $socio_id Second parent's member id.
	 * @return void
	 */
	private static function contar_envio( int $socio_id ): void {
		$chave = 'anpa_p2_reenvio_' . $socio_id;
		$paso = static function () use ( $chave ): bool {
			$hist   = get_transient( $chave );
			$hist   = is_array( $hist ) ? array_map( 'intval', $hist ) : array();
			$agora  = time();
			$hist[] = $agora;
			set_transient( $chave, ANPA_Socios_Rate_Limiter::recentes( $hist, HOUR_IN_SECONDS, $agora ), HOUR_IN_SECONDS );
			return true;
		};
		// 1.130.0: a mail already sent is still counted when the lock is not obtained.
		ANPA_Socios_Rate_Limiter::baixo_bloqueo( $chave, $paso, $paso );
	}

	/**
	 * The button of the interstitial (POST): confirms the address once.
	 *
	 * @param  string $token Raw token from the request body.
	 * @param  string $ip    Request IP.
	 * @return string|WP_Error The confirmed address, or the error to answer.
	 */
	public static function confirmar( string $token, string $ip ) {
		global $wpdb;
		if ( '' === $ip ) {
			return new WP_Error( 'origin_unknown', __( 'Non se puido determinar a orixe da solicitude', 'anpa-socios' ), array( 'status' => 400 ) );
		}
		// 1.130.0: only a failed attempt uses up the per-IP budget (checked here, counted on each failure below).
		if ( ! ANPA_Socios_Verificacion_REST::limite_ip_verificacion( $ip, false ) ) {
			return new WP_Error( 'too_many_requests', __( 'Demasiados intentos. Téntao de novo máis tarde.', 'anpa-socios' ), array( 'status' => 429 ) );
		}
		$erro = new WP_Error( 'anpa_enlace_invalido', __( 'A ligazón non é válida ou xa non se pode usar. Pídelle ao outro proxenitor/titor que che reenvíe a confirmación desde a área de socios/as, ou escribe á ANPA.', 'anpa-socios' ), array( 'status' => 400 ) );
		$rex  = ANPA_Socios_Enlace::ler( $token );
		if ( null === $rex || self::AMBITO !== $rex['ambito'] ) {
			ANPA_Socios_Verificacion_REST::limite_ip_verificacion( $ip, true, true );
			return $erro;
		}
		// Single use: only the request that flips the flag of THIS member and THIS address confirms.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the confirmation itself.
		$feito = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_DB::tabela_socios() . " SET email_sen_confirmar = 0 WHERE id = %d AND email = %s AND email_sen_confirmar = 1 AND estado <> 'baixa'", $rex['cod'], $rex['email'] ) );
		if ( 1 !== $feito ) {
			// A genuine link (its digest matched) already used or no longer pending is a late click, not a guess: not counted.
			return $erro;
		}
		ANPA_Socios_Enlace::borrar( $token );
		delete_transient( 'anpa_p2_conf_' . $rex['cod'] );

		return $rex['email'];
	}
}
