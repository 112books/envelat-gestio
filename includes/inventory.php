<?php
/**
 * L'inventari de material: què hi ha, on és, si funciona i quant en queda. Un servei és la feina
 * d'algú; el material són objectes. El pressupost suma tots dos.
 */

defined( 'ABSPATH' ) || exit;

function envelat_register_items(): void {
	register_post_type(
		'envelat_item',
		array(
			'labels'       => array(
				'name'          => __( 'Equipment', 'envelat-gestio' ),
				'singular_name' => __( 'Equipment', 'envelat-gestio' ),
				'add_new_item'  => __( 'Add equipment', 'envelat-gestio' ),
				'edit_item'     => __( 'Equipment sheet', 'envelat-gestio' ),
				'all_items'     => __( 'Equipment', 'envelat-gestio' ),
				'not_found'     => __( 'No equipment yet.', 'envelat-gestio' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => 'envelat-programme',
			'show_in_rest' => false,
			'supports'     => array( 'title', 'thumbnail' ),
			'map_meta_cap' => false,
			'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'create_posts' ), ENVELAT_DOSSIER_CAP ),
		)
	);
	register_taxonomy(
		'envelat_item_family',
		'envelat_item',
		array(
			'labels'       => array(
				'name'          => __( 'Equipment families', 'envelat-gestio' ),
				'singular_name' => __( 'Family', 'envelat-gestio' ),
				'add_new_item'  => __( 'Add a family', 'envelat-gestio' ),
				'edit_item'     => __( 'Edit family', 'envelat-gestio' ),
				'all_items'     => __( 'All families', 'envelat-gestio' ),
				'not_found'     => __( 'No families yet.', 'envelat-gestio' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_rest' => false,
			'hierarchical' => true,
			'capabilities' => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), ENVELAT_DOSSIER_CAP ),
		)
	);
}
add_action( 'init', 'envelat_register_items' );

/** Les famílies habituals, una sola vegada. */
function envelat_item_families_seed(): void {
	if ( get_option( 'envelat_item_families_seeded' ) || ! taxonomy_exists( 'envelat_item_family' ) ) {
		return;
	}
	update_option( 'envelat_item_families_seeded', 1, false );
	foreach ( array( __( 'Furniture', 'envelat-gestio' ), __( 'Sound', 'envelat-gestio' ), __( 'Lighting', 'envelat-gestio' ), __( 'Computers and projectors', 'envelat-gestio' ), __( 'Bar and climate', 'envelat-gestio' ) ) as $name ) {
		wp_insert_term( $name, 'envelat_item_family' );
	}
}
add_action( 'admin_init', 'envelat_item_families_seed' );

function envelat_item_states(): array {
	return array(
		'working'  => __( 'Works', 'envelat-gestio' ),
		'workshop' => __( 'In the workshop', 'envelat-gestio' ),
		'broken'   => __( 'Broken', 'envelat-gestio' ),
		'retired'  => __( 'Written off', 'envelat-gestio' ),
	);
}

function envelat_item_loan_levels(): array {
	return array(
		'free'     => __( 'No problem', 'envelat-gestio' ),
		'approval' => __( 'Needs approval', 'envelat-gestio' ),
		'no'       => __( 'Not lent', 'envelat-gestio' ),
	);
}

function envelat_item( int $id ): array {
	$get  = static fn( string $key ) => (string) get_post_meta( $id, "envelat_i_$key", true );
	$rows = static fn( string $key ) => array_values( (array) ( get_post_meta( $id, "envelat_i_$key", true ) ?: array() ) );
	return array(
		'name'         => html_entity_decode( (string) get_post_field( 'post_title', $id, 'raw' ), ENT_QUOTES, 'UTF-8' ),
		'counting'     => in_array( $get( 'counting' ), array( 'unit', 'pack' ), true ) ? $get( 'counting' ) : 'lot',
		'parts'        => $rows( 'parts' ),
		'quantity'     => (int) $get( 'quantity' ),
		'not_working'  => (int) $get( 'not_working' ),
		'units'        => $rows( 'units' ),
		'repairs'      => $rows( 'repairs' ),
		'place'        => $get( 'place' ),
		'bought'       => $get( 'bought' ),
		'bought_from'  => $get( 'bought_from' ),
		'cost'         => (int) $get( 'cost' ),
		'warranty'     => $get( 'warranty' ),
		'responsible'  => (int) $get( 'responsible' ),
		'loan'         => isset( envelat_item_loan_levels()[ $get( 'loan' ) ] ) ? $get( 'loan' ) : 'approval',
		'max_days'     => (int) $get( 'max_days' ),
		'instructions' => $get( 'instructions' ),
		'price'        => (int) $get( 'price' ),
		'included'     => (bool) $get( 'included' ),
	);
}

/** Desa només els camps que arriben. */
function envelat_item_save( int $id, array $input ): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_item' !== get_post_type( $id ) ) {
		return;
	}
	$text = static fn( $value ) => sanitize_text_field( (string) $value );
	foreach ( array( 'counting', 'quantity', 'not_working', 'units', 'parts', 'repairs', 'place', 'bought', 'bought_from', 'cost', 'warranty', 'responsible', 'loan', 'max_days', 'instructions', 'price', 'included' ) as $key ) {
		if ( ! isset( $input[ $key ] ) ) {
			continue;
		}
		$raw = $input[ $key ];
		if ( 'units' === $key ) {
			$value = array();
			foreach ( (array) $raw as $row ) {
				$serial = $text( $row['serial'] ?? '' );
				$state  = (string) ( $row['state'] ?? '' );
				if ( '' !== $serial || isset( envelat_item_states()[ $state ] ) ) {
					$value[] = array( 'serial' => $serial, 'state' => isset( envelat_item_states()[ $state ] ) ? $state : 'working', 'note' => $text( $row['note'] ?? '' ) );
				}
			}
		} elseif ( 'parts' === $key ) {
			$value = array();
			foreach ( (array) $raw as $row ) {
				$part = absint( $row['item'] ?? 0 );
				// Un pack només porta peces soltes: mai ell mateix ni un altre pack.
				if ( $part && $part !== $id && 'envelat_item' === get_post_type( $part ) && 'pack' !== envelat_item( $part )['counting'] ) {
					$value[] = array( 'item' => $part, 'qty' => max( 1, absint( $row['qty'] ?? 1 ) ) );
				}
			}
		} elseif ( 'repairs' === $key ) {
			$value = array();
			foreach ( (array) $raw as $row ) {
				$repair = array( 'date' => envelat_clean_date( (string) ( $row['date'] ?? '' ) ), 'concept' => $text( $row['concept'] ?? '' ), 'amount' => envelat_cents( $row['amount'] ?? '' ), 'who' => $text( $row['who'] ?? '' ) );
				if ( '' !== $repair['concept'] ) {
					$value[] = $repair;
				}
			}
		} else {
			$value = match ( $key ) {
				'counting'                                                    => in_array( $raw, array( 'unit', 'pack' ), true ) ? $raw : 'lot',
				'quantity', 'not_working', 'responsible', 'max_days'          => absint( $raw ) ? (string) absint( $raw ) : '',
				'cost', 'price'                                               => '' === trim( (string) $raw ) ? '' : (string) envelat_cents( $raw ),
				'bought', 'warranty'                                          => envelat_clean_date( (string) $raw ),
				'loan'                                                        => isset( envelat_item_loan_levels()[ $raw ] ) ? $raw : '',
				'included'                                                    => empty( $raw ) ? '' : '1',
				'instructions'                                                => sanitize_textarea_field( (string) $raw ),
				default                                                       => $text( $raw ),
			};
		}
		( '' === $value || array() === $value ) ? delete_post_meta( $id, "envelat_i_$key" ) : update_post_meta( $id, "envelat_i_$key", wp_slash( $value ) );
	}
}

/** Quants packs sencers surten amb les peces que hi ha ($how: envelat_item_available o envelat_item_total). */
function envelat_item_packs( array $parts, callable $how ): int {
	$packs = array_map( static fn( $part ) => 'envelat_item' === get_post_type( $part['item'] ) ? intdiv( $how( $part['item'] ), $part['qty'] ) : 0, $parts );
	return $packs ? min( $packs ) : 0;
}

/** @return string[] el que falta per tenir almenys un pack sencer. */
function envelat_item_missing( int $id ): array {
	$out = array();
	foreach ( envelat_item( $id )['parts'] as $part ) {
		$have = 'envelat_item' === get_post_type( $part['item'] ) ? envelat_item_available( $part['item'] ) : 0;
		if ( $have < $part['qty'] ) {
			/* translators: 1: piece, 2: how many are missing. */
			$out[] = sprintf( __( '%1$s: %2$d missing', 'envelat-gestio' ), envelat_item( $part['item'] )['name'], $part['qty'] - $have );
		}
	}
	return $out;
}

/** Quantes n'hi ha, sense les de baixa. */
function envelat_item_total( int $id ): int {
	$item = envelat_item( $id );
	if ( 'pack' === $item['counting'] ) {
		return envelat_item_packs( $item['parts'], 'envelat_item_total' );
	}
	return 'unit' === $item['counting'] ? count( array_filter( $item['units'], static fn( $unit ) => 'retired' !== $unit['state'] ) ) : $item['quantity'];
}

/** Quantes funcionen: són les que es poden comptar per a un esdeveniment. */
function envelat_item_available( int $id ): int {
	$item = envelat_item( $id );
	if ( 'pack' === $item['counting'] ) {
		return envelat_item_packs( $item['parts'], 'envelat_item_available' );
	}
	if ( 'unit' === $item['counting'] ) {
		return count( array_filter( $item['units'], static fn( $unit ) => 'working' === $unit['state'] ) );
	}
	return max( 0, $item['quantity'] - $item['not_working'] );
}

function envelat_item_family( int $id ): string {
	$terms = get_the_terms( $id, 'envelat_item_family' );
	return is_array( $terms ) && $terms ? html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' ) : '';
}

/** Passa un servei que en realitat és material a l'inventari. Conserva el número: els pressupostos no canvien. */
function envelat_item_from_service( int $id ): bool {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_service' !== get_post_type( $id ) ) {
		return false;
	}
	$data = envelat_service( $id );
	wp_set_object_terms( $id, array(), 'envelat_service_type' );
	set_post_type( $id, 'envelat_item' );
	envelat_item_save(
		$id,
		array(
			'counting'     => 'lot',
			'quantity'     => $data['stock'] ?: 1,
			'price'        => $data['price'] ? number_format( $data['price'] / 100, 2, ',', '' ) : '',
			'included'     => $data['included'] ? '1' : '',
			'instructions' => $data['conditions'],
		)
	);
	foreach ( array( 'price', 'unit', 'included', 'external', 'stock', 'provider', 'conditions', 'contact', 'phone', 'email', 'web', 'speciality' ) as $key ) {
		delete_post_meta( $id, "envelat_s_$key" );
	}
	return true;
}

function envelat_item_move_action( array $actions, WP_Post $post ): array {
	if ( 'envelat_service' === $post->post_type && current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		$url                     = wp_nonce_url( admin_url( "admin-post.php?action=envelat_to_item&id=$post->ID" ), "envelat_to_item_$post->ID" );
		$actions['envelat_item'] = '<a href="' . esc_url( $url ) . '" onclick="return confirm(\'' . esc_js( __( 'Move it to Equipment? Budgets already made do not change.', 'envelat-gestio' ) ) . '\')">' . esc_html__( 'It is equipment: move it', 'envelat-gestio' ) . '</a>';
	}
	return $actions;
}
add_filter( 'post_row_actions', 'envelat_item_move_action', 10, 2 );

function envelat_item_move_handle(): void {
	$id = absint( $_GET['id'] ?? 0 );
	check_admin_referer( 'envelat_to_item_' . $id );
	if ( ! envelat_item_from_service( $id ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat-gestio' ), 403 );
	}
	wp_safe_redirect( admin_url( "post.php?post=$id&action=edit" ) );
	exit;
}
add_action( 'admin_post_envelat_to_item', 'envelat_item_move_handle' );

function envelat_item_columns( array $columns ): array {
	return array( 'cb' => $columns['cb'] ?? '', 'title' => __( 'Name', 'envelat-gestio' ), 'envelat_family' => __( 'Family', 'envelat-gestio' ), 'envelat_stock' => __( 'Available', 'envelat-gestio' ), 'envelat_place' => __( 'Where it is', 'envelat-gestio' ), 'envelat_loan' => __( 'Lending', 'envelat-gestio' ) );
}
add_filter( 'manage_envelat_item_posts_columns', 'envelat_item_columns' );

function envelat_item_column( string $column, int $id ): void {
	$item = envelat_item( $id );
	if ( 'envelat_family' === $column ) {
		echo esc_html( envelat_item_family( $id ) ?: '—' );
	} elseif ( 'envelat_stock' === $column ) {
		/* translators: 1: working units, 2: all units. */
		echo esc_html( sprintf( __( '%1$d of %2$d', 'envelat-gestio' ), envelat_item_free( $id ), envelat_item_total( $id ) ) );
		$out = envelat_item_available( $id ) - envelat_item_free( $id );
		if ( $out > 0 ) {
			/* translators: %d: units lent. */
			echo '<br>' . esc_html( sprintf( __( '%d out on loan', 'envelat-gestio' ), $out ) );
		}
		foreach ( envelat_item_missing( $id ) as $missing ) {
			echo '<br><strong>' . esc_html( $missing ) . '</strong>';
		}
	} elseif ( 'envelat_place' === $column ) {
		echo esc_html( $item['place'] ?: '—' );
	} elseif ( 'envelat_loan' === $column ) {
		echo esc_html( envelat_item_loan_levels()[ $item['loan'] ] );
	}
}
add_action( 'manage_envelat_item_posts_custom_column', 'envelat_item_column', 10, 2 );

function envelat_item_filter( string $type ): void {
	if ( 'envelat_item' !== $type ) {
		return;
	}
	$families = get_terms( array( 'taxonomy' => 'envelat_item_family', 'hide_empty' => true ) );
	if ( ! is_array( $families ) || ! $families ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
	$chosen = sanitize_title( wp_unslash( $_GET['envelat_item_family'] ?? '' ) );
	echo '<label class="screen-reader-text" for="envelat-family">' . esc_html__( 'Family', 'envelat-gestio' ) . '</label><select id="envelat-family" name="envelat_item_family"><option value="">' . esc_html__( 'All families', 'envelat-gestio' ) . '</option>';
	foreach ( $families as $term ) {
		echo '<option value="' . esc_attr( $term->slug ) . '"' . selected( $chosen, $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
	}
	echo '</select>';
}
add_action( 'restrict_manage_posts', 'envelat_item_filter' );

function envelat_item_box( WP_Post $post ): void {
	wp_nonce_field( 'envelat_item', 'envelat_item_nonce' );
	$item  = envelat_item( $post->ID );
	$money = static fn( int $cents ) => $cents ? number_format( $cents / 100, 2, ',', '' ) : '';
	$field = static fn( string $label, string $key, $value, string $type = 'text', string $attr = 'class="regular-text"' ) => envelat_field( $label, "envelat_i[$key]", (string) $value, $type, $attr );
	$head  = static function ( string $title, string $help ) {
		echo '<h3>' . esc_html( $title ) . '</h3><p class="description">' . esc_html( $help ) . '</p>';
	};

	$head( __( 'How many there are', 'envelat-gestio' ), __( 'By lot: things that are all alike and counted together, such as 80 chairs. By unit: each one with its serial number and state, such as three projectors. Pack: pieces that go together and are asked for at once, such as a sound system with its desk, speakers and microphones; how many there are comes from its pieces.', 'envelat-gestio' ) );
	echo '<p>';
	foreach ( array( 'lot' => __( 'By lot', 'envelat-gestio' ), 'unit' => __( 'By unit', 'envelat-gestio' ), 'pack' => __( 'Pack', 'envelat-gestio' ) ) as $value => $label ) {
		printf( '<label style="margin-right:1.5em"><input type="radio" name="envelat_i[counting]" value="%s"%s> %s</label>', esc_attr( $value ), checked( $item['counting'], $value, false ), esc_html( $label ) );
	}
	echo '</p><div data-counting="lot"><p>';
	$field( __( 'How many', 'envelat-gestio' ), 'quantity', $item['quantity'] ?: '', 'number', 'min="0" class="small-text"' );
	$field( __( 'Of these, not working', 'envelat-gestio' ), 'not_working', $item['not_working'] ?: '', 'number', 'min="0" class="small-text"' );
	echo '</p></div><div data-counting="unit">';
	envelat_org_rows( 'units', array( 'serial' => array( __( 'Serial number or label', 'envelat-gestio' ), 'text' ), 'state' => array( __( 'State', 'envelat-gestio' ), envelat_item_states() ), 'note' => array( __( 'Note', 'envelat-gestio' ), 'text' ) ), $item['units'], 'envelat_i' );
	echo '</div><div data-counting="pack">';
	$pieces = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_item', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'exclude' => array( $post->ID ) ) ) as $piece ) {
		if ( 'pack' !== envelat_item( $piece->ID )['counting'] ) {
			$pieces[ $piece->ID ] = envelat_item( $piece->ID )['name'];
		}
	}
	envelat_org_rows( 'parts', array( 'item' => array( __( 'Piece', 'envelat-gestio' ), $pieces ), 'qty' => array( __( 'How many', 'envelat-gestio' ), 'number' ) ), $item['parts'], 'envelat_i' );
	foreach ( envelat_item_missing( $post->ID ) as $missing ) {
		echo '<p><strong>' . esc_html( $missing ) . '</strong></p>';
	}
	echo '<p class="description">' . esc_html__( 'Save to add more rows.', 'envelat-gestio' ) . '</p></div>';

	$head( __( 'Where and who', 'envelat-gestio' ), __( 'Where to find it and who looks after it.', 'envelat-gestio' ) );
	echo '<p>';
	$field( __( 'Where it is', 'envelat-gestio' ), 'place', $item['place'] );
	$users = array( 0 => '—' );
	foreach ( get_users( array( 'capability' => ENVELAT_DOSSIER_CAP, 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
		$users[ $user->ID ] = $user->display_name;
	}
	envelat_dossier_select( 'envelat_i[responsible]', $users, $item['responsible'], __( 'In charge of it', 'envelat-gestio' ) );
	envelat_dossier_select( 'envelat_i[loan]', envelat_item_loan_levels(), $item['loan'], __( 'Can it be lent to the team?', 'envelat-gestio' ) );
	$field( __( 'Longest loan, in days', 'envelat-gestio' ), 'max_days', $item['max_days'] ?: '', 'number', 'min="0" class="small-text"' );
	echo '</p><p><label>' . esc_html__( 'Instructions for use (shown on the budget)', 'envelat-gestio' ) . '<br><textarea name="envelat_i[instructions]" rows="3" class="large-text">' . esc_textarea( $item['instructions'] ) . '</textarea></label></p>';

	$head( __( 'Price in an event', 'envelat-gestio' ), __( 'What is charged when it goes into a budget. Tick "included" if it comes with the space.', 'envelat-gestio' ) );
	echo '<p>';
	$field( __( 'Price', 'envelat-gestio' ), 'price', $money( $item['price'] ), 'text', 'size="8" inputmode="decimal"' );
	printf( '<label><input type="hidden" name="envelat_i[included]" value="0"><input type="checkbox" name="envelat_i[included]" value="1"%s> %s</label></p>', checked( $item['included'], true, false ), esc_html__( 'Included in the use of the space (not charged apart)', 'envelat-gestio' ) );

	$head( __( 'Purchase and warranty', 'envelat-gestio' ), __( 'To know when it was bought and until when it is covered. Keep the invoice where you keep it now.', 'envelat-gestio' ) );
	echo '<p>';
	$field( __( 'Bought on', 'envelat-gestio' ), 'bought', $item['bought'], 'date', '' );
	$field( __( 'Bought from', 'envelat-gestio' ), 'bought_from', $item['bought_from'] );
	$field( __( 'Cost', 'envelat-gestio' ), 'cost', $money( $item['cost'] ), 'text', 'size="8" inputmode="decimal"' );
	$field( __( 'Warranty until', 'envelat-gestio' ), 'warranty', $item['warranty'], 'date', '' );
	echo '</p>';

	$head( __( 'Repairs', 'envelat-gestio' ), __( 'Each repair, with what it cost and who did it. While it is in the workshop, mark the unit so it does not count.', 'envelat-gestio' ) );
	envelat_org_rows( 'repairs', array( 'date' => array( __( 'Date', 'envelat-gestio' ), 'date' ), 'concept' => array( __( 'What was done', 'envelat-gestio' ), 'text' ), 'amount' => array( __( 'Amount', 'envelat-gestio' ), 'text' ), 'who' => array( __( 'Who did it', 'envelat-gestio' ), 'text' ) ), $item['repairs'], 'envelat_i' );
	wp_print_inline_script_tag( '(function(){var r=document.querySelectorAll("input[name=\'envelat_i[counting]\']");function s(){var v=document.querySelector("input[name=\'envelat_i[counting]\']:checked").value;document.querySelectorAll("[data-counting]").forEach(function(d){d.hidden=d.dataset.counting!==v;});}r.forEach(function(x){x.addEventListener("change",s);});s();})();' );
}

function envelat_item_boxes(): void {
	add_meta_box( 'envelat-item', __( 'Equipment sheet', 'envelat-gestio' ), 'envelat_item_box', 'envelat_item', 'normal', 'high' );
}
add_action( 'add_meta_boxes', 'envelat_item_boxes' );

function envelat_item_save_post( int $post_id ): void {
	if ( isset( $_POST['envelat_item_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['envelat_item_nonce'] ), 'envelat_item' ) ) {
		envelat_item_save( $post_id, (array) wp_unslash( $_POST['envelat_i'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- es neteja camp a camp.
	}
}
add_action( 'save_post_envelat_item', 'envelat_item_save_post' );
