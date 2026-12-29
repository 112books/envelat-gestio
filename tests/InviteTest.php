<?php
class InviteTest extends Envelat_TestCase {

	private array $mails = array();

	protected function setUp(): void {
		parent::setUp();
		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
		update_option( 'envelat_settings', array( 'org_name' => 'Entitat', 'contact_email' => 'hola@example.org' ) );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ) );
	}

	public function catch_mail( $done, $args ) {
		$this->mails[] = $args;
		return true;
	}

	private function user( string $role ): int {
		$login = 'u' . wp_rand();
		return (int) wp_insert_user( array( 'user_login' => $login, 'user_pass' => 'x', 'role' => $role, 'user_email' => "$login@example.org", 'display_name' => "Nom $role" ) );
	}

	public function test_the_qr_is_a_square_image_with_the_finder_pattern(): void {
		$matrix = envelat_qr_matrix( 'https://example.org/?envelat_day=1' );
		$this->assertSame( count( $matrix ), count( $matrix[0] ) );
		$this->assertGreaterThanOrEqual( 21, count( $matrix ) );
		$this->assertSame( array( true, true, true, true, true, true, true, false ), array_slice( $matrix[0], 0, 8 ) );
		$png  = envelat_qr_png( 'https://example.org/?envelat_day=1' );
		$size = getimagesizefromstring( $png );
		$this->assertSame( 'image/png', $size['mime'] );
		$this->assertSame( ( count( $matrix ) + 8 ) * 6, $size[0] );
		$this->assertStringStartsWith( '<svg', envelat_qr_svg( 'x' ) );
	}

	public function test_access_is_emailed_with_a_password_link_and_never_a_password(): void {
		$manager = $this->user( 'envelat_room' );
		$this->assertTrue( envelat_invite_send( $manager ) );
		$mail = $this->mails[0];
		$this->assertSame( get_userdata( $manager )->user_email, $mail['to'] );
		foreach ( array( 'cid:envelat-qr', 'envelat_day=1', 'action=rp', 'key=' ) as $piece ) {
			$this->assertStringContainsString( $piece, $mail['message'], $piece );
		}
		$this->assertNotSame( '', get_user_meta( $manager, 'envelat_invited', true ) );
		$this->assertLessThan( strpos( $mail['message'], 'cid:envelat-qr' ), strpos( $mail['message'], 'action=rp' ), 'primer la contrasenya, després el QR' );
		$this->assertStringContainsString( 'you have just chosen', $mail['message'] );
	}

	public function test_who_can_be_invited_and_by_whom(): void {
		$subscriber = $this->user( 'subscriber' );
		$this->assertFalse( envelat_invite_send( $subscriber ) );
		$editor = $this->user( 'editor' );
		$this->assertTrue( envelat_invite_send( $editor ) );
		$this->assertStringNotContainsString( 'action=rp', $this->mails[0]['message'], 'qui ja té compte complet no rep enllaç de contrasenya' );
		wp_set_current_user( $this->user( 'envelat_room' ) );
		$this->assertFalse( envelat_invite_send( $this->user( 'envelat_room' ) ) );
		$this->assertCount( 1, $this->mails );
	}

	public function test_adding_a_room_manager(): void {
		$id = envelat_invite_add( 'Bel Puig', 'bel@example.org', '600 111 222' );
		$this->assertIsInt( $id );
		$this->assertContains( 'envelat_room', get_userdata( $id )->roles );
		$this->assertSame( '+34 600 111 222', get_user_meta( $id, 'envelat_phone', true ) );
		$this->assertCount( 1, $this->mails );
		$this->assertInstanceOf( WP_Error::class, envelat_invite_add( 'Bel', 'bel@example.org', '' ), 'ja hi és' );
		$this->assertInstanceOf( WP_Error::class, envelat_invite_add( 'X', 'no-es-un-correu', '' ) );
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertInstanceOf( WP_Error::class, envelat_invite_add( 'Y', 'y@example.org', '' ), 'només qui pot crear usuaris' );
		ob_start();
		envelat_invite_page();
		$page = ob_get_clean();
		$this->assertStringContainsString( '<svg', $page );
		$this->assertStringContainsString( 'Nom', $page );
	}
}
