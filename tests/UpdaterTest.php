<?php
/**
 * Tests for the native WordPress 1-click Auto-Updater (`update_themes_neurg.de`).
 *
 * @package Neurg_Kreisverband
 */

class UpdaterTest extends WP_UnitTestCase {

	public function tear_down(): void {
		delete_transient( 'gk_theme_update_manifest' );
		remove_all_filters( 'pre_http_request' );
		parent::tear_down();
	}

	public function test_trusted_package_url_validation() {
		$this->assertNotSame( '', gk_validate_update_package_url( 'https://github.com/neurg-de/kreisverband/releases/download/v1.0.0/neurg-kreisverband-1.0.0.zip' ) );
		$this->assertNotSame( '', gk_validate_update_package_url( 'https://neurg.de/downloads/neurg-kreisverband.zip' ) );
		$this->assertSame( '', gk_validate_update_package_url( 'http://neurg.de/downloads/neurg-kreisverband.zip' ) );
		$this->assertSame( '', gk_validate_update_package_url( 'https://evil.example.org/malware.zip' ) );
		$this->assertSame( '', gk_validate_update_package_url( 'javascript:alert(1)' ) );
	}

	public function test_update_check_returns_newer_compatible_release() {
		set_transient(
			'gk_theme_update_manifest',
			array(
				'version'      => '9.9.9',
				'requires'     => '6.4',
				'requires_php' => '8.1',
				'url'          => 'https://github.com/neurg-de/kreisverband/releases/tag/v9.9.9',
				'package'      => 'https://github.com/neurg-de/kreisverband/releases/download/v9.9.9/neurg-kreisverband-9.9.9.zip',
			),
			HOUR_IN_SECONDS
		);

		$res = gk_check_theme_update( false, array( 'Version' => '0.11.1' ), 'neurg-kreisverband', array() );
		$this->assertIsArray( $res );
		$this->assertSame( '9.9.9', $res['version'] );
		$this->assertStringContainsString( 'neurg-kreisverband-9.9.9.zip', $res['package'] );
	}

	public function test_update_check_ignores_same_version_or_unmet_php_or_untrusted_package() {
		set_transient(
			'gk_theme_update_manifest',
			array(
				'version'      => '0.11.1',
				'requires'     => '6.4',
				'requires_php' => '8.1',
				'url'          => 'https://neurg.de/',
				'package'      => 'https://github.com/neurg-de/kreisverband/releases/download/v0.11.1/neurg.zip',
			),
			HOUR_IN_SECONDS
		);
		$this->assertFalse( gk_check_theme_update( false, array( 'Version' => '0.11.1' ), 'neurg-kreisverband', array() ) );

		// Untrusted package host rejected.
		set_transient(
			'gk_theme_update_manifest',
			array(
				'version'      => '9.9.9',
				'requires'     => '6.4',
				'requires_php' => '8.1',
				'url'          => 'https://neurg.de/',
				'package'      => 'https://untrusted.example.com/neurg.zip',
			),
			HOUR_IN_SECONDS
		);
		$this->assertFalse( gk_check_theme_update( false, array( 'Version' => '0.11.1' ), 'neurg-kreisverband', array() ) );

		// Unmet PHP version rejected.
		set_transient(
			'gk_theme_update_manifest',
			array(
				'version'      => '9.9.9',
				'requires'     => '6.4',
				'requires_php' => '99.0',
				'url'          => 'https://neurg.de/',
				'package'      => 'https://neurg.de/neurg.zip',
			),
			HOUR_IN_SECONDS
		);
		$this->assertFalse( gk_check_theme_update( false, array( 'Version' => '0.11.1' ), 'neurg-kreisverband', array() ) );
	}
}
