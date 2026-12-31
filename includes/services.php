<?php
/**
 * Catàleg de serveis i material, i el pressupost de cada esdeveniment.
 */

defined( 'ABSPATH' ) || exit;

function envelat_register_services(): void {
	register_post_type(
		'envelat_service',
		array(
			'labels'       => array(
				'name'          => __( 'Services', 'envelat-gestio' ),
				'singular_name' => __( 'Service', 'envelat-gestio' ),
				'add_new_item'  => __( 'Add a service', 'envelat-gestio' ),
				'edit_item'     => __( 'Service', 'envelat-gestio' ),
				'all_items'     => __( 'Services', 'envelat-gestio' ),
				'not_found'     => __( 'Nothing in the catalogue yet.', 'envelat-gestio' ),
			),
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => 'envelat-programme',
			'supports'     => array( 'title' ),
			'map_meta_cap' => false,
			'capabilities' => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'create_posts' ), ENVELAT_DOSSIER_CAP ),
		)
	);
}
add_action( 'init', 'envelat_register_services' );

/** Els tipus de servei: una llista que cada entitat fa seva. Els que no tenen cap servei no surten enlloc. */
function envelat_register_service_types(): void {
	register_taxonomy(
		'envelat_service_type',
		'envelat_service',
		array(
			'labels'            => array(
				'name'          => __( 'Service types', 'envelat-gestio' ),
				'singular_name' => __( 'Service type', 'envelat-gestio' ),
				'add_new_item'  => __( 'Add a service type', 'envelat-gestio' ),
				'edit_item'     => __( 'Edit service type', 'envelat-gestio' ),
				'search_items'  => __( 'Search service types', 'envelat-gestio' ),
				'all_items'     => __( 'All service types', 'envelat-gestio' ),
				'not_found'     => __( 'No service types yet.', 'envelat-gestio' ),
			),
			'public'            => false,
			'show_ui'           => true,
			'show_in_rest'      => false,
			// Amb caselles, com les categories.
			'hierarchical'      => true,
			'capabilities'      => array_fill_keys( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ), ENVELAT_DOSSIER_CAP ),
		)
	);
}
add_action( 'init', 'envelat_register_service_types' );

/** Els habituals, una sola vegada: el que s'esborri no torna. */
function envelat_service_types_seed(): void {
	if ( get_option( 'envelat_service_types_seeded' ) || ! taxonomy_exists( 'envelat_service_type' ) ) {
		return;
	}
	update_option( 'envelat_service_types_seeded', 1, false );
	foreach ( array( __( 'Technicians', 'envelat-gestio' ), __( 'Maintenance', 'envelat-gestio' ), __( 'Sound and light', 'envelat-gestio' ), __( 'Audiovisual', 'envelat-gestio' ), __( 'Catering and bar', 'envelat-gestio' ), __( 'Entertainment', 'envelat-gestio' ), __( 'Publicity', 'envelat-gestio' ), __( 'Art', 'envelat-gestio' ), __( 'Decoration', 'envelat-gestio' ), __( 'Set-up', 'envelat-gestio' ) ) as $name ) {
		wp_insert_term( $name, 'envelat_service_type' );
	}
}
add_action( 'admin_init', 'envelat_service_types_seed' );

/** El primer tipus d'un servei, o ''. */
function envelat_service_type( int $id ): string {
	$terms = get_the_terms( $id, 'envelat_service_type' );
	return is_array( $terms ) && $terms ? html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' ) : '';
}

function envelat_service_units(): array {
	return array(
		'event' => __( 'per event', 'envelat-gestio' ),
		'hour'  => __( 'per hour', 'envelat-gestio' ),
		'day'   => __( 'per day', 'envelat-gestio' ),
		'unit'  => __( 'per unit', 'envelat-gestio' ),
	);
}

/** «12,50», «12.50 €» o «1.200» en cèntims. */
function envelat_cents( $value ): int {
	$text = preg_replace( '/[^\d.,]/', '', (string) $value );
	if ( str_contains( $text, ',' ) ) {
		$text = str_replace( array( '.', ',' ), array( '', '.' ), $text );
	} elseif ( preg_match( '/^\d{1,3}(\.\d{3})+$/', $text ) ) {
		$text = str_replace( '.', '', $text );
	}
	return (int) round( (float) $text * 100 );
}

function envelat_money( int $cents ): string {
	return number_format_i18n( $cents / 100, 2 );
}

function envelat_service( int $id ): array {
	if ( 'envelat_item' === get_post_type( $id ) ) {
		$item = envelat_item( $id );
		return array( 'name' => $item['name'], 'price' => $item['price'], 'unit' => 'unit', 'included' => $item['included'], 'external' => false, 'stock' => envelat_item_available( $id ), 'tracked' => 'pack' !== $item['counting'], 'provider' => 0, 'conditions' => $item['instructions'], 'contact' => '', 'phone' => '', 'email' => '', 'web' => '', 'speciality' => '' );
	}
	$get = static fn( $key ) => (string) get_post_meta( $id, "envelat_s_$key", true );
	return array(
		'name'       => html_entity_decode( get_post_field( 'post_title', $id ), ENT_QUOTES, 'UTF-8' ),
		'price'      => (int) $get( 'price' ),
		'unit'       => isset( envelat_service_units()[ $get( 'unit' ) ] ) ? $get( 'unit' ) : 'event',
		'included'   => (bool) $get( 'included' ),
		'external'   => (bool) $get( 'external' ),
		'stock'      => (int) $get( 'stock' ),
		'tracked'    => (bool) (int) $get( 'stock' ),
		'provider'   => (int) $get( 'provider' ),
		'conditions' => $get( 'conditions' ),
		'contact'    => $get( 'contact' ),
		'phone'      => $get( 'phone' ),
		'email'      => $get( 'email' ),
		'web'        => $get( 'web' ),
		'speciality' => $get( 'speciality' ),
	);
}

/**
 * Com s'arriba a qui dona un servei: la fitxa del proveïdor habitual és la que mana; el que no hi
 * és es pren del que s'hagi escrit al servei.
 *
 * @return array{contact:string,phone:string,email:string,web:string,speciality:string,person:int}
 */
function envelat_service_contact( int $id ): array {
	$data   = envelat_service( $id );
	$person = $data['provider'] ? envelat_person( $data['provider'] ) : array();
	$out    = array( 'person' => $person ? $data['provider'] : 0 );
	foreach ( array( 'contact' => 'name', 'phone' => 'phone', 'email' => 'email', 'web' => 'web', 'speciality' => 'speciality' ) as $key => $from ) {
		$out[ $key ] = (string) ( ( $person[ $from ] ?? '' ) ?: $data[ $key ] );
	}
	return $out;
}

/** Els proveïdors d'un pressupost, amb els enllaços per trucar-los i escriure'ls. */
function envelat_budget_suppliers( int $dossier ): string {
	$out = array();
	foreach ( envelat_budget( $dossier )['lines'] as $line ) {
		$contact = $line['service'] ? envelat_service_contact( $line['service'] ) : array( 'contact' => '', 'phone' => '', 'email' => '', 'web' => '' );
		$person  = $line['provider'] ? envelat_person( $line['provider'] ) : array();
		// El proveïdor triat en aquesta línia passa al davant del del catàleg.
		if ( $person ) {
			$contact = array( 'contact' => $person['name'], 'phone' => $person['phone'], 'email' => $person['email'], 'web' => $person['web'] );
		}
		$links = array_filter( array( envelat_phone_links( $contact['phone'] ), envelat_email_link( $contact['email'] ), envelat_web_link( $contact['web'] ) ) );
		if ( $links ) {
			$out[] = '<li><strong>' . esc_html( $line['text'] ) . '</strong>' . ( $contact['contact'] ? ' · ' . esc_html( $contact['contact'] ) : '' ) . ' · ' . implode( ' · ', $links ) . '</li>';
		}
	}
	return $out ? '<h4>' . esc_html__( 'Get in touch with the suppliers', 'envelat-gestio' ) . '</h4><ul>' . implode( '', $out ) . '</ul>' : '';
}

/** Desa només els camps que arriben. */
function envelat_service_save( int $id, array $input ): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_service' !== get_post_type( $id ) ) {
		return;
	}
	// En passar a ser extern, deixa d'anar inclòs en l'ús de l'espai, si no es diu el contrari.
	if ( ! empty( $input['external'] ) && ! isset( $input['included'] ) && ! envelat_service( $id )['external'] ) {
		$input['included'] = '0';
	}
	foreach ( array( 'price', 'unit', 'included', 'external', 'stock', 'provider', 'conditions', 'contact', 'phone', 'email', 'web', 'speciality' ) as $key ) {
		if ( ! isset( $input[ $key ] ) ) {
			continue;
		}
		$value = match ( $key ) {
			'price'                => '' === trim( (string) $input[ $key ] ) ? '' : (string) envelat_cents( $input[ $key ] ),
			'unit'                 => isset( envelat_service_units()[ $input[ $key ] ] ) ? $input[ $key ] : '',
			'included', 'external' => empty( $input[ $key ] ) ? '' : '1',
			'stock', 'provider'    => absint( $input[ $key ] ) ? (string) absint( $input[ $key ] ) : '',
			'contact', 'speciality' => sanitize_text_field( (string) $input[ $key ] ),
			'phone'                => envelat_phone_format( sanitize_text_field( (string) $input[ $key ] ) ),
			'email'                => sanitize_email( (string) $input[ $key ] ),
			'web'                  => esc_url_raw( trim( (string) $input[ $key ] ), array( 'http', 'https' ) ),
			default                => sanitize_textarea_field( (string) $input[ $key ] ),
		};
		'' === $value ? delete_post_meta( $id, "envelat_s_$key" ) : update_post_meta( $id, "envelat_s_$key", wp_slash( $value ) );
	}
}

/** Qui ho dona: la casa o algú de fora. */
function envelat_service_origins(): array {
	return array(
		'own'      => __( 'Our own', 'envelat-gestio' ),
		'external' => __( 'External', 'envelat-gestio' ),
	);
}

/** @return array{own:int,external:int} el que sumen les línies del pressupost segons qui les dona, en cèntims. */
function envelat_budget_by_origin( int $dossier ): array {
	$out = array( 'own' => 0, 'external' => 0 );
	foreach ( envelat_budget( $dossier )['lines'] as $line ) {
		if ( ! $line['included'] ) {
			// Una línia escrita a mà amb proveïdor també és de fora.
			$external = $line['service'] ? envelat_service( $line['service'] )['external'] : (bool) $line['provider'];
			$out[ $external ? 'external' : 'own' ] += (int) round( $line['qty'] * $line['price'] );
		}
	}
	return $out;
}

/** La condició per llistar només els propis o només els externs. */
function envelat_service_origin_query( string $origin ): array {
	if ( 'external' === $origin ) {
		return array( array( 'key' => 'envelat_s_external', 'value' => '1' ) );
	}
	return 'own' === $origin ? array( array( 'key' => 'envelat_s_external', 'compare' => 'NOT EXISTS' ) ) : array();
}

function envelat_service_columns( array $columns ): array {
	return array( 'cb' => $columns['cb'] ?? '', 'title' => $columns['title'] ?? '', 'envelat_type' => __( 'Type', 'envelat-gestio' ), 'envelat_origin' => __( 'Provided by', 'envelat-gestio' ), 'envelat_provider' => __( 'Usual provider', 'envelat-gestio' ), 'envelat_price' => __( 'Price', 'envelat-gestio' ) );
}
add_filter( 'manage_envelat_service_posts_columns', 'envelat_service_columns' );

function envelat_service_column( string $column, int $id ): void {
	$data = envelat_service( $id );
	if ( 'envelat_type' === $column ) {
		echo esc_html( envelat_service_type( $id ) ?: '—' );
	} elseif ( 'envelat_origin' === $column ) {
		echo esc_html( envelat_service_origins()[ $data['external'] ? 'external' : 'own' ] );
	} elseif ( 'envelat_provider' === $column ) {
		echo esc_html( envelat_suppliers()[ $data['provider'] ] ?? '—' );
	} elseif ( 'envelat_price' === $column ) {
		/* translators: %s: price of an external supplier. */
		$price = $data['price'] ? envelat_money( $data['price'] ) . ' € ' . envelat_service_units()[ $data['unit'] ] : '—';
		echo esc_html( $data['price'] && $data['external'] ? sprintf( __( '%s (indicative)', 'envelat-gestio' ), $price ) : $price );
	}
}
add_action( 'manage_envelat_service_posts_custom_column', 'envelat_service_column', 10, 2 );

function envelat_service_filter( string $type ): void {
	if ( 'envelat_service' !== $type ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
	$chosen = sanitize_key( $_GET['envelat_origin'] ?? '' );
	echo '<label class="screen-reader-text" for="envelat-origin">' . esc_html__( 'Provided by', 'envelat-gestio' ) . '</label><select id="envelat-origin" name="envelat_origin"><option value="">' . esc_html__( 'Our own and external', 'envelat-gestio' ) . '</option>';
	foreach ( envelat_service_origins() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $chosen, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
	$types = get_terms( array( 'taxonomy' => 'envelat_service_type', 'hide_empty' => true ) );
	if ( is_array( $types ) && $types ) {
		// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
		$type = sanitize_title( wp_unslash( $_GET['envelat_service_type'] ?? '' ) );
		echo ' <label class="screen-reader-text" for="envelat-service-type">' . esc_html__( 'Type', 'envelat-gestio' ) . '</label><select id="envelat-service-type" name="envelat_service_type"><option value="">' . esc_html__( 'All service types', 'envelat-gestio' ) . '</option>';
		foreach ( $types as $term ) {
			echo '<option value="' . esc_attr( $term->slug ) . '"' . selected( $type, $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
		echo '</select>';
	}
}
add_action( 'restrict_manage_posts', 'envelat_service_filter' );

/** La columna «Tipus» es pot ordenar; els que no en tenen van al final. */
function envelat_service_sortable( array $columns ): array {
	return $columns + array( 'envelat_type' => 'envelat_type' );
}
add_filter( 'manage_edit-envelat_service_sortable_columns', 'envelat_service_sortable' );

function envelat_service_sort( array $clauses, WP_Query $query ): array {
	if ( ! is_admin() || ! $query->is_main_query() || 'envelat_service' !== $query->get( 'post_type' ) || 'envelat_type' !== $query->get( 'orderby' ) ) {
		return $clauses;
	}
	global $wpdb;
	$order = 'desc' === strtolower( (string) $query->get( 'order' ) ) ? 'DESC' : 'ASC';
	$name  = "(SELECT MIN(t.name) FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id AND x.taxonomy = 'envelat_service_type' JOIN {$wpdb->terms} t ON t.term_id = x.term_id WHERE r.object_id = {$wpdb->posts}.ID)";
	$clauses['orderby'] = "$name IS NULL, $name $order, {$wpdb->posts}.post_title ASC";
	return $clauses;
}
add_filter( 'posts_clauses', 'envelat_service_sort', 10, 2 );

function envelat_service_list_query( WP_Query $query ): void {
	if ( ! is_admin() || ! $query->is_main_query() || 'envelat_service' !== $query->get( 'post_type' ) ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
	$filter = envelat_service_origin_query( sanitize_key( $_GET['envelat_origin'] ?? '' ) );
	if ( $filter ) {
		$query->set( 'meta_query', $filter );
	}
}
add_action( 'pre_get_posts', 'envelat_service_list_query' );

/** Els serveis habituals, per no començar de zero. Només quan el catàleg és buit. */
function envelat_services_seed(): int {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || get_posts( array( 'post_type' => 'envelat_service', 'post_status' => 'any', 'numberposts' => 1 ) ) ) {
		return 0;
	}
	$names = array( __( 'Extra heating or cooling', 'envelat-gestio' ), __( 'Cleaning', 'envelat-gestio' ), __( 'Sound technician', 'envelat-gestio' ), __( 'Extra lighting', 'envelat-gestio' ), __( 'Projector and screen', 'envelat-gestio' ), __( 'Security and access control', 'envelat-gestio' ), __( 'Catering', 'envelat-gestio' ), __( 'Bar service', 'envelat-gestio' ), __( 'Photography', 'envelat-gestio' ), __( 'Video', 'envelat-gestio' ), __( 'Graphic design', 'envelat-gestio' ), __( 'Leaflet and poster distribution', 'envelat-gestio' ) );
	foreach ( $names as $name ) {
		wp_insert_post( wp_slash( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'post_title' => $name ) ) );
	}
	return count( $names );
}

/** @return array<int,string> proveïdors de la fitxa de persones. */
function envelat_suppliers(): array {
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_person', 'post_status' => 'private', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC', 'meta_key' => 'envelat_kind', 'meta_value' => 'supplier' ) ) as $person ) {
		$out[ $person->ID ] = html_entity_decode( $person->post_title, ENT_QUOTES, 'UTF-8' );
	}
	return $out;
}

/**
 * Les línies del formulari: les buides fora. El preu i el nom es copien del catàleg en aquell moment,
 * perquè un canvi de tarifa no modifiqui pressupostos ja fets.
 */
function envelat_budget_clean( array $rows ): array {
	$out = array();
	foreach ( $rows as $row ) {
		$id      = absint( $row['service'] ?? 0 );
		$service = $id && in_array( get_post_type( $id ), array( 'envelat_service', 'envelat_item' ), true ) ? envelat_service( $id ) : null;
		$text    = sanitize_text_field( $row['text'] ?? '' ) ?: ( $service['name'] ?? '' );
		if ( '' === $text ) {
			continue;
		}
		$price = trim( (string) ( $row['price'] ?? '' ) );
		$qty   = (float) str_replace( ',', '.', (string) ( $row['qty'] ?? '' ) );
		$out[] = array(
			'service'  => $service ? $id : 0,
			'text'     => $text,
			'qty'      => $qty > 0 ? $qty : 1,
			'price'    => '' === $price ? (int) ( $service['price'] ?? 0 ) : envelat_cents( $price ),
			'included' => isset( $row['included'] ) ? ! empty( $row['included'] ) : (bool) ( $service['included'] ?? false ),
			'provider' => absint( $row['provider'] ?? 0 ) ?: (int) ( $service['provider'] ?? 0 ),
		);
	}
	return $out;
}

/** @return array{lines:array,base:int,vat:int,vat_rate:int,total:int,deposit:int} imports en cèntims. */
function envelat_budget( int $dossier ): array {
	$lines = envelat_dossier_get( $dossier, 'budget' );
	$base  = 0;
	foreach ( $lines as $line ) {
		$base += $line['included'] ? 0 : (int) round( $line['qty'] * $line['price'] );
	}
	$rate = (int) get_post_meta( $dossier, 'envelat_d_vat', true );
	$vat  = (int) round( $base * $rate / 100 );
	return array(
		'lines'    => $lines,
		'base'     => $base,
		'vat'      => $vat,
		'vat_rate' => $rate,
		'total'    => $base + $vat,
		'deposit'  => (int) get_post_meta( $dossier, 'envelat_d_deposit', true ),
	);
}

/** @return int[] proveïdors que surten al pressupost. */
function envelat_dossier_providers( int $dossier ): array {
	$ids = array_filter( array_column( envelat_dossier_get( $dossier, 'budget' ), 'provider' ), static fn( $id ) => (bool) envelat_person( $id ) );
	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/** @return string[] material que, sumat amb els esdeveniments que coincideixen, passa de les existències. */
function envelat_material_clashes( int $dossier ): array {
	$range = envelat_dossier_range( $dossier );
	if ( ! $range || in_array( envelat_dossier_get( $dossier, 'phase' ), envelat_dead_phases(), true ) ) {
		return array();
	}
	$asked = static function ( int $id ): array {
		$out = array();
		foreach ( envelat_dossier_get( $id, 'budget' ) as $line ) {
			if ( ! $line['service'] ) {
				continue;
			}
			// Un pack es compta per les seves peces.
			$parts = 'envelat_item' === get_post_type( $line['service'] ) && 'pack' === envelat_item( $line['service'] )['counting']
				? envelat_item( $line['service'] )['parts']
				: array( array( 'item' => $line['service'], 'qty' => 1 ) );
			foreach ( $parts as $part ) {
				$out[ $part['item'] ] = ( $out[ $part['item'] ] ?? 0 ) + $line['qty'] * $part['qty'];
			}
		}
		return $out;
	};
	$mine = $asked( $dossier );
	$used = $mine;
	// Els altres només compten si ja estan acceptats.
	foreach ( $mine ? get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) : array() as $other ) {
		$their = envelat_dossier_range( $other );
		if ( $other === $dossier || ! $their || ! in_array( envelat_dossier_get( $other, 'phase' ), envelat_approved_phases(), true ) || $their[0] >= $range[1] || $their[1] <= $range[0] ) {
			continue;
		}
		foreach ( $asked( $other ) as $service => $qty ) {
			if ( isset( $used[ $service ] ) ) {
				$used[ $service ] += $qty;
			}
		}
	}
	$out = array();
	foreach ( $used as $service => $qty ) {
		$data = envelat_service( $service );
		// El material deixat a l'equip aquells dies tampoc hi és.
		if ( 'envelat_item' === get_post_type( $service ) ) {
			$qty += envelat_item_lent( $service, substr( $range[0], 0, 10 ), substr( $range[1], 0, 10 ) );
		}
		if ( $data['tracked'] && $qty > $data['stock'] ) {
			/* translators: 1: material, 2: quantitat demanada, 3: existències. */
			$out[] = sprintf( __( '%1$s: %2$s asked for at the same time and there are %3$d', 'envelat-gestio' ), $data['name'], number_format_i18n( $qty ), $data['stock'] );
		}
	}
	return $out;
}

/** La taula de línies i imports d'un pressupost. */
function envelat_budget_table( int $dossier ): string {
	$budget = envelat_budget( $dossier );
	$out    = '';
	$out   .= '<table><thead><tr><th>' . esc_html__( 'Concept', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Quantity', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Price', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Amount', 'envelat-gestio' ) . '</th></tr></thead><tbody>';
	foreach ( $budget['lines'] as $line ) {
		$out .= '<tr><td>' . esc_html( $line['text'] ) . '</td><td>' . esc_html( number_format_i18n( $line['qty'], floor( $line['qty'] ) === (float) $line['qty'] ? 0 : 2 ) ) . '</td>' . ( $line['included'] ? '<td></td><td>' . esc_html__( 'Included', 'envelat-gestio' ) . '</td></tr>' : '<td>' . esc_html( envelat_money( $line['price'] ) ) . '</td><td>' . esc_html( envelat_money( (int) round( $line['qty'] * $line['price'] ) ) ) . '</td></tr>' );
	}
	$out .= '</tbody></table>';
	if ( $budget['vat_rate'] ) {
		/* translators: %d: percentatge d'impostos. */
		$out .= '<p style="text-align:right">' . esc_html__( 'Subtotal', 'envelat-gestio' ) . ' ' . esc_html( envelat_money( $budget['base'] ) ) . '<br>' . esc_html( sprintf( __( 'VAT %d%%', 'envelat-gestio' ), $budget['vat_rate'] ) ) . ' ' . esc_html( envelat_money( $budget['vat'] ) ) . '</p>';
	}
	$out .= '<p style="text-align:right;font-size:18px"><strong>' . esc_html__( 'Total', 'envelat-gestio' ) . ' ' . esc_html( envelat_money( $budget['total'] ) ) . ' €</strong></p>';
	if ( $budget['deposit'] ) {
		$out .= '<p style="text-align:right">' . esc_html__( 'Deposit', 'envelat-gestio' ) . ' ' . esc_html( envelat_money( $budget['deposit'] ) ) . ' €</p>';
	}
	return $out;
}

/** El pressupost per enviar, per imprimir o desar en PDF des del navegador. */
function envelat_budget_print_html( int $dossier ): string {
	$budget = envelat_budget( $dossier );
	$brand  = envelat_brand();
	$start  = envelat_dossier_get( $dossier, 'start' );
	$out    = '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html__( 'Budget', 'envelat-gestio' ) . '</title><style>body{font:14px/1.5 system-ui,sans-serif;max-width:46em;margin:2em auto;padding:0 1em;color:#14120f}table{width:100%;border-collapse:collapse;margin:1em 0}th,td{border-bottom:1px solid #ccc;padding:6px;text-align:right}th:first-child,td:first-child{text-align:left}@media print{button{display:none}}</style></head><body>';
	$out   .= '<p><strong>' . esc_html( $brand['name'] ) . '</strong><br>' . esc_html( implode( ' · ', array_filter( array( $brand['address'], $brand['email'], $brand['phone'] ) ) ) ) . '</p>';
	$out   .= '<h1>' . esc_html__( 'Budget', 'envelat-gestio' ) . '</h1><p>' . esc_html( html_entity_decode( get_the_title( $dossier ), ENT_QUOTES, 'UTF-8' ) . ( $start ? ' · ' . envelat_date( get_option( 'date_format' ), $start ) : '' ) ) . '<br>' . esc_html( envelat_dossier_get( $dossier, 'proposer' ) ) . '</p>';
	$out .= envelat_budget_table( $dossier );
	$conditions = array();
	foreach ( $budget['lines'] as $line ) {
		$text = $line['service'] ? envelat_service( $line['service'] )['conditions'] : '';
		if ( $text ) {
			$conditions[ $line['service'] ] = '<li><strong>' . esc_html( $line['text'] ) . ':</strong> ' . esc_html( $text ) . '</li>';
		}
	}
	$suppliers = array();
	foreach ( $budget['lines'] as $line ) {
		$data = $line['service'] ? envelat_service( $line['service'] ) : null;
		if ( ! $data || ! $data['external'] ) {
			continue;
		}
		$who   = envelat_service_contact( $line['service'] );
		$item  = '<strong>' . esc_html( $line['text'] ) . '</strong> (' . esc_html__( 'indicative price', 'envelat-gestio' ) . '): ' . esc_html( implode( ' · ', array_filter( array( $who['speciality'], $who['contact'], $who['phone'], $who['email'] ) ) ) );
		$item .= $who['web'] ? ' · <a href="' . esc_url( $who['web'] ) . '">' . esc_html( preg_replace( '#^https?://#', '', $who['web'] ) ) . '</a>' : '';
		$suppliers[ $line['service'] ] = "<li>$item</li>";
	}
	$out .= $suppliers ? '<h2>' . esc_html__( 'External suppliers', 'envelat-gestio' ) . '</h2><p>' . esc_html__( 'Their prices are indicative: confirm them with each supplier.', 'envelat-gestio' ) . '</p><ul>' . implode( '', $suppliers ) . '</ul>' : '';
	$out .= $conditions ? '<h2>' . esc_html__( 'Conditions', 'envelat-gestio' ) . '</h2><ul>' . implode( '', $conditions ) . '</ul>' : '';
	return $out . '<p><button onclick="window.print()">' . esc_html__( 'Print or save as PDF', 'envelat-gestio' ) . '</button></p></body></html>';
}

function envelat_budget_box( WP_Post $post ): void {
	$services = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $service ) {
		$data                       = envelat_service( $service->ID );
		$services[ envelat_service_type( $service->ID ) ][ $data['external'] ? 'external' : 'own' ][ $service->ID ] = $data['name'] . ( $data['price'] ? ' · ' . envelat_money( $data['price'] ) . ' € ' . envelat_service_units()[ $data['unit'] ] : '' );
	}
	$equipment = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_item', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $item ) {
		$family                             = envelat_item_family( $item->ID );
		/* translators: %d: units that work. */
		$equipment[ $family ][ $item->ID ] = envelat_item( $item->ID )['name'] . ' · ' . sprintf( __( '%d available', 'envelat-gestio' ), envelat_item_available( $item->ID ) );
	}
	// Els que no tenen tipus, al final.
	uksort( $services, static fn( $x, $y ) => array( '' === $x, $x ) <=> array( '' === $y, $y ) );
	$suppliers = array( 0 => '—' ) + envelat_suppliers();
	$budget    = envelat_budget( $post->ID );
	echo '<p>' . esc_html__( 'Choose from the catalogue or write a line by hand. Leave the price empty to take the one in the catalogue. Included lines are listed but not added up.', 'envelat-gestio' ) . '</p><input type="hidden" name="envelat_d[budget][0][text]" value="">';
	$rows = array_merge( $budget['lines'], array_fill( 0, 3, array( 'service' => 0, 'text' => '', 'qty' => '', 'price' => null, 'included' => null, 'provider' => 0 ) ) );
	foreach ( $rows as $i => $line ) {
		$n = $i + 1;
		/* translators: %d: número de línia. */
		echo '<fieldset style="margin-bottom:.4em"><legend class="screen-reader-text">' . esc_html( sprintf( __( 'Budget line %d', 'envelat-gestio' ), $n ) ) . '</legend>';
		echo '<label style="display:inline-block;margin:0 1em .8em 0">' . esc_html__( 'Service', 'envelat-gestio' ) . '<br><select name="' . esc_attr( "envelat_d[budget][$n][service]" ) . '"><option value="0">—</option>';
		foreach ( $services as $type => $by_origin ) {
			foreach ( array( 'own' => __( 'Our own', 'envelat-gestio' ), 'external' => __( 'External suppliers', 'envelat-gestio' ) ) as $group => $label ) {
				if ( empty( $by_origin[ $group ] ) ) {
					continue;
				}
				echo '<optgroup label="' . esc_attr( $type ? "$type · $label" : $label ) . '">';
				foreach ( $by_origin[ $group ] as $id => $name ) {
					echo '<option value="' . (int) $id . '"' . selected( (int) $line['service'], $id, false ) . '>' . esc_html( $name ) . '</option>';
				}
				echo '</optgroup>';
			}
		}
		foreach ( $equipment as $family => $items ) {
			echo '<optgroup label="' . esc_attr( __( 'Equipment', 'envelat-gestio' ) . ( $family ? " · $family" : '' ) ) . '">';
			foreach ( $items as $id => $name ) {
				echo '<option value="' . (int) $id . '"' . selected( (int) $line['service'], $id, false ) . '>' . esc_html( $name ) . '</option>';
			}
			echo '</optgroup>';
		}
		echo '</select></label>';
		printf( '<label style="display:inline-block;margin:0 1em .8em 0">%s<br><input type="text" name="envelat_d[budget][%d][text]" value="%s"></label>', esc_html__( 'Concept', 'envelat-gestio' ), (int) $n, esc_attr( $line['text'] ) );
		printf( '<label style="display:inline-block;margin:0 1em .8em 0">%s<br><input type="text" name="envelat_d[budget][%d][qty]" value="%s" size="4" inputmode="decimal"></label>', esc_html__( 'Quantity', 'envelat-gestio' ), (int) $n, esc_attr( '' === $line['qty'] ? '' : str_replace( '.', ',', (string) $line['qty'] ) ) );
		printf( '<label style="display:inline-block;margin:0 1em .8em 0">%s<br><input type="text" name="envelat_d[budget][%d][price]" value="%s" size="8" inputmode="decimal"></label>', esc_html__( 'Price', 'envelat-gestio' ), (int) $n, esc_attr( null === $line['price'] ? '' : number_format( $line['price'] / 100, 2, ',', '' ) ) );
		if ( null !== $line['included'] ) {
			// El camp ocult permet desmarcar «inclòs».
			printf( '<label style="display:inline-block;margin:0 1em .8em 0"><input type="hidden" name="envelat_d[budget][%1$d][included]" value="0"><input type="checkbox" name="envelat_d[budget][%1$d][included]" value="1"%2$s> %3$s</label>', (int) $n, checked( $line['included'], true, false ), esc_html__( 'Included', 'envelat-gestio' ) );
		}
		envelat_dossier_select( "envelat_d[budget][$n][provider]", $suppliers, $line['provider'], __( 'Provider', 'envelat-gestio' ) );
		echo '</fieldset>';
	}
	printf( '<p><label>%s <input type="number" min="0" max="50" name="envelat_d[vat]" value="%d" class="small-text"></label> <label>%s <input type="text" name="envelat_d[deposit]" value="%s" size="8" inputmode="decimal"></label></p>', esc_html__( 'VAT % to add (0 if prices already include it)', 'envelat-gestio' ), (int) $budget['vat_rate'], esc_html__( 'Deposit', 'envelat-gestio' ), esc_attr( $budget['deposit'] ? number_format( $budget['deposit'] / 100, 2, ',', '' ) : '' ) );
	if ( $budget['lines'] ) {
		$split = envelat_budget_by_origin( $post->ID );
		/* translators: 1: amount of own services, 2: amount of external ones. */
		echo '<p>' . esc_html( sprintf( __( 'Our own: %1$s € · External suppliers: %2$s € (before VAT)', 'envelat-gestio' ), envelat_money( $split['own'] ), envelat_money( $split['external'] ) ) ) . '</p>';
		echo envelat_budget_suppliers( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput -- ja escapat.
		$url = wp_nonce_url( admin_url( "admin-post.php?action=envelat_budget&dossier=$post->ID" ), "envelat_budget_$post->ID" );
		/* translators: %s: import total. */
		echo '<p><strong>' . esc_html( sprintf( __( 'Total: %s €', 'envelat-gestio' ), envelat_money( $budget['total'] ) ) ) . '</strong> <a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Version to send (print or PDF)', 'envelat-gestio' ) . '</a></p>';
	}
}

function envelat_budget_handle(): void {
	$dossier = absint( $_GET['dossier'] ?? 0 );
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_dossier' !== get_post_type( $dossier ) || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ?? '' ), "envelat_budget_$dossier" ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'envelat-gestio' ), 403 );
	}
	nocache_headers();
	echo envelat_budget_print_html( $dossier ); // phpcs:ignore WordPress.Security.EscapeOutput -- escapat en construir.
	exit;
}
add_action( 'admin_post_envelat_budget', 'envelat_budget_handle' );

function envelat_service_box( WP_Post $post ): void {
	$data = envelat_service( $post->ID );
	wp_nonce_field( 'envelat_service', 'envelat_service_nonce' );
	echo '<p><label>' . esc_html__( 'Price', 'envelat-gestio' ) . ' <input type="text" name="envelat_s[price]" value="' . esc_attr( $data['price'] ? number_format( $data['price'] / 100, 2, ',', '' ) : '' ) . '" size="8" inputmode="decimal"> €</label> ';
	envelat_dossier_select( 'envelat_s[unit]', envelat_service_units(), $data['unit'], __( 'Unit', 'envelat-gestio' ) );
	envelat_dossier_select( 'envelat_s[provider]', array( 0 => '—' ) + envelat_suppliers(), $data['provider'], __( 'Usual provider', 'envelat-gestio' ) );
	echo '</p>';
	echo '<fieldset><legend><strong>' . esc_html__( 'Provided by', 'envelat-gestio' ) . '</strong></legend>';
	foreach ( array( '0' => __( 'Our own: the team or our equipment', 'envelat-gestio' ), '1' => __( 'An external supplier', 'envelat-gestio' ) ) as $value => $label ) {
		printf( '<p><label><input type="radio" name="envelat_s[external]" value="%s"%s> %s</label></p>', esc_attr( (string) $value ), checked( $data['external'], (bool) $value, false ), esc_html( $label ) );
	}
	echo '</fieldset><div id="envelat-external"><p class="description">' . esc_html__( 'The price of an external supplier is indicative. These details are shown on the budget sent to the organiser.', 'envelat-gestio' ) . '</p>';
	$who = envelat_service_contact( $post->ID );
	if ( $who['person'] ) {
		$links = array_filter( array( envelat_phone_links( $who['phone'] ), envelat_email_link( $who['email'] ), envelat_web_link( $who['web'] ) ) );
		echo '<p><strong>' . esc_html( implode( ' · ', array_filter( array( $who['contact'], $who['speciality'] ) ) ) ) . '</strong><br>' . implode( ' · ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- ja escapat.
		echo '<p><a href="' . esc_url( (string) get_edit_post_link( $who['person'] ) ) . '">' . esc_html__( 'Change these details on the supplier sheet', 'envelat-gestio' ) . '</a></p>';
	} else {
		echo '<p class="description">' . esc_html__( 'Better: create the supplier in Programming, People, and choose it above as usual provider. Its details are then written only once. Otherwise, write them here.', 'envelat-gestio' ) . '</p><p>';
		$labels = array( 'speciality' => array( __( 'Speciality', 'envelat-gestio' ), 'text' ), 'contact' => array( __( 'Contact person', 'envelat-gestio' ), 'text' ), 'phone' => array( __( 'Phone', 'envelat-gestio' ), 'tel' ), 'email' => array( __( 'Email', 'envelat-gestio' ), 'email' ), 'web' => array( __( 'Website', 'envelat-gestio' ), 'url' ) );
		foreach ( $labels as $key => list( $label, $type ) ) {
			envelat_field( $label, "envelat_s[$key]", (string) $data[ $key ], $type, 'class="regular-text"' );
		}
		echo '</p>';
	}
	echo '</div>';
	wp_enqueue_script( 'envelat-service', plugins_url( 'assets/service.js', ENVELAT_GESTIO_FILE ), array(), (string) filemtime( ENVELAT_GESTIO_DIR . 'assets/service.js' ), true );
	printf( '<p><label><input type="hidden" name="envelat_s[included]" value="0"><input type="checkbox" name="envelat_s[included]" value="1"%s> %s</label></p>', checked( $data['included'], true, false ), esc_html__( 'Included in the use of the space (not charged apart)', 'envelat-gestio' ) );
	echo '<p><label>' . esc_html__( 'Units you have (only for material: warns when two events ask for more)', 'envelat-gestio' ) . ' <input type="number" min="0" name="envelat_s[stock]" value="' . esc_attr( $data['stock'] ? (string) $data['stock'] : '' ) . '" class="small-text"></label></p>';
	echo '<p><label>' . esc_html__( 'Conditions or technical details (shown on the budget)', 'envelat-gestio' ) . '<br><textarea name="envelat_s[conditions]" rows="3" class="large-text">' . esc_textarea( $data['conditions'] ) . '</textarea></label></p>';
}

function envelat_service_boxes(): void {
	add_meta_box( 'envelat-service', __( 'Price and conditions', 'envelat-gestio' ), 'envelat_service_box', 'envelat_service', 'normal', 'high' );
	add_meta_box( 'envelat-budget', __( 'Budget', 'envelat-gestio' ), 'envelat_budget_box', 'envelat_dossier', 'normal', 'default' );
}
add_action( 'add_meta_boxes', 'envelat_service_boxes' );

function envelat_service_save_post( int $post_id ): void {
	if ( isset( $_POST['envelat_service_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['envelat_service_nonce'] ), 'envelat_service' ) ) {
		envelat_service_save( $post_id, (array) wp_unslash( $_POST['envelat_s'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- es neteja camp a camp.
	}
}
add_action( 'save_post_envelat_service', 'envelat_service_save_post' );

/** Al catàleg buit, un botó per posar-hi els serveis habituals. */
function envelat_services_seed_notice(): void {
	$screen = get_current_screen();
	if ( $screen && 'edit-envelat_service' === $screen->id && current_user_can( ENVELAT_DOSSIER_CAP ) && ! get_posts( array( 'post_type' => 'envelat_service', 'post_status' => 'any', 'numberposts' => 1 ) ) ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=envelat_seed_services' ), 'envelat_seed_services' );
		echo '<div class="notice notice-info"><p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Add the usual services', 'envelat-gestio' ) . '</a></p></div>';
	}
}
add_action( 'admin_notices', 'envelat_services_seed_notice' );

function envelat_services_seed_handle(): void {
	check_admin_referer( 'envelat_seed_services' );
	envelat_services_seed();
	wp_safe_redirect( admin_url( 'edit.php?post_type=envelat_service' ) );
	exit;
}
add_action( 'admin_post_envelat_seed_services', 'envelat_services_seed_handle' );
