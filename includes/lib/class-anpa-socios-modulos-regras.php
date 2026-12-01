<?php
/**
 * 1.112.0 (menu phase 2): the pure rules of the module registry — what a
 * valid module definition is, the order of the modules, whether a switch may
 * change, the state shown to the junta and what to do with a module's hourly
 * event. No WordPress beyond __(); ANPA_Socios_Modulos does the I/O.
 *
 * @since   1.112.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure rules of the module registry.
 *
 * @since 1.112.0
 */
final class ANPA_Socios_Modulos_Regras {

	/** State of a module with no switch. */
	const SEMPRE = 'sempre';

	/** State of a module that is on. */
	const ACTIVO = 'activo';

	/** State of a module that is off. */
	const APAGADO = 'apagado';

	/** cambio(): nothing to do, the module is already as asked. */
	const XA = 'xa';

	/** cambio(): the switch may change. */
	const CAMBIAR = 'cambiar';

	/** Callables a definition may carry (null = none). */
	const CALLABLES = array( 'pode_apagarse', 'ao_acender', 'ao_apagar', 'taboas', 'opcions', 'axustes' );

	/**
	 * A valid module id: lower case letters, digits, «_» and «-», 2 to 40.
	 *
	 * @param  mixed $id Candidate.
	 * @return bool
	 */
	public static function id_valido( $id ): bool {
		return is_string( $id ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{1,39}$/', $id );
	}

	/**
	 * The definition with every key, or the reason it is not valid.
	 *
	 * Required: a valid id, a non-empty `nome` and `descricion`. `opcion_activo`
	 * is '' (always on, no switch) or an option of the plugin («anpa_…»). The
	 * callables are checked with is_callable() and dropped (null) otherwise.
	 *
	 * @param  string              $id  Module id.
	 * @param  array<string,mixed> $def Definition as registered.
	 * @return array<string,mixed>|string Normalised definition, or the reason.
	 */
	/**
	 * A text of a definition as it is kept: the trimmed string, or the
	 * callable that will give it later ('' when it is neither). A plain string
	 * is never taken for a function name.
	 *
	 * @param  mixed $v Value as registered.
	 * @return string|callable
	 */
	private static function texto_ou_tardio( $v ) {
		if ( is_string( $v ) ) {
			return trim( $v );
		}

		return ( $v instanceof \Closure || ( is_array( $v ) && is_callable( $v ) ) ) ? $v : '';
	}

	/**
	 * The definition with its texts as strings (`nome`, `descricion` and the
	 * reason of the recommendation), calling the ones registered as callables.
	 * For showing only: the rules never need the texts.
	 *
	 * @param  array<string,mixed> $def Normalised definition.
	 * @return array<string,mixed>
	 */
	public static function textos( array $def ): array {
		$dar = static function ( $v ): string {
			if ( is_string( $v ) ) {
				return $v;
			}
			$r = is_callable( $v ) ? call_user_func( $v ) : '';

			return is_scalar( $r ) ? trim( (string) $r ) : '';
		};
		$def['nome']       = $dar( $def['nome'] ?? '' );
		$def['descricion'] = $dar( $def['descricion'] ?? '' );
		if ( '' === $def['nome'] ) {
			$def['nome'] = (string) ( $def['id'] ?? '' );
		}
		if ( isset( $def['recomendado'] ) && is_array( $def['recomendado'] ) ) {
			$def['recomendado']['motivo'] = $dar( $def['recomendado']['motivo'] ?? '' );
		}

		return $def;
	}

	public static function normalizar( string $id, array $def ) {
		if ( ! self::id_valido( $id ) ) {
			return 'id';
		}
		// The texts may come as closures (or array callables): modules register
		// while the plugin loads, before WordPress may load translations, so a
		// translated text must not be asked for until someone shows it. They are
		// resolved by textos().
		$nome = self::texto_ou_tardio( $def['nome'] ?? null );
		if ( '' === $nome ) {
			return 'nome';
		}
		$descricion = self::texto_ou_tardio( $def['descricion'] ?? null );
		if ( '' === $descricion ) {
			return 'descricion';
		}
		$opcion = isset( $def['opcion_activo'] ) && is_string( $def['opcion_activo'] ) ? trim( $def['opcion_activo'] ) : '';
		if ( '' !== $opcion && 1 !== preg_match( '/^anpa_[a-z0-9_]{1,60}$/', $opcion ) ) {
			return 'opcion_activo';
		}
		$rec = isset( $def['recomendado'] ) && is_array( $def['recomendado'] ) ? $def['recomendado'] : array();
		$out = array(
			'id'            => $id,
			'nome'          => $nome,
			'descricion'    => $descricion,
			'orde'          => isset( $def['orde'] ) && is_numeric( $def['orde'] ) ? (int) $def['orde'] : 100,
			'opcion_activo' => $opcion,
			'por_defecto'   => '' === $opcion ? true : ! empty( $def['por_defecto'] ),
			'recomendado'   => array(
				'valor'  => ! empty( $rec['valor'] ),
				'motivo' => self::texto_ou_tardio( $rec['motivo'] ?? null ),
			),
			'menu'          => array(),
		);
		foreach ( isset( $def['menu'] ) && is_array( $def['menu'] ) ? $def['menu'] : array() as $slug ) {
			if ( is_string( $slug ) && 1 === preg_match( '/^anpa-socios-[a-z0-9-]{1,40}$/', $slug ) ) {
				$out['menu'][] = $slug;
			}
		}
		$out['menu'] = array_values( array_unique( $out['menu'] ) );
		foreach ( self::CALLABLES as $k ) {
			$out[ $k ] = isset( $def[ $k ] ) && is_callable( $def[ $k ] ) ? $def[ $k ] : null;
		}

		return $out;
	}

	/**
	 * Definitions by `orde`, then by id (the same order on every request).
	 *
	 * @param  array<string,array<string,mixed>> $defs Normalised definitions by id.
	 * @return array<string,array<string,mixed>>
	 */
	public static function ordenar( array $defs ): array {
		uksort(
			$defs,
			static function ( $a, $b ) use ( $defs ): int {
				$o = (int) $defs[ $a ]['orde'] <=> (int) $defs[ $b ]['orde'];
				return 0 !== $o ? $o : strcmp( (string) $a, (string) $b );
			}
		);

		return $defs;
	}

	/**
	 * Whether the module has a switch.
	 *
	 * @param  array<string,mixed> $def Normalised definition.
	 * @return bool
	 */
	public static function ten_interruptor( array $def ): bool {
		return '' !== (string) ( $def['opcion_activo'] ?? '' );
	}

	/**
	 * Whether a module is on, from its stored option value.
	 *
	 * @param  array<string,mixed> $def     Normalised definition.
	 * @param  mixed               $gardado Stored option (null = never saved).
	 * @return bool
	 */
	public static function activo( array $def, $gardado ): bool {
		if ( ! self::ten_interruptor( $def ) ) {
			return true;
		}
		if ( null === $gardado || false === $gardado || '' === $gardado ) {
			return ! empty( $def['por_defecto'] );
		}

		return '1' === (string) $gardado;
	}

	/**
	 * The state the junta sees: SEMPRE, ACTIVO or APAGADO.
	 *
	 * @param  array<string,mixed> $def    Normalised definition.
	 * @param  bool                $activo Whether it is on now.
	 * @return string
	 */
	public static function estado( array $def, bool $activo ): string {
		if ( ! self::ten_interruptor( $def ) ) {
			return self::SEMPRE;
		}

		return $activo ? self::ACTIVO : self::APAGADO;
	}

	/**
	 * Whether the switch may change now.
	 *
	 * @param  array<string,mixed> $def    Normalised definition.
	 * @param  bool                $actual Whether it is on now.
	 * @param  bool                $on     What is asked.
	 * @param  mixed               $pode   What `pode_apagarse` answered (true or a reason); only asked when turning off.
	 * @return string XA, CAMBIAR or the reason it cannot change.
	 */
	public static function cambio( array $def, bool $actual, bool $on, $pode = true ): string {
		if ( ! self::ten_interruptor( $def ) ) {
			return is_string( $pode ) && '' !== trim( $pode ) ? trim( $pode ) : __( 'Este módulo está sempre activo.', 'anpa-socios' );
		}
		if ( $actual === $on ) {
			return self::XA;
		}
		if ( ! $on && true !== $pode ) {
			return is_string( $pode ) && '' !== trim( $pode ) ? trim( $pode ) : __( 'Agora non se pode apagar este módulo.', 'anpa-socios' );
		}

		return self::CAMBIAR;
	}

	/**
	 * How many times a hook is scheduled in a WP-Cron array.
	 *
	 * @param  mixed  $crons _get_cron_array() (timestamp => hook => key => event).
	 * @param  string $hook  Hook name.
	 * @return int
	 */
	public static function eventos( $crons, string $hook ): int {
		$n = 0;
		foreach ( is_array( $crons ) ? $crons : array() as $eventos ) {
			if ( is_array( $eventos ) && isset( $eventos[ $hook ] ) && is_array( $eventos[ $hook ] ) ) {
				$n += count( $eventos[ $hook ] );
			}
		}

		return $n;
	}

	/**
	 * What to do with a module's recurring event so it ends up scheduled
	 * exactly once while the module is on and not at all while it is off:
	 * 'nada', 'programar', 'quitar' or 'reprogramar' (more than one: clear
	 * them all and schedule one).
	 *
	 * @param  bool $activo Whether the module is on.
	 * @param  int  $n      Events scheduled now.
	 * @return string
	 */
	public static function accion_cron( bool $activo, int $n ): string {
		if ( ! $activo ) {
			return $n > 0 ? 'quitar' : 'nada';
		}
		if ( 0 === $n ) {
			return 'programar';
		}

		return $n > 1 ? 'reprogramar' : 'nada';
	}
}
