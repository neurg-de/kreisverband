<?php
/**
 * Template Part: OV Werbung (Engagement Landing Page)
 *
 * A focused, conversion-optimized page for municipalities without
 * an active Ortsverband. Styles live in _ov-subpage.scss following the
 * Grünes Design System 2024 tokens (no resting-state Sonne yellow).
 *
 * @package Neurg_Kreisverband
 */

$gemeinde      = $args['gemeinde'] ?? '';
$hero_img_id   = $args['hero_img_id'] ?? 0;
$hero_title    = $args['hero_title'] ?? '';
$hero_subtitle = $args['hero_subtitle'] ?? '';
$email         = $args['email'] ?? '';
$contact       = $args['contact'] ?? array();

if ( ! $hero_title ) {
	$hero_title = 'Grüne Politik für ' . $gemeinde;
}
if ( ! $hero_subtitle ) {
	$hero_subtitle = 'Engagiere dich vor Ort — gemeinsam können wir etwas bewegen.';
}
?>

<div id="primary" class="content-area">
<main id="main" class="site-main" role="main">
<div class="home-gk ov-werbung">

<!-- Hero -->
<section class="gk-hero gk-hero--werbung">
	<?php if ( $hero_img_id ) : ?>
		<div class="gk-hero__bg"><?php echo wp_get_attachment_image( $hero_img_id, 'full', false, array( 'class' => 'gk-hero__img' ) ); ?></div>
	<?php endif; ?>
	<div class="gk-hero__overlay"></div>
	<div class="gk-hero__content inner">
		<span class="gk-hero__kicker">BÜNDNIS 90/DIE GRÜNEN</span>
		<h1 class="gk-hero__title"><?php echo esc_html( $hero_title ); ?></h1>
		<p class="gk-hero__subtitle"><?php echo esc_html( $hero_subtitle ); ?></p>
		<div class="gk-hero__actions">
			<?php if ( $email ) : ?>
				<a href="mailto:<?php echo esc_attr( $email ); ?>?subject=<?php echo rawurlencode( 'Interesse an Grüner Politik in ' . $gemeinde ); ?>" class="gk-btn gk-btn--primary">
					Jetzt Kontakt aufnehmen &rarr;
				</a>
			<?php endif; ?>
			<a href="#warum" class="gk-btn gk-btn--filter">Mehr erfahren &darr;</a>
		</div>
	</div>
</section>

<!-- Why: Three reasons to get involved -->
<section class="ov-wb-why" id="warum">
	<div class="inner">
		<div class="gk-section-header">
			<h2>Warum grüne Politik in <?php echo esc_html( $gemeinde ); ?>?</h2>
			<p>Vor Ort entscheidet sich, wie wir leben &mdash; von der Verkehrswende bis zum Klimaschutz.</p>
		</div>
		<div class="ov-wb-why__grid">
			<div class="ov-wb-why__card">
				<div class="ov-wb-why__icon" aria-hidden="true">
					<?php echo gk_icon( 'globe' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
				</div>
				<h3>Klimaschutz beginnt lokal</h3>
				<p>Ob Radwege, Solaranlagen oder Grünflächen &mdash; die wichtigsten Entscheidungen werden in deiner Gemeinde getroffen.</p>
			</div>
			<div class="ov-wb-why__card">
				<div class="ov-wb-why__icon" aria-hidden="true">
					<?php echo gk_icon( 'users' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
				</div>
				<h3>Gemeinsam stärker</h3>
				<p>Allein ist Politik frustrierend. Als Gruppe seid ihr sichtbar, könnt Anträge stellen und euch gegenseitig motivieren.</p>
			</div>
			<div class="ov-wb-why__card">
				<div class="ov-wb-why__icon" aria-hidden="true">
					<?php echo gk_icon( 'leaf' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?>
				</div>
				<h3>Deine Stimme zählt</h3>
				<p>In der Kommunalpolitik bewegt eine einzelne Stimme mehr als auf jeder anderen Ebene. Nutze diese Chance.</p>
			</div>
		</div>
	</div>
</section>

<!-- How: Steps to get started -->
<section class="ov-wb-steps">
	<div class="inner">
		<div class="gk-section-header gk-section-header--light">
			<h2>So geht&rsquo;s los</h2>
			<p>Eine lokale Gruppe gründen ist einfacher als du denkst.</p>
		</div>
		<div class="ov-wb-steps__grid">
			<div class="ov-wb-steps__step">
				<span class="ov-wb-steps__num">1</span>
				<h3>Melde dich bei uns</h3>
				<p>Schreib uns eine kurze Nachricht. Wir freuen uns über jede:n, der/die sich engagieren möchte.</p>
			</div>
			<div class="ov-wb-steps__step">
				<span class="ov-wb-steps__num">2</span>
				<h3>Lerne Gleichgesinnte kennen</h3>
				<p>Wir vernetzen dich mit anderen Interessierten in <?php echo esc_html( $gemeinde ); ?> und im übergeordneten Verband.</p>
			</div>
			<div class="ov-wb-steps__step">
				<span class="ov-wb-steps__num">3</span>
				<h3>Werde aktiv</h3>
				<p>Ob als offene Runde oder organisierte Gruppe &mdash; ihr bestimmt das Tempo und die Form.</p>
			</div>
		</div>
	</div>
</section>

<!-- Page Content (optional) -->
<?php
rewind_posts();
while ( have_posts() ) :
	the_post();
	if ( trim( get_the_content() ) ) :
		?>
<section class="ov-wb-content">
	<div class="inner">
		<div class="ov-wb-content__body entry-content">
			<?php the_content(); ?>
		</div>
	</div>
</section>
		<?php
	endif;
endwhile;
?>

<!-- Final CTA -->
<section class="ov-wb-cta">
	<div class="inner">
		<div class="ov-wb-cta__box">
			<h2>Interesse geweckt?</h2>
			<p>Egal ob du schon Mitglied bist oder einfach neugierig &mdash; melde dich bei uns. Gemeinsam machen wir <?php echo esc_html( $gemeinde ); ?> grüner.</p>
			<div class="ov-wb-cta__actions">
				<?php if ( $email ) : ?>
					<a href="mailto:<?php echo esc_attr( $email ); ?>?subject=<?php echo rawurlencode( 'Interesse an Grüner Politik in ' . $gemeinde ); ?>" class="gk-btn gk-btn--primary">
						<?php echo gk_icon( 'envelope' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?> E-Mail schreiben
					</a>
				<?php endif; ?>
				<a href="https://www.gruene.de/mitglied-werden" class="gk-btn gk-btn--filter" target="_blank" rel="noopener noreferrer">
					Mitglied werden &rarr;
				</a>
			</div>
			<?php if ( ! empty( $contact['telefon'] ) ) : ?>
				<p class="ov-wb-cta__phone">Oder ruf uns an: <strong><?php echo esc_html( $contact['telefon'] ); ?></strong></p>
			<?php endif; ?>
		</div>
	</div>
</section>

</div><!-- .ov-werbung -->
</main>
</div>
