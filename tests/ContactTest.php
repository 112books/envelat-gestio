<?php
class ContactTest extends Envelat_TestCase {

	private array $sent = array();

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 0 );
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%envelat_contact_%'" );
		wp_cache_flush();
		$this->sent = array();
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10 );
		parent::tearDown();
	}

	public function catch_mail( $result, array $mail ) {
		$this->sent[] = $mail;
		return true;
	}

	private function input( array $more = array() ): array {
		return $more + array( 'kind' => 'space', 'activity' => 'culture', 'name' => 'Anna <b>Roca', 'email' => 'anna@example.org', 'phone' => '600 111 222', 'message' => 'Una mostra.', 'consent' => '1', 'org' => 'Col·lectiu', 'date' => current_datetime()->modify( '+60 days' )->format( 'Y-m-d' ), 'from' => '18:00', 'to' => '21:30', 'attendees' => '80', 'website' => '', 'stamp' => envelat_contact_stamp( time() - 20 ) );
	}

	private function dossiers(): array {
		return get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
	}

	public function test_a_space_request_becomes_a_proposal_and_warns_the_team(): void {
		$result = envelat_contact_handle( $this->input() );
		$this->assertTrue( $result['ok'], implode( ' ', $result['errors'] ) );
		$id = $this->dossiers()[0];
		$this->assertSame( 'proposta', envelat_dossier_get( $id, 'phase' ) );
		$this->assertStringContainsString( 'Col·lectiu', get_the_title( $id ) );
		$this->assertStringContainsString( 'anna@example.org', envelat_dossier_get( $id, 'contact' ) );
		$this->assertStringNotContainsString( '<b>', envelat_dossier_get( $id, 'contact' ) );
		$this->assertSame( '80', envelat_dossier_get( $id, 'expected' ) );
		$this->assertStringEndsWith( '21:30', envelat_dossier_get( $id, 'end' ) );
		$this->assertCount( 2, $this->sent, 'avís a l\'equip i confirmació' );
	}

	public function test_private_parties_and_late_hours_never_get_in(): void {
		foreach ( array( array( 'activity' => 'party' ), array( 'to' => '23:30' ), array( 'consent' => '' ), array( 'email' => 'no-es-un-correu' ), array( 'date' => '2001-01-01' ) ) as $bad ) {
			$this->assertFalse( envelat_contact_handle( $this->input( $bad ) )['ok'], wp_json_encode( $bad ) );
		}
		$this->assertSame( array(), $this->dossiers() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_political_events_and_short_notice_arrive_marked(): void {
		$soon = current_datetime()->modify( '+5 days' )->format( 'Y-m-d' );
		$this->assertFalse( envelat_contact_handle( $this->input( array( 'activity' => 'political' ) ) )['ok'], 'cal dir quin partit' );
		$this->assertTrue( envelat_contact_handle( $this->input( array( 'activity' => 'political', 'party' => 'Partit d\'exemple', 'date' => $soon ) ) )['ok'] );
		$missing = implode( ' / ', envelat_dossier_missing( $this->dossiers()[0] ) );
		$this->assertStringContainsString( 'Partit d', $missing );
		$this->assertStringContainsString( 'Short notice', $missing );
	}

	public function test_other_messages_are_only_emailed(): void {
		foreach ( array( 'info', 'incident' ) as $kind ) {
			$result = envelat_contact_handle( $this->input( array( 'kind' => $kind ) ) );
			$this->assertTrue( $result['ok'], "$kind: " . implode( ' ', $result['errors'] ) );
		}
		$this->assertTrue( envelat_contact_handle( $this->input( array( 'kind' => 'join', 'join' => 'volunteer' ) ) )['ok'] );
		$this->assertSame( array(), $this->dossiers() );
		$this->assertTrue( envelat_contact_handle( $this->input( array( 'kind' => 'join', 'join' => 'activity', 'title' => 'Taller de ràdio' ) ) )['ok'] );
		$this->assertCount( 1, $this->dossiers() );
	}

	public function test_a_signature_that_reads_like_a_number_is_still_valid(): void {
		// «hora.12e4…» com a enter es llegia en notació científica.
		$time = time() - 20;
		while ( ! preg_match( '/^\d+\.\d+e\d/', envelat_contact_stamp( $time ) ) ) {
			--$time;
		}
		$this->assertTrue( envelat_contact_stamp_ok( envelat_contact_stamp( $time ) ) );
	}

	public function test_robots_and_floods_are_stopped(): void {
		$this->assertFalse( envelat_contact_handle( $this->input( array( 'website' => 'http://spam' ) ) )['ok'] );
		$this->assertFalse( envelat_contact_handle( $this->input( array( 'stamp' => envelat_contact_stamp( time() ) ) ) )['ok'], 'massa de pressa' );
		$this->assertFalse( envelat_contact_handle( $this->input( array( 'stamp' => '1.fals' ) ) )['ok'] );
		for ( $i = 0; $i < 5; $i++ ) {
			$result = envelat_contact_handle( $this->input( array( 'kind' => 'info' ) ) );
			$this->assertTrue( $result['ok'], "enviament $i: " . implode( ' ', $result['errors'] ) );
		}
		$this->assertFalse( envelat_contact_handle( $this->input( array( 'kind' => 'info' ) ) )['ok'] );
	}

	public function test_phone_and_email_are_not_written_for_robots(): void {
		update_option( 'envelat_settings', array( 'contact_phone' => '+34 933 408 350' ) );
		$html = do_shortcode( '[envelat_contact] [envelat_protected email="info@example.org"] [envelat_protected tel="+34 600 111 222"]' );
		// El segell antirobots és aleatori i pot contenir qualsevol xifra.
		$html = preg_replace( '/name="envelat_c\[stamp\]" value="[^"]*"/', '', $html );
		foreach ( array( '933', '408 350', 'info@', 'example.org', '600 111', 'tel:', 'mailto:' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $html, $secret );
		}
		$this->assertStringContainsString( '>call us</a>', $html );
		$this->assertSame( 3, substr_count( $html, 'data-p="' ) );
		$this->assertStringContainsString( base64_encode( strrev( 'info@example.org' ) ), $html );
	}

	public function test_the_form_offers_the_four_ways_and_the_rooms(): void {
		wp_insert_term( 'Sala nova', 'envelat_space' );
		$form = do_shortcode( '[envelat_contact]' );
		$this->assertDoesNotMatchRegularExpression( '/name="(name|title|date|day|year|s|p|m|message)"/', $form, 'cap nom reservat del WordPress' );
		foreach ( array( 'value="info"', 'value="space"', 'value="join"', 'value="incident"', 'Sala nova', 'name="envelat_c[consent]"', 'name="envelat_c[website]"', 'name="envelat_c[name]"', 'value="party"' ) as $piece ) {
			$this->assertStringContainsString( $piece, $form, $piece );
		}
	}
}
