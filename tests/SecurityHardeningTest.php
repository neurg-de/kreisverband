<?php
/**
 * Regression tests for Phase 1 security, tenant isolation, SVG sanitization, and DSGVO guarantees.
 *
 * @package Neurg_Kreisverband
 */

class SecurityHardeningTest extends WP_UnitTestCase {

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function test_kreiskarte_server_sanitizer_rejects_svg_injection_vectors() {
		$dirty = array(
			'meta'           => array(
				'district' => 'Musterkreis',
				'viewBox'  => '0 0 800 600" onload="alert(1)',
			),
			'municipalities' => array(
				'ov-test' => array(
					'name'   => 'Musterort',
					'type'   => 'ov',
					'path'   => 'M0,0 L10,10 Z" onclick="alert(1)',
					'points' => '0,0 10,10" onmouseover="alert(1)',
				),
			),
			'water'          => array(
				array(
					'name'      => 'Mustersee',
					'path'      => 'M0,0 L5,5 Z<script>alert(1)</script>',
					'transform' => 'translate(10, 20)" onload="evil()',
				),
			),
		);
		$clean = gk_sanitize_kreiskarte_json( $dirty );
		$this->assertSame( '', $clean['meta']['viewBox'] ?? '' );
		$this->assertSame( '', $clean['municipalities']['ov-test']['path'] ?? '' );
		$this->assertSame( '', $clean['municipalities']['ov-test']['points'] ?? '' );
		$this->assertSame( '', $clean['water'][0]['path'] ?? '' );
		$this->assertSame( '', $clean['water'][0]['transform'] ?? '' );

		// Valid SVG primitives pass cleanly.
		$this->assertSame( '0 0 800 600', gk_sanitize_svg_viewbox( '0 0 800 600' ) );
		$this->assertSame( 'M 0 0 L 10 10 Z', gk_sanitize_svg_path( 'M 0 0 L 10 10 Z' ) );
		$this->assertSame( 'translate(12.5, -4)', gk_sanitize_svg_transform( 'translate(12.5, -4)' ) );
	}

	public function test_restricted_editor_cannot_set_foreign_post_parent_or_edit_wp_block() {
		$ov_a = (int) self::factory()->term->create( array( 'taxonomy' => 'gk_zuordnung', 'slug' => 'ov-alpha-sec' ) );
		$ov_b = (int) self::factory()->term->create( array( 'taxonomy' => 'gk_zuordnung', 'slug' => 'ov-beta-sec' ) );

		$foreign_page = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		wp_set_object_terms( $foreign_page, array( $ov_b ), 'gk_zuordnung' );

		$user_a = (int) self::factory()->user->create(
			array(
				'role'       => 'gk_ovadmin',
				'user_login' => 'ov-alpha-sec',
			)
		);
		wp_set_current_user( $user_a );

		$page_a = (int) self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_author' => $user_a,
				'post_parent' => $foreign_page,
			)
		);
		// Cross-tenant post_parent must be stripped to 0.
		$this->assertSame( 0, (int) get_post( $page_a )->post_parent );

		// Restricted editor must not edit shared wp_block patterns.
		$block_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'wp_block',
				'post_status' => 'publish',
			)
		);
		$this->assertFalse( current_user_can( 'edit_post', $block_id ) );
	}

	public function test_restricted_editor_cannot_strip_zuordnung_via_remove_object_terms() {
		$ov_a   = (int) self::factory()->term->create( array( 'taxonomy' => 'gk_zuordnung', 'slug' => 'ov-strip-sec' ) );
		$user_a = (int) self::factory()->user->create(
			array(
				'role'       => 'gk_ovautor',
				'user_login' => 'ov-strip-sec',
			)
		);
		wp_set_current_user( $user_a );

		$post_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
				'post_author' => $user_a,
			)
		);
		$this->assertSame( array( $ov_a ), gk_object_scope_ids( $post_id ) );

		wp_remove_object_terms( $post_id, array( $ov_a ), 'gk_zuordnung' );
		$this->assertSame( array( $ov_a ), gk_object_scope_ids( $post_id ) );
	}

	public function test_jsonld_escapes_script_closing_tags_safely() {
		ob_start();
		gk_seo_output_jsonld(
			array(
				'@context' => 'https://schema.org',
				'name'     => 'Test </script><script>alert(1)</script>',
			)
		);
		$html = ob_get_clean();
		$this->assertStringNotContainsString( '</script><script>', $html );
		$this->assertStringContainsString( '\u003C/script\u003E', $html );
	}

	public function test_parallax_and_spendenbalken_sanitize_untrusted_attributes() {
		$parallax = do_shortcode( '[parallax bild="javascript:alert(1)" hintergrund="red;background-image:url(https://evil.example/x)" hoehe="9999px"]' );
		$this->assertStringNotContainsString( 'javascript:', $parallax );
		$this->assertStringNotContainsString( 'evil.example', $parallax );

		$bar_over = do_shortcode( '[spendenbalken ziel="100" aktuell="500"]' );
		$this->assertStringContainsString( 'aria-valuenow="100"', $bar_over );

		$bar_neg = do_shortcode( '[spendenbalken ziel="100" aktuell="-50"]' );
		$this->assertStringContainsString( 'aria-valuenow="0"', $bar_neg );
	}

	public function test_root_term_slug_cannot_be_renamed() {
		$root = get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );
		if ( ! $root ) {
			$res  = wp_insert_term( 'Hauptverband', 'gk_zuordnung', array( 'slug' => 'kreisverband' ) );
			$root = get_term( $res['term_id'], 'gk_zuordnung' );
		}
		wp_update_term( $root->term_id, 'gk_zuordnung', array( 'slug' => 'renamed-root' ) );
		$updated = get_term( $root->term_id, 'gk_zuordnung' );
		$this->assertSame( 'kreisverband', $updated->slug );
	}

	public function test_contact_form_newsletter_false_and_anti_relay_and_ipv6_prefix() {
		$privacy = (int) self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		update_option(
			'gk_kv_info',
			array(
				'email'            => 'kontakt@example.org',
				'datenschutz_page' => $privacy,
			)
		);

		$html_no_nl = do_shortcode( '[kontaktformular newsletter="false"]' );
		$this->assertStringNotContainsString( 'name="gk_contact_newsletter"', $html_no_nl );

		$html_with_nl = do_shortcode( '[kontaktformular newsletter="true"]' );
		$this->assertStringContainsString( 'name="gk_contact_newsletter"', $html_with_nl );

		$this->assertTrue( gk_contact_recipient_allowed( 'kontakt@example.org' ) );
		$this->assertFalse( gk_contact_recipient_allowed( 'attacker@evil.example.net' ) );

		// IPv6 addresses in the same /64 subnet normalize to the same rate-limit bucket.
		$bucket_a = gk_contact_rate_limit_ip( '2001:db8:abcd:0012:0000:0000:0000:0001' );
		$bucket_b = gk_contact_rate_limit_ip( '2001:db8:abcd:0012:ffff:ffff:ffff:ffff' );
		$this->assertSame( $bucket_a, $bucket_b );
	}

	public function test_dsgvo_no_external_cdn_or_font_hotlinks_in_assets() {
		$main_css   = file_get_contents( GK_DIR . '/lib/css/main.css' );
		$editor_css = file_get_contents( GK_DIR . '/lib/css/editor.css' );
		$this->assertStringNotContainsString( 'cdnjs.cloudflare.com', (string) $main_css );
		$this->assertStringNotContainsString( 'www.gruene.de/fonts', (string) $main_css );
		$this->assertStringNotContainsString( 'www.gruene.de/fonts', (string) $editor_css );

		// Official Green Party heading font is self-hosted locally (DSGVO-safe, zero external requests).
		$this->assertFileExists( GK_DIR . '/lib/fonts/GrueneTypeNeue-Regular.woff2' );
		$this->assertStringContainsString( 'GrueneTypeNeue-Regular.woff2', (string) $main_css );
		$this->assertStringContainsString( 'GrueneTypeNeue-Regular.woff2', (string) $editor_css );

		// Verify theme-setup no longer registers FontAwesome CDN.
		do_action( 'wp_enqueue_scripts' );
		$this->assertFalse( wp_style_is( 'fontawesome', 'registered' ) );
		$this->assertFalse( wp_style_is( 'fontawesome', 'enqueued' ) );
	}
}
