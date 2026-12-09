<?php
/**
 * Admin screen for email template management (fase36, PR-36s4).
 *
 * Server rendered: everything on this screen is an audit/edit surface.
 * Writes POST to ANPA_Socios_Email_Template_Actions via admin_post hooks,
 * which check capability and nonce.
 *
 * 1.114.0: the list says, for every email, when it is sent, to whom and what
 * it says (ANPA_Socios_Plantillas_Catalogo), with a search box and without
 * the internal codes; the state is «Editada» or «Orixinal»; «Restaurar» is a
 * POST form; the edit form lists the real variables (the text holds %s, not
 * {{name}}), drops the plain text (it is now generated from the HTML) and
 * the raw preview, and offers «Envíame unha proba».
 *
 * 1.114.0 (paso 2): the edit form shows the data as {{name}} (converted back
 * on save) with buttons that insert them, a small toolbar for the body, a
 * live preview of the unsaved text (admin-ajax, JavaScript only; without it
 * the form works as before), «Desfacer ata o gardado» and «Ver o texto
 * orixinal» with the differences.
 *
 * @since  1.39.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ANPA_Socios_Email_Templates_Page {

	/** Submenu slug. */
	const SLUG = 'anpa-socios-templates';

	/** Capability required to manage templates. */
	const CAP = 'manage_options';

	/** Nonce action for template writes. */
	const NONCE_ACTION = 'anpa_save_template';

	/** Nonce field name. */
	const NONCE_FIELD = 'anpa_template_nonce';

	/** 1.114.0: GET parameter of the search box. */
	const QS_BUSCAR = 'buscar';

	/**
	 * Registers the submenu entry.
	 *
	 * @since  1.39.0
	 * @param  string $parent_slug Parent menu slug.
	 * @param  string $capability  Capability required by wp-admin.
	 * @return void
	 */
	public static function register_menu( string $parent_slug, string $capability ): void {
		add_submenu_page(
			$parent_slug,
			esc_html__( 'Plantillas dos correos', 'anpa-socios' ),
			esc_html__( 'Plantillas dos correos', 'anpa-socios' ),
			$capability,
			self::SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Renders the templates list or edit form.
	 *
	 * @since  1.39.0
	 * @return void
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Acceso non permitido.', 'anpa-socios' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation.
		$edit_id = isset( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap anpa-cfg anpa-templates-wrap">';
		echo '<h1>' . esc_html__( 'Plantillas dos correos', 'anpa-socios' ) . '</h1>';
		// 1.111.0: reached from Axustes xerais → Correos e avisos (no side menu entry).
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=anpa-socios-settings&tab=correos' ) ) . '">' . esc_html__( '← Axustes xerais → Correos e avisos', 'anpa-socios' ) . '</a></p>';

		self::render_flash();

		if ( '' !== $edit_id && ANPA_Socios_Email_Template_Store::na_lista( $edit_id ) ) {
			self::render_edit_form( $edit_id );
		} else {
			self::render_list();
		}

		echo '</div>';
	}

	/**
	 * Shows the outcome of the last admin action, if any.
	 *
	 * @since  1.39.0
	 * @return void
	 */
	private static function render_flash(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		$msg  = isset( $_GET['anpa_msg'] ) ? sanitize_key( wp_unslash( $_GET['anpa_msg'] ) ) : '';
		$code = isset( $_GET['anpa_code'] ) ? sanitize_key( wp_unslash( $_GET['anpa_code'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $msg ) {
			return;
		}

		$labels = array(
			'saved'       => __( 'Plantilla gardada. Os próximos correos xa saen con este texto.', 'anpa-socios' ),
			'sen_cambios' => __( 'Non había cambios que gardar: a plantilla segue como estaba.', 'anpa-socios' ),
			// 1.114.0 (paso 2): the reason is shown in the form, with the typed text.
			'rexeitada'   => __( 'Non se gardou a plantilla: mira o aviso no formulario. O texto que escribiches non se perdeu.', 'anpa-socios' ),
			'restored'    => __( 'Plantilla restaurada: volve ter o texto orixinal.', 'anpa-socios' ),
			'proba_ok'    => __( 'Enviouse a proba só ao teu correo. Revisa a caixa de entrada (e o spam).', 'anpa-socios' ),
			'proba_erro'  => __( 'Non se puido enviar a proba ao teu correo. Revisa a configuración do envío de correo (WP Mail SMTP).', 'anpa-socios' ),
			'error'       => __( 'Erro: revisa os campos e inténtao de novo.', 'anpa-socios' ),
		);

		if ( ! isset( $labels[ $msg ] ) ) {
			return;
		}

		$class = ( 'error' === $code || 'error' === $msg ) ? 'error' : 'updated';
		echo '<div class="' . esc_attr( $class ) . ' notice is-dismissible"><p>' . esc_html( $labels[ $msg ] ) . '</p></div>';
	}

	/**
	 * 1.114.0: the text of the state column.
	 *
	 * @param  string $id Template id.
	 * @return string
	 */
	public static function estado( string $id ): string {
		return ANPA_Socios_Email_Template_Store::editada( $id ) ? __( 'Editada', 'anpa-socios' ) : __( 'Orixinal', 'anpa-socios' );
	}

	/**
	 * Renders the list of templates.
	 *
	 * @since  1.39.0
	 * @return void
	 */
	private static function render_list(): void {
		$templates = ANPA_Socios_Email_Template_Store::get_all();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only search.
		$buscar = isset( $_GET[ self::QS_BUSCAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QS_BUSCAR ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		echo '<p class="anpa-ui-help">' . esc_html__( 'Estes son os correos que a web envía soa. Podes cambiar o asunto e o texto de cada un: o cambio vale para os seguintes envíos. «Restaurar» volve ao texto orixinal.', 'anpa-socios' ) . '</p>';

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="anpa-plantillas-buscar">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		echo '<label for="anpa-plantillas-buscar">' . esc_html__( 'Buscar un correo:', 'anpa-socios' ) . '</label> ';
		echo '<input type="search" id="anpa-plantillas-buscar" name="' . esc_attr( self::QS_BUSCAR ) . '" value="' . esc_attr( $buscar ) . '" placeholder="' . esc_attr( __( 'p. ex. baixa, oferta, empresa', 'anpa-socios' ) ) . '" /> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Buscar', 'anpa-socios' ) . '</button>';
		if ( '' !== $buscar ) {
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Ver todos', 'anpa-socios' ) . '</a>';
		}
		echo '</form>';

		// 1.114.0: hidden ones out (OCULTAS; paso 3: modules that are off, the old code email while untouched), then the search, then grouped by module.
		$ids = array_values( array_filter( array_map( 'strval', array_keys( $templates ) ), array( 'ANPA_Socios_Email_Template_Store', 'na_lista' ) ) );
		$ids = ANPA_Socios_Plantillas_Catalogo::filtrar( $ids, $buscar );

		if ( array() === $ids ) {
			echo '<p><em>' . esc_html__( 'Ningún correo coincide coa busca.', 'anpa-socios' ) . '</em></p>';
			return;
		}

		// 1.111.0: grouped by module, with a title instead of the internal code.
		foreach ( ANPA_Socios_Plantillas_Catalogo::agrupar( $ids ) as $grupo ) {
			echo '<section class="anpa-ui-card"><h2>' . esc_html( $grupo['titulo'] ) . '</h2>';
			echo '<div class="anpa-ui-table-scroll"><table class="anpa-ui-table anpa-plantillas-taboa">';
			echo '<thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Correo', 'anpa-socios' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Cando se envía', 'anpa-socios' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'A quen', 'anpa-socios' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Estado', 'anpa-socios' ) . '</th>';
			echo '<th scope="col" class="anpa-ui-table__actions">' . esc_html__( 'Accións', 'anpa-socios' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( array_keys( $grupo['plantillas'] ) as $id ) {
				$id    = (string) $id;
				$ficha = ANPA_Socios_Plantillas_Catalogo::ficha( $id );

				echo '<tr>';
				echo '<td><strong>' . esc_html( $ficha['titulo'] ) . '</strong>';
				if ( '' !== $ficha['descricion'] ) {
					echo '<br><span class="description">' . esc_html( $ficha['descricion'] ) . '</span>';
				}
				echo '</td>';
				echo '<td>' . esc_html( $ficha['cando'] ) . '</td>';
				echo '<td>' . esc_html( $ficha['destinatarios'] ) . '</td>';
				// 1.136.0: the state is a badge (edited = ok, original = neutral), same text.
				echo '<td><span class="anpa-ui-badge anpa-ui-badge--' . ( ANPA_Socios_Email_Template_Store::editada( $id ) ? 'ok' : 'neutral' ) . '">' . esc_html( self::estado( $id ) ) . '</span></td>';
				echo '<td class="anpa-ui-table__actions"><a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&edit=' . $id ) ) . '">' . esc_html__( 'Editar', 'anpa-socios' ) . '</a> ';
				if ( ANPA_Socios_Email_Template_Store::editada( $id ) ) {
					self::render_restore_form( $id );
				}
				echo '</td>';
				echo '</tr>';
			}

			echo '</tbody></table></div></section>';
		}
	}

	/**
	 * 1.114.0: «Restaurar» as a POST form with the nonce (the GET link of
	 * 1.39.0 pointed to a handler that never existed).
	 *
	 * @param  string $id Template id.
	 * @return void
	 */
	private static function render_restore_form( string $id ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=' . ANPA_Socios_Email_Template_Actions::ACTION_RESTORE ) ) . '" class="anpa-ui-inline" data-anpa-confirmar="' . esc_attr__( 'Volver ao texto orixinal deste correo? Pérdese o texto editado.', 'anpa-socios' ) . '" data-anpa-confirmar-accion="' . esc_attr__( 'Restaurar', 'anpa-socios' ) . '" data-anpa-confirmar-titulo="' . esc_attr__( 'Restaurar o texto orixinal?', 'anpa-socios' ) . '" data-anpa-confirmar-perigo="1">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<input type="hidden" name="template_id" value="' . esc_attr( $id ) . '" />';
		echo '<button type="submit" class="button button-small button-link-delete">' . esc_html__( 'Restaurar', 'anpa-socios' ) . '</button>';
		echo '</form>';
	}

	/**
	 * 1.114.0 (paso 2): the data of one field as buttons that write {{name}}
	 * at the cursor of the field (assets/js/plantillas-editor.js), each with
	 * its label and sample; the ones the email cannot lose are marked.
	 * Without JavaScript the buttons still show what to type.
	 *
	 * @param  string            $id    Template id (some samples depend on it).
	 * @param  array<int,string> $vars  Ordered variable names (repeats allowed).
	 * @param  string            $campo 'html' or 'subject'.
	 * @return void
	 */
	private static function render_variables( string $id, array $vars, string $campo = 'html' ): void {
		if ( array() === $vars ) {
			echo '<p class="description">' . esc_html__( 'Este campo non leva datos variables.', 'anpa-socios' ) . '</p>';
			return;
		}
		$obrigatorias = ANPA_Socios_Plantillas_Obrigatorias::de( $id, $campo );
		$destino      = 'subject' === $campo ? 'template_subject' : 'template_html';
		$titulo_id    = 'anpa-datos-' . $campo;

		echo '<p class="description" id="' . esc_attr( $titulo_id ) . '">' . esc_html__( 'Datos que podes poñer (preme un para escribilo onde está o cursor). En cada envío substitúense polo dato real:', 'anpa-socios' ) . '</p>';
		echo '<div class="anpa-chips" role="group" aria-labelledby="' . esc_attr( $titulo_id ) . '">';
		foreach ( array_values( array_unique( array_map( 'strval', $vars ) ) ) as $nome ) {
			$etiqueta = ANPA_Socios_Plantillas_Mostras::etiqueta( $nome, $id );
			$exemplo  = ANPA_Socios_Plantillas_Mostras::mostra( $nome, $id );
			$chave    = ANPA_Socios_Plantillas_Conversor::chave( $nome );
			$obriga   = in_array( $nome, $obrigatorias, true );
			/* translators: 1: label of the data, 2: {{name}}, 3: sample value */
			$aria = sprintf( __( 'Engadir %1$s (%2$s), por exemplo: %3$s', 'anpa-socios' ), $etiqueta, $chave, $exemplo );
			if ( $obriga ) {
				$aria .= '. ' . __( 'Obrigatorio: o correo non serve sen el.', 'anpa-socios' );
			}
			echo '<button type="button" class="button button-small anpa-chip' . ( $obriga ? ' anpa-chip-obrigatoria' : '' ) . '" data-anpa-var="' . esc_attr( $nome ) . '" data-anpa-campo="' . esc_attr( $destino ) . '" aria-label="' . esc_attr( $aria ) . '" title="' . esc_attr( $exemplo ) . '">';
			echo esc_html( $etiqueta ) . ' <code>' . esc_html( $chave ) . '</code>';
			if ( $obriga ) {
				echo ' <strong class="anpa-obrigatoria" aria-hidden="true">' . esc_html__( '(obrigatorio)', 'anpa-socios' ) . '</strong>';
			}
			if ( '' !== $exemplo ) {
				/* translators: %s: sample value */
				echo '<span class="anpa-chip-exemplo" aria-hidden="true">' . esc_html( sprintf( __( 'p. ex.: %s', 'anpa-socios' ), $exemplo ) ) . '</span>';
			}
			echo '</button>';
		}
		echo '</div>';
	}

	/**
	 * 1.114.0 (paso 2): the small formatting toolbar of the body field
	 * (shown by the script; it wraps the selected text).
	 *
	 * @return void
	 */
	private static function render_toolbar(): void {
		$botons = array(
			'p'      => array( __( 'Parágrafo', 'anpa-socios' ), __( 'Converter o texto escollido nun parágrafo', 'anpa-socios' ) ),
			'strong' => array( __( 'Negriña', 'anpa-socios' ), __( 'Poñer en negriña o texto escollido', 'anpa-socios' ) ),
			'a'      => array( __( 'Ligazón', 'anpa-socios' ), __( 'Converter o texto escollido nunha ligazón (escribe o enderezo entre as comiñas de href)', 'anpa-socios' ) ),
		);
		echo '<div class="anpa-toolbar" role="toolbar" aria-label="' . esc_attr__( 'Formato do texto', 'anpa-socios' ) . '" aria-controls="template_html" hidden>';
		foreach ( $botons as $etiqueta => $b ) {
			echo '<button type="button" class="button button-small" data-anpa-etiqueta="' . esc_attr( $etiqueta ) . '" title="' . esc_attr( $b[1] ) . '" aria-label="' . esc_attr( $b[1] ) . '">' . esc_html( $b[0] ) . '</button> ';
		}
		echo '</div>';
	}

	/**
	 * 1.114.0 (paso 2) `admin_enqueue_scripts`: the editor's script, only on
	 * the edit form of this page.
	 *
	 * @param  string $hook_suffix Admin page hook (unused: the page has no menu entry).
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix = '' ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( self::SLUG !== $page || '' === $edit || ! current_user_can( self::CAP ) ) {
			return;
		}
		$rel  = 'assets/js/plantillas-editor.js';
		$path = ANPA_SOCIOS_PLUGIN_DIR . $rel;
		wp_enqueue_script(
			'anpa-socios-plantillas-editor',
			plugins_url( $rel, ANPA_SOCIOS_PLUGIN_FILE ),
			array( 'anpa-socios-admin-dialogo' ),
			file_exists( $path ) ? (string) filemtime( $path ) : ANPA_SOCIOS_VERSION,
			true
		);
		wp_localize_script(
			'anpa-socios-plantillas-editor',
			'anpaPlantillas',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => ANPA_Socios_Email_Template_Actions::ACTION_PREVIA,
				'nonce'   => wp_create_nonce( ANPA_Socios_Email_Template_Actions::NONCE_PREVIA ),
				'textos'  => array(
					'erroRede'          => __( 'Non se puido actualizar a vista previa. O que escribiches non se perdeu: podes seguir.', 'anpa-socios' ),
					'desfeito'          => __( 'Volveuse ao texto gardado.', 'anpa-socios' ),
					'confirmarDesfacer' => __( 'Volver ao texto gardado? Pérdese o que escribiches desde a última vez que gardaches.', 'anpa-socios' ),
					'confirmarDesfacerTitulo' => __( 'Desfacer os cambios sen gardar?', 'anpa-socios' ),
					'confirmarDesfacerAccion' => __( 'Desfacer', 'anpa-socios' ),
				),
			)
		);
	}

	/**
	 * Renders the edit form for a single template.
	 *
	 * @since  1.39.0
	 * @param  string $id Template identifier.
	 * @return void
	 */
	private static function render_edit_form( string $id ): void {
		$template = ANPA_Socios_Email_Template_Store::get( $id );
		$vars     = ANPA_Socios_Email_Template_Store::get_variables( $id );
		$ficha    = ANPA_Socios_Plantillas_Catalogo::ficha( $id );
		$default  = ANPA_Socios_Email_Template_Store::get_default( $id );

		// 1.114.0 (paso 2): the stored texts in {{name}} form (what «Desfacer» goes back to).
		$gardado  = array(
			'subject' => ANPA_Socios_Plantillas_Conversor::a_chaves( (string) $template['subject'], $vars['subject'] ?? array() ),
			'html'    => ANPA_Socios_Plantillas_Conversor::a_chaves( (string) $template['html'], $vars['html'] ?? array() ),
		);
		$orixinal = array(
			'subject' => ANPA_Socios_Plantillas_Conversor::a_chaves( (string) $default['subject'], $vars['subject'] ?? array() ),
			'html'    => ANPA_Socios_Plantillas_Conversor::a_chaves( (string) $default['html'], $vars['html'] ?? array() ),
		);
		// A refused save comes back with what was typed.
		$borrador = ANPA_Socios_Email_Template_Actions::tomar_borrador( $id );
		$valores  = null === $borrador ? $gardado : array( 'subject' => $borrador['subject'], 'html' => $borrador['html'] );

		echo '<section class="anpa-ui-card"><h2>' . sprintf( esc_html__( 'Editando: %s', 'anpa-socios' ), esc_html( ANPA_Socios_Plantillas_Catalogo::titulo( $id ) ) ) . ' <span class="anpa-ui-badge anpa-ui-badge--' . ( ANPA_Socios_Email_Template_Store::editada( $id ) ? 'ok' : 'neutral' ) . '">' . esc_html( self::estado( $id ) ) . '</span></h2><div class="anpa-ui-card__body">';
		if ( '' !== $ficha['cando'] ) {
			echo '<p><strong>' . esc_html__( 'Cando se envía:', 'anpa-socios' ) . '</strong> ' . esc_html( $ficha['cando'] ) . '</p>';
		}
		if ( '' !== $ficha['destinatarios'] ) {
			echo '<p><strong>' . esc_html__( 'A quen:', 'anpa-socios' ) . '</strong> ' . esc_html( $ficha['destinatarios'] ) . '</p>';
		}

		if ( null !== $borrador && '' !== $borrador['erro'] ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Non se gardou.', 'anpa-socios' ) . '</strong> ' . esc_html( $borrador['erro'] ) . '</p><p>' . esc_html__( 'No formulario segue o texto que escribiches: corríxeo e garda de novo.', 'anpa-socios' ) . '</p></div>';
		} else {
			// An old customised copy may already lack a required data: say so.
			$faltan = array();
			foreach ( array( 'subject', 'html' ) as $campo ) {
				$faltan = array_merge( $faltan, ANPA_Socios_Plantillas_Obrigatorias::faltan( $id, $campo, ANPA_Socios_Plantillas_Conversor::nomes( $gardado[ $campo ] ) ) );
			}
			if ( array() !== $faltan ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html( ANPA_Socios_Email_Template_Actions::mensaxe_faltan( $id, array_values( array_unique( $faltan ) ) ) ) . '</p></div>';
			}
		}

		echo '<form method="post" id="anpa-plantilla-form" action="' . esc_url( admin_url( 'admin-post.php?action=anpa_save_template' ) ) . '">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<input type="hidden" name="template_id" value="' . esc_attr( $id ) . '" />';

		echo '<p class="description">' . esc_html__( 'Os datos que cambian en cada envío (nomes, actividades, ligazóns…) escríbense entre dobres chaves, como se ve en cada botón. Podes movelos, repetilos ou quitalos, agás os marcados como obrigatorios. Se escribes un dato que non existe, a web avisa e non garda.', 'anpa-socios' ) . '</p>';

		echo '<table class="form-table">';
		echo '<tr><th scope="row"><label for="template_subject">' . esc_html__( 'Asunto', 'anpa-socios' ) . '</label></th>';
		echo '<td>';
		self::render_variables( $id, $vars['subject'] ?? array(), 'subject' );
		echo '<input type="text" id="template_subject" name="template_subject" value="' . esc_attr( $valores['subject'] ) . '" data-gardado="' . esc_attr( $gardado['subject'] ) . '" class="large-text" />';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="template_html">' . esc_html__( 'Texto do correo (HTML)', 'anpa-socios' ) . '</label></th>';
		echo '<td>';
		self::render_variables( $id, $vars['html'] ?? array() );
		self::render_toolbar();
		// The newline after <textarea> keeps a leading newline of the text (browsers drop the first one).
		echo '<textarea id="template_html" name="template_html" rows="14" class="large-text code" data-gardado="' . esc_attr( $gardado['html'] ) . '">' . "\n" . esc_textarea( $valores['html'] ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Podes usar parágrafos <p>, negriña <strong> e ligazóns <a href="…">: os botóns de formato escríbenos por ti. A sinatura de Axustes xerais → Correos e avisos engádese soa ao final. A versión en texto sen formato do correo tamén se xera soa a partir deste texto.', 'anpa-socios' ) . '</p>';
		echo '</td></tr>';

		echo '</table>';

		echo '<p class="submit">';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Gardar', 'anpa-socios' ) . '</button> ';
		echo '<button type="button" class="button" id="anpa-desfacer" hidden>' . esc_html__( 'Desfacer ata o gardado', 'anpa-socios' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Volver á lista', 'anpa-socios' ) . '</a>';
		echo '</p>';
		echo '<p class="screen-reader-text" id="anpa-plantilla-estado" role="status" aria-live="polite"></p>';

		echo '</form>';
		echo '</div></section>';

		// 1.114.0 (paso 2): live preview, shown by the script. Nothing is stored or sent.
		echo '<section class="anpa-ui-card" id="anpa-plantilla-previa" hidden>';
		echo '<h2>' . esc_html__( 'Vista previa', 'anpa-socios' ) . '</h2><div class="anpa-ui-card__body">';
		echo '<p class="description">' . esc_html__( 'Así sairía o correo co texto que tes escrito agora (aínda sen gardar), co nome, o contacto e as ligazóns reais da asociación e datos de exemplo. Actualízase só mentres escribes.', 'anpa-socios' ) . '</p>';
		echo '<div class="notice notice-error inline" id="anpa-previa-erro" role="alert" hidden><p></p></div>';
		echo '<div class="notice notice-warning inline" id="anpa-previa-aviso" role="status" aria-live="polite" hidden><p></p></div>';
		echo '<p><strong>' . esc_html__( 'Asunto:', 'anpa-socios' ) . '</strong> <span id="anpa-previa-asunto"></span></p>';
		echo '<iframe id="anpa-previa-marco" title="' . esc_attr__( 'Vista previa do correo', 'anpa-socios' ) . '" sandbox="" referrerpolicy="no-referrer"></iframe>';
		echo '</div></section>';

		self::render_orixinal( $orixinal, $gardado );

		// 1.114.0: test send of the stored template, only to the signed-in admin.
		echo '<section class="anpa-ui-card"><h2>' . esc_html__( 'Envíame unha proba', 'anpa-socios' ) . '</h2><div class="anpa-ui-card__body">';
		echo '<p class="description">' . esc_html__( 'Envía este correo, tal como está gardado, só ao teu propio correo, co asunto empezando por «[PROBA]». Leva o nome, o contacto e as ligazóns reais da asociación e datos de exemplo inventados para as persoas, actividades e datas. Garda antes os cambios que queiras probar.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=' . ANPA_Socios_Email_Template_Actions::ACTION_PROBA ) ) . '">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<input type="hidden" name="template_id" value="' . esc_attr( $id ) . '" />';
		echo '<button type="submit" class="button">' . esc_html__( 'Envíame unha proba', 'anpa-socios' ) . '</button>';
		echo '</form>';
		echo '</div></section>';

		if ( ANPA_Socios_Email_Template_Store::editada( $id ) ) {
			echo '<section class="anpa-ui-card"><h2>' . esc_html__( 'Volver ao texto orixinal', 'anpa-socios' ) . '</h2><div class="anpa-ui-card__body">';
			self::render_restore_form( $id );
			echo '</div></section>';
		}
	}

	/**
	 * 1.114.0 (paso 2) «Ver o texto orixinal»: the default texts ({{name}}
	 * form) and, line by line, what the stored ones change.
	 *
	 * @param  array{subject:string,html:string} $orixinal Default texts.
	 * @param  array{subject:string,html:string} $gardado  Stored texts.
	 * @return void
	 */
	private static function render_orixinal( array $orixinal, array $gardado ): void {
		echo '<details class="anpa-orixinal"><summary>' . esc_html__( 'Ver o texto orixinal', 'anpa-socios' ) . '</summary>';
		$campos = array(
			'subject' => __( 'Asunto', 'anpa-socios' ),
			'html'    => __( 'Texto do correo', 'anpa-socios' ),
		);
		foreach ( $campos as $campo => $titulo ) {
			echo '<h4>' . esc_html( $titulo ) . '</h4>';
			echo '<pre>' . esc_html( $orixinal[ $campo ] ) . '</pre>';
			if ( ANPA_Socios_Plantillas_Diferenzas::iguais( $orixinal[ $campo ], $gardado[ $campo ] ) ) {
				echo '<p class="description">' . esc_html__( 'O texto gardado é igual ao orixinal.', 'anpa-socios' ) . '</p>';
				continue;
			}
			echo '<p class="description">' . esc_html__( 'Diferenzas co texto gardado (− só no orixinal, + só no gardado):', 'anpa-socios' ) . '</p>';
			echo '<ul class="anpa-dif">';
			foreach ( ANPA_Socios_Plantillas_Diferenzas::linhas( $orixinal[ $campo ], $gardado[ $campo ] ) as $l ) {
				if ( ANPA_Socios_Plantillas_Diferenzas::QUITADA === $l[0] ) {
					echo '<li class="anpa-dif-quitada"><span class="screen-reader-text">' . esc_html__( 'Só no orixinal:', 'anpa-socios' ) . ' </span>− ' . esc_html( $l[1] ) . '</li>';
				} elseif ( ANPA_Socios_Plantillas_Diferenzas::ENGADIDA === $l[0] ) {
					echo '<li class="anpa-dif-engadida"><span class="screen-reader-text">' . esc_html__( 'Só no gardado:', 'anpa-socios' ) . ' </span>+ ' . esc_html( $l[1] ) . '</li>';
				} else {
					echo '<li>&nbsp; ' . esc_html( $l[1] ) . '</li>';
				}
			}
			echo '</ul>';
		}
		echo '</details>';
	}
}
