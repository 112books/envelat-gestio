<?php
class PackTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 1 );
	}

	private function item( string $name, array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_item', 'post_status' => 'publish', 'post_title' => $name ) );
		envelat_item_save( $id, $input );
		return $id;
	}

	private function dossier( int $item, string $qty, string $title ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => '2030-05-04T18:00', 'end' => '2030-05-04T20:00', 'budget' => array( array( 'service' => $item, 'qty' => $qty ) ), 'no_event' => true ) );
		return $id;
	}

	public function test_a_pack_is_whole_only_with_all_its_pieces(): void {
		$mic  = $this->item( 'Micro', array( 'counting' => 'lot', 'quantity' => '4' ) );
		$desk = $this->item( 'Taula', array( 'counting' => 'lot', 'quantity' => '2' ) );
		$pack = $this->item( 'Equip de so', array( 'counting' => 'pack', 'parts' => array( array( 'item' => $mic, 'qty' => '2' ), array( 'item' => $desk, 'qty' => '1' ), array( 'item' => 0, 'qty' => '3' ) ) ) );
		$this->assertSame( 2, envelat_item_available( $pack ) );
		$this->assertSame( array(), envelat_item_missing( $pack ) );
		envelat_item_save( $mic, array( 'not_working' => '3' ) );
		$this->assertSame( 0, envelat_item_available( $pack ) );
		$this->assertStringContainsString( 'Micro', implode( ' ', envelat_item_missing( $pack ) ) );
		// Un pack no en pot contenir un altre.
		$other = $this->item( 'Tot', array( 'counting' => 'pack', 'parts' => array( array( 'item' => $pack, 'qty' => '1' ) ) ) );
		$this->assertSame( array(), envelat_item( $other )['parts'] );
	}

	public function test_asking_for_a_pack_takes_its_pieces(): void {
		$mic  = $this->item( 'Micro', array( 'counting' => 'lot', 'quantity' => '4' ) );
		$pack = $this->item( 'Equip de so', array( 'counting' => 'pack', 'parts' => array( array( 'item' => $mic, 'qty' => '3' ) ) ) );
		$a    = $this->dossier( $pack, '1', 'Cine' );
		$this->assertSame( array(), envelat_material_clashes( $a ) );
		$b = $this->dossier( $mic, '2', 'Xerrada' );
		$this->assertStringContainsString( 'Micro', implode( ' ', envelat_material_clashes( $b ) ) );
	}
}
