<?php
/**
 * 1.127.0 (menu-unificado, Phase C): the tabs of the members' area, built from
 * the modules that are on. Pure (no WordPress): the page passes the state of
 * each module.
 *
 * Order: Inicio, Extraescolares (module on), Fillos/as, «Carné e
 * colaboradores» (Colaboradores on), Os meus datos, Conta / IBAN.
 *
 * @since   1.127.0
 * @package ANPA_Socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tab list of the members' area.
 *
 * @since 1.127.0
 */
final class ANPA_Socios_Area_Menu {

	/**
	 * The tabs in order.
	 *
	 * @param  bool $extraescolares Whether the Extraescolares module is on.
	 * @param  bool $colaboradores  Whether the Colaboradores module is on.
	 * @return array<int,array{step:string,id:string,etiqueta:string}> step = data-nav / data-step; id = address fragment.
	 */
	public static function entradas( bool $extraescolares, bool $colaboradores ): array {
		$out   = array();
		$out[] = array( 'step' => 'panel', 'id' => 'inicio', 'etiqueta' => __( 'Inicio', 'anpa-socios' ) );
		if ( $extraescolares ) {
			$out[] = array( 'step' => 'extraescolares', 'id' => 'extraescolares', 'etiqueta' => __( 'Extraescolares', 'anpa-socios' ) );
		}
		$out[] = array( 'step' => 'fillos', 'id' => 'fillos', 'etiqueta' => __( 'Fillos/as', 'anpa-socios' ) );
		if ( $colaboradores ) {
			$out[] = array( 'step' => 'carne', 'id' => 'carne', 'etiqueta' => __( 'Carné e colaboradores', 'anpa-socios' ) );
		}
		$out[] = array( 'step' => 'profile', 'id' => 'datos', 'etiqueta' => __( 'Os meus datos', 'anpa-socios' ) );
		$out[] = array( 'step' => 'banking', 'id' => 'conta', 'etiqueta' => __( 'Conta / IBAN', 'anpa-socios' ) );

		return $out;
	}

	/**
	 * 1.130.0: the short instructions of Inicio, built from the tabs that are shown (a module
	 * that is off is never mentioned). «Os meus datos» and «Conta / IBAN» share one line.
	 *
	 * @param  array<int,array{step:string,id:string,etiqueta:string}> $entradas The tabs from entradas().
	 * @return array<int,array{etiqueta:string,texto:string}>
	 */
	public static function instrucions( array $entradas ): array {
		$et = array();
		foreach ( $entradas as $e ) {
			$et[ $e['id'] ] = $e['etiqueta'];
		}
		$out = array();
		if ( isset( $et['extraescolares'] ) ) {
			$out[] = array( 'etiqueta' => $et['extraescolares'], 'texto' => __( 'as túas actividades, as prazas libres de cada grupo e como apuntarte.', 'anpa-socios' ) );
		}
		if ( isset( $et['fillos'] ) ) {
			$out[] = array( 'etiqueta' => $et['fillos'], 'texto' => __( 'engade ou corrixe os datos dos teus fillos e fillas.', 'anpa-socios' ) );
		}
		if ( isset( $et['carne'] ) ) {
			$out[] = array( 'etiqueta' => $et['carne'], 'texto' => __( 'o teu carné de socio/a e as ofertas das tendas colaboradoras.', 'anpa-socios' ) );
		}
		if ( isset( $et['datos'], $et['conta'] ) ) {
			$out[] = array( 'etiqueta' => $et['datos'] . ' / ' . $et['conta'], 'texto' => __( 'o teu contacto e os datos bancarios das cotas.', 'anpa-socios' ) );
		}

		return $out;
	}
}
