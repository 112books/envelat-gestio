<?php
/**
 * Els dies d'un esdeveniment, amb les hores, i l'equip per responsabilitats.
 */

defined( 'ABSPATH' ) || exit;

/** @return array<string,string> clau => responsabilitat. Les fixes i, a sota, les que hi afegeix l'entitat. */
function envelat_roles(): array {
	$roles = array(
		'venue'     => __( 'In charge of the venue', 'envelat-gestio' ),
		'event'     => __( 'In charge of the event (organisation)', 'envelat-gestio' ),
		'organiser' => __( 'Organiser', 'envelat-gestio' ),
		'setup'     => __( 'Setting up', 'envelat-gestio' ),
		'doors'     => __( 'Opening the doors', 'envelat-gestio' ),
		'closing'   => __( 'Closing', 'envelat-gestio' ),
		'room'      => __( 'Room manager', 'envelat-gestio' ),
		'access'    => __( 'Access control', 'envelat-gestio' ),
		'sound'     => __( 'Sound', 'envelat-gestio' ),
		'lights'    => __( 'Lighting', 'envelat-gestio' ),
		'promotion' => __( 'Promotion', 'envelat-gestio' ),
		'cleaning'  => __( 'Cleaning', 'envelat-gestio' ),
	);
	foreach ( preg_split( '/\R/', (string) envelat_setting( 'day_roles' ) ) as $line ) {
		$line = trim( $line );
		if ( '' !== $line ) {
			$roles[ 'x' . substr( md5( $line ), 0, 8 ) ] = $line;
		}
	}
	return $roles;
}

function envelat_clean_hour( $value ): string {
	return is_string( $value ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '';
}

/** @return array<int,array<string,string>> files netes, per data. */
function envelat_days_clean( array $rows ): array {
	$out = array();
	foreach ( array_slice( $rows, 0, 31 ) as $row ) {
		$date = envelat_clean_date( $row['date'] ?? '' );
		if ( ! $date ) {
			continue;
		}
		$day = array( 'date' => $date );
		foreach ( array( 'setup_from', 'setup_to', 'doors', 'start', 'end' ) as $key ) {
			$day[ $key ] = envelat_clean_hour( $row[ $key ] ?? '' );
		}
		$out[ $date ] = $day;
	}
	ksort( $out );
	return array_values( $out );
}

/** Els dies escrits a l'expedient o, si no n'hi ha, els que surten de les seves dates. */
function envelat_days( int $id ): array {
	$saved = envelat_dossier_get( $id, 'days' );
	if ( $saved ) {
		return $saved;
	}
	$start = envelat_dossier_get( $id, 'start' );
	if ( ! $start ) {
		return array();
	}
	$end   = envelat_dossier_get( $id, 'end' ) ?: $start;
	$setup = envelat_dossier_get( $id, 'setup_start' );
	$rows  = array();
	for ( $date = new DateTimeImmutable( substr( $start, 0, 10 ) ); $date->format( 'Y-m-d' ) <= substr( $end, 0, 10 ) && count( $rows ) < 31; $date = $date->modify( '+1 day' ) ) {
		$day    = $date->format( 'Y-m-d' );
		$first  = substr( $start, 0, 10 ) === $day;
		$last   = substr( $end, 0, 10 ) === $day && envelat_dossier_get( $id, 'end' );
		$rows[] = array(
			'date'       => $day,
			'setup_from' => $first && $setup && substr( $setup, 0, 10 ) === $day ? substr( $setup, 11, 5 ) : '',
			'setup_to'   => '',
			'doors'      => '',
			'start'      => substr( $start, 11, 5 ),
			'end'        => $last ? substr( $end, 11, 5 ) : '',
		);
	}
	return $rows;
}

/** @return array<int,array{role:string,who:string,name:string,phone:string}> */
function envelat_team_clean( array $rows ): array {
	$out = array();
	foreach ( array_slice( $rows, 0, 60 ) as $row ) {
		$role = (string) ( $row['role'] ?? '' );
		$who  = preg_match( '/^[up]:\d+$/', (string) ( $row['who'] ?? '' ) ) ? $row['who'] : '';
		$name = sanitize_text_field( $row['name'] ?? '' );
		if ( isset( envelat_roles()[ $role ] ) && ( $who || '' !== $name ) ) {
			$out[] = array(
				'role'  => $role,
				'who'   => $who,
				'name'  => $who ? '' : $name,
				'phone' => $who ? '' : envelat_phone_format( sanitize_text_field( $row['phone'] ?? '' ) ),
			);
		}
	}
	return $out;
}

/** Nom, telèfon i usuari d'una tria «u:5» (usuari) o «p:12» (persona). */
function envelat_who( string $who ): array {
	$id = (int) substr( $who, 2 );
	if ( str_starts_with( $who, 'u:' ) ) {
		$user = get_userdata( $id );
		if ( ! $user ) {
			return array();
		}
		$get  = static fn( $key ) => (string) get_user_meta( $id, $key, true );
		$nick = $get( 'nickname' );
		return array(
			'name'     => $user->display_name . ( $nick && $nick !== $user->user_login && $nick !== $user->display_name ? " «{$nick}»" : '' ),
			'phone'    => $get( 'envelat_phone' ),
			'user'     => $id,
			'whatsapp' => $get( 'envelat_whatsapp' ),
			'telegram' => $get( 'envelat_telegram' ),
			'photo'    => $get( 'envelat_photo' ),
		);
	}
	$person = envelat_person( $id );
	return $person ? array( 'name' => html_entity_decode( $person['name'], ENT_QUOTES, 'UTF-8' ), 'phone' => $person['phone'], 'user' => 0 ) : array();
}

/**
 * L'equip d'un esdeveniment, amb les dades de cadascú. Si no s'hi ha posat ningú, la persona
 * responsable i l'organització surten de l'expedient.
 *
 * @return array<int,array{role:string,label:string,name:string,phone:string,user:int}>
 */
function envelat_team( int $id ): array {
	$rows  = envelat_dossier_get( $id, 'team' );
	$have  = array_column( $rows, 'role' );
	$chief = (int) envelat_dossier_get( $id, 'responsible' );
	if ( $chief && ! in_array( 'event', $have, true ) ) {
		$rows[] = array( 'role' => 'event', 'who' => "u:$chief", 'name' => '', 'phone' => '' );
	}
	$contact = envelat_dossier_get( $id, 'contact' );
	if ( ( $contact || envelat_dossier_get( $id, 'proposer' ) ) && ! in_array( 'organiser', $have, true ) ) {
		preg_match( '/\+?\d(?:[ .]?\d){8,13}/', $contact, $phone );
		$rows[] = array( 'role' => 'organiser', 'who' => '', 'name' => envelat_dossier_get( $id, 'proposer' ) ?: trim( strtok( $contact, ",\n" ) ), 'phone' => $phone[0] ?? '' );
	}
	$roles = envelat_roles();
	$order = array_flip( array_keys( $roles ) );
	$out   = array();
	foreach ( $rows as $row ) {
		$data = $row['who'] ? envelat_who( $row['who'] ) : array( 'name' => $row['name'], 'phone' => $row['phone'], 'user' => 0 );
		if ( $data && isset( $roles[ $row['role'] ] ) ) {
			$out[] = array( 'role' => $row['role'], 'label' => $roles[ $row['role'] ] ) + $data;
		}
	}
	usort( $out, static fn( $a, $b ) => $order[ $a['role'] ] <=> $order[ $b['role'] ] );
	return $out;
}

/** Porta l'esdeveniment: en pot marcar qualsevol pas i tasca. */
function envelat_day_is_chief( int $id, int $user ): bool {
	if ( envelat_day_is_boss( $user ) || (int) envelat_dossier_get( $id, 'responsible' ) === $user ) {
		return true;
	}
	foreach ( envelat_team( $id ) as $member ) {
		if ( 'event' === $member['role'] && $member['user'] === $user ) {
			return true;
		}
	}
	return false;
}

/** Quines responsabilitats hi ha darrere de cada pas de l'horari. */
function envelat_step_roles(): array {
	return array(
		'setup' => array( 'setup' ),
		'doors' => array( 'doors' ),
		'start' => array( 'event', 'organiser' ),
		'end'   => array( 'closing' ),
	);
}

/** El «tot correcte» el dona qui tanca; si no hi ha ningú posat, qui respon de l'acte. */
function envelat_day_can_signoff( int $id, int $user ): bool {
	if ( envelat_day_is_boss( $user ) ) {
		return true;
	}
	$closing = array_filter( envelat_team( $id ), static fn( $m ) => 'closing' === $m['role'] );
	return $closing ? in_array( $user, array_column( $closing, 'user' ), true ) : envelat_day_is_chief( $id, $user );
}

function envelat_day_can_step( int $id, int $user, string $kind ): bool {
	if ( envelat_day_is_chief( $id, $user ) ) {
		return true;
	}
	foreach ( envelat_team( $id ) as $member ) {
		if ( $member['user'] === $user && in_array( $member['role'], envelat_step_roles()[ $kind ] ?? array(), true ) ) {
			return true;
		}
	}
	return false;
}

/** @return array<int,array{kind:string,key:string,label:string,time:string,status:string}> status: done, late, next o todo. */
function envelat_day_steps( int $id, array $day ): array {
	$done   = envelat_day_state( $id )['done'];
	$now    = current_datetime()->format( 'Y-m-d H:i' );
	$labels = array(
		'setup' => __( 'Setting up', 'envelat-gestio' ),
		'doors' => __( 'Doors open', 'envelat-gestio' ),
		'start' => __( 'Start', 'envelat-gestio' ),
		'end'   => __( 'End and closing', 'envelat-gestio' ),
	);
	$out    = array();
	$next   = false;
	foreach ( array( 'setup' => array( 'setup_from', 'setup_to' ), 'doors' => array( 'doors' ), 'start' => array( 'start' ), 'end' => array( 'end' ) ) as $kind => $keys ) {
		$times = array_values( array_filter( array_map( static fn( $key ) => $day[ $key ] ?? '', $keys ) ) );
		if ( ! $times ) {
			continue;
		}
		$key    = "{$day['date']}-$kind";
		$status = isset( $done[ $key ] ) ? 'done' : ( "{$day['date']} " . end( $times ) < $now ? 'late' : 'todo' );
		// «Toca ara» només té sentit el mateix dia.
		if ( 'todo' === $status && ! $next && current_datetime()->format( 'Y-m-d' ) === $day['date'] ) {
			$status = 'next';
			$next   = true;
		}
		$out[] = array( 'kind' => $kind, 'key' => $key, 'label' => $labels[ $kind ], 'time' => implode( ' – ', $times ), 'status' => $status );
	}
	return $out;
}

/** La caixa de dies i equip a l'expedient. */
function envelat_team_box( WP_Post $post ): void {
	$id    = $post->ID;
	$days  = envelat_dossier_get( $id, 'days' ) ?: ( 'auto-draft' === $post->post_status ? array() : envelat_days( $id ) );
	$cell  = static function ( string $label, string $name, string $value, string $type ) {
		printf( '<label style="display:inline-block;margin:0 .8em .5em 0">%s<br><input type="%s" name="%s" value="%s"></label>', esc_html( $label ), esc_attr( $type ), esc_attr( $name ), esc_attr( $value ) );
	};
	echo '<h3>' . esc_html__( 'Days and times', 'envelat-gestio' ) . '</h3><input type="hidden" name="envelat_d[days][0][date]" value="">';
	$rows = array_merge( $days, array( array(), array() ) );
	foreach ( $rows as $i => $day ) {
		$n = $i + 1;
		/* translators: %d: número de dia. */
		echo '<fieldset style="border-bottom:1px solid #dcdcde;margin-bottom:.5em"><legend><strong>' . esc_html( sprintf( __( 'Day %d', 'envelat-gestio' ), $n ) ) . '</strong></legend>';
		$cell( __( 'Date', 'envelat-gestio' ), "envelat_d[days][$n][date]", $day['date'] ?? '', 'date' );
		foreach ( array( 'setup_from' => __( 'Setting up from', 'envelat-gestio' ), 'setup_to' => __( 'Setting up to', 'envelat-gestio' ), 'doors' => __( 'Doors open', 'envelat-gestio' ), 'start' => __( 'Start', 'envelat-gestio' ), 'end' => __( 'End', 'envelat-gestio' ) ) as $key => $label ) {
			$cell( $label, "envelat_d[days][$n][$key]", $day[ $key ] ?? '', 'time' );
		}
		echo '</fieldset>';
	}
	$people = array( '' => '— ' . __( 'write it by hand', 'envelat-gestio' ) );
	foreach ( envelat_dossier_users() as $user => $name ) {
		$people[ "u:$user" ] = $name;
	}
	foreach ( get_posts( array( 'post_type' => 'envelat_person', 'post_status' => 'private', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $person ) {
		$people[ "p:{$person->ID}" ] = html_entity_decode( $person->post_title, ENT_QUOTES, 'UTF-8' );
	}
	$roles = array( '' => '—' ) + envelat_roles();
	echo '<h3>' . esc_html__( 'Team: who does what', 'envelat-gestio' ) . '</h3><p>' . esc_html__( 'Each one appears on the event day screen with buttons to call or write. Choose a person or write name and phone. More roles can be added in the settings.', 'envelat-gestio' ) . '</p><input type="hidden" name="envelat_d[team][0][role]" value="">';
	$team = array_merge( envelat_dossier_get( $id, 'team' ), array_fill( 0, 4, array( 'role' => '', 'who' => '', 'name' => '', 'phone' => '' ) ) );
	foreach ( $team as $i => $row ) {
		$n = $i + 1;
		/* translators: %d: número de fila. */
		echo '<fieldset><legend class="screen-reader-text">' . esc_html( sprintf( __( 'Team member %d', 'envelat-gestio' ), $n ) ) . '</legend>';
		envelat_dossier_select( "envelat_d[team][$n][role]", $roles, $row['role'], __( 'Role', 'envelat-gestio' ) );
		envelat_dossier_select( "envelat_d[team][$n][who]", $people, $row['who'], __( 'Person', 'envelat-gestio' ) );
		$cell( __( 'Name', 'envelat-gestio' ), "envelat_d[team][$n][name]", $row['name'], 'text' );
		$cell( __( 'Phone', 'envelat-gestio' ), "envelat_d[team][$n][phone]", $row['phone'], 'tel' );
		echo '</fieldset>';
	}
}

function envelat_team_boxes(): void {
	add_meta_box( 'envelat-team', __( 'Days and team', 'envelat-gestio' ), 'envelat_team_box', 'envelat_dossier', 'normal', 'default' );
}
add_action( 'add_meta_boxes', 'envelat_team_boxes' );
