<?php
class MenuAreasTest extends Envelat_TestCase {

	/** @return string[] els títols del menú, sense HTML, en l'ordre en què surten. */
	private function menu( array $urls ): array {
		global $submenu;
		wp_set_current_user( 1 );
		$before                  = $submenu;
		$submenu[ ENVELAT_MENU ] = array_map( static fn( $url ) => array( $url, 'read', $url ), $urls );
		envelat_programme_order();
		$out     = array_map( static fn( $item ) => wp_strip_all_tags( $item[0] ), $submenu[ ENVELAT_MENU ] );
		$submenu = $before;
		return $out;
	}

	public function test_the_menu_is_grouped_by_areas(): void {
		$menu = $this->menu( array( 'edit.php?post_type=envelat_person', 'edit.php?post_type=envelat_item', 'envelat-calendar', 'edit.php?post_type=envelat_document', 'nb-graella', 'edit.php?post_type=envelat_dossier', 'envelat-home' ) );
		$at   = static fn( string $text ) => array_search( $text, $menu, true );
		// El primer és l'enllaç del menú «Programació»: una pàgina, mai un títol.
		$this->assertSame( 'envelat-home', $menu[0] );
		$this->assertSame( 1, $at( 'Activities' ) );
		$this->assertLessThan( $at( 'envelat-calendar' ), $at( 'New proposal' ) );
		$this->assertLessThan( $at( 'Resources' ), $at( 'envelat-calendar' ) );
		$this->assertLessThan( $at( 'edit.php?post_type=envelat_item' ), $at( 'Resources' ) );
		$this->assertLessThan( $at( 'People and team' ), $at( 'edit.php?post_type=envelat_document' ) );
		$this->assertLessThan( $at( 'edit.php?post_type=envelat_person' ), $at( 'People and team' ) );
		$this->assertLessThan( $at( 'Event day on the phone' ), $at( 'Management' ) );
		$this->assertLessThan( $at( 'Settings' ), $at( 'Management' ) );
		// El que no és de cap àrea coneguda no es perd.
		$this->assertNotFalse( $at( 'nb-graella' ) );
	}
}
