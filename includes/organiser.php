<?php
/**
 * El dossier de l'organitzador: un enllaç privat, sense compte, amb el seu esdeveniment, els documents,
 * els imports i com pagar, i la constància del que accepta.
 */

defined( 'ABSPATH' ) || exit;

const ENVELAT_ORG_DAYS = 120;

/* ---------- Enllaç ---------- */

function envelat_organiser_token( int $id, string $seed ): string {
	return $id . '-' . hash_hmac( 'sha256', "organiser|$id|$seed", wp_salt( 'auth' ) );
}

function envelat_organiser_link_create( int $id ): string {
	$seed = wp_generate_password( 32, false );
	update_post_meta( $id, 'envelat_d_org_seed', $seed );
	update_post_meta( $id, 'envelat_d_org_expires', time() + ENVELAT_ORG_DAYS * DAY_IN_SECONDS );
	return envelat_organiser_token( $id, $seed );
}

function envelat_organiser_link_cancel( int $id ): void {
	delete_post_meta( $id, 'envelat_d_org_seed' );
	delete_post_meta( $id, 'envelat_d_org_expires' );
}

/** El testimoni vigent d'un expedient, o ''. */
function envelat_organiser_current( int $id ): string {
	$seed = (string) get_post_meta( $id, 'envelat_d_org_seed', true );
	return $seed && (int) get_post_meta( $id, 'envelat_d_org_expires', true ) > time() ? envelat_organiser_token( $id, $seed ) : '';
}

function envelat_organiser_url( string $token ): string {
	return add_query_arg( 'envelat_organiser', $token, home_url( '/' ) );
}

function envelat_organiser_token_dossier( string $token ): int {
	$id = (int) $token;
	if ( $id < 1 || 'envelat_dossier' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
		return 0;
	}
	$current = envelat_organiser_current( $id );
	return $current && hash_equals( $current, $token ) ? $id : 0;
}

/* ---------- Fitxers privats ---------- */

/** Carpeta amb nom a l'atzar i sense accés pel web. */
function envelat_private_dir(): string {
	$dir = (string) apply_filters( 'envelat_private_dir', WP_CONTENT_DIR . '/envelat-private-' . substr( hash_hmac( 'sha256', 'files', wp_salt( 'auth' ) ), 0, 16 ) );
	if ( ! is_dir( $dir ) && wp_mkdir_p( $dir ) ) {
		file_put_contents( "$dir/.htaccess", "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( "$dir/index.php", "<?php\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return $dir;
}

/** Desa un PDF o una imatge de veritat, fins a 10 MB i 20 per proposta. @return string nom desat o ''. */
function envelat_file_store( int $id, string $tmp, string $original, string $kind ): string {
	$files = (array) get_post_meta( $id, 'envelat_d_org_files', true );
	$files = array_filter( $files );
	if ( ! is_readable( $tmp ) || filesize( $tmp ) > 10 * MB_IN_BYTES || count( $files ) >= 20 ) {
		return '';
	}
	if ( '%PDF' === file_get_contents( $tmp, false, null, 0, 4 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		$ext = 'pdf';
	} else {
		$info = @getimagesize( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		$ext  = $info ? ( array( IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp' )[ $info[2] ] ?? '' ) : '';
	}
	$name = $ext ? wp_generate_password( 24, false ) . ".$ext" : '';
	if ( ! $name || ! copy( $tmp, envelat_private_dir() . "/$name" ) ) {
		return '';
	}
	$files[] = array( 'name' => $name, 'original' => sanitize_file_name( $original ), 'kind' => $kind, 'when' => current_datetime()->format( 'Y-m-d H:i' ) );
	update_post_meta( $id, 'envelat_d_org_files', wp_slash( array_values( $files ) ) );
	return $name;
}

function envelat_files( int $id ): array {
	return array_values( array_filter( (array) get_post_meta( $id, 'envelat_d_org_files', true ) ) );
}

function envelat_files_delete( int $id, array $names ): void {
	$keep = array();
	foreach ( envelat_files( $id ) as $file ) {
		if ( in_array( $file['name'], $names, true ) ) {
			wp_delete_file( envelat_private_dir() . '/' . basename( $file['name'] ) );
		} else {
			$keep[] = $file;
		}
	}
	update_post_meta( $id, 'envelat_d_org_files', wp_slash( $keep ) );
}

/** Envia un fitxer, només si és d'aquesta proposta. */
function envelat_file_send( int $id, string $name ): void {
	foreach ( envelat_files( $id ) as $file ) {
		$path = envelat_private_dir() . '/' . basename( $file['name'] );
		if ( $file['name'] === $name && is_readable( $path ) ) {
			nocache_headers();
			header( 'Content-Type: application/octet-stream' );
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Disposition: attachment; filename="' . $file['original'] . '"' );
			header( 'Content-Length: ' . filesize( $path ) );
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			exit;
		}
	}
	wp_die( esc_html__( 'The file does not exist.', 'envelat-gestio' ), '', array( 'response' => 404 ) );
}

/* ---------- Contingut i acceptació ---------- */

/** @return int[] els triats a la proposta; si no se n'ha triat cap, els que van a tothom. */
function envelat_organiser_documents( int $id ): array {
	$chosen = array_map( 'intval', (array) get_post_meta( $id, 'envelat_d_org_docs', true ) );
	return array_values(
		array_filter(
			envelat_documents(),
			static fn( $doc ) => array_filter( $chosen ) ? in_array( $doc, $chosen, true ) : '1' === get_post_meta( $doc, 'envelat_doc_always', true )
		)
	);
}

/** El text que s'accepta: documents omplerts i pressupost. */
function envelat_organiser_text( int $id ): string {
	$out = '';
	foreach ( envelat_organiser_documents( $id ) as $doc ) {
		$out .= '<section><h2>' . esc_html( html_entity_decode( get_the_title( $doc ), ENT_QUOTES, 'UTF-8' ) ) . '</h2>' . wpautop( envelat_document_fill( (string) get_post_field( 'post_content', $doc ), $id ) ) . '</section>';
	}
	if ( envelat_budget( $id )['lines'] ) {
		$out .= '<section><h2>' . esc_html__( 'Budget and pro forma', 'envelat-gestio' ) . '</h2>' . envelat_budget_table( $id ) . '<p>' . esc_html__( 'This is not an invoice.', 'envelat-gestio' ) . '</p></section>';
	}
	return $out;
}

/** @return array{name:string,when:string,text:string,current:bool}|null */
function envelat_organiser_accepted( int $id ): ?array {
	$accept = get_post_meta( $id, 'envelat_d_org_accept', true );
	if ( ! is_array( $accept ) || empty( $accept['name'] ) ) {
		return null;
	}
	$accept['current'] = hash_equals( (string) $accept['hash'], hash( 'sha256', envelat_organiser_text( $id ) ) );
	return $accept;
}

/** @return string '' o el que cal corregir. */
function envelat_organiser_accept( int $id, array $input ): string {
	$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
	if ( '' === $name || empty( $input['terms'] ) || empty( $input['data'] ) ) {
		return __( 'Write your name and tick both boxes.', 'envelat-gestio' );
	}
	$text = envelat_organiser_text( $id );
	update_post_meta( $id, 'envelat_d_org_accept', wp_slash( array( 'name' => $name, 'when' => current_datetime()->format( 'Y-m-d H:i' ), 'hash' => hash( 'sha256', $text ), 'text' => $text ) ) );
	return '';
}

/** El desmuntatge: el final escrit a la proposta o les hores de descàrrega. */
function envelat_organiser_teardown( int $id ): string {
	$load = envelat_dossier_get( $id, 'load' );
	$when = array_filter( array( $load['out_from'] ?? '', envelat_dossier_get( $id, 'teardown_end' ) ?: ( $load['out_to'] ?? '' ) ) );
	return implode( ' – ', array_map( static fn( $value ) => envelat_date( get_option( 'date_format' ) . ', H:i', $value ), $when ) );
}

/** Cada responsable d'àrea, amb els botons per trobar-lo si hi ha una urgència. */
function envelat_organiser_contacts( int $id ): string {
	$out = '';
	foreach ( envelat_team( $id ) as $member ) {
		$buttons = 'organiser' === $member['role'] ? '' : envelat_call_buttons( $member['phone'], $member['name'], $member['whatsapp'] ?? '', $member['telegram'] ?? '' );
		if ( $buttons ) {
			$out .= '<li><span class="role">' . esc_html( $member['label'] ) . '</span> <strong>' . esc_html( $member['name'] ) . '</strong><span class="buttons">' . $buttons . '</span></li>';
		}
	}
	return $out ? '<section><h2>' . esc_html__( 'Who to call in an emergency', 'envelat-gestio' ) . '</h2><ul class="team">' . $out . '</ul></section>' : '';
}

/** En quin punt és: la fase i, per a cada dia, els passos fets i pendents. Sense incidències ni tasques internes. */
function envelat_organiser_progress( int $id ): string {
	$out = '<p>' . esc_html__( 'Phase:', 'envelat-gestio' ) . ' <strong>' . esc_html( envelat_phases()[ envelat_dossier_get( $id, 'phase' ) ] ) . '</strong></p>';
	foreach ( envelat_days( $id ) as $day ) {
		$items = '';
		foreach ( envelat_day_steps( $id, $day ) as $step ) {
			$done   = 'done' === $step['status'];
			$items .= '<li class="' . ( $done ? 'done' : 'todo' ) . '"><span>' . esc_html( $step['label'] . ' ' . $step['time'] ) . '</span> <strong>' . esc_html( $done ? __( 'Done', 'envelat-gestio' ) : __( 'Pending', 'envelat-gestio' ) ) . '</strong></li>';
		}
		$out .= $items ? '<h3>' . esc_html( envelat_date( 'l j F', "{$day['date']} 12:00" ) ) . '</h3><ul class="steps">' . $items . '</ul>' : '';
	}
	return '<section class="no-print"><h2>' . esc_html__( 'How your event is going', 'envelat-gestio' ) . '</h2>' . $out . '</section>';
}

/* ---------- La pàgina ---------- */

function envelat_organiser_render( int $id, string $token, string $message = '', bool $ok = false ): string {
	$brand  = envelat_brand();
	$values = envelat_document_values( $id );
	$url    = envelat_organiser_url( $token );
	$title  = html_entity_decode( (string) get_post_field( 'post_title', $id, 'raw' ), ENT_QUOTES, 'UTF-8' );
	$css    = plugins_url( 'assets/organiser.css', ENVELAT_GESTIO_FILE ) . '?ver=' . filemtime( ENVELAT_GESTIO_DIR . 'assets/organiser.css' );
	// A la pàgina, muntatge i desmuntatge van cadascun a la seva línia.
	$load            = envelat_dossier_get( $id, 'load' );
	$from            = envelat_dossier_get( $id, 'setup_start' ) ?: ( $load['in_from'] ?? '' );
	$values['setup'] = $from ? esc_html( envelat_date( get_option( 'date_format' ) . ', H:i', $from ) ) : '';
	$rows   = '';
	foreach ( array( 'dates' => __( 'Date and times', 'envelat-gestio' ), 'setup' => __( 'Setting up', 'envelat-gestio' ), 'rooms' => __( 'Rooms', 'envelat-gestio' ), 'chairs' => __( 'Chairs', 'envelat-gestio' ), 'organiser' => __( 'Organiser', 'envelat-gestio' ), 'responsible' => __( 'Person responsible', 'envelat-gestio' ), 'contacts' => __( 'Contacts of the organisation', 'envelat-gestio' ) ) as $key => $label ) {
		$rows .= '' === $values[ $key ] ? '' : '<dt>' . esc_html( $label ) . '</dt><dd>' . $values[ $key ] . '</dd>';
	}
	$out  = '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>' . esc_html( "$title · {$brand['name']}" ) . '</title><link rel="stylesheet" href="' . esc_url( $css ) . '"></head><body style="--brand:' . esc_attr( $brand['color'] ) . ';--on-brand:' . esc_attr( $brand['on_color'] ) . '"><main>';
	$out .= '<header>' . ( $brand['logo'] ? '<img src="' . esc_url( $brand['logo'] ) . '" alt="' . esc_attr( $brand['name'] ) . '">' : '<strong>' . esc_html( $brand['name'] ) . '</strong>' ) . '<p>' . esc_html__( 'Information for the organiser', 'envelat-gestio' ) . '</p></header><div class="page"><h1>' . esc_html( $title ) . '</h1>';
	$out .= $message ? '<p class="notice ' . ( $ok ? 'ok' : 'error' ) . '" role="' . ( $ok ? 'status' : 'alert' ) . '">' . esc_html( $message ) . '</p>' : '';
	$down  = envelat_organiser_teardown( $id );
	$rows .= $down ? '<dt>' . esc_html__( 'Taking down', 'envelat-gestio' ) . '</dt><dd>' . esc_html( $down ) . '</dd>' : '';
	$out  .= '<section><h2>' . esc_html__( 'Your event', 'envelat-gestio' ) . '</h2><dl>' . $rows . '</dl></section>' . envelat_organiser_progress( $id ) . envelat_organiser_contacts( $id ) . envelat_organiser_text( $id );
	if ( (string) envelat_setting( 'payment_info' ) ) {
		$out .= '<section><h2>' . esc_html__( 'Payment details', 'envelat-gestio' ) . '</h2><p>' . $values['payment'] . '</p></section>';
	}
	$attached = array_filter( envelat_files( $id ), static fn( $file ) => 'attached' === $file['kind'] );
	if ( $attached ) {
		$out .= '<section><h2>' . esc_html__( 'Attached files', 'envelat-gestio' ) . '</h2><ul>';
		foreach ( $attached as $file ) {
			$out .= '<li><a href="' . esc_url( add_query_arg( 'envelat_file', $file['name'], $url ) ) . '">' . esc_html( $file['original'] ) . '</a></li>';
		}
		$out .= '</ul></section>';
	}
	$accept = envelat_organiser_accepted( $id );
	$out   .= '<section class="accept"><h2>' . esc_html__( 'Acceptance', 'envelat-gestio' ) . '</h2>';
	if ( $accept ) {
		/* translators: 1: nom, 2: data. */
		$out .= '<p class="notice ' . ( $accept['current'] ? 'ok' : 'error' ) . '">' . esc_html( sprintf( __( 'Accepted by %1$s on %2$s.', 'envelat-gestio' ), $accept['name'], envelat_date( get_option( 'date_format' ) . ', H:i', $accept['when'] ) ) ) . ( $accept['current'] ? '' : ' ' . esc_html__( 'The texts have changed since then: please accept them again.', 'envelat-gestio' ) ) . '</p>';
	}
	if ( ! $accept || ! $accept['current'] ) {
		$out .= '<form method="post" action="' . esc_url( $url ) . '"><label>' . esc_html__( 'Your name and surname', 'envelat-gestio' ) . '<input type="text" name="name" required autocomplete="name"></label><label class="ck"><input type="checkbox" name="terms" value="1" required> <span>' . esc_html__( 'I have read and accept the rules and the contract.', 'envelat-gestio' ) . '</span></label><label class="ck"><input type="checkbox" name="data" value="1" required> <span>' . esc_html__( 'I have read the data protection information.', 'envelat-gestio' ) . '</span></label><button type="submit" name="action" value="accept">' . esc_html__( 'Accept', 'envelat-gestio' ) . '</button></form>';
	}
	$out .= '<h3>' . esc_html__( 'Or send it signed', 'envelat-gestio' ) . '</h3><p>' . esc_html__( 'Print this page, sign it and upload the scan or a photo (PDF or picture, up to 10 MB).', 'envelat-gestio' ) . '</p>';
	foreach ( envelat_files( $id ) as $file ) {
		$out .= 'signed' === $file['kind'] ? '<p>' . esc_html__( 'Received:', 'envelat-gestio' ) . ' ' . esc_html( $file['original'] ) . '</p>' : '';
	}
	$out .= '<form method="post" enctype="multipart/form-data" action="' . esc_url( $url ) . '"><label>' . esc_html__( 'Signed document', 'envelat-gestio' ) . '<input type="file" name="signed" accept="application/pdf,image/*" required></label><button type="submit" name="action" value="upload">' . esc_html__( 'Upload', 'envelat-gestio' ) . '</button></form></section>';
	return $out . '<p class="sign">' . esc_html__( 'Signature', 'envelat-gestio' ) . '</p><p class="no-print"><button type="button" onclick="window.print()">' . esc_html__( 'Print or save as PDF', 'envelat-gestio' ) . '</button></p></div></main></body></html>';
}

function envelat_organiser_route(): void {
	// phpcs:disable WordPress.Security -- l'enllaç és el secret; cada camp es neteja on s'usa.
	if ( ! isset( $_GET['envelat_organiser'] ) || ! is_string( $_GET['envelat_organiser'] ) ) {
		return;
	}
	$token = sanitize_text_field( wp_unslash( $_GET['envelat_organiser'] ) );
	defined( 'DONOTCACHEPAGE' ) || define( 'DONOTCACHEPAGE', true );
	nocache_headers();
	header( 'Cache-Control: no-store, private' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );
	$id = envelat_organiser_token_dossier( $token );
	if ( ! $id ) {
		wp_die( esc_html__( 'This link is not valid or has expired. Ask the organisation for a new one.', 'envelat-gestio' ), '', array( 'response' => 404 ) );
	}
	if ( isset( $_GET['envelat_file'] ) ) {
		$name = sanitize_file_name( wp_unslash( $_GET['envelat_file'] ) );
		foreach ( envelat_files( $id ) as $file ) {
			// L'organitzador només baixa els adjunts, no el que puja la gent.
			if ( $file['name'] === $name && 'attached' === $file['kind'] ) {
				envelat_file_send( $id, $name );
			}
		}
		wp_die( esc_html__( 'The file does not exist.', 'envelat-gestio' ), '', array( 'response' => 404 ) );
	}
	$message = '';
	$ok      = false;
	$action  = sanitize_key( $_POST['action'] ?? '' );
	if ( 'accept' === $action ) {
		$message = envelat_organiser_accept( $id, (array) wp_unslash( $_POST ) );
		$ok      = '' === $message;
		$message = $message ?: __( 'Thank you. Your acceptance has been recorded.', 'envelat-gestio' );
	} elseif ( 'upload' === $action ) {
		$file = $_FILES['signed'] ?? array();
		$ok   = ! empty( $file['tmp_name'] ) && is_uploaded_file( $file['tmp_name'] ) && envelat_file_store( $id, $file['tmp_name'], (string) $file['name'], 'signed' );
		$message = $ok ? __( 'Thank you. The signed document has arrived.', 'envelat-gestio' ) : __( 'It could not be uploaded. It must be a PDF or a picture of at most 10 MB.', 'envelat-gestio' );
	}
	status_header( 200 );
	header( 'Content-Type: text/html; charset=UTF-8' );
	echo envelat_organiser_render( $id, $token, $message, $ok );
	exit;
	// phpcs:enable
}
add_action( 'template_redirect', 'envelat_organiser_route', 1 );

/* ---------- La caixa de la proposta ---------- */

function envelat_organiser_box( WP_Post $post ): void {
	$id     = $post->ID;
	$chosen = array_map( 'intval', (array) get_post_meta( $id, 'envelat_d_org_docs', true ) );
	echo '<p><label>' . esc_html__( 'Email of the organiser', 'envelat-gestio' ) . '<br><input type="email" class="regular-text" name="envelat_d[org_email]" value="' . esc_attr( (string) get_post_meta( $id, 'envelat_d_org_email', true ) ) . '"></label></p>';
	echo '<fieldset><legend><strong>' . esc_html__( 'Documents (with none ticked, the ones that go to everyone)', 'envelat-gestio' ) . '</strong></legend><input type="hidden" name="envelat_d[org_docs][]" value="">';
	foreach ( envelat_documents() as $doc ) {
		echo '<label style="display:block"><input type="checkbox" name="envelat_d[org_docs][]" value="' . (int) $doc . '"' . checked( in_array( $doc, $chosen, true ), true, false ) . '> ' . esc_html( html_entity_decode( get_the_title( $doc ), ENT_QUOTES, 'UTF-8' ) ) . '</label>';
	}
	echo envelat_documents() ? '' : '<p>' . esc_html__( 'There are no published documents yet.', 'envelat-gestio' ) . '</p>';
	echo '</fieldset><p><label>' . esc_html__( 'Attach files (invoice, technical sheets): PDF or pictures', 'envelat-gestio' ) . '<br><input type="file" name="envelat_attach[]" multiple accept="application/pdf,image/*"></label></p>';
	foreach ( envelat_files( $id ) as $file ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=envelat_file&id=' . $id . '&file=' . $file['name'] ), 'envelat_file_' . $id );
		echo '<p><a href="' . esc_url( $url ) . '">' . esc_html( $file['original'] ) . '</a> <small>' . esc_html( ( 'signed' === $file['kind'] ? __( 'signed by the organiser', 'envelat-gestio' ) : __( 'attached', 'envelat-gestio' ) ) . ' · ' . $file['when'] ) . '</small> <label><input type="checkbox" name="envelat_delete_file[]" value="' . esc_attr( $file['name'] ) . '"> ' . esc_html__( 'Delete', 'envelat-gestio' ) . '</label></p>';
	}
	if ( 'auto-draft' === $post->post_status ) {
		echo '<p>' . esc_html__( 'Save the proposal to create the link.', 'envelat-gestio' ) . '</p>';
		return;
	}
	$token = envelat_organiser_current( $id );
	$act   = static fn( string $do ) => wp_nonce_url( admin_url( "admin-post.php?action=envelat_organiser&do=$do&id=$id" ), "envelat_organiser_$id" );
	if ( $token ) {
		echo '<p><label>' . esc_html__( 'Private link of the organiser (copy it)', 'envelat-gestio' ) . '<br><input type="text" class="large-text" readonly value="' . esc_url( envelat_organiser_url( $token ) ) . '"></label></p><p><a class="button" href="' . esc_url( envelat_organiser_url( $token ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See it', 'envelat-gestio' ) . '</a> ';
		echo get_post_meta( $id, 'envelat_d_org_email', true ) ? '<a class="button button-primary" href="' . esc_url( $act( 'send' ) ) . '">' . esc_html__( 'Send it by email', 'envelat-gestio' ) . '</a> ' : '';
		echo '<a class="button button-link-delete" href="' . esc_url( $act( 'cancel' ) ) . '">' . esc_html__( 'Cancel the link', 'envelat-gestio' ) . '</a></p>';
	} else {
		echo '<p><a class="button button-primary" href="' . esc_url( $act( 'create' ) ) . '">' . esc_html__( 'Create the private link', 'envelat-gestio' ) . '</a></p>';
	}
	$accept = envelat_organiser_accepted( $id );
	if ( $accept ) {
		/* translators: 1: nom, 2: data. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Accepted by %1$s on %2$s.', 'envelat-gestio' ), $accept['name'], $accept['when'] ) ) . '</strong> ' . ( $accept['current'] ? '' : esc_html__( 'The texts have changed since then.', 'envelat-gestio' ) ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'Not accepted yet.', 'envelat-gestio' ) . '</p>';
	}
}

function envelat_organiser_boxes(): void {
	add_meta_box( 'envelat-organiser', __( 'File for the organiser', 'envelat-gestio' ), 'envelat_organiser_box', 'envelat_dossier', 'normal', 'default' );
}
add_action( 'add_meta_boxes', 'envelat_organiser_boxes' );

/** El formulari de la proposta ha de poder pujar fitxers. */
function envelat_organiser_enctype( WP_Post $post ): void {
	if ( 'envelat_dossier' === $post->post_type ) {
		echo ' enctype="multipart/form-data"';
	}
}
add_action( 'post_edit_form_tag', 'envelat_organiser_enctype' );

function envelat_organiser_files_save( int $id ): void {
	if ( ! isset( $_POST['envelat_dossier_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['envelat_dossier_nonce'] ), 'envelat_dossier' ) || ! current_user_can( ENVELAT_DOSSIER_CAP ) || wp_is_post_revision( $id ) ) {
		return;
	}
	if ( ! empty( $_POST['envelat_delete_file'] ) ) {
		envelat_files_delete( $id, array_map( 'sanitize_file_name', (array) wp_unslash( $_POST['envelat_delete_file'] ) ) );
	}
	foreach ( (array) ( $_FILES['envelat_attach']['tmp_name'] ?? array() ) as $i => $tmp ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $tmp && is_uploaded_file( $tmp ) ) {
			envelat_file_store( $id, $tmp, (string) $_FILES['envelat_attach']['name'][ $i ], 'attached' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
	}
}
add_action( 'save_post_envelat_dossier', 'envelat_organiser_files_save', 20 );

function envelat_organiser_admin(): void {
	$id = absint( $_GET['id'] ?? 0 );
	check_admin_referer( 'envelat_organiser_' . $id );
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_dossier' !== get_post_type( $id ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat-gestio' ), 403 );
	}
	$do = sanitize_key( $_GET['do'] ?? '' );
	if ( 'create' === $do ) {
		envelat_organiser_link_create( $id );
	} elseif ( 'cancel' === $do ) {
		envelat_organiser_link_cancel( $id );
	} elseif ( 'send' === $do ) {
		$token = envelat_organiser_current( $id );
		$to    = envelat_safe_address( (string) get_post_meta( $id, 'envelat_d_org_email', true ) ) ? (string) get_post_meta( $id, 'envelat_d_org_email', true ) : '';
		if ( $token && $to ) {
			$url   = envelat_organiser_url( $token );
			$title = html_entity_decode( (string) get_post_field( 'post_title', $id, 'raw' ), ENT_QUOTES, 'UTF-8' );
			/* translators: %s: nom de l'esdeveniment. */
			$intro = sprintf( __( 'Here you have the information about "%s": rules, services, amounts and how to pay, and where to accept them.', 'envelat-gestio' ), $title );
			envelat_mail( $to, $title, $title, '<p>' . esc_html( $intro ) . '</p><p>' . envelat_email_button( $url, __( 'Open your file', 'envelat-gestio' ) ) . '</p><p>' . esc_html__( 'The link is only yours. Do not forward it.', 'envelat-gestio' ) . '</p>', "$intro\n\n$url" );
		}
	}
	wp_safe_redirect( admin_url( "post.php?post=$id&action=edit" ) );
	exit;
}
add_action( 'admin_post_envelat_organiser', 'envelat_organiser_admin' );

function envelat_file_admin(): void {
	$id = absint( $_GET['id'] ?? 0 );
	check_admin_referer( 'envelat_file_' . $id );
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat-gestio' ), 403 );
	}
	envelat_file_send( $id, sanitize_file_name( wp_unslash( $_GET['file'] ?? '' ) ) );
}
add_action( 'admin_post_envelat_file', 'envelat_file_admin' );
