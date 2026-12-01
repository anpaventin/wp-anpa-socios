<?php
/**
 * 1.114.0 (plantillas, paso 2): converts a template field between the stored
 * sprintf form (%s, %2$s, %%) and the form the junta edits ({{nome}}).
 *
 * The store keeps every field as a sprintf() text plus an ORDERED list of
 * variable names (ANPA_Socios_Email_Template_Store::get_variables()). Nothing
 * in the storage changes: the editor shows {{name}} and converts back before
 * saving.
 *
 * Semantics follow PHP's sprintf(): a plain %s takes the next argument of an
 * internal counter that positional %N$s tokens do not move, so
 * "%s %s %5$s %s" means arguments 1, 2, 5, 3. A field whose variable list is
 * empty is sent as it is (the renderer does not call sprintf() on it), so it
 * is never converted and a %% in it stays %%.
 *
 * a_printf() returns a result array (never throws):
 *   array( 'ok' => true,  'texto' => string )   on success;
 *   array( 'ok' => false, 'erro'  => string )   with a Galician message.
 *
 * Form of the output, in this order:
 *  1. If a_chaves() of one of the $modelos (the stored text, the default…)
 *     equals the edited text (line endings aside), that modelo is returned as
 *     it is: an untouched field goes back byte for byte, whatever its form.
 *  2. If a modelo uses the same variables in the same order, its token
 *     spellings are reused one by one (so editing only the words of a default
 *     that mixes %s and %5$s keeps those exact tokens).
 *  3. Otherwise %s when the variables appear in list order exactly once
 *     each (the whole list), else %N$s with N the first position of the name.
 *
 * Pure: no WordPress.
 *
 * @since  1.114.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * sprintf form <-> {{name}} form of a template field.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Plantillas_Conversor {

	/** sprintf tokens the templates use: %%, %N$s and %s (in this order). */
	const PATRON_PRINTF = '/%(?:(%)|([1-9][0-9]*)\$s|s)/';

	/** A {{name}} token (spaces inside the braces are tolerated). */
	const PATRON_CHAVE = '/\{\{\s*([^{}]*?)\s*\}\}/u';

	/**
	 * The {{name}} spelling of a variable.
	 *
	 * @param  string $nome Variable name.
	 * @return string
	 */
	public static function chave( string $nome ): string {
		return '{' . '{' . $nome . '}' . '}';
	}

	/**
	 * sprintf text -> {{name}} text. %% becomes %. A token whose position is
	 * not in the list (a text that sprintf() could not render either) and any
	 * other % stay as they are.
	 *
	 * @param  string            $texto Stored text.
	 * @param  array<int,string> $vars  Ordered variable names of the field.
	 * @return string
	 */
	public static function a_chaves( string $texto, array $vars ): string {
		$vars = array_values( array_map( 'strval', $vars ) );
		if ( array() === $vars ) {
			return $texto;
		}
		$seq = 0;
		return (string) preg_replace_callback(
			self::PATRON_PRINTF,
			static function ( array $m ) use ( &$seq, $vars ): string {
				if ( isset( $m[1] ) && '%' === $m[1] ) {
					return '%';
				}
				$i = ( isset( $m[2] ) && '' !== $m[2] ) ? (int) $m[2] - 1 : $seq++;
				return isset( $vars[ $i ] ) ? self::chave( $vars[ $i ] ) : $m[0];
			},
			$texto
		);
	}

	/**
	 * {{name}} text -> sprintf text (see the class comment for the form).
	 *
	 * @param  string            $texto   Edited text.
	 * @param  array<int,string> $vars    Ordered variable names of the field.
	 * @param  array<int,string> $modelos sprintf texts whose form to keep (stored, default).
	 * @return array{ok:bool,texto?:string,erro?:string}
	 */
	public static function a_printf( string $texto, array $vars, array $modelos = array() ): array {
		$vars = array_values( array_map( 'strval', $vars ) );

		// 1. Untouched: the modelo itself.
		foreach ( $modelos as $modelo ) {
			$modelo = (string) $modelo;
			if ( self::lf( self::a_chaves( $modelo, $vars ) ) === self::lf( $texto ) ) {
				return array( 'ok' => true, 'texto' => $modelo );
			}
		}

		$erro = self::validar( $texto, $vars );
		if ( '' !== $erro ) {
			return array( 'ok' => false, 'erro' => $erro );
		}

		// A field without variables is sent as it is: no tokens, no %% escaping.
		if ( array() === $vars ) {
			return array( 'ok' => true, 'texto' => $texto );
		}

		$partes = preg_split( self::PATRON_CHAVE, $texto, -1, PREG_SPLIT_DELIM_CAPTURE );
		$partes = is_array( $partes ) ? $partes : array( $texto );
		$nomes  = array();
		foreach ( $partes as $i => $p ) {
			if ( 1 === $i % 2 ) {
				$nomes[] = (string) $p;
			}
		}

		$grafias = self::grafias( $nomes, $vars, $modelos );

		$out = '';
		$k   = 0;
		foreach ( $partes as $i => $p ) {
			if ( 0 === $i % 2 ) {
				$out .= str_replace( '%', '%%', (string) $p );
			} else {
				$out .= $grafias[ $k++ ];
			}
		}

		return array( 'ok' => true, 'texto' => $out );
	}

	/**
	 * The variable names a {{name}} text uses, in order (repeated ones repeated).
	 *
	 * @param  string $texto Text in {{name}} form.
	 * @return array<int,string>
	 */
	public static function nomes( string $texto ): array {
		if ( ! preg_match_all( self::PATRON_CHAVE, $texto, $m ) ) {
			return array();
		}
		return array_map( 'strval', $m[1] );
	}

	/**
	 * '' when the text is valid for the list, else the message for the junta.
	 *
	 * @param  string            $texto Text in {{name}} form.
	 * @param  array<int,string> $vars  Ordered variable names.
	 * @return string
	 */
	public static function validar( string $texto, array $vars ): string {
		$resto = (string) preg_replace( self::PATRON_CHAVE, '', $texto );
		if ( false !== strpos( $resto, '{{' ) || false !== strpos( $resto, '}}' ) ) {
			return 'Hai unhas chaves mal escritas. Cada dato escríbese con dúas chaves a cada lado, por exemplo ' . self::chave( 'nome' ) . ', ou co seu botón de enriba.';
		}
		$nomes = array_values( array_unique( self::nomes( $texto ) ) );
		if ( array() === $nomes ) {
			return '';
		}
		if ( array() === $vars ) {
			return 'Este campo non leva datos variables: quita ' . implode( ', ', array_map( array( __CLASS__, 'chave' ), $nomes ) ) . '.';
		}
		$desconecidos = array_values( array_diff( $nomes, $vars ) );
		if ( array() !== $desconecidos ) {
			$lista = implode( ', ', array_map( array( __CLASS__, 'chave' ), $desconecidos ) );
			return 1 === count( $desconecidos )
				? 'Este dato non existe neste correo: ' . $lista . '. Usa só os datos dos botóns de enriba.'
				: 'Estes datos non existen neste correo: ' . $lista . '. Usa só os datos dos botóns de enriba.';
		}
		return '';
	}

	/**
	 * The sprintf spelling of every token of a valid text.
	 *
	 * @param  array<int,string> $nomes   Names in text order.
	 * @param  array<int,string> $vars    Ordered variable names.
	 * @param  array<int,string> $modelos Texts whose token spellings to reuse.
	 * @return array<int,string>
	 */
	private static function grafias( array $nomes, array $vars, array $modelos ): array {
		// 2. Same variables in the same order as a modelo: its exact tokens.
		foreach ( $modelos as $modelo ) {
			$tokens = self::tokens( (string) $modelo, $vars );
			if ( array_column( $tokens, 0 ) === $nomes ) {
				return array_column( $tokens, 1 );
			}
		}
		// 3. The whole list in order: %s; otherwise positional.
		if ( $nomes === $vars ) {
			return array_fill( 0, count( $nomes ), '%s' );
		}
		$out = array();
		foreach ( $nomes as $n ) {
			$out[] = '%' . ( (int) array_search( $n, $vars, true ) + 1 ) . '$s';
		}
		return $out;
	}

	/**
	 * The variable tokens of a sprintf text: array of (name, spelling).
	 *
	 * @param  string            $texto sprintf text.
	 * @param  array<int,string> $vars  Ordered variable names.
	 * @return array<int,array{0:string,1:string}>
	 */
	private static function tokens( string $texto, array $vars ): array {
		$out = array();
		$seq = 0;
		if ( ! preg_match_all( self::PATRON_PRINTF, $texto, $m, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $m as $t ) {
			if ( isset( $t[1] ) && '%' === $t[1] ) {
				continue;
			}
			$i = ( isset( $t[2] ) && '' !== $t[2] ) ? (int) $t[2] - 1 : $seq++;
			if ( isset( $vars[ $i ] ) ) {
				$out[] = array( $vars[ $i ], $t[0] );
			}
		}
		return $out;
	}

	/**
	 * Line endings as \n (a browser sends a textarea with CRLF).
	 *
	 * @param  string $s Text.
	 * @return string
	 */
	private static function lf( string $s ): string {
		return str_replace( array( "\r\n", "\r" ), "\n", $s );
	}
}
