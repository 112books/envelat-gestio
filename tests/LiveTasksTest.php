<?php
class LiveTasksTest extends Envelat_TestCase {

	public function test_the_state_of_every_pending_event_can_be_asked_for(): void {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => '2027-03-01T18:00', 'no_event' => true, 'tasks' => array( array( 'text' => 'Cadires' ), array( 'text' => 'Cartell' ) ) ) );
		$this->assertSame( array( false, false ), envelat_tasks_state()[ $id ]['done'] );
		envelat_day_apply( $id, array( array( 'id' => wp_generate_uuid4(), 'type' => 'task', 'index' => 1, 'on' => true ) ) );
		$state = envelat_tasks_state()[ $id ];
		$this->assertSame( array( false, true ), $state['done'] );
		$this->assertSame( '1 of 2 tasks done', $state['summary'] );
		$this->assertStringContainsString( 'Closing not confirmed', $state['closing'] );
		ob_start();
		envelat_tasks_page();
		$page = ob_get_clean();
		$this->assertStringContainsString( 'data-dossier="' . $id . '"', $page );
		$this->assertStringContainsString( 'data-closing', $page );
		$this->assertSame( substr_count( $page, '<section ' ), substr_count( $page, '</section>' ) );
	}
}
