<?php
/**
 * En esborrar el complement: les persones només s'esborren si s'ha demanat als ajustos.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'envelat_daily' );
remove_role( 'envelat_room' );

if ( ! get_option( 'envelatgestio_delete' ) ) {
	return;
}

global $wpdb;

foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('envelat_person','envelat_record','envelat_org')" ) as $envelat_id ) {
	wp_delete_post( (int) $envelat_id, true );
}
delete_option( 'envelatgestio_delete' );
