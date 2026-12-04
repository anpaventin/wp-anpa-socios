<?php
/**
 * 1.112.0 (menu phase 2): Extraescolares registers itself in the core module
 * registry. 1.127.0: it has a switch like Collaborators (option
 * `anpa_extraescolares_activo`, default ON so existing sites keep working).
 * While off: no admin menu entry (the registry's neutral page answers the
 * old URL), no REST routes, the public shortcodes print the neutral message,
 * no hourly offers event and no Extraescolares tab or content in the members'
 * area. Nothing is deleted: tables and settings stay as they were.
 *
 * @since   1.112.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registration of the Extraescolares module.
 *
 * @since 1.112.0
 */
final class ANPA_Socios_Extraescolares_Modulo {

	/** Module id in the registry. */
	const ID = 'extraescolares';

	/** Admin page of the module. */
	const SLUG = 'anpa-socios-extraescolares';

	/** The switch (1.127.0). Never saved = on (the default). */
	const OPTION_ACTIVO = 'anpa_extraescolares_activo';

	/**
	 * Whether the module is on (default on; same rule as the registry).
	 *
	 * @return bool
	 */
	public static function activo(): bool {
		$v = get_option( self::OPTION_ACTIVO, null );
		if ( null === $v || false === $v || '' === $v ) {
			return true;
		}

		return '1' === (string) $v;
	}

	/**
	 * `anpa_socios_modulos_rexistrar`.
	 *
	 * @return void
	 */
	public static function rexistrar(): void {
		ANPA_Socios_Modulos::rexistrar(
			self::ID,
			array(
				'nome'          => static function () {
					return __( 'Extraescolares', 'anpa-socios' );
				},
				'descricion'    => static function () {
					return __( 'As actividades extraescolares: empresas, actividades, grupos e horarios, e as inscricións das familias socias coa súa lista de espera.', 'anpa-socios' );
				},
				'orde'          => 10,
				'opcion_activo' => self::OPTION_ACTIVO,
				'por_defecto'   => true,
				'recomendado'   => array(
					'valor'  => true,
					'motivo' => static function () {
						return __( 'É o que máis usan as familias e do que dependen as matrículas e os listados das empresas.', 'anpa-socios' );
					},
				),
				'pode_apagarse' => '__return_true',
				'ao_acender'    => array( __CLASS__, 'ao_acender' ),
				'ao_apagar'     => array( __CLASS__, 'ao_apagar' ),
				'taboas'        => array( __CLASS__, 'taboas' ),
				'opcions'       => array( __CLASS__, 'opcions' ),
				'menu'          => array( self::SLUG ),
				'axustes'       => array( __CLASS__, 'axustes' ),
			)
		);
	}

	/**
	 * Before the module is turned on: its hourly offers event.
	 *
	 * @return void
	 */
	public static function ao_acender(): void {
		ANPA_Socios_Extraescolar_Offers::programar();
	}

	/**
	 * After the module is turned off: no hourly offers event. Nothing else is
	 * touched (tables, settings and enrolments stay).
	 *
	 * @return void
	 */
	public static function ao_apagar(): void {
		ANPA_Socios_Extraescolar_Offers::desprogramar();
	}

	/**
	 * Tables of the module (listing only).
	 *
	 * @return array<int,string>
	 */
	public static function taboas(): array {
		return array(
			ANPA_Socios_DB::tabela_empresas(),
			ANPA_Socios_DB::tabela_actividades(),
			ANPA_Socios_DB::tabela_grupos(),
			ANPA_Socios_DB::tabela_matriculas(),
		);
	}

	/**
	 * Main options of the module (listing only).
	 *
	 * @return array<int,string>
	 */
	public static function opcions(): array {
		return array(
			self::OPTION_ACTIVO,
			ANPA_Socios_Config::OPTION_MODO_INSCRICION,
			ANPA_Socios_Config::OPTION_MATRICULA_AUTO,
			ANPA_Socios_Config::OPTION_MATRICULA_AUTO_HORAS,
			ANPA_Socios_Config::OPTION_COMEDOR_EMAIL,
			ANPA_Socios_Config::OPTION_EXTRAESCOLARES_URL,
			ANPA_Socios_Config::OPTION_DATA_INICIO_ACTIVIDADES,
			ANPA_Socios_Config::OPTION_DATA_REMATE_ACTIVIDADES,
			'anpa_socios_prazo_inicial',
		);
	}

	/**
	 * The module's settings catalogue with the current values.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function axustes(): array {
		return self::catalogo(
			array(
				'modo'          => ANPA_Socios_Config::modo_inscricion(),
				'auto'          => ANPA_Socios_Config::matricula_aprobacion_automatica(),
				'horas'         => ANPA_Socios_Config::matricula_aprobacion_horas(),
				'comedor'       => ANPA_Socios_Config::comedor_email(),
				'paxina'        => ANPA_Socios_Config::extraescolares_url(),
				'inicio'        => ANPA_Socios_Config::dia_mes_actividades( ANPA_Socios_Config::OPTION_DATA_INICIO_ACTIVIDADES ),
				'remate'        => ANPA_Socios_Config::dia_mes_actividades( ANPA_Socios_Config::OPTION_DATA_REMATE_ACTIVIDADES ),
				'horas_defecto' => ANPA_Socios_Config::MATRICULA_AUTO_HORAS_DEFAULT,
			),
			'admin_url'
		);
	}

	/**
	 * The catalogue (pure: values and the URL builder are given).
	 *
	 * @param  array<string,mixed> $v   Values (modo, auto, horas, comedor, paxina, inicio, remate, horas_defecto).
	 * @param  callable            $url Builds an admin URL from «admin.php?…».
	 * @return array<int,array<string,mixed>>
	 */
	public static function catalogo( array $v, callable $url ): array {
		$g       = static function ( string $k ) use ( $v ) {
			return array_key_exists( $k, $v ) ? $v[ $k ] : null;
		};
		$axustes = (string) call_user_func( $url, 'admin.php?page=' . self::SLUG . '&vista=axustes' );
		$prazos  = (string) call_user_func( $url, 'admin.php?page=' . self::SLUG . '&section=curso-prazos' );
		$grupo   = __( 'Extraescolares', 'anpa-socios' );
		// 1.113.0: the two switches of the automatic approval are saved by the
		// setters of the Extraescolares → Axustes form (same code as that form).
		$setter  = array( 'aplicar' => array( 'ANPA_Socios_Admin_Settings', 'aplicar_axuste' ) );
		$modo    = ANPA_Socios_Asistente::entrada( 'anpa_socios_modo_inscricion', $grupo, __( 'Como funcionan as inscricións', 'anpa-socios' ), __( 'Inscricións abertas todo o curso, ou un prazo libre en cada trimestre.', 'anpa-socios' ), 'seleccion', $g( 'modo' ), 'todo_curso', __( 'Abertas todo o curso é o máis sinxelo para as familias: só hai un prazo libre ao comezo para formar os grupos.', 'anpa-socios' ), $prazos );
		$modo['opcions'] = array(
			'todo_curso' => __( 'Inscricións abertas todo o curso', 'anpa-socios' ),
			'trimestral' => __( 'Por trimestres', 'anpa-socios' ),
		);

		return array(
			$modo,
			ANPA_Socios_Asistente::con( ANPA_Socios_Asistente::entrada( 'anpa_socios_matricula_aprobacion_auto', $grupo, __( 'Aprobación automática das inscricións', 'anpa-socios' ), __( 'Unha inscrición que ninguén revisou apróbase soa pasadas as horas indicadas.', 'anpa-socios' ), 'interruptor', $g( 'auto' ), false, __( 'Mellor que a xunta decida cada inscrición mentres poida; actívaa se a xunta non dá revisado a tempo.', 'anpa-socios' ), $axustes ), $setter ),
			ANPA_Socios_Asistente::con( ANPA_Socios_Asistente::entrada( 'anpa_socios_matricula_aprobacion_auto_horas', $grupo, __( 'Horas antes da aprobación automática', 'anpa-socios' ), __( 'Canto espera unha inscrición antes de aprobarse soa (só coa aprobación automática activada).', 'anpa-socios' ), 'numero', $g( 'horas' ), $g( 'horas_defecto' ), __( 'Un día dá tempo á xunta a mirala sen que a familia agarde demasiado.', 'anpa-socios' ), $axustes ), $setter ),
			ANPA_Socios_Asistente::entrada( 'anpa_socios_comedor_email', $grupo, __( 'Correo da persoa responsable do comedor', 'anpa-socios' ), __( 'Con este correo entra a conta do comedor e ve o alumnado inscrito.', 'anpa-socios' ), 'correo', $g( 'comedor' ), null, __( 'Só se o comedor necesita ver as listas; déixao baleiro se non.', 'anpa-socios' ), $axustes ),
			ANPA_Socios_Asistente::entrada( 'anpa_socios_extraescolares_url', $grupo, __( 'Páxina pública de extraescolares', 'anpa-socios' ), __( 'A páxina coa oferta e o horario, que vai no correo de inicio de curso.', 'anpa-socios' ), 'paxina', $g( 'paxina' ), null, __( 'Se queda baleira búscase a páxina que leva a oferta; pona só se tedes outra.', 'anpa-socios' ), $axustes ),
			ANPA_Socios_Asistente::entrada( 'anpa_socios_data_inicio_actividades', $grupo, __( 'Comezo das actividades', 'anpa-socios' ), __( 'O primeiro día das actividades (día e mes; o ano é o do curso).', 'anpa-socios' ), 'texto', $g( 'inicio' ), null, __( 'Depende do calendario que acorde a xunta coas empresas cada curso.', 'anpa-socios' ), $axustes ),
			ANPA_Socios_Asistente::entrada( 'anpa_socios_data_remate_actividades', $grupo, __( 'Remate das actividades', 'anpa-socios' ), __( 'O último día das actividades (día e mes; o ano é o do curso).', 'anpa-socios' ), 'texto', $g( 'remate' ), null, __( 'Depende do calendario que acorde a xunta coas empresas cada curso.', 'anpa-socios' ), $axustes ),
		);
	}
}

// The module hooks itself into the core registry (the core never names it).
if ( function_exists( 'add_action' ) ) {
	add_action( 'anpa_socios_modulos_rexistrar', array( 'ANPA_Socios_Extraescolares_Modulo', 'rexistrar' ) );
}
