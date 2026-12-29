<?php
if ( ! class_exists( 'GCWP_API' ) ) {
	/** Doble del connector d'estadístiques. */
	class GCWP_API {
		public static array $hits = array();
		public static bool $on = true;
		public static int $calls = 0;
		public function is_configured() {
			return self::$on;
		}
		public function get_hits( $period = 'week', $limit = 15 ) {
			++self::$calls;
			return array( 'hits' => self::$hits );
		}
	}
}

class VisitsTest extends Envelat_TestCase {

	private function published(): int {
		delete_transient( 'envelat_visits' );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => '2027-03-01T18:00', 'no_event' => true ) );
		envelat_publish( $id );
		return $id;
	}

	public function test_the_promotion_box_shows_the_visits_of_the_public_page(): void {
		$id   = $this->published();
		$path = wp_parse_url( get_permalink( envelat_published( $id ) ), PHP_URL_PATH ) ?: '/';
		GCWP_API::$hits = array( array( 'path' => '/altra/', 'count' => 9 ), array( 'path' => $path, 'count' => 42 ) );
		GCWP_API::$calls = 0;
		$this->assertStringContainsString( '42', envelat_visits_line( $id ) );
		envelat_visits_line( $id );
		$this->assertSame( 1, GCWP_API::$calls, 'una sola consulta per hora' );
		delete_transient( 'envelat_visits' );
		GCWP_API::$hits = array();
		$this->assertStringContainsString( 'not among', envelat_visits_line( $id ) );
	}

	public function test_nothing_is_said_without_the_plugin_set_up_or_a_public_page(): void {
		GCWP_API::$on = false;
		$this->assertSame( '', envelat_visits_line( $this->published() ) );
		GCWP_API::$on = true;
		$draft = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Idea' ) );
		$this->assertSame( '', envelat_visits_line( $draft ) );
	}
}
