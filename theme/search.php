<?php
/**
 * Search template.
 *
 * @package Neurg_Kreisverband
 */

get_header();

global $wp_query;
$gk_found = (int) $wp_query->found_posts;
?>

<section id="content"><div class="inner gk-layout clearfix">
	<div class="archive-title gk-layout__full">
		<h1>Suchergebnisse für: &ldquo;<?php echo esc_html( get_search_query() ); ?>&rdquo;</h1>
		<p class="gk-search-summary">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of matching search results */
					_n( '%d Treffer gefunden.', '%d Treffer gefunden.', $gk_found, 'neurg-kreisverband' ),
					$gk_found
				)
			);
			?>
		</p>
		<?php get_search_form(); ?>
	</div>

	<div id="main" class="gk-layout__main first clearfix" role="main">
		<?php if ( have_posts() ) : ?>
			<div class="list-article">
				<?php
				while ( have_posts() ) :
					the_post();
					get_template_part( 'template-parts/content-list', get_post_type() );
				endwhile;
				?>
			</div>
			<?php
			if ( function_exists( 'gk_page_navi' ) ) {
				gk_page_navi();
			}
			?>
		<?php else : ?>
			<article class="hentry clearfix">
				<header class="article-header"><h2>Keine Ergebnisse</h2></header>
				<section class="entry-content">
					<p>Zu diesem Suchbegriff wurden leider keine Inhalte gefunden. Versuche es mit einem anderen oder kürzeren Wort.</p>
				</section>
			</article>
		<?php endif; ?>
	</div>

	<?php get_sidebar(); ?>
</div></section>

<?php get_footer(); ?>
