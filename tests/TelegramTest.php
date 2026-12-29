<?php
class TelegramTest extends Envelat_TestCase {

	private array $calls = array();

	protected function setUp(): void {
		parent::setUp();
		$this->calls = array();
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake' ), 10 );
		parent::tearDown();
	}

	public function fake( $pre, array $args, string $url ) {
		$method        = basename( $url );
		$this->calls[] = array( $method, $args['body'] ?? array() );
		$results       = array(
			'createForumTopic' => array( 'message_thread_id' => 77 ),
			'getUpdates'       => array( array( 'my_chat_member' => array( 'chat' => array( 'id' => -100123, 'title' => 'Equip', 'type' => 'supergroup', 'is_forum' => true ) ) ) ),
		);
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( array( 'ok' => true, 'result' => $results[ $method ] ?? true ) ) );
	}

	private function dossier( array $input ): int {
		$id = wp_insert_post( array( 'post_type' => 'envelat_dossier', 'post_status' => 'publish', 'post_title' => 'Fira' ) );
		envelat_dossier_save( $id, $input + array( 'phase' => 'acceptat', 'start' => current_datetime()->format( 'Y-m-d' ) . 'T18:00', 'no_event' => true ) );
		return $id;
	}

	private function on(): void {
		update_option( 'envelat_settings', array( 'telegram_token' => '1:abc', 'telegram_chat' => '-100123', 'telegram_from' => 150 ) );
	}

	private function op( string $type, array $data = array() ): array {
		return array( 'id' => wp_generate_uuid4(), 'type' => $type ) + $data;
	}

	public function test_it_is_off_without_settings_and_big_events_are_on_by_default(): void {
		$big = $this->dossier( array( 'expected' => '300' ) );
		$this->assertFalse( envelat_telegram_on( $big ), 'sense configurar' );
		$this->on();
		$this->assertTrue( envelat_telegram_on( $big ) );
		$small = $this->dossier( array( 'expected' => '20' ) );
		$this->assertFalse( envelat_telegram_on( $small ) );
		envelat_dossier_save( $small, array( 'telegram' => '1' ) );
		$this->assertTrue( envelat_telegram_on( $small ) );
		envelat_dossier_save( $big, array( 'telegram' => '0' ) );
		$this->assertFalse( envelat_telegram_on( $big ) );
	}

	public function test_arrivals_and_the_day_go_to_one_topic_without_private_data(): void {
		$this->on();
		$id = $this->dossier( array( 'expected' => '300', 'contact' => 'Org 600999888' ) );
		$op = $this->op( 'arrive', array( 'on' => true, 'time' => '17:02' ) );
		envelat_day_apply( $id, array( $op ) );
		envelat_day_apply( $id, array( $op ) );
		envelat_day_apply( $id, array( $this->op( 'incident', array( 'kind' => 'Sound', 'text' => 'No sona', 'time' => '18:10' ) ), $this->op( 'count', array( 'what' => 'attendees', 'delta' => 1 ) ) ) );
		$methods = array_column( $this->calls, 0 );
		$this->assertSame( array( 'createForumTopic', 'sendMessage', 'sendMessage' ), $methods, 'un sol tema; el toc repetit no es torna a dir' );
		$this->assertSame( 77, $this->calls[2][1]['message_thread_id'] );
		$this->assertStringContainsString( '17:02', $this->calls[1][1]['text'] );
		$this->assertStringContainsString( 'No sona', $this->calls[2][1]['text'] );
		$this->assertStringNotContainsString( '600999888', wp_json_encode( $this->calls ) );
		$this->assertSame( array( 1 => '17:02' ), envelat_day_state( $id )['arrived'] );
		$this->assertStringContainsString( 'data-arrive', envelat_day_event( $id ) );
	}

	public function test_the_token_is_kept_hidden_and_the_group_is_found(): void {
		$saved = envelat_gestio_apply_settings( array(), array( 'telegram_token' => '1:abc', 'telegram_chat' => '', 'telegram_from' => '150' ) );
		$this->assertSame( '-100123', $saved['telegram_chat'] );
		$again = envelat_gestio_apply_settings( $saved, array( 'telegram_token' => '', 'telegram_chat' => '-100123' ) );
		$this->assertSame( '1:abc', $again['telegram_token'], 'buit no l\'esborra' );
		update_option( 'envelat_settings', $again );
		ob_start();
		envelat_telegram_settings();
		$this->assertStringNotContainsString( '1:abc', ob_get_clean() );
	}
}
