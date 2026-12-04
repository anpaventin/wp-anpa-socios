<?php
/**
 * 1.111.0 (menu phase 1): the email templates grouped by module, with a title
 * a person understands instead of the internal code.
 *
 * 1.114.0: each template also says WHEN it is sent («cando»), TO WHOM
 * («destinatarios») and what it says in one line («descricion»), so the
 * templates screen never shows the internal code. Inside each group the
 * order is the moment in the process. One title per template: the mass-email
 * log and the Telegram summaries take their titles from here.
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
	 * 1.114.0: templates kept in the store but never shown on the screen
	 * (`send_from_master` is never sent: it is the internal base of the notices).
	 */
	const OCULTAS = array( 'send_from_master' );

	/**
	 * 1.114.0 (paso 3): templates shown only while they keep a customised
	 * text (the old shared code email: untouched, nothing sends it).
	 */
	const OCULTAS_SE_ORIXINAL = array( 'verification_code' );

	/**
	 * Template id => array( 0 => group, 1 => title, 'cando' => when it is sent,
	 * 'destinatarios' => who receives it, 'descricion' => one line ).
	 * Positions 0 and 1 stay as in 1.111.0. Inside each group, in the order of
	 * the process.
	 *
	 * @var array<string,array{0:string,1:string,cando:string,destinatarios:string,descricion:string}>
	 */
	const PLANTILLAS = array(
		// ── Xerais ──────────────────────────────────────────────────────
		// 1.114.0 (paso 3): one code email per audience (the collaborators' one
		// comes from that module). The old shared one is listed only while it
		// keeps a customised text (OCULTAS_SE_ORIXINAL).
		'verification_code_area'           => array(
			'xeral',
			'Código para entrar na área de socios/as',
			'cando'         => 'Cada vez que unha familia pide un código para entrar na área de socios/as.',
			'destinatarios' => 'A persoa que pide o código, no correo que escribiu.',
			'descricion'    => 'O código de seis cifras para entrar na área, que caduca aos 15 minutos, e un botón coa ligazón para entrar directamente (o dato «Botón e ligazón»; se o texto non o leva, engádese ao final).',
		),
		'verification_code_alta'           => array(
			'xeral',
			'Código para facerse socio/a',
			'cando'         => 'Cando alguén empeza a alta como socio/a no formulario da web.',
			'destinatarios' => 'A persoa que fai a alta, no correo que escribiu.',
			'descricion'    => 'O código de seis cifras para seguir coa alta, que caduca aos 15 minutos.',
		),
		'verification_code_empresa'        => array(
			'xeral',
			'Código para entrar no panel das empresas',
			'cando'         => 'Cada vez que unha empresa de actividades ou o comedor pide un código para entrar no seu panel.',
			'destinatarios' => 'A empresa ou o comedor, no correo que ten rexistrado.',
			'descricion'    => 'O código de seis cifras para ver as listas do alumnado, que caduca aos 15 minutos, e un botón coa ligazón para entrar directamente (o dato «Botón e ligazón»; se o texto non o leva, engádese ao final).',
		),
		'verification_code_cambio_correo'  => array(
			'xeral',
			'Código para confirmar un correo novo',
			'cando'         => 'Cando na área de socios/as alguén cambia o correo de acceso (o seu ou o do outro proxenitor/titor).',
			'destinatarios' => 'O correo NOVO, para comprobar que é de quen o escribiu.',
			'descricion'    => 'O código de seis cifras que confirma o correo novo, e un botón coa ligazón para confirmalo directamente desde o mesmo navegador onde está aberta a área (o dato «Botón e ligazón»; se o texto non o leva, engádese ao final); ata entón segue valendo o correo de antes.',
		),
		'confirmacion_segundo_proxenitor'  => array(
			'socios',
			'Confirmar o correo do segundo proxenitor/titor',
			'cando'         => 'Cando se engade un segundo proxenitor/titor (na alta ou na área de socios/as) ou se cambia o seu correo, e cada vez que se reenvía a confirmación.',
			'destinatarios' => 'O correo do segundo proxenitor/titor, e só a el: ata que o confirma non recibe outros correos da asociación nin pode entrar.',
			'descricion'    => 'Un botón co dato «Botón e ligazón» que confirma o correo; caduca en 72 horas e só se pode usar unha vez. Se o texto non o leva, engádese ao final.',
		),
		'verification_code'                => array(
			'xeral',
			'Código para entrar na web (texto antigo)',
			'cando'         => 'Só se usa onde o correo novo do código para ese caso (área de socios/as, alta, empresas, colaboradores ou cambio de correo) segue sen editar.',
			'destinatarios' => 'A persoa que pide o código, no correo que escribiu.',
			'descricion'    => 'O texto que a vosa xunta cambiara antes de que houbese un correo do código para cada caso. Para deixar de usalo, edita os correos novos ou restaura este.',
		),
		'inicio_curso'                     => array(
			'xeral',
			'Comezo do curso',
			'cando'         => 'Ao premer «Notificar comezo do curso» en Extraescolares → Curso e prazos, ou «Enviar o correo de inicio de curso á conta da xunta» en Xestión → Operacións → Correos masivos.',
			'destinatarios' => 'Todas as familias socias (en copia oculta), ou só a conta da xunta para reenvialo dende Gmail.',
			'descricion'    => 'Abre a inscrición: prazo inicial, día de comezo das actividades e ligazóns á información e á área de socios/as.',
		),
		'aprobacions_pendentes_semanal'    => array(
			'xeral',
			'Resumo semanal de aprobacións pendentes',
			'cando'         => 'Os luns ás 10:00, só se hai algo pendente en Aprobacións ou a revisión atopa un problema cos correos.',
			'destinatarios' => 'A xunta.',
			'descricion'    => 'Cantas altas, inscricións e baixas agardan en Xestión → Operacións → Aprobacións.',
		),
		'fin_curso'                        => array(
			'xeral',
			'Fin do curso',
			'cando'         => 'Ao premer «Notificar fin de curso» en Extraescolares → Curso e prazos.',
			'destinatarios' => 'Todas as familias socias (en copia oculta).',
			'descricion'    => 'Agradece a participación e avisa de que a inscrición do curso seguinte abre en setembro.',
		),
		'send_from_master'                 => array(
			'xeral',
			'Correo de texto libre',
			'cando'         => 'Nunca: é a base interna dos avisos da web.',
			'destinatarios' => 'Ninguén.',
			'descricion'    => 'Non se amosa na pantalla das plantillas.',
		),

		// ── Socios/as ───────────────────────────────────────────────────
		'pendente_aprobacion'              => array(
			'socios',
			'Nova alta pendente de aprobación',
			'cando'         => 'Cando unha familia pide a alta como socia e a alta ten que aprobala a directiva.',
			'destinatarios' => 'A xunta.',
			'descricion'    => 'Nome e correo de quen pediu a alta e a ligazón a Aprobacións.',
		),
		'benvida_alta'                     => array(
			'socios',
			'Benvida á asociación',
			'cando'         => 'Cando unha familia completa a alta e non fai falta que a aprobe a directiva.',
			'destinatarios' => 'Os dous proxenitores da familia.',
			'descricion'    => 'Confirma a alta e explica como entrar na área de socios/as.',
		),
		'aprobacion'                       => array(
			'socios',
			'Alta aprobada',
			'cando'         => 'Cando a directiva aproba unha alta en Xestión → Operacións → Aprobacións.',
			'destinatarios' => 'Os dous proxenitores da familia.',
			'descricion'    => 'Di que a alta está aprobada e explica como entrar na área de socios/as.',
		),
		'rexeitamento'                     => array(
			'socios',
			'Alta non aprobada',
			'cando'         => 'Cando a directiva rexeita unha alta en Xestión → Operacións → Aprobacións.',
			'destinatarios' => 'A persoa que pediu a alta.',
			'descricion'    => 'Di que a solicitude non se aceptou e a quen escribir para saber máis.',
		),
		'reactivacion'                     => array(
			'socios',
			'Volta dunha antiga familia socia',
			'cando'         => 'Cando unha familia que estaba de baixa pide volver dende a área de socios/as.',
			'destinatarios' => 'A xunta.',
			'descricion'    => 'O correo da familia que quere volver, para revisala en Aprobacións.',
		),
		'baixa_socio'                      => array(
			'socios',
			'Solicitude de baixa de socio/a',
			'cando'         => 'Cando unha familia pide a baixa como socia dende a área de socios/as.',
			'destinatarios' => 'A xunta.',
			'descricion'    => 'Nome e correo da familia, para confirmar ou rexeitar a baixa en Aprobacións.',
		),
		'baixa_socio_solicitada'           => array(
			'socios',
			'Baixa de socio/a recibida',
			'cando'         => 'Cando unha familia pide a baixa como socia e o curso aínda non comezou.',
			'destinatarios' => 'A persoa que pediu a baixa.',
			'descricion'    => 'Confirma que se recibiu a solicitude e que a directiva a revisará en poucos días.',
		),
		'baixa_socio_solicitada_curso'     => array(
			'socios',
			'Baixa de socio/a recibida co curso en marcha',
			'cando'         => 'Cando unha familia pide a baixa como socia co curso xa comezado.',
			'destinatarios' => 'A persoa que pediu a baixa.',
			'descricion'    => 'Explica que a baixa será efectiva ao remate do curso e como anulala.',
		),
		'baixa_socio_confirmada'           => array(
			'socios',
			'Baixa de socio/a confirmada',
			'cando'         => 'Cando a directiva confirma a baixa da familia (en Aprobacións, dende a ficha do socio/a ou no peche do curso).',
			'destinatarios' => 'Cada proxenitor da familia.',
			'descricion'    => 'Confirma a baixa, lista os correos dados de baixa e di ata cando se gardan os datos.',
		),
		'baixa_socio_rexeitada'            => array(
			'socios',
			'Baixa de socio/a non aceptada',
			'cando'         => 'Cando a directiva rexeita unha solicitude de baixa en Aprobacións.',
			'destinatarios' => 'A persoa que pediu a baixa.',
			'descricion'    => 'Di que segue sendo socia e a quen escribir se é un erro.',
		),

		// ── Extraescolares ──────────────────────────────────────────────
		'matriculas_abertas'               => array(
			'extraescolares',
			'Prazo de inscrición aberto',
			'cando'         => 'No modo por trimestres, ao abrir o prazo dun trimestre coa opción «Avisar por correo a todas as familias» (Extraescolares → Curso e prazos).',
			'destinatarios' => 'Todas as familias socias (en copia oculta).',
			'descricion'    => 'Avisa de que xa se pode inscribir ou dar de baixa nas actividades.',
		),
		'matricula_pendente'               => array(
			'extraescolares',
			'Inscrición recibida',
			'cando'         => 'Cando unha familia inscribe a un fillo/a nunha actividade e a inscrición queda pendente de aprobar.',
			'destinatarios' => 'Cada proxenitor do alumno/a.',
			'descricion'    => 'Confirma que se recibiu a inscrición, o estado do grupo e como retirala.',
		),
		'matricula_pendente_xunta'         => array(
			'extraescolares',
			'Nova inscrición pendente de aprobación',
			'cando'         => 'Cando unha familia inscribe a un fillo/a e a inscrición agarda a aprobación da directiva.',
			'destinatarios' => 'A xunta.',
			'descricion'    => 'Alumno/a, actividade, grupo, estado do grupo e se se aprobará soa.',
		),
		'matricula_aprobada_praza'         => array(
			'extraescolares',
			'Inscrición confirmada con praza',
			'cando'         => 'Cando se aproba unha inscrición e hai praza no grupo (a directiva, a aprobación automática ou unha inscrición directa).',
			'destinatarios' => 'Cada proxenitor do alumno/a.',
			'descricion'    => 'Confirma a praza, o estado do grupo e lembra que cobra a empresa.',
		),
		'matricula_aprobada_espera'        => array(
			'extraescolares',
			'Inscrición en lista de espera',
			'cando'         => 'Cando se aproba unha inscrición pero o grupo está completo.',
			'destinatarios' => 'Cada proxenitor do alumno/a.',
			'descricion'    => 'Di o posto na lista de espera e que haberá unha oferta se queda unha praza libre.',
		),
		'matricula_rexeitada'              => array(
			'extraescolares',
			'Inscrición non aceptada',
			'cando'         => 'Cando a directiva rexeita unha inscrición en Aprobacións.',
			'destinatarios' => 'Cada proxenitor do alumno/a.',
			'descricion'    => 'Di que a inscrición non se aceptou e a quen escribir.',
		),
		'matriculas_pechadas'              => array(
			'extraescolares',
			'Prazo de inscrición pechado',
			'cando'         => 'Ao pechar o prazo inicial (ou, no modo por trimestres, o dun trimestre) coa opción «Avisar por correo a todas as familias».',
			'destinatarios' => 'Todas as familias socias (en copia oculta).',
			'descricion'    => 'Avisa de que se están a formar os grupos e de que se pode seguir inscribindo con aprobación.',
		),
		'grupo_comezo_trimestre'           => array(
			'extraescolares',
			'O grupo comeza',
			'cando'         => 'Ao premer «Notificar grupo creado (comezo do trimestre)» nun grupo de Extraescolares → Grupos e horarios.',
			'destinatarios' => 'As familias con praza no grupo e a empresa (en copia oculta).',
			'descricion'    => 'Confirma o grupo, o trimestre e o horario.',
		),
		'grupo_comezo_espera'              => array(
			'extraescolares',
			'O grupo comeza: aviso á lista de espera',
			'cando'         => 'Ao premer «Notificar grupo creado (comezo do trimestre)» nun grupo con lista de espera.',
			'destinatarios' => 'As familias en lista de espera do grupo (en copia oculta).',
			'descricion'    => 'Di que o grupo comeza completo e que seguen en lista de espera.',
		),
		'grupo_sen_minimo'                 => array(
			'extraescolares',
			'O grupo aínda non se forma',
			'cando'         => 'Ao marcar un grupo como «sen mínimo» en Extraescolares → Grupos e horarios.',
			'destinatarios' => 'As familias con praza no grupo e a empresa (en copia oculta).',
			'descricion'    => 'Di que de momento o grupo non comeza, que segue admitindo inscricións e que non se cobra nada.',
		),
		'grupo_sen_minimo_espera'          => array(
			'extraescolares',
			'O grupo aínda non se forma: aviso á lista de espera',
			'cando'         => 'Ao marcar como «sen mínimo» un grupo con lista de espera.',
			'destinatarios' => 'As familias en lista de espera do grupo (en copia oculta).',
			'descricion'    => 'Di que o grupo aínda non comeza e que conservan o posto na lista.',
		),
		'grupo_pechado_minimo'             => array(
			'extraescolares',
			'Non se forma o grupo',
			'cando'         => 'Ao premer «Pechar por non acadar o mínimo» nun grupo de Extraescolares → Grupos e horarios.',
			'destinatarios' => 'As familias con praza, en lista de espera ou pendentes do grupo e a empresa (en copia oculta).',
			'descricion'    => 'Di que o grupo non se forma e que as inscricións quedan anuladas sen cobro.',
		),
		'matricula_alta_aviso'             => array(
			'extraescolares',
			'Aviso á empresa e ao comedor: alta nun grupo',
			'cando'         => 'Cando un alumno/a entra nun grupo que xa comezou.',
			'destinatarios' => 'A empresa da actividade e o comedor, en copia oculta (o correo vai dirixido á xunta).',
			'descricion'    => 'Datos do alumno/a, dos proxenitores e das opcións e autorizacións.',
		),
		'matricula_cambio_grupo_aviso'     => array(
			'extraescolares',
			'Aviso á empresa e ao comedor: cambio de grupo',
			'cando'         => 'Cando a directiva move a un alumno/a doutro grupo da mesma actividade.',
			'destinatarios' => 'A empresa da actividade e o comedor, en copia oculta (o correo vai dirixido á xunta).',
			'descricion'    => 'O grupo que deixa, o novo e os datos do alumno/a e dos proxenitores.',
		),
		'oferta_extraescolar'              => array(
			'extraescolares',
			'Oferta de praza da lista de espera',
			'cando'         => 'Cando queda libre unha praza e lle toca á seguinte familia da lista de espera.',
			'destinatarios' => 'Cada proxenitor do alumno/a (e a xunta en copia, se a praza a deixou unha baixa comunicada pola empresa).',
			'descricion'    => 'Ofrece a praza e di os días que hai para aceptala ou rexeitala na área de socios/as.',
		),
		'oferta_aceptada_xunta'            => array(
			'extraescolares',
			'Oferta de praza aceptada',
			'cando'         => 'Cando unha familia acepta a praza que se lle ofreceu dende a lista de espera.',
			'destinatarios' => 'A xunta.',
			'descricion'    => 'Alumno/a, actividade e grupo, para confirmar a praza en Aprobacións.',
		),
		'oferta_final_lista'               => array(
			'extraescolares',
			'Oferta non aceptada: volta á lista de espera',
			'cando'         => 'Cando unha familia rexeita a praza ofrecida ou non responde a tempo.',
			'destinatarios' => 'Cada proxenitor do alumno/a.',
			'descricion'    => 'Di que a praza pasa á seguinte familia e o novo posto na lista de espera.',
		),
		'baixa_extraescolar'               => array(
			'extraescolares',
			'Solicitude de baixa dunha actividade',
			'cando'         => 'Cando unha familia pide a baixa dunha actividade dende a área de socios/as.',
			'destinatarios' => 'A xunta.',
			'descricion'    => 'Alumno/a, actividade e quen a pediu, para confirmala ou rexeitala.',
		),
		'baixa_extraescolar_solicitada'    => array(
			'extraescolares',
			'Baixa dunha actividade recibida',
			'cando'         => 'Cando unha familia pide a baixa dunha actividade dende a área de socios/as.',
			'destinatarios' => 'A persoa que pediu a baixa.',
			'descricion'    => 'Confirma que se recibiu a solicitude e que a directiva a revisará en poucos días.',
		),
		'baixa_extraescolar_confirmada'    => array(
			'extraescolares',
			'Baixa dunha actividade confirmada',
			'cando'         => 'Cando a directiva confirma a baixa dunha actividade, ou cando se fai efectiva unha baixa comunicada pola empresa.',
			'destinatarios' => 'A familia (cada proxenitor e a xunta en copia, se a baixa a comunicou a empresa).',
			'descricion'    => 'Confirma a baixa e di desde cando é efectiva e se hai algún cobro.',
		),
		'baixa_extraescolar_rexeitada'     => array(
			'extraescolares',
			'Baixa dunha actividade non aceptada',
			'cando'         => 'Cando a directiva rexeita unha solicitude de baixa dunha actividade.',
			'destinatarios' => 'A persoa que pediu a baixa.',
			'descricion'    => 'Di que a matrícula segue activa e a quen escribir se é un erro.',
		),
		'baixa_extraescolar_programada'    => array(
			'extraescolares',
			'Baixa comunicada pola empresa: aviso á familia',
			'cando'         => 'Cando a directiva rexistra unha baixa que comunicou a empresa (Extraescolares → Matrículas).',
			'destinatarios' => 'Cada proxenitor do alumno/a (e a xunta en copia).',
			'descricion'    => 'Di cando se fai efectiva a baixa e como avisar se é un erro.',
		),
		'matricula_baixa_programada_aviso' => array(
			'extraescolares',
			'Aviso á empresa: baixa rexistrada',
			'cando'         => 'Cando a directiva rexistra unha baixa que comunicou a empresa.',
			'destinatarios' => 'A empresa da actividade, en copia oculta (o correo vai dirixido á xunta).',
			'descricion'    => 'Confirma que se rexistrou a baixa e ata cando pode a familia dicir que é un erro.',
		),
		'matricula_baixa_anulada_aviso'    => array(
			'extraescolares',
			'Aviso á empresa: baixa anulada',
			'cando'         => 'Cando se anula unha baixa comunicada pola empresa porque a familia di que é un erro.',
			'destinatarios' => 'A empresa da actividade, en copia oculta (o correo vai dirixido á xunta).',
			'descricion'    => 'Di que a baixa quedou anulada e que a matrícula segue activa.',
		),
		'matricula_baixa_aviso'            => array(
			'extraescolares',
			'Aviso á empresa e ao comedor: baixa nun grupo',
			'cando'         => 'Cando se confirma a baixa dun alumno/a dun grupo que xa comezou.',
			'destinatarios' => 'A empresa da actividade e o comedor, en copia oculta (o correo vai dirixido á xunta).',
			'descricion'    => 'Datos do alumno/a e dos proxenitores e desde cando é efectiva a baixa.',
		),
	);

	/**
	 * The templates given, grouped and in the catalogue order (unknown ones last).
	 *
	 * @param  array<int|string,mixed> $ids Template ids (keys of the store).
	 * @return array<string,array{titulo:string,plantillas:array<string,string>}> group => title + (id => title)
	 */
	public static function agrupar( array $ids ): array {
		$ids    = array_map( 'strval', $ids );
		$todas  = self::todas();
		$out    = array();
		$grupos = self::GRUPOS;
		// 1.114.0 (paso 3): the groups of the modules that are on, before «Outros».
		$outros = array( 'outros' => $grupos['outros'] );
		unset( $grupos['outros'] );
		$grupos = $grupos + self::grupos_modulos() + $outros;
		foreach ( $grupos as $g => $titulo ) {
			$out[ $g ] = array( 'titulo' => $titulo, 'plantillas' => array() );
		}
		foreach ( $todas as $id => $def ) {
			if ( in_array( $id, $ids, true ) ) {
				$g = isset( $out[ $def[0] ] ) ? $def[0] : 'outros';
				$out[ $g ]['plantillas'][ $id ] = $def[1];
			}
		}
		foreach ( $ids as $id ) {
			if ( ! isset( $todas[ $id ] ) ) {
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
		return self::todas()[ $id ][1] ?? $id;
	}

	/**
	 * 1.114.0: everything the screen says about a template. An unknown one gets
	 * its code as the title and empty texts.
	 *
	 * @param  string $id Template id.
	 * @return array{grupo:string,titulo:string,cando:string,destinatarios:string,descricion:string}
	 */
	public static function ficha( string $id ): array {
		$def = self::todas()[ $id ] ?? null;
		if ( null === $def ) {
			return array( 'grupo' => 'outros', 'titulo' => $id, 'cando' => '', 'destinatarios' => '', 'descricion' => '' );
		}

		return array(
			'grupo'         => $def[0],
			'titulo'        => $def[1],
			'cando'         => $def['cando'],
			'destinatarios' => $def['destinatarios'],
			'descricion'    => $def['descricion'],
		);
	}

	/**
	 * 1.114.0: whether the template appears on the screen. Paso 3: the ones in
	 * OCULTAS_SE_ORIXINAL only when customised (the WordPress layer passes it:
	 * ANPA_Socios_Email_Template_Store::na_lista()).
	 *
	 * @param  string $id      Template id.
	 * @param  bool   $editada The template keeps a customised text.
	 * @return bool
	 */
	public static function visible( string $id, bool $editada = false ): bool {
		if ( in_array( $id, self::OCULTAS, true ) ) {
			return false;
		}
		return ! in_array( $id, self::OCULTAS_SE_ORIXINAL, true ) || $editada;
	}

	/**
	 * 1.114.0 (paso 3): the core catalogue plus the templates of the modules
	 * that are on (ANPA_Socios_Plantillas_Modulos; group = module id). A core
	 * id always keeps its own entry.
	 *
	 * @return array<string,array<int|string,string>>
	 */
	public static function todas(): array {
		if ( ! class_exists( 'ANPA_Socios_Plantillas_Modulos' ) ) {
			return self::PLANTILLAS;
		}
		return self::PLANTILLAS + ANPA_Socios_Plantillas_Modulos::catalogo();
	}

	/**
	 * Group headings of the modules that are on (module id => title).
	 *
	 * @return array<string,string>
	 */
	private static function grupos_modulos(): array {
		if ( ! class_exists( 'ANPA_Socios_Plantillas_Modulos' ) ) {
			return array();
		}
		return array_diff_key( ANPA_Socios_Plantillas_Modulos::grupos(), self::GRUPOS );
	}

	/**
	 * 1.114.0: the ids whose title, description, recipients or moment contain every
	 * word searched (case and accents do not matter). An empty search keeps
	 * them all. The order is kept.
	 *
	 * @param  array<int|string,mixed> $ids    Template ids.
	 * @param  string                  $buscar Text typed in the search box.
	 * @return array<int,string>
	 */
	public static function filtrar( array $ids, string $buscar ): array {
		$ids      = array_values( array_map( 'strval', $ids ) );
		$palabras = array_values( array_filter( preg_split( '/\s+/u', self::normalizar( $buscar ) ) ?: array(), static function ( string $p ): bool {
			return '' !== $p;
		} ) );
		if ( array() === $palabras ) {
			return $ids;
		}

		return array_values(
			array_filter(
				$ids,
				static function ( string $id ) use ( $palabras ): bool {
					$f     = self::ficha( $id );
					$texto = self::normalizar( $f['titulo'] . ' ' . $f['descricion'] . ' ' . $f['destinatarios'] . ' ' . $f['cando'] );
					foreach ( $palabras as $p ) {
						if ( false === strpos( $texto, $p ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}

	/**
	 * Lower case without the Galician/Spanish accents, for the search.
	 *
	 * @param  string $s Text.
	 * @return string
	 */
	public static function normalizar( string $s ): string {
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );

		return trim( strtr( $s, array( 'á' => 'a', 'à' => 'a', 'é' => 'e', 'è' => 'e', 'í' => 'i', 'ì' => 'i', 'ó' => 'o', 'ò' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c' ) ) );
	}
}
