<?php
class OccupancyTest extends Envelat_TestCase {

	public function test_a_site_adds_its_own_calendar_also_without_a_room(): void {
		wp_set_current_user( 1 );
		$room  = wp_insert_term( 'Sala nova', 'envelat_space' )['term_id'];
		$extra = static function ( array $uses ) use ( $room ) {
			$uses[] = array( 'title' => 'Del calendari', 'space' => $room, 'from' => '2027-01-09 19:00', 'to' => '2027-01-09 22:00', 'dossier' => 0, 'event' => 0 );
			$uses[] = array( 'title' => 'Sense lloc apuntat', 'space' => 0, 'from' => '2027-01-10 19:00', 'to' => '2027-01-10 22:00', 'dossier' => 0, 'event' => 0 );
			return $uses;
		};
		add_filter( 'envelat_occupancy', $extra );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Proposta' ) );
		envelat_dossier_save( $id, array( 'start' => '2027-01-09T20:00', 'end' => '2027-01-09T21:00', 'spaces' => array( $room ) ) );
		$this->assertSame( array( 'Del calendari' ), array_column( envelat_dossier_clashes( $id ), 'title' ) );
		$_GET['month'] = '2027-01';
		ob_start();
		envelat_occupancy_page();
		$page = ob_get_clean();
		unset( $_GET['month'] );
		remove_filter( 'envelat_occupancy', $extra );
		$this->assertStringContainsString( 'No room set', $page );
		$this->assertStringContainsString( 'Sense lloc apuntat', $page );
	}
}
