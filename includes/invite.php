<?php
/**
 * Donar accés a l'equip: un correu amb el QR de la pantalla del dia i, si cal, l'enllaç per posar la contrasenya.
 * Les contrasenyes no s'envien mai.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/vendor/qrcode.php';

/** @return array<int,bool[]> files de mòduls; cert és fosc. */
function envelat_qr_matrix( string $text ): array {
	$qr   = \Envelat\QR\QRCode::getMinimumQRCode( $text, ENVELAT_QR_ERROR_CORRECT_LEVEL_M );
	$size = $qr->getModuleCount();
	$rows = array();
	for ( $row = 0; $row < $size; $row++ ) {
		for ( $col = 0; $col < $size; $col++ ) {
			$rows[ $row ][ $col ] = (bool) $qr->isDark( $row, $col );
		}
	}
	return $rows;
}

/** PNG en escala de grisos escrit a mà: no depèn de cap extensió d'imatges. */
function envelat_qr_png( string $text, int $scale = 6, int $margin = 4 ): string {
	$matrix = envelat_qr_matrix( $text );
	$side   = ( count( $matrix ) + 2 * $margin ) * $scale;
	$blank  = str_repeat( "\xFF", $margin * $scale );
	$white  = "\0" . str_repeat( "\xFF", $side );
	$data   = str_repeat( $white, $margin * $scale );
	foreach ( $matrix as $row ) {
		$line = "\0" . $blank;
		foreach ( $row as $dark ) {
			$line .= str_repeat( $dark ? "\0" : "\xFF", $scale );
		}
		$data .= str_repeat( $line . $blank, $scale );
	}
	$data .= str_repeat( $white, $margin * $scale );
	$chunk = static fn( string $type, string $body ) => pack( 'N', strlen( $body ) ) . $type . $body . pack( 'N', crc32( $type . $body ) );
	return "\x89PNG\r\n\x1a\n" . $chunk( 'IHDR', pack( 'NNCCCCC', $side, $side, 8, 0, 0, 0, 0 ) ) . $chunk( 'IDAT', gzcompress( $data ) ) . $chunk( 'IEND', '' );
}

/** El mateix codi per a pantalla i impressió. */
function envelat_qr_svg( string $text, int $width = 220 ): string {
	$matrix = envelat_qr_matrix( $text );
	$side   = count( $matrix ) + 8;
	$path   = '';
	foreach ( $matrix as $y => $row ) {
		foreach ( $row as $x => $dark ) {
			$path .= $dark ? 'M' . ( $x + 4 ) . ' ' . ( $y + 4 ) . 'h1v1h-1z' : '';
		}
	}
	return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $side . ' ' . $side . '" width="' . $width . '" height="' . $width . '" role="img" aria-label="' . esc_attr__( 'QR code of the event day screen', 'envelat-gestio' ) . '"><rect width="100%" height="100%" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
}

/** Envia l'accés a algú de l'equip. Fals si no es pot o no se'n té permís. */
function envelat_invite_send( int $user_id ): bool {
	$user = get_userdata( $user_id );
	if ( ! $user || ! current_user_can( ENVELAT_DOSSIER_CAP ) || ! ( user_can( $user, 'envelat_day' ) || envelat_day_is_boss( $user_id ) ) ) {
		return false;
	}
	if ( ! envelat_safe_address( $user->user_email ) ) {
		return false;
	}
	$org = envelat_brand()['name'];
	$url = envelat_day_url();
	/* translators: %s: entitat. */
	$title = sprintf( __( 'Your access for event days at %s', 'envelat-gestio' ), $org );
	$intro = __( 'On event days, use your phone to see the timetable, call the team, count the public and note incidents.', 'envelat-gestio' );
	// Només l'encarregat de sala ha de triar contrasenya: la resta ja té el seu compte.
	$new   = array( 'envelat_room' ) === array_values( $user->roles );
	$qr    = '<p style="text-align:center"><img src="cid:envelat-qr" alt="' . esc_attr__( 'QR code of the event day screen', 'envelat-gestio' ) . '" width="200" height="200"></p>';
	$head  = static fn( string $text ) => '<h2 style="margin:22px 0 6px;font-size:19px">' . esc_html( $text ) . '</h2>';
	$body  = '<p>' . esc_html( $intro ) . '</p>';
	$plain = "$title\n\n$intro\n";
	if ( $new ) {
		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) {
			return false;
		}
		$reset = network_site_url( "wp-login.php?action=rp&key=$key&login=" . rawurlencode( $user->user_login ), 'login' );
		$first = __( '1. First, choose your password', 'envelat-gestio' );
		$note  = __( 'You do not have a password yet. This button lets you choose it. It works for 24 hours; after that use "Lost your password?" on the login page. Do not forward this email.', 'envelat-gestio' );
		$body .= $head( $first ) . '<p>' . esc_html( $note ) . '</p>' . envelat_email_button( $reset, __( 'Choose my password', 'envelat-gestio' ) );
		$plain .= "\n$first\n$note\n$reset\n";
	}
	$second = $new ? __( '2. Then, open the event day screen', 'envelat-gestio' ) : __( 'Open the event day screen', 'envelat-gestio' );
	$steps  = array(
		__( 'Scan this code with your phone camera, or tap the button.', 'envelat-gestio' ),
		/* translators: %s: nom d'usuari. */
		sprintf( $new ? __( 'Log in with your user name, %s, and the password you have just chosen.', 'envelat-gestio' ) : __( 'Log in with your user name: %s', 'envelat-gestio' ), $user->user_login ),
		__( 'Open it once with coverage: afterwards it also works without.', 'envelat-gestio' ),
	);
	$body  .= $head( $second ) . envelat_steps( $steps ) . $qr . envelat_email_button( $url, __( 'Open the event day screen', 'envelat-gestio' ) );
	$plain .= "\n$second\n" . implode( "\n", $steps ) . "\n$url\n";

	$png   = envelat_qr_png( $url );
	$embed = static function ( $mailer ) use ( $png ) {
		$mailer->addStringEmbeddedImage( $png, 'envelat-qr', 'qr.png', 'base64', 'image/png' );
	};
	add_action( 'phpmailer_init', $embed );
	$sent = envelat_mail( $user->user_email, $title, $title, $body, $plain, __( 'Event day', 'envelat-gestio' ) );
	remove_action( 'phpmailer_init', $embed );
	if ( $sent ) {
		update_user_meta( $user_id, 'envelat_invited', current_datetime()->format( 'Y-m-d H:i' ) );
	}
	return $sent;
}

/** @return int|WP_Error l'encarregat de sala nou, ja convidat. */
function envelat_invite_add( string $name, string $email, string $phone ) {
	if ( ! current_user_can( 'create_users' ) ) {
		return new WP_Error( 'envelat_forbidden', __( 'You are not allowed to do this.', 'envelat-gestio' ) );
	}
	$name  = sanitize_text_field( $name );
	$email = sanitize_email( $email );
	if ( '' === $name || ! envelat_safe_address( $email ) ) {
		return new WP_Error( 'envelat_fields', __( 'A name and a valid email address are needed.', 'envelat-gestio' ) );
	}
	if ( email_exists( $email ) ) {
		return new WP_Error( 'envelat_exists', __( 'There is already a user with this address. Send them the access from the list.', 'envelat-gestio' ) );
	}
	$base  = sanitize_user( remove_accents( strtolower( str_replace( ' ', '.', $name ) ) ), true ) ?: 'sala';
	$login = $base;
	for ( $i = 2; username_exists( $login ); $i++ ) {
		$login = $base . $i;
	}
	$id = wp_insert_user(
		wp_slash(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 32 ),
				'user_email'   => $email,
				'display_name' => $name,
				'first_name'   => $name,
				'role'         => 'envelat_room',
			)
		)
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	if ( '' !== trim( $phone ) ) {
		update_user_meta( $id, 'envelat_phone', envelat_phone_format( sanitize_text_field( $phone ) ) );
	}
	envelat_invite_send( $id );
	return (int) $id;
}

function envelat_invite_menu(): void {
	add_submenu_page( 'edit.php?post_type=envelat_event', __( 'Team access', 'envelat-gestio' ), __( 'Team access', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-team', 'envelat_invite_page' );
}
add_action( 'admin_menu', 'envelat_invite_menu' );

function envelat_invite_page(): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		return;
	}
	$action = static function ( string $do ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline"><input type="hidden" name="action" value="envelat_invite"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		wp_nonce_field( 'envelat_invite' );
	};
	echo '<div class="wrap"><h1>' . esc_html__( 'Team access', 'envelat-gestio' ) . '</h1>';
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria quin avís es mostra.
	$result = sanitize_key( $_GET['result'] ?? '' );
	if ( $result ) {
		$messages = array(
			'sent'   => __( 'Access sent.', 'envelat-gestio' ),
			'failed' => __( 'It could not be sent. Check the email address and that the site can send mail.', 'envelat-gestio' ),
			'fields' => __( 'A name and a valid email address are needed.', 'envelat-gestio' ),
			'exists' => __( 'There is already a user with this address. Send them the access from the list.', 'envelat-gestio' ),
		);
		if ( isset( $messages[ $result ] ) ) {
			echo '<div class="notice notice-' . ( 'sent' === $result ? 'success' : 'error' ) . '"><p>' . esc_html( $messages[ $result ] ) . '</p></div>';
		}
	}
	echo '<p>' . esc_html__( 'Each person receives an email with the QR code of the event day screen. Passwords are never sent: room managers get a link to choose their own.', 'envelat-gestio' ) . '</p>';
	echo '<div style="overflow-x:auto"><table class="widefat striped" style="max-width:60em"><thead><tr><th>' . esc_html__( 'Name', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Email', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Phone', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Last sent', 'envelat-gestio' ) . '</th><th></th></tr></thead><tbody>';
	foreach ( get_users( array( 'capability__in' => array( 'envelat_day', ENVELAT_DOSSIER_CAP ), 'orderby' => 'display_name' ) ) as $user ) {
		echo '<tr><td>' . esc_html( $user->display_name ) . '</td><td>' . esc_html( $user->user_email ) . '</td><td>' . esc_html( (string) get_user_meta( $user->ID, 'envelat_phone', true ) ) . '</td><td>' . esc_html( (string) get_user_meta( $user->ID, 'envelat_invited', true ) ?: '—' ) . '</td><td>';
		$action( 'send' );
		/* translators: %s: persona. */
		echo '<input type="hidden" name="user" value="' . (int) $user->ID . '"><button class="button" aria-label="' . esc_attr( sprintf( __( 'Send access to %s', 'envelat-gestio' ), $user->display_name ) ) . '">' . esc_html__( 'Send access', 'envelat-gestio' ) . '</button></form></td></tr>';
	}
	echo '</tbody></table></div>';
	if ( current_user_can( 'create_users' ) ) {
		echo '<h2>' . esc_html__( 'Add a room manager', 'envelat-gestio' ) . '</h2>';
		$action( 'add' );
		foreach ( array( 'name' => array( __( 'Name', 'envelat-gestio' ), 'text', 'required' ), 'email' => array( __( 'Email', 'envelat-gestio' ), 'email', 'required' ), 'phone' => array( __( 'Phone', 'envelat-gestio' ), 'tel', '' ) ) as $key => list( $label, $type, $required ) ) {
			printf( '<label style="display:inline-block;margin:0 1em .8em 0">%s<br><input type="%s" name="%s" %s></label>', esc_html( $label ), esc_attr( $type ), esc_attr( $key ), esc_attr( $required ) );
		}
		echo '<br><button class="button button-primary">' . esc_html__( 'Add and send access', 'envelat-gestio' ) . '</button></form>';
	}
	echo '<h2>' . esc_html__( 'Code to print', 'envelat-gestio' ) . '</h2><p>' . esc_html__( 'For the venue office. It only opens the login: without an account nothing can be seen.', 'envelat-gestio' ) . '</p>';
	echo '<div class="envelat-qr">' . envelat_qr_svg( envelat_day_url() ) . '<p><code>' . esc_html( envelat_day_url() ) . '</code></p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
	echo '<p><button type="button" class="button" onclick="window.print()">' . esc_html__( 'Print', 'envelat-gestio' ) . '</button></p>';
	echo '<style>@media print{#adminmenumain,#wpadminbar,#wpfooter,.wrap>*:not(.envelat-qr){display:none!important}#wpcontent{margin:0!important}}</style></div>';
}

function envelat_invite_handle(): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat-gestio' ), 403 );
	}
	check_admin_referer( 'envelat_invite' );
	if ( 'add' === sanitize_key( $_POST['do'] ?? '' ) ) {
		$done   = envelat_invite_add( (string) wp_unslash( $_POST['name'] ?? '' ), (string) wp_unslash( $_POST['email'] ?? '' ), (string) wp_unslash( $_POST['phone'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- es neteja a envelat_invite_add.
		$result = is_wp_error( $done ) ? str_replace( 'envelat_', '', $done->get_error_code() ) : ( get_user_meta( $done, 'envelat_invited', true ) ? 'sent' : 'failed' );
	} else {
		$result = envelat_invite_send( absint( $_POST['user'] ?? 0 ) ) ? 'sent' : 'failed';
	}
	wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_event&page=envelat-team&result=' . $result ) );
	exit;
}
add_action( 'admin_post_envelat_invite', 'envelat_invite_handle' );
