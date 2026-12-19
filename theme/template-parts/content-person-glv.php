<?php
/**
 * Content person glv template.
 *
 * @package Neurg_Kreisverband
 */

$amt      = get_post_meta( get_the_ID(), 'kr8mb_pers_pos_amt', true );
$email    = get_post_meta( get_the_ID(), 'kr8mb_pers_contact_email', true );
$telefon  = get_post_meta( get_the_ID(), 'kr8mb_pers_contact_telefon', true );
$www      = get_post_meta( get_the_ID(), 'kr8mb_pers_contact_www', true );
$facebook = get_post_meta( get_the_ID(), 'kr8mb_pers_contact_facebook', true );
$twitter  = get_post_meta( get_the_ID(), 'kr8mb_pers_contact_twitter', true );
$insta    = get_post_meta( get_the_ID(), 'kr8mb_pers_contact_insta', true );
$shortbio = get_post_meta( get_the_ID(), 'kr8mb_pers_excerpt', true );
$details  = get_post_meta( get_the_ID(), 'kr8mb_pers_pos_details', true );
?>
<article id="post-<?php the_ID(); ?>" <?php post_class( 'clearfix' ); ?> role="article">
    <?php if ( has_post_thumbnail() ) : ?>
        <?php the_post_thumbnail( 'thumbnail' ); ?>
    <?php endif; ?>

    <header class="article-header">
        <h3><?php the_title(); ?></h3>
    </header>

    <section class="entry-content">
        <?php
        if ( $amt ) :
			?>
            <p class="funktion"><?php echo esc_html( $amt ); ?></p><?php endif; ?>
        <?php
        if ( $shortbio ) :
			?>
            <p class="short"><?php echo esc_html( $shortbio ); ?></p><?php endif; ?>
        <p class="contact">
            <?php
            if ( $www ) :
				?>
                <a href="<?php echo esc_url( $www ); ?>" title="Website" class="www" target="_blank" rel="noopener noreferrer"><?php echo gk_icon( 'home' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></a><?php endif; ?>
            <?php
            if ( $facebook ) :
				?>
                <a href="<?php echo esc_url( $facebook ); ?>" title="Facebook" class="facebook" target="_blank" rel="noopener noreferrer"><?php echo gk_icon( 'facebook' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></a><?php endif; ?>
            <?php
            if ( $insta ) :
				?>
                <a href="https://www.instagram.com/<?php echo esc_attr( $insta ); ?>" title="Instagram" class="instagram" target="_blank" rel="noopener noreferrer"><?php echo gk_icon( 'instagram' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></a><?php endif; ?>
            <?php
            if ( $twitter ) :
				?>
                <a href="https://x.com/<?php echo esc_attr( $twitter ); ?>" title="X" class="twitter" target="_blank" rel="noopener noreferrer"><?php echo gk_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></a><?php endif; ?>
            <?php
            if ( $email ) :
				?>
                <a href="mailto:<?php echo esc_attr( $email ); ?>" title="E-Mail" class="email"><?php echo gk_icon( 'envelope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></a><?php endif; ?>
        </p>
        <?php
        if ( 'yes' === $details ) :
			?>
            <p class="details"><a href="<?php the_permalink(); ?>">Details &raquo;</a></p><?php endif; ?>
    </section>
</article>
