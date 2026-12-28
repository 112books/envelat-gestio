<?php
class DossierPrivacyTest extends Envelat_TestCase {

	private function dossier( array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, $input + array( 'no_event' => true ) );
		return $id;
	}

	public function test_organiser_contacts_are_exported_and_erased(): void {
		$id    = $this->dossier( array( 'proposer' => 'Comissió', 'contact' => 'Ana, ana@example.org, 600000000' ) );
		$other = $this->dossier( array( 'contact' => 'joana@example.org' ) );
		$data  = envelat_privacy_export( 'ana@example.org' )['data'];
		$this->assertStringContainsString( 'Comissi', wp_json_encode( $data ) );
		$this->assertStringNotContainsString( 'joana', wp_json_encode( $data ) );
		$this->assertGreaterThan( 0, envelat_privacy_erase( 'ana@example.org' )['items_removed'] );
		$this->assertSame( '', envelat_dossier_get( $id, 'contact' ) );
		$this->assertSame( '', envelat_dossier_get( $id, 'proposer' ) );
		$this->assertNotSame( '', envelat_dossier_get( $other, 'contact' ), 'una adreça que només s\'hi assembla no es toca' );
	}

	public function test_team_phone_is_exported_and_erased(): void {
		$user = wp_insert_user( array( 'user_login' => 't' . wp_rand(), 'user_pass' => 'x', 'user_email' => 'team@example.org', 'role' => 'envelat_room' ) );
		update_user_meta( $user, 'envelat_phone', '611222333' );
		$this->assertStringContainsString( '611222333', wp_json_encode( envelat_privacy_export( 'team@example.org' )['data'] ) );
		envelat_privacy_erase( 'team@example.org' );
		$this->assertSame( '', get_user_meta( $user, 'envelat_phone', true ) );
	}

	public function test_contacts_of_old_files_are_forgotten_after_a_year(): void {
		$old    = $this->dossier( array( 'start' => '2027-03-10T18:00', 'contact' => 'Ana 600000000', 'proposer' => 'C' ) );
		$undone = $this->dossier( array( 'contact' => 'sense data' ) );
		$this->assertSame( 0, envelat_purge( new DateTimeImmutable( '2028-03-11 12:00', wp_timezone() ) )['dossiers'] );
		$this->assertSame( 1, envelat_purge( new DateTimeImmutable( '2028-03-13 12:00', wp_timezone() ) )['dossiers'] );
		$this->assertSame( '', envelat_dossier_get( $old, 'contact' ) );
		$this->assertSame( 'Fira', get_post( $old )->post_title, 'l\'expedient i les xifres es conserven' );
		$this->assertNotSame( '', envelat_dossier_get( $undone, 'contact' ) );
	}
}
