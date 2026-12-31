<?php
class InventoryTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 1 );
	}

	private function item( array $input, string $name = 'Projector' ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_item', 'post_status' => 'publish', 'post_title' => $name ) );
		envelat_item_save( $id, $input );
		return $id;
	}

	private function dossier( array $lines, string $title = 'Fira', array $more = array() ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
		envelat_dossier_save( $id, $more + array( 'budget' => $lines, 'no_event' => true ) );
		return $id;
	}

	public function test_only_what_works_counts_as_available(): void {
		$lot = $this->item( array( 'counting' => 'lot', 'quantity' => '80', 'not_working' => '5' ), 'Cadires' );
		$this->assertSame( array( 75, 80 ), array( envelat_item_available( $lot ), envelat_item_total( $lot ) ) );
		$unit = $this->item(
			array(
				'counting' => 'unit',
				'units'    => array(
					array( 'serial' => 'A1', 'state' => 'working' ),
					array( 'serial' => 'A2', 'state' => 'workshop' ),
					array( 'serial' => 'A3', 'state' => 'retired' ),
					array( 'serial' => '', 'state' => '' ),
				),
			)
		);
		$this->assertSame( array( 1, 2 ), array( envelat_item_available( $unit ), envelat_item_total( $unit ) ), 'la baixa ja no hi és' );
	}

	public function test_material_goes_into_budgets_and_warns_when_there_is_not_enough(): void {
		$item = $this->item( array( 'counting' => 'unit', 'units' => array( array( 'serial' => 'A1', 'state' => 'broken' ) ), 'price' => '10' ) );
		$id   = $this->dossier( array( array( 'service' => $item, 'qty' => '1' ) ), 'Cine', array( 'phase' => 'acceptat', 'start' => '2030-05-04T18:00', 'end' => '2030-05-04T20:00' ) );
		$this->assertSame( 'Projector', envelat_budget( $id )['lines'][0]['text'] );
		$this->assertSame( 1000, envelat_budget( $id )['base'] );
		$this->assertStringContainsString( 'Projector', implode( ' ', envelat_material_clashes( $id ) ), 'no en queda cap que funcioni' );
		ob_start();
		envelat_budget_box( get_post( $id ) );
		$this->assertStringContainsString( '<optgroup label="Equipment', ob_get_clean() );
	}

	public function test_moving_a_service_keeps_the_budgets(): void {
		$service = wp_insert_post( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'post_title' => 'Cadires' ) );
		envelat_service_save( $service, array( 'stock' => '80', 'price' => '1', 'conditions' => 'Apilades' ) );
		$id = $this->dossier( array( array( 'service' => $service, 'qty' => '10' ) ) );
		$this->assertTrue( envelat_item_from_service( $service ) );
		$this->assertSame( 'envelat_item', get_post_type( $service ) );
		$this->assertSame( 80, envelat_item_available( $service ) );
		$this->assertSame( 'Apilades', envelat_item( $service )['instructions'] );
		$this->assertSame( 1000, envelat_budget( $id )['base'] );
		$this->assertFalse( envelat_item_from_service( $service ) );
	}
}
