<?php
class DossierTest extends Envelat_TestCase {

	private function room( string $name, string $capacity = '' ): int {
		$term = wp_insert_term( $name, 'envelat_space' );
		update_term_meta( $term['term_id'], 'envelat_capacity', $capacity );
		return (int) $term['term_id'];
	}

	private function dossier( array $input, string $title = 'Fira' ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
		envelat_dossier_save( $id, $input );
		return $id;
	}

	private function future( int $days, string $time = '10:00' ): string {
		return current_datetime()->modify( "$days days" )->format( 'Y-m-d' ) . "T$time";
	}

	public function test_setup_and_teardown_count_and_neighbouring_hours_do_not_clash(): void {
		$room  = $this->room( 'Sala gran' );
		$first = $this->dossier( array( 'phase' => 'acceptat', 'start' => $this->future( 10, '18:00' ), 'end' => $this->future( 10, '20:00' ), 'setup_start' => $this->future( 10, '12:00' ), 'teardown_end' => $this->future( 10, '23:00' ), 'spaces' => array( $room ) ), 'Concert' );
		$during_setup = $this->dossier( array( 'start' => $this->future( 10, '11:00' ), 'end' => $this->future( 10, '13:00' ), 'spaces' => array( $room ) ) );
		$this->assertSame( array( 'Concert' ), array_column( envelat_dossier_clashes( $during_setup ), 'title' ) );
		$before = $this->dossier( array( 'start' => $this->future( 10, '09:00' ), 'end' => $this->future( 10, '12:00' ), 'spaces' => array( $room ) ) );
		$this->assertSame( array(), envelat_dossier_clashes( $before ) );
		$other = $this->dossier( array( 'start' => $this->future( 10, '18:00' ), 'spaces' => array( $this->room( 'Aula' ) ) ) );
		$this->assertSame( array(), envelat_dossier_clashes( $other ) );
		$this->assertNotEmpty( $first );
	}

	public function test_a_room_is_only_assigned_once_accepted(): void {
		$room = $this->room( 'Sala' );
		$id   = $this->dossier( array( 'phase' => 'proposta', 'spaces' => array( $room ), 'start' => $this->future( 5 ) ) );
		$this->assertFalse( envelat_dossier_assigned( $id ) );
		envelat_dossier_save( $id, array( 'phase' => 'produccio' ) );
		$this->assertTrue( envelat_dossier_assigned( $id ) );
	}

	public function test_the_public_agenda_also_occupies_rooms(): void {
		$room  = $this->room( 'Pati' );
		$event = $this->event( array( 'envelat_start' => str_replace( 'T', ' ', $this->future( 7, '19:00' ) ), 'envelat_end' => str_replace( 'T', ' ', $this->future( 7, '21:00' ) ), 'envelat_until' => str_replace( 'T', ' ', $this->future( 7, '21:00' ) ) ), array( 'post_title' => 'Ball' ) );
		wp_set_object_terms( $event, $room, 'envelat_space' );
		$id = $this->dossier( array( 'start' => $this->future( 7, '20:00' ), 'spaces' => array( $room ) ) );
		$this->assertSame( array( 'Ball' ), array_column( envelat_dossier_clashes( $id ), 'title' ) );
	}

	public function test_what_is_missing_is_listed(): void {
		$this->assertStringContainsString( 'No date', implode( ' ', envelat_dossier_missing( $this->dossier( array() ) ) ) );
		$room = $this->room( 'Petita', '40 asseguts' );
		$id   = $this->dossier( array( 'phase' => 'acceptat', 'start' => $this->future( 8 ), 'expected' => '90', 'tasks' => array( array( 'text' => 'Llogar cadires', 'due' => substr( $this->future( -2 ), 0, 10 ) ) ) ) );
		$text = implode( ' | ', envelat_dossier_missing( $id ) );
		foreach ( array( 'No room assigned', 'Nobody responsible', 'overdue' ) as $piece ) {
			$this->assertStringContainsString( $piece, $text, $piece );
		}
		envelat_dossier_save( $id, array( 'spaces' => array( $room ) ) );
		$this->assertStringContainsString( 'capacity', implode( ' ', envelat_dossier_missing( $id ) ) );
		envelat_dossier_save( $id, array( 'phase' => 'tancat' ) );
		$this->assertSame( array(), envelat_dossier_missing( $id ) );
	}

	public function test_accepting_creates_the_event_once_as_a_draft(): void {
		$room = $this->room( 'Sala' );
		$id   = $this->dossier( array( 'start' => '2030-05-04T18:00', 'end' => '2030-05-04T20:00', 'spaces' => array( $room ), 'description' => 'Una fira.' ), 'Fira de maig' );
		$this->assertSame( 0, envelat_dossier_event( $id ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat' ) );
		$event = envelat_dossier_event( $id );
		$this->assertSame( 'draft', get_post_status( $event ) );
		$this->assertSame( 'Fira de maig', get_post_field( 'post_title', $event ) );
		$this->assertSame( '2030-05-04 18:00', get_post_meta( $event, 'envelat_start', true ) );
		$this->assertTrue( has_term( $room, 'envelat_space', $event ) );
		envelat_dossier_save( $id, array( 'phase' => 'produccio' ) );
		$this->assertSame( $event, envelat_dossier_event( $id ) );
		$this->assertSame( array(), envelat_dossier_clashes( $id ), 'el seu propi esdeveniment no hi coincideix' );
	}

	public function test_only_editors_can_save_and_input_is_cleaned(): void {
		$id = $this->dossier( array( 'phase' => 'inventada', 'expected' => '-5', 'contact' => '<script>x</script>Ana' ) );
		$this->assertSame( 'proposta', envelat_dossier_get( $id, 'phase' ) );
		$this->assertSame( '', envelat_dossier_get( $id, 'expected' ) );
		$this->assertStringNotContainsString( '<script', envelat_dossier_get( $id, 'contact' ) );
		wp_set_current_user( wp_insert_user( array( 'user_login' => 's' . wp_rand(), 'user_pass' => 'x', 'role' => 'subscriber' ) ) );
		envelat_dossier_save( $id, array( 'phase' => 'tancat' ) );
		$this->assertSame( 'proposta', envelat_dossier_get( $id, 'phase' ) );
	}

	public function test_nau_bostik_dossiers_are_imported_once(): void {
		update_option( 'gx_sales', array( 's1' => array( 'nom' => 'Sala nord', 'aforament' => '150' ) ) );
		$old = wp_insert_post( array( 'post_type' => 'gx_expedient', 'post_status' => 'private', 'post_title' => 'Festa major' ) );
		update_post_meta( $old, '_gx', array(
			'fase'    => 'produccio',
			'camps'   => array( 'data' => '2030-06-01', 'data_fi' => '2030-06-02', 'hora' => '17:00', 'muntatge_ini' => '2030-05-31', 'previstos' => '200', 'contacte' => 'Ana 600', 'descripcio' => 'Festa', 'pros' => 'Molts', 'organitza' => 'Comissió' ),
			'sales'   => array( 's1' ),
			'tasques' => array( array( 'que' => 'Permisos', 'quan' => '2030-05-01', 'fet' => 1 ) ),
		) );
		$this->assertSame( 1, envelat_import_nau() );
		$this->assertSame( 0, envelat_import_nau(), 'no es repeteix' );
		$new = get_posts( array( 'post_type' => 'envelat_dossier', 'numberposts' => 1 ) )[0];
		$this->assertSame( 'Festa major', $new->post_title );
		$this->assertSame( 'produccio', envelat_dossier_get( $new->ID, 'phase' ) );
		$this->assertSame( '2030-06-01 17:00', envelat_dossier_get( $new->ID, 'start' ) );
		$this->assertSame( '2030-05-31 00:00', envelat_dossier_get( $new->ID, 'setup_start' ) );
		$this->assertSame( 'Permisos', envelat_dossier_get( $new->ID, 'tasks' )[0]['text'] );
		$this->assertTrue( envelat_dossier_get( $new->ID, 'tasks' )[0]['done'] );
		$room = get_term_by( 'name', 'Sala nord', 'envelat_space' );
		$this->assertSame( array( $room->term_id ), envelat_dossier_get( $new->ID, 'spaces' ) );
		$this->assertSame( '150', get_term_meta( $room->term_id, 'envelat_capacity', true ) );
		$this->assertSame( 'private', get_post_status( $old ), 'l\'original no es toca' );
		$this->assertSame( 0, envelat_dossier_event( $new->ID ), 'importar no crea esdeveniments' );
	}

	public function test_the_admin_screens_render(): void {
		$room = $this->room( 'Sala gran' );
		$day  = current_datetime()->format( 'Y-m-15' );
		$id   = $this->dossier( array( 'phase' => 'acceptat', 'start' => "{$day}T18:00", 'spaces' => array( $room ), 'tasks' => array( array( 'text' => 'Cadires' ) ) ), 'Concert <b>' );
		ob_start();
		envelat_dossier_box( get_post( $id ) );
		$box = ob_get_clean();
		foreach ( array( 'envelat_d[phase]', 'envelat_d[start]', 'value="Cadires"', 'Sala gran', 'Open the event in the agenda' ) as $piece ) {
			$this->assertStringContainsString( $piece, $box, $piece );
		}
		ob_start();
		envelat_occupancy_page();
		$page = ob_get_clean();
		$this->assertStringContainsString( 'Sala gran', $page );
		$this->assertStringContainsString( 'Concert', $page );
		$this->assertStringNotContainsString( 'Concert <b>', $page );
		ob_start();
		envelat_dossier_column( 'envelat_missing', $id );
		$this->assertStringContainsString( 'Nobody responsible', ob_get_clean() );
	}
}
