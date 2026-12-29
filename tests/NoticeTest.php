<?php
class NoticeTest extends Envelat_TestCase {

	private function day( int $offset ): string {
		return current_datetime()->modify( "$offset days" )->format( 'Y-m-d' );
	}

	private function dossier( array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat', 'no_event' => true ) );
		return $id;
	}

	protected function setUp(): void {
		parent::setUp();
		wp_set_current_user( 1 );
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), array( 'notice_on' => true, 'notice_general' => array() ) ) );
	}

	private function banner(): string {
		ob_start();
		envelat_notice_print();
		return (string) ob_get_clean();
	}

	public function test_loading_is_kept_clean(): void {
		$id   = $this->dossier( array( 'load' => array( 'zone' => ' Porta <b>del carrer', 'in_from' => $this->day( 1 ) . 'T08:00', 'in_to' => 'demà', 'out_from' => '', 'out_to' => '', 'permits' => "Gual\nGuàrdia urbana" ) ) );
		$load = envelat_dossier_get( $id, 'load' );
		$this->assertSame( 'Porta del carrer', $load['zone'] );
		$this->assertSame( $this->day( 1 ) . ' 08:00', $load['in_from'] );
		$this->assertArrayNotHasKey( 'in_to', $load );
		$this->assertStringContainsString( 'Porta del carrer', envelat_load_screen( $id ) );
		$this->assertSame( '', envelat_load_screen( $this->dossier( array() ) ) );
	}

	public function test_only_accepted_events_with_a_notice_are_announced(): void {
		$notice = array( 'fixed' => array( 'id', 'inventat' ), 'text' => 'Entreu per la porta B', 'days' => '3', 'name' => '1' );
		$this->dossier( array( 'start' => $this->day( 2 ) . 'T18:00', 'notice' => $notice ) );
		$this->dossier( array( 'start' => $this->day( 2 ) . 'T18:00', 'notice' => array( 'text' => 'Proposta' ), 'phase' => 'proposta' ) );
		$this->dossier( array( 'start' => $this->day( -5 ) . 'T18:00', 'notice' => array( 'text' => 'Passat' ) ) );
		$found = envelat_notices();
		$this->assertCount( 1, $found );
		$this->assertSame( $this->day( -1 ), $found[0]['from'] );
		$this->assertSame( $this->day( 2 ), $found[0]['to'] );
		$this->assertSame( 'Fira', $found[0]['name'] );
		$this->assertCount( 2, $found[0]['lines'] );
		$banner = $this->banner();
		$this->assertStringContainsString( 'Entreu per la porta B', $banner );
		$this->assertStringContainsString( 'role="region"', $banner );
		$this->assertStringNotContainsString( 'Proposta', $banner );
	}

	public function test_future_notices_travel_hidden_so_that_cached_pages_stay_right(): void {
		$this->dossier( array( 'start' => $this->day( 20 ) . 'T18:00', 'notice' => array( 'text' => 'Més endavant', 'days' => '1' ) ) );
		$this->assertMatchesRegularExpression( '/data-from="' . $this->day( 19 ) . '"[^>]*hidden/', $this->banner() );
	}

	public function test_the_text_stays_readable_on_an_orange_brand(): void {
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), array( 'brand_color' => '#e75112' ) ) );
		$this->dossier( array( 'start' => $this->day( 0 ) . 'T18:00', 'notice' => array( 'text' => 'Obres' ) ) );
		$this->assertStringContainsString( '--notice:#e75112;--on-notice:#000000', $this->banner() );
	}

	public function test_nothing_shows_while_switched_off_and_the_general_notice_works(): void {
		$general = envelat_gestio_apply_settings( array(), array( 'notice_on' => '1', 'notice_general' => array( 'fixed' => array( 'closed' ), 'text' => '', 'from' => $this->day( 0 ), 'to' => $this->day( 1 ) ) ) );
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), $general ) );
		$this->assertStringContainsString( envelat_notice_fixed()['closed'], $this->banner() );
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), array( 'notice_on' => false ) ) );
		$this->assertSame( '', $this->banner() );
	}

	public function test_chairs_say_how_many_and_who(): void {
		$id = $this->dossier( array( 'load' => array( 'chairs' => '80', 'chairs_who' => 'Ho fa l’organitzador' ) ) );
		$this->assertStringContainsString( '80 · Ho fa l’organitzador', envelat_load_screen( $id ) );
		$this->assertSame( array(), envelat_dossier_get( $this->dossier( array( 'load' => array( 'chairs' => '0' ) ) ), 'load' ) ?: array() );
	}

	public function test_weather_alerts_pop_up_only_when_asked_for(): void {
		$forecast = fn() => array( $this->day( 1 ) => array( 'code' => 95, 'min' => 4, 'max' => 9, 'rain' => 90, 'mm' => 40, 'gust' => 95 ) );
		add_filter( 'envelat_notice_forecast', $forecast );
		$this->assertSame( array(), envelat_notices() );
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), array( 'notice_weather' => true ) ) );
		$found = envelat_notices();
		remove_filter( 'envelat_notice_forecast', $forecast );
		$this->assertCount( 1, $found );
		$this->assertSame( array( $this->day( 0 ), $this->day( 1 ) ), array( $found[0]['from'], $found[0]['to'] ) );
		$this->assertStringContainsString( 'not an official warning', $found[0]['lines'][0] );
	}
}
