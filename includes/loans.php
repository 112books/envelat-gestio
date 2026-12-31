<?php
/**
 * Préstecs de material, només a persones de l'equip: es demana, s'autoritza si cal, es lliura i torna.
 */

defined( 'ABSPATH' ) || exit;

function envelat_register_loans(): void {
	register_post_type( 'envelat_loan', array( 'public' => false, 'show_ui' => false, 'show_in_rest' => false, 'can_export' => false ) );
}
add_action( 'init', 'envelat_register_loans' );

function envelat_loan_statuses(): array {
	return array(
		'asked'    => __( 'Asked for', 'envelat-gestio' ),
		'approved' => __( 'Approved', 'envelat-gestio' ),
		'out'      => __( 'Out', 'envelat-gestio' ),
		'returned' => __( 'Returned', 'envelat-gestio' ),
		'refused'  => __( 'Refused', 'envelat-gestio' ),
	);
}

/** @return array<int,string> l'equip: qui programa i les persones encarregades de sala. */
function envelat_loan_borrowers(): array {
	$out = array();
	foreach ( array( array( 'capability' => ENVELAT_DOSSIER_CAP ), array( 'role' => 'envelat_room' ) ) as $query ) {
		foreach ( get_users( $query + array( 'fields' => array( 'ID', 'display_name' ) ) ) as $user ) {
			$out[ (int) $user->ID ] = $user->display_name;
		}
	}
	asort( $out );
	return $out;
}

function envelat_loan( int $id ): array {
	$data = 'envelat_loan' === get_post_type( $id ) ? (array) get_post_meta( $id, 'envelat_loan', true ) : array();
	return $data + array( 'item' => 0, 'who' => 0, 'qty' => 0, 'from' => '', 'to' => '', 'status' => '', 'note' => '', 'back' => '', 'condition' => '' );
}

/** @return int[] */
function envelat_loan_ids(): array {
	return array_map( 'intval', get_posts( array( 'post_type' => 'envelat_loan', 'post_status' => 'private', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC' ) ) );
}

/** Les peces que mou un préstec o una línia: un pack, les seves. @return array<int,int> peça => quantitat. */
function envelat_item_pieces( int $item, int $qty ): array {
	$data = envelat_item( $item );
	if ( 'pack' !== $data['counting'] ) {
		return array( $item => $qty );
	}
	$out = array();
	foreach ( $data['parts'] as $part ) {
		$out[ $part['item'] ] = ( $out[ $part['item'] ] ?? 0 ) + $qty * $part['qty'];
	}
	return $out;
}

/** Quantes peces d'aquestes estan compromeses en préstecs que coincideixen amb aquests dies. */
function envelat_item_lent( int $item, string $from, string $to, array $statuses = array( 'approved', 'out' ) ): int {
	$total = 0;
	$today = current_datetime()->format( 'Y-m-d' );
	foreach ( envelat_loan_ids() as $id ) {
		$loan = envelat_loan( $id );
		// El que és fora i va tard encara no ha tornat.
		$until = 'out' === $loan['status'] && $loan['to'] < $today ? $today : $loan['to'];
		if ( in_array( $loan['status'], $statuses, true ) && $loan['from'] <= $to && $until >= $from ) {
			$total += envelat_item_pieces( $loan['item'], $loan['qty'] )[ $item ] ?? 0;
		}
	}
	return $total;
}

/** Les que funcionen i ara mateix no són fora. */
function envelat_item_free( int $item ): int {
	$out = 0;
	foreach ( envelat_loan_ids() as $id ) {
		$loan = envelat_loan( $id );
		if ( 'out' === $loan['status'] ) {
			$out += envelat_item_pieces( $loan['item'], $loan['qty'] )[ $item ] ?? 0;
		}
	}
	return max( 0, envelat_item_available( $item ) - $out );
}

/** Demana un préstec. @return int el préstec, o 0 si les normes de la fitxa no ho permeten. */
function envelat_loan_request( array $input ): int {
	$item = absint( $input['item'] ?? 0 );
	$who  = absint( $input['who'] ?? 0 );
	$qty  = max( 1, absint( $input['qty'] ?? 1 ) );
	$from = envelat_clean_date( (string) ( $input['from'] ?? '' ) );
	$to   = envelat_clean_date( (string) ( $input['to'] ?? '' ) );
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || 'envelat_item' !== get_post_type( $item ) || ! isset( envelat_loan_borrowers()[ $who ] ) || ! $from || ! $to || $to < $from ) {
		return 0;
	}
	$data = envelat_item( $item );
	$days = (int) ( new DateTimeImmutable( $from ) )->diff( new DateTimeImmutable( $to ) )->days;
	if ( 'no' === $data['loan'] || ( $data['max_days'] && $days > $data['max_days'] ) ) {
		return 0;
	}
	foreach ( envelat_item_pieces( $item, $qty ) as $piece => $needed ) {
		if ( $needed + envelat_item_lent( $piece, $from, $to, array( 'asked', 'approved', 'out' ) ) > envelat_item_available( $piece ) ) {
			return 0;
		}
	}
	$id = (int) wp_insert_post( wp_slash( array( 'post_type' => 'envelat_loan', 'post_status' => 'private', 'post_title' => "$data[name] · $from" ) ) );
	update_post_meta( $id, 'envelat_loan', wp_slash( array( 'item' => $item, 'who' => $who, 'qty' => $qty, 'from' => $from, 'to' => $to, 'status' => 'free' === $data['loan'] ? 'approved' : 'asked', 'note' => sanitize_text_field( (string) ( $input['note'] ?? '' ) ), 'back' => '', 'condition' => '' ) ) );
	return $id;
}

/** Qui autoritza: la persona responsable del material o una administradora. */
function envelat_loan_can_approve( int $id ): bool {
	$item = envelat_item( envelat_loan( $id )['item'] );
	return current_user_can( 'manage_options' ) || ( $item['responsible'] && get_current_user_id() === $item['responsible'] );
}

/** Avança un préstec: approve, refuse, out, ok (torna bé) o damaged (torna malmès). */
function envelat_loan_step( int $id, string $step, string $note = '' ): bool {
	$loan  = envelat_loan( $id );
	$moves = array( 'approve' => array( 'asked', 'approved' ), 'refuse' => array( 'asked', 'refused' ), 'out' => array( 'approved', 'out' ), 'ok' => array( 'out', 'returned' ), 'damaged' => array( 'out', 'returned' ) );
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) || ! isset( $moves[ $step ] ) || $moves[ $step ][0] !== $loan['status'] || ( in_array( $step, array( 'approve', 'refuse' ), true ) && ! envelat_loan_can_approve( $id ) ) ) {
		return false;
	}
	$loan['status'] = $moves[ $step ][1];
	if ( 'returned' === $loan['status'] ) {
		$loan['back']      = current_datetime()->format( 'Y-m-d' );
		$loan['condition'] = sanitize_text_field( $note );
	}
	update_post_meta( $id, 'envelat_loan', wp_slash( $loan ) );
	// El que torna malmès deixa de comptar fins que es revisi.
	if ( 'damaged' === $step ) {
		foreach ( envelat_item_pieces( $loan['item'], $loan['qty'] ) as $piece => $qty ) {
			$data = envelat_item( $piece );
			if ( 'unit' === $data['counting'] ) {
				foreach ( $data['units'] as &$unit ) {
					if ( $qty && 'working' === $unit['state'] ) {
						$unit['state'] = 'workshop';
						$unit['note']  = $loan['condition'];
						--$qty;
					}
				}
				unset( $unit );
				update_post_meta( $piece, 'envelat_i_units', wp_slash( $data['units'] ) );
			} else {
				update_post_meta( $piece, 'envelat_i_not_working', min( $data['quantity'], $data['not_working'] + $qty ) );
			}
		}
	}
	return true;
}

/** Un any després de tornat, el préstec i el nom de qui el tenia s'esborren. */
function envelat_purge_loans(): void {
	$limit = current_datetime()->modify( '-12 months' )->format( 'Y-m-d' );
	foreach ( envelat_loan_ids() as $id ) {
		$loan = envelat_loan( $id );
		if ( ( $loan['back'] && $loan['back'] < $limit ) || ( 'refused' === $loan['status'] && $loan['to'] < $limit ) ) {
			wp_delete_post( $id, true );
		}
	}
}
add_action( 'envelat_daily', 'envelat_purge_loans' );

function envelat_loans_menu(): void {
	add_submenu_page( ENVELAT_MENU, __( 'Loans', 'envelat-gestio' ), __( 'Loans', 'envelat-gestio' ), ENVELAT_DOSSIER_CAP, 'envelat-loans', 'envelat_loans_page' );
}
add_action( 'admin_menu', 'envelat_loans_menu', 12 );

function envelat_loans_page(): void {
	if ( ! current_user_can( ENVELAT_DOSSIER_CAP ) ) {
		return;
	}
	$action = esc_url( admin_url( 'admin-post.php' ) );
	$today  = current_datetime()->format( 'Y-m-d' );
	$people = envelat_loan_borrowers();
	echo '<div class="wrap"><h1>' . esc_html__( 'Loans', 'envelat-gestio' ) . '</h1>';
	// phpcs:ignore WordPress.Security.NonceVerification -- només mostra un avís.
	$result = sanitize_key( $_GET['loan'] ?? '' );
	if ( 'no' === $result ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'It could not be done. Check the dates, how many are free on those days and whether that item can be lent.', 'envelat-gestio' ) . '</p></div>';
	} elseif ( 'ok' === $result ) {
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'envelat-gestio' ) . '</p></div>';
	}

	echo '<h2>' . esc_html__( 'Ask for a loan', 'envelat-gestio' ) . '</h2><form method="post" action="' . $action . '"><input type="hidden" name="action" value="envelat_loan">'; // phpcs:ignore WordPress.Security.EscapeOutput
	wp_nonce_field( 'envelat_loan' );
	echo '<p>';
	$items = array();
	foreach ( get_posts( array( 'post_type' => 'envelat_item', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $post ) {
		if ( 'no' !== envelat_item( $post->ID )['loan'] ) {
			$items[ $post->ID ] = envelat_item( $post->ID )['name'];
		}
	}
	envelat_dossier_select( 'item', $items, 0, __( 'Equipment', 'envelat-gestio' ) );
	envelat_field( __( 'How many', 'envelat-gestio' ), 'qty', '1', 'number', 'min="1" class="small-text"' );
	envelat_dossier_select( 'who', $people, get_current_user_id(), __( 'Who takes it', 'envelat-gestio' ) );
	envelat_field( __( 'From', 'envelat-gestio' ), 'from', $today, 'date', 'required' );
	envelat_field( __( 'Until', 'envelat-gestio' ), 'to', $today, 'date', 'required' );
	envelat_field( __( 'Note', 'envelat-gestio' ), 'note', '', 'text', 'class="regular-text"' );
	echo '</p><p><button type="submit" class="button button-primary">' . esc_html__( 'Ask for it', 'envelat-gestio' ) . '</button></p></form>';

	$button = static function ( int $id, string $step, string $label, string $class = 'button', bool $note = false ) use ( $action ): string {
		ob_start();
		echo '<form method="post" action="' . $action . '" style="display:inline-block;margin:0 .4em .3em 0"><input type="hidden" name="action" value="envelat_loan_step"><input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="step" value="' . esc_attr( $step ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput
		wp_nonce_field( "envelat_loan_$id" );
		if ( $note ) {
			echo '<input type="text" name="note" placeholder="' . esc_attr__( 'What happened', 'envelat-gestio' ) . '" aria-label="' . esc_attr__( 'What happened', 'envelat-gestio' ) . '" required> ';
		}
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
		return (string) ob_get_clean();
	};
	$open = $done = array();
	foreach ( envelat_loan_ids() as $id ) {
		$loan = envelat_loan( $id );
		in_array( $loan['status'], array( 'returned', 'refused' ), true ) ? $done[ $id ] = $loan : $open[ $id ] = $loan;
	}
	$table = static function ( array $loans, bool $actions ) use ( $people, $today, $button ): void {
		echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Equipment', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Who', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'Dates', 'envelat-gestio' ) . '</th><th>' . esc_html__( 'State', 'envelat-gestio' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $loans as $id => $loan ) {
			$late = 'out' === $loan['status'] && $loan['to'] < $today;
			echo '<tr><td><strong>' . esc_html( envelat_item( $loan['item'] )['name'] ) . '</strong> × ' . (int) $loan['qty'] . ( $loan['note'] ? '<br>' . esc_html( $loan['note'] ) : '' ) . '</td><td>' . esc_html( $people[ $loan['who'] ] ?? '—' ) . '</td><td>' . esc_html( envelat_date( 'j M', "{$loan['from']} 12:00" ) . ' – ' . envelat_date( 'j M Y', "{$loan['to']} 12:00" ) ) . '</td><td>' . esc_html( envelat_loan_statuses()[ $loan['status'] ] ) . ( $late ? ' <strong style="color:#b32d2e">' . esc_html__( 'Late', 'envelat-gestio' ) . '</strong>' : '' ) . ( $loan['condition'] ? '<br>' . esc_html( $loan['condition'] ) : '' ) . '</td><td>';
			if ( $actions && 'asked' === $loan['status'] && envelat_loan_can_approve( $id ) ) {
				echo $button( $id, 'approve', __( 'Approve', 'envelat-gestio' ), 'button button-primary' ) . $button( $id, 'refuse', __( 'Refuse', 'envelat-gestio' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( $actions && 'approved' === $loan['status'] ) {
				echo $button( $id, 'out', __( 'Hand it out', 'envelat-gestio' ), 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput
			} elseif ( $actions && 'out' === $loan['status'] ) {
				echo $button( $id, 'ok', __( 'Back in good order', 'envelat-gestio' ), 'button button-primary' ) . $button( $id, 'damaged', __( 'Back damaged', 'envelat-gestio' ), 'button', true ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			echo '</td></tr>';
		}
		if ( ! $loans ) {
			echo '<tr><td colspan="5">' . esc_html__( 'None.', 'envelat-gestio' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	};
	echo '<h2>' . esc_html__( 'Open', 'envelat-gestio' ) . '</h2>';
	$table( $open, true );
	echo '<h2>' . esc_html__( 'History', 'envelat-gestio' ) . '</h2>';
	$table( array_slice( $done, 0, 30, true ), false );
	echo '</div>';
}

function envelat_loan_handle(): void {
	check_admin_referer( 'envelat_loan' );
	$ok = envelat_loan_request( (array) wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- es neteja camp a camp.
	wp_safe_redirect( admin_url( 'admin.php?page=envelat-loans&loan=' . ( $ok ? 'ok' : 'no' ) ) );
	exit;
}
add_action( 'admin_post_envelat_loan', 'envelat_loan_handle' );

function envelat_loan_step_handle(): void {
	$id = absint( $_POST['id'] ?? 0 );
	check_admin_referer( "envelat_loan_$id" );
	$ok = envelat_loan_step( $id, sanitize_key( $_POST['step'] ?? '' ), sanitize_text_field( wp_unslash( $_POST['note'] ?? '' ) ) );
	wp_safe_redirect( admin_url( 'admin.php?page=envelat-loans&loan=' . ( $ok ? 'ok' : 'no' ) ) );
	exit;
}
add_action( 'admin_post_envelat_loan_step', 'envelat_loan_step_handle' );
