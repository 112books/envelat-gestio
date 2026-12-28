<?php
class PortalTest extends Envelat_TestCase {

	private array $mails = array();

	protected function setUp(): void {
		parent::setUp();
		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'mail' ), 10, 2 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'mail' ) );
	}

	public function mail( $pre, $atts ) {
		$this->mails[] = $atts;
		return true;
	}

	/** @return array{0:int,1:string,2:int} persona, testimoni, activitat. */
	private function setup_person( string $email = 'anna@example.org', string $terms = 'Condicions del taller' ): array {
		$p  = envelat_person_save( array( 'name' => 'Anna Prova', 'email' => $email, 'phone' => '600111222' ) );
		$ev = $this->event( array( 'envelat_people' => array( $p ), 'envelat_start' => '2027-01-09 19:00' ), array( 'post_title' => 'Taller' ) );
		update_post_meta( $ev, 'envelat_terms', $terms );
		wp_set_current_user( 0 );
		return array( $p, envelat_token_create( $p ), $ev );
	}

	private function post( int $p, array $data ): array {
		return $data + array( 'envelat_nonce' => wp_create_nonce( "envelat_portal_$p" ), 'texts' => envelat_portal_texts_hash( $p ) );
	}

	private function code(): string {
		preg_match( '/\b\d{6}\b/', end( $this->mails )['message'], $m );
		return $m[0];
	}

	private function login( int $p, string $token ): string {
		envelat_portal_handle( $token, $this->post( $p, array( 'do' => 'send' ) ) );
		return envelat_portal_handle( $token, $this->post( $p, array( 'do' => 'code', 'code' => $this->code() ) ) )['session'];
	}

	private function save( int $p, string $token, string $session, array $data = array() ): array {
		return envelat_portal_handle( $token, $this->post( $p, $data + array( 'do' => 'save', 'name' => 'Anna Prova', 'email' => 'anna@example.org', 'phone' => '600111222', 'telegram' => '' ) ), $session );
	}

	public function test_without_session_no_personal_data_is_shown(): void {
		list( $p, $token ) = $this->setup_person();
		$html = envelat_portal_render( $token, '' );
		foreach ( array( 'Anna Prova', '600111222', 'anna@example.org', 'Taller' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $html );
		}
		$this->assertStringContainsString( 'a•••@example.org', $html );
		$this->assertStringContainsString( 'value="send"', $html );
	}

	public function test_bad_link_is_generic_and_does_nothing(): void {
		$html = envelat_portal_render( str_repeat( 'a', 64 ), '' );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertFalse( envelat_portal_handle( str_repeat( 'a', 64 ), array( 'do' => 'send' ) )['ok'] );
		$this->assertSame( array(), $this->mails );
	}

	public function test_page_has_the_sections_in_order_with_boxes_unticked(): void {
		list( $p, $token ) = $this->setup_person();
		$html = envelat_portal_render( $token, $this->login( $p, $token ) );
		$last = 0;
		foreach ( array( '1. Your details', '2. Your projects', '3. What we do with your data', '4. Conditions', '5. Later (optional)', '6. Your rights' ) as $title ) {
			$at = strpos( $html, $title );
			$this->assertGreaterThan( $last, $at, $title );
			$last = $at;
		}
		$this->assertStringContainsString( 'Condicions del taller', $html );
		$this->assertStringContainsString( 'name="contact"', $html );
		$this->assertStringNotContainsString( 'checked', $html );
	}

	public function test_conditions_are_required_then_a_verified_record_and_a_copy(): void {
		list( $p, $token, $ev ) = $this->setup_person();
		$session = $this->login( $p, $token );
		$this->assertFalse( $this->save( $p, $token, $session )['ok'] );
		$this->assertSame( array(), envelat_records( $p ) );
		$this->assertTrue( $this->save( $p, $token, $session, array( 'terms' => array( (string) $ev ) ) )['ok'] );
		$record = envelat_records( $p )[0];
		$this->assertTrue( $record['verified'] );
		$this->assertFalse( $record['contact'] );
		$this->assertSame( 'validated', envelat_status( $p ) );
		$this->assertSame( 'anna@example.org', end( $this->mails )['to'] );
		$this->assertStringContainsString( 'Condicions del taller', end( $this->mails )['message'] );
	}

	public function test_without_email_it_can_accept_but_unverified(): void {
		list( $p, $token ) = $this->setup_person( '', '' );
		$this->assertStringContainsString( 'Your details', envelat_portal_render( $token, '' ) );
		$this->assertTrue( $this->save( $p, $token, '', array( 'email' => '', 'contact' => '1' ) )['ok'] );
		$this->assertFalse( envelat_records( $p )[0]['verified'] );
		$this->assertTrue( envelat_records( $p )[0]['contact'] );
	}

	public function test_new_email_applies_only_after_its_code_and_old_is_told(): void {
		list( $p, $token ) = $this->setup_person( 'anna@example.org', '' );
		$session = $this->login( $p, $token );
		$this->save( $p, $token, $session, array( 'email' => 'nova@example.org' ) );
		$this->assertSame( 'anna@example.org', envelat_person( $p )['email'] );
		$code_mail = array_values( array_filter( $this->mails, static fn( $m ) => 'nova@example.org' === $m['to'] ) );
		preg_match( '/\b\d{6}\b/', $code_mail[0]['message'], $m );
		$this->assertTrue( envelat_portal_handle( $token, $this->post( $p, array( 'do' => 'confirm_email', 'code' => $m[0] ) ), $session )['ok'] );
		$this->assertSame( 'nova@example.org', envelat_person( $p )['email'] );
		$this->assertSame( 'anna@example.org', end( $this->mails )['to'] );
	}

	public function test_post_without_nonce_session_or_of_another_person_does_nothing(): void {
		list( $p, $token ) = $this->setup_person( 'anna@example.org', '' );
		$session = $this->login( $p, $token );
		$data    = array( 'do' => 'save', 'name' => 'Canviada', 'email' => 'anna@example.org' );
		$this->assertFalse( envelat_portal_handle( $token, $data, $session )['ok'] );
		$this->assertFalse( envelat_portal_handle( $token, $this->post( $p, $data ), '' )['ok'] );
		$other = envelat_session_value( $p + 1 );
		$this->assertFalse( envelat_portal_handle( $token, $this->post( $p, $data ), $other )['ok'] );
		$this->assertSame( 'Anna Prova', envelat_person( $p )['name'] );
	}

	public function test_rights_withdraw_request_deletion_and_download(): void {
		list( $p, $token ) = $this->setup_person( 'anna@example.org', '' );
		$session = $this->login( $p, $token );
		$this->assertTrue( envelat_portal_handle( $token, $this->post( $p, array( 'do' => 'withdraw' ) ), $session )['ok'] );
		$this->assertSame( 'withdrawn', envelat_status( $p ) );
		envelat_portal_handle( $token, $this->post( $p, array( 'do' => 'erase_request' ) ), $session );
		$this->assertNotEmpty( get_post_meta( $p, 'envelat_erase_requested', true ) );
		$out = envelat_portal_handle( $token, $this->post( $p, array( 'do' => 'download' ) ), $session );
		$this->assertSame( 'Anna Prova', $out['download']['person']['name'] );
	}

	public function test_no_more_than_ten_codes_a_day(): void {
		list( $p ) = $this->setup_person();
		for ( $i = 0; $i < 10; $i++ ) {
			delete_post_meta( $p, 'envelat_code_sent' );
			$this->assertTrue( envelat_code_send( $p ), "codi $i" );
		}
		delete_post_meta( $p, 'envelat_code_sent' );
		$this->assertFalse( envelat_code_send( $p ) );
	}

	public function test_public_status_label_and_calendar_button(): void {
		$future = current_datetime()->modify( '+10 days' )->format( 'Y-m-d' ) . ' 19:00';
		$id     = $this->event( array( 'envelat_start' => $future, 'envelat_end' => $future, 'envelat_until' => $future ) );
		$this->assertStringContainsString( "event=$id", envelat_single_data( $id ) );
		$this->assertStringNotContainsString( 'envelat-status', envelat_single_data( $id ) );
		update_post_meta( $id, 'envelat_status', 'cancelled' );
		$this->assertStringContainsString( 'envelat-status-cancelled">Cancelled', envelat_single_data( $id ) );
		$this->assertStringNotContainsString( "event=$id", envelat_single_data( $id ) );
		$this->assertStringContainsString( 'envelat-status-cancelled">Cancelled', do_shortcode( '[envelat_list]' ) );
	}
}
