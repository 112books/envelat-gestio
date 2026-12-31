<?php
/**
 * La promoció de cada proposta: el material que cal demanar i els canals on es publica, amb dates
 * comptades cap enrere des del dia de l'esdeveniment.
 */

defined( 'ABSPATH' ) || exit;

function envelat_promo_states(): array {
	return array(
		'pending'  => __( 'To ask for', 'envelat-gestio' ),
		'asked'    => __( 'Asked for', 'envelat-gestio' ),
		'received' => __( 'Received', 'envelat-gestio' ),
		'checked'  => __( 'Checked and good', 'envelat-gestio' ),
		'none'     => __( 'Not needed', 'envelat-gestio' ),
	);
}

/** Material habitual: «nom | mida | dies abans», un per línia. */
function envelat_promo_default_material(): string {
	return __( "Vertical poster for the website | 1080 × 1350 px, JPG or PNG | 30\nWide image for the front page | 1920 × 575 px | 30\nText about the activity | Short (2 lines) and long versions | 30\nLogos of organisers and partners | PNG, transparent background | 30\nImage credits and permissions | Author and consent of the people shown | 30\nSocial media post | 1080 × 1350 px | 21\nStory | 1080 × 1920 px | 21\nPoster to print | A3, PDF | 21", 'envelat-gestio' );
}

/** Canals habituals: «què | dies abans», un per línia. */
function envelat_promo_default_channels(): string {
	return __( "Event page on the website | 21\nDistrict and neighbourhood listings | 20\nSocial media announcement | 15\nPress release | 15\nPosters at the venue | 10\nCommunity messaging group | 7\nStory the day before | 1", 'envelat-gestio' );
}

/** @return array<int,array{name:string,format:string,days:string}> de la llista dels ajustos. */
function envelat_promo_list( string $setting, string $default, int $columns ): array {
	$out = array();
	foreach ( preg_split( '/\R/', (string) envelat_setting( $setting ) ?: $default ) as $line ) {
		$parts = array_map( 'trim', explode( '|', $line ) );
		if ( '' === $parts[0] ) {
			continue;
		}
		$days  = 3 === $columns ? ( $parts[2] ?? '' ) : ( $parts[1] ?? '' );
		$out[] = array( 'name' => $parts[0], 'format' => 3 === $columns ? ( $parts[1] ?? '' ) : '', 'days' => $days );
	}
	return $out;
}

/** Tants dies abans de l'esdeveniment. Si ja hauria passat, es donen dos dies de marge. */
function envelat_promo_date( string $start, $days ): string {
	$day = substr( $start, 0, 10 );
	if ( '' === $day || '' === (string) $days ) {
		return '';
	}
	$due   = ( new DateTimeImmutable( $day ) )->modify( '-' . absint( $days ) . ' days' )->format( 'Y-m-d' );
	$today = current_datetime()->format( 'Y-m-d' );
	return $due < $today && $day >= $today ? min( $day, current_datetime()->modify( '+2 days' )->format( 'Y-m-d' ) ) : $due;
}

function envelat_material_clean( array $rows ): array {
	$out = array();
	foreach ( $rows as $row ) {
		$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
		if ( '' === $name ) {
			continue;
		}
		$state = (string) ( $row['state'] ?? '' );
		$out[] = array(
			'name'      => $name,
			'format'    => sanitize_text_field( (string) ( $row['format'] ?? '' ) ),
			'due'       => envelat_clean_date( (string) ( $row['due'] ?? '' ) ),
			'state'     => isset( envelat_promo_states()[ $state ] ) ? $state : 'pending',
			'organiser' => ! empty( $row['organiser'] ),
		);
	}
	return $out;
}

function envelat_channels_clean( array $rows ): array {
	$out = array();
	foreach ( $rows as $row ) {
		$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
		if ( '' !== $name ) {
			$out[] = array( 'name' => $name, 'date' => envelat_clean_date( (string) ( $row['date'] ?? '' ) ), 'done' => ! empty( $row['done'] ) );
		}
	}
	return $out;
}

/** Desa el que arriba i, si s'ha demanat, hi afegeix les llistes habituals sense repetir res. */
function envelat_promo_save( int $id, array $input ): void {
	$picked = ! empty( $input['pick_add'] );
	$store = static function ( string $key, array $rows ) use ( $id ) {
		if ( $rows ) {
			update_post_meta( $id, "envelat_d_$key", wp_slash( $rows ) );
		} else {
			delete_post_meta( $id, "envelat_d_$key" );
		}
	};
	if ( isset( $input['material'] ) ) {
		$store( 'material', envelat_material_clean( (array) $input['material'] ) );
	}
	if ( isset( $input['channels'] ) ) {
		$store( 'channels', envelat_channels_clean( (array) $input['channels'] ) );
	}
	if ( $picked ) {
		envelat_material_pick( $id, $input );
	}
	if ( empty( $input['promo_usual'] ) ) {
		return;
	}
	$start    = envelat_dossier_get( $id, 'start' );
	$material = envelat_dossier_get( $id, 'material' );
	foreach ( envelat_promo_list( 'promo_material', envelat_promo_default_material(), 3 ) as $usual ) {
		if ( ! in_array( $usual['name'], array_column( $material, 'name' ), true ) ) {
			$material[] = array( 'name' => $usual['name'], 'format' => $usual['format'], 'due' => envelat_promo_date( $start, $usual['days'] ), 'state' => 'pending', 'organiser' => true );
		}
	}
	$channels = envelat_dossier_get( $id, 'channels' );
	foreach ( envelat_promo_list( 'promo_channels', envelat_promo_default_channels(), 2 ) as $usual ) {
		if ( ! in_array( $usual['name'], array_column( $channels, 'name' ), true ) ) {
			$channels[] = array( 'name' => $usual['name'], 'date' => envelat_promo_date( $start, $usual['days'] ), 'done' => false );
		}
	}
	$store( 'material', envelat_material_clean( $material ) );
	$store( 'channels', envelat_channels_clean( $channels ) );
}

/** El material que encara no ha arribat, per data límit. */
function envelat_promo_waiting( int $id ): array {
	$waiting = array_values( array_filter( envelat_dossier_get( $id, 'material' ), static fn( $row ) => in_array( $row['state'], array( 'pending', 'asked' ), true ) ) );
	usort( $waiting, static fn( $a, $b ) => strcmp( $a['due'] ?: '9999', $b['due'] ?: '9999' ) );
	return $waiting;
}

/** El que demana atenció, per a «Què falta». */
function envelat_promo_missing( int $id ): array {
	$today = current_datetime()->format( 'Y-m-d' );
	// Passat l'esdeveniment, el material ja no es reclama.
	$start = substr( envelat_dossier_get( $id, 'start' ), 0, 10 );
	if ( $start && $start < $today ) {
		return array();
	}
	$soon    = current_datetime()->modify( '+3 days' )->format( 'Y-m-d' );
	$waiting = envelat_promo_waiting( $id );
	$late    = count( array_filter( $waiting, static fn( $row ) => $row['due'] && $row['due'] < $today ) );
	$next    = count( array_filter( $waiting, static fn( $row ) => $row['due'] >= $today && $row['due'] <= $soon ) );
	$publish = count( array_filter( envelat_dossier_get( $id, 'channels' ), static fn( $row ) => ! $row['done'] && $row['date'] && $row['date'] <= $today ) );
	$out     = array();
	if ( $late ) {
		/* translators: %d: nombre. */
		$out[] = sprintf( _n( '%d material is past its deadline', '%d materials are past their deadline', $late, 'envelat-gestio' ), $late );
	}
	if ( $next ) {
		/* translators: %d: nombre. */
		$out[] = sprintf( _n( '%d material is due in the next days', '%d materials are due in the next days', $next, 'envelat-gestio' ), $next );
	}
	if ( $publish ) {
		/* translators: %d: nombre. */
		$out[] = sprintf( _n( '%d publication is pending', '%d publications are pending', $publish, 'envelat-gestio' ), $publish );
	}
	return $out;
}

/** Text per demanar a l'organitzador el que falta; es copia i s'envia per on es vulgui. */
function envelat_promo_message( int $id ): string {
	$waiting = array_filter( envelat_promo_waiting( $id ), static fn( $row ) => $row['organiser'] );
	if ( ! $waiting ) {
		return '';
	}
	/* translators: %s: títol de l'esdeveniment. */
	$out = __( 'Hello,', 'envelat-gestio' ) . "\n\n" . sprintf( __( 'To announce "%s" we still need this material:', 'envelat-gestio' ), html_entity_decode( (string) get_post_field( 'post_title', $id, 'raw' ), ENT_QUOTES, 'UTF-8' ) ) . "\n\n";
	foreach ( $waiting as $row ) {
		/* translators: %s: data. */
		$out .= '- ' . $row['name'] . ( $row['format'] ? ' (' . $row['format'] . ')' : '' ) . ( $row['due'] ? ', ' . sprintf( __( 'by %s', 'envelat-gestio' ), envelat_date( 'j F', "{$row['due']} 12:00" ) ) : '' ) . "\n";
	}
	return $out . "\n" . __( 'Thank you.', 'envelat-gestio' );
}

function envelat_promo_box( WP_Post $post ): void {
	$visits = envelat_visits_line( $post->ID );
	if ( $visits ) {
		echo '<p><strong>' . esc_html( $visits ) . '</strong></p>';
	}
	$id       = $post->ID;
	$material = envelat_dossier_get( $id, 'material' );
	$channels = envelat_dossier_get( $id, 'channels' );
	// Cada casella porta el seu nom per als lectors de pantalla; a la vista, el diu la capçalera.
	$cell = static function ( string $label, string $name, string $value, string $type = 'text' ) {
		printf( '<td><input type="%s" name="%s" value="%s" aria-label="%s"%s></td>', esc_attr( $type ), esc_attr( $name ), esc_attr( $value ), esc_attr( $label ), 'text' === $type ? ' style="width:100%"' : '' );
	};
	$head = static function ( array $labels ) {
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( $labels as $label => $width ) {
			echo '<th scope="col" style="width:' . esc_attr( $width ) . '">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
	};
	echo '<p><label><input type="checkbox" name="envelat_d[promo_usual]" value="1"> ' . esc_html__( 'Add the usual material and channels when saving, with dates counted back from the event', 'envelat-gestio' ) . '</label></p>';

	echo '<h3>' . esc_html__( 'Material', 'envelat-gestio' ) . '</h3>';
	envelat_material_picker( $id );
	echo '<input type="hidden" name="envelat_d[material][0][name]" value="">';
	$head( array( __( 'What, and its size or format', 'envelat-gestio' ) => '62%', __( 'By', 'envelat-gestio' ) => '14%', __( 'State', 'envelat-gestio' ) => '16%', __( 'Sent by the organiser', 'envelat-gestio' ) => '8%' ) );
	foreach ( array_merge( $material, array_fill( 0, 2, array( 'name' => '', 'format' => '', 'due' => '', 'state' => 'pending', 'organiser' => true ) ) ) as $i => $row ) {
		$base = 'envelat_d[material][' . ( $i + 1 ) . ']';
		echo '<tr>';
		printf( '<td><input type="text" style="width:100%%" name="%1$s[name]" value="%2$s" aria-label="%3$s"><input type="text" style="width:100%%;margin-top:4px" name="%1$s[format]" value="%4$s" aria-label="%5$s"></td>', esc_attr( $base ), esc_attr( $row['name'] ), esc_attr__( 'What', 'envelat-gestio' ), esc_attr( $row['format'] ), esc_attr__( 'Size or format', 'envelat-gestio' ) );
		$cell( __( 'By', 'envelat-gestio' ), "{$base}[due]", $row['due'], 'date' );
		echo '<td><select name="' . esc_attr( "{$base}[state]" ) . '" aria-label="' . esc_attr__( 'State', 'envelat-gestio' ) . '">';
		foreach ( envelat_promo_states() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $row['state'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		printf( '</select></td><td><input type="checkbox" name="%s[organiser]" value="1"%s aria-label="%s"></td></tr>', esc_attr( $base ), checked( $row['organiser'], true, false ), esc_attr__( 'Sent by the organiser', 'envelat-gestio' ) );
	}
	echo '</tbody></table>';
	envelat_material_request( $id );

	echo '<h3>' . esc_html__( 'Channels', 'envelat-gestio' ) . '</h3><input type="hidden" name="envelat_d[channels][0][name]" value="">';
	$head( array( __( 'Where', 'envelat-gestio' ) => '70%', __( 'When to publish', 'envelat-gestio' ) => '20%', __( 'Done', 'envelat-gestio' ) => '10%' ) );
	foreach ( array_merge( $channels, array_fill( 0, 2, array( 'name' => '', 'date' => '', 'done' => false ) ) ) as $i => $row ) {
		$base = 'envelat_d[channels][' . ( $i + 1 ) . ']';
		echo '<tr>';
		$cell( __( 'Where', 'envelat-gestio' ), "{$base}[name]", $row['name'] );
		$cell( __( 'When to publish', 'envelat-gestio' ), "{$base}[date]", $row['date'], 'date' );
		printf( '<td><input type="checkbox" name="%s[done]" value="1"%s aria-label="%s"></td></tr>', esc_attr( $base ), checked( $row['done'], true, false ), esc_attr__( 'Done', 'envelat-gestio' ) );
	}
	echo '</tbody></table>';
}

function envelat_promo_boxes(): void {
	add_meta_box( 'envelat-promotion', __( 'Promotion', 'envelat-gestio' ), 'envelat_promo_box', 'envelat_dossier', 'normal', 'default' );
}
add_action( 'add_meta_boxes', 'envelat_promo_boxes' );

/** Els serveis de difusió que van al pressupost d'una proposta: el que s'ha contractat. @return string[] */
function envelat_promo_contracted( int $id ): array {
	$out = array();
	foreach ( envelat_budget( $id )['lines'] as $line ) {
		if ( $line['service'] && envelat_service_type( $line['service'] ) === __( 'Publicity', 'envelat-gestio' ) ) {
			$out[] = $line['text'];
		}
	}
	return $out;
}

/** Canvia l'estat del material i quins canals ja s'han publicat, sense obrir la proposta. */
function envelat_promo_quick( int $id, array $states, array $done ): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_dossier' !== get_post_type( $id ) ) {
		return;
	}
	$material = envelat_dossier_get( $id, 'material' );
	foreach ( $material as $i => &$row ) {
		if ( isset( $states[ $i ], envelat_promo_states()[ $states[ $i ] ] ) ) {
			$row['state'] = $states[ $i ];
		}
	}
	unset( $row );
	$channels = envelat_dossier_get( $id, 'channels' );
	foreach ( $channels as $i => &$row ) {
		$row['done'] = in_array( $i, array_map( 'intval', $done ), true );
	}
	unset( $row );
	envelat_promo_save( $id, array( 'material' => $material, 'channels' => $channels ) );
}

function envelat_promo_quick_handle(): void {
	$id = absint( $_POST['id'] ?? 0 );
	check_admin_referer( "envelat_promo_$id" );
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- només s'accepten estats coneguts i números.
	envelat_promo_quick( $id, array_map( 'sanitize_key', (array) wp_unslash( $_POST['state'] ?? array() ) ), array_map( 'absint', (array) ( $_POST['done'] ?? array() ) ) );
	wp_safe_redirect( admin_url( "admin.php?page=envelat-promotion#acte-$id" ) );
	exit;
}
add_action( 'admin_post_envelat_promo_quick', 'envelat_promo_quick_handle' );

/** Els actes que venen, cada un amb tota la seva difusió i com va. */
function envelat_promo_page(): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		return;
	}
	$today  = current_datetime()->format( 'Y-m-d' );
	$events = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		$start = substr( envelat_dossier_get( $id, 'start' ), 0, 10 );
		if ( in_array( envelat_dossier_get( $id, 'phase' ), envelat_dead_phases(), true ) || ( $start && $start < $today ) ) {
			continue;
		}
		$event = array( 'id' => $id, 'start' => $start, 'material' => envelat_dossier_get( $id, 'material' ), 'channels' => envelat_dossier_get( $id, 'channels' ), 'contracted' => envelat_promo_contracted( $id ) );
		// Surt si té difusió, o si ja està acceptat i encara no se n'ha preparat cap.
		if ( $event['material'] || $event['channels'] || $event['contracted'] || in_array( envelat_dossier_get( $id, 'phase' ), envelat_approved_phases(), true ) ) {
			$events[] = $event;
		}
	}
	usort( $events, static fn( $a, $b ) => strcmp( $a['start'] ?: '9999', $b['start'] ?: '9999' ) );
	echo '<div class="wrap"><h1>' . esc_html__( 'Promotion', 'envelat-gestio' ) . '</h1>';
	if ( ! $events ) {
		echo '<div class="envelat-empty"><h2>' . esc_html__( 'Nothing pending', 'envelat-gestio' ) . '</h2><p>' . esc_html__( 'Upcoming events appear here as soon as they are accepted, with their material and channels.', 'envelat-gestio' ) . '</p></div></div>';
		return;
	}
	$late = static fn( string $date ) => $date && $date < current_datetime()->format( 'Y-m-d' ) ? ' <strong style="color:#b32d2e">' . esc_html__( 'Late', 'envelat-gestio' ) . '</strong>' : '';
	$when = static fn( string $date ) => $date ? envelat_date( 'D j M', "$date 12:00" ) : '—';
	foreach ( $events as $event ) {
		$id       = $event['id'];
		$material = array_filter( $event['material'], static fn( $row ) => 'none' !== $row['state'] );
		$got      = count( array_filter( $material, static fn( $row ) => in_array( $row['state'], array( 'received', 'checked' ), true ) ) );
		$out      = count( array_filter( $event['channels'], static fn( $row ) => $row['done'] ) );
		echo '<section class="envelat-promo-card" id="acte-' . (int) $id . '"><header><h2><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h2><span>' . esc_html( $when( $event['start'] ) ) . '</span>';
		if ( $material ) {
			/* translators: 1: material received, 2: material needed. */
			echo '<span class="envmem-state ' . ( $got < count( $material ) ? 'is-missing' : '' ) . '">' . esc_html( sprintf( __( '%1$d of %2$d received', 'envelat-gestio' ), $got, count( $material ) ) ) . '</span>';
		}
		if ( $event['channels'] ) {
			/* translators: 1: channels published, 2: channels planned. */
			echo '<span class="envmem-state ' . ( $out < count( $event['channels'] ) ? 'is-missing' : '' ) . '">' . esc_html( sprintf( __( '%1$d of %2$d published', 'envelat-gestio' ), $out, count( $event['channels'] ) ) ) . '</span>';
		}
		echo '</header>';
		if ( $event['contracted'] ) {
			echo '<p><strong>' . esc_html__( 'Contracted:', 'envelat-gestio' ) . '</strong> ' . esc_html( implode( ' · ', $event['contracted'] ) ) . '</p>';
		}
		if ( ! $event['material'] && ! $event['channels'] ) {
			echo '<p>' . esc_html__( 'Nothing prepared yet. Open the proposal and choose the material and channels.', 'envelat-gestio' ) . '</p></section>';
			continue;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="envelat_promo_quick"><input type="hidden" name="id" value="' . (int) $id . '">';
		wp_nonce_field( "envelat_promo_$id" );
		echo '<div class="envelat-promo-cols"><div><h3>' . esc_html__( 'Material', 'envelat-gestio' ) . '</h3><ul>';
		foreach ( $event['material'] as $i => $row ) {
			echo '<li><span><strong>' . esc_html( $row['name'] ) . '</strong>' . ( $row['format'] ? '<small>' . esc_html( $row['format'] ) . '</small>' : '' ) . '<small>' . esc_html( $when( $row['due'] ) ) . ( in_array( $row['state'], array( 'pending', 'asked' ), true ) ? $late( $row['due'] ) : '' ) . '</small></span><select name="state[' . (int) $i . ']" aria-label="' . esc_attr( $row['name'] ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput -- ja escapat.
			foreach ( envelat_promo_states() as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $row['state'], $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></li>';
		}
		echo '</ul></div><div><h3>' . esc_html__( 'Channels', 'envelat-gestio' ) . '</h3><ul>';
		foreach ( $event['channels'] as $i => $row ) {
			echo '<li><label><input type="checkbox" name="done[]" value="' . (int) $i . '"' . checked( $row['done'], true, false ) . '> <span><strong>' . esc_html( $row['name'] ) . '</strong><small>' . esc_html( $when( $row['date'] ) ) . ( $row['done'] ? '' : $late( $row['date'] ) ) . '</small></span></label></li>'; // phpcs:ignore WordPress.Security.EscapeOutput -- ja escapat.
		}
		echo '</ul></div></div><p><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'envelat-gestio' ) . '</button></p></form></section>';
	}
	echo '</div>';
}

function envelat_promo_menu(): void {
	add_submenu_page( ENVELAT_MENU, __( 'Promotion', 'envelat-gestio' ), __( 'Promotion', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-promotion', 'envelat_promo_page' );
}
add_action( 'admin_menu', 'envelat_promo_menu' );
