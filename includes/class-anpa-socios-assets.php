<?php
/**
 * Shared front-end stylesheet (1.125.0).
 *
 * assets/css/anpa-base.css owns every --anpa-* token and the base rules for
 * buttons, boxes and notices. It is registered once here and declared as a
 * dependency of area.css, unified.css and colab.css, so any screen that loads
 * one of them gets the base first.
 *
 * @since  1.125.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ANPA_Socios_Assets {

	const BASE_STYLE = 'anpa-socios-base';

	/**
	 * Registers the shared stylesheet (idempotent) and returns its handle, to be
	 * used as a style dependency.
	 *
	 * @return string Style handle.
	 */
	public static function base_style(): string {
		if ( ! wp_style_is( self::BASE_STYLE, 'registered' ) ) {
			$path = ANPA_SOCIOS_PLUGIN_DIR . 'assets/css/anpa-base.css';
			wp_register_style(
				self::BASE_STYLE,
				plugins_url( 'assets/css/anpa-base.css', ANPA_SOCIOS_PLUGIN_FILE ),
				array(),
				file_exists( $path ) ? (int) filemtime( $path ) : ANPA_SOCIOS_VERSION
			);
		}
		return self::BASE_STYLE;
	}
}
