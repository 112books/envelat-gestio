<?php
class DepartmentTest extends Envelat_TestCase {

	private function user( string $name ): int {
		return (int) wp_insert_user( array( 'user_login' => 'u' . wp_rand(), 'user_pass' => 'x', 'role' => 'envelat_room', 'display_name' => $name ) );
	}

	private function dossier( array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat', 'start' => current_datetime()->format( 'Y-m-d' ) . 'T18:00', 'no_event' => true ) );
		return $id;
	}

	private function key( string $name ): string {
		return (string) array_search( $name, envelat_departments(), true );
	}

	private function op( string $type, array $data ): array {
		return array( 'id' => wp_generate_uuid4(), 'type' => $type ) + $data;
	}

	public function test_departments_are_editable_and_tasks_keep_department_and_time(): void {
		$this->assertContains( 'Communication', envelat_departments() );
		$this->assertCount( 5, envelat_departments() );
		update_option( 'envelat_settings', array( 'departments' => "Bar\n\nStage" ) );
		$this->assertSame( array( 'Bar', 'Stage' ), array_values( envelat_departments() ) );
		$id   = $this->dossier( array( 'tasks' => array( array( 'text' => 'Gel', 'dept' => $this->key( 'Bar' ), 'time' => '17:30' ), array( 'text' => 'Llum', 'dept' => 'nope', 'time' => '99:00' ) ) ) );
		$task = envelat_dossier_get( $id, 'tasks' );
		$this->assertSame( $this->key( 'Bar' ), $task[0]['dept'] );
		$this->assertSame( '17:30', $task[0]['time'] );
		$this->assertArrayNotHasKey( 'dept', $task[1] );
		$this->assertArrayNotHasKey( 'time', $task[1] );
	}

	public function test_the_head_shares_out_and_ticks_their_department_only(): void {
		$head = $this->user( 'Cap' );
		$who  = $this->user( 'Persona' );
		$com  = $this->key( 'Communication' );
		update_option( 'envelat_settings', array( 'dept_heads' => array( $com => $head ) ) );
		$id = $this->dossier( array( 'tasks' => array( array( 'text' => 'Cartell', 'dept' => $com ), array( 'text' => 'Factura', 'dept' => $this->key( 'Accounting' ) ) ) ) );
		$this->assertTrue( envelat_day_can( $id, $head ) );
		wp_set_current_user( $head );
		envelat_day_apply( $id, array( $this->op( 'task', array( 'index' => 0, 'on' => true ) ), $this->op( 'task', array( 'index' => 1, 'on' => true ) ) ) );
		$this->assertSame( array( true, false ), array_column( envelat_dossier_get( $id, 'tasks' ), 'done' ) );
		wp_set_current_user( 1 );
		envelat_tasks_update( $id, array( 0 => array( 'user' => $who, 'due' => '2027-01-05', 'time' => '10:00', 'done' => '1' ) ) );
		$task = envelat_dossier_get( $id, 'tasks' );
		$this->assertSame( array( $who, '2027-01-05', '10:00' ), array( $task[0]['user'], $task[0]['due'], $task[0]['time'] ) );
		$this->assertSame( 'Factura', $task[1]['text'], 'les altres no es toquen' );
		ob_start();
		envelat_tasks_page();
		$page = ob_get_clean();
		$this->assertStringContainsString( 'Cartell', $page );
		$this->assertStringContainsString( '1 of 2 tasks done', $page );
	}

	public function test_only_the_closing_person_confirms_the_end(): void {
		$closer = $this->user( 'Tanca' );
		$other  = $this->user( 'Altre' );
		$id     = $this->dossier( array( 'team' => array( array( 'role' => 'closing', 'who' => "u:$closer" ), array( 'role' => 'sound', 'who' => "u:$other" ) ) ) );
		wp_set_current_user( $other );
		envelat_day_apply( $id, array( $this->op( 'signoff', array( 'ok' => true ) ) ) );
		$this->assertNull( envelat_day_state( $id )['signoff'] );
		$this->assertStringNotContainsString( 'data-signoff=', envelat_day_event( $id ) );
		wp_set_current_user( $closer );
		$this->assertStringContainsString( 'data-signoff="1"', envelat_day_event( $id ) );
		envelat_day_apply( $id, array( $this->op( 'signoff', array( 'ok' => false, 'text' => '' ) ) ) );
		$this->assertNull( envelat_day_state( $id )['signoff'], 'si falta alguna cosa cal escriure què' );
		envelat_day_apply( $id, array( $this->op( 'signoff', array( 'ok' => false, 'text' => 'Falta un altaveu' ) ) ) );
		$this->assertContains( 'Closing, something missing: Falta un altaveu', envelat_dossier_missing( $id ) );
		envelat_day_apply( $id, array( $this->op( 'signoff', array( 'ok' => true ) ) ) );
		$this->assertTrue( envelat_day_state( $id )['signoff']['ok'] );
		$this->assertSame( array(), preg_grep( '/^Closing/', envelat_dossier_missing( $id ) ) );
	}

	public function test_a_past_event_without_confirmation_is_flagged(): void {
		$id = $this->dossier( array( 'start' => '2020-01-01T18:00', 'end' => '2020-01-01T20:00' ) );
		$this->assertContains( 'Closing not confirmed', envelat_dossier_missing( $id ) );
	}
}
