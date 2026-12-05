<?php
/**
 * Timestamp-window rate limiter for ANPA Socios signup flow.
 *
 * The window maths are pure. Only baixo_bloqueo() touches the database (a MySQL
 * named lock through $wpdb, no table).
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
	 * 1.129.0: runs a counter's read-check-write under one MySQL named lock, so a
	 * burst of parallel requests cannot all read the same count and overshoot
	 * the limit. Shared by every transient counter (collaborators, member area,
	 * company area, code checks, wrong-code counter). The lock is released on
	 * every path, also when the callback throws.
	 *
	 * 1.130.0: fails closed. When GET_LOCK does not return 1 (3 s timeout, NULL on
	 * error) the step does NOT run unlocked: the result is what $sen_bloqueo
	 * returns (null when there is none, which every counter reads as «not
	 * allowed»). A caller that must not lose a write (a failure counter) passes the
	 * step itself as $sen_bloqueo, so the write still happens.
	 *
	 * @param  string        $chave       Counter key; hashed, lock names are at most 64 characters.
	 * @param  callable      $paso        The read-check-write step; its result is returned.
	 * @param  callable|null $sen_bloqueo Runs instead of $paso when the lock is not obtained.
	 * @return mixed
	 */
	public static function baixo_bloqueo( string $chave, callable $paso, ?callable $sen_bloqueo = null ) {
		global $wpdb;
		$lock = 'anpa_lim_' . md5( $chave );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- named lock, no table.
		$obtido = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 3 )', $lock ) );
		if ( 1 !== $obtido ) {
			return null === $sen_bloqueo ? null : $sen_bloqueo();
		}
		try {
			return $paso();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- named lock, no table.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		}
	}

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
