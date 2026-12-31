<?php
class SupplierContactTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 1 );
	}

	private function person(): int {
		return envelat_person_save( array( 'name' => 'Neteges Trevol', 'kind' => 'supplier', 'phone' => '600 111 222', 'email' => 'info@example.org', 'speciality' => 'Neteja de naus', 'web' => 'example.org' ) );
	}

	private function out( callable $print ): string {
		ob_start();
		$print();
		return (string) ob_get_clean();
	}

	public function test_the_people_list_lets_you_call_and_write(): void {
		$person = $this->person();
		$phone  = $this->out( static fn() => envelat_person_column( 'envelat_phone', $person ) );
		$this->assertStringContainsString( 'href="tel:+34600111222"', $phone );
		$this->assertStringContainsString( 'href="https://wa.me/34600111222"', $phone );
		$this->assertStringContainsString( 'href="mailto:info@example.org"', $this->out( static fn() => envelat_person_column( 'envelat_email', $person ) ) );
		$this->assertArrayHasKey( 'envelat_phone', envelat_person_columns( array() ) );
	}

	public function test_one_sheet_per_supplier_feeds_services_and_budgets(): void {
		$person  = $this->person();
		$service = wp_insert_post( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'post_title' => 'Neteja' ) );
		envelat_service_save( $service, array( 'external' => '1', 'provider' => (string) $person, 'phone' => '999 999 999', 'contact' => 'Marta' ) );
		$contact = envelat_service_contact( $service );
		$this->assertSame( '+34 600 111 222', $contact['phone'], 'mana la fitxa de la persona' );
		$this->assertSame( 'Neteja de naus', $contact['speciality'] );
		$this->assertSame( 'http://example.org', $contact['web'] );
		$dossier = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $dossier, array( 'budget' => array( array( 'service' => $service, 'qty' => '1' ) ), 'no_event' => true ) );
		$this->assertStringContainsString( 'Neteja de naus', envelat_budget_print_html( $dossier ) );
		$box = $this->out( static fn() => envelat_budget_box( get_post( $dossier ) ) );
		$this->assertStringContainsString( 'href="tel:+34600111222"', $box );
		$this->assertStringContainsString( 'href="mailto:info@example.org"', $box );
	}
}
