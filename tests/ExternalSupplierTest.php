<?php
class ExternalSupplierTest extends Envelat_TestCase {

	private function service( array $input ): int {
		wp_set_current_user( 1 );
		$id = wp_insert_post( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'post_title' => 'Neteja' ) );
		envelat_service_save( $id, $input );
		return $id;
	}

	public function test_an_external_one_is_not_included_by_default(): void {
		$id = $this->service( array( 'included' => '1' ) );
		envelat_service_save( $id, array( 'external' => '1' ) );
		$this->assertFalse( envelat_service( $id )['included'] );
		// Si es marca a propòsit, s'hi queda.
		envelat_service_save( $id, array( 'external' => '1', 'included' => '1' ) );
		$this->assertTrue( envelat_service( $id )['included'] );
	}

	public function test_contact_speciality_and_web_reach_the_budget_as_indicative(): void {
		$id   = $this->service( array( 'external' => '1', 'price' => '50', 'contact' => 'Marta <b>', 'phone' => '600 111 222', 'email' => 'no', 'web' => 'example.org', 'speciality' => 'Neteja de naus' ) );
		$data = envelat_service( $id );
		$this->assertSame( 'Marta', $data['contact'] );
		$this->assertSame( '', $data['email'] );
		$this->assertSame( 'http://example.org', $data['web'] );
		$dossier = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $dossier, array( 'budget' => array( array( 'service' => $id, 'qty' => '1' ) ), 'no_event' => true ) );
		$page = envelat_budget_print_html( $dossier );
		foreach ( array( 'External suppliers', 'indicative', 'Neteja de naus', 'Marta', 'href="http://example.org"' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
	}
}
