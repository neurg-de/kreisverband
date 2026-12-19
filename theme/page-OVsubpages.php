<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase -- Keep existing WordPress template assignments and routes compatible.

/**
 * Template Name: OV-Unterseite
 *
 * Subpages within a chapter section at any level of the hierarchy.
 *
 * @package Neurg_Kreisverband
 */

get_header();

global $post;
// Resolve nearest chapter via gk_zuordnung (works at any depth of N-layer nesting).
$ov_slug     = gk_public_post_zuordnung_slug( $post->ID );
$ov_term     = $ov_slug ? get_term_by( 'slug', $ov_slug, 'gk_zuordnung' ) : null;
$ov_header   = $ov_term ? gk_get_ov_header( $ov_term->term_id ) : '';
$homepage_id = $ov_term ? gk_get_ov_homepage_id( $ov_term->term_id ) : 0;
$ov_home     = $homepage_id ? get_permalink( $homepage_id ) : home_url( '/' );
?>

<section id="content" class="subpage"><div class="inner subpage__grid">

	<nav class="subpage__nav" aria-label="<?php echo esc_attr( $ov_header ? $ov_header . ' — Unterseiten' : 'Unterseiten-Navigation' ); ?>">
		<details class="subpage__nav-details" open>
			<summary class="subpage__nav-toggle">
				<?php echo esc_html( $ov_header ? $ov_header : 'Navigation' ); ?>
				<?php echo gk_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
			</summary>
			<a href="<?php echo esc_url( $ov_home ); ?>" class="subpage__nav-home">
				<?php echo esc_html( $ov_header ); ?>
			</a>
			<?php gk_ov_navi( $ov_slug ); ?>
		</details>
	</nav>

	<div id="main" class="subpage__main" role="main">
		<?php
		if ( have_posts() ) :
			while ( have_posts() ) :
				the_post();
				?>

			<article id="post-<?php the_ID(); ?>" <?php post_class(); ?> role="article">
				<?php if ( has_post_thumbnail() ) : ?>
					<div class="subpage__hero"><?php the_post_thumbnail( 'large' ); ?></div>
				<?php endif; ?>

				<header class="article-header">
					<h1 class="entry-title"><?php the_title(); ?></h1>
				</header>

				<section class="entry-content clearfix">
					<?php the_content(); ?>
				</section>
			</article>

				<?php
			endwhile;
		endif;
		?>
	</div>

</div></section>

<?php get_footer(); ?>
