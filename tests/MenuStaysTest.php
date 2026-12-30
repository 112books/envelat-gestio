<?php

class MenuStaysTest extends Envelat_TestCase {
	/** Les pàgines que pengen de l'Agenda però s'obren des de Programació hi deixen el menú obert. */
	public function test_the_programming_menu_stays_open_on_the_settings_page(): void {
		global $submenu, $parent_file, $pagenow, $typenow, $plugin_page, $_wp_real_parent_file;
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$before = array( $submenu, $parent_file, $pagenow, $typenow, $plugin_page, $_wp_real_parent_file );
		$events = 'edit.php?post_type=envelat_event';
		$submenu = array(
			'edit.php' => array( array( 'Posts', 'edit_posts', 'edit.php' ) ),
			$events    => array( array( 'Events', 'edit_posts', $events ), array( 'Settings', 'manage_options', 'envelat-settings' ) ),
		);
		list( $pagenow, $typenow, $plugin_page, $parent_file ) = array( 'edit.php', 'envelat_event', 'envelat-settings', $events );
		$_GET['page'] = 'envelat-settings';
		$parent_file  = apply_filters( 'parent_file', $parent_file );
		get_admin_page_parent(); // El que fa menu-header.php just després dels filtres.
		$this->assertSame( ENVELAT_MENU, $parent_file );
		unset( $_GET['page'] );
		list( $submenu, $parent_file, $pagenow, $typenow, $plugin_page, $_wp_real_parent_file ) = $before;
	}
}
