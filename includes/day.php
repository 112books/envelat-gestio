<?php
/**
 * El dia de l'acte, al telèfon: rol d'encarregat de sala, comptadors, incidències i telèfons.
 */

defined( 'ABSPATH' ) || exit;

/** Què es compta. Els trams d'edat són els mateixos de les memòries. */
function envelat_day_counters(): array {
	return array(
		'attendees' => __( 'Attendees', 'envelat-gestio' ),
		'tickets'   => __( 'Tickets sold', 'envelat-gestio' ),
		'guests'    => __( 'Guests', 'envelat-gestio' ),
		'age_0_17'  => __( 'Up to 17', 'envelat-gestio' ),
		'age_18_29' => __( '18 to 29', 'envelat-gestio' ),
		'age_30_64' => __( '30 to 64', 'envelat-gestio' ),
		'age_65'    => __( '65 and over', 'envelat-gestio' ),
	);
}

/** El rol només pot llegir i fer servir la pantalla del dia. */
function envelat_day_role(): void {
	if ( ! get_role( 'envelat_room' ) ) {
		add_role( 'envelat_room', __( 'Room manager', 'envelat-gestio' ), array( 'read' => true, 'envelat_day' => true ) );
	}
}
add_action( 'init', 'envelat_day_role' );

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
	return (int) envelat_dossier_get( $id, 'responsible' ) === $user || in_array( $user, array_map( 'intval', array_column( envelat_dossier_get( $id, 'tasks' ), 'user' ) ), true );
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
	$done = array();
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
				if ( isset( $tasks[ $i ] ) && ( ! isset( $op['text'] ) || sanitize_text_field( (string) $op['text'] ) === $tasks[ $i ]['text'] ) && ! metadata_exists( 'post', $id, "envelat_d_op_$key" ) ) {
					$tasks[ $i ]['done'] = ! empty( $op['on'] );
					update_post_meta( $id, 'envelat_d_tasks', wp_slash( $tasks ) );
					$clean = array( 'index' => $i, 'on' => ! empty( $op['on'] ) );
				}
				break;
		}
		if ( $clean ) {
			// Una fila per toc: dues persones comptant alhora no es trepitgen.
			add_post_meta( $id, "envelat_d_op_$key", wp_slash( array( 'type' => $op['type'], 'user' => $user ) + $clean ), true );
		}
	}
	return $done;
}

/** @return array{count:array<string,int>,checked:string[],incidents:array[]} */
function envelat_day_state( int $id ): array {
	$count     = array_fill_keys( array_keys( envelat_day_counters() ), 0 );
	$checks    = array();
	$incidents = array();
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
		}
	}
	return array(
		'count'     => array_map( static fn( $n ) => max( 0, $n ), $count ),
		'checked'   => array_keys( array_filter( $checks ) ),
		'incidents' => $incidents,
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
	return __( "Opening: doors and emergency exits clear\nOpening: lights and power\nOpening: first aid kit in place\nClosing: room empty and tidy\nClosing: cleaning and waste\nClosing: lights off and windows closed\nClosing: doors, alarm and keys", 'envelat-gestio' );
}

function envelat_day_default_kinds(): string {
	return __( "Sound\nLights or power\nWater\nAccess and doors\nCleaning\nPublic\nSuppliers\nOther", 'envelat-gestio' );
}

/** Per als enllaços de trucar: amb prefix i sense espais. */
function envelat_tel( string $number ): string {
	return preg_replace( '/(?!^\+)\D/', '', envelat_phone_format( $number ) );
}

/** Botons de trucar i, als mòbils, de WhatsApp. */
function envelat_call_buttons( string $number, string $name ): string {
	$tel = envelat_tel( $number );
	if ( strlen( $tel ) < 3 ) {
		return '';
	}
	/* translators: %s: persona. */
	$out    = '<a class="call" href="tel:' . esc_attr( $tel ) . '" aria-label="' . esc_attr( sprintf( __( 'Call %s', 'envelat-gestio' ), $name ) ) . '">' . esc_html__( 'Call', 'envelat-gestio' ) . '</a>';
	// A l'estat espanyol se sap quins són fixos: no tenen WhatsApp.
	$mobile = str_starts_with( $tel, '+' ) && ! preg_match( '/^\+34[89]/', $tel ) ? substr( $tel, 1 ) : '';
	return $mobile ? $out . ' <a class="call alt" href="https://wa.me/' . esc_attr( $mobile ) . '" rel="noopener">WhatsApp</a>' : $out;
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

/** El bloc d'un acte. */
function envelat_day_event( int $id ): string {
	$state = envelat_day_state( $id );
	$title = static fn( int $post ) => esc_html( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ) );
	$time  = static fn( string $value ) => esc_html( envelat_date( 'D j/n, H:i', $value ) );
	$out   = '<p><a href="' . esc_url( envelat_day_url() ) . '">&lsaquo; ' . esc_html__( 'All my events', 'envelat-gestio' ) . '</a></p><h1>' . $title( $id ) . '</h1>';

	$out  .= '<h2>' . esc_html__( 'Timetable', 'envelat-gestio' ) . '</h2><ul class="plain">';
	foreach ( array( 'setup_start' => __( 'Setting up from', 'envelat-gestio' ), 'start' => __( 'Starts', 'envelat-gestio' ), 'end' => __( 'Ends', 'envelat-gestio' ), 'teardown_end' => __( 'Taken down by', 'envelat-gestio' ) ) as $key => $label ) {
		$value = envelat_dossier_get( $id, $key );
		$out  .= $value ? '<li><strong>' . esc_html( $label ) . '</strong> ' . $time( $value ) . '</li>' : '';
	}
	$rooms = array();
	foreach ( envelat_dossier_get( $id, 'spaces' ) as $space ) {
		$term = get_term( $space, 'envelat_space' );
		if ( $term instanceof WP_Term ) {
			$rooms[] = $term->name;
		}
	}
	$out .= $rooms ? '<li><strong>' . esc_html__( 'Rooms', 'envelat-gestio' ) . '</strong> ' . esc_html( implode( ', ', $rooms ) ) . '</li>' : '';
	$out .= '</ul>';

	$contact = envelat_dossier_get( $id, 'contact' );
	$tasks   = envelat_dossier_get( $id, 'tasks' );
	$people  = array_unique( array_filter( array_map( 'intval', array_merge( array( envelat_dossier_get( $id, 'responsible' ) ), array_column( $tasks, 'user' ) ) ) ) );
	if ( $contact || $people ) {
		$out .= '<h2>' . esc_html__( 'Contacts', 'envelat-gestio' ) . '</h2>';
		$out .= $contact ? '<p><strong>' . esc_html__( 'Organiser', 'envelat-gestio' ) . '</strong><br>' . envelat_contact_links( $contact ) . '</p>' : '';
		foreach ( $people as $person ) {
			$user = get_userdata( $person );
			if ( $user ) {
				$out .= '<div class="who"><span>' . esc_html( $user->display_name ) . '</span><span>' . envelat_call_buttons( (string) get_user_meta( $person, 'envelat_phone', true ), $user->display_name ) . ' <a class="call alt" href="mailto:' . esc_attr( $user->user_email ) . '">' . esc_html__( 'Email', 'envelat-gestio' ) . '</a></span></div>';
			}
		}
	}

	$providers = envelat_dossier_providers( $id );
	if ( $providers ) {
		$out .= '<h3>' . esc_html__( 'Providers', 'envelat-gestio' ) . '</h3>';
		foreach ( $providers as $provider ) {
			$data = envelat_person( $provider );
			$out .= '<div class="who"><span>' . esc_html( html_entity_decode( $data['name'], ENT_QUOTES, 'UTF-8' ) ) . '</span><span>' . envelat_call_buttons( $data['phone'], $data['name'] ) . '</span></div>';
		}
	}

	if ( $tasks ) {
		$out .= '<h2>' . esc_html__( 'Tasks', 'envelat-gestio' ) . '</h2>';
		foreach ( $tasks as $i => $task ) {
			$user = $task['user'] ? get_userdata( $task['user'] ) : null;
			$out .= '<label class="ck"><input type="checkbox" data-task="' . (int) $i . '" data-text="' . esc_attr( $task['text'] ) . '"' . checked( $task['done'], true, false ) . '><span>' . esc_html( $task['text'] ) . ( $user ? ' <small>' . esc_html( $user->display_name ) . '</small>' : '' ) . '</span></label>';
		}
	}

	$out .= '<h2>' . esc_html__( 'Opening and closing', 'envelat-gestio' ) . '</h2>';
	foreach ( envelat_day_lines( 'day_checklist', envelat_day_default_checklist() ) as $item ) {
		$out .= '<label class="ck"><input type="checkbox" data-check="' . esc_attr( $item ) . '"' . checked( in_array( $item, $state['checked'], true ), true, false ) . '><span>' . esc_html( $item ) . '</span></label>';
	}

	$out .= '<h2>' . esc_html__( 'Counters', 'envelat-gestio' ) . '</h2>';
	foreach ( envelat_day_counters() as $key => $label ) {
		if ( 'age_0_17' === $key ) {
			$out .= '<h3>' . esc_html__( 'Estimated age of the public', 'envelat-gestio' ) . '</h3>';
		}
		$button = static fn( int $delta, string $text, string $name ) => '<button type="button" data-delta="' . $delta . '" aria-label="' . esc_attr( "$name $label" ) . '">' . $text . '</button>';
		$out   .= '<div class="counter" data-count="' . esc_attr( $key ) . '"><span>' . esc_html( $label ) . '</span>' . $button( -1, '−', __( 'Subtract 1:', 'envelat-gestio' ) ) . '<output>' . (int) $state['count'][ $key ] . '</output>' . $button( 1, '+1', __( 'Add 1:', 'envelat-gestio' ) ) . $button( 5, '+5', __( 'Add 5:', 'envelat-gestio' ) ) . '</div>';
	}

	$out .= '<h2 id="incidents">' . esc_html__( 'Incidents', 'envelat-gestio' ) . '</h2>' . envelat_day_phones();
	$out .= '<form class="envelat-incident"><label>' . esc_html__( 'Kind', 'envelat-gestio' ) . '<select name="kind">';
	foreach ( envelat_day_lines( 'day_incident_kinds', envelat_day_default_kinds() ) as $kind ) {
		$out .= '<option>' . esc_html( $kind ) . '</option>';
	}
	$out .= '</select></label><label>' . esc_html__( 'What has happened (no names of the people affected)', 'envelat-gestio' ) . '<textarea name="text" rows="3" required></textarea></label><label>' . esc_html__( 'How it was solved', 'envelat-gestio' ) . '<textarea name="fix" rows="2"></textarea></label><button type="submit" class="btn">' . esc_html__( 'Note the incident', 'envelat-gestio' ) . '</button></form><ul class="plain incidents">';
	foreach ( $state['incidents'] as $item ) {
		$out .= '<li><strong>' . esc_html( $item['time'] . ' · ' . $item['kind'] ) . '</strong><br>' . nl2br( esc_html( $item['text'] ) ) . ( $item['fix'] ? '<br><em>' . nl2br( esc_html( $item['fix'] ) ) . '</em>' : '' ) . '</li>';
	}
	return $out . '</ul>';
}

/** Primer els telèfons: emergències i després els de l'entitat, per ordre de confiança. */
function envelat_day_phones(): string {
	$out = '<div class="who sos"><span><strong>' . esc_html__( 'Emergencies', 'envelat-gestio' ) . '</strong> 112</span><span><a class="call" href="tel:112">' . esc_html__( 'Call', 'envelat-gestio' ) . '</a></span></div>';
	foreach ( envelat_phone_lines( (string) envelat_setting( 'day_phones' ) ) as list( $name, $number ) ) {
		$out .= '<div class="who"><span><strong>' . esc_html( $name ) . '</strong> ' . esc_html( $number ) . '</span><span>' . envelat_call_buttons( $number, $name ) . '</span></div>';
	}
	return $out;
}

/** La pàgina sencera. $id 0: la llista d'actes. */
function envelat_day_render( int $id ): string {
	$user  = get_current_user_id();
	$brand = envelat_brand();
	$asset = static fn( string $file ) => esc_url( plugins_url( "assets/$file", ENVELAT_GESTIO_FILE ) . '?ver=' . filemtime( ENVELAT_GESTIO_DIR . "assets/$file" ) );
	$body  = '';
	if ( $id && envelat_day_can( $id, $user ) ) {
		$body = envelat_day_event( $id );
	} else {
		$body = '<h1>' . esc_html__( 'My events', 'envelat-gestio' ) . '</h1>';
		$mine = envelat_day_list( $user );
		if ( ! $mine ) {
			$body .= '<p>' . esc_html__( 'You have no events in the coming month.', 'envelat-gestio' ) . '</p>';
		}
		$body .= '<ul class="plain">';
		foreach ( $mine as $item ) {
			$body .= '<li><a href="' . esc_url( envelat_day_url( $item ) ) . '"><strong>' . esc_html( html_entity_decode( get_the_title( $item ), ENT_QUOTES, 'UTF-8' ) ) . '</strong></a><br>' . esc_html( envelat_date( 'D j/n, H:i', envelat_dossier_get( $item, 'start' ) ) ) . '</li>';
		}
		$body .= '</ul>' . envelat_day_phones();
		$id    = 0;
	}
	$config = array(
		'user'    => $user,
		'act'     => $id,
		'rest'    => rest_url( 'envelat/v1/day/' ),
		'nonce'   => admin_url( 'admin-ajax.php?action=rest-nonce' ),
		'worker'  => add_query_arg( 'envelat_day_sw', 1, home_url( '/' ) ),
		'sent'    => __( 'Everything is saved.', 'envelat-gestio' ),
		'unsent'  => __( 'There are notes not sent yet. They stay on this phone until you log in again. Log out anyway?', 'envelat-gestio' ),
		'waiting' => __( 'Saved on the phone. It will be sent when there is coverage.', 'envelat-gestio' ),
		'login'   => __( 'Your session has ended. Log in again to send what is waiting.', 'envelat-gestio' ),
	);
	return '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( $brand['name'] ) . '</title><link rel="stylesheet" href="' . $asset( 'portal.css' ) . '"><link rel="stylesheet" href="' . $asset( 'day.css' ) . '"></head><body class="' . esc_attr( $brand['theme'] ) . '" style="--brand:' . esc_attr( $brand['color'] ) . ';--on-brand:' . esc_attr( $brand['on_color'] ) . '"><main>'
		. envelat_brand_header( __( 'Event day', 'envelat-gestio' ) ) . '<p class="status" role="status"></p><div class="page">' . $body
		. '<p><a class="logout" href="' . esc_url( wp_logout_url( envelat_day_url() ) ) . '">' . esc_html__( 'Log out', 'envelat-gestio' ) . '</a></p></div></main>'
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
	echo '</ul>';
}
