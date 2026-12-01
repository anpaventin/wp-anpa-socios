<?php
/**
 * 1.114.0: the plain-text part of every email, generated from its final HTML.
 *
 * Until 1.114.0 every email was HTML only (the «Texto plano» of the templates
 * was stored but never sent). Mail clients that show text, and spam filters
 * that penalise HTML-only messages, now get both parts. Links are kept as
 * «text (url)», list items as lines, paragraphs as blank-line blocks and the
 * entities decoded.
 *
 * Pure: no WordPress.
 *
 * @since  1.114.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * HTML → plain text for the alternative part of the emails.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Correo_Texto {

	/**
	 * Plain text of an HTML email (fragment or full document).
	 *
	 * @param  string $html Final HTML (with the signature).
	 * @return string
	 */
	public static function desde_html( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}
		// Never text: the head (title, styles) and scripts.
		$t = (string) preg_replace( '#<(head|style|script|title)\b[^>]*>.*?</\1\s*>#is', '', $html );
		$t = (string) preg_replace( '#<!--.*?-->#s', '', $t );
		$t = (string) preg_replace( '#<!DOCTYPE[^>]*>#i', '', $t );

		// Source line breaks are spaces in HTML, except inside a block that keeps
		// them (the signature is «white-space:pre-line»).
		$t = (string) preg_replace_callback(
			'#(<(p|div|span|td)\b[^>]*white-space\s*:\s*pre(?:-line|-wrap)?[^>]*>)(.*?)(</\2\s*>)#is',
			static function ( array $m ): string {
				return $m[1] . str_replace( array( "\r\n", "\r", "\n" ), '<br>', $m[3] ) . $m[4];
			},
			$t
		);
		$t = str_replace( array( "\r\n", "\r", "\n", "\t" ), ' ', $t );

		// Links: «text (url)»; only the url when the text is the url itself.
		$t = (string) preg_replace_callback(
			'#<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a\s*>#is',
			static function ( array $m ): string {
				$url   = trim( html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				$texto = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $m[3] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
				$visto = 0 === stripos( $url, 'mailto:' ) ? substr( $url, 7 ) : $url;
				if ( '' === $url || '#' === $url[0] ) {
					return $texto;
				}
				if ( '' === $texto || self::mesma_url( $texto, $visto ) ) {
					return $visto;
				}
				return $texto . ' (' . $visto . ')';
			},
			$t
		);

		// Blocks and lines.
		$t = (string) preg_replace( '#<br\s*/?>#i', "\n", $t );
		$t = (string) preg_replace( '#<hr\b[^>]*>#i', "\n\n-- \n", $t );
		$t = (string) preg_replace( '#<li\b[^>]*>#i', "\n- ", $t );
		$t = (string) preg_replace( '#</li\s*>#i', '', $t );
		$t = (string) preg_replace( '#</?(p|div|h[1-6]|ul|ol|table|tr|blockquote|section|header|footer|body|html)\b[^>]*>#i', "\n\n", $t );
		$t = (string) preg_replace( '#</t[dh]\s*>#i', ' ', $t );

		$t = strip_tags( $t );
		$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$t = str_replace( "\xC2\xA0", ' ', $t );

		// Tidy: spaces inside each line, at most one blank line between blocks.
		$linas = explode( "\n", $t );
		foreach ( $linas as $i => $l ) {
			// No /u: an invalid UTF-8 byte must not make preg_replace() drop the line.
			$l = (string) preg_replace( '/[ \t]+/', ' ', $l );
			$linas[ $i ] = '-- ' === $l ? '-- ' : trim( $l );
		}
		$t = implode( "\n", $linas );
		$t = (string) preg_replace( "/\n{3,}/", "\n\n", $t );

		return trim( $t, "\n " );
	}

	/**
	 * Whether a link text is just its address (with or without the scheme or
	 * the trailing slash).
	 *
	 * @param  string $texto Link text.
	 * @param  string $url   Link address.
	 * @return bool
	 */
	private static function mesma_url( string $texto, string $url ): bool {
		$limpar = static function ( string $s ): string {
			return rtrim( (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', strtolower( trim( $s ) ) ), '/' );
		};
		return $limpar( $texto ) === $limpar( $url );
	}
}
