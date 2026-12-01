<?php
/**
 * 1.114.0 (plantillas, paso 3): the email templates the modules contribute.
 *
 * A module adds its templates through the `anpa_socios_plantillas` filter,
 * with the same shape as the core definitions plus what the templates screen
 * needs:
 *
 *     $plantillas['colab_benvida'] = array(
 *         'modulo'        => 'colaboradores',          // module id (registry)
 *         'grupo_titulo'  => 'Colaboradores',          // heading of its group
 *         'subject'       => array( 'Benvida — %s', array( 'association_name' ) ),
 *         'html'          => array( '<p>%s</p>', array( 'comercio' ) ),
 *         'text'          => array( '%s', array( 'comercio' ) ),
 *         'titulo'        => '…', 'cando' => '…', 'destinatarios' => '…', 'descricion' => '…',
 *         'mostras'       => array( 'comercio' => 'Libraría O Exemplo' ),   // sample values
 *         'etiquetas'     => array( 'comercio' => 'Nome do establecemento' ), // labels
 *         'obrigatorias'  => array( 'html' => array( 'comercio' ) ),          // required data
 *     );
 *
 * This class is the ONE seam the store, the catalogue, the samples and the
 * required data read: a module's templates exist (listed, editable, sendable)
 * only while the module is on. While it is off they are simply unknown, so
 * every save / restore / test / preview refuses them; what is stored for them
 * is never touched. The core ids always win: a module cannot replace one.
 *
 * Pure apart from the filter and the module state, both guarded
 * (function_exists / class_exists) and replaceable for the tests (probar()).
 *
 * @since  1.114.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * Templates contributed by the modules.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Plantillas_Modulos {

	/** Filter the modules add their templates on. */
	const FILTRO = 'anpa_socios_plantillas';

	/** Fields of a definition (as in the store). */
	const CAMPOS = array( 'subject', 'html', 'text' );

	/**
	 * Tests only: source of the contributions (null = the filter).
	 *
	 * @var callable|null
	 */
	private static $fonte = null;

	/**
	 * Tests only: whether a module is on (null = ANPA_Socios_Modulos::activo()).
	 *
	 * @var callable|null
	 */
	private static $activo = null;

	/**
	 * Tests: replaces the filter and the module state (null, null = back to WordPress).
	 *
	 * @param  callable|null $fonte  Returns the contributions array.
	 * @param  callable|null $activo Module id => bool.
	 * @return void
	 */
	public static function probar( ?callable $fonte, ?callable $activo ): void {
		self::$fonte  = $fonte;
		self::$activo = $activo;
		self::$memo   = null;
	}

	/**
	 * Per-request cache of todas(): the contributions do not depend on the
	 * modules' state, and every store lookup asks for them. Keyed by locale
	 * (the texts are translated when built).
	 *
	 * @var array{0:string,1:array<string,array<string,mixed>>}|null
	 */
	private static $memo = null;

	/**
	 * Every valid contribution, on or off, in the order given.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function todas(): array {
		$locale = function_exists( 'determine_locale' ) ? (string) determine_locale() : '';
		if ( null !== self::$memo && self::$memo[0] === $locale ) {
			return self::$memo[1];
		}
		if ( null !== self::$fonte ) {
			$bruto = call_user_func( self::$fonte );
		} elseif ( function_exists( 'apply_filters' ) ) {
			$bruto = apply_filters( self::FILTRO, array() );
		} else {
			$bruto = array();
		}
		$out = array();
		foreach ( is_array( $bruto ) ? $bruto : array() as $id => $e ) {
			$n = self::validar( (string) $id, $e );
			if ( null !== $n ) {
				$out[ (string) $id ] = $n;
			}
		}
		// Only cached once WordPress has loaded the modules (a filter added
		// later in the request would otherwise be missed).
		if ( null !== self::$fonte || ! function_exists( 'did_action' ) || did_action( 'init' ) ) {
			self::$memo = array( $locale, $out );
		}
		return $out;
	}

	/**
	 * The contributions of the modules that are on.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function activas(): array {
		$cache = array();
		$out   = array();
		foreach ( self::todas() as $id => $e ) {
			$m = (string) $e['modulo'];
			if ( ! isset( $cache[ $m ] ) ) {
				$cache[ $m ] = self::modulo_activo( $m );
			}
			if ( $cache[ $m ] ) {
				$out[ $id ] = $e;
			}
		}
		return $out;
	}

	/**
	 * The module that contributes a template ('' = core or unknown).
	 *
	 * @param  string $id Template id.
	 * @return string
	 */
	public static function modulo( string $id ): string {
		$t = self::todas();
		return isset( $t[ $id ] ) ? (string) $t[ $id ]['modulo'] : '';
	}

	/**
	 * Whether the template belongs to a module that is off now.
	 *
	 * @param  string $id Template id.
	 * @return bool
	 */
	public static function apagada( string $id ): bool {
		$m = self::modulo( $id );
		return '' !== $m && ! self::modulo_activo( $m );
	}

	/**
	 * Definitions of the active modules' templates (store shape).
	 *
	 * @return array<string,array<string,array{0:string,1:array<int,string>}>>
	 */
	public static function definicions(): array {
		$out = array();
		foreach ( self::activas() as $id => $e ) {
			$out[ $id ] = array(
				'subject' => $e['subject'],
				'html'    => $e['html'],
				'text'    => $e['text'],
			);
		}
		return $out;
	}

	/**
	 * Catalogue entries of the active modules' templates (catalogue shape:
	 * 0 => group, 1 => title, cando, destinatarios, descricion).
	 *
	 * @return array<string,array<int|string,string>>
	 */
	public static function catalogo(): array {
		$out = array();
		foreach ( self::activas() as $id => $e ) {
			$out[ $id ] = array(
				(string) $e['modulo'],
				(string) $e['titulo'],
				'cando'         => (string) $e['cando'],
				'destinatarios' => (string) $e['destinatarios'],
				'descricion'    => (string) $e['descricion'],
			);
		}
		return $out;
	}

	/**
	 * Group headings of the active modules (module id => title).
	 *
	 * @return array<string,string>
	 */
	public static function grupos(): array {
		$out = array();
		foreach ( self::activas() as $e ) {
			$m = (string) $e['modulo'];
			if ( ! isset( $out[ $m ] ) ) {
				$out[ $m ] = '' !== (string) $e['grupo_titulo'] ? (string) $e['grupo_titulo'] : $m;
			}
		}
		return $out;
	}

	/**
	 * One per-template map of the active modules (mostras, etiquetas or obrigatorias).
	 *
	 * @param  string $clave Key of the contribution.
	 * @return array<string,array<string,mixed>>
	 */
	public static function mapa( string $clave ): array {
		$out = array();
		foreach ( self::activas() as $id => $e ) {
			if ( isset( $e[ $clave ] ) && array() !== $e[ $clave ] ) {
				$out[ $id ] = $e[ $clave ];
			}
		}
		return $out;
	}

	/**
	 * A normalised contribution, or null when it is not valid: a bad id, a
	 * core id (it cannot be replaced), no module, or a field that is not
	 * array( string, array of variable names ).
	 *
	 * @param  string $id Template id.
	 * @param  mixed  $e  Contribution.
	 * @return array<string,mixed>|null
	 */
	public static function validar( string $id, $e ): ?array {
		if ( ! is_array( $e ) || 1 !== preg_match( '/^[a-z0-9_]{1,64}$/', $id ) ) {
			return null;
		}
		if ( class_exists( 'ANPA_Socios_Plantillas_Catalogo' ) && isset( ANPA_Socios_Plantillas_Catalogo::PLANTILLAS[ $id ] ) ) {
			return null;
		}
		$modulo = isset( $e['modulo'] ) && is_string( $e['modulo'] ) ? $e['modulo'] : '';
		if ( 1 !== preg_match( '/^[a-z0-9_]{1,64}$/', $modulo ) ) {
			return null;
		}
		$n = array(
			'modulo'       => $modulo,
			'grupo_titulo' => isset( $e['grupo_titulo'] ) && is_string( $e['grupo_titulo'] ) ? $e['grupo_titulo'] : '',
		);
		foreach ( self::CAMPOS as $campo ) {
			$f = $e[ $campo ] ?? null;
			if ( ! is_array( $f ) || ! isset( $f[0], $f[1] ) || ! is_string( $f[0] ) || ! is_array( $f[1] ) ) {
				return null;
			}
			foreach ( $f[1] as $v ) {
				if ( ! is_string( $v ) || 1 !== preg_match( '/^[a-z0-9_]+$/', $v ) ) {
					return null;
				}
			}
			$n[ $campo ] = array( $f[0], array_values( $f[1] ) );
		}
		foreach ( array( 'titulo', 'cando', 'destinatarios', 'descricion' ) as $k ) {
			$n[ $k ] = isset( $e[ $k ] ) && is_string( $e[ $k ] ) ? $e[ $k ] : '';
		}
		if ( '' === $n['titulo'] ) {
			$n['titulo'] = $id;
		}
		foreach ( array( 'mostras', 'etiquetas' ) as $k ) {
			$n[ $k ] = array();
			foreach ( isset( $e[ $k ] ) && is_array( $e[ $k ] ) ? $e[ $k ] : array() as $var => $valor ) {
				if ( is_string( $var ) && is_scalar( $valor ) ) {
					$n[ $k ][ $var ] = (string) $valor;
				}
			}
		}
		$n['obrigatorias'] = array();
		foreach ( isset( $e['obrigatorias'] ) && is_array( $e['obrigatorias'] ) ? $e['obrigatorias'] : array() as $campo => $vars ) {
			if ( in_array( $campo, self::CAMPOS, true ) && is_array( $vars ) ) {
				$n['obrigatorias'][ $campo ] = array_values( array_map( 'strval', $vars ) );
			}
		}
		return $n;
	}

	/**
	 * Whether a module is on.
	 *
	 * @param  string $modulo Module id.
	 * @return bool
	 */
	private static function modulo_activo( string $modulo ): bool {
		if ( null !== self::$activo ) {
			return (bool) call_user_func( self::$activo, $modulo );
		}
		if ( class_exists( 'ANPA_Socios_Modulos' ) ) {
			try {
				return ANPA_Socios_Modulos::activo( $modulo );
			} catch ( \Throwable $e ) {
				return false;
			}
		}
		return false;
	}
}
