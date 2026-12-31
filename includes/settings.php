<?php
/**
 * Ajustos de la gestió, dins de la pàgina d'ajustos d'Envelat.
 */

defined( 'ABSPATH' ) || exit;

/** El logotip pujat (id), 0 si s'ha demanat treure'l, o null si no canvia. Només imatges; SVG no. */
function envelat_upload_logo(): ?int {
	// phpcs:disable WordPress.Security.NonceVerification -- ja comprovat per qui la crida.
	if ( ! empty( $_POST['envelat_remove_logo'] ) ) {
		return 0;
	}
	if ( empty( $_FILES['envelat_logo']['name'] ) || ! current_user_can( 'upload_files' ) ) {
		return null;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = media_handle_upload(
		'envelat_logo',
		0,
		array(),
		array(
			'test_form' => false,
			'mimes'     => array(
				'png'      => 'image/png',
				'jpg|jpeg' => 'image/jpeg',
				'gif'      => 'image/gif',
				'webp'     => 'image/webp',
			),
		)
	);
	// phpcs:enable
	return is_wp_error( $id ) ? null : (int) $id;
}

function envelat_gestio_apply_settings( array $settings, array $input ): array {
	foreach ( array( 'text_privacy', 'text_terms', 'text_contact' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$settings[ $key ] = sanitize_textarea_field( $input[ $key ] );
		}
	}
	if ( isset( $input['brand_color'] ) ) {
		$settings['brand_color'] = (string) sanitize_hex_color( $input['brand_color'] );
	}
	if ( isset( $input['brand_theme'] ) ) {
		$settings['brand_theme'] = 'dark' === $input['brand_theme'] ? 'dark' : 'light';
	}
	$logo = envelat_upload_logo();
	if ( null !== $logo ) {
		$input['brand_logo'] = $logo;
	}
	if ( isset( $input['brand_logo'] ) ) {
		$settings['brand_logo'] = absint( $input['brand_logo'] );
	}
	foreach ( array( 'day_phones', 'day_checklist', 'day_incident_kinds', 'day_roles', 'promo_material', 'promo_channels', 'payment_info', 'contact_max_end', 'contact_min_days', 'contact_no_party', 'contact_politics', 'contact_activities', 'contact_questions', 'departments' ) as $key ) {
		if ( isset( $input[ $key ] ) ) {
			$settings[ $key ] = sanitize_textarea_field( $input[ $key ] );
		}
	}
	if ( isset( $input['contact_kinds'] ) ) {
		$settings['contact_kinds'] = array_values( array_intersect( array_keys( envelat_contact_kinds() ), (array) $input['contact_kinds'] ) );
	}
	if ( isset( $input['dept_heads'] ) ) {
		$settings['dept_heads'] = array_filter( array_map( 'absint', (array) $input['dept_heads'] ) );
	}
	$settings['day_no_whatsapp'] = ! empty( $input['day_no_whatsapp'] );
	$settings['day_no_telegram'] = ! empty( $input['day_no_telegram'] );
	$settings['notice_on']      = ! empty( $input['notice_on'] );
	$settings['notice_weather'] = ! empty( $input['notice_weather'] );
	$settings['notice_general'] = envelat_notice_clean( (array) ( $input['notice_general'] ?? array() ) );
	// Són caselles: si no arriben, és que estan desmarcades.
	$settings['trust_words']        = ! empty( $input['trust_words'] );
	$settings['delete_people_data'] = ! empty( $input['delete_people_data'] );
	$settings = envelat_telegram_apply_settings( $settings, $input );
	// Opció a part: en desinstal·lar l'agenda s'esborren les seves, i aquesta s'ha de conservar.
	update_option( 'envelatgestio_delete', $settings['delete_people_data'] );
	return $settings;
}
add_filter( 'envelat_apply_settings', 'envelat_gestio_apply_settings', 10, 2 );

function envelat_gestio_settings_sections(): void {
	echo '<h2 data-icon="shield" data-desc="' . esc_attr__( 'Privacy texts, web form and organiser file', 'envelat-gestio' ) . '" data-tab="' . esc_attr__( 'Organisers and data', 'envelat-gestio' ) . '">' . esc_html__( 'Personal data texts', 'envelat-gestio' ) . '</h2><p>' . esc_html__( 'Shown to each person before they accept. Have them reviewed by your legal adviser. Empty uses the template.', 'envelat-gestio' ) . '</p>';
	$texts = array(
		'text_privacy' => __( 'Privacy information', 'envelat-gestio' ),
		'text_terms'   => __( 'Conditions for projects (optional)', 'envelat-gestio' ),
		'text_contact' => __( 'Sentence for the future contact checkbox', 'envelat-gestio' ),
	);
	foreach ( $texts as $key => $label ) {
		printf( '<p><label for="envelat-%1$s">%2$s</label><br><textarea id="envelat-%1$s" name="envelat[%1$s]" rows="%3$d" class="large-text">%4$s</textarea></p>', esc_attr( $key ), esc_html( $label ), 'text_contact' === $key ? 2 : 6, esc_textarea( (string) envelat_setting( $key ) ) );
	}

	echo '<h2 data-icon="smartphone" data-desc="' . esc_attr__( 'Departments, event day and Telegram', 'envelat-gestio' ) . '" data-tab="' . esc_attr__( 'Programming', 'envelat-gestio' ) . '">' . esc_html__( 'Event day', 'envelat-gestio' ) . '</h2>';
	$day = array(
		'day_phones'         => array( __( 'Essential phones, one per line as "Name | number", the most trusted first. 112 is always there.', 'envelat-gestio' ), '' ),
		'day_checklist'      => array( __( 'Opening and closing checklist, one item per line', 'envelat-gestio' ), envelat_day_default_checklist() ),
		'day_incident_kinds' => array( __( 'Kinds of incident, one per line', 'envelat-gestio' ), envelat_day_default_kinds() ),
		'day_roles'          => array( __( 'Other team roles of your organisation, one per line (cloakroom, box office...)', 'envelat-gestio' ), '' ),
	);
	foreach ( $day as $key => list( $label, $default ) ) {
		printf( '<p><label for="envelat-%1$s">%2$s</label><br><textarea id="envelat-%1$s" name="envelat[%1$s]" rows="7" class="large-text">%3$s</textarea></p>', esc_attr( $key ), esc_html( $label ), esc_textarea( (string) envelat_setting( $key ) ?: $default ) );
	}

	envelat_check( 'day_no_whatsapp', __( 'Do not offer WhatsApp on the event day screen.', 'envelat-gestio' ) );
	envelat_check( 'day_no_telegram', __( 'Do not offer Telegram on the event day screen.', 'envelat-gestio' ) );

	echo '<h2 data-tab="' . esc_attr__( 'Organisers and data', 'envelat-gestio' ) . '">' . esc_html__( 'Web form', 'envelat-gestio' ) . '</h2><p>' . esc_html__( 'Add it to any page with [envelat_contact]. Messages go to the contact email of the organisation.', 'envelat-gestio' ) . ' ' . esc_html__( 'For a short form that only collects proposals: [envelat_contact form="express"].', 'envelat-gestio' ) . '</p>';
	echo '<fieldset><legend><strong>' . esc_html__( 'What people can write about', 'envelat-gestio' ) . '</strong></legend><input type="hidden" name="envelat[contact_kinds][]" value="">';
	foreach ( envelat_contact_kinds() as $key => $label ) {
		printf( '<p><label><input type="checkbox" name="envelat[contact_kinds][]" value="%s"%s> %s</label></p>', esc_attr( $key ), checked( isset( envelat_contact_offered()[ $key ] ), true, false ), esc_html( $label ) );
	}
	echo '</fieldset>';
	foreach ( array( 'contact_activities' => __( 'Your kinds of activity, one per line (empty: the usual ones)', 'envelat-gestio' ), 'contact_questions' => __( 'Your own questions for proposals, one per line; end with * if it is required (up to 8)', 'envelat-gestio' ) ) as $key => $label ) {
		printf( '<p><label for="envelat-%1$s">%2$s</label><br><textarea id="envelat-%1$s" name="envelat[%1$s]" rows="4" class="large-text">%3$s</textarea></p>', esc_attr( $key ), esc_html( $label ), esc_textarea( (string) envelat_setting( $key ) ) );
	}
	$rules = envelat_contact_rules();
	printf( '<p><label>%s <input type="time" name="envelat[contact_max_end]" value="%s"></label> <label>%s <input type="number" min="0" class="small-text" name="envelat[contact_min_days]" value="%d"></label></p>', esc_html__( 'Activities must end by', 'envelat-gestio' ), esc_attr( $rules['max_end'] ), esc_html__( 'Days of notice asked for', 'envelat-gestio' ), (int) $rules['min_days'] );
	foreach ( array( 'contact_no_party' => array( __( 'Answer to private parties (they cannot be sent)', 'envelat-gestio' ), $rules['no_party'] ), 'contact_politics' => array( __( 'Note for events of political parties (they arrive marked to be assessed)', 'envelat-gestio' ), $rules['politics'] ) ) as $key => list( $label, $value ) ) {
		printf( '<p><label for="envelat-%1$s">%2$s</label><br><textarea id="envelat-%1$s" name="envelat[%1$s]" rows="2" class="large-text">%3$s</textarea></p>', esc_attr( $key ), esc_html( $label ), esc_textarea( $value ) );
	}

	echo '<h2 data-tab="' . esc_attr__( 'Organisers and data', 'envelat-gestio' ) . '">' . esc_html__( 'File for the organiser', 'envelat-gestio' ) . '</h2>';
	printf( '<p><label for="envelat-payment_info">%s</label><br><textarea id="envelat-payment_info" name="envelat[payment_info]" rows="4" class="large-text">%s</textarea></p>', esc_html__( 'How to pay: bank account, concept, deadlines', 'envelat-gestio' ), esc_textarea( (string) envelat_setting( 'payment_info' ) ) );

	echo '<h2 data-icon="megaphone" data-desc="' . esc_attr__( 'Channels, access notices and emails', 'envelat-gestio' ) . '" data-tab="' . esc_attr__( 'Promotion and notices', 'envelat-gestio' ) . '">' . esc_html__( 'Promotion', 'envelat-gestio' ) . '</h2>';
	foreach ( array(
		'promo_material' => array( __( 'Usual material, one per line as "Name | size or format | days before"', 'envelat-gestio' ), envelat_promo_default_material() ),
		'promo_channels' => array( __( 'Usual channels, one per line as "Name | days before"', 'envelat-gestio' ), envelat_promo_default_channels() ),
	) as $key => list( $label, $default ) ) {
		printf( '<p><label for="envelat-%1$s">%2$s</label><br><textarea id="envelat-%1$s" name="envelat[%1$s]" rows="9" class="large-text">%3$s</textarea></p>', esc_attr( $key ), esc_html( $label ), esc_textarea( (string) envelat_setting( $key ) ?: $default ) );
	}

	$brand = envelat_brand();
	echo '<h2 data-tab="' . esc_attr__( 'Promotion and notices', 'envelat-gestio' ) . '">' . esc_html__( 'Access notices on the website', 'envelat-gestio' ) . '</h2>';
	envelat_check( 'notice_on', __( 'Show access notices on the public website, in a side card that visitors can hide.', 'envelat-gestio' ) );
	envelat_check( 'notice_weather', __( 'Also show a notice when the forecast has weather alerts (needs the weather forecast switched on).', 'envelat-gestio' ) );
	$general = (array) envelat_setting( 'notice_general' );
	echo '<p><strong>' . esc_html__( 'General notice, without any event', 'envelat-gestio' ) . '</strong></p>';
	envelat_notice_fields( 'envelat[notice_general]', $general );
	foreach ( array( 'from' => __( 'From day', 'envelat-gestio' ), 'to' => __( 'To day', 'envelat-gestio' ) ) as $key => $label ) {
		printf( '<label style="margin-right:1em">%s <input type="date" name="envelat[notice_general][%s]" value="%s"></label>', esc_html( $label ), esc_attr( $key ), esc_attr( $general[ $key ] ?? '' ) );
	}
	echo '<h2 data-tab="' . esc_attr__( 'Promotion and notices', 'envelat-gestio' ) . '">' . esc_html__( 'Look of emails and personal page', 'envelat-gestio' ) . '</h2>';
	echo '<p><label for="envelat-logo">' . esc_html__( 'Logo (PNG, JPG or WebP)', 'envelat-gestio' ) . '</label><br><input type="file" id="envelat-logo" name="envelat_logo" accept="image/png,image/jpeg,image/gif,image/webp"></p>';
	if ( $brand['logo'] ) {
		echo '<p><img src="' . esc_url( $brand['logo'] ) . '" alt="" style="max-height:60px;background:#ddd;padding:4px"><br><label><input type="checkbox" name="envelat_remove_logo" value="1"> ' . esc_html__( 'Remove the logo', 'envelat-gestio' ) . '</label></p>';
	}
	echo '<p><label for="envelat-brand_color">' . esc_html__( 'Brand colour', 'envelat-gestio' ) . '</label><br><input type="color" id="envelat-brand_color" name="envelat[brand_color]" value="' . esc_attr( $brand['color'] ) . '"></p>';
	echo '<p>';
	envelat_select(
		__( 'Profile', 'envelat-gestio' ),
		'envelat[brand_theme]',
		array(
			'light' => __( 'Light header', 'envelat-gestio' ),
			'dark'  => __( 'Dark header', 'envelat-gestio' ),
		),
		$brand['theme']
	);
	echo '</p>';
	envelat_check( 'trust_words', __( 'Use a trust word for each person. Tell it to them before sending the link.', 'envelat-gestio' ) );

	envelat_check( 'delete_people_data', __( 'Delete people and acceptance records when Envelat Gestió is deleted.', 'envelat-gestio' ) );
}
add_action( 'envelat_settings_sections', 'envelat_gestio_settings_sections' );
