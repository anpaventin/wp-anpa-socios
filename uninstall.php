<?php
/**
 * Uninstall cleanup for ANPA Socios.
 *
 * Runs ONLY when the plugin is deleted from WordPress (not on deactivate).
 * Removes every piece of data the plugin owns so a delete leaves no residue:
 *   - all custom tables  (wp_anpa_*)
 *   - all plugin options (anpa_*), including the schema-version marker and
 *     (1.112.0) the module switches and the setup wizard state
 *     (anpa_socios_asistente)
 *   - plugin transients  (anpa_*)
 *   - any scheduled cron events whose hook starts with "anpa" (1.112.0: also
 *     the collaborators' own hourly event, anpa_colab_cada_hora)
 *   - 1.109.0: the private files in <uploads>/anpa-socios-privado
 *   - 1.128.0: every image the collaborating shops uploaded to the media library
 *
 * It intentionally does NOT rely on the plugin's classes: WordPress loads this
 * file in isolation, so everything is done directly with $wpdb + core helpers.
 *
 * 1.65.0: the fase35 communications tables no longer exist (the queue was retired
 * unused), so there is no preservation exception any more: every wp_anpa_* table
 * is dropped like the rest.
 *
 * MULTISITE: the plugin is designed for PER-SITE installation. On multisite this
 * cleanup runs per site (switch_to_blog loop below) and only ever touches the
 * CURRENT site's own tables and options; the delete-comms option is read in each
 * site's own context. It performs no cross-site/network-wide deletion beyond the
 * standard per-site uninstall that WordPress itself drives.
 *
 * WARNING: this is destructive by design (except the communications tables noted
 * above). Socios, fillos, matrículas, banking data, activities, groups and
 * school structure are removed. Take a backup (Axustes → Copias) first.
 *
 * @package ANPA_Socios
 */

// Guard: only run in the genuine WordPress uninstall flow.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Removes all ANPA data from a single site (tables, options, transients, cron).
 *
 * @return void
 */
if ( ! function_exists( 'anpa_socios_uninstall_cleanup' ) ) :
function anpa_socios_uninstall_cleanup() {
	global $wpdb;

	// 0. The partner shops' images (logos and offer images in the media library).
	//    The plugin's classes are not loaded here, so the lookup is spelled out.
	//    1.117.0: only the ones never approved. 1.128.0: every one the plugin
	//    created (meta _anpa_colab_comercio): deleting the plugin deletes its data.
	if ( function_exists( 'get_posts' ) && function_exists( 'wp_delete_attachment' ) ) {
		$anpa_imaxes = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'any',
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-off, on uninstall.
				'meta_query'       => array(
					array( 'key' => '_anpa_colab_comercio', 'compare' => 'EXISTS' ),
				),
			)
		);
		foreach ( is_array( $anpa_imaxes ) ? $anpa_imaxes : array() as $anpa_imaxe ) {
			wp_delete_attachment( (int) $anpa_imaxe, true );
		}
	}


	// 1. Drop every custom table owned by the plugin (wp_anpa_*). Table names come
	//    from SHOW TABLES (never user input), so they are safe to inline.
	$like   = $wpdb->esc_like( $wpdb->prefix . 'anpa_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
	if ( is_array( $tables ) ) {
		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( 'DROP TABLE IF EXISTS `' . str_replace( '`', '', $table ) . '`' );
		}
	}

	// 2. Delete all plugin options (anpa_*), including anpa_socios_db_version
	//    and the banking key options.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'anpa_' ) . '%'
		)
	);

	// 3. Delete plugin transients (value + timeout rows).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_anpa_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_anpa_' ) . '%'
		)
	);

	// 4. Unschedule any cron event whose hook starts with "anpa".
	if ( function_exists( '_get_cron_array' ) ) {
		$crons = _get_cron_array();
		if ( is_array( $crons ) ) {
			foreach ( $crons as $events ) {
				if ( ! is_array( $events ) ) {
					continue;
				}
				foreach ( array_keys( $events ) as $hook ) {
					if ( is_string( $hook ) && 0 === strpos( $hook, 'anpa' ) ) {
						wp_clear_scheduled_hook( $hook );
					}
				}
			}
		}
	}

	// 5. 1.109.0: the plugin's private files (the signed paper agreements of the
	//    collaborators module) under <uploads>/anpa-socios-privado. Only regular
	//    files are deleted; symbolic links are removed, never followed.
	if ( function_exists( 'wp_upload_dir' ) ) {
		$up = wp_upload_dir( null, false );
		if ( is_array( $up ) && empty( $up['error'] ) && ! empty( $up['basedir'] ) ) {
			$privado = rtrim( str_replace( '\\', '/', (string) $up['basedir'] ), '/' ) . '/anpa-socios-privado';
			if ( is_dir( $privado ) && ! is_link( $privado ) ) {
				foreach ( array( $privado . '/acordos', $privado ) as $dir ) {
					if ( ! is_dir( $dir ) || is_link( $dir ) ) {
						continue;
					}
					foreach ( (array) scandir( $dir ) as $f ) {
						if ( '.' !== $f && '..' !== $f && ( is_file( $dir . '/' . $f ) || is_link( $dir . '/' . $f ) ) ) {
							@unlink( $dir . '/' . $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
						}
					}
					@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
				}
			}
		}
	}

	// Object cache may hold stale option groups.
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
}
endif;

// Multisite: clean each site; single site: clean the current one.
if ( is_multisite() ) {
	$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
	foreach ( (array) $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		anpa_socios_uninstall_cleanup();
		restore_current_blog();
	}
} else {
	anpa_socios_uninstall_cleanup();
}
