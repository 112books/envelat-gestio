<?php
class ChairsTest extends Envelat_TestCase {

	private function dossier( array $input ): int {
		wp_set_current_user( 1 );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat', 'no_event' => true ) );
		return $id;
	}

	public function test_chairs_make_one_task_with_who_does_it(): void {
		$id    = $this->dossier( array( 'load' => array( 'chairs' => '200', 'chairs_user' => '1' ) ) );
		$tasks = envelat_dossier_get( $id, 'tasks' );
		$this->assertCount( 1, $tasks );
		$this->assertStringContainsString( '200', $tasks[0]['text'] );
		$this->assertSame( array( 1, 'chairs' ), array( $tasks[0]['user'], $tasks[0]['auto'] ) );

		// El formulari torna la tasca i es marca feta; canviar el nombre no en crea cap altra.
		envelat_dossier_save( $id, array( 'no_event' => true, 'tasks' => array( array( 'text' => $tasks[0]['text'], 'user' => 1, 'done' => 1, 'auto' => 'chairs' ) ), 'load' => array( 'chairs' => '150', 'chairs_user' => '1' ) ) );
		$tasks = envelat_dossier_get( $id, 'tasks' );
		$this->assertCount( 1, $tasks );
		$this->assertStringContainsString( '150', $tasks[0]['text'] );
		$this->assertTrue( $tasks[0]['done'] );

		envelat_dossier_save( $id, array( 'no_event' => true, 'load' => array( 'chairs' => '0' ) ) );
		$this->assertSame( array(), envelat_dossier_get( $id, 'tasks' ) );
	}

	public function test_a_site_can_stop_events_from_being_created(): void {
		wp_set_current_user( 1 );
		add_filter( 'envelat_dossier_auto_event', '__return_false' );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Intern' ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => '2027-02-01T20:00' ) );
		remove_filter( 'envelat_dossier_auto_event', '__return_false' );
		$this->assertSame( 0, envelat_dossier_event( $id ) );
	}
}
