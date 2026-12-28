<?php
/**
 * Importa els expedients de la gestió antiga (la de Nau Bostik). Els originals no es toquen.
 */

defined( 'ABSPATH' ) || exit;

/** @return int[] expedients antics que encara no s'han importat. */
function envelat_import_nau_pending(): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- el tipus antic pot no estar registrat.
	return array_map( 'intval', $wpdb->get_col( "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'gx_expedient' AND p.post_status <> 'trash' AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.meta_key = 'envelat_d_source' AND m.meta_value = p.ID) ORDER BY p.ID" ) );
}

/** Importa fins a $limit expedients i diu quants. Es pot repetir: no en duplica cap. */
function envelat_import_nau( int $limit = 100 ): int {
	if ( ! current_user_can( 'manage_options' ) ) {
		return 0;
	}
	$rooms = (array) get_option( 'gx_sales', array() );
	$done  = 0;
	foreach ( array_slice( envelat_import_nau_pending(), 0, $limit ) as $old ) {
		$data   = (array) get_post_meta( $old, '_gx', true );
		$fields = (array) ( $data['camps'] ?? array() );
		$id     = (int) wp_insert_post( wp_slash( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => get_post_field( 'post_title', $old ) ) ) );
		if ( ! $id ) {
			continue;
		}
		$spaces = array();
		$chosen = ! empty( $data['sales'] ) ? $data['sales'] : ( $data['sales_demanades'] ?? array() );
		foreach ( (array) $chosen as $key ) {
			$name = (string) ( $rooms[ $key ]['nom'] ?? '' );
			$term = $name ? envelat_ensure_term( $name, 'envelat_space' ) : 0;
			if ( $term ) {
				$spaces[] = $term;
				if ( ! empty( $rooms[ $key ]['aforament'] ) && ! get_term_meta( $term, 'envelat_capacity', true ) ) {
					update_term_meta( $term, 'envelat_capacity', sanitize_text_field( $rooms[ $key ]['aforament'] ) );
				}
			}
		}
		$day   = (string) ( $fields['data'] ?? '' );
		$hour  = preg_match( '/^\d{2}:\d{2}/', (string) ( $fields['hora'] ?? '' ) ) ? substr( $fields['hora'], 0, 5 ) : '00:00';
		$last  = (string) ( $fields['data_fi'] ?? '' ) ?: $day;
		$tasks = array();
		foreach ( (array) ( $data['tasques'] ?? array() ) as $task ) {
			$tasks[] = array(
				'text' => $task['que'] ?? ( $task['text'] ?? '' ),
				'due'  => $task['quan'] ?? '',
				'done' => ! empty( $task['fet'] ),
			);
		}
		envelat_dossier_save(
			$id,
			array(
				'phase'        => $data['fase'] ?? 'proposta',
				'start'        => $day ? "{$day}T$hour" : '',
				'end'          => $day ? "{$last}T23:59" : '',
				'setup_start'  => ! empty( $fields['muntatge_ini'] ) ? $fields['muntatge_ini'] . 'T00:00' : '',
				'teardown_end' => ! empty( $fields['desmuntatge_fi'] ) ? $fields['desmuntatge_fi'] . 'T23:59' : '',
				'hold_until'   => $fields['reserva_fins'] ?? '',
				'expected'     => $fields['previstos'] ?? '',
				'proposer'     => $fields['organitza'] ?? '',
				'contact'      => $fields['contacte'] ?? '',
				'description'  => $fields['descripcio'] ?? '',
				'pros'         => $fields['pros'] ?? '',
				'cons'         => $fields['contres'] ?? '',
				'reason'       => $fields['motiu'] ?? '',
				'spaces'       => $spaces,
				'tasks'        => $tasks,
				// Importar no ha de crear cap esdeveniment: els de l'agenda ja existeixen.
				'no_event'     => true,
			)
		);
		update_post_meta( $id, 'envelat_d_source', $old );
		++$done;
	}
	return $done;
}

function envelat_import_nau_menu(): void {
	if ( envelat_import_nau_pending() ) {
		add_submenu_page( 'edit.php?post_type=envelat_event', __( 'Import management files', 'envelat-gestio' ), __( 'Import management files', 'envelat-gestio' ), 'manage_options', 'envelat-import-nau', 'envelat_import_nau_page' );
	}
}
add_action( 'admin_menu', 'envelat_import_nau_menu' );

function envelat_import_nau_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'Import management files', 'envelat-gestio' ) . '</h1>';
	/* translators: %d: nombre d'expedients. */
	echo '<p>' . esc_html( sprintf( __( '%d files from the previous management tool are waiting. The originals are not changed. Make a backup first.', 'envelat-gestio' ), count( envelat_import_nau_pending() ) ) ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="envelat_import_nau">';
	wp_nonce_field( 'envelat_import_nau' );
	submit_button( __( 'Import (up to 100 at a time)', 'envelat-gestio' ) );
	echo '</form></div>';
}

function envelat_import_nau_handle(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat-gestio' ), 403 );
	}
	check_admin_referer( 'envelat_import_nau' );
	envelat_import_nau();
	wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_dossier' ) );
	exit;
}
add_action( 'admin_post_envelat_import_nau', 'envelat_import_nau_handle' );
