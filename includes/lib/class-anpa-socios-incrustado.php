<?php
/**
 * 1.114.0: the rules of the «embedded» mode of the plugin's admin screens.
 *
 * The setup wizard opens the screen where a setting is changed inside a
 * floating window (an iframe) instead of a new tab. That screen is the very
 * same one (same form, same validation, same handler): only the query arg
 * PARAM tells WordPress to leave out the menu, the toolbar and the footer.
 * After a form is saved its handler redirects back to the screen; the flag is
 * kept on that redirect when the form came from an embedded screen, so the
 * window keeps showing the screen without the admin around it.
 *
 * Pure (no WordPress): the hooks are in ANPA_Socios_Incrustado_Page.
 *
 * @since   1.114.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Embedded mode rules.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Incrustado {

	/** Query arg of the embedded mode (value '1'). */
	const PARAM = 'anpa_incrustado';

	/** `page` of the plugin's admin screens. */
	const PATRON_PAGE = '/^anpa-socios(-[a-z0-9-]+)?$/';

	/**
	 * Whether a raw request value asks for the embedded mode.
	 *
	 * @param  mixed $raw Raw value of PARAM.
	 * @return bool
	 */
	public static function pedido( $raw ): bool {
		return is_string( $raw ) && '1' === $raw;
	}

	/**
	 * The query args of a URL.
	 *
	 * @param  string $url URL.
	 * @return array<string,mixed>
	 */
	private static function args( string $url ): array {
		$q = parse_url( $url, PHP_URL_QUERY );
		if ( ! is_string( $q ) || '' === $q ) {
			return array();
		}
		parse_str( $q, $args );

		return is_array( $args ) ? $args : array();
	}

	/**
	 * Whether a URL carries the embedded flag.
	 *
	 * @param  string $url URL.
	 * @return bool
	 */
	public static function marcada( string $url ): bool {
		$args = self::args( $url );

		return isset( $args[ self::PARAM ] ) && self::pedido( $args[ self::PARAM ] );
	}

	/**
	 * Whether a URL is an admin screen of this plugin (admin.php?page=anpa-socios…).
	 *
	 * @param  string $url        Candidate.
	 * @param  string $admin_base Admin base URL (ends with «/wp-admin/»).
	 * @return bool
	 */
	public static function pantalla_do_plugin( string $url, string $admin_base ): bool {
		if ( '' === $admin_base || 0 !== strpos( $url, $admin_base . 'admin.php?' ) ) {
			return false;
		}
		$args = self::args( $url );

		return isset( $args['page'] ) && is_string( $args['page'] ) && 1 === preg_match( self::PATRON_PAGE, $args['page'] );
	}

	/**
	 * The URL with the embedded flag (before the fragment), unchanged when it
	 * already has it.
	 *
	 * @param  string $url URL.
	 * @return string
	 */
	public static function engadir( string $url ): string {
		if ( self::marcada( $url ) ) {
			return $url;
		}
		$frag = '';
		$hash = strpos( $url, '#' );
		if ( false !== $hash ) {
			$frag = substr( $url, $hash );
			$url  = substr( $url, 0, $hash );
		}

		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . self::PARAM . '=1' . $frag;
	}

	/**
	 * Where a redirect goes: when the request came from an embedded screen
	 * (its referer has the flag) and it goes back to a screen of the plugin,
	 * the flag is kept; anything else is left as it is.
	 *
	 * @param  string $location   Redirect target.
	 * @param  string $referer    Referer of the request ('' = none).
	 * @param  string $admin_base Admin base URL.
	 * @return string
	 */
	public static function manter( string $location, string $referer, string $admin_base ): string {
		if ( '' === $referer || ! self::marcada( $referer ) || ! self::pantalla_do_plugin( $location, $admin_base ) ) {
			return $location;
		}

		return self::engadir( $location );
	}
}
