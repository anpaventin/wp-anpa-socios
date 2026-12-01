<?php
/**
 * Pure timestamp-window rate limiter for ANPA Socios signup flow.
 *
 * No WordPress dependencies and no database access.
 *
 * @since  1.0.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

class ANPA_Socios_Rate_Limiter {

	/**
	 * 1.78.0: login attempts per hour (email check at the entry and code requests,
	 * per email + IP). Was 3; raised to 10 so a family or the canteen retrying a few
	 * times is not silently sent to the alta form.
	 *
	 * @var int
	 */
	const INTENTOS_ACCESO_HORA = 10;

	/**
	 * 1.117.0: wrong codes one address may get across ALL its codes (each code
	 * still has its own five guesses) inside FALLOS_CODIGO_XANELA before every
	 * code for it is refused for BLOQUEO_CODIGO seconds.
	 *
	 * @var int
	 */
	const FALLOS_CODIGO_MAX = 10;

	/** Window of the per-address failure counter (24 h). */
	const FALLOS_CODIGO_XANELA = 86400;

	/** How long an address stays blocked after too many wrong codes (1 h). */
	const BLOQUEO_CODIGO = 3600;

	/**
	 * 1.117.0: whether the failures of an address reach the block. Pure.
	 *
	 * @param  array<int,mixed> $fallos Timestamps of the wrong codes.
	 * @param  int|null         $now    Reference timestamp.
	 * @return bool True when the address must be blocked.
	 */
	public static function fallos_codigo_superados( array $fallos, ?int $now = null ): bool {
		return ! self::permitir( $fallos, self::FALLOS_CODIGO_MAX, self::FALLOS_CODIGO_XANELA, $now );
	}

	/**
	 * Keeps only the timestamps inside the window (what is stored back). Pure.
	 *
	 * @param  array<int,mixed> $timestamps     Timestamps.
	 * @param  int              $window_seconds Window size.
	 * @param  int|null         $now            Reference timestamp.
	 * @return array<int,int>
	 */
	public static function recentes( array $timestamps, int $window_seconds, ?int $now = null ): array {
		$cutoff = ( $now ?? time() ) - $window_seconds;
		$out    = array();
		foreach ( $timestamps as $timestamp ) {
			$timestamp = (int) $timestamp;
			if ( $timestamp >= $cutoff ) {
				$out[] = $timestamp;
			}
		}

		return $out;
	}

	/**
	 * Decides whether another request is allowed inside the time window.
	 *
	 * @param  array<int,mixed> $timestamps      Previous request timestamps.
	 * @param  int              $max             Maximum requests allowed in window.
	 * @param  int              $window_seconds  Window size in seconds.
	 * @param  int|null         $now             Optional reference timestamp.
	 * @return bool
	 */
	public static function permitir( array $timestamps, int $max, int $window_seconds, ?int $now = null ): bool {
		$now    = $now ?? time();
		$cutoff = $now - $window_seconds;
		$count  = 0;

		foreach ( $timestamps as $timestamp ) {
			$timestamp = (int) $timestamp;

			if ( $timestamp >= $cutoff ) {
				++$count;
			}
		}

		return $count < $max;
	}
}
