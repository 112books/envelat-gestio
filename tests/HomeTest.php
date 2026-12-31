<?php
class HomeTest extends Envelat_TestCase {

	public function test_the_first_entry_explains_how_it_works_and_where_the_calendar_is(): void {
		wp_set_current_user( 1 );
		wp_insert_post( array( 'post_type' => 'envelat_event', 'post_status' => 'publish', 'post_title' => 'Concert' ) );
		ob_start();
		envelat_home_page();
		$page = ob_get_clean();
		foreach ( array( 'page=envelat-calendar', 'post-new.php?post_type=envelat_dossier', 'edit.php?post_type=envelat_event', 'Where the public calendar is' ) as $text ) {
			$this->assertStringContainsString( $text, str_replace( '&#038;', '&', $page ), $text );
		}
	}
}
