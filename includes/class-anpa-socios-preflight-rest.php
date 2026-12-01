<?php
/**
 * Pre-flight REST endpoint for the unified socio area flow.
 *
 * @since  1.2.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pre-flight step of the area flow.
 *
 * 1.117.0 (security): it answers the same for EVERY address, without looking
 * anything up: `next` is always ANPA_Socios_Acceso::PREFLIGHT_NEXT («ask for a
 * code»). Before, `next` told an anonymous visitor whether the address was a
 * member, a former member, pending approval, a company or unknown. Where the
 * person goes is now decided after the code sent to the address is verified
 * (anpa/v1/verificar-codigo → `destino`). The route stays for pages still open
 * with an older script: they treat the answer as «send a code», which now
 * reaches any valid address.
 *
 * @since 1.2.0
 */
class ANPA_Socios_Preflight_REST {

	/**
	 * REST namespace for anpa-socios endpoints.
	 *
	 * @since 1.2.0
	 * @var string
	 */
	const REST_NAMESPACE = 'anpa-socios/v1';

	/**
	 * Registers the preflight route.
	 *
	 * @since  1.2.0
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/area/preflight',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_preflight' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'email'   => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
					'website' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'_ts'     => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Handles POST /wp-json/anpa-socios/v1/area/preflight.
	 *
	 * Always 200 with the same body, whatever the address (no database lookup,
	 * so no timing difference either).
	 *
	 * @since  1.2.0
	 * @param  WP_REST_Request $request Incoming request.
	 * @return WP_REST_Response
	 */
	public static function handle_preflight( WP_REST_Request $request ) {
		unset( $request );

		return new WP_REST_Response( self::resposta(), 200 );
	}

	/**
	 * The one answer of the preflight. Pure.
	 *
	 * @since  1.117.0
	 * @return array{success:bool,message:string,next:string}
	 */
	public static function resposta(): array {
		return array(
			'success' => true,
			'message' => __( 'Continúa', 'anpa-socios' ),
			'next'    => ANPA_Socios_Acceso::PREFLIGHT_NEXT,
		);
	}
}
