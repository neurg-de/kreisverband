<?php
/**
 * Gutenberg Blocks
 *
 * Registers visual, server-rendered blocks in the dedicated "Neurg / Verband"
 * block category so non-technical volunteers never have to type shortcodes.
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/editor-templates.php';

/**
 * Register the dedicated "Neurg / Verband" block category at the top of the inserter.
 *
 * @param array $categories Existing block categories.
 * @return array
 */
function gk_register_block_category( $categories ) {
	array_unshift(
		$categories,
		array(
			'slug'  => 'neurg',
			'title' => __( 'Verband (Neurg)', 'neurg-kreisverband' ),
			'icon'  => null,
		)
	);
	return $categories;
}
add_filter( 'block_categories_all', 'gk_register_block_category', 10, 1 );

// ── Block Registration ──────────────────────────────────────────────────────

add_action( 'init', 'gk_register_theme_blocks' );
add_action( 'enqueue_block_editor_assets', 'gk_enqueue_block_editor_assets' );

/**
 * Register all server-rendered theme blocks.
 */
function gk_register_theme_blocks() {
	// 1. Abteilung (Personen einer Abteilung).
	register_block_type(
		'gk/abteilung',
		array(
			'api_version'     => 3,
			'attributes'      => array(
				'slug'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'limit' => array(
					'type'    => 'number',
					'default' => 0,
				),
			),
			'render_callback' => 'gk_render_abteilung_block',
		)
	);

	// 2. Interaktive Verbandskarte.
	register_block_type(
		'gk/map',
		array(
			'api_version'     => 3,
			'attributes'      => array(
				'termId' => array(
					'type'    => 'number',
					'default' => 0,
				),
			),
			'render_callback' => 'gk_render_map_block',
		)
	);

	// 3. Termine.
	register_block_type(
		'gk/events',
		array(
			'api_version'     => 3,
			'attributes'      => array(
				'anzahl'    => array(
					'type'    => 'number',
					'default' => 5,
				),
				'kategorie' => array(
					'type'    => 'string',
					'default' => '',
				),
				'vergangen' => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'zuordnung' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'render_callback' => 'gk_render_events_block',
		)
	);

	// 4. Team / Ansprechpersonen.
	register_block_type(
		'gk/team',
		array(
			'api_version'     => 3,
			'attributes'      => array(
				'slug'      => array(
					'type'    => 'string',
					'default' => '',
				),
				'limit'     => array(
					'type'    => 'number',
					'default' => 0,
				),
				'zuordnung' => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'render_callback' => 'gk_render_team_block',
		)
	);

	// 5. Untergliederungen (N-Ebenen-Übersicht).
	register_block_type(
		'gk/chapters',
		array(
			'api_version'     => 3,
			'attributes'      => array(
				'parentId' => array(
					'type'    => 'number',
					'default' => 0,
				),
				'mode'     => array(
					'type'    => 'string',
					'default' => 'all',
				),
			),
			'render_callback' => 'gk_render_chapters_block',
		)
	);

	// 6. Kontaktformular.
	register_block_type(
		'gk/contact-form',
		array(
			'api_version'     => 3,
			'attributes'      => array(
				'newsletter' => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'betreff'    => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'render_callback' => 'gk_render_contact_form_block',
		)
	);

	// 7. Newsletter-Anmeldung.
	register_block_type(
		'gk/newsletter',
		array(
			'api_version'     => 3,
			'attributes'      => array(),
			'render_callback' => 'gk_render_newsletter_block',
		)
	);

	// 8. Spenden & Spendenbalken.
	register_block_type(
		'gk/donation',
		array(
			'api_version'     => 3,
			'attributes'      => array(
				'mode'    => array(
					'type'    => 'string',
					'default' => 'block',
				),
				'ziel'    => array(
					'type'    => 'number',
					'default' => 1000,
				),
				'aktuell' => array(
					'type'    => 'number',
					'default' => 0,
				),
				'label'   => array(
					'type'    => 'string',
					'default' => '',
				),
			),
			'render_callback' => 'gk_render_donation_block',
		)
	);
}

/**
 * Legacy function alias kept for backwards compatibility.
 */
function gk_register_abteilung_block() {
	gk_register_theme_blocks();
}

// ── Render Callbacks ────────────────────────────────────────────────────────

/**
 * Render gk/abteilung block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function gk_render_abteilung_block( $attributes ) {
	if ( empty( $attributes['slug'] ) ) {
		return '';
	}

	// Auto-detect page zuordnung: chapter pages filter to their members only.
	$zuordnung = gk_get_post_zuordnung_slug( get_the_ID() );

	return gk_shortcode_abteilung(
		array(
			'slug'      => $attributes['slug'],
			'limit'     => $attributes['limit'] ?? 0,
			'zuordnung' => $zuordnung,
		)
	);
}

/**
 * Render gk/map block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function gk_render_map_block( $attributes ) {
	if ( ! function_exists( 'gk_render_kreiskarte_responsive' ) ) {
		return '';
	}
	$term_id = absint( $attributes['termId'] ?? 0 );
	$args    = array();
	if ( $term_id > 0 ) {
		$args['term_id'] = $term_id;
	}
	$html = gk_render_kreiskarte_responsive( $args );
	if ( '' === trim( (string) $html ) && defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return '<p class="gk-block-empty-notice">' . esc_html__( 'Für diese Gliederung ist noch keine Karte hinterlegt. Du kannst sie unter „Verbandskarte“ erstellen.', 'neurg-kreisverband' ) . '</p>';
	}
	return $html;
}

/**
 * Render gk/events block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function gk_render_events_block( $attributes ) {
	if ( ! function_exists( 'gk_shortcode_termine' ) ) {
		return '';
	}
	$zuordnung = sanitize_title( (string) ( $attributes['zuordnung'] ?? '' ) );
	if ( '' === $zuordnung ) {
		$page_zuordnung = gk_get_post_zuordnung_slug( get_the_ID() );
		if ( $page_zuordnung && 'kreisverband' !== $page_zuordnung ) {
			$zuordnung = $page_zuordnung;
		}
	}
	return gk_shortcode_termine(
		array(
			'anzahl'    => absint( $attributes['anzahl'] ?? 5 ),
			'kategorie' => sanitize_title( (string) ( $attributes['kategorie'] ?? '' ) ),
			'vergangen' => ! empty( $attributes['vergangen'] ) ? 'ja' : 'nein',
			'zuordnung' => $zuordnung,
		)
	);
}

/**
 * Render gk/team block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function gk_render_team_block( $attributes ) {
	$slug      = sanitize_title( (string) ( $attributes['slug'] ?? '' ) );
	$limit     = absint( $attributes['limit'] ?? 0 );
	$zuordnung = sanitize_title( (string) ( $attributes['zuordnung'] ?? '' ) );
	if ( '' === $zuordnung ) {
		$zuordnung = gk_get_post_zuordnung_slug( get_the_ID() );
	}
	if ( '' !== $slug ) {
		return gk_shortcode_abteilung(
			array(
				'slug'      => $slug,
				'limit'     => $limit,
				'zuordnung' => $zuordnung,
			)
		);
	}
	// If no specific department is selected, show the chapter's persons across all departments.
	$query_args = array(
		'post_type'      => 'person',
		'post_status'    => 'publish',
		'posts_per_page' => $limit > 0 ? min( 100, $limit ) : 50,
		'orderby'        => 'title',
		'order'          => 'ASC',
	);
	if ( $zuordnung ) {
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Scopes team block to selected chapter.
		$query_args['tax_query'] = array(
			array(
				'taxonomy'         => 'gk_zuordnung',
				'field'            => 'slug',
				'terms'            => $zuordnung,
				'include_children' => false,
			),
		);
	}
	$persons = new WP_Query( $query_args );
	if ( ! $persons->have_posts() ) {
		return '<p class="gk-block-empty-notice">' . esc_html__( 'Aktuell sind noch keine Personen eingetragen.', 'neurg-kreisverband' ) . '</p>';
	}
	ob_start();
	echo '<div class="personen-grid">';
	while ( $persons->have_posts() ) :
		$persons->the_post();
		$pid   = get_the_ID();
		$name  = get_the_title();
		$parts = preg_split( '/\s+/', trim( wp_strip_all_tags( $name ) ) );
		$init  = strtoupper( mb_substr( $parts[0] ?? 'G', 0, 1 ) . ( isset( $parts[1] ) ? mb_substr( end( $parts ), 0, 1 ) : '' ) );
		echo '<article class="person-card">';
		echo '<a href="' . esc_url( get_permalink() ) . '" class="person-card__link">';
		if ( has_post_thumbnail( $pid ) ) {
			echo get_the_post_thumbnail( $pid, 'medium', array( 'class' => 'person-card__photo' ) );
		} else {
			echo '<span class="gk-avatar-initials" aria-hidden="true">' . esc_html( $init ) . '</span>';
		}
		echo '<h3 class="person-card__name">' . esc_html( $name ) . '</h3>';
		echo '</a></article>';
	endwhile;
	echo '</div>';
	wp_reset_postdata();
	return ob_get_clean();
}

/**
 * Render gk/chapters block (direct sub-chapters at any level of the hierarchy).
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function gk_render_chapters_block( $attributes ) {
	$parent_id = absint( $attributes['parentId'] ?? 0 );
	$mode      = sanitize_key( (string) ( $attributes['mode'] ?? 'all' ) );

	if ( 0 === $parent_id ) {
		$page_zuordnung = gk_get_post_zuordnung_slug( get_the_ID() );
		if ( $page_zuordnung && 'kreisverband' !== $page_zuordnung ) {
			$term = get_term_by( 'slug', $page_zuordnung, 'gk_zuordnung' );
			if ( $term instanceof WP_Term ) {
				$parent_id = (int) $term->term_id;
			}
		}
	}

	if ( ! function_exists( 'gk_get_node_children' ) ) {
		return function_exists( 'gk_shortcode_ortsverband_liste' ) ? gk_shortcode_ortsverband_liste( array( 'mode' => $mode ) ) : '';
	}

	$children = gk_get_node_children( $parent_id );
	if ( empty( $children ) ) {
		return '<p class="gk-block-empty-notice">' . esc_html__( 'Für diese Ebene sind noch keine Untergliederungen angelegt.', 'neurg-kreisverband' ) . '</p>';
	}

	ob_start();
	echo '<div class="gk-ov-children-grid">';
	foreach ( $children as $child ) {
		$type = gk_get_ov_type( $child->term_id );
		if ( 'ov' === $mode && ! in_array( $type, array( 'ov', 'full' ), true ) ) {
			continue;
		}
		if ( 'ortsgruppe' === $mode && 'ortsgruppe' !== $type ) {
			continue;
		}
		$url   = function_exists( 'gk_get_node_public_url' ) ? gk_get_node_public_url( $child->term_id ) : gk_get_ov_url( $child->term_id );
		$label = function_exists( 'gk_get_node_label' ) ? gk_get_node_label( $child->term_id ) : '';
		echo '<article class="gk-ov-child-card">';
		if ( $label ) {
			echo '<span class="gk-chapter-badge">' . esc_html( $label ) . '</span>';
		}
		if ( $url ) {
			echo '<h3><a href="' . esc_url( $url ) . '">' . esc_html( $child->name ) . '</a></h3>';
		} else {
			echo '<h3>' . esc_html( $child->name ) . '</h3>';
			echo '<p class="gk-ov-child-card__status">' . esc_html__( 'Im Aufbau', 'neurg-kreisverband' ) . '</p>';
		}
		echo '</article>';
	}
	echo '</div>';
	return ob_get_clean();
}

/**
 * Render gk/contact-form block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function gk_render_contact_form_block( $attributes ) {
	if ( ! function_exists( 'gk_shortcode_kontaktformular' ) ) {
		return '';
	}
	return gk_shortcode_kontaktformular(
		array(
			'newsletter' => ! empty( $attributes['newsletter'] ) ? 'true' : 'false',
			'betreff'    => sanitize_text_field( (string) ( $attributes['betreff'] ?? '' ) ),
		)
	);
}

/**
 * Render gk/newsletter block.
 *
 * @return string
 */
function gk_render_newsletter_block() {
	return function_exists( 'gk_shortcode_newsletter_anfrage' ) ? gk_shortcode_newsletter_anfrage() : '';
}

/**
 * Render gk/donation block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function gk_render_donation_block( $attributes ) {
	$mode = sanitize_key( (string) ( $attributes['mode'] ?? 'block' ) );
	if ( 'bar' === $mode && function_exists( 'gk_shortcode_spendenbalken' ) ) {
		return gk_shortcode_spendenbalken(
			array(
				'ziel'  => absint( $attributes['ziel'] ?? 1000 ),
				'stand' => absint( $attributes['aktuell'] ?? 0 ),
			)
		);
	}
	return function_exists( 'gk_shortcode_spenden' ) ? gk_shortcode_spenden( array() ) : '';
}

// ── Block Editor Assets ─────────────────────────────────────────────────────

/**
 * Enqueue block editor scripts and localized picker options.
 */
function gk_enqueue_block_editor_assets() {
	global $post;

	// Determine the current page's zuordnung to filter available abteilungen.
	$zuordnung = '';
	if ( $post ) {
		$zuordnung = gk_get_post_zuordnung_slug( $post->ID );
	}

	// Get abteilung terms, optionally filtered by zuordnung.
	if ( $zuordnung && 'kreisverband' !== $zuordnung ) {
		$person_ids = get_posts(
			array(
				'post_type'      => 'person',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The block editor picker must match the selected chapter taxonomy.
				'tax_query'      => array(
					array(
						'taxonomy' => 'gk_zuordnung',
						'field'    => 'slug',
						'terms'    => $zuordnung,
					),
				),
			)
		);

		$abt_counts = array();
		if ( ! empty( $person_ids ) ) {
			$assigned_terms = wp_get_object_terms(
				$person_ids,
				'abteilung',
				array( 'fields' => 'all_with_object_id' )
			);
			$terms_by_slug  = array();
			if ( ! is_wp_error( $assigned_terms ) ) {
				foreach ( $assigned_terms as $assigned_term ) {
					$s                   = $assigned_term->slug;
					$abt_counts[ $s ]    = ( $abt_counts[ $s ] ?? 0 ) + 1;
					$terms_by_slug[ $s ] = $assigned_term;
				}
			}
			$terms = array();
			foreach ( $abt_counts as $slug => $count ) {
				$term        = clone $terms_by_slug[ $slug ];
				$term->count = $count;
				$terms[]     = $term;
			}
			usort( $terms, fn( $a, $b ) => strcasecmp( $a->name, $b->name ) );
		} else {
			$terms = array();
		}
	} else {
		$terms = get_terms(
			array(
				'taxonomy'   => 'abteilung',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}
	}

	$abteilung_options = array(
		array(
			'value' => '',
			'label' => '— Abteilung wählen —',
		),
	);
	foreach ( $terms as $term ) {
		$abteilung_options[] = array(
			'value' => $term->slug,
			'label' => "{$term->name} ({$term->count})",
		);
	}

	// Build hierarchical chapter options (scoped to user if restricted).
	$allowed_ids     = function_exists( 'gk_user_allowed_term_ids' ) ? gk_user_allowed_term_ids() : null;
	$chapter_nodes   = function_exists( 'gk_get_flat_node_tree' )
		? gk_get_flat_node_tree(
			0,
			array(
				'include_root'       => true,
				'include_event_only' => false,
			)
		)
		: array();
	$chapter_by_id   = array(
		array(
			'value' => 0,
			'label' => '— Automatisch (aktuelle Ebene) —',
		),
	);
	$chapter_by_slug = array(
		array(
			'value' => '',
			'label' => '— Automatisch (aktuelle Ebene) —',
		),
	);
	foreach ( $chapter_nodes as $node ) {
		$t = $node['term'];
		if ( is_array( $allowed_ids ) && ! in_array( (int) $t->term_id, $allowed_ids, true ) ) {
			continue;
		}
		$chapter_by_id[]   = array(
			'value' => (int) $t->term_id,
			'label' => $node['indent'] . $t->name,
		);
		$chapter_by_slug[] = array(
			'value' => $t->slug,
			'label' => $node['indent'] . $t->name,
		);
	}

	// Event categories for gk/events block.
	$event_cat_options = array(
		array(
			'value' => '',
			'label' => '— Alle Termin-Kategorien —',
		),
	);
	$event_cats        = get_terms(
		array(
			'taxonomy'   => 'event_kategorie',
			'hide_empty' => false,
			'orderby'    => 'name',
		)
	);
	if ( ! is_wp_error( $event_cats ) ) {
		foreach ( $event_cats as $ec ) {
			$event_cat_options[] = array(
				'value' => $ec->slug,
				'label' => $ec->name,
			);
		}
	}

	$deps = array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-data' );

	wp_enqueue_script(
		'gk-block-abteilung',
		GK_URI . '/lib/js/block-abteilung.js',
		$deps,
		GK_VERSION,
		true
	);
	wp_localize_script(
		'gk-block-abteilung',
		'gkAbteilungBlock',
		array(
			'options'   => $abteilung_options,
			'zuordnung' => $zuordnung,
		)
	);

	wp_enqueue_script(
		'gk-blocks',
		GK_URI . '/lib/js/blocks.js',
		$deps,
		GK_VERSION,
		true
	);
	wp_localize_script(
		'gk-blocks',
		'gkBlocksData',
		array(
			'abteilungen'     => $abteilung_options,
			'chaptersById'    => $chapter_by_id,
			'chaptersBySlug'  => $chapter_by_slug,
			'eventCategories' => $event_cat_options,
			'zuordnung'       => $zuordnung,
		)
	);
}
