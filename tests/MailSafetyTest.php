<?php
class MailSafetyTest extends Envelat_TestCase {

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
		$this->mails[ count( $this->mails ) - 1 ]['from_name'] = apply_filters( 'wp_mail_from_name', 'WordPress' );
		return true;
	}

	public function test_addresses_with_shell_characters_never_reach_the_mailer(): void {
		foreach ( array( 'a`id`@example.org', 'a$(id)@example.org', "o'neil@example.org", 'a|b@example.org', 'a{x}@example.org' ) as $bad ) {
			$this->assertFalse( envelat_mail( $bad, 's', 't', '<p>x</p>', 'x' ), $bad );
		}
		$this->assertSame( array(), $this->mails );
		$this->assertTrue( envelat_mail( 'anna.puig+proves@sub.example.org', 's', 't', '<p>x</p>', 'x' ) );
	}

	public function test_sender_name_is_stripped_of_shell_characters(): void {
		update_option( 'envelat_settings', array( 'org_name' => 'Nau `id` $(x) "Bostik" (proves); a|b & <c>\\' ) );
		envelat_mail( 'a@example.org', 's', 't', '<p>x</p>', 'x' );
		$this->assertSame( 'Nau id x Bostik proves ab c', $this->mails[0]['from_name'] );
	}
}
