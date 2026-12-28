<?php
class ContactRequiredTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', '__return_true' );
	}

	public function test_links_need_the_organisation_name_email_and_phone(): void {
		$p    = envelat_person_save( array( 'name' => 'Anna', 'email' => 'anna@example.org' ) );
		$full = array( 'org_name' => 'Ateneu', 'contact_email' => 'info@example.org', 'contact_phone' => '930000000' );
		foreach ( array_keys( $full ) as $missing ) {
			update_option( 'envelat_settings', array_diff_key( $full, array( $missing => 1 ) ) );
			$this->assertFalse( envelat_contact_ready(), $missing );
			$this->assertFalse( envelat_send_link( $p ), $missing );
		}
		$this->assertSame( '', get_post_meta( $p, 'envelat_token_hash', true ), 'no es crea cap enllaç' );
		update_option( 'envelat_settings', $full );
		$this->assertTrue( envelat_send_link( $p ) );
	}
}
