<?php
/**
 * Pantalles de l'expedient i l'ocupació d'espais, amb l'estil del WordPress.
 */

defined( 'ABSPATH' ) || exit;

function envelat_dossier_field( int $id, string $key, string $label, string $type = 'text' ): void {
	$value = envelat_dossier_get( $id, $key );
	$value = 'datetime-local' === $type ? str_replace( ' ', 'T', $value ) : $value;
	if ( 'textarea' === $type ) {
		printf( '<p><label>%s<br><textarea name="envelat_d[%s]" rows="3" class="large-text">%s</textarea></label></p>', esc_html( $label ), esc_attr( $key ), esc_textarea( $value ) );
		return;
	}
	printf( '<label style="display:inline-block;margin:0 1em .8em 0">%s<br><input type="%s" name="envelat_d[%s]" value="%s"%s></label>', esc_html( $label ), esc_attr( $type ), esc_attr( $key ), esc_attr( $value ), 'number' === $type ? ' min="0" class="small-text"' : '' );
}

/** @return array<int,string> qui pot ser responsable. */
function envelat_dossier_users(): array {
	$users = array();
	foreach ( get_users( array( 'capability__in' => array( 'edit_posts', 'envelat_day' ), 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
		$users[ (int) $user->ID ] = $user->display_name;
	}
	return $users;
}

function envelat_dossier_select( string $name, array $options, $value, string $label ): void {
	printf( '<label style="display:inline-block;margin:0 1em .8em 0">%s<br><select name="%s">', esc_html( $label ), esc_attr( $name ) );
	foreach ( $options as $key => $text ) {
		printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( (string) $value, (string) $key, false ), esc_html( $text ) );
	}
	echo '</select></label>';
}

function envelat_dossier_box( WP_Post $post ): void {
	$id    = $post->ID;
	$users = array( 0 => '—' ) + envelat_dossier_users();
	wp_nonce_field( 'envelat_dossier', 'envelat_dossier_nonce' );
	$missing = 'auto-draft' === $post->post_status ? array() : envelat_dossier_missing( $id );
	if ( $missing ) {
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'To sort out', 'envelat-gestio' ) . '</strong></p><ul style="list-style:disc;margin-left:1.5em">';
		foreach ( $missing as $text ) {
			echo '<li>' . esc_html( $text ) . '</li>';
		}
		echo '</ul></div>';
	}
	echo '<p>';
	envelat_dossier_select( 'envelat_d[phase]', envelat_phases(), envelat_dossier_get( $id, 'phase' ), __( 'Phase', 'envelat-gestio' ) );
	envelat_dossier_select( 'envelat_d[responsible]', $users, envelat_dossier_get( $id, 'responsible' ), __( 'Responsible', 'envelat-gestio' ) );
	echo '</p>';
	$event = envelat_dossier_event( $id );
	if ( $event ) {
		echo '<p><a href="' . esc_url( (string) get_edit_post_link( $event ) ) . '">' . esc_html__( 'Open the event in the agenda', 'envelat-gestio' ) . '</a></p>';
	}

	echo '<h3>' . esc_html__( 'Proposal', 'envelat-gestio' ) . '</h3><p>';
	envelat_dossier_field( $id, 'proposer', __( 'Who proposes it', 'envelat-gestio' ) );
	envelat_dossier_field( $id, 'expected', __( 'Expected attendees', 'envelat-gestio' ), 'number' );
	echo '</p>';
	envelat_dossier_field( $id, 'contact', __( 'Contact (name, phone, email)', 'envelat-gestio' ), 'textarea' );
	envelat_dossier_field( $id, 'description', __( 'What it is', 'envelat-gestio' ), 'textarea' );

	echo '<h3>' . esc_html__( 'Dates and rooms', 'envelat-gestio' ) . '</h3><p>';
	envelat_dossier_field( $id, 'setup_start', __( 'Setting up from', 'envelat-gestio' ), 'datetime-local' );
	envelat_dossier_field( $id, 'start', __( 'Starts', 'envelat-gestio' ), 'datetime-local' );
	envelat_dossier_field( $id, 'end', __( 'Ends', 'envelat-gestio' ), 'datetime-local' );
	envelat_dossier_field( $id, 'teardown_end', __( 'Taken down by', 'envelat-gestio' ), 'datetime-local' );
	envelat_dossier_field( $id, 'hold_until', __( 'Provisional booking until', 'envelat-gestio' ), 'date' );
	echo '</p><fieldset><legend>' . esc_html__( 'Rooms (requested until the event is accepted)', 'envelat-gestio' ) . '</legend><input type="hidden" name="envelat_d[spaces][]" value="">';
	$chosen = envelat_dossier_get( $id, 'spaces' );
	foreach ( get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) ) as $space ) {
		printf( '<label style="display:inline-block;margin:0 1.2em .5em 0"><input type="checkbox" name="envelat_d[spaces][]" value="%d"%s> %s</label>', (int) $space->term_id, checked( in_array( $space->term_id, $chosen, true ), true, false ), esc_html( $space->name ) );
	}
	echo '</fieldset>';

	echo '<h3>' . esc_html__( 'Decision', 'envelat-gestio' ) . '</h3>';
	envelat_dossier_field( $id, 'pros', __( 'In favour', 'envelat-gestio' ), 'textarea' );
	envelat_dossier_field( $id, 'cons', __( 'Against', 'envelat-gestio' ), 'textarea' );
	envelat_dossier_field( $id, 'reason', __( 'Reason for the decision or conditions', 'envelat-gestio' ), 'textarea' );

	echo '<h3>' . esc_html__( 'Tasks', 'envelat-gestio' ) . '</h3><input type="hidden" name="envelat_d[tasks][0][text]" value="">';
	$tasks = array_merge( envelat_dossier_get( $id, 'tasks' ), array_fill( 0, 3, array( 'text' => '', 'user' => 0, 'due' => '', 'done' => false ) ) );
	foreach ( $tasks as $i => $task ) {
		$n = $i + 1;
		echo '<fieldset style="margin-bottom:.4em"><legend class="screen-reader-text">' . esc_html( sprintf( /* translators: %d: número de tasca. */ __( 'Task %d', 'envelat-gestio' ), $n ) ) . '</legend>';
		printf( '<label style="margin-right:1em"><input type="checkbox" name="envelat_d[tasks][%d][done]" value="1"%s> %s</label>', (int) $n, checked( $task['done'], true, false ), esc_html__( 'Done', 'envelat-gestio' ) );
		printf( '<label style="margin-right:1em">%s <input type="text" name="envelat_d[tasks][%d][text]" value="%s" class="regular-text"></label>', esc_html__( 'Task', 'envelat-gestio' ), (int) $n, esc_attr( $task['text'] ) );
		envelat_dossier_select( "envelat_d[tasks][$n][user]", $users, $task['user'], __( 'Who', 'envelat-gestio' ) );
		printf( '<label>%s<br><input type="date" name="envelat_d[tasks][%d][due]" value="%s"></label></fieldset>', esc_html__( 'By', 'envelat-gestio' ), (int) $n, esc_attr( $task['due'] ) );
		if ( 'chairs' === ( $task['auto'] ?? '' ) ) {
			printf( '<input type="hidden" name="envelat_d[tasks][%d][auto]" value="chairs">', (int) $n );
		}
	}
	if ( 'auto-draft' !== $post->post_status && in_array( envelat_dossier_get( $id, 'phase' ), envelat_approved_phases(), true ) ) {
		envelat_day_summary( $id );
	}
}

function envelat_dossier_boxes(): void {
	add_meta_box( 'envelat-dossier', __( 'Event file', 'envelat-gestio' ), 'envelat_dossier_box', 'envelat_dossier', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'envelat_dossier_boxes' );

function envelat_dossier_save_post( int $post_id ): void {
	if ( ! isset( $_POST['envelat_dossier_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['envelat_dossier_nonce'] ), 'envelat_dossier' ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	// Cada camp es neteja a envelat_dossier_save.
	envelat_dossier_save( $post_id, (array) wp_unslash( $_POST['envelat_d'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
}
add_action( 'save_post_envelat_dossier', 'envelat_dossier_save_post' );

function envelat_dossier_columns( array $columns ): array {
	unset( $columns['date'] );
	return $columns + array(
		'envelat_when'    => __( 'When', 'envelat-gestio' ),
		'envelat_phase'   => __( 'Phase', 'envelat-gestio' ),
		'envelat_who'     => __( 'Responsible', 'envelat-gestio' ),
		'envelat_missing' => __( 'To sort out', 'envelat-gestio' ),
	);
}
add_filter( 'manage_envelat_dossier_posts_columns', 'envelat_dossier_columns' );

function envelat_dossier_column( string $column, int $id ): void {
	if ( 'envelat_when' === $column ) {
		$start = envelat_dossier_get( $id, 'start' );
		echo esc_html( $start ? envelat_date( get_option( 'date_format' ) . ', H:i', $start ) : '—' );
	} elseif ( 'envelat_phase' === $column ) {
		echo esc_html( envelat_phases()[ envelat_dossier_get( $id, 'phase' ) ] );
	} elseif ( 'envelat_who' === $column ) {
		$user = get_userdata( (int) envelat_dossier_get( $id, 'responsible' ) );
		echo esc_html( $user ? $user->display_name : '—' );
	} elseif ( 'envelat_missing' === $column ) {
		echo esc_html( implode( ' · ', envelat_dossier_missing( $id ) ) );
	}
}
add_action( 'manage_envelat_dossier_posts_custom_column', 'envelat_dossier_column', 10, 2 );

/** L'ocupació d'un mes, sala per sala. */
function envelat_occupancy_page(): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria el mes que es mostra.
	$month = isset( $_GET['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : current_datetime()->format( 'Y-m' );
	$first = new DateTimeImmutable( "$month-01", new DateTimeZone( 'UTC' ) );
	$uses  = envelat_occupancy( $first->format( 'Y-m-d' ), $first->format( 'Y-m-t' ) );
	usort( $uses, static fn( $a, $b ) => strcmp( $a['from'], $b['from'] ) );
	$url = static fn( string $m ) => admin_url( 'edit.php?post_type=envelat_event&page=envelat-occupancy&month=' . $m );
	echo '<div class="wrap"><h1>' . esc_html__( 'Room occupancy', 'envelat-gestio' ) . '</h1>';
	echo '<p><a class="button" href="' . esc_url( $url( $first->modify( '-1 month' )->format( 'Y-m' ) ) ) . '">&lsaquo; ' . esc_html__( 'Previous month', 'envelat-gestio' ) . '</a> <strong style="margin:0 1em">' . esc_html( wp_date( 'F Y', $first->getTimestamp() + 43200 ) ) . '</strong> <a class="button" href="' . esc_url( $url( $first->modify( '+1 month' )->format( 'Y-m' ) ) ) . '">' . esc_html__( 'Next month', 'envelat-gestio' ) . ' &rsaquo;</a></p>';
	foreach ( get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) ) as $space ) {
		echo '<h2>' . esc_html( $space->name ) . '</h2>';
		$mine = array_filter( $uses, static fn( $use ) => $use['space'] === (int) $space->term_id );
		if ( ! $mine ) {
			echo '<p>' . esc_html__( 'Free all month.', 'envelat-gestio' ) . '</p>';
			continue;
		}
		echo '<table class="widefat striped" style="max-width:60em"><thead><tr><th>' . esc_html__( 'From', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'To', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'What', 'envelat-gestio' ) . '</th></tr></thead><tbody>';
		$last = '';
		foreach ( $mine as $use ) {
			$clash = $last && $use['from'] < $last;
			$last  = max( $last, $use['to'] );
			$link  = get_edit_post_link( $use['dossier'] ?: $use['event'] );
			echo '<tr><td>' . esc_html( envelat_date( 'D j, H:i', $use['from'] ) ) . '</td><td>' . esc_html( envelat_date( 'D j, H:i', $use['to'] ) ) . '</td><td><a href="' . esc_url( (string) $link ) . '">' . esc_html( $use['title'] ) . '</a>' . ( $clash ? ' <strong style="color:#b32d2e">' . esc_html__( 'Overlaps', 'envelat-gestio' ) . '</strong>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

function envelat_occupancy_menu(): void {
	add_submenu_page( 'edit.php?post_type=envelat_event', __( 'Room occupancy', 'envelat-gestio' ), __( 'Room occupancy', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-occupancy', 'envelat_occupancy_page' );
}
add_action( 'admin_menu', 'envelat_occupancy_menu' );
