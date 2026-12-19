<?php
/**
 * Single Person Profile Page
 *
 * Redesigned from a voter UX perspective:
 * 1. Instant recognition — large photo (or clean initials avatar) + name + role
 * 2. Personal connection — short bio / personal statement
 * 3. Easy contact — prominent email, phone, social links
 * 4. Deeper engagement — full bio content
 * 5. Navigation — linked chapter & department badges
 *
 * @package Neurg_Kreisverband
 */

get_header();

while ( have_posts() ) :
	the_post();
	$gk_post_id = get_the_ID();
	$gk_name    = get_the_title();

	// ── Meta fields ────────────────────────────────────────────────────────────
	$amt       = get_post_meta( $gk_post_id, 'kr8mb_pers_pos_amt', true );
	$shortbio  = get_post_meta( $gk_post_id, 'kr8mb_pers_excerpt', true );
	$email     = get_post_meta( $gk_post_id, 'kr8mb_pers_contact_email', true );
	$telefon   = get_post_meta( $gk_post_id, 'kr8mb_pers_contact_telefon', true );
	$www       = get_post_meta( $gk_post_id, 'kr8mb_pers_contact_www', true );
	$anschrift = get_post_meta( $gk_post_id, 'kr8mb_pers_contact_anschrift', true );
	$wahlkreis = get_post_meta( $gk_post_id, 'kr8mb_pers_pos_wahlkreis', true );

	$contact      = array(
		'facebook' => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_facebook', true ),
		'twitter'  => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_twitter', true ),
		'insta'    => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_insta', true ),
		'tiktok'   => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_tiktok', true ),
		'threads'  => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_threads', true ),
		'bluesky'  => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_bluesky', true ),
		'mastodon' => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_mastodon', true ),
		'youtube'  => get_post_meta( $gk_post_id, 'kr8mb_pers_contact_youtube', true ),
	);
	$social_links = gk_build_social_links( $contact );

	// ── Organizational context ─────────────────────────────────────────────────
	$ov_slug = gk_public_post_zuordnung_slug( $gk_post_id );
	$ov_term = ( $ov_slug && 'kreisverband' !== $ov_slug ) ? gk_get_ov_term( $ov_slug ) : false;
	$ov_url  = ( $ov_term && function_exists( 'gk_get_node_public_url' ) ) ? gk_get_node_public_url( $ov_term->term_id ) : '';

	// Department(s).
	$departments = wp_get_post_terms( $gk_post_id, 'abteilung' );
	if ( is_wp_error( $departments ) ) {
		$departments = array();
	}

	// ── Check if there's actual editor content ─────────────────────────────────
	$has_content = trim( get_the_content() ) !== '';
	?>

<main id="main">
<article id="post-<?php the_ID(); ?>" <?php post_class( 'gk-profile' ); ?>>

	<?php // ── Hero section: photo + identity ──────────────────────────────── ?>
	<header class="gk-profile__header">
		<div class="gk-profile__header-inner inner">

			<div class="gk-profile__photo">
				<?php if ( has_post_thumbnail() ) : ?>
					<?php
					the_post_thumbnail(
						'medium',
						array(
							'class'   => 'gk-profile__img',
							'loading' => 'eager',
						)
					);
					?>
				<?php else : ?>
					<span class="gk-avatar-initials gk-avatar-initials--lg" aria-hidden="true">
						<?php echo esc_html( function_exists( 'gk_person_initials' ) ? gk_person_initials( $gk_name ) : mb_substr( $gk_name, 0, 1 ) ); ?>
					</span>
				<?php endif; ?>
			</div>

			<div class="gk-profile__identity">
				<h1 class="gk-profile__name"><?php echo esc_html( $gk_name ); ?></h1>

				<?php if ( $amt ) : ?>
					<p class="gk-profile__role"><?php echo esc_html( $amt ); ?></p>
				<?php endif; ?>

				<?php // Organizational context badges. ?>
				<div class="gk-profile__context">
					<?php get_template_part( 'template-parts/person-affiliation', null, array( 'person_id' => $gk_post_id ) ); ?>
					<?php if ( $ov_term ) : ?>
						<?php if ( $ov_url ) : ?>
							<a href="<?php echo esc_url( $ov_url ); ?>" class="gk-profile__badge">
								<?php echo gk_icon( 'location' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
								<?php echo esc_html( $ov_term->name ); ?>
							</a>
						<?php else : ?>
							<span class="gk-profile__badge">
								<?php echo gk_icon( 'location' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
								<?php echo esc_html( $ov_term->name ); ?>
							</span>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( $wahlkreis ) : ?>
						<span class="gk-profile__badge">
							<?php echo gk_icon( 'landmark' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
							<?php echo esc_html( $wahlkreis ); ?>
						</span>
					<?php endif; ?>

					<?php foreach ( $departments as $dept ) : ?>
						<?php if ( gk_person_affiliation_label( $gk_post_id ) ) : ?>
							<span class="gk-profile__badge"><?php echo esc_html( $dept->name ); ?></span>
							<?php continue; ?>
						<?php endif; ?>
						<a href="<?php echo esc_url( gk_abteilung_url( $dept, $ov_slug ? $ov_slug : 'kreisverband' ) ); ?>" class="gk-profile__badge">
							<?php echo esc_html( $dept->name ); ?>
						</a>
					<?php endforeach; ?>
				</div>

				<?php if ( $shortbio ) : ?>
					<p class="gk-profile__shortbio"><?php echo esc_html( $shortbio ); ?></p>
				<?php endif; ?>
			</div>

		</div>
	</header>

	<?php // ── Contact bar ─────────────────────────────────────────────────── ?>
	<?php if ( $email || $telefon || $www || ! empty( $social_links ) ) : ?>
	<section class="gk-profile__contact" aria-label="Kontakt">
		<div class="gk-profile__contact-inner inner">

			<?php if ( $email || $telefon || $www ) : ?>
				<div class="gk-profile__contact-direct">
					<?php if ( $email ) : ?>
						<a href="mailto:<?php echo esc_attr( $email ); ?>" class="gk-profile__contact-link" aria-label="<?php echo esc_attr( 'E-Mail an ' . $gk_name . ' schreiben' ); ?>">
							<?php echo gk_icon( 'envelope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
							<span>E-Mail schreiben</span>
						</a>
					<?php endif; ?>

					<?php if ( $telefon ) : ?>
						<a href="tel:<?php echo esc_attr( preg_replace( '/[^+0-9]/', '', $telefon ) ); ?>" class="gk-profile__contact-link" aria-label="<?php echo esc_attr( $gk_name . ' anrufen' ); ?>">
							<?php echo gk_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
							<span><?php echo esc_html( $telefon ); ?></span>
						</a>
					<?php endif; ?>

					<?php if ( $www ) : ?>
						<a href="<?php echo esc_url( $www ); ?>" class="gk-profile__contact-link" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( 'Website von ' . $gk_name . ' besuchen' ); ?>">
							<?php echo gk_icon( 'globe' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
							<span>Website</span>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $social_links ) ) : ?>
				<?php gk_social_links_bar( $social_links, array( 'label' => $gk_name . ' auf Social Media' ) ); ?>
			<?php endif; ?>

		</div>
	</section>
	<?php endif; ?>

	<?php // ── Content body ────────────────────────────────────────────────── ?>
	<?php if ( $has_content || $anschrift ) : ?>
	<section class="gk-profile__body">
		<div class="gk-profile__body-inner inner">

			<?php if ( $has_content ) : ?>
				<div class="gk-profile__content entry-content">
					<?php the_content(); ?>
				</div>
			<?php endif; ?>

			<?php if ( $anschrift ) : ?>
				<div class="gk-profile__address">
					<h3><?php echo gk_icon( 'location' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?> Adresse</h3>
					<p><?php echo nl2br( esc_html( $anschrift ) ); ?></p>
				</div>
			<?php endif; ?>

		</div>
	</section>
	<?php endif; ?>

</article>
</main>

	<?php
endwhile;

get_footer();
