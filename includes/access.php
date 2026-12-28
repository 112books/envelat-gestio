<?php
/**
 * Enllaç personal, codi per correu i sessió.
 */

defined( 'ABSPATH' ) || exit;

/** Crea un enllaç nou (anul·la l'anterior). Només se'n desa el resum. */
function envelat_token_create( int $person ): string {
	$token = bin2hex( random_bytes( 32 ) );
	update_post_meta( $person, 'envelat_token_hash', hash( 'sha256', $token ) );
	update_post_meta( $person, 'envelat_token_expires', time() + 30 * DAY_IN_SECONDS );
	return $token;
}

/** Persona d'un enllaç vàlid, o 0. */
function envelat_token_person( string $token ): int {
	if ( ! preg_match( '/^[0-9a-f]{64}$/', $token ) ) {
		return 0;
	}
	$found = get_posts(
		array(
			'post_type'      => 'envelat_person',
			'post_status'    => 'private',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => 'envelat_token_hash',
			'meta_value'     => hash( 'sha256', $token ),
		)
	);
	return $found && (int) get_post_meta( $found[0], 'envelat_token_expires', true ) > time() ? (int) $found[0] : 0;
}

function envelat_token_revoke( int $person ): void {
	delete_post_meta( $person, 'envelat_token_hash' );
	delete_post_meta( $person, 'envelat_token_expires' );
}

function envelat_code_hash( int $person, string $code ): string {
	return hash_hmac( 'sha256', "$person:$code", wp_salt( 'auth' ) );
}

/** Reserva l'enviament en un sol pas a la base de dades: un per minut encara que arribin peticions alhora. */
function envelat_claim_send( int $person ): bool {
	global $wpdb;
	add_post_meta( $person, 'envelat_code_sent', 0, true );
	$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = %d WHERE post_id = %d AND meta_key = 'envelat_code_sent' AND meta_value + 0 <= %d", time(), $person, time() - MINUTE_IN_SECONDS ) );
	wp_cache_delete( $person, 'post_meta' );
	return 1 === $claimed;
}

/** Envia un codi de 6 xifres a la persona (o a l'adreça nova que vol confirmar). */
function envelat_code_send( int $person, string $email = '' ): bool {
	$email = $email ? sanitize_email( $email ) : ( envelat_person( $person )['email'] ?? '' );
	if ( ! $email || ! envelat_claim_send( $person ) ) {
		return false;
	}
	// Deu codis al dia: sense límit es podrien provar milers de combinacions.
	$day   = (array) ( get_post_meta( $person, 'envelat_code_day', true ) ?: array() );
	$count = ( $day['date'] ?? '' ) === gmdate( 'Y-m-d' ) ? (int) $day['count'] : 0;
	if ( $count >= 10 ) {
		return false;
	}
	$code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	$name = envelat_brand()['name'];
	/* translators: 1: codi de sis xifres, 2: entitat. */
	$subject = sprintf( __( '%1$s is your code for %2$s', 'envelat-gestio' ), $code, $name );
	$intro   = __( 'Type it in the page you have open.', 'envelat-gestio' );
	$note    = __( 'It is valid for 10 minutes. If you did not ask for it, do nothing: without your email nobody can get in.', 'envelat-gestio' );
	$body    = '<p>' . esc_html( $intro ) . '</p><p style="margin:16px 0;padding:18px 0;text-align:center;background:#ecebe7;font:bold 40px monospace;letter-spacing:8px">' . esc_html( $code ) . '</p><p style="font-size:13px;color:#555">' . esc_html( $note ) . '</p>';
	if ( ! envelat_mail( $email, $subject, __( 'Your code', 'envelat-gestio' ), $body, "$intro\n\n$code\n\n$note" ) ) {
		delete_post_meta( $person, 'envelat_code_sent' );
		return false;
	}
	update_post_meta( $person, 'envelat_code', envelat_code_hash( $person, $code ) );
	update_post_meta( $person, 'envelat_code_email', wp_slash( $email ) );
	update_post_meta( $person, 'envelat_code_expires', time() + 10 * MINUTE_IN_SECONDS );
	update_post_meta( $person, 'envelat_code_tries', 0 );
	update_post_meta(
		$person,
		'envelat_code_day',
		array(
			'date'  => gmdate( 'Y-m-d' ),
			'count' => $count + 1,
		)
	);
	return true;
}

/** Comprova el codi: un sol ús i cinc intents. */
function envelat_code_check( int $person, string $code ): bool {
	global $wpdb;
	$hash = (string) get_post_meta( $person, 'envelat_code', true );
	if ( ! $hash || (int) get_post_meta( $person, 'envelat_code_expires', true ) < time() ) {
		return false;
	}
	// L'intent es gasta abans de comparar: peticions paral·leles no en poden fer més de cinc.
	$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 1 WHERE post_id = %d AND meta_key = 'envelat_code_tries' AND meta_value + 0 < 5", $person ) );
	wp_cache_delete( $person, 'post_meta' );
	if ( 1 !== $claimed || ! hash_equals( $hash, envelat_code_hash( $person, trim( $code ) ) ) ) {
		return false;
	}
	delete_post_meta( $person, 'envelat_code' );
	delete_post_meta( $person, 'envelat_code_sent' );
	return true;
}

function envelat_session_sign( int $person, int $expires ): string {
	// Depèn de l'enllaç vigent: en revocar-lo, la sessió cau.
	return hash_hmac( 'sha256', "$person|$expires|" . get_post_meta( $person, 'envelat_token_hash', true ), wp_salt( 'auth' ) );
}

function envelat_session_value( int $person ): string {
	$expires = time() + HOUR_IN_SECONDS;
	return "$person|$expires|" . envelat_session_sign( $person, $expires );
}

function envelat_session_person( string $value ): int {
	$parts = explode( '|', $value );
	if ( 3 !== count( $parts ) ) {
		return 0;
	}
	list( $person, $expires, $sign ) = $parts;
	$person  = (int) $person;
	$expires = (int) $expires;
	if ( $expires < time() || ! get_post_meta( $person, 'envelat_token_hash', true ) || ! hash_equals( envelat_session_sign( $person, $expires ), $sign ) ) {
		return 0;
	}
	return envelat_person( $person ) ? $person : 0;
}
