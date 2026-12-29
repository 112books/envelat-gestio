<?php
class TeamTest extends Envelat_TestCase {

	private function user( string $role, string $name, string $phone = '' ): int {
		$id = (int) wp_insert_user( array( 'user_login' => 't' . wp_rand(), 'user_pass' => 'x', 'role' => $role, 'display_name' => $name ) );
		if ( $phone ) {
			update_user_meta( $id, 'envelat_phone', $phone );
		}
		return $id;
	}

	private function dossier( array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Concert' ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat', 'no_event' => true ) );
		return $id;
	}

	private function day( int $offset ): string {
		return current_datetime()->modify( "$offset days" )->format( 'Y-m-d' );
	}

	private function op( string $type, array $data = array() ): array {
		return array( 'id' => wp_generate_uuid4(), 'type' => $type ) + $data;
	}

	public function test_without_written_days_they_come_from_the_dates_of_the_file(): void {
		$id   = $this->dossier( array( 'start' => $this->day( 1 ) . 'T21:00', 'end' => $this->day( 2 ) . 'T23:00', 'setup_start' => $this->day( 1 ) . 'T18:00' ) );
		$days = envelat_days( $id );
		$this->assertSame( array( $this->day( 1 ), $this->day( 2 ) ), array_column( $days, 'date' ) );
		$this->assertSame( array( '18:00', '21:00' ), array( $days[0]['setup_from'], $days[0]['start'] ) );
		$this->assertSame( '23:00', $days[1]['end'] );
	}

	public function test_written_days_are_cleaned_and_ordered(): void {
		$id = $this->dossier( array( 'days' => array(
			array( 'date' => $this->day( 3 ), 'start' => '21:00', 'doors' => '99:99' ),
			array( 'date' => $this->day( 2 ), 'setup_from' => '17:00', 'setup_to' => '19:00', 'doors' => '20:30', 'start' => '21:00', 'end' => '23:00' ),
			array( 'date' => '', 'start' => '10:00' ),
		) ) );
		$days = envelat_days( $id );
		$this->assertSame( array( $this->day( 2 ), $this->day( 3 ) ), array_column( $days, 'date' ) );
		$this->assertSame( '', $days[1]['doors'] );
	}

	public function test_the_team_gives_each_role_a_person_to_call_and_access(): void {
		$sound = $this->user( 'envelat_room', 'Sònia So', '600 111 222' );
		$who   = envelat_person_save( array( 'name' => 'Llums SL', 'kind' => 'supplier', 'phone' => '600 333 444' ) );
		$id    = $this->dossier( array( 'start' => $this->day( 1 ) . 'T21:00', 'proposer' => 'Comissió', 'contact' => 'Ana 600 999 888', 'team' => array(
			array( 'role' => 'sound', 'who' => "u:$sound" ),
			array( 'role' => 'lights', 'who' => "p:$who" ),
			array( 'role' => 'cleaning', 'who' => '', 'name' => 'Neus <b>', 'phone' => '600 555 666' ),
			array( 'role' => 'inventat', 'who' => "u:$sound" ),
			array( 'role' => 'access', 'who' => '', 'name' => '' ),
		) ) );
		$team = envelat_team( $id );
		$this->assertSame( array( 'organiser', 'sound', 'lights', 'cleaning' ), array_column( $team, 'role' ), 'l\'organització surt de l\'expedient' );
		$this->assertSame( 'Sònia So', $team[1]['name'] );
		$this->assertSame( '+34 600 111 222', envelat_phone_format( $team[1]['phone'] ) );
		$this->assertStringNotContainsString( '<b>', $team[3]['name'] );
		$this->assertTrue( envelat_day_can( $id, $sound ), 'qui és a l\'equip hi té accés' );
		$this->assertContains( $id, envelat_day_list( $sound ) );
	}

	public function test_extra_roles_can_be_added_in_settings(): void {
		update_option( 'envelat_settings', array( 'day_roles' => "Guarda-roba\n" ) );
		$this->assertContains( 'Guarda-roba', envelat_roles() );
		$this->assertArrayHasKey( 'closing', envelat_roles() );
	}

	public function test_steps_are_marked_by_their_responsible(): void {
		$doors  = $this->user( 'envelat_room', 'Pau Portes' );
		$helper = $this->user( 'envelat_room', 'Aina Ajuda' );
		$day    = $this->day( 0 );
		$id     = $this->dossier( array( 'days' => array( array( 'date' => $day, 'setup_from' => '00:00', 'setup_to' => '00:01', 'doors' => '23:58', 'start' => '23:59' ) ), 'team' => array( array( 'role' => 'doors', 'who' => "u:$doors" ), array( 'role' => 'sound', 'who' => "u:$helper" ) ) ) );
		wp_set_current_user( $helper );
		envelat_day_apply( $id, array( $this->op( 'step', array( 'step' => "$day-doors", 'on' => true ) ) ) );
		$this->assertSame( array(), array_keys( envelat_day_state( $id )['done'] ), 'no és el seu pas' );
		wp_set_current_user( $doors );
		envelat_day_apply( $id, array( $this->op( 'step', array( 'step' => "$day-doors", 'on' => true ) ) ) );
		$this->assertArrayHasKey( "$day-doors", envelat_day_state( $id )['done'] );
		$steps = envelat_day_steps( $id, envelat_days( $id )[0] );
		$this->assertSame( array( 'setup', 'doors', 'start' ), array_column( $steps, 'kind' ) );
		$this->assertSame( array( 'late', 'done', 'next' ), array_column( $steps, 'status' ) );
	}

	public function test_tasks_are_ticked_by_whoever_has_them_or_runs_the_event(): void {
		$chief = $this->user( 'envelat_room', 'Cap' );
		$one   = $this->user( 'envelat_room', 'Un' );
		$id    = $this->dossier( array( 'start' => $this->day( 0 ) . 'T21:00', 'responsible' => $chief, 'tasks' => array( array( 'text' => 'A', 'user' => $one ), array( 'text' => 'B', 'user' => $chief ) ) ) );
		wp_set_current_user( $one );
		envelat_day_apply( $id, array( $this->op( 'task', array( 'index' => 1, 'on' => true ) ), $this->op( 'task', array( 'index' => 0, 'on' => true ) ) ) );
		$this->assertSame( array( true, false ), array_column( envelat_dossier_get( $id, 'tasks' ), 'done' ) );
		wp_set_current_user( $chief );
		envelat_day_apply( $id, array( $this->op( 'task', array( 'index' => 1, 'on' => true ) ) ) );
		$this->assertTrue( envelat_dossier_get( $id, 'tasks' )[1]['done'] );
	}

	public function test_the_screen_has_tabs_timeline_contacts_and_emergencies_last(): void {
		$sound = $this->user( 'envelat_room', 'Sònia', '600 111 222' );
		$id    = $this->dossier( array( 'start' => $this->day( 0 ) . 'T21:00', 'team' => array( array( 'role' => 'sound', 'who' => "u:$sound" ) ) ) );
		$page  = envelat_day_render( $id );
		foreach ( array( 'data-tab="contacts"', 'envelat-timeline', 'data-step="' . $this->day( 0 ) . '-start"', 'data-public="senior"', 'https://wa.me/34600111222', 'https://t.me/+34600111222', 'envelat-incident' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
		$this->assertStringNotContainsString( 'data-count="age_', $page );
		$this->assertGreaterThan( strpos( $page, 'envelat-incident' ), strpos( $page, 'href="tel:112"' ), 'les emergències, al final' );
		update_option( 'envelat_settings', array( 'day_no_telegram' => true ) );
		$this->assertStringNotContainsString( 't.me', envelat_day_render( $id ) );
		envelat_day_apply( $id, array( $this->op( 'public', array( 'value' => 'youth' ) ), $this->op( 'note', array( 'text' => 'Una motxilla perduda' ) ), $this->op( 'public', array( 'value' => 'x' ) ) ) );
		$this->assertSame( 'youth', envelat_day_state( $id )['public'] );
		$this->assertSame( 'Una motxilla perduda', envelat_day_state( $id )['note'] );
	}

	public function test_nothing_is_next_on_a_day_still_to_come(): void {
		$date  = current_datetime()->modify( '+1 day' )->format( 'Y-m-d' );
		$steps = envelat_day_steps( 0, array( 'date' => $date, 'doors' => '18:00', 'start' => '19:00' ) );
		$this->assertSame( array( 'todo', 'todo' ), array_column( $steps, 'status' ) );
	}

	public function test_written_days_extend_the_range_of_the_file(): void {
		$id    = $this->dossier( array( 'start' => $this->day( 1 ) . 'T20:00', 'days' => array(
			array( 'date' => $this->day( 1 ), 'setup_from' => '10:00', 'start' => '20:00' ),
			array( 'date' => $this->day( 3 ), 'start' => '19:00', 'end' => '22:00' ),
		) ) );
		$this->assertSame( array( $this->day( 1 ) . ' 10:00', $this->day( 3 ) . ' 22:00' ), envelat_dossier_range( $id ) );
	}
}
