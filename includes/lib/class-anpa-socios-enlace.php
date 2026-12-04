<?php
/**
 * 1.129.0: the login magic link, shared by every flow (members, shops,
 * companies) and by the email change.
 *
 * The link travels in the same email as the code and is ONE record with it:
 * the stored record only points at the code row it was issued with, so using
 * the link uses up the code, and using (or replacing) the code kills the link.
 * Nothing here consumes anything by itself: the flows do it with a POST.
 *
 * Token rules: 32 random bytes, URL-safe base64; only a keyed digest of it is
 * stored (as the phase-1 token, ANPA_Socios_Area_Session::chave_token_fase1);
 * it only ever travels in the URL fragment (#anpa_enlace=…), never in a query
 * string, so servers and proxies do not see it.
 *
 * @since  1.129.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Token, storage, URL and email block of the magic link.
 *
 * @since 1.129.0
 */
final class ANPA_Socios_Enlace {

	/** Name of the URL fragment parameter that carries the token. */
	const PARAM = 'anpa_enlace';

	/** Prefix of the stored record (the rest is the keyed digest). */
	const PREFIXO = 'anpa_enlace_';

	/** Length of a token: 32 bytes in URL-safe base64 without padding. */
	const LONXITUDE = 43;

	/**
	 * A new random token.
	 *
	 * @return string 43 characters of [A-Za-z0-9_-].
	 */
	public static function novo_token(): string {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	}

	/**
	 * Whether a string has the shape of a token (checked before any lookup).
	 *
	 * @param  string $token Token as the client sent it.
	 * @return bool
	 */
	public static function formato_valido( string $token ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-]{' . self::LONXITUDE . '}$/D', $token );
	}

	/**
	 * Keyed digest of a token: what is stored instead of the token.
	 *
	 * @param  string      $token Raw token.
	 * @param  string|null $key   HMAC key (default: the site's auth salt).
	 * @return string 64 hex characters.
	 */
	public static function digest( string $token, ?string $key = null ): string {
		if ( null === $key ) {
			$key = function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : '';
		}

		return hash_hmac( 'sha256', 'enlace|' . $token, $key );
	}

	/**
	 * Stores the record of a link, named by the digest of its token.
	 *
	 * @param  string              $token  Raw token.
	 * @param  array<string,mixed> $rexistro email, ambito ('area', 'empresa' or 'colab'), cod (code row id), expira (unix time).
	 * @return bool
	 */
	public static function gardar( string $token, array $rexistro ): bool {
		$ttl = (int) ( $rexistro['expira'] ?? 0 ) - time();
		if ( $ttl < 1 ) {
			return false;
		}

		return (bool) set_transient( self::PREFIXO . self::digest( $token ), $rexistro, $ttl );
	}

	/**
	 * The live record of a token, or null (wrong shape, unknown, used or expired).
	 *
	 * @param  string $token Raw token.
	 * @return array{email:string,ambito:string,cod:int,expira:int}|null
	 */
	public static function ler( string $token ): ?array {
		if ( ! self::formato_valido( $token ) ) {
			return null;
		}
		$r = get_transient( self::PREFIXO . self::digest( $token ) );
		if ( ! is_array( $r ) || ! isset( $r['email'], $r['ambito'], $r['cod'], $r['expira'] ) || (int) $r['expira'] <= time() ) {
			return null;
		}

		return array(
			'email'  => (string) $r['email'],
			'ambito' => (string) $r['ambito'],
			'cod'    => (int) $r['cod'],
			'expira' => (int) $r['expira'],
		);
	}

	/**
	 * Forgets a link (it was used, or its code was).
	 *
	 * @param  string $token Raw token.
	 * @return void
	 */
	public static function borrar( string $token ): void {
		delete_transient( self::PREFIXO . self::digest( $token ) );
	}

	/**
	 * The link of a login code that was just stored: creates the token, keeps its
	 * record and returns the URL of the flow's access page with the token in the
	 * fragment.
	 *
	 * @param  string $email     Address the code goes to.
	 * @param  int    $codigo_id Row id of the code (the link and the code are one record).
	 * @param  int    $expira    Unix time the code expires (the link's life is the code's).
	 * @param  string $ambito    'area' (members), 'empresa' (companies) or 'colab' (shops).
	 * @return string URL, or '' when there is no access page or the record was not stored.
	 */
	public static function para_codigo( string $email, int $codigo_id, int $expira, string $ambito ): string {
		if ( $codigo_id < 1 ) {
			return '';
		}
		$pagina = self::pagina( $ambito );
		if ( '' === $pagina ) {
			return '';
		}
		$token = self::novo_token();
		if ( ! self::gardar( $token, array( 'email' => $email, 'ambito' => $ambito, 'cod' => $codigo_id, 'expira' => $expira ) ) ) {
			return '';
		}

		return self::url( $pagina, $token, 'empresa' === $ambito ? 'empresa' : '' );
	}

	/**
	 * The access page of a flow ('' when there is none yet).
	 *
	 * @param  string $ambito 'area', 'empresa' (both on the members' page) or 'colab'.
	 * @return string
	 */
	public static function pagina( string $ambito ): string {
		if ( 'colab' === $ambito ) {
			// The shops' access page, found by its shortcode (the core never names the module's classes).
			return class_exists( 'ANPA_Socios_Hub_Page' ) ? ANPA_Socios_Hub_Page::find_page_url( 'anpa_colaboradores_acceso' ) : '';
		}

		return class_exists( 'ANPA_Socios_Hub_Page' ) ? ANPA_Socios_Hub_Page::find_page_url( 'anpa_socios_area' ) : '';
	}

	/**
	 * The page URL with the token in the fragment (any fragment it had is replaced).
	 *
	 * @param  string $pagina URL of the access page.
	 * @param  string $token  Raw token.
	 * @param  string $tipo   '' (member login), 'empresa' (company login), 'correo' (email change) or 'confirmar' (second parent).
	 * @return string
	 */
	public static function url( string $pagina, string $token, string $tipo = '' ): string {
		$base = explode( '#', $pagina, 2 )[0];

		return $base . '#' . self::PARAM . '=' . rawurlencode( $token ) . ( '' !== $tipo ? '&tipo=' . rawurlencode( $tipo ) : '' );
	}

	/**
	 * The block of the email: a button and the plain URL. Everything escaped.
	 *
	 * @param  string $url   Link URL.
	 * @param  string $tipo  '' (login), 'correo' (email change) or 'confirmar' (second parent, 72 h).
	 * @return string HTML ('' when the URL is empty or not a valid URL).
	 */
	public static function bloque_html( string $url, string $tipo = '' ): string {
		$href = esc_attr( esc_url( $url ) );
		if ( '' === $href ) {
			return '';
		}
		$boton  = 'correo' === $tipo ? __( 'Confirmar o novo correo', 'anpa-socios' ) : __( 'Entrar directamente', 'anpa-socios' );
		$caduca = __( 'Caduca en 15 minutos e só se pode usar unha vez:', 'anpa-socios' );
		if ( 'confirmar' === $tipo ) {
			$boton  = __( 'Confirmar o meu correo', 'anpa-socios' );
			$caduca = __( 'Caduca en 72 horas e só se pode usar unha vez:', 'anpa-socios' );
		}

		return '<p style="margin:24px 0"><a href="' . $href . '" style="display:inline-block;padding:12px 24px;background:#2271b1;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold">' . esc_html( $boton ) . '</a></p>'
			. '<p>' . esc_html( __( 'Se o botón non funciona, copia esta ligazón no navegador.', 'anpa-socios' ) . ' ' . $caduca ) . '</p>'
			. '<p style="word-break:break-all">' . esc_html( $url ) . '</p>';
	}

	/**
	 * The body with the link block: kept as it is when the template already put
	 * the block in (its {{enlace_html}} placeholder), else added after the body.
	 *
	 * @param  string $html   Rendered body.
	 * @param  string $bloque Block from bloque_html() ('' = no link).
	 * @return string
	 */
	public static function con_bloque( string $html, string $bloque ): string {
		if ( '' === $bloque || false !== strpos( $html, $bloque ) ) {
			return $html;
		}

		return $html . $bloque;
	}
}
