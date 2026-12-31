<?php
/**
 * La programació: tot el que és intern, en un menú propi. Publicar és una decisió a part,
 * de la persona responsable de cada proposta.
 */

defined( 'ABSPATH' ) || exit;

const ENVELAT_MENU = 'envelat-programme';

function envelat_programme_menu(): void {
	add_menu_page( __( 'Programming', 'envelat-gestio' ), __( 'Programming', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, ENVELAT_MENU, '', 'dashicons-clipboard', 4 );
}
add_action( 'admin_menu', 'envelat_programme_menu', 9 );

/** Posa els apartats en l'ordre en què es fan servir. */
function envelat_programme_order(): void {
	global $submenu;
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		return;
	}
	$found = array();
	foreach ( (array) ( $submenu[ ENVELAT_MENU ] ?? array() ) as $item ) {
		$found[ $item[2] ] = $item;
	}
	// El WordPress repeteix el menú pare com a primer apartat: no porta enlloc.
	unset( $found[ ENVELAT_MENU ] );
	$item  = static fn( string $label, string $url, string $cap = ENVELAT_DOSSIER_CAP ) => array( $label, $cap, $url, $label );
	$child = static fn( string $label ) => '<span class="envelat-menu-child">' . $label . '</span>';
	// Per àrees: cada una amb el seu títol, en l'ordre en què es fan servir.
	$areas = array(
		__( 'Activities', 'envelat-gestio' )      => array(
			'post-new.php?post_type=envelat_dossier' => $item( __( 'New proposal', 'envelat-gestio' ), 'post-new.php?post_type=envelat_dossier' ),
			'edit.php?post_type=envelat_dossier'     => null,
			'envelat-calendar'                       => null,
			'envelat-occupancy'                      => null,
			'spaces'                                 => $item( __( 'Rooms', 'envelat-gestio' ), 'edit-tags.php?taxonomy=envelat_space&amp;post_type=envelat_event', 'manage_categories' ),
			'envelat-promotion'                      => null,
		),
		__( 'Resources', 'envelat-gestio' )       => array(
			'edit.php?post_type=envelat_service'  => null,
			'service-types'                       => $item( $child( __( 'Service types', 'envelat-gestio' ) ), 'edit-tags.php?taxonomy=envelat_service_type&amp;post_type=envelat_service' ),
			'edit.php?post_type=envelat_item'     => null,
			'item-families'                       => $item( $child( __( 'Equipment families', 'envelat-gestio' ) ), 'edit-tags.php?taxonomy=envelat_item_family&amp;post_type=envelat_item' ),
			'envelat-loans'                       => null,
			'edit.php?post_type=envelat_document' => null,
		),
		__( 'People and team', 'envelat-gestio' ) => array(
			'edit.php?post_type=envelat_org'    => null,
			'edit.php?post_type=envelat_person' => null,
			'envelat-team'                      => null,
			'envelat-tasks'                     => null,
			'day'                               => $item( __( 'Event day on the phone', 'envelat-gestio' ), envelat_day_url() ),
		),
	);
	$new = array();
	$n   = 0;
	foreach ( $areas as $title => $entries ) {
		$here = array();
		foreach ( $entries as $key => $entry ) {
			$entry = $entry ?? ( $found[ $key ] ?? null );
			if ( $entry && current_user_can( $entry[1] ) ) {
				$here[] = $entry;
			}
			unset( $found[ $key ] );
		}
		// Un títol sense res a sota no surt.
		if ( $here ) {
			$new[] = $item( '<span class="envelat-menu-area">' . esc_html( $title ) . '</span>', '#envelat-area-' . ++$n );
			array_push( $new, ...$here );
		}
	}
	// El que hi afegeixin altres extensions, i els ajustos al final.
	$new = array_merge( $new, array_values( $found ) );
	if ( current_user_can( 'manage_options' ) ) {
		$new[] = $item( '<span class="envelat-menu-last">' . esc_html__( 'Settings', 'envelat-gestio' ) . '</span>', 'edit.php?post_type=envelat_event&page=envelat-settings', 'manage_options' );
	}
	$submenu[ ENVELAT_MENU ] = $new;
}
add_action( 'admin_menu', 'envelat_programme_order', 999 );

/**
 * El que passa d'una proposta al web; null si encara no es pot publicar.
 *
 * @return array{title:string,content:string,start:string,end:string,spaces:int[],space_names:string[]}|null
 */
function envelat_publish_data( int $id ): ?array {
	$start = envelat_dossier_get( $id, 'start' );
	if ( 'envelat_dossier' !== get_post_type( $id ) || ! $start || ! in_array( envelat_dossier_get( $id, 'phase' ), envelat_approved_phases(), true ) ) {
		return null;
	}
	$names = array();
	foreach ( envelat_dossier_get( $id, 'spaces' ) as $space ) {
		$term = get_term( $space, 'envelat_space' );
		if ( $term instanceof WP_Term ) {
			$names[] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
		}
	}
	return array(
		'title'       => (string) get_post_field( 'post_title', $id, 'raw' ),
		'content'     => envelat_dossier_get( $id, 'description' ),
		'start'       => $start,
		'end'         => max( $start, envelat_dossier_get( $id, 'end' ) ),
		'spaces'      => envelat_dossier_get( $id, 'spaces' ),
		'type'        => (int) envelat_dossier_get( $id, 'type' ),
		'origin'      => envelat_origin( $id ),
		'space_names' => $names,
	);
}

/** Decideix que surti la persona responsable, o un administrador. */
function envelat_can_publish( int $id ): bool {
	$can = current_user_can( ENVELAT_DOSSIER_CAP )
		&& ( current_user_can( 'manage_options' ) || (int) envelat_dossier_get( $id, 'responsible' ) === get_current_user_id() );
	// Cada entitat hi pot posar la seva regla de qui publica.
	return (bool) apply_filters( 'envelat_can_publish', $can, $id );
}

/** L'esdeveniment públic d'aquesta proposta, o 0. Un web amb calendari propi el diu amb el filtre. */
function envelat_published( int $id ): int {
	$event = envelat_dossier_event( $id );
	return (int) apply_filters( 'envelat_published', $event && 'publish' === get_post_status( $event ) ? $event : 0, $id );
}

/** Publica la proposta, o actualitza el que ja és públic. @return int l'esdeveniment, 0 si no es pot. */
function envelat_publish( int $id ): int {
	$data = envelat_publish_data( $id );
	if ( ! $data ) {
		return 0;
	}
	$custom = apply_filters( 'envelat_publish', null, $id, $data );
	if ( null !== $custom ) {
		return (int) $custom;
	}
	$event = envelat_dossier_event( $id );
	$post  = wp_slash( array( 'post_title' => $data['title'], 'post_content' => $data['content'], 'post_status' => 'publish' ) );
	$event = (int) ( $event ? wp_update_post( array( 'ID' => $event ) + $post ) : wp_insert_post( array( 'post_type' => 'envelat_event' ) + $post ) );
	if ( ! $event ) {
		return 0;
	}
	// Només les dates i les sales: el preu, els enllaços o la imatge posats a l'agenda es queden.
	$repeat = (array) get_post_meta( $event, 'envelat_repeat', true );
	update_post_meta( $event, 'envelat_start', $data['start'] );
	update_post_meta( $event, 'envelat_end', $data['end'] );
	update_post_meta( $event, 'envelat_from', $data['start'] );
	update_post_meta( $event, 'envelat_until', envelat_last_end( $data['start'], $data['end'], array_filter( $repeat ) ) );
	wp_set_object_terms( $event, $data['spaces'], 'envelat_space' );
	if ( $data['type'] ) {
		wp_set_object_terms( $event, array( $data['type'] ), 'envelat_type' );
	}
	update_post_meta( $event, 'envelat_origin', $data['origin'] );
	update_post_meta( $id, 'envelat_d_event', $event );
	return $event;
}

function envelat_publish_button( int $id, string $label, string $question ): string {
	$url = wp_nonce_url( admin_url( 'admin-post.php?action=envelat_publish&id=' . $id ), 'envelat_publish_' . $id );
	return '<a class="button button-primary" href="' . esc_url( $url ) . '" onclick="return confirm(\'' . esc_js( $question ) . '\')">' . esc_html( $label ) . '</a>';
}

function envelat_publish_box( WP_Post $post ): void {
	$id     = $post->ID;
	$public = envelat_published( $id );
	$can    = envelat_publish_data( $id ) && envelat_can_publish( $id );
	// phpcs:disable WordPress.Security.EscapeOutput -- el botó ja va escapat.
	if ( $public ) {
		echo '<p><strong>' . esc_html__( 'Scheduled: it is on the website.', 'envelat-gestio' ) . '</strong></p><p><a class="button" href="' . esc_url( (string) get_permalink( $public ) ) . '">' . esc_html__( 'View', 'envelat-gestio' ) . '</a> <a class="button" href="' . esc_url( (string) get_edit_post_link( $public ) ) . '">' . esc_html__( 'Edit the public event', 'envelat-gestio' ) . '</a></p>';
		echo $can ? '<p>' . envelat_publish_button( $id, __( 'Update the website', 'envelat-gestio' ), __( 'The website will take the title, description, dates and rooms of the proposal. Have you saved your changes?', 'envelat-gestio' ) ) . '</p>' : '';
		echo '<p class="description">' . esc_html__( 'Changes to the proposal do not reach the website on their own.', 'envelat-gestio' ) . '</p>';
		return;
	}
	echo '<p>' . esc_html__( 'Internal: the public cannot see it.', 'envelat-gestio' ) . '</p>';
	if ( ! envelat_publish_data( $id ) ) {
		echo '<p>' . esc_html__( 'To publish it, it must be accepted, dated and saved.', 'envelat-gestio' ) . '</p>';
	} elseif ( ! $can ) {
		echo '<p>' . esc_html__( 'The person responsible for the proposal publishes it.', 'envelat-gestio' ) . '</p>';
	} else {
		echo '<p>' . envelat_publish_button( $id, __( 'Publish on the website', 'envelat-gestio' ), __( 'It will appear on the public website right now. Have you saved your changes?', 'envelat-gestio' ) ) . '</p>';
	}
	// phpcs:enable
}

function envelat_publish_boxes(): void {
	add_meta_box( 'envelat-publish', __( 'Public website', 'envelat-gestio' ), 'envelat_publish_box', 'envelat_dossier', 'side', 'high' );
}
add_action( 'add_meta_boxes', 'envelat_publish_boxes' );

function envelat_publish_handle(): void {
	$id = absint( $_GET['id'] ?? 0 );
	check_admin_referer( 'envelat_publish_' . $id );
	if ( ! envelat_can_publish( $id ) || ! envelat_publish( $id ) ) {
		wp_die( esc_html__( 'It could not be published.', 'envelat-gestio' ), '', array( 'response' => 403, 'back_link' => true ) );
	}
	wp_safe_redirect( admin_url( "post.php?post=$id&action=edit" ) );
	exit;
}
add_action( 'admin_post_envelat_publish', 'envelat_publish_handle' );

/* Llistat: quines ja són al web, i filtre per estat. */
function envelat_programme_columns( array $columns ): array {
	return $columns + array( 'envelat_web' => __( 'On the website', 'envelat-gestio' ) );
}
add_filter( 'manage_envelat_dossier_posts_columns', 'envelat_programme_columns', 20 );

function envelat_programme_column( string $column, int $id ): void {
	if ( 'envelat_web' === $column ) {
		echo envelat_published( $id ) ? '<strong>' . esc_html__( 'Scheduled', 'envelat-gestio' ) . '</strong>' : '—';
	}
}
add_action( 'manage_envelat_dossier_posts_custom_column', 'envelat_programme_column', 10, 2 );

function envelat_programme_filter( string $type ): void {
	if ( 'envelat_dossier' !== $type ) {
		return;
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
	$chosen = sanitize_key( $_GET['envelat_phase'] ?? '' );
	echo '<label class="screen-reader-text" for="envelat-phase">' . esc_html__( 'Phase', 'envelat-gestio' ) . '</label><select id="envelat-phase" name="envelat_phase"><option value="">' . esc_html__( 'All phases', 'envelat-gestio' ) . '</option>';
	foreach ( envelat_phases() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $chosen, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}
add_action( 'restrict_manage_posts', 'envelat_programme_filter' );

function envelat_programme_query( WP_Query $query ): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
	$phase = sanitize_key( $_GET['envelat_phase'] ?? '' );
	if ( ! is_admin() || ! $query->is_main_query() || 'envelat_dossier' !== $query->get( 'post_type' ) || ! isset( envelat_phases()[ $phase ] ) ) {
		return;
	}
	$filter = array( 'key' => 'envelat_d_phase', 'value' => $phase );
	// Sense res desat, una proposta és una proposta.
	if ( 'proposta' === $phase ) {
		$filter = array( 'relation' => 'OR', $filter, array( 'key' => 'envelat_d_phase', 'compare' => 'NOT EXISTS' ) );
	}
	$query->set( 'meta_query', array( $filter ) );
}
add_action( 'pre_get_posts', 'envelat_programme_query' );

/* El llistat es llegeix d'un cop d'ull: aprovades, pendents i descartades. La fase també hi és escrita. */
function envelat_programme_row_state( int $id ): string {
	$phase = envelat_dossier_get( $id, 'phase' );
	if ( in_array( $phase, envelat_approved_phases(), true ) ) {
		return 'approved';
	}
	return in_array( $phase, array( 'rebutjat', 'cancellat' ), true ) ? 'discarded' : 'pending';
}

function envelat_programme_row_class( array $classes, $css, $id ): array {
	if ( is_admin() && 'envelat_dossier' === get_post_type( $id ) ) {
		$classes[] = 'envelat-' . envelat_programme_row_state( (int) $id );
	}
	return $classes;
}
add_filter( 'post_class', 'envelat_programme_row_class', 10, 3 );

function envelat_programme_colours(): array {
	return array(
		'approved'  => array( __( 'Approved', 'envelat-gestio' ), '#dff2df' ),
		'pending'   => array( __( 'Pending', 'envelat-gestio' ), '#fff1c2' ),
		'discarded' => array( __( 'Discarded', 'envelat-gestio' ), '#fbdcdc' ),
	);
}

function envelat_programme_list_style(): void {
	$screen = get_current_screen();
	if ( ! $screen || 'edit-envelat_dossier' !== $screen->id ) {
		return;
	}
	echo '<style>';
	foreach ( envelat_programme_colours() as $state => list( , $colour ) ) {
		echo '#the-list tr.envelat-' . esc_attr( $state ) . '>*{background:' . esc_attr( $colour ) . '}';
	}
	echo '.envelat-legend i{display:inline-block;width:1em;height:1em;margin:0 .4em 0 1.2em;vertical-align:-2px;border:1px solid #8c8f94}</style>';
}
add_action( 'admin_head', 'envelat_programme_list_style' );

function envelat_programme_legend( string $type ): void {
	if ( 'envelat_dossier' !== $type ) {
		return;
	}
	echo '<span class="envelat-legend">';
	foreach ( envelat_programme_colours() as list( $label, $colour ) ) {
		echo '<i style="background:' . esc_attr( $colour ) . '"></i>' . esc_html( $label );
	}
	echo '</span>';
}
add_action( 'restrict_manage_posts', 'envelat_programme_legend', 20 );

/* El que penja d'altres menús (sales, ajustos) es queda dins de Programació. */
function envelat_programme_current(): string {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( $screen && 'envelat_space' === $screen->taxonomy ) {
		return 'edit-tags.php?taxonomy=envelat_space&amp;post_type=envelat_event';
	}
	if ( $screen && 'envelat_item_family' === $screen->taxonomy ) {
		return 'edit-tags.php?taxonomy=envelat_item_family&amp;post_type=envelat_item';
	}
	if ( $screen && 'envelat_service_type' === $screen->taxonomy ) {
		return 'edit-tags.php?taxonomy=envelat_service_type&amp;post_type=envelat_service';
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només decideix quin menú es marca.
	return 'envelat-settings' === sanitize_key( $_GET['page'] ?? '' ) ? 'edit.php?post_type=envelat_event&page=envelat-settings' : '';
}
add_filter(
	'parent_file',
	static function ( $parent ) {
		if ( ! envelat_programme_current() ) {
			return $parent;
		}
		// En una pàgina de connector el WordPress torna a calcular el pare després d'aquest filtre:
		// cal dir-li també que el menú de l'agenda és, aquí, el de programació.
		$GLOBALS['_wp_real_parent_file']['edit.php?post_type=envelat_event'] = ENVELAT_MENU;
		return ENVELAT_MENU;
	}
);
add_filter( 'submenu_file', static fn( $file ) => envelat_programme_current() ?: $file );

/* La pantalla del dia és per al mòbil i no té menú: s'obre en una pestanya nova. */
function envelat_programme_day_tab(): void {
	echo '<script>document.querySelectorAll("#adminmenu a[href*=\'envelat_day=1\']").forEach(function(a){a.target="_blank";a.rel="noopener";});</script>';
}
add_action( 'admin_print_footer_scripts', 'envelat_programme_day_tab' );

/* Els títols de les àrees no són enllaços, i les llistes de tipus i famílies pengen de la seva. */
function envelat_programme_menu_style(): void {
	echo '<style>#adminmenu a[href*="#envelat-area-"]{pointer-events:none;cursor:default;margin-top:10px;padding-top:8px;border-top:1px solid rgba(255,255,255,.14)}#adminmenu .envelat-menu-area{font-size:10px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#ffb066}#adminmenu .envelat-menu-child{display:block;padding-left:12px;opacity:.8}#adminmenu .envelat-menu-last{display:block;margin-top:6px;padding-top:8px;border-top:1px solid rgba(255,255,255,.14)}</style>';
}
add_action( 'admin_head', 'envelat_programme_menu_style' );
