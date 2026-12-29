<?php
class ProfileTest extends Envelat_TestCase {

	private int $user;

	protected function setUp(): void {
		parent::setUp();
		$this->user = (int) wp_insert_user( array( 'user_login' => 'p' . wp_rand(), 'user_pass' => 'secreta', 'role' => 'envelat_room', 'display_name' => 'Sònia Puig', 'user_email' => 'p' . wp_rand() . '@example.org' ) );
		wp_set_current_user( $this->user );
	}

	private function photo(): string {
		// PNG 8x8 vàlid, fet a mà.
		return 'data:image/png;base64,' . base64_encode( envelat_qr_png( 'x', 1, 0 ) );
	}

	public function test_each_one_edits_their_own_profile(): void {
		$done = envelat_profile_save( array( 'name' => 'Sònia <b>Puig', 'nick' => 'Soni', 'phone' => '600 111 222', 'whatsapp' => '600 999 888', 'telegram' => '@soni_so', 'photo' => $this->photo() ) );
		$this->assertSame( '', $done );
		$me = envelat_who( "u:{$this->user}" );
		$this->assertSame( 'Sònia Puig «Soni»', $me['name'] );
		$this->assertSame( '+34 600 111 222', $me['phone'] );
		$this->assertStringStartsWith( 'data:image/png;base64,', $me['photo'] );
		$buttons = envelat_call_buttons( $me['phone'], $me['name'], $me['whatsapp'], $me['telegram'] );
		foreach ( array( 'tel:+34600111222', 'wa.me/34600999888', 't.me/soni_so' ) as $piece ) {
			$this->assertStringContainsString( $piece, $buttons, $piece );
		}
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment', 'numberposts' => -1 ) ), 'la foto no va a la mediateca' );
	}

	public function test_only_small_real_pictures_are_kept_and_they_can_be_removed(): void {
		envelat_profile_save( array( 'name' => 'S', 'photo' => $this->photo() ) );
		foreach ( array( 'data:image/svg+xml;base64,' . base64_encode( '<svg onload=x>' ), 'data:image/jpeg;base64,' . base64_encode( 'no és una imatge' ), 'https://example.org/x.jpg', 'data:image/png;base64,' . str_repeat( 'A', 200000 ) ) as $bad ) {
			envelat_profile_save( array( 'name' => 'S', 'photo' => $bad ) );
			$this->assertStringStartsWith( 'data:image/png', (string) get_user_meta( $this->user, 'envelat_photo', true ), substr( $bad, 0, 30 ) );
		}
		envelat_profile_save( array( 'name' => 'S', 'remove_photo' => '1' ) );
		$this->assertSame( '', get_user_meta( $this->user, 'envelat_photo', true ) );
	}

	public function test_changing_the_email_asks_for_the_password(): void {
		$old = get_userdata( $this->user )->user_email;
		$this->assertNotSame( '', envelat_profile_save( array( 'name' => 'S', 'email' => 'nou@example.org', 'password' => 'malament' ) ) );
		$this->assertSame( $old, get_userdata( $this->user )->user_email );
		$this->assertSame( '', envelat_profile_save( array( 'name' => 'S', 'email' => 'nou@example.org', 'password' => 'secreta' ) ) );
		$this->assertSame( 'nou@example.org', get_userdata( $this->user )->user_email );
		$this->assertNotSame( '', envelat_profile_save( array( 'name' => '', 'email' => 'nou@example.org' ) ), 'cal un nom' );
	}

	public function test_the_page_and_the_privacy_tools(): void {
		envelat_profile_save( array( 'name' => 'Sònia', 'photo' => $this->photo(), 'telegram' => 'soni' ) );
		$page = envelat_profile_page();
		foreach ( array( 'capture="user"', 'data-camera-open', 'data-camera-shot', 'name="nick"', 'name="whatsapp"', 'name="telegram"', 'envelat_profile_nonce', 'data:image/png' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
		$email = get_userdata( $this->user )->user_email;
		$this->assertStringContainsString( 'soni', wp_json_encode( envelat_privacy_export( $email )['data'] ) );
		envelat_privacy_erase( $email );
		$this->assertSame( '', get_user_meta( $this->user, 'envelat_photo', true ) );
		$this->assertSame( '', get_user_meta( $this->user, 'envelat_telegram', true ) );
	}

	public function test_the_list_shows_cards_and_greys_what_is_not_today(): void {
		$make = function ( string $when, string $title ) {
			$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
			wp_set_current_user( 1 );
			envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => current_datetime()->modify( $when )->format( 'Y-m-d' ) . 'T21:00', 'responsible' => $this->user, 'no_event' => true ) );
			wp_set_current_user( $this->user );
		};
		$make( '+0 days', 'Avui' );
		$make( '+5 days', 'Després' );
		$page = envelat_day_render( 0 );
		$this->assertStringContainsString( 'class="card today"', $page );
		$this->assertStringContainsString( 'class="card later"', $page );
		$this->assertStringContainsString( '<time>21:00</time>', $page );
		$this->assertStringContainsString( 'profile=1', $page );
	}

	public function test_initials_skip_what_is_not_a_letter(): void {
		$this->assertStringContainsString( '>SP<', envelat_avatar( '', 'Sònia (so) Puig' ) );
	}
}
