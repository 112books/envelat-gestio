<?php
/**
 * Imatge de l'entitat als correus i a la pàgina personal.
 */

defined( 'ABSPATH' ) || exit;

/** Lluminositat relativa d'un color '#rrggbb' o '#rgb' (WCAG). */
function envelat_luminance( string $hex ): float {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$sum = 0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
		$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
		$sum += $weight * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
	}
	return $sum;
}

/** @return array{name:string,color:string,on_color:string,theme:string,logo:string,address:string,email:string,privacy:string} */
function envelat_brand(): array {
	$color = sanitize_hex_color( (string) envelat_setting( 'brand_color' ) ) ?: '#1d1d1f';
	$logo  = (int) envelat_setting( 'brand_logo' );
	$logo  = $logo && wp_attachment_is_image( $logo ) ? (string) wp_get_attachment_image_url( $logo, 'medium' ) : '';
	// Blanc mentre es llegeixi bé com a text gran; si el color és clar, fosc.
	$white = 1.05 / ( envelat_luminance( $color ) + 0.05 ) >= 3;
	return array(
		'name'     => (string) envelat_setting( 'org_name' ) ?: get_bloginfo( 'name' ),
		'color'    => $color,
		'on_color' => $white ? '#ffffff' : '#14120f',
		'theme'    => 'dark' === envelat_setting( 'brand_theme' ) ? 'dark' : 'light',
		'phone'    => (string) envelat_setting( 'contact_phone' ),
		'logo'     => $logo,
		'address'  => (string) envelat_setting( 'address' ),
		'email'    => (string) envelat_setting( 'contact_email' ) ?: (string) get_option( 'admin_email' ),
		'privacy'  => (string) get_privacy_policy_url(),
	);
}

/** Contrasenya de confiança d'una persona: es diu de viva veu i surt als correus. '' si no s'usa. */
function envelat_person_word( int $person ): string {
	if ( ! envelat_setting( 'trust_words' ) || ! envelat_person( $person ) ) {
		return '';
	}
	$word = (string) get_post_meta( $person, 'envelat_word', true );
	if ( $word ) {
		return $word;
	}
	$words = array_map( 'trim', explode( ',', __( 'orange,lighthouse,river,maple,anchor,comet,lemon,harbour,cedar,swallow,copper,meadow,pepper,lantern,almond,pebble,falcon,clover,ribbon,compass,honey,willow,saffron,kite,barley,coral,juniper,otter,quartz,thyme', 'envelat-gestio' ) ) );
	$first = random_int( 0, count( $words ) - 1 );
	$next  = ( $first + random_int( 1, count( $words ) - 1 ) ) % count( $words );
	$word  = mb_strtoupper( $words[ $first ] . ' · ' . $words[ $next ] );
	update_post_meta( $person, 'envelat_word', wp_slash( $word ) );
	return $word;
}

/** Bloc de la contrasenya de confiança. */
function envelat_word_box( string $word, string $who ): string {
	if ( ! $word ) {
		return '';
	}
	/* translators: %s: persona o entitat que l'ha de dir. */
	$note = sprintf( __( '%s must have told it to you. If it does not match, do not click.', 'envelat-gestio' ), $who );
	return '<div style="margin:16px 0;padding:12px 14px;background:#14120f;color:#fff;font-size:14px">' . esc_html__( 'Our trust word', 'envelat-gestio' ) . '<br><strong style="font-size:22px;letter-spacing:1px">' . esc_html( $word ) . '</strong><br>' . esc_html( $note ) . '</div>';
}

/** Capçalera amb el nom o el logotip. Estils en línia: els correus no en llegeixen d'altres. */
function envelat_brand_header( string $section ): string {
	$b     = envelat_brand();
	$light = 'light' === $b['theme'];
	$font  = "font-family:'Barlow Condensed','Arial Narrow',Arial,sans-serif;font-weight:bold";
	$mark  = $b['logo']
		? '<img src="' . esc_url( $b['logo'] ) . '" alt="' . esc_attr( $b['name'] ) . '" height="40" style="display:block;height:40px;width:auto;border:0">'
		: '<span style="' . $font . ';font-size:22px;color:' . $b['on_color'] . '">' . esc_html( $b['name'] ) . '</span>';
	$back  = $light ? '#ffffff' : '#14120f';
	$text  = $light ? '#14120f' : '#ffffff';
	// Amb logotip en perfil clar no hi ha bloc de color: molts logotips no s'hi veurien.
	$block = $light && $b['logo'] ? '#ffffff' : $b['color'];
	return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $back . ';border-bottom:' . ( $light ? '3px solid ' . $b['color'] : '0' ) . '"><tr>'
		. '<td style="background:' . $block . ';padding:12px 16px;width:1%;white-space:nowrap">' . $mark . '</td>'
		. '<td style="padding:12px 14px;' . $font . ';font-size:18px;color:' . $text . '">' . esc_html( $section ) . '</td></tr></table>';
}

function envelat_brand_footer(): string {
	$b     = envelat_brand();
	$links = '<a href="mailto:' . esc_attr( $b['email'] ) . '" style="color:#14120f">' . esc_html( $b['email'] ) . '</a>';
	if ( $b['privacy'] ) {
		$links .= ' · <a href="' . esc_url( $b['privacy'] ) . '" style="color:#14120f">' . esc_html__( 'Privacy policy', 'envelat-gestio' ) . '</a>';
	}
	return '<div style="padding:14px 20px;border-top:1px solid #ddd;font-size:12px;line-height:1.5;color:#555">' . esc_html( implode( ' · ', array_filter( array( $b['name'], $b['address'] ) ) ) ) . '<br>' . $links . '</div>';
}

/** Els passos numerats. */
function envelat_steps( array $steps ): string {
	$out = '<ol class="steps" style="padding-left:22px;margin:14px 0">';
	foreach ( $steps as $step ) {
		$out .= '<li style="margin:8px 0">' . esc_html( $step ) . '</li>';
	}
	return $out . '</ol>';
}

function envelat_email_button( string $url, string $label ): string {
	$b = envelat_brand();
	return '<a href="' . esc_url( $url ) . '" style="display:block;margin:18px 0;padding:14px;text-align:center;text-decoration:none;font-weight:bold;font-size:19px;background:' . $b['color'] . ';color:' . $b['on_color'] . '">' . esc_html( $label ) . '</a>';
}

/**
 * Alguns allotjaments passen les adreces i el remitent per l'intèrpret d'ordres: només lletres, xifres i . _ % + -
 */
function envelat_safe_address( string $email ): bool {
	return (bool) preg_match( '/^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+$/', $email );
}

function envelat_safe_name( string $name ): string {
	return trim( (string) preg_replace( '/\s+/', ' ', str_replace( array( '`', '$', '"', "'", '\\', '(', ')', ';', '&', '|', '<', '>', "\r", "\n" ), '', $name ) ) );
}

/** Envia un correu amb la imatge de l'entitat i una còpia en text pla. $body ja ha d'anar escapat. */
function envelat_mail( string $to, string $subject, string $title, string $body, string $plain, string $section = '' ): bool {
	if ( ! envelat_safe_address( $to ) ) {
		return false;
	}
	$brand = envelat_brand();
	// El remitent és l'entitat, i les respostes van a la seva bústia.
	$from = static fn() => envelat_safe_name( $brand['name'] );
	$html  = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#ecebe7;padding:14px;font-family:\'Open Sans\',system-ui,Arial,sans-serif;font-size:16px;line-height:1.55;color:#14120f">'
		. '<div style="max-width:480px;margin:0 auto;background:#fff">' . envelat_brand_header( $section ?: __( 'Your details', 'envelat-gestio' ) )
		. '<div style="padding:22px 20px"><h1 style="margin:0 0 10px;font-family:\'Barlow Condensed\',\'Arial Narrow\',Arial,sans-serif;font-size:28px;line-height:1.15">' . esc_html( $title ) . '</h1>' . $body . '</div>'
		. envelat_brand_footer() . '</div></body></html>';
	$alt   = static function ( $mailer ) use ( $plain ) {
		$mailer->AltBody = $plain; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
	};
	add_action( 'phpmailer_init', $alt );
	add_filter( 'wp_mail_from_name', $from );
	$sent = wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . ( envelat_safe_address( $brand['email'] ) ? $brand['email'] : get_option( 'admin_email' ) ) ) );
	remove_filter( 'wp_mail_from_name', $from );
	remove_action( 'phpmailer_init', $alt );
	return $sent;
}
