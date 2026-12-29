<?php
/**
 * Visites de la pàgina pública de cada esdeveniment, si el web té «LinuxBCN Analytics for GoatCounter».
 * No es desa res de cap visitant: només es llegeix el recompte per pàgina.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,int>|null camí => visites dels últims 90 dies; null si no hi ha estadístiques. */
function envelat_visits(): ?array {
	if ( ! class_exists( 'GCWP_API' ) ) {
		return null;
	}
	$api = new GCWP_API();
	if ( ! $api->is_configured() ) {
		return null;
	}
	$cached = get_transient( 'envelat_visits' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$data = $api->get_hits( 'quarter', 100 );
	if ( ! is_array( $data ) ) {
		return null;
	}
	$out = array();
	foreach ( (array) ( $data['hits'] ?? array() ) as $hit ) {
		$out[ untrailingslashit( (string) ( $hit['path'] ?? '' ) ) ] = (int) ( $hit['count'] ?? 0 );
	}
	set_transient( 'envelat_visits', $out, HOUR_IN_SECONDS );
	return $out;
}

/** La frase per a la caixa de Difusió; '' si l'acte no és públic o no hi ha estadístiques. */
function envelat_visits_line( int $dossier ): string {
	$event = envelat_published( $dossier );
	$all   = $event ? envelat_visits() : null;
	if ( null === $all ) {
		return '';
	}
	$path = untrailingslashit( (string) wp_parse_url( (string) get_permalink( $event ), PHP_URL_PATH ) );
	if ( ! isset( $all[ $path ] ) ) {
		return __( 'Website: the event page is not among the 100 most visited of the last 90 days.', 'envelat-gestio' );
	}
	/* translators: %s: nombre de visites. */
	return sprintf( __( 'Website: %s visits to the event page in the last 90 days.', 'envelat-gestio' ), number_format_i18n( $all[ $path ] ) );
}
