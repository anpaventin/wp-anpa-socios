<?php
/**
 * 1.114.0 (plantillas, paso 3): the code email split by audience.
 *
 * Until 1.114.0 one template (`verification_code`) served every code: the
 * family area, the alta, the companies' panel, the collaborators' panel and
 * the change of the login email, greeting with the email address. Now each
 * audience has its own template (`verification_code_<audiencia>`). The old
 * one is still used for an audience when the junta had customised it and the
 * audience's new template is still untouched.
 *
 * Pure: no WordPress.
 *
 * @since  1.114.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * Audiences of the code email.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Plantillas_Codigo {

	/** The old shared template. */
	const VELLA = 'verification_code';

	/** Audiences, in the order of the catalogue. */
	const AUDIENCIAS = array( 'area', 'alta', 'empresa', 'colab', 'cambio_correo' );

	/**
	 * The audience of a caller's context. The values before 1.114.0 still
	 * work: 'verificacion' was the family area, '' / unknown the alta.
	 *
	 * @param  string $contexto Context given by the caller.
	 * @return string One of AUDIENCIAS.
	 */
	public static function audiencia( string $contexto ): string {
		if ( in_array( $contexto, self::AUDIENCIAS, true ) ) {
			return $contexto;
		}
		return 'verificacion' === $contexto ? 'area' : 'alta';
	}

	/**
	 * The template id of an audience.
	 *
	 * @param  string $audiencia Audience (or an old context).
	 * @return string
	 */
	public static function id( string $audiencia ): string {
		return self::VELLA . '_' . self::audiencia( $audiencia );
	}

	/**
	 * The template to send with.
	 *
	 * @param  string $audiencia     Audience.
	 * @param  bool   $vella_editada The old shared template was customised.
	 * @param  bool   $nova_editada  The audience's own template was customised.
	 * @return string Template id.
	 */
	public static function escoller( string $audiencia, bool $vella_editada, bool $nova_editada ): string {
		return ( $vella_editada && ! $nova_editada ) ? self::VELLA : self::id( $audiencia );
	}

	/**
	 * Every audience template id.
	 *
	 * @return array<int,string>
	 */
	public static function ids(): array {
		return array_map( array( __CLASS__, 'id' ), self::AUDIENCIAS );
	}
}
