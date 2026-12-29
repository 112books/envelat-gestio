<?php
/**
 * El perfil de cadascú, des del mòbil. La foto es desa petita a la fitxa de l'usuari:
 * no va a la mediateca, on qualsevol amb l'adreça la podria veure.
 */

defined( 'ABSPATH' ) || exit;

/** Una imatge de veritat i petita, com a text «data:»; '' si no ho és. */
function envelat_clean_photo( $value ): string {
	if ( ! is_string( $value ) || strlen( $value ) > 120000 || ! preg_match( '#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $value, $m ) ) {
		return '';
	}
	$size = @getimagesizefromstring( (string) base64_decode( $m[2], true ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return $size && "image/{$m[1]}" === $size['mime'] && $size[0] <= 600 && $size[1] <= 600 ? $value : '';
}

/** La foto o, si no n'hi ha, les inicials. */
function envelat_avatar( string $photo, string $name ): string {
	if ( $photo ) {
		return '<img class="avatar" src="' . esc_attr( $photo ) . '" alt="" width="56" height="56">';
	}
	$initials = implode( '', array_map( static fn( $w ) => mb_substr( $w, 0, 1 ), array_slice( preg_grep( '/^\p{L}/u', preg_split( '/\s+/', trim( $name ) ) ), 0, 2 ) ) );
	return '<span class="avatar" aria-hidden="true">' . esc_html( mb_strtoupper( $initials ) ) . '</span>';
}

/** Desa el perfil de qui ha entrat. @return string '' o el que cal corregir. */
function envelat_profile_save( array $input ): string {
	$user = wp_get_current_user();
	if ( ! $user->ID ) {
		return __( 'You are not allowed to do this.', 'envelat-gestio' );
	}
	$name = sanitize_text_field( $input['name'] ?? '' );
	if ( '' === $name ) {
		return __( 'Your name is needed.', 'envelat-gestio' );
	}
	$update = array( 'ID' => $user->ID, 'display_name' => $name );
	$email  = sanitize_email( $input['email'] ?? $user->user_email );
	if ( $email && $email !== $user->user_email ) {
		// Amb el correu es recupera la contrasenya: canviar-lo demana saber-la.
		if ( ! envelat_safe_address( $email ) || ! wp_check_password( (string) ( $input['password'] ?? '' ), $user->user_pass, $user->ID ) ) {
			return __( 'To change the email address, type your current password.', 'envelat-gestio' );
		}
		if ( email_exists( $email ) ) {
			return __( 'That email address belongs to another account.', 'envelat-gestio' );
		}
		$update['user_email'] = $email;
	}
	add_filter( 'send_email_change_email', '__return_true' );
	$saved = wp_update_user( wp_slash( $update ) );
	remove_filter( 'send_email_change_email', '__return_true' );
	if ( is_wp_error( $saved ) ) {
		return $saved->get_error_message();
	}
	$fields = array(
		'nickname'         => sanitize_text_field( $input['nick'] ?? '' ),
		'envelat_phone'    => envelat_phone_format( sanitize_text_field( $input['phone'] ?? '' ) ),
		'envelat_whatsapp' => envelat_phone_format( sanitize_text_field( $input['whatsapp'] ?? '' ) ),
		// Nom d'usuari de Telegram, sense arrova.
		'envelat_telegram' => preg_match( '/^@?([A-Za-z0-9_]{4,32})$/', trim( (string) ( $input['telegram'] ?? '' ) ), $m ) ? $m[1] : '',
	);
	foreach ( $fields as $key => $value ) {
		update_user_meta( $user->ID, $key, wp_slash( $value ) );
	}
	$photo = envelat_clean_photo( $input['photo'] ?? '' );
	if ( $photo ) {
		update_user_meta( $user->ID, 'envelat_photo', $photo );
	} elseif ( ! empty( $input['remove_photo'] ) ) {
		delete_user_meta( $user->ID, 'envelat_photo' );
	}
	return '';
}

function envelat_profile_url(): string {
	return add_query_arg( 'profile', 1, envelat_day_url() );
}

/** El contingut de la pàgina de perfil. */
function envelat_profile_page( string $message = '', bool $ok = false ): string {
	$user  = wp_get_current_user();
	$get   = static fn( string $key ) => (string) get_user_meta( $user->ID, $key, true );
	$nick  = $get( 'nickname' );
	$field = static fn( string $name, string $label, string $value, string $type = 'text', string $attr = '' ) => '<label>' . esc_html( $label ) . '<input type="' . $type . '" name="' . $name . '" value="' . esc_attr( $value ) . '" ' . $attr . '></label>';
	$out   = '<p><a href="' . esc_url( envelat_day_url() ) . '">&lsaquo; ' . esc_html__( 'All my events', 'envelat-gestio' ) . '</a></p><h1>' . esc_html__( 'My profile', 'envelat-gestio' ) . '</h1>';
	$out  .= $message ? '<p class="notice ' . ( $ok ? 'ok' : 'error' ) . '" role="' . ( $ok ? 'status' : 'alert' ) . '">' . esc_html( $message ) . '</p>' : '';
	$out  .= '<p>' . esc_html__( 'What you write here is what the rest of the team sees on the event day, to recognise you and get in touch. Only people with access see it.', 'envelat-gestio' ) . '</p>';
	$out  .= '<form method="post" class="profile" action="' . esc_url( envelat_profile_url() ) . '">' . wp_nonce_field( 'envelat_profile', 'envelat_profile_nonce', false, false );
	$out  .= '<div class="photo">' . envelat_avatar( $get( 'envelat_photo' ), $user->display_name ) . '<label class="pick">' . esc_html__( 'Take or choose a photo', 'envelat-gestio' ) . '<input type="file" accept="image/*" capture="user" data-photo></label></div><input type="hidden" name="photo" value="">';
	// El botó només apareix si l'aparell deixa usar la càmera (també la del portàtil).
	$out  .= '<div class="camera" hidden><button type="button" class="call alt" data-camera-open>' . esc_html__( 'Use the camera', 'envelat-gestio' ) . '</button><div class="view" hidden><video playsinline muted aria-label="' . esc_attr__( 'Camera preview', 'envelat-gestio' ) . '"></video><button type="button" class="btn" data-camera-shot>' . esc_html__( 'Take the photo', 'envelat-gestio' ) . '</button><button type="button" class="call alt" data-camera-close>' . esc_html__( 'Cancel', 'envelat-gestio' ) . '</button></div><p role="alert" class="camera-error" hidden>' . esc_html__( 'The camera cannot be used. Allow it in the browser or choose a photo from the device.', 'envelat-gestio' ) . '</p></div>';
	$out  .= $get( 'envelat_photo' ) ? '<label class="ck"><input type="checkbox" name="remove_photo" value="1"><span>' . esc_html__( 'Remove the photo', 'envelat-gestio' ) . '</span></label>' : '';
	$out  .= $field( 'name', __( 'Name', 'envelat-gestio' ), $user->display_name, 'text', 'required autocomplete="name"' );
	$out  .= $field( 'nick', __( 'Nickname, if people know you by it', 'envelat-gestio' ), $nick === $user->user_login ? '' : $nick );
	$out  .= $field( 'phone', __( 'Phone', 'envelat-gestio' ), $get( 'envelat_phone' ), 'tel', 'autocomplete="tel"' );
	$out  .= $field( 'whatsapp', __( 'WhatsApp, only if it is another number', 'envelat-gestio' ), $get( 'envelat_whatsapp' ), 'tel' );
	$out  .= $field( 'telegram', __( 'Telegram user name (without it, your phone is used)', 'envelat-gestio' ), $get( 'envelat_telegram' ) );
	$out  .= $field( 'email', __( 'Email', 'envelat-gestio' ), $user->user_email, 'email', 'autocomplete="email"' );
	$out  .= $field( 'password', __( 'Current password, only to change the email', 'envelat-gestio' ), '', 'password', 'autocomplete="current-password"' );
	return $out . '<button type="submit" class="btn">' . esc_html__( 'Save my profile', 'envelat-gestio' ) . '</button></form>';
}
