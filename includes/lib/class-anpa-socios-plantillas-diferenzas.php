<?php
/**
 * 1.114.0 (plantillas, paso 2): a simple line-level diff between the default
 * text of a template and the current one («Ver o texto orixinal»).
 *
 * The HTML bodies are stored on one line, so a "line" here is a piece of text
 * ending at a newline or right after a block tag (</p>, <br>, </li>, <ul>,
 * </ul>, <ol>, </ol>, </h1>…</h4>). Longest common subsequence: removed
 * lines come before the added ones that replace them.
 *
 * Pure: no WordPress.
 *
 * @since  1.114.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * Line diff of two texts.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Plantillas_Diferenzas {

	/** Unchanged, removed (only in the original), added (only in the current one). */
	const IGUAL    = '=';
	const QUITADA  = '-';
	const ENGADIDA = '+';

	/**
	 * The lines of a text (empty and whitespace-only pieces left out).
	 *
	 * @param  string $texto Text.
	 * @return array<int,string>
	 */
	public static function partir( string $texto ): array {
		$texto = str_replace( array( "\r\n", "\r" ), "\n", $texto );
		$texto = (string) preg_replace( '#(</p>|<br\s*/?>|</li>|<ul>|</ul>|<ol>|</ol>|</h[1-4]>)#i', "$1\n", $texto );
		$out   = array();
		foreach ( explode( "\n", $texto ) as $l ) {
			if ( '' !== trim( $l ) ) {
				$out[] = $l;
			}
		}
		return $out;
	}

	/**
	 * Diff of two texts: list of (type, line), type IGUAL, QUITADA or ENGADIDA.
	 *
	 * @param  string $orixinal Original (default) text.
	 * @param  string $actual   Current text.
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function linhas( string $orixinal, string $actual ): array {
		$a = self::partir( $orixinal );
		$b = self::partir( $actual );
		$n = count( $a );
		$m = count( $b );

		// LCS lengths from the end.
		$l = array_fill( 0, $n + 1, array_fill( 0, $m + 1, 0 ) );
		for ( $i = $n - 1; $i >= 0; $i-- ) {
			for ( $j = $m - 1; $j >= 0; $j-- ) {
				$l[ $i ][ $j ] = $a[ $i ] === $b[ $j ] ? $l[ $i + 1 ][ $j + 1 ] + 1 : max( $l[ $i + 1 ][ $j ], $l[ $i ][ $j + 1 ] );
			}
		}

		$out = array();
		$i   = 0;
		$j   = 0;
		while ( $i < $n && $j < $m ) {
			if ( $a[ $i ] === $b[ $j ] ) {
				$out[] = array( self::IGUAL, $a[ $i ] );
				$i++;
				$j++;
			} elseif ( $l[ $i + 1 ][ $j ] >= $l[ $i ][ $j + 1 ] ) {
				$out[] = array( self::QUITADA, $a[ $i ] );
				$i++;
			} else {
				$out[] = array( self::ENGADIDA, $b[ $j ] );
				$j++;
			}
		}
		for ( ; $i < $n; $i++ ) {
			$out[] = array( self::QUITADA, $a[ $i ] );
		}
		for ( ; $j < $m; $j++ ) {
			$out[] = array( self::ENGADIDA, $b[ $j ] );
		}

		return $out;
	}

	/**
	 * Whether the two texts have the same lines.
	 *
	 * @param  string $a Text.
	 * @param  string $b Text.
	 * @return bool
	 */
	public static function iguais( string $a, string $b ): bool {
		return self::partir( $a ) === self::partir( $b );
	}
}
