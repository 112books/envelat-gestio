<?php

class MaterialTest extends Envelat_TestCase {

	private array $mails = array();

	protected function setUp(): void {
		parent::setUp();
		$this->mails = array();
		add_filter( 'pre_wp_mail', array( $this, 'catch_mail' ), 10, 2 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'catch_mail' ) );
		delete_option( 'envelat_material_preferred' );
		delete_option( 'envelat_material_custom' );
		parent::tearDown();
	}

	public function catch_mail( $sent, array $mail ) {
		$this->mails[] = $mail;
		return true;
	}

	private function proposal( array $input = array() ): int {
		wp_set_current_user( 1 );
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat' ) );
		return $id;
	}

	public function test_every_sized_piece_says_size_resolution_orientation_and_formats(): void {
		foreach ( envelat_material_catalogue() as $key => $piece ) {
			$spec = envelat_piece_spec( $piece );
			$this->assertNotSame( '', $piece['formats'], $key );
			$this->assertStringContainsString( $piece['formats'], $spec, $key );
			if ( $piece['width'] ) {
				$this->assertMatchesRegularExpression( '/\d+ × \d+ (px|mm) · (\d+ ppi · )?(vertical|horizontal|square) · /', $spec, $key );
			}
		}
		$this->assertSame( '1080 × 1920 px · vertical · JPG, PNG', envelat_piece_spec( envelat_material_catalogue()['instagram_story'] ) );
		$this->assertSame( '297 × 420 mm · 300 ppi · vertical · PDF, JPG', envelat_piece_spec( envelat_material_catalogue()['poster_a3'] ) );
	}

	public function test_ticked_and_custom_pieces_go_to_the_list_once(): void {
		$id    = $this->proposal();
		$input = array(
			'pick'    => array( 'instagram_story', 'poster_a3', 'nope' ),
			'custom'  => array( 'name' => 'Pantalla <b>hall', 'width' => '1600', 'height' => '900', 'unit' => 'px', 'ppi' => '', 'formats' => 'MP4' ),
			'pick_add' => '1',
		);
		envelat_dossier_save( $id, $input );
		envelat_dossier_save( $id, $input );
		$material = envelat_dossier_get( $id, 'material' );
		$this->assertCount( 3, $material );
		$this->assertSame( 'Pantalla hall', $material[2]['name'] );
		$this->assertSame( '1600 × 900 px · horizontal · MP4', $material[2]['format'] );
		// Sense prémer «Afegeix», marcar no fa res.
		$other = $this->proposal( array( 'pick' => array( 'instagram_story' ) ) );
		$this->assertSame( array(), envelat_dossier_get( $other, 'material' ) );
	}

	public function test_the_usual_pieces_are_remembered(): void {
		$this->proposal( array( 'pick' => array( 'poster_a3' ), 'custom' => array( 'name' => 'Banderola', 'width' => '800', 'height' => '2000', 'unit' => 'mm', 'ppi' => '150', 'formats' => 'PDF' ), 'pick_add' => '1', 'pick_remember' => '1' ) );
		$this->assertContains( 'poster_a3', envelat_material_preferred() );
		$custom = array_filter( envelat_material_catalogue(), static fn( $p ) => 'Banderola' === $p['name'] );
		$this->assertCount( 1, $custom );
	}

	public function test_the_request_is_emailed_and_marked_as_asked(): void {
		$id = $this->proposal( array( 'pick' => array( 'instagram_story' ), 'pick_add' => '1' ) );
		$this->assertFalse( envelat_material_send( $id, 'no és un correu', 'Hola' ) );
		$this->assertTrue( envelat_material_send( $id, 'organitzacio@example.org', '' ) );
		$this->assertCount( 1, $this->mails );
		$this->assertStringContainsString( 'Fira', $this->mails[0]['subject'] );
		$this->assertStringContainsString( '1080', $this->mails[0]['message'] );
		$this->assertSame( 'asked', envelat_dossier_get( $id, 'material' )[0]['state'] );
		$this->assertSame( 'organitzacio@example.org', get_post_meta( $id, 'envelat_d_asked', true )['to'] );
	}

	public function test_saving_never_sends_on_its_own(): void {
		$this->proposal( array( 'send_request' => '1', 'request_to' => 'algu@example.org', 'pick' => array( 'poster_a3' ), 'pick_add' => '1' ) );
		$this->assertSame( array(), $this->mails );
	}
}
