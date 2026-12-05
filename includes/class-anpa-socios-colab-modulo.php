<?php
/**
 * 1.112.0 (menu phase 2): the collaborators network as an independent module.
 *
 * This class registers the module in the core registry (ANPA_Socios_Modulos)
 * and owns its boot: the hooks that the main plugin file used to wire, its
 * own hourly event, and its answers to the core hooks (junta notices, audit
 * labels, help section, pages that must not be cached, the card in the
 * members' area, the deletion of a family and the start of the course).
 *
 * - Always hooked (on or off): the shortcodes (they print a short neutral
 *   message or nothing while off), the admin-post handlers (they refuse
 *   while off), the REST routes (none is registered while off), the daily
 *   retention of the shops' data (runs from the core retention job while
 *   off) and the forgetting of a deleted family (data protection).
 * - Only while on: the menu entry, the hourly event, the notices, the audit
 *   labels, the help section, the no-cache pages and the members' card
 *   (every filter callback checks the state, so a switch in the same
 *   request is honoured).
 *
 * @since   1.112.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module registration and boot of the collaborators network.
 *
 * @since 1.112.0
 */
final class ANPA_Socios_Colab_Modulo {

	/** Module id in the registry. */
	const ID = 'colaboradores';

	/** The module's own hourly WP-Cron event. */
	const CRON_HOOK = 'anpa_colab_cada_hora';

	/** Version of the module wiring that last checked its event (autoloaded). */
	const OPTION_VERSION = 'anpa_colab_modulo_version';

	/** The wiring version (the one-time event set-up after an update). */
	const VERSION = '1.112.0';

	/** 1.109.0 junta notices of the network (ids kept). */
	const AVISO_SOLICITUDE = 'colab_solicitude';
	const AVISO_OFERTA     = 'colab_oferta';
	const AVISO_DATOS      = 'colab_datos';
	const AVISO_BAIXAS     = 'colab_baixas';
	const AVISO_CORREOS    = 'colab_correos';

	/** Readable audit actions of the module (moved from the core list). */
	const ETIQUETAS_AUDITORIA = array(
		'colab_activado'                 => 'Rede de colaboradores activada',
		'colab_desactivado'              => 'Rede de colaboradores desactivada',
		'colab_axustes'                  => 'Axustes da rede de colaboradores gardados',
		'comercio_activo'                => 'Comercio colaborador activado',
		'comercio_inactivo'              => 'Comercio colaborador desactivado',
		'oferta_aprobada'                => 'Oferta de colaborador aprobada (en vigor; anúnciase na seguinte publicación)',
		'proposta_aprobada'              => 'Datos de comercio colaborador aprobados',
		'proposta_rexeitada'             => 'Datos de comercio colaborador non aprobados',
		'qr_comercio_renovado'           => 'QR de caixa do comercio colaborador renovado',
		'carne_renovado'                 => 'Carné de socio/a renovado pola familia',
		'colab_publicacion'              => 'Publicación de ofertas de colaboradores',
		'colab_pub_axustes'              => 'Axustes da difusión das ofertas',
		'oferta_retirada'                => 'Oferta de colaborador retirada',
		'oferta_editada_xunta'           => 'Oferta de colaborador corrixida pola xunta',
		'oferta_recuperada'              => 'Oferta de colaborador recuperada pola xunta',
		'oferta_usos_renovados'          => 'Usos dunha oferta de colaborador renovados pola xunta',
		'acordo_publicado'               => 'Acordo de colaboración publicado (versión nova)',
		'aceptacion_rexistrada'          => 'Aceptación do acordo rexistrada pola xunta',
		'acordo_doc_gardado'             => 'Documento asinado do acordo de colaboración gardado',
		'acordo_doc_substituido'         => 'Documento asinado do acordo de colaboración substituído',
		'acordo_doc_visto'               => 'Documento asinado do acordo de colaboración descargado',
		'acordo_ligazon_gardada'         => 'Ligazón ao documento asinado do acordo de colaboración gardada',
		'contacto_colaborador'           => 'Contacto da captación pasado a establecemento colaborador',
		'adhesion_aberta'                => 'Formulario «Quero colaborar» aberto',
		'adhesion_pechada'               => 'Formulario «Quero colaborar» pechado',
		'solicitude_aprobada'            => 'Solicitude para colaborar aprobada',
		'solicitude_correccions'         => 'Correccións pedidas nunha solicitude para colaborar',
		'solicitude_editada'             => 'Solicitude para colaborar corrixida pola xunta',
		'solicitude_rexeitada'           => 'Solicitude para colaborar rexeitada',
		'remate_fixado'                  => 'Data de remate da colaboración cambiada',
		'comercio_baixa_xunta'           => 'Comercio colaborador dado de baixa pola xunta',
		'comercio_baixa_propia'          => 'Comercio colaborador dado de baixa a petición propia',
		'comercio_baixa_remate'          => 'Colaboración rematada pola data de fin',
		'comercio_reactivado'            => 'Comercio colaborador reactivado',
		'comercio_volta_ligazon'         => 'Comercio colaborador volveu á Rede coa ligazón do correo de comezo de curso',
		'correo_curso_alta'              => 'Comercio colaborador volve recibir o correo de comezo de curso',
		'correo_curso_baixa'             => 'Comercio colaborador deixou de recibir o correo de comezo de curso',
		'colab_curso_correo_activado'    => 'Envío automático do correo de comezo de curso aos colaboradores activado',
		'colab_curso_correo_desactivado' => 'Envío automático do correo de comezo de curso aos colaboradores desactivado',
		'colab_curso_enviado'            => 'Correo de comezo de curso enviado aos colaboradores',
		'comercio_eliminado_retencion'   => 'Comercio colaborador eliminado polo prazo de conservación (24 meses tras a baixa)',
		'comercio_depurado'              => 'Datos dun comercio dado de baixa pola xunta reducidos polo prazo de conservación',
		'mensaxe_rexeitamento_gardada'   => 'Mensaxe estándar de rexeitamento cambiada',
	);

	/** Shortcodes whose pages must never come from a page cache (1.104.0). */
	const SEN_CACHE = array( 'anpa_colaboradores_acceso', 'anpa_colaboradores_verificar', 'anpa_colaboradores_caixa' );

	// ── Registration and boot ──────────────────────────────────────────

	/**
	 * `anpa_socios_modulos_rexistrar`: registers the module and hooks it.
	 *
	 * @return void
	 */
	public static function rexistrar(): void {
		ANPA_Socios_Modulos::rexistrar(
			self::ID,
			array(
				'nome'          => static function () {
					return __( 'Colaboradores', 'anpa-socios' );
				},
				'descricion'    => static function () {
					return __( 'A rede de establecementos da contorna que fan vantaxes ás familias socias. Cada familia ten un carné na súa área e o comercio comproba con el que é socia.', 'anpa-socios' );
				},
				'orde'          => 20,
				'opcion_activo' => ANPA_Socios_Colab_DB::OPTION_ACTIVO,
				'por_defecto'   => false,
				'recomendado'   => array(
					'valor'  => false,
					'motivo' => static function () {
						return __( 'Actívao cando a xunta teña algúns establecementos dispostos a colaborar; antes non achega nada. O acordo de colaboración publícase despois, dentro do módulo, e o formulario «Quero colaborar» queda pechado ata entón.', 'anpa-socios' );
					},
				),
				'pode_apagarse' => '__return_true',
				'ao_acender'    => array( __CLASS__, 'ao_acender' ),
				'ao_apagar'     => array( __CLASS__, 'ao_apagar' ),
				'taboas'        => array( __CLASS__, 'taboas' ),
				'opcions'       => array( __CLASS__, 'opcions' ),
				'menu'          => array( ANPA_Socios_Colab_Service::ADMIN_SLUG ),
				'axustes'       => array( __CLASS__, 'axustes' ),
			)
		);
		self::conectar();
	}

	/**
	 * Every hook of the module (formerly in the main plugin file).
	 *
	 * @return void
	 */
	private static function conectar(): void {
		ANPA_Socios_Colab_Page::register();
		ANPA_Socios_Colab_Admin::register();
		if ( class_exists( 'ANPA_Socios_Colab_Captacion_Admin' ) ) {
			ANPA_Socios_Colab_Captacion_Admin::register();
		}
		ANPA_Socios_Colab_Publicacion::register();
		// 1.115.0: «Materiais» (the window badge), a tab of its own.
		if ( class_exists( 'ANPA_Socios_Colab_Materiais' ) ) {
			ANPA_Socios_Colab_Materiais::register();
		}
		// 1.109.0: the cached directory shows «Quero colaborar» only while the form is open.
		add_action( 'add_option_' . ANPA_Socios_Colab_Captacion::OPTION_ABERTO, array( 'ANPA_Socios_Colab_Service', 'limpar_cache' ), 10, 0 );
		add_action( 'update_option_' . ANPA_Socios_Colab_Captacion::OPTION_ABERTO, array( 'ANPA_Socios_Colab_Service', 'limpar_cache' ), 10, 0 );
		// Registers nothing while the module is off.
		add_action( 'rest_api_init', array( 'ANPA_Socios_Colab_REST', 'register_routes' ) );

		add_action( 'admin_init', array( __CLASS__, 'admin_init' ) );
		add_action( 'init', array( __CLASS__, 'actualizar' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cada_hora' ) );
		add_action( 'anpa_socios_activar_plugin', array( __CLASS__, 'asegurar_cron' ) );
		add_action( 'anpa_socios_desactivar_plugin', array( __CLASS__, 'desprogramar' ) );
		add_action( 'anpa_socios_modulo_cambiado', array( __CLASS__, 'ao_cambiar' ), 10, 2 );
		// 1.115.0: after a restored backup the event follows the restored switch at once.
		add_action( 'anpa_socios_copia_restaurada', array( __CLASS__, 'copia_restaurada' ), 10, 0 );
		// Data protection and retention: on or off.
		add_action( 'anpa_socios_antes_eliminar_familia', array( __CLASS__, 'esquecer_familia' ) );
		// 1.117.0: the full wipe takes the shops' unapproved images out of the
		// media library too (the core announces it before dropping the tables).
		add_action( 'anpa_socios_antes_borrar_todo', array( 'ANPA_Socios_Colab_Service', 'borrar_imaxes_sen_aprobar' ), 10, 0 );
		add_action( ANPA_Socios_Retencion_Service::CRON_HOOK, array( __CLASS__, 'retencion_diaria' ), 20 );
		// Extraescolares tells when the start of the course is notified.
		add_action( 'anpa_socios_curso_notificado', array( 'ANPA_Socios_Colab_Curso', 'rexistrar_notificado' ) );

		add_filter( 'anpa_socios_avisos_xunta_catalogo', array( __CLASS__, 'avisos_xunta_catalogo' ) );
		add_filter( 'anpa_socios_auditoria_etiquetas', array( __CLASS__, 'auditoria_etiquetas' ) );
		add_filter( 'anpa_socios_axuda_seccions', array( __CLASS__, 'axuda_seccions' ) );
		add_filter( 'anpa_socios_paxinas_sen_cache', array( __CLASS__, 'paxinas_sen_cache' ) );
		add_filter( 'anpa_socios_area_seccions', array( __CLASS__, 'area_seccions' ) );
		// 1.114.0 (paso 3): the network's emails as templates (the seam lists
		// and sends them only while the module is on).
		add_filter( ANPA_Socios_Plantillas_Modulos::FILTRO, array( 'ANPA_Socios_Colab_Plantillas', 'engadir' ) );
	}

	/**
	 * @return bool Whether the module is on.
	 */
	private static function activo(): bool {
		return ANPA_Socios_Colab_DB::activo();
	}

	// ── Switch ─────────────────────────────────────────────────────────

	/**
	 * Before the module is turned on: its tables and its hourly event.
	 *
	 * @return void
	 */
	public static function ao_acender(): void {
		ANPA_Socios_Colab_DB::instalar();
		self::programar();
	}

	/**
	 * After the module is turned off: no hourly event.
	 *
	 * @return void
	 */
	public static function ao_apagar(): void {
		self::desprogramar();
	}

	/**
	 * `anpa_socios_modulo_cambiado`: the cached directory page changes with
	 * the state (list or neutral message).
	 *
	 * @param  string $id Module id.
	 * @param  bool   $on Whether it is on now.
	 * @return void
	 */
	public static function ao_cambiar( $id, $on = false ): void {
		unset( $on );
		if ( self::ID === $id ) {
			// The switch is stored by now: the event is put as the new state asks
			// (ao_acender schedules it while the option still says «off», and
			// another request could remove it in between).
			self::asegurar_cron();
			ANPA_Socios_Colab_Service::limpar_cache();
		}
	}

	/**
	 * `anpa_socios_copia_restaurada` (1.115.0): a backup was restored. The
	 * full wipe before it removed the hourly event and the restored settings
	 * may have turned the module back on; actualizar() does nothing (same
	 * wiring version) and admin_init only runs on the next admin page, so the
	 * event is put right here, in the same request: exactly one while the
	 * module is on, none while it is off.
	 *
	 * The restore writes the switch with plain SQL inside its transaction and
	 * drops the cached copies itself; the cached copy of the switch is dropped
	 * again here so activo() reads the restored value whatever ran in between.
	 *
	 * @return void
	 */
	public static function copia_restaurada(): void {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( ANPA_Socios_Colab_DB::OPTION_ACTIVO, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
		self::asegurar_cron();
		// The public directory page may be cached with the state before the restore.
		ANPA_Socios_Colab_Service::limpar_cache();
	}

	/**
	 * Tables of the module (for listings; the backup and the wipe name them
	 * themselves).
	 *
	 * @return array<int,string>
	 */
	public static function taboas(): array {
		return array(
			ANPA_Socios_Colab_DB::comercios(),
			ANPA_Socios_Colab_DB::ofertas(),
			ANPA_Socios_Colab_DB::sesions(),
			ANPA_Socios_Colab_DB::codigos(),
			ANPA_Socios_Colab_DB::carnes(),
			ANPA_Socios_Colab_DB::usos(),
			ANPA_Socios_Colab_DB::familias(),
			ANPA_Socios_Colab_DB::consultas(),
			ANPA_Socios_Colab_DB::acordos(),
			ANPA_Socios_Colab_DB::solicitudes(),
			ANPA_Socios_Colab_DB::contactos(),
		);
	}

	/**
	 * Main options of the module.
	 *
	 * @return array<int,string>
	 */
	public static function opcions(): array {
		return array(
			ANPA_Socios_Colab_DB::OPTION_ACTIVO,
			ANPA_Socios_Colab_DB::VERSION_OPTION,
			ANPA_Socios_Colab_DB::OPTION_HORAS,
			ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS,
			ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES,
			ANPA_Socios_Colab_DB::OPTION_LOGO_CARNE,
			ANPA_Socios_Colab_Captacion::OPTION_ABERTO,
			ANPA_Socios_Colab_Captacion::OPTION_REXEITAMENTO,
			ANPA_Socios_Colab_Curso::OPTION_ACTIVADO,
			ANPA_Socios_Colab_Curso::OPTION_AVISADO,
			ANPA_Socios_Colab_Curso::OPTION_NOTIFICADO,
			ANPA_Socios_Colab_Publicacion::OPT_MODO,
			self::OPTION_VERSION,
		);
	}

	// ── The hourly event ───────────────────────────────────────────────

	/**
	 * admin_init: the tables (only once it is on) and the event check.
	 *
	 * 1.117.0: only for an administrator. admin-post.php and admin-ajax.php
	 * fire admin_init for anonymous visitors too; the update of the schema
	 * and of the event after a plugin update is covered for everyone by
	 * actualizar() on init, and the public reads and the hourly job call
	 * ANPA_Socios_Colab_DB::asegurar() themselves.
	 *
	 * @return void
	 */
	public static function admin_init(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( self::activo() ) {
			ANPA_Socios_Colab_DB::instalar();
			// 1.117.0, once: contacts left «Colaborador» by a shop that had already left.
			ANPA_Socios_Colab_Captacion::arranxar_contactos_baixas();
		}
		self::asegurar_cron();
	}

	/**
	 * init: once after an update (also on a cron-only request), the event
	 * is set up — a 1.111.0 site with the module on gets exactly one.
	 *
	 * @return void
	 */
	public static function actualizar(): void {
		if ( self::VERSION === (string) get_option( self::OPTION_VERSION, '' ) ) {
			return;
		}
		self::esquema_ao_dia();
		self::asegurar_cron();
		// Recorded only when the event is as it must be: if scheduling failed,
		// the next request tries again (a site with no admin traffic too).
		$n = ANPA_Socios_Modulos_Regras::eventos( function_exists( '_get_cron_array' ) ? (array) _get_cron_array() : array(), self::CRON_HOOK );
		if ( ( self::activo() ? 1 : 0 ) === $n ) {
			update_option( self::OPTION_VERSION, self::VERSION, true );
		}
	}

	/**
	 * Brings the module's tables to the current schema when they exist at an
	 * older one. With the module off nothing else does it, and the retention
	 * purge and «forget a family» only act on the current schema. Never
	 * creates the tables of a module that was never turned on.
	 *
	 * @return void
	 */
	private static function esquema_ao_dia(): void {
		$v = (string) get_option( ANPA_Socios_Colab_DB::VERSION_OPTION, '' );
		if ( '' !== $v && ANPA_Socios_Colab_DB::DB_VERSION !== $v ) {
			ANPA_Socios_Colab_DB::instalar();
		}
	}

	/**
	 * Exactly one hourly event while the module is on, none while it is off
	 * (extra copies, e.g. from two requests at the same time, are removed).
	 *
	 * @return void
	 */
	public static function asegurar_cron(): void {
		if ( self::activo() ) {
			self::programar();
		} else {
			self::desprogramar();
		}
	}

	/**
	 * Schedules the hourly event once (whatever the state: called from
	 * ao_acender before the option is stored).
	 *
	 * @return void
	 */
	private static function programar(): void {
		if ( ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		$n = ANPA_Socios_Modulos_Regras::eventos( function_exists( '_get_cron_array' ) ? _get_cron_array() : array(), self::CRON_HOOK );
		$a = ANPA_Socios_Modulos_Regras::accion_cron( true, $n );
		if ( 'reprogramar' === $a ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
		if ( 'programar' === $a || 'reprogramar' === $a ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Removes every copy of the hourly event (turning off, plugin deactivation).
	 *
	 * @return void
	 */
	public static function desprogramar(): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * The hourly work (until 1.111.0 it hung from the extracurricular hourly
	 * job): automatic approvals and clean-up, then the publication, so what
	 * was approved in this tick goes out too.
	 *
	 * @return void
	 */
	public static function cada_hora(): void {
		if ( ! self::activo() ) {
			return;
		}
		ANPA_Socios_Colab_Service::aprobar_vencidas();
		ANPA_Socios_Colab_Publicacion::executar_se_toca();
	}

	/**
	 * Daily core retention job: while the module is off (no hourly event) the
	 * shops' data are still purged 24 months after their removal, and the
	 * expired sessions, codes and old card checks are removed. Nothing is
	 * sent (with the module off, limpar_caducados() ends no collaboration and
	 * sends no course email). With the module on, the hourly event does it.
	 *
	 * @return void
	 */
	public static function retencion_diaria(): void {
		if ( self::activo() ) {
			return;
		}
		self::esquema_ao_dia();
		ANPA_Socios_Colab_DB::limpar_caducados(); // Returns at once unless the tables are at the current schema.
	}

	/**
	 * `anpa_socios_antes_eliminar_familia` (on or off: data protection): the
	 * family's card, uses and card checks are forgotten. Only when the
	 * module's tables are at the current schema: nothing is created from
	 * here, because a schema change would end the caller's transaction.
	 *
	 * @param  int $familia_id Family id.
	 * @return void
	 */
	public static function esquecer_familia( $familia_id ): void {
		if ( ANPA_Socios_Colab_DB::DB_VERSION !== (string) get_option( ANPA_Socios_Colab_DB::VERSION_OPTION, '' ) ) {
			return;
		}
		ANPA_Socios_Colab_Service::esquecer_familia( (int) $familia_id );
	}

	// ── Answers to the core hooks ──────────────────────────────────────

	/**
	 * The junta notices of the network (Axustes xerais → Correos e avisos).
	 * Telegram only ever gets a fixed title and a line without names.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function avisos_xunta(): array {
		$ambos = array( ANPA_Socios_Avisos_Xunta::CORREO => true, ANPA_Socios_Avisos_Xunta::TELEGRAM => true );
		return array(
			self::AVISO_SOLICITUDE => array(
				'grupo'       => ANPA_Socios_Avisos_Xunta::GRUPO_APROBACIONS,
				'titulo'      => __( 'Nova solicitude dun establecemento para colaborar', 'anpa-socios' ),
				'descricion'  => __( 'Un establecemento enviou o formulario «Quero colaborar» e confirmou o seu correo.', 'anpa-socios' ),
				'correo_fixo' => false,
				'por_defecto' => $ambos,
			),
			self::AVISO_OFERTA     => array(
				'grupo'       => ANPA_Socios_Avisos_Xunta::GRUPO_APROBACIONS,
				'titulo'      => __( 'Vantaxe dun establecemento colaborador pendente de aprobar', 'anpa-socios' ),
				'descricion'  => __( 'Un establecemento creou ou cambiou unha vantaxe.', 'anpa-socios' ),
				'correo_fixo' => false,
				'por_defecto' => $ambos,
			),
			self::AVISO_DATOS      => array(
				'grupo'       => ANPA_Socios_Avisos_Xunta::GRUPO_APROBACIONS,
				'titulo'      => __( 'Datos ou logo dun establecemento colaborador pendentes de aprobar', 'anpa-socios' ),
				'descricion'  => __( 'Un establecemento cambiou os seus datos ou o seu logo.', 'anpa-socios' ),
				'correo_fixo' => false,
				'por_defecto' => $ambos,
			),
			self::AVISO_BAIXAS     => array(
				'grupo'       => ANPA_Socios_Avisos_Xunta::GRUPO_INFORMACION,
				'titulo'      => __( 'Baixas e voltas de establecementos colaboradores', 'anpa-socios' ),
				'descricion'  => __( 'Cando un establecemento se dá de baixa, remata pola súa data de fin, volve á Rede ou cambia a data, e cando a xunta o dá de baixa ou o reactiva.', 'anpa-socios' ),
				'correo_fixo' => false,
				'por_defecto' => $ambos,
			),
			self::AVISO_CORREOS    => array(
				'grupo'       => ANPA_Socios_Avisos_Xunta::GRUPO_INFORMACION,
				'titulo'      => __( 'Publicacións e correos da Rede de colaboradores', 'anpa-socios' ),
				'descricion'  => __( 'Unha liña de resumo cando sae a publicación das vantaxes, o correo ás familias ou o correo de comezo de curso aos establecementos.', 'anpa-socios' ),
				'correo_fixo' => false,
				'por_defecto' => array( ANPA_Socios_Avisos_Xunta::CORREO => false, ANPA_Socios_Avisos_Xunta::TELEGRAM => true ),
			),
		);
	}

	/**
	 * `anpa_socios_avisos_xunta_catalogo`.
	 *
	 * @param  mixed $catalogo Catalogue so far.
	 * @return mixed
	 */
	public static function avisos_xunta_catalogo( $catalogo ) {
		return self::activo() && is_array( $catalogo ) ? $catalogo + self::avisos_xunta() : $catalogo;
	}

	/**
	 * `anpa_socios_auditoria_etiquetas`.
	 *
	 * @param  mixed $etiquetas Labels so far.
	 * @return mixed
	 */
	public static function auditoria_etiquetas( $etiquetas ) {
		// Whatever the module state: they only name what already happened, and
		// the audit log of a module that was turned off must stay readable.
		return is_array( $etiquetas ) ? $etiquetas + self::ETIQUETAS_AUDITORIA : $etiquetas;
	}

	/**
	 * `anpa_socios_paxinas_sen_cache`.
	 *
	 * @param  mixed $shortcodes Shortcodes so far.
	 * @return mixed
	 */
	public static function paxinas_sen_cache( $shortcodes ) {
		return self::activo() && is_array( $shortcodes ) ? array_merge( $shortcodes, self::SEN_CACHE ) : $shortcodes;
	}

	/**
	 * `anpa_socios_axuda_seccions`: the module's section of the Axuda page,
	 * after Extraescolares.
	 *
	 * @param  mixed $seccions Sections so far.
	 * @return mixed
	 */
	public static function axuda_seccions( $seccions ) {
		if ( ! self::activo() || ! is_array( $seccions ) ) {
			return $seccions;
		}
		// 1.119.0: the junta's procedure goes first (sections with the same
		// `despois` are printed in the order they are added); the reference follows.
		if ( class_exists( 'ANPA_Socios_Colab_Procedemento' ) ) {
			$seccions[ ANPA_Socios_Colab_Procedemento::ID ] = array(
				'titulo'  => __( 'Rede de colaboradores: procedemento para a xunta directiva', 'anpa-socios' ),
				'despois' => 'extraescolares',
				'render'  => array( 'ANPA_Socios_Colab_Procedemento', 'render' ),
			);
		}
		$seccions[ self::ID ] = array(
			'titulo'  => __( 'Rede de colaboradores: comercios, vantaxes e carné', 'anpa-socios' ),
			'despois' => 'extraescolares',
			'render'  => array( __CLASS__, 'render_axuda' ),
		);
		// 1.116.0: the families' part of the manual, right after «Manual das familias».
		$seccions[ self::ID . '-carne' ] = array(
			'titulo'  => __( 'Manual das familias: o carné de socio/a', 'anpa-socios' ),
			'despois' => 'manual-familias',
			'render'  => array( __CLASS__, 'render_axuda_familias' ),
		);

		return $seccions;
	}

	/**
	 * `anpa_socios_area_seccions`: the family's member card in the members'
	 * area (drawn by area.js), with the QR generator and the module styles.
	 *
	 * @param  mixed $seccions Sections so far.
	 * @return mixed
	 */
	public static function area_seccions( $seccions ) {
		if ( ! self::activo() || ! is_array( $seccions ) ) {
			return $seccions;
		}
		// 1.130.0: colab.css (62 KB) and the QR generator are not enqueued with the page:
		// area.js loads them when the card is first opened (data-lazy-carne-*).
		$seccions['carne'] = array(
			'atributos' => array(
				'data-lazy-carne-css'    => ANPA_Socios_Assets::url_diferida( 'assets/css/colab.css' ),
				'data-lazy-carne-js'     => ANPA_Socios_Assets::url_diferida( 'assets/js/vendor/qrcode-generator.js' ),
				'data-carne-url'         => rest_url( 'anpa-socios/v1/area/carne' ),
				// 1.105.0: published offers with what the family has left, renewing the card and the weekly email.
				'data-carne-ofertas-url' => rest_url( 'anpa-socios/v1/area/carne/ofertas' ),
				'data-carne-renovar-url' => rest_url( 'anpa-socios/v1/area/carne/renovar' ),
				'data-carne-correo-url'  => rest_url( 'anpa-socios/v1/area/carne/correo' ),
			),
			'scripts'   => array(),
			'html'      => self::html_carne(),
		);

		return $seccions;
	}

	/**
	 * The card panel of the members' area (moved from the area page).
	 *
	 * @return string Escaped HTML.
	 */
	private static function html_carne(): string {
		// 1.127.0: the link to the public directory of the shops (when there is a page for it).
		$directorio = ANPA_Socios_Colab_Page::url_directorio();
		$ligazon    = '' !== $directorio
			? '<p class="anpa-carne-directorio"><a href="' . esc_url( $directorio ) . '">' . esc_html__( 'Ver todos os establecementos colaboradores', 'anpa-socios' ) . '</a></p>'
			: '';

		return '<!-- 1.105.0: the family\'s permanent member card for the partner shops (drawn by area.js). -->'
			. '<section class="anpa-area-panel-carne" data-panel-carne-section>'
			. '<h3>' . esc_html__( 'O meu carné de socio/a', 'anpa-socios' ) . '</h3>'
			. '<p class="anpa-area-muted">' . esc_html__( 'Ensínao nos establecementos colaboradores (no móbil ou impreso) para gozar das vantaxes. O establecemento só ve que sodes unha familia socia e as vantaxes que vos quedan: non recibe o voso nome nin ningún outro dato.', 'anpa-socios' ) . '</p>'
			. '<div class="anpa-carne" data-panel-carne aria-live="polite"></div>'
			. '<div class="anpa-area-actions" data-carne-accions hidden>'
			. '<button type="button" class="anpa-area-secondary" data-action="carne-descargar">' . esc_html__( 'Descargar carné', 'anpa-socios' ) . '</button>'
			. '<button type="button" class="anpa-area-secondary" data-action="carne-imprimir">' . esc_html__( 'Imprimir', 'anpa-socios' ) . '</button>'
			. '<button type="button" class="anpa-area-secondary anpa-area-danger" data-action="carne-renovar">' . esc_html__( 'Renovar carné', 'anpa-socios' ) . '</button>'
			. '</div>'
			. '<div class="anpa-area-actions" data-carne-cargar hidden>'
			. '<button type="button" class="anpa-area-secondary" data-action="carne">' . esc_html__( 'Amosar o carné', 'anpa-socios' ) . '</button>'
			. '</div>'
			. '<p class="anpa-carne-correo" data-carne-correo-campo hidden>'
			. '<input type="checkbox" id="anpa-carne-correo" data-carne-correo>'
			. '<label for="anpa-carne-correo">' . esc_html__( 'Recibir por correo as vantaxes dos establecementos colaboradores', 'anpa-socios' ) . '</label>'
			. '</p>'
			. '<div class="anpa-carne-ofertas" data-carne-ofertas hidden></div>'
			. $ligazon
			. '</section>';
	}

	/**
	 * The body of the module's help section (the core prints the frame and
	 * the title). Moved from the Axuda page in 1.112.0.
	 *
	 * @return void
	 */
	public static function render_axuda(): void {
		$li = static function ( string $text ): void { echo '<li>' . esc_html( $text ) . '</li>'; };
		$p  = static function ( string $text ): void { echo '<p>' . esc_html( $text ) . '</p>'; };
		$h3 = static function ( string $text ): void { echo '<h3>' . esc_html( $text ) . '</h3>'; };
		$p( __( 'Establecementos da contorna que ofrecen vantaxes ás familias socias. Xestiónase en ANPA → Colaboradores, en pestanas que seguen a orde do proceso (Resumo, Captación, Establecementos, Vantaxes, Difusión, Usos e consultas, Materiais e Axustes), e acéndese ou apágase en Axustes xerais → Módulos (os datos consérvanse mentres está apagado). A adhesión dos comercios é gratuíta: sen cotas, comisións nin doazóns.', 'anpa-socios' ) );
		// 1.116.0: the whole process, one line per step with its tab.
		$h3( __( 'O proceso completo, paso a paso', 'anpa-socios' ) );
		echo '<ol>';
		$li( __( 'Contacto: a xunta fala co establecemento e anótao en Captación → Contactos.', 'anpa-socios' ) );
		$li( __( 'Alta e acordo: o establecemento envía o formulario «Quero colaborar» (chega a Captación → Solicitudes) ou a xunta dáo de alta en Establecementos («Engadir comercio», ou «Pasar a establecemento colaborador» dende Contactos). O acordo acéptase na web ou en papel (columna «Acordo» de Establecementos).', 'anpa-socios' ) );
		$li( __( 'Datos e vantaxes: o establecemento completa os seus datos e crea as vantaxes no seu panel; a xunta apróbaos en Establecementos e en Vantaxes.', 'anpa-socios' ) );
		$li( __( 'Distintivo: a xunta entrégalle o distintivo «Establecemento colaborador» (Materiais).', 'anpa-socios' ) );
		$li( __( 'Difusión: as vantaxes anúncianse na web e, se toca, por correo ás familias (Difusión).', 'anpa-socios' ) );
		$li( __( 'Uso: a familia ensina o carné e o establecemento escanéao co móbil (ver «Carné e comprobación no comercio»).', 'anpa-socios' ) );
		$li( __( 'Seguimento: consultas e usos en Usos e consultas, correo de comezo de curso en Axustes, e datas «Colabora ata» e baixas en Establecementos.', 'anpa-socios' ) );
		echo '</ol>';
		// 1.119.0: the full procedure is its own section, right before this one.
		if ( class_exists( 'ANPA_Socios_Colab_Procedemento' ) ) {
			echo '<p>' . esc_html__( 'Cada paso, explicado e coas incidencias habituais, está no procedemento para a xunta directiva, xusto antes desta sección.', 'anpa-socios' ) . ' <a href="#' . esc_attr( ANPA_Socios_Colab_Procedemento::ID ) . '">' . esc_html__( 'Ver o procedemento', 'anpa-socios' ) . '</a></p>';
		}
		$h3( __( 'Que hai en cada pestana', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'Resumo: o que agarda pola xunta (solicitudes, vantaxes e datos por aprobar, vantaxes sen anunciar e a próxima publicación), cada cousa coa ligazón á pestana onde se resolve, e catro cifras: establecementos activos, vantaxes en vigor e consultas e usos dos últimos 30 días.', 'anpa-socios' ) );
		$li( __( 'Establecementos: os datos que enviaron os establecementos pendentes de aprobar, a lista cos seus acordos, a baixa e a reactivación, e o formulario para engadir ou editar un establecemento.', 'anpa-socios' ) );
		$li( __( 'Vantaxes: as pendentes de aprobar, o formulario para corrixir ou recuperar unha, a lista de todas e «Renovar usos».', 'anpa-socios' ) );
		$li( __( 'Axustes: aprobación automática (24 horas por defecto; 0 = só a man), horas que dura a caixa aberta nun dispositivo (12 por defecto), meses que se conservan as consultas do carné (24 por defecto; 0 = sempre), logo do carné (0 = o logo do sitio), acordo de colaboración e «Admitir solicitudes pola web», mensaxe estándar de rexeitamento, correo de comezo de curso aos establecementos, textos dos materiais e as páxinas que precisa o módulo.', 'anpa-socios' ) );
		echo '</ul>';
		$h3( __( 'Comercios e vantaxes', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'A xunta dá de alta o comercio co nome, o correo de acceso e, se quere, a categoría; coa casa «Enviarlle o correo de benvida» marcada (vén así), o comercio recibe o correo de benvida coa ligazón ao seu panel e á axuda. O comercio entra no seu panel cun código que recibe por correo, completa os seus datos e sobe o logo; eses cambios quedan pendentes ata que a xunta os aproba (ou apróbanse sós ás horas configuradas; 0 = só a man).', 'anpa-socios' ) );
		// 1.119.0: the help inside the shop's panel and what of its data is public.
		$li( __( 'O panel do establecemento ten un menú coas súas seccións (os seus datos, as ofertas, a colaboración, o QR da caixa, os materiais e a axuda) e amosa unha cada vez. A pestana «Axuda» explica paso a paso como funciona; ábrese soa mentres o establecemento non ten ningunha vantaxe, e o correo de benvida leva a ela.', 'anpa-socios' ) );
		$li( __( 'Do establecemento publícanse o nome, o logo, a categoría, a descrición, a web, o Instagram e as vantaxes. O teléfono, o enderezo e o correo só se publican (no botón de contacto da páxina de establecementos, no carné, na entrada da web e no correo ás familias) se o establecemento o marca no seu panel ou a xunta en Establecementos; veñen desmarcados. A persoa de contacto nunca se publica.', 'anpa-socios' ) );
		$li( __( 'O caso habitual é un desconto permanente e sen límite de usos: o comercio escolle o tipo (porcentaxe, euros, prezo especial, agasallo ou outra vantaxe), pon o valor, un título e unha descrición breve. En «Máis opcións» pode poñer datas, un límite de usos por familia (un uso ao día, ou un número de usos en total), se é acumulable e unha imaxe.', 'anpa-socios' ) );
		$li( __( 'Unha vantaxe aprobada está en vigor dende ese momento e aparece na páxina de establecementos colaboradores. O anuncio (entrada na web e, se está activado, correo ás familias) é independente: depende da difusión (ver máis abaixo).', 'anpa-socios' ) );
		$li( __( 'A xunta pode corrixir, retirar ou recuperar calquera vantaxe. «Renovar usos» devolve ás familias os usos dunha vantaxe con límite sen borrar o historial; editar unha vantaxe nunca reinicia os usos.', 'anpa-socios' ) );
		// 1.120.0: an approved advantage edited by the shop stays in force until the changes are approved.
		$li( __( 'Se un establecemento edita unha vantaxe en vigor, as familias seguen véndoa como estaba e os cambios quedan pendentes en Vantaxes («Cambios pendentes de aprobación»), campo a campo. Ao aprobalos pasan a ser a vantaxe en vigor (mesma vantaxe e mesmos usos: aprobar non renova os usos e o límite novo cóntase sobre os usos xa feitos); se non se aproban, o establecemento recibe o motivo e a vantaxe segue como estaba. A aprobación automática tamén lles chega. O establecemento pode retirar xa a versión en vigor mentres agarda.', 'anpa-socios' ) );
		echo '</ul>';
		// 1.116.0: the public page and the module's shortcodes.
		$h3( __( 'Páxina pública e shortcodes', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'A páxina de establecementos colaboradores amosa cada establecemento coas súas vantaxes en vigor, cun buscador e botóns por categoría. Cada establecemento leva o logo ao lado do nome, a categoría nunha etiqueta pequena e o nome enlazado á súa web, se a ten. Cada vantaxe di se é «Vantaxe permanente» ou unha promoción con data de fin. Mentres o formulario «Quero colaborar» está aberto, debaixo aparece «Tes un negocio? Quero colaborar».', 'anpa-socios' ) );
		$li( __( 'Shortcodes: [anpa_colaboradores] (a páxina de establecementos colaboradores), [anpa_colaboradores_acceso] (o panel de cada establecemento), [anpa_colaboradores_caixa] (a caixa, onde se comproba o carné; [anpa_colaboradores_verificar] é o nome antigo e amosa o mesmo) e [anpa_colaboradores_adhesion] (o formulario «Quero colaborar»). Axustes → «Páxinas» avisa se falta a páxina de establecementos, a do panel ou a da caixa.', 'anpa-socios' ) );
		echo '</ul>';
		$h3( __( 'Captación: «Quero colaborar», acordo e contactos', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'O acordo de colaboración publícase en Axustes → «Acordo de colaboración». Cada vez que se cambia créase unha versión nova; os establecementos que xa aceptaron seguen coa súa e non teñen que aceptar de novo. En «Establecementos» vese que versión aceptou cada un.', 'anpa-socios' ) );
		$li( __( 'O texto do acordo escríbese sen formato, pero amósase ordenado: a primeira liña é o título e cada liña que empeza por «1. Título.» é unha cláusula co número e o título en negra. Para poñer en negra outra parte, ponlle dous asteriscos a cada lado (**así**). «Ver como quedará», debaixo do texto, ensina o resultado antes de publicalo.', 'anpa-socios' ) );
		$li( __( 'Mentres non hai acordo publicado, o formulario vén cuberto cun texto proposto, que se pode cambiar como se queira; «Restablecer o texto orixinal» volve poñelo no formulario en calquera momento (sen publicar nada ata que se preme «Publicar»). O texto pode levar os datos da ANPA como variables: {{anpa_nome}}, {{anpa_correo}}, {{anpa_nif}}, {{anpa_enderezo}}, {{anpa_rexistro}} e {{anpa_datos}} (o NIF, o rexistro e o enderezo nunha frase detrás do nome). Debaixo do texto está cada variable co seu valor; os datos cóbrense en Axustes xerais → Asociación.', 'anpa-socios' ) );
		$li( __( 'As variables substitúense ao publicar: a versión publicada queda co texto dese momento, que é o que aceptan os establecementos, aínda que despois cambien os datos. Non se publica se falta algún dato que usa o texto (con {{anpa_datos}}, o NIF e o enderezo; os datos de rexistro son opcionais) ou se hai unha variable que non existe. Se despois cambian os datos da ANPA, a pantalla avísao: para que o acordo os recolla, publica unha versión nova.', 'anpa-socios' ) );
		$li( __( 'O formulario público «Quero colaborar» (shortcode [anpa_colaboradores_adhesion]) está pechado ata que hai un acordo publicado e a xunta marca «Admitir solicitudes pola web». O establecemento cobre os seus datos, di que vantaxe ofrecería, acepta o acordo e confirma o seu correo cun código.', 'anpa-socios' ) );
		$li( __( 'Protección contra bots e spam, sen CAPTCHA nin servizos externos: un campo trampa invisible, un tempo mínimo para encher o formulario, límites por conexión, por correo e para todo o sitio (20 solicitudes por hora e 60 ao día; ao pasalos o formulario queda en pausa e a xunta recibe un aviso), a confirmación do correo cun código antes de que a xunta vexa nada, e o rexeitamento de textos con moitas ligazóns, código HTML, o mesmo texto en todos os campos ou nomes sen letras. Se aínda así chega spam, pecha o formulario en Axustes → «Admitir solicitudes pola web» ata que pase.', 'anpa-socios' ) );
		$li( __( 'As solicitudes confirmadas chegan a Captación → Solicitudes. A xunta pode corrixir un dato, aprobala (créase o establecemento e, coa casa «Enviarlle o correo de benvida» marcada, recibe o correo de benvida co acceso ao seu panel), pedir correccións ou rexeitala. Ao rexeitar envíase a mensaxe estándar, que se pode cambiar antes de enviala; o texto estándar edítase en Axustes → «Mensaxe estándar de rexeitamento». Unha solicitude sen confirmar bórrase ás 48 horas e unha rexeitada aos 90 días. Debaixo, «Solicitudes resoltas» amosa as 50 máis recentes co estado, a data, quen a resolveu e o motivo.', 'anpa-socios' ) );
		$li( __( 'Captación → Contactos é o rexistro dos negocios cos que se falou: quen contactou, cando, en que estado está e as observacións, para non insistirlle a quen xa dixo que non. Avisa cando xa hai un contacto, solicitude ou establecemento co mesmo nome ou correo, e enlázase só coa solicitude e co establecemento cando chegan. Cando un contacto acepta colaborar, «Pasar a establecemento colaborador» crea o establecemento cos seus datos (e, coa mesma casa marcada, envíalle o correo de benvida); o contacto queda co estado «Colaborador» e marcado en verde.', 'anpa-socios' ) );
		$li( __( 'Os estados dun contacto son: Pendente de contactar, Contactado, Interesado, Non interesado, Solicitou a alta e Colaborador. A lista fíltrase por estado e busca por nome, persoa ou correo.', 'anpa-socios' ) );
		$li( __( 'Cando un establecemento sae da Rede (baixa ou fin da colaboración), o seu contacto volve a «Contactado» e pódese pasar de novo a establecemento colaborador; se o establecemento volve, o contacto queda outra vez «Colaborador». Se un establecemento que se dera de baixa el mesmo ou rematara a súa colaboración volve enviar «Quero colaborar», ao aprobar a solicitude reactívase a súa ficha cos datos novos; se o deu de baixa a xunta, hai que reactivalo a man en Establecementos.', 'anpa-socios' ) );
		$li( __( 'O acordo pódese aceptar na web (no formulario) ou en papel. Para os establecementos que dá de alta a xunta a man, na ficha márcase «Asinou o acordo en papel» coa persoa e a data, e pódese subir o documento asinado (PDF, JPG ou PNG) ou, se está gardado noutro sitio como Google Drive, pegar a ligazón; tamén se pode facer despois con «Rexistrar aceptación» na columna «Acordo». O ficheiro subido gárdase de forma privada e só a administración pode velo ou substituílo; se se usa unha ligazón, hai que comprobar que só a xunta poida abrila. As copias de seguranza non levan os ficheiros, só a ligazón e os datos da sinatura.', 'anpa-socios' ) );
		echo '</ul>';
		$h3( __( 'Duración da colaboración e baixas', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'Unha colaboración non ten data de fin por defecto. A xunta (na ficha do establecemento) ou o propio establecemento (na solicitude ou no seu panel) poden pór a data «Colabora ata». Ao pasar ese día, o establecemento sae da Rede só e recibe un correo.', 'anpa-socios' ) );
		$li( __( 'Para dar de baixa un establecemento, en «Establecementos» escóllese «Dar de baixa» e un motivo da lista; con «Outro motivo» hai que escribilo. O establecemento recibe sempre un correo co motivo e as súas vantaxes deixan de estar dispoñibles para as familias.', 'anpa-socios' ) );
		$li( __( 'O establecemento pode darse de baixa el mesmo dende o seu panel en calquera momento.', 'anpa-socios' ) );
		$li( __( 'Gárdase quen deu a baixa: a xunta, o establecemento ou o remate da data. «Reactivar» devolve o establecemento á Rede coas vantaxes que tiña.', 'anpa-socios' ) );
		echo '</ul>';
		$h3( __( 'Correo de comezo de curso e avisos á xunta', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'Correo de comezo de curso aos establecementos (Axustes → «Correo de comezo de curso aos establecementos»): cando a xunta fai «Notificar comezo do curso» en Extraescolares, cada establecemento activo recibe un correo co comezo do curso, as vantaxes que ten en vigor, a invitación a crear outras novas e a anuncialo no establecemento. Os que se deron de baixa ou remataron pola data de fin reciben unha invitación con «Quero volver colaborar» (ligazón dun só uso, 30 días). Os dados de baixa pola xunta non reciben nada. Vén desactivado: ao activalo non se envía nada do curso que xa está en marcha; hai vista previa, correo de proba e «Enviar agora».', 'anpa-socios' ) );
		$li( __( 'O establecemento pode deixar de recibir ese correo dende o seu panel («A túa colaboración») e, se xa non colabora, dende a ligazón do propio correo.', 'anpa-socios' ) );
		$li( __( 'Avisos á xunta: as solicitudes novas, as vantaxes e os datos pendentes de aprobar, as baixas e voltas de establecementos e o resumo das publicacións e correos da Rede escóllense en Axustes xerais → Correos e avisos, por correo, por Telegram ou polos dous. En Telegram só vai o tipo de aviso e unha liña sen nomes, coa ligazón á pestana.', 'anpa-socios' ) );
		echo '</ul>';
		// 1.116.0: the network's part of the September checklist.
		$h3( __( 'Comezo de curso', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'Se o correo de comezo de curso aos establecementos está activado, «Notificar comezo do curso» (Extraescolares → Curso e prazos) tamén o envía. Comproba en Axustes, antes de premelo, que está como queirades.', 'anpa-socios' ) );
		$li( __( 'Ao comezo de cada curso, repasa en Vantaxes as que seguen en vigor e en Establecementos as datas «Colabora ata», e comproba en Difusión o modo e os meses marcados.', 'anpa-socios' ) );
		echo '</ul>';
		$h3( __( 'Carné e comprobación no comercio', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'Cada familia socia ten un carné cun código QR permanente na área de socios («O meu carné»), que pode descargar, imprimir ou renovar (o anterior deixa de valer). Se a familia causa baixa, o carné deixa de ser válido ao momento.', 'anpa-socios' ) );
		$li( __( 'Vantaxes sen límite: o comercio escanea o carné coa cámara do móbil, sen aplicación nin identificarse; a web amosa «Familia socia válida» ou «Carné non válido» e as vantaxes en vigor. Aplica o desconto e non hai nada que rexistrar.', 'anpa-socios' ) );
		/* translators: %d: minutes to undo a use (ANPA_Socios_Colab::DESFACER_SEGUNDOS) */
		$li( sprintf( __( 'Vantaxes con límite de usos (diario ou total): o comercio abre a caixa unha vez co seu QR privado (queda aberta nese dispositivo as horas configuradas), escanea o carné e preme «Aplicar» para restar un uso; pode desfacelo durante %d minutos. Despois, se se restou por erro, a xunta anúlao en «Usos e consultas» («Anular este uso») e a familia recupera ese uso. Co límite diario, a familia pode usala de novo ao día seguinte. O QR do comercio é privado: non debe estar á vista do público.', 'anpa-socios' ), ANPA_Socios_Colab::minutos_desfacer() ) );
		$li( __( 'O comercio nunca ve nomes nin datos da familia: só se o carné é válido e, coa caixa aberta, os usos que lle quedan das súas propias vantaxes. Un carné pode ensinarse dende outro móbil ou nunha foto: acredita que a familia é socia, non a identidade de quen o leva.', 'anpa-socios' ) );
		echo '</ul>';
		// 1.115.0: the window badge; 1.118.0: the poster, the counter sheet, the image for networks and their texts.
		$h3( __( 'Materiais: distintivo, cartel, folla de mostrador e imaxe para redes', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'En ANPA → Colaboradores → «Materiais» está o distintivo que se entrega a cada establecemento cando entra na Rede, para que o poña á vista. É igual para todos (non leva datos de ningún establecemento nin de ningunha familia) e o seu QR leva á páxina pública de establecementos colaboradores.', 'anpa-socios' ) );
		$li( __( 'Hai dous formatos, A5 vertical e adhesivo cadrado de 12 × 12 cm, que se poden descargar en PNG (300 ppp) ou SVG para a imprenta, ou imprimir dende o navegador. O establecemento tamén o pode descargar dende o seu panel («O teu distintivo»). Na mesma pestana están os QR soltos da páxina de establecementos e de «Quero colaborar», para carteis propios.', 'anpa-socios' ) );
		$li( __( 'Cartel de captación de establecementos, en A4 e A3: para pór en tendas e locais da contorna. O seu QR leva a «Quero colaborar» (se aínda non existe esa páxina, á de establecementos colaboradores) e leva a web e o correo de contacto da ANPA. O PNG do A4 sae a 300 ppp e o do A3 a 250 ppp; para a imprenta, mellor o SVG.', 'anpa-socios' ) );
		$li( __( 'Folla de mostrador «Como comprobar o carné», en A6: os tres pasos para o persoal do establecemento, unhas notas e, ao pé, o correo de contacto da ANPA. Cada establecemento tamén a pode descargar dende o seu panel. Imaxe para redes sociais (1080 × 1350 px, só PNG) co enderezo de «Quero colaborar».', 'anpa-socios' ) );
		$li( __( 'Todos os textos dos materiais (tamén os do distintivo) cámbianse en Axustes → «Textos dos materiais»; un campo baleiro usa o texto de fábrica. As cores (unha paleta predefinida) e a imaxe de fondo do cartel e da imaxe para redes escóllense alí mesmo, en «Cores e imaxe dos materiais». Non se escriben neles o nome da ANPA nin o correo de contacto (saen dos Axustes xerais), a web (o enderezo do sitio) nin o logo (o «Logo do carné»). Se un texto non cabe no seu oco, sae máis pequeno e, se aínda así non cabe, recórtase con «…»: revisa a vista previa despois de cambialo.', 'anpa-socios' ) );
		$li( __( 'Ao imprimir, escolle no diálogo ese tamaño exacto de papel e o 100 % de escala, para que saia á medida. Se falta a páxina de establecementos ou a de «Quero colaborar», a pestana avisa e di onde se crea.', 'anpa-socios' ) );
		echo '</ul>';
		$h3( __( 'Difusión das vantaxes', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'En ANPA → Colaboradores → «Difusión das vantaxes» escóllese o modo: Desactivada (só se publica a man), Semanal (o día e a hora fixados, só cando hai vantaxes novas) ou Mensual (o primeiro dese día de cada mes, sempre que haxa vantaxes en vigor). Mentres estea en «Desactivada» non se publica nada só.', 'anpa-socios' ) );
		$li( __( 'Vén en «Desactivada» e queda así tamén despois de recuperar unha copia de seguridade. O día da semana e a hora (a do sitio) escóllense en «Día e hora»; a publicación faise na primeira revisión automática despois desa hora (cada hora) e, se a web estivo parada máis de 72 horas, esa publicación xa non se fai. Cambiar o modo, o día ou a hora nunca publica nada no momento.', 'anpa-socios' ) );
		$li( __( 'Na táboa dos meses márcase en cales se publica e en cales a publicación leva correo ás familias. Un mes sen marcar en «Publicar» non publica nada só: as vantaxes aprobadas agardan á seguinte publicación. O correo sae como máximo unha vez ao mes, coa primeira publicación dese mes, e vai á conta da xunta coas familias en copia oculta, en lotes de 50; non o reciben as familias que o desactivaron no seu carné.', 'anpa-socios' ) );
		$li( __( 'Cada publicación leva a imaxe e o texto do seu tema. En modo mensual o tema é o asignado a cada mes na táboa. En modo semanal é a campaña cuxas datas inclúen ese día, se está marcada como automática; se non, o tema do mes. As campañas e as súas datas están en «Campañas e datas (modo semanal)»; as campañas sen marca quedan para escollelas a man en «Publicación especial».', 'anpa-socios' ) );
		$li( __( 'Os títulos, os textos e as imaxes de cada tema pódense cambiar. Co interruptor «Usar a imaxe e o texto de cada época» apagado, todo sae co tema xeral.', 'anpa-socios' ) );
		$li( __( '«Próximas publicacións» amosa as seguintes datas previstas. «Ver como quedaría» ensina a entrada antes de publicala e «Enviarme unha proba» manda o correo só a quen o pide. «Publicar agora» (as vantaxes aprobadas que aínda non saíron) e «Publicación especial» (todas as vantaxes en vigor, co título, o texto e a imaxe que se escollan) seguen dispoñibles en calquera modo; nelas escóllese se van tamén por correo, sempre dentro do límite dun correo ao mes.', 'anpa-socios' ) );
		echo '</ul>';
		$h3( __( 'Usos e consultas (só a xunta)', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'ANPA → Colaboradores → «Usos e consultas» garda cada consulta dun carné (día, hora, familia, comercio cando a caixa está aberta e resultado) e cada uso aplicado ou desfeito. Hai resumo por período, filtros por familia, comercio, tipo e resultado, e descarga en CSV.', 'anpa-socios' ) );
		$li( __( 'Unha consulta é un posible uso de desconto, non un uso seguro: por iso consta como «Consulta do carné (posible uso)». Dúas consultas do mesmo carné no mesmo dispositivo en dez minutos contan como unha. Se o comercio non abriu a caixa, a consulta queda sen comercio.', 'anpa-socios' ) );
		echo '</ul>';
		// 1.116.0: what the network keeps and for how long (the core's privacy section points here).
		$h3( __( 'Privacidade e conservación', 'anpa-socios' ) );
		echo '<ul>';
		$li( __( 'Rexistro das consultas do carné: só o ven as persoas administradoras; os comercios e as demais familias non. Non se garda a dirección IP. As consultas bórranse soas pasados os meses de Axustes (24 por defecto; 0 = non se borran) e, cando unha familia se elimina definitivamente, as súas quedan anónimas. As familias son informadas na pantalla do carné; a política de privacidade da web debe mencionalo.', 'anpa-socios' ) );
		$li( __( 'Establecementos: os seus datos bórranse sós aos 24 meses da baixa. Dos dados de baixa pola xunta consérvanse só o nome, o correo, a categoría e o motivo, para recoñecelos se volven solicitar a alta.', 'anpa-socios' ) );
		$li( __( 'O documento do acordo asinado en papel gárdase nunha carpeta privada do servidor (uploads/anpa-socios-privado) e só a administración pode abrilo; non vai nas copias de seguridade. Co servidor Apache (o habitual) protéxeo o ficheiro .htaccess que crea o plugin. Con nginx, que ignora o .htaccess, hai que bloquear esa carpeta na configuración do servidor, por exemplo con «location ^~ /wp-content/uploads/anpa-socios-privado/ { deny all; }»; os nomes dos ficheiros son aleatorios e nunca se amosan.', 'anpa-socios' ) );
		echo '</ul>';
	}

	/**
	 * 1.116.0: the families' part of the manual (the card), shown right after
	 * «Manual das familias» while the module is on.
	 *
	 * @return void
	 */
	public static function render_axuda_familias(): void {
		$li = static function ( string $text ): void { echo '<li>' . esc_html( $text ) . '</li>'; };
		$p  = static function ( string $text ): void { echo '<p>' . esc_html( $text ) . '</p>'; };
		$p( __( 'Texto para engadir ao manual das familias mentres a asociación teña a Rede de establecementos colaboradores.', 'anpa-socios' ) );
		echo '<ol>';
		$li( __( 'O carné está na área de socios: ao entrar, en «O meu carné de socio/a». Podes descargalo, imprimilo ou levalo no móbil.', 'anpa-socios' ) );
		$li( __( 'O QR é permanente: vale mentres sexades socios. Se o perdes ou cres que alguén o usa, pulsa «Renovar carné»: o anterior deixa de funcionar (tamén o impreso) e tes que descargar ou imprimir o novo.', 'anpa-socios' ) );
		$li( __( 'Ensínao no establecemento colaborador: escanéao co seu móbil e só ve que sodes familia socia e as vantaxes que vos quedan, nunca os vosos nomes nin outros datos.', 'anpa-socios' ) );
		$li( __( 'Debaixo do carné vense as vantaxes en vigor e os usos que vos quedan, e unha casa para recibir ou non por correo as vantaxes dos establecementos colaboradores.', 'anpa-socios' ) );
		echo '</ol>';
	}

	// ── Settings catalogue (setup wizard) ──────────────────────────────

	/**
	 * The module's settings catalogue with the current values.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function axustes(): array {
		return self::catalogo(
			array(
				'activo'          => self::activo(),
				'horas'           => ANPA_Socios_Colab_DB::horas_aprobacion(),
				'caixa_horas'     => ANPA_Socios_Colab_DB::caixa_horas(),
				'consultas_meses' => ANPA_Socios_Colab_DB::consultas_meses(),
				'acordo'          => null !== ANPA_Socios_Colab_Captacion::acordo_vixente(),
				'adhesion'        => '1' === (string) get_option( ANPA_Socios_Colab_Captacion::OPTION_ABERTO, '0' ),
				'rexeitamento'    => ANPA_Socios_Colab_Captacion::mensaxe_rexeitamento(),
				'difusion'        => ANPA_Socios_Colab_Publicacion::modo(),
				'curso_correo'    => ANPA_Socios_Colab_Curso::activado(),
			),
			'admin_url'
		);
	}

	/**
	 * The catalogue (pure: values and the URL builder are given).
	 *
	 * @param  array<string,mixed> $v   Values (activo, horas, caixa_horas, consultas_meses, acordo, adhesion, rexeitamento, difusion, curso_correo).
	 * @param  callable            $url Builds an admin URL from «admin.php?…».
	 * @return array<int,array<string,mixed>>
	 */
	public static function catalogo( array $v, callable $url ): array {
		$g     = static function ( string $k ) use ( $v ) {
			return array_key_exists( $k, $v ) ? $v[ $k ] : null;
		};
		$vista = static function ( string $vista ) use ( $url ): string {
			return (string) call_user_func( $url, 'admin.php?page=anpa-socios-colab&vista=' . $vista );
		};
		$grupo  = __( 'Colaboradores', 'anpa-socios' );
		// 1.113.0: the three numbers are saved by the setter of Colaboradores →
		// Axustes (same clamps, audit line and cache refresh as that form); the
		// module switch goes through ANPA_Socios_Modulos::cambiar().
		$setter = array( 'aplicar' => array( 'ANPA_Socios_Colab_Admin', 'aplicar_axuste' ) );
		$capt   = __( 'Colaboradores: captación', 'anpa-socios' );
		$dif    = __( 'Colaboradores: difusión e correos', 'anpa-socios' );
		$difusion = ANPA_Socios_Asistente::entrada( 'anpa_colab_pub_modo', $dif, __( 'Difusión das vantaxes', 'anpa-socios' ), __( 'Se as vantaxes se anuncian soas na web (cada semana ou cada mes) ou só a man.', 'anpa-socios' ), 'seleccion', $g( 'difusion' ), null, __( 'Depende de cantas vantaxes haxa: con poucas, a man abonda; con moitas, o modo mensual avisa as familias sen cansalas.', 'anpa-socios' ), $vista( 'difusion' ) );
		$difusion['opcions'] = array(
			'desactivada' => __( 'Desactivada (só a man)', 'anpa-socios' ),
			'semanal'     => __( 'Semanal', 'anpa-socios' ),
			'mensual'     => __( 'Mensual', 'anpa-socios' ),
		);

		return array(
			ANPA_Socios_Asistente::con( ANPA_Socios_Asistente::entrada( ANPA_Socios_Colab_DB::OPTION_ACTIVO, ANPA_Socios_Asistente::GRUPO_MODULOS, __( 'Rede de colaboradores', 'anpa-socios' ), __( 'Acende o módulo de comercios colaboradores e o carné das familias.', 'anpa-socios' ), 'interruptor', $g( 'activo' ), false, __( 'Actívao cando a xunta teña algúns establecementos dispostos a colaborar e o acordo redactado; antes non achega nada.', 'anpa-socios' ), (string) call_user_func( $url, 'admin.php?page=anpa-socios-settings&tab=modulos' ) ), array( 'aplicar' => ANPA_Socios_Asistente::APLICAR_MODULO ) ),
			ANPA_Socios_Asistente::con( ANPA_Socios_Asistente::entrada( ANPA_Socios_Colab_DB::OPTION_HORAS, $grupo, __( 'Aprobación automática', 'anpa-socios' ), __( 'Horas que espera unha vantaxe ou un cambio de datos dun comercio antes de aprobarse só.', 'anpa-socios' ), 'numero', $g( 'horas' ), ANPA_Socios_Colab::HORAS_APROBACION, __( 'Un día dá tempo á xunta a revisar; con 0 todo espera por unha persoa, e se a xunta tarda os comercios quedan sen resposta.', 'anpa-socios' ), $vista( 'axustes' ) ), $setter ),
			ANPA_Socios_Asistente::con( ANPA_Socios_Asistente::entrada( ANPA_Socios_Colab_DB::OPTION_CAIXA_HORAS, $grupo, __( 'Horas da caixa aberta', 'anpa-socios' ), __( 'Canto tempo queda aberta a caixa dun comercio nun dispositivo despois de escanear o seu QR.', 'anpa-socios' ), 'numero', $g( 'caixa_horas' ), 12, __( 'Unha xornada de traballo: o comercio abre a caixa pola mañá e non ten que repetilo ata o día seguinte.', 'anpa-socios' ), $vista( 'axustes' ) ), $setter ),
			ANPA_Socios_Asistente::con( ANPA_Socios_Asistente::entrada( ANPA_Socios_Colab_DB::OPTION_CONSULTAS_MESES, $grupo, __( 'Meses que se gardan as consultas e os usos', 'anpa-socios' ), __( 'Despois deste tempo bórrase o rexistro de cada consulta do carné.', 'anpa-socios' ), 'numero', $g( 'consultas_meses' ), 24, __( 'Dous cursos chegan para resolver dúbidas; gardalo para sempre (0) é gardar datos máis do necesario.', 'anpa-socios' ), $vista( 'axustes' ) ), $setter ),
			ANPA_Socios_Asistente::entrada( 'colab_acordo', $capt, __( 'Acordo de colaboración', 'anpa-socios' ), __( 'O texto que acepta cada establecemento ao unirse á Rede.', 'anpa-socios' ), 'accion', $g( 'acordo' ), true, __( 'Sen acordo publicado o formulario «Quero colaborar» non se pode abrir, e o acordo deixa claro o que se compromete cada parte.', 'anpa-socios' ), $vista( 'axustes' ) ),
			ANPA_Socios_Asistente::entrada( ANPA_Socios_Colab_Captacion::OPTION_ABERTO, $capt, __( 'Admitir solicitudes pola web', 'anpa-socios' ), __( 'Abre o formulario público «Quero colaborar».', 'anpa-socios' ), 'interruptor', $g( 'adhesion' ), null, __( 'Ábreo se a xunta pode revisar as solicitudes en poucos días; se a captación se fai só en persoa, pódese deixar pechado.', 'anpa-socios' ), $vista( 'axustes' ) ),
			ANPA_Socios_Asistente::entrada( ANPA_Socios_Colab_Captacion::OPTION_REXEITAMENTO, $capt, __( 'Mensaxe estándar de rexeitamento', 'anpa-socios' ), __( 'O texto que recibe un establecemento cando non se acepta a súa solicitude.', 'anpa-socios' ), 'texto', $g( 'rexeitamento' ), null, __( 'O texto de fábrica é correcto; cámbiao se a xunta quere explicar os seus criterios.', 'anpa-socios' ), $vista( 'axustes' ) ),
			$difusion,
			ANPA_Socios_Asistente::entrada( ANPA_Socios_Colab_Curso::OPTION_ACTIVADO, $dif, __( 'Correo de comezo de curso aos establecementos', 'anpa-socios' ), __( 'Ao notificar o comezo do curso, cada establecemento recibe un correo coas súas vantaxes e unha invitación a crear outras.', 'anpa-socios' ), 'interruptor', $g( 'curso_correo' ), null, __( 'Axuda a manter viva a Rede; pesa se a xunta prefire falar en persoa con cada establecemento ao comezo do curso.', 'anpa-socios' ), $vista( 'axustes' ) ),
		);
	}
}

// The module hooks itself into the core registry (the core never names it).
if ( function_exists( 'add_action' ) ) {
	add_action( 'anpa_socios_modulos_rexistrar', array( 'ANPA_Socios_Colab_Modulo', 'rexistrar' ) );
}
