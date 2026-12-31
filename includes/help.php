<?php
/**
 * Explicació de cada pantalla de la gestió i l'estat del RGPD de cada persona.
 */

defined( 'ABSPATH' ) || exit;

function envelat_gestio_screen_texts( array $texts ): array {
	$person = __( 'People are the contacts you need to make each event happen: suppliers, clients, collaborators and team. Here you keep how to reach them and whether they have accepted how their data is handled (GDPR).', 'envelat-gestio' );
	$file   = __( 'An event file follows each event from the proposal to the closing: who proposes it, dates, rooms, decision and tasks. It is internal; the public never sees it.', 'envelat-gestio' );
	$org = __( 'An organisation is a group, association, company or collective that organises activities with you, for example the neighbourhood giants group. Its sheet keeps what you would otherwise type again for each proposal: who to talk to and their position, the people who usually come with them, tax details and a note of their invoices. Choose it in a proposal and its details are filled in for you. It is not the same as People: a person is one individual you work with (a supplier, someone of your team), an organisation is a whole group with several contacts.', 'envelat-gestio' );
	$item = __( 'Equipment is the things you have: chairs, projectors, a sound desk. Each sheet says how many there are, where, whether they work and whether they can be lent. It is not the same as Services, which are work that someone does (a technician, cleaning). Both can go into a budget.', 'envelat-gestio' );
	return $texts + array(
		'edit-envelat_item'        => $item,
		'envelat_item'             => $item,
		'envelat-promotion'        => __( 'One card per upcoming event, with everything about its promotion: the material to ask for and whether it has arrived, the channels and whether it is published, and the promotion services in its budget (those of the type Publicity). Change a state here and save: it is the same as in the proposal.', 'envelat-gestio' ),
		'envelat-home'             => __( 'A short tour of Programming: the path of an event and where each thing is.', 'envelat-gestio' ),
		'envelat-loans'            => __( 'A loan is a piece of equipment that someone of the team takes away for some days: a projector for an activity outside, for instance. Ask for it here; if the item needs approval, the person in charge approves it; note when it leaves and when it comes back. What comes back damaged stops counting until it is checked. Only the team can borrow.', 'envelat-gestio' ),
		'edit-envelat_item_family' => __( 'Families group the equipment: furniture, sound, lighting and so on. Add, rename or delete them as you like. A family with nothing in it does not show in the filters.', 'envelat-gestio' ),
		'edit-envelat_org'     => $org,
		'envelat_org'          => $org,
		'edit-envelat_person'  => $person,
		'envelat_person'       => $person,
		'edit-envelat_dossier' => $file,
		'envelat_dossier'      => $file,
		'edit-envelat_service' => __( 'What the organisation can offer to whoever organises an event: services and material, with price, conditions and, for material, how many units there are.', 'envelat-gestio' ),
		'envelat_service'      => __( 'A service or a piece of material of the catalogue. Its price is copied into each budget when you add it. Say whether it is your own (your team or equipment) or an external supplier: an external one has an indicative price, its contact details, and is not included in the use of the space unless you tick it.', 'envelat-gestio' ),
		'edit-envelat_service_type' => __( 'The types group your services and material: sound and light, catering, set-up and so on. Add, rename or delete them as you like. A type with no services does not show anywhere else. Tick the type on each service sheet.', 'envelat-gestio' ),
		'envelat-occupancy'    => __( 'Which room is taken and when, month by month, counting setting up and taking down. Check it before saying yes to a proposal.', 'envelat-gestio' ),
		'envelat-team'         => __( 'The people who look after the event day. Each gets access to the phone screen with the timetable, contacts, counters and incidents.', 'envelat-gestio' ),
		'envelat-import-nau'   => __( 'Copies the files of the previous management tool into event files. The originals are not changed.', 'envelat-gestio' ),
	);
}
add_filter( 'envelat_screen_help', 'envelat_gestio_screen_texts' );

/** L'estat del RGPD amb la data de l'últim que s'ha acceptat o retirat. */
function envelat_gdpr_summary( int $person ): string {
	$records = envelat_records( $person );
	$last    = $records ? end( $records ) : null;
	$date    = $last ? wp_date( get_option( 'date_format' ), strtotime( (string) $last['utc'] ) ) : '';
	$status  = envelat_status( $person );
	if ( 'validated' === $status ) {
		/* translators: %s: data. */
		return sprintf( __( 'Accepted on %s', 'envelat-gestio' ), $date );
	}
	if ( 'withdrawn' === $status ) {
		/* translators: %s: data. */
		return sprintf( __( 'Consent withdrawn on %s', 'envelat-gestio' ), $date );
	}
	/* translators: %s: data de l'última acceptació. */
	return $last ? sprintf( __( 'Must accept again (texts or conditions have changed since %s)', 'envelat-gestio' ), $date ) : __( 'Not accepted yet', 'envelat-gestio' );
}

function envelat_gdpr_box( WP_Post $post ): void {
	echo '<p><strong>' . esc_html( envelat_gdpr_summary( $post->ID ) ) . '</strong></p>';
	$records = envelat_records( $post->ID );
	if ( ! $records ) {
		echo '<p>' . esc_html__( 'To ask for it, save the person with an email address and use "Email the link" in the list: they review their data and accept from their own phone or computer.', 'envelat-gestio' ) . '</p>';
		return;
	}
	echo '<ul style="list-style:disc;margin-left:1.4em">';
	foreach ( array_reverse( $records ) as $record ) {
		$what = ! empty( $record['withdraw'] ) ? __( 'Consent withdrawn', 'envelat-gestio' ) : __( 'Accepted', 'envelat-gestio' );
		$how  = ! empty( $record['verified'] ) ? __( 'confirmed with an email code', 'envelat-gestio' ) : __( 'without an email code', 'envelat-gestio' );
		$more = empty( $record['withdraw'] ) ? ' · ' . ( ! empty( $record['contact'] ) ? __( 'contact about future projects: yes', 'envelat-gestio' ) : __( 'contact about future projects: no', 'envelat-gestio' ) ) : '';
		echo '<li>' . esc_html( wp_date( get_option( 'date_format' ) . ' H:i', strtotime( (string) $record['utc'] ) ) . ' · ' . $what . ' · ' . $how . $more ) . '</li>';
	}
	echo '</ul>';
}

function envelat_gdpr_add_box(): void {
	add_meta_box( 'envelat-gdpr', __( 'Data protection (GDPR)', 'envelat-gestio' ), 'envelat_gdpr_box', 'envelat_person', 'normal', 'default' );
}
add_action( 'add_meta_boxes', 'envelat_gdpr_add_box' );
