<?php
/**
 * Collaborators network (1.105.0): calendar of the weekly offers post.
 *
 * Pure rules (no WordPress): which seasonal key a date belongs to (the 12
 * months as fallback plus Galician festivities and school moments, the
 * Easter-dependent ones computed with the Gregorian computus), the title and
 * intro of the post for that key (2–3 variants picked from the week so
 * consecutive posts differ), and the weekly schedule of the batch.
 *
 * 1.107.0: the publication is optional (modes 'desactivada', 'semanal',
 * 'mensual'); the monthly schedule (first chosen weekday of each month), the
 * campaign windows and «automática» flags the junta may edit, the theme per
 * month, the text overrides, the neutral theme 'xeral', the one-email-per-
 * month rule and the 72-hour limit for late runs.
 *
 * @since   1.105.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seasonal calendar and weekly schedule.
 *
 * @since 1.105.0
 */
final class ANPA_Socios_Colab_Calendario {

	/** Folder of the illustrations, relative to the plugin root. */
	const DIR_IMAXES = 'assets/img/colab/';

	/** Month keys, 1-based. */
	const MESES = array( 1 => 'xaneiro', 'febreiro', 'marzo', 'abril', 'maio', 'xuno', 'xullo', 'agosto', 'setembro', 'outubro', 'novembro', 'decembro' );

	/** Month names in Galician, 1-based. */
	const NOMES_MES = array( 1 => 'xaneiro', 'febreiro', 'marzo', 'abril', 'maio', 'xuño', 'xullo', 'agosto', 'setembro', 'outubro', 'novembro', 'decembro' );

	/** Weekday names in Galician, ISO-8601 numbering (1 = Monday). */
	const NOMES_DIA = array( 1 => 'luns', 'martes', 'mércores', 'xoves', 'venres', 'sábado', 'domingo' );

	/** 1.107.0: publication modes ('desactivada' = only by hand). */
	const MODOS = array( 'desactivada', 'semanal', 'mensual' );

	/** 1.107.0: the neutral theme (used when the seasonal themes are off). */
	const XERAL = 'xeral';

	/** 1.107.0: default theme of each month in monthly mode, 1-based. */
	const TEMAS_MES = array( 1 => 'xaneiro', 'entroido', 'dia-do-pai', 'dia-do-libro', 'letras-galegas', 'fin-de-curso', 'veran', 'agosto', 'volta-ao-cole', 'samain', 'outono-magosto', 'nadal' );

	/**
	 * 1.107.0: fixed-date campaigns with their default window ('MM-DD' from,
	 * 'MM-DD' to; a window whose end comes before its start crosses the year
	 * end). Order matters: on equal ends the first one wins.
	 */
	const FIXAS = array(
		'dia-do-pai'     => array( '03-10', '03-19' ),
		'dia-do-libro'   => array( '04-14', '04-23' ),
		'letras-galegas' => array( '05-08', '05-17' ),
		'fin-de-curso'   => array( '06-07', '06-16' ),
		'san-xoan'       => array( '06-17', '06-24' ),
		'veran'          => array( '06-25', '07-15' ),
		'dia-de-galicia' => array( '07-16', '07-25' ),
		'volta-ao-cole'  => array( '09-01', '09-15' ),
		'samain'         => array( '10-22', '10-31' ),
		'outono-magosto' => array( '11-01', '11-11' ),
		'ponte-decembro' => array( '11-29', '12-08' ),
		'nadal'          => array( '12-12', '12-26' ),
		'aninovo-reis'   => array( '12-27', '01-06' ),
	);

	/** 1.107.0: movable feasts with their default days of anticipation. */
	const MOBILES = array( 'entroido' => 9, 'pascua' => 10, 'dia-da-nai' => 9 );

	/** 1.107.0: order of the campaign windows (as in 1.105.0). */
	const CAMPANAS = array( 'entroido', 'dia-do-pai', 'pascua', 'dia-do-libro', 'dia-da-nai', 'letras-galegas', 'fin-de-curso', 'san-xoan', 'veran', 'dia-de-galicia', 'volta-ao-cole', 'samain', 'outono-magosto', 'ponte-decembro', 'nadal', 'aninovo-reis' );

	/** 1.107.0: limits of the days of anticipation of a movable feast. */
	const DIAS_MIN = 1;
	const DIAS_MAX = 60;

	/** 1.107.0: an automatic run later than this after its moment is skipped. */
	const MARXE_ATRASO = 72 * 3600;

	/**
	 * Every key with its label (settings screen, image overrides).
	 *
	 * @return array<string,string>
	 */
	public static function claves(): array {
		$out = array();
		foreach ( self::MESES as $n => $clave ) {
			$out[ $clave ] = ucfirst( self::NOMES_MES[ $n ] );
		}
		return $out + array(
			'aninovo-reis'   => 'Aninovo e Reis',
			'entroido'       => 'Entroido',
			'dia-do-pai'     => 'Día do Pai',
			'pascua'         => 'Semana Santa (vacacións de primavera)',
			'dia-do-libro'   => 'Día do Libro',
			'dia-da-nai'     => 'Día da Nai',
			'letras-galegas' => 'Letras Galegas',
			'fin-de-curso'   => 'Fin de curso',
			'san-xoan'       => 'San Xoán',
			'veran'          => 'Verán',
			'dia-de-galicia' => 'Día de Galicia',
			'volta-ao-cole'  => 'Volta ao cole',
			'samain'         => 'Samaín',
			'outono-magosto' => 'Magosto',
			'ponte-decembro' => 'Ponte de decembro',
			'nadal'          => 'Nadal',
			self::XERAL      => 'Xeral (comercio local e ANPA)',
		);
	}

	/**
	 * Title, intro and image of the post for a date.
	 *
	 * 1.107.0: $clave forces the theme (the caller resolved it with tema());
	 * $textos holds the junta's overrides per key (array{titulo,intro}, an
	 * empty value keeps the built-in variants rotating); $conf is the
	 * campaigns configuration used when $clave is ''.
	 *
	 * @param  string                              $ymd    Date 'Y-m-d' (the batch day, site time).
	 * @param  string                              $clave  Theme key ('' = the one of the date).
	 * @param  array<string,array<string,string>>  $textos Text overrides per key.
	 * @param  array<string,array<string,mixed>>   $conf   Campaigns configuration (see campanas()).
	 * @return array{clave:string,titulo:string,intro:string,imaxe:string}
	 */
	public static function para( string $ymd, string $clave = '', array $textos = array(), array $conf = array() ): array {
		$d = self::data( $ymd );
		if ( null === $d ) {
			$d = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		}
		$todos = self::textos();
		if ( ! isset( $todos[ $clave ] ) ) {
			$clave = self::clave( $d->format( 'Y-m-d' ), $conf );
		}
		$variantes = $todos[ $clave ];
		// Whole weeks since the epoch: consecutive weeks always get a different variant.
		$semana = intdiv( (int) floor( $d->setTime( 12, 0 )->getTimestamp() / 86400 ) + 3, 7 );
		$v      = $variantes[ $semana % count( $variantes ) ];
		$propio = isset( $textos[ $clave ] ) && is_array( $textos[ $clave ] ) ? $textos[ $clave ] : array();
		$titulo = trim( (string) ( $propio['titulo'] ?? '' ) );
		$intro  = trim( (string) ( $propio['intro'] ?? '' ) );

		return array(
			'clave'  => $clave,
			'titulo' => '' !== $titulo ? $titulo : $v[0],
			'intro'  => '' !== $intro ? $intro : $v[1],
			'imaxe'  => self::DIR_IMAXES . $clave . '.png',
		);
	}

	/**
	 * 1.107.0: theme of a publication.
	 *
	 * - $auto false (seasonal images and texts off) → 'xeral'.
	 * - monthly mode → the theme assigned to the month in $meses (default TEMAS_MES).
	 * - otherwise (weekly, or by hand while weekly or off) → the automatic
	 *   campaign whose window holds the day, otherwise the month's own key.
	 *
	 * @param  string                            $ymd   Date 'Y-m-d'.
	 * @param  string                            $modo  Publication mode.
	 * @param  bool                              $auto  Seasonal themes on.
	 * @param  array<int,array<string,mixed>>    $meses Months table (see meses()).
	 * @param  array<string,array<string,mixed>> $conf  Campaigns configuration.
	 * @return string
	 */
	public static function tema( string $ymd, string $modo, bool $auto, array $meses, array $conf ): string {
		if ( ! $auto ) {
			return self::XERAL;
		}
		$d = self::data( $ymd );
		if ( 'mensual' === $modo && null !== $d ) {
			$n = (int) $d->format( 'n' );
			$t = (string) ( $meses[ $n ]['tema'] ?? '' );
			return isset( self::claves()[ $t ] ) ? $t : self::TEMAS_MES[ $n ];
		}
		return self::clave( $ymd, $conf );
	}

	/**
	 * 1.107.0: the months table, cleaned: for each month 1–12 whether it
	 * publishes, whether its publication carries the email and its theme in
	 * monthly mode. A month missing from $raw publishes, takes TEMAS_MES and
	 * carries the email only when $correo_defecto (the legacy setting).
	 *
	 * @param  mixed $raw            Stored value.
	 * @param  bool  $correo_defecto Email default of a month never saved.
	 * @return array<int,array{pub:bool,correo:bool,tema:string}>
	 */
	public static function meses( $raw, bool $correo_defecto ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$claves = self::claves();
		$out    = array();
		for ( $n = 1; $n <= 12; $n++ ) {
			$f    = isset( $raw[ $n ] ) && is_array( $raw[ $n ] ) ? $raw[ $n ] : null;
			$tema = null !== $f ? (string) ( $f['tema'] ?? '' ) : '';
			$out[ $n ] = array(
				'pub'    => null !== $f ? ! empty( $f['pub'] ) : true,
				'correo' => null !== $f ? ! empty( $f['correo'] ) : $correo_defecto,
				'tema'   => isset( $claves[ $tema ] ) ? $tema : self::TEMAS_MES[ $n ],
			);
		}
		return $out;
	}

	/**
	 * 1.107.0: numbers of the months that publish.
	 *
	 * @param  array<int,array<string,mixed>> $meses Months table.
	 * @return array<int,int>
	 */
	public static function meses_activos( array $meses ): array {
		$out = array();
		for ( $n = 1; $n <= 12; $n++ ) {
			if ( ! empty( $meses[ $n ]['pub'] ) ) {
				$out[] = $n;
			}
		}
		return $out;
	}

	/**
	 * 1.107.0: the campaigns configuration, cleaned. Fixed-date campaigns:
	 * array{auto:bool,dende:'MM-DD',ata:'MM-DD'}; movable ones:
	 * array{auto:bool,dias:int}. Anything missing or invalid takes the
	 * 1.105.0 default (every campaign automatic).
	 *
	 * @param  mixed $raw Stored value.
	 * @return array<string,array<string,mixed>>
	 */
	public static function campanas( $raw = array() ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( self::CAMPANAS as $k ) {
			$f    = isset( $raw[ $k ] ) && is_array( $raw[ $k ] ) ? $raw[ $k ] : array();
			$auto = array_key_exists( 'auto', $f ) ? ! empty( $f['auto'] ) : true;
			if ( isset( self::MOBILES[ $k ] ) ) {
				$dias = isset( $f['dias'] ) && is_numeric( $f['dias'] ) ? (int) $f['dias'] : self::MOBILES[ $k ];
				$out[ $k ] = array(
					'auto' => $auto,
					'dias' => ( $dias >= self::DIAS_MIN && $dias <= self::DIAS_MAX ) ? $dias : self::MOBILES[ $k ],
				);
				continue;
			}
			$dende = self::mes_dia( (string) ( $f['dende'] ?? '' ) );
			$ata   = self::mes_dia( (string) ( $f['ata'] ?? '' ) );
			$out[ $k ] = array(
				'auto'  => $auto,
				'dende' => '' !== $dende ? $dende : self::FIXAS[ $k ][0],
				'ata'   => '' !== $ata ? $ata : self::FIXAS[ $k ][1],
			);
		}
		return $out;
	}

	/**
	 * 1.107.0: 'MM-DD' when valid (29 February allowed), otherwise ''.
	 *
	 * @param  string $md Raw value.
	 * @return string
	 */
	public static function mes_dia( string $md ): string {
		if ( ! preg_match( '/^(\d{1,2})-(\d{1,2})$/', trim( $md ), $m ) || ! checkdate( (int) $m[1], (int) $m[2], 2024 ) ) {
			return '';
		}
		return sprintf( '%02d-%02d', (int) $m[1], (int) $m[2] );
	}

	/**
	 * Seasonal key of a date: the automatic festivity window that contains
	 * it (the one that ends first when two overlap), otherwise the month.
	 *
	 * @param  string                            $ymd  Date 'Y-m-d'.
	 * @param  array<string,array<string,mixed>> $conf 1.107.0: campaigns configuration (empty = defaults).
	 * @return string
	 */
	public static function clave( string $ymd, array $conf = array() ): string {
		$d = self::data( $ymd );
		if ( null === $d ) {
			return self::MESES[1];
		}
		$ymd   = $d->format( 'Y-m-d' );
		$ano   = (int) $d->format( 'Y' );
		$mellor = null;
		foreach ( array( $ano - 1, $ano, $ano + 1 ) as $a ) {
			foreach ( self::xanelas( $a, $conf ) as $x ) {
				if ( $x['auto'] && $ymd >= $x['dende'] && $ymd <= $x['ata'] && ( null === $mellor || $x['ata'] < $mellor['ata'] ) ) {
					$mellor = $x;
				}
			}
		}

		return null !== $mellor ? $mellor['clave'] : self::MESES[ (int) $d->format( 'n' ) ];
	}

	/**
	 * Festivity windows of one year (the date range in which a batch uses
	 * that key). 'ata' is the festivity itself (or the end of the period);
	 * a fixed window that crosses the year end finishes in $ano + 1.
	 * 1.107.0: windows and «automática» flags from $conf (see campanas()).
	 *
	 * @param  int                               $ano  Year.
	 * @param  array<string,array<string,mixed>> $conf Campaigns configuration (empty = defaults).
	 * @return array<int,array{clave:string,dende:string,ata:string,auto:bool}>
	 */
	public static function xanelas( int $ano, array $conf = array() ): array {
		$conf  = self::campanas( $conf );
		$utc   = new DateTimeZone( 'UTC' );
		$pasc  = new DateTimeImmutable( self::pascua( $ano ), $utc );
		$nai   = new DateTimeImmutable( sprintf( '%04d-05-01', $ano ), $utc );
		if ( '7' !== $nai->format( 'N' ) ) {
			$nai = $nai->modify( 'next sunday' );
		}
		$festas = array(
			'entroido'   => $pasc->modify( '-47 days' ), // Shrove Tuesday.
			'pascua'     => $pasc,
			'dia-da-nai' => $nai,
		);

		$out = array();
		foreach ( self::CAMPANAS as $k ) {
			$c = $conf[ $k ];
			if ( isset( $festas[ $k ] ) ) {
				$out[] = array(
					'clave' => $k,
					'dende' => $festas[ $k ]->modify( '-' . (int) $c['dias'] . ' days' )->format( 'Y-m-d' ),
					'ata'   => $festas[ $k ]->format( 'Y-m-d' ),
					'auto'  => (bool) $c['auto'],
				);
				continue;
			}
			$cruza = $c['ata'] < $c['dende'];
			$out[] = array(
				'clave' => $k,
				'dende' => sprintf( '%04d-%s', $ano, $c['dende'] ),
				'ata'   => sprintf( '%04d-%s', $cruza ? $ano + 1 : $ano, $c['ata'] ),
				'auto'  => (bool) $c['auto'],
			);
		}
		return $out;
	}

	/**
	 * 1.107.0: the window of a campaign's next occurrence (the one of this
	 * year while it has not ended, otherwise next year's).
	 *
	 * @param  string                            $clave Campaign key.
	 * @param  string                            $hoxe  Today 'Y-m-d'.
	 * @param  array<string,array<string,mixed>> $conf  Campaigns configuration.
	 * @return array{dende:string,ata:string}|null
	 */
	public static function seguinte_xanela( string $clave, string $hoxe, array $conf ): ?array {
		$d = self::data( $hoxe );
		if ( null === $d ) {
			return null;
		}
		$ano = (int) $d->format( 'Y' );
		foreach ( array( $ano - 1, $ano, $ano + 1 ) as $a ) {
			foreach ( self::xanelas( $a, $conf ) as $x ) {
				if ( $x['clave'] === $clave && $x['ata'] >= $hoxe ) {
					return array( 'dende' => $x['dende'], 'ata' => $x['ata'] );
				}
			}
		}
		return null;
	}

	/**
	 * Easter Sunday (Gregorian calendar; anonymous Meeus/Jones/Butcher computus).
	 *
	 * @param  int $ano Year (1583 or later).
	 * @return string 'Y-m-d'
	 */
	public static function pascua( int $ano ): string {
		$a = $ano % 19;
		$b = intdiv( $ano, 100 );
		$c = $ano % 100;
		$d = intdiv( $b, 4 );
		$e = $b % 4;
		$f = intdiv( $b + 8, 25 );
		$g = intdiv( $b - $f + 1, 3 );
		$h = ( 19 * $a + $b - $d - $g + 15 ) % 30;
		$i = intdiv( $c, 4 );
		$k = $c % 4;
		$l = ( 32 + 2 * $e + 2 * $i - $h - $k ) % 7;
		$m = intdiv( $a + 11 * $h + 22 * $l, 451 );
		$mes = intdiv( $h + $l - 7 * $m + 114, 31 );
		$dia = ( ( $h + $l - 7 * $m + 114 ) % 31 ) + 1;

		return sprintf( '%04d-%02d-%02d', $ano, $mes, $dia );
	}

	/**
	 * The first scheduled batch moment strictly after $agora.
	 *
	 * @param  int          $agora      Unix time.
	 * @param  int          $dia_semana ISO weekday (1 = Monday … 7 = Sunday).
	 * @param  int          $hora       Hour 0–23 (site time).
	 * @param  int          $minuto     Minute 0–59.
	 * @param  DateTimeZone $tz         Site timezone.
	 * @return int Unix time.
	 */
	public static function seguinte_saida( int $agora, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz ): int {
		$m = self::momento_da_semana( $agora, $dia_semana, $hora, $minuto, $tz );
		if ( $m->getTimestamp() <= $agora ) {
			$m = self::en_hora( $m->modify( '+7 days' ), $hora, $minuto );
		}
		return $m->getTimestamp();
	}

	/**
	 * The latest scheduled batch moment at or before $agora.
	 *
	 * @param  int          $agora      Unix time.
	 * @param  int          $dia_semana ISO weekday.
	 * @param  int          $hora       Hour.
	 * @param  int          $minuto     Minute.
	 * @param  DateTimeZone $tz         Site timezone.
	 * @return int Unix time.
	 */
	public static function ultima_saida( int $agora, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz ): int {
		$m = self::momento_da_semana( $agora, $dia_semana, $hora, $minuto, $tz );
		if ( $m->getTimestamp() > $agora ) {
			$m = self::en_hora( $m->modify( '-7 days' ), $hora, $minuto );
		}
		return $m->getTimestamp();
	}

	/**
	 * Whether this week's batch is due and not yet run. $feito is the
	 * scheduled moment of the last batch that ran (stored before running it),
	 * so once it is recorded the same week never fires again; a brand new
	 * site ($feito = 0) is primed by the caller rather than firing at once.
	 *
	 * @param  int          $agora      Unix time.
	 * @param  int          $feito      Scheduled moment of the last batch run (0 = none).
	 * @param  int          $dia_semana ISO weekday.
	 * @param  int          $hora       Hour.
	 * @param  int          $minuto     Minute.
	 * @param  DateTimeZone $tz         Site timezone.
	 * @return int The scheduled moment to run now, or 0 when nothing is due.
	 */
	public static function lote_pendente( int $agora, int $feito, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz ): int {
		$ultima = self::ultima_saida( $agora, $dia_semana, $hora, $minuto, $tz );
		// Anything recorded within the last week (even under another weekday setting) counts as this week's batch.
		if ( $feito > 0 && $feito > $ultima - 6 * 86400 ) {
			return 0;
		}
		return $ultima;
	}

	/**
	 * 1.107.0: the first $dia_semana of a month at hour:minute (site time).
	 *
	 * @param  int          $ano        Year.
	 * @param  int          $mes        Month 1–12.
	 * @param  int          $dia_semana ISO weekday.
	 * @param  int          $hora       Hour.
	 * @param  int          $minuto     Minute.
	 * @param  DateTimeZone $tz         Site timezone.
	 * @return int Unix time.
	 */
	public static function primeiro_do_mes( int $ano, int $mes, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz ): int {
		$dia_semana = max( 1, min( 7, $dia_semana ) );
		$mes        = max( 1, min( 12, $mes ) );
		$d          = new DateTimeImmutable( sprintf( '%04d-%02d-01 12:00:00', $ano, $mes ), $tz );
		$d          = $d->modify( ( ( $dia_semana - (int) $d->format( 'N' ) + 7 ) % 7 ) . ' days' );
		return self::en_hora( $d, $hora, $minuto )->getTimestamp();
	}

	/**
	 * 1.107.0: the first monthly moment strictly after $agora in a month that
	 * publishes ($meses_activos; null = every month). 0 when no month does.
	 *
	 * @param  int                 $agora         Unix time.
	 * @param  int                 $dia_semana    ISO weekday.
	 * @param  int                 $hora          Hour.
	 * @param  int                 $minuto        Minute.
	 * @param  DateTimeZone        $tz            Site timezone.
	 * @param  array<int,int>|null $meses_activos Months that publish.
	 * @return int
	 */
	public static function seguinte_saida_mensual( int $agora, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz, ?array $meses_activos = null ): int {
		$local = ( new DateTimeImmutable( '@' . $agora ) )->setTimezone( $tz );
		$ano   = (int) $local->format( 'Y' );
		$mes   = (int) $local->format( 'n' );
		for ( $i = 0; $i <= 12; $i++ ) {
			if ( null === $meses_activos || in_array( $mes, $meses_activos, true ) ) {
				$m = self::primeiro_do_mes( $ano, $mes, $dia_semana, $hora, $minuto, $tz );
				if ( $m > $agora ) {
					return $m;
				}
			}
			if ( ++$mes > 12 ) {
				$mes = 1;
				++$ano;
			}
		}
		return 0;
	}

	/**
	 * 1.107.0: the latest monthly moment at or before $agora (whatever the
	 * months that publish: the caller checks the month).
	 *
	 * @param  int          $agora      Unix time.
	 * @param  int          $dia_semana ISO weekday.
	 * @param  int          $hora       Hour.
	 * @param  int          $minuto     Minute.
	 * @param  DateTimeZone $tz         Site timezone.
	 * @return int
	 */
	public static function ultima_saida_mensual( int $agora, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz ): int {
		$local = ( new DateTimeImmutable( '@' . $agora ) )->setTimezone( $tz );
		$ano   = (int) $local->format( 'Y' );
		$mes   = (int) $local->format( 'n' );
		$m     = self::primeiro_do_mes( $ano, $mes, $dia_semana, $hora, $minuto, $tz );
		if ( $m > $agora ) {
			if ( --$mes < 1 ) {
				$mes = 12;
				--$ano;
			}
			$m = self::primeiro_do_mes( $ano, $mes, $dia_semana, $hora, $minuto, $tz );
		}
		return $m;
	}

	/**
	 * 1.107.0: the latest scheduled moment at or before $agora for a mode
	 * (0 for 'desactivada'). The settings screen primes the «done» marker
	 * with it so a change of schedule never publishes at once.
	 *
	 * @param  int          $agora      Unix time.
	 * @param  string       $modo       Mode.
	 * @param  int          $dia_semana ISO weekday.
	 * @param  int          $hora       Hour.
	 * @param  int          $minuto     Minute.
	 * @param  DateTimeZone $tz         Site timezone.
	 * @return int
	 */
	public static function ultima_programada( int $agora, string $modo, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz ): int {
		if ( 'semanal' === $modo ) {
			return self::ultima_saida( $agora, $dia_semana, $hora, $minuto, $tz );
		}
		if ( 'mensual' === $modo ) {
			return self::ultima_saida_mensual( $agora, $dia_semana, $hora, $minuto, $tz );
		}
		return 0;
	}

	/**
	 * 1.107.0: the scheduled moment that is due and not yet run for a mode,
	 * or 0. Weekly: as lote_pendente(). Monthly: anything recorded within the
	 * last 20 days counts as this month's run.
	 *
	 * @param  int          $agora      Unix time.
	 * @param  int          $feito      Scheduled moment of the last run (0 = none).
	 * @param  string       $modo       Mode.
	 * @param  int          $dia_semana ISO weekday.
	 * @param  int          $hora       Hour.
	 * @param  int          $minuto     Minute.
	 * @param  DateTimeZone $tz         Site timezone.
	 * @return int
	 */
	public static function saida_pendente( int $agora, int $feito, string $modo, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz ): int {
		if ( 'semanal' === $modo ) {
			return self::lote_pendente( $agora, $feito, $dia_semana, $hora, $minuto, $tz );
		}
		if ( 'mensual' !== $modo ) {
			return 0;
		}
		$ultima = self::ultima_saida_mensual( $agora, $dia_semana, $hora, $minuto, $tz );
		if ( $feito > 0 && $feito > $ultima - 20 * 86400 ) {
			return 0;
		}
		return $ultima;
	}

	/**
	 * 1.107.0: whether an automatic run comes too late (more than 72 hours
	 * after its moment): it is then recorded as done and skipped.
	 *
	 * @param  int $agora   Unix time.
	 * @param  int $momento Scheduled moment.
	 * @return bool
	 */
	public static function atrasada( int $agora, int $momento ): bool {
		return $agora - $momento > self::MARXE_ATRASO;
	}

	/**
	 * 1.107.0: the next $n scheduled moments of a mode strictly after
	 * $agora, skipping the months that do not publish.
	 *
	 * @param  int            $agora         Unix time.
	 * @param  string         $modo          Mode.
	 * @param  int            $dia_semana    ISO weekday.
	 * @param  int            $hora          Hour.
	 * @param  int            $minuto        Minute.
	 * @param  DateTimeZone   $tz            Site timezone.
	 * @param  array<int,int> $meses_activos Months that publish.
	 * @param  int            $n             How many.
	 * @return array<int,int>
	 */
	public static function proximas( int $agora, string $modo, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz, array $meses_activos, int $n ): array {
		$out = array();
		if ( $n <= 0 || array() === $meses_activos ) {
			return $out;
		}
		$t = $agora;
		if ( 'mensual' === $modo ) {
			while ( count( $out ) < $n ) {
				$t = self::seguinte_saida_mensual( $t, $dia_semana, $hora, $minuto, $tz, $meses_activos );
				if ( $t <= 0 ) {
					break;
				}
				$out[] = $t;
			}
			return $out;
		}
		if ( 'semanal' !== $modo ) {
			return $out;
		}
		// At most two years of weeks: enough for any set of active months.
		for ( $i = 0; $i < 106 && count( $out ) < $n; $i++ ) {
			$t   = self::seguinte_saida( $t, $dia_semana, $hora, $minuto, $tz );
			$mes = (int) ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $tz )->format( 'n' );
			if ( in_array( $mes, $meses_activos, true ) ) {
				$out[] = $t;
			}
		}
		return $out;
	}

	/**
	 * 1.107.0: at most one email per calendar month — the first publication
	 * of a month whose «correo» box is ticked carries it.
	 *
	 * @param  bool   $mes_con_correo     The month allows the email.
	 * @param  string $ultimo_mes_enviado 'Y-m' of the last month an email went out ('' = never).
	 * @param  string $mes_actual         'Y-m' of this publication.
	 * @return bool
	 */
	public static function correo_toca( bool $mes_con_correo, string $ultimo_mes_enviado, string $mes_actual ): bool {
		return $mes_con_correo && '' !== $mes_actual && $ultimo_mes_enviado !== $mes_actual;
	}

	/**
	 * «o xoves 3 ás 16:00» for a batch moment.
	 *
	 * @param  int          $ts Unix time.
	 * @param  DateTimeZone $tz Site timezone.
	 * @return string
	 */
	public static function texto_saida( int $ts, DateTimeZone $tz ): string {
		$d = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
		return sprintf( 'o %s %d ás %s', self::NOMES_DIA[ (int) $d->format( 'N' ) ], (int) $d->format( 'j' ), $d->format( 'H:i' ) );
	}

	/**
	 * «30 de xuño», adding the year only when it is not $ano_ref.
	 *
	 * @param  string $ymd     Date 'Y-m-d'.
	 * @param  int    $ano_ref Year of the post.
	 * @return string '' for an empty or invalid date.
	 */
	public static function data_en_palabras( string $ymd, int $ano_ref ): string {
		$d = self::data( $ymd );
		if ( null === $d ) {
			return '';
		}
		$txt = (int) $d->format( 'j' ) . ' de ' . self::NOMES_MES[ (int) $d->format( 'n' ) ];
		return (int) $d->format( 'Y' ) === $ano_ref ? $txt : $txt . ' de ' . $d->format( 'Y' );
	}

	/**
	 * Validity of an offer in force, in words.
	 *
	 * @param  string $ata     End date 'Y-m-d' ('' or 0000-00-00 = no end).
	 * @param  int    $ano_ref Year of the post.
	 * @return string
	 */
	public static function vixencia( string $ata, int $ano_ref ): string {
		$fin = self::data_en_palabras( $ata, $ano_ref );
		return '' === $fin ? 'Sen data de fin (ata que o establecemento a retire)' : 'Válida ata o ' . $fin;
	}

	/**
	 * Uses per family in words (0 = unlimited). 1.106.0: the limit may be
	 * per day ('dia').
	 *
	 * @param  int    $usos    Uses per family.
	 * @param  string $periodo 'total' or 'dia'.
	 * @return string
	 */
	public static function usos_texto( int $usos, string $periodo = 'total' ): string {
		if ( $usos <= 0 ) {
			return 'Sen límite de usos por familia';
		}
		if ( 'dia' === $periodo ) {
			return 1 === $usos ? 'Un uso ao día por familia' : $usos . ' usos ao día por familia';
		}
		return 1 === $usos ? 'Un uso por familia' : $usos . ' usos por familia';
	}

	/**
	 * Strict 'Y-m-d' parse (UTC midnight) or null.
	 *
	 * @param  string $ymd Date.
	 * @return DateTimeImmutable|null
	 */
	private static function data( string $ymd ): ?DateTimeImmutable {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}
		return new DateTimeImmutable( $ymd . ' 00:00:00', new DateTimeZone( 'UTC' ) );
	}

	/**
	 * The configured weekday/time inside the ISO week of $agora (site time).
	 *
	 * @param  int          $agora      Unix time.
	 * @param  int          $dia_semana ISO weekday.
	 * @param  int          $hora       Hour.
	 * @param  int          $minuto     Minute.
	 * @param  DateTimeZone $tz         Site timezone.
	 * @return DateTimeImmutable
	 */
	private static function momento_da_semana( int $agora, int $dia_semana, int $hora, int $minuto, DateTimeZone $tz ): DateTimeImmutable {
		$dia_semana = max( 1, min( 7, $dia_semana ) );
		$local      = ( new DateTimeImmutable( '@' . $agora ) )->setTimezone( $tz );
		$dia        = $local->setTime( 12, 0 )->modify( ( $dia_semana - (int) $local->format( 'N' ) ) . ' days' );
		return self::en_hora( $dia, $hora, $minuto );
	}

	/**
	 * Same local day at hour:minute (DST-safe: set on the local calendar day).
	 *
	 * @param  DateTimeImmutable $d      Any moment of the day.
	 * @param  int               $hora   Hour.
	 * @param  int               $minuto Minute.
	 * @return DateTimeImmutable
	 */
	private static function en_hora( DateTimeImmutable $d, int $hora, int $minuto ): DateTimeImmutable {
		return $d->setTime( max( 0, min( 23, $hora ) ), max( 0, min( 59, $minuto ) ) );
	}

	/**
	 * Title and intro variants per key. Never a year, a price, a date of an
	 * event or a shop name: the post lists whatever offers are in force.
	 *
	 * @return array<string,array<int,array{0:string,1:string}>>
	 */
	public static function textos(): array {
		return array(
			'xaneiro'        => array(
				array( 'Comezamos o ano con ofertas para as familias socias', 'Xaneiro é un bo momento para organizarse e aforrar un pouco. Estas son as ofertas en vigor dos establecementos colaboradores, exclusivas para as familias socias da ANPA.' ),
				array( 'Ofertas de xaneiro para as familias socias', 'Volvemos á rutina despois das vacacións e os establecementos colaboradores seguen ao noso carón. Repasa as ofertas en vigor e aproveita as que che interesen.' ),
			),
			'febreiro'       => array(
				array( 'Ofertas de febreiro dos establecementos colaboradores', 'Febreiro chega curtiño, pero cargado de plans. Aquí tes as ofertas en vigor que os establecementos colaboradores reservan para as familias socias da ANPA.' ),
				array( 'Febreiro con vantaxes para as familias socias', 'Seguimos co inverno e coas ofertas dos comercios que colaboran coa ANPA. Bótalles unha ollada e aproveita as que mellor vos veñan.' ),
			),
			'marzo'          => array(
				array( 'Ofertas de marzo para as familias socias', 'Os días alónganse e a primavera está á volta da esquina. Estas son as ofertas en vigor dos establecementos colaboradores para as familias socias da ANPA.' ),
				array( 'A primavera achégase con ofertas para as familias socias', 'Marzo é mes de cambio de estación e de máis tempo na rúa. Consulta as ofertas en vigor que os comercios colaboradores ofrecen ás familias socias.' ),
			),
			'abril'          => array(
				array( 'Ofertas de abril para as familias socias', 'Abril chega con choiva e con sol a partes iguais. Mentres, os establecementos colaboradores manteñen as súas ofertas para as familias socias da ANPA.' ),
				array( 'Abril con vantaxes nos establecementos colaboradores', 'A primavera xa está aquí e convida a saír. Repasa as ofertas en vigor e aproveita as que che resulten útiles.' ),
			),
			'maio'           => array(
				array( 'Ofertas de maio para as familias socias', 'Maio enche os días de luz e de actividade. Estas son as ofertas en vigor dos establecementos colaboradores, só para as familias socias da ANPA.' ),
				array( 'Maio florido, maio con ofertas para as familias socias', 'Seguimos na primavera e os comercios colaboradores seguen ao noso lado. Bótalle unha ollada á lista e aproveita o que che interese.' ),
			),
			'xuno'           => array(
				array( 'Ofertas de xuño para as familias socias', 'Xuño é mes de despedidas e de plans novos. Aquí tes as ofertas en vigor que os establecementos colaboradores reservan para as familias socias da ANPA.' ),
				array( 'Xuño chega con vantaxes para as familias socias', 'O bo tempo xa se nota e os días son máis longos ca nunca. Consulta as ofertas en vigor e aproveita as que mellor vos veñan.' ),
			),
			'xullo'          => array(
				array( 'Ofertas de xullo para as familias socias', 'En xullo hai máis tempo para estar en familia. Os establecementos colaboradores manteñen as súas ofertas para as familias socias da ANPA tamén no verán.' ),
				array( 'Xullo con vantaxes para as familias socias', 'Praia, monte ou casa: calquera plan vale. Repasa as ofertas en vigor dos comercios colaboradores e aproveita as que che interesen.' ),
			),
			'agosto'         => array(
				array( 'Ofertas de agosto para as familias socias', 'Agosto é mes de descanso e de días longos. Os establecementos colaboradores seguen ofrecendo vantaxes ás familias socias da ANPA.' ),
				array( 'Agosto con ofertas para as familias socias', 'Aínda queda verán por diante e tamén ofertas para aproveitar. Bótalle unha ollada á lista dos comercios colaboradores.' ),
			),
			'setembro'       => array(
				array( 'Ofertas de setembro para as familias socias', 'Setembro trae rutinas novas e moitas cousas por organizar. Estas son as ofertas en vigor dos establecementos colaboradores para as familias socias da ANPA.' ),
				array( 'Setembro con vantaxes nos establecementos colaboradores', 'O curso xa está en marcha e os comercios colaboradores acompáñanvos. Consulta as ofertas en vigor e aproveita as que vos sexan útiles.' ),
			),
			'outubro'        => array(
				array( 'Ofertas de outubro para as familias socias', 'O outono xa pinta as follas de cores. Aquí tes as ofertas en vigor que os establecementos colaboradores reservan para as familias socias da ANPA.' ),
				array( 'Outubro con vantaxes para as familias socias', 'Chegan as tardes máis curtas e os plans baixo teito. Repasa as ofertas dos comercios colaboradores e aproveita as que che interesen.' ),
			),
			'novembro'       => array(
				array( 'Ofertas de novembro para as familias socias', 'Novembro trae frío, choiva e tardes na casa. Os establecementos colaboradores seguen ofrecendo vantaxes ás familias socias da ANPA.' ),
				array( 'Novembro con ofertas para as familias socias', 'O outono avanza e o curso tamén. Bótalle unha ollada ás ofertas en vigor e aproveita as que mellor vos veñan.' ),
			),
			'decembro'       => array(
				array( 'Ofertas de decembro para as familias socias', 'Decembro é mes de preparativos e de encontros. Estas son as ofertas en vigor dos establecementos colaboradores para as familias socias da ANPA.' ),
				array( 'Decembro con vantaxes para as familias socias', 'Remata o trimestre e achéganse as festas. Repasa as ofertas dos comercios colaboradores e aproveita as que che interesen.' ),
			),
			'aninovo-reis'   => array(
				array( 'Ano novo, ofertas para as familias socias', 'Comeza un ano novo e queremos empezalo xuntos. Estas son as ofertas en vigor dos establecementos colaboradores, exclusivas para as familias socias da ANPA.' ),
				array( 'Ofertas para despedir as festas e recibir o ano', 'Entre o aninovo e os Reis, as festas aínda non remataron. Os comercios colaboradores manteñen as súas ofertas para as familias socias da ANPA.' ),
			),
			'entroido'       => array(
				array( 'Chega o Entroido: ofertas para as familias socias', 'Máscaras, cores e moita festa: o Entroido xa está aquí. Aproveita as ofertas en vigor dos establecementos colaboradores, só para as familias socias da ANPA.' ),
				array( 'Ofertas de Entroido para as familias socias', 'O Entroido enche de cor o cole e as rúas. Bótalle unha ollada ás ofertas dos comercios colaboradores e aproveita as que che interesen.' ),
			),
			'dia-do-pai'     => array(
				array( 'Ofertas para o Día do Pai', 'Achégase o Día do Pai, unha boa ocasión para un detalle en familia. Consulta as ofertas en vigor dos establecementos colaboradores para as familias socias da ANPA.' ),
				array( 'O Día do Pai, con vantaxes para as familias socias', 'Se estades a pensar nun agasallo ou nun plan especial, os comercios colaboradores poden botarvos unha man. Aquí tes as ofertas en vigor.' ),
			),
			'pascua'         => array(
				array( 'Vacacións de primavera con ofertas para as familias socias', 'Chegan uns días de descanso para o alumnado e máis tempo para estar en familia. Estas son as ofertas en vigor dos establecementos colaboradores.' ),
				array( 'Ofertas para a Semana Santa', 'Coas vacacións de Semana Santa á volta da esquina, repasa as vantaxes que os comercios colaboradores reservan para as familias socias da ANPA.' ),
			),
			'dia-do-libro'   => array(
				array( 'Día do Libro: ofertas para as familias socias', 'O 23 de abril celebramos o Día do Libro, unha festa para ler e compartir historias. Aproveita as ofertas en vigor dos establecementos colaboradores.' ),
				array( 'Ofertas para celebrar o Día do Libro', 'Non hai mellor plan ca unha boa lectura en familia. Bótalle unha ollada ás ofertas dos comercios colaboradores para as familias socias da ANPA.' ),
			),
			'dia-da-nai'     => array(
				array( 'Ofertas para o Día da Nai', 'Achégase o Día da Nai, unha boa ocasión para un detalle en familia. Consulta as ofertas en vigor dos establecementos colaboradores para as familias socias da ANPA.' ),
				array( 'O Día da Nai, con vantaxes para as familias socias', 'Se estades a preparar unha sorpresa, os comercios colaboradores poden botarvos unha man. Aquí tes as ofertas en vigor.' ),
			),
			'letras-galegas' => array(
				array( 'Letras Galegas: ofertas para as familias socias', 'O 17 de maio celebramos as Letras Galegas e a nosa lingua enche o cole e as rúas. Aproveita as ofertas en vigor dos establecementos colaboradores.' ),
				array( 'Ofertas para celebrar as Letras Galegas', 'Chega a festa da lingua e da literatura galega. Bótalle unha ollada ás vantaxes que os comercios colaboradores reservan para as familias socias da ANPA.' ),
			),
			'fin-de-curso'   => array(
				array( 'Fin de curso con ofertas para as familias socias', 'O curso está a piques de rematar e o verán xa se albisca. Estas son as ofertas en vigor dos establecementos colaboradores, só para as familias socias da ANPA.' ),
				array( 'Ofertas para despedir o curso', 'Últimas semanas de clase, festas e despedidas. Repasa as ofertas dos comercios colaboradores e aproveita as que vos veñan ben.' ),
			),
			'san-xoan'       => array(
				array( 'San Xoán: ofertas para as familias socias', 'Achégase a noite máis curta do ano, con cacharelas, sardiñas e herbas de San Xoán. Consulta as ofertas en vigor dos establecementos colaboradores.' ),
				array( 'Ofertas para a noite de San Xoán', 'Chega unha das festas máis queridas do verán. Bótalle unha ollada ás vantaxes que os comercios colaboradores reservan para as familias socias da ANPA.' ),
			),
			'veran'          => array(
				array( 'Verán con ofertas para as familias socias', 'Remataron as clases e comezan os días longos. Os establecementos colaboradores seguen ofrecendo vantaxes ás familias socias da ANPA tamén no verán.' ),
				array( 'Ofertas para comezar o verán', 'Praia, piscina, excursións ou tardes tranquilas: o verán dá para moito. Repasa as ofertas en vigor e aproveita as que che interesen.' ),
				array( 'O verán chega con vantaxes para as familias socias', 'Máis tempo en familia e plans ao aire libre. Estas son as ofertas en vigor dos comercios colaboradores da ANPA.' ),
			),
			'dia-de-galicia' => array(
				array( 'Día de Galicia: ofertas para as familias socias', 'O 25 de xullo celebramos o Día de Galicia. Aproveita as ofertas en vigor dos establecementos colaboradores, exclusivas para as familias socias da ANPA.' ),
				array( 'Ofertas para celebrar o Día de Galicia', 'Chega a festa de todo o país en pleno verán. Bótalle unha ollada ás vantaxes que os comercios colaboradores reservan para as familias socias.' ),
			),
			'volta-ao-cole'  => array(
				array( 'Volta ao cole con ofertas para as familias socias', 'Mochilas, horarios e reencontros: a volta ao cole xa está aquí. Estas son as ofertas en vigor dos establecementos colaboradores para as familias socias da ANPA.' ),
				array( 'Ofertas para a volta ao cole', 'Comeza un curso novo e hai moito que preparar. Repasa as vantaxes dos comercios colaboradores e aproveita as que vos sexan útiles.' ),
			),
			'samain'         => array(
				array( 'Samaín: ofertas para as familias socias', 'Cabazas iluminadas e contos de medo: chega o Samaín. Aproveita as ofertas en vigor dos establecementos colaboradores, só para as familias socias da ANPA.' ),
				array( 'Ofertas para unha noite de Samaín', 'As noites alónganse e o outono chega con festa. Bótalle unha ollada ás vantaxes que os comercios colaboradores reservan para as familias socias da ANPA.' ),
			),
			'outono-magosto' => array(
				array( 'Magosto: ofertas para as familias socias', 'Castañas asadas, fume e tardes de outono: chega o tempo do magosto. Consulta as ofertas en vigor dos establecementos colaboradores.' ),
				array( 'Ofertas de outono para as familias socias', 'O outono enche os montes de castañas e de cores. Repasa as vantaxes dos comercios colaboradores e aproveita as que che interesen.' ),
			),
			'ponte-decembro' => array(
				array( 'Ofertas para a ponte de decembro', 'Coa ponte de decembro chegan uns días de descanso antes das festas. Estas son as ofertas en vigor dos establecementos colaboradores para as familias socias.' ),
				array( 'Uns días de descanso con vantaxes para as familias socias', 'Decembro trae festivos e tempo para estar xuntos. Bótalle unha ollada ás ofertas dos comercios colaboradores e aproveita as que vos veñan ben.' ),
			),
			'nadal'          => array(
				array( 'Ofertas de Nadal para as familias socias', 'O Nadal xa está aquí, con luces, agasallos e tempo en familia. Aproveita as ofertas en vigor dos establecementos colaboradores, só para as familias socias da ANPA.' ),
				array( 'Este Nadal, aproveita as vantaxes dos comercios colaboradores', 'Se andas a preparar os agasallos, os comercios colaboradores poden axudar. Repasa as ofertas en vigor para as familias socias da ANPA.' ),
				array( 'Bo Nadal con ofertas para as familias socias', 'Remata o trimestre e chegan as vacacións de Nadal. Bótalle unha ollada ás vantaxes que os establecementos colaboradores reservan para vós.' ),
			),
			self::XERAL      => array(
				array( 'Vantaxes do comercio local para as familias socias', 'Os comercios da zona que colaboran coa ANPA ofrecen vantaxes exclusivas ás familias socias. Estas son as que están en vigor: mercar preto da casa axuda o barrio e tamén a ANPA.' ),
				array( 'O comercio local colabora coa ANPA', 'Grazas aos establecementos colaboradores, ser familia socia da ANPA ten vantaxes tamén fóra do cole. Repasa as que están en vigor e aproveita as que che interesen.' ),
			),
		);
	}
}
