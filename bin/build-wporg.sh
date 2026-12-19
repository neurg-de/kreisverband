#!/usr/bin/env bash
set -euo pipefail

# Build WordPress.org-compliant split packages:
#   1. dist/wporg/neurg-{VERSION}.zip          (Presentation-only theme)
#   2. dist/wporg/neurg-verband-{VERSION}.zip  (Companion plugin with CPTs, N-layer hierarchy, blocks, roles)

THEME_DIR="theme"
DISTIGNORE=".distignore"
OUT_DIR="dist/wporg"

VERSION=$(sed -n 's/^Version: *//p' "$THEME_DIR/style.css" | tr -d '[:space:]')
if [[ -z "$VERSION" ]]; then
    echo "ERROR: Could not read Version from $THEME_DIR/style.css" >&2
    exit 1
fi

echo "Building WordPress.org split packages for v${VERSION} ..."

echo "  Compiling SCSS..."
npx sass "$THEME_DIR/lib/scss:$THEME_DIR/lib/css" --style=compressed --no-source-map

mkdir -p "$OUT_DIR"
BUILD_DIR=$(mktemp -d)
trap 'rm -rf "$BUILD_DIR"' EXIT

# ── 1. Presentation-Only Theme (neurg) ──────────────────────────────────────

THEME_SLUG="neurg"
cp -r "$THEME_DIR" "$BUILD_DIR/$THEME_SLUG"

if [[ -f "$DISTIGNORE" ]]; then
    while IFS= read -r pattern; do
        pattern=$(echo "$pattern" | sed 's/#.*//' | xargs)
        [[ -z "$pattern" ]] && continue
        find "$BUILD_DIR/$THEME_SLUG" -name "$pattern" -exec rm -rf {} + 2>/dev/null || true
    done < "$DISTIGNORE"
fi

# Remove plugin-territory PHP modules from the presentation theme.
find "$BUILD_DIR/$THEME_SLUG/inc" -maxdepth 1 -type f \
    ! -name 'icons.php' \
    ! -name 'theme-setup.php' \
    -delete
rm -rf "$BUILD_DIR/$THEME_SLUG/inc/home-variants"
rm -f "$BUILD_DIR/$THEME_SLUG/inc/dev-seed-data.php"

# WordPress.org themes must not declare an external Update URI or bundle proprietary party fonts.
sed '/^Update URI:/d' "$BUILD_DIR/$THEME_SLUG/style.css" > "$BUILD_DIR/$THEME_SLUG/style.css.tmp"
mv "$BUILD_DIR/$THEME_SLUG/style.css.tmp" "$BUILD_DIR/$THEME_SLUG/style.css"
rm -f "$BUILD_DIR/$THEME_SLUG/lib/fonts/GrueneTypeNeue-"* "$BUILD_DIR/$THEME_SLUG/lib/fonts/BereitBold-"*
for css_file in "$BUILD_DIR/$THEME_SLUG/lib/css/main.css" "$BUILD_DIR/$THEME_SLUG/lib/css/editor.css"; do
    if [[ -f "$css_file" ]]; then
        perl -0777 -pe "s/\@font-face\{font-family:['\"]?GrueneType['\"]?[^}]*\}//g" "$css_file" > "${css_file}.tmp"
        mv "${css_file}.tmp" "$css_file"
    fi
done

cat > "$BUILD_DIR/$THEME_SLUG/functions.php" <<'PHP'
<?php
/**
 * Neurg Theme (WordPress.org Presentation Edition)
 *
 * Designed to pair with the companion plugin "Neurg Verband" for N-layer
 * Green Party chapter hierarchies, events, people, maps, and visual blocks.
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'GK_VERSION' ) ) {
	define( 'GK_VERSION', '__VERSION__' );
}
if ( ! defined( 'GK_DIR' ) ) {
	define( 'GK_DIR', get_template_directory() );
}
if ( ! defined( 'GK_URI' ) ) {
	define( 'GK_URI', get_template_directory_uri() );
}
if ( ! defined( 'GK_IMAGE_DIR' ) ) {
	define( 'GK_IMAGE_DIR', GK_URI . '/lib/images/' );
}
if ( ! defined( 'GK_SCRIPT_DIR' ) ) {
	define( 'GK_SCRIPT_DIR', GK_URI . '/lib/js/' );
}
if ( ! defined( 'IMAGE_DIR' ) ) {
	define( 'IMAGE_DIR', GK_IMAGE_DIR );
}
if ( ! defined( 'SCRIPT_DIR' ) ) {
	define( 'SCRIPT_DIR', GK_SCRIPT_DIR );
}
if ( ! isset( $content_width ) ) {
	$content_width = 783;
}

require_once GK_DIR . '/inc/icons.php';
require_once GK_DIR . '/inc/theme-setup.php';

/**
 * Show a friendly admin notice if the companion plugin is not active yet.
 */
function neurg_companion_plugin_notice() {
	if ( defined( 'NEURG_VERBAND_PLUGIN' ) || ! current_user_can( 'install_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-info is-dismissible"><p>';
	echo '<strong>' . esc_html__( 'Neurg Theme:', 'neurg-kreisverband' ) . '</strong> ';
	echo esc_html__( 'Installiere und aktiviere das kostenlose Begleit-Plugin „Neurg Verband“ für Gliederungen auf beliebig vielen Ebenen, Termine, Personen, interaktive Karten und Gutenberg-Blöcke.', 'neurg-kreisverband' );
	echo '</p></div>';
}
add_action( 'admin_notices', 'neurg_companion_plugin_notice' );
PHP

# Substitute actual version cleanly (portable BSD/GNU awk).
awk -v ver="$VERSION" '{ gsub(/__VERSION__/, ver); print }' "$BUILD_DIR/$THEME_SLUG/functions.php" > "$BUILD_DIR/$THEME_SLUG/functions.php.tmp"
mv "$BUILD_DIR/$THEME_SLUG/functions.php.tmp" "$BUILD_DIR/$THEME_SLUG/functions.php"

THEME_ZIP="$OUT_DIR/${THEME_SLUG}-${VERSION}.zip"
rm -f "$THEME_ZIP"
(cd "$BUILD_DIR" && zip -rq "$OLDPWD/$THEME_ZIP" "$THEME_SLUG" -x '*.DS_Store' -x '__MACOSX/*')

# ── 2. Companion Plugin (neurg-verband) ─────────────────────────────────────

PLUGIN_SLUG="neurg-verband"
mkdir -p "$BUILD_DIR/$PLUGIN_SLUG/inc" "$BUILD_DIR/$PLUGIN_SLUG/lib/js" "$BUILD_DIR/$PLUGIN_SLUG/lib/css"

cp -r "$THEME_DIR/inc/." "$BUILD_DIR/$PLUGIN_SLUG/inc/"
rm -f "$BUILD_DIR/$PLUGIN_SLUG/inc/theme-setup.php" \
      "$BUILD_DIR/$PLUGIN_SLUG/inc/updater.php" \
      "$BUILD_DIR/$PLUGIN_SLUG/inc/dev-seed-data.php"

cp "$THEME_DIR"/lib/js/*.js "$BUILD_DIR/$PLUGIN_SLUG/lib/js/"
if [[ -f "$THEME_DIR/lib/css/kreiskarte-generator.css" ]]; then
    cp "$THEME_DIR/lib/css/kreiskarte-generator.css" "$BUILD_DIR/$PLUGIN_SLUG/lib/css/"
fi
if [[ -f "$THEME_DIR/LICENSE" ]]; then
    cp "$THEME_DIR/LICENSE" "$BUILD_DIR/$PLUGIN_SLUG/LICENSE"
fi

cat > "$BUILD_DIR/$PLUGIN_SLUG/neurg-verband.php" <<'PHP'
<?php
/**
 * Plugin Name:       Neurg Verband
 * Plugin URI:        https://neurg.de/
 * Description:       Mehrstufige Verbandsstruktur (beliebig viele Ebenen), Termine, Personen, interaktive Verbandskarten, Rollenrechte und Gutenberg-Blöcke für grüne Gliederungen.
 * Version:           __VERSION__
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Severin Kistner
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       neurg-kreisverband
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NEURG_VERBAND_PLUGIN', true );
define( 'NEURG_VERBAND_VERSION', '__VERSION__' );
define( 'NEURG_VERBAND_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEURG_VERBAND_URI', untrailingslashit( plugin_dir_url( __FILE__ ) ) );

/**
 * Load modular association core once the active theme has initialized.
 */
function neurg_verband_bootstrap() {
	if ( ! defined( 'GK_VERSION' ) ) {
		define( 'GK_VERSION', NEURG_VERBAND_VERSION );
	}
	if ( ! defined( 'GK_DIR' ) ) {
		define( 'GK_DIR', untrailingslashit( NEURG_VERBAND_DIR ) );
	}
	if ( ! defined( 'GK_URI' ) ) {
		define( 'GK_URI', NEURG_VERBAND_URI );
	}
	if ( ! function_exists( 'gk_icon' ) && file_exists( NEURG_VERBAND_DIR . 'inc/icons.php' ) ) {
		require_once NEURG_VERBAND_DIR . 'inc/icons.php';
	}

	$modules = array(
		'association.php',
		'hierarchy.php',
		'post-types.php',
		'meta-boxes.php',
		'person-affiliation.php',
		'abteilung-meta.php',
		'shortcodes.php',
		'team-carousel.php',
		'ortsverband.php',
		'ov-home.php',
		'ov-editor.php',
		'ov-subpages.php',
		'roles.php',
		'settings.php',
		'events.php',
		'event-scopes.php',
		'setup-wizard.php',
		'seo.php',
		'donation.php',
		'contact-form.php',
		'cookie-consent.php',
		'social-links.php',
		'social-share.php',
		'blocks.php',
		'admin.php',
		'widgets.php',
		'kreiskarte.php',
		'kreiskarte-generator.php',
	);

	foreach ( $modules as $module ) {
		$path = NEURG_VERBAND_DIR . 'inc/' . $module;
		if ( file_exists( $path ) ) {
			require_once $path;
		}
	}
}
add_action( 'after_setup_theme', 'neurg_verband_bootstrap', 1 );
PHP

awk -v ver="$VERSION" '{ gsub(/__VERSION__/, ver); print }' "$BUILD_DIR/$PLUGIN_SLUG/neurg-verband.php" > "$BUILD_DIR/$PLUGIN_SLUG/neurg-verband.php.tmp"
mv "$BUILD_DIR/$PLUGIN_SLUG/neurg-verband.php.tmp" "$BUILD_DIR/$PLUGIN_SLUG/neurg-verband.php"

cat > "$BUILD_DIR/$PLUGIN_SLUG/readme.txt" <<EOF
=== Neurg Verband ===
Contributors: severinkistner
Tags: events, organization, hierarchy, map, gutenberg-blocks
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: ${VERSION}
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Begleit-Plugin für das Neurg-Theme: beliebig tiefe Verbandsstrukturen, Termine mit iCal, Personen & Abteilungen, interaktive OpenStreetMap-Karten und visuelle Blöcke.

== Description ==

Neurg Verband stellt alle funktionalen Bausteine für grüne Gliederungen von der Basisgruppe bis zum Bundesverband bereit – komplett DSGVO-konform ohne externe CDNs.
EOF

PLUGIN_ZIP="$OUT_DIR/${PLUGIN_SLUG}-${VERSION}.zip"
rm -f "$PLUGIN_ZIP"
(cd "$BUILD_DIR" && zip -rq "$OLDPWD/$PLUGIN_ZIP" "$PLUGIN_SLUG" -x '*.DS_Store' -x '__MACOSX/*')

echo ""
echo "  ✓ Theme (WP.org):  $THEME_ZIP ($(du -h "$THEME_ZIP" | cut -f1))"
echo "  ✓ Plugin (WP.org): $PLUGIN_ZIP ($(du -h "$PLUGIN_ZIP" | cut -f1))"
echo ""
