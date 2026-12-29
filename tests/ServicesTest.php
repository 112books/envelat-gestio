<?php
class ServicesTest extends Envelat_TestCase {

	private function service( string $name, array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'post_title' => $name ) );
		envelat_service_save( $id, $input );
		return $id;
	}

	private function dossier( array $input, string $title = 'Fira' ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
		envelat_dossier_save( $id, $input + array( 'no_event' => true ) );
		return $id;
	}

	public function test_prices_are_written_any_usual_way(): void {
		$this->assertSame( array( 1250, 1250, 120000, 0, 0 ), array_map( 'envelat_cents', array( '12,50', '12.50 €', '1.200', '', 'abc' ) ) );
		$this->assertSame( number_format_i18n( 1200, 2 ), envelat_money( 120000 ) );
	}

	public function test_the_budget_takes_prices_from_the_catalogue_and_only_adds_what_is_not_included(): void {
		$sound = $this->service( 'Tècnic de so', array( 'price' => '25', 'unit' => 'hour' ) );
		$chair = $this->service( 'Cadires', array( 'price' => '1', 'included' => '1' ) );
		$id    = $this->dossier( array( 'budget' => array(
			array( 'service' => $sound, 'qty' => '4', 'price' => '', 'text' => '' ),
			array( 'service' => $chair, 'qty' => '50', 'price' => '', 'text' => '' ),
			array( 'service' => 0, 'qty' => '2', 'price' => '10,50', 'text' => 'Gel <b>' ),
			array( 'service' => 0, 'qty' => '', 'price' => '', 'text' => '' ),
		), 'vat' => '21', 'deposit' => '100' ) );
		$budget = envelat_budget( $id );
		$this->assertCount( 3, $budget['lines'] );
		$this->assertSame( 'Tècnic de so', $budget['lines'][0]['text'] );
		$this->assertSame( 12100, $budget['base'], '4 x 25 + 2 x 10,50; les cadires incloses no sumen' );
		$this->assertSame( 2541, $budget['vat'] );
		$this->assertSame( 14641, $budget['total'] );
		$this->assertSame( 10000, $budget['deposit'] );
		$this->assertStringNotContainsString( '<b>', $budget['lines'][2]['text'] );
		envelat_service_save( $sound, array( 'price' => '99' ) );
		$this->assertSame( 12100, envelat_budget( $id )['base'], 'un canvi de tarifa no toca pressupostos fets' );
		$page = envelat_budget_print_html( $id );
		foreach ( array( 'Tècnic de so', number_format_i18n( 146.41, 2 ), 'Included', 'Deposit' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
	}

	public function test_two_events_cannot_take_more_material_than_there_is(): void {
		$proj = $this->service( 'Projector', array( 'stock' => '1' ) );
		$line = array( array( 'service' => $proj, 'qty' => '1' ) );
		$a    = $this->dossier( array( 'phase' => 'acceptat', 'start' => '2030-05-04T18:00', 'end' => '2030-05-04T20:00', 'budget' => $line ), 'Cine' );
		$b    = $this->dossier( array( 'start' => '2030-05-04T19:00', 'budget' => $line ), 'Xerrada' );
		$this->assertStringContainsString( 'Projector', implode( ' ', envelat_dossier_missing( $b ) ) );
		envelat_dossier_save( $b, array( 'start' => '2030-05-05T19:00' ) );
		$this->assertStringNotContainsString( 'Projector', implode( ' ', envelat_dossier_missing( $b ) ) );
		envelat_dossier_save( $b, array( 'start' => '2030-05-04T19:00', 'phase' => 'cancellat' ) );
		$this->assertSame( array(), envelat_material_clashes( $b ) );
	}

	public function test_usual_services_are_added_once_and_providers_show_on_the_day(): void {
		$this->assertGreaterThan( 8, envelat_services_seed() );
		$this->assertSame( 0, envelat_services_seed() );
		$who = envelat_person_save( array( 'name' => 'So Barri', 'kind' => 'supplier', 'phone' => '600 111 222' ) );
		$srv = $this->service( 'So extern', array( 'provider' => (string) $who ) );
		$id  = $this->dossier( array( 'phase' => 'acceptat', 'start' => current_datetime()->format( 'Y-m-d' ) . 'T20:00', 'budget' => array( array( 'service' => $srv, 'qty' => '1' ) ) ) );
		$this->assertSame( array( $who ), envelat_dossier_providers( $id ) );
		$this->assertStringContainsString( 'So Barri', envelat_day_event( $id ) );
		ob_start();
		envelat_budget_box( get_post( $id ) );
		$box = ob_get_clean();
		foreach ( array( 'envelat_d[budget]', 'So extern', 'envelat_budget' ) as $piece ) {
			$this->assertStringContainsString( $piece, $box, $piece );
		}
	}

	public function test_only_editors_change_prices(): void {
		$id = $this->service( 'Sala', array( 'price' => '10' ) );
		wp_set_current_user( wp_insert_user( array( 'user_login' => 's' . wp_rand(), 'user_pass' => 'x', 'role' => 'subscriber' ) ) );
		envelat_service_save( $id, array( 'price' => '0' ) );
		$this->assertSame( '1000', get_post_meta( $id, 'envelat_s_price', true ) );
	}
}
