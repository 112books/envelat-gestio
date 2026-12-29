<?php
/**
 * Conservació i eines de privacitat de WordPress.
 */

defined( 'ABSPATH' ) || exit;

/** @return array{people:int,records:int} el que s'ha esborrat en aquesta data. */
function envelat_purge( DateTimeImmutable $now ): array {
	$done  = array(
		'people'   => 0,
		'records'  => 0,
		'dossiers' => envelat_purge_dossiers( $now ),
	);
	$today = $now->setTimezone( wp_timezone() )->format( 'Y-m-d' );
	$query = array(
		'post_status'    => 'private',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	);

	foreach ( get_posts( $query + array( 'post_type' => 'envelat_person' ) ) as $person ) {
		// L'equip és una relació que continua: s'esborra a mà.
		if ( 'team' === get_post_meta( $person, 'envelat_kind', true ) ) {
			continue;
		}
		$records = envelat_records( $person );
		$last    = $records ? end( $records ) : null;
		if ( $last && $last['contact'] ) {
			continue;
		}
		$until = array();
		foreach ( envelat_person_events( $person ) as $event ) {
			$until[] = substr( (string) get_post_meta( $event, 'envelat_until', true ), 0, 10 );
		}
		// Una activitat sense data és feina pendent.
		$undated = in_array( '', $until, true );
		$until[] = substr( (string) get_post_field( 'post_date', $person ), 0, 10 );
		if ( $last ) {
			$until[] = substr( $last['utc'], 0, 10 );
		}
		$from = max( $until );
		// Una sèrie sense final no caduca mai.
		if ( $undated || '9999-12-31' === $from ) {
			continue;
		}
		if ( $today > ( new DateTimeImmutable( $from ) )->modify( '+12 months +1 day' )->format( 'Y-m-d' ) ) {
			$done['people'] += (int) envelat_delete_person( $person );
		}
	}

	$limit = $now->setTimezone( new DateTimeZone( 'UTC' ) )->modify( '-3 years' )->format( 'Y-m-d\TH:i:s\Z' );
	foreach ( get_posts( $query + array( 'post_type' => 'envelat_record' ) ) as $id ) {
		$record = (array) get_post_meta( $id, 'envelat_record', true );
		$person = (int) get_post_meta( $id, 'envelat_person_id', true );
		// L'últim registre d'algú que encara hi és és la prova del que val ara.
		$current = envelat_person( $person ) && envelat_record_ids( $person ) && max( envelat_record_ids( $person ) ) === $id;
		if ( ! $current && ! empty( $record['utc'] ) && $record['utc'] < $limit ) {
			wp_delete_post( $id, true );
			++$done['records'];
		}
	}
	return $done;
}

/** Un any després de l'acte, de l'organitzador només en queden les xifres. */
function envelat_purge_dossiers( DateTimeImmutable $now ): int {
	$limit = $now->setTimezone( wp_timezone() )->modify( '-12 months -1 day' )->format( 'Y-m-d H:i' );
	$done  = 0;
	foreach ( get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
		$range = envelat_dossier_range( $id );
		// Sense data, només caduca si s'ha descartat.
		$dead = in_array( envelat_dossier_get( $id, 'phase' ), array( 'rebutjat', 'cancellat', 'tancat' ), true );
		$end  = $range ? $range[1] : ( $dead ? (string) get_post_field( 'post_date', $id ) : '' );
		if ( $end && $end < $limit && ( envelat_dossier_get( $id, 'contact' ) || envelat_dossier_get( $id, 'proposer' ) || get_post_meta( $id, 'envelat_d_org_email', true ) || envelat_files( $id ) ) ) {
			envelat_forget_organiser( $id );
			++$done;
		}
		if ( $end && $end < $now->modify( '-3 years' )->format( 'Y-m-d' ) ) {
			delete_post_meta( $id, 'envelat_d_org_accept' );
		}
	}
	return $done;
}

function envelat_forget_organiser( int $dossier ): void {
	delete_post_meta( $dossier, 'envelat_d_contact' );
	delete_post_meta( $dossier, 'envelat_d_proposer' );
	// L'enllaç, el correu i els fitxers se'n van; la constància del que es va acceptar es guarda 3 anys.
	delete_post_meta( $dossier, 'envelat_d_org_email' );
	envelat_organiser_link_cancel( $dossier );
	envelat_files_delete( $dossier, array_column( envelat_files( $dossier ), 'name' ) );
}

/** @return int[] expedients on surt exactament aquesta adreça. */
function envelat_dossiers_by_email( string $email ): array {
	if ( ! $email ) {
		return array();
	}
	$pattern = '/(?<![\w.+-])' . preg_quote( $email, '/' ) . '(?![\w-]|\.\w)/i';
	return array_values(
		array_filter(
			get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ),
			static fn( $id ) => preg_match( $pattern, envelat_dossier_get( $id, 'contact' ) )
		)
	);
}

function envelat_daily(): void {
	envelat_purge( current_datetime() );
}
add_action( 'envelat_daily', 'envelat_daily' );

function envelat_schedule(): void {
	if ( ! wp_next_scheduled( 'envelat_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'envelat_daily' );
	}
}
add_action( 'init', 'envelat_schedule' );
register_deactivation_hook( ENVELAT_GESTIO_FILE, static fn() => wp_clear_scheduled_hook( 'envelat_daily' ) );

function envelat_people_by_email( string $email ): array {
	return $email ? get_posts(
		array(
			'post_type'      => 'envelat_person',
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => 'envelat_email',
			'meta_value'     => $email,
		)
	) : array();
}

/** Registres conservats amb aquesta adreça, encara que la persona ja no hi sigui. */
function envelat_records_by_email( string $email ): array {
	return $email ? get_posts(
		array(
			'post_type'      => 'envelat_record',
			'post_status'    => 'private',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => 'envelat_record_email',
			'meta_value'     => $email,
		)
	) : array();
}

function envelat_privacy_export( string $email ): array {
	$data = array();
	foreach ( envelat_records_by_email( $email ) as $id ) {
		$data[] = array(
			'group_id'    => 'envelat-records',
			'group_label' => 'Envelat',
			'item_id'     => "envelat-record-$id",
			'data'        => array(
				array(
					'name'  => 'record',
					'value' => wp_json_encode( get_post_meta( $id, 'envelat_record', true ), JSON_UNESCAPED_UNICODE ),
				),
			),
		);
	}
	foreach ( envelat_people_by_email( $email ) as $person ) {
		$items = array();
		foreach ( envelat_export_person( $person ) as $name => $value ) {
			$items[] = array(
				'name'  => $name,
				'value' => wp_json_encode( $value, JSON_UNESCAPED_UNICODE ),
			);
		}
		$data[] = array(
			'group_id'    => 'envelat',
			'group_label' => 'Envelat',
			'item_id'     => "envelat-$person",
			'data'        => $items,
		);
	}
	foreach ( envelat_dossiers_by_email( $email ) as $id ) {
		$data[] = array(
			'group_id'    => 'envelat-files',
			'group_label' => 'Envelat',
			'item_id'     => "envelat-file-$id",
			'data'        => array(
				array( 'name' => 'event', 'value' => (string) get_post_field( 'post_title', $id ) ),
				array( 'name' => 'proposer', 'value' => envelat_dossier_get( $id, 'proposer' ) ),
				array( 'name' => 'contact', 'value' => envelat_dossier_get( $id, 'contact' ) ),
			),
		);
	}
	$user = get_user_by( 'email', $email );
	foreach ( $user ? array( 'nickname', 'envelat_whatsapp', 'envelat_telegram', 'envelat_photo' ) : array() as $key ) {
		$value = (string) get_user_meta( $user->ID, $key, true );
		if ( $value ) {
			$data[] = array(
				'group_id'    => 'envelat-team',
				'group_label' => 'Envelat',
				'item_id'     => "envelat-team-{$user->ID}-$key",
				'data'        => array( array( 'name' => $key, 'value' => $value ) ),
			);
		}
	}
	if ( $user && get_user_meta( $user->ID, 'envelat_phone', true ) ) {
		$data[] = array(
			'group_id'    => 'envelat-team',
			'group_label' => 'Envelat',
			'item_id'     => "envelat-team-{$user->ID}",
			'data'        => array( array( 'name' => 'phone', 'value' => (string) get_user_meta( $user->ID, 'envelat_phone', true ) ) ),
		);
	}
	return array(
		'data' => $data,
		'done' => true,
	);
}

function envelat_privacy_erase( string $email ): array {
	$removed  = 0;
	$retained = false;
	foreach ( envelat_people_by_email( $email ) as $person ) {
		$retained = $retained || (bool) envelat_records( $person );
		$removed += (int) envelat_delete_person( $person );
	}
	$retained = $retained || (bool) envelat_records_by_email( $email );
	foreach ( envelat_dossiers_by_email( $email ) as $id ) {
		envelat_forget_organiser( $id );
		++$removed;
	}
	$user = get_user_by( 'email', $email );
	foreach ( $user ? array( 'envelat_phone', 'envelat_whatsapp', 'envelat_telegram', 'envelat_photo' ) : array() as $key ) {
		if ( delete_user_meta( $user->ID, $key ) ) {
			++$removed;
		}
	}
	return array(
		'items_removed'  => $removed,
		'items_retained' => $retained,
		'messages'       => $retained ? array( __( 'Acceptance records are kept for 3 years to defend legal claims.', 'envelat-gestio' ) ) : array(),
		'done'           => true,
	);
}

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $list ) {
		$list['envelat'] = array(
			'exporter_friendly_name' => 'Envelat',
			'callback'               => 'envelat_privacy_export',
		);
		return $list;
	}
);
add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $list ) {
		$list['envelat'] = array(
			'eraser_friendly_name' => 'Envelat',
			'callback'             => 'envelat_privacy_erase',
		);
		return $list;
	}
);

add_action(
	'admin_init',
	static function () {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				'Envelat',
				'<p>' . esc_html__( 'Envelat stores the contact details of the people who work on your events, their acceptance records and, if you import from The Events Calendar, organiser names inside the event text. External videos load only when clicked. If the weather block is on, the venue coordinates are sent to Open-Meteo.', 'envelat-gestio' ) . '</p><p>' . esc_html__( 'Event files keep the name and contact of whoever proposes an event and are erased one year after it; the figures remain. The phone numbers of the team are shown to the other members on the event day screen. That screen keeps a copy on each team phone so it works without coverage; logging out removes it. Incident notes must not name the people affected.', 'envelat-gestio' ) . '</p><p>' . esc_html__( 'Each team member may add a photo, nickname and messaging contacts to their own profile, seen only by people with access and removable at any time. The photo is stored with the account, not in the media library.', 'envelat-gestio' ) . '</p>'
			);
		}
	}
);
