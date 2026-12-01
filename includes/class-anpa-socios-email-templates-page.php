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
			esc_html__( 'Plantillas de Email', 'anpa-socios' ),
			esc_html__( 'Plantillas de Email', 'anpa-socios' ),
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

		echo '<div class="wrap anpa-templates-wrap">';
		echo '<h1>' . esc_html__( 'Plantillas dos correos', 'anpa-socios' ) . '</h1>';
		// 1.111.0: reached from Axustes xerais → Correos e avisos (no side menu entry).
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=anpa-socios-settings&tab=correos' ) ) . '">' . esc_html__( '← Axustes xerais → Correos e avisos', 'anpa-socios' ) . '</a></p>';

		self::render_flash();

		if ( '' !== $edit_id && ANPA_Socios_Email_Template_Store::existe( $edit_id ) && ANPA_Socios_Plantillas_Catalogo::visible( $edit_id ) ) {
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

		echo '<p>' . esc_html__( 'Estes son os correos que a web envía soa. Podes cambiar o asunto e o texto de cada un: o cambio vale para os seguintes envíos. «Restaurar» volve ao texto orixinal.', 'anpa-socios' ) . '</p>';

		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" style="margin:12px 0">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" />';
		echo '<label for="anpa-plantillas-buscar">' . esc_html__( 'Buscar un correo:', 'anpa-socios' ) . '</label> ';
		echo '<input type="search" id="anpa-plantillas-buscar" name="' . esc_attr( self::QS_BUSCAR ) . '" value="' . esc_attr( $buscar ) . '" placeholder="' . esc_attr( __( 'p. ex. baixa, oferta, empresa', 'anpa-socios' ) ) . '" /> ';
		echo '<button type="submit" class="button">' . esc_html__( 'Buscar', 'anpa-socios' ) . '</button>';
		if ( '' !== $buscar ) {
			echo ' <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Ver todos', 'anpa-socios' ) . '</a>';
		}
		echo '</form>';

		// 1.114.0: hidden ones out (OCULTAS), then the search, then grouped by module.
		$ids = array_values( array_filter( array_map( 'strval', array_keys( $templates ) ), array( 'ANPA_Socios_Plantillas_Catalogo', 'visible' ) ) );
		$ids = ANPA_Socios_Plantillas_Catalogo::filtrar( $ids, $buscar );

		if ( array() === $ids ) {
			echo '<p><em>' . esc_html__( 'Ningún correo coincide coa busca.', 'anpa-socios' ) . '</em></p>';
			return;
		}

		// 1.111.0: grouped by module, with a title instead of the internal code.
		foreach ( ANPA_Socios_Plantillas_Catalogo::agrupar( $ids ) as $grupo ) {
			echo '<h2>' . esc_html( $grupo['titulo'] ) . '</h2>';
			echo '<table class="wp-list-table widefat fixed striped">';
			echo '<thead><tr>';
			echo '<th scope="col" style="width:30%">' . esc_html__( 'Correo', 'anpa-socios' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Cando se envía', 'anpa-socios' ) . '</th>';
			echo '<th scope="col" style="width:20%">' . esc_html__( 'A quen', 'anpa-socios' ) . '</th>';
			echo '<th scope="col" style="width:8%">' . esc_html__( 'Estado', 'anpa-socios' ) . '</th>';
			echo '<th scope="col" style="width:16%">' . esc_html__( 'Accións', 'anpa-socios' ) . '</th>';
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
				echo '<td>' . esc_html( self::estado( $id ) ) . '</td>';
				echo '<td><a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&edit=' . $id ) ) . '">' . esc_html__( 'Editar', 'anpa-socios' ) . '</a> ';
				if ( ANPA_Socios_Email_Template_Store::editada( $id ) ) {
					self::render_restore_form( $id );
				}
				echo '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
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
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=' . ANPA_Socios_Email_Template_Actions::ACTION_RESTORE ) ) . '" style="display:inline" onsubmit="return confirm(' . esc_attr( (string) wp_json_encode( __( 'Volver ao texto orixinal deste correo? Pérdese o texto editado.', 'anpa-socios' ) ) ) . ');">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<input type="hidden" name="template_id" value="' . esc_attr( $id ) . '" />';
		echo '<button type="submit" class="button button-small">' . esc_html__( 'Restaurar', 'anpa-socios' ) . '</button>';
		echo '</form>';
	}

	/**
	 * 1.114.0: the variables of one field, in the order the text uses them
	 * (the first %s is the first one; %2$s is the second one…), each with the
	 * sample value of the test send.
	 *
	 * @param  string            $id   Template id (some samples depend on it).
	 * @param  array<int,string> $vars Ordered variable names.
	 * @return void
	 */
	private static function render_variables( string $id, array $vars ): void {
		if ( array() === $vars ) {
			echo '<p class="description">' . esc_html__( 'Este campo non leva datos variables.', 'anpa-socios' ) . '</p>';
			return;
		}
		echo '<p class="description">' . esc_html__( 'Os datos variables do texto escríbense %s. Substitúense, por orde, polos datos desta lista: o primeiro %s polo 1, o segundo polo 2… (%2$s é sempre o 2). Non os borres nin cambies de orde se non usas os números.', 'anpa-socios' ) . '</p>';
		echo '<ol class="description" style="margin-top:0">';
		foreach ( $vars as $nome ) {
			$exemplo = ANPA_Socios_Plantillas_Mostras::POR_PLANTILLA[ $id ][ $nome ] ?? ( ANPA_Socios_Plantillas_Mostras::MOSTRAS[ $nome ] ?? '' );
			echo '<li><code>' . esc_html( $nome ) . '</code>';
			if ( '' !== $exemplo ) {
				/* translators: %s: sample value */
				echo ' — ' . esc_html( sprintf( __( 'por exemplo: %s', 'anpa-socios' ), $exemplo ) );
			}
			echo '</li>';
		}
		echo '</ol>';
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

		echo '<h2>' . sprintf( esc_html__( 'Editando: %s', 'anpa-socios' ), esc_html( ANPA_Socios_Plantillas_Catalogo::titulo( $id ) ) ) . ' <small>(' . esc_html( self::estado( $id ) ) . ')</small></h2>';
		if ( '' !== $ficha['cando'] ) {
			echo '<p><strong>' . esc_html__( 'Cando se envía:', 'anpa-socios' ) . '</strong> ' . esc_html( $ficha['cando'] ) . '</p>';
		}
		if ( '' !== $ficha['destinatarios'] ) {
			echo '<p><strong>' . esc_html__( 'A quen:', 'anpa-socios' ) . '</strong> ' . esc_html( $ficha['destinatarios'] ) . '</p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=anpa_save_template' ) ) . '">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<input type="hidden" name="template_id" value="' . esc_attr( $id ) . '" />';

		echo '<table class="form-table">';
		echo '<tr><th scope="row"><label for="template_subject">' . esc_html__( 'Asunto', 'anpa-socios' ) . '</label></th>';
		echo '<td><input type="text" id="template_subject" name="template_subject" value="' . esc_attr( $template['subject'] ) . '" class="large-text" />';
		self::render_variables( $id, $vars['subject'] ?? array() );
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="template_html">' . esc_html__( 'Texto do correo (HTML)', 'anpa-socios' ) . '</label></th>';
		echo '<td><textarea id="template_html" name="template_html" rows="14" class="large-text code">' . esc_textarea( $template['html'] ) . '</textarea>';
		self::render_variables( $id, $vars['html'] ?? array() );
		echo '<p class="description">' . esc_html__( 'A sinatura de Axustes xerais → Correos e avisos engádese soa ao final. A versión en texto sen formato do correo tamén se xera soa a partir deste texto.', 'anpa-socios' ) . '</p>';
		echo '</td></tr>';

		echo '</table>';

		echo '<p class="submit">';
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Gardar', 'anpa-socios' ) . '</button> ';
		echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Volver á lista', 'anpa-socios' ) . '</a>';
		echo '</p>';

		echo '</form>';

		// 1.114.0: test send of the stored template, only to the signed-in admin.
		echo '<h3>' . esc_html__( 'Envíame unha proba', 'anpa-socios' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Envía este correo, tal como está gardado, só ao teu propio correo, co asunto empezando por «[PROBA]». Leva o nome, o contacto e as ligazóns reais da asociación e datos de exemplo inventados para as persoas, actividades e datas. Garda antes os cambios que queiras probar.', 'anpa-socios' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php?action=' . ANPA_Socios_Email_Template_Actions::ACTION_PROBA ) ) . '">';
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
		echo '<input type="hidden" name="template_id" value="' . esc_attr( $id ) . '" />';
		echo '<button type="submit" class="button">' . esc_html__( 'Envíame unha proba', 'anpa-socios' ) . '</button>';
		echo '</form>';

		if ( ANPA_Socios_Email_Template_Store::editada( $id ) ) {
			echo '<h3>' . esc_html__( 'Volver ao texto orixinal', 'anpa-socios' ) . '</h3>';
			self::render_restore_form( $id );
		}
	}
}
