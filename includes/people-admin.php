<?php
/**
 * Tauler de l'entitat: estat de cada persona i accions.
 */

defined( 'ABSPATH' ) || exit;

function envelat_access_url( string $token ): string {
	return add_query_arg( 'envelat_access', $token, home_url( '/' ) );
}

/** Hi ha nom d'entitat, correu i telèfon de contacte propis? Sense això no surt cap enllaç. */
function envelat_contact_ready(): bool {
	return '' !== (string) envelat_setting( 'org_name' ) && is_email( (string) envelat_setting( 'contact_email' ) ) && '' !== (string) envelat_setting( 'contact_phone' );
}

/** Envia un enllaç nou per correu (anul·la l'anterior). */
function envelat_send_link( int $person ): bool {
	$data = envelat_person( $person );
	// Qui rep el correu ha de poder preguntar a algú de veritat.
	if ( empty( $data['email'] ) || ! envelat_contact_ready() ) {
		return false;
	}
	$name     = envelat_brand()['name'];
	$previous = array( get_post_meta( $person, 'envelat_token_hash', true ), get_post_meta( $person, 'envelat_token_expires', true ) );
	$url      = envelat_access_url( envelat_token_create( $person ) );
	$brand  = envelat_brand();
	$sender = (string) wp_get_current_user()->display_name ?: $name;
	$word   = envelat_person_word( $person );
	$now    = current_datetime()->format( 'Y-m-d H:i' );
	$title  = '';
	$when   = '';
	// La primera activitat que encara no ha passat explica per què reben el correu.
	$events = array_filter( envelat_person_events( $person ), static fn( $id ) => (string) get_post_meta( $id, 'envelat_until', true ) >= $now );
	usort( $events, static fn( $a, $b ) => strcmp( (string) get_post_meta( $a, 'envelat_start', true ), (string) get_post_meta( $b, 'envelat_start', true ) ) );
	if ( $events ) {
		$title = (string) get_post_field( 'post_title', $events[0] );
		$when  = envelat_date( get_option( 'date_format' ), (string) get_post_meta( $events[0], 'envelat_start', true ) );
	}
	/* translators: 1: qui envia, 2: entitat. */
	$who = sprintf( __( 'Sent by %1$s, from %2$s.', 'envelat-gestio' ), $sender, $name );
	/* translators: 1: activitat, 2: data. */
	$why = $title ? sprintf( __( 'You get it because you take part in "%1$s", on %2$s.', 'envelat-gestio' ), $title, $when ) : '';
	/* translators: %s: nom de la persona. */
	$hello = sprintf( __( 'Hello, %s', 'envelat-gestio' ), $data['name'] );
	$intro = __( 'Check your details and see how we use them. It takes two minutes.', 'envelat-gestio' );
	$steps = array(
		__( 'Press the button below.', 'envelat-gestio' ),
		__( 'On the page, ask for the code. It will arrive in a second email.', 'envelat-gestio' ),
		__( 'Type the code and you are in.', 'envelat-gestio' ),
	);
	/* translators: %s: domini del web. */
	$note  = sprintf( __( 'The button takes you to %s. The link is only yours and works for 30 days. Do not forward it.', 'envelat-gestio' ), wp_parse_url( home_url(), PHP_URL_HOST ) );
	$never = __( 'We will never ask you for passwords, card numbers or payments.', 'envelat-gestio' );
	$doubt = $brand['phone']
		/* translators: %s: telèfon. */
		? sprintf( __( 'In doubt? Do not click: call us on %s, or reply to this email.', 'envelat-gestio' ), $brand['phone'] )
		: __( 'In doubt? Do not click: reply to this email and ask.', 'envelat-gestio' );

	$body  = '<div style="margin:0 0 16px;padding:10px 12px;border-left:5px solid ' . $brand['color'] . ';background:#f7f6f3;font-size:14px">' . esc_html( $who ) . ( $why ? '<br>' . esc_html( $why ) : '' ) . '</div>';
	$body .= envelat_word_box( $word, $sender ) . '<p>' . esc_html( $intro ) . '</p>' . envelat_steps( $steps ) . envelat_email_button( $url, __( 'Check my details', 'envelat-gestio' ) );
	$body .= '<p style="font-size:13px;color:#555">' . esc_html( $note ) . '</p><p style="font-size:13px;border-top:1px solid #ddd;padding-top:12px"><strong>' . esc_html( $never ) . '</strong><br>' . esc_html( $doubt ) . '</p>';
	$plain = implode( "\n\n", array_filter( array( $who . ' ' . $why, $hello, $word ? __( 'Our trust word', 'envelat-gestio' ) . ": $word" : '', $intro, "1. {$steps[0]}\n2. {$steps[1]}\n3. {$steps[2]}", $url, $note, "$never $doubt" ) ) );
	$subject = $title
		/* translators: 1: qui envia, 2: entitat, 3: activitat. */
		? sprintf( __( '%1$s (%2$s): check your details for "%3$s"', 'envelat-gestio' ), $sender, $name, $title )
		/* translators: 1: qui envia, 2: entitat. */
		: sprintf( __( '%1$s (%2$s): check your details', 'envelat-gestio' ), $sender, $name );
	if ( envelat_mail( $data['email'], $subject, $hello, $body, $plain ) ) {
		return true;
	}
	// No ha sortit: l'enllaç que ja tenia continua valent.
	update_post_meta( $person, 'envelat_token_hash', $previous[0] );
	update_post_meta( $person, 'envelat_token_expires', $previous[1] );
	return false;
}

/** Tot el que se'n guarda, sense claus ni codis. */
function envelat_export_person( int $person ): array {
	return array(
		'person'  => envelat_person( $person ),
		'events'  => array_map( static fn( $id ) => (string) get_post_field( 'post_title', $id ), envelat_person_events( $person ) ),
		'records' => envelat_records( $person ),
	);
}

/** Treu la persona de tot arreu. Els registres d'acceptació es conserven com a prova. */
function envelat_delete_person( int $person ): bool {
	if ( 'envelat_person' !== get_post_type( $person ) ) {
		return false;
	}
	foreach ( envelat_person_events( $person ) as $event ) {
		update_post_meta( $event, 'envelat_people', array_values( array_diff( envelat_event_people( $event ), array( $person ) ) ) );
	}
	return (bool) wp_delete_post( $person, true );
}

function envelat_erase_person( int $person ): bool {
	return current_user_can( ENVELAT_PEOPLE_CAP ) && envelat_delete_person( $person );
}

function envelat_person_action_allowed( int $person, string $nonce ): bool {
	return current_user_can( ENVELAT_PEOPLE_CAP ) && 'envelat_person' === get_post_type( $person ) && false !== wp_verify_nonce( $nonce, "envelat_person_$person" );
}

function envelat_person_columns( array $columns ): array {
	return array(
		'cb'             => $columns['cb'] ?? '',
		'title'          => __( 'Name', 'envelat-gestio' ),
		'envelat_kind'   => __( 'Kind', 'envelat-gestio' ),
		'envelat_phone'  => __( 'Phone', 'envelat-gestio' ),
		'envelat_email'  => __( 'Email', 'envelat-gestio' ),
		'envelat_status' => __( 'Data protection (GDPR)', 'envelat-gestio' ),
	);
}
add_filter( 'manage_envelat_person_posts_columns', 'envelat_person_columns' );

function envelat_person_column( string $column, int $id ): void {
	if ( 'envelat_kind' === $column ) {
		echo esc_html( envelat_person_kinds()[ envelat_person( $id )['kind'] ?? '' ] ?? '' );
	}
	// Els enllaços ja van escapats.
	if ( 'envelat_phone' === $column ) {
		echo envelat_phone_links( (string) ( envelat_person( $id )['phone'] ?? '' ) ) ?: '—'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( 'envelat_email' === $column ) {
		echo envelat_email_link( (string) ( envelat_person( $id )['email'] ?? '' ) ) ?: '—'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
	if ( 'envelat_status' !== $column ) {
		return;
	}
	echo esc_html( envelat_gdpr_summary( $id ) );
	$proposed = (string) get_post_meta( $id, 'envelat_email_proposed', true );
	if ( $proposed && envelat_person( $id )['email'] !== $proposed ) {
		/* translators: %s: adreça proposada. */
		echo '<br>' . esc_html( sprintf( __( 'Proposes the email %s', 'envelat-gestio' ), $proposed ) );
	}
	if ( get_post_meta( $id, 'envelat_erase_requested', true ) ) {
		echo '<br><strong>' . esc_html__( 'Deletion requested', 'envelat-gestio' ) . '</strong>';
	}
}
add_action( 'manage_envelat_person_posts_custom_column', 'envelat_person_column', 10, 2 );

/* Veure només els proveïdors, o qualsevol altra classe. */
function envelat_person_filter( string $type ): void {
	if ( 'envelat_person' !== $type ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
	$chosen = sanitize_key( $_GET['envelat_kind'] ?? '' );
	echo '<label class="screen-reader-text" for="envelat-kind">' . esc_html__( 'Kind', 'envelat-gestio' ) . '</label><select id="envelat-kind" name="envelat_kind"><option value="">' . esc_html__( 'All kinds', 'envelat-gestio' ) . '</option>';
	foreach ( envelat_person_kinds() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $chosen, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}
add_action( 'restrict_manage_posts', 'envelat_person_filter' );

function envelat_person_query( WP_Query $query ): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
	$kind = sanitize_key( $_GET['envelat_kind'] ?? '' );
	if ( is_admin() && $query->is_main_query() && 'envelat_person' === $query->get( 'post_type' ) && isset( envelat_person_kinds()[ $kind ] ) ) {
		$query->set( 'meta_query', array( array( 'key' => 'envelat_kind', 'value' => $kind ) ) );
	}
}
add_action( 'pre_get_posts', 'envelat_person_query' );

function envelat_person_row_actions( array $actions, WP_Post $post ): array {
	if ( 'envelat_person' !== $post->post_type || ! current_user_can( ENVELAT_PEOPLE_CAP ) ) {
		return $actions;
	}
	unset( $actions['inline hide-if-no-js'], $actions['view'] );
	$do = array(
		'send'   => __( 'Email the link', 'envelat-gestio' ),
		'link'   => __( 'Get the link', 'envelat-gestio' ),
		'revoke' => __( 'Revoke link', 'envelat-gestio' ),
		'export' => __( 'Export data', 'envelat-gestio' ),
		'erase'  => __( 'Erase', 'envelat-gestio' ),
	);
	foreach ( $do as $key => $label ) {
		$url             = wp_nonce_url( admin_url( "admin-post.php?action=envelat_person&do=$key&person=$post->ID" ), "envelat_person_$post->ID" );
		$confirm         = 'erase' === $key ? ' onclick="return confirm(\'' . esc_js( __( 'Erase this person for good?', 'envelat-gestio' ) ) . '\')"' : '';
		$actions[ $key ] = '<a href="' . esc_url( $url ) . '"' . $confirm . '>' . esc_html( $label ) . '</a>';
	}
	return $actions;
}
add_filter( 'post_row_actions', 'envelat_person_row_actions', 10, 2 );

/** Enllaç per enviar a mà: es crea en aquell moment i només es veu aquest cop. */
function envelat_show_link( int $person ): void {
	$data = envelat_person( $person );
	$url  = envelat_access_url( envelat_token_create( $person ) );
	$text = rawurlencode( $url );
	$body = '<p>' . esc_html__( 'Personal link, valid for 30 days. The previous one no longer works.', 'envelat-gestio' ) . '</p><p><input type="text" readonly value="' . esc_attr( $url ) . '" style="width:100%" aria-label="' . esc_attr__( 'Personal link', 'envelat-gestio' ) . '"></p><p>';
	$tel  = preg_replace( '/\D/', '', $data['phone'] );
	if ( $tel ) {
		$body .= '<a class="button" href="' . esc_url( 'https://wa.me/' . preg_replace( '/\D/', '', envelat_phone_format( $data['phone'] ) ) . "?text=$text" ) . '" rel="noopener noreferrer" target="_blank">WhatsApp</a> ';
	}
	$body .= '<a class="button" href="' . esc_url( "https://t.me/share/url?url=$text" ) . '" rel="noopener noreferrer" target="_blank">Telegram</a></p>';
	$body .= '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=envelat_person' ) ) . '">' . esc_html__( 'Back to the list', 'envelat-gestio' ) . '</a></p>';
	wp_die( $body, esc_html( $data['name'] ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escapat a sobre.
}

function envelat_handle_person(): void {
	$person = absint( $_GET['person'] ?? 0 );
	if ( ! envelat_person_action_allowed( $person, sanitize_key( $_GET['_wpnonce'] ?? '' ) ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat-gestio' ), 403 );
	}
	$do   = sanitize_key( $_GET['do'] ?? '' );
	$done = $do;
	if ( in_array( $do, array( 'send', 'link' ), true ) && ! envelat_contact_ready() ) {
		wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_person&envelat_done=contact' ) );
		exit;
	}
	if ( 'send' === $do && ! envelat_send_link( $person ) ) {
		$done = 'failed';
	} elseif ( 'revoke' === $do ) {
		envelat_token_revoke( $person );
	} elseif ( 'erase' === $do ) {
		envelat_erase_person( $person );
	} elseif ( 'link' === $do ) {
		envelat_show_link( $person );
		exit;
	} elseif ( 'export' === $do ) {
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( "Content-Disposition: attachment; filename=\"person-$person.json\"" );
		echo wp_json_encode( envelat_export_person( $person ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}
	wp_safe_redirect( admin_url( "edit.php?post_type=envelat_person&envelat_done=$done" ) );
	exit;
}
add_action( 'admin_post_envelat_person', 'envelat_handle_person' );

function envelat_person_notice(): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- només mostra un avís.
	$done  = sanitize_key( $_GET['envelat_done'] ?? '' );
	$texts = array(
		'send'   => array( 'success', __( 'Link sent.', 'envelat-gestio' ) ),
		'failed' => array( 'error', __( 'The link could not be sent. Check the email address and that the site can send mail.', 'envelat-gestio' ) ),
		'revoke' => array( 'success', __( 'Link revoked.', 'envelat-gestio' ) ),
		'contact' => array( 'error', __( 'Before sending links, fill in the organisation name, contact email and phone in Events, Settings.', 'envelat-gestio' ) ),
		'erase'  => array( 'success', __( 'Person erased. Acceptance records are kept.', 'envelat-gestio' ) ),
	);
	if ( isset( $texts[ $done ] ) ) {
		echo '<div class="notice notice-' . esc_attr( $texts[ $done ][0] ) . '"><p>' . esc_html( $texts[ $done ][1] ) . '</p></div>';
	}
}
add_action( 'admin_notices', 'envelat_person_notice' );
