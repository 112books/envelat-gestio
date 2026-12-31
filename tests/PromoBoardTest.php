<?php
class PromoBoardTest extends Envelat_TestCase {

	private function day( int $offset ): string {
		return current_datetime()->modify( "$offset days" )->format( 'Y-m-d' );
	}

	private function proposal( string $title, array $input ): int {
		wp_set_current_user( 1 );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat', 'no_event' => true ) );
		return $id;
	}

	private function page(): string {
		ob_start();
		envelat_promo_page();
		return (string) ob_get_clean();
	}

	public function test_each_upcoming_event_shows_all_its_promotion_and_its_state(): void {
		envelat_register_service_types();
		$service = wp_insert_post( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'post_title' => 'Repartiment de cartells' ) );
		wp_set_object_terms( $service, 'Publicity', 'envelat_service_type' );
		$id = $this->proposal(
			'Nit de titelles',
			array(
				'start'    => $this->day( 20 ) . 'T20:00',
				'material' => array( array( 'name' => 'Cartell', 'state' => 'received' ), array( 'name' => 'Fotos', 'state' => 'pending' ) ),
				'channels' => array( array( 'name' => 'Butlletí', 'date' => $this->day( 5 ), 'done' => '1' ), array( 'name' => 'Premsa', 'date' => $this->day( 6 ) ) ),
				'budget'   => array( array( 'service' => $service, 'qty' => '1' ) ),
			)
		);
		$this->proposal( 'Ja passat', array( 'start' => $this->day( -3 ) . 'T20:00', 'material' => array( array( 'name' => 'Antic' ) ) ) );
		$page = $this->page();
		foreach ( array( 'Nit de titelles', 'Cartell', 'Fotos', 'Butlletí', 'Premsa', 'Repartiment de cartells', '1 of 2 received', '1 of 2 published' ) as $text ) {
			$this->assertStringContainsString( $text, $page, $text );
		}
		$this->assertStringNotContainsString( 'Ja passat', $page );
		envelat_promo_quick( $id, array( 1 => 'asked' ), array( 1 ) );
		$this->assertSame( array( 'received', 'asked' ), array_column( envelat_dossier_get( $id, 'material' ), 'state' ) );
		$this->assertSame( array( false, true ), array_column( envelat_dossier_get( $id, 'channels' ), 'done' ) );
	}
}
