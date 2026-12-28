<?php
class AccessTest extends Envelat_TestCase {

	private array $mails = array();
	private bool $fail = false;

	protected function setUp(): void {
		parent::setUp();
		$this->mails = array();
		$this->fail  = false;
		add_filter( 'pre_wp_mail', array( $this, 'mail' ), 10, 2 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'mail' ) );
	}

	public function mail( $pre, $atts ) {
		$this->mails[] = $atts;
		return ! $this->fail;
	}

	private function person( string $email = 'anna@example.org' ): int {
		return envelat_person_save( array( 'name' => 'Anna', 'email' => $email ) );
	}

	private function code(): string {
		preg_match( '/\b\d{6}\b/', end( $this->mails )['message'], $m );
		return $m[0];
	}

	public function test_token_opens_only_its_person_and_is_not_stored_in_clear(): void {
		global $wpdb;
		$a     = $this->person();
		$token = envelat_token_create( $a );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $token );
		$this->assertSame( $a, envelat_token_person( $token ) );
		$this->assertSame( 0, envelat_token_person( str_repeat( '0', 64 ) ) );
		$this->assertSame( 0, envelat_token_person( '' ) );
		$this->assertSame( '0', $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", '%' . $token . '%' ) ) );
	}

	public function test_expired_revoked_and_replaced_tokens_do_not_work(): void {
		$a   = $this->person();
		$old = envelat_token_create( $a );
		$new = envelat_token_create( $a );
		$this->assertSame( 0, envelat_token_person( $old ) );
		update_post_meta( $a, 'envelat_token_expires', time() - 1 );
		$this->assertSame( 0, envelat_token_person( $new ) );
		$third = envelat_token_create( $a );
		envelat_token_revoke( $a );
		$this->assertSame( 0, envelat_token_person( $third ) );
	}

	public function test_code_works_once(): void {
		$a = $this->person();
		$this->assertTrue( envelat_code_send( $a ) );
		$code = $this->code();
		$this->assertSame( 'anna@example.org', $this->mails[0]['to'] );
		$this->assertFalse( envelat_code_check( $a, '000000' === $code ? '111111' : '000000' ) );
		$this->assertTrue( envelat_code_check( $a, $code ) );
		$this->assertFalse( envelat_code_check( $a, $code ) );
	}

	public function test_code_expires_and_locks_after_five_tries(): void {
		$a = $this->person();
		envelat_code_send( $a );
		update_post_meta( $a, 'envelat_code_expires', time() - 1 );
		$this->assertFalse( envelat_code_check( $a, $this->code() ) );
		delete_post_meta( $a, 'envelat_code_sent' );
		envelat_code_send( $a );
		$code = $this->code();
		for ( $i = 0; $i < 5; $i++ ) {
			envelat_code_check( $a, 'x' );
		}
		$this->assertFalse( envelat_code_check( $a, $code ) );
	}

	public function test_only_one_code_per_minute_and_failures_are_reported(): void {
		$a = $this->person();
		envelat_code_send( $a );
		$this->assertFalse( envelat_code_send( $a ) );
		delete_post_meta( $a, 'envelat_code_sent' );
		$this->fail = true;
		$this->assertFalse( envelat_code_send( $a ) );
		$this->assertFalse( envelat_code_send( $this->person( '' ) ) );
	}

	public function test_session_is_signed_and_dies_with_the_link(): void {
		$a = $this->person();
		envelat_token_create( $a );
		$value = envelat_session_value( $a );
		$this->assertSame( $a, envelat_session_person( $value ) );
		$this->assertSame( 0, envelat_session_person( $value . 'x' ) );
		$this->assertSame( 0, envelat_session_person( ( $a + 1 ) . substr( $value, strpos( $value, '|' ) ) ) );
		$this->assertSame( 0, envelat_session_person( '' ) );
		envelat_token_revoke( $a );
		$this->assertSame( 0, envelat_session_person( $value ) );
	}
}
