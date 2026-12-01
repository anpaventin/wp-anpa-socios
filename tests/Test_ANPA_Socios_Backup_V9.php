<?php
/**
 * 1.110.0 (phase 0): backup format v9 — the Extraescolares trimester states
 * and transitions log and the collaborators network travel in the .anpabak;
 * older backups still restore and leave the new tables as they are; the full
 * wipe and the uninstall leave no table or option behind.
 *
 * @package ANPA_Socios
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/class-anpa-socios-backup.php';

final class Test_ANPA_Socios_Backup_V9 extends TestCase {

	/** Collaborators tables a backup leaves out on purpose (short-lived or retired). */
	const COLAB_FORA = array( 'sesions', 'codigos', 'carnes' );

	/**
	 * Core tables a backup leaves out (pre-1.110.0 decisions, unchanged here):
	 * sessions and login codes, the audit log, and the retired legacy tables.
	 */
	const CORE_FORA = array(
		'anpa_area_sessions',
		'anpa_area_sessions_empresas',
		'anpa_codigos_verificacion',
		'anpa_audit_log',
		'anpa_actividades_cursos',
		'anpa_grupos_curriculares',
		'anpa_grupos_curriculares_niveis',
		'anpa_actividades_cursos_grupos_curriculares',
	);

	/**
	 * @param  string $name Private static method of ANPA_Socios_Backup.
	 * @param  mixed  ...$args Arguments.
	 * @return mixed
	 */
	private function call( string $name, ...$args ) {
		$m = ( new ReflectionClass( ANPA_Socios_Backup::class ) )->getMethod( $name );

		return $m->invoke( null, ...$args );
	}

	private function src( string $rel ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . '/' . $rel );
	}

	private function fn( string $name, string $rel = 'includes/class-anpa-socios-backup.php' ): string {
		$s = $this->src( $rel );
		$i = strpos( $s, 'function ' . $name . '(' );
		$this->assertNotFalse( $i, $name );
		$j = strpos( $s, "\n\t}\n", (int) $i );
		$this->assertNotFalse( $j, $name );

		return substr( $s, (int) $i, (int) $j - (int) $i );
	}

	/**
	 * Every table name ANPA_Socios_DB::tabela_*() returns, without the prefix.
	 *
	 * @return array<int,string>
	 */
	private function core_tables(): array {
		$out = array();
		foreach ( ( new ReflectionClass( ANPA_Socios_DB::class ) )->getMethods( ReflectionMethod::IS_STATIC ) as $m ) {
			if ( 0 === strpos( $m->getName(), 'tabela_' ) && $m->isPublic() && 0 === $m->getNumberOfRequiredParameters() ) {
				$out[] = substr( (string) $m->invoke( null ), strlen( 'wp_' ) );
			}
		}
		sort( $out );

		return array_values( array_unique( $out ) );
	}

	/**
	 * @return array<int,string> Collaborators table suffixes declared by the module.
	 */
	private function colab_tables(): array {
		preg_match_all( "/return \\\$wpdb->prefix \\. 'anpa_colab_([a-z_]+)'/", $this->src( 'includes/class-anpa-socios-colab-db.php' ), $m );

		return $m[1];
	}

	// ── What a backup carries ─────────────────────────────────────────

	public function test_v9_tables_are_in_the_backup_after_the_v8_ones(): void {
		$this->assertSame( 9, ANPA_Socios_Backup::VERSION );
		$keys = array_keys( $this->call( 'tables' ) );
		$this->assertSame( 'domiciliacions', $keys[ count( $keys ) - count( ANPA_Socios_Backup::TABOAS_V9 ) - 1 ], 'the v9 tables come last' );
		$this->assertSame( ANPA_Socios_Backup::TABOAS_V9, array_slice( $keys, -count( ANPA_Socios_Backup::TABOAS_V9 ) ) );
		$t = $this->call( 'tables' );
		$this->assertSame( 'wp_anpa_curso_trimestres', $t['curso_trimestres'] );
		$this->assertSame( 'wp_anpa_transicions', $t['transicions'] );
		$this->assertSame( 'wp_anpa_colab_comercios', $t['colab_comercios'] );
		$this->assertSame( 'wp_anpa_colab_contactos', $t['colab_contactos'] );
	}

	public function test_every_collaborators_table_is_carried_or_left_out_on_purpose(): void {
		$colab = $this->colab_tables();
		$this->assertCount( 11, $colab );
		$tables = $this->call( 'tables' );
		foreach ( $colab as $s ) {
			if ( in_array( $s, self::COLAB_FORA, true ) ) {
				$this->assertArrayNotHasKey( 'colab_' . $s, $tables, $s . ' is short-lived: never restored' );
				continue;
			}
			$this->assertArrayHasKey( 'colab_' . $s, $tables, $s . ' must travel in the backup' );
		}
		$this->assertStringContainsString( '(anpa_colab_sesions, anpa_colab_codigos)', $this->src( 'includes/class-anpa-socios-backup.php' ), 'the exclusions are documented' );
	}

	public function test_every_core_table_is_carried_or_left_out_on_purpose(): void {
		$carried = array_values( $this->call( 'tables' ) );
		foreach ( $this->core_tables() as $t ) {
			if ( in_array( $t, self::CORE_FORA, true ) ) {
				continue;
			}
			$this->assertContains( 'wp_' . $t, $carried, $t . ' is a domain table: the backup must carry it' );
		}
	}

	public function test_a_never_created_collaborators_table_goes_empty_and_reads_fail_closed(): void {
		$b = $this->fn( 'build' );
		$this->assertStringContainsString( "in_array( \$key, self::TABOAS_V9, true ) && ! self::table_exists( \$table )", $b );
		$this->assertStringContainsString( "\$dump[ \$key ] = array();", $b );
		$this->assertStringContainsString( "'anpa_bak_read_failed'", $b );
		$this->assertStringNotContainsString( 'ANPA_Socios_Colab_DB::', $this->fn( 'tables_v9' ), 'building a backup never needs the module classes' );
	}

	// ── Restore: old and new backups ──────────────────────────────────

	public function test_an_old_backup_leaves_the_v9_tables_as_they_are(): void {
		$tables = $this->call( 'tables' );
		$v8     = array( 'socios' => array(), 'matriculas' => array() );
		$sempre = static function (): bool {
			return true;
		};
		$out = $this->call( 'tables_to_restore', $tables, $v8, $sempre );
		foreach ( ANPA_Socios_Backup::TABOAS_V9 as $k ) {
			$this->assertArrayNotHasKey( $k, $out, $k . ' untouched by a v1–v8 backup' );
		}
		$this->assertArrayHasKey( 'socios', $out );
		$this->assertArrayHasKey( 'fillos', $out, 'a v1–v8 table is emptied even when the backup omits it (as before)' );
	}

	public function test_a_v9_backup_restores_the_tables_it_carries_when_they_exist(): void {
		$tables = $this->call( 'tables' );
		$dump   = array_fill_keys( array_keys( $tables ), array() );
		$out    = $this->call( 'tables_to_restore', $tables, $dump, static function (): bool {
			return true;
		} );
		$this->assertSame( array_keys( $tables ), array_keys( $out ) );

		// The module was never turned on here and the backup has no rows for it: skipped, no error.
		$sen_colab = $this->call( 'tables_to_restore', $tables, $dump, static function ( string $t ): bool {
			return false === strpos( $t, 'anpa_colab_' );
		} );
		$this->assertArrayHasKey( 'curso_trimestres', $sen_colab );
		$this->assertArrayNotHasKey( 'colab_comercios', $sen_colab );
	}

	public function test_rows_for_the_module_are_detected(): void {
		$this->assertFalse( $this->call( 'dump_has_colab_rows', array( 'socios' => array( array( 'id' => 1 ) ) ) ) );
		$this->assertFalse( $this->call( 'dump_has_colab_rows', array( 'colab_comercios' => array() ) ) );
		$this->assertTrue( $this->call( 'dump_has_colab_rows', array( 'colab_acordos' => array( array( 'id' => 1 ) ) ) ) );
		$this->assertFalse( $this->call( 'dump_has_colab_rows', array( 'curso_trimestres' => array( array( 'id' => 1 ) ) ) ), 'not a module table' );
	}

	public function test_module_schema_is_prepared_before_anything_is_deleted(): void {
		$r = $this->fn( 'restore' );
		$prep  = strpos( $r, 'self::prepare_colab_schema( $dump )' );
		$start = strpos( $r, "query( 'START TRANSACTION' )" );
		$this->assertIsInt( $prep );
		$this->assertIsInt( $start );
		$this->assertLessThan( $start, $prep, 'dbDelta commits: it must run before the transaction' );
		$this->assertStringContainsString( "'anpa_bak_colab_schema'", $r );
		$this->assertStringContainsString( 'self::tables_to_restore(', $r );
		$this->assertLessThan( strpos( $r, 'ANPA_Socios_Colab_Service::limpar_cache()' ), strpos( $r, "query( 'COMMIT' )" ), 'the public cache is dropped after the commit' );

		$p = $this->fn( 'prepare_colab_schema' );
		$this->assertStringContainsString( 'delete_option( ANPA_Socios_Colab_DB::VERSION_OPTION )', $p, 'a stale marker never skips missing tables' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_DB::instalar();', $p );
		$this->assertStringNotContainsString( 'activo()', $p, 'the tables are prepared with the module on or off' );
	}

	public function test_malformed_new_tables_are_rejected_before_destructive_work(): void {
		$this->assertSame( 'invalid_table_shape', $this->call( 'validate_restore_dump_shape', array( 'colab_comercios' => 'x' ) ) );
		$this->assertSame( 'invalid_table_shape', $this->call( 'validate_restore_dump_shape', array( 'transicions' => 3 ) ) );
		$this->assertNull( $this->call( 'validate_restore_dump_shape', array( 'colab_comercios' => array(), 'curso_trimestres' => array() ) ) );
	}

	public function test_a_backup_newer_than_the_plugin_is_refused_before_any_change(): void {
		$r = $this->fn( 'restore' );
		$this->assertStringContainsString( '$backup_version > self::VERSION', $r );
		$this->assertLessThan( strpos( $r, "query( 'START TRANSACTION' )" ), strpos( $r, "'anpa_bak_version'" ) );
	}

	// ── Module settings ───────────────────────────────────────────────

	public function test_module_settings_travel_cleaned_in_v9_only(): void {
		$in = array(
			'menu_name' => 'ANPA',
			'colab'     => array(
				'anpa_colab_activo'           => '1',
				'anpa_colab_horas_aprobacion' => '9999',
				'anpa_colab_caixa_horas'      => '0',
				'anpa_colab_consultas_meses'  => '24',
				'anpa_colab_adhesion_aberta'  => 'si',
				'anpa_colab_msg_rexeitamento' => ' <b>Grazas</b> ',
				'anpa_colab_curso_correo'     => '1',
				'anpa_colab_curso_avisado'    => '2026/2027',
				'anpa_colab_logo_carne'       => '55',
				'anpa_socios_db_version'      => '9.9.9',
			),
		);
		$out = $this->call( 'normalize_restore_options', $in, 9 );
		$this->assertSame( 'ANPA', $out['menu_name'] );
		$this->assertSame(
			array(
				'anpa_colab_activo'           => '1',
				'anpa_colab_horas_aprobacion' => '720',
				'anpa_colab_caixa_horas'      => '1',
				'anpa_colab_consultas_meses'  => '24',
				'anpa_colab_adhesion_aberta'  => '0',
				'anpa_colab_msg_rexeitamento' => 'Grazas',
				'anpa_colab_curso_correo'     => '1',
				'anpa_colab_curso_avisado'    => '2026/2027',
			),
			$out['colab'],
			'only the known settings, cleaned; the logo and anything else are dropped'
		);

		$this->assertNull( $this->call( 'normalize_restore_options', $in, 8 )['colab'], 'a v8 backup leaves the module settings alone' );
		$this->assertSame( array(), $this->call( 'normalize_restore_options', array(), 9 )['colab'], 'a v9 backup with none: every setting back to its default' );
	}

	public function test_bad_setting_values_are_dropped(): void {
		$this->assertNull( $this->call( 'normalize_colab_option', 'anpa_colab_horas_aprobacion', '-3' ) );
		$this->assertNull( $this->call( 'normalize_colab_option', 'anpa_colab_horas_aprobacion', array( 1 ) ) );
		$this->assertNull( $this->call( 'normalize_colab_option', 'anpa_colab_curso_avisado', '2026-2027' ) );
		$this->assertNull( $this->call( 'normalize_colab_option', 'anpa_colab_msg_rexeitamento', '  ' ) );
		$this->assertNull( $this->call( 'normalize_colab_option', 'anpa_colab_pub_modo', 'semanal' ), 'publication settings are not carried' );
		$this->assertSame( 600, mb_strlen( (string) $this->call( 'normalize_colab_option', 'anpa_colab_msg_rexeitamento', str_repeat( 'á', 900 ) ) ) );
		$this->assertSame( '0', $this->call( 'normalize_colab_option', 'anpa_colab_activo', '' ) );
	}

	public function test_settings_are_written_inside_the_transaction(): void {
		$w = $this->fn( 'write_option' );
		$this->assertStringContainsString( 'DELETE FROM {$wpdb->options} WHERE option_name = %s', $w );
		$this->assertStringContainsString( 'ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)', $w );
		$this->assertStringNotContainsString( 'update_option(', $w, 'plain SQL, so a rollback undoes it' );
		$r = $this->fn( 'restore_options' );
		$this->assertStringContainsString( "isset( \$options['colab'] ) && is_array( \$options['colab'] )", $r );
		$this->assertStringContainsString( "'colab'     => \$colab,", $this->fn( 'backup_options' ) );
		$this->assertStringNotContainsString( 'anpa_colab_pub_', implode( ',', ANPA_Socios_Backup::OPCIONS_COLAB ) );
	}

	// ── Review of dc13537: nothing is sent, announced or shown by mistake ─

	public function test_a_restore_never_sends_the_course_email_again(): void {
		$r = $this->fn( 'restore' );
		$this->assertLessThan( strpos( $r, 'self::marcar_curso_avisado();' ), strpos( $r, "query( 'COMMIT' )" ), 'after the data is back' );
		$this->assertStringContainsString( "if ( \$backup_version >= 9 ) {
			self::marcar_curso_avisado();", $r, 'only a v9 backup touches the module' );
		$m = $this->fn( 'marcar_curso_avisado' );
		$this->assertStringContainsString( 'ANPA_Socios_Colab_Curso::curso_notificado()', $m );
		$this->assertStringContainsString( "'' === \$curso || ANPA_Socios_Colab_Curso::avisado() === \$curso", $m );
		$this->assertStringContainsString( 'update_option( ANPA_Socios_Colab_Curso::OPTION_AVISADO, $curso, false );', $m );
		$this->assertStringContainsString( "SET curso_avisado = %s WHERE curso_avisado <> %s", $m, 'every shop counts as written to' );
	}

	public function test_a_v9_restore_turns_the_publication_off(): void {
		$this->assertSame( array( 'anpa_colab_pub_modo' => 'desactivada', 'anpa_colab_pub_feito' => null ), ANPA_Socios_Backup::OPCIONS_DIFUSION_RESET );
		$r = $this->fn( 'restore_options' );
		$this->assertStringContainsString( 'foreach ( self::OPCIONS_DIFUSION_RESET as $key => $value ) {', $r );
		$this->assertLessThan( strpos( $r, 'OPCIONS_DIFUSION_RESET' ), strpos( $r, "isset( \$options['colab'] ) && is_array( \$options['colab'] )" ), 'only for v9 (older backups leave it as it is)' );
		$this->assertStringContainsString( "const MODO_DEFECTO = 'desactivada';", $this->src( 'includes/class-anpa-socios-colab-publicacion.php' ), 'the same value the module uses for «off»' );
	}

	public function test_image_ids_of_another_site_are_dropped(): void {
		// No wp_attachment_is_image() here: nothing can be checked, so no image is kept.
		$this->assertSame( array( 'id' => 1, 'logo_id' => 0 ), $this->call( 'limpar_imaxes_colab', 'colab_comercios', array( 'id' => 1, 'logo_id' => 55 ) ) );
		$this->assertSame( array( 'id' => 2, 'imaxe_id' => 0 ), $this->call( 'limpar_imaxes_colab', 'colab_ofertas', array( 'id' => 2, 'imaxe_id' => '9' ) ) );
		$this->assertSame( array( 'id' => 3, 'logo_id' => 0 ), $this->call( 'limpar_imaxes_colab', 'colab_comercios', array( 'id' => 3, 'logo_id' => 0 ) ) );
		$this->assertSame( array( 'id' => 4, 'logo_id' => 7 ), $this->call( 'limpar_imaxes_colab', 'socios', array( 'id' => 4, 'logo_id' => 7 ) ), 'other tables untouched' );
		$f = $this->fn( 'limpar_imaxes_colab' );
		$this->assertStringContainsString( '! wp_attachment_is_image( $id )', $f );
		$this->assertStringContainsString( '$row = self::limpar_imaxes_colab( $key, $row );', $this->fn( 'restore' ) );
	}

	// ── The signed paper agreements ───────────────────────────────────

	public function test_agreement_files_are_not_carried_and_the_screen_says_so(): void {
		$b = $this->src( 'includes/class-anpa-socios-backup.php' );
		$this->assertStringNotContainsString( 'dir_acordos', $b, 'the backup carries the rows, never the files' );
		$c = $this->fn( 'celda_acordo', 'includes/class-anpa-socios-colab-captacion-admin.php' );
		$this->assertStringContainsString( 'null !== ANPA_Socios_Colab_Captacion::documento_acordo( $comercio )', $c, 'the link only when the file is there' );
		$this->assertStringContainsString( 'O documento asinado non está neste servidor', $c );
		$this->assertSame( 2, substr_count( $c, "__( 'Subir o documento asinado', 'anpa-socios' )" ), 'and it can be uploaded again' );
	}

	// ── Wipe and uninstall ────────────────────────────────────────────

	public function test_wipe_names_every_table_the_plugin_creates(): void {
		$w = $this->fn( 'wipe' );
		foreach ( $this->core_tables() as $t ) {
			$this->assertStringContainsString( "'" . substr( $t, strlen( 'anpa_' ) ) . "'", $w, $t . ' in the wipe list' );
		}
		foreach ( $this->colab_tables() as $s ) {
			$this->assertStringContainsString( "'" . $s . "'", $w, 'colab ' . $s . ' in the wipe list' );
		}
		$this->assertStringContainsString( "'curso_trimestres', 'transicions',", $w );
		$this->assertStringContainsString( "'niveis_curso'", $w );
	}

	public function test_wipe_sweeps_every_remaining_table_option_and_transient(): void {
		$this->assertStringContainsString( 'return self::wipe_rest() ? true : $wipe_failed();', $this->fn( 'wipe' ) );
		$r = $this->fn( 'wipe_rest' );
		$this->assertStringContainsString( "\$wpdb->esc_like( \$wpdb->prefix . 'anpa_' ) . '%'", $r );
		$this->assertStringContainsString( 'DROP TABLE IF EXISTS', $r );
		$this->assertStringContainsString( "\$wpdb->esc_like( 'anpa_' ) . '%'", $r );
		$this->assertStringContainsString( "\$wpdb->esc_like( '_transient_anpa_' ) . '%'", $r );
		$this->assertStringContainsString( "\$wpdb->esc_like( '_transient_timeout_anpa_' ) . '%'", $r );
		$this->assertStringContainsString( 'delete_option( $name );', $r );
		$this->assertStringContainsString( "query( 'SET FOREIGN_KEY_CHECKS=1' )", $r );
	}

	public function test_uninstall_covers_the_same_ground(): void {
		$u = $this->src( 'uninstall.php' );
		$this->assertStringContainsString( "\$wpdb->esc_like( \$wpdb->prefix . 'anpa_' ) . '%'", $u, 'every table, curso_trimestres and transicions included' );
		$this->assertStringContainsString( "\$wpdb->esc_like( 'anpa_' ) . '%'", $u );
		$this->assertStringContainsString( "\$wpdb->esc_like( '_transient_anpa_' ) . '%'", $u );
		$this->assertStringContainsString( "'/anpa-socios-privado'", $u );
		// Every option name the plugin uses starts with anpa_ (so both sweeps reach it).
		preg_match_all( "/const [A-Z_]+\s*=\s*'(anpa[a-z0-9_]*)'/", $this->src( 'includes/class-anpa-socios-colab-db.php' ) . $this->src( 'includes/class-anpa-socios-colab-curso.php' ) . $this->src( 'includes/class-anpa-socios-colab-captacion.php' ), $m );
		foreach ( $m[1] as $opt ) {
			$this->assertStringStartsWith( 'anpa_', $opt );
		}
	}
}
