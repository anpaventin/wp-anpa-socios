<?php
/**
 * PHPUnit bootstrap for anpa-socios tests.
 *
 * Loads WordPress function stubs plus every pure-logic class under
 * includes/lib (and the few WP-coupled classes the tests inspect).
 * Rebuilt in 1.49.6: the fase36 rewrite had dropped ~35 require_once
 * lines, leaving most of the suite failing with "class is missing".
 *
 * @since  1.0.0
 * @package ANPA_Socios
 */

declare(strict_types=1);

define( 'ABSPATH', '/tmp/' );
define( 'WP_CONTENT_DIR', '/tmp/' );
define( 'WP_PLUGIN_DIR', '/tmp/' );

// ============ WordPress Stubs ============

// Shared options storage (single instance).
global $wp_options;
$wp_options = array();

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = 'default' ) {
		return 1 === (int) $number ? $single : $plural;
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return filter_var( (string) $url, FILTER_VALIDATE_URL ) ?: '';
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( wp_strip_all_tags( (string) $str ) );
	}
}
if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) {
		return trim( (string) $str );
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $string ) {
		return strip_tags( (string) $string );
	}
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		if ( is_object( $args ) ) {
			$parsed = get_object_vars( $args );
		} elseif ( is_array( $args ) ) {
			$parsed = $args;
		} else {
			parse_str( (string) $args, $parsed );
		}
		return is_array( $defaults ) ? array_merge( $defaults, $parsed ) : $parsed;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		global $wp_options;
		return isset( $wp_options[ $name ] ) ? $wp_options[ $name ] : $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value ) {
		global $wp_options;
		$wp_options[ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		global $wp_options;
		if ( isset( $wp_options[ $name ] ) ) {
			unset( $wp_options[ $name ] );
			return true;
		}
		return false;
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $html ) {
		$allowed = array(
			'p'      => array( 'class' => true ),
			'br'     => array(),
			'strong' => array(),
			'em'     => array(),
			'ul'     => array(),
			'ol'     => array(),
			'li'     => array(),
			'a'      => array( 'href' => true, 'title' => true, 'class' => true ),
			'h1'     => array(),
			'h2'     => array(),
			'h3'     => array(),
			'h4'     => array(),
			'table'  => array(),
			'tr'     => array(),
			'td'     => array(),
			'th'     => array(),
			'img'    => array( 'src' => true, 'alt' => true, 'width' => true, 'height' => true ),
			'div'    => array( 'class' => true ),
			'span'   => array( 'class' => true ),
		);
		return wp_kses( $html, $allowed );
	}
}
if ( ! function_exists( 'wp_kses' ) ) {
	function wp_kses( $html, $allowed_html ) {
		$html = strip_tags( $html, '<' . implode( '><', array_keys( $allowed_html ) ) . '>' );
		return preg_replace( '/<([a-z]+)[^>]*?(on\w+)=[^>]*?/i', '<$1', $html );
	}
}
if ( ! function_exists( 'wp_specialchars_decode' ) ) {
	function wp_specialchars_decode( $string ) {
		return htmlspecialchars_decode( (string) $string, ENT_QUOTES );
	}
}
if ( ! function_exists( 'ent2ncr' ) ) {
	function ent2ncr( $text ) {
		return $text;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters() {
		return null;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
if ( ! function_exists( 'remove_filter' ) ) {
	function remove_filter() {}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $string ) {
		return strip_tags( (string) $string );
	}
}

if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type, $gmt = 0 ) {
		if ( 'timestamp' === $type ) {
			return time();
		}
		return $gmt ? gmdate( 'Y-m-d H:i:s' ) : date( 'Y-m-d H:i:s' );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

// NOTE: current_user_can() is intentionally NOT stubbed here.
// Tests that verify capability checks must define their own version.
// This allows tests to return false to test failure paths.

// Plugin constants.
if ( ! defined( 'ANPA_SOCIOS_VERSION' ) ) {
	define( 'ANPA_SOCIOS_VERSION', '1.49.0' );
}
if ( ! defined( 'ANPA_SOCIOS_PLUGIN_DIR' ) ) {
	define( 'ANPA_SOCIOS_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'ANPA_SOCIOS_PLUGIN_URL' ) ) {
	define( 'ANPA_SOCIOS_PLUGIN_URL', 'http://example.org/wp-content/plugins/anpa-socios/' );
}

// ============ Plugin classes ============
require_once __DIR__ . '/../includes/lib/class-anpa-socios-payload.php';
require_once __DIR__ . '/../includes/class-anpa-socios-config.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-sepa.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-crypto.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-codigo-generator.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-rate-limiter.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-area-session.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-enlace.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-roles.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-flow.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-admin-payload.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-actividade-options.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-curso-fit.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-grupo-niveis.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-grupo-serie.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-prazas.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-cifras.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-non-cachear.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-oferta-seccions.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-oferta-publica.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-aviso-matricula.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-estado-grupo-texto.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-ods.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-listado-empresa.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-aviso-semanal.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-auditoria.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-baixa-socio.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-fillo-recuperar.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-retencion.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-correos-masivos.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-resumo-actividade.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-disponibilidade-horaria.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-estrutura-escolar.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-curso-escolar.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-grupos-horarios.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-curso-lifecycle.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-course-settings.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-season.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-preseason-gate.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-horario-builder.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-waitlist.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-calendario.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-trimestre-estado.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-ventana-estado.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-trimestre-combo.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-matricula-estado.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-envio-masivo.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-matricula-gate.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-trimestre.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-alta-payload.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-actividades-collapse.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-empresa-view.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-csv.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-antibot.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-alumnos-export.php';
require_once __DIR__ . '/../includes/class-anpa-socios-empresa-rest.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-admin-nav.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-verificacion-guard.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-admin-auth.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-normalize.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-familia.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-csv-import.php';
require_once __DIR__ . '/../includes/class-anpa-socios-db.php';
require_once __DIR__ . '/../includes/class-anpa-socios-matricula-gate-repo.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-baixa-extraescolar-efectos.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-baixa-programada.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-avisos-xunta.php';
require_once __DIR__ . '/../includes/class-anpa-socios-email-ownership.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-email-template-store.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-plantillas-catalogo.php';
// 1.114.0: sample values for the test send and the plain-text part of the emails.
require_once __DIR__ . '/../includes/lib/class-anpa-socios-plantillas-mostras.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-correo-texto.php';
// 1.114.0 (paso 2): {{name}} editor, required data, diff.
require_once __DIR__ . '/../includes/lib/class-anpa-socios-plantillas-conversor.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-plantillas-obrigatorias.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-plantillas-diferenzas.php';
// 1.114.0 (paso 3): templates contributed by the modules (one seam) and the code email per audience.
require_once __DIR__ . '/../includes/lib/class-anpa-socios-plantillas-modulos.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-plantillas-codigo.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-email-template-renderer.php';
require_once __DIR__ . '/../includes/class-anpa-socios-email-templates-page.php';
require_once __DIR__ . '/../includes/class-anpa-socios-email-template-actions.php';
require_once __DIR__ . '/../includes/class-anpa-socios-email-template-migration.php';
require_once __DIR__ . '/trait-anpa-socios-inspection.php';
require_once __DIR__ . '/../includes/class-anpa-socios-email.php';
require_once __DIR__ . '/../includes/class-anpa-socios-confirmacion-p2.php'; // 1.129.0.
// Fase 37 administrative content.
require_once __DIR__ . '/../includes/class-anpa-socios-contenido-shortcode.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-xunta-directiva.php';
require_once __DIR__ . '/../includes/class-anpa-socios-xunta-directiva-page.php';
require_once __DIR__ . '/../includes/lib/class-anpa-socios-eventos.php';
require_once __DIR__ . '/../includes/class-anpa-socios-eventos-page.php';

// Minimal $wpdb so table-name helpers (ANPA_Socios_DB::tabela_*) work in pure
// tests. Tests that need query behaviour install their own fake and override it.
if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb']         = new stdClass();
	$GLOBALS['wpdb']->prefix = 'wp_';
}

// ANPA_Socios_Config stub for tests (only if the real class was not loaded).
if ( ! class_exists( 'ANPA_Socios_Config' ) ) {
	class ANPA_Socios_Config {
		public static function association_name() { return 'ANPA Test'; }
		public static function master_email() { return 'test@example.com'; }
		public static function contact_email() { return 'contact@example.com'; }
		public static function email_signature() { return ''; }
	}
}
