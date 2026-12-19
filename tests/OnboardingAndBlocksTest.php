<?php
/**
 * Tests for non-technical onboarding (draft legal pages, DDG Impressum, starter-site provisioning),
 * all 8 visual Gutenberg blocks, and 1-click event duplication.
 *
 * @package Neurg_Kreisverband
 */

class OnboardingAndBlocksTest extends WP_UnitTestCase {

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function test_setup_retains_draft_privacy_page_id_and_uses_ddg_impressum() {
		$draft_privacy = (int) self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_title'  => 'Datenschutzerklärung',
			)
		);

		$this->assertSame( $draft_privacy, gk_setup_page_id( $draft_privacy ) );
		$sanitized = gk_sanitize_kv_info( array( 'datenschutz_page' => $draft_privacy ) );
		$this->assertSame( $draft_privacy, $sanitized['datenschutz_page'] );

		// Impressum template reflects current German law (§ 5 DDG & § 18 Abs. 2 MStV).
		$impressum_html = gk_impressum_template(
			array(
				'name'    => 'GRÜNE Musterkreis',
				'email'   => 'info@example.org',
				'phone'   => '01234 56789',
				'address' => "Musterstraße 1\n12345 Musterstadt",
			)
		);
		$this->assertStringContainsString( '§ 5 DDG', $impressum_html );
		$this->assertStringContainsString( '§ 18 Abs. 2 MStV', $impressum_html );
		$this->assertStringNotContainsString( 'TMG', $impressum_html );
	}

	public function test_starter_site_provisioning_creates_pages_and_assigns_menus() {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$result = gk_setup_provision_starter_site();
		$this->assertIsArray( $result );
		$this->assertGreaterThan( 0, $result['front_page_id'] );
		$this->assertGreaterThan( 0, $result['menu_id'] );

		$this->assertSame( 'page', get_option( 'show_on_front' ) );
		$this->assertSame( $result['front_page_id'], (int) get_option( 'page_on_front' ) );
		$this->assertSame( '1', (string) get_option( 'gk_zuordnung_migrated' ) );

		$locations = get_nav_menu_locations();
		$this->assertSame( $result['menu_id'], (int) ( $locations['nav-main'] ?? 0 ) );
		$this->assertSame( $result['menu_id'], (int) ( $locations['nav-mobile'] ?? 0 ) );
	}

	public function test_all_eight_visual_gutenberg_blocks_are_registered_and_render() {
		$registry = WP_Block_Type_Registry::get_instance();
		$expected = array(
			'gk/abteilung',
			'gk/map',
			'gk/events',
			'gk/team',
			'gk/chapters',
			'gk/contact-form',
			'gk/newsletter',
			'gk/donation',
		);

		foreach ( $expected as $block_name ) {
			$this->assertTrue( $registry->is_registered( $block_name ), "Block {$block_name} must be registered" );
			$rendered = render_block(
				array(
					'blockName' => $block_name,
					'attrs'     => array(),
				)
			);
			$this->assertIsString( $rendered );
		}

		// Custom "neurg" category appears first in block categories.
		$cats = gk_register_block_category( array( array( 'slug' => 'text', 'title' => 'Text' ) ) );
		$this->assertSame( 'neurg', $cats[0]['slug'] );
	}

	public function test_event_duplication_copies_meta_and_terms_and_enforces_scope() {
		$ov_a = (int) self::factory()->term->create( array( 'taxonomy' => 'gk_zuordnung', 'slug' => 'ov-dup-a' ) );
		$ov_b = (int) self::factory()->term->create( array( 'taxonomy' => 'gk_zuordnung', 'slug' => 'ov-dup-b' ) );
		$cat  = (int) self::factory()->term->create( array( 'taxonomy' => 'event_kategorie', 'name' => 'Stammtisch' ) );

		$user_a = (int) self::factory()->user->create( array( 'role' => 'gk_ovadmin', 'user_login' => 'ov-dup-a' ) );
		$user_b = (int) self::factory()->user->create( array( 'role' => 'gk_ovadmin', 'user_login' => 'ov-dup-b' ) );

		wp_set_current_user( $user_a );
		$event_id = (int) self::factory()->post->create(
			array(
				'post_type'    => 'gk_event',
				'post_status'  => 'publish',
				'post_title'   => 'Grüner Stammtisch',
				'post_content' => 'Kommt gerne vorbei!',
				'post_author'  => $user_a,
			)
		);
		update_post_meta( $event_id, 'gk_event_start_date', '2099-05-10' );
		update_post_meta( $event_id, 'gk_event_start_time', '19:00' );
		update_post_meta( $event_id, 'gk_event_location', 'Gasthof Muster' );
		wp_set_object_terms( $event_id, array( $ov_a ), 'gk_zuordnung' );
		wp_set_object_terms( $event_id, array( $cat ), 'event_kategorie' );

		$copy_id = gk_duplicate_event_post( $event_id );
		$this->assertIsInt( $copy_id );
		$copy = get_post( $copy_id );
		$this->assertSame( 'draft', $copy->post_status );
		$this->assertStringContainsString( 'Grüner Stammtisch', $copy->post_title );
		$this->assertSame( 'Gasthof Muster', get_post_meta( $copy_id, 'gk_event_location', true ) );
		$this->assertSame( '19:00', get_post_meta( $copy_id, 'gk_event_start_time', true ) );
		$this->assertSame( array( $ov_a ), gk_object_scope_ids( $copy_id ) );
		$this->assertSame( array( $cat ), wp_get_object_terms( $copy_id, 'event_kategorie', array( 'fields' => 'ids' ) ) );

		// User B cannot duplicate User A's event.
		wp_set_current_user( $user_b );
		$forbidden = gk_duplicate_event_post( $event_id );
		$this->assertWPError( $forbidden );
	}
}
