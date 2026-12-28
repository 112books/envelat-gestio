<?php
/**
 * Textos legals i registres d'acceptació. Els registres s'afegeixen, no es modifiquen.
 */

defined( 'ABSPATH' ) || exit;

function envelat_register_consent(): void {
	register_post_type(
		'envelat_record',
		array(
			'public'              => false,
			'show_ui'             => false,
			'show_in_rest'        => false,
			'can_export'          => false,
			'exclude_from_search' => true,
			'supports'            => array( 'title' ),
			// Ningú no els pot editar ni esborrar des de WordPress: són la prova.
			'capabilities'        => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'create_posts', 'delete_posts' ), 'do_not_allow' ),
			'map_meta_cap'        => false,
		)
	);
}
add_action( 'init', 'envelat_register_consent' );

/** Text model: cal que el revisi qui assessora l'entitat. */
function envelat_default_privacy(): string {
	$name = (string) envelat_setting( 'org_name' ) ?: get_bloginfo( 'name' );
	/* translators: 1: nom de l'entitat, 2: correu de contacte. */
	return sprintf( __( "[Template, needs legal review]\nController: %1\$s.\nWhy: to organise the projects you take part in (contract or legitimate interest). Contacting you about future projects needs your consent.\nWho sees your data: the organising team. We do not sell it.\nHow long: 12 months and 1 day after your last project, unless you agree to be contacted again. Acceptance records are kept 3 years.\nYour rights: access, correct, delete, object, restrict and take your data with you, and withdraw consent at any time: %2\$s. You can also complain to the data protection authority.", 'envelat-gestio' ), $name, get_option( 'admin_email' ) );
}

/** Els textos model es desen un cop, en l'idioma del web: no han de canviar segons qui mira. */
function envelat_default_texts(): array {
	$key   = md5( envelat_setting( 'org_name' ) . '|' . get_bloginfo( 'name' ) . '|' . get_option( 'admin_email' ) );
	$saved = get_option( 'envelat_default_texts' );
	if ( is_array( $saved ) && $saved['key'] === $key ) {
		return $saved;
	}
	$switched = switch_to_locale( get_locale() );
	$texts    = array(
		'key'     => $key,
		'privacy' => envelat_default_privacy(),
		'contact' => __( 'I want to be contacted about future projects.', 'envelat-gestio' ),
	);
	if ( $switched ) {
		restore_previous_locale();
	}
	update_option( 'envelat_default_texts', $texts, false );
	return $texts;
}

/** Activitats que encara no han acabat i tenen condicions: són les que cal acceptar. */
function envelat_events_with_terms( int $person ): array {
	$now = current_datetime()->format( 'Y-m-d H:i' );
	return array_values(
		array_filter(
			envelat_person_events( $person ),
			static function ( $event ) use ( $now ) {
				$until = (string) get_post_meta( $event, 'envelat_until', true );
				return ( '' === $until || $until >= $now ) && '' !== envelat_texts( $event )['terms'];
			}
		)
	);
}

/** Les que encara no ha acceptat amb el text d'ara. */
function envelat_pending_terms( int $person ): array {
	$records  = envelat_records( $person );
	$last     = $records ? end( $records ) : null;
	$accepted = $last && ! $last['withdraw'] ? $last['terms'] : array();
	return array_values( array_filter( envelat_events_with_terms( $person ), static fn( $event ) => ( $accepted[ $event ] ?? '' ) !== envelat_texts( $event )['terms'] ) );
}

/** @return array{privacy:string,terms:string,contact:string,hash:string} textos vigents (amb les condicions de l'activitat, si n'hi ha). */
function envelat_texts( int $event = 0 ): array {
	$default = envelat_default_texts();
	$privacy = (string) envelat_setting( 'text_privacy' ) ?: $default['privacy'];
	$contact = (string) envelat_setting( 'text_contact' ) ?: $default['contact'];
	$terms   = $event ? (string) get_post_meta( $event, 'envelat_terms', true ) : '';
	$terms   = $terms ?: ( $event ? (string) envelat_setting( 'text_terms' ) : '' );
	return array(
		'privacy' => $privacy,
		'terms'   => $terms,
		'contact' => $contact,
		'hash'    => hash( 'sha256', $privacy . "\n" . $contact ),
	);
}

/**
 * @param array $choices terms (ids d'activitats acceptades), contact (bool), withdraw (bool).
 */
function envelat_record_add( int $person, array $choices, bool $verified ): int {
	$data = envelat_person( $person );
	if ( ! $data ) {
		return 0;
	}
	$texts   = envelat_texts();
	$records = envelat_records( $person );
	$last    = $records ? end( $records ) : null;
	// El registre nou manté el que ja estava acceptat.
	$terms   = $last && ! $last['withdraw'] && empty( $choices['withdraw'] ) ? $last['terms'] : array();
	foreach ( array_map( 'intval', (array) ( $choices['terms'] ?? array() ) ) as $event ) {
		$text = envelat_texts( $event )['terms'];
		if ( $text ) {
			$terms[ $event ] = $text;
		}
	}
	$withdraw = ! empty( $choices['withdraw'] );
	$record   = array(
		'person'   => $person,
		'name'     => $data['name'],
		'email'    => $data['email'],
		'utc'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
		'verified' => $verified,
		'privacy'  => $texts['privacy'],
		'contact_text' => $texts['contact'],
		'hash'     => $texts['hash'],
		'terms'    => $terms,
		'contact'  => ! $withdraw && ! empty( $choices['contact'] ),
		'withdraw' => $withdraw,
	);
	$id       = (int) wp_insert_post(
		array(
			'post_type'   => 'envelat_record',
			'post_status' => 'private',
			'post_title'  => "record $person {$record['utc']}",
		)
	);
	if ( $id ) {
		update_post_meta( $id, 'envelat_person_id', $person );
		update_post_meta( $id, 'envelat_record_email', wp_slash( $data['email'] ) );
		update_post_meta( $id, 'envelat_record', wp_slash( $record ) );
	}
	return $id;
}

function envelat_record_ids( int $person ): array {
	return array_map(
		'intval',
		get_posts(
			array(
				'post_type'      => 'envelat_record',
				'post_status'    => 'private',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => 'envelat_person_id',
				'meta_value'     => $person,
			)
		)
	);
}

/** Registres d'una persona, del més antic al més nou. */
function envelat_records( int $person ): array {
	return array_map( static fn( $id ) => (array) get_post_meta( $id, 'envelat_record', true ), envelat_record_ids( $person ) );
}

/** 'pending' | 'validated' | 'withdrawn'. */
function envelat_status( int $person ): string {
	$records = envelat_records( $person );
	if ( ! $records ) {
		return 'pending';
	}
	$last = end( $records );
	if ( $last['withdraw'] ) {
		return 'withdrawn';
	}
	if ( envelat_texts()['hash'] !== $last['hash'] ) {
		return 'pending';
	}
	if ( envelat_pending_terms( $person ) ) {
		return 'pending';
	}
	return 'validated';
}
