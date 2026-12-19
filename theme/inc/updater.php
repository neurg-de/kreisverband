<?php
/**
 * Native WordPress 1-Click Theme Auto-Updater (via Update URI).
 *
 * Hooks into WordPress 5.8+'s `update_themes_neurg.de` filter to check
 * https://neurg.de/update.json (backed by GitHub Releases) so non-technical
 * volunteers receive theme updates directly inside Dashboard -> Aktualisierungen
 * with a single click—no manual ZIP downloads needed.
 *
 * Opt-out: define( 'GK_DISABLE_AUTO_UPDATES', true );
 *          or add_filter( 'gk_enable_auto_updates', '__return_false' );
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return the trusted update manifest URL.
 *
 * @return string
 */
function gk_update_manifest_url() {
	/**
	 * Filter the update manifest URL used by the theme updater.
	 *
	 * @param string $url Default manifest URL.
	 */
	return (string) apply_filters( 'gk_update_manifest_url', 'https://neurg.de/update.json' );
}

/**
 * Verify that an update download URL uses HTTPS and comes from a trusted release host.
 *
 * @param string $url Candidate package URL.
 * @return string Trusted URL or empty string.
 */
function gk_validate_update_package_url( $url ) {
	$url = esc_url_raw( trim( (string) $url ), array( 'https' ) );
	if ( '' === $url ) {
		return '';
	}
	$host          = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$trusted_hosts = (array) apply_filters(
		'gk_update_trusted_hosts',
		array(
			'neurg.de',
			'www.neurg.de',
			'github.com',
			'objects.githubusercontent.com',
			'release-assets.githubusercontent.com',
		)
	);
	return in_array( $host, $trusted_hosts, true ) ? $url : '';
}

/**
 * Fetch and cache the remote release manifest.
 *
 * @param bool $force_refresh Bypass transient cache when true.
 * @return array|null Normalized manifest array or null on failure.
 */
function gk_fetch_update_manifest( $force_refresh = false ) {
	if ( ( defined( 'GK_DISABLE_AUTO_UPDATES' ) && GK_DISABLE_AUTO_UPDATES ) || ! apply_filters( 'gk_enable_auto_updates', true ) ) {
		return null;
	}

	$cache_key = 'gk_theme_update_manifest';
	if ( ! $force_refresh ) {
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return ! empty( $cached['version'] ) ? $cached : null;
		}
	}

	$response = wp_remote_get(
		gk_update_manifest_url(),
		array(
			'timeout'    => 6,
			'user-agent' => 'Neurg-Theme/' . ( defined( 'GK_VERSION' ) ? GK_VERSION : '1.0.0' ) . '; ' . home_url( '/' ),
			'headers'    => array( 'Accept' => 'application/json' ),
		)
	);

	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		// Short negative cache so offline / air-gapped sites never stall admin loads.
		set_transient( $cache_key, array(), HOUR_IN_SECONDS );
		return null;
	}

	$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $decoded ) || empty( $decoded['version'] ) || ! is_string( $decoded['version'] ) ) {
		set_transient( $cache_key, array(), HOUR_IN_SECONDS );
		return null;
	}

	$version = preg_replace( '/^v/i', '', trim( $decoded['version'] ) );
	$package = gk_validate_update_package_url( $decoded['package'] ?? '' );
	$info    = esc_url_raw( (string) ( $decoded['url'] ?? 'https://neurg.de/' ), array( 'https' ) );

	if ( ! preg_match( '/^\d+\.\d+\.\d+$/', $version ) || '' === $package ) {
		set_transient( $cache_key, array(), HOUR_IN_SECONDS );
		return null;
	}

	$manifest = array(
		'version'      => $version,
		'url'          => $info ? $info : 'https://neurg.de/',
		'package'      => $package,
		'requires'     => sanitize_text_field( (string) ( $decoded['requires'] ?? '6.4' ) ),
		'requires_php' => sanitize_text_field( (string) ( $decoded['requires_php'] ?? '8.1' ) ),
	);

	set_transient( $cache_key, $manifest, 12 * HOUR_IN_SECONDS );
	return $manifest;
}

/**
 * Hook into WordPress native `update_themes_{hostname}` updater.
 *
 * @param array|false $update      Existing update payload.
 * @param array       $theme_data  Theme headers from style.css.
 * @param string      $theme_slug  Theme directory slug.
 * @param string[]    $locales     Requested locales.
 * @return array|false
 */
function gk_check_theme_update( $update, $theme_data, $theme_slug, $locales ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress filter signature.
	if ( ! empty( $update ) ) {
		return $update;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress core triggers update check via ?force-check=1 on update-core.php.
	$force    = ! empty( $_GET['force-check'] );
	$manifest = gk_fetch_update_manifest( $force );
	if ( ! $manifest ) {
		return false;
	}

	$package = gk_validate_update_package_url( $manifest['package'] ?? '' );
	if ( '' === $package ) {
		return false;
	}

	$current_version = (string) ( $theme_data['Version'] ?? ( defined( 'GK_VERSION' ) ? GK_VERSION : '0.0.0' ) );
	if ( ! version_compare( $manifest['version'], $current_version, '>' ) ) {
		return false;
	}

	// Ensure server meets minimum PHP & WP version requirements before offering update.
	if ( version_compare( PHP_VERSION, $manifest['requires_php'], '<' ) ) {
		return false;
	}
	global $wp_version;
	if ( ! empty( $wp_version ) && version_compare( $wp_version, $manifest['requires'], '<' ) ) {
		return false;
	}

	return array(
		'theme'        => $theme_slug,
		'version'      => $manifest['version'],
		'url'          => $manifest['url'],
		'package'      => $package,
		'requires'     => $manifest['requires'],
		'requires_php' => $manifest['requires_php'],
	);
}
add_filter( 'update_themes_neurg.de', 'gk_check_theme_update', 10, 4 );

/**
 * Clear the cached update manifest right after a theme upgrade completes.
 *
 * @param WP_Upgrader $upgrader Upgrader instance.
 * @param array       $options  Upgrade metadata.
 */
function gk_clear_update_cache_after_upgrade( $upgrader, $options ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WordPress action signature.
	if ( isset( $options['type'] ) && 'theme' === $options['type'] ) {
		delete_transient( 'gk_theme_update_manifest' );
	}
}
add_action( 'upgrader_process_complete', 'gk_clear_update_cache_after_upgrade', 10, 2 );
