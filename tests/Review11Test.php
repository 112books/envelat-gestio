<?php
/** Casos trobats a la revisió de la 1.1. */
class Review11Test extends Envelat_TestCase {

	private array $mails = array();
	private bool $fail = false;

	protected function setUp(): void {
		parent::setUp();
		$this->mails = array();
		$this->fail  = false;
		delete_option( 'envelat_default_texts' );
		update_option( 'envelat_settings', array( 'org_name' => 'Ateneu', 'contact_email' => 'info@example.org', 'contact_phone' => '930000000' ) );
		add_filter( 'pre_wp_mail', array( $this, 'mail' ), 10, 2 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'mail' ) );
	}

	public function mail( $pre, $atts ) {
		$this->mails[] = $atts;
		return ! $this->fail;
	}

	private function person( string $email = 'anna@example.org', string $kind = 'supplier' ): int {
		return envelat_person_save( array( 'name' => 'Anna', 'email' => $email, 'kind' => $kind ) );
	}

	private function linked( int $person, string $until, string $terms = '' ): int {
		$id = $this->event( array( 'envelat_people' => array( $person ), 'envelat_start' => $until, 'envelat_end' => $until, 'envelat_until' => $until ) );
		if ( $terms ) {
			update_post_meta( $id, 'envelat_terms', $terms );
		}
		return $id;
	}

	private function form( int $p, array $data ): array {
		return $data + array( 'envelat_nonce' => wp_create_nonce( "envelat_portal_$p" ), 'texts' => envelat_portal_texts_hash( $p ), 'name' => 'Anna', 'email' => envelat_person( $p )['email'] );
	}

	public function test_purge_spares_new_contacts_old_events_undated_events_and_team(): void {
		$new = $this->person();
		$this->linked( $new, '2024-01-01 10:00' );
		$draft = $this->person( 'b@example.org' );
		$this->linked( $draft, '2020-01-01 10:00' );
		$this->event( array( 'envelat_people' => array( $draft ) ) );
		$team = $this->person( 'c@example.org', 'team' );
		$this->assertSame( 0, envelat_purge( current_datetime()->modify( '+1 day' ) )['people'] );
		$this->assertSame( 1, envelat_purge( current_datetime()->modify( '+14 months' ) )['people'] );
		$this->assertNotNull( get_post( $draft ) );
		$this->assertNotNull( get_post( $team ) );
		$this->assertNull( get_post( $new ) );
	}

	public function test_latest_record_of_an_existing_person_is_never_purged(): void {
		$p = $this->person();
		envelat_record_add( $p, array(), true );
		envelat_record_add( $p, array( 'contact' => true ), true );
		$later = current_datetime()->modify( '+4 years' );
		$this->assertSame( 1, envelat_purge( $later )['records'] );
		$this->assertSame( 0, envelat_purge( $later )['people'] );
		$this->assertTrue( envelat_records( $p )[0]['contact'] );
	}

	public function test_without_email_the_link_cannot_set_one_or_download(): void {
		$p     = $this->person( '' );
		$token = envelat_token_create( $p );
		wp_set_current_user( 0 );
		$r = envelat_portal_handle( $token, $this->form( $p, array( 'do' => 'save', 'email' => 'intrus@example.org' ) ) );
		$this->assertTrue( $r['ok'] );
		$this->assertArrayNotHasKey( 'confirm', $r );
		$this->assertSame( '', envelat_person( $p )['email'] );
		$this->assertSame( 'intrus@example.org', get_post_meta( $p, 'envelat_email_proposed', true ) );
		$this->assertSame( array(), $this->mails );
		$this->assertFalse( envelat_portal_handle( $token, $this->form( $p, array( 'do' => 'download' ) ) )['ok'] );
	}

	public function test_changing_the_email_in_admin_kills_the_link(): void {
		$p     = $this->person();
		$token = envelat_token_create( $p );
		envelat_person_save( array( 'name' => 'Anna', 'email' => 'anna@example.org' ), $p );
		$this->assertSame( $p, envelat_token_person( $token ) );
		envelat_person_save( array( 'name' => 'Anna', 'email' => '' ), $p );
		$this->assertSame( 0, envelat_token_person( $token ) );
	}

	public function test_code_attempts_are_claimed_in_the_database(): void {
		global $wpdb;
		$p = $this->person();
		envelat_code_send( $p );
		preg_match( '/\b\d{6}\b/', end( $this->mails )['message'], $m );
		get_post_meta( $p, 'envelat_code_tries', true );
		// Altres peticions paral·leles ja han gastat els intents, sense que aquesta ho sàpiga.
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => 5 ), array( 'post_id' => $p, 'meta_key' => 'envelat_code_tries' ) );
		$this->assertFalse( envelat_code_check( $p, $m[0] ) );
	}

	public function test_text_changed_while_the_page_was_open_is_not_recorded(): void {
		$p  = $this->person( '' );
		$ev = $this->linked( $p, '2030-01-01 10:00', 'Versió 1' );
		$t  = envelat_token_create( $p );
		wp_set_current_user( 0 );
		$form = $this->form( $p, array( 'do' => 'save', 'terms' => array( $ev ) ) );
		update_post_meta( $ev, 'envelat_terms', 'Versió 2' );
		$this->assertFalse( envelat_portal_handle( $t, $form )['ok'] );
		$this->assertSame( array(), envelat_records( $p ) );
	}

	public function test_only_pending_future_conditions_are_asked_and_earlier_ones_kept(): void {
		$p    = $this->person( '' );
		$past = $this->linked( $p, '2020-01-01 10:00', 'Vell' );
		$a    = $this->linked( $p, '2030-01-01 10:00', 'A' );
		$t    = envelat_token_create( $p );
		wp_set_current_user( 0 );
		$this->assertStringNotContainsString( 'Vell', envelat_portal_render( $t, '' ) );
		$this->assertTrue( envelat_portal_handle( $t, $this->form( $p, array( 'do' => 'save', 'terms' => array( $a ), 'contact' => '1' ) ) )['ok'] );
		$html = envelat_portal_render( $t, '' );
		$this->assertStringNotContainsString( 'name="terms[]"', $html );
		$this->assertStringContainsString( 'name="contact" value="1" checked', $html );
		$this->assertTrue( envelat_portal_handle( $t, $this->form( $p, array( 'do' => 'save', 'contact' => '1' ) ) )['ok'] );
		$records = envelat_records( $p );
		$this->assertSame( 'A', end( $records )['terms'][ $a ] );
		$this->assertSame( 'validated', envelat_status( $p ) );
	}

	public function test_default_text_does_not_depend_on_who_looks(): void {
		$first = envelat_texts()['hash'];
		$other = static fn( $t, $text, $domain ) => 'envelat' === $domain ? "X $text" : $t;
		add_filter( 'gettext', $other, 10, 3 );
		$this->assertSame( $first, envelat_texts()['hash'] );
		remove_filter( 'gettext', $other, 10 );
	}

	public function test_kept_records_are_exported_and_cannot_be_deleted_by_editors(): void {
		$p  = $this->person();
		$id = envelat_record_add( $p, array(), true );
		envelat_delete_person( $p );
		$this->assertStringContainsString( 'Anna', wp_json_encode( envelat_privacy_export( 'anna@example.org' )['data'] ) );
		$this->assertTrue( envelat_privacy_erase( 'anna@example.org' )['items_retained'] );
		$editor = wp_insert_user( array( 'user_login' => 'ed' . wp_rand(), 'user_pass' => 'x', 'role' => 'editor' ) );
		wp_set_current_user( $editor );
		$this->assertFalse( current_user_can( 'delete_post', $id ) );
		wp_set_current_user( 1 );
		$this->assertFalse( current_user_can( 'delete_post', $id ) );
	}

	public function test_smaller_cases(): void {
		$p  = $this->person();
		$ev = $this->linked( $p, '2030-01-01 10:00' );
		$this->assertSame( array(), envelat_event_people( envelat_duplicate( $ev ) ) );
		$this->assertStringContainsString( 'BEGIN:VEVENT', envelat_ical( array( 'event' => $ev ) ) );
		$token      = envelat_token_create( $p );
		$this->fail = true;
		$this->assertFalse( envelat_send_link( $p ) );
		$this->assertSame( $p, envelat_token_person( $token ) );
		$this->fail = false;
		wp_set_current_user( 0 );
		envelat_code_send( $p );
		$session = envelat_session_value( $p );
		$this->assertFalse( envelat_portal_handle( $token, $this->form( $p, array( 'do' => 'save', 'email' => array( 'x' ) ) ), $session )['ok'] );
		envelat_portal_handle( $token, $this->form( $p, array( 'do' => 'erase_request' ) ), $session );
		$count = count( $this->mails );
		envelat_portal_handle( $token, $this->form( $p, array( 'do' => 'erase_request' ) ), $session );
		$this->assertCount( $count, $this->mails );
	}

	public function test_space_address_uses_the_saved_language(): void {
		update_option( 'envelat_slugs', array( 'events' => 'events', 'type' => 'tipus', 'space' => 'espai' ) );
		envelat_register_data();
		$this->assertSame( 'espai', get_taxonomy( 'envelat_space' )->rewrite['slug'] );
		delete_option( 'envelat_slugs' );
		envelat_register_data();
	}
}
