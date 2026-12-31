<?php
/**
 * Persones amb qui es treballa. Dades privades: fora del web, la cerca, la REST i l'exportació.
 */

defined( 'ABSPATH' ) || exit;

/** Qui pot veure i tocar les dades de les persones. */
defined( 'ENVELAT_PEOPLE_CAP' ) || define( 'ENVELAT_PEOPLE_CAP', 'edit_others_posts' );

function envelat_person_kinds(): array {
	return array(
		'supplier' => __( 'Supplier', 'envelat-gestio' ),
		'client'   => __( 'Client', 'envelat-gestio' ),
		'partner'  => __( 'Collaborator', 'envelat-gestio' ),
		'team'     => __( 'Team', 'envelat-gestio' ),
	);
}

function envelat_register_people(): void {
	$caps = array_fill_keys(
		array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_posts' ),
		ENVELAT_PEOPLE_CAP
	);
	register_post_type(
		'envelat_person',
		array(
			'labels'              => array(
				'name'          => __( 'People', 'envelat-gestio' ),
				'singular_name' => __( 'Person', 'envelat-gestio' ),
				'add_new_item'  => __( 'Add New Person', 'envelat-gestio' ),
				'edit_item'     => __( 'Edit Person', 'envelat-gestio' ),
				'not_found'     => __( 'No people found.', 'envelat-gestio' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_in_rest'        => false,
			'can_export'          => false,
			'show_ui'             => true,
			'show_in_menu'        => 'envelat-programme',
			'supports'            => array( 'title' ),
			'capabilities'        => $caps,
			'map_meta_cap'        => false,
		)
	);
}
add_action( 'init', 'envelat_register_people' );

/** Crea o actualitza una persona; 0 si no es pot. */
function envelat_person_save( array $input, int $id = 0 ): int {
	$name = sanitize_text_field( $input['name'] ?? '' );
	if ( ! current_user_can( ENVELAT_PEOPLE_CAP ) || '' === $name || ( $id && 'envelat_person' !== get_post_type( $id ) ) ) {
		return 0;
	}
	$post = array(
		'ID'          => $id,
		'post_type'   => 'envelat_person',
		'post_status' => 'private',
		'post_title'  => $name,
	);
	$id   = (int) wp_insert_post( wp_slash( $post ) );
	if ( $id ) {
		envelat_person_fields( $id, $input );
	}
	return $id;
}

/** Desa els camps de contacte, ja netejats. */
function envelat_person_fields( int $id, array $input ): void {
	$kind   = $input['kind'] ?? '';
	$fields = array(
		'email'    => sanitize_email( $input['email'] ?? '' ),
		'phone'    => envelat_phone_format( sanitize_text_field( $input['phone'] ?? '' ) ),
		'telegram' => sanitize_text_field( $input['telegram'] ?? '' ),
		'kind'     => array_key_exists( $kind, envelat_person_kinds() ) ? $kind : 'partner',
	);
	// Només es toquen si arriben: hi ha formularis que no els porten.
	if ( isset( $input['speciality'] ) ) {
		$fields['speciality'] = sanitize_text_field( (string) $input['speciality'] );
	}
	if ( isset( $input['web'] ) ) {
		$fields['web'] = esc_url_raw( trim( (string) $input['web'] ), array( 'http', 'https' ) );
	}
	// Si canvia el correu, l'enllaç enviat a l'anterior ja no ha de servir.
	if ( metadata_exists( 'post', $id, 'envelat_email' ) && get_post_meta( $id, 'envelat_email', true ) !== $fields['email'] ) {
		envelat_token_revoke( $id );
	}
	foreach ( $fields as $key => $value ) {
		update_post_meta( $id, "envelat_$key", wp_slash( $value ) );
	}
}

/** @return array{name:string,email:string,phone:string,telegram:string,kind:string}|array{} */
function envelat_person( int $id ): array {
	if ( 'envelat_person' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
		return array();
	}
	$person = array( 'name' => (string) get_post_field( 'post_title', $id ) );
	foreach ( array( 'email', 'phone', 'telegram', 'kind', 'speciality', 'web' ) as $key ) {
		$person[ $key ] = (string) get_post_meta( $id, "envelat_$key", true );
	}
	return $person;
}

function envelat_event_people( int $event ): array {
	return array_map( 'intval', (array) ( get_post_meta( $event, 'envelat_people', true ) ?: array() ) );
}

/** Activitats on participa una persona. */
function envelat_person_events( int $person ): array {
	$ids = get_posts(
		array(
			'post_type'      => 'envelat_event',
			'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => 'envelat_people',
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);
	return array_values( array_filter( $ids, static fn( $id ) => in_array( $person, envelat_event_people( $id ), true ) ) );
}

/** Trucar, escriure o obrir el web amb un clic. */
function envelat_phone_links( string $phone ): string {
	$digits = preg_replace( '/\D/', '', envelat_phone_format( $phone ) );
	if ( ! $digits ) {
		return '';
	}
	return '<a href="tel:+' . esc_attr( $digits ) . '">' . esc_html( envelat_phone_format( $phone ) ) . '</a> · <a href="https://wa.me/' . esc_attr( $digits ) . '" target="_blank" rel="noopener noreferrer">WhatsApp</a>';
}

function envelat_email_link( string $email ): string {
	return $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : '';
}

function envelat_web_link( string $web ): string {
	return $web ? '<a href="' . esc_url( $web ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( preg_replace( '#^https?://#', '', $web ) ) . '</a>' : '';
}

function envelat_person_box( WP_Post $post ): void {
	wp_nonce_field( 'envelat_person', 'envelat_person_nonce' );
	$person = envelat_person( $post->ID );
	$fields = array(
		'email'    => array( __( 'Email', 'envelat-gestio' ), 'email' ),
		'phone'    => array( __( 'Phone', 'envelat-gestio' ), 'tel' ),
		'telegram' => array( 'Telegram', 'text' ),
		'speciality' => array( __( 'Speciality', 'envelat-gestio' ), 'text' ),
		'web'        => array( __( 'Website', 'envelat-gestio' ), 'url' ),
	);
	echo '<p>';
	foreach ( $fields as $key => list( $label, $type ) ) {
		envelat_field( $label, "envelat_person[$key]", (string) ( $person[ $key ] ?? '' ), $type, 'class="regular-text"' );
	}
	envelat_select( __( 'Kind', 'envelat-gestio' ), 'envelat_person[kind]', envelat_person_kinds(), (string) ( $person['kind'] ?? 'partner' ) );
	$word = envelat_person_word( $post->ID );
	if ( $word ) {
		echo '</p><p><strong>' . esc_html__( 'Trust word:', 'envelat-gestio' ) . ' ' . esc_html( $word ) . '</strong><br>' . esc_html__( 'Tell it to them by phone or in person before sending the link.', 'envelat-gestio' );
	}
	echo '</p><p class="description">' . esc_html__( 'Keep only what you need. Do not write health data here.', 'envelat-gestio' ) . '</p>';
}

function envelat_event_people_box( WP_Post $post ): void {
	wp_nonce_field( 'envelat_people', 'envelat_people_nonce' );
	$chosen = envelat_event_people( $post->ID );
	$people = get_posts(
		array(
			'post_type'      => 'envelat_person',
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	if ( ! $people ) {
		echo '<p>' . esc_html__( 'No people found.', 'envelat-gestio' ) . '</p>';
		return;
	}
	echo '<div style="max-height:12em;overflow:auto">';
	foreach ( $people as $person ) {
		printf(
			'<label style="display:block"><input type="checkbox" name="envelat_people[]" value="%d"%s> %s</label>',
			(int) $person->ID,
			checked( in_array( $person->ID, $chosen, true ), true, false ),
			esc_html( $person->post_title )
		);
	}
	echo '</div>';
}

function envelat_people_boxes(): void {
	add_meta_box( 'envelat-person', __( 'Contact details', 'envelat-gestio' ), 'envelat_person_box', 'envelat_person', 'normal', 'high' );
	if ( current_user_can( ENVELAT_PEOPLE_CAP ) ) {
		add_meta_box( 'envelat-people', __( 'People', 'envelat-gestio' ), 'envelat_event_people_box', 'envelat_event', 'side' );
	}
}
add_action( 'add_meta_boxes', 'envelat_people_boxes' );

function envelat_save_person_post( int $post_id ): void {
	if ( ! isset( $_POST['envelat_person_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['envelat_person_nonce'] ), 'envelat_person' ) || ! current_user_can( ENVELAT_PEOPLE_CAP ) ) {
		return;
	}
	envelat_person_fields( $post_id, (array) wp_unslash( $_POST['envelat_person'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
}
add_action( 'save_post_envelat_person', 'envelat_save_person_post' );

/** Les persones es desen sempre com a privades, encara que es triï "Publica". */
function envelat_keep_person_private( array $data ): array {
	if ( 'envelat_person' === $data['post_type'] && in_array( $data['post_status'], array( 'publish', 'future', 'pending', 'draft' ), true ) ) {
		$data['post_status'] = 'private';
	}
	return $data;
}
add_filter( 'wp_insert_post_data', 'envelat_keep_person_private' );

function envelat_save_event_people( int $post_id ): void {
	if ( ! isset( $_POST['envelat_people_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['envelat_people_nonce'] ), 'envelat_people' ) || ! current_user_can( ENVELAT_PEOPLE_CAP ) ) {
		return;
	}
	$ids = array_map( 'absint', (array) wp_unslash( $_POST['envelat_people'] ?? array() ) );
	$ids = array_values( array_filter( $ids, static fn( $id ) => 'envelat_person' === get_post_type( $id ) ) );
	update_post_meta( $post_id, 'envelat_people', $ids );
}
add_action( 'save_post_envelat_event', 'envelat_save_event_people' );
