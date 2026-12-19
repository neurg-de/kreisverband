<?php
/**
 * Chapter homepage section: child chapters & interactive node map.
 *
 * Rendered automatically for any parent chapter (Bund, Land, Bezirk, Kreis, etc.)
 * that has child chapters or its own configured SVG map (`_gk_map_data`).
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$node_id      = isset( $term_id ) ? (int) $term_id : 0;
$has_children = $node_id && function_exists( 'gk_node_has_children' ) && gk_node_has_children( $node_id );
$has_node_map = $node_id && function_exists( 'gk_get_node_map_data' ) && ! empty( gk_get_node_map_data( $node_id )['municipalities'] );

if ( $has_children || $has_node_map ) :
	$section_title = function_exists( 'gk_get_child_level_label' )
		? gk_get_child_level_label( $node_id, 'plural' )
		: __( 'Untergliederungen', 'neurg-kreisverband' );
	?>
<section class="gk-ov-children">
	<div class="inner">
		<div class="gk-section-header">
			<h2><?php echo esc_html( $section_title ); ?></h2>
		</div>
		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- gk_render_kreiskarte_responsive() escapes all dynamic values and returns trusted SVG/HTML.
		echo gk_render_kreiskarte_responsive(
			array(
				'term_id' => $node_id,
			)
		);
		?>
	</div>
</section>
<?php endif; ?>
