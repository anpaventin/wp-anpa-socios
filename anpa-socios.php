<?php
/**
 * Plugin Name: ANPA Socios
 * Description: Xestión de socios para asociacións de nais e pais (ANPA/AMPA): área de socios sen contrasinal, fillos e actividades extraescolares, domiciliación SEPA cifrada, ciclo de curso, panel de administración e actualizacións self-hosted. Configurable para calquera asociación.
 * Version: 1.136.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: ANPA Socios
 * License: GPL-2.0-or-later
 * Text Domain: anpa-socios
 * Domain Path: /languages
 *
 * The email-verification module (formerly the standalone anpa-verificacion
 * plugin) is now built in; no companion plugin is required.
 *
 * @since  1.0.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ANPA_SOCIOS_VERSION', '1.136.0' );
define( 'ANPA_SOCIOS_DB_VERSION', '1.52.0' );
define( 'ANPA_SOCIOS_PLUGIN_FILE', __FILE__ );
define( 'ANPA_SOCIOS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-payload.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-sepa.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-normalize.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-familia.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-crypto.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-banking-key.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-domiciliacion.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-codigo-generator.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-rate-limiter.php';
// 1.117.0: per-IP limits keyed by address (IPv4) or /64 network (IPv6).
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-ip.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-area-session.php';
// 1.129.0: the login magic link (token, storage, email block), shared by every flow.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-enlace.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-roles.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-admin-auth.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-config.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-flow.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-admin-payload.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-actividade-options.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-disponibilidade-horaria.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-grupo-comedor-gate.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-estrutura-escolar.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-curso-fit.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-grupo-niveis.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-grupo-serie.php';

// WP-CLI commands (only loaded when running from CLI).
if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-cleanup-estrutura-cli.php';
}
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-prazas.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-cifras.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-non-cachear.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-oferta-seccions.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-oferta-publica.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-aviso-matricula.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-estado-grupo-texto.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-ods.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-listado-empresa.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-aviso-semanal.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-auditoria.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-baixa-socio.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-fillo-recuperar.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-retencion.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-correos-masivos.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-resumo-actividade.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-curso-escolar.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-nivel-promotion.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-grupos-horarios.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-curso-lifecycle.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-calendario.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-trimestre-estado.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-ventana-estado.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-trimestre-combo.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-matricula-estado.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-envio-masivo.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-telegram.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-avisos-xunta.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-matricula-gate.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-course-settings.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-season.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-preseason-gate.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-horario-builder.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-waitlist.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-trimestre.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-alta-payload.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-actividades-collapse.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-activity-group-projection.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-db.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-curso-activo.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-trimestre-repo.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-matricula-gate-repo.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-baixa-extraescolar-efectos.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-baixa-programada.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-email-ownership.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-nivel-promotion-service.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-email.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-telegram-xunta.php';
// 1.117.0: one code route for every address; where it goes is told after the code.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-acceso.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-area-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-preflight-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-shared.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-socios-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-approvals-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-baixas-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-contactos-google-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-correos-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-cambio-email.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-confirmacion-p2.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-lista-espera.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-fillos-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-empresas-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-actividades-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-grupos-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-cursos-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-matriculas-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-trimestres-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-export-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-import-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-iban-import-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-domiciliacion-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-banking-key-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-reports-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-eliminar-handler.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-csv.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-csv-import.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-antibot.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-alumnos-export.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-fillos-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-fillo-cursos-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-extraescolares-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-extraescolar-offers.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-baixa-programada-service.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-aprobacion-automatica.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-season-service.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-email-templates-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-email-template-actions.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-email-template-migration.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-email-template-store.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-plantillas-catalogo.php';
// 1.114.0: sample values for the test send and the plain-text part of the emails.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-plantillas-mostras.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-correo-texto.php';
// 1.114.0 (paso 2): {{name}} editor of the templates, required data and the diff with the original.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-plantillas-conversor.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-plantillas-obrigatorias.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-plantillas-diferenzas.php';
// 1.114.0 (paso 3): templates contributed by the modules (one seam) and the code email per audience.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-plantillas-modulos.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-plantillas-codigo.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-email-template-renderer.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-empresa-view.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-empresa-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-descarga.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-baixa-familia.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-aprobacions-semanal.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-retencion-service.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-assets.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-area-menu.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-area-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-hub-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-extraescolares-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-cifras-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-unified-page.php';
// FASE37: Public shortcode renderer for administrative content.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-contenido-shortcode.php';
// 1.100.0: board roles ([anpa_xunta_directiva] + Axustes → Contido → Xunta directiva).
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-xunta-directiva.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-xunta-directiva-page.php';
// 1.101.0: event date of posts and [anpa_proximos_eventos].
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-eventos.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-eventos-page.php';
// 1.112.0: the module registry of the core (Axustes xerais → Módulos) and its pure rules.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-modulos-regras.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-asistente.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-modulos.php';
// 1.112.0: Extraescolares registers itself as a module (always on for now).
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-extraescolares-modulo.php';
// 1.104.0: collaborators network (self-contained module, off until the junta turns it on).
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-colab.php';
// 1.120.0: the agreement as a PDF (attached to the email that confirms an application).
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-acordo-pdf.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-db.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-service.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-admin.php';
// 1.109.0: new shops — «Quero colaborar», the collaboration agreement and the contacts registry.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-captacion.php';
// 1.121.0: «Importar CSV» of the contacts registry (pure parsing and mapping).
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-importar.php';
if ( file_exists( ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-captacion-admin.php' ) ) {
	require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-captacion-admin.php';
}
// 1.115.0: «Materiais» — the generic «Establecemento colaborador» badge and the bare QR codes.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-materiais.php';
// 1.109.0: the start-of-course email to the shops (hourly, from the module's clean-up).
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-curso.php';
// 1.105.0: weekly publication of the partner shops' offers.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-colab-calendario.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-publicacion.php';
// 1.114.0 (plantillas paso 3): the network's emails as editable templates.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-plantillas.php';
// 1.112.0: the module class registers the network and hooks all of it (the core never calls it).
// 1.119.0: the junta's procedure, a help section of its own.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-procedemento.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-colab-modulo.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-preseason-guard.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-admin-nav.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-verificacion-guard.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-verificacion-rest.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-settings.php';
// 1.113.0: the setup wizard (Axustes xerais → «Lanzar o asistente»).
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-asistente-page.php';
// 1.114.0: the plugin screens shown inside the wizard's floating window.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/lib/class-anpa-socios-incrustado.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-incrustado-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-management-page.php';
// 1.134.0: «Inicio», the top-level page of the plugin menu.
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-inicio-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-estrutura-escolar-page.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-admin-estrutura-handler.php';

require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-backup.php';
require_once ANPA_SOCIOS_PLUGIN_DIR . 'includes/class-anpa-socios-updater.php';

// 1.113.0: first of all, before the tables exist: whether this is a brand-new site (setup wizard).
register_activation_hook( __FILE__, array( 'ANPA_Socios_Asistente_Page', 'ao_activar' ) );
register_activation_hook( __FILE__, array( 'ANPA_Socios_DB', 'crear_tabelas' ) );
register_activation_hook( __FILE__, array( 'ANPA_Socios_Extraescolar_Offers', 'programar' ) );
register_activation_hook( __FILE__, array( 'ANPA_Socios_Season_Service', 'programar' ) );
// 1.74.0: Monday 10:00 reminder of pending approvals.
register_activation_hook( __FILE__, array( 'ANPA_Socios_Aprobacions_Semanal', 'programar' ) );
// 1.83.0: daily data retention job.
register_activation_hook( __FILE__, array( 'ANPA_Socios_Retencion_Service', 'programar' ) );
// fase36: seed email template defaults on activation.
register_activation_hook( __FILE__, array( 'ANPA_Socios_Email_Template_Migration', 'migrate' ) );
// 1.112.0: the modules set themselves up (e.g. their own scheduled events).
register_activation_hook( __FILE__, array( 'ANPA_Socios_Modulos', 'ao_activar_plugin' ) );

// 1.64.0/1.65.0: the fase35 email queue was retired (never used) and its code
// removed; migration 1.42.0 drops its tables and clears its cron events.

// fase36: template management write actions (save / restore).
ANPA_Socios_Email_Template_Actions::register();
// 1.114.0 (paso 2): the template editor's script (only on its edit form).
add_action( 'admin_enqueue_scripts', array( 'ANPA_Socios_Email_Templates_Page', 'enqueue_assets' ) );

// Run schema migrations on plugin update (activation hook does not fire on auto-update).
// 1.117.0: admin_init also runs for anonymous admin-ajax.php / admin-post.php requests,
// so the heavy part only runs for an administrator; the `init` fallback below keeps
// a site without admin visits up to date after an update.
add_action( 'admin_init', static function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$installed = (string) get_option( ANPA_Socios_DB::VERSION_OPTION, '0.0.0' );
	if ( version_compare( $installed, ANPA_Socios_DB::DB_VERSION, '<' ) ) {
		ANPA_Socios_DB::crear_tabelas();
	}

	// 1.112.0: each module installs its own tables from its own admin_init hook.

	// fase36: seed/add templates on upgrade.
	ANPA_Socios_Email_Template_Migration::migrate();

	// 1.83.0: the activation hook does not run on updates; schedule the daily retention job here too.
	ANPA_Socios_Retencion_Service::programar();

	// 1.74.0: the activation hook does not run on updates; schedule the weekly reminder here too.
	ANPA_Socios_Aprobacions_Semanal::programar();
} );
// 1.117.0: fallback for any request (front end, cron, REST) when the schema is behind
// the code — e.g. an automatic update on a site no admin opens. One cheap option read
// per request; the migration itself runs once (a 10-minute lock against parallel runs).
add_action( 'init', static function () {
	// 1.128.0: never for an anonymous visitor (front end, REST, anonymous admin-ajax /
	// admin-post): only an administrator in the admin, cron or WP-CLI.
	if ( ! ANPA_Socios_DB::pode_migrar_en_init( defined( 'WP_CLI' ) && WP_CLI, is_admin() && current_user_can( 'manage_options' ), wp_doing_cron() ) ) {
		return;
	}
	if ( version_compare( (string) get_option( ANPA_Socios_DB::VERSION_OPTION, '0.0.0' ), ANPA_Socios_DB::DB_VERSION, '>=' ) ) {
		return;
	}
	if ( false !== get_transient( 'anpa_socios_migracion_en_curso' ) ) {
		return;
	}
	set_transient( 'anpa_socios_migracion_en_curso', 1, 10 * MINUTE_IN_SECONDS );
	ANPA_Socios_DB::crear_tabelas();
	ANPA_Socios_Email_Template_Migration::migrate();
	ANPA_Socios_Retencion_Service::programar();
	ANPA_Socios_Aprobacions_Semanal::programar();
} );
register_deactivation_hook( __FILE__, array( 'ANPA_Socios_DB', 'desprogramar_limpeza_sesions' ) );
register_deactivation_hook( __FILE__, array( 'ANPA_Socios_Extraescolar_Offers', 'desprogramar' ) );
register_deactivation_hook( __FILE__, array( 'ANPA_Socios_Season_Service', 'desprogramar' ) );
register_deactivation_hook( __FILE__, array( 'ANPA_Socios_Aprobacions_Semanal', 'desprogramar' ) );
register_deactivation_hook( __FILE__, array( 'ANPA_Socios_Retencion_Service', 'desprogramar' ) );
// 1.112.0: the modules remove their own scheduled events.
register_deactivation_hook( __FILE__, array( 'ANPA_Socios_Modulos', 'ao_desactivar_plugin' ) );

add_action( 'rest_api_init', array( 'ANPA_Socios_REST', 'register_routes' ) );
// fase13b: serve the anpa/v1 verification routes ourselves, but only when the
// legacy anpa-verificacion plugin is NOT active (avoids double registration).
if ( ANPA_Socios_Verificacion_Guard::should_register( defined( 'ANPA_VERIFICACION_VERSION' ) ) ) {
	add_action( 'rest_api_init', array( 'ANPA_Socios_Verificacion_REST', 'register_routes' ) );
}
add_action( 'rest_api_init', array( 'ANPA_Socios_Area_REST', 'register_routes' ) );
add_action( 'rest_api_init', array( 'ANPA_Socios_Preflight_REST', 'register_routes' ) );
add_action( 'rest_api_init', array( 'ANPA_Socios_Admin_REST', 'register_routes' ) );
add_action( 'rest_api_init', array( 'ANPA_Socios_Fillos_REST', 'register_routes' ) );
add_action( 'rest_api_init', array( 'ANPA_Socios_Fillo_Cursos_REST', 'register_routes' ) );
add_action( 'rest_api_init', array( 'ANPA_Socios_Extraescolares_REST', 'register_routes' ) );
add_action( 'rest_api_init', array( 'ANPA_Socios_Empresa_REST', 'register_routes' ) );
add_action( 'rest_api_init', array( 'ANPA_Socios_Admin_Estrutura_Handler', 'register_routes' ) );

add_action( ANPA_Socios_DB::CLEANUP_HOOK, array( 'ANPA_Socios_DB', 'borrar_sesions_expiradas' ) );
// 1.91.0: baixas reported by the company — a single event at the due time, and the hourly
// offers cron as safety net (priority 5: the freed place is offered in the same run).
add_action( ANPA_Socios_Baixa_Programada_Service::CRON_HOOK, array( 'ANPA_Socios_Baixa_Programada_Service', 'executar_vencidas' ) );
add_action( ANPA_Socios_Extraescolar_Offers::CRON_HOOK, array( 'ANPA_Socios_Baixa_Programada_Service', 'executar_vencidas' ), 5 );
add_action( ANPA_Socios_Extraescolar_Offers::CRON_HOOK, array( 'ANPA_Socios_Extraescolar_Offers', 'expire_stale' ) );
// 1.93.0: pending enrolments approved automatically after the configured hours (Axustes → Xeral).
add_action( ANPA_Socios_Extraescolar_Offers::CRON_HOOK, array( 'ANPA_Socios_Aprobacion_Automatica', 'executar' ), 15 );
// 1.112.0: the collaborators' hourly work (automatic approvals, publication) left this
// hook: the module has its own hourly event (see its module class).
add_action( ANPA_Socios_Season_Service::CRON_HOOK, array( 'ANPA_Socios_Season_Service', 'run_check' ) );
add_action( ANPA_Socios_Aprobacions_Semanal::CRON_HOOK, array( 'ANPA_Socios_Aprobacions_Semanal', 'executar' ) );
add_action( ANPA_Socios_Retencion_Service::CRON_HOOK, array( 'ANPA_Socios_Retencion_Service', 'executar' ) );

// fase34: persistent admin notice for trimesters that reached their operative
// close date but are still pending a manual transition.
add_action( 'admin_notices', array( 'ANPA_Socios_Season_Service', 'render_admin_notice' ) );

add_shortcode( 'anpa_socios_asociarse', array( 'ANPA_Socios_Socios_Page', 'render' ) );
add_shortcode( 'anpa_socios_area_persoal', array( 'ANPA_Socios_Area_Page', 'render' ) );
add_shortcode( 'anpa_socios_hub', array( 'ANPA_Socios_Hub_Page', 'render' ) );
add_shortcode( 'anpa_socios_area_link', array( 'ANPA_Socios_Hub_Page', 'render_area_link' ) );
add_shortcode( 'anpa_extraescolares_horario', array( 'ANPA_Socios_Extraescolares_Page', 'render' ) );
add_shortcode( 'anpa_extraescolares_ofertadas', array( 'ANPA_Socios_Extraescolares_Page', 'render_ofertadas' ) );
add_shortcode( 'anpa_socios_area', array( 'ANPA_Socios_Unified_Page', 'render' ) );
add_action( 'wp_enqueue_scripts', array( 'ANPA_Socios_Socios_Page', 'enqueue_assets' ) );
add_action( 'wp_enqueue_scripts', array( 'ANPA_Socios_Area_Page', 'enqueue_assets' ) );
add_action( 'wp_enqueue_scripts', array( 'ANPA_Socios_Extraescolares_Page', 'enqueue_assets' ) );
add_action( 'wp_enqueue_scripts', array( 'ANPA_Socios_Hub_Page', 'enqueue_assets' ) );
add_action( 'wp_enqueue_scripts', array( 'ANPA_Socios_Unified_Page', 'enqueue_assets' ) );
ANPA_Socios_Contenido_Shortcode::register();
ANPA_Socios_Xunta_Directiva_Page::register();
ANPA_Socios_Eventos_Page::register();
// 1.95.0: «A ANPA en cifras» — [anpa_cifras] and GET area/cifras for the socios panel.
ANPA_Socios_Cifras_Page::register();
// 1.96.1: pages with the area, the alta or the live offer never come from a page cache.
ANPA_Socios_Non_Cachear::register();
add_action( 'wp_enqueue_scripts', array( 'ANPA_Socios_Cifras_Page', 'enqueue_assets' ) );
ANPA_Socios_Preseason_Guard::register();
ANPA_Socios_Admin_Settings::register();
ANPA_Socios_Asistente_Page::register();
ANPA_Socios_Incrustado_Page::register();
ANPA_Socios_Admin_Management_Page::register();
ANPA_Socios_Admin_Inicio_Page::register();
// 1.112.0: the modules register themselves (anpa_socios_modulos_rexistrar) and hook their
// own code; the switches live in Axustes xerais → Módulos.
ANPA_Socios_Modulos::iniciar();

// Self-hosted updates from the public Gitea repo (read-only, GET-based).
ANPA_Socios_Updater::init();

// Internationalisation: the plugin follows the WordPress site language
// (Axustes → Xerais no WordPress). No custom language setting. Translations
// ship as .mo files under /languages named `anpa-socios-{locale}.mo`
// (Galician is the source language). WordPress loads the right one for the
// active site locale.
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'anpa-socios', false, dirname( plugin_basename( ANPA_SOCIOS_PLUGIN_FILE ) ) . '/languages' );
	}
);

