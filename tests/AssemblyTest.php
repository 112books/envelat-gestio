<?php
class AssemblyTest extends Envelat_TestCase {

	public function test_the_assembly_is_an_optional_step_and_a_rejection_needs_its_reason(): void {
		$this->assertSame( array( 'proposta', 'valoracio', 'assemblea', 'acceptat' ), array_slice( array_keys( envelat_phases() ), 0, 4 ) );
		$this->assertNotContains( 'assemblea', envelat_approved_phases() );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, array( 'phase' => 'rebutjat' ) );
		$this->assertSame( array( 'Rejected without a written reason' ), envelat_dossier_missing( $id ) );
		envelat_dossier_save( $id, array( 'reason' => 'No hi cap al calendari.' ) );
		$this->assertSame( array(), envelat_dossier_missing( $id ) );
	}
}
