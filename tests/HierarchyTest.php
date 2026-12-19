<?php
/**
 * Tests for arbitrary-depth N-layer hierarchy, inheritance, multi-user subtree scopes,
 * content roll-up, per-node maps, and 1-click chapter provisioning.
 *
 * @package Neurg_Kreisverband
 */

class HierarchyTest extends WP_UnitTestCase {

	private int $root_id;
	private int $land_id;
	private int $bezirk_id;
	private int $kreis_id;
	private int $ort_id;
	private int $ag_id;
	private int $sibling_kreis_id;

	public function set_up(): void {
		parent::set_up();
		$root          = get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );
		$this->root_id = $root ? (int) $root->term_id : (int) self::factory()->term->create(
			array(
				'taxonomy' => 'gk_zuordnung',
				'name'     => 'Bundesverband Muster',
				'slug'     => 'kreisverband',
			)
		);

		$this->land_id = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'gk_zuordnung',
				'name'     => 'LV Musterland',
				'slug'     => 'lv-musterland',
				'parent'   => $this->root_id,
			)
		);
		update_term_meta( $this->land_id, '_gk_level_type', 'landesverband' );

		$this->bezirk_id = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'gk_zuordnung',
				'name'     => 'BV Musterbezirk',
				'slug'     => 'bv-musterbezirk',
				'parent'   => $this->land_id,
			)
		);
		update_term_meta( $this->bezirk_id, '_gk_level_type', 'bezirksverband' );

		$this->kreis_id = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'gk_zuordnung',
				'name'     => 'KV Musterkreis',
				'slug'     => 'kv-musterkreis',
				'parent'   => $this->bezirk_id,
			)
		);
		update_term_meta( $this->kreis_id, '_gk_level_type', 'kreisverband' );

		$this->ort_id = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'gk_zuordnung',
				'name'     => 'OV Musterstadt',
				'slug'     => 'ov-musterstadt',
				'parent'   => $this->kreis_id,
			)
		);
		update_term_meta( $this->ort_id, '_gk_level_type', 'ortsverband' );

		$this->ag_id = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'gk_zuordnung',
				'name'     => 'AG Klima Musterstadt',
				'slug'     => 'ag-klima-musterstadt',
				'parent'   => $this->ort_id,
			)
		);
		update_term_meta( $this->ag_id, '_gk_level_type', 'arbeitsgruppe' );

		$this->sibling_kreis_id = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'gk_zuordnung',
				'name'     => 'KV Nachbarkreis',
				'slug'     => 'kv-nachbarkreis',
				'parent'   => $this->bezirk_id,
			)
		);
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function test_five_layer_depths_ancestors_descendants_and_flat_tree() {
		$this->assertSame( 0, gk_get_node_depth( $this->root_id ) );
		$this->assertSame( 1, gk_get_node_depth( $this->land_id ) );
		$this->assertSame( 2, gk_get_node_depth( $this->bezirk_id ) );
		$this->assertSame( 3, gk_get_node_depth( $this->kreis_id ) );
		$this->assertSame( 4, gk_get_node_depth( $this->ort_id ) );
		$this->assertSame( 5, gk_get_node_depth( $this->ag_id ) );

		$chain_ids = wp_list_pluck( gk_get_node_breadcrumb_chain( $this->ag_id ), 'term_id' );
		$this->assertSame(
			array( $this->root_id, $this->land_id, $this->bezirk_id, $this->kreis_id, $this->ort_id, $this->ag_id ),
			array_map( 'intval', $chain_ids )
		);

		$desc = gk_get_node_descendant_ids( $this->kreis_id, false );
		$this->assertContains( $this->ort_id, $desc );
		$this->assertContains( $this->ag_id, $desc );
		$this->assertNotContains( $this->sibling_kreis_id, $desc );

		$this->assertSame( 'Arbeitsgruppe', gk_get_node_label( $this->ag_id ) );
		$this->assertSame( 'Landesverband', gk_get_node_label( $this->land_id ) );
	}

	public function test_legacy_flat_ov_acts_as_depth_one_child_of_root() {
		$legacy = (int) self::factory()->term->create(
			array(
				'taxonomy' => 'gk_zuordnung',
				'name'     => 'OV Altdorf',
				'slug'     => 'ov-altdorf',
				'parent'   => 0,
			)
		);
		$this->assertSame( $this->root_id, gk_get_node_parent_id( $legacy ) );
		$this->assertSame( 1, gk_get_node_depth( $legacy ) );
		$root_child_ids = array_map( 'intval', wp_list_pluck( gk_get_node_children( 0 ), 'term_id' ) );
		$this->assertContains( $legacy, $root_child_ids );
	}

	public function test_cycle_prevention_blocks_self_and_descendant_parent() {
		$this->assertSame( 0, gk_prevent_hierarchy_cycles( $this->kreis_id, $this->kreis_id, 'gk_zuordnung' ) );
		$this->assertSame( 0, gk_prevent_hierarchy_cycles( $this->ag_id, $this->kreis_id, 'gk_zuordnung' ) );
		$this->assertSame( 0, gk_prevent_hierarchy_cycles( $this->land_id, $this->root_id, 'gk_zuordnung' ) );
		$this->assertSame( $this->bezirk_id, gk_prevent_hierarchy_cycles( $this->bezirk_id, $this->kreis_id, 'gk_zuordnung' ) );
	}

	public function test_ancestor_chain_inheritance_for_legal_social_contact_and_donation() {
		$root_imp = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$kv_imp   = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		update_option( 'gk_kv_info', array( 'impressum_page' => $root_imp, 'email' => 'bund@example.org' ) );
		update_term_meta( $this->kreis_id, '_gk_impressum_page', $kv_imp );
		update_term_meta( $this->kreis_id, '_gk_contact_email', 'kreis@example.org' );
		update_term_meta( $this->bezirk_id, '_gk_contact_insta', 'gruene_bezirk_demo' );
		update_term_meta(
			$this->land_id,
			'_gk_donation',
			array(
				'enabled' => '1',
				'iban'    => 'DE00123456780000000000',
			)
		);

		// AG Klima inherits Impressum from KV Musterkreis (skips empty OV Musterstadt).
		$this->assertSame( $kv_imp, gk_get_zuordnung_legal_page( 'ag-klima-musterstadt', 'impressum' ) );
		// Sibling KV without own Impressum falls back all the way to root.
		$this->assertSame( $root_imp, gk_get_zuordnung_legal_page( 'kv-nachbarkreis', 'impressum' ) );

		// Contact email inherited from KV Musterkreis.
		$inherited = gk_get_ov_contact_inherited( $this->ag_id );
		$this->assertSame( 'kreis@example.org', $inherited['email'] );

		// Donation inherited from LV Musterland.
		$donation = gk_get_donation_config( $this->ag_id );
		$this->assertSame( 'DE00123456780000000000', $donation['iban'] ?? '' );
	}

	public function test_multi_user_scopes_and_subtree_delegation() {
		$maria = (int) self::factory()->user->create(
			array(
				'role'       => 'gk_ovadmin',
				'user_login' => 'maria.musterfrau',
			)
		);
		$alex  = (int) self::factory()->user->create(
			array(
				'role'       => 'gk_ovautor',
				'user_login' => 'alex.beispiel',
			)
		);

		// Maria manages KV Musterkreis + entire subtree below it.
		gk_set_user_scopes(
			$maria,
			array(
				array(
					'term_id'             => $this->kreis_id,
					'include_descendants' => true,
				),
			)
		);
		// Alex manages only OV Musterstadt (personal login, no username-slug match needed).
		gk_set_user_scopes(
			$alex,
			array(
				array(
					'term_id'             => $this->ort_id,
					'include_descendants' => false,
				),
			)
		);

		$maria_allowed = gk_user_allowed_term_ids( get_userdata( $maria ) );
		$this->assertContains( $this->kreis_id, $maria_allowed );
		$this->assertContains( $this->ort_id, $maria_allowed );
		$this->assertContains( $this->ag_id, $maria_allowed );
		$this->assertNotContains( $this->sibling_kreis_id, $maria_allowed );
		$this->assertNotContains( $this->bezirk_id, $maria_allowed );
		$this->assertTrue( gk_user_can_manage_subtree( $this->kreis_id, get_userdata( $maria ) ) );

		$alex_allowed = gk_user_allowed_term_ids( get_userdata( $alex ) );
		$this->assertSame( array( $this->ort_id ), $alex_allowed );
		$this->assertTrue( gk_user_can_manage_term( $this->ort_id, get_userdata( $alex ) ) );
		$this->assertFalse( gk_user_can_manage_term( $this->ag_id, get_userdata( $alex ) ) );
		$this->assertFalse( gk_user_can_manage_term( $this->kreis_id, get_userdata( $alex ) ) );
	}

	public function test_one_click_chapter_provisioning_nests_homepage_and_binds_menu() {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$kv_home = gk_auto_provision_chapter_assets( $this->kreis_id );
		$ov_home = gk_auto_provision_chapter_assets( $this->ort_id );
		$ag_home = gk_auto_provision_chapter_assets( $this->ag_id );

		$this->assertGreaterThan( 0, $kv_home );
		$this->assertSame( $kv_home, (int) get_post( $ov_home )->post_parent );
		$this->assertSame( $ov_home, (int) get_post( $ag_home )->post_parent );
		$this->assertSame( 'page-OV.php', get_post_meta( $ag_home, '_wp_page_template', true ) );

		$locations = get_nav_menu_locations();
		$this->assertNotEmpty( $locations['nav-ov-musterstadt'] ?? 0 );
		$this->assertNotEmpty( $locations['nav-ag-klima-musterstadt'] ?? 0 );

		// Parent chapters expose 'children' section, while leaf chapters keep exact 7 sections.
		$this->assertArrayHasKey( 'children', gk_ov_section_labels_for_term( $this->kreis_id ) );
		$this->assertArrayNotHasKey( 'children', gk_ov_section_labels_for_term( $this->ag_id ) );
	}

	public function test_content_rollup_aggregates_descendant_posts_when_enabled() {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$ag_post = (int) self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Klima-Aktion Musterstadt',
			)
		);
		wp_set_object_terms( $ag_post, array( $this->ag_id ), 'gk_zuordnung' );

		// Disabled by default: KV Musterkreis does not include AG posts.
		$without_rollup = get_posts( gk_ov_news_args( $this->kreis_id ) );
		$this->assertNotContains( $ag_post, wp_list_pluck( $without_rollup, 'ID' ) );

		// Enabled: KV Musterkreis rolls up descendant posts across 2 levels below!
		$this->assertTrue( gk_ov_save_home( $this->kreis_id, array( 'include_children' => '1' ) ) );
		$with_rollup = get_posts( gk_ov_news_args( $this->kreis_id ) );
		$this->assertContains( $ag_post, wp_list_pluck( $with_rollup, 'ID' ) );
	}

	public function test_per_node_map_storage_and_cross_level_descendant_search() {
		$admin = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		gk_auto_provision_chapter_assets( $this->kreis_id );
		gk_auto_provision_chapter_assets( $this->ort_id );
		gk_auto_provision_chapter_assets( $this->ag_id );

		$map_payload = array(
			'meta'           => array(
				'district' => 'KV Musterkreis',
				'viewBox'  => '0 0 100 100',
			),
			'municipalities' => array(
				'ov-musterstadt' => array(
					'name'     => 'Musterstadt',
					'type'     => 'ov',
					'ovSlug'   => 'ov-musterstadt',
					'polygons' => array( array( array( 10, 10 ), array( 90, 10 ), array( 90, 90 ), array( 10, 90 ) ) ),
				),
			),
		);
		gk_save_node_map_data( $this->kreis_id, $map_payload );
		$stored = gk_get_node_map_data( $this->kreis_id );
		$this->assertSame( 'KV Musterkreis', $stored['meta']['district'] ?? '' );

		$html = gk_render_kreiskarte_responsive( array( 'term_id' => $this->kreis_id ) );
		$this->assertStringContainsString( 'Musterstadt', $html );
		// Deeper descendant AG Klima is included as hidden cross-level search chip!
		$this->assertStringContainsString( 'data-descendant="1"', $html );
		$this->assertStringContainsString( 'AG Klima Musterstadt', $html );
	}

	public function test_non_singular_home_and_archives_do_not_leak_first_loop_post_scope() {
		$ag_post = (int) self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Neuester Beitrag aus der AG',
			)
		);
		wp_set_object_terms( $ag_post, array( $this->ag_id ), 'gk_zuordnung' );

		// Simulate visiting the root blog index where global $post is the AG post.
		$this->go_to( home_url( '/' ) );
		global $post;
		$post = get_post( $ag_post );
		setup_postdata( $post );

		$this->assertFalse( is_singular() );
		$this->assertSame( '', gk_current_request_ov_slug() );
		$this->assertSame( 'kreisverband', gk_legal_context_slug() );

		// Visiting the singular AG post itself DOES resolve the AG scope.
		$this->go_to( get_permalink( $ag_post ) );
		$this->assertTrue( is_singular() );
		$this->assertSame( 'ag-klima-musterstadt', gk_current_request_ov_slug() );
		$this->assertSame( 'ag-klima-musterstadt', gk_legal_context_slug() );
	}
}
