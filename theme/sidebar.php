<?php
/**
 * Sidebar template
 *
 * @package Neurg_Kreisverband
 */

$gk_ov_slug = function_exists( 'gk_legal_context_slug' ) ? gk_legal_context_slug() : 'kreisverband';
$gk_is_ov   = '' !== $gk_ov_slug && 'kreisverband' !== $gk_ov_slug;
?>

<div id="sidebar1" class="sidebar gk-layout__sidebar last clearfix" role="complementary">
    <ul>
        <?php dynamic_sidebar( 'infospalte' ); ?>
    </ul>

    <?php
    if ( $gk_is_ov ) :
        $ov_term = get_term_by( 'slug', $gk_ov_slug, 'gk_zuordnung' );
        if ( $ov_term ) :
            $contact = gk_get_ov_contact( $ov_term->term_id );
			?>
        <section id="sidebar_ovkontakt" class="widget gk-sidebar-contact">
            <h3 class="widgettitle">Kontakt</h3>
            <h4><?php echo esc_html( $ov_term->name ); ?></h4>
            <?php if ( ! empty( $contact['anschrift'] ) ) : ?>
                <p><?php echo wp_kses_post( wpautop( esc_html( $contact['anschrift'] ) ) ); ?></p>
            <?php endif; ?>
            <?php if ( ! empty( $contact['telefon'] ) ) : ?>
                <p><a href="tel:<?php echo esc_attr( preg_replace( '/[^+0-9]/', '', $contact['telefon'] ) ); ?>"><?php echo gk_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?> <?php echo esc_html( $contact['telefon'] ); ?></a></p>
            <?php endif; ?>
            <?php if ( ! empty( $contact['email'] ) ) : ?>
                <p><a href="mailto:<?php echo esc_attr( $contact['email'] ); ?>"><?php echo gk_icon( 'envelope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?> <?php echo esc_html( $contact['email'] ); ?></a></p>
            <?php endif; ?>
            <?php if ( ! empty( $contact['www'] ) ) : ?>
                <p><a href="<?php echo esc_url( $contact['www'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo gk_icon( 'globe' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?> <?php echo esc_html( str_replace( array( 'https://www.', 'http://www.' ), '', $contact['www'] ) ); ?></a></p>
            <?php endif; ?>
        </section>
			<?php
    endif;
endif;
	?>
</div>
