<?php
class ServiceTypeTest extends Envelat_TestCase {

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 1 );
		delete_option( 'envelat_service_types_seeded' );
		foreach ( get_terms( array( 'taxonomy' => 'envelat_service_type', 'hide_empty' => false, 'fields' => 'ids' ) ) as $term ) {
			wp_delete_term( $term, 'envelat_service_type' );
		}
	}

	private function types(): array {
		return get_terms( array( 'taxonomy' => 'envelat_service_type', 'hide_empty' => false, 'fields' => 'names' ) );
	}

	public function test_the_usual_types_are_added_once_and_stay_removed(): void {
		envelat_service_types_seed();
		$this->assertCount( 10, $this->types() );
		wp_delete_term( get_term_by( 'name', 'Art', 'envelat_service_type' )->term_id, 'envelat_service_type' );
		envelat_service_types_seed();
		$this->assertCount( 9, $this->types() );
	}

	public function test_only_types_with_services_show_and_the_budget_is_grouped_by_them(): void {
		envelat_service_types_seed();
		$sound = wp_insert_post( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'post_title' => 'Tècnic de so' ) );
		wp_set_object_terms( $sound, 'Sound and light', 'envelat_service_type' );
		ob_start();
		envelat_service_filter( 'envelat_service' );
		$filter = ob_get_clean();
		$this->assertStringContainsString( 'Sound and light', $filter );
		$this->assertStringNotContainsString( 'Decoration', $filter );
		$dossier = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		ob_start();
		envelat_budget_box( get_post( $dossier ) );
		$box = ob_get_clean();
		$this->assertStringContainsString( '<optgroup label="Sound and light · Our own">', $box );
		$this->assertStringNotContainsString( 'Decoration', $box );
	}
}
