<?php
/**
 * Un sol formulari al web: informació, cessió d'espai, participar i incidències. Les cessions i les
 * activitats proposades entren a Programació com a propostes; la resta només s'envia per correu.
 */

defined( 'ABSPATH' ) || exit;

const ENVELAT_CONTACT_PER_HOUR = 5;

function envelat_contact_kinds(): array {
	return array(
		'info'     => __( 'General information', 'envelat-gestio' ),
		'space'    => __( 'Use of a space', 'envelat-gestio' ),
		'join'     => __( 'I want to take part', 'envelat-gestio' ),
		'incident' => __( 'Incident', 'envelat-gestio' ),
	);
}

/** @return string[] les línies escrites als ajustos, sense les buides. */
function envelat_contact_lines( string $setting, int $max ): array {
	return array_slice( array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) envelat_setting( $setting ) ) ) ) ), 0, $max );
}

/** Els tipus de missatge que l'entitat ha triat d'oferir; si no n'ha triat cap, tots. */
function envelat_contact_offered(): array {
	$all    = envelat_contact_kinds();
	$chosen = array_intersect_key( $all, array_flip( (array) envelat_setting( 'contact_kinds' ) ) );
	return $chosen ?: $all;
}

/** Les classes d'activitat. L'entitat en pot escriure les seves; les festes i els partits tenen norma pròpia i hi són sempre. */
function envelat_contact_activities(): array {
	$fixed = array(
		'party'     => __( 'Private party (wedding, birthday, friends)', 'envelat-gestio' ),
		'political' => __( 'Event of a political party', 'envelat-gestio' ),
	);
	$own   = array();
	foreach ( envelat_contact_lines( 'contact_activities', 20 ) as $i => $line ) {
		$own[ "c$i" ] = $line;
	}
	if ( $own ) {
		return $own + $fixed;
	}
	return array(
		'culture'     => __( 'Cultural, social or community activity', 'envelat-gestio' ),
		'audiovisual' => __( 'Filming or photography', 'envelat-gestio' ),
	) + $fixed + array( 'other' => __( 'Something else', 'envelat-gestio' ) );
}

/** Les preguntes pròpies, una per línia; amb un asterisc al final, obligatòries. @return array<int,array{label:string,required:bool}> */
function envelat_contact_questions(): array {
	return array_map(
		static fn( $line ) => array( 'label' => rtrim( $line, " *" ), 'required' => str_ends_with( $line, '*' ) ),
		envelat_contact_lines( 'contact_questions', 8 )
	);
}

function envelat_contact_joins(): array {
	return array(
		'activity'  => __( 'Propose a one-off activity', 'envelat-gestio' ),
		'residency' => __( 'Residency as a group', 'envelat-gestio' ),
		'volunteer' => __( 'Volunteering', 'envelat-gestio' ),
		'other'     => __( 'Other', 'envelat-gestio' ),
	);
}

/** Les normes de l'entitat, amb el que és habitual si no s'ha escrit res. */
function envelat_contact_rules(): array {
	return array(
		'max_end'  => envelat_clean_hour( (string) envelat_setting( 'contact_max_end' ) ) ?: '22:00',
		'min_days' => (int) ( envelat_setting( 'contact_min_days' ) ?: 21 ),
		'no_party' => (string) envelat_setting( 'contact_no_party' ) ?: __( 'We do not lend our spaces for private parties (weddings, birthdays, gatherings of friends or similar).', 'envelat-gestio' ),
		'politics' => (string) envelat_setting( 'contact_politics' ) ?: __( 'Events of political parties are assessed one by one; sending this form does not mean acceptance.', 'envelat-gestio' ),
	);
}

/** Hora d'obertura del formulari, signada: els robots omplen i envien a l'instant. */
function envelat_contact_stamp( int $time ): string {
	return $time . '.' . hash_hmac( 'sha256', "contact|$time", wp_salt( 'nonce' ) );
}

function envelat_contact_stamp_ok( string $stamp ): bool {
	// Només la part d’abans del punt: la signatura pot semblar un exponent.
	$time = (int) explode( '.', $stamp, 2 )[0];
	$age  = time() - $time;
	// Una pàgina pot venir de la memòria cau: val uns quants dies.
	return hash_equals( envelat_contact_stamp( $time ), $stamp ) && $age >= 3 && $age < 8 * DAY_IN_SECONDS;
}

/** @return array{ok:bool,errors:string[],kind:string} */
function envelat_contact_handle( array $input ): array {
	$text  = static fn( string $key ) => sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
	$kind  = isset( envelat_contact_offered()[ $text( 'kind' ) ] ) ? $text( 'kind' ) : '';
	$fail  = static fn( array $errors ) => array( 'ok' => false, 'errors' => $errors, 'kind' => $kind );
	$limit = 'envelat_contact_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) . wp_salt() ); // phpcs:ignore WordPress.Security
	if ( '' !== $text( 'website' ) || ! envelat_contact_stamp_ok( $text( 'stamp' ) ) ) {
		return $fail( array( __( 'It could not be sent. Reload the page and try again in a few seconds.', 'envelat-gestio' ) ) );
	}
	if ( (int) get_transient( $limit ) >= ENVELAT_CONTACT_PER_HOUR ) {
		return $fail( array( __( 'Too many messages in a short time. Try again in an hour or call us.', 'envelat-gestio' ) ) );
	}

	$rules    = envelat_contact_rules();
	$name     = $text( 'name' );
	$email    = sanitize_email( (string) ( $input['email'] ?? '' ) );
	$phone    = $text( 'phone' );
	$message  = sanitize_textarea_field( (string) ( $input['message'] ?? '' ) );
	$activity = isset( envelat_contact_activities()[ $text( 'activity' ) ] ) ? $text( 'activity' ) : '';
	$join     = isset( envelat_contact_joins()[ $text( 'join' ) ] ) ? $text( 'join' ) : '';
	$proposal = 'space' === $kind || ( 'join' === $kind && 'activity' === $join );
	$date     = envelat_clean_date( $text( 'date' ) );
	$from     = envelat_clean_hour( $text( 'from' ) );
	$to       = envelat_clean_hour( $text( 'to' ) );
	$today    = current_datetime()->format( 'Y-m-d' );
	$errors   = array();

	if ( ! $kind ) {
		$errors[] = __( 'Choose what you need.', 'envelat-gestio' );
	}
	if ( '' === $name || '' === trim( $message ) || ! is_email( $email ) ) {
		$errors[] = __( 'Write your name, a correct email address and your message.', 'envelat-gestio' );
	}
	if ( empty( $input['consent'] ) ) {
		$errors[] = __( 'You must accept how your data is handled.', 'envelat-gestio' );
	}
	if ( 'space' === $kind ) {
		if ( 'party' === $activity ) {
			return $fail( array( $rules['no_party'] ) );
		}
		if ( ! $activity ) {
			$errors[] = __( 'Say what kind of activity it is.', 'envelat-gestio' );
		}
		if ( 'political' === $activity && '' === $text( 'party' ) ) {
			$errors[] = __( 'Say which party organises it.', 'envelat-gestio' );
		}
		if ( ! $date || $date <= $today ) {
			$errors[] = __( 'Choose a future date.', 'envelat-gestio' );
		}
		if ( $to && $to > $rules['max_end'] ) {
			/* translators: %s: hora. */
			$errors[] = sprintf( __( 'Activities must end by %s.', 'envelat-gestio' ), $rules['max_end'] );
		}
	}
	$answers = array();
	if ( $proposal ) {
		foreach ( envelat_contact_questions() as $i => $question ) {
			$answer = sanitize_textarea_field( (string) ( $input['q'][ $i ] ?? '' ) );
			if ( '' !== trim( $answer ) ) {
				$answers[] = $question['label'] . "\n" . $answer;
			} elseif ( $question['required'] ) {
				/* translators: %s: la pregunta. */
				$errors[] = sprintf( __( 'Answer this question: %s', 'envelat-gestio' ), $question['label'] );
			}
		}
	}
	if ( $errors ) {
		return $fail( $errors );
	}
	// Les respostes van amb la descripció: al correu i a la proposta.
	$message = implode( "\n\n", array_merge( array( $message ), $answers ) );
	set_transient( $limit, (int) get_transient( $limit ) + 1, HOUR_IN_SECONDS );

	$lines = array(
		__( 'Name', 'envelat-gestio' )  => $name,
		__( 'Email', 'envelat-gestio' ) => $email,
		__( 'Phone', 'envelat-gestio' ) => $phone,
	);
	$extra = array(
		__( 'Kind of activity', 'envelat-gestio' ) => 'space' === $kind ? envelat_contact_activities()[ $activity ] : ( $join ? envelat_contact_joins()[ $join ] : '' ),
		__( 'Political party', 'envelat-gestio' )  => 'political' === $activity ? $text( 'party' ) : '',
		__( 'Organisation', 'envelat-gestio' )     => $text( 'org' ),
		__( 'Room', 'envelat-gestio' )             => ( get_term( absint( $input['room'] ?? 0 ), 'envelat_space' )->name ?? '' ),
		__( 'Date', 'envelat-gestio' )             => trim( "$date $from" . ( $to ? " – $to" : '' ) ),
		__( 'Expected attendees', 'envelat-gestio' ) => absint( $input['attendees'] ?? 0 ) ?: '',
	);
	$lines += array_filter( $extra );

	$dossier = 0;
	if ( $proposal ) {
		$title   = $text( 'title' ) ?: ( $text( 'org' ) ?: $name ) . ' · ' . envelat_contact_kinds()[ $kind ];
		$dossier = (int) wp_insert_post( wp_slash( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) ) );
		$flags   = array();
		if ( 'political' === $activity ) {
			/* translators: %s: nom del partit. */
			$flags[] = sprintf( __( 'To be assessed: event of a political party (%s)', 'envelat-gestio' ), $text( 'party' ) );
		}
		if ( $date && $date < current_datetime()->modify( "+{$rules['min_days']} days" )->format( 'Y-m-d' ) ) {
			$flags[] = __( 'Short notice', 'envelat-gestio' );
		}
		$room = absint( $input['room'] ?? 0 );
		$meta = array(
			'phase'       => 'proposta',
			'origin'      => 'community',
			'proposer'    => $text( 'org' ) ?: $name,
			'contact'     => implode( ' · ', array_filter( array( $name, $phone, $email ) ) ),
			'org_email'   => $email,
			'description' => $message,
			'start'       => $date ? trim( "$date " . ( $from ?: '00:00' ) ) : '',
			'end'         => $date && $to ? "$date $to" : '',
			'expected'    => absint( $input['attendees'] ?? 0 ) ? (string) absint( $input['attendees'] ) : '',
			'spaces'      => $room && term_exists( $room, 'envelat_space' ) ? array( $room ) : array(),
			'flags'       => $flags,
		);
		foreach ( $meta as $key => $value ) {
			if ( '' !== $value && array() !== $value ) {
				update_post_meta( $dossier, "envelat_d_$key", wp_slash( $value ) );
			}
		}
	}

	envelat_contact_mail( $kind, $email, $lines, $message, $dossier );
	return array( 'ok' => true, 'errors' => array(), 'kind' => $kind );
}

function envelat_contact_mail( string $kind, string $from, array $lines, string $message, int $dossier ): void {
	$brand = envelat_brand();
	$label = envelat_contact_kinds()[ $kind ];
	$html  = '';
	$plain = '';
	foreach ( $lines as $key => $value ) {
		$html  .= '<p style="margin:0 0 4px"><strong>' . esc_html( $key ) . ':</strong> ' . esc_html( (string) $value ) . '</p>';
		$plain .= "$key: $value\n";
	}
	$html  .= '<p>' . nl2br( esc_html( $message ) ) . '</p>';
	$plain .= "\n$message\n";
	if ( $dossier ) {
		$url    = admin_url( "post.php?post=$dossier&action=edit" );
		$html  .= '<p>' . envelat_email_button( $url, __( 'Open the proposal', 'envelat-gestio' ) ) . '</p>';
		$plain .= "\n$url\n";
	}
	/* translators: %s: tipus de missatge. */
	$subject = sprintf( __( 'Web form: %s', 'envelat-gestio' ), $label );
	envelat_mail( (string) $brand['email'], $subject, $subject, $html, $plain );
	// La confirmació no repeteix res del que s'ha escrit: el formulari no serveix per enviar text a tercers.
	$thanks = __( 'We have received your message. We will answer you as soon as we can.', 'envelat-gestio' );
	envelat_mail( $from, $brand['name'], __( 'Message received', 'envelat-gestio' ), '<p>' . esc_html( $thanks ) . '</p>', $thanks );
}

/** El resultat de l'enviament d'aquesta petició, per al formulari. */
function envelat_contact_result( ?array $set = null ): ?array {
	static $result = null;
	if ( null !== $set ) {
		$result = $set;
	}
	return $result;
}

function envelat_contact_route(): void {
	// phpcs:ignore WordPress.Security -- formulari públic; es protegeix amb la marca signada i el límit.
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['envelat_contact'] ) ) {
		return;
	}
	defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
	nocache_headers();
	envelat_contact_result( envelat_contact_handle( (array) wp_unslash( $_POST['envelat_c'] ?? array() ) ) ); // phpcs:ignore WordPress.Security
}
add_action( 'template_redirect', 'envelat_contact_route' );

/* [envelat_contact] */
function envelat_contact_form( $atts = array() ): string {
	// [envelat_contact form="express"]: només per proposar una activitat.
	$express = 'express' === ( $atts['form'] ?? '' );
	$offered = $express ? array( 'space' => envelat_contact_kinds()['space'] ) : envelat_contact_offered();
	// El segell antirobots caduca: una còpia vella de la memòria cau deixaria el formulari sense funcionar.
	defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions -- nom que entenen les extensions de memòria cau.
	$result = envelat_contact_result();
	$rules  = envelat_contact_rules();
	// phpcs:ignore WordPress.Security -- només per tornar a mostrar el que s'havia escrit.
	$old   = $result && ! $result['ok'] ? (array) wp_unslash( $_POST['envelat_c'] ?? array() ) : array();
	$val   = static fn( string $key ) => esc_attr( (string) ( $old[ $key ] ?? '' ) );
	$kind  = isset( $offered[ $old['kind'] ?? '' ] ) ? $old['kind'] : (string) array_key_first( $offered );
	$brand = envelat_brand();
	wp_enqueue_style( 'envelat-contact', plugins_url( 'assets/contact.css', ENVELAT_GESTIO_FILE ), array(), (string) filemtime( ENVELAT_GESTIO_DIR . 'assets/contact.css' ) );
	wp_enqueue_script( 'envelat-contact', plugins_url( 'assets/contact.js', ENVELAT_GESTIO_FILE ), array(), (string) filemtime( ENVELAT_GESTIO_DIR . 'assets/contact.js' ), true );
	$select = static function ( string $name, string $label, array $options, string $chosen ): string {
		$out = '<label>' . esc_html( $label ) . '<select name="envelat_c[' . esc_attr( $name ) . ']" data-f="' . esc_attr( $name ) . '"><option value="">' . esc_html__( 'Choose…', 'envelat-gestio' ) . '</option>';
		foreach ( $options as $key => $text ) {
			$out .= '<option value="' . esc_attr( $key ) . '"' . selected( $chosen, (string) $key, false ) . '>' . esc_html( $text ) . '</option>';
		}
		return $out . '</select></label>';
	};
	$field  = static fn( string $type, string $name, string $label, string $attr = '' ) => '<label>' . esc_html( $label ) . '<input type="' . $type . '" name="envelat_c[' . $name . ']" data-f="' . $name . '" value="' . $val( $name ) . '" ' . $attr . '></label>';
	$rooms  = array_column( get_terms( array( 'taxonomy' => 'envelat_space', 'hide_empty' => false ) ), 'name', 'term_id' );

	$out = '<div class="envelat-contact" style="--c:' . esc_attr( $brand['color'] ) . ';--on-c:' . esc_attr( $brand['on_color'] ) . '">';
	if ( $result && $result['ok'] ) {
		return $out . '<p class="ok" role="status">' . esc_html__( 'Message received. We will answer you as soon as we can.', 'envelat-gestio' ) . '</p></div>';
	}
	if ( $result ) {
		$out .= '<div class="error" role="alert">' . implode( '', array_map( static fn( $error ) => '<p>' . esc_html( $error ) . '</p>', $result['errors'] ) ) . '</div>';
	}
	$out .= '<form method="post" action="' . esc_url( (string) get_permalink() ) . '#envelat-contact" id="envelat-contact"><input type="hidden" name="envelat_contact" value="1"><input type="hidden" name="envelat_c[stamp]" value="' . esc_attr( envelat_contact_stamp( time() ) ) . '">';
	$out .= '<p class="hp" aria-hidden="true"><label>Website<input type="text" name="envelat_c[website]" tabindex="-1" autocomplete="off"></label></p>';
	if ( 1 === count( $offered ) ) {
		$out .= '<input type="hidden" name="envelat_c[kind]" value="' . esc_attr( $kind ) . '">';
	} else {
		$out .= '<fieldset class="kinds"><legend>' . esc_html__( 'How can we help you?', 'envelat-gestio' ) . '</legend>';
		foreach ( $offered as $key => $label ) {
			$out .= '<label><input type="radio" name="envelat_c[kind]" value="' . esc_attr( $key ) . '"' . checked( $kind, $key, false ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		$out .= '</fieldset>';
	}

	$out .= '<div data-for="space">' . $select( 'activity', __( 'Kind of activity', 'envelat-gestio' ), envelat_contact_activities(), (string) ( $old['activity'] ?? '' ) )
		. '<p class="note stop" data-when="party">' . esc_html( $rules['no_party'] ) . '</p>'
		. '<div data-when="political"><p class="note">' . esc_html( $rules['politics'] ) . '</p>' . $field( 'text', 'party', __( 'Which party organises it', 'envelat-gestio' ) ) . '</div></div>';
	$out .= '<div data-for="join">' . $select( 'join', __( 'How do you want to take part?', 'envelat-gestio' ), envelat_contact_joins(), (string) ( $old['join'] ?? '' ) ) . $field( 'text', 'title', __( 'Name of the activity', 'envelat-gestio' ) ) . '</div>';
	$out .= '<div data-for="space join">' . $field( 'text', 'org', __( 'Organisation or group, if any', 'envelat-gestio' ) )
		. $select( 'room', __( 'Room you have in mind', 'envelat-gestio' ), $rooms, (string) ( $old['room'] ?? '' ) )
		. '<div class="row">' . $field( 'date', 'date', __( 'Date', 'envelat-gestio' ), 'min="' . esc_attr( current_datetime()->modify( '+1 day' )->format( 'Y-m-d' ) ) . '" data-min-days="' . (int) $rules['min_days'] . '"' ) . $field( 'time', 'from', __( 'From', 'envelat-gestio' ) ) . $field( 'time', 'to', __( 'To', 'envelat-gestio' ), 'max="' . esc_attr( $rules['max_end'] ) . '"' ) . $field( 'number', 'attendees', __( 'Expected attendees', 'envelat-gestio' ), 'min="1"' ) . '</div>'
		/* translators: 1: hora, 2: dies. */
		. '<p class="hint">' . esc_html( sprintf( __( 'Everything must end by %1$s. Please ask at least %2$d days ahead.', 'envelat-gestio' ), $rules['max_end'], $rules['min_days'] ) ) . '</p></div>';
	$questions = envelat_contact_questions();
	if ( $questions ) {
		$out .= '<div data-for="space join">';
		foreach ( $questions as $i => $question ) {
			$out .= '<label>' . esc_html( $question['label'] . ( $question['required'] ? ' *' : '' ) ) . '<textarea name="envelat_c[q][' . (int) $i . ']" rows="2">' . esc_textarea( (string) ( $old['q'][ $i ] ?? '' ) ) . '</textarea></label>';
		}
		$out .= '</div>';
	}
	$urgent = $brand['phone']
		/* translators: %s: enllaç «truqueu-nos». */
		? sprintf( esc_html__( 'If it is urgent, %s.', 'envelat-gestio' ), envelat_protected_link( 'tel', $brand['phone'], __( 'call us', 'envelat-gestio' ) ) )
		: esc_html__( 'If it is urgent, call us.', 'envelat-gestio' );
	$out .= '<div data-for="incident"><p class="note">' . $urgent . '</p></div>';

	$out .= $field( 'text', 'name', __( 'Name', 'envelat-gestio' ), 'required autocomplete="name"' ) . $field( 'email', 'email', __( 'Email', 'envelat-gestio' ), 'required autocomplete="email"' ) . $field( 'tel', 'phone', __( 'Phone', 'envelat-gestio' ), 'autocomplete="tel"' );
	$out .= '<label>' . esc_html__( 'Message', 'envelat-gestio' ) . '<textarea name="envelat_c[message]" rows="5" required>' . esc_textarea( (string) ( $old['message'] ?? '' ) ) . '</textarea></label>';
	$privacy = (string) $brand['privacy'];
	$out    .= '<label class="ck"><input type="checkbox" name="envelat_c[consent]" value="1" required><span>' . esc_html__( 'I agree that my data is used to answer me and, if I propose an activity, to manage it.', 'envelat-gestio' ) . ( $privacy ? ' <a href="' . esc_url( $privacy ) . '">' . esc_html__( 'Privacy', 'envelat-gestio' ) . '</a>' : '' ) . '</span></label>';
	return $out . '<button type="submit">' . esc_html__( 'Send', 'envelat-gestio' ) . '</button></form></div>';
}
add_shortcode( 'envelat_contact', 'envelat_contact_form' );

/**
 * Un telèfon o un correu que no queda escrit a la pàgina: el munta el navegador. Els robots que recullen
 * adreces i els cercadors no el troben.
 */
function envelat_protected_link( string $kind, string $value, string $label = '' ): string {
	wp_enqueue_script( 'envelat-contact', plugins_url( 'assets/contact.js', ENVELAT_GESTIO_FILE ), array(), (string) filemtime( ENVELAT_GESTIO_DIR . 'assets/contact.js' ), true );
	return '<a class="envelat-protected" data-kind="' . esc_attr( $kind ) . '" data-p="' . esc_attr( base64_encode( strrev( $value ) ) ) . '"' . ( $label ? ' data-label="1"' : '' ) . '>'
		. esc_html( $label ?: __( '(switch on JavaScript to see it)', 'envelat-gestio' ) ) . '</a>';
}

/** [envelat_protected email="..."] o [envelat_protected tel="..." text="..."] */
function envelat_protected_shortcode( $atts ): string {
	$atts = shortcode_atts( array( 'tel' => '', 'email' => '', 'text' => '' ), $atts );
	$kind = $atts['email'] ? 'mail' : 'tel';
	$value = (string) ( $atts['email'] ?: $atts['tel'] );
	return $value ? envelat_protected_link( $kind, $value, (string) $atts['text'] ) : '';
}
add_shortcode( 'envelat_protected', 'envelat_protected_shortcode' );
