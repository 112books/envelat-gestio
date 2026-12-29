<?php
/**
 * Càrrega i descàrrega de cada acte i avisos d'accés al web: una targeta al lateral que es pot amagar.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,string> avisos que es repeteixen. */
function envelat_notice_fixed(): array {
	return array(
		'nocar'  => __( 'There is no access by car.', 'envelat-gestio' ),
		'closed' => __( 'The venue is closed to the public.', 'envelat-gestio' ),
		'id'     => __( 'You need to identify yourself or show accreditation to get in.', 'envelat-gestio' ),
	);
}

function envelat_load_clean( array $input ): array {
	$out = array(
		'zone'    => sanitize_text_field( (string) ( $input['zone'] ?? '' ) ),
		'permits' => sanitize_textarea_field( (string) ( $input['permits'] ?? '' ) ),
	);
	$chairs        = min( 100000, max( 0, (int) ( $input['chairs'] ?? 0 ) ) );
	$out['chairs'] = $chairs ? (string) $chairs : '';
	$out['chairs_who']  = sanitize_text_field( (string) ( $input['chairs_who'] ?? '' ) );
	$user               = absint( $input['chairs_user'] ?? 0 );
	$out['chairs_user'] = $user && get_userdata( $user ) ? (string) $user : '';
	foreach ( array( 'in_from', 'in_to', 'out_from', 'out_to' ) as $key ) {
		$out[ $key ] = envelat_clean_datetime( (string) ( $input[ $key ] ?? '' ) );
	}
	return array_filter( $out );
}

function envelat_notice_clean( array $input ): array {
	return array_filter(
		array(
			'fixed' => array_values( array_intersect( array_keys( envelat_notice_fixed() ), array_map( 'sanitize_key', (array) ( $input['fixed'] ?? array() ) ) ) ),
			'text'  => mb_substr( sanitize_textarea_field( (string) ( $input['text'] ?? '' ) ), 0, 300 ),
			'days'  => (string) max( 0, min( 30, (int) ( $input['days'] ?? 1 ) ) ),
			'name'  => empty( $input['name'] ) ? '' : '1',
			'from'  => envelat_clean_date( (string) ( $input['from'] ?? '' ) ),
			'to'    => envelat_clean_date( (string) ( $input['to'] ?? '' ) ),
		),
		static fn( $value ) => '' !== $value && array() !== $value
	);
}

/** @return string[] les frases d'un avís. */
function envelat_notice_lines( array $notice ): array {
	$lines = array_values( array_intersect_key( envelat_notice_fixed(), array_flip( $notice['fixed'] ?? array() ) ) );
	if ( ! empty( $notice['text'] ) ) {
		$lines[] = $notice['text'];
	}
	return $lines;
}

/** @return array<string,string> data => avís del temps, d'avui i els dos dies següents, si s'ha demanat. */
function envelat_notice_weather(): array {
	if ( ! envelat_setting( 'notice_weather' ) ) {
		return array();
	}
	$places = envelat_setting( 'weather' ) ? envelat_weather_places() : array();
	$place  = reset( $places );
	$days   = (array) apply_filters( 'envelat_notice_forecast', $place ? envelat_forecast( $place[1], $place[2] ) : array() );
	$today  = current_datetime()->format( 'Y-m-d' );
	$last   = current_datetime()->modify( '+2 days' )->format( 'Y-m-d' );
	$out    = array();
	foreach ( $days as $date => $day ) {
		$alerts = $date >= $today && $date <= $last ? envelat_weather_alerts( $day ) : array();
		if ( $alerts ) {
			$out[ $date ] = html_entity_decode( wp_strip_all_tags( envelat_alert_html( $alerts, envelat_date( 'l j', "$date 12:00" ) ) ), ENT_QUOTES, 'UTF-8' );
		}
	}
	return $out;
}

/** Els avisos d'ara i dels pròxims 60 dies, per data. */
function envelat_notices(): array {
	$today = current_datetime()->format( 'Y-m-d' );
	$limit = current_datetime()->modify( '+60 days' )->format( 'Y-m-d' );
	$out   = array();
	$add   = static function ( string $from, string $to, string $name, array $lines ) use ( &$out, $today, $limit ) {
		if ( $lines && $from && $to >= $today && $from <= $limit ) {
			$out[] = compact( 'from', 'to', 'name', 'lines' );
		}
	};
	$general = (array) envelat_setting( 'notice_general' );
	$add( (string) ( $general['from'] ?? '' ), (string) ( $general['to'] ?? $general['from'] ?? '' ), '', envelat_notice_lines( $general ) );
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => 'envelat_d_notice' ) ) as $id ) {
		$notice = envelat_dossier_get( $id, 'notice' );
		$range  = envelat_dossier_range( $id );
		if ( ! $range || ! in_array( envelat_dossier_get( $id, 'phase' ), envelat_approved_phases(), true ) ) {
			continue;
		}
		$from = ( new DateTimeImmutable( substr( $range[0], 0, 10 ) ) )->modify( '-' . (int) ( $notice['days'] ?? 1 ) . ' days' )->format( 'Y-m-d' );
		$add( $from, substr( $range[1], 0, 10 ), empty( $notice['name'] ) ? '' : html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), envelat_notice_lines( $notice ) );
	}
	foreach ( envelat_notice_weather() as $date => $line ) {
		// Des del dia abans, per poder-s'hi preparar.
		$add( ( new DateTimeImmutable( $date ) )->modify( '-1 day' )->format( 'Y-m-d' ), $date, '', array( $line ) );
	}
	usort( $out, static fn( $a, $b ) => strcmp( $a['from'], $b['from'] ) );
	return $out;
}

/**
 * La targeta. Els que encara no toquen hi van amagats i el guió els ensenya el dia que comencen:
 * així una pàgina desada a la memòria cau continua dient la veritat.
 */
function envelat_notice_print(): void {
	if ( ! envelat_setting( 'notice_on' ) ) {
		return;
	}
	$notices = envelat_notices();
	if ( ! $notices ) {
		return;
	}
	$today = current_datetime()->format( 'Y-m-d' );
	$brand = envelat_brand();
	$items = '';
	foreach ( $notices as $notice ) {
		$items .= '<p data-from="' . esc_attr( $notice['from'] ) . '" data-to="' . esc_attr( $notice['to'] ) . '"' . ( $notice['from'] > $today ? ' hidden' : '' ) . '>' . ( $notice['name'] ? '<strong>' . esc_html( $notice['name'] ) . ':</strong> ' : '' ) . esc_html( implode( ' ', $notice['lines'] ) ) . '</p>';
	}
	// Text petit: cal 4,5 de contrast. Si el blanc no hi arriba, negre (un dels dos sempre hi arriba); el color de l'entitat no es toca.
	$on   = 1.05 / ( envelat_luminance( $brand['color'] ) + 0.05 ) >= 4.5 ? '#ffffff' : '#000000';
	$live = (bool) array_filter( $notices, static fn( $notice ) => $notice['from'] <= $today );
	echo '<aside class="envelat-notice" role="region" aria-label="' . esc_attr__( 'Access notice', 'envelat-gestio' ) . '" style="--notice:' . esc_attr( $brand['color'] ) . ';--on-notice:' . esc_attr( $on ) . '"' . ( $live ? '' : ' hidden' ) . '><div class="card">' . $items . '<button type="button" class="hide">' . esc_html__( 'Hide', 'envelat-gestio' ) . '</button></div><button type="button" class="tab" aria-expanded="true">' . esc_html__( 'Access notice', 'envelat-gestio' ) . '</button></aside>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $items ja va escapat.
	wp_enqueue_style( 'envelat-notice', plugins_url( 'assets/notice.css', ENVELAT_GESTIO_FILE ), array(), (string) filemtime( ENVELAT_GESTIO_DIR . 'assets/notice.css' ) );
	wp_enqueue_script( 'envelat-notice', plugins_url( 'assets/notice.js', ENVELAT_GESTIO_FILE ), array(), (string) filemtime( ENVELAT_GESTIO_DIR . 'assets/notice.js' ), true );
}
add_action( 'wp_footer', 'envelat_notice_print', 2 );

/** Els camps dins l'expedient. */
function envelat_load_box( WP_Post $post ): void {
	$load   = envelat_dossier_get( $post->ID, 'load' );
	$notice = envelat_dossier_get( $post->ID, 'notice' );
	echo '<input type="hidden" name="envelat_d[load][zone]" value="">';
	printf( '<p><label>%s<br><input type="text" class="large-text" name="envelat_d[load][zone]" value="%s"></label></p><p>', esc_html__( 'Loading and unloading zone', 'envelat-gestio' ), esc_attr( $load['zone'] ?? '' ) );
	foreach ( array( 'in_from' => __( 'Loading from', 'envelat-gestio' ), 'in_to' => __( 'Loading to', 'envelat-gestio' ), 'out_from' => __( 'Unloading from', 'envelat-gestio' ), 'out_to' => __( 'Unloading to', 'envelat-gestio' ) ) as $key => $label ) {
		printf( '<label style="display:inline-block;margin:0 1em .8em 0">%s<br><input type="datetime-local" name="envelat_d[load][%s]" value="%s"></label>', esc_html( $label ), esc_attr( $key ), esc_attr( str_replace( ' ', 'T', $load[ $key ] ?? '' ) ) );
	}
	printf( '</p><p><label>%s<br><textarea class="large-text" rows="2" name="envelat_d[load][permits]">%s</textarea></label></p>', esc_html__( 'Permits and instructions', 'envelat-gestio' ), esc_textarea( $load['permits'] ?? '' ) );

	printf( '<h3>%s</h3><p><label style="margin-right:1em">%s <input type="number" min="0" class="small-text" name="envelat_d[load][chairs]" value="%s"></label><label>%s <input type="text" class="regular-text" name="envelat_d[load][chairs_who]" value="%s"></label></p>', esc_html__( 'Chairs', 'envelat-gestio' ), esc_html__( 'How many chairs are needed', 'envelat-gestio' ), esc_attr( $load['chairs'] ?? '' ), esc_html__( 'Who sets them out and puts them away', 'envelat-gestio' ), esc_attr( $load['chairs_who'] ?? '' ) );

	$people = array( '' => __( 'Nobody yet', 'envelat-gestio' ) );
	foreach ( get_users( array( 'capability__in' => array( 'envelat_day', ENVELAT_DOSSIER_CAP ), 'number' => 200 ) ) as $user ) {
		$people[ $user->ID ] = $user->display_name;
	}
	echo '<p>';
	envelat_dossier_select( 'envelat_d[load][chairs_user]', $people, $load['chairs_user'] ?? '', __( 'Task for', 'envelat-gestio' ) );
	echo '</p><p class="description">' . esc_html__( 'With a number of chairs, a task is created for that person, to be ticked on the event day screen.', 'envelat-gestio' ) . '</p>';

	echo '<h3>' . esc_html__( 'Access notice on the website', 'envelat-gestio' ) . '</h3><p>' . esc_html__( 'Shown to everyone from a few days before until the event ends, only once it is accepted.', 'envelat-gestio' ) . '</p>';
	if ( ! envelat_setting( 'notice_on' ) ) {
		echo '<p><strong>' . esc_html__( 'Website notices are switched off. Switch them on in the Envelat settings.', 'envelat-gestio' ) . '</strong></p>';
	}
	envelat_notice_fields( 'envelat_d[notice]', $notice );
	printf( '<p><label>%s <input type="number" class="small-text" min="0" max="30" name="envelat_d[notice][days]" value="%d"></label></p><p><label><input type="checkbox" name="envelat_d[notice][name]" value="1"%s> %s</label></p>', esc_html__( 'Days before', 'envelat-gestio' ), (int) ( $notice['days'] ?? 1 ), checked( ! empty( $notice['name'] ), true, false ), esc_html__( 'Show the name of the event', 'envelat-gestio' ) );
}

/** Frases fetes i text propi, per a l'expedient i per a l'avís general. */
function envelat_notice_fields( string $base, array $notice ): void {
	foreach ( envelat_notice_fixed() as $key => $text ) {
		printf( '<p><label><input type="checkbox" name="%s[fixed][]" value="%s"%s> %s</label></p>', esc_attr( $base ), esc_attr( $key ), checked( in_array( $key, $notice['fixed'] ?? array(), true ), true, false ), esc_html( $text ) );
	}
	printf( '<p><label>%s<br><textarea class="large-text" rows="2" maxlength="300" name="%s[text]">%s</textarea></label></p>', esc_html__( 'Your own message', 'envelat-gestio' ), esc_attr( $base ), esc_textarea( $notice['text'] ?? '' ) );
}

function envelat_load_boxes(): void {
	add_meta_box( 'envelat-load', __( 'Loading, unloading and access', 'envelat-gestio' ), 'envelat_load_box', 'envelat_dossier', 'normal', 'default' );
}
add_action( 'add_meta_boxes', 'envelat_load_boxes' );

/** Posar cadires és feina d'algú: una tasca que segueix el nombre i el responsable. */
function envelat_chairs_task( int $id ): void {
	$load  = envelat_dossier_get( $id, 'load' );
	$tasks = envelat_dossier_get( $id, 'tasks' );
	$key   = false;
	foreach ( $tasks as $i => $task ) {
		if ( 'chairs' === ( $task['auto'] ?? '' ) ) {
			$key = $i;
		}
	}
	if ( empty( $load['chairs'] ) ) {
		if ( false === $key ) {
			return;
		}
		unset( $tasks[ $key ] );
	} else {
		$task = array(
			/* translators: %s: nombre de cadires. */
			'text' => sprintf( __( 'Set out and put away %s chairs', 'envelat-gestio' ), $load['chairs'] ),
			'user' => (int) ( $load['chairs_user'] ?? 0 ),
			'due'  => substr( (string) envelat_dossier_get( $id, 'start' ), 0, 10 ),
			'done' => false !== $key && $tasks[ $key ]['done'],
			'auto' => 'chairs',
		);
		if ( false === $key ) {
			$tasks[] = $task;
		} else {
			$tasks[ $key ] = $task;
		}
	}
	if ( $tasks ) {
		update_post_meta( $id, 'envelat_d_tasks', wp_slash( array_values( $tasks ) ) );
	} else {
		delete_post_meta( $id, 'envelat_d_tasks' );
	}
}

/** El bloc a la pantalla del dia; '' si no hi ha res escrit. */
function envelat_load_screen( int $id ): string {
	$load = envelat_dossier_get( $id, 'load' );
	if ( ! $load ) {
		return '';
	}
	$span = static function ( string $from, string $to ): string {
		return implode( ' – ', array_map( static fn( $when ) => envelat_date( 'j M, H:i', $when ), array_filter( array( $from, $to ) ) ) );
	};
	$rows = '';
	foreach ( array(
		__( 'Zone', 'envelat-gestio' )      => $load['zone'] ?? '',
		__( 'Loading', 'envelat-gestio' )   => $span( $load['in_from'] ?? '', $load['in_to'] ?? '' ),
		__( 'Unloading', 'envelat-gestio' ) => $span( $load['out_from'] ?? '', $load['out_to'] ?? '' ),
		__( 'Permits and instructions', 'envelat-gestio' ) => $load['permits'] ?? '',
		__( 'Chairs', 'envelat-gestio' )    => implode( ' · ', array_filter( array( $load['chairs'] ?? '', $load['chairs_who'] ?? '' ) ) ),
	) as $label => $value ) {
		$rows .= $value ? '<dt><strong>' . esc_html( $label ) . '</strong></dt><dd>' . nl2br( esc_html( $value ) ) . '</dd>' : '';
	}
	return $rows ? '<h2>' . esc_html__( 'Loading and room setup', 'envelat-gestio' ) . '</h2><dl class="load">' . $rows . '</dl>' : '';
}
