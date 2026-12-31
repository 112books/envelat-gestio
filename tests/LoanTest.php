<?php
class LoanTest extends Envelat_TestCase {

	private int $me;

	protected function setUp(): void {
		parent::setUp();
		$this->me = (int) wp_insert_user( array( 'user_login' => 'p' . wp_rand(), 'user_pass' => 'x', 'role' => 'editor' ) );
		wp_set_current_user( 1 );
	}

	private function item( array $input, string $name = 'Projector' ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_item', 'post_status' => 'publish', 'post_title' => $name ) );
		envelat_item_save( $id, $input );
		return $id;
	}

	private function loan( int $item, array $more = array() ): int {
		return envelat_loan_request( $more + array( 'item' => $item, 'who' => $this->me, 'qty' => '1', 'from' => '2030-05-04', 'to' => '2030-05-06' ) );
	}

	public function test_it_goes_from_asked_to_returned_and_frees_the_material(): void {
		$item = $this->item( array( 'counting' => 'lot', 'quantity' => '2', 'loan' => 'approval' ) );
		$loan = $this->loan( $item );
		$this->assertSame( 'asked', envelat_loan( $loan )['status'] );
		$this->assertFalse( envelat_loan_step( $loan, 'out' ), 'sense autorització no surt' );
		$this->assertTrue( envelat_loan_step( $loan, 'approve' ) );
		$this->assertTrue( envelat_loan_step( $loan, 'out' ) );
		$this->assertSame( 1, envelat_item_free( $item ) );
		$this->assertTrue( envelat_loan_step( $loan, 'damaged', 'cable trencat' ) );
		$this->assertSame( 'returned', envelat_loan( $loan )['status'] );
		$this->assertSame( 1, envelat_item_available( $item ), 'el malmès deixa de comptar' );
		$this->assertSame( 1, envelat_item_free( $item ) );
	}

	public function test_the_rules_of_each_item_are_respected(): void {
		$free = $this->item( array( 'counting' => 'lot', 'quantity' => '1', 'loan' => 'free', 'max_days' => '2' ), 'Cable' );
		$this->assertSame( 0, $this->loan( $free, array( 'to' => '2030-05-09' ) ), 'massa dies' );
		$this->assertSame( 0, $this->loan( $free, array( 'qty' => '2' ) ), 'no n\'hi ha tants' );
		$this->assertSame( 'approved', envelat_loan( $this->loan( $free ) )['status'] );
		$this->assertSame( 0, $this->loan( $free ), 'ja està demanat per a aquells dies' );
		$this->assertSame( 0, $this->loan( $this->item( array( 'counting' => 'lot', 'quantity' => '1', 'loan' => 'no' ), 'Taula' ) ) );
		$outsider = (int) wp_insert_user( array( 'user_login' => 'x' . wp_rand(), 'user_pass' => 'x', 'role' => 'subscriber' ) );
		$this->assertSame( 0, $this->loan( $this->item( array( 'counting' => 'lot', 'quantity' => '9' ), 'Cadira' ), array( 'who' => $outsider ) ), 'només l\'equip' );
	}

	public function test_a_loan_counts_against_an_event_on_the_same_days(): void {
		$item = $this->item( array( 'counting' => 'lot', 'quantity' => '1', 'loan' => 'free' ) );
		$this->loan( $item );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Cine' ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => '2030-05-05T18:00', 'end' => '2030-05-05T20:00', 'budget' => array( array( 'service' => $item, 'qty' => '1' ) ), 'no_event' => true ) );
		$this->assertStringContainsString( 'Projector', implode( ' ', envelat_material_clashes( $id ) ) );
	}
}
