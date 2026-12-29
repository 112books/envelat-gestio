<?php
class ProgrammeTest extends Envelat_TestCase {

	private int $resp;

	protected function setUp(): void {
		parent::setUp();
		$this->resp = (int) wp_insert_user( array( 'user_login' => 'g' . wp_rand(), 'user_pass' => 'x', 'role' => 'editor' ) );
	}

	private function proposal( string $phase = 'acceptat' ): int {
		wp_set_current_user( $this->resp );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, array( 'phase' => $phase, 'start' => '2027-02-01T20:00', 'end' => '2027-02-01T23:00', 'responsible' => $this->resp, 'description' => 'Text' ) );
		return $id;
	}

	public function test_accepting_publishes_nothing_until_the_responsible_says_so(): void {
		$id = $this->proposal();
		$this->assertSame( 0, envelat_published( $id ) );
		$other = (int) wp_insert_user( array( 'user_login' => 'o' . wp_rand(), 'user_pass' => 'x', 'role' => 'editor' ) );
		wp_set_current_user( $other );
		$this->assertFalse( envelat_can_publish( $id ) );
		wp_set_current_user( $this->resp );
		$this->assertTrue( envelat_can_publish( $id ) );
		$event = envelat_publish( $id );
		$this->assertSame( 'publish', get_post_status( $event ) );
		$this->assertSame( $event, envelat_published( $id ) );
		$this->assertSame( '2027-02-01 20:00', get_post_meta( $event, 'envelat_start', true ) );
	}

	public function test_updating_moves_the_same_event_and_proposals_cannot_be_published(): void {
		$id    = $this->proposal();
		$event = envelat_publish( $id );
		envelat_dossier_save( $id, array( 'start' => '2027-03-01T19:00', 'end' => '2027-03-01T21:00' ) );
		$this->assertSame( '2027-02-01 20:00', get_post_meta( $event, 'envelat_start', true ), 'desar no toca el web' );
		$this->assertSame( $event, envelat_publish( $id ) );
		$this->assertSame( '2027-03-01 19:00', get_post_meta( $event, 'envelat_start', true ) );
		$this->assertSame( 0, envelat_publish( $this->proposal( 'proposta' ) ) );
	}

	public function test_a_site_can_publish_to_its_own_calendar(): void {
		$id     = $this->proposal();
		$target = static fn() => 4321;
		add_filter( 'envelat_publish', $target );
		$this->assertSame( 4321, envelat_publish( $id ) );
		remove_filter( 'envelat_publish', $target );
	}

	public function test_the_programme_has_its_own_menu(): void {
		$this->assertSame( 'envelat-programme', get_post_type_object( 'envelat_dossier' )->show_in_menu );
		$this->assertSame( 'envelat-programme', get_post_type_object( 'envelat_person' )->show_in_menu );
		$this->assertSame( 'envelat-programme', get_post_type_object( 'envelat_service' )->show_in_menu );
	}

	public function test_the_list_paints_each_row_by_its_outcome(): void {
		$classes = array();
		foreach ( array( 'acceptat', 'proposta', 'ajornat', 'rebutjat', 'cancellat' ) as $phase ) {
			$classes[ $phase ] = envelat_programme_row_state( $this->proposal( $phase ) );
		}
		$this->assertSame( array( 'acceptat' => 'approved', 'proposta' => 'pending', 'ajornat' => 'pending', 'rebutjat' => 'discarded', 'cancellat' => 'discarded' ), $classes );
	}
}
