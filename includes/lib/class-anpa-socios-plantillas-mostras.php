<?php
/**
 * 1.114.0: sample values for every template variable, for the test send of a
 * template («Envíame unha proba») and its live preview, plus (paso 2) the
 * label the junta sees for each variable in the editor.
 *
 * People, pupils, activities and dates are fictitious. The association's
 * name, contact address and links are real (they are not personal data): the
 * caller passes them in $reais, and they win over the samples here.
 *
 * Pure: no WordPress.
 *
 * @since  1.114.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

/**
 * Sample values of the template variables.
 *
 * @since 1.114.0
 */
final class ANPA_Socios_Plantillas_Mostras {

	/**
	 * Variable name => sample value (fictitious; the real ones come from the caller).
	 *
	 * @var array<string,string>
	 */
	const MOSTRAS = array(
		// Real in the send (the caller passes them); placeholders here.
		'association_name'        => 'ANPA do colexio',
		'contact_email'           => 'directiva@example.org',
		'login_url'               => 'https://example.org/area-de-socios/',
		'instrucions_url'         => 'https://example.org/como-facerse-socio/',
		'extraescolares_url'      => 'https://example.org/extraescolares/',
		'xestion_url'             => 'https://example.org/wp-admin/admin.php?page=anpa-socios-management&section=aprobacions',
		'web_url'                 => 'https://example.org/',
		// People and families (fictitious).
		'nome'                    => 'Uxía',
		'apelidos'                => 'Fernández Souto',
		'email_socio'             => 'uxia.fernandez@example.com',
		'emails_baixa'            => 'uxia.fernandez@example.com, brais.lopez@example.com',
		'alumno'                  => 'Martiño López Fernández',
		'curso'                   => '3º A',
		'proxenitor1'             => 'Uxía Fernández Souto · 600 000 001 · uxia.fernandez@example.com',
		'proxenitor2'             => 'Brais López Rey · 600 000 002 · brais.lopez@example.com',
		'opcions'                 => 'Comedor: autoriza ao persoal',
		'codigo'                  => '482915',
		'enlace_html'             => '<p><a href="https://example.org/area-de-socios/#anpa_enlace=exemplo">Entrar directamente</a></p>',
		// Activities, groups and companies (fictitious).
		'actividade'              => 'Xadrez',
		'grupo'                   => 'Grupo A (luns e mércores, 16:00–17:00)',
		'grupo_orixe'             => 'Grupo B (martes e xoves, 16:00–17:00)',
		'horario'                 => 'luns e mércores de 16:00 a 17:00',
		'empresa'                 => 'Actividades Exemplo',
		'estado_grupo'            => 'O grupo xa está en marcha, así que podedes incorporarvos ás clases. Avisamos tamén á empresa que imparte a actividade e ao persoal de comedor.',
		'posicion'                => '3',
		'dias_prazo'              => '3',
		'comezo'                  => 'Se a aceptades, a praza é desde agora: comeza inmediatamente.',
		'motivo'                  => 'non se aceptou a oferta no prazo',
		'aprobacion_automatica'   => 'Si: aprobarase soa arredor do 03/12/2026 10:00 (48 horas) se non a revisades antes.',
		// Dates and periods.
		'trimestre'               => '2º',
		'curso_escolar'           => '2026/2027',
		'data_peche'              => '30/09/2026',
		'data_inicio_actividades' => '01/10/2026',
		'data_remate'             => '30/06/2027',
		'data_efectiva'           => '03/12/2026 ás 10:30',
		'data_eliminacion'        => '01/12/2028',
		'efectos'                 => 'A baixa é efectiva ao remate do trimestre, o 19/12/2026: ata entón mantense a cota.',
		'efecto_texto'            => 'A baixa será efectiva ao remate do trimestre.',
		// Weekly summary.
		'total'                   => '4',
		'socios'                  => '1',
		'matriculas'              => '2',
		'baixas'                  => '1',
		'revision_correos'        => 'Ningún socio/a usa o correo dunha empresa, do comedor ou da xunta directiva.',
		// Internal base of the notices (never sent as a template).
		'custom_body'             => 'Texto de exemplo.',
	);

	/**
	 * Values that depend on the template: the notices to the company write the
	 * trimester as «%sº trimestre», so they take the bare number.
	 *
	 * @var array<string,array<string,string>>
	 */
	const POR_PLANTILLA = array(
		'matricula_alta_aviso'         => array( 'trimestre' => '2' ),
		'matricula_cambio_grupo_aviso' => array( 'trimestre' => '2' ),
	);

	/**
	 * 1.114.0 (paso 2): the name the junta sees for every variable (editor
	 * buttons and messages), instead of the internal code.
	 *
	 * @var array<string,string>
	 */
	const ETIQUETAS = array(
		'association_name'        => 'Nome da asociación',
		'contact_email'           => 'Correo de contacto da xunta',
		'login_url'               => 'Ligazón á área de socios/as',
		'instrucions_url'         => 'Ligazón ás instrucións para facerse socio/a',
		'extraescolares_url'      => 'Ligazón á oferta de extraescolares',
		'xestion_url'             => 'Ligazón a Xestión (Aprobacións)',
		'web_url'                 => 'Ligazón á web',
		'nome'                    => 'Nome',
		'apelidos'                => 'Apelidos',
		'email_socio'             => 'Correo da familia',
		'emails_baixa'            => 'Correos que se dan de baixa',
		'alumno'                  => 'Alumno/a',
		'curso'                   => 'Curso do alumno/a',
		'proxenitor1'             => 'Pai/nai 1 (nome, teléfono e correo)',
		'proxenitor2'             => 'Pai/nai 2 (nome, teléfono e correo)',
		'opcions'                 => 'Opcións da inscrición',
		'codigo'                  => 'Código de verificación',
		'enlace_html'             => 'Botón e ligazón para entrar sen escribir o código (bloque)',
		'actividade'              => 'Actividade',
		'grupo'                   => 'Grupo',
		'grupo_orixe'             => 'Grupo anterior',
		'horario'                 => 'Horario',
		'empresa'                 => 'Empresa',
		'estado_grupo'            => 'Estado do grupo (frase)',
		'posicion'                => 'Posto na lista de espera',
		'dias_prazo'              => 'Días para responder',
		'comezo'                  => 'Cando comeza a praza (frase)',
		'motivo'                  => 'Motivo',
		'aprobacion_automatica'   => 'Aprobación automática (frase)',
		'trimestre'               => 'Trimestre',
		'curso_escolar'           => 'Curso escolar',
		'data_peche'              => 'Data de peche do prazo',
		'data_inicio_actividades' => 'Data de comezo das actividades',
		'data_remate'             => 'Data de remate do curso',
		'data_efectiva'           => 'Data na que se fai efectiva',
		'data_eliminacion'        => 'Data de borrado dos datos',
		'efectos'                 => 'Cando se fai efectiva a baixa (frase)',
		'efecto_texto'            => 'Efecto da baixa (frase)',
		'total'                   => 'Total de pendentes',
		'socios'                  => 'Socios/as pendentes',
		'matriculas'              => 'Inscricións pendentes',
		'baixas'                  => 'Baixas pendentes',
		'revision_correos'        => 'Revisión dos correos (frase)',
		'custom_body'             => 'Texto do aviso',
	);

	/**
	 * 1.114.0 (paso 2): labels that depend on the template (the alta notice
	 * sends its login_url to Aprobacións, not to the members' area).
	 *
	 * @var array<string,array<string,string>>
	 */
	const ETIQUETAS_POR_PLANTILLA = array(
		'pendente_aprobacion' => array( 'login_url' => 'Ligazón a Aprobacións' ),
	);

	/**
	 * The label of a variable (its code when it has none).
	 *
	 * @param  string $nome        Variable name.
	 * @param  string $template_id Template id ('' = general label).
	 * @return string
	 */
	public static function etiqueta( string $nome, string $template_id = '' ): string {
		return self::ETIQUETAS_POR_PLANTILLA[ $template_id ][ $nome ]
			?? ( self::dos_modulos( 'etiquetas', $template_id )[ $nome ] ?? ( self::ETIQUETAS[ $nome ] ?? $nome ) );
	}

	/**
	 * 1.114.0 (paso 3): the samples or labels a module gives for one of its
	 * templates (ANPA_Socios_Plantillas_Modulos; only while it is on).
	 *
	 * @param  string $clave       'mostras' or 'etiquetas'.
	 * @param  string $template_id Template id.
	 * @return array<string,string>
	 */
	private static function dos_modulos( string $clave, string $template_id ): array {
		if ( '' === $template_id || ! class_exists( 'ANPA_Socios_Plantillas_Modulos' ) ) {
			return array();
		}
		$m = ANPA_Socios_Plantillas_Modulos::mapa( $clave );
		return isset( $m[ $template_id ] ) && is_array( $m[ $template_id ] ) ? $m[ $template_id ] : array();
	}

	/**
	 * The sample value of a variable in one template.
	 *
	 * @param  string $nome        Variable name.
	 * @param  string $template_id Template id.
	 * @return string
	 */
	public static function mostra( string $nome, string $template_id = '' ): string {
		return self::POR_PLANTILLA[ $template_id ][ $nome ]
			?? ( self::dos_modulos( 'mostras', $template_id )[ $nome ] ?? ( self::MOSTRAS[ $nome ] ?? '' ) );
	}

	/**
	 * Context for one template: every variable it uses, with the real values
	 * given by the caller first, then the template's own sample, then the
	 * general sample.
	 *
	 * @param  string                         $template_id Template id.
	 * @param  array<string,array<int,string>> $variables   Store::get_variables() (subject, html, text).
	 * @param  array<string,string>           $reais       Real values (association name, contact, links).
	 * @return array<string,string>
	 */
	public static function contexto( string $template_id, array $variables, array $reais = array() ): array {
		$out    = array();
		$modulo = self::dos_modulos( 'mostras', $template_id );
		foreach ( $variables as $lista ) {
			foreach ( is_array( $lista ) ? $lista : array() as $nome ) {
				$nome = (string) $nome;
				if ( isset( $reais[ $nome ] ) && '' !== trim( (string) $reais[ $nome ] ) ) {
					$out[ $nome ] = (string) $reais[ $nome ];
				} else {
					$out[ $nome ] = self::POR_PLANTILLA[ $template_id ][ $nome ] ?? ( $modulo[ $nome ] ?? ( self::MOSTRAS[ $nome ] ?? '' ) );
				}
			}
		}

		return $out;
	}

	/**
	 * The variable names that have no sample value (paso 3: also counting the
	 * samples a module gives for that template).
	 *
	 * @param  array<int,string> $nomes       Variable names.
	 * @param  string            $template_id Template id ('' = general samples only).
	 * @return array<int,string>
	 */
	public static function sen_mostra( array $nomes, string $template_id = '' ): array {
		return array_values( array_unique( array_filter( array_map( 'strval', $nomes ), static function ( string $n ) use ( $template_id ): bool {
			return '' === trim( self::mostra( $n, $template_id ) );
		} ) ) );
	}
}
