<?php
/**
 * 1.119.0: the collaboration agreement as a PDF, written in plain PHP (no
 * library, no extension): A4, the standard fonts Helvetica and
 * Helvetica-Bold with the WinAnsi encoding (nothing embedded), lines cut
 * with the AFM widths of those fonts, «Páxina N de M» at the foot of every
 * page and, at the end, who accepted it and when.
 *
 * The structure (title, clauses, paragraphs and «**bold**») is the one of
 * ANPA_Socios_Colab::acordo_bloques(), as on the web. A character WinAnsi
 * does not have becomes an equivalent («≤» → «<=») or «?»; nothing breaks.
 *
 * Used for the copy attached to the email a shop gets when its application
 * reaches the junta (con_adxunto(): a temporary file that is always deleted).
 *
 * Pure but for __(): no other WordPress function is needed (it uses
 * get_temp_dir() and wp_delete_file() when they exist).
 *
 * @since   1.119.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PDF of the collaboration agreement.
 *
 * @since 1.119.0
 */
final class ANPA_Socios_Acordo_Pdf {

	/** Name of the attached file (no version number: the shop never sees it). */
	const NOME_FICHEIRO = 'acordo-de-colaboracion.pdf';

	/** A4 in points. */
	const ANCHO = 595.28;
	const ALTO  = 841.89;

	/** Margins: 22 mm at the sides and on top, 25 mm at the bottom (the page number goes there). */
	const MARXE        = 62.36;
	const MARXE_ARRIBA = 62.36;
	const MARXE_ABAIXO = 70.87;

	/** Body, title, acceptance and foot: size and line height (points). */
	const CORPO          = 10.5;
	const CORPO_LINHA    = 14.5;
	const TITULO         = 15.0;
	const TITULO_LINHA   = 19.0;
	const ACEPTACION     = 10.0;
	const PE             = 8.5;
	const ENTRE_BLOQUES  = 7.0;
	const TRAS_TITULO    = 8.0;
	const ANTES_ACEPTADO = 18.0;

	/** Helvetica widths (1/1000 em) of the WinAnsi codes 32..255 (AFM). */
	const ANCHOS = array(
		278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
		1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
		667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
		333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
		556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584, 350,
		556, 350, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 350, 611, 350,
		350, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 350, 500, 667,
		278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333,
		400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834, 611,
		667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
		722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
		556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556, 500,
	);

	/** Helvetica-Bold widths (1/1000 em) of the WinAnsi codes 32..255 (AFM). */
	const ANCHOS_NEGRA = array(
		278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
		556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
		975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
		667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
		333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
		611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 350,
		556, 350, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 350, 611, 350,
		350, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 350, 500, 667,
		278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333,
		400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834, 611,
		722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278,
		722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611,
		556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278,
		611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611, 556,
	);

	/** Unicode code points of the WinAnsi codes 0x80..0x9F (the rest of 0xA0..0xFF is Latin-1). */
	const WINANSI_80 = array(
		0x20AC => 0x80, 0x201A => 0x82, 0x0192 => 0x83, 0x201E => 0x84, 0x2026 => 0x85, 0x2020 => 0x86,
		0x2021 => 0x87, 0x02C6 => 0x88, 0x2030 => 0x89, 0x0160 => 0x8A, 0x2039 => 0x8B, 0x0152 => 0x8C,
		0x017D => 0x8E, 0x2018 => 0x91, 0x2019 => 0x92, 0x201C => 0x93, 0x201D => 0x94, 0x2022 => 0x95,
		0x2013 => 0x96, 0x2014 => 0x97, 0x02DC => 0x98, 0x2122 => 0x99, 0x0161 => 0x9A, 0x203A => 0x9B,
		0x0153 => 0x9C, 0x017E => 0x9E, 0x0178 => 0x9F,
	);

	/** Equivalents of some characters WinAnsi lacks (ASCII or WinAnsi text). */
	const EQUIVALENTES = array(
		0x2010 => '-', 0x2011 => '-', 0x2012 => "\x96", 0x2015 => "\x97", 0x2212 => '-', 0x2043 => '-',
		0x2032 => "'", 0x2033 => '"', 0x201B => "\x91", 0x201F => "\x93", 0x2264 => '<=', 0x2265 => '>=',
		0x2260 => '!=', 0x2192 => '->', 0x2190 => '<-', 0x2194 => '<->', 0x21D2 => '=>', 0x2248 => '~',
		0x2715 => 'x', 0x2716 => 'x', 0x00D7 => "\xD7", 0x2116 => 'N.', 0x2153 => '1/3', 0x2154 => '2/3',
		0x0131 => 'i', 0x2219 => "\x95", 0x25CF => "\x95", 0x25AA => "\x95", 0x2023 => "\x95",
	);

	// ── The document ────────────────────────────────────────────────────

	/**
	 * The PDF of an agreement text.
	 *
	 * @param  string $texto      Agreement text (as stored: plain text with «**bold**»).
	 * @param  string $aceptacion Sentence at the end («Aceptado o … por … en nome de …»), '' = none.
	 * @return string The PDF bytes ('' when the text is empty).
	 */
	public static function xerar( string $texto, string $aceptacion = '' ): string {
		$bloques = class_exists( 'ANPA_Socios_Colab' ) ? ANPA_Socios_Colab::acordo_bloques( $texto ) : array();
		if ( array() === $bloques ) {
			return '';
		}
		$titulo  = '';
		$largura = self::ANCHO - 2 * self::MARXE;
		$paxinas = array();
		$c       = '';
		$y       = self::ALTO - self::MARXE_ARRIBA;
		$primeiro = true;

		$novo_paxina = static function () use ( &$paxinas, &$c, &$y ): void {
			$paxinas[] = $c;
			$c         = '';
			$y         = self::ALTO - self::MARXE_ARRIBA;
		};

		$pintar = static function ( array $linhas, float $tamano, float $alto, bool $centro, float $antes ) use ( &$c, &$y, &$primeiro, $novo_paxina, $largura ): void {
			if ( ! $primeiro ) {
				$y -= $antes;
			}
			// Keep at least two lines of a block together (or the whole block when shorter).
			$xuntas = min( 2, count( $linhas ) ) * $alto;
			if ( ! $primeiro && $y - $xuntas < self::MARXE_ABAIXO ) {
				$novo_paxina();
			}
			$primeiro = false;
			foreach ( $linhas as $linha ) {
				if ( $y - $alto < self::MARXE_ABAIXO ) {
					$novo_paxina();
				}
				$y -= $alto;
				$ancho = 0.0;
				foreach ( $linha as $s ) {
					$ancho += self::ancho( $s[0], $s[1], $tamano );
				}
				$x  = $centro ? ( self::ANCHO - $ancho ) / 2 : self::MARXE;
				$c .= self::texto_pdf( $linha, $x, $y + ( $alto - $tamano ) / 2 + 0.2 * $tamano, $tamano );
			}
		};

		foreach ( $bloques as $b ) {
			$anacos = array();
			if ( 'clausula' === $b['tipo'] ) {
				$anacos[] = array( (string) $b['numero'] . '. ' . (string) $b['titulo'] . '.', true );
				if ( array() !== $b['anacos'] ) {
					$anacos[] = array( ' ', false );
				}
			}
			foreach ( $b['anacos'] as $a ) {
				$anacos[] = array( (string) $a['texto'], 'titulo' === $b['tipo'] ? true : (bool) $a['forte'] );
			}
			if ( 'titulo' === $b['tipo'] ) {
				$titulo = implode( '', array_column( $anacos, 0 ) );
				$pintar( self::partir( $anacos, $largura, self::TITULO ), self::TITULO, self::TITULO_LINHA, true, 0.0 );
				$y -= self::TRAS_TITULO - self::ENTRE_BLOQUES;
				continue;
			}
			$pintar( self::partir( $anacos, $largura, self::CORPO ), self::CORPO, self::CORPO_LINHA, false, self::ENTRE_BLOQUES );
		}

		$aceptacion = trim( $aceptacion );
		if ( '' !== $aceptacion ) {
			$linhas = self::partir( array( array( $aceptacion, false ) ), $largura, self::ACEPTACION );
			$y     -= self::ANTES_ACEPTADO;
			if ( $y - 8 - count( $linhas ) * self::CORPO_LINHA < self::MARXE_ABAIXO ) {
				$novo_paxina();
			}
			// A thin rule above the sentence.
			$c .= sprintf( "0.6 G 0.5 w %s %s m %s %s l S 0 G\n", self::n( self::MARXE ), self::n( $y ), self::n( self::ANCHO - self::MARXE ), self::n( $y ) );
			$y -= 4;
			$pintar( $linhas, self::ACEPTACION, self::CORPO_LINHA, false, 0.0 );
		}
		$paxinas[] = $c;

		return self::montar( $paxinas, '' !== $titulo ? $titulo : __( 'Acordo de colaboración', 'anpa-socios' ) );
	}

	/**
	 * «Aceptado o DATA por PERSOA en nome de ESTABLECEMENTO.» with the parts
	 * that are known ('' without a date).
	 *
	 * @param  string $data           Date as it is written (d/m/Y).
	 * @param  string $persoa         Who accepted it ('' = unknown).
	 * @param  string $establecemento Shop name ('' = unknown).
	 * @return string
	 */
	public static function frase_aceptacion( string $data, string $persoa, string $establecemento ): string {
		$data           = trim( $data );
		$persoa         = trim( $persoa );
		$establecemento = trim( $establecemento );
		if ( '' === $data ) {
			return '';
		}
		/* translators: %s: date */
		$t = sprintf( __( 'Aceptado o %s', 'anpa-socios' ), $data );
		if ( '' !== $persoa ) {
			/* translators: %s: person */
			$t .= ' ' . sprintf( __( 'por %s', 'anpa-socios' ), $persoa );
		}
		if ( '' !== $establecemento ) {
			/* translators: %s: shop name */
			$t .= ' ' . sprintf( __( 'en nome de %s', 'anpa-socios' ), $establecemento );
		}

		// «… S.L.» already ends the sentence.
		return '.' === substr( $t, -1 ) ? $t : $t . '.';
	}

	// ── The temporary attachment ────────────────────────────────────────

	/**
	 * Calls `$enviar` with the PDF written in a temporary file named
	 * NOME_FICHEIRO (inside a new private folder of the temporary directory),
	 * and deletes file and folder afterwards, also when `$enviar` fails or
	 * throws. Without a PDF, or when it cannot be written, `$enviar` is called
	 * with no attachment: the email goes anyway.
	 *
	 * @param  string   $pdf    PDF bytes ('' = none).
	 * @param  callable $enviar function( array $adxuntos ): mixed.
	 * @param  string   $base   Temporary directory ('' = get_temp_dir()).
	 * @return mixed What `$enviar` returns.
	 */
	public static function con_adxunto( string $pdf, callable $enviar, string $base = '' ) {
		$dir  = '';
		$ruta = '';
		$ok   = false;
		if ( '' !== $pdf ) {
			try {
				$base = '' !== $base ? $base : self::dir_temporal();
				if ( '' !== $base && is_dir( $base ) ) {
					$d = rtrim( $base, '/\\' ) . '/anpa-acordo-' . bin2hex( random_bytes( 8 ) );
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.PHP.NoSilencedErrors.Discouraged -- a private folder in the temporary directory.
					if ( @mkdir( $d, 0700 ) ) {
						$dir  = $d;
						$ruta = $d . '/' . self::NOME_FICHEIRO;
						// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- temporary file, deleted below.
						$ok = strlen( $pdf ) === @file_put_contents( $ruta, $pdf );
					}
				}
			} catch ( \Throwable $e ) {
				$ok = false;
			}
		}
		try {
			return $enviar( $ok ? array( $ruta ) : array() );
		} finally {
			self::borrar( $ruta, $dir );
		}
	}

	/**
	 * Deletes the temporary file and its folder (whatever is there).
	 *
	 * @param  string $ruta File ('' = none).
	 * @param  string $dir  Folder ('' = none).
	 * @return void
	 */
	private static function borrar( string $ruta, string $dir ): void {
		if ( '' !== $ruta && file_exists( $ruta ) ) {
			if ( function_exists( 'wp_delete_file' ) ) {
				wp_delete_file( $ruta );
			}
			if ( file_exists( $ruta ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.PHP.NoSilencedErrors.Discouraged -- our own temporary file.
				@unlink( $ruta );
			}
		}
		if ( '' !== $dir && is_dir( $dir ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged -- our own temporary folder.
			@rmdir( $dir );
		}
	}

	/** @return string The temporary directory. */
	private static function dir_temporal(): string {
		$d = function_exists( 'get_temp_dir' ) ? (string) get_temp_dir() : (string) sys_get_temp_dir();

		return '' !== $d ? $d : (string) sys_get_temp_dir();
	}

	// ── Text ────────────────────────────────────────────────────────────

	/**
	 * UTF-8 text as WinAnsi (cp1252) bytes. Tabs become spaces, control and
	 * invisible characters go, a character WinAnsi lacks becomes its
	 * equivalent or «?» (also each byte of broken UTF-8).
	 *
	 * @param  string $s UTF-8 text.
	 * @return string
	 */
	public static function winansi( string $s ): string {
		$out = '';
		$n   = strlen( $s );
		$i   = 0;
		while ( $i < $n ) {
			$b = ord( $s[ $i ] );
			if ( $b < 0x80 ) {
				$cp = $b;
				++$i;
			} else {
				$len = $b >= 0xF0 && $b <= 0xF4 ? 4 : ( $b >= 0xE0 ? ( $b <= 0xEF ? 3 : 0 ) : ( $b >= 0xC2 ? 2 : 0 ) );
				$cp  = $len > 0 ? $b & ( 0xFF >> ( $len + 1 ) ) : -1;
				for ( $k = 1; $len > 0 && $k < $len; $k++ ) {
					$c = $i + $k < $n ? ord( $s[ $i + $k ] ) : 0;
					if ( 0x80 !== ( $c & 0xC0 ) ) {
						$cp = -1;
						break;
					}
					$cp = ( $cp << 6 ) | ( $c & 0x3F );
				}
				if ( $cp < 0 || ( 3 === $len && ( $cp < 0x800 || ( $cp >= 0xD800 && $cp <= 0xDFFF ) ) ) || ( 4 === $len && ( $cp < 0x10000 || $cp > 0x10FFFF ) ) ) {
					$out .= '?';
					++$i;
					continue;
				}
				$i += $len;
			}
			$out .= self::caracter( $cp );
		}

		return $out;
	}

	/**
	 * One code point as WinAnsi bytes.
	 *
	 * @param  int $cp Code point.
	 * @return string
	 */
	private static function caracter( int $cp ): string {
		if ( 0x09 === $cp ) {
			return ' ';
		}
		if ( 0x0A === $cp ) {
			return "\n";
		}
		if ( $cp < 0x20 || 0x7F === $cp || ( $cp >= 0x80 && $cp < 0xA0 ) || 0xAD === $cp ) {
			return ''; // Control characters and the soft hyphen.
		}
		if ( $cp < 0x7F || ( $cp >= 0xA0 && $cp <= 0xFF ) ) {
			return chr( $cp );
		}
		if ( isset( self::WINANSI_80[ $cp ] ) ) {
			return chr( self::WINANSI_80[ $cp ] );
		}
		if ( isset( self::EQUIVALENTES[ $cp ] ) ) {
			return self::EQUIVALENTES[ $cp ];
		}
		if ( ( $cp >= 0x2000 && $cp <= 0x200A ) || 0x205F === $cp || 0x3000 === $cp ) {
			return ' ';
		}
		if ( 0x202F === $cp ) {
			return "\xA0";
		}
		if ( ( $cp >= 0x200B && $cp <= 0x200F ) || ( $cp >= 0x2060 && $cp <= 0x2064 ) || 0xFEFF === $cp || ( $cp >= 0xFE00 && $cp <= 0xFE0F ) || ( $cp >= 0x0300 && $cp <= 0x036F ) ) {
			return ''; // Invisible: zero-width spaces, joiners, variation selectors, combining marks.
		}

		return '?';
	}

	/**
	 * Width of WinAnsi bytes in points.
	 *
	 * @param  string $s      WinAnsi bytes.
	 * @param  bool   $negra  Helvetica-Bold.
	 * @param  float  $tamano Font size.
	 * @return float
	 */
	public static function ancho( string $s, bool $negra, float $tamano ): float {
		$t = $negra ? self::ANCHOS_NEGRA : self::ANCHOS;
		$w = 0;
		$n = strlen( $s );
		for ( $i = 0; $i < $n; $i++ ) {
			$o  = ord( $s[ $i ] );
			$w += $o >= 32 ? $t[ $o - 32 ] : 0;
		}

		return $w * $tamano / 1000;
	}

	/**
	 * Cuts runs of text into lines that fit a width. A run is
	 * array( UTF-8 text, bold ); "\n" inside a run forces a new line. Words are
	 * cut at spaces; a word longer than the line is cut where it ends.
	 *
	 * @param  array<int,array{0:string,1:bool}> $anacos Runs.
	 * @param  float                             $largura Line width (points).
	 * @param  float                             $tamano  Font size.
	 * @return array<int,array<int,array{0:string,1:bool}>> Lines of WinAnsi runs.
	 */
	public static function partir( array $anacos, float $largura, float $tamano ): array {
		// Words: lists of pieces (WinAnsi, bold), each with whether a space came before.
		$palabras = array();
		$actual   = null;
		$espazo   = false;
		foreach ( $anacos as $a ) {
			$bytes = self::winansi( (string) $a[0] );
			$negra = (bool) $a[1];
			$pezas = preg_split( '/(\n| +)/', $bytes, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
			foreach ( is_array( $pezas ) ? $pezas : array() as $p ) {
				if ( "\n" === $p ) {
					if ( null !== $actual ) {
						$palabras[] = $actual;
					}
					$palabras[] = 'br';
					$actual     = null;
					$espazo     = false;
				} elseif ( ' ' === $p[0] ) {
					if ( null !== $actual ) {
						$palabras[] = $actual;
						$actual     = null;
					}
					$espazo = true;
				} else {
					if ( null === $actual ) {
						$actual = array( 'espazo' => $espazo, 'pezas' => array() );
						$espazo = false;
					}
					$actual['pezas'][] = array( $p, $negra );
				}
			}
		}
		if ( null !== $actual ) {
			$palabras[] = $actual;
		}

		$espaco = self::ancho( ' ', false, $tamano );
		$linhas = array();
		$linha  = array();
		$ancho  = 0.0;
		foreach ( $palabras as $w ) {
			if ( 'br' === $w ) {
				$linhas[] = $linha;
				$linha    = array();
				$ancho    = 0.0;
				continue;
			}
			$aw = 0.0;
			foreach ( $w['pezas'] as $p ) {
				$aw += self::ancho( $p[0], $p[1], $tamano );
			}
			$sep = array() !== $linha && $w['espazo'] ? $espaco : 0.0;
			if ( array() !== $linha && $ancho + $sep + $aw > $largura ) {
				$linhas[] = $linha;
				$linha    = array();
				$ancho    = 0.0;
				$sep      = 0.0;
			}
			if ( $sep > 0 ) {
				$linha[] = array( ' ', $w['pezas'][0][1] );
				$ancho  += $sep;
			}
			foreach ( $w['pezas'] as $p ) {
				// A word longer than a whole line: cut it where the line ends.
				$resto = $p[0];
				while ( '' !== $resto ) {
					$cabe = self::cabe( $resto, $p[1], $tamano, $largura - $ancho );
					if ( 0 === $cabe ) {
						if ( array() === $linha ) {
							$cabe = 1; // Not even one character fits: one per line.
						} else {
							$linhas[] = $linha;
							$linha    = array();
							$ancho    = 0.0;
							continue;
						}
					}
					$parte   = substr( $resto, 0, $cabe );
					$linha[] = array( $parte, $p[1] );
					$ancho  += self::ancho( $parte, $p[1], $tamano );
					$resto   = (string) substr( $resto, $cabe );
					if ( '' !== $resto ) {
						$linhas[] = $linha;
						$linha    = array();
						$ancho    = 0.0;
					}
				}
			}
		}
		if ( array() !== $linha ) {
			$linhas[] = $linha;
		}

		// Neighbour pieces in the same font become one.
		foreach ( $linhas as $i => $l ) {
			$xunta = array();
			foreach ( $l as $p ) {
				$k = count( $xunta ) - 1;
				if ( $k >= 0 && $xunta[ $k ][1] === $p[1] ) {
					$xunta[ $k ][0] .= $p[0];
				} else {
					$xunta[] = $p;
				}
			}
			$linhas[ $i ] = $xunta;
		}

		return $linhas;
	}

	/**
	 * How many bytes of `$s` fit in `$sitio` points.
	 *
	 * @param  string $s      WinAnsi bytes.
	 * @param  bool   $negra  Bold.
	 * @param  float  $tamano Size.
	 * @param  float  $sitio  Room left.
	 * @return int
	 */
	private static function cabe( string $s, bool $negra, float $tamano, float $sitio ): int {
		$n = strlen( $s );
		$w = 0.0;
		for ( $i = 0; $i < $n; $i++ ) {
			$w += self::ancho( $s[ $i ], $negra, $tamano );
			if ( $w > $sitio + 0.001 ) {
				return $i;
			}
		}

		return $n;
	}

	// ── PDF syntax ──────────────────────────────────────────────────────

	/**
	 * One line of runs at (x, y).
	 *
	 * @param  array<int,array{0:string,1:bool}> $linha  WinAnsi runs.
	 * @param  float                             $x      Left (points).
	 * @param  float                             $y      Baseline (points).
	 * @param  float                             $tamano Size.
	 * @return string Content stream operators.
	 */
	private static function texto_pdf( array $linha, float $x, float $y, float $tamano ): string {
		if ( array() === $linha ) {
			return '';
		}
		$c = 'BT ' . self::n( $x ) . ' ' . self::n( $y ) . ' Td';
		foreach ( $linha as $p ) {
			$c .= ' /' . ( $p[1] ? 'F2' : 'F1' ) . ' ' . self::n( $tamano ) . ' Tf (' . self::escapar( $p[0] ) . ') Tj';
		}

		return $c . " ET\n";
	}

	/**
	 * A literal string body (backslash, parentheses and CR escaped).
	 *
	 * @param  string $s Bytes.
	 * @return string
	 */
	private static function escapar( string $s ): string {
		return strtr( $s, array( '\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '\\r' ) );
	}

	/**
	 * A number as PDF writes it (dot, two decimals at most).
	 *
	 * @param  float $v Number.
	 * @return string
	 */
	private static function n( float $v ): string {
		$s = rtrim( rtrim( sprintf( '%.2F', $v ), '0' ), '.' );

		return '' === $s || '-0' === $s ? '0' : $s;
	}

	/**
	 * Text in UTF-16BE with a BOM, as a hex string (document information).
	 *
	 * @param  string $s UTF-8 text.
	 * @return string
	 */
	private static function utf16( string $s ): string {
		$h = 'FEFF';
		if ( preg_match_all( '/./us', $s, $m ) ) {
			foreach ( $m[0] as $ch ) {
				$cp = self::punto( $ch );
				if ( $cp >= 0x10000 ) {
					$cp -= 0x10000;
					$h  .= sprintf( '%04X%04X', 0xD800 | ( $cp >> 10 ), 0xDC00 | ( $cp & 0x3FF ) );
				} else {
					$h .= sprintf( '%04X', $cp );
				}
			}
		}

		return '<' . $h . '>';
	}

	/**
	 * The code point of one UTF-8 character.
	 *
	 * @param  string $ch Character.
	 * @return int
	 */
	private static function punto( string $ch ): int {
		$b = array_values( (array) unpack( 'C*', $ch ) );
		$n = count( $b );
		if ( 1 === $n ) {
			return (int) $b[0];
		}
		$cp = (int) $b[0] & ( 0xFF >> ( $n + 1 ) );
		for ( $i = 1; $i < $n; $i++ ) {
			$cp = ( $cp << 6 ) | ( (int) $b[ $i ] & 0x3F );
		}

		return $cp;
	}

	/**
	 * The whole file: catalog, pages, the two fonts, the information and one
	 * page and content stream per page with «Páxina N de M» at its foot.
	 *
	 * @param  array<int,string> $paxinas Content of each page.
	 * @param  string            $titulo  Document title (UTF-8).
	 * @return string
	 */
	private static function montar( array $paxinas, string $titulo ): string {
		$total = count( $paxinas );
		$obx   = array(
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
			4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
			5 => '<< /Title ' . self::utf16( $titulo ) . ' /Producer (ANPA Socios) /CreationDate (D:' . gmdate( 'YmdHis' ) . "Z) >>",
		);
		$fillos = array();
		foreach ( $paxinas as $i => $contido ) {
			/* translators: 1: page number, 2: number of pages */
			$pe   = self::winansi( sprintf( __( 'Páxina %1$d de %2$d', 'anpa-socios' ), $i + 1, $total ) );
			$x    = ( self::ANCHO - self::ancho( $pe, false, self::PE ) ) / 2;
			$fluxo = $contido . '0.4 g ' . rtrim( self::texto_pdf( array( array( $pe, false ) ), $x, self::MARXE_ABAIXO / 2, self::PE ) ) . " 0 g\n";
			$p         = 6 + 2 * $i;
			$fillos[]  = $p . ' 0 R';
			$obx[ $p ] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::n( self::ANCHO ) . ' ' . self::n( self::ALTO ) . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ( $p + 1 ) . ' 0 R >>';
			$obx[ $p + 1 ] = '<< /Length ' . strlen( $fluxo ) . " >>\nstream\n" . $fluxo . "\nendstream";
		}
		$obx[2] = '<< /Type /Pages /Kids [' . implode( ' ', $fillos ) . '] /Count ' . $total . ' >>';
		ksort( $obx );

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $obx as $n => $corpo ) {
			$offsets[ $n ] = strlen( $pdf );
			$pdf          .= $n . " 0 obj\n" . $corpo . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$size = count( $obx ) + 1;
		$pdf .= "xref\n0 " . $size . "\n0000000000 65535 f \n";
		for ( $n = 1; $n < $size; $n++ ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offsets[ $n ] );
		}

		return $pdf . 'trailer' . "\n<< /Size " . $size . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
	}
}
