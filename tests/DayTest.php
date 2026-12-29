<?php
class DayTest extends Envelat_TestCase {

	private function user( string $role ): int {
		return (int) wp_insert_user( array( 'user_login' => 'u' . wp_rand(), 'user_pass' => 'x', 'role' => $role, 'display_name' => "Nom $role" ) );
	}

	private function dossier( array $input, string $title = 'Fira' ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat', 'start' => current_datetime()->format( 'Y-m-d' ) . 'T18:00', 'no_event' => true ) );
		return $id;
	}

	private function op( string $type, array $data = array() ): array {
		return array( 'id' => wp_generate_uuid4(), 'type' => $type ) + $data;
	}

	public function test_a_room_manager_only_sees_what_concerns_them(): void {
		$manager = $this->user( 'envelat_room' );
		$mine    = $this->dossier( array( 'responsible' => $manager ), 'Meu' );
		$task    = $this->dossier( array( 'tasks' => array( array( 'text' => 'Cadires', 'user' => $manager ) ) ), 'Tasca' );
		$other   = $this->dossier( array(), 'Altre' );
		$idea    = $this->dossier( array( 'responsible' => $manager, 'phase' => 'proposta' ), 'Idea' );
		$this->assertTrue( envelat_day_can( $mine, $manager ) );
		$this->assertTrue( envelat_day_can( $task, $manager ) );
		$this->assertFalse( envelat_day_can( $other, $manager ) );
		$this->assertFalse( envelat_day_can( $idea, $manager ), 'encara no acceptat' );
		$this->assertTrue( envelat_day_can( $other, 1 ) );
		$this->assertFalse( envelat_day_can( $mine, $this->user( 'subscriber' ) ) );
		$this->assertEqualsCanonicalizing( array( $mine, $task ), envelat_day_list( $manager ) );
		$this->assertFalse( user_can( $manager, 'edit_posts' ) );
		$this->assertArrayHasKey( $manager, envelat_dossier_users() );
	}

	public function test_counts_add_up_and_a_resent_tap_counts_once(): void {
		$id  = $this->dossier( array() );
		$tap = $this->op( 'count', array( 'what' => 'attendees', 'delta' => 5 ) );
		envelat_day_apply( $id, array( $tap, $tap, $this->op( 'count', array( 'what' => 'attendees', 'delta' => -1 ) ), $this->op( 'count', array( 'what' => 'tickets', 'delta' => 1 ) ) ) );
		envelat_day_apply( $id, array( $tap, $this->op( 'count', array( 'what' => 'inventat', 'delta' => 3 ) ) ) );
		$state = envelat_day_state( $id );
		$this->assertSame( 4, $state['count']['attendees'] );
		$this->assertSame( 1, $state['count']['tickets'] );
		$this->assertArrayNotHasKey( 'inventat', $state['count'] );
		envelat_day_apply( $id, array( $this->op( 'count', array( 'what' => 'guests', 'delta' => -3 ) ) ) );
		$this->assertSame( 0, envelat_day_state( $id )['count']['guests'] );
	}

	public function test_incidents_checklist_and_tasks(): void {
		$id = $this->dossier( array( 'tasks' => array( array( 'text' => 'Obrir' ) ) ) );
		envelat_day_apply( $id, array(
			$this->op( 'incident', array( 'kind' => 'Llum', 'text' => '<b>Salta</b> el diferencial', 'fix' => 'Rearmat', 'time' => '19:05' ) ),
			$this->op( 'incident', array( 'kind' => 'Llum', 'text' => '' ) ),
			$this->op( 'check', array( 'item' => 'Portes', 'on' => true ) ),
			$this->op( 'check', array( 'item' => 'Portes', 'on' => false ) ),
			$this->op( 'check', array( 'item' => 'Alarma', 'on' => true ) ),
			$this->op( 'task', array( 'index' => 0, 'on' => true ) ),
		) );
		$state = envelat_day_state( $id );
		$this->assertCount( 1, $state['incidents'] );
		$this->assertSame( 'Salta el diferencial', $state['incidents'][0]['text'] );
		$this->assertSame( array( 'Alarma' ), $state['checked'] );
		$this->assertTrue( envelat_dossier_get( $id, 'tasks' )[0]['done'] );
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( array(), envelat_day_apply( $id, array( $this->op( 'count', array( 'what' => 'attendees', 'delta' => 1 ) ) ) ) );
		$this->assertSame( 0, envelat_day_state( $id )['count']['attendees'] );
	}

	public function test_phones_and_the_screen(): void {
		$this->assertSame( array( array( 'Manyà', '600 11 22 33' ), array( 'Taxi', '+34 933 000 000' ) ), envelat_phone_lines( "Manyà | 600 11 22 33\nsense número\n\nTaxi|+34 933 000 000" ) );
		$links = envelat_contact_links( 'Ana 600 112 233, ana@example.org <script>' );
		$this->assertStringContainsString( 'href="tel:+34600112233"', $links );
		$this->assertStringContainsString( 'href="mailto:ana@example.org"', $links );
		$this->assertStringNotContainsString( '<script', $links );
		$manager = $this->user( 'envelat_room' );
		update_user_meta( $manager, 'envelat_phone', '611 222 333' );
		$id = $this->dossier( array( 'responsible' => $manager, 'contact' => 'Ana 600112233', 'tasks' => array( array( 'text' => 'Obrir', 'user' => $manager ) ) ), 'Concert <i>' );
		wp_set_current_user( $manager );
		$page = envelat_day_render( $id );
		foreach ( array( 'href="tel:112"', 'href="tel:+34611222333"', 'https://wa.me/34611222333', 'data-count="attendees"', 'data-check=', 'data-task="0"', 'envelat-incident' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
		$this->assertStringNotContainsString( 'Concert <i>', $page );
		$this->assertStringContainsString( 'Concert', envelat_day_render( 0 ) );
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertStringNotContainsString( 'Concert', envelat_day_render( $id ) );
	}

	public function test_the_dashboard_has_the_management_options(): void {
		$this->dossier( array() );
		$all = envelat_gestio_dashboard( array() );
		$this->assertStringContainsString( '1 file has', $all['gestio']['note'] );
		$this->assertCount( 5, $all['gestio']['links'] );
		wp_set_current_user( $this->user( 'envelat_room' ) );
		$this->assertCount( 1, envelat_gestio_dashboard( array() )['gestio']['links'] );
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( array(), envelat_gestio_dashboard( array() ) );
	}
}
