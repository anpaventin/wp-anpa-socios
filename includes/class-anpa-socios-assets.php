<?php
/**
 * Shared front-end stylesheet (1.125.0).
 *
 * assets/css/anpa-base.css owns every --anpa-* token and the base rules for
 * buttons, boxes and notices. It is registered once here and declared as a
 * dependency of area.css, unified.css and colab.css, so any screen that loads
 * one of them gets the base first. 1.126.0: tabs_script() does the same for the
 * shared tab navigation (assets/js/anpa-pestanas.js).
 *
 * @since  1.125.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ANPA_Socios_Assets {

	const BASE_STYLE = 'anpa-socios-base';
	const TABS_SCRIPT = 'anpa-socios-pestanas';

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

	/**
	 * 1.130.0: the versioned URL of a file that the browser loads only when it is
	 * needed (area.js loadAsset), instead of the page enqueuing it up front.
	 *
	 * @param  string $rel Path inside the plugin, e.g. 'assets/css/colab.css'.
	 * @return string URL with ?ver= the file's modification time.
	 */
	public static function url_diferida( string $rel ): string {
		$path = ANPA_SOCIOS_PLUGIN_DIR . $rel;
		return add_query_arg( 'ver', file_exists( $path ) ? (string) filemtime( $path ) : ANPA_SOCIOS_VERSION, plugins_url( $rel, ANPA_SOCIOS_PLUGIN_FILE ) );
	}

	/**
	 * Registers the shared tab-navigation script (idempotent) and returns its
	 * handle, to be used as a script dependency (1.126.0): the shop panel and the
	 * member area both build their tabs with it.
	 *
	 * @return string Script handle.
	 */
	public static function tabs_script(): string {
		if ( ! wp_script_is( self::TABS_SCRIPT, 'registered' ) ) {
			$path = ANPA_SOCIOS_PLUGIN_DIR . 'assets/js/anpa-pestanas.js';
			wp_register_script(
				self::TABS_SCRIPT,
				plugins_url( 'assets/js/anpa-pestanas.js', ANPA_SOCIOS_PLUGIN_FILE ),
				array(),
				file_exists( $path ) ? (int) filemtime( $path ) : ANPA_SOCIOS_VERSION,
				true
			);
		}
		return self::TABS_SCRIPT;
	}
}
