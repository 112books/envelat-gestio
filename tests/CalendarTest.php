<?php
class CalendarTest extends Envelat_TestCase {

	private function proposal( string $title, string $phase, int $room, string $day, string $from = '18:00' ): void {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => $title ) );
		envelat_dossier_save( $id, array( 'phase' => $phase, 'start' => "{$day}T$from", 'end' => "{$day}T23:00", 'spaces' => array( $room ), 'no_event' => true ) );
	}

	public function test_the_month_shows_every_live_proposal_overlaps_and_holidays(): void {
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), array( 'custom_days' => '03-19 | Festa de l\'entitat' ) ) );
		$room = wp_insert_term( 'Sala u', 'envelat_space' )['term_id'];
		$this->proposal( 'Acceptada', 'acceptat', $room, '2031-03-05' );
		$this->proposal( 'Només proposada', 'proposta', $room, '2031-03-05', '19:00' );
		$this->proposal( 'Sola', 'valoracio', $room, '2031-03-12' );
		$this->proposal( 'Rebutjada', 'rebutjat', $room, '2031-03-12' );
		$_GET = array( 'month' => '2031-03' );
		ob_start();
		envelat_calendar_page();
		$page = ob_get_clean();
		$_GET = array();
		foreach ( array( 'Acceptada', 'Només proposada', 'Sola', 'Festa de l&#039;entitat', 'Sala u' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
		$this->assertStringNotContainsString( 'Rebutjada', $page );
		$this->assertSame( 2, substr_count( $page, 'class="clash"' ), 'només les dues del dia 5' );
		$this->assertStringContainsString( 'class="day holiday"', $page );
	}
}
