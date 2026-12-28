<?php
class PrivacyTest extends Envelat_TestCase {

	private function person( string $name = 'Anna' ): int {
		return envelat_person_save( array( 'name' => $name, 'email' => 'anna@example.org' ) );
	}

	private function event_ending( int $person, string $until ): void {
		$this->event( array( 'envelat_people' => array( $person ), 'envelat_start' => $until, 'envelat_end' => $until, 'envelat_until' => $until ) );
	}

	private function at( string $date ): DateTimeImmutable {
		return new DateTimeImmutable( $date, wp_timezone() );
	}

	public function test_purged_after_twelve_months_and_a_day_not_before(): void {
		$p = $this->person();
		$this->event_ending( $p, '2027-03-10 22:00' );
		$this->assertSame( 0, envelat_purge( $this->at( '2028-03-11 12:00' ) )['people'] );
		$this->assertSame( 1, envelat_purge( $this->at( '2028-03-12 12:00' ) )['people'] );
		$this->assertNull( get_post( $p ) );
	}

	public function test_consent_and_endless_series_keep_the_person(): void {
		$a = $this->person();
		$this->event_ending( $a, '2027-03-10 22:00' );
		envelat_record_add( $a, array( 'contact' => true ), true );
		$b = $this->person( 'Bel' );
		$this->event_ending( $b, '2027-03-10 22:00' );
		$this->event_ending( $b, '9999-12-31 23:59' );
		$this->assertSame( 0, envelat_purge( $this->at( '2030-01-01' ) )['people'] );
	}

	public function test_without_events_it_counts_from_creation(): void {
		$p = $this->person();
		$this->assertSame( 0, envelat_purge( current_datetime()->modify( '+11 months' ) )['people'] );
		$this->assertSame( 1, envelat_purge( current_datetime()->modify( '+14 months' ) )['people'] );
	}

	public function test_records_older_than_three_years_go(): void {
		$p = $this->person();
		envelat_record_add( $p, array( 'contact' => true ), true );
		envelat_delete_person( $p );
		$this->assertSame( 0, envelat_purge( current_datetime()->modify( '+2 years' ) )['records'] );
		$this->assertSame( 1, envelat_purge( current_datetime()->modify( '+3 years +2 days' ) )['records'] );
	}

	public function test_wordpress_export_and_erase_by_email_with_two_people(): void {
		$a = $this->person();
		$b = $this->person( 'Bel' );
		envelat_record_add( $a, array(), true );
		$out = envelat_privacy_export( 'anna@example.org' );
		$this->assertTrue( $out['done'] );
		$this->assertStringContainsString( 'Bel', wp_json_encode( $out['data'] ) );
		$this->assertStringContainsString( 'Anna', wp_json_encode( $out['data'] ) );
		$erased = envelat_privacy_erase( 'anna@example.org' );
		$this->assertSame( 2, $erased['items_removed'] );
		$this->assertTrue( $erased['items_retained'] );
		$this->assertNull( get_post( $a ) );
		$this->assertNull( get_post( $b ) );
		$this->assertCount( 1, envelat_records( $a ) );
		$this->assertSame( array(), envelat_privacy_export( 'ningu@example.org' )['data'] );
		$this->assertArrayHasKey( 'envelat', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'envelat', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );
	}

	public function test_uninstall_with_deletion_leaves_no_people_or_records(): void {
		global $wpdb;
		$p = $this->person();
		envelat_record_add( $p, array(), true );
		envelat_apply_setup( array( 'delete_people_data' => '1' ) );
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'envelat-gestio/envelat-gestio.php' );
		require dirname( __DIR__ ) . '/uninstall.php';
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN ('envelat_person','envelat_record')" ) );
	}
}
