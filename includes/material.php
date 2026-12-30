<?php
/**
 * El material de difusió que es demana: un catàleg amb mides estàndard per marcar, peces pròpies
 * de l'entitat i l'enviament de la petició a qui organitza.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Les mides són les habituals de cada canal el 2026. Les plataformes les canvien: la llista es pot
 * ampliar amb peces pròpies i amb el filtre envelat_material_catalogue.
 *
 * @return array<string,array{group:string,name:string,width:int,height:int,unit:string,ppi:int,formats:string}>
 */
function envelat_material_catalogue(): array {
	$piece  = static fn( string $group, string $name, int $width, int $height, string $unit, int $ppi, string $formats ) => compact( 'group', 'name', 'width', 'height', 'unit', 'ppi', 'formats' );
	$web    = __( 'Website', 'envelat-gestio' );
	$print  = __( 'Printed material', 'envelat-gestio' );
	$screen = __( 'Screens and mail', 'envelat-gestio' );
	$files  = __( 'Texts, photographs and logos', 'envelat-gestio' );
	$list   = array(
		'web_event'        => $piece( $web, __( 'Event image for the website', 'envelat-gestio' ), 1080, 1350, 'px', 0, 'JPG, PNG, WebP' ),
		'web_wide'         => $piece( $web, __( 'Wide image for the front page', 'envelat-gestio' ), 1920, 575, 'px', 0, 'JPG, PNG, WebP' ),
		'web_share'        => $piece( $web, __( 'Image shown when the page is shared', 'envelat-gestio' ), 1200, 630, 'px', 0, 'JPG, PNG' ),
		'poster_a3'        => $piece( $print, __( 'Poster A3', 'envelat-gestio' ), 297, 420, 'mm', 300, 'PDF, JPG' ),
		'poster_a4'        => $piece( $print, __( 'Poster A4', 'envelat-gestio' ), 210, 297, 'mm', 300, 'PDF, JPG' ),
		'poster_a2'        => $piece( $print, __( 'Poster A2', 'envelat-gestio' ), 420, 594, 'mm', 300, 'PDF' ),
		'flyer_a6'         => $piece( $print, __( 'Flyer A6', 'envelat-gestio' ), 105, 148, 'mm', 300, 'PDF' ),
		'instagram_post'   => $piece( 'Instagram', __( 'Instagram · post', 'envelat-gestio' ), 1080, 1350, 'px', 0, 'JPG, PNG' ),
		'instagram_square' => $piece( 'Instagram', __( 'Instagram · square post', 'envelat-gestio' ), 1080, 1080, 'px', 0, 'JPG, PNG' ),
		'instagram_story'  => $piece( 'Instagram', __( 'Instagram · story', 'envelat-gestio' ), 1080, 1920, 'px', 0, 'JPG, PNG' ),
		'instagram_reel'   => $piece( 'Instagram', __( 'Instagram · reel', 'envelat-gestio' ), 1080, 1920, 'px', 0, 'MP4, MOV' ),
		'facebook_post'    => $piece( __( 'Other networks', 'envelat-gestio' ), __( 'Facebook · post', 'envelat-gestio' ), 1080, 1350, 'px', 0, 'JPG, PNG' ),
		'facebook_event'   => $piece( __( 'Other networks', 'envelat-gestio' ), __( 'Facebook · event cover', 'envelat-gestio' ), 1920, 1005, 'px', 0, 'JPG, PNG' ),
		'tiktok'           => $piece( __( 'Other networks', 'envelat-gestio' ), __( 'TikTok · video', 'envelat-gestio' ), 1080, 1920, 'px', 0, 'MP4, MOV' ),
		'youtube'          => $piece( __( 'Other networks', 'envelat-gestio' ), __( 'YouTube · thumbnail', 'envelat-gestio' ), 1280, 720, 'px', 0, 'JPG, PNG' ),
		'messaging'        => $piece( __( 'Other networks', 'envelat-gestio' ), __( 'WhatsApp or Telegram image', 'envelat-gestio' ), 1080, 1080, 'px', 0, 'JPG, PNG' ),
		'venue_screen'     => $piece( $screen, __( 'Screen at the venue', 'envelat-gestio' ), 1920, 1080, 'px', 0, 'JPG, PNG, MP4' ),
		'newsletter'       => $piece( $screen, __( 'Newsletter header', 'envelat-gestio' ), 1200, 600, 'px', 0, 'JPG, PNG' ),
		'text_short'       => $piece( $files, __( 'Short text (two lines)', 'envelat-gestio' ), 0, 0, '', 0, __( 'plain text or DOCX', 'envelat-gestio' ) ),
		'text_long'        => $piece( $files, __( 'Long text (up to 1,500 characters)', 'envelat-gestio' ), 0, 0, '', 0, __( 'plain text or DOCX', 'envelat-gestio' ) ),
		'photos'           => $piece( $files, __( 'Photographs, at least 3,000 px on the long side, with the author', 'envelat-gestio' ), 0, 0, '', 0, 'JPG, TIFF' ),
		'logos'            => $piece( $files, __( 'Logos of organisers and partners, transparent background', 'envelat-gestio' ), 0, 0, '', 0, 'SVG, PDF, PNG' ),
	);
	foreach ( (array) get_option( 'envelat_material_custom', array() ) as $key => $own ) {
		$list[ $key ] = array( 'group' => __( 'Our own pieces', 'envelat-gestio' ) ) + (array) $own;
	}
	return (array) apply_filters( 'envelat_material_catalogue', $list );
}

/** «1080 × 1920 px · vertical · JPG, PNG». Sense mides, només els formats. */
function envelat_piece_spec( array $piece ): string {
	$parts = array();
	if ( $piece['width'] && $piece['height'] ) {
		$parts[] = $piece['width'] . ' × ' . $piece['height'] . ' ' . $piece['unit'];
		if ( $piece['ppi'] ) {
			$parts[] = $piece['ppi'] . ' ' . __( 'ppi', 'envelat-gestio' );
		}
		if ( $piece['width'] === $piece['height'] ) {
			$parts[] = __( 'square', 'envelat-gestio' );
		} else {
			$parts[] = $piece['width'] < $piece['height'] ? __( 'vertical', 'envelat-gestio' ) : __( 'horizontal', 'envelat-gestio' );
		}
	}
	if ( $piece['formats'] ) {
		$parts[] = $piece['formats'];
	}
	return implode( ' · ', $parts );
}

/** @return string[] les peces que l'entitat demana sempre. */
function envelat_material_preferred(): array {
	return array_values( array_map( 'strval', (array) get_option( 'envelat_material_preferred', array() ) ) );
}

/** Una peça escrita a mà, o null si no té nom. */
function envelat_material_custom_piece( array $input ): ?array {
	$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
	if ( '' === $name ) {
		return null;
	}
	$unit = in_array( $input['unit'] ?? '', array( 'px', 'mm', 'cm' ), true ) ? $input['unit'] : 'px';
	return array(
		'name'    => $name,
		'width'   => min( 100000, absint( $input['width'] ?? 0 ) ),
		'height'  => min( 100000, absint( $input['height'] ?? 0 ) ),
		'unit'    => $unit,
		'ppi'     => min( 2400, absint( $input['ppi'] ?? 0 ) ),
		'formats' => sanitize_text_field( (string) ( $input['formats'] ?? '' ) ),
	);
}

/** Afegeix a la llista de la proposta el que s'ha marcat, només si s'ha premut «Afegeix». */
function envelat_material_pick( int $id, array $input ): void {
	if ( empty( $input['pick_add'] ) ) {
		return;
	}
	$catalogue = envelat_material_catalogue();
	$chosen    = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $input['pick'] ?? array() ) ), array_keys( $catalogue ) ) );
	$pieces    = array_map( static fn( $key ) => $catalogue[ $key ], $chosen );
	$own       = envelat_material_custom_piece( (array) ( $input['custom'] ?? array() ) );
	if ( $own ) {
		$pieces[] = $own;
	}
	if ( ! empty( $input['pick_remember'] ) ) {
		if ( $own ) {
			$key             = 'own_' . substr( md5( $own['name'] ), 0, 8 );
			$saved           = (array) get_option( 'envelat_material_custom', array() );
			$saved[ $key ]   = $own;
			$chosen[]        = $key;
			update_option( 'envelat_material_custom', $saved, false );
		}
		update_option( 'envelat_material_preferred', array_values( array_unique( $chosen ) ), false );
	}
	$material = envelat_dossier_get( $id, 'material' );
	$start    = envelat_dossier_get( $id, 'start' );
	foreach ( $pieces as $piece ) {
		if ( ! in_array( $piece['name'], array_column( $material, 'name' ), true ) ) {
			$material[] = array( 'name' => $piece['name'], 'format' => envelat_piece_spec( $piece ), 'due' => envelat_promo_date( $start, 30 ), 'state' => 'pending', 'organiser' => true );
		}
	}
	if ( $material ) {
		update_post_meta( $id, 'envelat_d_material', wp_slash( envelat_material_clean( $material ) ) );
	}
}

/** Envia la petició del que falta i ho marca com a demanat. $message buit: el text preparat. */
function envelat_material_send( int $id, string $to, string $message ): bool {
	$to      = trim( $to );
	$message = trim( $message ) ?: envelat_promo_message( $id );
	if ( '' === $message || ! envelat_safe_address( $to ) ) {
		return false;
	}
	/* translators: %s: títol de l'esdeveniment. */
	$subject = sprintf( __( 'Material for "%s"', 'envelat-gestio' ), html_entity_decode( (string) get_post_field( 'post_title', $id, 'raw' ), ENT_QUOTES, 'UTF-8' ) );
	$body    = '<p>' . nl2br( esc_html( $message ) ) . '</p>';
	if ( ! envelat_mail( $to, $subject, $subject, $body, $message, __( 'Promotion', 'envelat-gestio' ) ) ) {
		return false;
	}
	$material = envelat_dossier_get( $id, 'material' );
	foreach ( $material as &$row ) {
		if ( $row['organiser'] && 'pending' === $row['state'] ) {
			$row['state'] = 'asked';
		}
	}
	unset( $row );
	update_post_meta( $id, 'envelat_d_material', wp_slash( $material ) );
	update_post_meta( $id, 'envelat_d_asked', array( 'to' => $to, 'date' => current_time( 'Y-m-d H:i' ) ) );
	return true;
}

/** El catàleg per marcar, a la capsa de Promoció. */
function envelat_material_picker( int $id ): void {
	$preferred = envelat_material_preferred();
	$listed    = array_column( envelat_dossier_get( $id, 'material' ), 'name' );
	$groups    = array();
	foreach ( envelat_material_catalogue() as $key => $piece ) {
		$groups[ $piece['group'] ][ $key ] = $piece;
	}
	echo '<details class="envelat-picker"' . ( $listed ? '' : ' open' ) . '><summary>' . esc_html__( 'Choose what to ask for', 'envelat-gestio' ) . '</summary><div class="envelat-pieces">';
	foreach ( $groups as $group => $pieces ) {
		echo '<fieldset><legend>' . esc_html( $group ) . '</legend>';
		foreach ( $pieces as $key => $piece ) {
			$has = in_array( $piece['name'], $listed, true );
			echo '<label><input type="checkbox" name="envelat_d[pick][]" value="' . esc_attr( $key ) . '"' . checked( $has || ( ! $listed && in_array( $key, $preferred, true ) ), true, false ) . disabled( $has, true, false ) . '><span>' . esc_html( $piece['name'] ) . ( in_array( $key, $preferred, true ) ? ' <abbr title="' . esc_attr__( 'One of your usual pieces', 'envelat-gestio' ) . '">★</abbr>' : '' ) . '<small>' . esc_html( envelat_piece_spec( $piece ) ) . '</small></span></label>';
		}
		echo '</fieldset>';
	}
	echo '</div><fieldset class="envelat-own"><legend>' . esc_html__( 'Another size', 'envelat-gestio' ) . '</legend>';
	$field = static function ( string $label, string $name, string $type = 'number' ) {
		echo '<label>' . esc_html( $label ) . '<input type="' . esc_attr( $type ) . '" name="envelat_d[custom][' . esc_attr( $name ) . ']"' . ( 'number' === $type ? ' min="0"' : '' ) . '></label>';
	};
	$field( __( 'What', 'envelat-gestio' ), 'name', 'text' );
	$field( __( 'Width', 'envelat-gestio' ), 'width' );
	$field( __( 'Height', 'envelat-gestio' ), 'height' );
	echo '<label>' . esc_html__( 'Unit', 'envelat-gestio' ) . '<select name="envelat_d[custom][unit]"><option>px</option><option>mm</option><option>cm</option></select></label>';
	$field( __( 'Resolution (ppi)', 'envelat-gestio' ), 'ppi' );
	$field( __( 'File formats', 'envelat-gestio' ), 'formats', 'text' );
	echo '</fieldset><p><button type="submit" class="button button-primary" name="envelat_d[pick_add]" value="1">' . esc_html__( 'Add to the list and save', 'envelat-gestio' ) . '</button> <label><input type="checkbox" name="envelat_d[pick_remember]" value="1"> ' . esc_html__( 'Remember this choice as our usual one', 'envelat-gestio' ) . '</label></p></details>';
}

/** La petició: a qui, amb quin text i el botó d'enviar. */
function envelat_material_request( int $id ): void {
	$message = envelat_promo_message( $id );
	$asked   = get_post_meta( $id, 'envelat_d_asked', true );
	if ( $asked ) {
		/* translators: 1: date, 2: email address. */
		echo '<p class="envelat-asked">' . esc_html( sprintf( __( 'Last request sent on %1$s to %2$s.', 'envelat-gestio' ), envelat_date( 'j F, H:i', $asked['date'] ), $asked['to'] ) ) . '</p>';
	}
	if ( '' === $message ) {
		return;
	}
	echo '<div class="envelat-request"><h3>' . esc_html__( 'Ask the organiser for it', 'envelat-gestio' ) . '</h3><p><label>' . esc_html__( 'Recipient', 'envelat-gestio' ) . ' <input type="email" class="regular-text" name="envelat_d[request_to]" value="' . esc_attr( (string) envelat_dossier_get( $id, 'org_email' ) ) . '"></label></p><p><label>' . esc_html__( 'Message (you can change it)', 'envelat-gestio' ) . '<br><textarea class="large-text" rows="10" name="envelat_d[request_text]">' . esc_textarea( $message ) . '</textarea></label></p><p><button type="submit" class="button button-primary" name="envelat_d[send_request]" value="1">' . esc_html__( 'Send the request by email', 'envelat-gestio' ) . '</button></p></div>';
}
