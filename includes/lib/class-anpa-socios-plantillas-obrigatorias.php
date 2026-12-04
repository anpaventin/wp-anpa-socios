<?php
/**
 * 1.114.0 (plantillas, paso 2): the data an email cannot lose.
 *
 * For every template, the variables without which the email no longer does
 * its job: the verification code, the links the reader must follow (members'
 * area, Aprobacións, Xestión), and the pupil / activity / group / date a
 * notice is about. Saving a template that lacks one of them is refused.
 *
 * Deliberately conservative: greetings, the association name, the contact
 * address and the optional sentences (group state, automatic approval…) are
 * NOT required. Only the HTML body is checked (the subject never carries the
 * essential data on its own; the plain text is generated from the HTML).
 *
 * Pure: no WordPress.
 *
 * @since  1.114.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * Required variables per template and field.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Plantillas_Obrigatorias {

	/**
	 * Template id => field => required variable names.
	 *
	 * @var array<string,array<string,array<int,string>>>
	 */
	const MAPA = array(
		// The code is the whole point of the email.
		'verification_code'                => array( 'html' => array( 'codigo' ) ),
		'verification_code_area'           => array( 'html' => array( 'codigo' ) ),
		'verification_code_alta'           => array( 'html' => array( 'codigo' ) ),
		'verification_code_empresa'        => array( 'html' => array( 'codigo' ) ),
		'verification_code_cambio_correo'  => array( 'html' => array( 'codigo' ) ),
		// 1.129.0: the button is the whole point of the confirmation email.
		'confirmacion_segundo_proxenitor'  => array( 'html' => array( 'enlace_html' ) ),
		// Notices to the junta: who asks.
		'baixa_socio'                      => array( 'html' => array( 'email_socio' ) ),
		'reactivacion'                     => array( 'html' => array( 'email_socio' ) ),
		'baixa_extraescolar'               => array( 'html' => array( 'alumno', 'actividade' ) ),
		// Offer: which pupil, which activity and how many days to answer.
		'oferta_extraescolar'              => array( 'html' => array( 'actividade', 'dias_prazo', 'alumno' ) ),
		// Links the reader must follow.
		'pendente_aprobacion'              => array( 'html' => array( 'login_url' ) ),
		'aprobacion'                       => array( 'html' => array( 'login_url' ) ),
		'benvida_alta'                     => array( 'html' => array( 'login_url' ) ),
		'inicio_curso'                     => array( 'html' => array( 'login_url' ) ),
		'matriculas_abertas'               => array( 'html' => array( 'login_url' ) ),
		'baixa_socio_solicitada_curso'     => array( 'html' => array( 'data_remate', 'login_url' ) ),
		'aprobacions_pendentes_semanal'    => array( 'html' => array( 'xestion_url' ) ),
		// Answers to the family about one pupil and one activity.
		'baixa_extraescolar_confirmada'    => array( 'html' => array( 'alumno', 'actividade' ) ),
		'baixa_extraescolar_rexeitada'     => array( 'html' => array( 'alumno', 'actividade' ) ),
		'baixa_extraescolar_programada'    => array( 'html' => array( 'alumno', 'actividade', 'data_efectiva' ) ),
		'baixa_extraescolar_solicitada'    => array( 'html' => array( 'alumno', 'actividade' ) ),
		'matricula_pendente'               => array( 'html' => array( 'alumno', 'actividade' ) ),
		'matricula_aprobada_praza'         => array( 'html' => array( 'alumno', 'actividade', 'grupo' ) ),
		'matricula_aprobada_espera'        => array( 'html' => array( 'alumno', 'actividade', 'posicion' ) ),
		'matricula_rexeitada'              => array( 'html' => array( 'alumno', 'actividade' ) ),
		'oferta_final_lista'               => array( 'html' => array( 'alumno', 'actividade' ) ),
		// Notices to the company / dining staff: pupil, activity and group.
		'matricula_alta_aviso'             => array( 'html' => array( 'grupo', 'actividade', 'alumno' ) ),
		'matricula_baixa_aviso'            => array( 'html' => array( 'grupo', 'actividade', 'alumno' ) ),
		'matricula_baixa_programada_aviso' => array( 'html' => array( 'alumno', 'grupo', 'actividade', 'data_efectiva' ) ),
		'matricula_baixa_anulada_aviso'    => array( 'html' => array( 'alumno', 'grupo', 'actividade' ) ),
		'matricula_cambio_grupo_aviso'     => array( 'html' => array( 'actividade', 'grupo_orixe', 'grupo', 'alumno' ) ),
		// Notices to the junta about an enrolment: pupil, activity and the link to review it.
		'matricula_pendente_xunta'         => array( 'html' => array( 'alumno', 'actividade', 'xestion_url' ) ),
		'oferta_aceptada_xunta'            => array( 'html' => array( 'alumno', 'actividade', 'xestion_url' ) ),
		// Group notices to the families: which group of which activity.
		'grupo_comezo_trimestre'           => array( 'html' => array( 'grupo', 'actividade' ) ),
		'grupo_comezo_espera'              => array( 'html' => array( 'grupo', 'actividade' ) ),
		'grupo_pechado_minimo'             => array( 'html' => array( 'grupo', 'actividade' ) ),
		'grupo_sen_minimo'                 => array( 'html' => array( 'grupo', 'actividade' ) ),
		'grupo_sen_minimo_espera'          => array( 'html' => array( 'grupo', 'actividade' ) ),
		// Internal base of the notices (hidden from the list): the body is the notice.
		'send_from_master'                 => array( 'html' => array( 'custom_body' ) ),
	);

	/**
	 * Required variables of one field.
	 *
	 * @param  string $id    Template id.
	 * @param  string $campo subject, html or text.
	 * @return array<int,string>
	 */
	public static function de( string $id, string $campo ): array {
		if ( isset( self::MAPA[ $id ] ) ) {
			return self::MAPA[ $id ][ $campo ] ?? array();
		}
		// 1.114.0 (paso 3): the required data a module gives for its templates.
		if ( class_exists( 'ANPA_Socios_Plantillas_Modulos' ) ) {
			$m = ANPA_Socios_Plantillas_Modulos::mapa( 'obrigatorias' );
			return isset( $m[ $id ][ $campo ] ) && is_array( $m[ $id ][ $campo ] ) ? $m[ $id ][ $campo ] : array();
		}
		return array();
	}

	/**
	 * The required variables missing from a field, in map order.
	 *
	 * @param  string            $id     Template id.
	 * @param  string            $campo  Field.
	 * @param  array<int,string> $nomes  Variable names the text uses.
	 * @return array<int,string>
	 */
	public static function faltan( string $id, string $campo, array $nomes ): array {
		return array_values( array_diff( self::de( $id, $campo ), array_map( 'strval', $nomes ) ) );
	}
}
