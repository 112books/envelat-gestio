<?php
class ConsentTest extends Envelat_TestCase {

	private function person(): int {
		return envelat_person_save( array( 'name' => 'Anna', 'email' => 'anna@example.org' ) );
	}

	private function event_with( int $person, string $terms ): int {
		$id = $this->event( array( 'envelat_people' => array( $person ) ) );
		update_post_meta( $id, 'envelat_terms', wp_slash( $terms ) );
		return $id;
	}

	public function test_record_keeps_everything_and_no_address(): void {
		$p  = $this->person();
		$ev = $this->event_with( $p, "Condicions \\ de l'acte" );
		$this->assertSame( 'pending', envelat_status( $p ) );
		envelat_record_add( $p, array( 'terms' => array( $ev ) ), true );
		$r = envelat_records( $p )[0];
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $r['utc'] );
		$this->assertSame( "Condicions \\ de l'acte", $r['terms'][ $ev ] );
		$this->assertNotEmpty( $r['privacy'] );
		$this->assertSame( 64, strlen( $r['hash'] ) );
		$this->assertTrue( $r['verified'] );
		$this->assertFalse( $r['contact'] );
		$this->assertSame( 'Anna', $r['name'] );
		$this->assertStringNotContainsString( '127.0.0.1', wp_json_encode( $r ) );
		$this->assertSame( 'validated', envelat_status( $p ) );
	}

	public function test_records_are_added_not_overwritten_and_not_public(): void {
		$p = $this->person();
		envelat_record_add( $p, array( 'contact' => true ), true );
		envelat_record_add( $p, array( 'contact' => false ), false );
		$this->assertCount( 2, envelat_records( $p ) );
		$this->assertTrue( envelat_records( $p )[0]['contact'] );
		$type = get_post_type_object( 'envelat_record' );
		$this->assertFalse( $type->public || $type->show_ui || $type->show_in_rest || $type->can_export );
	}

	public function test_changed_text_asks_again_and_old_record_stays(): void {
		$p  = $this->person();
		$ev = $this->event_with( $p, 'Primera versió' );
		envelat_record_add( $p, array( 'terms' => array( $ev ) ), true );
		update_post_meta( $ev, 'envelat_terms', 'Segona versió' );
		$this->assertSame( 'pending', envelat_status( $p ) );
		$this->assertSame( 'Primera versió', envelat_records( $p )[0]['terms'][ $ev ] );
		envelat_record_add( $p, array( 'terms' => array( $ev ) ), true );
		$this->assertSame( 'validated', envelat_status( $p ) );
		update_option( 'envelat_settings', array( 'text_privacy' => 'Clàusula nova' ) );
		$this->assertSame( 'pending', envelat_status( $p ) );
	}

	public function test_terms_not_accepted_stay_pending_and_withdraw(): void {
		$p = $this->person();
		$this->event_with( $p, 'Condicions' );
		envelat_record_add( $p, array(), true );
		$this->assertSame( 'pending', envelat_status( $p ) );
		envelat_record_add( $p, array( 'withdraw' => true ), true );
		$this->assertSame( 'withdrawn', envelat_status( $p ) );
		$this->assertFalse( envelat_records( $p )[1]['contact'] );
	}

	public function test_default_texts_need_review_and_use_the_organisation_name(): void {
		update_option( 'envelat_settings', array( 'org_name' => 'Ateneu Prova' ) );
		$t = envelat_texts();
		$this->assertStringContainsString( 'Ateneu Prova', $t['privacy'] );
		$this->assertStringContainsString( 'legal review', $t['privacy'] );
		$this->assertSame( '', $t['terms'] );
		$this->assertNotEmpty( $t['contact'] );
	}
}
