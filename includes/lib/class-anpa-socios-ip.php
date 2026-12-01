<?php
/**
 * What the per-IP limits of the core are keyed by (1.117.0).
 *
 * Same grouping as the collaborators module's own per-IP key (chave_ip,
 * 1.106.0), kept here so the core never depends on a module: an IPv4 address
 * is its own key, an IPv6 address is grouped by its /64 network (one device
 * owns a whole /64, so limiting single IPv6 addresses limits nothing), and an
 * IPv4-mapped IPv6 address (::ffff:a.b.c.d) counts as that IPv4 address.
 *
 * The key is a keyed digest, so a transient name does not give the address away.
 *
 * @since   1.117.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * IP grouping for rate limits.
 *
 * @since 1.117.0
 */
final class ANPA_Socios_Ip {

	/**
	 * The address or network a limit counts against. Pure.
	 *
	 * @param  string $ip Address as the server saw it.
	 * @return string IPv4 text, «<16 hex>/64» for IPv6, or the input when unparseable.
	 */
	public static function rede( string $ip ): string {
		$ip  = trim( $ip );
		$bin = '' !== $ip ? @inet_pton( $ip ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an odd address is just kept as text.
		if ( is_string( $bin ) && 16 === strlen( $bin ) ) {
			if ( "\0\0\0\0\0\0\0\0\0\0\xff\xff" === substr( $bin, 0, 12 ) ) {
				return (string) inet_ntop( substr( $bin, 12 ) );
			}
			return bin2hex( substr( $bin, 0, 8 ) ) . '/64';
		}

		return $ip;
	}

	/**
	 * Transient-safe key for a per-IP limit: 32 hex characters.
	 *
	 * @param  string      $ip  Address as the server saw it.
	 * @param  string|null $sal Secret for the digest (default: the site's nonce salt).
	 * @return string
	 */
	public static function chave( string $ip, ?string $sal = null ): string {
		if ( null === $sal ) {
			$sal = function_exists( 'wp_salt' ) ? (string) wp_salt( 'nonce' ) : '';
		}

		return substr( hash_hmac( 'sha256', self::rede( $ip ), $sal ), 0, 32 );
	}
}
