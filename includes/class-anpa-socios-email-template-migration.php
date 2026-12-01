<?php
/**
 * FASE36: Template migration / seed on activation.
 *
 * Ensures canonical defaults are available on new installs and upgrades
 * without overwriting existing personalizations.
 *
 * @since  1.39.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ANPA_Socios_Email_Template_Migration {

	/** Option name. */
	const OPTION = 'anpa_socios_email_templates';

	/** 1.83.0: plugin version whose defaults the unedited templates already follow. */
	const REFRESH_OPTION = 'anpa_socios_email_templates_refrescadas';

	/** 1.117.0: '1' once the «saved without changes» marks were cleared (runs once). */
	const MARCAS_OPTION = 'anpa_socios_email_templates_marcas_1117';

	/**
	 * Seeds defaults if the option does not exist.
	 *
	 * Idempotent: never overwrites existing personalizations.
	 *
	 * @since  1.39.0
	 * @return bool True if seed was written, false if option already exists.
	 */
	public static function seed_if_needed(): bool {
		$existing = get_option( self::OPTION, null );
		if ( is_array( $existing ) && ! empty( $existing ) ) {
			return false;
		}

		$defaults = ANPA_Socios_Email_Template_Store::get_all_defaults();
		$seed     = array();

		foreach ( $defaults as $id => $template ) {
			$seed[ $id ] = array(
				'subject'  => $template['subject'],
				'html'     => $template['html'],
				'text'     => $template['text'],
				'modified' => '',
			);
		}

		return (bool) update_option( self::OPTION, $seed );
	}

	/**
	 * Adds new templates from code that don't exist in the option yet.
	 *
	 * Preserves existing personalizations and adds only new template IDs.
	 *
	 * @since  1.39.0
	 * @return int Number of new templates added.
	 */
	public static function add_new_templates(): int {
		$existing = get_option( self::OPTION, array() );
		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		$defaults = ANPA_Socios_Email_Template_Store::get_all_defaults();
		$added    = 0;

		foreach ( $defaults as $id => $default ) {
			if ( ! isset( $existing[ $id ] ) ) {
				$existing[ $id ] = array(
					'subject'  => $default['subject'],
					'html'     => $default['html'],
					'text'     => $default['text'],
					'modified' => '',
				);
				++$added;
			}
		}

		if ( $added > 0 ) {
			update_option( self::OPTION, $existing );
		}

		return $added;
	}

	/**
	 * Runs the full migration: seed if needed + add new templates.
	 *
	 * @since  1.39.0
	 * @return array{seeded: bool, added: int} Migration result.
	 */
	/**
	 * 1.83.0: a stored template nobody edited (modified === '') follows the
	 * current default, so new wording (e.g. the data deletion date in
	 * «baixa_socio_confirmada») reaches installations seeded earlier. Templates
	 * the junta edited are never touched.
	 *
	 * @since  1.83.0
	 * @return int Templates refreshed.
	 */
	public static function refresh_unmodified(): int {
		$existing = get_option( self::OPTION, array() );
		if ( ! is_array( $existing ) || array() === $existing ) {
			return 0;
		}
		// Once per plugin version and in the SITE language (defaults come from __(),
		// and an admin page loads in the admin's own profile language).
		$version = defined( 'ANPA_SOCIOS_VERSION' ) ? (string) ANPA_SOCIOS_VERSION : '';
		if ( '' !== $version && get_option( self::REFRESH_OPTION, '' ) === $version ) {
			return 0;
		}
		$cambiou = function_exists( 'switch_to_locale' ) && function_exists( 'get_locale' ) && switch_to_locale( get_locale() );
		$defaults  = ANPA_Socios_Email_Template_Store::get_all_defaults();
		if ( $cambiou ) {
			restore_previous_locale();
		}
		if ( '' !== $version ) {
			update_option( self::REFRESH_OPTION, $version, false );
		}
		$refreshed = 0;
		foreach ( $defaults as $id => $default ) {
			if ( ! isset( $existing[ $id ] ) || ! is_array( $existing[ $id ] ) || '' !== (string) ( $existing[ $id ]['modified'] ?? '' ) ) {
				continue;
			}
			$current = $existing[ $id ];
			if ( ( $current['subject'] ?? null ) === $default['subject'] && ( $current['html'] ?? null ) === $default['html'] && ( $current['text'] ?? null ) === $default['text'] ) {
				continue;
			}
			$existing[ $id ] = array(
				'subject'  => $default['subject'],
				'html'     => $default['html'],
				'text'     => $default['text'],
				'modified' => '',
			);
			++$refreshed;
		}
		if ( $refreshed > 0 ) {
			update_option( self::OPTION, $existing );
		}
		return $refreshed;
	}

	/**
	 * 1.117.0: until 1.113.0, saving a template without changing it stored it
	 * as edited (`modified` with a date), so it showed «Editada» for ever and
	 * never got the new texts of 1.114.0. Once, an entry marked as edited
	 * whose subject, HTML and plain text are exactly a built-in text — the
	 * current one or the one of 1.113.0, in the site language or in the
	 * language of the admin running it — goes back to untouched with the
	 * current built-in text. Line endings do not count (a browser sends a
	 * textarea with CRLF); anything else that differs is a real edit and is
	 * never touched. Older built-in texts (before 1.113.0) are not compared.
	 *
	 * @since  1.117.0
	 * @return int Entries set back to untouched.
	 */
	public static function quitar_marcas_sen_cambios(): int {
		if ( '1' === (string) get_option( self::MARCAS_OPTION, '' ) ) {
			return 0;
		}
		$existing = get_option( self::OPTION, array() );
		if ( ! is_array( $existing ) || array() === $existing ) {
			update_option( self::MARCAS_OPTION, '1', false );
			return 0;
		}
		// The admin's own language first (an admin page loads in it), then the site's.
		$propios = ANPA_Socios_Email_Template_Store::get_all_defaults();
		$vellos  = self::defaults_1113();
		$cambiou = function_exists( 'switch_to_locale' ) && function_exists( 'get_locale' ) && switch_to_locale( get_locale() );
		$sitio   = $cambiou ? ANPA_Socios_Email_Template_Store::get_all_defaults() : $propios;
		$vellos_sitio = $cambiou ? self::defaults_1113() : $vellos;
		if ( $cambiou && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		$cambiadas = 0;
		foreach ( $existing as $id => $actual ) {
			if ( ! is_array( $actual ) || '' === (string) ( $actual['modified'] ?? '' ) || ! isset( $sitio[ $id ] ) ) {
				continue;
			}
			$candidatos = array( $sitio[ $id ], $propios[ $id ] ?? null, $vellos_sitio[ $id ] ?? null, $vellos[ $id ] ?? null );
			if ( ! self::de_fabrica( $actual, $candidatos ) ) {
				continue;
			}
			$existing[ $id ] = array(
				'subject'  => $sitio[ $id ]['subject'],
				'html'     => $sitio[ $id ]['html'],
				'text'     => $sitio[ $id ]['text'],
				'modified' => '',
			);
			++$cambiadas;
		}
		if ( $cambiadas > 0 ) {
			update_option( self::OPTION, $existing );
		}
		update_option( self::MARCAS_OPTION, '1', false );

		return $cambiadas;
	}

	/**
	 * 1.117.0: whether a stored template is exactly one of the given built-in
	 * texts (subject, HTML and plain text; line endings do not count).
	 *
	 * @param  array<string,mixed>            $actual     Stored entry.
	 * @param  array<int,array<string,mixed>|null> $candidatos Built-in texts (null = none).
	 * @return bool
	 */
	public static function de_fabrica( array $actual, array $candidatos ): bool {
		foreach ( $candidatos as $c ) {
			if ( is_array( $c ) && ANPA_Socios_Email_Template_Store::sen_cambios( $actual, (string) ( $c['subject'] ?? '' ), (string) ( $c['html'] ?? '' ), (string) ( $c['text'] ?? '' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * 1.117.0: the built-in texts of 1.113.0 of the six templates whose text
	 * changed in 1.114.0 (every other template kept its 1.113.0 text, so the
	 * current one is the same). Copied verbatim from the 1.113.0 store, with
	 * the same translation calls, so they come out exactly as that version
	 * stored them in any language the plugin ships.
	 *
	 * @since  1.117.0
	 * @return array<string,array{subject:string,html:string,text:string}>
	 */
	public static function defaults_1113(): array {
		return array(
			'baixa_socio'         => array(
				'subject' => __( 'Solicitude de baixa de socio — %s', 'anpa-socios' ),
				'html'    => '<p>' . __( 'Un socio solicitou a baixa:', 'anpa-socios' ) . '</p>' .
					'<ul>' .
					'<li><strong>' . __( 'Nome:', 'anpa-socios' ) . '</strong> %s %s</li>' .
					'<li><strong>' . __( 'Email:', 'anpa-socios' ) . '</strong> %s</li>' .
					'</ul>',
				'text'    => __( 'Un socio solicitou a baixa:', 'anpa-socios' ) . "\n\n" .
					__( 'Nome:', 'anpa-socios' ) . ' %s %s' . "\n" .
					__( 'Email:', 'anpa-socios' ) . ' %s',
			),
			'reactivacion'        => array(
				'subject' => __( 'Solicitude de reactivación — %s', 'anpa-socios' ),
				/* translators: %%s: the member's email placeholder (kept as %s) */
				'html'    => '<p>' . sprintf( __( 'Un socio (%%s) solicitou a reactivación.', 'anpa-socios' ), '%s' ) . '</p>',
				/* translators: %s: the member's email */
				'text'    => __( 'Un socio (%s) solicitou a reactivación.', 'anpa-socios' ),
			),
			'pendente_aprobacion' => array(
				'subject' => __( 'Pendente de aprobación — %s', 'anpa-socios' ),
				'html'    => '<p>' . __( 'Un novo socio está pendente de aprobación:', 'anpa-socios' ) . '</p>' .
					'<ul>' .
					'<li><strong>' . __( 'Nome:', 'anpa-socios' ) . '</strong> %s</li>' .
					'<li><strong>' . __( 'Email:', 'anpa-socios' ) . '</strong> %s</li>' .
					'</ul>' .
					'<p><a href="%s">' . __( 'Revisar no panel de administración', 'anpa-socios' ) . '</a></p>',
				'text'    => __( 'Un novo socio está pendente de aprobación:', 'anpa-socios' ) . "\n\n" .
					'%s (%s)' . "\n\n" .
					__( 'Revisar no panel de administración:', 'anpa-socios' ) . "\n%s",
			),
			'aprobacion'          => array(
				'subject' => __( 'Solicitude aprobada — %s', 'anpa-socios' ),
				'html'    => '<p>' . __( 'Parabéns! A túa solicitude de socio foi aprobada.', 'anpa-socios' ) . '</p>' .
					/* translators: %%s: the link placeholder (kept as %s) */
					'<p>' . sprintf( __( 'Podes acceder á túa área aquí: %%s', 'anpa-socios' ), '<a href="%s">%s</a>' ) . '</p>',
				'text'    => __( 'Parabéns! A túa solicitude de socio foi aprobada.', 'anpa-socios' ) . "\n\n" .
					__( 'Podes acceder á tua área aquí:', 'anpa-socios' ) . "\n%s",
			),
			'benvida_alta'        => array(
				'subject' => __( 'Benvido/a a %s', 'anpa-socios' ),
				/* translators: %%s: placeholders kept as %s */
				'html'    => '<p>' . sprintf( __( 'Benvido/a a %%s! O teu rexistro está completo.', 'anpa-socios' ), '<strong>%s</strong>' ) . '</p>' .
					/* translators: %%s: the link placeholder (kept as %s) */
					'<p>' . sprintf( __( 'Accede á túa área de socio: %%s', 'anpa-socios' ), '<a href="%s">%s</a>' ) . '</p>',
				'text'    => __( 'Benvido/a a %s! O teu rexistro está completo.', 'anpa-socios' ) . "\n\n" .
					__( 'Accede á túa área de socio:', 'anpa-socios' ) . "\n%s",
			),
			'rexeitamento'        => array(
				'subject' => __( 'Actualización da solicitude de socio — %s', 'anpa-socios' ),
				/* translators: %%s: the contact email placeholder (kept as %s) */
				'html'    => '<p>' . sprintf( __( 'Sentimos informar que a túa solicitude de socio non foi aceptada neste momento. Por favor, contacta con %%s se tes preguntas.', 'anpa-socios' ), '%s' ) . '</p>',
				/* translators: %s: contact email */
				'text'    => __( 'Sentimos informar que a túa solicitude de socio non foi aceptada neste momento. Por favor, contacta con %s se tes preguntas.', 'anpa-socios' ),
			),
		);
	}

	public static function migrate(): array {
		$seeded = self::seed_if_needed();
		$added  = $seeded ? 0 : self::add_new_templates();
		// 1.117.0: before the refresh, so the entries set back to untouched follow it too.
		$desmarcadas = $seeded ? 0 : self::quitar_marcas_sen_cambios();

		return array(
			'seeded'      => $seeded,
			'added'       => $added,
			'desmarcadas' => $desmarcadas,
			'refreshed'   => $seeded ? 0 : self::refresh_unmodified(),
		);
	}
}
