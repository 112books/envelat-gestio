<?php
/**
 * Seguiment d'un acte en un grup de Telegram amb temes: un tema per acte, obert sol.
 * Un bot no pot crear grups: el grup el prepara una persona, una sola vegada.
 */

defined( 'ABSPATH' ) || exit;

function envelat_telegram_token(): string {
	return defined( 'ENVELAT_TELEGRAM_TOKEN' ) ? (string) ENVELAT_TELEGRAM_TOKEN : (string) envelat_setting( 'telegram_token' );
}

/** A partir de quants assistents previstos s'informa sense haver-ho de marcar. */
function envelat_telegram_from(): int {
	$from = envelat_setting( 'telegram_from' );
	return is_numeric( $from ) ? (int) $from : 150;
}

function envelat_telegram_on( int $id ): bool {
	if ( ! envelat_telegram_token() || ! envelat_setting( 'telegram_chat' ) ) {
		return false;
	}
	$choice = (string) get_post_meta( $id, 'envelat_d_telegram', true );
	return '' !== $choice ? '1' === $choice : (int) envelat_dossier_get( $id, 'expected' ) >= envelat_telegram_from() && envelat_telegram_from() > 0;
}

/** @return mixed el «result» de Telegram, o null si falla. Mai atura res. */
function envelat_telegram_call( string $method, array $body, string $token = '' ): mixed {
	$response = wp_remote_post( 'https://api.telegram.org/bot' . ( $token ?: envelat_telegram_token() ) . "/$method", array( 'timeout' => 5, 'body' => $body ) );
	$data     = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
	return empty( $data['ok'] ) ? null : $data['result'];
}

/** El grup amb temes on s'ha afegit el bot, o ''. */
function envelat_telegram_find_chat( string $token ): string {
	foreach ( array_reverse( (array) envelat_telegram_call( 'getUpdates', array(), $token ) ) as $update ) {
		$chat = $update['my_chat_member']['chat'] ?? $update['message']['chat'] ?? array();
		if ( 'supergroup' === ( $chat['type'] ?? '' ) && ! empty( $chat['is_forum'] ) ) {
			return (string) $chat['id'];
		}
	}
	return '';
}

/** @param string[] $lines */
function envelat_telegram_report( int $id, array $lines ): void {
	if ( ! $lines || ! envelat_telegram_on( $id ) ) {
		return;
	}
	$chat   = (string) envelat_setting( 'telegram_chat' );
	$thread = (int) get_post_meta( $id, 'envelat_d_tg_thread', true );
	if ( ! $thread ) {
		$range = envelat_dossier_range( $id );
		$name  = ( $range ? envelat_date( 'j/n', $range[0] ) . ' · ' : '' ) . html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
		$topic = envelat_telegram_call( 'createForumTopic', array( 'chat_id' => $chat, 'name' => mb_substr( $name, 0, 128 ) ) );
		$thread = (int) ( $topic['message_thread_id'] ?? 0 );
		if ( $thread ) {
			update_post_meta( $id, 'envelat_d_tg_thread', $thread );
		}
	}
	// Sense tema (grup sense temes o sense permís) va al general, amb el nom de l'acte davant.
	$text = implode( "\n", $thread ? $lines : array_merge( array( html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ) ), $lines ) );
	envelat_telegram_call( 'sendMessage', array( 'chat_id' => $chat, 'text' => mb_substr( $text, 0, 4000 ) ) + ( $thread ? array( 'message_thread_id' => $thread ) : array() ) );
}

/** El que es diu d'un toc del mòbil; '' si no cal dir res. Mai telèfons ni dades de qui organitza. */
function envelat_telegram_line( int $id, array $op, int $user ): string {
	$who  = get_userdata( $user );
	$name = $who ? $who->display_name : '';
	switch ( $op['type'] ) {
		case 'arrive':
			/* translators: 1: hora, 2: nom. */
			return $op['on'] ? sprintf( __( '%1$s · %2$s is here', 'envelat-gestio' ), $op['time'], $name ) : '';
		case 'step':
			if ( ! $op['on'] ) {
				return '';
			}
			foreach ( envelat_days( $id ) as $day ) {
				foreach ( envelat_day_steps( $id, $day ) as $step ) {
					if ( $step['key'] === $op['step'] ) {
						/* translators: 1: hora, 2: pas de l'horari, 3: nom. */
						return sprintf( __( '%1$s · Done: %2$s (%3$s)', 'envelat-gestio' ), $op['time'], $step['label'], $name );
					}
				}
			}
			return '';
		case 'incident':
			/* translators: 1: hora, 2: tipus, 3: què ha passat. */
			return sprintf( __( '%1$s · Incident, %2$s: %3$s', 'envelat-gestio' ), $op['time'], $op['kind'], $op['text'] ) . ( $op['fix'] ? ' → ' . $op['fix'] : '' );
		case 'signoff':
			return envelat_signoff_text( $op + array( 'user' => $user ) );
	}
	return '';
}

function envelat_telegram_settings(): void {
	$has = (bool) envelat_setting( 'telegram_token' ) || defined( 'ENVELAT_TELEGRAM_TOKEN' );
	echo '<h2>' . esc_html__( 'Telegram follow-up', 'envelat-gestio' ) . '</h2>';
	echo '<p>' . esc_html__( 'Optional. The team follows big events in Telegram: who has arrived, steps done, incidents and the closing. Automatic follow-up only works with Telegram, not with WhatsApp.', 'envelat-gestio' ) . '</p>';
	echo '<ol><li>' . esc_html__( 'Create a bot with @BotFather and copy its token.', 'envelat-gestio' ) . '</li><li>' . esc_html__( 'Create a group for the team and switch on Topics.', 'envelat-gestio' ) . '</li><li>' . esc_html__( 'Add the bot as administrator, with permission to manage topics.', 'envelat-gestio' ) . '</li><li>' . esc_html__( 'Paste the token here and save: the group is found by itself.', 'envelat-gestio' ) . '</li></ol>';
	printf( '<p><label>%s<br><input type="password" name="envelat[telegram_token]" value="" class="regular-text" autocomplete="off"></label> %s</p>', esc_html__( 'Bot token', 'envelat-gestio' ), $has ? esc_html__( 'Saved. Leave empty to keep it.', 'envelat-gestio' ) : '' );
	if ( $has ) {
		envelat_check( 'telegram_forget', __( 'Forget the bot and the group.', 'envelat-gestio' ) );
	}
	$chat = (string) envelat_setting( 'telegram_chat' );
	printf( '<p><label>%s<br><input type="text" name="envelat[telegram_chat]" value="%s" class="regular-text"></label> %s</p>', esc_html__( 'Group identifier', 'envelat-gestio' ), esc_attr( $chat ), $has && ! $chat ? esc_html__( 'Group not found yet: write any message in it and save again.', 'envelat-gestio' ) : '' );
	printf( '<p><label>%s <input type="number" min="0" class="small-text" name="envelat[telegram_from]" value="%d"></label></p>', esc_html__( 'Report events expecting at least this many people (0: only the ones ticked)', 'envelat-gestio' ), (int) envelat_telegram_from() );
	echo '<p>' . esc_html__( 'Team names are sent to Telegram: tell the team in your data protection text. Joining the group is voluntary.', 'envelat-gestio' ) . '</p>';
}
add_action( 'envelat_settings_sections', 'envelat_telegram_settings' );

function envelat_telegram_apply_settings( array $settings, array $input ): array {
	if ( ! isset( $input['telegram_chat'] ) ) {
		return $settings;
	}
	if ( ! empty( $input['telegram_forget'] ) ) {
		unset( $settings['telegram_token'], $settings['telegram_chat'] );
		return $settings;
	}
	$token = sanitize_text_field( (string) ( $input['telegram_token'] ?? '' ) );
	if ( preg_match( '/^\d+:[\w-]+$/', $token ) ) {
		$settings['telegram_token'] = $token;
	}
	$settings['telegram_chat'] = preg_match( '/^-?\d+$/', trim( (string) $input['telegram_chat'] ) ) ? trim( (string) $input['telegram_chat'] ) : '';
	if ( ! $settings['telegram_chat'] && ! empty( $settings['telegram_token'] ) ) {
		$settings['telegram_chat'] = envelat_telegram_find_chat( $settings['telegram_token'] );
	}
	if ( isset( $input['telegram_from'] ) ) {
		$settings['telegram_from'] = absint( $input['telegram_from'] );
	}
	return $settings;
}
