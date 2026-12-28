<?php
/**
 * Pàgina personal: veure i corregir les dades, acceptar i exercir els drets.
 */

defined( 'ABSPATH' ) || exit;

/** La sessió ha de ser de la persona de l'enllaç. Sense correu no hi ha codi: n'hi ha prou amb l'enllaç. */
function envelat_portal_allowed( int $person, string $session ): bool {
	return ! envelat_person( $person )['email'] || envelat_session_person( $session ) === $person;
}

/** Empremta dels textos que la persona té a la pantalla. */
function envelat_portal_texts_hash( int $person ): string {
	$seen = envelat_texts()['hash'];
	foreach ( envelat_pending_terms( $person ) as $event ) {
		$seen .= "|$event:" . envelat_texts( $event )['terms'];
	}
	return hash( 'sha256', $seen );
}

/**
 * @return array{ok:bool,message:string,session?:string,download?:array,confirm?:bool}
 */
function envelat_portal_handle( string $token, array $post, string $session = '' ): array {
	$fail   = static fn( string $message ) => array(
		'ok'      => false,
		'message' => $message,
	);
	$done   = static fn( string $message, array $extra = array() ) => array(
		'ok'      => true,
		'message' => $message,
	) + $extra;
	$person = envelat_token_person( $token );
	if ( ! $person || ! wp_verify_nonce( sanitize_key( $post['envelat_nonce'] ?? '' ), "envelat_portal_$person" ) ) {
		return $fail( __( 'This could not be done. Open your link again.', 'envelat-gestio' ) );
	}
	$data  = envelat_person( $person );
	$do    = sanitize_key( $post['do'] ?? '' );
	$code  = sanitize_text_field( $post['code'] ?? '' );
	$later = __( 'The code could not be sent. Wait a minute and try again, or contact the organisation.', 'envelat-gestio' );

	if ( 'send' === $do ) {
		return envelat_code_send( $person ) ? $done( __( 'We have sent you a code.', 'envelat-gestio' ) ) : $fail( $later );
	}
	if ( 'code' === $do ) {
		// Un codi enviat a una adreça nova no serveix per entrar.
		if ( get_post_meta( $person, 'envelat_code_email', true ) !== $data['email'] || ! envelat_code_check( $person, $code ) ) {
			return $fail( __( 'Wrong or expired code.', 'envelat-gestio' ) );
		}
		return $done( '', array( 'session' => envelat_session_value( $person ) ) );
	}
	if ( ! envelat_portal_allowed( $person, $session ) ) {
		return $fail( __( 'Your session has ended. Ask for a new code.', 'envelat-gestio' ) );
	}
	$verified = envelat_session_person( $session ) === $person;

	switch ( $do ) {
		case 'save':
			if ( isset( $post['email'] ) && ! is_string( $post['email'] ) ) {
				return $fail( __( 'This could not be done. Open your link again.', 'envelat-gestio' ) );
			}
			if ( ( $post['texts'] ?? '' ) !== envelat_portal_texts_hash( $person ) ) {
				return $fail( __( 'The texts have changed while the page was open. Read them again.', 'envelat-gestio' ) );
			}
			$needed = envelat_pending_terms( $person );
			$ticked = array_map( 'intval', (array) ( $post['terms'] ?? array() ) );
			if ( array_diff( $needed, $ticked ) ) {
				return $fail( __( 'To continue you have to accept the conditions.', 'envelat-gestio' ) );
			}
			$name = sanitize_text_field( $post['name'] ?? '' );
			if ( $name ) {
				wp_update_post(
					wp_slash(
						array(
							'ID'         => $person,
							'post_title' => $name,
						)
					)
				);
			}
			$email = sanitize_email( $post['email'] ?? '' );
			// El correu no canvia fins que es confirma des de l'adreça nova.
			envelat_person_fields(
				$person,
				array(
					'email' => $data['email'],
					'kind'  => $data['kind'],
				) + $post
			);
			$record = envelat_record_add(
				$person,
				array(
					'terms'   => $needed,
					'contact' => ! empty( $post['contact'] ),
				),
				$verified
			);
			if ( ! $record ) {
				return $fail( __( 'It could not be saved. Try again.', 'envelat-gestio' ) );
			}
			envelat_portal_copy( $person );
			// Sense correu previ no hi ha manera de saber qui és: l'adreça nova la revisa l'entitat.
			if ( $email && ! $data['email'] ) {
				update_post_meta( $person, 'envelat_email_proposed', wp_slash( $email ) );
				return $done( __( 'Saved. The organisation will check your email address before using it.', 'envelat-gestio' ) );
			}
			if ( $email && $email !== $data['email'] ) {
				return envelat_code_send( $person, $email )
					? $done( __( 'Saved. To change your email, type the code we have sent to the new address.', 'envelat-gestio' ), array( 'confirm' => true ) )
					: $fail( $later );
			}
			return $done( __( 'Saved. Thank you.', 'envelat-gestio' ) );

		case 'confirm_email':
			$new = (string) get_post_meta( $person, 'envelat_code_email', true );
			if ( ! $new || $new === $data['email'] || ! envelat_code_check( $person, $code ) ) {
				$result            = $fail( __( 'Wrong or expired code.', 'envelat-gestio' ) );
				$result['confirm'] = true;
				return $result;
			}
			update_post_meta( $person, 'envelat_email', wp_slash( $new ) );
			if ( $data['email'] ) {
				$warning = __( 'The email address of your details has been changed. If it was not you, contact the organisation.', 'envelat-gestio' );
				envelat_mail( $data['email'], __( 'Your email address was changed', 'envelat-gestio' ), __( 'Your email address was changed', 'envelat-gestio' ), '<p>' . esc_html( $warning ) . '</p>', $warning );
			}
			return $done( __( 'Email changed.', 'envelat-gestio' ) );

		case 'withdraw':
			envelat_record_add( $person, array( 'withdraw' => true ), $verified );
			return $done( __( 'Your consent has been withdrawn.', 'envelat-gestio' ) );

		case 'erase_request':
			if ( get_post_meta( $person, 'envelat_erase_requested', true ) ) {
				return $done( __( 'Your request has been sent. You will get an answer within one month.', 'envelat-gestio' ) );
			}
			update_post_meta( $person, 'envelat_erase_requested', time() );
			/* translators: %s: nom de la persona. */
			wp_mail( get_option( 'admin_email' ), __( 'Request to delete personal data', 'envelat-gestio' ), sprintf( __( '%s asks you to delete their data. You have one month to answer.', 'envelat-gestio' ), $data['name'] ) . "\n" . admin_url( 'edit.php?post_type=envelat_person' ) );
			return $done( __( 'Your request has been sent. You will get an answer within one month.', 'envelat-gestio' ) );

		case 'download':
			// Sense correu, qui té l'enllaç no està identificat.
			if ( ! $data['email'] ) {
				return $fail( __( 'Ask the organisation for a copy of your data.', 'envelat-gestio' ) );
			}
			return $done( '', array( 'download' => envelat_export_person( $person ) ) );
	}
	return $fail( __( 'This could not be done. Open your link again.', 'envelat-gestio' ) );
}

/** Còpia del que s'ha acceptat, per a la persona. */
function envelat_portal_copy( int $person ): void {
	$data    = envelat_person( $person );
	$records = envelat_records( $person );
	if ( ! $data['email'] || ! $records ) {
		return;
	}
	$record = end( $records );
	$text   = __( 'This is what you have confirmed:', 'envelat-gestio' ) . "\n" . $record['utc'] . "\n\n" . $record['privacy'] . "\n\n";
	foreach ( $record['terms'] as $event => $terms ) {
		$text .= get_post_field( 'post_title', $event ) . ":\n" . $terms . "\n\n";
	}
	$text .= $record['contact_text'] . ' ' . ( $record['contact'] ? __( 'Yes', 'envelat-gestio' ) : __( 'No', 'envelat-gestio' ) );
	$body = '<p>' . nl2br( esc_html( $text ) ) . '</p>';
	envelat_mail( $data['email'], __( 'Copy of what you accepted', 'envelat-gestio' ), __( 'Copy of what you accepted', 'envelat-gestio' ), $body, $text );
}

/** a•••@domini: prou per reconèixer-la sense mostrar-la. */
function envelat_mask_email( string $email ): string {
	$at = strpos( $email, '@' );
	return $at ? mb_substr( $email, 0, 1 ) . '•••' . substr( $email, $at ) : '';
}

function envelat_portal_form( int $person, string $action, string $body ): string {
	return '<form method="post"><input type="hidden" name="do" value="' . esc_attr( $action ) . '">' . wp_nonce_field( "envelat_portal_$person", 'envelat_nonce', false, false ) . $body . '</form>';
}

function envelat_portal_render( string $token, string $session, array $result = array() ): string {
	$brand  = envelat_brand();
	$org    = $brand['name'];
	$head   = '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>' . esc_html( $org ) . '</title><link rel="stylesheet" href="' . esc_url( plugins_url( 'assets/portal.css', ENVELAT_GESTIO_FILE ) . '?ver=' . ENVELAT_GESTIO_VERSION ) . '"></head><body class="' . $brand['theme'] . '" style="--brand:' . $brand['color'] . ';--on-brand:' . $brand['on_color'] . '"><main>' . envelat_brand_header( __( 'Your details', 'envelat-gestio' ) ) . '<div class="page">';
	$foot   = '</div>' . envelat_brand_footer() . '</main></body></html>';
	$person = envelat_token_person( $token );
	if ( ! $person ) {
		return $head . '<h1>' . esc_html( $org ) . '</h1><p>' . esc_html__( 'This link is not valid or has expired. Ask the organisation for a new one.', 'envelat-gestio' ) . '</p>' . $foot;
	}
	$data   = envelat_person( $person );
	$notice = empty( $result['message'] ) ? '' : '<p class="notice ' . ( $result['ok'] ? 'ok' : 'error' ) . '" role="' . ( $result['ok'] ? 'status' : 'alert' ) . '">' . esc_html( $result['message'] ) . '</p>';
	$input  = static fn( string $name, string $label, string $value, string $type = 'text', string $attr = '' ) => '<label>' . esc_html( $label ) . '<input type="' . $type . '" name="' . $name . '" value="' . esc_attr( $value ) . '" ' . $attr . '></label>';
	$button = static fn( string $label, string $class = 'btn' ) => '<button type="submit" class="' . $class . '">' . esc_html( $label ) . '</button>';
	$code   = $input( 'code', __( '6-digit code', 'envelat-gestio' ), '', 'text', 'inputmode="numeric" autocomplete="one-time-code" maxlength="6" required' );

	if ( ! envelat_portal_allowed( $person, $session ) ) {
		/* translators: %s: adreça amagada. */
		$intro = sprintf( __( 'We will send it to %s', 'envelat-gestio' ), envelat_mask_email( $data['email'] ) );
		return $head . '<h1>' . esc_html__( 'Hello', 'envelat-gestio' ) . '</h1>' . $notice
			. envelat_word_box( envelat_person_word( $person ), $org )
			. '<ol class="steps"><li><strong>' . esc_html__( 'Ask for the code', 'envelat-gestio' ) . '</strong><br>' . esc_html( $intro )
			. envelat_portal_form( $person, 'send', $button( __( 'Send me the code', 'envelat-gestio' ) ) ) . '</li><li><strong>' . esc_html__( 'Type it here', 'envelat-gestio' ) . '</strong>'
			. envelat_portal_form( $person, 'code', $code . $button( __( 'Enter', 'envelat-gestio' ), 'btn dark' ) ) . '</li></ol>' . $foot;
	}

	/* translators: %s: nom de la persona. */
	$out = $head . '<h1>' . esc_html( sprintf( __( 'Hello, %s', 'envelat-gestio' ), $data['name'] ) ) . '</h1>' . $notice;
	// Mentre hi hagi un codi pendent per a una adreça nova, el formulari hi és encara que es recarregui.
	$pending = get_post_meta( $person, 'envelat_code', true ) && get_post_meta( $person, 'envelat_code_email', true ) !== $data['email'] && (int) get_post_meta( $person, 'envelat_code_expires', true ) > time();
	if ( ! empty( $result['confirm'] ) || $pending ) {
		$out .= envelat_portal_form( $person, 'confirm_email', $code . $button( __( 'Confirm the new email', 'envelat-gestio' ) ) );
	}

	$body  = '<h2>' . esc_html__( '1. Your details', 'envelat-gestio' ) . '</h2>';
	$body .= $input( 'name', __( 'Name', 'envelat-gestio' ), $data['name'], 'text', 'required autocomplete="name"' );
	$body .= $input( 'email', __( 'Email', 'envelat-gestio' ), $data['email'], 'email', 'autocomplete="email"' );
	$body .= $input( 'phone', __( 'Phone', 'envelat-gestio' ), $data['phone'], 'tel', 'autocomplete="tel"' );
	$body .= $input( 'telegram', 'Telegram', $data['telegram'] );

	$events = envelat_person_events( $person );
	$body  .= '<h2>' . esc_html__( '2. Your projects', 'envelat-gestio' ) . '</h2>';
	foreach ( $events as $event ) {
		$start = (string) get_post_meta( $event, 'envelat_start', true );
		$body .= '<p>' . esc_html( get_post_field( 'post_title', $event ) . ( $start ? ' · ' . envelat_date( get_option( 'date_format' ), $start ) : '' ) ) . '</p>';
	}
	if ( ! $events ) {
		$body .= '<p>' . esc_html__( 'None for now.', 'envelat-gestio' ) . '</p>';
	}

	$texts = envelat_texts();
	$body .= '<h2>' . esc_html__( '3. What we do with your data', 'envelat-gestio' ) . '</h2><div class="box" tabindex="0" role="region" aria-label="' . esc_attr__( 'Privacy information', 'envelat-gestio' ) . '">' . nl2br( esc_html( $texts['privacy'] ) ) . '</div>';

	$conditions = '';
	foreach ( envelat_pending_terms( $person ) as $event ) {
		$terms = envelat_texts( $event )['terms'];
		if ( $terms ) {
			$title = (string) get_post_field( 'post_title', $event );
			/* translators: %s: nom de l'activitat. */
			$accept      = sprintf( __( 'I have read and accept the conditions of "%s"', 'envelat-gestio' ), $title );
			$conditions .= '<div class="box" tabindex="0" role="region" aria-label="' . esc_attr( $title ) . '">' . nl2br( esc_html( $terms ) ) . '</div><label class="ck"><input type="checkbox" name="terms[]" value="' . (int) $event . '" required><span>' . esc_html( $accept ) . '</span></label>';
		}
	}
	if ( $conditions ) {
		$body .= '<h2>' . esc_html__( '4. Conditions', 'envelat-gestio' ) . '</h2>' . $conditions;
	}
	// Mai marcada per defecte: només si ja ho havia consentit.
	$records   = envelat_records( $person );
	$consented = $records && end( $records )['contact'];
	$body     .= '<h2>' . esc_html__( '5. Later (optional)', 'envelat-gestio' ) . '</h2><label class="ck"><input type="checkbox" name="contact" value="1"' . ( $consented ? ' checked' : '' ) . '><span>' . esc_html( $texts['contact'] ) . '</span></label><input type="hidden" name="texts" value="' . esc_attr( envelat_portal_texts_hash( $person ) ) . '">';
	$out  .= envelat_portal_form( $person, 'save', $body . $button( __( 'Save and confirm', 'envelat-gestio' ) ) );

	$out .= '<h2>' . esc_html__( '6. Your rights', 'envelat-gestio' ) . '</h2>';
	$out .= $data['email'] ? envelat_portal_form( $person, 'download', $button( __( 'Download my data', 'envelat-gestio' ), 'link' ) ) : '';
	$out .= envelat_portal_form( $person, 'withdraw', $button( __( 'Withdraw consent', 'envelat-gestio' ), 'link' ) );
	$out .= envelat_portal_form( $person, 'erase_request', $button( __( 'Ask for my data to be deleted', 'envelat-gestio' ), 'link' ) );
	return $out . $foot;
}

function envelat_portal_route(): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- l'enllaç és el secret; les accions verifiquen el testimoni del formulari.
	if ( ! isset( $_GET['envelat_access'] ) || ! is_string( $_GET['envelat_access'] ) ) {
		return;
	}
	$token   = sanitize_key( wp_unslash( $_GET['envelat_access'] ) ); // phpcs:ignore WordPress.Security
	$session = sanitize_text_field( wp_unslash( $_COOKIE['envelat_session'] ?? '' ) );
	$result  = array();
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$result = envelat_portal_handle( $token, (array) wp_unslash( $_POST ), $session ); // phpcs:ignore WordPress.Security
		if ( isset( $result['session'] ) ) {
			$session = $result['session'];
			setcookie(
				'envelat_session',
				$session,
				array(
					'expires'  => time() + HOUR_IN_SECONDS,
					'path'     => COOKIEPATH ?: '/',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
	}
	// Perquè cap extensió de memòria cau desi la pàgina d'una persona.
	defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
	nocache_headers();
	header( 'Cache-Control: no-store, private' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );
	if ( isset( $result['download'] ) ) {
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="my-data.json"' );
		echo wp_json_encode( $result['download'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: text/html; charset=UTF-8' );
	echo envelat_portal_render( $token, $session, $result ); // phpcs:ignore WordPress.Security.EscapeOutput -- cada camp ja s'escapa.
	exit;
}
add_action( 'template_redirect', 'envelat_portal_route', 0 );
