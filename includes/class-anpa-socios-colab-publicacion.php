<?php
/**
 * Collaborators network (1.105.0): the weekly publication.
 *
 * Once a week (by default Thursday 16:00, site time) the approved offers go
 * out in one batch: a WordPress post lists every offer in force with its shop
 * (title, intro and featured image from ANPA_Socios_Colab_Calendario) and the
 * member families get the same content by email (Bcc batches, like every
 * other mass email of the plugin). The post carries its own category
 * («Ofertas para socios»), never «Novas». The Telegram post comes from the
 * plugin that already announces every new post. Once the post exists,
 * ANPA_Socios_Colab_Service::sacar_aprobadas() marks announced the offers
 * that were in it and had never been announced (1.117.0: only those).
 *
 * 1.107.0 («Difusión das vantaxes»): the automatic publication is optional
 * ('desactivada' by default, 'semanal' or 'mensual' = the first chosen
 * weekday of each month); each month may publish or not and carry the email
 * or not (at most one email per calendar month, manual publications
 * included); the seasonal themes can be switched off (neutral theme
 * 'xeral'), the campaign windows and the texts are editable; a run later
 * than 72 hours is skipped; a preview and a test email for the admin.
 *
 * @since   1.105.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Weekly post + email of the collaborators' offers.
 *
 * @since 1.105.0
 */
final class ANPA_Socios_Colab_Publicacion {

	const CAP = 'manage_options';

	const OPT_DIA        = 'anpa_colab_pub_dia';
	const OPT_HORA       = 'anpa_colab_pub_hora';
	const OPT_SEMPRE     = 'anpa_colab_pub_sempre';
	const OPT_TERMO      = 'anpa_colab_pub_termo';
	const OPT_AUTOR      = 'anpa_colab_pub_autor';
	const OPT_TELEGRAM   = 'anpa_colab_pub_telegram';
	const OPT_CORREO     = 'anpa_colab_pub_correo';
	const OPT_IMAXES     = 'anpa_colab_pub_imaxes';
	const OPT_IMPORTADAS = 'anpa_colab_pub_importadas';
	const OPT_FEITO      = 'anpa_colab_pub_feito';
	const OPT_ULTIMA     = 'anpa_colab_pub_ultima';

	/** 1.107.0 options (all autoload false). */
	const OPT_MODO       = 'anpa_colab_pub_modo';
	const OPT_MESES      = 'anpa_colab_pub_meses';
	const OPT_AUTO_TEMA  = 'anpa_colab_pub_auto_tema';
	const OPT_CAMPANAS   = 'anpa_colab_pub_campanas';
	const OPT_TEXTOS     = 'anpa_colab_pub_textos';
	const OPT_CORREO_MES = 'anpa_colab_pub_correo_mes';

	/** 1.107.0: mode when the option does not exist (nothing publishes by itself). */
	const MODO_DEFECTO = 'desactivada';

	/** 1.107.0: length limits of the text overrides. */
	const MAX_TITULO = 120;
	const MAX_INTRO  = 800;

	/** Defaults. */
	const DIA_DEFECTO  = 4;
	const HORA_DEFECTO = '16:00';

	/** The category of the posts (created on demand). */
	const TERMO_SLUG = 'ofertas-socios';

	/** Slug that must never be used for these posts. */
	const SLUG_PROHIBIDO = 'novas';

	/** admin-post actions (also the nonce actions). */
	const ACCION_AXUSTES = 'anpa_colab_publicacion';
	const ACCION_AGORA   = 'anpa_colab_publicar_agora';
	const ACCION_PREVIA  = 'anpa_colab_pub_previa';
	const ACCION_PROBA   = 'anpa_colab_pub_proba';

	/** Audit actions and the mass-mail log tag. */
	const AUDIT_PUBLICACION = 'colab_publicacion';
	const AUDIT_AXUSTES     = 'colab_pub_axustes';
	const TAG_CORREO        = 'colab_semanal';

	/** Notice query arg after a redirect. */
	const QS_MSG = 'colab_pub_msg';

	/** 1.108.0: the tab of ANPA → Colaboradores that prints this section. */
	const VISTA = 'difusion';

	/**
	 * Hooks (the cron call is wired by the main plugin file).
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'anpa_colab_admin_seccions', array( __CLASS__, 'render_seccion' ) );
		add_action( 'admin_post_' . self::ACCION_AXUSTES, array( __CLASS__, 'handle_axustes' ) );
		add_action( 'admin_post_' . self::ACCION_AGORA, array( __CLASS__, 'handle_publicar_agora' ) );
		add_action( 'admin_post_' . self::ACCION_ESPECIAL, array( __CLASS__, 'handle_publicar_especial' ) );
		add_action( 'admin_post_' . self::ACCION_PREVIA, array( __CLASS__, 'handle_previa' ) );
		add_action( 'admin_post_' . self::ACCION_PROBA, array( __CLASS__, 'handle_proba' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin' ) );
	}

	// ── Settings (getters with defaults) ───────────────────────────────

	/** @return int ISO weekday of the batch (1 = Monday … 7 = Sunday). */
	public static function dia(): int {
		$d = (int) get_option( self::OPT_DIA, self::DIA_DEFECTO );
		return ( $d >= 1 && $d <= 7 ) ? $d : self::DIA_DEFECTO;
	}

	/** @return array{0:int,1:int} Hour and minute of the batch. */
	public static function hora(): array {
		$h = self::limpar_hora( (string) get_option( self::OPT_HORA, self::HORA_DEFECTO ) );
		$p = explode( ':', '' !== $h ? $h : self::HORA_DEFECTO );
		return array( (int) $p[0], (int) $p[1] );
	}

	/** @return bool Publish even when no new offer came out this week. */
	const ACCION_ESPECIAL = 'anpa_colab_publicar_especial';

	/**
	 * 1.105.0 «Correo ás familias» setting, no longer edited: only when it is
	 * stored as '1' do the months that were never saved start with the email
	 * ticked.
	 *
	 * @return bool
	 */
	public static function correo_antigo(): bool {
		return '1' === (string) get_option( self::OPT_CORREO, '' );
	}

	/** @return string 1.107.0: 'desactivada', 'semanal' or 'mensual' (missing = 'desactivada'). */
	public static function modo(): string {
		$m = (string) get_option( self::OPT_MODO, self::MODO_DEFECTO );
		return in_array( $m, ANPA_Socios_Colab_Calendario::MODOS, true ) ? $m : self::MODO_DEFECTO;
	}

	/** @return array<int,array{pub:bool,correo:bool,tema:string}> 1.107.0: months table. */
	public static function meses(): array {
		return ANPA_Socios_Colab_Calendario::meses( get_option( self::OPT_MESES, array() ), self::correo_antigo() );
	}

	/** @return bool 1.107.0: use the image and text of each season (off = theme 'xeral'). */
	public static function auto_tema(): bool {
		return '0' !== (string) get_option( self::OPT_AUTO_TEMA, '1' );
	}

	/** @return array<string,array<string,mixed>> 1.107.0: campaign windows and «automática» flags. */
	public static function campanas_conf(): array {
		return ANPA_Socios_Colab_Calendario::campanas( get_option( self::OPT_CAMPANAS, array() ) );
	}

	/** @return array<string,array{titulo:string,intro:string}> 1.107.0: the junta's titles and intros per theme. */
	public static function textos_propios(): array {
		$v      = get_option( self::OPT_TEXTOS, array() );
		$claves = ANPA_Socios_Colab_Calendario::claves();
		$out    = array();
		foreach ( is_array( $v ) ? $v : array() as $k => $t ) {
			if ( ! isset( $claves[ (string) $k ] ) || ! is_array( $t ) ) {
				continue;
			}
			$titulo = trim( (string) ( $t['titulo'] ?? '' ) );
			$intro  = trim( (string) ( $t['intro'] ?? '' ) );
			if ( '' !== $titulo || '' !== $intro ) {
				$out[ (string) $k ] = array( 'titulo' => $titulo, 'intro' => $intro );
			}
		}
		return $out;
	}

	/** @return string 1.107.0: 'Y-m' of the last month an email went out ('' = never). */
	public static function correo_mes(): string {
		$v = (string) get_option( self::OPT_CORREO_MES, '' );
		return preg_match( '/^\d{4}-\d{2}$/', $v ) ? $v : '';
	}

	/**
	 * 1.107.0: whether a publication at $ref may carry the email: its month
	 * has «Correo» ticked and no email went out yet that calendar month.
	 *
	 * @param  int $ref Unix time of the publication.
	 * @return bool
	 */
	public static function correo_permitido( int $ref ): bool {
		$mes = (int) wp_date( 'n', $ref );
		return ANPA_Socios_Colab_Calendario::correo_toca( ! empty( self::meses()[ $mes ]['correo'] ), self::correo_mes(), (string) wp_date( 'Y-m', $ref ) );
	}

	/**
	 * 1.107.0: title, intro and theme of a publication at $ref.
	 *
	 * @param  int    $ref  Unix time.
	 * @param  string $modo Mode that decides the theme.
	 * @return array{clave:string,titulo:string,intro:string,imaxe:string}
	 */
	public static function cal_para( int $ref, string $modo ): array {
		$ymd  = (string) wp_date( 'Y-m-d', $ref );
		$conf = self::campanas_conf();
		$tema = ANPA_Socios_Colab_Calendario::tema( $ymd, $modo, self::auto_tema(), self::meses(), $conf );
		return ANPA_Socios_Colab_Calendario::para( $ymd, $tema, self::textos_propios(), $conf );
	}

	/** @return string Telegram channel URL ('' = none). */
	public static function telegram_url(): string {
		return self::url_segura( (string) get_option( self::OPT_TELEGRAM, '' ) );
	}

	/** @return array<string,int> Image overrides per calendar key (attachment ids). */
	public static function imaxes(): array {
		$v   = get_option( self::OPT_IMAXES, array() );
		$out = array();
		foreach ( is_array( $v ) ? $v : array() as $k => $id ) {
			if ( isset( ANPA_Socios_Colab_Calendario::claves()[ (string) $k ] ) && (int) $id > 0 ) {
				$out[ (string) $k ] = (int) $id;
			}
		}
		return $out;
	}

	/**
	 * Post author: the configured user if it can still publish, otherwise the
	 * first administrator.
	 *
	 * @return int
	 */
	public static function autor_id(): int {
		$id = (int) get_option( self::OPT_AUTOR, 0 );
		if ( $id > 0 && user_can( $id, 'publish_posts' ) ) {
			return $id;
		}
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ID' ) );
		return is_array( $admins ) && array() !== $admins ? (int) $admins[0] : 0;
	}

	/**
	 * Category of the posts: the configured one when valid and not «Novas»,
	 * otherwise «Ofertas para socios» (created on demand). 0 only when it
	 * cannot be created: then nothing is published (WordPress would fall back
	 * to the default category, which may be «Novas»).
	 *
	 * @return int Term id.
	 */
	public static function termo_id(): int {
		$id = (int) get_option( self::OPT_TERMO, 0 );
		if ( $id > 0 ) {
			$t = get_term( $id, 'category' );
			if ( $t instanceof WP_Term && ! self::e_novas( $t ) ) {
				return (int) $t->term_id;
			}
		}
		$t = get_term_by( 'slug', self::TERMO_SLUG, 'category' );
		if ( $t instanceof WP_Term ) {
			return (int) $t->term_id;
		}
		$r = wp_insert_term(
			__( 'Ofertas para socios', 'anpa-socios' ),
			'category',
			array(
				'slug'        => self::TERMO_SLUG,
				'description' => __( 'Ofertas exclusivas para socios da ANPA dos establecementos colaboradores.', 'anpa-socios' ),
			)
		);
		if ( is_wp_error( $r ) ) {
			$existe = $r->get_error_data( 'term_exists' );
			return is_numeric( $existe ) ? (int) $existe : 0;
		}
		return (int) ( $r['term_id'] ?? 0 );
	}

	/**
	 * Whether a term is the news category (never used for these posts).
	 *
	 * @param  WP_Term $t Term.
	 * @return bool
	 */
	public static function e_novas( WP_Term $t ): bool {
		return self::SLUG_PROHIBIDO === (string) $t->slug || self::SLUG_PROHIBIDO === sanitize_title( (string) $t->name );
	}

	// ── Cron and manual publication ────────────────────────────────────

	/**
	 * Hourly: runs the scheduled publication once its moment has passed.
	 *
	 * 1.107.0: nothing in mode 'desactivada'; the moment is weekly or the
	 * first chosen weekday of the month; it is recorded BEFORE any work so a
	 * crash or a slow run never repeats it; a run more than 72 hours late,
	 * or in a month not marked «Publicar», is only recorded. On a site that
	 * never ran one the latest moment is only recorded: the first post goes
	 * out at the next scheduled moment, not at activation.
	 *
	 * @param  int|null $agora Unix time (tests/manual); null = now.
	 * @return void
	 */
	public static function executar_se_toca( ?int $agora = null ): void {
		if ( ! class_exists( 'ANPA_Socios_Colab_DB' ) || ! ANPA_Socios_Colab_DB::activo() ) {
			return;
		}
		$modo = self::modo();
		if ( 'desactivada' === $modo ) {
			return;
		}
		$agora = null === $agora ? time() : $agora;
		$tz    = wp_timezone();
		list( $h, $m ) = self::hora();
		$feito = (int) get_option( self::OPT_FEITO, 0 );
		if ( $feito <= 0 ) {
			update_option( self::OPT_FEITO, ANPA_Socios_Colab_Calendario::ultima_programada( $agora, $modo, self::dia(), $h, $m, $tz ), false );
			return;
		}
		$toca = ANPA_Socios_Colab_Calendario::saida_pendente( $agora, $feito, $modo, self::dia(), $h, $m, $tz );
		if ( $toca <= 0 ) {
			return;
		}
		update_option( self::OPT_FEITO, $toca, false );
		if ( ANPA_Socios_Colab_Calendario::atrasada( $agora, $toca ) ) {
			return;
		}
		if ( empty( self::meses()[ (int) wp_date( 'n', $toca ) ]['pub'] ) ) {
			return;
		}
		try {
			self::publicar( $agora, $modo, array( 'ref' => $toca ) );
		} catch ( \Throwable $e ) {
			self::gardar_resultado( array( 'ts' => $agora, 'manual' => false, 'motivo' => 'erro', 'post_id' => 0, 'ofertas' => 0, 'enviados' => 0, 'fallidos' => 0, 'correo' => false ) );
		}
	}

	/**
	 * «Publicar agora as pendentes»: releases the approved offers and publishes
	 * at once, only if there is at least one that had not gone out. The next
	 * weekly moment then has nothing new, so it stays silent unless more
	 * offers are approved before it.
	 *
	 * @param  bool $correo 1.107.0: also email the families (only if this month still allows it).
	 * @return array<string,mixed> Result (see publicar()).
	 */
	public static function publicar_agora( bool $correo = false ): array {
		return self::publicar( time(), 'pendentes', array( 'correo' => $correo ) );
	}

	/**
	 * Special publication the junta launches by hand with the offers in force
	 * (expired ones never go out again), with the title, text and image it
	 * chose. Also releases any approved offer still waiting.
	 *
	 * @param  string $titulo Title ('' = the one of the season).
	 * @param  string $intro  Intro text ('' = the one of the season).
	 * @param  string $clave  Calendar key of the image ('' = the one of the season).
	 * @param  bool   $correo 1.107.0: also email the families (only if this month still allows it).
	 * @return array<string,mixed> Result (see publicar()).
	 */
	public static function publicar_especial( string $titulo, string $intro, string $clave, bool $correo = false ): array {
		return self::publicar( time(), 'especial', array( 'titulo' => $titulo, 'intro' => $intro, 'clave' => $clave, 'correo' => $correo ) );
	}

	/**
	 * Next scheduled moment (1.107.0: of the current mode, skipping the
	 * months that do not publish; 0 when nothing publishes by itself).
	 *
	 * @param  int|null $agora Unix time; null = now.
	 * @return int
	 */
	public static function seguinte_saida( ?int $agora = null ): int {
		$l = self::proximas( null === $agora ? time() : $agora, 1 );
		return (int) ( $l[0] ?? 0 );
	}

	/**
	 * 1.107.0: the next $n scheduled moments of the current mode.
	 *
	 * @param  int $agora Unix time.
	 * @param  int $n     How many.
	 * @return array<int,int>
	 */
	public static function proximas( int $agora, int $n ): array {
		list( $h, $m ) = self::hora();
		return ANPA_Socios_Colab_Calendario::proximas( $agora, self::modo(), self::dia(), $h, $m, wp_timezone(), ANPA_Socios_Colab_Calendario::meses_activos( self::meses() ), $n );
	}

	/**
	 * One batch: create the post, mark its new offers announced, send the email.
	 *
	 * Modes: 'semanal' (the weekly moment) and 'pendentes' (the junta's
	 * button) publish ONLY when at least one approved offer had not gone out
	 * yet; 'mensual' (1.107.0, the monthly moment) publishes whenever an
	 * offer is in force; 'especial' publishes the offers in force with the
	 * junta's own title, text and image. The email goes only when the month
	 * of the publication allows it and none went out yet that month (by
	 * hand, only when the junta ticked it too).
	 *
	 * @param  int                 $agora  Unix time.
	 * @param  string              $modo   'semanal', 'mensual', 'pendentes' or 'especial'.
	 * @param  array<string,mixed> $propio Title, intro and image key of a special publication;
	 *                                     'correo' (manual) and 'ref' (scheduled moment).
	 * @return array{ts:int,manual:bool,motivo:string,post_id:int,ofertas:int,enviados:int,fallidos:int,correo:bool}
	 */
	private static function publicar( int $agora, string $modo, array $propio = array() ): array {
		$automatica = in_array( $modo, array( 'semanal', 'mensual' ), true );
		$manual     = ! $automatica;
		$ref        = (int) ( $propio['ref'] ?? 0 );
		$ref        = $ref > 0 ? $ref : $agora;
		$res        = array( 'ts' => $agora, 'manual' => $manual, 'motivo' => '', 'post_id' => 0, 'ofertas' => 0, 'enviados' => 0, 'fallidos' => 0, 'correo' => false );
		if ( ! class_exists( 'ANPA_Socios_Colab_Service' ) ) {
			$res['motivo'] = 'erro';
			return self::gardar_resultado( $res );
		}
		$grupos = ANPA_Socios_Colab_Service::publicas();
		$total  = 0;
		foreach ( $grupos as $g ) {
			$total += count( (array) ( $g['ofertas'] ?? array() ) );
		}
		// 1.117.0: «new» = in force today (in the post) and never announced. An
		// approved offer that starts later is not counted (nor marked) until
		// the first publication after its start.
		$novas = ANPA_Socios_Colab::sen_anunciar( $grupos );
		// Weekly and «Publicar agora»: no new offer, nothing to tell (no post, no email).
		if ( in_array( $modo, array( 'semanal', 'pendentes' ), true ) && array() === $novas ) {
			$res['motivo'] = 'sen_novas';
			return self::gardar_resultado( $res );
		}
		$res['ofertas'] = $total;
		if ( $total <= 0 ) {
			$res['motivo'] = 'sen_ofertas';
			return self::gardar_resultado( $res );
		}
		$termo = self::termo_id();
		if ( $termo <= 0 ) {
			$res['motivo'] = 'sen_categoria';
			return self::gardar_resultado( $res );
		}

		$ano = (int) wp_date( 'Y', $agora );
		$cal = self::cal_para( $ref, $automatica ? $modo : self::modo() );
		if ( 'especial' === $modo ) {
			$claves = ANPA_Socios_Colab_Calendario::claves();
			$titulo = trim( (string) ( $propio['titulo'] ?? '' ) );
			$intro  = trim( (string) ( $propio['intro'] ?? '' ) );
			$clave  = (string) ( $propio['clave'] ?? '' );
			if ( '' !== $titulo ) {
				$cal['titulo'] = $titulo;
			}
			if ( '' !== $intro ) {
				$cal['intro'] = $intro;
			}
			if ( isset( $claves[ $clave ] ) ) {
				$cal['clave'] = $clave;
			}
		}
		$tele = self::telegram_url();
		$post = wp_insert_post(
			array(
				'post_type'     => 'post',
				'post_status'   => 'publish',
				'post_title'    => $cal['titulo'],
				'post_content'  => self::contido_html( $grupos, $cal, $ano, $tele, false, '' ),
				'post_author'   => self::autor_id(),
				'post_category' => array( $termo ),
			),
			true
		);
		if ( is_wp_error( $post ) || (int) $post <= 0 ) {
			$res['motivo'] = 'erro';
			return self::gardar_resultado( $res );
		}
		$post = (int) $post;
		// 1.117.0: only now, and only the offers that are in this post, are announced.
		if ( array() !== $novas && method_exists( 'ANPA_Socios_Colab_Service', 'sacar_aprobadas' ) ) {
			ANPA_Socios_Colab_Service::sacar_aprobadas( $agora, $novas );
		}
		// Only our category, whatever the default category of the site is.
		wp_set_post_categories( $post, array( $termo ), false );
		$imaxe = self::imaxe_id( $cal['clave'] );
		if ( $imaxe > 0 ) {
			set_post_thumbnail( $post, $imaxe );
		}
		$res['post_id'] = $post;
		ANPA_Socios_Admin_Shared::write_audit_actor( $manual ? self::actor() : 'system', $manual ? 'admin' : 'system', 'colaboradores', (string) $post, self::AUDIT_PUBLICACION );
		if ( method_exists( 'ANPA_Socios_Colab_Service', 'limpar_cache' ) ) {
			ANPA_Socios_Colab_Service::limpar_cache();
		}

		// At most one email per calendar month; by hand only when the junta asked for it.
		if ( self::correo_permitido( $ref ) && ( $automatica || ! empty( $propio['correo'] ) ) ) {
			$dest = self::destinatarios();
			if ( array() !== $dest ) {
				// Recorded before sending: a crash never sends a second email this month.
				update_option( self::OPT_CORREO_MES, (string) wp_date( 'Y-m', $ref ), false );
				$resumo          = self::enviar_correos( self::correo( $grupos, $cal, $ano, $tele ), $manual, $dest );
				$res['correo']   = true;
				$res['enviados'] = (int) $resumo['enviados'];
				$res['fallidos'] = (int) $resumo['fallidos'];
			}
		}
		$res['motivo'] = 'publicada';
		return self::gardar_resultado( $res );
	}

	/**
	 * The families' email: the title as heading plus the post content with the
	 * opt-out line. 1.114.0 (paso 3): the template colab_difusion (Plantillas
	 * dos correos), whose default is the email sent until 1.113.0.
	 *
	 * @param  array<int,array<string,mixed>> $grupos ANPA_Socios_Colab_Service::publicas().
	 * @param  array<string,string>           $cal    Title, intro and key.
	 * @param  int                            $ano    Year of the post.
	 * @param  string                         $tele   Telegram channel URL.
	 * @return array{subject:string,html:string}
	 */
	private static function correo( array $grupos, array $cal, int $ano, string $tele ): array {
		$area = class_exists( 'ANPA_Socios_Admin_Settings' ) ? (string) ANPA_Socios_Admin_Settings::landing_page_url() : '';
		return ANPA_Socios_Colab_Plantillas::render( ANPA_Socios_Colab_Plantillas::difusion( self::ofertas_html( $grupos, $ano ), $cal, $tele, self::url_segura( $area ) ) );
	}

	/**
	 * 1.107.0: what the next publication would contain right now (preview
	 * and test email). Read-only: releases nothing and marks nothing.
	 *
	 * @param  int $agora Unix time.
	 * @return array{cal:array<string,string>,grupos:array<int,array<string,mixed>>,ofertas:int,ano:int}
	 */
	public static function borrador( int $agora ): array {
		$grupos = class_exists( 'ANPA_Socios_Colab_Service' ) ? ANPA_Socios_Colab_Service::publicas() : array();
		$total  = 0;
		foreach ( $grupos as $g ) {
			$total += count( (array) ( $g['ofertas'] ?? array() ) );
		}
		return array(
			'cal'     => self::cal_para( $agora, self::modo() ),
			'grupos'  => $grupos,
			'ofertas' => $total,
			'ano'     => (int) wp_date( 'Y', $agora ),
		);
	}

	/**
	 * Remembers the last batch result for the settings screen.
	 *
	 * @param  array<string,mixed> $res Result.
	 * @return array<string,mixed>
	 */
	private static function gardar_resultado( array $res ): array {
		update_option( self::OPT_ULTIMA, $res, false );
		// 1.109.0: one summary line for the junta when something really went out.
		if ( (int) ( $res['post_id'] ?? 0 ) > 0 ) {
			$enviados = (int) ( $res['enviados'] ?? 0 );
			$linha    = $enviados > 0
				/* translators: 1: advantages published, 2: families emailed */
				? sprintf( __( 'Publicáronse %1$d vantaxes na web e enviouse o correo a %2$d familias.', 'anpa-socios' ), (int) ( $res['ofertas'] ?? 0 ), $enviados )
				/* translators: %d: advantages published */
				: sprintf( __( 'Publicáronse %d vantaxes na web.', 'anpa-socios' ), (int) ( $res['ofertas'] ?? 0 ) );
			$titulo   = __( 'Publicación das vantaxes da Rede de colaboradores', 'anpa-socios' );
			ANPA_Socios_Colab_Service::avisar_xunta( ANPA_Socios_Colab_Modulo::AVISO_CORREOS, $titulo . ' — ' . ANPA_Socios_Config::association_name(), '<h2>' . esc_html( $titulo ) . '</h2><p>' . esc_html( $linha ) . '</p>', $titulo, $linha, 'difusion' );
		}
		return $res;
	}

	// ── Content ────────────────────────────────────────────────────────

	/**
	 * Escaped HTML of the post (and of the email when $correo).
	 *
	 * @param  array<int,array<string,mixed>> $grupos   ANPA_Socios_Colab_Service::publicas().
	 * @param  array<string,string>           $cal      ANPA_Socios_Colab_Calendario::para().
	 * @param  int                            $ano      Year of the post (validity dates in another year show it).
	 * @param  string                         $telegram Telegram channel URL ('' = no link sentence).
	 * @param  bool                           $correo   Email version (adds the opt-out line).
	 * @param  string                         $area_url Member area URL for the opt-out line ('' = no link).
	 * @return string
	 */
	public static function contido_html( array $grupos, array $cal, int $ano, string $telegram, bool $correo, string $area_url ): string {
		$h = '<p>' . esc_html( (string) ( $cal['intro'] ?? '' ) ) . '</p>';
		$h .= self::ofertas_html( $grupos, $ano );
		$peche = esc_html__( 'Estas ofertas son exclusivas para as familias socias da ANPA: para usalas, amosa o carné de socio/a no establecemento.', 'anpa-socios' );
		if ( '' !== $telegram ) {
			$peche .= ' ' . esc_html__( 'Únete á canle de Telegram da ANPA para non perder ningunha oferta:', 'anpa-socios' ) . ' <a href="' . esc_url( $telegram ) . '" rel="noopener">' . esc_html( $telegram ) . '</a>';
		}
		$h .= '<p style="margin-top:24px">' . $peche . '</p>';

		if ( $correo ) {
			$baixa = esc_html__( 'Se non queres recibir este correo coas vantaxes dos colaboradores, podes desactivalo na área de socios, en «O meu carné de socio/a».', 'anpa-socios' );
			$area  = self::url_segura( $area_url );
			if ( '' !== $area ) {
				$baixa .= ' <a href="' . esc_url( $area ) . '">' . esc_html__( 'Ir á área de socios', 'anpa-socios' ) . '</a>';
			}
			$h .= '<p style="font-size:13px;color:#666">' . $baixa . '</p>';
		}
		return $h;
	}

	/**
	 * 1.114.0 (paso 3): the advantages of each shop (escaped HTML), as in the
	 * post and the families' email.
	 *
	 * @param  array<int,array<string,mixed>> $grupos ANPA_Socios_Colab_Service::publicas().
	 * @param  int                            $ano    Year of the post (validity dates in another year show it).
	 * @return string
	 */
	public static function ofertas_html( array $grupos, int $ano ): string {
		$h = '';
		foreach ( $grupos as $g ) {
			$c       = (array) ( $g['comercio'] ?? array() );
			$nome    = (string) ( $c['nome'] ?? '' );
			$logo    = self::url_segura( (string) ( $c['logo_url'] ?? '' ) );
			$web     = self::url_segura( (string) ( $c['url_web'] ?? '' ) );
			$cat     = trim( (string) ( $c['categoria_texto'] ?? '' ) );

			// 1.119.0: the logo next to the name, the name a link to the shop's
			// web (when it has one) and the category as a small tag. No phone
			// nor address: they are the shop's contact with the ANPA.
			$h .= '<div class="anpa-colab-pub-comercio" style="border-top:2px solid #e5e5e5;margin-top:24px;padding-top:12px">';
			$h .= '<h2 style="font-size:20px;line-height:1.3;margin:0 0 10px">';
			if ( '' !== $logo ) {
				$h .= '<img src="' . esc_url( $logo ) . '" alt="" width="48" height="48" style="width:48px;height:48px;object-fit:contain;vertical-align:middle;margin-right:10px;border-radius:8px;border:1px solid #e5e5e5;background:#ffffff"> ';
			}
			$h .= '' !== $web
				? '<a href="' . esc_url( $web ) . '" rel="noopener noreferrer" target="_blank" style="vertical-align:middle">' . esc_html( $nome ) . '</a>'
				: '<span style="vertical-align:middle">' . esc_html( $nome ) . '</span>';
			if ( '' !== $cat ) {
				$h .= ' <span style="display:inline-block;vertical-align:middle;margin-left:6px;padding:1px 8px;border-radius:999px;background:#eef7f2;color:#1f513b;font-size:12px;font-weight:600;line-height:1.6">' . esc_html( $cat ) . '</span>';
			}
			$h .= '</h2>';
			$h .= self::contacto_html( $c );

			foreach ( (array) ( $g['ofertas'] ?? array() ) as $o ) {
				$o      = (array) $o;
				$titulo = (string) ( $o['titulo'] ?? '' );
				// 1.119.0: only the offer's own image (the logo is next to the name).
				$imaxe  = self::url_segura( (string) ( $o['imaxe_url'] ?? '' ) );
				$desc   = trim( (string) ( $o['descricion'] ?? '' ) );
				$cond   = trim( (string) ( $o['condicions'] ?? '' ) );
				$usos   = isset( $o['usos_familia'] ) ? (int) $o['usos_familia'] : 1;
				$per    = 'dia' === (string) ( $o['usos_periodo'] ?? 'total' ) ? 'dia' : 'total';

				$h .= '<div class="anpa-colab-pub-oferta" style="margin:12px 0;padding:12px;border:1px solid #e5e5e5;border-radius:8px">';
				if ( '' !== $imaxe ) {
					$h .= '<p style="margin:0 0 8px"><img src="' . esc_url( $imaxe ) . '" alt="' . esc_attr( $titulo ) . '" width="120" style="max-width:120px;height:auto"></p>';
				}
				$h .= '<h3 style="font-size:17px;margin:0 0 4px">' . esc_html( $titulo ) . '</h3>';
				$h .= '<p style="margin:0 0 6px"><strong>' . esc_html( (string) ( $o['desconto'] ?? '' ) ) . '</strong></p>';
				if ( '' !== $desc ) {
					$h .= '<p style="margin:0 0 6px">' . nl2br( esc_html( $desc ), false ) . '</p>';
				}
				if ( '' !== $cond ) {
					$h .= '<p style="margin:0 0 6px"><em>' . esc_html__( 'Condicións:', 'anpa-socios' ) . '</em> ' . esc_html( $cond ) . '</p>';
				}
				$h .= '<ul style="margin:0;padding-left:20px">';
				$h .= '<li>' . esc_html( ANPA_Socios_Colab_Calendario::vixencia( (string) ( $o['valida_ata'] ?? '' ), $ano ) ) . '</li>';
				$h .= '<li>' . ( ! empty( $o['acumulable'] ) ? esc_html__( 'Acumulable con outras ofertas', 'anpa-socios' ) : esc_html__( 'Non acumulable con outras ofertas', 'anpa-socios' ) ) . '</li>';
				$h .= '<li>' . esc_html( ANPA_Socios_Colab_Calendario::usos_texto( $usos, $per ) ) . '</li>';
				$h .= '</ul></div>';
			}
			$h .= '</div>';
		}

		return $h;
	}

	/**
	 * 1.121.0: the shop's contact line under its name: the phone, the address
	 * and the email only when the shop allows each one, and its Instagram
	 * (ANPA_Socios_Colab::contacto_publico()). '' when there is nothing.
	 *
	 * @param  array<string,mixed> $c Shop (ANPA_Socios_Colab_Service::publicas()).
	 * @return string Escaped HTML with inline styles (email).
	 */
	public static function contacto_html( array $c ): string {
		$pub    = ANPA_Socios_Colab::contacto_publico( $c );
		$partes = array();
		if ( '' !== $pub['telefono'] ) {
			$tel      = ANPA_Socios_Colab::tel_href( $pub['telefono'] );
			$partes[] = esc_html__( 'Teléfono:', 'anpa-socios' ) . ' ' . ( '' !== $tel ? '<a href="' . esc_attr( $tel ) . '">' . esc_html( $pub['telefono'] ) . '</a>' : esc_html( $pub['telefono'] ) );
		}
		if ( '' !== $pub['enderezo'] ) {
			$partes[] = esc_html__( 'Enderezo:', 'anpa-socios' ) . ' ' . esc_html( $pub['enderezo'] );
		}
		if ( '' !== $pub['email'] ) {
			$partes[] = esc_html__( 'Correo:', 'anpa-socios' ) . ' <a href="' . esc_attr( 'mailto:' . $pub['email'] ) . '">' . esc_html( $pub['email'] ) . '</a>';
		}
		if ( '' !== $pub['instagram'] ) {
			$usuario  = '@' . trim( (string) substr( $pub['instagram'], strlen( 'https://www.instagram.com/' ) ), '/' );
			$partes[] = 'Instagram: <a href="' . esc_url( $pub['instagram'] ) . '" rel="noopener noreferrer" target="_blank">' . esc_html( $usuario ) . '</a>';
		}
		if ( array() === $partes ) {
			return '';
		}

		return '<p class="anpa-colab-pub-contacto" style="margin:0 0 10px;font-size:14px;line-height:1.5;color:#4d4d4d">' . implode( ' · ', $partes ) . '</p>';
	}

	/**
	 * An http(s) URL or ''.
	 *
	 * @param  string $u URL.
	 * @return string
	 */
	public static function url_segura( string $u ): string {
		$u = trim( $u );
		if ( '' === $u || ! preg_match( '#^https?://[^\s<>"]+$#i', $u ) ) {
			return '';
		}
		$s = strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) );
		return in_array( $s, array( 'http', 'https' ), true ) && '' !== (string) parse_url( $u, PHP_URL_HOST ) ? $u : '';
	}

	// ── Email ──────────────────────────────────────────────────────────

	/**
	 * Member families' addresses for the weekly email: every active member
	 * (the same list as the other mass emails) minus the families that turned
	 * the weekly email off in «O meu carné de socio/a».
	 *
	 * @return array<int,string>
	 */
	public static function destinatarios(): array {
		$fora = array_flip( self::emails_sen_correo() );
		$out  = array();
		// 1.112.0: the list of the core (it came from an Extraescolares class).
		foreach ( ANPA_Socios_DB::emails_socios_activos() as $e ) {
			if ( ! isset( $fora[ strtolower( trim( (string) $e ) ) ] ) ) {
				$out[] = (string) $e;
			}
		}
		return $out;
	}

	/**
	 * Addresses of the members of opted-out families (read-only; '' when the
	 * families table does not exist yet).
	 *
	 * @return array<int,string>
	 */
	private static function emails_sen_correo(): array {
		global $wpdb;
		$t = $wpdb->prefix . 'anpa_colab_familias';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table check.
		if ( $t !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) ) {
			return array();
		}
		$soc = ANPA_Socios_DB::tabela_socios();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own tables, read-only.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT s.email FROM {$soc} s INNER JOIN {$t} f ON f.familia_id = COALESCE(NULLIF(s.familia_id, 0), s.id) WHERE f.sen_correo = %d AND s.email <> ''", 1 ) );
		return array_map( static function ( $e ): string { return strtolower( trim( (string) $e ) ); }, is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Sends the families' email: visible recipient the junta's address, the
	 * families in Bcc batches of ANPA_Socios_Envio_Masivo::TAMANO_LOTE, from
	 * the association identity with the signature; one audit row in the
	 * mass-mail log («Correos masivos»).
	 *
	 * @param  array{subject:string,html:string} $correo 1.114.0: the rendered template colab_difusion.
	 * @param  bool              $manual From a junta's button.
	 * @param  array<int,string> $dest   1.107.0: recipients (destinatarios()).
	 * @return array{lotes:int,enviados:int,fallidos:int,lotes_fallidos:int}
	 */
	private static function enviar_correos( array $correo, bool $manual, array $dest ): array {
		$lotes = ANPA_Socios_Envio_Masivo::lotes( $dest );
		if ( array() === $lotes ) {
			return ANPA_Socios_Envio_Masivo::resumo( array() );
		}
		$to  = ANPA_Socios_Config::master_email();
		$out = array();
		$vai = '' !== trim( (string) ( $correo['subject'] ?? '' ) ) && '' !== trim( (string) ( $correo['html'] ?? '' ) );
		// 1.114.0 (paso 3): each batch through the plugin's send path (same
		// identity, wrapper and signature as before, plus the plain-text part).
		foreach ( $lotes as $lote ) {
			$ok = $vai && ANPA_Socios_Email::enviar_simple( $to, (string) $correo['subject'], (string) $correo['html'], array( ANPA_Socios_Envio_Masivo::cabeceira_bcc( $lote ) ) );
			$out[] = array( 'ok' => $ok, 'n' => count( $lote ) );
		}
		$resumo = ANPA_Socios_Envio_Masivo::resumo( $out );
		ANPA_Socios_Admin_Shared::write_audit_actor( $manual ? self::actor() : 'system', $manual ? 'admin' : 'system', 'email', ANPA_Socios_Envio_Masivo::etiqueta_auditoria( self::TAG_CORREO, $resumo ), 'masivo' );
		return $resumo;
	}

	/**
	 * 1.107.0: the test email, ONLY to the signed-in admin's own address,
	 * with the same wrapper and headers as the families' email. Marks
	 * nothing (neither announced offers nor the month's email).
	 *
	 * @param  string $email  Admin address.
	 * @param  string $asunto Subject.
	 * @param  string $html   Escaped HTML body.
	 * @return bool
	 */
	private static function enviar_proba( string $email, string $asunto, string $html ): bool {
		// 1.114.0 (paso 3): the plugin's send path (plain-text part included).
		return ANPA_Socios_Email::enviar_simple( $email, $asunto, $html );
	}

	// ── Seasonal image ─────────────────────────────────────────────────

	/**
	 * Featured image of a key: the junta's override, otherwise the plugin's
	 * PNG imported once into the media library (remembered by key + file
	 * hash, so a new version of the file is imported again). 0 = none.
	 *
	 * @param  string $clave Calendar key.
	 * @return int Attachment id.
	 */
	public static function imaxe_id( string $clave ): int {
		$over = self::imaxes()[ $clave ] ?? 0;
		if ( $over > 0 && wp_attachment_is_image( $over ) ) {
			return $over;
		}
		$ficheiro = self::ficheiro_imaxe( $clave, 'png' );
		if ( '' === $ficheiro ) {
			return 0;
		}
		$hash = (string) md5_file( $ficheiro );
		$imp  = get_option( self::OPT_IMPORTADAS, array() );
		$imp  = is_array( $imp ) ? $imp : array();
		$k    = $clave . '|' . $hash;
		if ( isset( $imp[ $k ] ) && wp_attachment_is_image( (int) $imp[ $k ] ) ) {
			return (int) $imp[ $k ];
		}
		$bits = (string) file_get_contents( $ficheiro ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- local plugin file.
		$up   = wp_upload_bits( 'anpa-colab-' . $clave . '-' . substr( $hash, 0, 8 ) . '.png', null, $bits );
		if ( ! empty( $up['error'] ) || empty( $up['file'] ) ) {
			return 0;
		}
		$titulo = ANPA_Socios_Colab_Calendario::claves()[ $clave ] ?? $clave;
		$id     = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => $titulo,
				'post_status'    => 'inherit',
			),
			$up['file']
		);
		if ( is_wp_error( $id ) || (int) $id <= 0 ) {
			return 0;
		}
		$id = (int) $id;
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $up['file'] ) );
		update_post_meta( $id, '_wp_attachment_image_alt', $titulo );
		$imp[ $k ] = $id;
		update_option( self::OPT_IMPORTADAS, $imp, false );
		return $id;
	}

	/**
	 * Path of a plugin illustration, or '' when missing.
	 *
	 * @param  string $clave Calendar key.
	 * @param  string $ext   'png' or 'svg'.
	 * @return string
	 */
	private static function ficheiro_imaxe( string $clave, string $ext ): string {
		if ( ! preg_match( '/^[a-z0-9-]+$/', $clave ) ) {
			return '';
		}
		$f = dirname( __DIR__ ) . '/' . ANPA_Socios_Colab_Calendario::DIR_IMAXES . $clave . '.' . $ext;
		return is_readable( $f ) ? $f : '';
	}

	/**
	 * Preview URL of a key for the settings screen.
	 *
	 * @param  string $clave Calendar key.
	 * @return string
	 */
	private static function previa_url( string $clave ): string {
		$over = self::imaxes()[ $clave ] ?? 0;
		if ( $over > 0 ) {
			$u = wp_get_attachment_image_url( $over, 'medium' );
			if ( is_string( $u ) && '' !== $u ) {
				return $u;
			}
		}
		return self::previa_orixinal( $clave );
	}

	// ── Admin screen ───────────────────────────────────────────────────

	/**
	 * Media library + the picker script on ANPA → Colaboradores only.
	 *
	 * @return void
	 */
	public static function enqueue_admin(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page check only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! class_exists( 'ANPA_Socios_Colab_Service' ) || ANPA_Socios_Colab_Service::ADMIN_SLUG !== $page || ! current_user_can( self::CAP ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script(
			'anpa-colab-publicacion-admin',
			plugins_url( 'assets/js/colab-publicacion-admin.js', dirname( __DIR__ ) . '/anpa-socios.php' ),
			array( 'anpa-socios-admin-dialogo' ),
			defined( 'ANPA_SOCIOS_VERSION' ) ? ANPA_SOCIOS_VERSION : '1',
			true
		);
	}

	/**
	 * «Difusión das vantaxes» section of ANPA → Colaboradores (1.107.0: was
	 * «Publicación semanal»). The usual case is short: mode + day and time,
	 * the months table and the next moments; campaigns, images and texts and
	 * the other settings stay collapsed.
	 * 1.108.0: printed in the «Difusión» tab only (`&vista=difusion`).
	 *
	 * @param  string $post Escaped admin-post URL.
	 * @return void
	 */
	public static function render_seccion( $post = '' ): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$post = '' !== (string) $post ? (string) $post : esc_url( admin_url( 'admin-post.php' ) );
		list( $h, $m ) = self::hora();
		$tz      = wp_timezone();
		$modo    = self::modo();
		$meses   = self::meses();
		$proxima = self::seguinte_saida();

		ANPA_Socios_Colab_Admin::card_open( __( 'Difusión das vantaxes', 'anpa-socios' ), 'colab-publicacion' );
		self::render_aviso();
		self::render_previa();
		$agardan = method_exists( 'ANPA_Socios_Colab_Service', 'pendentes_de_saida' ) ? (int) ANPA_Socios_Colab_Service::pendentes_de_saida() : 0;
		echo '<p>' . esc_html__( 'Unha vantaxe aprobada xa vale nas tendas. Aquí decides cando se anuncia na web (unha entrada con todas as vantaxes en vigor e o establecemento que as ofrece) e en que meses vai tamén por correo ás familias socias.', 'anpa-socios' ) . '</p>';
		echo '<p><strong>' . esc_html( self::texto_estado( $modo, $proxima, $agardan ) ) . '</strong></p>';
		self::render_ultima();

		echo '<form method="post" action="' . $post . '"><input type="hidden" name="action" value="' . esc_attr( self::ACCION_AXUSTES ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( self::ACCION_AXUSTES );
		echo '<table class="form-table" role="presentation"><tbody>';

		$modos = array(
			'desactivada' => array( __( 'Desactivada', 'anpa-socios' ), __( 'Non se publica nada só: só a man, cos botóns de máis abaixo.', 'anpa-socios' ) ),
			'semanal'     => array( __( 'Semanal', 'anpa-socios' ), __( 'O día e a hora fixados de cada semana, só se hai vantaxes novas aprobadas dende a última publicación.', 'anpa-socios' ) ),
			'mensual'     => array( __( 'Mensual', 'anpa-socios' ), __( 'O primeiro día fixado de cada mes (por exemplo, o primeiro xoves), sempre que haxa vantaxes en vigor, sexan novas ou non.', 'anpa-socios' ) ),
		);
		echo '<tr><th scope="row">' . esc_html__( 'Publicación automática', 'anpa-socios' ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html__( 'Publicación automática', 'anpa-socios' ) . '</legend>';
		foreach ( $modos as $k => $t ) {
			echo '<label class="anpa-colab-radio"><input type="radio" name="modo" value="' . esc_attr( $k ) . '"' . checked( $modo, $k, false ) . '> <strong>' . esc_html( $t[0] ) . '</strong> — ' . esc_html( $t[1] ) . '</label>';
		}
		echo '</fieldset></td></tr>';

		echo '<tr><th scope="row"><label for="colab-pub-dia">' . esc_html__( 'Día e hora', 'anpa-socios' ) . '</label></th><td><select id="colab-pub-dia" name="dia">';
		foreach ( ANPA_Socios_Colab_Calendario::NOMES_DIA as $n => $nome ) {
			echo '<option value="' . (int) $n . '"' . selected( self::dia(), $n, false ) . '>' . esc_html( ucfirst( $nome ) ) . '</option>';
		}
		echo '</select> <input type="time" name="hora" step="60" value="' . esc_attr( sprintf( '%02d:%02d', $h, $m ) ) . '" aria-label="' . esc_attr__( 'Hora', 'anpa-socios' ) . '">';
		echo '<p class="description">' . esc_html__( 'Hora do sitio. No modo mensual, o primeiro día da semana escollido de cada mes. A publicación faise na primeira revisión automática despois desa hora (cada hora); se a web estivo parada máis de 72 horas, esa publicación xa non se fai.', 'anpa-socios' ) . '</p></td></tr>';
		echo '</tbody></table>';

		self::render_meses( $meses );
		self::render_proximas( $modo, $meses, $tz );

		echo '<details class="anpa-colab-detalle"><summary><strong>' . esc_html__( 'Campañas e datas (modo semanal)', 'anpa-socios' ) . '</strong></summary>';
		self::render_campanas();
		echo '</details>';

		echo '<details class="anpa-colab-detalle"><summary><strong>' . esc_html__( 'Imaxes e textos de cada tema', 'anpa-socios' ) . '</strong></summary>';
		self::render_temas();
		echo '</details>';

		echo '<details class="anpa-colab-detalle"><summary><strong>' . esc_html__( 'Outros axustes', 'anpa-socios' ) . '</strong></summary>';
		self::render_outros();
		echo '</details>';

		submit_button( __( 'Gardar a difusión das vantaxes', 'anpa-socios' ), 'primary', 'submit', false );
		echo '</form>';
		ANPA_Socios_Colab_Admin::card_close();

		// ── Preview and test email ─────────────────────────────────────
		ANPA_Socios_Colab_Admin::card_open( __( 'Comprobar antes de publicar', 'anpa-socios' ) );
		echo '<p class="description">' . esc_html__( 'Co que hai gardado e as vantaxes en vigor agora mesmo. Non publica nada nin marca nada como anunciado.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . $post . '" class="anpa-colab-inline-bloque anpa-colab-inline-sep"><input type="hidden" name="action" value="' . esc_attr( self::ACCION_PREVIA ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( self::ACCION_PREVIA );
		submit_button( __( 'Ver como quedaría', 'anpa-socios' ), 'secondary', 'submit', false );
		echo '</form>';
		$eu = wp_get_current_user();
		echo '<form method="post" action="' . $post . '" class="anpa-colab-inline-bloque"><input type="hidden" name="action" value="' . esc_attr( self::ACCION_PROBA ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( self::ACCION_PROBA );
		submit_button( __( 'Enviarme unha proba', 'anpa-socios' ), 'secondary', 'submit', false );
		if ( $eu instanceof WP_User && '' !== (string) $eu->user_email ) {
			/* translators: %s: the admin's own email address */
			echo ' <span class="description">' . esc_html( sprintf( __( 'Só a %s.', 'anpa-socios' ), (string) $eu->user_email ) ) . '</span>';
		}
		echo '</form>';
		ANPA_Socios_Colab_Admin::card_close();

		$correo_agora = self::correo_permitido( time() );

		ANPA_Socios_Colab_Admin::card_open( __( 'Publicar agora as ofertas pendentes', 'anpa-socios' ) );
		echo '<form method="post" action="' . $post . '" data-confirmar="' . esc_attr__( 'Publicar agora a entrada coas ofertas novas?', 'anpa-socios' ) . '" data-confirmar-titulo="' . esc_attr__( 'Publicar as ofertas novas?', 'anpa-socios' ) . '" data-confirmar-accion="' . esc_attr__( 'Publicar', 'anpa-socios' ) . '" class="anpa-colab-pub-agora"><input type="hidden" name="action" value="' . esc_attr( self::ACCION_AGORA ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( self::ACCION_AGORA );
		echo '<p>';
		self::render_correo_manual( $correo_agora, $meses, 'colab-agora-correo' );
		echo '</p>';
		submit_button( __( 'Publicar agora', 'anpa-socios' ), 'secondary', 'submit', false, $agardan > 0 ? array() : array( 'disabled' => 'disabled' ) );
		echo ' <span class="description">' . esc_html__( 'Publica xa a entrada coas ofertas aprobadas que aínda non saíron, sen agardar ao día fixado. No modo semanal, ese día xa non sairá nada, agás que se aproben máis ofertas antes.', 'anpa-socios' ) . '</span>';
		echo '</form>';
		ANPA_Socios_Colab_Admin::card_close();

		// ── Special publication: the junta chooses text and image ───────
		$hoxe = self::cal_para( time(), $modo );
		ANPA_Socios_Colab_Admin::card_open( __( 'Publicación especial coas ofertas en vigor', 'anpa-socios' ) );
		echo '<p class="description">' . esc_html__( 'Lanza unha entrada con todas as ofertas en vigor, haxa ou non ofertas novas. As ofertas caducadas ou retiradas non se publican. Proponse o título, o texto e a imaxe que tocarían hoxe: podes cambialos antes de publicar.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . $post . '" data-confirmar="' . esc_attr__( 'Publicar agora esta entrada coas ofertas en vigor?', 'anpa-socios' ) . '" data-confirmar-titulo="' . esc_attr__( 'Publicar as ofertas en vigor?', 'anpa-socios' ) . '" data-confirmar-accion="' . esc_attr__( 'Publicar', 'anpa-socios' ) . '" class="anpa-colab-pub-agora"><input type="hidden" name="action" value="' . esc_attr( self::ACCION_ESPECIAL ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.
		wp_nonce_field( self::ACCION_ESPECIAL );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="colab-esp-titulo">' . esc_html__( 'Título', 'anpa-socios' ) . '</label></th><td><input type="text" id="colab-esp-titulo" name="titulo" class="large-text" maxlength="' . (int) self::MAX_TITULO . '" value="' . esc_attr( $hoxe['titulo'] ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="colab-esp-intro">' . esc_html__( 'Texto de presentación', 'anpa-socios' ) . '</label></th><td><textarea id="colab-esp-intro" name="intro" rows="4" class="large-text" maxlength="' . (int) self::MAX_INTRO . '">' . esc_textarea( $hoxe['intro'] ) . '</textarea><p class="description">' . esc_html__( 'Despois deste texto van as ofertas e, ao final, a invitación á canle de Telegram.', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="colab-esp-imaxe">' . esc_html__( 'Imaxe', 'anpa-socios' ) . '</label></th><td><select id="colab-esp-imaxe" name="clave">';
		foreach ( ANPA_Socios_Colab_Calendario::claves() as $clave => $nome ) {
			echo '<option value="' . esc_attr( $clave ) . '"' . selected( $hoxe['clave'], $clave, false ) . '>' . esc_html( $nome ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Úsase a imaxe dese tema (a túa, se a cambiaches en «Imaxes e textos de cada tema»).', 'anpa-socios' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Correo ás familias', 'anpa-socios' ) . '</th><td>';
		self::render_correo_manual( $correo_agora, $meses, 'colab-esp-correo' );
		echo '</td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Publicar a entrada especial', 'anpa-socios' ), 'secondary', 'submit', false );
		echo '</form>';
		ANPA_Socios_Colab_Admin::card_close();
	}

	/**
	 * Status line under the heading.
	 *
	 * @param  string $modo    Mode.
	 * @param  int    $proxima Next scheduled moment (0 = none).
	 * @param  int    $agardan Approved offers not announced yet.
	 * @return string
	 */
	private static function texto_estado( string $modo, int $proxima, int $agardan ): string {
		$tz = wp_timezone();
		if ( 'desactivada' === $modo ) {
			$txt = __( 'A publicación automática está desactivada: non se publica nada só.', 'anpa-socios' );
			if ( $agardan > 0 ) {
				/* translators: %d: number of offers */
				$txt .= ' ' . sprintf( _n( 'Hai %d oferta nova aprobada pendente de anunciar.', 'Hai %d ofertas novas aprobadas pendentes de anunciar.', $agardan, 'anpa-socios' ), $agardan );
			}
			return $txt;
		}
		if ( $proxima <= 0 ) {
			return __( 'Ningún mes está marcado para publicar: non sairá nada só.', 'anpa-socios' );
		}
		$cal   = self::cal_para( $proxima, $modo );
		$cando = ANPA_Socios_Colab_Calendario::texto_saida( $proxima, $tz );
		if ( 'mensual' === $modo ) {
			/* translators: 1: next moment («o xoves 3 ás 16:00»), 2: post title */
			return sprintf( __( 'Próxima publicación mensual: %1$s, co título «%2$s», se hai algunha vantaxe en vigor.', 'anpa-socios' ), $cando, $cal['titulo'] );
		}
		if ( $agardan > 0 ) {
			/* translators: 1: number of offers, 2: next batch («o xoves 3 ás 16:00»), 3: post title */
			return sprintf( _n( 'Hai %1$d oferta nova aprobada: sairá %2$s, co título «%3$s».', 'Hai %1$d ofertas novas aprobadas: sairán %2$s, co título «%3$s».', $agardan, 'anpa-socios' ), $agardan, $cando, $cal['titulo'] );
		}
		/* translators: %s: next batch («o xoves 3 ás 16:00») */
		return sprintf( __( 'Agora mesmo non hai ofertas novas pendentes de publicar: %s non sairá nada, agás que se aprobe algunha antes.', 'anpa-socios' ), $cando );
	}

	/**
	 * Months table: Mes | Publicar | Correo | Tema.
	 *
	 * @param  array<int,array<string,mixed>> $meses Months table.
	 * @return void
	 */
	private static function render_meses( array $meses ): void {
		$claves = ANPA_Socios_Colab_Calendario::claves();
		echo '<h3>' . esc_html__( 'Meses', 'anpa-socios' ) . '</h3>';
		echo '<p class="description anpa-colab-bloque">' . esc_html__( 'Un mes sen marcar en «Publicar» non publica nada só: as vantaxes aprobadas agardan á seguinte publicación. O correo ás familias sae como moito unha vez ao mes, coa primeira publicación dun mes marcado en «Correo» (tamén as feitas a man); as seguintes dese mes van só á web. A columna «Tema» só se usa no modo mensual.', 'anpa-socios' ) . '</p>';
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><thead><tr><th scope="col">' . esc_html__( 'Mes', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Publicar', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Correo', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Tema (modo mensual)', 'anpa-socios' ) . '</th></tr></thead><tbody>';
		for ( $n = 1; $n <= 12; $n++ ) {
			$nome = ucfirst( ANPA_Socios_Colab_Calendario::NOMES_MES[ $n ] );
			echo '<tr><th scope="row">' . esc_html( $nome ) . '</th>';
			/* translators: %s: month */
			echo '<td><input type="checkbox" name="meses[' . (int) $n . '][pub]" value="1"' . checked( ! empty( $meses[ $n ]['pub'] ), true, false ) . ' aria-label="' . esc_attr( sprintf( __( 'Publicar en %s', 'anpa-socios' ), $nome ) ) . '"></td>';
			/* translators: %s: month */
			echo '<td><input type="checkbox" name="meses[' . (int) $n . '][correo]" value="1"' . checked( ! empty( $meses[ $n ]['correo'] ), true, false ) . ' aria-label="' . esc_attr( sprintf( __( 'Correo ás familias en %s', 'anpa-socios' ), $nome ) ) . '"></td>';
			/* translators: %s: month */
			echo '<td><select name="meses[' . (int) $n . '][tema]" aria-label="' . esc_attr( sprintf( __( 'Tema de %s', 'anpa-socios' ), $nome ) ) . '">';
			foreach ( $claves as $k => $etiqueta ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( (string) ( $meses[ $n ]['tema'] ?? '' ), $k, false ) . '>' . esc_html( $etiqueta ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * «Próximas publicacións»: the next 6 scheduled moments with theme and
	 * whether they would carry the email.
	 *
	 * @param  string                         $modo  Mode.
	 * @param  array<int,array<string,mixed>> $meses Months table.
	 * @param  DateTimeZone                   $tz    Site timezone.
	 * @return void
	 */
	private static function render_proximas( string $modo, array $meses, DateTimeZone $tz ): void {
		echo '<h3>' . esc_html__( 'Próximas publicacións', 'anpa-socios' ) . '</h3>';
		if ( 'desactivada' === $modo ) {
			echo '<p>' . esc_html__( 'Desactivada: non hai publicacións automáticas.', 'anpa-socios' ) . '</p>';
			return;
		}
		$lista = self::proximas( time(), 6 );
		if ( array() === $lista ) {
			echo '<p>' . esc_html__( 'Ningún mes está marcado para publicar.', 'anpa-socios' ) . '</p>';
			return;
		}
		$claves = ANPA_Socios_Colab_Calendario::claves();
		$ano    = (int) wp_date( 'Y' );
		$ultimo = self::correo_mes();
		$co     = array();
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><thead><tr><th scope="col">' . esc_html__( 'Data', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Tema', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Correo ás familias', 'anpa-socios' ) . '</th></tr></thead><tbody>';
		foreach ( $lista as $ts ) {
			$d     = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
			$ym    = $d->format( 'Y-m' );
			$mes   = (int) $d->format( 'n' );
			$leva  = ! isset( $co[ $ym ] ) && ANPA_Socios_Colab_Calendario::correo_toca( ! empty( $meses[ $mes ]['correo'] ), $ultimo, $ym );
			if ( $leva ) {
				$co[ $ym ] = true;
			}
			$tema  = self::cal_para( $ts, $modo )['clave'];
			$texto = ucfirst( ANPA_Socios_Colab_Calendario::NOMES_DIA[ (int) $d->format( 'N' ) ] ) . ' ' . ANPA_Socios_Colab_Calendario::data_en_palabras( $d->format( 'Y-m-d' ), $ano ) . ' · ' . $d->format( 'H:i' );
			echo '<tr><td>' . esc_html( $texto ) . '</td><td>' . esc_html( $claves[ $tema ] ?? $tema ) . '</td><td>' . ( $leva ? esc_html__( 'Si', 'anpa-socios' ) : esc_html__( 'Non', 'anpa-socios' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		if ( 'semanal' === $modo ) {
			echo '<p class="description">' . esc_html__( 'No modo semanal cada data só publica se hai vantaxes novas aprobadas; o correo iría coa primeira publicación que se faga nun mes marcado.', 'anpa-socios' ) . '</p>';
		}
	}

	/**
	 * «Campañas e datas (modo semanal)»: «automática» flag and window of each
	 * campaign (fixed dates as day + month, movable feasts as days before).
	 *
	 * @return void
	 */
	private static function render_campanas(): void {
		$conf   = self::campanas_conf();
		$claves = ANPA_Socios_Colab_Calendario::claves();
		$hoxe   = (string) wp_date( 'Y-m-d' );
		$ano    = (int) wp_date( 'Y' );
		echo '<p class="description anpa-colab-bloque">' . esc_html__( 'No modo semanal (e ao publicar a man se non está no mensual), a entrada usa a campaña automática en cuxas datas cae o día; se non hai ningunha, a do mes. Unha campaña sen marcar non se usa soa, pero podes escollela na publicación especial. As datas que cruzan o fin de ano valen (por exemplo, do 27/12 ao 06/01).', 'anpa-socios' ) . '</p>';
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><thead><tr><th scope="col">' . esc_html__( 'Campaña', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Automática', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Datas', 'anpa-socios' ) . '</th></tr></thead><tbody>';
		foreach ( ANPA_Socios_Colab_Calendario::CAMPANAS as $k ) {
			$c    = $conf[ $k ];
			$nome = $claves[ $k ] ?? $k;
			$base = 'campanas[' . $k . ']';
			$id   = 'colab-camp-' . $k;
			echo '<tr><th scope="row">' . esc_html( $nome ) . '</th>';
			/* translators: %s: campaign */
			echo '<td><input type="checkbox" name="' . esc_attr( $base . '[auto]' ) . '" value="1"' . checked( ! empty( $c['auto'] ), true, false ) . ' aria-label="' . esc_attr( sprintf( __( '%s automática', 'anpa-socios' ), $nome ) ) . '"></td><td>';
			if ( isset( ANPA_Socios_Colab_Calendario::MOBILES[ $k ] ) ) {
				echo '<label><input type="number" id="' . esc_attr( $id . '-dias' ) . '" name="' . esc_attr( $base . '[dias]' ) . '" min="' . (int) ANPA_Socios_Colab_Calendario::DIAS_MIN . '" max="' . (int) ANPA_Socios_Colab_Calendario::DIAS_MAX . '" step="1" class="small-text" value="' . (int) $c['dias'] . '"> ' . esc_html__( 'días antes da festa', 'anpa-socios' ) . '</label>';
				$x = ANPA_Socios_Colab_Calendario::seguinte_xanela( $k, $hoxe, $conf );
				if ( null !== $x ) {
					/* translators: 1: start date, 2: end date */
					echo '<br><span class="description">' . esc_html( sprintf( __( 'Próxima: do %1$s ao %2$s.', 'anpa-socios' ), ANPA_Socios_Colab_Calendario::data_en_palabras( $x['dende'], $ano ), ANPA_Socios_Colab_Calendario::data_en_palabras( $x['ata'], $ano ) ) ) . '</span>';
				}
			} else {
				echo esc_html__( 'dende', 'anpa-socios' ) . ' ';
				self::render_dia_mes( $base, 'dende', (string) $c['dende'], $nome );
				echo ' ' . esc_html__( 'ata', 'anpa-socios' ) . ' ';
				self::render_dia_mes( $base, 'ata', (string) $c['ata'], $nome );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Day + month inputs of one end of a fixed window.
	 *
	 * @param  string $base  Field name prefix.
	 * @param  string $cal   'dende' or 'ata'.
	 * @param  string $md    'MM-DD'.
	 * @param  string $nome  Campaign label (accessible names).
	 * @return void
	 */
	private static function render_dia_mes( string $base, string $cal, string $md, string $nome ): void {
		$p   = explode( '-', $md );
		$mes = (int) ( $p[0] ?? 1 );
		$dia = (int) ( $p[1] ?? 1 );
		$fin = 'ata' === $cal;
		/* translators: %s: campaign */
		$et_dia = $fin ? sprintf( __( 'Día final de %s', 'anpa-socios' ), $nome ) : sprintf( __( 'Día inicial de %s', 'anpa-socios' ), $nome );
		/* translators: %s: campaign */
		$et_mes = $fin ? sprintf( __( 'Mes final de %s', 'anpa-socios' ), $nome ) : sprintf( __( 'Mes inicial de %s', 'anpa-socios' ), $nome );
		echo '<input type="number" name="' . esc_attr( $base . '[' . $cal . '_d]' ) . '" min="1" max="31" step="1" class="small-text" value="' . (int) $dia . '" aria-label="' . esc_attr( $et_dia ) . '"> ';
		echo '<select name="' . esc_attr( $base . '[' . $cal . '_m]' ) . '" aria-label="' . esc_attr( $et_mes ) . '">';
		foreach ( ANPA_Socios_Colab_Calendario::NOMES_MES as $n => $nm ) {
			echo '<option value="' . (int) $n . '"' . selected( $mes, $n, false ) . '>' . esc_html( $nm ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * «Imaxes e textos de cada tema»: the seasonal switch, then per theme the
	 * image picker and the title / intro overrides.
	 *
	 * @return void
	 */
	private static function render_temas(): void {
		echo '<p><label><input type="checkbox" name="auto_tema" value="1"' . checked( self::auto_tema(), true, false ) . '> <strong>' . esc_html__( 'Usar a imaxe e o texto de cada época', 'anpa-socios' ) . '</strong></label></p>';
		echo '<p class="description anpa-colab-bloque">' . esc_html__( 'Se o desmarcas, todas as publicacións (automáticas e a man) usan o tema «Xeral (comercio local e ANPA)». Podes cambiar calquera imaxe por unha túa da mediateca e escribir o teu título e o teu texto; cos campos baleiros úsanse os da ANPA, que van alternando.', 'anpa-socios' ) . '</p>';
		echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table"><thead><tr><th scope="col">' . esc_html__( 'Tema', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Imaxe', 'anpa-socios' ) . '</th><th scope="col">' . esc_html__( 'Título e texto', 'anpa-socios' ) . '</th></tr></thead><tbody>';
		$over   = self::imaxes();
		$textos = self::textos_propios();
		$orix   = ANPA_Socios_Colab_Calendario::textos();
		foreach ( ANPA_Socios_Colab_Calendario::claves() as $clave => $nome ) {
			$campo  = 'colab-pub-imaxe-' . $clave;
			$previa = self::previa_url( $clave );
			$tid    = 'colab-pub-titulo-' . $clave;
			$iid    = 'colab-pub-intro-' . $clave;
			echo '<tr><th scope="row" class="anpa-colab-tema-nome">' . esc_html( $nome ) . '</th><td class="anpa-colab-tema-imaxe">';
			echo '<img id="' . esc_attr( $campo ) . '-previa" src="' . esc_url( $previa ) . '" alt="" width="160" height="84" class="anpa-colab-tema-previa"' . ( '' === $previa ? ' style="display:none"' : '' ) . ' data-orixinal="' . esc_url( self::previa_orixinal( $clave ) ) . '"><br>';
			echo '<input type="hidden" id="' . esc_attr( $campo ) . '" name="imaxes[' . esc_attr( $clave ) . ']" value="' . (int) ( $over[ $clave ] ?? 0 ) . '">';
			echo '<button type="button" class="button anpa-colab-pub-escoller" data-campo="' . esc_attr( $campo ) . '" data-titulo="' . esc_attr( $nome ) . '" data-boton="' . esc_attr__( 'Usar esta imaxe', 'anpa-socios' ) . '">' . esc_html__( 'Escoller', 'anpa-socios' ) . '</button> ';
			echo '<button type="button" class="button-link anpa-colab-pub-restaurar" data-campo="' . esc_attr( $campo ) . '">' . esc_html__( 'Usar a da ANPA', 'anpa-socios' ) . '</button>';
			echo '</td><td>';
			/* translators: %s: theme */
			echo '<input type="text" id="' . esc_attr( $tid ) . '" name="textos[' . esc_attr( $clave ) . '][titulo]" class="large-text" maxlength="' . (int) self::MAX_TITULO . '" value="' . esc_attr( $textos[ $clave ]['titulo'] ?? '' ) . '" placeholder="' . esc_attr( $orix[ $clave ][0][0] ?? '' ) . '" aria-label="' . esc_attr( sprintf( __( 'Título de %s', 'anpa-socios' ), $nome ) ) . '">';
			/* translators: %s: theme */
			echo '<textarea id="' . esc_attr( $iid ) . '" name="textos[' . esc_attr( $clave ) . '][intro]" rows="2" class="large-text" maxlength="' . (int) self::MAX_INTRO . '" placeholder="' . esc_attr( $orix[ $clave ][0][1] ?? '' ) . '" aria-label="' . esc_attr( sprintf( __( 'Texto de %s', 'anpa-socios' ), $nome ) ) . '">' . esc_textarea( $textos[ $clave ]['intro'] ?? '' ) . '</textarea>';
			echo '<button type="button" class="button-link anpa-colab-pub-limpar" data-campos="' . esc_attr( $tid . ' ' . $iid ) . '">' . esc_html__( 'Restaurar os textos orixinais', 'anpa-socios' ) . '</button>';
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * «Outros axustes»: category, author and Telegram channel.
	 *
	 * @return void
	 */
	private static function render_outros(): void {
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="colab-pub-termo">' . esc_html__( 'Categoría das entradas', 'anpa-socios' ) . '</label></th><td>';
		$novas   = get_term_by( 'slug', self::SLUG_PROHIBIDO, 'category' );
		$propia  = get_term_by( 'slug', self::TERMO_SLUG, 'category' );
		$excluir = array();
		if ( $novas instanceof WP_Term ) {
			$excluir[] = (int) $novas->term_id;
		}
		if ( $propia instanceof WP_Term ) {
			$excluir[] = (int) $propia->term_id;
		}
		wp_dropdown_categories(
			array(
				'name'              => 'termo',
				'id'                => 'colab-pub-termo',
				'taxonomy'          => 'category',
				'hide_empty'        => false,
				'exclude'           => $excluir,
				'selected'          => (int) get_option( self::OPT_TERMO, 0 ),
				'show_option_none'  => __( 'Ofertas para socios (recomendada)', 'anpa-socios' ),
				'option_none_value' => '0',
			)
		);
		echo '<p class="description">' . esc_html__( 'As entradas das ofertas levan sempre a súa propia categoría, nunca «Novas».', 'anpa-socios' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="colab-pub-autor">' . esc_html__( 'Autor/a das entradas', 'anpa-socios' ) . '</label></th><td>';
		wp_dropdown_users(
			array(
				'name'              => 'autor',
				'id'                => 'colab-pub-autor',
				'capability'        => array( 'publish_posts' ),
				'selected'          => (int) get_option( self::OPT_AUTOR, 0 ),
				'show_option_none'  => __( 'A primeira persoa administradora', 'anpa-socios' ),
				'option_none_value' => '0',
			)
		);
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="colab-pub-telegram">' . esc_html__( 'Canle de Telegram da ANPA', 'anpa-socios' ) . '</label></th><td><input type="url" id="colab-pub-telegram" name="telegram" class="regular-text" placeholder="https://t.me/…" value="' . esc_attr( self::telegram_url() ) . '"><p class="description">' . esc_html__( 'A entrada e o correo rematan invitando a unirse a esta canle para non perder ningunha oferta. Baleiro: sen ligazón.', 'anpa-socios' ) . '</p></td></tr>';
		echo '</tbody></table>';
	}

	/**
	 * The «Enviar tamén por correo ás familias» box of a manual publication,
	 * or a short note saying why it cannot carry the email.
	 *
	 * @param  bool                           $permitido correo_permitido( now ).
	 * @param  array<int,array<string,mixed>> $meses     Months table.
	 * @param  string                         $id        Field id.
	 * @return void
	 */
	private static function render_correo_manual( bool $permitido, array $meses, string $id ): void {
		if ( $permitido ) {
			echo '<label for="' . esc_attr( $id ) . '"><input type="checkbox" id="' . esc_attr( $id ) . '" name="correo" value="1"> ' . esc_html__( 'Enviar tamén por correo ás familias', 'anpa-socios' ) . '</label> <span class="description">' . esc_html__( 'Será o único correo deste mes. Non o reciben as familias que o desactivaron na área de socios.', 'anpa-socios' ) . '</span>';
			return;
		}
		$mes = (int) wp_date( 'n' );
		if ( empty( $meses[ $mes ]['correo'] ) ) {
			echo '<span class="description">' . esc_html__( 'Só na web: este mes non ten marcado o correo ás familias na táboa de meses.', 'anpa-socios' ) . '</span>';
			return;
		}
		echo '<span class="description">' . esc_html__( 'Só na web: este mes xa saíu o correo ás familias (como moito un ao mes).', 'anpa-socios' ) . '</span>';
	}

	/**
	 * «Ver como quedaría»: title, image and content the next publication
	 * would have right now (after the preview action's redirect).
	 *
	 * @return void
	 */
	private static function render_previa(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice key.
		$k = isset( $_GET[ self::QS_MSG ] ) ? sanitize_key( wp_unslash( $_GET[ self::QS_MSG ] ) ) : '';
		if ( 'previa' !== $k ) {
			return;
		}
		$b = self::borrador( time() );
		echo '<details open class="anpa-colab-detalle anpa-colab-bloque anpa-colab-vista"><summary><strong>' . esc_html__( 'Vista previa da seguinte publicación', 'anpa-socios' ) . '</strong></summary>';
		if ( $b['ofertas'] <= 0 ) {
			echo '<p>' . esc_html__( 'Agora mesmo non hai ningunha vantaxe en vigor: non se publicaría nada.', 'anpa-socios' ) . '</p></details>';
			return;
		}
		$previa = self::previa_url( (string) $b['cal']['clave'] );
		if ( '' !== $previa ) {
			echo '<p><img src="' . esc_url( $previa ) . '" alt="" width="320" class="anpa-colab-vista-imaxe"></p>';
		}
		echo '<h3 class="anpa-colab-vista-titulo">' . esc_html( (string) $b['cal']['titulo'] ) . '</h3>';
		echo wp_kses_post( self::contido_html( $b['grupos'], $b['cal'], (int) $b['ano'], self::telegram_url(), false, '' ) );
		echo '</details>';
	}

	/**
	 * Plugin image URL of a key (what «Usar a da ANPA» restores in the preview).
	 *
	 * @param  string $clave Calendar key.
	 * @return string
	 */
	private static function previa_orixinal( string $clave ): string {
		foreach ( array( 'png', 'svg' ) as $ext ) {
			if ( '' !== self::ficheiro_imaxe( $clave, $ext ) ) {
				return plugins_url( ANPA_Socios_Colab_Calendario::DIR_IMAXES . $clave . '.' . $ext, dirname( __DIR__ ) . '/anpa-socios.php' );
			}
		}
		return '';
	}

	/**
	 * Last batch result line.
	 *
	 * @return void
	 */
	private static function render_ultima(): void {
		$u = get_option( self::OPT_ULTIMA, array() );
		if ( ! is_array( $u ) || empty( $u['ts'] ) ) {
			return;
		}
		$cando = wp_date( 'j/n/Y H:i', (int) $u['ts'] );
		$txt   = array(
			'publicada'     => __( 'publicouse a entrada', 'anpa-socios' ),
			'sen_novas'     => __( 'non se publicou porque non había ofertas novas', 'anpa-socios' ),
			'sen_ofertas'   => __( 'non se publicou porque non había ofertas en vigor', 'anpa-socios' ),
			'sen_categoria' => __( 'non se publicou porque non se puido crear a categoría', 'anpa-socios' ),
			'erro'          => __( 'non se puido publicar', 'anpa-socios' ),
		);
		$motivo = (string) ( $u['motivo'] ?? 'erro' );
		/* translators: 1: date and time, 2: what happened */
		$linea = sprintf( __( 'Última publicación (%1$s): %2$s.', 'anpa-socios' ), $cando, $txt[ $motivo ] ?? $txt['erro'] );
		echo '<p>' . esc_html( $linea );
		if ( 'publicada' === $motivo && (int) ( $u['post_id'] ?? 0 ) > 0 ) {
			$url = get_permalink( (int) $u['post_id'] );
			if ( is_string( $url ) && '' !== $url ) {
				echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Ver entrada', 'anpa-socios' ) . '</a>';
			}
			// Results before 1.107.0 have no 'correo' key: the email always went then.
			if ( ! array_key_exists( 'correo', $u ) || ! empty( $u['correo'] ) ) {
				/* translators: 1: offers, 2: emails sent, 3: emails failed */
				echo ' ' . esc_html( sprintf( __( '(%1$d ofertas; correos: %2$d enviados, %3$d fallidos)', 'anpa-socios' ), (int) ( $u['ofertas'] ?? 0 ), (int) ( $u['enviados'] ?? 0 ), (int) ( $u['fallidos'] ?? 0 ) ) );
			} else {
				/* translators: %d: offers */
				echo ' ' . esc_html( sprintf( __( '(%d ofertas; só na web, sen correo)', 'anpa-socios' ), (int) ( $u['ofertas'] ?? 0 ) ) );
			}
		}
		echo '</p>';
	}

	/**
	 * Notice after a redirect.
	 *
	 * @return void
	 */
	private static function render_aviso(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice key.
		$k = isset( $_GET[ self::QS_MSG ] ) ? sanitize_key( wp_unslash( $_GET[ self::QS_MSG ] ) ) : '';
		$m = array(
			'gardado'       => array( 'success', __( 'Difusión das vantaxes gardada.', 'anpa-socios' ) ),
			'publicada'     => array( 'success', __( 'Entrada publicada coas ofertas en vigor.', 'anpa-socios' ) ),
			'sen_ofertas'   => array( 'warning', __( 'Non se publicou nada: non hai ningunha oferta en vigor.', 'anpa-socios' ) ),
			'sen_novas'     => array( 'warning', __( 'Non se publicou nada: non hai ofertas novas aprobadas pendentes de publicar.', 'anpa-socios' ) ),
			'sen_categoria' => array( 'error', __( 'Non se publicou nada: non se puido crear a categoría «Ofertas para socios».', 'anpa-socios' ) ),
			'erro'          => array( 'error', __( 'Non se puido publicar a entrada.', 'anpa-socios' ) ),
			'proba_ok'      => array( 'success', __( 'Enviouse a proba só ao teu correo.', 'anpa-socios' ) ),
			'proba_erro'    => array( 'error', __( 'Non se puido enviar a proba ao teu correo.', 'anpa-socios' ) ),
			'proba_sen'     => array( 'warning', __( 'Non se enviou a proba: non hai ningunha vantaxe en vigor.', 'anpa-socios' ) ),
		);
		if ( isset( $m[ $k ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $m[ $k ][0] ) . ' is-dismissible"><p>' . esc_html( $m[ $k ][1] ) . '</p></div>';
		}
	}

	/**
	 * Saves the settings (capability + nonce, PRG). 1.107.0: a different
	 * mode, weekday or time re-primes the «done» marker with the latest
	 * moment of the new schedule, so saving never publishes at once.
	 *
	 * @return void
	 */
	public static function handle_axustes(): void {
		self::gardia( self::ACCION_AXUSTES );
		list( $h0, $m0 ) = self::hora();
		$antes = array( self::modo(), self::dia(), $h0, $m0 );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in gardia().
		$modo = isset( $_POST['modo'] ) ? sanitize_key( wp_unslash( $_POST['modo'] ) ) : self::modo();
		update_option( self::OPT_MODO, in_array( $modo, ANPA_Socios_Colab_Calendario::MODOS, true ) ? $modo : self::MODO_DEFECTO, false );
		$dia = isset( $_POST['dia'] ) ? (int) wp_unslash( $_POST['dia'] ) : self::DIA_DEFECTO;
		update_option( self::OPT_DIA, ( $dia >= 1 && $dia <= 7 ) ? $dia : self::DIA_DEFECTO, false );
		$hora = self::limpar_hora( isset( $_POST['hora'] ) ? sanitize_text_field( wp_unslash( $_POST['hora'] ) ) : '' );
		update_option( self::OPT_HORA, '' !== $hora ? $hora : self::HORA_DEFECTO, false );

		$in_meses = isset( $_POST['meses'] ) && is_array( $_POST['meses'] ) ? wp_unslash( $_POST['meses'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value cleaned below.
		$claves   = ANPA_Socios_Colab_Calendario::claves();
		$meses    = array();
		for ( $n = 1; $n <= 12; $n++ ) {
			$f    = isset( $in_meses[ $n ] ) && is_array( $in_meses[ $n ] ) ? $in_meses[ $n ] : array();
			$tema = sanitize_key( self::escalar( $f['tema'] ?? '' ) );
			$meses[ $n ] = array(
				'pub'    => ! empty( $f['pub'] ) ? 1 : 0,
				'correo' => ! empty( $f['correo'] ) ? 1 : 0,
				'tema'   => isset( $claves[ $tema ] ) ? $tema : ANPA_Socios_Colab_Calendario::TEMAS_MES[ $n ],
			);
		}
		update_option( self::OPT_MESES, $meses, false );

		update_option( self::OPT_AUTO_TEMA, ! empty( $_POST['auto_tema'] ) ? '1' : '0', false );

		$in_camp  = isset( $_POST['campanas'] ) && is_array( $_POST['campanas'] ) ? wp_unslash( $_POST['campanas'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value cleaned below.
		$campanas = array();
		foreach ( ANPA_Socios_Colab_Calendario::CAMPANAS as $k ) {
			$f = isset( $in_camp[ $k ] ) && is_array( $in_camp[ $k ] ) ? $in_camp[ $k ] : array();
			$c = array( 'auto' => ! empty( $f['auto'] ) );
			if ( isset( ANPA_Socios_Colab_Calendario::MOBILES[ $k ] ) ) {
				$c['dias'] = isset( $f['dias'] ) ? (int) $f['dias'] : 0;
			} else {
				$c['dende'] = ( isset( $f['dende_m'] ) ? (int) $f['dende_m'] : 0 ) . '-' . ( isset( $f['dende_d'] ) ? (int) $f['dende_d'] : 0 );
				$c['ata']   = ( isset( $f['ata_m'] ) ? (int) $f['ata_m'] : 0 ) . '-' . ( isset( $f['ata_d'] ) ? (int) $f['ata_d'] : 0 );
			}
			$campanas[ $k ] = $c;
		}
		// Invalid days or dates fall back to the defaults.
		update_option( self::OPT_CAMPANAS, ANPA_Socios_Colab_Calendario::campanas( $campanas ), false );

		$in_textos = isset( $_POST['textos'] ) && is_array( $_POST['textos'] ) ? wp_unslash( $_POST['textos'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value cleaned below.
		$textos    = array();
		foreach ( (array) $in_textos as $k => $t ) {
			$k = sanitize_key( (string) $k );
			if ( ! isset( $claves[ $k ] ) || ! is_array( $t ) ) {
				continue;
			}
			$titulo = mb_substr( sanitize_text_field( self::escalar( $t['titulo'] ?? '' ) ), 0, self::MAX_TITULO );
			$intro  = mb_substr( sanitize_textarea_field( self::escalar( $t['intro'] ?? '' ) ), 0, self::MAX_INTRO );
			if ( '' !== $titulo || '' !== $intro ) {
				$textos[ $k ] = array( 'titulo' => $titulo, 'intro' => $intro );
			}
		}
		update_option( self::OPT_TEXTOS, $textos, false );

		$termo = isset( $_POST['termo'] ) ? max( 0, (int) wp_unslash( $_POST['termo'] ) ) : 0;
		if ( $termo > 0 ) {
			$t = get_term( $termo, 'category' );
			if ( ! ( $t instanceof WP_Term ) || self::e_novas( $t ) ) {
				$termo = 0;
			}
		}
		update_option( self::OPT_TERMO, $termo, false );

		$autor = isset( $_POST['autor'] ) ? max( 0, (int) wp_unslash( $_POST['autor'] ) ) : 0;
		update_option( self::OPT_AUTOR, ( $autor > 0 && user_can( $autor, 'publish_posts' ) ) ? $autor : 0, false );

		$tele = isset( $_POST['telegram'] ) ? esc_url_raw( trim( (string) wp_unslash( $_POST['telegram'] ) ), array( 'http', 'https' ) ) : '';
		update_option( self::OPT_TELEGRAM, self::url_segura( $tele ), false );

		$imaxes = array();
		$in     = isset( $_POST['imaxes'] ) && is_array( $_POST['imaxes'] ) ? wp_unslash( $_POST['imaxes'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value cast to int below.
		foreach ( (array) $in as $k => $id ) {
			$k  = sanitize_key( (string) $k );
			$id = (int) $id;
			if ( isset( $claves[ $k ] ) && $id > 0 && wp_attachment_is_image( $id ) ) {
				$imaxes[ $k ] = $id;
			}
		}
		update_option( self::OPT_IMAXES, $imaxes, false );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		list( $h1, $m1 ) = self::hora();
		if ( array( self::modo(), self::dia(), $h1, $m1 ) !== $antes ) {
			// A new schedule starts at its NEXT moment, never at once.
			update_option( self::OPT_FEITO, ANPA_Socios_Colab_Calendario::ultima_programada( time(), self::modo(), self::dia(), $h1, $m1, wp_timezone() ), false );
		}

		ANPA_Socios_Admin_Shared::write_audit_actor( self::actor(), 'admin', 'colaboradores', 'publicacion', self::AUDIT_AXUSTES );
		self::volver( 'gardado' );
	}

	/**
	 * «Publicar agora» (capability + nonce, PRG).
	 *
	 * @return void
	 */
	public static function handle_publicar_agora(): void {
		self::gardia( self::ACCION_AGORA );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in gardia().
		$res    = self::publicar_agora( ! empty( $_POST['correo'] ) );
		$motivo = (string) ( $res['motivo'] ?? 'erro' );
		self::volver( in_array( $motivo, array( 'publicada', 'sen_ofertas', 'sen_novas', 'sen_categoria' ), true ) ? $motivo : 'erro' );
	}

	/**
	 * Special publication with the junta's title, text and image
	 * (capability + nonce, PRG).
	 *
	 * @return void
	 */
	public static function handle_publicar_especial(): void {
		self::gardia( self::ACCION_ESPECIAL );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in gardia().
		$titulo = isset( $_POST['titulo'] ) ? sanitize_text_field( wp_unslash( $_POST['titulo'] ) ) : '';
		$intro  = isset( $_POST['intro'] ) ? sanitize_textarea_field( wp_unslash( $_POST['intro'] ) ) : '';
		$clave  = isset( $_POST['clave'] ) ? sanitize_key( wp_unslash( $_POST['clave'] ) ) : '';
		$correo = ! empty( $_POST['correo'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$res    = self::publicar_especial( mb_substr( $titulo, 0, self::MAX_TITULO ), mb_substr( $intro, 0, self::MAX_INTRO ), $clave, $correo );
		$motivo = (string) ( $res['motivo'] ?? 'erro' );
		self::volver( in_array( $motivo, array( 'publicada', 'sen_ofertas', 'sen_categoria' ), true ) ? $motivo : 'erro' );
	}

	/**
	 * 1.107.0 «Ver como quedaría» (capability + nonce, PRG): the screen then
	 * shows the preview. Read-only.
	 *
	 * @return void
	 */
	public static function handle_previa(): void {
		self::gardia( self::ACCION_PREVIA );
		self::volver( 'previa' );
	}

	/**
	 * 1.107.0 «Enviarme unha proba» (capability + nonce, PRG): the email the
	 * next publication would send, ONLY to the signed-in admin. Marks
	 * nothing as announced and does not count as the month's email.
	 *
	 * @return void
	 */
	public static function handle_proba(): void {
		self::gardia( self::ACCION_PROBA );
		$email = self::actor();
		if ( '' === $email || ! is_email( $email ) ) {
			self::volver( 'proba_erro' );
		}
		$b = self::borrador( time() );
		if ( $b['ofertas'] <= 0 ) {
			self::volver( 'proba_sen' );
		}
		$m = self::correo( $b['grupos'], $b['cal'], (int) $b['ano'], self::telegram_url() );
		/* translators: %s: email subject (the post title) */
		$asunto = sprintf( __( '[Proba] %s', 'anpa-socios' ), $m['subject'] );
		$ok     = '' !== trim( $m['html'] ) && self::enviar_proba( $email, $asunto, $m['html'] );
		self::volver( $ok ? 'proba_ok' : 'proba_erro' );
	}

	/**
	 * Capability + nonce gate of every handler.
	 *
	 * @param  string $accion Nonce action.
	 * @return void
	 */
	private static function gardia( string $accion ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Non tes permiso para facer isto.', 'anpa-socios' ) );
		}
		check_admin_referer( $accion );
		// 1.110.0: the «Difusión» tab is hidden while the module is off; nothing here runs then.
		if ( class_exists( 'ANPA_Socios_Colab_Admin' ) ) {
			ANPA_Socios_Colab_Admin::rexeitar_se_apagado( $accion );
		}
	}

	/**
	 * Back to ANPA → Colaboradores with a notice (PRG). 1.108.0: to its
	 * «Difusión» tab, the only one that prints this section.
	 *
	 * @param  string $msg Notice key.
	 * @return void
	 */
	private static function volver( string $msg ): void {
		wp_safe_redirect( add_query_arg( array( self::QS_MSG => $msg, 'vista' => self::VISTA ), admin_url( 'admin.php?page=anpa-socios-colab' ) ) . '#colab-publicacion' );
		exit;
	}

	/** @return string Email of the signed-in admin (audit actor). */
	private static function actor(): string {
		$u = wp_get_current_user();
		return ( $u instanceof WP_User ) ? strtolower( (string) $u->user_email ) : '';
	}

	/**
	 * A posted scalar as string ('' for arrays or objects).
	 *
	 * @param  mixed $v Raw value.
	 * @return string
	 */
	private static function escalar( $v ): string {
		return is_scalar( $v ) ? (string) $v : '';
	}

	/**
	 * 'HH:MM' (24 h) or ''.
	 *
	 * @param  string $h Raw time.
	 * @return string
	 */
	public static function limpar_hora( string $h ): string {
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( $h ), $m ) ) {
			return '';
		}
		return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
	}
}
