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

	public function test_own_and_community_events_are_told_apart(): void {
		$room = wp_insert_term( 'Sala u', 'envelat_space' )['term_id'];
		$id   = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Del col·lectiu' ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => '2031-03-05T18:00', 'spaces' => array( $room ), 'origin' => 'community' ) );
		$this->proposal( 'Nostra', 'acceptat', $room, '2031-03-12' );
		$items = array_column( envelat_calendar_items( '2031-03-01', '2031-03-31' ), 'origin', 'title' );
		$this->assertSame( array( 'Del col·lectiu' => 'community', 'Nostra' => 'own' ), $items );
		$this->assertSame( 'community', envelat_publish_data( $id )['origin'] );
		$this->assertSame( 'community', get_post_meta( envelat_publish( $id ), 'envelat_origin', true ) );
		$_GET = array( 'month' => '2031-03' );
		ob_start();
		envelat_calendar_page();
		$page = ob_get_clean();
		$_GET = array();
		$this->assertStringContainsString( 'class="booked community"', $page );
		$this->assertStringContainsString( 'Organisations, groups and residents', $page );
	}
}
