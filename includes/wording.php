<?php
/**
 * Les propostes, els serveis i els documents són interns: desar-los no publica res al web.
 * Aquí el WordPress deixa de dir-ne «publicat».
 */

defined( 'ABSPATH' ) || exit;

/** @return string[] els continguts que mai surten al web. */
function envelat_internal_types(): array {
	return array( 'envelat_dossier', 'envelat_service', 'envelat_document', 'envelat_person', 'envelat_org', 'envelat_item' );
}

/** «Publica» és desar, «Publicada» és desada. Els textos propis (publicar al web) no es toquen. */
function envelat_internal_word( string $translation, string $text ): string {
	$words = array(
		'Publish'       => __( 'Save', 'envelat-gestio' ),
		'Privately Published' => __( 'Saved', 'envelat-gestio' ),
		'Published'     => __( 'Saved', 'envelat-gestio' ),
		'Published on:' => __( 'Saved on:', 'envelat-gestio' ),
		'Publish <b>immediately</b>' => __( 'Save <b>now</b>', 'envelat-gestio' ),
	);
	return $words[ $text ] ?? $translation;
}

/** El filtre «Publicades» no diu res en una llista interna. */
function envelat_internal_views( array $views ): array {
	unset( $views['publish'] );
	return $views;
}

/** A les propostes, el que interessa: pendents, aprovades i descartades. */
function envelat_dossier_views( array $views ): array {
	$counts = array( 'pending' => 0, 'approved' => 0, 'discarded' => 0 );
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		++$counts[ envelat_programme_row_state( (int) $id ) ];
	}
	// phpcs:ignore WordPress.Security.NonceVerification -- només marca quin filtre es mira.
	$here   = sanitize_key( $_GET['envelat_state'] ?? '' );
	$labels = array( 'pending' => __( 'Pending', 'envelat-gestio' ), 'approved' => __( 'Approved', 'envelat-gestio' ), 'discarded' => __( 'Discarded', 'envelat-gestio' ) );
	$states = array();
	foreach ( $labels as $state => $label ) {
		$states[ $state ] = '<a href="' . esc_url( admin_url( "edit.php?post_type=envelat_dossier&envelat_state=$state" ) ) . '"' . ( $here === $state ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . number_format_i18n( $counts[ $state ] ) . ')</span></a>';
	}
	$views = envelat_internal_views( $views );
	$all   = isset( $views['all'] ) ? array( 'all' => $views['all'] ) : array();
	unset( $views['all'] );
	return $all + $states + $views;
}

function envelat_dossier_state_query( WP_Query $query ): void {
	// phpcs:ignore WordPress.Security.NonceVerification -- només tria què es llista.
	$state = sanitize_key( $_GET['envelat_state'] ?? '' );
	if ( ! is_admin() || ! $query->is_main_query() || 'envelat_dossier' !== $query->get( 'post_type' ) || ! in_array( $state, array( 'pending', 'approved', 'discarded' ), true ) ) {
		return;
	}
	remove_action( 'pre_get_posts', 'envelat_dossier_state_query' );
	$ids = array_filter(
		get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids' ) ),
		static fn( $id ) => envelat_programme_row_state( (int) $id ) === $state
	);
	add_action( 'pre_get_posts', 'envelat_dossier_state_query' );
	$query->set( 'post__in', $ids ?: array( 0 ) );
}
add_action( 'pre_get_posts', 'envelat_dossier_state_query' );

add_filter( 'views_edit-envelat_dossier', 'envelat_dossier_views' );
foreach ( array( 'envelat_service', 'envelat_document', 'envelat_person', 'envelat_org', 'envelat_item' ) as $envelat_type ) {
	add_filter( "views_edit-$envelat_type", 'envelat_internal_views' );
}

add_action(
	'current_screen',
	static function ( $screen ): void {
		if ( $screen && in_array( $screen->post_type, envelat_internal_types(), true ) ) {
			add_filter( 'gettext_default', 'envelat_internal_word', 10, 2 );
		}
	}
);
