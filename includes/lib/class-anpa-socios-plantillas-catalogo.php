<?php
/**
 * 1.111.0 (menu phase 1): the email templates grouped by module, with a title
 * a person understands instead of the internal code.
 *
 * Pure: no WordPress. A template the map does not know yet goes to «Outros»
 * with its code as the title, so a new template is never hidden.
 *
 * @since  1.111.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * Catalogue of the email templates.
 *
 * @since 1.111.0
 */
final class ANPA_Socios_Plantillas_Catalogo {

	/** Groups, in the order they are shown. */
	const GRUPOS = array(
		'xeral'          => 'Xerais',
		'socios'         => 'Socios/as',
		'extraescolares' => 'Extraescolares',
		'outros'         => 'Outros',
	);

	/**
	 * Template id => array( group, title ).
	 *
	 * @var array<string,array{0:string,1:string}>
	 */
	const PLANTILLAS = array(
		'verification_code'                => array( 'xeral', 'Código para entrar na web' ),
		'send_from_master'                 => array( 'xeral', 'Correo de texto libre (base dos avisos da web)' ),
		'aprobacions_pendentes_semanal'    => array( 'xeral', 'Resumo semanal de aprobacións pendentes (á xunta)' ),
		'inicio_curso'                     => array( 'xeral', 'Comezo do curso (a todas as familias)' ),
		'fin_curso'                        => array( 'xeral', 'Fin do curso (a todas as familias)' ),

		'pendente_aprobacion'              => array( 'socios', 'Alta recibida, pendente de aprobar' ),
		'aprobacion'                       => array( 'socios', 'Alta aprobada' ),
		'benvida_alta'                     => array( 'socios', 'Benvida á asociación' ),
		'rexeitamento'                     => array( 'socios', 'Alta non aprobada' ),
		'reactivacion'                     => array( 'socios', 'Solicitude de reactivación (á xunta)' ),
		'baixa_socio'                      => array( 'socios', 'Solicitude de baixa (á xunta)' ),
		'baixa_socio_solicitada'           => array( 'socios', 'Baixa solicitada (á familia)' ),
		'baixa_socio_solicitada_curso'     => array( 'socios', 'Baixa solicitada, efectiva ao remate do curso (á familia)' ),
		'baixa_socio_confirmada'           => array( 'socios', 'Baixa confirmada' ),
		'baixa_socio_rexeitada'            => array( 'socios', 'Baixa non aceptada' ),

		'matricula_pendente'               => array( 'extraescolares', 'Inscrición recibida, pendente de aprobar' ),
		'matricula_pendente_xunta'         => array( 'extraescolares', 'Inscrición nova pendente (á xunta)' ),
		'matricula_aprobada_praza'         => array( 'extraescolares', 'Inscrición confirmada, con praza' ),
		'matricula_aprobada_espera'        => array( 'extraescolares', 'Inscrición en lista de espera' ),
		'matricula_rexeitada'              => array( 'extraescolares', 'Inscrición non aceptada' ),
		'oferta_extraescolar'              => array( 'extraescolares', 'Oferta dunha praza da lista de espera' ),
		'oferta_aceptada_xunta'            => array( 'extraescolares', 'Oferta de praza aceptada (á xunta)' ),
		'oferta_final_lista'               => array( 'extraescolares', 'Fin da lista de espera' ),
		'matriculas_abertas'               => array( 'extraescolares', 'Prazo de inscrición aberto' ),
		'matriculas_pechadas'              => array( 'extraescolares', 'Prazo de inscrición pechado' ),
		'baixa_extraescolar'               => array( 'extraescolares', 'Solicitude de baixa dunha actividade (á xunta)' ),
		'baixa_extraescolar_solicitada'    => array( 'extraescolares', 'Baixa dunha actividade solicitada (á familia)' ),
		'baixa_extraescolar_confirmada'    => array( 'extraescolares', 'Baixa dunha actividade confirmada' ),
		'baixa_extraescolar_rexeitada'     => array( 'extraescolares', 'Baixa dunha actividade non aceptada' ),
		'baixa_extraescolar_programada'    => array( 'extraescolares', 'Baixa comunicada pola empresa (á familia)' ),
		'matricula_alta_aviso'             => array( 'extraescolares', 'Alta nun grupo (á empresa e ao comedor)' ),
		'matricula_baixa_aviso'            => array( 'extraescolares', 'Baixa nun grupo (á empresa e ao comedor)' ),
		'matricula_baixa_programada_aviso' => array( 'extraescolares', 'Baixa rexistrada (á empresa)' ),
		'matricula_baixa_anulada_aviso'    => array( 'extraescolares', 'Baixa anulada (á empresa)' ),
		'matricula_cambio_grupo_aviso'     => array( 'extraescolares', 'Cambio de grupo (á empresa e ao comedor)' ),
		'grupo_comezo_trimestre'           => array( 'extraescolares', 'Comezo do trimestre nun grupo' ),
		'grupo_comezo_espera'              => array( 'extraescolares', 'Comezo do trimestre en lista de espera' ),
		'grupo_pechado_minimo'             => array( 'extraescolares', 'Non se forma un grupo' ),
		'grupo_sen_minimo'                 => array( 'extraescolares', 'O grupo aínda non se forma (seguen as inscricións)' ),
		'grupo_sen_minimo_espera'          => array( 'extraescolares', 'O grupo aínda non se forma (lista de espera)' ),
	);

	/**
	 * The templates given, grouped and in the catalogue order (unknown ones last).
	 *
	 * @param  array<int|string,mixed> $ids Template ids (keys of the store).
	 * @return array<string,array{titulo:string,plantillas:array<string,string>}> group => title + (id => title)
	 */
	public static function agrupar( array $ids ): array {
		$ids = array_map( 'strval', $ids );
		$out = array();
		foreach ( self::GRUPOS as $g => $titulo ) {
			$out[ $g ] = array( 'titulo' => $titulo, 'plantillas' => array() );
		}
		foreach ( self::PLANTILLAS as $id => $def ) {
			if ( in_array( $id, $ids, true ) ) {
				$out[ $def[0] ]['plantillas'][ $id ] = $def[1];
			}
		}
		foreach ( $ids as $id ) {
			if ( ! isset( self::PLANTILLAS[ $id ] ) ) {
				$out['outros']['plantillas'][ $id ] = $id;
			}
		}

		return array_filter(
			$out,
			static function ( array $g ): bool {
				return array() !== $g['plantillas'];
			}
		);
	}

	/**
	 * The title of a template (its code when unknown).
	 *
	 * @param  string $id Template id.
	 * @return string
	 */
	public static function titulo( string $id ): string {
		return self::PLANTILLAS[ $id ][1] ?? $id;
	}
}
