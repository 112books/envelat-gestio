<?php
/**
 * Els documents de l'entitat (normativa, serveis, contracte...): s'escriuen una vegada i els camps
 * entre claus s'omplen amb les dades de cada esdeveniment. Les preguntes freqüents són públiques.
 */

defined( 'ABSPATH' ) || exit;

function envelat_document_kinds(): array {
	return array(
		'rules'    => __( 'House rules', 'envelat-gestio' ),
		'service'  => __( 'Service', 'envelat-gestio' ),
		'faq'      => __( 'Frequent question (public)', 'envelat-gestio' ),
		'contract' => __( 'Contract', 'envelat-gestio' ),
		'data'     => __( 'Data protection', 'envelat-gestio' ),
		'payment'  => __( 'Payment', 'envelat-gestio' ),
	);
}

function envelat_register_documents(): void {
	register_post_type(
		'envelat_document',
		array(
			'labels'       => array(
				'name'          => __( 'Documents', 'envelat-gestio' ),
				'singular_name' => __( 'Document', 'envelat-gestio' ),
				'add_new_item'  => __( 'New document', 'envelat-gestio' ),
				'edit_item'     => __( 'Document', 'envelat-gestio' ),
				'not_found'     => __( 'No documents yet.', 'envelat-gestio' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => ENVELAT_MENU,
			'supports'     => array( 'title', 'editor', 'page-attributes', 'revisions' ),
			'map_meta_cap' => false,
			'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'create_posts' ), ENVELAT_DOSSIER_CAP ),
		)
	);
}
add_action( 'init', 'envelat_register_documents', 11 );

/** Els camps que s'omplen sols i què volen dir. */
function envelat_document_fields(): array {
	return array(
		'entity'      => __( 'Name of your organisation', 'envelat-gestio' ),
		'event'       => __( 'Name of the event', 'envelat-gestio' ),
		'dates'       => __( 'Date and times', 'envelat-gestio' ),
		'setup'       => __( 'Setting up and taking down', 'envelat-gestio' ),
		'rooms'       => __( 'Rooms', 'envelat-gestio' ),
		'chairs'      => __( 'Chairs', 'envelat-gestio' ),
		'organiser'   => __( 'Organiser', 'envelat-gestio' ),
		'responsible' => __( 'Person responsible', 'envelat-gestio' ),
		'contacts'    => __( 'Contacts of the organisation', 'envelat-gestio' ),
		'services'    => __( 'Services in the budget', 'envelat-gestio' ),
		'total'       => __( 'Budget total', 'envelat-gestio' ),
		'deposit'     => __( 'Deposit', 'envelat-gestio' ),
		'payment'     => __( 'Payment details', 'envelat-gestio' ),
	);
}

/** @return array<string,string> camp => HTML ja escapat. */
function envelat_document_values( int $id ): array {
	$brand = envelat_brand();
	$when  = static fn( string $value ) => $value ? envelat_date( get_option( 'date_format' ) . ', H:i', $value ) : '';
	$rooms = array();
	foreach ( envelat_dossier_get( $id, 'spaces' ) as $space ) {
		$term = get_term( $space, 'envelat_space' );
		if ( $term instanceof WP_Term ) {
			$rooms[] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
		}
	}
	$load   = envelat_dossier_get( $id, 'load' );
	$budget = envelat_budget( $id );
	$user   = get_userdata( (int) envelat_dossier_get( $id, 'responsible' ) );
	$plain  = array(
		'entity'      => $brand['name'],
		'event'       => html_entity_decode( (string) get_post_field( 'post_title', $id, 'raw' ), ENT_QUOTES, 'UTF-8' ),
		'dates'       => implode( ' – ', array_filter( array( $when( envelat_dossier_get( $id, 'start' ) ), $when( envelat_dossier_get( $id, 'end' ) ) ) ) ),
		'setup'       => implode( ' – ', array_filter( array( $when( envelat_dossier_get( $id, 'setup_start' ) ?: ( $load['in_from'] ?? '' ) ), $when( envelat_dossier_get( $id, 'teardown_end' ) ?: ( $load['out_to'] ?? '' ) ) ) ) ),
		'rooms'       => implode( ', ', $rooms ),
		'chairs'      => (string) ( $load['chairs'] ?? '' ),
		'organiser'   => envelat_dossier_get( $id, 'proposer' ),
		'responsible' => $user ? $user->display_name . ( get_user_meta( $user->ID, 'envelat_phone', true ) ? ' · ' . get_user_meta( $user->ID, 'envelat_phone', true ) : '' ) : '',
		'contacts'    => implode( ' · ', array_filter( array( $brand['phone'], $brand['email'], $brand['address'] ) ) ),
		'services'    => implode( ', ', array_column( $budget['lines'], 'text' ) ),
		'total'       => $budget['total'] ? envelat_money( $budget['total'] ) . ' €' : '',
		'deposit'     => $budget['deposit'] ? envelat_money( $budget['deposit'] ) . ' €' : '',
		'payment'     => (string) envelat_setting( 'payment_info' ),
	);
	return array_map( static fn( $value ) => nl2br( esc_html( $value ) ), $plain );
}

/** Text d'un document amb els camps omplerts; un camp desconegut es deixa com està. */
function envelat_document_fill( string $text, int $dossier ): string {
	$values = envelat_document_values( $dossier );
	$map    = array();
	foreach ( $values as $key => $value ) {
		$map[ '{' . $key . '}' ] = '' === $value ? '—' : $value;
	}
	return strtr( wp_kses_post( $text ), $map );
}

function envelat_document_meta_save( int $id, array $input ): void {
	$kind = (string) ( $input['kind'] ?? '' );
	update_post_meta( $id, 'envelat_doc_kind', isset( envelat_document_kinds()[ $kind ] ) ? $kind : 'rules' );
	update_post_meta( $id, 'envelat_doc_always', empty( $input['always'] ) ? '' : '1' );
}

function envelat_document_box( WP_Post $post ): void {
	wp_nonce_field( 'envelat_document', 'envelat_document_nonce' );
	echo '<p>';
	envelat_dossier_select( 'envelat_doc[kind]', envelat_document_kinds(), (string) get_post_meta( $post->ID, 'envelat_doc_kind', true ), __( 'Kind of document', 'envelat-gestio' ) );
	echo '</p><p><label><input type="checkbox" name="envelat_doc[always]" value="1"' . checked( '1', get_post_meta( $post->ID, 'envelat_doc_always', true ), false ) . '> ' . esc_html__( 'Goes to every organiser', 'envelat-gestio' ) . '</label></p>';
	echo '<p><strong>' . esc_html__( 'Fields that fill themselves (write them as they are):', 'envelat-gestio' ) . '</strong></p><ul>';
	foreach ( envelat_document_fields() as $key => $label ) {
		echo '<li><code>{' . esc_html( $key ) . '}</code> ' . esc_html( $label ) . '</li>';
	}
	echo '</ul>';
}

function envelat_document_boxes(): void {
	add_meta_box( 'envelat-document', __( 'Where it is used', 'envelat-gestio' ), 'envelat_document_box', 'envelat_document', 'side', 'high' );
}
add_action( 'add_meta_boxes', 'envelat_document_boxes' );

function envelat_document_save_post( int $id ): void {
	if ( isset( $_POST['envelat_document_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['envelat_document_nonce'] ), 'envelat_document' ) && current_user_can( ENVELAT_DOSSIER_CAP ) && ! wp_is_post_revision( $id ) ) {
		envelat_document_meta_save( $id, (array) wp_unslash( $_POST['envelat_doc'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}
}
add_action( 'save_post_envelat_document', 'envelat_document_save_post' );

/** @return int[] documents publicats d'una classe o, sense classe, tots; en l'ordre triat. */
function envelat_documents( string $kind = '' ): array {
	$query = array( 'post_type' => 'envelat_document', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
	if ( $kind ) {
		$query['meta_key']   = 'envelat_doc_kind';
		$query['meta_value'] = $kind;
	}
	return get_posts( $query );
}

/* Les preguntes freqüents són per a tothom: se sumen a les de l'agenda, que ja surten amb [envelat_faq]. */
function envelat_documents_faq( array $pairs ): array {
	foreach ( envelat_documents( 'faq' ) as $id ) {
		$pairs[] = array( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ), trim( html_entity_decode( wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) ), ENT_QUOTES, 'UTF-8' ) ) );
	}
	return $pairs;
}
add_filter( 'envelat_faq_pairs', 'envelat_documents_faq' );

/** Els documents de partida: títol, classe, va a tothom, preguntes per respondre. */
function envelat_starter_documents(): array {
	return array(
		array( __( 'House rules', 'envelat-gestio' ), 'rules', true, __( "Opening hours of {entity}.\n\nWho opens and who closes, and at what time.\n\nNoise inside and outside the buildings: limits and time.\n\nWho pays the fines if the rules are not followed?\n\nWhat is allowed.\n\nWhat is not allowed.\n\nWhat to do if something does not work.\n\nContacts: {contacts}. Person responsible for your event: {responsible}.", 'envelat-gestio' ) ),
		array( __( 'Services we offer', 'envelat-gestio' ), 'service', true, __( "Hall or event direction.\n\nSound and light technicians.\n\nCleaning before and after: rules.\n\nBar and fridges: can the organiser use them?\n\nCatering: who does it? Can food be brought from outside?\n\nWiFi: how to connect and whether it costs anything.\n\nVideo recording: in house or external.\n\nPhotographer for the report.\n\nServices booked for your event: {services}.", 'envelat-gestio' ) ),
		array( __( 'Can food or drink be brought from outside?', 'envelat-gestio' ), 'faq', false, __( 'Write the answer here.', 'envelat-gestio' ) ),
		array( __( 'May the street art on the walls be filmed or photographed?', 'envelat-gestio' ), 'faq', false, __( 'Write the answer here. Check the rights of the artists with a legal adviser.', 'envelat-gestio' ) ),
		array( __( 'Contract for the use of the space', 'envelat-gestio' ), 'contract', true, __( "{entity} lets {organiser} use {rooms} for \"{event}\", on {dates}, with setting up and taking down: {setup}.\n\nPrice: {total}. Deposit for damage: {deposit}.\n\nWrite the conditions here and have them reviewed by a legal adviser.", 'envelat-gestio' ) ),
		array( __( 'Data protection', 'envelat-gestio' ), 'data', true, __( 'Who is responsible for the data, what it is used for, how long it is kept and how to exercise your rights. Have this text reviewed by a legal adviser.', 'envelat-gestio' ) ),
		array( __( 'How to pay', 'envelat-gestio' ), 'payment', true, __( "Total: {total}.\n\nAdvance payment and dates.\n\nDeposit for damage: {deposit}, and when it is returned.\n\n{payment}", 'envelat-gestio' ) ),
	);
}

/** Crea en esborrany els que encara no hi són. @return int quants. */
function envelat_documents_starters(): int {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || get_posts( array( 'post_type' => 'envelat_document', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) ) ) {
		return 0;
	}
	$made = 0;
	foreach ( envelat_starter_documents() as $order => list( $title, $kind, $always, $text ) ) {
		$id = wp_insert_post( wp_slash( array( 'post_type' => 'envelat_document', 'post_status' => 'draft', 'post_title' => $title, 'post_content' => $text, 'menu_order' => $order + 1 ) ) );
		if ( $id ) {
			envelat_document_meta_save( $id, array( 'kind' => $kind, 'always' => $always ) );
			++$made;
		}
	}
	return $made;
}

function envelat_documents_starters_handle(): void {
	check_admin_referer( 'envelat_starters' );
	envelat_documents_starters();
	wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_document' ) );
	exit;
}
add_action( 'admin_post_envelat_starters', 'envelat_documents_starters_handle' );

/** Amb la llista buida, un botó per no començar de zero. */
function envelat_documents_notice(): void {
	$screen = get_current_screen();
	if ( $screen && 'edit-envelat_document' === $screen->id && current_user_can( ENVELAT_DOSSIER_CAP ) && ! get_posts( array( 'post_type' => 'envelat_document', 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids' ) ) ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=envelat_starters' ), 'envelat_starters' );
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Start with the usual documents, as drafts with the questions to answer.', 'envelat-gestio' ) . ' <a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Create the starting documents', 'envelat-gestio' ) . '</a></p></div>';
	}
}
add_action( 'admin_notices', 'envelat_documents_notice' );
