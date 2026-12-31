<?php
class PromotionTest extends Envelat_TestCase {

	private function day( int $offset ): string {
		return current_datetime()->modify( "$offset days" )->format( 'Y-m-d' );
	}

	private function proposal( array $input ): int {
		wp_set_current_user( 1 );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat' ) );
		return $id;
	}

	public function test_the_usual_list_gets_dates_counting_back_from_the_event(): void {
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), array( 'promo_material' => "Cartell | A3, PDF | 21\nLogos | PNG", 'promo_channels' => "Web | 14\nVigília | 1" ) ) );
		$id = $this->proposal( array( 'start' => $this->day( 40 ) . 'T20:00', 'promo_usual' => '1' ) );
		$material = envelat_dossier_get( $id, 'material' );
		$this->assertSame( array( 'Cartell', 'Logos' ), array_column( $material, 'name' ) );
		$this->assertSame( array( $this->day( 19 ), '' ), array_column( $material, 'due' ) );
		$this->assertSame( array( $this->day( 26 ), $this->day( 39 ) ), array_column( envelat_dossier_get( $id, 'channels' ), 'date' ) );
		// Tornar-la a afegir no en duplica cap.
		envelat_dossier_save( $id, array( 'promo_usual' => '1' ) );
		$this->assertCount( 2, envelat_dossier_get( $id, 'material' ) );
	}

	public function test_a_deadline_already_gone_leaves_two_days_of_margin(): void {
		$this->assertSame( $this->day( 2 ), envelat_promo_date( $this->day( 5 ), 30 ) );
		$this->assertSame( $this->day( 1 ), envelat_promo_date( $this->day( 1 ), 30 ) );
		$this->assertSame( '', envelat_promo_date( '', 30 ) );
	}

	public function test_what_is_late_shows_up_and_can_be_copied_to_ask_for_it(): void {
		$id = $this->proposal(
			array(
				'start'    => $this->day( 20 ) . 'T20:00',
				'material' => array(
					array( 'name' => 'Cartell <b>gran', 'format' => 'A3', 'due' => $this->day( -1 ), 'state' => 'asked', 'organiser' => '1' ),
					array( 'name' => 'Fotos', 'due' => $this->day( 2 ), 'state' => 'pending', 'organiser' => '1' ),
					array( 'name' => 'Rebut', 'due' => $this->day( -3 ), 'state' => 'received' ),
					array( 'name' => '' ),
				),
				'channels' => array( array( 'name' => 'Butlletí', 'date' => $this->day( 0 ) ), array( 'name' => 'Premsa', 'date' => $this->day( -2 ), 'done' => '1' ) ),
			)
		);
		$this->assertCount( 3, envelat_dossier_get( $id, 'material' ) );
		$missing = implode( ' / ', envelat_dossier_missing( $id ) );
		foreach ( array( '1 material is past its deadline', '1 material is due in the next days', '1 publication is pending' ) as $piece ) {
			$this->assertStringContainsString( $piece, $missing, $piece );
		}
		$message = envelat_promo_message( $id );
		$this->assertStringContainsString( 'Cartell gran (A3)', $message );
		$this->assertStringContainsString( 'Fotos', $message );
		$this->assertStringNotContainsString( 'Rebut', $message );
		ob_start();
		envelat_promo_page();
		$page = ob_get_clean();
		$this->assertStringContainsString( 'Butlletí', $page );
		$this->assertStringContainsString( 'Cartell gran', $page );
		// El que ja està fet també hi surt, amb el seu estat.
		$this->assertStringContainsString( 'Premsa', $page );
	}
}
