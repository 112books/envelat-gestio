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
	envelat_dossier_select( 'envelat_d[origin]', envelat_origins(), envelat_origin( $id ), __( 'Programmed by', 'envelat-gestio' ) );
	envelat_dossier_select( 'envelat_d[phase]', envelat_phases(), envelat_dossier_get( $id, 'phase' ), __( 'Phase', 'envelat-gestio' ) );
	envelat_dossier_select( 'envelat_d[responsible]', $users, envelat_dossier_get( $id, 'responsible' ), __( 'Responsible', 'envelat-gestio' ) );
	echo '</p>';
	echo '<h3>' . esc_html__( 'Proposal', 'envelat-gestio' ) . '</h3>';
	envelat_org_select( $id );
	echo '<p>';
	envelat_dossier_field( $id, 'proposer', __( 'Who proposes it', 'envelat-gestio' ) );
	envelat_dossier_field( $id, 'expected', __( 'Expected attendees', 'envelat-gestio' ), 'number' );
	echo '</p>';
	$types = get_terms( array( 'taxonomy' => 'envelat_type', 'hide_empty' => false ) );
	$types = is_array( $types ) ? array_column( $types, 'name', 'term_id' ) : array();
	echo '<p>';
	if ( $types ) {
		envelat_dossier_select( 'envelat_d[type]', array( '' => '—' ) + $types, envelat_dossier_get( $id, 'type' ), __( 'Kind of activity', 'envelat-gestio' ) );
	} else {
		echo '<a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=envelat_type&post_type=envelat_event' ) ) . '">' . esc_html__( 'Add the kinds of activity to sort them in the reports', 'envelat-gestio' ) . '</a>';
	}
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
	if ( ! get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) ) ) {
		echo '<p><a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=envelat_space&post_type=envelat_event' ) ) . '">' . esc_html__( 'There are no rooms yet: add them here', 'envelat-gestio' ) . '</a></p>';
	}

	if ( envelat_telegram_token() && envelat_setting( 'telegram_chat' ) ) {
		echo '<p><input type="hidden" name="envelat_d[telegram]" value="0"><label><input type="checkbox" name="envelat_d[telegram]" value="1"' . checked( envelat_telegram_on( $id ), true, false ) . '> ' . esc_html__( 'Report on Telegram what happens on the day', 'envelat-gestio' ) . '</label></p>';
	}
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
		envelat_dossier_select( "envelat_d[tasks][$n][dept]", array( '' => '' ) + envelat_departments(), $task['dept'] ?? '', __( 'Department', 'envelat-gestio' ) );
		envelat_dossier_select( "envelat_d[tasks][$n][user]", $users, $task['user'], __( 'Who', 'envelat-gestio' ) );
		printf( '<label style="margin-right:1em">%s<br><input type="date" name="envelat_d[tasks][%d][due]" value="%s"></label>', esc_html__( 'By', 'envelat-gestio' ), (int) $n, esc_attr( $task['due'] ) );
		printf( '<label>%s<br><input type="time" name="envelat_d[tasks][%d][time]" value="%s"></label></fieldset>', esc_html__( 'Time', 'envelat-gestio' ), (int) $n, esc_attr( $task['time'] ?? '' ) );
		if ( 'chairs' === ( $task['auto'] ?? '' ) ) {
			printf( '<input type="hidden" name="envelat_d[tasks][%d][auto]" value="chairs">', (int) $n );
		}
	}
	if ( 'auto-draft' !== $post->post_status && in_array( envelat_dossier_get( $id, 'phase' ), envelat_approved_phases(), true ) ) {
		envelat_day_summary( $id );
	}
}

function envelat_dossier_boxes(): void {
	add_meta_box( 'envelat-dossier', __( 'Proposal', 'envelat-gestio' ), 'envelat_dossier_box', 'envelat_dossier', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'envelat_dossier_boxes' );

/** Les caixes de la proposta, cadascuna en una pestanya. */
function envelat_dossier_tabs(): void {
	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->base || 'envelat_dossier' !== $screen->post_type ) {
		return;
	}
	wp_enqueue_style( 'envelat-tabs', plugins_url( 'assets/tabs.css', ENVELAT_GESTIO_FILE ), array(), (string) filemtime( ENVELAT_GESTIO_DIR . 'assets/tabs.css' ) );
	wp_enqueue_script( 'envelat-tabs', plugins_url( 'assets/tabs.js', ENVELAT_GESTIO_FILE ), array(), (string) filemtime( ENVELAT_GESTIO_DIR . 'assets/tabs.js' ), true );
	wp_localize_script(
		'envelat-tabs',
		'envelatTabs',
		array(
			'envelat-dossier'   => __( 'Proposal', 'envelat-gestio' ),
			'envelat-budget'    => __( 'Budget', 'envelat-gestio' ),
			'envelat-team'      => __( 'Days and team', 'envelat-gestio' ),
			'envelat-organiser' => __( 'Organiser', 'envelat-gestio' ),
			'envelat-promotion' => __( 'Promotion', 'envelat-gestio' ),
			'envelat-load'      => __( 'Access and loading', 'envelat-gestio' ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'envelat_dossier_tabs' );

function envelat_dossier_save_post( int $post_id ): void {
	if ( ! isset( $_POST['envelat_dossier_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['envelat_dossier_nonce'] ), 'envelat_dossier' ) || wp_is_post_revision( $post_id ) ) {
		return;
	}
	// Cada camp es neteja a envelat_dossier_save.
	$input = (array) wp_unslash( $_POST['envelat_d'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	envelat_dossier_save( $post_id, $input );
	// El correu només surt des d'aquí, amb el formulari de l'expedient comprovat: mai des d'un formulari públic.
	if ( ! empty( $input['send_request'] ) && current_user_can( 'edit_post', $post_id ) ) {
		envelat_material_send( $post_id, sanitize_email( (string) ( $input['request_to'] ?? '' ) ), sanitize_textarea_field( (string) ( $input['request_text'] ?? '' ) ) );
	}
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
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria la vista.
	if ( isset( $_GET['view'] ) && 'year' === $_GET['view'] ) {
		envelat_occupancy_year();
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria el mes que es mostra.
	$month = isset( $_GET['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : current_datetime()->format( 'Y-m' );
	$first = new DateTimeImmutable( "$month-01", new DateTimeZone( 'UTC' ) );
	$uses  = envelat_occupancy( $first->format( 'Y-m-d' ), $first->format( 'Y-m-t' ) );
	usort( $uses, static fn( $a, $b ) => strcmp( $a['from'], $b['from'] ) );
	$url = static fn( string $m ) => admin_url( 'admin.php?page=envelat-occupancy&month=' . $m );
	echo '<div class="wrap"><h1>' . esc_html__( 'Room occupancy', 'envelat-gestio' ) . '</h1>';
	echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=envelat-occupancy&view=year&year=' . $first->format( 'Y' ) ) ) . '">' . esc_html__( 'See the whole year', 'envelat-gestio' ) . '</a></p>';
	echo '<p><a class="button" href="' . esc_url( $url( $first->modify( '-1 month' )->format( 'Y-m' ) ) ) . '">&lsaquo; ' . esc_html__( 'Previous month', 'envelat-gestio' ) . '</a> <strong style="margin:0 1em">' . esc_html( wp_date( 'F Y', $first->getTimestamp() + 43200 ) ) . '</strong> <a class="button" href="' . esc_url( $url( $first->modify( '+1 month' )->format( 'Y-m' ) ) ) . '">' . esc_html__( 'Next month', 'envelat-gestio' ) . ' &rsaquo;</a></p>';
	$rooms = array_column( get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) ), 'name', 'term_id' );
	if ( in_array( 0, array_column( $uses, 'space' ), true ) ) {
		$rooms = array( 0 => __( 'No room set', 'envelat-gestio' ) ) + $rooms;
	}
	$whole = envelat_whole_rooms();
	foreach ( $rooms as $room => $name ) {
		echo '<h2>' . esc_html( $name ) . '</h2>';
		// A cada sala hi surt també el que ocupa tota la instal·lació.
		$mine = array_filter( $uses, static fn( $use ) => $use['space'] === (int) $room || ( $room && in_array( $use['space'], $whole, true ) ) );
		if ( ! $mine ) {
			echo '<p>' . esc_html__( 'Free all month.', 'envelat-gestio' ) . '</p>';
			continue;
		}
		echo '<table class="widefat striped" style="max-width:60em"><thead><tr><th>' . esc_html__( 'From', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'To', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'What', 'envelat-gestio' ) . '</th></tr></thead><tbody>';
		$last = '';
		foreach ( $mine as $use ) {
			$clash = $room && $last && $use['from'] < $last;
			$last  = max( $last, $use['to'] );
			$link  = $use['link'] ?? get_edit_post_link( $use['dossier'] ?: $use['event'] );
			echo '<tr><td>' . esc_html( envelat_date( 'D j, H:i', $use['from'] ) ) . '</td><td>' . esc_html( envelat_date( 'D j, H:i', $use['to'] ) ) . '</td><td><a href="' . esc_url( (string) $link ) . '">' . esc_html( $use['title'] ) . '</a>' . ( $clash ? ' <strong style="color:#b32d2e">' . esc_html__( 'Overlaps', 'envelat-gestio' ) . '</strong>' : '' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

function envelat_occupancy_menu(): void {
	add_submenu_page( ENVELAT_MENU, __( 'Room occupancy', 'envelat-gestio' ), __( 'Room occupancy', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-occupancy', 'envelat_occupancy_page' );
}
add_action( 'admin_menu', 'envelat_occupancy_menu' );

/* Marcar una sala com a «tota la instal·lació». */
function envelat_whole_field_add(): void {
	echo '<div class="form-field"><label><input type="checkbox" name="envelat_whole" value="1"> ' . esc_html__( 'This is the whole venue: booking it books every room', 'envelat-gestio' ) . '</label></div>';
}
add_action( 'envelat_space_add_form_fields', 'envelat_whole_field_add' );

function envelat_whole_field_edit( WP_Term $term ): void {
	echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Whole venue', 'envelat-gestio' ) . '</th><td><input type="hidden" name="envelat_whole" value=""><label><input type="checkbox" name="envelat_whole" value="1"' . checked( '1', get_term_meta( $term->term_id, 'envelat_whole', true ), false ) . '> ' . esc_html__( 'This is the whole venue: booking it books every room', 'envelat-gestio' ) . '</label></td></tr>';
}
add_action( 'envelat_space_edit_form_fields', 'envelat_whole_field_edit' );

function envelat_whole_save( int $term ): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- el WordPress ja ha comprovat el formulari del terme.
	if ( isset( $_POST['envelat_whole'] ) && current_user_can( 'manage_categories' ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification
		update_term_meta( $term, 'envelat_whole', '1' === $_POST['envelat_whole'] ? '1' : '' );
	}
}
add_action( 'created_envelat_space', 'envelat_whole_save' );
add_action( 'edited_envelat_space', 'envelat_whole_save' );

/**
 * Tot l'any d'un cop d'ull: una línia per sala i una barra per cada ocupació. Ple, assignada;
 * ratllat, encara demanada. El que ocupa tota la instal·lació surt a totes les línies.
 */
function envelat_occupancy_year(): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria l'any.
	$year  = isset( $_GET['year'] ) && preg_match( '/^\d{4}$/', (string) $_GET['year'] ) ? (int) $_GET['year'] : (int) current_datetime()->format( 'Y' );
	$start = strtotime( "$year-01-01 00:00 UTC" );
	$total = strtotime( ( $year + 1 ) . '-01-01 00:00 UTC' ) - $start;
	$at    = static fn( string $when ) => max( 0, min( 100, ( strtotime( "$when UTC" ) - $start ) * 100 / $total ) );
	$uses  = envelat_occupancy( "$year-01-01", "$year-12-31" );
	// Les demanades: propostes vives amb sala que encara no s'han acceptat.
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		$range = envelat_dossier_range( $id );
		if ( ! $range || envelat_dossier_assigned( $id ) || in_array( envelat_dossier_get( $id, 'phase' ), envelat_dead_phases(), true ) || $range[0] > "$year-12-31 23:59" || $range[1] < "$year-01-01" ) {
			continue;
		}
		foreach ( envelat_dossier_get( $id, 'spaces' ) as $space ) {
			$uses[] = array( 'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), 'space' => (int) $space, 'from' => $range[0], 'to' => $range[1], 'dossier' => $id, 'event' => 0, 'asked' => true );
		}
	}
	$url   = static fn( int $y ) => admin_url( "admin.php?page=envelat-occupancy&view=year&year=$y" );
	$rooms = array_column( get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) ), 'name', 'term_id' );
	$whole = envelat_whole_rooms();
	if ( in_array( 0, array_column( $uses, 'space' ), true ) ) {
		$rooms = array( 0 => __( 'No room set', 'envelat-gestio' ) ) + $rooms;
	}
	echo '<style>.envelat-year{max-width:1200px;background:#fff;border:1px solid #c3c4c7;padding:12px}.envelat-year .row{display:grid;grid-template-columns:minmax(8em,14em) 1fr;gap:10px;align-items:center;border-top:1px solid #dcdcde;min-height:34px}.envelat-year .line{position:relative;height:22px;background:repeating-linear-gradient(90deg,transparent 0,transparent calc(8.333% - 1px),#c3c4c7 calc(8.333% - 1px),#c3c4c7 8.333%)}.envelat-year .line i{position:absolute;top:0;bottom:0;width:3px;background:#d63638;opacity:.45}.envelat-year .line a{position:absolute;top:0;bottom:0;min-width:5px;background:' . esc_attr( envelat_brand()['color'] ) . ';outline:1px solid #fff}.envelat-year .line a.community{background:#1f6f8b}.envelat-year .line a.asked{background:repeating-linear-gradient(45deg,#50575e 0,#50575e 2px,#dcdcde 2px,#dcdcde 5px)}.envelat-year .months{display:grid;grid-template-columns:repeat(12,1fr);font-size:12px}</style>';
	echo '<div class="wrap"><h1>' . esc_html__( 'Room occupancy', 'envelat-gestio' ) . ' · ' . (int) $year . '</h1>';
	echo '<p><a class="button" href="' . esc_url( $url( $year - 1 ) ) . '">&lsaquo; ' . (int) ( $year - 1 ) . '</a> <a class="button" href="' . esc_url( $url( $year + 1 ) ) . '">' . (int) ( $year + 1 ) . ' &rsaquo;</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=envelat-occupancy' ) ) . '">' . esc_html__( 'Month by month', 'envelat-gestio' ) . '</a></p>';
	echo '<div class="envelat-year"><div class="row"><span></span><div class="months" aria-hidden="true">';
	for ( $m = 1; $m <= 12; $m++ ) {
		echo '<span>' . esc_html( wp_date( 'M', gmmktime( 12, 0, 0, $m, 1, $year ) ) ) . '</span>';
	}
	echo '</div></div>';
	$marks = '';
	foreach ( envelat_observances( "$year-01-01", "$year-12-31" ) as $day ) {
		$marks .= '<i style="left:' . esc_attr( number_format( $at( $day['date'] . ' 00:00' ), 2, '.', '' ) ) . '%" title="' . esc_attr( $day['name'] . ' · ' . envelat_date( 'j M', $day['date'] . ' 12:00' ) ) . '"></i>';
	}
	foreach ( $rooms as $room => $name ) {
		echo '<div class="row"><strong>' . esc_html( $name ) . '</strong><div class="line">' . $marks;
		foreach ( $uses as $use ) {
			if ( $use['space'] !== (int) $room && ! ( $room && in_array( $use['space'], $whole, true ) ) ) {
				continue;
			}
			$left  = $at( $use['from'] );
			$label = $use['title'] . ' · ' . envelat_date( 'j M', $use['from'] ) . ( substr( $use['from'], 0, 10 ) === substr( $use['to'], 0, 10 ) ? '' : ' – ' . envelat_date( 'j M', $use['to'] ) );
			$link  = $use['link'] ?? (string) get_edit_post_link( $use['dossier'] ?: $use['event'] );
			$origin = $use['origin'] ?? ( $use['dossier'] ? envelat_origin( $use['dossier'] ) : 'own' );
			echo '<a class="' . esc_attr( ( empty( $use['asked'] ) ? '' : 'asked ' ) . $origin ) . '" style="left:' . esc_attr( number_format( $left, 2, '.', '' ) ) . '%;width:' . esc_attr( number_format( $at( $use['to'] ) - $left, 2, '.', '' ) ) . '%" href="' . esc_url( $link ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '"></a>';
		}
		echo '</div></div>';
	}
	echo '</div><p>' . esc_html__( 'Solid: booked. Striped: asked for, not accepted yet. Blue: organisations, groups and residents. Each bar opens its file.', 'envelat-gestio' ) . '</p></div>';
}
