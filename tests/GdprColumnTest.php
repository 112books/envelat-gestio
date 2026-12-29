<?php
class GdprColumnTest extends Envelat_TestCase {

	private function column( int $id ): string {
		ob_start();
		envelat_person_column( 'envelat_status', $id );
		return ob_get_clean();
	}

	public function test_the_list_says_whether_and_when_gdpr_was_accepted(): void {
		$person = envelat_person_save( array( 'name' => 'Anna', 'email' => 'anna@example.org' ) );
		$columns = envelat_person_columns( array( 'cb' => '' ) );
		$this->assertStringContainsString( 'GDPR', $columns['envelat_status'] );
		$this->assertStringContainsString( 'Not accepted yet', $this->column( $person ) );
		envelat_record_add( $person, array(), true );
		$today = wp_date( get_option( 'date_format' ) );
		$this->assertStringContainsString( 'Accepted', $this->column( $person ) );
		$this->assertStringContainsString( $today, $this->column( $person ) );
		envelat_record_add( $person, array( 'withdraw' => true ), true );
		$this->assertStringContainsString( 'Consent withdrawn', $this->column( $person ) );
	}

	public function test_the_person_screen_shows_the_history(): void {
		$person = envelat_person_save( array( 'name' => 'Bel', 'email' => 'bel@example.org' ) );
		ob_start();
		envelat_gdpr_box( get_post( $person ) );
		$this->assertStringContainsString( 'Email the link', ob_get_clean() );
		envelat_record_add( $person, array( 'contact' => true ), false );
		ob_start();
		envelat_gdpr_box( get_post( $person ) );
		$box = ob_get_clean();
		foreach ( array( 'Accepted', 'without an email code', 'future projects: yes' ) as $piece ) {
			$this->assertStringContainsString( $piece, $box, $piece );
		}
	}

	public function test_management_screens_are_explained(): void {
		$texts = envelat_screen_texts();
		foreach ( array( 'edit-envelat_person', 'envelat_person', 'edit-envelat_dossier', 'envelat_dossier', 'envelat-occupancy', 'envelat-team', 'envelat-import-nau' ) as $key ) {
			$this->assertNotEmpty( $texts[ $key ] ?? '', $key );
		}
	}
}
