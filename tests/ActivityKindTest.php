<?php
class ActivityKindTest extends Envelat_TestCase {

	public function test_the_kind_of_activity_reaches_the_public_event_and_gaps_say_how_to_fill_them(): void {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		ob_start();
		envelat_dossier_box( get_post( $id ) );
		$box = ob_get_clean();
		$this->assertStringContainsString( 'taxonomy=envelat_space', $box, 'sense sales, on crear-les' );
		$this->assertStringContainsString( 'taxonomy=envelat_type', $box );
		$type = wp_insert_term( 'Teatre', 'envelat_type' )['term_id'];
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => '2027-03-01T18:00', 'type' => (string) $type, 'no_event' => true ) );
		$event = envelat_publish( $id );
		$this->assertSame( array( 'Teatre' ), wp_get_object_terms( $event, 'envelat_type', array( 'fields' => 'names' ) ) );
		envelat_dossier_save( $id, array( 'type' => '999999' ) );
		$this->assertSame( '', (string) envelat_dossier_get( $id, 'type' ) );
		envelat_publish( $id );
		$this->assertSame( array( 'Teatre' ), wp_get_object_terms( $event, 'envelat_type', array( 'fields' => 'names' ) ), 'sense tria no s\'esborra el de l\'agenda' );
	}
}
