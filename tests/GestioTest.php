<?php
class GestioTest extends Envelat_TestCase {

	public function test_management_settings_are_saved_from_the_agenda_form(): void {
		envelat_apply_setup( array( 'text_privacy' => 'Avís', 'brand_theme' => 'dark', 'delete_people_data' => '1' ) );
		$this->assertSame( 'Avís', envelat_setting( 'text_privacy' ) );
		$this->assertSame( 'dark', envelat_setting( 'brand_theme' ) );
		$this->assertTrue( (bool) get_option( 'envelatgestio_delete' ) );
	}

	public function test_the_settings_page_shows_the_management_sections(): void {
		require_once ABSPATH . 'wp-admin/includes/template.php';
		ob_start();
		envelat_setup_page();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'envelat[text_privacy]', $html );
		$this->assertStringContainsString( 'envelat_logo', $html );
		$this->assertSame( 1, substr_count( $html, 'name="envelat[contact_email]"' ) );
	}

	public function test_uninstall_keeps_events_and_deletes_people_only_when_asked(): void {
		defined( 'WP_UNINSTALL_PLUGIN' ) || define( 'WP_UNINSTALL_PLUGIN', 'envelat-gestio/envelat-gestio.php' );
		$event  = $this->event( array( 'envelat_start' => '2027-01-09 19:00' ) );
		$person = envelat_person_save( array( 'name' => 'Anna', 'email' => 'anna@example.org', 'kind' => 'client' ) );
		delete_option( 'envelatgestio_delete' );
		require dirname( __DIR__ ) . '/uninstall.php';
		$this->assertNotNull( get_post( $person ) );
		update_option( 'envelatgestio_delete', true );
		require dirname( __DIR__ ) . '/uninstall.php';
		wp_cache_flush();
		$this->assertNull( get_post( $person ) );
		$this->assertNotNull( get_post( $event ) );
	}
}
