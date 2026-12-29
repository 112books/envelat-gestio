<?php
class WholeVenueTest extends Envelat_TestCase {

	private function proposal( string $title, int $room, string $day ): int {
		wp_set_current_user( 1 );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => "{$day}T18:00", 'end' => "{$day}T20:00", 'spaces' => array( $room ) ) );
		return $id;
	}

	public function test_booking_the_whole_venue_clashes_with_every_room_and_back(): void {
		$room  = wp_insert_term( 'Sala u', 'envelat_space' )['term_id'];
		$other = wp_insert_term( 'Sala dos', 'envelat_space' )['term_id'];
		$whole = wp_insert_term( 'Tota', 'envelat_space' )['term_id'];
		update_term_meta( $whole, 'envelat_whole', '1' );
		$a = $this->proposal( 'A la sala', $room, '2031-03-01' );
		$this->proposal( 'Al costat', $other, '2031-03-01' );
		$all = $this->proposal( 'Ho ocupa tot', $whole, '2031-03-01' );
		$this->assertSame( array( 'A la sala', 'Al costat' ), $this->sorted( envelat_dossier_clashes( $all ) ) );
		$this->assertSame( array( 'Ho ocupa tot' ), $this->sorted( envelat_dossier_clashes( $a ) ), 'dues sales diferents no es trepitgen' );
		$_GET['month'] = '2031-03';
		ob_start();
		envelat_occupancy_page();
		$page = ob_get_clean();
		unset( $_GET['month'] );
		$this->assertStringContainsString( 'Overlaps', $page );
	}

	private function sorted( array $uses ): array {
		$titles = array_column( $uses, 'title' );
		sort( $titles );
		return $titles;
	}

	public function test_the_year_view_has_a_line_per_room_with_every_booking(): void {
		$room = wp_insert_term( 'Sala u', 'envelat_space' )['term_id'];
		wp_insert_term( 'Sala buida', 'envelat_space' );
		$this->proposal( 'Fira de març', $room, '2031-03-01' );
		$_GET = array( 'view' => 'year', 'year' => '2031' );
		ob_start();
		envelat_occupancy_page();
		$page = ob_get_clean();
		$_GET = array();
		foreach ( array( 'Sala u', 'Sala buida', 'Fira de març', 'style="left:16', '2031', 'view=year&#038;year=2032' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
	}
}
