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

	echo '<h3>' . esc_html__( 'Material', 'envelat-gestio' ) . '</h3><input type="hidden" name="envelat_d[material][0][name]" value="">';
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
	$message = envelat_promo_message( $id );
	if ( $message ) {
		echo '<p><label>' . esc_html__( 'Message to ask the organiser for what is missing (copy it)', 'envelat-gestio' ) . '<br><textarea class="large-text" rows="8" readonly>' . esc_textarea( $message ) . '</textarea></label></p>';
	}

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

/** El que s'ha de publicar o rebre en els pròxims 30 dies, de totes les propostes vives. */
function envelat_promo_page(): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		return;
	}
	$today = current_datetime()->format( 'Y-m-d' );
	$limit = current_datetime()->modify( '+30 days' )->format( 'Y-m-d' );
	$rows  = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		$start = substr( envelat_dossier_get( $id, 'start' ), 0, 10 );
		if ( in_array( envelat_dossier_get( $id, 'phase' ), envelat_dead_phases(), true ) || ( $start && $start < $today ) ) {
			continue;
		}
		foreach ( envelat_dossier_get( $id, 'channels' ) as $row ) {
			if ( ! $row['done'] && $row['date'] && $row['date'] <= $limit ) {
				$rows[] = array( $row['date'], __( 'Publish', 'envelat-gestio' ), $row['name'], $id );
			}
		}
		foreach ( envelat_promo_waiting( $id ) as $row ) {
			if ( $row['due'] && $row['due'] <= $limit ) {
				$rows[] = array( $row['due'], __( 'Receive', 'envelat-gestio' ), $row['name'], $id );
			}
		}
	}
	sort( $rows );
	echo '<div class="wrap"><h1>' . esc_html__( 'Promotion: the next 30 days', 'envelat-gestio' ) . '</h1>';
	if ( ! $rows ) {
		echo '<div class="envelat-empty"><h2>' . esc_html__( 'Nothing pending', 'envelat-gestio' ) . '</h2><p>' . esc_html__( 'No material to publish or receive in the next 30 days. Add the channels and dates inside each proposal and they will show up here.', 'envelat-gestio' ) . '</p></div></div>';
		return;
	}
	echo '<table class="widefat striped" style="max-width:70em"><thead><tr><th>' . esc_html__( 'Date', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Action', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'What', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Proposal', 'envelat-gestio' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as list( $date, $action, $what, $id ) ) {
		echo '<tr><td>' . esc_html( envelat_date( 'D j M', "$date 12:00" ) ) . ( $date < $today ? ' <strong style="color:#b32d2e">' . esc_html__( 'Late', 'envelat-gestio' ) . '</strong>' : '' ) . '</td><td>' . esc_html( $action ) . '</td><td>' . esc_html( $what ) . '</td><td><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ) . '</a></td></tr>';
	}
	echo '</tbody></table></div>';
}

function envelat_promo_menu(): void {
	add_submenu_page( ENVELAT_MENU, __( 'Promotion', 'envelat-gestio' ), __( 'Promotion', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-promotion', 'envelat_promo_page' );
}
add_action( 'admin_menu', 'envelat_promo_menu' );
