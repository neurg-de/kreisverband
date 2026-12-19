<!doctype html>
<html <?php
/**
 * Header template.
 *
 * @package Neurg_Kreisverband
 */

language_attributes(); ?> class="no-js">
<head>
    <meta charset="utf-8">
    <script>document.documentElement.classList.replace('no-js','js');</script>
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <meta name="HandheldFriendly" content="True">
    <meta name="MobileOptimized" content="320">
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <meta name="theme-color" content="<?php echo esc_attr( apply_filters( 'gk_theme_color', '#0A321E' ) ); ?>">

    <link rel="icon" href="<?php echo esc_url( GK_URI . '/favicon.ico' ); ?>">
    <?php if ( file_exists( get_template_directory() . '/apple-touch-icon.png' ) ) : ?>
        <link rel="apple-touch-icon" href="<?php echo esc_url( GK_URI . '/apple-touch-icon.png' ); ?>">
    <?php endif; ?>

    <?php wp_head(); ?>
</head>
<?php
    // Determine OV context via zuordnung taxonomy.
    global $post;
    $gk_archive = gk_ov_subpage_context();
    $gk_archive = $gk_archive ? $gk_archive : gk_ov_news_context();
    $gk_ov_slug = $gk_archive ? $gk_archive['term']->slug : ( isset( $post ) ? gk_public_post_zuordnung_slug( $post->ID ) : '' );
    $gk_is_ov   = '' !== $gk_ov_slug && 'kreisverband' !== $gk_ov_slug;

if ( $gk_is_ov ) {
	$gk_ov_term   = get_term_by( 'slug', $gk_ov_slug, 'gk_zuordnung' );
	$homepage_id  = $gk_ov_term ? gk_get_ov_homepage_id( $gk_ov_term->term_id ) : 0;
	$gk_ov_home   = $homepage_id ? get_permalink( $homepage_id ) : home_url( '/' );
	$gk_ov_header = $gk_ov_term ? gk_get_ov_header( $gk_ov_term->term_id ) : '';

	// Walk up one level in N-layer hierarchies (falls back to root association).
	$gk_back_url   = home_url( '/' );
	$gk_back_abbr  = gk_association_label( 'primary', 'abbreviation' );
	$gk_back_title = 'Zur Hauptseite: ' . gk_association_label();
	if ( $gk_ov_term && function_exists( 'gk_get_node_parent' ) ) {
		$gk_parent_node = gk_get_node_parent( $gk_ov_term->term_id );
		if ( $gk_parent_node && ! gk_is_root_term( $gk_parent_node ) ) {
			$parent_url = function_exists( 'gk_get_node_public_url' ) ? gk_get_node_public_url( $gk_parent_node->term_id ) : '';
			if ( $parent_url ) {
				$parent_level  = function_exists( 'gk_get_node_level' ) ? gk_get_node_level( $gk_parent_node->term_id ) : array();
				$gk_back_url   = $parent_url;
				$gk_back_abbr  = ! empty( $parent_level['abbreviation'] ) ? $parent_level['abbreviation'] : $gk_parent_node->name;
				$gk_back_title = 'Zur übergeordneten Ebene: ' . $gk_parent_node->name;
			}
		}
	}
}
?>
<body <?php body_class( $gk_is_ov ? 'gk-ov-context' : '' ); ?>>
    
    <nav class="gk-skip-links" aria-label="Sprungmarken"><ul>
        <li><a href="#main" class="gk-skip-link">Direkt zum Inhalt</a></li>
        <li><a href="#hauptmenue" class="gk-skip-link gk-skip-link--desktop">Zur Navigation</a></li>
        <li><a href="#footer" class="gk-skip-link">Zum Fußbereich</a></li>
    </ul></nav>
    <style>
        .gk-skip-links { position: absolute; }
        .gk-skip-links ul { list-style: none; margin: 0; padding: 0; }
        .gk-skip-link {
            position: absolute;
            left: -9999px;
            top: auto;
            width: 1px;
            height: 1px;
            overflow: hidden;
            z-index: 100000;
        }
        @media (max-width: 767px) { .gk-skip-link--desktop { display: none; } }
        .gk-skip-link:focus {
            position: fixed;
            top: 6px;
            left: 6px;
            width: auto;
            height: auto;
            padding: 12px 24px;
            background: #0A321E;
            color: #fff;
            font-size: 1rem;
            font-weight: 700;
            text-decoration: none;
            border-radius: 4px;
            box-shadow: 0 2px 8px rgba(0,0,0,.3);
            outline: 2px solid #fff;
        }
    </style>

    <!-- header -->
    <header id="header">
        <div class="sitetitle">
            <h2><?php bloginfo( 'name' ); ?></h2>
            <h2><?php bloginfo( 'description' ); ?></h2>
        </div>

        <!-- mobile header -->
        <section class="header-mobile">
            <?php if ( $gk_is_ov ) : ?>
                <a href="<?php echo esc_url( $gk_back_url ); ?>" class="kv-back" title="<?php echo esc_attr( $gk_back_title ); ?>"><?php echo esc_html( $gk_back_abbr ); ?></a>
            <?php endif; ?>
            <a href="<?php echo esc_url( $gk_is_ov ? $gk_ov_home : home_url( '/' ) ); ?>" title="Zur Startseite" class="logolink">
                <?php if ( file_exists( GK_DIR . '/lib/images/logo_small.png' ) ) : ?>
                    <img src="<?php echo esc_url( GK_IMAGE_DIR . 'logo_small.png' ); ?>" width="500" height="500" alt="<?php bloginfo( 'name' ); ?>" />
                <?php endif; ?>
                <span class="gk-site-name"><?php echo $gk_is_ov ? esc_html( $gk_ov_header ) : esc_html( get_bloginfo( 'name' ) ); ?></span>
            </a>
            <button type="button" class="switch-menu" aria-expanded="false" aria-controls="nav-mobile" aria-label="Menü öffnen"><?php echo gk_icon( 'bars' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG from gk_icon(). ?></button>
        </section>
    </header>

    <!-- mobile menu -->
    <div id="nav-mobile" role="dialog" aria-modal="true" aria-label="Mobiles Menü">
        <div class="nav-mobile-view">
            <button type="button" class="switch-menu"><?php echo gk_icon( 'times' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG from gk_icon(). ?> Menü schließen</button>
            <div class="logo">
                <?php if ( $gk_is_ov ) : ?>
                    <a href="<?php echo esc_url( $gk_back_url ); ?>" class="kv-back" title="<?php echo esc_attr( $gk_back_title ); ?>"><?php echo esc_html( $gk_back_abbr ); ?></a>
                <?php endif; ?>
                <a href="<?php echo esc_url( $gk_is_ov ? $gk_ov_home : home_url( '/' ) ); ?>" title="Zur Startseite" class="logolink">
                    <?php if ( file_exists( GK_DIR . '/lib/images/logo_small.png' ) ) : ?>
                        <img src="<?php echo esc_url( GK_IMAGE_DIR . 'logo_small.png' ); ?>" width="500" height="500" alt="<?php bloginfo( 'name' ); ?>" />
                    <?php endif; ?>
                    <span class="gk-site-name"><?php echo $gk_is_ov ? esc_html( $gk_ov_header ) : esc_html( get_bloginfo( 'name' ) ); ?></span>
                </a>
                <span class="clearfix"></span>
            </div>

            <?php get_search_form(); ?>

            <?php if ( $gk_is_ov ) : ?>
                <nav class="ov" aria-label="Bereichsmenü">
                    <?php
                    ob_start();
                    gk_nav_ov( $gk_ov_slug );
                    $gk_mobile_ov_menu = trim( ob_get_clean() );
                    if ( '' !== $gk_mobile_ov_menu ) {
                        echo $gk_mobile_ov_menu; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output of wp_nav_menu() / gk_ov_subpage_menu_html().
                    } else {
                        gk_ov_navi( $gk_ov_slug );
                    }
                    ?>
                </nav>
            <?php endif; ?>

            <nav class="kv" aria-label="Mobiles Hauptmenü"><?php gk_nav_mobile(); ?></nav>
        </div>
        <div class="mobile-overlay"></div>
    </div>

    <!-- fixed desktop menu -->
    <div class="nav-wrap" id="nav-flyin"><div class="inner">
        <?php if ( $gk_is_ov ) : ?>
            <a href="<?php echo esc_url( $gk_back_url ); ?>" class="kv-back" title="<?php echo esc_attr( $gk_back_title ); ?>"><?php echo esc_html( $gk_back_abbr ); ?></a>
        <?php endif; ?>
        <div class="logo-desktop">
            <a href="<?php echo esc_url( $gk_is_ov ? $gk_ov_home : home_url( '/' ) ); ?>" title="Zur Startseite">
                <?php if ( file_exists( GK_DIR . '/lib/images/logo_small.png' ) ) : ?>
                    <img src="<?php echo esc_url( GK_IMAGE_DIR . 'logo_small.png' ); ?>" width="500" height="500" alt="<?php bloginfo( 'name' ); ?>" />
                <?php endif; ?>
                <span class="gk-site-name"><?php echo $gk_is_ov ? esc_html( $gk_ov_header ) : esc_html( get_bloginfo( 'name' ) ); ?></span>
            </a>
        </div>
        <nav class="nav-main" aria-label="Fixiertes Hauptmenü">
            <?php
            if ( $gk_is_ov ) {
				gk_nav_ov( $gk_ov_slug ); }
			?>
            <?php gk_nav_main(); ?>
        </nav>
    </div></div>

    <!-- normal desktop menu -->
    <div class="nav-wrap inner" id="nav-desktop">
        <nav class="nav-main" id="hauptmenue" aria-label="Hauptmenü">
            <?php if ( $gk_is_ov ) : ?>
                <a href="<?php echo esc_url( $gk_back_url ); ?>" class="kv-back" title="<?php echo esc_attr( $gk_back_title ); ?>"><?php echo esc_html( $gk_back_abbr ); ?></a>
            <?php endif; ?>
            <a href="<?php echo esc_url( $gk_is_ov ? $gk_ov_home : home_url( '/' ) ); ?>" title="Zur Startseite" class="logolink">
                <?php if ( file_exists( GK_DIR . '/lib/images/logo_small.png' ) ) : ?>
                    <img src="<?php echo esc_url( GK_IMAGE_DIR . 'logo_small.png' ); ?>" width="500" height="500" alt="<?php bloginfo( 'name' ); ?>" />
                <?php endif; ?>
                <span class="gk-site-name"><?php echo $gk_is_ov ? esc_html( $gk_ov_header ) : esc_html( get_bloginfo( 'name' ) ); ?></span>
            </a>
            <?php
            if ( $gk_is_ov ) {
				gk_nav_ov( $gk_ov_slug ); }
			?>
            <?php gk_nav_main(); ?>
        </nav>
    </div>

    <!-- search desktop (below nav) -->
    <div class="search-desktop" id="suche"><div class="inner">
        <?php get_search_form(); ?>
        <a href="#header"><?php echo gk_icon( 'times' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG from gk_icon(). ?> Suche schließen</a>
    </div></div>

    <?php gk_context_social_bar(); ?>
    <?php
    if ( function_exists( 'gk_render_hierarchy_breadcrumb' ) ) {
        gk_render_hierarchy_breadcrumb();
    }
    ?>
<!-- end header -->
