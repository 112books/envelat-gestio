<?php
/**
 * Plugin Name:       Envelat Gestió
 * Description:       People, acceptance records and a personal page for the organisations that manage their events with Envelat.
 * Version:           1.2.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  envelat
 * Author:            LinuxBCN.com
 * Author URI:        https://linuxbcn.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       envelat-gestio
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'ENVELAT_GESTIO_VERSION', '1.2.0' );
define( 'ENVELAT_GESTIO_FILE', __FILE__ );
define( 'ENVELAT_GESTIO_DIR', plugin_dir_path( __FILE__ ) );

function envelat_gestio_agenda_notice(): void {
	if ( current_user_can( 'activate_plugins' ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Envelat Gestió needs a newer version of Envelat. Update Envelat to use it.', 'envelat-gestio' ) . '</p></div>';
	}
}

/** Es carrega quan totes les extensions hi són: WordPress llegeix aquesta abans que "envelat". */
function envelat_gestio_load(): void {
	// envelat_event_venue arriba amb la versió que té els ganxos dels ajustos.
	if ( ! function_exists( 'envelat_event_venue' ) ) {
		add_action( 'admin_notices', 'envelat_gestio_agenda_notice' );
		return;
	}
	foreach ( array( 'people', 'access', 'consent', 'people-admin', 'privacy', 'portal', 'brand', 'settings', 'dossier', 'dossier-admin', 'import-nau', 'day', 'invite', 'help', 'services', 'team', 'telegram', 'visits', 'departments', 'programme', 'contact', 'calendar', 'documents', 'organiser', 'promotion', 'material', 'wording', 'org', 'home', 'inventory', 'loans', 'profile', 'notices', 'dashboard' ) as $file ) {
		require_once ENVELAT_GESTIO_DIR . "includes/$file.php";
	}
	do_action( 'envelat_gestio_loaded' );
}
add_action( 'plugins_loaded', 'envelat_gestio_load' );

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'envelat-gestio', false, dirname( plugin_basename( ENVELAT_GESTIO_FILE ) ) . '/languages' );
	},
	1
);
