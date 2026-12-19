<?php
/**
 * Theme Setup: menus, theme support, scripts/styles, sidebars
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'after_setup_theme', 'gk_theme_setup' );
add_action( 'widgets_init', 'gk_register_sidebars' );
add_action( 'wp_enqueue_scripts', 'gk_enqueue_scripts', 999 );
add_action( 'after_setup_theme', 'gk_editor_styles' );


// ── Theme Support & Menus ────────────────────────────────────────────────────

/**
 * Theme setup.
 */
function gk_theme_setup() {
    // Thumbnails and image sizes.
    add_theme_support( 'post-thumbnails' );
    add_theme_support( 'title-tag' );
    add_theme_support( 'automatic-feed-links' );
    add_theme_support( 'menus' );

    add_image_size( 'thumbnail', 500, 500, false );
    add_image_size( 'medium', 400, 600, false );
    add_image_size( 'large', 1200, 1800, false );
    add_image_size( 'titelbild', 930, 465, true );
    add_image_size( 'listenansicht', 350, 220, true );
    add_image_size( '350uncropped', 350 );

    // Register navigation menus — KV defaults.
    register_nav_menus(
        array(
			'nav-main'   => __( 'Hauptmenü', 'neurg-kreisverband' ),
			'nav-footer' => __( 'Links in der Fußleiste', 'neurg-kreisverband' ),
			'nav-mobile' => __( 'Menü für Mobilgeräte', 'neurg-kreisverband' ),
			'nav-sozial' => __( 'Soziale Netzwerke', 'neurg-kreisverband' ),
        )
    );

    // Stop scaling down big images.
    add_filter( 'big_image_size_threshold', '__return_false' );

    // Clean up WP head.
    remove_action( 'wp_head', 'rsd_link' );
    remove_action( 'wp_head', 'wlwmanifest_link' );
    remove_action( 'wp_head', 'wp_generator' );
    remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
    remove_action( 'wp_print_styles', 'print_emoji_styles' );

    // Disable comments site-wide.
    add_filter( 'comments_open', '__return_false', 20, 2 );
    add_filter( 'pings_open', '__return_false', 20, 2 );
}


// ── Scripts & Styles ─────────────────────────────────────────────────────────

/**
 * Enqueue scripts.
 */
function gk_enqueue_scripts() {
    if ( is_admin() ) {
		return;
    }

    // Styles (100% self-hosted — zero external CDN requests for DSGVO compliance).
    wp_enqueue_style( 'gk-main', GK_URI . '/lib/css/main.css', array(), GK_VERSION );
    $custom_font_css = gk_local_heading_font_css();
    if ( $custom_font_css ) {
        wp_add_inline_style( 'gk-main', $custom_font_css );
    }

    // Scripts.
    wp_enqueue_script( 'jquery' );
    wp_enqueue_script( 'gk-scripts', GK_URI . '/lib/js/scripts.js', array( 'jquery' ), GK_VERSION, true );
    wp_enqueue_script( 'gk-responsive-tabs', GK_URI . '/lib/js/responsiveTabs.min.js', array( 'jquery' ), GK_VERSION, true );
}

/**
 * Sanitize an optional locally-hosted heading font URL (same-origin only, DSGVO-safe).
 *
 * @param string $url Submitted font URL.
 * @return string Local font URL or empty string.
 */
function gk_sanitize_local_font_url( $url ) {
    $url = esc_url_raw( trim( (string) $url ) );
    if ( '' === $url ) {
        return '';
    }
    $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
    $font_host = wp_parse_url( $url, PHP_URL_HOST );
    if ( ! $site_host || ! $font_host || strtolower( $site_host ) !== strtolower( $font_host ) ) {
        return '';
    }
    $path = (string) wp_parse_url( $url, PHP_URL_PATH );
    if ( ! preg_match( '/\.(woff2|woff)$/i', $path ) ) {
        return '';
    }
    return $url;
}

/**
 * Emit @font-face CSS if a local GrueneTypeNeue font file was configured in Customizer.
 *
 * @return string Inline CSS or empty string.
 */
function gk_local_heading_font_css() {
    $url = gk_sanitize_local_font_url( get_theme_mod( 'gk_heading_font_url', '' ) );
    if ( '' === $url ) {
        return '';
    }
    $format = preg_match( '/\.woff2$/i', (string) wp_parse_url( $url, PHP_URL_PATH ) ) ? 'woff2' : 'woff';
    return "@font-face{font-family:'GrueneType';src:url('" . esc_url( $url ) . "') format('" . $format . "');font-weight:100 900;font-style:normal;font-display:swap;}";
}


// ── Editor Styles ────────────────────────────────────────────────────────────

/**
 * Editor styles.
 */
function gk_editor_styles() {
    add_editor_style( 'lib/css/editor.css' );
}


// ── Body Class for Design Theme ─────────────────────────────────────────────

/**
 * Body class design theme.
 *
 * @param string[] $classes Body CSS classes.
 */
function gk_body_class_design_theme( $classes ) {
    $classes[] = 'design-grundlagen2024';
    if ( ! get_theme_mod( 'gk_dark_mode', true ) ) {
        $classes[] = 'no-dark-mode';
    }
    return $classes;
}
add_filter( 'body_class', 'gk_body_class_design_theme' );


// ── Customizer ──────────────────────────────────────────────────────────────

add_action( 'customize_register', 'gk_theme_customizer' );

/**
 * Theme customizer.
 *
 * @param WP_Customize_Manager $wp_customize Customizer manager.
 */
function gk_theme_customizer( $wp_customize ) {

    $wp_customize->add_section(
        'gk_theme',
        array(
			'title'    => __( 'Theme-Einstellungen', 'neurg-kreisverband' ),
			'priority' => 30,
        )
    );

    $wp_customize->add_setting(
        'gk_dark_mode',
        array(
			'default'           => true,
			'sanitize_callback' => 'wp_validate_boolean',
        )
    );
    $wp_customize->add_control(
        'gk_dark_mode',
        array(
			'label'       => __( 'Dark Mode', 'neurg-kreisverband' ),
			'description' => __( 'Automatischer Dark Mode basierend auf den Geräte-Einstellungen der Besucher.', 'neurg-kreisverband' ),
			'section'     => 'gk_theme',
			'type'        => 'checkbox',
        )
    );

    $wp_customize->add_setting(
        'gk_heading_font_url',
        array(
			'default'           => '',
			'sanitize_callback' => 'gk_sanitize_local_font_url',
        )
    );
    $wp_customize->add_control(
        'gk_heading_font_url',
        array(
			'label'       => __( 'Lokale Überschriften-Schriftart (GrueneTypeNeue)', 'neurg-kreisverband' ),
			'description' => __( 'Optional: Lade die lizenzierte GrueneTypeNeue (.woff2 oder .woff) auf den eigenen Server hoch und füge die lokale URL hier ein. Ohne Eintrag wird die eingebundene PT Sans verwendet – ohne externe Server-Anfragen (DSGVO-konform).', 'neurg-kreisverband' ),
			'section'     => 'gk_theme',
			'type'        => 'url',
        )
    );
}


// ── Sidebars ─────────────────────────────────────────────────────────────────

/**
 * Register sidebars.
 */
function gk_register_sidebars() {
    register_sidebar(
        array(
			'name'          => 'Infospalte',
			'description'   => 'Infospalte für Widgets. Wird auf den meisten Seiten angezeigt.',
			'id'            => 'infospalte',
			'before_widget' => '<li id="%1$s" class="widget %2$s">',
			'after_widget'  => '</li>',
			'before_title'  => '<h3 class="widgettitle">',
			'after_title'   => '</h3>',
        )
    );

    register_sidebar(
        array(
			'name'          => 'Startseite - Artikel',
			'description'   => 'Artikel auf der Startseite',
			'id'            => 'hometeaser',
			'before_widget' => '<article id="%1$s" class="clearfix %2$s">',
			'after_widget'  => '</article>',
			'before_title'  => '<h1>',
			'after_title'   => '</h1>',
        )
    );

    register_sidebar(
        array(
			'name'          => 'Startseite - Actionbox',
			'description'   => 'Drei Widgets auf der Startseite',
			'id'            => 'homeone',
			'before_widget' => '<div id="%1$s" class="widget %2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h2>',
			'after_title'   => '</h2>',
        )
    );

    register_sidebar(
        array(
			'name'          => 'Startseite - Infoleiste',
			'description'   => 'Infospalte der Startseite',
			'id'            => 'hometwo',
			'before_widget' => '<div id="%1$s" class="widget %2$s">',
			'after_widget'  => '</div>',
			'before_title'  => '<h3>',
			'after_title'   => '</h3>',
        )
    );

    register_sidebar(
        array(
			'name'          => 'Presse',
			'description'   => 'Widgets in der Kategorie Presse',
			'id'            => 'presse',
			'before_widget' => '<li id="%1$s" class="widget %2$s">',
			'after_widget'  => '</li>',
			'before_title'  => '<h3 class="widgettitle">',
			'after_title'   => '</h3>',
        )
    );

    register_sidebar(
        array(
			'name'          => 'Fußleiste',
			'description'   => 'Platz für Widgets in der Fußleiste.',
			'id'            => 'fussleiste',
			'before_widget' => '<li id="%1$s" class="widget %2$s">',
			'after_widget'  => '</li>',
			'before_title'  => '<h3 class="widgettitle">',
			'after_title'   => '</h3>',
        )
    );
}


// ── Navigation Helpers ───────────────────────────────────────────────────────

/**
 * Nav main.
 */
function gk_nav_main() {
    wp_nav_menu(
        array(
			'container'      => false,
			'menu_class'     => 'navigation clearfix',
			'theme_location' => 'nav-main',
			'depth'          => 3,
			'fallback_cb'    => 'gk_nav_fallback',
        )
    );
}

/**
 * Output the OV header menu for the given zuordnung slug.
 *
 * @param string $ov_slug OV taxonomy slug.
 */
function gk_nav_ov( $ov_slug ) {
    $location = 'nav-' . $ov_slug;
    if ( ! has_nav_menu( $location ) ) {
        // Without an assigned menu, still offer the automatic OV subpages.
        $term  = function_exists( 'gk_ov_subpage_menu_html' ) ? gk_get_ov_term( $ov_slug ) : null;
        $items = $term ? gk_ov_subpage_menu_html( $term ) : '';
        if ( $items ) {
            echo '<ul class="navigation clearfix nav-ov">' . $items . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in gk_ov_subpage_menu_html().
        }
        return;
    }
    wp_nav_menu(
        array(
			'container'      => false,
			'menu_class'     => 'navigation clearfix nav-ov',
			'theme_location' => $location,
			'depth'          => 3,
			'fallback_cb'    => false,
        )
    );
}

/**
 * Nav mobile.
 */
function gk_nav_mobile() {
    wp_nav_menu(
        array(
			'container'      => false,
			'menu_class'     => 'navigation clearfix',
			'theme_location' => 'nav-mobile',
			'depth'          => 3,
        )
    );
}

/**
 * Nav footer.
 *
 * @param string $zuordnung_slug KV or OV taxonomy slug.
 */
function gk_nav_footer( $zuordnung_slug = '' ) {
    // Walk ancestor chain (Self -> Parent -> ... -> Root) for a chapter footer menu, falling back to nav-footer.
    $location = 'nav-footer';
    if ( $zuordnung_slug ) {
        $term  = get_term_by( 'slug', $zuordnung_slug, 'gk_zuordnung' );
        $chain = ( $term && ! is_wp_error( $term ) && function_exists( 'gk_get_node_ancestors' ) )
            ? gk_get_node_ancestors( $term->term_id, true )
            : ( $term && ! is_wp_error( $term ) ? array( $term ) : array() );
        foreach ( $chain as $node ) {
            $candidate = 'nav-' . $node->slug . '-footer';
            if ( has_nav_menu( $candidate ) ) {
                $location = $candidate;
                break;
            }
        }
    }
    wp_nav_menu(
        array(
			'container'      => false,
			'menu_class'     => 'navigation clearfix nav-footer',
			'theme_location' => $location,
			'depth'          => 1,
			'fallback_cb'    => false,
        )
    );
}

/**
 * Nav social.
 */
function gk_nav_social() {
    wp_nav_menu(
        array(
			'container'      => false,
			'menu_class'     => 'navigation clearfix nav-sozial',
			'theme_location' => 'nav-sozial',
			'depth'          => 1,
			'fallback_cb'    => false,
        )
    );
}

/**
 * Nav fallback.
 */
function gk_nav_fallback() {
    wp_page_menu(
        array(
			'show_home'  => true,
			'menu_class' => 'navigation nav-fallback clearfix',
        )
    );
}

// Backwards compatibility aliases.
/**
 * Nav main.
 */
function kr8_nav_main() {
	gk_nav_main(); }
/**
 * Nav mobile.
 */
function kr8_nav_mobile() {
	gk_nav_mobile(); }
/**
 * Nav footer.
 */
function kr8_nav_footer() {
	gk_nav_footer(); }
/**
 * Nav social.
 */
function kr8_nav_social() {
	gk_nav_social(); }


// ── Search Form ──────────────────────────────────────────────────────────────

add_filter( 'get_search_form', 'gk_search_form' );
/**
 * Search form.
 */
function gk_search_form() {
    $input_id = wp_unique_id( 'gk-search-' );
    return '<section class="suche"><form role="search" method="get" class="searchform" action="' . esc_url( home_url( '/' ) ) . '">'
        . '<label for="' . esc_attr( $input_id ) . '" class="screen-reader-text">' . esc_html__( 'Suche', 'neurg-kreisverband' ) . '</label>'
        . '<input type="search" name="s" id="' . esc_attr( $input_id ) . '" class="seachphrase" value="' . esc_attr( get_search_query() ) . '" placeholder="' . esc_attr__( 'Suchbegriff eingeben …', 'neurg-kreisverband' ) . '" />'
        . '<button type="submit" class="button-submit gk-btn gk-btn--primary">' . gk_icon( 'search' ) . ' <span class="text">' . esc_html__( 'Suchen', 'neurg-kreisverband' ) . '</span></button>'
        . '</form></section>';
}


// ── Image Handling ───────────────────────────────────────────────────────────

// Remove wrapping paragraphs from images.
add_filter( 'the_content', 'gk_filter_ptags_on_images' );
/**
 * Filter ptags on images.
 *
 * @param string $content Content HTML.
 */
function gk_filter_ptags_on_images( $content ) {
    return preg_replace( '/<p>\s*(<a .*>)?\s*(<img .* \/>)\s*(<\/a>)?\s*<\/p>/iU', '\1\2\3', $content );
}

// Make all image sizes available in editor.
add_filter( 'image_size_names_choose', 'gk_image_sizes_choose' );
/**
 * Image sizes choose.
 *
 * @param array $sizes Registered image sizes.
 */
function gk_image_sizes_choose( $sizes ) {
    global $_wp_additional_image_sizes;
    $custom = array();
    if ( is_array( $_wp_additional_image_sizes ) ) {
        foreach ( $_wp_additional_image_sizes as $key => $value ) {
            $custom[ $key ] = ucwords( str_replace( '-', ' ', $key ) );
        }
    }
    return array_merge( $custom, $sizes );
}


// Social share is now in inc/social-share.php.


// ── Pagination & Excerpt ─────────────────────────────────────────────────────

/**
 * Accessible archive/blog/search pagination helper.
 */
function gk_page_navi() {
	the_posts_pagination(
		array(
			'mid_size'           => 2,
			'prev_text'          => '&laquo; ' . esc_html__( 'Zurück', 'neurg-kreisverband' ),
			'next_text'          => esc_html__( 'Weiter', 'neurg-kreisverband' ) . ' &raquo;',
			'screen_reader_text' => esc_html__( 'Beitragsnavigation', 'neurg-kreisverband' ),
		)
	);
}

add_filter( 'excerpt_more', 'gk_excerpt_more' );
/**
 * Excerpt more.
 */
function gk_excerpt_more() {
    return '...';
}
