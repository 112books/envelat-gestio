<?php
class OrganiserTest extends Envelat_TestCase {

	private function proposal(): int {
		wp_set_current_user( 1 );
		$room = wp_insert_term( 'Sala gran ' . wp_rand(), 'envelat_space' )['term_id'];
		$id   = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira <b>' ) );
		envelat_dossier_save( $id, array( 'phase' => 'acceptat', 'start' => '2031-02-01T18:00', 'end' => '2031-02-01T22:00', 'spaces' => array( $room ), 'proposer' => 'Colla <i>', 'org_email' => 'colla@example.org', 'deposit' => '150', 'load' => array( 'chairs' => '80' ) ) );
		return $id;
	}

	private function document( string $title, string $text, string $kind = 'rules', bool $always = true, string $status = 'publish' ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_document', 'post_status' => $status, 'post_title' => $title, 'post_content' => $text ) );
		envelat_document_meta_save( $id, array( 'kind' => $kind, 'always' => $always ? '1' : '' ) );
		return $id;
	}

	public function test_the_automatic_fields_are_filled_and_escaped(): void {
		$id   = $this->proposal();
		$html = envelat_document_fill( '<p>{event} · {organiser} · {rooms} · {chairs} · {deposit} {nothing}</p>', $id );
		foreach ( array( 'Fira &lt;b&gt;', 'Sala gran', '80', '150', '{nothing}' ) as $piece ) {
			$this->assertStringContainsString( $piece, $html, $piece );
		}
		$this->assertStringNotContainsString( '<i>', $html );
	}

	public function test_the_file_has_the_chosen_published_documents(): void {
		$always = $this->document( 'Normativa', 'Silenci a les {event}' );
		$extra  = $this->document( 'Bar', 'Neveres', 'service', false );
		$this->document( 'Esborrany', 'No ha de sortir', 'rules', true, 'draft' );
		$id = $this->proposal();
		$this->assertContains( $always, envelat_organiser_documents( $id ) );
		$this->assertNotContains( $extra, envelat_organiser_documents( $id ) );
		envelat_dossier_save( $id, array( 'org_docs' => array( $extra ) ) );
		$this->assertSame( array( $extra ), envelat_organiser_documents( $id ) );
	}

	public function test_the_link_only_opens_with_its_token_and_can_be_cancelled(): void {
		$id    = $this->proposal();
		$token = envelat_organiser_link_create( $id );
		$this->assertSame( $id, envelat_organiser_token_dossier( $token ) );
		$this->assertSame( 0, envelat_organiser_token_dossier( $token . 'x' ) );
		$this->assertSame( 0, envelat_organiser_token_dossier( ( $id + 1 ) . substr( $token, strpos( $token, '-' ) ) ) );
		update_post_meta( $id, 'envelat_d_org_expires', time() - 10 );
		$this->assertSame( 0, envelat_organiser_token_dossier( $token ), 'caducat' );
		$token = envelat_organiser_link_create( $id );
		envelat_organiser_link_cancel( $id );
		$this->assertSame( 0, envelat_organiser_token_dossier( $token ) );
	}

	public function test_accepting_needs_name_and_both_boxes_and_keeps_the_text(): void {
		$doc = $this->document( 'Contracte', 'Condicions del primer dia', 'contract' );
		$id  = $this->proposal();
		envelat_dossier_save( $id, array( 'org_docs' => array( $doc ) ) );
		$this->assertNotSame( '', envelat_organiser_accept( $id, array( 'name' => 'Anna', 'terms' => '1' ) ) );
		$this->assertSame( '', envelat_organiser_accept( $id, array( 'name' => 'Anna Roca', 'terms' => '1', 'data' => '1' ) ) );
		$accept = envelat_organiser_accepted( $id );
		$this->assertSame( 'Anna Roca', $accept['name'] );
		$this->assertStringContainsString( 'Condicions del primer dia', $accept['text'] );
		$this->assertTrue( $accept['current'] );
		wp_update_post( array( 'ID' => $doc, 'post_content' => 'Condicions noves' ) );
		$this->assertFalse( envelat_organiser_accepted( $id )['current'] );
	}

	public function test_only_real_pdfs_and_pictures_are_stored_and_privately(): void {
		$id  = $this->proposal();
		$tmp = tempnam( sys_get_temp_dir(), 'e' );
		file_put_contents( $tmp, '<?php echo 1;' );
		$this->assertSame( '', envelat_file_store( $id, $tmp, 'x.pdf', 'signed' ) );
		file_put_contents( $tmp, "%PDF-1.4\nprova" );
		$name = envelat_file_store( $id, $tmp, 'contracte signat.pdf', 'signed' );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{24}\.pdf$/', $name );
		$this->assertFileExists( envelat_private_dir() . "/$name" );
		$this->assertFileExists( envelat_private_dir() . '/.htaccess' );
		envelat_forget_organiser( $id );
		$this->assertFileDoesNotExist( envelat_private_dir() . "/$name" );
		$this->assertSame( '', (string) get_post_meta( $id, 'envelat_d_org_email', true ) );
	}

	public function test_the_page_shows_the_event_the_documents_and_the_money(): void {
		$this->document( 'Normativa de la casa', 'No es fuma.' );
		update_option( 'envelat_settings', array_merge( (array) get_option( 'envelat_settings' ), array( 'payment_info' => "ES00 0000\nConcepte: nom de l'acte" ) ) );
		$id   = $this->proposal();
		$page = envelat_organiser_render( $id, envelat_organiser_link_create( $id ) );
		foreach ( array( 'Normativa de la casa', 'No es fuma.', 'ES00 0000', 'noindex', 'name="terms"', 'name="signed"' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
		$this->assertStringNotContainsString( '<b>', $page );
	}

	public function test_frequent_questions_are_public_and_the_rest_is_not(): void {
		$this->document( 'Puc portar menjar?', 'Sí.', 'faq', false );
		$this->document( 'Normativa interna', 'Privada.' );
		wp_set_current_user( 0 );
		$faq = do_shortcode( '[envelat_faq]' );
		$this->assertStringContainsString( 'Puc portar menjar?', $faq );
		$this->assertStringNotContainsString( 'Privada', $faq );
		$this->assertFalse( get_post_type_object( 'envelat_document' )->public );
	}

	public function test_the_starting_documents_are_drafts_and_made_once(): void {
		wp_set_current_user( 1 );
		$made = envelat_documents_starters();
		$this->assertGreaterThanOrEqual( 6, $made );
		$this->assertSame( 0, envelat_documents_starters() );
		$drafts = get_posts( array( 'post_type' => 'envelat_document', 'post_status' => 'draft', 'numberposts' => -1 ) );
		$this->assertCount( $made, $drafts );
	}

	public function test_the_organiser_sees_taking_down_each_area_to_call_and_each_step(): void {
		$id = $this->proposal();
		envelat_dossier_save( $id, array(
			'teardown_end' => '2031-02-02T12:00',
			'days'         => array( array( 'date' => '2031-02-01', 'setup_from' => '10:00', 'doors' => '17:30', 'start' => '18:00', 'end' => '22:00' ) ),
			'team'         => array( array( 'role' => 'sound', 'who' => '', 'name' => 'Sònia So', 'phone' => '+34 600 111 222' ) ),
		) );
		$page = envelat_organiser_render( $id, envelat_organiser_link_create( $id ) );
		$this->assertSame( 1, substr_count( $page, 'Taking down' ), 'una sola vegada' );
		foreach ( array( 'Taking down', '12:00', 'Sònia So', 'tel:+34600111222', 'wa.me/34600111222', 't.me/+34600111222', 'How your event is going', 'Doors open', 'Pending' ) as $piece ) {
			$this->assertStringContainsString( $piece, $page, $piece );
		}
	}
}
