<?php
/**
 * 1.107.0: «Difusión das vantaxes» — optional publication (off / weekly /
 * monthly), monthly schedule, 72-hour limit, theme resolution, campaign
 * windows, text overrides, one email per month and the settings defaults.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-colab-calendario.php';
require_once dirname( __DIR__ ) . '/includes/class-anpa-socios-colab-publicacion.php';

final class Test_ANPA_Socios_Colab_Difusion extends TestCase {

	/** @var array<string,mixed> */
	private $gardadas = array();

	protected function setUp(): void {
		global $wp_options;
		$this->gardadas = is_array( $wp_options ) ? $wp_options : array();
		foreach ( array( 'anpa_colab_pub_modo', 'anpa_colab_pub_meses', 'anpa_colab_pub_correo', 'anpa_colab_pub_auto_tema', 'anpa_colab_pub_campanas', 'anpa_colab_pub_textos', 'anpa_colab_pub_correo_mes' ) as $k ) {
			unset( $wp_options[ $k ] );
		}
	}

	protected function tearDown(): void {
		global $wp_options;
		$wp_options = $this->gardadas;
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function madrid(): DateTimeZone {
		return new DateTimeZone( 'Europe/Madrid' );
	}

	private function ts( string $local ): int {
		return ( new DateTimeImmutable( $local, $this->madrid() ) )->getTimestamp();
	}

	private function local( int $ts ): string {
		return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $this->madrid() )->format( 'Y-m-d H:i' );
	}

	// ── Monthly schedule ───────────────────────────────────────────────

	public function test_first_weekday_of_the_month(): void {
		$tz = $this->madrid();
		$c  = 'ANPA_Socios_Colab_Calendario';
		// A month that starts on that weekday (1 April 2027 is a Thursday).
		$this->assertSame( '2027-04-01 16:00', $this->local( $c::primeiro_do_mes( 2027, 4, 4, 16, 0, $tz ) ) );
		$this->assertSame( '2027-02-01 16:00', $this->local( $c::primeiro_do_mes( 2027, 2, 1, 16, 0, $tz ) ), 'Monday 1 February' );
		$this->assertSame( '2027-05-06 16:00', $this->local( $c::primeiro_do_mes( 2027, 5, 4, 16, 0, $tz ) ) );
		$this->assertSame( '2028-01-06 09:30', $this->local( $c::primeiro_do_mes( 2028, 1, 4, 9, 30, $tz ) ) );
		// DST months in Europe/Madrid: March (CET before the change) and October (CEST before the change).
		$mar = $c::primeiro_do_mes( 2027, 3, 4, 16, 0, $tz );
		$this->assertSame( '2027-03-04 16:00', $this->local( $mar ) );
		$this->assertSame( 15, (int) gmdate( 'G', $mar ) );
		$abr = $c::primeiro_do_mes( 2027, 4, 4, 16, 0, $tz );
		$this->assertSame( 14, (int) gmdate( 'G', $abr ), 'summer time' );
		$out = $c::primeiro_do_mes( 2027, 10, 4, 16, 0, $tz );
		$this->assertSame( '2027-10-07 16:00', $this->local( $out ) );
		$this->assertSame( 14, (int) gmdate( 'G', $out ) );
		$nov = $c::primeiro_do_mes( 2027, 11, 4, 16, 0, $tz );
		$this->assertSame( '2027-11-04 16:00', $this->local( $nov ) );
		$this->assertSame( 15, (int) gmdate( 'G', $nov ), 'winter time again' );
		$this->assertSame( '2027-03-07 16:00', $this->local( $c::primeiro_do_mes( 2027, 3, 7, 16, 0, $tz ) ), 'first Sunday' );
		$this->assertSame( '2027-10-03 16:00', $this->local( $c::primeiro_do_mes( 2027, 10, 7, 16, 0, $tz ) ) );
		// Every result is the right weekday within the first seven days.
		for ( $m = 1; $m <= 12; $m++ ) {
			for ( $d = 1; $d <= 7; $d++ ) {
				$x = ( new DateTimeImmutable( '@' . $c::primeiro_do_mes( 2029, $m, $d, 16, 0, $tz ) ) )->setTimezone( $tz );
				$this->assertSame( $d, (int) $x->format( 'N' ) );
				$this->assertLessThanOrEqual( 7, (int) $x->format( 'j' ) );
				$this->assertSame( '16:00', $x->format( 'H:i' ) );
			}
		}
	}

	public function test_monthly_next_and_last_moment_skip_unticked_months(): void {
		$tz = $this->madrid();
		$c  = 'ANPA_Socios_Colab_Calendario';
		$this->assertSame( '2027-04-01 16:00', $this->local( $c::seguinte_saida_mensual( $this->ts( '2027-04-01 15:59' ), 4, 16, 0, $tz ) ) );
		$this->assertSame( '2027-05-06 16:00', $this->local( $c::seguinte_saida_mensual( $this->ts( '2027-04-01 16:00' ), 4, 16, 0, $tz ) ) );
		$this->assertSame( '2027-05-06 16:00', $this->local( $c::seguinte_saida_mensual( $this->ts( '2027-04-20 10:00' ), 4, 16, 0, $tz ) ) );
		// May not ticked: June.
		$activos = array( 1, 2, 3, 4, 6, 7, 8, 9, 10, 11, 12 );
		$this->assertSame( '2027-06-03 16:00', $this->local( $c::seguinte_saida_mensual( $this->ts( '2027-04-20 10:00' ), 4, 16, 0, $tz, $activos ) ) );
		// Only January: next year.
		$this->assertSame( '2028-01-06 16:00', $this->local( $c::seguinte_saida_mensual( $this->ts( '2027-04-20 10:00' ), 4, 16, 0, $tz, array( 1 ) ) ) );
		// Year end.
		$this->assertSame( '2028-01-06 16:00', $this->local( $c::seguinte_saida_mensual( $this->ts( '2027-12-15 10:00' ), 4, 16, 0, $tz ) ) );
		$this->assertSame( 0, $c::seguinte_saida_mensual( $this->ts( '2027-04-20 10:00' ), 4, 16, 0, $tz, array() ), 'no month ticked' );
		// Last moment.
		$this->assertSame( '2027-04-01 16:00', $this->local( $c::ultima_saida_mensual( $this->ts( '2027-04-20 10:00' ), 4, 16, 0, $tz ) ) );
		$this->assertSame( '2027-04-01 16:00', $this->local( $c::ultima_saida_mensual( $this->ts( '2027-04-01 16:00' ), 4, 16, 0, $tz ) ) );
		$this->assertSame( '2027-03-04 16:00', $this->local( $c::ultima_saida_mensual( $this->ts( '2027-04-01 15:00' ), 4, 16, 0, $tz ) ) );
		$this->assertSame( '2027-12-02 16:00', $this->local( $c::ultima_saida_mensual( $this->ts( '2028-01-03 10:00' ), 4, 16, 0, $tz ) ) );

		// proximas(): monthly skipping months, weekly skipping months, off.
		$l = $c::proximas( $this->ts( '2027-01-10 10:00' ), 'mensual', 4, 16, 0, $tz, array( 1, 6 ), 4 );
		$this->assertSame( array( '2027-06-03 16:00', '2028-01-06 16:00', '2028-06-01 16:00', '2029-01-04 16:00' ), array_map( array( $this, 'local' ), $l ) );
		$w = $c::proximas( $this->ts( '2027-07-20 10:00' ), 'semanal', 4, 16, 0, $tz, array( 9, 10 ), 6 );
		$this->assertCount( 6, $w );
		$this->assertSame( '2027-09-02 16:00', $this->local( $w[0] ) );
		$this->assertSame( '2027-10-07 16:00', $this->local( $w[5] ) );
		foreach ( $w as $t ) {
			$this->assertContains( (int) ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $tz )->format( 'n' ), array( 9, 10 ) );
		}
		$this->assertSame( array(), $c::proximas( $this->ts( '2027-07-20 10:00' ), 'desactivada', 4, 16, 0, $tz, range( 1, 12 ), 6 ) );
		$this->assertSame( array(), $c::proximas( $this->ts( '2027-07-20 10:00' ), 'semanal', 4, 16, 0, $tz, array(), 6 ) );
		$this->assertCount( 6, $c::proximas( $this->ts( '2027-07-20 10:00' ), 'semanal', 4, 16, 0, $tz, range( 1, 12 ), 6 ) );
	}

	public function test_monthly_run_fires_once_a_month_on_hourly_ticks(): void {
		$tz    = $this->madrid();
		$c     = 'ANPA_Socios_Colab_Calendario';
		$agora = $this->ts( '2027-01-10 00:05' );
		$feito = $c::ultima_programada( $agora, 'mensual', 4, 16, 0, $tz ); // primed.
		$this->assertSame( '2027-01-07 16:00', $this->local( $feito ) );
		$fired = array();
		for ( $t = $agora; $t < $this->ts( '2028-01-01 00:00' ); $t += 3600 ) {
			$toca = $c::saida_pendente( $t, $feito, 'mensual', 4, 16, 0, $tz );
			if ( $toca > 0 ) {
				$feito   = $toca;
				$fired[] = $this->local( $t );
				$this->assertSame( 0, $c::saida_pendente( $t + 1800, $feito, 'mensual', 4, 16, 0, $tz ), 'never twice' );
			}
		}
		$this->assertCount( 11, $fired, 'February to December' );
		$this->assertSame( '2027-02-04 16:05', $fired[0] );
		$this->assertContains( '2027-04-01 16:05', $fired );
		$this->assertContains( '2027-11-04 16:05', $fired );
		$this->assertSame( 0, $c::saida_pendente( $agora, $feito, 'desactivada', 4, 16, 0, $tz ) );
		$this->assertSame( 0, $c::ultima_programada( $agora, 'desactivada', 4, 16, 0, $tz ) );
	}

	public function test_late_runs_older_than_72_hours_are_skipped(): void {
		$tz = $this->madrid();
		$c  = 'ANPA_Socios_Colab_Calendario';
		$m  = $this->ts( '2027-04-01 16:00' );
		$this->assertSame( 72 * 3600, $c::MARXE_ATRASO );
		$this->assertFalse( $c::atrasada( $m + 300, $m ) );
		$this->assertFalse( $c::atrasada( $m + 72 * 3600, $m ), 'exactly 72 hours still runs' );
		$this->assertTrue( $c::atrasada( $m + 72 * 3600 + 1, $m ) );
		// A site down for four days: the due moment is returned, then judged late.
		$feito = $this->ts( '2027-03-25 16:00' );
		$agora = $this->ts( '2027-04-05 17:00' );
		$toca  = $c::saida_pendente( $agora, $feito, 'semanal', 4, 16, 0, $tz );
		$this->assertSame( $m, $toca );
		$this->assertTrue( $c::atrasada( $agora, $toca ) );
		// Recording it as done silences the following ticks until the next moment.
		$this->assertSame( 0, $c::saida_pendente( $agora + 3600, $toca, 'semanal', 4, 16, 0, $tz ) );

		$s    = $this->src( 'includes/class-anpa-socios-colab-publicacion.php' );
		$ini  = strpos( $s, 'function executar_se_toca' );
		$body = substr( $s, $ini, strpos( $s, 'function publicar_agora' ) - $ini );
		$rec  = strpos( $body, 'update_option( self::OPT_FEITO, $toca, false );' );
		$late = strpos( $body, 'ANPA_Socios_Colab_Calendario::atrasada( $agora, $toca )' );
		$mes  = strpos( $body, "empty( self::meses()[ (int) wp_date( 'n', \$toca ) ]['pub'] )" );
		$run  = strpos( $body, 'self::publicar( $agora, $modo, array( \'ref\' => $toca ) );' );
		$this->assertNotFalse( $rec );
		$this->assertNotFalse( $late );
		$this->assertNotFalse( $mes, 'a month not marked publishes nothing' );
		$this->assertTrue( $rec < $late && $late < $mes && $mes < $run, 'recorded first, then the 72 h rule and the month' );
		$this->assertMatchesRegularExpression( "/if \\( 'desactivada' === \\\$modo \\) \\{\\s*return;/", $body, 'off = nothing by itself' );
	}

	public function test_a_new_schedule_never_publishes_at_once(): void {
		$tz    = $this->madrid();
		$c     = 'ANPA_Socios_Colab_Calendario';
		$agora = $this->ts( '2027-04-03 10:00' ); // Saturday, after Thursday's moment.
		foreach ( array( array( 'semanal', 4 ), array( 'semanal', 1 ), array( 'mensual', 4 ), array( 'mensual', 5 ) ) as $x ) {
			$feito = $c::ultima_programada( $agora, $x[0], $x[1], 16, 0, $tz );
			$this->assertGreaterThan( 0, $feito );
			$this->assertLessThanOrEqual( $agora, $feito );
			$this->assertSame( 0, $c::saida_pendente( $agora, $feito, $x[0], $x[1], 16, 0, $tz ), $x[0] . ' ' . $x[1] );
			$this->assertSame( 0, $c::saida_pendente( $agora + 3600, $feito, $x[0], $x[1], 16, 0, $tz ) );
		}
		$s = $this->src( 'includes/class-anpa-socios-colab-publicacion.php' );
		$this->assertStringContainsString( 'if ( array( self::modo(), self::dia(), $h1, $m1 ) !== $antes ) {', $s );
		$this->assertStringContainsString( 'update_option( self::OPT_FEITO, ANPA_Socios_Colab_Calendario::ultima_programada( time(), self::modo(), self::dia(), $h1, $m1, wp_timezone() ), false );', $s );
	}

	// ── Themes and campaigns ───────────────────────────────────────────

	public function test_theme_resolution_per_mode_and_switch(): void {
		$c     = 'ANPA_Socios_Colab_Calendario';
		$meses = $c::meses( array(), false );
		// Switch off: always the neutral theme.
		foreach ( array( 'semanal', 'mensual', 'desactivada' ) as $modo ) {
			$this->assertSame( 'xeral', $c::tema( '2027-12-23', $modo, false, $meses, array() ) );
		}
		// Monthly: the theme of the month (defaults).
		$this->assertSame( 'entroido', $c::tema( '2027-02-04', 'mensual', true, $meses, array() ) );
		$this->assertSame( 'nadal', $c::tema( '2027-12-02', 'mensual', true, $meses, array() ) );
		$this->assertSame( 'fin-de-curso', $c::tema( '2027-06-03', 'mensual', true, $meses, array() ) );
		$this->assertSame( 'dia-do-pai', $c::tema( '2027-03-04', 'mensual', true, $meses, array() ), 'even before the window of the feast' );
		$meses[12]['tema'] = 'xeral';
		$meses[2]['tema']  = 'non-existe';
		$this->assertSame( 'xeral', $c::tema( '2027-12-02', 'mensual', true, $meses, array() ) );
		$this->assertSame( 'entroido', $c::tema( '2027-02-04', 'mensual', true, $meses, array() ), 'unknown key = default' );
		// Weekly and off (by hand): the automatic campaign of the day, otherwise the month.
		foreach ( array( 'semanal', 'desactivada' ) as $modo ) {
			$this->assertSame( 'aninovo-reis', $c::tema( '2027-12-30', $modo, true, $meses, array() ) );
			$this->assertSame( 'agosto', $c::tema( '2027-08-05', $modo, true, $meses, array() ) );
		}
		$this->assertSame( array( 1 => 'xaneiro', 'entroido', 'dia-do-pai', 'dia-do-libro', 'letras-galegas', 'fin-de-curso', 'veran', 'agosto', 'volta-ao-cole', 'samain', 'outono-magosto', 'nadal' ), $c::TEMAS_MES );
		foreach ( $c::TEMAS_MES as $k ) {
			$this->assertArrayHasKey( $k, $c::claves() );
		}
	}

	public function test_non_automatic_campaign_and_custom_windows(): void {
		$c = 'ANPA_Socios_Colab_Calendario';
		// Non-automatic: never used by itself.
		$conf = array( 'aninovo-reis' => array( 'auto' => false ) );
		$this->assertSame( 'decembro', $c::clave( '2027-12-30', $conf ) );
		$this->assertSame( 'xaneiro', $c::clave( '2028-01-03', $conf ) );
		$this->assertSame( 'decembro', $c::tema( '2027-12-30', 'semanal', true, $c::meses( array(), false ), $conf ) );
		$this->assertArrayHasKey( 'aninovo-reis', $c::claves(), 'still available by hand' );
		// A custom window crossing the year end.
		$conf['nadal'] = array( 'auto' => true, 'dende' => '12-20', 'ata' => '01-10' );
		$this->assertSame( 'nadal', $c::clave( '2027-12-30', $conf ) );
		$this->assertSame( 'nadal', $c::clave( '2028-01-08', $conf ) );
		$this->assertSame( 'xaneiro', $c::clave( '2028-01-11', $conf ) );
		$this->assertSame( 'decembro', $c::clave( '2027-12-19', $conf ) );
		$x = null;
		foreach ( $c::xanelas( 2027, $conf ) as $y ) {
			if ( 'nadal' === $y['clave'] ) {
				$x = $y;
			}
		}
		$this->assertSame( array( 'clave' => 'nadal', 'dende' => '2027-12-20', 'ata' => '2028-01-10', 'auto' => true ), $x );
		// Overlap: the window that ends first wins (aninovo-reis automatic again).
		unset( $conf['aninovo-reis'] );
		$this->assertSame( 'aninovo-reis', $c::clave( '2027-12-30', $conf ) );
		$this->assertSame( 'nadal', $c::clave( '2028-01-08', $conf ) );
		// A movable feast with a custom anticipation (Shrove Tuesday 2027: 9 February).
		$this->assertSame( 'xaneiro', $c::clave( '2027-01-21' ) );
		$mov = array( 'entroido' => array( 'auto' => true, 'dias' => 20 ) );
		$this->assertSame( 'entroido', $c::clave( '2027-01-21', $mov ) );
		$this->assertSame( 'xaneiro', $c::clave( '2027-01-19', $mov ) );
		$this->assertSame( array( 'dende' => '2027-01-20', 'ata' => '2027-02-09' ), $c::seguinte_xanela( 'entroido', '2026-11-30', $mov ) );
		$this->assertSame( array( 'dende' => '2027-01-31', 'ata' => '2027-02-09' ), $c::seguinte_xanela( 'entroido', '2026-11-30', array() ) );
		$this->assertSame( '2028', substr( (string) $c::seguinte_xanela( 'entroido', '2027-02-10', array() )['ata'], 0, 4 ), 'after the feast: next year' );
		// Empty configuration = the 1.105.0 windows.
		$this->assertSame( $c::xanelas( 2027 ), $c::xanelas( 2027, $c::campanas( array() ) ) );
	}

	public function test_campaign_configuration_is_cleaned(): void {
		$c   = 'ANPA_Socios_Colab_Calendario';
		$def = $c::campanas();
		$this->assertSame( $c::CAMPANAS, array_keys( $def ) );
		$this->assertCount( 16, $def );
		foreach ( $def as $k => $v ) {
			$this->assertTrue( $v['auto'], $k . ' automatic by default' );
		}
		$this->assertSame( array( 'auto' => true, 'dias' => 9 ), $def['entroido'] );
		$this->assertSame( array( 'auto' => true, 'dende' => '12-27', 'ata' => '01-06' ), $def['aninovo-reis'] );
		$bad = $c::campanas(
			array(
				'dia-do-pai' => array( 'auto' => '', 'dende' => '2-30', 'ata' => '13-01' ),
				'samain'     => array( 'dende' => '10-1', 'ata' => '10-31' ),
				'entroido'   => array( 'dias' => 0 ),
				'pascua'     => array( 'dias' => 61 ),
				'dia-da-nai' => array( 'dias' => '15', 'auto' => 0 ),
				'outra'      => array( 'auto' => false ),
			)
		);
		$this->assertSame( array( 'auto' => false, 'dende' => '03-10', 'ata' => '03-19' ), $bad['dia-do-pai'] );
		$this->assertSame( array( 'auto' => true, 'dende' => '10-01', 'ata' => '10-31' ), $bad['samain'] );
		$this->assertSame( 9, $bad['entroido']['dias'] );
		$this->assertSame( 10, $bad['pascua']['dias'] );
		$this->assertSame( array( 'auto' => false, 'dias' => 15 ), $bad['dia-da-nai'] );
		$this->assertArrayNotHasKey( 'outra', $bad );
		$this->assertSame( '02-29', $c::mes_dia( '2-29' ) );
		$this->assertSame( '', $c::mes_dia( '02-30' ) );
		$this->assertSame( '', $c::mes_dia( 'x' ) );
	}

	// ── Texts ──────────────────────────────────────────────────────────

	public function test_text_overrides_and_the_neutral_theme(): void {
		$c    = 'ANPA_Socios_Colab_Calendario';
		$orix = $c::para( '2027-08-05' );
		$this->assertSame( $orix, $c::para( '2027-08-05', '', array(), array() ), 'old signature unchanged' );
		$p = $c::para( '2027-08-05', 'agosto', array( 'agosto' => array( 'titulo' => 'O noso título', 'intro' => '' ) ) );
		$this->assertSame( 'O noso título', $p['titulo'] );
		$this->assertSame( $orix['intro'], $p['intro'], 'an empty field keeps the original' );
		$q = $c::para( '2027-08-12', 'agosto', array( 'agosto' => array( 'titulo' => '', 'intro' => 'O noso texto' ) ) );
		$this->assertSame( 'O noso texto', $q['intro'] );
		$this->assertSame( $c::para( '2027-08-12' )['titulo'], $q['titulo'], 'the variants keep rotating' );
		$this->assertNotSame( $orix['titulo'], $q['titulo'] );
		// Overrides of another theme do not leak.
		$this->assertSame( $orix, $c::para( '2027-08-05', '', array( 'nadal' => array( 'titulo' => 'X', 'intro' => 'Y' ) ) ) );
		// Forced theme, unknown theme.
		$x = $c::para( '2027-08-05', 'xeral' );
		$this->assertSame( 'xeral', $x['clave'] );
		$this->assertSame( 'assets/img/colab/xeral.png', $x['imaxe'] );
		$this->assertSame( 'agosto', $c::para( '2027-08-05', 'non-existe' )['clave'] );
		// The neutral texts: local shops and the ANPA, no dates, no prices, no shop names.
		$this->assertSame( 'Xeral (comercio local e ANPA)', $c::claves()['xeral'] );
		$vs = $c::textos()['xeral'];
		$this->assertCount( 2, $vs );
		foreach ( $vs as $v ) {
			$this->assertMatchesRegularExpression( '/comercio|establecementos/u', $v[0] . ' ' . $v[1] );
			$this->assertStringContainsString( 'familia', $v[0] . ' ' . $v[1] );
			$this->assertDoesNotMatchRegularExpression( '/\d/', $v[0] . $v[1], 'no dates or prices' );
			foreach ( $c::NOMES_MES as $mes ) {
				$this->assertStringNotContainsString( $mes, mb_strtolower( $v[0] . ' ' . $v[1] ) );
			}
		}
	}

	// ── Email and settings ─────────────────────────────────────────────

	public function test_one_email_per_month(): void {
		$c = 'ANPA_Socios_Colab_Calendario';
		$this->assertTrue( $c::correo_toca( true, '', '2027-04' ), 'first email ever' );
		$this->assertTrue( $c::correo_toca( true, '2027-03', '2027-04' ) );
		$this->assertFalse( $c::correo_toca( true, '2027-04', '2027-04' ), 'already one this month' );
		$this->assertFalse( $c::correo_toca( false, '', '2027-04' ), 'month without email' );
		$this->assertFalse( $c::correo_toca( false, '2027-03', '2027-04' ) );
		$this->assertTrue( $c::correo_toca( true, '2027-04', '2028-04' ), 'same month, another year' );

		$s = $this->src( 'includes/class-anpa-socios-colab-publicacion.php' );
		$this->assertStringContainsString( "if ( self::correo_permitido( \$ref ) && ( \$automatica || ! empty( \$propio['correo'] ) ) ) {", $s, 'by hand only when ticked' );
		$mark = strpos( $s, "update_option( self::OPT_CORREO_MES, (string) wp_date( 'Y-m', \$ref ), false );" );
		$send = strpos( $s, '$resumo          = self::enviar_correos(' );
		$this->assertNotFalse( $mark );
		$this->assertNotFalse( $send );
		$this->assertLessThan( $send, $mark, 'the month is recorded before sending' );
		// The test email goes only to the admin and marks nothing.
		$ini  = strpos( $s, 'public static function handle_proba' );
		$body = substr( $s, $ini, strpos( $s, 'private static function gardia' ) - $ini );
		$this->assertStringContainsString( '$email = self::actor();', $body );
		$this->assertStringContainsString( 'self::enviar_proba( $email,', $body );
		foreach ( array( 'OPT_CORREO_MES', 'sacar_aprobadas', 'enviar_correos', 'destinatarios', 'publicar(' ) as $nunca ) {
			$this->assertStringNotContainsString( $nunca, $body );
		}
		$ini  = strpos( $s, 'private static function enviar_proba' );
		$body = substr( $s, $ini, strpos( $s, 'public static function imaxe_id' ) - $ini );
		// 1.114.0 paso 3: through the plugin's send path (signature and plain-text part).
		$this->assertStringContainsString( 'ANPA_Socios_Email::enviar_simple( $email, $asunto, $html );', $body );
		$this->assertStringNotContainsString( 'Bcc', $body );
		$this->assertStringNotContainsString( 'update_option', $body );
		// The preview is read-only and filtered.
		$this->assertStringContainsString( 'echo wp_kses_post( self::contido_html(', $s );
		$ini  = strpos( $s, 'public static function borrador' );
		$body = substr( $s, $ini, strpos( $s, 'private static function gardar_resultado' ) - $ini );
		$this->assertStringNotContainsString( 'sacar_aprobadas', $body );
		$this->assertStringNotContainsString( 'update_option', $body );
	}

	public function test_mode_defaults_to_off_when_the_option_is_missing(): void {
		global $wp_options;
		$this->assertSame( 'desactivada', ANPA_Socios_Colab_Publicacion::modo() );
		$wp_options['anpa_colab_pub_modo'] = 'mensual';
		$this->assertSame( 'mensual', ANPA_Socios_Colab_Publicacion::modo() );
		$wp_options['anpa_colab_pub_modo'] = 'semanal';
		$this->assertSame( 'semanal', ANPA_Socios_Colab_Publicacion::modo() );
		$wp_options['anpa_colab_pub_modo'] = 'diaria';
		$this->assertSame( 'desactivada', ANPA_Socios_Colab_Publicacion::modo() );
		$this->assertTrue( ANPA_Socios_Colab_Publicacion::auto_tema(), 'seasonal themes on by default' );
		$wp_options['anpa_colab_pub_auto_tema'] = '0';
		$this->assertFalse( ANPA_Socios_Colab_Publicacion::auto_tema() );
		$this->assertSame( '', ANPA_Socios_Colab_Publicacion::correo_mes() );
		$wp_options['anpa_colab_pub_correo_mes'] = '2027-04';
		$this->assertSame( '2027-04', ANPA_Socios_Colab_Publicacion::correo_mes() );
		$wp_options['anpa_colab_pub_correo_mes'] = 'onte';
		$this->assertSame( '', ANPA_Socios_Colab_Publicacion::correo_mes() );
	}

	public function test_legacy_email_option_mapping(): void {
		global $wp_options;
		$meses = ANPA_Socios_Colab_Publicacion::meses();
		$this->assertCount( 12, $meses );
		foreach ( $meses as $n => $f ) {
			$this->assertTrue( $f['pub'], 'every month publishes by default' );
			$this->assertFalse( $f['correo'], 'no legacy option: email off' );
			$this->assertSame( ANPA_Socios_Colab_Calendario::TEMAS_MES[ $n ], $f['tema'] );
		}
		$wp_options['anpa_colab_pub_correo'] = '0';
		$this->assertFalse( ANPA_Socios_Colab_Publicacion::meses()[5]['correo'] );
		$wp_options['anpa_colab_pub_correo'] = '1';
		foreach ( ANPA_Socios_Colab_Publicacion::meses() as $f ) {
			$this->assertTrue( $f['correo'], 'legacy «1»: every month starts ticked' );
		}
		// A saved table wins over the legacy option.
		$wp_options['anpa_colab_pub_meses'] = array(
			3 => array( 'pub' => 0, 'correo' => 0, 'tema' => 'xeral' ),
			4 => array( 'pub' => 1, 'correo' => 1, 'tema' => 'non-existe' ),
		);
		$m = ANPA_Socios_Colab_Publicacion::meses();
		$this->assertSame( array( 'pub' => false, 'correo' => false, 'tema' => 'xeral' ), $m[3] );
		$this->assertSame( array( 'pub' => true, 'correo' => true, 'tema' => 'dia-do-libro' ), $m[4] );
		$this->assertTrue( $m[5]['correo'], 'a month never saved keeps the legacy default' );
		$this->assertSame( array( 1, 2, 4, 5, 6, 7, 8, 9, 10, 11, 12 ), ANPA_Socios_Colab_Calendario::meses_activos( $m ) );
	}

	public function test_text_overrides_are_read_cleanly(): void {
		global $wp_options;
		$wp_options['anpa_colab_pub_textos'] = array(
			'nadal'     => array( 'titulo' => ' Bo Nadal ', 'intro' => '' ),
			'samain'    => array( 'titulo' => '', 'intro' => '' ),
			'non-existe' => array( 'titulo' => 'X' ),
			'xeral'     => 'texto',
		);
		$this->assertSame( array( 'nadal' => array( 'titulo' => 'Bo Nadal', 'intro' => '' ) ), ANPA_Socios_Colab_Publicacion::textos_propios() );
		$this->assertSame( ANPA_Socios_Colab_Calendario::campanas(), ANPA_Socios_Colab_Publicacion::campanas_conf() );
	}

	public function test_new_options_are_wiped_and_not_autoloaded(): void {
		$b = $this->src( 'includes/class-anpa-socios-backup.php' );
		$p = $this->src( 'includes/class-anpa-socios-colab-publicacion.php' );
		foreach ( array( 'modo', 'meses', 'auto_tema', 'campanas', 'textos', 'correo_mes' ) as $k ) {
			$this->assertStringContainsString( "'anpa_colab_pub_" . $k . "',", $b, $k . ' in the wipe list' );
		}
		foreach ( array( 'OPT_MODO', 'OPT_MESES', 'OPT_AUTO_TEMA', 'OPT_CAMPANAS', 'OPT_TEXTOS', 'OPT_CORREO_MES' ) as $c ) {
			$this->assertMatchesRegularExpression( '/update_option\( self::' . $c . ', [^;]+, false \);/', $p, $c . ' autoload false' );
			$this->assertDoesNotMatchRegularExpression( '/update_option\( self::' . $c . ', [^;]+[^e] \);/', $p );
		}
		$this->assertStringContainsString( "add_action( 'admin_post_' . self::ACCION_PREVIA,", $p );
		$this->assertStringContainsString( "add_action( 'admin_post_' . self::ACCION_PROBA,", $p );
	}

	public function test_texts_no_longer_assume_a_weekly_schedule(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$this->assertStringContainsString( "if ( \$ts <= 0 ) {\n\t\t\treturn __( 'A xunta anunciaraa na web cando publique as novidades', 'anpa-socios' );", $s );
		$this->assertStringContainsString( "'Anunciarase na web o %1\$s %2\$s ás %3\$s'", $s );
		$a = $this->src( 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringNotContainsString( 'envío semanal', $a );
		$j = $this->src( 'assets/js/colab-portal.js' );
		$this->assertStringNotContainsString( 'unha vez á semana', $j );
		$this->assertStringNotContainsString( 'resumo semanal', $j );
		$this->assertMatchesRegularExpression( "/'colab_semanal'\s*=>\s*'Ofertas dos colaboradores',/", $this->src( 'includes/lib/class-anpa-socios-correos-masivos.php' ), 'label changed, key kept' );
		// 1.112.0: the module's audit labels live in the module.
		$au = $this->src( 'includes/class-anpa-socios-colab-modulo.php' );
		$this->assertStringContainsString( "'colab_publicacion'              => 'Publicación de ofertas de colaboradores',", $au );
		$this->assertStringNotContainsString( 'publicación semanal', $this->src( 'includes/class-anpa-socios-colab-publicacion.php' ) );
	}
}

