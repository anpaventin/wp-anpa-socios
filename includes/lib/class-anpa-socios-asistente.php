<?php
/**
 * 1.112.0 (menu phase 2): the ground for the setup wizard — the shape of a
 * settings catalogue entry, the catalogue of the plugin-wide settings, the
 * grouping into steps and the rule that decides when the wizard is offered.
 *
 * 1.113.0: the rules of the wizard screen (ANPA_Socios_Asistente_Page): the
 * order of the steps, «new options since the last time», which entries can
 * be applied in place, the choices of each entry, the stored state and its
 * transitions, the «show by itself» rule, the notice and the summary.
 *
 * Pure (no WordPress beyond __()): the values and the admin URL builder are
 * passed in by ANPA_Socios_Modulos.
 *
 * An entry:
 * - clave        option name or logical id (stable),
 * - grupo        short title of the step (or sub-heading) it belongs to,
 * - etiqueta     what it is called on the screen,
 * - axuda        one plain sentence: what it does,
 * - tipo         one of TIPOS,
 * - valor        current value (read through the existing getters),
 * - recomendado  recommended value, or null when there is no clear one,
 * - motivo       why (or what to weigh when recomendado is null),
 * - onde         admin URL of the screen where it is edited today,
 * - obrigatorio  the plugin cannot work without it,
 * - desde        1.113.0: plugin version that introduced the entry,
 * - opcions      (seleccion only, optional) value => label,
 * - paso         1.113.0 (optional) id of the core step (PASOS_XERAIS),
 * - aplicar      1.113.0 (optional) how the wizard applies a value in place:
 *                array( 'ANPA_Socios_…', 'method' ), called as
 *                method( $valor, $clave ) and returning true or an error
 *                text — always the setter the settings screen uses — or
 *                APLICAR_MODULO for a module switch (ANPA_Socios_Modulos::cambiar()).
 *                Without it the wizard only opens the screen of `onde`.
 * - campo        1.114.0 (optional) id of the field of a settings form that
 *                the wizard prints inside the step (the very same row of
 *                that screen, ANPA_Socios_Admin_Settings::render_campo())
 *                and saves through that screen's own writer when the step is
 *                saved. An entry with `aplicar` keeps its choices instead.
 *
 * 1.114.0: an entry with neither opens its screen in a floating window over
 * the wizard (the same screen, embedded: ANPA_Socios_Incrustado).
 *
 * @since   1.112.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings catalogue and wizard rules.
 *
 * @since 1.112.0
 */
final class ANPA_Socios_Asistente {

	/** Option with the wizard state (see estado()). */
	const OPCION = 'anpa_socios_asistente';

	/** Keys every entry has. */
	const CLAVES = array( 'clave', 'grupo', 'etiqueta', 'axuda', 'tipo', 'valor', 'recomendado', 'motivo', 'onde', 'obrigatorio', 'desde' );

	/** 1.113.0: keys an entry may have. */
	const OPCIONAIS = array( 'opcions', 'paso', 'aplicar', 'campo' );

	/** Kinds of setting. */
	const TIPOS = array( 'interruptor', 'texto', 'correo', 'numero', 'seleccion', 'paxina', 'accion' );

	/** Step of the module switches (core level, before the modules' own steps). */
	const GRUPO_MODULOS = 'Módulos';

	/** 1.113.0: version of every entry that existed when the wizard came (the baseline). */
	const DESDE_BASE = '1.113.0';

	/** 1.113.0: ids of the core steps, in their order. */
	const PASOS_XERAIS = array( 'asociacion', 'socios', 'correos', 'seguridade' );

	/** 1.113.0: id of the step of the module switches. */
	const PASO_MODULOS = 'modulos';

	/** 1.113.0: id of the summary (the end, not a step). */
	const PASO_FIN = 'fin';

	/** 1.113.0: entries the core does not place go to this step. */
	const PASO_OUTROS = 'outros';

	/** 1.113.0: `aplicar` of a module switch. */
	const APLICAR_MODULO = 'modulo';

	/** 1.113.0: the choices of an entry. «Deixar como está» is always the default. */
	const DEIXAR      = 'deixar';
	const RECOMENDADO = 'recomendado';
	/** A module switch carries its target, so a stale page never flips it the wrong way. */
	const ACTIVAR     = 'activar';
	const APAGAR      = 'apagar';

	/** 1.113.0: notice that offers the whole review. */
	const AVISO_REVISAR = 'revisar';

	/** 1.113.0: prefix of the notice that offers only the new options. */
	const AVISO_NOVAS = 'novas:';

	/** 1.113.0: the wizard mode that shows only the new options. */
	const SO_NOVAS = 'novas';

	/** Ids (claves, steps). */
	const PATRON_ID = '/^[a-z][a-z0-9_]{1,80}$/';

	/** Plugin versions. */
	const PATRON_VERSION = '/^\d{1,4}\.\d{1,5}\.\d{1,6}$/';

	/**
	 * Why an entry is not valid, or '' when it is.
	 *
	 * @param  mixed  $e          Candidate entry.
	 * @param  string $admin_base Admin base URL (admin_url( '' )).
	 * @return string '' or the first problem found.
	 */
	public static function problema( $e, string $admin_base ): string {
		if ( ! is_array( $e ) ) {
			return 'non é unha lista';
		}
		foreach ( self::CLAVES as $k ) {
			if ( ! array_key_exists( $k, $e ) ) {
				return 'falta ' . $k;
			}
		}
		foreach ( array( 'clave', 'grupo', 'etiqueta', 'axuda', 'motivo' ) as $k ) {
			if ( ! is_string( $e[ $k ] ) || '' === trim( $e[ $k ] ) ) {
				return 'baleiro ' . $k;
			}
		}
		if ( 1 !== preg_match( self::PATRON_ID, $e['clave'] ) ) {
			return 'clave';
		}
		if ( ! in_array( $e['tipo'], self::TIPOS, true ) ) {
			return 'tipo';
		}
		if ( ! is_bool( $e['obrigatorio'] ) ) {
			return 'obrigatorio';
		}
		if ( ! self::onde_valido( $e['onde'], $admin_base ) ) {
			return 'onde';
		}
		if ( ! is_string( $e['desde'] ) || 1 !== preg_match( self::PATRON_VERSION, $e['desde'] ) ) {
			return 'desde';
		}
		if ( 'seleccion' === $e['tipo'] && isset( $e['opcions'] ) && ( ! is_array( $e['opcions'] ) || array() === $e['opcions'] ) ) {
			return 'opcions';
		}
		if ( isset( $e['paso'] ) && ( ! is_string( $e['paso'] ) || 1 !== preg_match( self::PATRON_ID, $e['paso'] ) ) ) {
			return 'paso';
		}
		if ( isset( $e['aplicar'] ) && ! self::aplicar_valido( $e['aplicar'] ) ) {
			return 'aplicar';
		}
		if ( isset( $e['campo'] ) && ( ! is_string( $e['campo'] ) || 1 !== preg_match( self::PATRON_ID, $e['campo'] ) ) ) {
			return 'campo';
		}

		return '';
	}

	/**
	 * Whether `aplicar` names a setter of this plugin (or a module switch).
	 *
	 * @param  mixed $a Candidate.
	 * @return bool
	 */
	public static function aplicar_valido( $a ): bool {
		if ( self::APLICAR_MODULO === $a ) {
			return true;
		}

		return is_array( $a ) && array( 0, 1 ) === array_keys( $a ) && is_string( $a[0] ) && is_string( $a[1] )
			&& 1 === preg_match( '/^ANPA_Socios_[A-Za-z0-9_]{1,80}$/', $a[0] )
			&& 1 === preg_match( '/^[a-z][a-z0-9_]{1,80}$/', $a[1] );
	}

	/**
	 * Whether a URL is an admin screen of this plugin.
	 *
	 * @param  mixed  $url        Candidate.
	 * @param  string $admin_base Admin base URL (ends with «/wp-admin/»).
	 * @return bool
	 */
	public static function onde_valido( $url, string $admin_base ): bool {
		return is_string( $url ) && '' !== $admin_base && 0 === strpos( $url, $admin_base . 'admin.php?page=anpa-socios' );
	}

	/**
	 * The valid entries, each with exactly its keys (and the optional ones it
	 * has: `opcions` for a seleccion, `paso`, `aplicar`), the duplicates of a
	 * clave dropped (the first one stays).
	 *
	 * @param  mixed  $entradas   Candidate entries.
	 * @param  string $admin_base Admin base URL.
	 * @return array<int,array<string,mixed>>
	 */
	public static function limpar( $entradas, string $admin_base ): array {
		$out  = array();
		$vist = array();
		foreach ( is_array( $entradas ) ? $entradas : array() as $e ) {
			if ( '' !== self::problema( $e, $admin_base ) || isset( $vist[ $e['clave'] ] ) ) {
				continue;
			}
			$vist[ $e['clave'] ] = true;
			$limpa               = array();
			foreach ( self::CLAVES as $k ) {
				$limpa[ $k ] = $e[ $k ];
			}
			if ( 'seleccion' === $e['tipo'] && isset( $e['opcions'] ) ) {
				$limpa['opcions'] = $e['opcions'];
			}
			foreach ( array( 'paso', 'aplicar', 'campo' ) as $k ) {
				if ( isset( $e[ $k ] ) ) {
					$limpa[ $k ] = $e[ $k ];
				}
			}
			$out[] = $limpa;
		}

		return $out;
	}

	/**
	 * Whether a value counts as «not set».
	 *
	 * @param  mixed $v Value.
	 * @return bool
	 */
	public static function baleiro( $v ): bool {
		return null === $v || false === $v || ( is_string( $v ) && '' === trim( $v ) ) || array() === $v;
	}

	/**
	 * Claves of the mandatory entries still unset.
	 *
	 * @param  array<int,array<string,mixed>> $entradas Valid entries.
	 * @return array<int,string>
	 */
	public static function pendentes( array $entradas ): array {
		$out = array();
		foreach ( $entradas as $e ) {
			if ( ! empty( $e['obrigatorio'] ) && self::baleiro( $e['valor'] ?? null ) ) {
				$out[] = (string) $e['clave'];
			}
		}

		return $out;
	}

	/**
	 * Entries grouped into steps, in the order the groups first appear.
	 *
	 * @param  array<int,array<string,mixed>> $entradas Valid entries.
	 * @param  string                         $modulo   Module id ('' = the core).
	 * @return array<int,array{grupo:string,modulo:string,entradas:array,pendentes:int}>
	 */
	public static function agrupar( array $entradas, string $modulo = '' ): array {
		$pasos = array();
		foreach ( $entradas as $e ) {
			$g = (string) $e['grupo'];
			if ( ! isset( $pasos[ $g ] ) ) {
				$pasos[ $g ] = array( 'grupo' => $g, 'modulo' => $modulo, 'entradas' => array(), 'pendentes' => 0 );
			}
			$pasos[ $g ]['entradas'][] = $e;
		}
		foreach ( $pasos as $g => $p ) {
			$pasos[ $g ]['pendentes'] = count( self::pendentes( $p['entradas'] ) );
		}

		return array_values( $pasos );
	}

	// ── 1.113.0: the steps of the wizard ───────────────────────────────

	/**
	 * The steps in their order: Asociación, Socios, Correos e avisos,
	 * Seguridade e copias (the core entries by their `paso`; an entry without
	 * one goes to a last core step), Módulos (the switch of every module, on
	 * or off) and then one step per module that is on, with the module's
	 * other entries (their `grupo` becomes a sub-heading).
	 *
	 * @param  array<int,array<string,mixed>> $xeral   Valid core entries.
	 * @param  array<int,array<string,mixed>> $modulos In order: id, nome, activo (bool), opcion_activo ('' = no switch), entradas (valid entries) and, optionally, pode_apagarse (true or the reason it cannot be turned off now).
	 * @return array<int,array{id:string,grupo:string,modulo:string,entradas:array,pendentes:int}>
	 */
	public static function pasos( array $xeral, array $modulos ): array {
		$por_paso = array();
		$outros   = array();
		foreach ( $xeral as $e ) {
			$p = isset( $e['paso'] ) && in_array( $e['paso'], self::PASOS_XERAIS, true ) ? $e['paso'] : '';
			if ( '' === $p ) {
				$outros[] = $e;
			} else {
				$por_paso[ $p ][] = $e;
			}
		}
		$pasos = array();
		foreach ( self::PASOS_XERAIS as $id ) {
			if ( ! empty( $por_paso[ $id ] ) ) {
				$pasos[] = self::paso( $id, (string) $por_paso[ $id ][0]['grupo'], '', $por_paso[ $id ] );
			}
		}
		if ( array() !== $outros ) {
			$pasos[] = self::paso( self::PASO_OUTROS, (string) $outros[0]['grupo'], '', $outros );
		}

		$switches = array();
		$propias  = array();
		foreach ( $modulos as $m ) {
			if ( ! is_array( $m ) || ! isset( $m['id'] ) || ! is_string( $m['id'] ) || 1 !== preg_match( self::PATRON_ID, $m['id'] ) ) {
				continue;
			}
			$opcion = isset( $m['opcion_activo'] ) && is_string( $m['opcion_activo'] ) ? $m['opcion_activo'] : '';
			$suas   = array();
			foreach ( isset( $m['entradas'] ) && is_array( $m['entradas'] ) ? $m['entradas'] : array() as $e ) {
				if ( '' !== $opcion && $e['clave'] === $opcion ) {
					$e['grupo'] = self::GRUPO_MODULOS;
					$switches[] = self::interruptor( $e, array_key_exists( 'pode_apagarse', $m ) ? $m['pode_apagarse'] : true );
				} else {
					$suas[] = $e;
				}
			}
			if ( ! empty( $m['activo'] ) && array() !== $suas ) {
				$propias[] = self::paso( 'modulo_' . $m['id'], isset( $m['nome'] ) && is_string( $m['nome'] ) && '' !== trim( $m['nome'] ) ? $m['nome'] : $m['id'], $m['id'], $suas );
			}
		}
		if ( array() !== $switches ) {
			$pasos[] = self::paso( self::PASO_MODULOS, self::GRUPO_MODULOS, '', $switches );
		}

		return array_merge( $pasos, $propias );
	}

	/**
	 * What the wizard shows for a module switch. Off: the registry's advice
	 * (whether to start using it) and «Activar o módulo». On: never «turn it
	 * off» as a recommendation — no recommended value, a neutral reason and
	 * the explicit «Apagar o módulo»; and when the module says it cannot be
	 * turned off now, that reason and no choice at all (as its Módulos card).
	 *
	 * @param  array<string,mixed> $e    Switch entry.
	 * @param  mixed               $pode true, or the reason it cannot be turned off.
	 * @return array<string,mixed>
	 */
	public static function interruptor( array $e, $pode ): array {
		if ( empty( $e['valor'] ) ) {
			return $e;
		}
		$e['recomendado'] = null;
		if ( true !== $pode ) {
			unset( $e['aplicar'] );
			$e['motivo'] = is_string( $pode ) && '' !== trim( $pode ) ? trim( $pode ) : __( 'Agora non se pode apagar.', 'anpa-socios' );
			return $e;
		}
		$e['motivo'] = __( 'Xa está activado. Apágao só se a asociación deixa de usar este módulo: os datos consérvanse.', 'anpa-socios' );

		return $e;
	}

	/**
	 * One step.
	 *
	 * @param  string $id       Step id.
	 * @param  string $grupo    Title.
	 * @param  string $modulo   Module id ('' = the core).
	 * @param  array  $entradas Entries.
	 * @return array{id:string,grupo:string,modulo:string,entradas:array,pendentes:int}
	 */
	private static function paso( string $id, string $grupo, string $modulo, array $entradas ): array {
		return array(
			'id'        => $id,
			'grupo'     => $grupo,
			'modulo'    => $modulo,
			'entradas'  => array_values( $entradas ),
			'pendentes' => count( self::pendentes( $entradas ) ),
		);
	}

	/**
	 * The entries introduced after a version (every entry when it is '').
	 *
	 * @param  array<int,array<string,mixed>> $entradas Valid entries.
	 * @param  string                         $version  Version the wizard was last finished at.
	 * @return array<int,array<string,mixed>>
	 */
	public static function novas( array $entradas, string $version ): array {
		if ( 1 !== preg_match( self::PATRON_VERSION, $version ) ) {
			return array_values( $entradas );
		}
		$out = array();
		foreach ( $entradas as $e ) {
			if ( isset( $e['desde'] ) && is_string( $e['desde'] ) && version_compare( $e['desde'], $version, '>' ) ) {
				$out[] = $e;
			}
		}

		return $out;
	}

	/**
	 * The steps with only the entries introduced after a version (the steps
	 * left empty are dropped).
	 *
	 * @param  array<int,array<string,mixed>> $pasos   pasos().
	 * @param  string                         $version Version.
	 * @return array<int,array<string,mixed>>
	 */
	public static function filtrar_novas( array $pasos, string $version ): array {
		$out = array();
		foreach ( $pasos as $p ) {
			$n = self::novas( $p['entradas'], $version );
			if ( array() !== $n ) {
				$p['entradas']  = $n;
				$p['pendentes'] = count( self::pendentes( $n ) );
				$out[]          = $p;
			}
		}

		return $out;
	}

	/**
	 * Every entry of the steps.
	 *
	 * @param  array<int,array<string,mixed>> $pasos Steps.
	 * @return array<int,array<string,mixed>>
	 */
	public static function entradas( array $pasos ): array {
		$out = array();
		foreach ( $pasos as $p ) {
			foreach ( $p['entradas'] as $e ) {
				$out[] = $e;
			}
		}

		return $out;
	}

	/**
	 * Where a step is: its number (from 1), the total and its neighbours. An
	 * unknown id is the first step; after the last one comes PASO_FIN.
	 *
	 * @param  array<int,array<string,mixed>> $pasos Steps.
	 * @param  string                         $id    Requested step id.
	 * @return array{id:string,indice:int,total:int,anterior:string,seguinte:string}
	 */
	public static function posicion( array $pasos, string $id ): array {
		$ids   = array_values( array_map( 'strval', array_column( $pasos, 'id' ) ) );
		$total = count( $ids );
		if ( 0 === $total ) {
			return array( 'id' => '', 'indice' => 0, 'total' => 0, 'anterior' => '', 'seguinte' => self::PASO_FIN );
		}
		$i = array_search( $id, $ids, true );
		$i = false === $i ? 0 : (int) $i;

		return array(
			'id'       => $ids[ $i ],
			'indice'   => $i + 1,
			'total'    => $total,
			'anterior' => $i > 0 ? $ids[ $i - 1 ] : '',
			'seguinte' => $i + 1 < $total ? $ids[ $i + 1 ] : self::PASO_FIN,
		);
	}

	/**
	 * The step with that id, or null.
	 *
	 * @param  array<int,array<string,mixed>> $pasos Steps.
	 * @param  string                         $id    Step id.
	 * @return array<string,mixed>|null
	 */
	public static function paso_por_id( array $pasos, string $id ): ?array {
		foreach ( $pasos as $p ) {
			if ( $id === $p['id'] ) {
				return $p;
			}
		}

		return null;
	}

	// ── 1.113.0: what can be done with an entry ────────────────────────

	/**
	 * 'aplicar' when the wizard can change the entry in place (through its
	 * `aplicar`); 1.114.0: 'campo' when the wizard prints the field of its
	 * settings form inside the step (`campo`); 'pantalla' when it opens the
	 * screen where it is edited (in a floating window).
	 *
	 * @param  array<string,mixed> $e Valid entry.
	 * @return string
	 */
	public static function modo( array $e ): string {
		if ( isset( $e['aplicar'] ) && self::aplicar_valido( $e['aplicar'] ) ) {
			return 'aplicar';
		}

		return isset( $e['campo'] ) && is_string( $e['campo'] ) && 1 === preg_match( self::PATRON_ID, $e['campo'] ) ? 'campo' : 'pantalla';
	}

	/**
	 * 1.114.0: the fields of a step printed inside it (the `campo` of its
	 * entries in mode 'campo', each once, in order).
	 *
	 * @param  array<string,mixed> $paso Step.
	 * @return array<int,string>
	 */
	public static function campos( array $paso ): array {
		$out = array();
		foreach ( isset( $paso['entradas'] ) && is_array( $paso['entradas'] ) ? $paso['entradas'] : array() as $e ) {
			if ( is_array( $e ) && 'campo' === self::modo( $e ) && ! in_array( $e['campo'], $out, true ) ) {
				$out[] = (string) $e['campo'];
			}
		}

		return $out;
	}

	/**
	 * 1.114.0: what changed in the fields of a step once it was saved — each
	 * entry in mode 'campo' whose value differs, with its value before and
	 * after as the junta reads them.
	 *
	 * @param  array<string,mixed>            $antes   The step before saving.
	 * @param  array<int,array<string,mixed>> $despois The entries read again after saving.
	 * @return array<int,array{etiqueta:string,antes:string,despois:string}>
	 */
	public static function cambios_campos( array $antes, array $despois ): array {
		$novo = array();
		foreach ( $despois as $e ) {
			if ( is_array( $e ) && isset( $e['clave'] ) && is_string( $e['clave'] ) ) {
				$novo[ $e['clave'] ] = $e;
			}
		}
		$out = array();
		foreach ( isset( $antes['entradas'] ) && is_array( $antes['entradas'] ) ? $antes['entradas'] : array() as $e ) {
			if ( ! is_array( $e ) || 'campo' !== self::modo( $e ) || ! isset( $novo[ $e['clave'] ] ) ) {
				continue;
			}
			$agora = $novo[ $e['clave'] ]['valor'] ?? null;
			if ( self::igual( $e, $e['valor'], $agora ) || ( self::baleiro( $e['valor'] ) && self::baleiro( $agora ) ) ) {
				continue;
			}
			$out[] = array(
				'etiqueta' => (string) $e['etiqueta'],
				'antes'    => self::texto_valor( $e, $e['valor'] ),
				'despois'  => self::texto_valor( $e, $agora ),
			);
		}

		return $out;
	}

	/**
	 * Whether two values of an entry are the same setting.
	 *
	 * @param  array<string,mixed> $e Entry.
	 * @param  mixed               $a Value.
	 * @param  mixed               $b Value.
	 * @return bool
	 */
	public static function igual( array $e, $a, $b ): bool {
		if ( 'interruptor' === $e['tipo'] ) {
			return (bool) $a === (bool) $b;
		}
		if ( 'numero' === $e['tipo'] ) {
			return is_numeric( $a ) && is_numeric( $b ) && (int) $a === (int) $b;
		}

		return is_scalar( $a ) && is_scalar( $b ) && (string) $a === (string) $b;
	}

	/**
	 * The choices the wizard offers for an entry, the first being the default:
	 * always «Deixar como está»; «Aplicar o recomendado» when it can be applied
	 * in place and differs from the current value; for a module switch, the
	 * target that differs from its current state (ACTIVAR when off, APAGAR
	 * when on), because the Módulos step is where the junta chooses which
	 * modules to use.
	 *
	 * @param  array<string,mixed> $e Valid entry.
	 * @return array<int,string>
	 */
	public static function escollas( array $e ): array {
		$out = array( self::DEIXAR );
		if ( 'aplicar' !== self::modo( $e ) ) {
			return $out;
		}
		if ( self::APLICAR_MODULO === $e['aplicar'] ) {
			$out[] = $e['valor'] ? self::APAGAR : self::ACTIVAR;
		} elseif ( null !== $e['recomendado'] && ! self::igual( $e, $e['valor'], $e['recomendado'] ) ) {
			$out[] = self::RECOMENDADO;
		}

		return $out;
	}

	/**
	 * The value a choice stores, or null when it changes nothing (or is not
	 * one of the entry's choices). The recommended value always comes from
	 * the catalogue, never from the request; a module target that is already
	 * the current state (the page was stale) does nothing.
	 *
	 * @param  array<string,mixed> $e       Valid entry (with its current value).
	 * @param  mixed               $escolla Posted choice.
	 * @return mixed|null
	 */
	public static function valor_escollido( array $e, $escolla ) {
		if ( ! is_string( $escolla ) || ! in_array( $escolla, self::escollas( $e ), true ) ) {
			return null;
		}
		if ( self::RECOMENDADO === $escolla ) {
			return $e['recomendado'];
		}
		if ( self::ACTIVAR === $escolla ) {
			return true;
		}
		if ( self::APAGAR === $escolla ) {
			return false;
		}

		return null;
	}

	/**
	 * A value as the junta reads it (never more than a short line; a secret
	 * is never a value of the catalogue: an `accion` says only whether it is
	 * done).
	 *
	 * @param  array<string,mixed> $e Entry.
	 * @param  mixed               $v Value.
	 * @return string Plain text.
	 */
	public static function texto_valor( array $e, $v ): string {
		switch ( $e['tipo'] ) {
			case 'interruptor':
				if ( isset( $e['aplicar'] ) && self::APLICAR_MODULO === $e['aplicar'] ) {
					return $v ? __( 'Activo', 'anpa-socios' ) : __( 'Apagado', 'anpa-socios' );
				}
				return $v ? __( 'Activado', 'anpa-socios' ) : __( 'Desactivado', 'anpa-socios' );
			case 'accion':
				if ( null === $v ) {
					return '—'; // Nothing the wizard can tell (e.g. whether a backup was downloaded).
				}
				return self::baleiro( $v ) ? __( 'Sen configurar', 'anpa-socios' ) : __( 'Configurado', 'anpa-socios' );
			case 'numero':
				return is_numeric( $v ) ? (string) (int) $v : __( 'Sen configurar', 'anpa-socios' );
			case 'seleccion':
				if ( is_scalar( $v ) && isset( $e['opcions'] ) && is_array( $e['opcions'] ) && isset( $e['opcions'][ (string) $v ] ) ) {
					return (string) $e['opcions'][ (string) $v ];
				}
				break;
		}
		if ( self::baleiro( $v ) || ! is_scalar( $v ) ) {
			return __( '(baleiro)', 'anpa-socios' );
		}
		$t = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( (string) $v ) ) );
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $t ) > 80 ) {
			return mb_substr( $t, 0, 79 ) . '…';
		}

		return strlen( $t ) > 80 ? substr( $t, 0, 79 ) . '…' : $t;
	}

	/**
	 * The recommended value as the junta reads it, or '' when there is none
	 * to show (no clear one, or an action: then only the reason is shown).
	 *
	 * @param  array<string,mixed> $e Entry.
	 * @return string Plain text.
	 */
	public static function texto_recomendado( array $e ): string {
		if ( null === $e['recomendado'] || 'accion' === $e['tipo'] ) {
			return '';
		}

		return self::texto_valor( $e, $e['recomendado'] );
	}

	// ── 1.113.0: the stored state ──────────────────────────────────────

	/**
	 * The stored wizard state with every key:
	 * - feito       the wizard was finished at least once,
	 * - version     plugin version when it was last finished ('' = never),
	 * - saltados    ids of the steps skipped,
	 * - nova        recorded at activation: the site was brand new,
	 * - aberto      the wizard was opened at least once,
	 * - descartado  the notice the junta dismissed (see aviso()).
	 *
	 * @param  mixed $raw Stored option.
	 * @return array{feito:bool,version:string,saltados:array<int,string>,nova:bool,aberto:bool,descartado:string}
	 */
	public static function estado( $raw ): array {
		$raw      = is_array( $raw ) ? $raw : array();
		$saltados = array();
		foreach ( isset( $raw['saltados'] ) && is_array( $raw['saltados'] ) ? $raw['saltados'] : array() as $s ) {
			if ( is_string( $s ) && 1 === preg_match( self::PATRON_ID, $s ) ) {
				$saltados[] = $s;
			}
		}
		$version    = isset( $raw['version'] ) && is_string( $raw['version'] ) ? $raw['version'] : '';
		$descartado = isset( $raw['descartado'] ) && is_string( $raw['descartado'] ) ? $raw['descartado'] : '';

		return array(
			'feito'      => ! empty( $raw['feito'] ),
			'version'    => $version,
			'saltados'   => array_values( array_unique( $saltados ) ),
			'nova'       => isset( $raw['nova'] ) && true === $raw['nova'],
			'aberto'     => ! empty( $raw['aberto'] ),
			'descartado' => self::AVISO_REVISAR === $descartado || 1 === preg_match( '/^novas:\d{1,4}\.\d{1,5}\.\d{1,6}$/', $descartado ) ? $descartado : '',
		);
	}

	/**
	 * Plugin activation: whether this is a brand-new site — no schema version
	 * stored yet (asked before the tables are created), nothing stored for
	 * the wizard, no banking key and no member rows. A site updating from any
	 * earlier version, or one with data whose schema version went missing
	 * (a half-done first install, legacy tables), is never new.
	 *
	 * @param  mixed $db_version     Stored schema version option (null/false when missing).
	 * @param  mixed $estado_gardado Stored wizard option (null/false when missing).
	 * @param  bool  $ten_clave      The banking public key option exists.
	 * @param  bool  $ten_socios     The members table exists and holds rows.
	 * @return bool
	 */
	public static function instalacion_nova( $db_version, $estado_gardado, bool $ten_clave, bool $ten_socios ): bool {
		return ( null === $db_version || false === $db_version || '' === $db_version ) && ! is_array( $estado_gardado ) && ! $ten_clave && ! $ten_socios;
	}

	/**
	 * The state after skipping a step.
	 *
	 * @param  array<string,mixed> $estado State.
	 * @param  string              $id     Step id.
	 * @return array<string,mixed>
	 */
	public static function saltar( array $estado, string $id ): array {
		$estado = self::estado( $estado );
		if ( 1 === preg_match( self::PATRON_ID, $id ) && ! in_array( $id, $estado['saltados'], true ) ) {
			$estado['saltados'][] = $id;
		}

		return $estado;
	}

	/**
	 * The state after saving a step (it is no longer skipped).
	 *
	 * @param  array<string,mixed> $estado State.
	 * @param  string              $id     Step id.
	 * @return array<string,mixed>
	 */
	public static function gardado( array $estado, string $id ): array {
		$estado             = self::estado( $estado );
		$estado['saltados'] = array_values( array_diff( $estado['saltados'], array( $id ) ) );

		return $estado;
	}

	/**
	 * The state after opening the wizard.
	 *
	 * @param  array<string,mixed> $estado State.
	 * @return array<string,mixed>
	 */
	public static function abrir( array $estado ): array {
		$estado           = self::estado( $estado );
		$estado['aberto'] = true;

		return $estado;
	}

	/**
	 * The state after «Rematar»: done at this version (the notices start
	 * again from here: only options newer than this version are offered).
	 *
	 * @param  array<string,mixed> $estado  State.
	 * @param  string              $version Plugin version.
	 * @return array<string,mixed>
	 */
	public static function rematar( array $estado, string $version ): array {
		$estado               = self::estado( $estado );
		$estado['feito']      = true;
		$estado['aberto']     = true;
		$estado['version']    = 1 === preg_match( self::PATRON_VERSION, $version ) ? $version : $estado['version'];
		$estado['descartado'] = '';

		return $estado;
	}

	/**
	 * The state after dismissing a notice.
	 *
	 * @param  array<string,mixed> $estado State.
	 * @param  string              $aviso  aviso().
	 * @return array<string,mixed>
	 */
	public static function descartar( array $estado, string $aviso ): array {
		$estado               = self::estado( $estado );
		$estado['descartado'] = $aviso;

		return self::estado( $estado );
	}

	// ── 1.113.0: when the wizard is offered ────────────────────────────

	/**
	 * Whether the wizard opens by itself: ONLY on a site recorded as brand
	 * new at activation, once its first-install setup (the banking key) is
	 * done, until it has been opened once. Nothing else makes it pop up.
	 *
	 * @param  array<string,mixed> $estado      estado().
	 * @param  bool                $setup_feito First-install setup done.
	 * @return bool
	 */
	public static function debe_amosarse( array $estado, bool $setup_feito ): bool {
		$estado = self::estado( $estado );

		return $estado['nova'] && $setup_feito && ! $estado['feito'] && ! $estado['aberto'];
	}

	/**
	 * The discreet notice of the plugin screens, as a tag ('' = none):
	 * AVISO_REVISAR while the wizard was never finished, AVISO_NOVAS plus the
	 * newest `desde` when it was finished and an update brought options newer
	 * than that version. A dismissed tag is not shown again; a later update
	 * with newer options gives a new tag.
	 *
	 * @param  array<string,mixed>            $estado      estado().
	 * @param  bool                           $setup_feito First-install setup done.
	 * @param  array<int,array<string,mixed>> $novas       novas() of every entry since estado['version'].
	 * @return string
	 */
	public static function aviso( array $estado, bool $setup_feito, array $novas ): string {
		$estado = self::estado( $estado );
		if ( ! $setup_feito ) {
			return '';
		}
		if ( ! $estado['feito'] ) {
			$tag = self::AVISO_REVISAR;
		} else {
			$max = '';
			foreach ( $novas as $e ) {
				$d = isset( $e['desde'] ) && is_string( $e['desde'] ) ? $e['desde'] : '';
				if ( 1 === preg_match( self::PATRON_VERSION, $d ) && ( '' === $max || version_compare( $d, $max, '>' ) ) ) {
					$max = $d;
				}
			}
			if ( '' === $max ) {
				return '';
			}
			$tag = self::AVISO_NOVAS . $max;
		}

		return $tag === $estado['descartado'] ? '' : $tag;
	}

	/**
	 * Whether a request is one of the plugin's own admin screens (the only
	 * place the notice may appear).
	 *
	 * @param  string $pagenow WordPress' $pagenow.
	 * @param  string $page    The `page` query arg.
	 * @return bool
	 */
	public static function pantalla_do_plugin( string $pagenow, string $page ): bool {
		return 'admin.php' === $pagenow && 1 === preg_match( '/^anpa-socios(-[a-z0-9-]+)?$/', $page );
	}

	// ── 1.114.0: the WordPress plugins the site needs ──────────────────

	/** 1.114.0: id of the first step (the WordPress plugins). */
	const PASO_PLUGINS = 'plugins';

	/** 1.114.0: how much a plugin matters. */
	const PLUGIN_NECESARIO   = 'necesario';
	const PLUGIN_RECOMENDADO = 'recomendado';

	/** 1.114.0: the state of a plugin on this site. */
	const PLUGIN_FALTA          = 'falta';
	const PLUGIN_INACTIVO       = 'inactivo';
	const PLUGIN_SEN_CONFIGURAR = 'sen_configurar';
	const PLUGIN_LISTO          = 'listo';

	/**
	 * 1.114.0: the WordPress plugins the wizard checks first, each with:
	 * - id            stable id,
	 * - nome          name as it shows in Plugins,
	 * - ficheiro      its main file (folder/file.php),
	 * - alternativas  other plugins that do the same job (file => name):
	 *                 with one of them active the need is covered,
	 * - nivel         PLUGIN_NECESARIO or PLUGIN_RECOMENDADO,
	 * - para          one plain sentence: why the site needs it,
	 * - como          the steps to install and set it up,
	 * - buscar        what to type in Plugins → Engadir novo,
	 * - axustes       its settings screen («admin.php?…»), or ''.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function plugins_wp(): array {
		return array(
			array(
				'id'           => 'smtp',
				'nome'         => 'WP Mail SMTP',
				'ficheiro'     => 'wp-mail-smtp/wp_mail_smtp.php',
				'alternativas' => array(
					'post-smtp/postman-smtp.php'    => 'Post SMTP',
					'fluent-smtp/fluent-smtp.php'   => 'FluentSMTP',
					'easy-wp-smtp/easy-wp-smtp.php' => 'Easy WP SMTP',
				),
				'nivel'        => self::PLUGIN_NECESARIO,
				'para'         => __( 'A web envía por correo os códigos para entrar, as altas e os avisos á xunta. Sen un servizo de correo (SMTP) moitos deses correos acaban no spam ou non chegan.', 'anpa-socios' ),
				'como'         => array(
					__( 'Instálao e actívao (Plugins → Engadir novo → busca «WP Mail SMTP»).', 'anpa-socios' ),
					__( 'En WP Mail SMTP → Axustes escribe o correo remitente (o da ANPA) e o nome, e escolle o servizo: «Outro SMTP» cos datos do provedor do correo (servidor, porto, usuario e contrasinal da conta).', 'anpa-socios' ),
					__( 'En WP Mail SMTP → Ferramentas → Proba de correo envía un correo a ti mesmo e comproba que chega á caixa de entrada.', 'anpa-socios' ),
				),
				'buscar'       => 'WP Mail SMTP',
				'axustes'      => 'admin.php?page=wp-mail-smtp',
			),
		);
	}

	/**
	 * 1.114.0: the state of a plugin from what WordPress says about it.
	 *
	 * @param  bool      $instalado   Its files are on the site.
	 * @param  bool      $activo      It is active.
	 * @param  bool|null $configurado Whether it is set up (null = the wizard cannot tell).
	 * @return string One of the PLUGIN_* states.
	 */
	public static function estado_plugin( bool $instalado, bool $activo, ?bool $configurado ): string {
		if ( ! $instalado ) {
			return self::PLUGIN_FALTA;
		}
		if ( ! $activo ) {
			return self::PLUGIN_INACTIVO;
		}

		return false === $configurado ? self::PLUGIN_SEN_CONFIGURAR : self::PLUGIN_LISTO;
	}

	/**
	 * 1.114.0: the needed plugins that are not ready yet.
	 *
	 * @param  array<int,array<string,mixed>> $plugins plugins_wp().
	 * @param  array<string,string>           $estados State by plugin id.
	 * @return array<int,array<string,mixed>>
	 */
	public static function plugins_pendentes( array $plugins, array $estados ): array {
		$out = array();
		foreach ( $plugins as $p ) {
			if ( self::PLUGIN_NECESARIO === ( $p['nivel'] ?? '' ) && self::PLUGIN_LISTO !== ( $estados[ $p['id'] ] ?? self::PLUGIN_FALTA ) ) {
				$out[] = $p;
			}
		}

		return $out;
	}

	// ── 1.113.0: the summary ───────────────────────────────────────────

	/**
	 * The end of the wizard: what was changed in this run, the steps skipped
	 * and the mandatory settings still unset with where each is set.
	 *
	 * @param  array<int,array<string,mixed>> $pasos    The steps (current values).
	 * @param  mixed                          $cambios  Changes of this run: etiqueta, antes, despois.
	 * @param  array<int,string>              $saltados Ids of the skipped steps.
	 * @return array{cambios:array<int,array{etiqueta:string,antes:string,despois:string}>,saltados:array<int,array{id:string,grupo:string}>,pendentes:array<int,array{clave:string,etiqueta:string,onde:string}>}
	 */
	public static function resumo( array $pasos, $cambios, array $saltados ): array {
		$c = array();
		foreach ( is_array( $cambios ) ? $cambios : array() as $x ) {
			if ( is_array( $x ) && isset( $x['etiqueta'], $x['antes'], $x['despois'] ) && is_string( $x['etiqueta'] ) && is_string( $x['antes'] ) && is_string( $x['despois'] ) ) {
				$c[] = array( 'etiqueta' => $x['etiqueta'], 'antes' => $x['antes'], 'despois' => $x['despois'] );
			}
		}
		$s = array();
		foreach ( $pasos as $p ) {
			if ( in_array( $p['id'], $saltados, true ) ) {
				$s[] = array( 'id' => (string) $p['id'], 'grupo' => (string) $p['grupo'] );
			}
		}
		$pend = array();
		$vist = array();
		foreach ( self::entradas( $pasos ) as $e ) {
			if ( ! empty( $e['obrigatorio'] ) && self::baleiro( $e['valor'] ?? null ) && ! isset( $vist[ $e['clave'] ] ) ) {
				$vist[ $e['clave'] ] = true;
				$pend[]              = array( 'clave' => (string) $e['clave'], 'etiqueta' => (string) $e['etiqueta'], 'onde' => (string) $e['onde'] );
			}
		}

		return array( 'cambios' => $c, 'saltados' => $s, 'pendentes' => $pend );
	}

	// ── Catalogue helpers ──────────────────────────────────────────────

	/**
	 * One entry (helper for the catalogues).
	 *
	 * @param  string $clave       Option or logical id.
	 * @param  string $grupo       Step.
	 * @param  string $etiqueta    Label.
	 * @param  string $axuda       What it does.
	 * @param  string $tipo        One of TIPOS.
	 * @param  mixed  $valor       Current value.
	 * @param  mixed  $recomendado Recommended value or null.
	 * @param  string $motivo      Why / what to weigh.
	 * @param  string $onde        Admin URL.
	 * @param  bool   $obrigatorio Mandatory.
	 * @param  string $desde       1.113.0: version that introduced it (a new entry passes its own).
	 * @return array<string,mixed>
	 */
	public static function entrada( string $clave, string $grupo, string $etiqueta, string $axuda, string $tipo, $valor, $recomendado, string $motivo, string $onde, bool $obrigatorio = false, string $desde = self::DESDE_BASE ): array {
		return array(
			'clave'       => $clave,
			'grupo'       => $grupo,
			'etiqueta'    => $etiqueta,
			'axuda'       => $axuda,
			'tipo'        => $tipo,
			'valor'       => $valor,
			'recomendado' => $recomendado,
			'motivo'      => $motivo,
			'onde'        => $onde,
			'obrigatorio' => $obrigatorio,
			'desde'       => $desde,
		);
	}

	/**
	 * 1.113.0: an entry with its optional keys (paso, aplicar, opcions).
	 *
	 * @param  array<string,mixed> $e     Entry.
	 * @param  array<string,mixed> $extra Optional keys.
	 * @return array<string,mixed>
	 */
	public static function con( array $e, array $extra ): array {
		return array_merge( $e, array_intersect_key( $extra, array_flip( self::OPCIONAIS ) ) );
	}

	/**
	 * The plugin-wide settings (Axustes xerais). 1.113.0: each entry says its
	 * step (`paso`); «Recibir versións de proba» is part of «Seguridade e
	 * copias»; the simple switches and numbers name the setter the settings
	 * screen uses (ANPA_Socios_Admin_Settings::aplicar_axuste()).
	 *
	 * @param  array<string,mixed> $v   Current values by key (see the keys read below; a missing key reads as null).
	 * @param  callable            $url Builds an admin URL from «admin.php?…».
	 * @return array<int,array<string,mixed>>
	 */
	public static function catalogo_xeral( array $v, callable $url ): array {
		$g   = static function ( string $k ) use ( $v ) {
			return array_key_exists( $k, $v ) ? $v[ $k ] : null;
		};
		$tab = static function ( string $tab ) use ( $url ): string {
			return (string) call_user_func( $url, 'admin.php?page=anpa-socios-settings&tab=' . $tab );
		};
		$asoc   = __( 'Asociación', 'anpa-socios' );
		$soc    = __( 'Socios', 'anpa-socios' );
		$cor    = __( 'Correos e avisos', 'anpa-socios' );
		$seg    = __( 'Seguridade e copias', 'anpa-socios' );
		$setter = array( 'ANPA_Socios_Admin_Settings', 'aplicar_axuste' );
		// 1.114.0: $campo names the row of the settings form the wizard prints in the step.
		$en     = static function ( string $paso, array $e, bool $aplicar = false, string $campo = '' ) use ( $setter ): array {
			$extra = array( 'paso' => $paso );
			if ( $aplicar ) {
				$extra['aplicar'] = $setter;
			} elseif ( '' !== $campo ) {
				$extra['campo'] = $campo;
			}
			return self::con( $e, $extra );
		};

		return array(
			$en( 'asociacion', self::entrada( 'anpa_socios_association_name', $asoc, __( 'Nome da asociación', 'anpa-socios' ), __( 'Sae nos correos, nos avisos e nas páxinas da web.', 'anpa-socios' ), 'texto', $g( 'association_name' ), null, __( 'Escribe o nome co que vos coñecen as familias; non hai un valor recomendado.', 'anpa-socios' ), $tab( 'asociacion' ), true ), false, 'association_name' ),
			$en( 'asociacion', self::entrada( 'anpa_socios_master_email', $asoc, __( 'Correo do equipo administrador', 'anpa-socios' ), __( 'É a conta raíz protexida e a que recibe os avisos á xunta.', 'anpa-socios' ), 'correo', $g( 'master_email' ), null, __( 'Mellor unha conta da xunta que pase dunha xunta á seguinte, non o correo persoal de alguén.', 'anpa-socios' ), $tab( 'asociacion' ), true ), false, 'master_email' ),
			// 1.118.0: the address, the NIF and the registry entry (documents such as the collaboration agreement).
			$en( 'asociacion', self::entrada( 'anpa_socios_contact_email', $asoc, __( 'Correo de contacto', 'anpa-socios' ), __( 'O correo que ven as familias e os establecementos nos avisos, no acordo e nos materiais.', 'anpa-socios' ), 'correo', $g( 'contact_email' ), null, __( 'Se queda baleiro úsase o do administrador raíz; mellor un correo da xunta que se lea a miúdo, porque é a onde escribe a xente.', 'anpa-socios' ), $tab( 'asociacion' ), false, '1.118.0' ), false, 'contact_email' ),
			// 1.120.0: the contact phone the shops see in their panel.
			$en( 'asociacion', self::entrada( 'anpa_socios_contact_phone', $asoc, __( 'Teléfono de contacto', 'anpa-socios' ), __( 'Un teléfono da ANPA que ven os establecementos colaboradores no seu panel, xunto ao correo de contacto.', 'anpa-socios' ), 'texto', $g( 'contact_phone' ), null, __( 'Opcional: se o pos, un establecemento que ten unha dúbida ou precisa que se anule un uso pode chamar á ANPA. Mellor un teléfono da xunta que pase dunha xunta á seguinte.', 'anpa-socios' ), $tab( 'asociacion' ), false, '1.120.0' ), false, 'contact_phone' ),
			$en( 'asociacion', self::entrada( 'anpa_socios_association_address', $asoc, __( 'Enderezo da asociación', 'anpa-socios' ), __( 'Sae no aviso de protección de datos do formulario de alta e nos documentos da asociación.', 'anpa-socios' ), 'texto', $g( 'association_address' ), null, __( 'Fai falta para o acordo de colaboración e para outros documentos: sen el non se poden publicar. Pon o enderezo postal completo nunha liña.', 'anpa-socios' ), $tab( 'asociacion' ), false, '1.118.0' ), false, 'association_address' ),
			$en( 'asociacion', self::entrada( 'anpa_socios_association_nif', $asoc, __( 'NIF da asociación', 'anpa-socios' ), __( 'O número de identificación fiscal da ANPA, para os documentos que o levan.', 'anpa-socios' ), 'texto', $g( 'association_nif' ), null, __( 'Fai falta para o acordo de colaboración e para outros documentos: identifica a ANPA como parte. Está no papel da Axencia Tributaria ou nos estatutos.', 'anpa-socios' ), $tab( 'asociacion' ), false, '1.118.0' ), false, 'association_nif' ),
			$en( 'asociacion', self::entrada( 'anpa_socios_association_registry', $asoc, __( 'Datos de rexistro', 'anpa-socios' ), __( 'Onde está inscrita a asociación e co número de inscrición.', 'anpa-socios' ), 'texto', $g( 'association_registry' ), null, __( 'Opcional: se o cobres, o acordo de colaboración e outros documentos din onde está inscrita a ANPA, o que lles dá máis garantías aos establecementos.', 'anpa-socios' ), $tab( 'asociacion' ), false, '1.118.0' ), false, 'association_registry' ),
			$en( 'asociacion', self::entrada( 'anpa_socios_menu_name', $asoc, __( 'Nome do menú', 'anpa-socios' ), __( 'O texto da entrada do plugin no menú de administración.', 'anpa-socios' ), 'texto', $g( 'menu_name' ), null, __( 'Só cambia o que ve a xunta no menú; se queda baleiro úsase «Xestión ANPA».', 'anpa-socios' ), $tab( 'asociacion' ) ), false, 'menu_name' ),
			$en( 'asociacion', self::entrada( 'anpa_socios_default_town', $asoc, __( 'Localidade por defecto', 'anpa-socios' ), __( 'Énchese de antemán nos formularios das familias (con país, provincia e código postal).', 'anpa-socios' ), 'texto', $g( 'default_town' ), null, __( 'Pon a localidade onde vive a maioría das familias: aforra traballo ao encher os datos.', 'anpa-socios' ), $tab( 'asociacion' ) ), false, 'localizacion' ),
			// 1.114.0: the board roles are a list (Contidos da web → Xunta directiva): the step opens that screen in the window.
			$en( 'asociacion', self::entrada( 'anpa_socios_xunta_directiva', $asoc, __( 'Cargos da xunta directiva', 'anpa-socios' ), __( 'Os cargos e nomes da xunta (presidencia, secretaría, tesourería, vogais…) que saen nas tarxetas da páxina «Xunta Directiva».', 'anpa-socios' ), 'accion', $g( 'xunta_directiva' ), null, __( 'As familias saben a quen dirixirse; cando cambie a xunta abonda con actualizar esta lista.', 'anpa-socios' ), (string) call_user_func( $url, 'admin.php?page=anpa-socios-contidos&section=xunta-directiva' ), false, '1.114.0' ) ),
			$en( 'socios', self::entrada( 'anpa_socios_landing_page_id', $soc, __( 'Páxina de socios', 'anpa-socios' ), __( 'A páxina onde as familias se dan de alta e entran na súa área.', 'anpa-socios' ), 'paxina', $g( 'landing_page_url' ), null, __( 'Sen esta páxina as familias non teñen onde entrar. O asistente de instalación créaa; aquí pódese escoller outra.', 'anpa-socios' ), $tab( 'socios' ), true ), false, 'landing_page_id' ),
			$en( 'socios', self::entrada( 'anpa_socios_require_approval', $soc, __( 'Aprobación de socios novos', 'anpa-socios' ), __( 'Cada alta nova espera a que a xunta a aprobe.', 'anpa-socios' ), 'interruptor', $g( 'require_approval' ), true, __( 'Así a xunta comproba que cada familia é do centro antes de que poida matricular ou ter o carné.', 'anpa-socios' ), $tab( 'socios' ) ), true ),
			$en( 'socios', self::entrada( 'anpa_socios_google_contacts_email', $soc, __( 'Conta de Google da xunta', 'anpa-socios' ), __( 'Só serve para que o botón da Lista Gmail abra esa conta.', 'anpa-socios' ), 'correo', $g( 'google_contacts_email' ), null, __( 'Útil só se a xunta usa a Lista Gmail e ten varias contas de Google abertas.', 'anpa-socios' ), $tab( 'socios' ) ), false, 'google_contacts_email' ),
			$en( 'socios', self::entrada( 'anpa_socios_instrucions_url', $soc, __( 'Entrada coas instrucións para as familias', 'anpa-socios' ), __( 'A ligazón que vai no correo de inicio de curso.', 'anpa-socios' ), 'texto', $g( 'instrucions_url' ), null, __( 'Se queda baleira, o correo leva á área de socios; unha entrada con instrucións axuda ás familias novas.', 'anpa-socios' ), $tab( 'socios' ) ), false, 'instrucions_url' ),
			$en( 'correos', self::entrada( 'anpa_socios_email_signature', $cor, __( 'Firma dos correos', 'anpa-socios' ), __( 'O texto que vai ao final de todos os correos da web.', 'anpa-socios' ), 'texto', $g( 'email_signature' ), null, __( 'Pon como contactar coa xunta; non hai un texto recomendado.', 'anpa-socios' ), $tab( 'correos' ) ), false, 'email_signature' ),
			$en( 'correos', self::entrada( 'anpa_socios_avisos_xunta_canles', $cor, __( 'Avisos á xunta', 'anpa-socios' ), __( 'Por onde chega á xunta cada aviso: correo, Telegram ou os dous.', 'anpa-socios' ), 'accion', $g( 'avisos_xunta_gardados' ), null, __( 'Os valores de fábrica xa avisan de todo o que hai que aprobar; revísaos se a xunta recibe demasiados correos.', 'anpa-socios' ), $tab( 'correos' ) ) ),
			$en( 'correos', self::entrada( 'anpa_socios_telegram_chat_id', $cor, __( 'Avisos por Telegram', 'anpa-socios' ), __( 'Un chat de Telegram que recibe unha liña curta de cada aviso, sen nomes.', 'anpa-socios' ), 'accion', $g( 'telegram_configurado' ), null, __( 'Opcional. Pesa se a xunta mira antes Telegram ca o correo; Telegram non é un provedor contratado pola ANPA, por iso nunca leva datos das familias.', 'anpa-socios' ), $tab( 'correos' ) ) ),
			$en( 'seguridade', self::entrada( 'clave_bancaria', $seg, __( 'Clave bancaria', 'anpa-socios' ), __( 'Protexe os IBAN; sen ela non se poden gardar nin ler os datos bancarios.', 'anpa-socios' ), 'accion', $g( 'clave_bancaria' ), true, __( 'Xérase unha soa vez no asistente de instalación. Garda a frase fóra da web, onde só a xunta a poida ler.', 'anpa-socios' ), $tab( 'seguranza' ), true ) ),
			$en( 'seguridade', self::entrada( 'anpa_socios_meses_retencion_baixa', $seg, __( 'Conservación dos datos dos socios/as de baixa', 'anpa-socios' ), __( 'Meses que se gardan os datos dunha familia de baixa antes de borralos para sempre.', 'anpa-socios' ), 'numero', $g( 'meses_retencion_baixa' ), $g( 'meses_retencion_baixa_defecto' ), __( 'O valor de fábrica dá tempo a resolver unha baixa por erro sen gardar datos máis do necesario.', 'anpa-socios' ), $tab( 'seguranza' ) ), true ),
			$en( 'seguridade', self::entrada( 'anpa_socios_meses_retencion_auditoria', $seg, __( 'Conservación do rexistro de auditoría', 'anpa-socios' ), __( 'Meses que se garda o rexistro de quen fixo que.', 'anpa-socios' ), 'numero', $g( 'meses_retencion_auditoria' ), $g( 'meses_retencion_auditoria_defecto' ), __( 'Un curso enteiro chega para revisar calquera dúbida.', 'anpa-socios' ), $tab( 'seguranza' ) ), true ),
			$en( 'seguridade', self::entrada( 'copia_seguridade', $seg, __( 'Copia de seguridade', 'anpa-socios' ), __( 'Un ficheiro cifrado con todos os datos do plugin.', 'anpa-socios' ), 'accion', null, true, __( 'Descarga unha antes de cada cambio grande (importacións, actualizacións, borrados) e gárdaa fóra da web.', 'anpa-socios' ), $tab( 'seguranza' ) ) ),
			$en( 'seguridade', self::entrada( 'anpa_socios_use_prereleases', $seg, __( 'Recibir versións de proba', 'anpa-socios' ), __( 'O sitio pode actualizar a versións beta antes de que sexan estables.', 'anpa-socios' ), 'interruptor', $g( 'use_prereleases' ), false, __( 'Só nun sitio de probas: unha web en uso debe recibir só versións estables.', 'anpa-socios' ), $tab( 'estado' ) ), true ),
		);
	}
}
