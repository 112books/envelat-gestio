<?php

class ServiceOriginTest extends Envelat_TestCase {

	private function service( string $name, array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_service', 'post_status' => 'publish', 'post_title' => $name ) );
		envelat_service_save( $id, $input );
		return $id;
	}

	private function out( callable $print ): string {
		ob_start();
		$print();
		return (string) ob_get_clean();
	}

	public function test_own_and_external_are_told_apart_everywhere(): void {
		wp_set_current_user( 1 );
		$tech  = $this->service( 'Tècnic de la casa', array( 'price' => '20', 'external' => '0' ) );
		$clean = $this->service( 'Neteja', array( 'price' => '50', 'external' => '1' ) );

		$this->assertSame( 'Our own', $this->out( static fn() => envelat_service_column( 'envelat_origin', $tech ) ) );
		$this->assertSame( 'External', $this->out( static fn() => envelat_service_column( 'envelat_origin', $clean ) ) );

		$dossier = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $dossier, array( 'budget' => array( array( 'service' => $tech, 'qty' => '2' ), array( 'service' => $clean, 'qty' => '1' ) ) ) );
		$this->assertSame( array( 'own' => 4000, 'external' => 5000 ), envelat_budget_by_origin( $dossier ) );

		$box = $this->out( static fn() => envelat_budget_box( get_post( $dossier ) ) );
		$this->assertMatchesRegularExpression( '/<optgroup label="Our own">(?:(?!<\/optgroup>).)*Tècnic de la casa/s', $box );
		$this->assertMatchesRegularExpression( '/<optgroup label="External suppliers">(?:(?!<\/optgroup>).)*Neteja/s', $box );
	}

	public function test_the_list_can_be_filtered_by_who_provides_it(): void {
		$this->assertSame( array( array( 'key' => 'envelat_s_external', 'value' => '1' ) ), envelat_service_origin_query( 'external' ) );
		$this->assertSame( array( array( 'key' => 'envelat_s_external', 'compare' => 'NOT EXISTS' ) ), envelat_service_origin_query( 'own' ) );
		$this->assertSame( array(), envelat_service_origin_query( '' ) );
	}
}
