<?php
/**
 * Backup / restore / wipe for the ANPA plugin data (fase12 PR-12o).
 *
 * Backup container (.anpabak): a JSON dump of the domain tables, with banking
 * data DECRYPTED to plaintext (requires the banking passphrase), then the
 * whole payload is symmetrically encrypted under the SAME banking passphrase
 * (Argon2id + secretbox via ANPA_Socios_Crypto::wrap_secret).
 *
 * The backup EXCLUDES: the banking encryption keys — those are (re)created at
 * init/restore.
 *
 * 1.110.0 (v9): it also carries the trimester states and the transitions log
 * of Extraescolares and the collaborators network (shops, offers, uses,
 * family cards, card checks, agreement versions, applications, contacts),
 * with the module's own settings. Left out on purpose, because they only live
 * minutes or hours and a restore must not bring them back: the shop sessions
 * and login codes (anpa_colab_sesions, anpa_colab_codigos) and the 1.104.0
 * card codes (anpa_colab_carnes, no longer used). The signed paper agreements
 * are FILES under <uploads>/anpa-socios-privado/acordos and are not carried
 * (each may weigh 5 MB, more than a restore upload allows in total); the rows
 * keep who signed, the day and the version, and the «Acordo» column says when
 * the file is not on the server.
 *
 * Restore: decrypts with the banking passphrase, wipes the domain tables,
 * inserts the backup rows preserving ids (for FK integrity), and RE-SEALS
 * banking data with the CURRENT public key.
 *
 * @since  1.22.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ANPA_Socios_Backup {

	const MAGIC   = 'ANPABAK1';
	// v7 (fase31): adds the wp_anpa_niveis_curso per-course comedor pivot.
	// v8 (fase31): niveis loses its legacy comedor columns (moved to the pivot).
	// v9 (1.110.0): trimester states, transitions log and the collaborators
	// network (tables + module settings). A plugin that only knows v8 (1.109.x
	// and older) refuses a v9 backup before changing anything.
	const VERSION = 9;

	/**
	 * 1.110.0: tables added in v9. A backup that does not carry one of them
	 * (any v1–v8 backup) leaves that table exactly as it is on restore; a v9
	 * backup empties it and inserts its rows.
	 */
	const TABOAS_V9 = array(
		'curso_trimestres',
		'transicions',
		'colab_comercios',
		'colab_ofertas',
		'colab_usos',
		'colab_familias',
		'colab_consultas',
		'colab_acordos',
		'colab_solicitudes',
		'colab_contactos',
	);

	/**
	 * 1.110.0: settings of the collaborators module carried by a v9 backup.
	 * Not carried: the card logo and the publication settings (they point to
	 * media, categories and authors of the source site). A v9 restore turns the
	 * publication off (OPCIONS_DIFUSION_RESET) until it is configured again.
	 */
	const OPCIONS_COLAB = array(
		'anpa_colab_activo',
		'anpa_colab_horas_aprobacion',
		'anpa_colab_caixa_horas',
		'anpa_colab_consultas_meses',
		'anpa_colab_adhesion_aberta',
		'anpa_colab_msg_rexeitamento',
		'anpa_colab_curso_correo',
		'anpa_colab_curso_avisado',
		// 1.118.0: the edited texts of the printable materials (an array, carried as JSON).
		'anpa_colab_materiais_textos',
		// 1.124.0: the palette of the materials (an array carried as JSON; the images are media of this site and are not).
		'anpa_colab_materiais_aspecto',
		// 1.118.0: the text with {{variables}} of the agreement in force (a JSON string).
		'anpa_colab_acordo_modelo',
	);

	/** 1.118.0: the only array among OPCIONS_COLAB, and the most texts it may carry. */
	const OPCION_TEXTOS_MATERIAIS     = 'anpa_colab_materiais_textos';
	const OPCION_TEXTOS_MATERIAIS_MAX = 64;

	/** 1.124.0: the other array among OPCIONS_COLAB (palette of the materials). */
	const OPCION_ASPECTO_MATERIAIS = 'anpa_colab_materiais_aspecto';

	/**
	 * 1.110.0: what a v9 restore writes to the publication settings: off, and
	 * the «last batch» marker cleared (null = deleted).
	 *
	 * @var array<string,string|null>
	 */
	const OPCIONS_DIFUSION_RESET = array(
		'anpa_colab_pub_modo'  => 'desactivada',
		'anpa_colab_pub_feito' => null,
	);

	/** 1.110.0: longest text of a restored module setting (the rejection message, 600). */
	const OPCION_TEXTO_MAX = 600;

	/**
	 * Domain tables included in a backup, in FK-safe insert order.
	 * `domiciliacions` is handled specially (banking decrypt/re-encrypt).
	 *
	 * @return array<string,string> map key => full table name
	 */
	private static function tables(): array {
		return array(
			'socios'             => ANPA_Socios_DB::tabela_socios(),
			'fillos'             => ANPA_Socios_DB::tabela_fillos(),
			'fillos_cursos'      => ANPA_Socios_DB::tabela_fillos_cursos(),
			'empresas'           => ANPA_Socios_DB::tabela_empresas(),
			'actividades'        => ANPA_Socios_DB::tabela_actividades(),

			'cursos'             => ANPA_Socios_DB::tabela_cursos(),
			'horarios_comedor'   => ANPA_Socios_DB::tabela_horarios_comedor(),
			'niveis'             => ANPA_Socios_DB::tabela_niveis(),
			'aulas'              => ANPA_Socios_DB::tabela_aulas(),
			'niveis_curso'       => ANPA_Socios_DB::tabela_niveis_curso(),
			'grupos'             => ANPA_Socios_DB::tabela_grupos(),
			'grupos_niveis'      => ANPA_Socios_DB::tabela_grupos_niveis(),
			'matriculas'         => ANPA_Socios_DB::tabela_matriculas(),
			'domiciliacions'     => ANPA_Socios_DB::tabela_domiciliacions(),
		) + self::tables_v9();
	}

	/**
	 * 1.110.0: the v9 tables, after the v8 ones. The collaborators tables are
	 * named here directly (not through ANPA_Socios_Colab_DB) so building a
	 * backup never depends on the module's classes.
	 *
	 * @return array<string,string> map key => full table name
	 */
	private static function tables_v9(): array {
		global $wpdb;
		$out = array(
			'curso_trimestres' => ANPA_Socios_DB::tabela_curso_trimestres(),
			'transicions'      => ANPA_Socios_DB::tabela_transicions(),
		);
		foreach ( self::TABOAS_V9 as $key ) {
			if ( 0 === strpos( $key, 'colab_' ) ) {
				$out[ $key ] = $wpdb->prefix . 'anpa_' . $key;
			}
		}

		return $out;
	}

	/**
	 * 1.110.0: whether a table exists (the collaborators tables are created
	 * only once the module has been turned on).
	 *
	 * @param  string $table Full table name.
	 * @return bool
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema probe.
		return $table === (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * 1.110.0: whether a backup carries rows for a collaborators table.
	 *
	 * @param  array<string,mixed> $dump Decrypted backup table map.
	 * @return bool
	 */
	private static function dump_has_colab_rows( array $dump ): bool {
		foreach ( self::TABOAS_V9 as $key ) {
			if ( 0 === strpos( $key, 'colab_' ) && ! empty( $dump[ $key ] ) && is_array( $dump[ $key ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * 1.110.0: the tables a restore empties and refills. A v1–v8 table always;
	 * a v9 table only when the backup carries it AND it exists here (one that
	 * is missing with no rows to insert is skipped; one with rows was created
	 * beforehand by prepare_colab_schema()).
	 *
	 * @param  array<string,string> $tables Key => table name.
	 * @param  array<string,mixed>  $dump   Decrypted backup table map.
	 * @param  callable             $exists fn( string $table ): bool.
	 * @return array<string,string>
	 */
	private static function tables_to_restore( array $tables, array $dump, callable $exists ): array {
		$out = array();
		foreach ( $tables as $key => $table ) {
			if ( in_array( $key, self::TABOAS_V9, true ) && ( ! array_key_exists( $key, $dump ) || ! $exists( $table ) ) ) {
				continue;
			}
			$out[ $key ] = $table;
		}

		return $out;
	}

	/**
	 * 1.110.0: before the destructive part of a restore, makes sure the
	 * collaborators tables exist at the current schema when the backup has
	 * rows for them (dbDelta commits, so it cannot run inside the restore
	 * transaction). Works with the module on or off.
	 *
	 * @param  array<string,mixed> $dump Decrypted backup table map.
	 * @return bool False when the schema could not be prepared.
	 */
	private static function prepare_colab_schema( array $dump ): bool {
		if ( ! self::dump_has_colab_rows( $dump ) ) {
			return true;
		}
		if ( ! class_exists( 'ANPA_Socios_Colab_DB' ) ) {
			return false;
		}
		$colab = array_filter(
			self::tables_v9(),
			static function ( $key ) {
				return 0 === strpos( (string) $key, 'colab_' );
			},
			ARRAY_FILTER_USE_KEY
		);
		foreach ( $colab as $table ) {
			if ( ! self::table_exists( $table ) ) {
				// A version marker left behind would make instalar() skip the tables.
				delete_option( ANPA_Socios_Colab_DB::VERSION_OPTION );
				break;
			}
		}
		ANPA_Socios_Colab_DB::instalar();
		if ( ANPA_Socios_Colab_DB::DB_VERSION !== (string) get_option( ANPA_Socios_Colab_DB::VERSION_OPTION, '' ) ) {
			return false;
		}
		foreach ( $colab as $table ) {
			if ( ! self::table_exists( $table ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Non-secret settings transported with the domain backup.
	 *
	 * @return array<string,string>
	 */
	private static function backup_options(): array {
		$colab = array();
		foreach ( self::OPCIONS_COLAB as $key ) {
			$value = get_option( $key, null );
			// 1.118.0: an array setting (the texts of the materials) travels as JSON.
			if ( is_array( $value ) ) {
				$value = array() !== $value ? (string) wp_json_encode( $value ) : null;
			}
			if ( null !== $value && false !== $value && is_scalar( $value ) ) {
				$colab[ $key ] = (string) $value;
			}
		}

		return array(
			'menu_name' => (string) get_option( ANPA_Socios_Config::OPTION_MENU_NAME, '' ),
			// 1.110.0 (v9): the collaborators module settings that are set.
			'colab'     => $colab,
		);
	}

	/**
	 * 1.110.0: cleans one collaborators setting from a backup; null leaves it
	 * out (the module then uses its default).
	 *
	 * @param  string $key   Option name (one of OPCIONS_COLAB).
	 * @param  mixed  $value Value from the payload.
	 * @return string|null
	 */
	private static function normalize_colab_option( string $key, $value ): ?string {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		switch ( $key ) {
			case 'anpa_colab_activo':
			case 'anpa_colab_adhesion_aberta':
			case 'anpa_colab_curso_correo':
				return '1' === $value ? '1' : '0';
			case 'anpa_colab_horas_aprobacion':
				return 1 === preg_match( '/^\d{1,4}$/', $value ) ? (string) min( 720, (int) $value ) : null;
			case 'anpa_colab_caixa_horas':
				return 1 === preg_match( '/^\d{1,4}$/', $value ) ? (string) max( 1, min( 720, (int) $value ) ) : null;
			case 'anpa_colab_consultas_meses':
				return 1 === preg_match( '/^\d{1,4}$/', $value ) ? (string) min( 120, (int) $value ) : null;
			case 'anpa_colab_curso_avisado':
				return 1 === preg_match( '#^\d{4}/\d{4}$#', $value ) ? $value : null;
			case 'anpa_colab_msg_rexeitamento':
				// Plain text; ANPA_Socios_Colab::parrafo() cleans it again when it is read.
				$value = trim( strip_tags( $value ) );
				$value = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::OPCION_TEXTO_MAX ) : substr( $value, 0, self::OPCION_TEXTO_MAX );
				return '' !== $value ? $value : null;
			case self::OPCION_TEXTOS_MATERIAIS:
				// JSON of key => plain text; the module checks every key and
				// length again against its catalogue when it reads them.
				$in  = json_decode( $value, true );
				$out = array();
				foreach ( is_array( $in ) ? $in : array() as $k => $t ) {
					if ( count( $out ) >= self::OPCION_TEXTOS_MATERIAIS_MAX ) {
						break;
					}
					if ( ! is_string( $k ) || 1 !== preg_match( '/^[a-z0-9_]{1,40}$/', $k ) || ! is_scalar( $t ) ) {
						continue;
					}
					$t = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( (string) $t ) ) );
					$t = function_exists( 'mb_substr' ) ? mb_substr( $t, 0, self::OPCION_TEXTO_MAX ) : substr( $t, 0, self::OPCION_TEXTO_MAX );
					if ( '' !== $t ) {
						$out[ $k ] = $t;
					}
				}
				return array() !== $out ? (string) wp_json_encode( $out ) : null;
			case self::OPCION_ASPECTO_MATERIAIS:
				// JSON {"paleta": key}; the module checks the key against its palettes when it reads it.
				$in = json_decode( $value, true );
				$k  = is_array( $in ) ? ( $in['paleta'] ?? null ) : null;
				if ( ! is_string( $k ) || 1 !== preg_match( '/^[a-z0-9_]{1,20}$/', $k ) || 'actual' === $k ) {
					return null;
				}
				return (string) wp_json_encode( array( 'paleta' => $k ) );
			case 'anpa_colab_acordo_modelo':
				// {"hash","modelo"}: read and cleaned again by the same rule the module uses.
				$m = class_exists( 'ANPA_Socios_Colab' ) ? ANPA_Socios_Colab::acordo_modelo_ler( $value ) : null;
				return null !== $m ? ANPA_Socios_Colab::acordo_modelo_gardar( $m['hash'], $m['modelo'] ) : null;
		}

		return null;
	}

	/**
	 * Normalizes optional settings across backup versions.
	 *
	 * Backups before v5 did not carry the menu label, so restore the neutral
	 * default by deleting the override instead of inventing a custom value.
	 *
	 * 1.110.0: `colab` is null for v1–v8 backups (the module settings of this
	 * site are left as they are) and, for v9, the cleaned settings to write
	 * (one the backup does not carry goes back to its default).
	 *
	 * @param  array<string,mixed> $options        Options from the payload.
	 * @param  int                 $backup_version Backup payload version.
	 * @return array{menu_name:string,colab:array<string,string>|null}
	 */
	private static function normalize_restore_options( array $options, int $backup_version ): array {
		$colab = null;
		if ( $backup_version >= 9 ) {
			$colab = array();
			$in    = isset( $options['colab'] ) && is_array( $options['colab'] ) ? $options['colab'] : array();
			foreach ( self::OPCIONS_COLAB as $key ) {
				$clean = array_key_exists( $key, $in ) ? self::normalize_colab_option( $key, $in[ $key ] ) : null;
				if ( null !== $clean ) {
					$colab[ $key ] = $clean;
				}
			}
		}

		if ( $backup_version < 5 ) {
			return array( 'menu_name' => '', 'colab' => $colab );
		}

		$value = $options['menu_name'] ?? '';
		$value = is_scalar( $value ) ? trim( strip_tags( (string) $value ) ) : '';
		if ( function_exists( 'mb_substr' ) ) {
			$value = mb_substr( $value, 0, ANPA_Socios_Config::MENU_NAME_MAX_LENGTH );
		} else {
			$value = substr( $value, 0, ANPA_Socios_Config::MENU_NAME_MAX_LENGTH );
		}

		return array( 'menu_name' => trim( $value ), 'colab' => $colab );
	}

	/**
	 * Writes restored settings in the caller-owned transaction.
	 *
	 * @param  array{menu_name:string,colab?:array<string,string>|null} $options Normalized options.
	 * @return bool
	 */
	private static function restore_options( array $options ): bool {
		$value = (string) ( $options['menu_name'] ?? '' );
		if ( ! self::write_option( ANPA_Socios_Config::OPTION_MENU_NAME, '' === $value ? null : $value, 'yes' ) ) {
			return false;
		}
		// 1.110.0: the collaborators settings, only when the backup carries them (v9).
		if ( isset( $options['colab'] ) && is_array( $options['colab'] ) ) {
			foreach ( self::OPCIONS_COLAB as $key ) {
				$value = $options['colab'][ $key ] ?? null;
				// 1.118.0: the texts of the materials came as JSON and are kept as an array.
				if ( ( self::OPCION_TEXTOS_MATERIAIS === $key || self::OPCION_ASPECTO_MATERIAIS === $key ) && null !== $value ) {
					$value = json_decode( (string) $value, true );
					$value = is_array( $value ) ? $value : null;
				}
				if ( ! self::write_option( $key, $value, 'no' ) ) {
					return false;
				}
			}
			// The publication settings are not carried and the restored offers
			// may not know they were announced already: the publication stays
			// off (and its «done» marker is reset) until the junta sets it again,
			// so nothing is announced twice.
			foreach ( self::OPCIONS_DIFUSION_RESET as $key => $value ) {
				if ( ! self::write_option( $key, $value, 'no' ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Writes (or, with null, deletes) one option with plain SQL, so it is part
	 * of the restore transaction, and drops the cached copies.
	 *
	 * @param  string                  $key      Option name.
	 * @param  string|array<mixed>|null $value   Value, or null to delete it (1.118.0: an array is serialized).
	 * @param  string                  $autoload 'yes' or 'no'.
	 * @return bool
	 */
	private static function write_option( string $key, $value, string $autoload ): bool {
		global $wpdb;

		if ( null === $value ) {
			$written = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		} else {
			$written = $wpdb->query( $wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)
				 ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
				$key,
				maybe_serialize( $value ),
				$autoload
			) );
		}
		if ( false === $written ) {
			return false;
		}
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return true;
	}

	/**
	 * Removes columns that existed in backup v2 before schema 1.31.0 retired them.
	 *
	 * @param  string              $key            Backup table key.
	 * @param  array<string,mixed> $row            Row from the decrypted backup.
	 * @param  int                 $backup_version Backup payload version.
	 * @return array<string,mixed>
	 */
	private static function normalize_restore_row( string $key, array $row, int $backup_version ): array {
		if ( $backup_version > self::VERSION ) {
			return $row;
		}

		$retired = array(
			'actividades'        => array( 'min_pupilos', 'max_pupilos', 'curso_min', 'curso_max' ),
			'actividades_cursos' => array( 'horario' ),
			'grupos'             => array( 'grupo_curricular_id' ),
			// v8 (fase31): niveis lost its per-level comedor columns; the
			// per-course comedor now lives in the niveis_curso pivot. Old backups
			// carried these on niveis rows — strip them so the insert matches the
			// current schema. (The comedor assignment from a pre-v8 backup is not
			// re-derived; re-assign it in Estrutura escolar if needed.)
			'niveis'             => array( 'horario_comedor_id', 'comedor_inicio', 'comedor_fin' ),
		);

		foreach ( $retired[ $key ] ?? array() as $column ) {
			unset( $row[ $column ] );
		}

		return $row;
	}

	/**
	 * 1.117.0: the first key of a restored row that is not a column of its table
	 * (or does not look like a column name at all), null when every key is fine.
	 * Pure.
	 *
	 * @param  array<int|string,mixed> $row      Row about to be inserted.
	 * @param  array<int,string>       $columnas Real columns of the table.
	 * @return string|null
	 */
	private static function columna_non_valida( array $row, array $columnas ): ?string {
		foreach ( array_keys( $row ) as $campo ) {
			$campo = (string) $campo;
			if ( 1 !== preg_match( '/^[a-z0-9_]+$/', $campo ) || ! in_array( $campo, $columnas, true ) ) {
				return $campo;
			}
		}

		return null;
	}

	/**
	 * A name from the backup, safe to show in a message (40 characters, only [a-z0-9_]).
	 *
	 * @param  string $nome Name.
	 * @return string
	 */
	private static function nome_visible( string $nome ): string {
		return (string) preg_replace( '/[^a-z0-9_]/i', '?', substr( $nome, 0, 40 ) );
	}

	/**
	 * Rejects malformed values for every known backup table before deletion.
	 * Missing keys remain valid for backwards compatibility with older formats.
	 *
	 * @param  array<string,mixed> $dump Decrypted backup table map.
	 * @return string|null Conflict category, or null when all present tables are arrays.
	 */
	private static function validate_restore_dump_shape( array $dump ): ?string {
		$known = array_merge( array_keys( self::tables() ), array( 'actividades_cursos' ) );
		foreach ( $known as $key ) {
			if ( array_key_exists( $key, $dump ) && ! is_array( $dump[ $key ] ) ) {
				return 'invalid_table_shape';
			}
		}

		return null;
	}

	/**
	 * Validates the retired annual-offer projection carried by pre-v6 backups.
	 *
	 * The projection itself is never restored. Empty rows are safely discarded;
	 * material rows are accepted only when the same activity/year is represented
	 * by a restored annual group with at least one level. Cost/state divergence
	 * and orphan activities fail closed before the destructive restore starts.
	 *
	 * @param  array<string,mixed> $dump Decrypted backup table map.
	 * @return string|null Conflict category, or null when adaptation is lossless.
	 */
	private static function validate_legacy_activity_course_dump( array $dump ): ?string {
		if ( ! array_key_exists( 'actividades_cursos', $dump ) ) {
			return null;
		}
		if ( ! is_array( $dump['actividades_cursos'] ) ) {
			return 'invalid_legacy_offer_shape';
		}

		$activities = array();
		foreach ( is_array( $dump['actividades'] ?? null ) ? $dump['actividades'] : array() as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$activities[ (int) $row['id'] ] = $row;
			}
		}

		$levelled_groups = array();
		$group_scopes    = array();
		foreach ( is_array( $dump['grupos'] ?? null ) ? $dump['grupos'] : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}
			$group_scopes[ (int) $row['id'] ] = (int) ( $row['actividad_id'] ?? 0 ) . '|' . trim( (string) ( $row['curso_escolar'] ?? '' ) );
		}
		foreach ( is_array( $dump['grupos_niveis'] ?? null ) ? $dump['grupos_niveis'] : array() as $row ) {
			if ( is_array( $row ) && ! empty( $row['grupo_id'] ) && ! empty( $row['nivel_id'] ) ) {
				$group_id = (int) $row['grupo_id'];
				if ( isset( $group_scopes[ $group_id ] ) ) {
					$levelled_groups[ $group_scopes[ $group_id ] ] = true;
				}
			}
		}

		foreach ( $dump['actividades_cursos'] as $offer ) {
			if ( ! is_array( $offer ) ) {
				return 'invalid_legacy_offer_shape';
			}
			$activity_id = (int) ( $offer['actividad_id'] ?? 0 );
			if ( $activity_id <= 0 || ! isset( $activities[ $activity_id ] ) ) {
				return 'orphan_activity';
			}
			$activity = $activities[ $activity_id ];
			if (
				round( (float) ( $offer['custo'] ?? 0 ), 2 ) !== round( (float) ( $activity['custo'] ?? 0 ), 2 )
				|| (string) ( $offer['estado'] ?? '' ) !== (string) ( $activity['estado'] ?? '' )
			) {
				return 'divergent_cost_or_state';
			}

			$material = false;
			foreach ( array( 'franxa', 'horario', 'horarios', 'grupos', 'dias' ) as $field ) {
				$val = $offer[ $field ] ?? '';
				if ( ! is_scalar( $val ) ) {
					return 'invalid_legacy_offer_shape';
				}
				$material = $material || '' !== trim( (string) $val );
			}
			$material = $material
				|| 0.0 !== (float) ( $offer['min_pupilos'] ?? 0 )
				|| 0.0 !== (float) ( $offer['max_pupilos'] ?? 0 );
			foreach ( array( 'nivel_min_id', 'nivel_max_id' ) as $field ) {
				$material = $material || ( array_key_exists( $field, $offer ) && null !== $offer[ $field ] );
			}

			$curso_val = $offer['curso_escolar'] ?? '';
			if ( ! is_scalar( $curso_val ) ) {
				return 'invalid_legacy_offer_shape';
			}
			$scope = $activity_id . '|' . trim( (string) $curso_val );
			if ( $material && empty( $levelled_groups[ $scope ] ) ) {
				return 'material_offer_without_group';
			}
		}

		return null;
	}

	/**
	 * Builds an encrypted backup blob.
	 *
	 * The banking passphrase serves as the SINGLE secret: it unlocks
	 * the sealed banking data AND encrypts the resulting backup container.
	 *
	 * @param  string $banking_passphrase Banking passphrase (decrypts banking data + encrypts container).
	 * @return string|WP_Error Encrypted container bytes, or error.
	 */
	public static function build( string $banking_passphrase ) {
		global $wpdb;

		if ( '' === $banking_passphrase ) {
			return new WP_Error( 'anpa_bak_no_pw', 'Falta a frase da clave bancaria.', array( 'status' => 400 ) );
		}

		$public  = ANPA_Socios_Banking_Key::public_key();
		$wrapped = ANPA_Socios_Banking_Key::wrapped_secret();
		$secret  = null;
		if ( null !== $public && null !== $wrapped ) {
			$secret = ANPA_Socios_Crypto::unwrap_secret( $wrapped['blob'], $wrapped['salt'], $wrapped['nonce'], $banking_passphrase );
			if ( null === $secret ) {
				return new WP_Error( 'anpa_bak_bad_passphrase', 'A frase da clave bancaria é incorrecta.', array( 'status' => 403 ) );
			}
		}

		$master = ANPA_Socios_Config::master_email();
		$dump   = array();

		foreach ( self::tables() as $key => $table ) {
			// 1.110.0: a collaborators table that was never created (the module
			// was never turned on) goes as an empty table.
			if ( in_array( $key, self::TABOAS_V9, true ) && ! self::table_exists( $table ) ) {
				$dump[ $key ] = array();
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin-only backup; table from DB helper.
			$rows = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A );
			if ( ! is_array( $rows ) ) {
				if ( null !== $secret ) {
					sodium_memzero( $secret );
				}
				return new WP_Error( 'anpa_bak_read_failed', 'Non se puido ler toda a información da copia.', array( 'status' => 500 ) );
			}

			if ( 'socios' === $key ) {
				// Exclude the master account.
				$rows = array_values( array_filter( $rows, static function ( $r ) use ( $master ) {
					return strtolower( (string) ( $r['email'] ?? '' ) ) !== $master;
				} ) );
			}

			if ( 'domiciliacions' === $key ) {
				foreach ( $rows as &$r ) {
					$iban = '';
					if ( ! empty( $r['iban_cifrado'] ) ) {
						$iban = null !== $secret
							? ANPA_Socios_Crypto::unseal( (string) $r['iban_cifrado'], (string) $public, $secret )
							: null;
						if ( null === $iban ) {
							if ( null !== $secret ) {
								sodium_memzero( $secret );
							}
							return new WP_Error( 'anpa_bak_decrypt_failed', 'Non se puideron descifrar todos os datos bancarios.', array( 'status' => 500 ) );
						}
					}
					$nif = '';
					if ( ! empty( $r['titular_nif_cifrado'] ) ) {
						$nif = null !== $secret
							? ANPA_Socios_Crypto::unseal( (string) $r['titular_nif_cifrado'], (string) $public, $secret )
							: null;
						if ( null === $nif ) {
							if ( null !== $secret ) {
								sodium_memzero( $secret );
							}
							return new WP_Error( 'anpa_bak_decrypt_failed', 'Non se puideron descifrar todos os datos bancarios.', array( 'status' => 500 ) );
						}
					}
					$r['iban_plain'] = $iban;
					$r['nif_plain']  = $nif;
					// Drop the old-key ciphertext; it will be re-sealed on restore.
					unset( $r['iban_cifrado'], $r['iban_nonce'], $r['titular_nif_cifrado'], $r['titular_nif_nonce'] );
				}
				unset( $r );
			}

			$dump[ $key ] = $rows;
		}

		if ( null !== $secret ) {
			sodium_memzero( $secret );
		}

		$payload = wp_json_encode( array(
			'magic'   => self::MAGIC,
			'version' => self::VERSION,
			'created' => gmdate( 'c' ),
			'tables'  => $dump,
			'options' => self::backup_options(),
		) );
		if ( false === $payload ) {
			return new WP_Error( 'anpa_bak_encode', 'Non se puido serializar a copia.', array( 'status' => 500 ) );
		}

		$container = ANPA_Socios_Crypto::wrap_secret( $payload, $banking_passphrase );
		if ( null === $container ) {
			return new WP_Error( 'anpa_bak_encrypt', 'Non se puido cifrar a copia.', array( 'status' => 500 ) );
		}

		$out = wp_json_encode( array(
			'magic'     => self::MAGIC,
			'kdf'       => 'argon2id',
			'container' => $container,
		) );
		if ( false === $out ) {
			return new WP_Error( 'anpa_bak_container_encode', 'Non se puido serializar o contedor cifrado.', array( 'status' => 500 ) );
		}

		return $out;
	}

	/**
	 * 1.110.0: the image ids of a shop logo and an offer image belong to the
	 * media library of the site the backup was made on. One that is not an
	 * image here is dropped (0 = no image) so another site's picture is never
	 * shown; an id that happens to be an image here cannot be told apart, so
	 * after moving a backup to another site the images are chosen again.
	 *
	 * @param  string              $key Backup table key.
	 * @param  array<string,mixed> $row Row to insert.
	 * @return array<string,mixed>
	 */
	private static function limpar_imaxes_colab( string $key, array $row ): array {
		$campo = array( 'colab_comercios' => 'logo_id', 'colab_ofertas' => 'imaxe_id' )[ $key ] ?? '';
		if ( '' === $campo || ! isset( $row[ $campo ] ) ) {
			return $row;
		}
		$id = (int) $row[ $campo ];
		if ( $id > 0 && ( ! function_exists( 'wp_attachment_is_image' ) || ! wp_attachment_is_image( $id ) ) ) {
			$row[ $campo ] = 0;
		}

		return $row;
	}

	/**
	 * 1.110.0: a restore never sends the start-of-course email to the shops
	 * again. The backup carries which course was already handled
	 * (anpa_colab_curso_avisado and each shop's curso_avisado) but not the
	 * active course nor whether its start was notified, which stay as they are
	 * here: a backup made before the notice, restored after it, would make
	 * the hourly job write to every shop once more. So the course notified
	 * here, if any, is marked as handled.
	 *
	 * @return void
	 */
	private static function marcar_curso_avisado(): void {
		global $wpdb;
		if ( ! class_exists( 'ANPA_Socios_Colab_Curso' ) || ! class_exists( 'ANPA_Socios_Colab_DB' ) ) {
			return;
		}
		$curso = ANPA_Socios_Colab_Curso::curso_notificado();
		if ( '' === $curso || ANPA_Socios_Colab_Curso::avisado() === $curso ) {
			return;
		}
		update_option( ANPA_Socios_Colab_Curso::OPTION_AVISADO, $curso, false );
		if ( self::table_exists( ANPA_Socios_Colab_DB::comercios() ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, fixed name.
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . ANPA_Socios_Colab_DB::comercios() . ' SET curso_avisado = %s WHERE curso_avisado <> %s', $curso, $curso ) );
		}
	}

	/**
	 * Restores a backup blob into a freshly-initialised install.
	 *
	 * @param  string $blob               Encrypted container bytes.
	 * @param  string $banking_passphrase  Banking passphrase used to encrypt the container.
	 * @return true|WP_Error
	 */
	public static function restore( string $blob, string $banking_passphrase ) {
		global $wpdb;

		$outer = json_decode( $blob, true );
		if ( ! is_array( $outer ) || ( $outer['magic'] ?? '' ) !== self::MAGIC || empty( $outer['container'] ) ) {
			return new WP_Error( 'anpa_bak_format', 'O ficheiro de copia non é válido.', array( 'status' => 400 ) );
		}
		$c = $outer['container'];
		if ( empty( $c['blob'] ) || empty( $c['salt'] ) || empty( $c['nonce'] ) ) {
			return new WP_Error( 'anpa_bak_format', 'O ficheiro de copia está corrupto.', array( 'status' => 400 ) );
		}

		$json = ANPA_Socios_Crypto::unwrap_secret( (string) $c['blob'], (string) $c['salt'], (string) $c['nonce'], $banking_passphrase );
		if ( null === $json ) {
			return new WP_Error( 'anpa_bak_bad_pw', 'Frase da clave bancaria incorrecta ou copia corrupta.', array( 'status' => 403 ) );
		}
		$payload = json_decode( $json, true );
		if ( ! is_array( $payload ) || ( $payload['magic'] ?? '' ) !== self::MAGIC || ! is_array( $payload['tables'] ?? null ) || empty( $payload['tables'] ) ) {
			return new WP_Error( 'anpa_bak_payload', 'Contido da copia non válido.', array( 'status' => 400 ) );
		}
		$backup_version = (int) ( $payload['version'] ?? 1 );
		if ( $backup_version < 1 || $backup_version > self::VERSION ) {
			return new WP_Error( 'anpa_bak_version', 'A versión desta copia non é compatible.', array( 'status' => 400 ) );
		}
		$dump_shape = self::validate_restore_dump_shape( $payload['tables'] );
		if ( null !== $dump_shape ) {
			return new WP_Error(
				'anpa_bak_payload',
				'O contido dunha táboa da copia non é válido.',
				array( 'status' => 400, 'reason' => $dump_shape )
			);
		}
		$legacy_conflict = self::validate_legacy_activity_course_dump( $payload['tables'] );
		if ( null !== $legacy_conflict ) {
			return new WP_Error(
				'anpa_bak_legacy_offer_conflict',
				'A copia antiga contén unha oferta anual que non se pode adaptar sen perder información.',
				array( 'status' => 400, 'reason' => $legacy_conflict )
			);
		}

		$public = ANPA_Socios_Banking_Key::public_key();
		if ( null === $public ) {
			return new WP_Error( 'anpa_bak_no_key', 'Inicializa o plugin (clave bancaria) antes de recuperar.', array( 'status' => 409 ) );
		}

		$dump = $payload['tables'];
		// 1.110.0: the collaborators tables are created (outside the
		// transaction: dbDelta commits) before anything is deleted.
		if ( ! self::prepare_colab_schema( $dump ) ) {
			return new WP_Error( 'anpa_bak_colab_schema', 'Non se puideron preparar as táboas da rede de colaboradores. Non se cambiou nada.', array( 'status' => 500 ) );
		}
		$tables = self::tables_to_restore(
			self::tables(),
			$dump,
			static function ( string $table ): bool {
				return self::table_exists( $table );
			}
		);
		$restore_options = self::normalize_restore_options(
			isset( $payload['options'] ) && is_array( $payload['options'] ) ? $payload['options'] : array(),
			$backup_version
		);
		$restore_failed = static function () use ( $wpdb ): WP_Error {
			$wpdb->query( 'ROLLBACK' );
			$wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' );
			return new WP_Error( 'anpa_bak_restore_failed', 'Non se puido completar a recuperación. Non se gardou ningún cambio.', array( 'status' => 500 ) );
		};

		// Clean slate on the domain tables (schema kept), then insert preserving ids.
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return $restore_failed();
		}
		if ( false === $wpdb->query( 'SET FOREIGN_KEY_CHECKS=0' ) ) {
			return $restore_failed();
		}
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin-only restore.
			if ( false === $wpdb->query( "DELETE FROM {$table}" ) ) {
				return $restore_failed();
			}
		}

		// 1.117.0: the real columns of each table, read once; a row may only carry those.
		$columnas = array();
		foreach ( $tables as $key => $table ) {
			$rows = isset( $dump[ $key ] ) && is_array( $dump[ $key ] ) ? $dump[ $key ] : array();
			if ( array() !== $rows && ! isset( $columnas[ $table ] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table, fixed name.
				$cols = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" );
				if ( ! is_array( $cols ) || array() === $cols ) {
					return $restore_failed();
				}
				$columnas[ $table ] = array_map( 'strval', $cols );
			}
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$row = self::normalize_restore_row( $key, $row, $backup_version );
				$row = self::limpar_imaxes_colab( $key, $row );
				if ( 'domiciliacions' === $key ) {
					$iban = (string) ( $row['iban_plain'] ?? '' );
					$nif  = (string) ( $row['nif_plain'] ?? '' );
					unset( $row['iban_plain'], $row['nif_plain'] );
					$iban_sealed = '' !== $iban ? ANPA_Socios_Crypto::seal( $iban, (string) $public ) : null;
					$nif_sealed  = '' !== $nif ? ANPA_Socios_Crypto::seal( $nif, (string) $public ) : null;
					if ( ( '' !== $iban && null === $iban_sealed ) || ( '' !== $nif && null === $nif_sealed ) ) {
						return $restore_failed();
					}
					$row['iban_cifrado']        = $iban_sealed;
					$row['iban_nonce']          = null;
					$row['iban_last4']          = '' !== $iban ? ANPA_Socios_Crypto::iban_last4( $iban ) : '';
					$row['titular_nif_cifrado'] = $nif_sealed;
					$row['titular_nif_nonce']   = null;
				}
				// 1.117.0: wpdb::insert() does not escape field names, so every key must be
				// a real column of this table (retired columns were dropped above). Anything
				// else stops the whole restore: nothing is kept.
				$mala = self::columna_non_valida( $row, $columnas[ $table ] );
				if ( null !== $mala ) {
					$wpdb->query( 'ROLLBACK' );
					$wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' );
					return new WP_Error(
						'anpa_bak_columna',
						sprintf(
							'A copia trae un campo que non existe nesta instalación («%1$s» na táboa «%2$s»). Non se recuperou nada e os datos actuais seguen como estaban.',
							self::nome_visible( $mala ),
							self::nome_visible( (string) $key )
						),
						array( 'status' => 400 )
					);
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- admin-only restore insert.
				if ( false === $wpdb->insert( $table, $row ) ) {
					return $restore_failed();
				}
			}
		}

		// ── v1 restore compatibility: backfill niveis/aulas for old backups ──
		$ambiguous = array();
		if ( $backup_version < 2 ) {
			// A v1 backup predates the parametrizable structure tables.
			// Create default niveis 1..6 + aulas A..aula_max for each
			// curso_escolar found in the restored cursos table, mirroring
			// the same backfill logic from migrate_to_1_27_0.
			$niveis_t  = ANPA_Socios_DB::tabela_niveis();
			$aulas_t   = ANPA_Socios_DB::tabela_aulas();
			$cursos_t  = ANPA_Socios_DB::tabela_cursos();
			$fillos_cursos_t = ANPA_Socios_DB::tabela_fillos_cursos();

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- backup restore backfill.
			$restored_cursos = $wpdb->get_col( "SELECT DISTINCT curso_escolar FROM {$cursos_t} ORDER BY curso_escolar" );
			if ( ! is_array( $restored_cursos ) ) {
				return $restore_failed();
			}
			foreach ( $restored_cursos as $curso_escolar ) {
					// v1 did not include options. Derive the observed classroom range
					// from its own restored assignments; use the historical neutral D
					// only when the backup contains no valid evidence.
					$aula_max = 'D';
					$observed = $wpdb->get_col( $wpdb->prepare(
						"SELECT DISTINCT UPPER(aula) FROM {$fillos_cursos_t} WHERE curso_escolar = %s AND UPPER(aula) REGEXP '^[A-H]$'",
						$curso_escolar
					) );
					if ( ! is_array( $observed ) ) {
						return $restore_failed();
					}
					foreach ( $observed as $observed_aula ) {
						if ( is_string( $observed_aula ) && $observed_aula > $aula_max ) {
							$aula_max = $observed_aula;
						}
					}
					// Check if the curso already has niveis (e.g. from a partial v2 state).
					$existing_result = $wpdb->get_var( $wpdb->prepare(
						"SELECT COUNT(*) FROM {$niveis_t} WHERE curso_escolar = %s",
						$curso_escolar
					) );
					if ( null === $existing_result ) {
						return $restore_failed();
					}
					$existing_count = (int) $existing_result;
					if ( $existing_count > 0 ) {
						continue;
					}

					// Levels 1..6.
					for ( $n = 1; $n <= 6; $n++ ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- idempotent restore backfill.
						$written = $wpdb->query( $wpdb->prepare(
							"INSERT IGNORE INTO {$niveis_t} (curso_escolar, codigo, etiqueta, orde, estado, creado_en, actualizado_en)
							 VALUES (%s, %s, %s, %d, 'activo', NOW(), NOW())",
							$curso_escolar,
							(string) $n,
							$n . 'º',
							$n * 10
						) );
						if ( false === $written ) {
							return $restore_failed();
						}
					}

					// Classrooms A..aula_max for each level.
					for ( $n = 1; $n <= 6; $n++ ) {
						$nivel_id = $wpdb->get_var( $wpdb->prepare(
							"SELECT id FROM {$niveis_t} WHERE curso_escolar = %s AND codigo = %s",
							$curso_escolar,
							(string) $n
						) );
						if ( null === $nivel_id || ! $nivel_id ) {
							$ambiguous[] = sprintf( 'nivel %d for %s not created', $n, $curso_escolar );
							continue;
						}
						$letters = range( 'A', $aula_max );
						foreach ( $letters as $letter ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- idempotent restore backfill.
							$written = $wpdb->query( $wpdb->prepare(
								"INSERT IGNORE INTO {$aulas_t} (nivel_id, codigo, etiqueta, orde, estado, creado_en, actualizado_en)
								 VALUES (%d, %s, %s, %d, 'activo', NOW(), NOW())",
								(int) $nivel_id,
								$letter,
								$letter,
								( ord( $letter ) - 64 ) * 10
							) );
							if ( false === $written ) {
								return $restore_failed();
							}
						}
					}
				}
		}

		if ( $backup_version < 4 && ! ANPA_Socios_DB::backfill_legacy_horarios_comedor() ) {
			return $restore_failed();
		}
		if ( ! self::restore_options( $restore_options ) ) {
			return $restore_failed();
		}

		if ( false === $wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' ) ) {
			return $restore_failed();
		}
		if ( false === $wpdb->query( 'COMMIT' ) ) {
			return $restore_failed();
		}
		// 1.110.0: the public directory of the collaborators is cached.
		if ( class_exists( 'ANPA_Socios_Colab_Service' ) ) {
			ANPA_Socios_Colab_Service::limpar_cache();
		}
		// 1.110.0: a v9 restore never sends the start-of-course email again.
		if ( $backup_version >= 9 ) {
			self::marcar_curso_avisado();
		}

		/**
		 * 1.115.0: a restore was committed (also one that comes back as
		 * «partial»: its rows and options are stored all the same). The modules
		 * bring their own state in line with the restored options in this same
		 * request, e.g. the collaborators' hourly event (the full wipe removed
		 * it and the restored settings may turn the module back on). The core
		 * never calls a module directly; it only announces this.
		 *
		 * @since 1.115.0
		 * @param int $backup_version Format version of the restored backup.
		 */
		do_action( 'anpa_socios_copia_restaurada', $backup_version );

		if ( ! empty( $ambiguous ) ) {
			return new WP_Error( 'anpa_bak_ambiguous', implode( '; ', $ambiguous ), array( 'status' => 200, 'partial' => true ) );
		}

		return true;
	}

	/**
	 * Wipes all plugin data + init options so the setup wizard reappears.
	 * IRREVERSIBLE.
	 *
	 * @return true|WP_Error
	 */
	public static function wipe() {
		global $wpdb;

		/**
		 * 1.117.0: everything of the plugin is about to be deleted. The modules
		 * remove what lives outside the plugin's tables and options (e.g. the
		 * shops' images in the media library) while their data still exists.
		 * The core never calls a module directly.
		 *
		 * @since 1.117.0
		 */
		do_action( 'anpa_socios_antes_borrar_todo' );

		$suffixes = array(
			'actividades', 'actividades_cursos', 'actividades_cursos_grupos_curriculares', 'area_sessions', 'area_sessions_empresas',
			'audit_log', 'aulas', 'codigos_verificacion', 'cursos', 'domiciliacions', 'empresas', 'horarios_comedor',
			'fillos', 'fillos_cursos', 'grupos', 'grupos_curriculares', 'grupos_curriculares_niveis',
			'grupos_niveis', 'matriculas', 'niveis', 'niveis_curso', 'socios',
			// 1.110.0: the Extraescolares trimester states and transitions log.
			'curso_trimestres', 'transicions',
		);
		$wipe_failed = static function () use ( $wpdb ): WP_Error {
			$wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' );
			return new WP_Error( 'anpa_bak_wipe_failed', 'Non se puido completar o borrado. Revisa a base de datos antes de continuar.', array( 'status' => 500 ) );
		};

		if ( false === $wpdb->query( 'SET FOREIGN_KEY_CHECKS=0' ) ) {
			return $wipe_failed();
		}
		foreach ( $suffixes as $s ) {
			$t = $wpdb->prefix . 'anpa_' . $s;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- irreversible admin wipe.
			if ( false === $wpdb->query( "DROP TABLE IF EXISTS `{$t}`" ) ) {
				return $wipe_failed();
			}
		}
		if ( false === $wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' ) ) {
			return $wipe_failed();
		}

		// 1.105.0: the collaborators module goes too (shops, offers, sessions,
		// login codes, cards, uses, family cards, 1.106.0 card checks log) and
		// comes back switched off. 1.109.0: agreement versions, applications to
		// join and the contacts registry too.
		foreach ( array( 'comercios', 'ofertas', 'sesions', 'codigos', 'carnes', 'usos', 'familias', 'consultas', 'acordos', 'solicitudes', 'contactos' ) as $s ) {
			$t = $wpdb->prefix . 'anpa_colab_' . $s;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- irreversible admin wipe.
			if ( false === $wpdb->query( "DROP TABLE IF EXISTS `{$t}`" ) ) {
				return $wipe_failed();
			}
		}
		// 1.109.0: the signed paper agreements (private directory, outside the
		// media library) go with the shops.
		if ( class_exists( 'ANPA_Socios_Colab_Captacion' ) ) {
			ANPA_Socios_Colab_Captacion::borrar_dir_privado();
		}

		foreach ( array(
			ANPA_Socios_Colab_DB::VERSION_OPTION,
			ANPA_Socios_Colab_DB::OPTION_ACTIVO,
			ANPA_Socios_Colab_DB::OPTION_HORAS,
			ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS,
			ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES,
			ANPA_Socios_Colab_DB::OPTION_LOGO_CARNE,
			ANPA_Socios_Colab_Captacion::OPTION_ABERTO,
			ANPA_Socios_Colab_Captacion::OPTION_REXEITAMENTO,
			ANPA_Socios_Colab_Curso::OPTION_ACTIVADO,
			ANPA_Socios_Colab_Curso::OPTION_AVISADO,
			// 1.112.0: the course the junta notified last and the wiring version of the module.
			'anpa_colab_curso_notificado',
			'anpa_colab_modulo_version',
			// 1.127.0: the Extraescolares switch (comes back on, its default).
			ANPA_Socios_Extraescolares_Modulo::OPTION_ACTIVO,
			'anpa_colab_cache_dia',
			'anpa_colab_pub_dia',
			'anpa_colab_pub_hora',
			'anpa_colab_pub_sempre',
			'anpa_colab_pub_termo',
			'anpa_colab_pub_autor',
			'anpa_colab_pub_telegram',
			'anpa_colab_pub_correo',
			'anpa_colab_pub_imaxes',
			'anpa_colab_pub_importadas',
			'anpa_colab_pub_feito',
			'anpa_colab_pub_ultima',
			'anpa_colab_pub_modo',
			'anpa_colab_pub_meses',
			'anpa_colab_pub_auto_tema',
			'anpa_colab_pub_campanas',
			'anpa_colab_pub_textos',
			'anpa_colab_pub_correo_mes',
			// 1.118.0: the edited texts of the printable materials.
			self::OPCION_TEXTOS_MATERIAIS,
			// 1.124.0: the palette and images of the materials.
			self::OPCION_ASPECTO_MATERIAIS,
			// 1.118.0: the text with variables of the agreement in force.
			'anpa_colab_acordo_modelo',
			'anpa_socios_db_version',
			'anpa_socios_banking_pubkey',
			'anpa_socios_banking_seckey_wrapped',
			'anpa_socios_admin_password_hash',
			'anpa_socios_master_initialized',
			'anpa_socios_master_email',
			'anpa_socios_aula_max',
			ANPA_Socios_Config::OPTION_ASSOCIATION,
			ANPA_Socios_Config::OPTION_SIGNATURE,
			ANPA_Socios_Config::OPTION_APPROVAL,
			ANPA_Socios_Config::OPTION_CONTACT_EMAIL,
			ANPA_Socios_Config::OPTION_ADDRESS,
			// 1.118.0.
			ANPA_Socios_Config::OPTION_NIF,
			ANPA_Socios_Config::OPTION_REGISTRY,
			// 1.120.0.
			ANPA_Socios_Config::OPTION_CONTACT_PHONE,
			ANPA_Socios_Config::OPTION_FEE,
			ANPA_Socios_Config::OPTION_COUNTRY,
			ANPA_Socios_Config::OPTION_PROVINCE,
			ANPA_Socios_Config::OPTION_TOWN,
			ANPA_Socios_Config::OPTION_MENU_NAME,
			ANPA_Socios_Admin_Settings::LANDING_OPTION,
			// 1.112.0: the state of the future setup wizard.
			'anpa_socios_asistente',
		) as $opt ) {
			delete_option( $opt );
			if ( false !== get_option( $opt, false ) ) {
				return $wipe_failed();
			}
		}

		// 1.112.0: the collaborators' own hourly event (the module comes back off).
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'anpa_colab_cada_hora' );
		}

		return self::wipe_rest() ? true : $wipe_failed();
	}

	/**
	 * 1.110.0: after the named tables and options, everything else the plugin
	 * owns, the same way the uninstall does: any remaining {prefix}anpa_*
	 * table and every anpa_* option and transient (email templates, Telegram,
	 * retention, dates, the update channel…). The lists above stay as the
	 * documented inventory; this sweep makes sure nothing is left behind.
	 *
	 * @return bool
	 */
	private static function wipe_rest(): bool {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- irreversible admin wipe; names come from SHOW TABLES / the options table.
		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'anpa_' ) . '%' ) );
		if ( ! is_array( $tables ) ) {
			return false;
		}
		if ( array() !== $tables ) {
			if ( false === $wpdb->query( 'SET FOREIGN_KEY_CHECKS=0' ) ) {
				return false;
			}
			foreach ( $tables as $t ) {
				if ( false === $wpdb->query( 'DROP TABLE IF EXISTS `' . str_replace( '`', '', (string) $t ) . '`' ) ) {
					$wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' );
					return false;
				}
			}
			if ( false === $wpdb->query( 'SET FOREIGN_KEY_CHECKS=1' ) ) {
				return false;
			}
		}

		$names = $wpdb->get_col( $wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( 'anpa_' ) . '%',
			$wpdb->esc_like( '_transient_anpa_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_anpa_' ) . '%'
		) );
		// phpcs:enable
		if ( ! is_array( $names ) ) {
			return false;
		}
		foreach ( $names as $name ) {
			$name = (string) $name;
			delete_option( $name );
			if ( 0 === strpos( $name, 'anpa_' ) && false !== get_option( $name, false ) ) {
				return false;
			}
		}

		return true;
	}
}
