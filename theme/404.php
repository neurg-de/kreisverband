<?php
/**
 * 404 template.
 *
 * @package Neurg_Kreisverband
 */

get_header(); ?>

<section id="content"><div class="inner gk-layout clearfix">
	<div id="main" class="gk-layout__main first clearfix" role="main">
		<article class="hentry clearfix">
			<header class="article-header">
				<h1>Seite nicht gefunden</h1>
			</header>
			<section class="entry-content">
				<p>Diese Seite wurde möglicherweise verschoben oder existiert nicht mehr. Über die Suche oder die Direktlinks findest du schnell das Gesuchte:</p>
				<?php get_search_form(); ?>
				<div class="gk-404-links" style="display:flex;flex-wrap:wrap;gap:0.75rem;margin-top:1.5rem;">
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="gk-btn gk-btn--primary gk-btn--sm">Zur Startseite</a>
					<a href="<?php echo esc_url( home_url( '/termine/' ) ); ?>" class="gk-btn gk-btn--filter gk-btn--sm">Termine ansehen</a>
					<a href="<?php echo esc_url( home_url( '/aktuelles/' ) ); ?>" class="gk-btn gk-btn--filter gk-btn--sm">Aktuelles</a>
				</div>
			</section>
		</article>
	</div>

	<?php get_sidebar(); ?>
</div></section>

<?php get_footer(); ?>
