<?php
class ContactOptionsTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 0 );
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%envelat_contact_%'" );
		wp_cache_flush();
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', '__return_true' );
		delete_option( 'envelat_settings' );
		parent::tearDown();
	}

	private function configure( array $settings ): void {
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), $settings ) );
	}

	private function input( array $more = array() ): array {
		return $more + array( 'kind' => 'space', 'activity' => 'culture', 'name' => 'Anna', 'email' => 'anna@example.org', 'message' => 'Una mostra.', 'consent' => '1', 'date' => current_datetime()->modify( '+60 days' )->format( 'Y-m-d' ), 'website' => '', 'stamp' => envelat_contact_stamp( time() - 20 ) );
	}

	private function last(): int {
		return (int) get_posts( array( 'post_type' => 'envelat_dossier', 'post_status' => 'any', 'numberposts' => 1, 'orderby' => 'ID', 'fields' => 'ids' ) )[0];
	}

	public function test_a_web_proposal_is_marked_as_coming_from_outside(): void {
		$this->assertTrue( envelat_contact_handle( $this->input() )['ok'] );
		$this->assertSame( 'community', envelat_origin( $this->last() ) );
	}

	public function test_own_activities_questions_and_message_types(): void {
		$this->configure( array( 'contact_kinds' => array( 'space', 'info' ), 'contact_activities' => "Assaig\nTaller", 'contact_questions' => "Quanta llum necessiteu? *\nPorteu equip de so?" ) );
		$this->assertSame( array( 'info', 'space' ), array_keys( envelat_contact_offered() ) );
		$this->assertSame( array( 'c0', 'c1', 'party', 'political' ), array_keys( envelat_contact_activities() ) );
		$this->assertFalse( envelat_contact_handle( $this->input( array( 'activity' => 'c1' ) ) )['ok'], 'falta la pregunta obligatòria' );
		$this->assertFalse( envelat_contact_handle( $this->input( array( 'kind' => 'incident' ) ) )['ok'], 'tipus no ofert' );
		$this->assertTrue( envelat_contact_handle( $this->input( array( 'activity' => 'c1', 'q' => array( 'Poca <b>', '' ) ) ) )['ok'] );
		$description = envelat_dossier_get( $this->last(), 'description' );
		$this->assertStringContainsString( "Quanta llum necessiteu?\nPoca", $description );
		$this->assertStringNotContainsString( '<b>', $description );
	}

	public function test_the_express_form_only_proposes(): void {
		$html = envelat_contact_form( array( 'form' => 'express' ) );
		$this->assertStringContainsString( '<input type="hidden" name="envelat_c[kind]" value="space">', $html );
		$this->assertStringNotContainsString( 'type="radio"', $html );
		$this->assertStringContainsString( 'type="radio"', envelat_contact_form() );
	}
}
