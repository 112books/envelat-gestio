<?php
class BrandTest extends Envelat_TestCase {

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

	private function brand( array $extra = array() ): void {
		update_option( 'envelat_settings', $extra + array( 'org_name' => 'Ateneu <Prova>', 'address' => 'Carrer 1', 'contact_email' => 'info@example.org', 'contact_phone' => '930000000', 'brand_color' => '#e75112' ) );
	}

	private function person(): int {
		return envelat_person_save( array( 'name' => 'Anna', 'email' => 'anna@example.org' ) );
	}

	public function test_defaults_are_neutral_and_light(): void {
		$b = envelat_brand();
		$this->assertSame( array( '#1d1d1f', 'light', '', '#ffffff' ), array( $b['color'], $b['theme'], $b['logo'], $b['on_color'] ) );
	}

	public function test_text_colour_follows_the_brand_colour(): void {
		$this->brand( array( 'brand_color' => '#e75112' ) );
		$this->assertSame( '#ffffff', envelat_brand()['on_color'] );
		$this->brand( array( 'brand_color' => '#ffd400' ) );
		$this->assertSame( '#14120f', envelat_brand()['on_color'] );
	}

	public function test_settings_keep_only_valid_values(): void {
		envelat_apply_setup( array( 'brand_color' => 'red;}', 'brand_theme' => 'neon', 'contact_email' => 'no' ) );
		$this->assertSame( '#1d1d1f', envelat_brand()['color'] );
		$this->assertSame( 'light', envelat_brand()['theme'] );
		envelat_apply_setup( array( 'brand_theme' => 'dark' ) );
		$this->assertSame( 'dark', envelat_brand()['theme'] );
	}

	public function test_logo_must_be_an_image_of_the_library(): void {
		$text = wp_insert_attachment( array( 'post_mime_type' => 'application/pdf', 'post_title' => 'x' ), 'x.pdf' );
		$png  = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => 'logo' ), '2027/01/logo.png' );
		$this->brand( array( 'brand_logo' => $text ) );
		$this->assertSame( '', envelat_brand()['logo'] );
		$this->brand( array( 'brand_logo' => $png ) );
		$this->assertStringContainsString( 'logo.png', envelat_brand()['logo'] );
		$this->assertStringContainsString( 'alt="Ateneu &lt;Prova&gt;"', envelat_brand_header( 'Les teves dades' ) );
	}

	public function test_link_email_is_branded_html_with_steps_and_plain_copy(): void {
		$this->brand();
		envelat_send_link( $this->person() );
		$m = $this->mails[0];
		$this->assertContains( 'Content-Type: text/html; charset=UTF-8', (array) $m['headers'] );
		foreach ( array( '#e75112', 'Ateneu &lt;Prova&gt;', 'Carrer 1', 'info@example.org', 'envelat_access=', '<ol' ) as $piece ) {
			$this->assertStringContainsString( $piece, $m['message'], $piece );
		}
		$this->assertStringNotContainsString( '<Prova>', $m['message'] );
	}

	public function test_code_email_shows_the_code_in_subject_and_body(): void {
		$this->brand();
		envelat_code_send( $this->person() );
		preg_match( '/^(\d{6}) /', $this->mails[0]['subject'], $code );
		$this->assertNotEmpty( $code );
		$this->assertStringContainsString( '>' . $code[1] . '<', $this->mails[0]['message'] );
	}

	public function test_personal_page_carries_the_brand(): void {
		$this->brand( array( 'brand_theme' => 'light' ) );
		$token = envelat_token_create( $this->person() );
		$html  = envelat_portal_render( $token, '' );
		$this->assertStringContainsString( 'class="light"', $html );
		$this->assertStringContainsString( '--brand:#e75112', $html );
		$this->assertStringContainsString( 'Ateneu &lt;Prova&gt;', $html );
		$this->assertStringContainsString( '<ol class="steps"', $html );
	}

	public function test_link_email_says_who_why_and_how_to_check(): void {
		$this->brand( array( 'contact_phone' => '930 000 000' ) );
		wp_update_user( array( 'ID' => 1, 'display_name' => 'Marta Prova' ) );
		wp_set_current_user( 0 );
		wp_set_current_user( 1 );
		$p = $this->person();
		$this->event( array( 'envelat_people' => array( $p ), 'envelat_start' => '2030-01-09 19:00', 'envelat_end' => '2030-01-09 21:00', 'envelat_until' => '2030-01-09 21:00' ), array( 'post_title' => 'Taller' ) );
		envelat_send_link( $p );
		$m = $this->mails[0];
		$this->assertStringContainsString( 'Marta Prova', $m['subject'] );
		$this->assertStringContainsString( 'Taller', $m['subject'] );
		foreach ( array( 'Marta Prova', 'Taller', '930 000 000', wp_parse_url( home_url(), PHP_URL_HOST ), 'never ask' ) as $piece ) {
			$this->assertStringContainsString( $piece, $m['message'], $piece );
		}
		$this->assertContains( 'Reply-To: info@example.org', (array) $m['headers'] );
		$this->assertStringNotContainsString( 'trust word', $m['message'] );
	}

	public function test_trust_word_is_optional_per_organisation_and_stable(): void {
		$this->brand();
		$p = $this->person();
		$this->assertSame( '', envelat_person_word( $p ) );
		$this->brand( array( 'trust_words' => true ) );
		$word = envelat_person_word( $p );
		$this->assertMatchesRegularExpression( '/^\S+ · \S+$/u', $word );
		$this->assertSame( $word, envelat_person_word( $p ) );
		envelat_send_link( $p );
		$this->assertStringContainsString( $word, $this->mails[0]['message'] );
		$this->assertStringNotContainsString( $word, $this->mails[0]['subject'] );
		$this->assertStringContainsString( $word, envelat_portal_render( envelat_token_create( $p ), '' ) );
		ob_start();
		envelat_person_box( get_post( $p ) );
		$this->assertStringContainsString( $word, ob_get_clean() );
		$this->assertArrayNotHasKey( 'word', envelat_export_person( $p )['person'] );
	}
}
