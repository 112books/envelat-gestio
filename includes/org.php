<?php
/**
 * Organitzacions: qui organitza, amb els contactes, l'equip que ve sempre, les dades fiscals i les factures.
 * Privades: fora del web, la cerca, la REST i l'exportació, com les persones.
 */

defined( 'ABSPATH' ) || exit;

function envelat_register_orgs(): void {
	register_post_type(
		'envelat_org',
		array(
			'labels'              => array(
				'name'          => __( 'Organisations', 'envelat-gestio' ),
				'singular_name' => __( 'Organising body', 'envelat-gestio' ),
				'add_new_item'  => __( 'Add an organisation', 'envelat-gestio' ),
				'edit_item'     => __( 'Organising body', 'envelat-gestio' ),
				'all_items'     => __( 'Organisations', 'envelat-gestio' ),
				'not_found'     => __( 'No organisations yet.', 'envelat-gestio' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_in_rest'        => false,
			'can_export'          => false,
			'show_ui'             => true,
			'show_in_menu'        => 'envelat-programme',
			'supports'            => array( 'title' ),
			'map_meta_cap'        => false,
			'capabilities'        => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'create_posts' ), ENVELAT_PEOPLE_CAP ),
		)
	);
}
add_action( 'init', 'envelat_register_orgs' );

/** Encara que es premi «Desa», queda privada. */
function envelat_keep_org_private( array $data ): array {
	if ( 'envelat_org' === $data['post_type'] && in_array( $data['post_status'], array( 'publish', 'future', 'pending', 'draft' ), true ) ) {
		$data['post_status'] = 'private';
	}
	return $data;
}
add_filter( 'wp_insert_post_data', 'envelat_keep_org_private' );

function envelat_org_fiscal_fields(): array {
	return array(
		'legal_name'    => __( 'Legal name', 'envelat-gestio' ),
		'tax_id'        => __( 'Tax ID', 'envelat-gestio' ),
		'address'       => __( 'Address', 'envelat-gestio' ),
		'billing_email' => __( 'Email for invoices', 'envelat-gestio' ),
	);
}

/** @return array{name:string,contacts:array,team:array,fiscal:array<string,string>,invoices:array,notes:string} */
function envelat_org( int $id ): array {
	$rows   = static fn( string $key ) => array_values( (array) ( get_post_meta( $id, "envelat_o_$key", true ) ?: array() ) );
	$fiscal = (array) ( get_post_meta( $id, 'envelat_o_fiscal', true ) ?: array() );
	return array(
		'name'     => html_entity_decode( (string) get_post_field( 'post_title', $id, 'raw' ), ENT_QUOTES, 'UTF-8' ),
		'contacts' => $rows( 'contacts' ),
		'team'     => $rows( 'team' ),
		'fiscal'   => $fiscal + array_fill_keys( array_keys( envelat_org_fiscal_fields() ), '' ),
		'invoices' => $rows( 'invoices' ),
		'notes'    => (string) get_post_meta( $id, 'envelat_o_notes', true ),
	);
}

/** Desa només els apartats que arriben. */
function envelat_org_save( int $id, array $input ): void {
	if ( ! current_user_can( ENVELAT_PEOPLE_CAP ) || 'envelat_org' !== get_post_type( $id ) ) {
		return;
	}
	$text  = static fn( $value ) => sanitize_text_field( (string) $value );
	$store = static fn( string $key, $value ) => ( array() === $value || '' === $value ) ? delete_post_meta( $id, "envelat_o_$key" ) : update_post_meta( $id, "envelat_o_$key", wp_slash( $value ) );
	if ( isset( $input['contacts'] ) ) {
		$out = array();
		foreach ( (array) $input['contacts'] as $row ) {
			$contact = array( 'name' => $text( $row['name'] ?? '' ), 'role' => $text( $row['role'] ?? '' ), 'email' => sanitize_email( (string) ( $row['email'] ?? '' ) ), 'phone' => envelat_phone_format( $text( $row['phone'] ?? '' ) ) );
			if ( '' !== $contact['name'] || '' !== $contact['email'] ) {
				$out[] = $contact;
			}
		}
		$store( 'contacts', $out );
	}
	if ( isset( $input['team'] ) ) {
		$store( 'team', envelat_team_clean( (array) $input['team'] ) );
	}
	if ( isset( $input['fiscal'] ) ) {
		$fiscal = array();
		foreach ( array_keys( envelat_org_fiscal_fields() ) as $key ) {
			$value          = (string) ( $input['fiscal'][ $key ] ?? '' );
			$fiscal[ $key ] = 'billing_email' === $key ? sanitize_email( $value ) : $text( $value );
		}
		$store( 'fiscal', array_filter( $fiscal ) );
	}
	if ( isset( $input['invoices'] ) ) {
		$out = array();
		foreach ( (array) $input['invoices'] as $row ) {
			$invoice = array( 'number' => $text( $row['number'] ?? '' ), 'date' => envelat_clean_date( (string) ( $row['date'] ?? '' ) ), 'amount' => envelat_cents( $row['amount'] ?? '' ), 'concept' => $text( $row['concept'] ?? '' ), 'paid' => ! empty( $row['paid'] ) );
			if ( '' !== $invoice['number'] || $invoice['amount'] ) {
				$out[] = $invoice;
			}
		}
		$store( 'invoices', $out );
	}
	if ( isset( $input['notes'] ) ) {
		$store( 'notes', sanitize_textarea_field( (string) $input['notes'] ) );
	}
}

/** @return int[] les propostes d'una organització. */
function envelat_org_dossiers( int $org ): array {
	return array_map( 'intval', get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => 'envelat_d_org', 'meta_value' => (string) $org, 'orderby' => 'ID', 'order' => 'ASC' ) ) );
}

/** En triar l'organització a una proposta: omple el que és buit i, si es demana, hi afegeix el seu equip. */
function envelat_org_apply( int $dossier, array $input ): void {
	if ( ! isset( $input['org'] ) || ! current_user_can( ENVELAT_PEOPLE_CAP ) ) {
		return;
	}
	$org = absint( $input['org'] );
	if ( 'envelat_org' !== get_post_type( $org ) ) {
		delete_post_meta( $dossier, 'envelat_d_org' );
		return;
	}
	update_post_meta( $dossier, 'envelat_d_org', (string) $org );
	$data    = envelat_org( $org );
	$contact = $data['contacts'][0] ?? array();
	$fill    = array(
		'proposer'  => $data['name'],
		'contact'   => implode( ' · ', array_filter( array( $contact['name'] ?? '', $contact['phone'] ?? '', $contact['email'] ?? '' ) ) ),
		'org_email' => $contact['email'] ?? '',
	);
	foreach ( $fill as $key => $value ) {
		if ( '' !== $value && '' === (string) envelat_dossier_get( $dossier, $key ) ) {
			update_post_meta( $dossier, "envelat_d_$key", wp_slash( $value ) );
		}
	}
	if ( ! empty( $input['org_team'] ) && $data['team'] ) {
		$team = (array) ( envelat_dossier_get( $dossier, 'team' ) ?: array() );
		foreach ( $data['team'] as $member ) {
			if ( ! in_array( $member['name'], array_column( $team, 'name' ), true ) ) {
				$team[] = $member;
			}
		}
		update_post_meta( $dossier, 'envelat_d_team', wp_slash( envelat_team_clean( $team ) ) );
	}
}

/** El desplegable de la proposta. */
function envelat_org_select( int $dossier ): void {
	if ( ! current_user_can( ENVELAT_PEOPLE_CAP ) ) {
		return;
	}
	$options = array( 0 => '—' );
	foreach ( get_posts( array( 'post_type' => 'envelat_org', 'post_status' => 'private', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $org ) {
		$options[ $org->ID ] = html_entity_decode( $org->post_title, ENT_QUOTES, 'UTF-8' );
	}
	$chosen = (int) get_post_meta( $dossier, 'envelat_d_org', true );
	echo '<p>';
	envelat_dossier_select( 'envelat_d[org]', $options, $chosen, __( 'Organising body', 'envelat-gestio' ) );
	echo '<label style="display:inline-block;margin:0 1em .8em 0"><input type="checkbox" name="envelat_d[org_team]" value="1"> ' . esc_html__( 'Add its usual team when saving', 'envelat-gestio' ) . '</label>';
	if ( $chosen && 'envelat_org' === get_post_type( $chosen ) ) {
		echo ' <a href="' . esc_url( (string) get_edit_post_link( $chosen ) ) . '">' . esc_html__( 'Open its sheet', 'envelat-gestio' ) . '</a>';
	}
	echo '</p><p class="description">' . esc_html__( 'The group or company behind the proposal. Choose it and the empty fields are filled in from its sheet. If it is not on the list, create it in Programming, Organisations.', 'envelat-gestio' ) . '</p>';
}

/** Una taula de files editables, amb dues de buides per afegir-ne. */
function envelat_org_rows( string $name, array $columns, array $rows, string $prefix = 'envelat_o' ): void {
	echo '<table class="widefat striped envelat-rows"><thead><tr>';
	foreach ( $columns as list( $label ) ) {
		echo '<th scope="col">' . esc_html( $label ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	foreach ( array_merge( $rows, array( array(), array() ) ) as $i => $row ) {
		echo '<tr>';
		foreach ( $columns as $key => list( $label, $type ) ) {
			$field = esc_attr( "{$prefix}[$name][$i][$key]" );
			$value = $row[ $key ] ?? '';
			echo '<td data-label="' . esc_attr( $label ) . '">';
			if ( is_array( $type ) ) {
				echo '<select name="' . $field . '" aria-label="' . esc_attr( $label ) . '"><option value="">—</option>'; // phpcs:ignore WordPress.Security.EscapeOutput
				foreach ( $type as $option => $text ) {
					echo '<option value="' . esc_attr( $option ) . '"' . selected( $value, $option, false ) . '>' . esc_html( $text ) . '</option>';
				}
				echo '</select>';
			} elseif ( 'checkbox' === $type ) {
				echo '<input type="checkbox" name="' . $field . '" value="1" aria-label="' . esc_attr( $label ) . '"' . checked( ! empty( $value ), true, false ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				if ( 'amount' === $key ) {
					$value = $value ? number_format( $value / 100, 2, ',', '' ) : '';
				}
				echo '<input type="' . esc_attr( $type ) . '" name="' . $field . '" value="' . esc_attr( (string) $value ) . '" aria-label="' . esc_attr( $label ) . '" style="width:100%">'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

function envelat_org_box( WP_Post $post ): void {
	wp_nonce_field( 'envelat_org', 'envelat_org_nonce' );
	$data = envelat_org( $post->ID );
	echo '<h3>' . esc_html__( 'Contacts', 'envelat-gestio' ) . '</h3><p class="description">' . esc_html__( 'Who to talk to and what they do in the organisation. The first one is used to fill in proposals.', 'envelat-gestio' ) . '</p>';
	envelat_org_rows( 'contacts', array( 'name' => array( __( 'Name', 'envelat-gestio' ), 'text' ), 'role' => array( __( 'Position', 'envelat-gestio' ), 'text' ), 'email' => array( __( 'Email', 'envelat-gestio' ), 'email' ), 'phone' => array( __( 'Phone', 'envelat-gestio' ), 'tel' ) ), $data['contacts'] );
	echo '<h3>' . esc_html__( 'Usual team', 'envelat-gestio' ) . '</h3><p class="description">' . esc_html__( 'The people who usually come. Add them to a proposal with one tick.', 'envelat-gestio' ) . '</p>';
	envelat_org_rows( 'team', array( 'role' => array( __( 'Role', 'envelat-gestio' ), envelat_roles() ), 'name' => array( __( 'Name', 'envelat-gestio' ), 'text' ), 'phone' => array( __( 'Phone', 'envelat-gestio' ), 'tel' ) ), $data['team'] );
	echo '<h3>' . esc_html__( 'Tax details', 'envelat-gestio' ) . '</h3><p>';
	foreach ( envelat_org_fiscal_fields() as $key => $label ) {
		envelat_field( $label, "envelat_o[fiscal][$key]", (string) $data['fiscal'][ $key ], 'billing_email' === $key ? 'email' : 'text', 'class="regular-text"' );
	}
	echo '</p><p class="description">' . esc_html__( 'What you need to invoice them.', 'envelat-gestio' ) . '</p><h3>' . esc_html__( 'Invoices', 'envelat-gestio' ) . '</h3><p class="description">' . esc_html__( 'A note of each one, not the accounting. Keep the files where you keep them now.', 'envelat-gestio' ) . '</p>';
	envelat_org_rows( 'invoices', array( 'number' => array( __( 'Number', 'envelat-gestio' ), 'text' ), 'date' => array( __( 'Date', 'envelat-gestio' ), 'date' ), 'amount' => array( __( 'Amount', 'envelat-gestio' ), 'text' ), 'concept' => array( __( 'Concept', 'envelat-gestio' ), 'text' ), 'paid' => array( __( 'Paid', 'envelat-gestio' ), 'checkbox' ) ), $data['invoices'] );
	echo '<p><label>' . esc_html__( 'Notes', 'envelat-gestio' ) . '<br><textarea name="envelat_o[notes]" rows="3" class="large-text">' . esc_textarea( $data['notes'] ) . '</textarea></label></p>';
	$dossiers = envelat_org_dossiers( $post->ID );
	if ( $dossiers ) {
		echo '<h3>' . esc_html__( 'Its proposals', 'envelat-gestio' ) . '</h3><ul>';
		foreach ( $dossiers as $id ) {
			echo '<li><a href="' . esc_url( (string) get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></li>';
		}
		echo '</ul>';
	}
}

function envelat_org_boxes(): void {
	add_meta_box( 'envelat-org', __( 'Organising body', 'envelat-gestio' ), 'envelat_org_box', 'envelat_org', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'envelat_org_boxes' );

function envelat_org_save_post( int $post_id ): void {
	if ( isset( $_POST['envelat_org_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['envelat_org_nonce'] ), 'envelat_org' ) ) {
		envelat_org_save( $post_id, (array) wp_unslash( $_POST['envelat_o'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- es neteja camp a camp.
	}
}
add_action( 'save_post_envelat_org', 'envelat_org_save_post' );

/** @return int[] */
function envelat_org_ids(): array {
	return array_map( 'intval', get_posts( array( 'post_type' => 'envelat_org', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) );
}

function envelat_org_privacy_export( string $email ): array {
	$data = array();
	foreach ( envelat_org_ids() as $id ) {
		foreach ( envelat_org( $id )['contacts'] as $i => $contact ) {
			if ( 0 === strcasecmp( $contact['email'], $email ) ) {
				$items = array( array( 'name' => 'organisation', 'value' => envelat_org( $id )['name'] ) );
				foreach ( $contact as $name => $value ) {
					$items[] = array( 'name' => $name, 'value' => $value );
				}
				$data[] = array( 'group_id' => 'envelat-orgs', 'group_label' => 'Envelat', 'item_id' => "envelat-org-$id-$i", 'data' => $items );
			}
		}
	}
	return array( 'data' => $data, 'done' => true );
}

function envelat_org_privacy_erase( string $email ): array {
	$removed = 0;
	foreach ( envelat_org_ids() as $id ) {
		$contacts = envelat_org( $id )['contacts'];
		$left     = array_values( array_filter( $contacts, static fn( $contact ) => 0 !== strcasecmp( $contact['email'], $email ) ) );
		if ( count( $left ) !== count( $contacts ) ) {
			$removed += count( $contacts ) - count( $left );
			$left ? update_post_meta( $id, 'envelat_o_contacts', wp_slash( $left ) ) : delete_post_meta( $id, 'envelat_o_contacts' );
		}
	}
	return array( 'items_removed' => $removed, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $list ) {
		$list['envelat-orgs'] = array( 'exporter_friendly_name' => 'Envelat', 'callback' => 'envelat_org_privacy_export' );
		return $list;
	}
);
add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $list ) {
		$list['envelat-orgs'] = array( 'eraser_friendly_name' => 'Envelat', 'callback' => 'envelat_org_privacy_erase' );
		return $list;
	}
);
