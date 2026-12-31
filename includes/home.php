<?php
/**
 * La portada de Programació: què es fa aquí, per on comença i on és l'agenda pública.
 */

defined( 'ABSPATH' ) || exit;

function envelat_home_menu(): void {
	add_submenu_page( ENVELAT_MENU, __( 'How it works', 'envelat-gestio' ), __( 'How it works', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-home', 'envelat_home_page' );
}
add_action( 'admin_menu', 'envelat_home_menu', 12 );

/** @return array<int,array{label:string,url:string,count:int}> els calendaris públics que hi ha al web. */
function envelat_home_calendars(): array {
	$out = array();
	// L'agenda de l'Envelat i les d'altres extensions que hi conviuen.
	foreach ( (array) apply_filters( 'envelat_home_calendars', array( 'envelat_event', 'tribe_events', 'entitat_esdeveniment' ) ) as $type ) {
		$object = get_post_type_object( $type );
		$count  = $object ? (int) ( wp_count_posts( $type )->publish ?? 0 ) : 0;
		if ( $object && $count && current_user_can( $object->cap->edit_posts ) ) {
			$out[] = array( 'label' => $object->labels->name, 'url' => admin_url( "edit.php?post_type=$type" ), 'count' => $count );
		}
	}
	return $out;
}

function envelat_home_page(): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		return;
	}
	$card = static function ( string $title, string $text, string $url, string $label ): void {
		echo '<section class="envelat-home-card"><h3>' . esc_html( $title ) . '</h3><p>' . esc_html( $text ) . '</p><p><a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></p></section>';
	};
	echo '<div class="wrap envelat-home"><h1>' . esc_html__( 'Programming', 'envelat-gestio' ) . '</h1><p class="envelat-home-lead">' . esc_html__( 'Here you prepare everything that happens in your spaces, from the first idea to the report. Nothing here is public until you publish it.', 'envelat-gestio' ) . '</p>';
	echo '<ol class="envelat-home-steps">';
	foreach ( array( __( 'A proposal arrives', 'envelat-gestio' ), __( 'You assess it', 'envelat-gestio' ), __( 'You accept it and give it a room', 'envelat-gestio' ), __( 'You prepare it: team, services and material', 'envelat-gestio' ), __( 'You announce it', 'envelat-gestio' ), __( 'The day of the event', 'envelat-gestio' ), __( 'You close it and count', 'envelat-gestio' ) ) as $step ) {
		echo '<li>' . esc_html( $step ) . '</li>';
	}
	echo '</ol><div class="envelat-home-grid">';
	$card( __( 'Start here', 'envelat-gestio' ), __( 'Write down a new proposal. What comes from the web form arrives on its own.', 'envelat-gestio' ), admin_url( 'post-new.php?post_type=envelat_dossier' ), __( 'New proposal', 'envelat-gestio' ) );
	$card( __( 'What is on', 'envelat-gestio' ), __( 'The calendar shows proposals and also what is already in the public calendars, so that two things do not take the same room.', 'envelat-gestio' ), admin_url( 'admin.php?page=envelat-calendar' ), __( 'Calendar', 'envelat-gestio' ) );
	$card( __( 'What you have', 'envelat-gestio' ), __( 'Services are work somebody does; equipment is things. Both go into the budget of a proposal.', 'envelat-gestio' ), admin_url( 'edit.php?post_type=envelat_item' ), __( 'Equipment', 'envelat-gestio' ) );
	$card( __( 'Who you work with', 'envelat-gestio' ), __( 'Organisations are whole groups; people are individuals, such as suppliers or your team.', 'envelat-gestio' ), admin_url( 'edit.php?post_type=envelat_org' ), __( 'Organisations', 'envelat-gestio' ) );
	echo '</div>';
	$calendars = envelat_home_calendars();
	if ( $calendars ) {
		echo '<h2>' . esc_html__( 'Where the public calendar is', 'envelat-gestio' ) . '</h2><p>' . esc_html__( 'What the public sees is not in this menu. One-off events that do not need preparing can be added there directly, without a proposal.', 'envelat-gestio' ) . '</p><ul class="envelat-home-calendars">';
		foreach ( $calendars as $calendar ) {
			/* translators: 1: calendar name, 2: published events. */
			echo '<li><a href="' . esc_url( $calendar['url'] ) . '">' . esc_html( sprintf( __( '%1$s (%2$d published)', 'envelat-gestio' ), $calendar['label'], $calendar['count'] ) ) . '</a></li>';
		}
		echo '</ul>';
	}
	echo '</div>';
}
