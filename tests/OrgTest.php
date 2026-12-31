<?php
class OrgTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 1 );
	}

	private function org(): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_org', 'post_status' => 'publish', 'post_title' => 'Colla <Gegants>' ) );
		envelat_org_save(
			$id,
			array(
				'contacts' => array( array( 'name' => 'Laia <b>', 'role' => 'Presidència', 'email' => 'laia@example.org', 'phone' => '600 111 222' ), array( 'name' => '' ) ),
				'team'     => array( array( 'role' => array_key_first( envelat_roles() ), 'name' => 'Pau', 'phone' => '600 333 444' ), array( 'role' => 'no-hi-es', 'name' => 'X' ) ),
				'fiscal'   => array( 'legal_name' => 'Associació Colla', 'tax_id' => 'G00000000', 'billing_email' => 'no' ),
				'invoices' => array( array( 'number' => 'F-1', 'date' => '2026-05-01', 'amount' => '1.200,50', 'concept' => 'Sala', 'paid' => '1' ), array( 'number' => '' ) ),
			)
		);
		return $id;
	}

	private function dossier( array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Cercavila' ) );
		envelat_dossier_save( $id, $input + array( 'no_event' => true ) );
		return $id;
	}

	public function test_the_organisation_is_private_and_keeps_only_clean_rows(): void {
		$org  = $this->org();
		$data = envelat_org( $org );
		$this->assertSame( 'private', get_post_status( $org ) );
		$this->assertCount( 1, $data['contacts'] );
		$this->assertStringNotContainsString( '<b>', $data['contacts'][0]['name'] );
		$this->assertCount( 1, $data['team'] );
		$this->assertSame( '', $data['fiscal']['billing_email'] );
		$this->assertSame( 120050, $data['invoices'][0]['amount'] );
		$this->assertFalse( get_post_type_object( 'envelat_org' )->show_in_rest );
	}

	public function test_choosing_it_in_a_proposal_fills_what_is_empty_and_adds_its_team(): void {
		$org = $this->org();
		$id  = $this->dossier( array( 'org' => (string) $org, 'org_team' => '1' ) );
		$this->assertStringContainsString( 'Gegants', envelat_dossier_get( $id, 'proposer' ) );
		$this->assertStringContainsString( 'laia@example.org', envelat_dossier_get( $id, 'contact' ) );
		$this->assertSame( 'laia@example.org', envelat_dossier_get( $id, 'org_email' ) );
		envelat_dossier_save( $id, array( 'org' => (string) $org, 'org_team' => '1' ) );
		$this->assertCount( 1, envelat_dossier_get( $id, 'team' ) );
		$this->assertSame( array( $id ), envelat_org_dossiers( $org ) );
		$other = $this->dossier( array( 'proposer' => 'Ja escrit', 'org' => (string) $org ) );
		$this->assertSame( 'Ja escrit', envelat_dossier_get( $other, 'proposer' ) );
	}

	public function test_a_person_can_ask_for_their_data_and_have_it_erased(): void {
		$org = $this->org();
		$this->assertStringContainsString( 'laia@example.org', wp_json_encode( envelat_org_privacy_export( 'LAIA@example.org' ) ) );
		$this->assertSame( 1, envelat_org_privacy_erase( 'laia@example.org' )['items_removed'] );
		$this->assertSame( array(), envelat_org( $org )['contacts'] );
	}
}
