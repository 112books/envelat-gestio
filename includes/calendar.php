<?php
/**
 * El calendari de programació: totes les propostes vives d'un mes, amb les que es trepitgen i els dies
 * assenyalats. Serveix per triar data abans de dir que sí.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<int,array{title:string,spaces:int[],from:string,to:string,state:string,link:string}> */
function envelat_calendar_items( string $first, string $last ): array {
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		$range = envelat_dossier_range( $id );
		if ( ! $range || in_array( envelat_dossier_get( $id, 'phase' ), envelat_dead_phases(), true ) || $range[0] > "$last 23:59" || $range[1] < "$first 00:00" ) {
			continue;
		}
		$out[] = array(
			'title'  => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
			'spaces' => array_map( 'intval', envelat_dossier_get( $id, 'spaces' ) ),
			'from'   => $range[0],
			'to'     => $range[1],
			'state'  => envelat_dossier_assigned( $id ) ? 'booked' : 'asked',
			'phase'  => envelat_phases()[ envelat_dossier_get( $id, 'phase' ) ],
			'origin' => envelat_origin( $id ),
			'link'   => (string) get_edit_post_link( $id, 'raw' ),
		);
	}
	// El que ocupa sales sense venir d'una proposta (agenda o calendari del web).
	$seen = array();
	foreach ( envelat_occupancy( $first, $last ) as $use ) {
		if ( $use['dossier'] ) {
			continue;
		}
		$key = $use['title'] . $use['from'];
		if ( ! isset( $seen[ $key ] ) ) {
			$seen[ $key ] = count( $out );
			$out[]        = array( 'title' => $use['title'], 'spaces' => array(), 'from' => $use['from'], 'to' => $use['to'], 'state' => 'other', 'origin' => $use['origin'] ?? 'own', 'phase' => '', 'link' => $use['link'] ?? (string) get_edit_post_link( $use['event'], 'raw' ) );
		}
		if ( $use['space'] ) {
			$out[ $seen[ $key ] ]['spaces'][] = $use['space'];
		}
	}
	$whole = envelat_whole_rooms();
	foreach ( $out as $i => $item ) {
		$out[ $i ]['clash'] = false;
		foreach ( $out as $j => $other ) {
			$same = array_intersect( $item['spaces'], $other['spaces'] )
				|| ( $item['spaces'] && $other['spaces'] && ( array_intersect( $item['spaces'], $whole ) || array_intersect( $other['spaces'], $whole ) ) );
			if ( $i !== $j && $same && $item['from'] < $other['to'] && $item['to'] > $other['from'] ) {
				$out[ $i ]['clash'] = true;
			}
		}
	}
	usort( $out, static fn( $a, $b ) => strcmp( $a['from'], $b['from'] ) );
	return $out;
}

function envelat_calendar_page(): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria el mes que es mostra.
	$month = isset( $_GET['month'] ) && preg_match( '/^\d{4}-\d{2}$/', (string) $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : current_datetime()->format( 'Y-m' );
	$first = new DateTimeImmutable( "$month-01", new DateTimeZone( 'UTC' ) );
	$last  = $first->format( 'Y-m-t' );
	$items = envelat_calendar_items( "$month-01", $last );
	$marks = array();
	foreach ( envelat_observances( "$month-01", $last ) as $day ) {
		$marks[ $day['date'] ][] = $day['name'];
	}
	$rooms = array_column( get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) ), 'name', 'term_id' );
	$url   = static fn( DateTimeImmutable $m ) => admin_url( 'admin.php?page=envelat-calendar&month=' . $m->format( 'Y-m' ) );
	$brand = envelat_brand()['color'];
	echo '<style>.envelat-cal{width:100%;table-layout:fixed;border-collapse:collapse;background:#fff}.envelat-cal th,.envelat-cal td{border:1px solid #c3c4c7;padding:4px;vertical-align:top;overflow-wrap:anywhere}.envelat-cal td{height:96px}.envelat-cal td.holiday{background:#fcf0f1}.envelat-cal .num{font-weight:700}.envelat-cal .name{display:block;color:#8a2424;font-size:12px}.envelat-cal a{display:block;margin-top:4px;padding:3px 5px;font-size:12px;line-height:1.3;text-decoration:none;color:#14120f;border-left:5px solid ' . esc_attr( $brand ) . ';background:#f0f0f1}.envelat-cal a.asked{border:1px dashed #50575e;border-left-width:5px;background:#fff}.envelat-cal a.community{border-left-color:#1f6f8b;background:#e3f1f5}.envelat-cal a.asked.community{border-color:#1f6f8b;background:#fff}.envelat-cal a.other:not(.community){border-left-color:#8c8f94}.envelat-cal a .clash{display:block;color:#b32d2e;font-weight:700}@media(max-width:782px){.envelat-cal thead{display:none}.envelat-cal,.envelat-cal tbody,.envelat-cal tr,.envelat-cal td{display:block;height:auto}.envelat-cal td.empty{display:none}}</style>';
	echo '<div class="wrap"><h1>' . esc_html__( 'Programme calendar', 'envelat-gestio' ) . ' · ' . esc_html( wp_date( 'F Y', $first->getTimestamp() + 43200 ) ) . '</h1>';
	echo '<p><a class="button" href="' . esc_url( $url( $first->modify( '-1 month' ) ) ) . '">&lsaquo; ' . esc_html__( 'Previous month', 'envelat-gestio' ) . '</a> <a class="button" href="' . esc_url( $url( $first->modify( '+1 month' ) ) ) . '">' . esc_html__( 'Next month', 'envelat-gestio' ) . ' &rsaquo;</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=envelat-occupancy&view=year&year=' . $first->format( 'Y' ) ) ) . '">' . esc_html__( 'Rooms, whole year', 'envelat-gestio' ) . '</a></p>';
	$week = (int) get_option( 'start_of_week', 1 );
	echo '<table class="envelat-cal"><thead><tr>';
	for ( $i = 0; $i < 7; $i++ ) {
		// El 4 de gener de 1970 va ser diumenge.
		echo '<th scope="col">' . esc_html( wp_date( 'D', gmmktime( 12, 0, 0, 1, 4 + $week + $i, 1970 ) ) ) . '</th>';
	}
	echo '</tr></thead><tbody><tr>';
	$blank = ( (int) $first->format( 'w' ) - $week + 7 ) % 7;
	echo str_repeat( '<td class="empty"></td>', $blank );
	$cell = $blank;
	for ( $d = 1; $d <= (int) $first->format( 't' ); $d++, $cell++ ) {
		if ( $cell && 0 === $cell % 7 ) {
			echo '</tr><tr>';
		}
		$date = sprintf( '%s-%02d', $month, $d );
		echo '<td class="day' . ( isset( $marks[ $date ] ) ? ' holiday' : '' ) . '"><span class="num">' . (int) $d . '</span>';
		foreach ( $marks[ $date ] ?? array() as $name ) {
			echo '<span class="name">' . esc_html( $name ) . '</span>';
		}
		foreach ( $items as $item ) {
			if ( substr( $item['from'], 0, 10 ) > $date || substr( $item['to'], 0, 10 ) < $date ) {
				continue;
			}
			$where = implode( ', ', array_intersect_key( $rooms, array_flip( $item['spaces'] ) ) );
			echo '<a class="' . esc_attr( $item['state'] . ( 'community' === $item['origin'] ? ' community' : '' ) ) . '" href="' . esc_url( $item['link'] ) . '">' . esc_html( substr( $item['from'], 0, 10 ) === $date ? substr( $item['from'], 11, 5 ) . ' ' : '' ) . esc_html( $item['title'] ) . ( $where ? '<br><em>' . esc_html( $where ) . '</em>' : '' ) . ( 'asked' === $item['state'] ? '<br>' . esc_html( $item['phase'] ) : '' ) . ( $item['clash'] ? '<span class="clash">' . esc_html__( 'Overlaps', 'envelat-gestio' ) . '</span>' : '' ) . '</a>';
		}
		echo '</td>';
	}
	echo str_repeat( '<td class="empty"></td>', ( 7 - $cell % 7 ) % 7 ) . '</tr></tbody></table>';
	echo '<p><span style="display:inline-block;width:1em;height:1em;vertical-align:-2px;background:' . esc_attr( $brand ) . '"></span> ' . esc_html( envelat_origins()['own'] ) . ' &nbsp; <span style="display:inline-block;width:1em;height:1em;vertical-align:-2px;background:#1f6f8b"></span> ' . esc_html( envelat_origins()['community'] ) . '</p>';
	echo '<p>' . esc_html__( 'Solid line: accepted. Dashed: not decided yet. Shaded days: holidays and marked days, set in the settings.', 'envelat-gestio' ) . '</p></div>';
}

function envelat_calendar_menu(): void {
	add_submenu_page( ENVELAT_MENU, __( 'Programme calendar', 'envelat-gestio' ), __( 'Calendar', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-calendar', 'envelat_calendar_page' );
}
add_action( 'admin_menu', 'envelat_calendar_menu' );
