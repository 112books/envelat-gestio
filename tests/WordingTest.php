<?php
class WordingTest extends Envelat_TestCase {

	private function proposal( string $phase ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $phase ) );
		envelat_dossier_save( $id, array( 'phase' => $phase, 'no_event' => true ) );
		return $id;
	}

	public function test_proposals_are_counted_by_state_not_as_published(): void {
		wp_set_current_user( 1 );
		$this->proposal( 'proposta' );
		$this->proposal( 'acceptat' );
		$this->proposal( 'rebutjat' );
		$views = envelat_dossier_views( array( 'all' => '<a>All</a>', 'publish' => '<a>Published</a>', 'trash' => '<a>Trash</a>' ) );
		$this->assertSame( array( 'all', 'pending', 'approved', 'discarded', 'trash' ), array_keys( $views ) );
		$this->assertStringContainsString( '(1)', $views['approved'] );
		$this->assertStringContainsString( 'envelat_state=discarded', $views['discarded'] );
	}

	public function test_internal_things_are_saved_not_published(): void {
		$this->assertSame( 'Save', envelat_internal_word( 'Publish', 'Publish' ) );
		$this->assertSame( 'Saved', envelat_internal_word( 'Published', 'Published' ) );
		$this->assertSame( 'Trash', envelat_internal_word( 'Trash', 'Trash' ) );
		$this->assertArrayNotHasKey( 'publish', envelat_internal_views( array( 'all' => 'a', 'publish' => 'b' ) ) );
	}
}
