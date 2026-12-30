<?php
/**
 * El dia de l'acte, al telèfon: rol d'encarregat de sala, comptadors, incidències i telèfons.
 */

defined( 'ABSPATH' ) || exit;

/** Què es compta. */
function envelat_day_counters(): array {
	return array(
		'attendees' => __( 'Attendees', 'envelat-gestio' ),
		'tickets'   => __( 'Tickets sold', 'envelat-gestio' ),
		'guests'    => __( 'Guests', 'envelat-gestio' ),
	);
}

/** El rol només pot llegir i fer servir la pantalla del dia. */
function envelat_day_role(): void {
	if ( ! get_role( 'envelat_room' ) ) {
		add_role( 'envelat_room', __( 'Room manager', 'envelat-gestio' ), array( 'read' => true, 'envelat_day' => true ) );
	}
}
add_action( 'init', 'envelat_day_role' );

/** @return array<string,string> el públic que predomina. */
function envelat_publics(): array {
	return array(
		'children' => __( 'Children', 'envelat-gestio' ),
		'youth'    => __( 'Young people', 'envelat-gestio' ),
		'mixed'    => __( 'Mixed', 'envelat-gestio' ),
		'senior'   => __( 'Older people', 'envelat-gestio' ),
	);
}

function envelat_day_is_boss( int $user ): bool {
	return user_can( $user, ENVELAT_DOSSIER_CAP );
}

/** Li toca si en és responsable o hi té una tasca, i l'acte ja està acceptat i no tancat. */
function envelat_day_can( int $id, int $user ): bool {
	if ( 'envelat_dossier' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
		return false;
	}
	if ( envelat_day_is_boss( $user ) ) {
		return true;
	}
	if ( ! user_can( $user, 'envelat_day' ) || ! in_array( envelat_dossier_get( $id, 'phase' ), array_diff( envelat_approved_phases(), array( 'tancat' ) ), true ) ) {
		return false;
	}
	return (int) envelat_dossier_get( $id, 'responsible' ) === $user
		|| in_array( $user, array_map( 'intval', array_column( envelat_dossier_get( $id, 'tasks' ), 'user' ) ), true )
		|| in_array( $user, array_column( envelat_team( $id ), 'user' ), true )
		|| array_filter( envelat_dossier_get( $id, 'tasks' ), static fn( $task ) => envelat_is_task_head( $task, $user ) );
}

/** @return int[] els actes d'ahir fins d'aquí a un mes, per data. */
function envelat_day_list( int $user ): array {
	$first = current_datetime()->modify( '-1 day' )->format( 'Y-m-d 00:00' );
	$last  = current_datetime()->modify( '+30 days' )->format( 'Y-m-d 23:59' );
	$found = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		$range = envelat_dossier_range( $id );
		if ( $range && $range[1] >= $first && $range[0] <= $last && in_array( envelat_dossier_get( $id, 'phase' ), array_diff( envelat_approved_phases(), array( 'tancat' ) ), true ) && envelat_day_can( $id, $user ) ) {
			$found[ $id ] = $range[0];
		}
	}
	asort( $found );
	return array_keys( $found );
}

/**
 * Desa el que arriba del telèfon. Cada toc té un identificador i només compta una vegada,
 * encara que es torni a enviar.
 *
 * @return string[] identificadors ja desats, per treure'ls de la cua del telèfon.
 */
function envelat_day_apply( int $id, array $ops ): array {
	$user = get_current_user_id();
	if ( ! envelat_day_can( $id, $user ) ) {
		return array();
	}
	$done   = array();
	$report = array();
	foreach ( array_slice( $ops, 0, 200 ) as $op ) {
		$key = is_array( $op ) && is_string( $op['id'] ?? null ) && preg_match( '/^[A-Za-z0-9-]{8,40}$/', $op['id'] ) ? $op['id'] : '';
		if ( ! $key ) {
			continue;
		}
		$done[] = $key;
		$clean  = array();
		switch ( $op['type'] ?? '' ) {
			case 'count':
				$delta = (int) ( $op['delta'] ?? 0 );
				if ( isset( envelat_day_counters()[ $op['what'] ?? '' ] ) && $delta && abs( $delta ) <= 1000 ) {
					$clean = array( 'what' => $op['what'], 'delta' => $delta );
				}
				break;
			case 'check':
				$item = mb_substr( sanitize_text_field( (string) ( $op['item'] ?? '' ) ), 0, 200 );
				if ( '' !== $item ) {
					$clean = array( 'item' => $item, 'on' => ! empty( $op['on'] ) );
				}
				break;
			case 'incident':
				$text = mb_substr( sanitize_textarea_field( (string) ( $op['text'] ?? '' ) ), 0, 2000 );
				if ( '' !== $text ) {
					$time  = (string) ( $op['time'] ?? '' );
					$clean = array(
						'kind' => sanitize_text_field( (string) ( $op['kind'] ?? '' ) ),
						'text' => $text,
						'fix'  => mb_substr( sanitize_textarea_field( (string) ( $op['fix'] ?? '' ) ), 0, 2000 ),
						'time' => preg_match( '/^\d{2}:\d{2}$/', $time ) ? $time : current_datetime()->format( 'H:i' ),
						'day'  => current_datetime()->format( 'Y-m-d' ),
					);
				}
				break;
			case 'task':
				$tasks = envelat_dossier_get( $id, 'tasks' );
				$i     = (int) ( $op['index'] ?? -1 );
				// Si mentrestant s'han reordenat les tasques, no en marquem una altra.
				if ( isset( $tasks[ $i ] ) && ( (int) ( $tasks[ $i ]['user'] ?? 0 ) === $user || envelat_day_is_chief( $id, $user ) || envelat_is_task_head( $tasks[ $i ], $user ) ) && ( ! isset( $op['text'] ) || sanitize_text_field( (string) $op['text'] ) === $tasks[ $i ]['text'] ) && ! metadata_exists( 'post', $id, "envelat_d_op_$key" ) ) {
					$tasks[ $i ]['done'] = ! empty( $op['on'] );
					update_post_meta( $id, 'envelat_d_tasks', wp_slash( $tasks ) );
					$clean = array( 'index' => $i, 'on' => ! empty( $op['on'] ) );
				}
				break;
			case 'step':
				$step = (string) ( $op['step'] ?? '' );
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}-(setup|doors|start|end)$/', $step, $m ) && envelat_day_can_step( $id, $user, $m[1] ) ) {
					$clean = array( 'step' => $step, 'on' => ! empty( $op['on'] ), 'time' => envelat_clean_hour( $op['time'] ?? '' ) ?: current_datetime()->format( 'H:i' ) );
				}
				break;
			case 'arrive':
				$clean = array( 'on' => ! empty( $op['on'] ), 'time' => envelat_clean_hour( $op['time'] ?? '' ) ?: current_datetime()->format( 'H:i' ), 'day' => current_datetime()->format( 'Y-m-d' ) );
				break;
			case 'signoff':
				$ok   = ! empty( $op['ok'] );
				$text = mb_substr( sanitize_textarea_field( (string) ( $op['text'] ?? '' ) ), 0, 2000 );
				if ( envelat_day_can_signoff( $id, $user ) && ( $ok || '' !== $text ) ) {
					$clean = array( 'ok' => $ok, 'text' => $ok ? '' : $text, 'time' => current_datetime()->format( 'd/m H:i' ) );
				}
				break;
			case 'public':
				if ( isset( envelat_publics()[ (string) ( $op['value'] ?? '' ) ] ) ) {
					$clean = array( 'value' => $op['value'] );
				}
				break;
			case 'note':
				// Buida val: és com s'esborra.
				$clean = array( 'text' => mb_substr( sanitize_textarea_field( (string) ( $op['text'] ?? '' ) ), 0, 2000 ) );
				break;
		}
		if ( $clean ) {
			// Una fila per toc: dues persones comptant alhora no es trepitgen.
			if ( add_post_meta( $id, "envelat_d_op_$key", wp_slash( array( 'type' => $op['type'], 'user' => $user ) + $clean ), true ) ) {
				$report[] = envelat_telegram_line( $id, array( 'type' => $op['type'] ) + $clean, $user );
			}
		}
	}
	envelat_telegram_report( $id, array_values( array_filter( $report ) ) );
	return $done;
}

/** @return array{count:array<string,int>,checked:string[],incidents:array[]} */
function envelat_day_state( int $id ): array {
	$count     = array_fill_keys( array_keys( envelat_day_counters() ), 0 );
	$checks    = array();
	$incidents = array();
	$steps     = array();
	$public    = '';
	$note      = '';
	$signoff   = null;
	$arrived   = array();
	foreach ( get_post_meta( $id ) as $key => $values ) {
		if ( ! str_starts_with( (string) $key, 'envelat_d_op_' ) ) {
			continue;
		}
		$op = maybe_unserialize( $values[0] );
		if ( 'count' === $op['type'] && isset( $count[ $op['what'] ] ) ) {
			$count[ $op['what'] ] += $op['delta'];
		} elseif ( 'check' === $op['type'] ) {
			$checks[ $op['item'] ] = $op['on'];
		} elseif ( 'incident' === $op['type'] ) {
			$incidents[] = $op;
		} elseif ( 'step' === $op['type'] ) {
			$steps[ $op['step'] ] = $op['on'] ? $op['time'] : '';
		} elseif ( 'public' === $op['type'] ) {
			$public = $op['value'];
		} elseif ( 'arrive' === $op['type'] ) {
			// Només compta per avui: cada dia de l'acte es torna a arribar.
			if ( current_datetime()->format( 'Y-m-d' ) === $op['day'] ) {
				$arrived[ $op['user'] ] = $op['on'] ? $op['time'] : '';
			}
		} elseif ( 'signoff' === $op['type'] ) {
			$signoff = $op;
		} elseif ( 'note' === $op['type'] ) {
			$note = $op['text'];
		}
	}
	return array(
		'count'     => array_map( static fn( $n ) => max( 0, $n ), $count ),
		'checked'   => array_keys( array_filter( $checks ) ),
		'incidents' => $incidents,
		'done'      => array_filter( $steps ),
		'public'    => $public,
		'note'      => $note,
		'signoff'   => $signoff,
		'arrived'   => array_filter( $arrived ),
	);
}

/** @return array<int,array{0:string,1:string}> de línies «Nom | telèfon»; les que no tenen número es descarten. */
function envelat_phone_lines( string $text ): array {
	$out = array();
	foreach ( preg_split( '/\R/', $text ) as $line ) {
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		if ( 2 === count( $parts ) && preg_match( '/\d{3}/', $parts[1] ) ) {
			$out[] = $parts;
		}
	}
	return $out;
}

/** Una línia per element; buit, els de sèrie. */
function envelat_day_lines( string $setting, string $default ): array {
	$text = trim( (string) envelat_setting( $setting ) ) ?: $default;
	return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', $text ) ) ) );
}

function envelat_day_default_checklist(): string {
	return __( "Opening: doors and emergency exits clear\nOpening: lights and power\nOpening: first aid kit in place\nClosing: room empty and tidy\nClosing: cleaning and waste\nClosing: lights off and windows closed\nClosing: doors, alarm and keys\nClosing: sound and light material collected\nClosing: lost property noted", 'envelat-gestio' );
}

function envelat_day_default_kinds(): string {
	return __( "Sound\nLights or power\nWater\nAccess and doors\nCleaning\nPublic\nSuppliers\nOther", 'envelat-gestio' );
}

/** Per als enllaços de trucar: amb prefix i sense espais. */
function envelat_tel( string $number ): string {
	return preg_replace( '/(?!^\+)\D/', '', envelat_phone_format( $number ) );
}

/** Trucar i, als mòbils, WhatsApp i Telegram. L'entitat pot amagar el que no faci servir. */
function envelat_call_buttons( string $number, string $name, string $whatsapp = '', string $telegram = '' ): string {
	$tel = envelat_tel( $number );
	$out = '';
	if ( strlen( $tel ) >= 3 ) {
		/* translators: %s: persona. */
		$out = '<a class="call" href="tel:' . esc_attr( $tel ) . '" aria-label="' . esc_attr( sprintf( __( 'Call %s', 'envelat-gestio' ), $name ) ) . '">' . esc_html__( 'Call', 'envelat-gestio' ) . '</a>';
	}
	// A l'estat espanyol se sap quins són fixos: no tenen WhatsApp ni Telegram.
	$mobile = static function ( string $n ): string {
		return str_starts_with( $n, '+' ) && ! preg_match( '/^\+34[89]/', $n ) ? substr( $n, 1 ) : '';
	};
	// Telegram davant: és el que fa servir el seguiment. WhatsApp, com a segona opció.
	$tg = $telegram ?: ( $mobile( $tel ) ? '+' . $mobile( $tel ) : '' );
	if ( $tg && ! envelat_setting( 'day_no_telegram' ) ) {
		/* translators: %s: persona. */
		$out .= ' <a class="call alt" href="https://t.me/' . esc_attr( $tg ) . '" rel="noopener" aria-label="' . esc_attr( sprintf( __( 'Telegram to %s', 'envelat-gestio' ), $name ) ) . '">Telegram</a>';
	}
	$wa     = $mobile( envelat_tel( $whatsapp ?: $number ) );
	if ( $wa && ! envelat_setting( 'day_no_whatsapp' ) ) {
		/* translators: %s: persona. */
		$out .= ' <a class="call alt" href="https://wa.me/' . esc_attr( $wa ) . '" rel="noopener" aria-label="' . esc_attr( sprintf( __( 'WhatsApp to %s', 'envelat-gestio' ), $name ) ) . '">WhatsApp</a>';
	}
	return trim( $out );
}

/** El text lliure del contacte, amb els telèfons i els correus clicables. */
function envelat_contact_links( string $text ): string {
	return (string) preg_replace_callback(
		'/([\w.+-]+@[\w-]+(?:\.[\w-]+)+)|(\+?\d(?:[ .]?\d){8,13})/',
		static fn( $m ) => $m[1] ? '<a href="mailto:' . $m[1] . '">' . $m[1] . '</a>' : '<a href="tel:' . envelat_tel( $m[2] ) . '">' . $m[2] . '</a>',
		nl2br( esc_html( $text ) )
	);
}

function envelat_day_url( int $id = 0 ): string {
	return add_query_arg( array( 'envelat_day' => 1 ) + ( $id ? array( 'act' => $id ) : array() ), home_url( '/' ) );
}

/** La graella de persones amb els botons. */
function envelat_day_contacts( int $id ): string {
	$rows = array();
	foreach ( envelat_team( $id ) as $member ) {
		$rows[] = array( $member['label'], $member['name'], $member['phone'], $member );
	}
	$seen = array_column( envelat_team( $id ), 'user' );
	foreach ( envelat_dossier_get( $id, 'tasks' ) as $task ) {
		$user = $task['user'] && ! in_array( $task['user'], $seen, true ) ? get_userdata( $task['user'] ) : null;
		if ( $user ) {
			$seen[] = $task['user'];
			$me     = envelat_who( "u:{$user->ID}" );
			$rows[] = array( __( 'Has tasks', 'envelat-gestio' ), $me['name'], $me['phone'], $me );
		}
	}
	foreach ( envelat_dossier_providers( $id ) as $provider ) {
		$data   = envelat_person( $provider );
		$rows[] = array( __( 'Provider', 'envelat-gestio' ), html_entity_decode( $data['name'], ENT_QUOTES, 'UTF-8' ), $data['phone'], array() );
	}
	if ( ! $rows ) {
		return '<p>' . esc_html__( 'Nobody assigned yet.', 'envelat-gestio' ) . '</p>';
	}
	$out = '<ul class="plain contacts">';
	foreach ( $rows as list( $role, $name, $phone, $who ) ) {
		$buttons = envelat_call_buttons( $phone, $name, $who['whatsapp'] ?? '', $who['telegram'] ?? '' );
		$out    .= '<li id="c-' . esc_attr( sanitize_title( "$role $name" ) ) . '">' . envelat_avatar( $who['photo'] ?? '', $name ) . '<span class="role">' . esc_html( $role ) . '</span><strong>' . esc_html( $name ) . '</strong><span class="buttons">' . ( $buttons ?: '<em>' . esc_html__( 'No phone', 'envelat-gestio' ) . '</em>' ) . '</span></li>';
	}
	return $out . '</ul>';
}

/** L'horari de cada dia, amb el que està fet i qui en respon. */
function envelat_day_timeline( int $id ): string {
	$days = envelat_days( $id );
	$team = envelat_team( $id );
	$user = get_current_user_id();
	$done = envelat_day_state( $id )['done'];
	$out  = '';
	foreach ( $days as $i => $day ) {
		$steps = envelat_day_steps( $id, $day );
		if ( ! $steps ) {
			continue;
		}
		$count = count( array_filter( $steps, static fn( $s ) => 'done' === $s['status'] ) );
		/* translators: 1: número de dia, 2: data. */
		$out .= '<section class="day"><h2>' . esc_html( sprintf( __( 'Day %1$d · %2$s', 'envelat-gestio' ), $i + 1, envelat_date( 'l j/n', "{$day['date']} 12:00" ) ) ) . '</h2>';
		$out .= '<div class="progress" role="img" aria-label="' . esc_attr( sprintf( /* translators: 1: passos fets, 2: total. */ __( '%1$d of %2$d steps done', 'envelat-gestio' ), $count, count( $steps ) ) ) . '">';
		foreach ( $steps as $step ) {
			$out .= '<i class="' . esc_attr( $step['status'] ) . '" data-bar="' . esc_attr( $step['key'] ) . '"></i>';
		}
		$out .= '</div><ol class="envelat-timeline">';
		foreach ( $steps as $step ) {
			$who = '';
			foreach ( $team as $member ) {
				if ( in_array( $member['role'], envelat_step_roles()[ $step['kind'] ], true ) ) {
					$who .= '<a href="#c-' . esc_attr( sanitize_title( "{$member['label']} {$member['name']}" ) ) . '" data-go="contacts"><span>' . esc_html( $member['label'] ) . '</span> ' . esc_html( $member['name'] ) . '</a>';
				}
			}
			$can  = envelat_day_can_step( $id, $user, $step['kind'] );
			$out .= '<li class="' . esc_attr( $step['status'] ) . '"><div class="when"><strong>' . esc_html( $step['label'] ) . '</strong> <time>' . esc_html( $step['time'] ) . '</time></div>';
			$out .= '<div class="who-step">' . ( $who ?: '<em>' . esc_html__( 'Nobody assigned yet.', 'envelat-gestio' ) . '</em>' ) . '</div>';
			$out .= '<button type="button" class="done" data-step="' . esc_attr( $step['key'] ) . '" aria-pressed="' . ( 'done' === $step['status'] ? 'true' : 'false' ) . '"' . ( $can ? '' : ' disabled' ) . '>' . esc_html__( 'Done', 'envelat-gestio' ) . ( isset( $done[ $step['key'] ] ) ? ' <small>' . esc_html( $done[ $step['key'] ] ) . '</small>' : '' ) . '</button>';
			$out .= 'end' === $step['kind'] ? '<a class="protocol" href="#closing">' . esc_html__( 'Closing protocol', 'envelat-gestio' ) . '</a>' : '';
			$out .= '</li>';
		}
		$out .= '</ol></section>';
	}
	return $out ?: '<p>' . esc_html__( 'No times written for this event yet.', 'envelat-gestio' ) . '</p>';
}

/** El bloc d'un acte: dues pestanyes. Sense JavaScript es veuen les dues. */
function envelat_day_event( int $id ): string {
	$state = envelat_day_state( $id );
	$user  = get_current_user_id();
	$chief = envelat_day_is_chief( $id, $user );
	$rooms = array();
	foreach ( envelat_dossier_get( $id, 'spaces' ) as $space ) {
		$term = get_term( $space, 'envelat_space' );
		if ( $term instanceof WP_Term ) {
			$rooms[] = $term->name;
		}
	}
	$out  = '<p><a href="' . esc_url( envelat_day_url() ) . '">&lsaquo; ' . esc_html__( 'All my events', 'envelat-gestio' ) . '</a></p><h1>' . esc_html( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) . '</h1>';
	$out .= $rooms ? '<p class="rooms">' . esc_html( implode( ', ', $rooms ) ) . '</p>' : '';
	$here = isset( $state['arrived'][ $user ] );
	$out .= '<p><button type="button" class="btn" data-arrive aria-pressed="' . ( $here ? 'true' : 'false' ) . '">' . esc_html__( 'I’m here!', 'envelat-gestio' ) . '</button></p>';
	$names = array();
	foreach ( $state['arrived'] as $who => $time ) {
		$data    = get_userdata( (int) $who );
		$names[] = ( $data ? $data->display_name : '' ) . " $time";
	}
	$out .= '<p data-arrived>' . ( $names ? esc_html( __( 'Already here:', 'envelat-gestio' ) . ' ' . implode( ', ', $names ) ) : '' ) . '</p>';
	$out .= '<div class="tabs"><button type="button" data-tab="day" aria-pressed="true">' . esc_html__( 'The day', 'envelat-gestio' ) . '</button><button type="button" data-tab="contacts" aria-pressed="false">' . esc_html__( 'Contacts', 'envelat-gestio' ) . '</button></div>';

	$out .= '<div class="panel" data-panel="day"><div class="columns"><div>' . envelat_day_timeline( $id );
	$tasks = envelat_dossier_get( $id, 'tasks' );
	$out .= envelat_load_screen( $id );
	if ( $tasks ) {
		$out .= '<h2>' . esc_html__( 'Tasks', 'envelat-gestio' ) . '</h2>';
		foreach ( $tasks as $i => $task ) {
			$who  = $task['user'] ? get_userdata( $task['user'] ) : null;
			$mine = $chief || (int) $task['user'] === $user || envelat_is_task_head( $task, $user );
			$when = trim( ( $task['due'] ? envelat_date( 'j/n', "{$task['due']} 12:00" ) : '' ) . ' ' . ( $task['time'] ?? '' ) );
			$info = implode( ' · ', array_filter( array( $when, envelat_departments()[ $task['dept'] ?? '' ] ?? '', $who ? $who->display_name : '' ) ) );
			$out .= '<label class="ck' . ( $mine ? '' : ' other' ) . '"><input type="checkbox" data-task="' . (int) $i . '" data-text="' . esc_attr( $task['text'] ) . '"' . checked( $task['done'], true, false ) . ( $mine ? '' : ' disabled' ) . '><span>' . esc_html( $task['text'] ) . ( $info ? ' <small>' . esc_html( $info ) . '</small>' : '' ) . '</span></label>';
		}
	}
	$out .= '<h2 id="closing">' . esc_html__( 'Opening and closing', 'envelat-gestio' ) . '</h2>';
	foreach ( envelat_day_lines( 'day_checklist', envelat_day_default_checklist() ) as $item ) {
		$out .= '<label class="ck"><input type="checkbox" data-check="' . esc_attr( $item ) . '"' . checked( in_array( $item, $state['checked'], true ), true, false ) . '><span>' . esc_html( $item ) . '</span></label>';
	}
	$out .= '<label>' . esc_html__( 'State of the room, lost property, material not collected', 'envelat-gestio' ) . '<textarea data-note rows="3">' . esc_textarea( $state['note'] ) . '</textarea></label>';
	$out .= envelat_signoff_block( $id, $state['signoff'], $user );

	$out .= '</div><div><h2>' . esc_html__( 'Counters', 'envelat-gestio' ) . '</h2>';
	foreach ( envelat_day_counters() as $key => $label ) {
		$button = static fn( int $delta, string $text, string $name ) => '<button type="button" data-delta="' . $delta . '" aria-label="' . esc_attr( "$name $label" ) . '">' . $text . '</button>';
		$out   .= '<div class="counter" data-count="' . esc_attr( $key ) . '"><span>' . esc_html( $label ) . '</span>' . $button( -1, '−', __( 'Subtract 1:', 'envelat-gestio' ) ) . '<output>' . (int) $state['count'][ $key ] . '</output>' . $button( 1, '+1', __( 'Add 1:', 'envelat-gestio' ) ) . $button( 5, '+5', __( 'Add 5:', 'envelat-gestio' ) ) . '</div>';
	}
	$out .= '<h3>' . esc_html__( 'Main audience', 'envelat-gestio' ) . '</h3><div class="publics" role="group" aria-label="' . esc_attr__( 'Main audience', 'envelat-gestio' ) . '">';
	foreach ( envelat_publics() as $key => $label ) {
		$out .= '<button type="button" data-public="' . esc_attr( $key ) . '" aria-pressed="' . ( $state['public'] === $key ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
	}
	$out .= '</div><h2 id="incidents">' . esc_html__( 'Incidents', 'envelat-gestio' ) . '</h2>';
	$out .= '<form class="envelat-incident"><label>' . esc_html__( 'Kind', 'envelat-gestio' ) . '<select name="kind">';
	foreach ( envelat_day_lines( 'day_incident_kinds', envelat_day_default_kinds() ) as $kind ) {
		$out .= '<option>' . esc_html( $kind ) . '</option>';
	}
	$out .= '</select></label><label>' . esc_html__( 'What has happened (no names of the people affected)', 'envelat-gestio' ) . '<textarea name="text" rows="3" required></textarea></label><label>' . esc_html__( 'How it was solved', 'envelat-gestio' ) . '<textarea name="fix" rows="2"></textarea></label><button type="submit" class="btn">' . esc_html__( 'Note the incident', 'envelat-gestio' ) . '</button></form><ul class="plain incidents">';
	foreach ( $state['incidents'] as $item ) {
		$out .= '<li><strong>' . esc_html( $item['time'] . ' · ' . $item['kind'] ) . '</strong><br>' . nl2br( esc_html( $item['text'] ) ) . ( $item['fix'] ? '<br><em>' . nl2br( esc_html( $item['fix'] ) ) . '</em>' : '' ) . '</li>';
	}
	$out .= '</ul></div></div><h2>' . esc_html__( 'Emergencies and essential phones', 'envelat-gestio' ) . '</h2>' . envelat_day_phones() . '</div>';

	return $out . '<div class="panel" data-panel="contacts"><h2>' . esc_html__( 'Contacts', 'envelat-gestio' ) . '</h2>' . envelat_day_contacts( $id ) . '</div>';
}

function envelat_signoff_text( ?array $signoff ): string {
	if ( ! $signoff ) {
		return __( 'Closing not confirmed', 'envelat-gestio' );
	}
	$who  = get_userdata( (int) $signoff['user'] );
	$what = $signoff['ok'] ? __( 'All correct', 'envelat-gestio' )
		/* translators: %s: què falta. */
		: sprintf( __( 'Closing, something missing: %s', 'envelat-gestio' ), $signoff['text'] );
	return $what . ' · ' . $signoff['time'] . ( $who ? ' · ' . $who->display_name : '' );
}

/** El final de l'acte: tot correcte, o què falta. Només qui li toca veu els botons. */
function envelat_signoff_block( int $id, ?array $signoff, int $user ): string {
	$out = '<h3>' . esc_html__( 'End of the event', 'envelat-gestio' ) . '</h3><p role="status" data-signoff-status>' . esc_html( envelat_signoff_text( $signoff ) ) . '</p>';
	if ( ! envelat_day_can_signoff( $id, $user ) ) {
		return $out;
	}
	return $out . '<div class="envelat-signoff"><button type="button" class="btn" data-signoff="1">' . esc_html__( 'All correct', 'envelat-gestio' ) . '</button>'
		. '<label>' . esc_html__( 'If something is missing, write what', 'envelat-gestio' ) . '<textarea data-missing rows="2"></textarea></label>'
		. '<button type="button" class="btn" data-signoff="0">' . esc_html__( 'Something is missing', 'envelat-gestio' ) . '</button></div>';
}

/** Primer els telèfons: emergències i després els de l'entitat, per ordre de confiança. */
function envelat_day_phones(): string {
	$out = '<div class="who sos"><span><strong>' . esc_html__( 'Emergencies', 'envelat-gestio' ) . '</strong> 112</span><span><a class="call" href="tel:112">' . esc_html__( 'Call', 'envelat-gestio' ) . '</a></span></div>';
	foreach ( envelat_phone_lines( (string) envelat_setting( 'day_phones' ) ) as list( $name, $number ) ) {
		$out .= '<div class="who"><span><strong>' . esc_html( $name ) . '</strong> ' . esc_html( $number ) . '</span><span>' . envelat_call_buttons( $number, $name ) . '</span></div>';
	}
	return $out;
}

/** Una targeta per esdeveniment: dia i hora, i el nom. El d'avui destaca; els altres, en gris. */
function envelat_day_card( int $id ): string {
	$today = current_datetime()->format( 'Y-m-d' );
	$days  = envelat_days( $id );
	$show  = $days[0] ?? array( 'date' => substr( envelat_dossier_get( $id, 'start' ), 0, 10 ), 'start' => substr( envelat_dossier_get( $id, 'start' ), 11, 5 ) );
	// Amb diversos dies, el que toca: avui o el primer que ha de venir.
	foreach ( $days as $day ) {
		if ( $day['date'] >= $today ) {
			$show = $day;
			break;
		}
	}
	$rooms = array();
	foreach ( envelat_dossier_get( $id, 'spaces' ) as $space ) {
		$term = get_term( $space, 'envelat_space' );
		if ( $term instanceof WP_Term ) {
			$rooms[] = $term->name;
		}
	}
	$noon = "{$show['date']} 12:00";
	return '<a class="card ' . ( $show['date'] === $today ? 'today' : 'later' ) . '" href="' . esc_url( envelat_day_url( $id ) ) . '"><span class="date"><span>' . esc_html( envelat_date( 'D', $noon ) ) . '</span><strong>' . esc_html( envelat_date( 'j', $noon ) ) . '</strong><span>' . esc_html( envelat_date( 'M', $noon ) ) . '</span><time>' . esc_html( $show['start'] ) . '</time></span><span class="what"><strong>' . esc_html( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) . '</strong>' . ( $rooms ? '<span>' . esc_html( implode( ', ', $rooms ) ) . '</span>' : '' ) . '</span></a>';
}

/** La pàgina sencera. $id 0: la llista d'actes. */
function envelat_day_render( int $id ): string {
	$user  = get_current_user_id();
	$brand = envelat_brand();
	$asset = static fn( string $file ) => esc_url( plugins_url( "assets/$file", ENVELAT_GESTIO_FILE ) . '?ver=' . filemtime( ENVELAT_GESTIO_DIR . "assets/$file" ) );
	$body  = '';
	// phpcs:disable WordPress.Security.NonceVerification -- el formulari del perfil comprova el seu testimoni.
	if ( ! $id && isset( $_GET['profile'] ) ) {
		$saved = null;
		if ( isset( $_POST['envelat_profile_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['envelat_profile_nonce'] ), 'envelat_profile' ) ) {
			$saved = envelat_profile_save( (array) wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- es neteja camp a camp.
		}
		$body = envelat_profile_page( null === $saved ? '' : ( $saved ?: __( 'Saved.', 'envelat-gestio' ) ), '' === $saved );
	} elseif ( $id && envelat_day_can( $id, $user ) ) {
		$body = envelat_day_event( $id );
	} else {
		// phpcs:enable
		$body = '<h1>' . esc_html__( 'My events', 'envelat-gestio' ) . '</h1>';
		$mine = envelat_day_list( $user );
		if ( ! $mine ) {
			$body .= '<p>' . esc_html__( 'You have no events in the coming month.', 'envelat-gestio' ) . '</p>';
		}
		$body .= '<div class="cards">' . implode( '', array_map( 'envelat_day_card', $mine ) ) . '</div>' . envelat_day_phones();
		$id    = 0;
	}
	$wide   = $id ? ' class="wide"' : '';
	$config = array(
		'user'    => $user,
		'act'     => $id,
		'rest'    => rest_url( 'envelat/v1/day/' ),
		'nonce'   => admin_url( 'admin-ajax.php?action=rest-nonce' ),
		'worker'  => add_query_arg( 'envelat_day_sw', 1, home_url( '/' ) ),
		'sent'    => __( 'Everything is saved.', 'envelat-gestio' ),
		'arrivedYou'     => __( 'You are checked in', 'envelat-gestio' ),
		'signoffOk'      => __( 'All correct', 'envelat-gestio' ),
		/* translators: %s: què falta. */
		'signoffMissing' => __( 'Closing, something missing: %s', 'envelat-gestio' ),
		'unsent'  => __( 'There are notes not sent yet. They stay on this phone until you log in again. Log out anyway?', 'envelat-gestio' ),
		'waiting' => __( 'Saved on the phone. It will be sent when there is coverage.', 'envelat-gestio' ),
		'login'   => __( 'Your session has ended. Log in again to send what is waiting.', 'envelat-gestio' ),
	);
	return '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( $brand['name'] ) . '</title><link rel="stylesheet" href="' . $asset( 'portal.css' ) . '"><link rel="stylesheet" href="' . $asset( 'day.css' ) . '"></head><body class="' . esc_attr( $brand['theme'] ) . '" style="--brand:' . esc_attr( $brand['color'] ) . ';--on-brand:' . esc_attr( $brand['on_color'] ) . '"><main' . $wide . '>'
		. envelat_brand_header( __( 'Event day', 'envelat-gestio' ) ) . '<p class="status" role="status"></p><div class="page">' . $body
		. '<p><a class="profile-link" href="' . esc_url( envelat_profile_url() ) . '">' . esc_html__( 'My profile', 'envelat-gestio' ) . '</a> · <a class="logout" href="' . esc_url( wp_logout_url( envelat_day_url() ) ) . '">' . esc_html__( 'Log out', 'envelat-gestio' ) . '</a></p></div></main>'
		. '<script type="application/json" id="envelat-day">' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script><script src="' . $asset( 'day.js' ) . '"></script></body></html>';
}

/** El guió que permet obrir la pantalla sense cobertura: xarxa primer, i si no n'hi ha, l'última còpia. */
function envelat_day_worker(): string {
	return "var C='envelat-day';
self.addEventListener('fetch',function(e){var u=e.request.url;if(e.request.method!=='GET'||(u.indexOf('envelat_day=')<0&&u.indexOf('/envelat-gestio/assets/')<0))return;
e.respondWith(fetch(e.request).then(function(r){if(r.ok&&!r.redirected){var k=r.clone();caches.open(C).then(function(c){c.put(e.request,k);});}return r;}).catch(function(){return caches.match(e.request);}));});";
}

function envelat_day_route(): void {
	// phpcs:disable WordPress.Security.NonceVerification -- només tria què es mostra; l'accés es comprova per usuari.
	if ( isset( $_GET['envelat_day_sw'] ) ) {
		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=UTF-8' );
		echo envelat_day_worker(); // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}
	if ( ! isset( $_GET['envelat_day'] ) ) {
		return;
	}
	$id = absint( $_GET['act'] ?? 0 );
	// phpcs:enable
	if ( ! is_user_logged_in() ) {
		auth_redirect();
	}
	defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	status_header( 200 );
	header( 'Content-Type: text/html; charset=UTF-8' );
	echo envelat_day_render( $id ); // phpcs:ignore WordPress.Security.EscapeOutput -- cada camp ja s'escapa.
	exit;
}
add_action( 'template_redirect', 'envelat_day_route', 0 );

function envelat_day_rest(): void {
	register_rest_route(
		'envelat/v1',
		'/day/(?P<id>\d+)',
		array(
			'methods'             => 'POST',
			'permission_callback' => static fn( $request ) => envelat_day_can( (int) $request['id'], get_current_user_id() ),
			'callback'            => static function ( $request ) {
				$done = envelat_day_apply( (int) $request['id'], (array) $request->get_param( 'ops' ) );
				return array( 'done' => $done ) + envelat_day_state( (int) $request['id'] );
			},
		)
	);
}
add_action( 'rest_api_init', 'envelat_day_rest' );

/** En entrar, l'encarregat de sala va directament als seus actes. */
function envelat_day_login( $to, $requested, $user ) {
	return $user instanceof WP_User && in_array( 'envelat_room', $user->roles, true ) && ! str_contains( (string) $requested, 'envelat_day' ) ? envelat_day_url() : $to;
}
add_filter( 'login_redirect', 'envelat_day_login', 10, 3 );

/** El telèfon de cada persona de l'equip, al seu perfil. */
function envelat_day_profile( WP_User $user ): void {
	echo '<table class="form-table" role="presentation"><tr><th><label for="envelat_phone">' . esc_html__( 'Phone for event days', 'envelat-gestio' ) . '</label></th><td><input type="tel" id="envelat_phone" name="envelat_phone" value="' . esc_attr( (string) get_user_meta( $user->ID, 'envelat_phone', true ) ) . '"><p class="description">' . esc_html__( 'Shown to the team on the event day screen.', 'envelat-gestio' ) . '</p></td></tr></table>';
}
add_action( 'show_user_profile', 'envelat_day_profile' );
add_action( 'edit_user_profile', 'envelat_day_profile' );

function envelat_day_profile_save( int $user ): void {
	// WordPress ja ha comprovat el nonce del perfil abans d'aquest ganxo.
	if ( current_user_can( 'edit_user', $user ) && isset( $_POST['envelat_phone'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		update_user_meta( $user, 'envelat_phone', envelat_phone_format( sanitize_text_field( wp_unslash( $_POST['envelat_phone'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	}
}
add_action( 'personal_options_update', 'envelat_day_profile_save' );
add_action( 'edit_user_profile_update', 'envelat_day_profile_save' );

/** A l'expedient: el que s'ha anat apuntant el dia. */
function envelat_day_summary( int $id ): void {
	$state = envelat_day_state( $id );
	echo '<h3>' . esc_html__( 'Event day', 'envelat-gestio' ) . '</h3><p><a href="' . esc_url( envelat_day_url( $id ) ) . '">' . esc_html__( 'Open the phone screen', 'envelat-gestio' ) . '</a></p><ul>';
	foreach ( envelat_day_counters() as $key => $label ) {
		echo $state['count'][ $key ] ? '<li>' . esc_html( $label . ': ' . $state['count'][ $key ] ) . '</li>' : '';
	}
	foreach ( $state['incidents'] as $item ) {
		echo '<li>' . esc_html( $item['day'] . ' ' . $item['time'] . ' · ' . $item['kind'] . ': ' . $item['text'] . ( $item['fix'] ? ' → ' . $item['fix'] : '' ) ) . '</li>';
	}
	echo '</ul><p><strong>' . esc_html( envelat_signoff_text( $state['signoff'] ) ) . '</strong></p>';
}
