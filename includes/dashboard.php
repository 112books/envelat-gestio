<?php
/**
 * La part de la gestió al giny del Tauler.
 */

defined( 'ABSPATH' ) || exit;

function envelat_gestio_dashboard( array $sections ): array {
	$links = array();
	$note  = '';
	if ( current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		$links[] = array( __( 'New proposal', 'envelat-gestio' ), admin_url( 'post-new.php?post_type=envelat_dossier' ) );
		$links[] = array( __( 'Event files', 'envelat-gestio' ), admin_url( 'edit.php?post_type=envelat_dossier' ) );
		$links[] = array( __( 'Room occupancy', 'envelat-gestio' ), admin_url( 'edit.php?post_type=envelat_event&page=envelat-occupancy' ) );
		$links[] = array( __( 'Team access', 'envelat-gestio' ), admin_url( 'edit.php?post_type=envelat_event&page=envelat-team' ) );
		$pending = 0;
		foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
			$pending += envelat_dossier_missing( $id ) ? 1 : 0;
		}
		/* translators: %d: nombre d'expedients. */
		$note = $pending ? sprintf( _n( '%d file has something to sort out.', '%d files have something to sort out.', $pending, 'envelat-gestio' ), $pending ) : '';
	}
	if ( current_user_can( ENVELAT_DOSSIER_CAP ) || current_user_can( 'envelat_day' ) ) {
		$links[] = array( __( 'Event day on the phone', 'envelat-gestio' ), envelat_day_url() );
	}
	if ( $links ) {
		$sections['gestio'] = array( 'title' => __( 'Management', 'envelat-gestio' ), 'note' => $note, 'links' => $links );
	}
	return $sections;
}
add_filter( 'envelat_dashboard_sections', 'envelat_gestio_dashboard' );
