<?php
class PeopleTest extends Envelat_TestCase {

	private function input(): array {
		return array( 'name' => 'Anna <b>Prova</b>', 'email' => 'anna@example.org', 'phone' => '600 000 000', 'telegram' => '@anna', 'kind' => 'supplier' );
	}

	public function test_person_is_not_public(): void {
		$type = get_post_type_object( 'envelat_person' );
		$this->assertFalse( $type->public );
		$this->assertFalse( $type->show_in_rest );
		$this->assertFalse( $type->can_export );
		$this->assertTrue( $type->exclude_from_search );
		$this->assertFalse( $type->publicly_queryable );
		envelat_person_save( $this->input() );
		wp_set_current_user( 0 );
		$this->assertSame( array(), get_posts( array( 's' => 'Anna', 'post_type' => 'any' ) ) );
	}

	public function test_saves_sanitised_fields(): void {
		$id = envelat_person_save( $this->input() );
		$this->assertSame( array( 'name' => 'Anna Prova', 'email' => 'anna@example.org', 'phone' => '+34 600 000 000', 'telegram' => '@anna', 'kind' => 'supplier', 'speciality' => '', 'web' => '' ), envelat_person( $id ) );
		envelat_person_save( array( 'name' => 'Anna Nova', 'kind' => 'bogus' ) + $this->input(), $id );
		$this->assertSame( 'Anna Nova', envelat_person( $id )['name'] );
		$this->assertSame( 'partner', envelat_person( $id )['kind'] );
	}

	public function test_invalid_email_is_emptied(): void {
		$id = envelat_person_save( array( 'email' => 'no-és-correu' ) + $this->input() );
		$this->assertSame( '', envelat_person( $id )['email'] );
	}

	public function test_not_a_person_and_nameless_give_nothing(): void {
		$this->assertSame( array(), envelat_person( $this->event() ) );
		$this->assertSame( 0, envelat_person_save( array( 'name' => ' ' ) ) );
		$this->assertSame( 0, envelat_person_save( $this->input(), $this->event() ) );
	}

	public function test_user_without_capability_saves_nothing(): void {
		$author = wp_insert_user( array( 'user_login' => 'au' . wp_rand(), 'user_pass' => 'x', 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->assertSame( 0, envelat_person_save( $this->input() ) );
		$this->assertFalse( current_user_can( get_post_type_object( 'envelat_person' )->cap->edit_posts ) );
	}

	public function test_people_of_an_event(): void {
		$person = envelat_person_save( $this->input() );
		$event  = $this->event();
		$this->event();
		$_POST = array( 'envelat_people_nonce' => wp_create_nonce( 'envelat_people' ), 'envelat_people' => array( (string) $person, '999999' ) );
		envelat_save_event_people( $event );
		$this->assertSame( array( $person ), envelat_event_people( $event ) );
		$this->assertSame( array( $event ), envelat_person_events( $person ) );
		$_POST = array( 'envelat_people' => array() );
		envelat_save_event_people( $event );
		$this->assertSame( array( $person ), envelat_event_people( $event ), 'sense nonce no canvia' );
		$_POST = array();
	}
}
