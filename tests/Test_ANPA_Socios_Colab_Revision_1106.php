<?php
/**
 * 1.106.0: what the security review of the collaborators module asked for.
 * Source-level checks, like the rest of the module's tests (the suite has no
 * database).
 *
 * @package ANPA_Socios
 */

use PHPUnit\Framework\TestCase;

final class Test_ANPA_Socios_Colab_Revision_1106 extends TestCase {

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function tramo( string $s, string $dende, string $ata = "\n\t}\n" ): string {
		$i = strpos( $s, $dende );
		$this->assertNotFalse( $i, "missing: $dende" );
		$j = strpos( $s, $ata, (int) $i );

		return substr( $s, (int) $i, false === $j ? null : $j - (int) $i );
	}

	/**
	 * A family deleted for good is forgotten by the module: log and uses
	 * anonymous, card row gone, and nothing created inside the caller's
	 * transaction.
	 */
	public function test_deleted_family_is_forgotten_by_the_module(): void {
		$svc = $this->tramo( $this->src( 'includes/class-anpa-socios-colab-service.php' ), 'public static function esquecer_familia' );
		$this->assertStringContainsString( 'self::anonimizar_consultas( $familia_id );', $svc );
		$this->assertStringContainsString( "ANPA_Socios_Colab_DB::usos() . ' SET familia_id = 0 WHERE familia_id = %d'", $svc );
		$this->assertStringContainsString( "'DELETE FROM ' . ANPA_Socios_Colab_DB::familias() . ' WHERE familia_id = %d'", $svc );
		$this->assertStringNotContainsString( 'instalar', $svc, 'no schema change from here' );
		$this->assertStringNotContainsString( 'asegurar', $svc, 'no schema change from here' );

		// 1.112.0: the core fires anpa_socios_antes_eliminar_familia and the module
		// (always hooked, on or off) forgets the family, only on a current schema.
		$del = $this->tramo( $this->src( 'includes/class-anpa-socios-admin-eliminar-handler.php' ), 'public static function delete_family_context' );
		$this->assertStringContainsString( "do_action( 'anpa_socios_antes_eliminar_familia', (int) \$context['familia_id'] );", $del );
		$this->assertStringNotContainsString( 'ANPA_Socios_Colab_', $del, 'the core names no module class' );
		$this->assertLessThan(
			strpos( $del, 'return self::delete_by_ids( ANPA_Socios_DB::tabela_socios()' ),
			strpos( $del, 'anpa_socios_antes_eliminar_familia' ),
			'before the members are deleted, inside the same transaction'
		);
		$mod = $this->tramo( $this->src( 'includes/class-anpa-socios-colab-modulo.php' ), 'public static function esquecer_familia' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::DB_VERSION !== (string) get_option( ANPA_Socios_Colab_DB::VERSION_OPTION', $mod, 'only on a current schema' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::esquecer_familia( (int) $familia_id );', $mod );
		$this->assertStringNotContainsString( 'activo()', $mod, 'runs with the module off too' );
	}

	/**
	 * Renewing uses: only offers with a limit, and a use of that same second
	 * belongs to the period that ended.
	 */
	public function test_renewing_uses_is_strict_and_only_for_limited_offers(): void {
		$s   = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$ren = $this->tramo( $s, 'public static function renovar_usos' );
		$this->assertStringContainsString( 'WHERE id = %d AND usos_familia > 0', $ren );
		$this->assertStringContainsString( 'if ( 1 !== (int) $n ) {', $ren );
		$this->assertSame( 0, substr_count( $s, 'creado_ts >= o.usos_dende_ts' ) );
		$this->assertSame( 0, substr_count( $s, 'creado_ts >= y.usos_dende_ts' ) );
		$this->assertSame( 0, substr_count( $s, 'creado_ts >= GREATEST(' ) );
		// 1.106.0: the same strict «>», now after the later of the renewal and
		// (for a per-day offer) the start of today, in the three counting places.
		$this->assertSame( 2, substr_count( $s, "x.creado_ts > GREATEST( o.usos_dende_ts, IF( o.usos_periodo = 'dia', %d, 0 ) )" ) );
		$this->assertSame( 1, substr_count( $s, "x.creado_ts > GREATEST( y.usos_dende_ts, IF( y.usos_periodo = 'dia', %d, 0 ) )" ) );
		$this->assertSame( 3, substr_count( $s, 'x.creado_ts > GREATEST(' ), 'no other counting place' );
	}

	/**
	 * The cached public list is refreshed once per local day, because offers
	 * are in force by their dates.
	 */
	public function test_public_list_cache_is_cleared_once_a_day(): void {
		$s = $this->src( 'includes/class-anpa-socios-colab-service.php' );
		$d = $this->tramo( $s, 'public static function limpar_cache_diaria' );
		$this->assertStringContainsString( "current_time( 'Y-m-d' )", $d );
		$this->assertStringContainsString( 'update_option( self::OPTION_CACHE_DIA, $hoxe, false );', $d );
		$this->assertStringContainsString( 'self::limpar_cache();', $d );
		$this->assertStringContainsString( 'self::limpar_cache_diaria();', $this->tramo( $s, 'public static function aprobar_vencidas' ) );
		$this->assertStringContainsString( "'anpa_colab_cache_dia'", $this->src( 'includes/class-anpa-socios-backup.php' ), 'the wipe removes the option too' );
	}

	/**
	 * The schema version is recorded only when the new columns and the new
	 * table exist.
	 */
	public function test_schema_version_is_recorded_only_when_the_schema_is_there(): void {
		$db = $this->tramo( $this->src( 'includes/class-anpa-socios-colab-db.php' ), 'public static function instalar' );
		$this->assertStringContainsString( "LIKE 'usos_dende_ts'", $db );
		$this->assertStringContainsString( "LIKE 'usos_periodo'", $db );
		$this->assertStringContainsString( 'null === $col_periodo', $db );
		$this->assertStringContainsString( "LIKE 'categoria'", $db );
		$this->assertStringContainsString( "'SHOW TABLES LIKE %s'", $db );
		$this->assertLessThan(
			strpos( $db, 'update_option( self::VERSION_OPTION, self::DB_VERSION, false );' ),
			strpos( $db, "LIKE 'usos_dende_ts'" ),
			'checked before the version is written'
		);
	}

	/**
	 * The log filter never puts a family email in a URL, and the public check
	 * does the same work for an unknown code.
	 */
	public function test_email_filter_goes_by_post_and_public_check_is_uniform(): void {
		$a = $this->src( 'includes/class-anpa-socios-colab-admin.php' );
		$this->assertStringContainsString( '<input type="hidden" name="action" value="anpa_colab_consultas_filtrar">', $a );
		$this->assertStringNotContainsString( '<form method="get"', $this->tramo( $a, 'private static function render_consultas' ) );
		$f = $this->tramo( $a, 'public static function handle_consultas_filtrar' );
		$this->assertStringContainsString( "self::gardar( 'anpa_colab_consultas_filtrar' );", $f );
		$this->assertStringContainsString( "\$args['familia'] = self::familia_por_email( sanitize_email( \$familia ) );", $f, 'the URL carries the family number' );
		$this->assertStringContainsString( 'wp_safe_redirect(', $f );

		$r = $this->src( 'includes/class-anpa-socios-colab-rest.php' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Service::familia_de_alta( max( 1, $familia ) )', $this->tramo( $r, 'private static function familia_valida' ) );
		$this->assertStringNotContainsString( 'md5( self::ip() )', $r, 'limits are keyed by a keyed digest, not md5 of the address' );
		$k = $this->tramo( $r, 'public static function chave_ip' );
		// 1.128.0: one grouping for the whole plugin (ANPA_Socios_Ip): IPv6 per /64, keyed digest.
		$this->assertStringContainsString( 'return ANPA_Socios_Ip::chave( $ip );', $k, 'IPv6 is limited per /64, by the shared helper' );
		$ip = (string) file_get_contents( dirname( __DIR__ ) . '/includes/lib/class-anpa-socios-ip.php' );
		$this->assertStringContainsString( "bin2hex( substr( \$bin, 0, 8 ) ) . '/64'", $ip );
		$this->assertStringContainsString( "wp_salt( 'nonce' )", $ip );
	}
}
