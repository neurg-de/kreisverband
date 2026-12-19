<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase -- Keep existing WordPress template assignments and routes compatible.

/**
 * Content single person ortsverband template.
 *
 * @package Neurg_Kreisverband
 */

$gk_post_id  = get_the_ID();
$amt      = get_post_meta( $gk_post_id, 'kr8mb_pers_pos_amt', true );
$email    = get_post_meta( $gk_post_id, 'kr8mb_pers_contact_email', true );
$www      = get_post_meta( $gk_post_id, 'kr8mb_pers_contact_www', true );
$shortbio = get_post_meta( $gk_post_id, 'kr8mb_pers_excerpt', true );

$contact      = array(
    'facebook' => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_facebook', true ),
    'twitter'  => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_twitter', true ),
    'insta'    => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_insta', true ),
    'tiktok'   => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_tiktok', true ),
    'threads'  => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_threads', true ),
    'mastodon' => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_mastodon', true ),
);
$social_links = gk_build_social_links( $contact );
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'clearfix single-person' ); ?> role="article">

    <?php if ( has_post_thumbnail() ) : ?>
        <div class="person-image"><?php the_post_thumbnail( 'medium' ); ?></div>
    <?php endif; ?>

    <header class="article-header">
        <h1 class="entry-title"><?php the_title(); ?></h1>
        <?php get_template_part( 'template-parts/person-affiliation', null, array( 'person_id' => $gk_post_id ) ); ?>
        <?php
        if ( $amt ) :
			?>
            <p class="funktion"><?php echo esc_html( $amt ); ?></p><?php endif; ?>
    </header>

    <section class="entry-content clearfix">
        <?php
        if ( $shortbio ) :
			?>
            <p class="short"><?php echo esc_html( $shortbio ); ?></p><?php endif; ?>
        <?php the_content(); ?>
    </section>

    <footer class="person-contact">
        <?php
        if ( $www ) :
			?>
            <p><a href="<?php echo esc_url( $www ); ?>" target="_blank" rel="noopener noreferrer"><?php echo gk_icon( 'home' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?> Website</a></p><?php endif; ?>
        <?php
        if ( $email ) :
			?>
            <p><a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo gk_icon( 'envelope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?> E-Mail</a></p><?php endif; ?>
        <?php gk_social_links_bar( $social_links ); ?>
    </footer>
</article>
