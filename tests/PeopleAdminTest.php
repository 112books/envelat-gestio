<?php
class PeopleAdminTest extends Envelat_TestCase {

	private array $mails = array();

	protected function setUp(): void {
		parent::setUp();
		$this->mails = array();
		update_option( 'envelat_settings', array( 'org_name' => 'Ateneu', 'contact_email' => 'info@example.org', 'contact_phone' => '930000000' ) );
		add_filter( 'pre_wp_mail', array( $this, 'mail' ), 10, 2 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'mail' ) );
		$_GET = array();
	}

	public function mail( $pre, $atts ) {
		$this->mails[] = $atts;
		return true;
	}

	private function person(): int {
		return envelat_person_save( array( 'name' => 'Anna', 'email' => 'anna@example.org', 'phone' => '600' ) );
	}

	public function test_sending_creates_a_new_link_and_voids_the_old_one(): void {
		$p   = $this->person();
		$old = envelat_token_create( $p );
		$this->assertTrue( envelat_send_link( $p ) );
		$this->assertSame( 0, envelat_token_person( $old ) );
		preg_match( '/envelat_access=([0-9a-f]{64})/', $this->mails[0]['message'], $m );
		$this->assertSame( $p, envelat_token_person( $m[1] ) );
		$this->assertFalse( envelat_send_link( envelat_person_save( array( 'name' => 'Sense correu' ) ) ) );
	}

	public function test_export_has_data_events_and_records_without_secrets(): void {
		$p  = $this->person();
		$ev = $this->event( array( 'envelat_people' => array( $p ) ), array( 'post_title' => 'Taller' ) );
		envelat_token_create( $p );
		envelat_record_add( $p, array(), true );
		$data = envelat_export_person( $p );
		$this->assertSame( 'anna@example.org', $data['person']['email'] );
		$this->assertSame( array( 'Taller' ), $data['events'] );
		$this->assertCount( 1, $data['records'] );
		$this->assertStringNotContainsString( 'token', wp_json_encode( $data ) );
	}

	public function test_erasing_removes_the_person_everywhere_and_keeps_records(): void {
		$p  = $this->person();
		$ev = $this->event( array( 'envelat_people' => array( $p ) ) );
		envelat_record_add( $p, array(), true );
		$this->assertTrue( envelat_erase_person( $p ) );
		$this->assertNull( get_post( $p ) );
		$this->assertSame( array(), envelat_event_people( $ev ) );
		$this->assertCount( 1, envelat_records( $p ) );
	}

	public function test_admin_action_needs_capability_and_nonce(): void {
		$p = $this->person();
		$this->assertFalse( envelat_person_action_allowed( $p, 'bad' ) );
		$nonce = wp_create_nonce( "envelat_person_$p" );
		$this->assertTrue( envelat_person_action_allowed( $p, $nonce ) );
		$user = wp_insert_user( array( 'user_login' => 'au' . wp_rand(), 'user_pass' => 'x', 'role' => 'author' ) );
		wp_set_current_user( $user );
		$this->assertFalse( envelat_person_action_allowed( $p, wp_create_nonce( "envelat_person_$p" ) ) );
		$this->assertFalse( envelat_erase_person( $p ) );
	}

	public function test_status_column(): void {
		$p = $this->person();
		ob_start();
		envelat_person_column( 'envelat_status', $p );
		$this->assertStringContainsString( 'Not accepted yet', ob_get_clean() );
		update_post_meta( $p, 'envelat_erase_requested', time() );
		ob_start();
		envelat_person_column( 'envelat_status', $p );
		$this->assertStringContainsString( 'Deletion requested', ob_get_clean() );
	}
}
