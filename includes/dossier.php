<?php
/**
 * L'expedient de cada acte: de la proposta a la decisió, amb dates, sales i tasques.
 */

defined( 'ABSPATH' ) || exit;

// Un web pot limitar la gestió a un permís propi definint-ho abans (mu-plugin).
defined( 'ENVELAT_DOSSIER_CAP' ) || define( 'ENVELAT_DOSSIER_CAP', 'edit_others_posts' );

/** @return array<string,string> fase => nom. */
function envelat_phases(): array {
	return array(
		'proposta'  => __( 'Proposal', 'envelat-gestio' ),
		'valoracio' => __( 'Under discussion', 'envelat-gestio' ),
		'assemblea' => __( 'For the general assembly', 'envelat-gestio' ),
		'acceptat'  => __( 'Accepted', 'envelat-gestio' ),
		'produccio' => __( 'Production', 'envelat-gestio' ),
		'difusio'   => __( 'Promotion', 'envelat-gestio' ),
		'dia_d'     => __( 'Event day', 'envelat-gestio' ),
		'balanc'    => __( 'Evaluation', 'envelat-gestio' ),
		'tancat'    => __( 'Closed', 'envelat-gestio' ),
		'ajornat'   => __( 'Postponed or rescheduled', 'envelat-gestio' ),
		'rebutjat'  => __( 'Rejected', 'envelat-gestio' ),
		'cancellat' => __( 'Cancelled', 'envelat-gestio' ),
	);
}

/** Fases en què l'acte ja s'ha dit que sí. */
function envelat_approved_phases(): array {
	return array( 'acceptat', 'produccio', 'difusio', 'dia_d', 'balanc', 'tancat' );
}

/** Fases que ja no ocupen res ni demanen res. */
function envelat_dead_phases(): array {
	return array( 'rebutjat', 'cancellat', 'ajornat' );
}

function envelat_register_dossiers(): void {
	$cap = ENVELAT_DOSSIER_CAP;
	register_post_type(
		'envelat_dossier',
		array(
			'labels'          => array(
				'name'          => __( 'Proposals', 'envelat-gestio' ),
				'singular_name' => __( 'Proposal', 'envelat-gestio' ),
				'add_new_item'  => __( 'New proposal', 'envelat-gestio' ),
				'edit_item'     => __( 'Proposal', 'envelat-gestio' ),
				'all_items'     => __( 'Proposals', 'envelat-gestio' ),
				'not_found'     => __( 'No proposals yet.', 'envelat-gestio' ),
			),
			// Privat: no té pàgina pública, ni cerca, ni REST.
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'envelat-programme',
			'supports'        => array( 'title' ),
			'map_meta_cap'    => false,
			'capabilities'    => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'create_posts' ), $cap ),
		)
	);
}
add_action( 'init', 'envelat_register_dossiers' );

/** Valor d'un camp; les llistes sempre són llistes. */
function envelat_dossier_get( int $id, string $key ): mixed {
	$value = get_post_meta( $id, "envelat_d_$key", true );
	if ( in_array( $key, array( 'spaces', 'tasks', 'budget', 'days', 'team', 'load', 'notice', 'material', 'channels' ), true ) ) {
		return is_array( $value ) ? $value : array();
	}
	if ( 'phase' === $key ) {
		return isset( envelat_phases()[ $value ] ) ? $value : 'proposta';
	}
	return (string) $value;
}

/** Desa només els camps que arriben, nets. En acceptar-se es crea l'esdeveniment de l'agenda. */
function envelat_dossier_save( int $id, array $input ): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_dossier' !== get_post_type( $id ) ) {
		return;
	}
	$set = static function ( string $key, $value ) use ( $id ) {
		if ( '' === $value || array() === $value ) {
			delete_post_meta( $id, "envelat_d_$key" );
		} else {
			update_post_meta( $id, "envelat_d_$key", wp_slash( $value ) );
		}
	};
	if ( isset( $input['phase'] ) && isset( envelat_phases()[ $input['phase'] ] ) ) {
		$set( 'phase', (string) $input['phase'] );
	}
	foreach ( array( 'start', 'end', 'setup_start', 'teardown_end' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$set( $key, envelat_clean_datetime( (string) $input[ $key ] ) );
		}
	}
	if ( isset( $input['hold_until'] ) ) {
		$set( 'hold_until', envelat_clean_date( (string) $input['hold_until'] ) );
	}
	if ( isset( $input['expected'] ) ) {
		$set( 'expected', (string) $input['expected'] > 0 ? (string) (int) $input['expected'] : '' );
	}
	if ( isset( $input['responsible'] ) ) {
		$set( 'responsible', absint( $input['responsible'] ) ? (string) absint( $input['responsible'] ) : '' );
	}
	foreach ( array( 'proposer' => false, 'contact' => true, 'description' => true, 'pros' => true, 'cons' => true, 'reason' => true ) as $key => $long ) {
		if ( isset( $input[ $key ] ) ) {
			$set( $key, $long ? sanitize_textarea_field( (string) $input[ $key ] ) : sanitize_text_field( (string) $input[ $key ] ) );
		}
	}
	if ( isset( $input['spaces'] ) ) {
		$set( 'spaces', array_values( array_filter( array_map( 'absint', (array) $input['spaces'] ), static fn( $term ) => $term && term_exists( $term, 'envelat_space' ) ) ) );
	}
	if ( isset( $input['days'] ) ) {
		$set( 'days', envelat_days_clean( (array) $input['days'] ) );
	}
	if ( isset( $input['team'] ) ) {
		$set( 'team', envelat_team_clean( (array) $input['team'] ) );
	}
	if ( isset( $input['load'] ) ) {
		$set( 'load', envelat_load_clean( (array) $input['load'] ) );
	}
	if ( isset( $input['notice'] ) ) {
		$notice = envelat_notice_clean( (array) $input['notice'] );
		$set( 'notice', envelat_notice_lines( $notice ) ? $notice : array() );
	}
	if ( isset( $input['budget'] ) ) {
		$set( 'budget', envelat_budget_clean( (array) $input['budget'] ) );
	}
	if ( isset( $input['vat'] ) ) {
		$rate = min( 50, max( 0, (int) $input['vat'] ) );
		$set( 'vat', $rate ? (string) $rate : '' );
	}
	if ( isset( $input['deposit'] ) ) {
		$cents = envelat_cents( $input['deposit'] );
		$set( 'deposit', $cents ? (string) $cents : '' );
	}
	if ( isset( $input['tasks'] ) ) {
		$tasks = array();
		foreach ( (array) $input['tasks'] as $task ) {
			$text = sanitize_text_field( $task['text'] ?? '' );
			if ( '' !== $text ) {
				$dept    = (string) ( $task['dept'] ?? '' );
				$time    = envelat_clean_hour( $task['time'] ?? '' );
				$tasks[] = array(
					'text' => $text,
					'user' => absint( $task['user'] ?? 0 ),
					'due'  => envelat_clean_date( $task['due'] ?? '' ),
					'done' => ! empty( $task['done'] ),
				) + ( isset( envelat_departments()[ $dept ] ) ? array( 'dept' => $dept ) : array() )
					+ ( $time ? array( 'time' => $time ) : array() )
					+ ( 'chairs' === ( $task['auto'] ?? '' ) ? array( 'auto' => 'chairs' ) : array() );
			}
		}
		$set( 'tasks', $tasks );
	}
	if ( isset( $input['type'] ) ) {
		$type = absint( $input['type'] );
		$set( 'type', $type && term_exists( $type, 'envelat_type' ) ? (string) $type : '' );
	}
	if ( isset( $input['telegram'] ) ) {
		$set( 'telegram', $input['telegram'] ? '1' : '0' );
	}
	if ( isset( $input['origin'] ) ) {
		$set( 'origin', 'community' === $input['origin'] ? 'community' : '' );
	}
	if ( isset( $input['org_email'] ) ) {
		$set( 'org_email', sanitize_email( (string) $input['org_email'] ) );
	}
	if ( isset( $input['org_docs'] ) ) {
		$set( 'org_docs', array_values( array_filter( array_map( 'absint', (array) $input['org_docs'] ) ) ) );
	}
	if ( isset( $input['load'] ) ) {
		envelat_chairs_task( $id );
	}
	envelat_org_apply( $id, $input );
	envelat_promo_save( $id, $input );
}

function envelat_dossier_event( int $id ): int {
	$event = (int) get_post_meta( $id, 'envelat_d_event', true );
	return $event && 'envelat_event' === get_post_type( $event ) && 'trash' !== get_post_status( $event ) ? $event : 0;
}

/** Qui programa: l'entitat amb el seu equip, o entitats, col·lectius i residents pel seu compte. */
function envelat_origins(): array {
	return array(
		'own'       => __( 'Own programme', 'envelat-gestio' ),
		'community' => __( 'Organisations, groups and residents', 'envelat-gestio' ),
	);
}

function envelat_origin( int $id ): string {
	return 'community' === get_post_meta( $id, 'envelat_d_origin', true ) ? 'community' : 'own';
}

/** La sala només queda assignada quan l'acte està acceptat; abans és demanada. */
function envelat_dossier_assigned( int $id ): bool {
	return envelat_dossier_get( $id, 'spaces' ) && in_array( envelat_dossier_get( $id, 'phase' ), envelat_approved_phases(), true );
}

/** @return array{0:string,1:string}|null des del muntatge fins al desmuntatge; sense data, null. */
function envelat_dossier_range( int $id ): ?array {
	$start = envelat_dossier_get( $id, 'start' );
	if ( ! $start ) {
		return null;
	}
	$end   = envelat_dossier_get( $id, 'end' ) ?: substr( $start, 0, 10 ) . ' 23:59';
	$setup = envelat_dossier_get( $id, 'setup_start' );
	$down  = envelat_dossier_get( $id, 'teardown_end' );
	$from = $setup && $setup < $start ? $setup : $start;
	$to   = $down && $down > $end ? $down : max( $end, $start );
	// Els dies escrits a «Dies i equip» també ocupen.
	foreach ( envelat_dossier_get( $id, 'days' ) as $day ) {
		$hours = array_filter( array( $day['setup_from'] ?? '', $day['doors'] ?? '', $day['start'] ?? '' ) );
		$from  = min( $from, $day['date'] . ' ' . ( $hours ? min( $hours ) : '00:00' ) );
		$to    = max( $to, $day['date'] . ' ' . ( ( $day['end'] ?? '' ) ?: '23:59' ) );
	}
	return array( $from, $to );
}

/**
 * Tot el que ocupa sales entre dues dates: expedients amb sala assignada i esdeveniments de l'agenda.
 *
 * @return array<int,array{title:string,space:int,from:string,to:string,dossier:int,event:int}>
 */
function envelat_occupancy( string $from, string $to ): array {
	$out    = array();
	$linked = array();
	$title  = static fn( int $id ) => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		$event = envelat_dossier_event( $id );
		if ( $event ) {
			$linked[ $event ] = true;
		}
		$range = envelat_dossier_range( $id );
		if ( ! $range || ! envelat_dossier_assigned( $id ) || $range[0] > "$to 23:59" || $range[1] < "$from 00:00" ) {
			continue;
		}
		foreach ( envelat_dossier_get( $id, 'spaces' ) as $space ) {
			$out[] = array( 'title' => $title( $id ), 'space' => (int) $space, 'from' => $range[0], 'to' => $range[1], 'dossier' => $id, 'event' => $event );
		}
	}
	// Els que venen d'un expedient ja hi són.
	foreach ( envelat_events( array( 'from' => $from, 'to' => $to, 'limit' => 500 ) ) as $item ) {
		if ( isset( $linked[ $item['id'] ] ) || 'cancelled' === envelat_status_of( $item['id'] ) ) {
			continue;
		}
		foreach ( (array) ( get_the_terms( $item['id'], 'envelat_space' ) ?: array() ) as $space ) {
			$out[] = array( 'title' => $title( $item['id'] ), 'space' => (int) $space->term_id, 'from' => $item['start'], 'to' => $item['end'], 'dossier' => 0, 'event' => (int) $item['id'] );
		}
	}
	// Un web amb calendari propi hi afegeix el seu; space 0 és «sense sala apuntada».
	return (array) apply_filters( 'envelat_occupancy', $out, $from, $to );
}

/** Les «sales» que són tota la instal·lació: ocupar-ne una les ocupa totes. */
function envelat_whole_rooms(): array {
	return array_map( 'intval', (array) get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false, 'fields' => 'ids', 'meta_key' => 'envelat_whole', 'meta_value' => '1' ) ) );
}

/** El que es trepitja amb aquest expedient, tant si la sala la té demanada com assignada. */
function envelat_dossier_clashes( int $id ): array {
	$range  = envelat_dossier_range( $id );
	$spaces = envelat_dossier_get( $id, 'spaces' );
	if ( ! $range || ! $spaces || in_array( envelat_dossier_get( $id, 'phase' ), envelat_dead_phases(), true ) ) {
		return array();
	}
	$own   = envelat_dossier_event( $id );
	$whole = envelat_whole_rooms();
	$all   = (bool) array_intersect( $spaces, $whole );
	return array_values(
		array_filter(
			envelat_occupancy( substr( $range[0], 0, 10 ), substr( $range[1], 0, 10 ) ),
			// Acabar a l'hora que l'altre comença no és trepitjar-se.
			static fn( $use ) => $use['dossier'] !== $id && ( ! $own || $use['event'] !== $own ) && ( $all || in_array( $use['space'], $whole, true ) || in_array( $use['space'], $spaces, true ) ) && $use['from'] < $range[1] && $use['to'] > $range[0]
		)
	);
}

/** @return string[] el que cal resoldre, en ordre d'urgència. */
function envelat_dossier_missing( int $id ): array {
	$phase = envelat_dossier_get( $id, 'phase' );
	if ( 'ajornat' === $phase ) {
		return array( __( 'Postponed: it needs a new date', 'envelat-gestio' ) );
	}
	// Si es diu que no, ha de quedar escrit per què.
	if ( 'rebutjat' === $phase && ! envelat_dossier_get( $id, 'reason' ) ) {
		return array( __( 'Rejected without a written reason', 'envelat-gestio' ) );
	}
	if ( in_array( $phase, array( 'tancat', 'rebutjat', 'cancellat' ), true ) ) {
		return array();
	}
	// El que el formulari del web ha marcat per revisar, mentre no s'hagi decidit.
	$out      = in_array( $phase, envelat_approved_phases(), true ) ? array() : array_values( array_filter( (array) get_post_meta( $id, 'envelat_d_flags', true ) ) );
	$today    = current_datetime()->format( 'Y-m-d' );
	$approved = in_array( $phase, envelat_approved_phases(), true );
	$start    = envelat_dossier_get( $id, 'start' );
	$day      = substr( $start, 0, 10 );
	$spaces   = envelat_dossier_get( $id, 'spaces' );
	foreach ( envelat_dossier_clashes( $id ) as $clash ) {
		$space = get_term( $clash['space'], 'envelat_space' );
		/* translators: 1: sala, 2: l'altre acte. */
		$out[] = sprintf( __( '%1$s is also taken by "%2$s"', 'envelat-gestio' ), $space instanceof WP_Term ? $space->name : '', $clash['title'] );
	}
	$hold = envelat_dossier_get( $id, 'hold_until' );
	if ( $hold && ! $approved && $hold <= current_datetime()->modify( '+3 days' )->format( 'Y-m-d' ) ) {
		/* translators: %s: data. */
		$out[] = sprintf( $hold < $today ? __( 'The provisional booking expired on %s', 'envelat-gestio' ) : __( 'The provisional booking expires on %s', 'envelat-gestio' ), envelat_date( get_option( 'date_format' ), "$hold 12:00" ) );
	}
	if ( ! $start ) {
		$out[] = __( 'No date', 'envelat-gestio' );
	} elseif ( ! $approved ) {
		$out[] = $day < $today ? __( 'The date has passed without a decision', 'envelat-gestio' ) : __( 'Waiting for a decision', 'envelat-gestio' );
	}
	$out  = array_merge( $out, envelat_material_clashes( $id ), envelat_promo_missing( $id ) );
	$late = count( array_filter( envelat_dossier_get( $id, 'tasks' ), static fn( $task ) => ! $task['done'] && $task['due'] && $task['due'] < $today ) );
	if ( $late ) {
		/* translators: %d: nombre de tasques. */
		$out[] = sprintf( _n( '%d task overdue', '%d tasks overdue', $late, 'envelat-gestio' ), $late );
	}
	if ( $approved && ! $spaces ) {
		$out[] = __( 'No room assigned', 'envelat-gestio' );
	}
	$expected = (int) envelat_dossier_get( $id, 'expected' );
	foreach ( $expected ? $spaces : array() as $space ) {
		// La capacitat s'escriu lliure ("120 dret, 80 asseguts"): compta la primera xifra.
		if ( preg_match( '/\d+/', (string) get_term_meta( $space, 'envelat_capacity', true ), $match ) && $expected > (int) $match[0] ) {
			/* translators: 1: previstos, 2: aforament. */
			$out[] = sprintf( __( '%1$d expected for a capacity of %2$d', 'envelat-gestio' ), $expected, (int) $match[0] );
			break;
		}
	}
	if ( $approved ) {
		$signoff = envelat_day_state( $id )['signoff'];
		$range   = envelat_dossier_range( $id );
		if ( $signoff && ! $signoff['ok'] ) {
			/* translators: %s: què falta. */
			$out[] = sprintf( __( 'Closing, something missing: %s', 'envelat-gestio' ), $signoff['text'] );
		} elseif ( ! $signoff && 'tancat' !== envelat_dossier_get( $id, 'phase' ) && $range && $range[1] < current_datetime()->format( 'Y-m-d H:i' ) ) {
			$out[] = __( 'Closing not confirmed', 'envelat-gestio' );
		}
	}
	if ( $approved && ! envelat_dossier_get( $id, 'responsible' ) ) {
		$out[] = __( 'Nobody responsible', 'envelat-gestio' );
	}
	return $out;
}
