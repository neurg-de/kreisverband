<?php
/**
 * Arbitrary-depth recursive N-layer chapter hierarchy engine.
 *
 * Uses the native hierarchical `gk_zuordnung` taxonomy (`wp_term_taxonomy.parent`)
 * to support unlimited organizational depth:
 *
 *   Depth 0: Root (internal slug `kreisverband` preserved for backwards compatibility)
 *   Depth 1: Direct children of root (and legacy flat non-root terms with `parent = 0`)
 *   Depth 2..N: Unlimited nested sub-chapters (e.g. Bund -> Land -> Bezirk -> Kreis -> Ort -> Stadtteil -> AG)
 *
 * Supports:
 *   - Starting a site at ANY level of the Green Party
 *   - Per-depth default level labels + per-node `_gk_level_type` overrides (mixed siblings!)
 *   - Ancestor-chain inheritance (legal pages, social links, footer menu, contact, donations)
 *   - Multi-user & subtree permission resolution (`_gk_user_scopes` + legacy `user_login` fallback)
 *   - Per-node interactive maps (`_gk_map_data`) and cross-level descendant discovery
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Internal cache store for hierarchy lookups within a request.
 *
 * @param bool $reset Whether to flush the in-memory tree cache.
 * @return array Reference-style array copy for static cache management.
 */
function gk_hierarchy_cache_version( $reset = false ) {
	static $version = 1;
	if ( $reset ) {
		++$version;
	}
	return $version;
}

/** Flush in-memory hierarchy caches on taxonomy or structure changes. */
function gk_hierarchy_invalidate_cache() {
	gk_hierarchy_cache_version( true );
}
add_action( 'created_gk_zuordnung', 'gk_hierarchy_invalidate_cache' );
add_action( 'edited_gk_zuordnung', 'gk_hierarchy_invalidate_cache' );
add_action( 'delete_gk_zuordnung', 'gk_hierarchy_invalidate_cache' );
add_action( 'update_option_gk_kv_info', 'gk_hierarchy_invalidate_cache' );
add_action( 'add_option_gk_kv_info', 'gk_hierarchy_invalidate_cache' );

/**
 * Return the canonical root term (slug `kreisverband`).
 *
 * @return WP_Term|null
 */
function gk_get_root_term() {
	$term = get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );
	return $term instanceof WP_Term ? $term : null;
}

/**
 * Return the canonical root term ID, or 0 if not created yet.
 *
 * @return int
 */
function gk_get_root_term_id() {
	$root = gk_get_root_term();
	return $root ? (int) $root->term_id : 0;
}

/**
 * Check whether a term ID, slug, or WP_Term is the canonical root node.
 *
 * @param int|string|WP_Term|null $term Term ID, slug, or term object.
 * @return bool
 */
function gk_is_root_term( $term ) {
	if ( $term instanceof WP_Term ) {
		return 'kreisverband' === $term->slug;
	}
	if ( is_string( $term ) && ! is_numeric( $term ) ) {
		return 'kreisverband' === $term;
	}
	$term_id = (int) $term;
	if ( $term_id <= 0 ) {
		return false;
	}
	$obj = get_term( $term_id, 'gk_zuordnung' );
	return $obj instanceof WP_Term && 'kreisverband' === $obj->slug;
}

/**
 * Fetch all `gk_zuordnung` terms indexed by term_id for fast in-memory tree walks.
 *
 * @return array<int, WP_Term>
 */
function gk_get_all_hierarchy_terms() {
	static $cached_version = 0;
	static $indexed        = null;

	$ver = gk_hierarchy_cache_version();
	if ( null !== $indexed && $cached_version === $ver ) {
		return $indexed;
	}

	$terms = get_terms(
		array(
			'taxonomy'   => 'gk_zuordnung',
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);

	$indexed = array();
	if ( ! is_wp_error( $terms ) ) {
		foreach ( $terms as $term ) {
			$indexed[ (int) $term->term_id ] = $term;
		}
	}
	$cached_version = $ver;
	return $indexed;
}

/**
 * Resolve the logical parent term ID for any chapter node.
 *
 * Root returns 0. Legacy flat non-root terms (`parent = 0`) logically resolve
 * to the root term ID so 2-layer installs seamlessly become Depth 0 -> Depth 1.
 *
 * @param int $term_id Chapter term ID.
 * @return int Logical parent term ID (0 for root or unknown).
 */
function gk_get_node_parent_id( $term_id ) {
	$term_id = (int) $term_id;
	if ( $term_id <= 0 ) {
		return 0;
	}
	$all = gk_get_all_hierarchy_terms();
	if ( ! isset( $all[ $term_id ] ) ) {
		return 0;
	}
	$term = $all[ $term_id ];
	if ( 'kreisverband' === $term->slug ) {
		return 0;
	}
	$stored_parent = (int) $term->parent;
	if ( $stored_parent > 0 && $stored_parent !== $term_id && isset( $all[ $stored_parent ] ) ) {
		return $stored_parent;
	}
	$root_id = gk_get_root_term_id();
	return $root_id !== $term_id ? $root_id : 0;
}

/**
 * Return the logical parent WP_Term for a node, or null for root.
 *
 * @param int $term_id Chapter term ID.
 * @return WP_Term|null
 */
function gk_get_node_parent( $term_id ) {
	$parent_id = gk_get_node_parent_id( $term_id );
	if ( ! $parent_id ) {
		return null;
	}
	$all = gk_get_all_hierarchy_terms();
	return $all[ $parent_id ] ?? null;
}

/**
 * Walk ancestors bottom-up: [self (optional), parent, grandparent, ..., root].
 *
 * Protected against accidental cycles with a visited guard and max depth 20.
 *
 * @param int  $term_id      Chapter term ID.
 * @param bool $include_self Whether to include the node itself as the first item.
 * @return WP_Term[]
 */
function gk_get_node_ancestors( $term_id, $include_self = false ) {
	$term_id = (int) $term_id;
	$all     = gk_get_all_hierarchy_terms();
	if ( ! isset( $all[ $term_id ] ) ) {
		return array();
	}

	$chain   = array();
	$visited = array();
	$current = $term_id;
	$guard   = 0;

	if ( $include_self ) {
		$chain[]             = $all[ $current ];
		$visited[ $current ] = true;
	}

	while ( $guard < 20 ) {
		++$guard;
		$parent_id = gk_get_node_parent_id( $current );
		if ( ! $parent_id || isset( $visited[ $parent_id ] ) || ! isset( $all[ $parent_id ] ) ) {
			break;
		}
		$chain[]               = $all[ $parent_id ];
		$visited[ $parent_id ] = true;
		$current               = $parent_id;
	}

	return $chain;
}

/**
 * Return the top-down breadcrumb chain: [root, ..., parent, self].
 *
 * @param int $term_id Chapter term ID.
 * @return WP_Term[]
 */
function gk_get_node_breadcrumb_chain( $term_id ) {
	return array_reverse( gk_get_node_ancestors( $term_id, true ) );
}

/**
 * Compute the logical depth of a node (Root = 0, direct child of Root = 1, etc.).
 *
 * @param int $term_id Chapter term ID.
 * @return int
 */
function gk_get_node_depth( $term_id ) {
	$term_id = (int) $term_id;
	if ( gk_is_root_term( $term_id ) ) {
		return 0;
	}
	$ancestors = gk_get_node_ancestors( $term_id, false );
	// If root term has not yet been seeded, non-root terms still sit at depth 1+.
	if ( empty( $ancestors ) ) {
		return 1;
	}
	return count( $ancestors );
}

/**
 * Return direct logical children of a node.
 *
 * Passing `$parent_id = 0` or the root term ID returns all Depth 1 nodes
 * (both terms with `parent = root_id` and legacy flat terms with `parent = 0`).
 *
 * @param int   $parent_id Parent term ID (0 = root).
 * @param array $args      Optional: 'include_event_only' => bool.
 * @return WP_Term[]
 */
function gk_get_node_children( $parent_id = 0, $args = array() ) {
	$include_event_only = ! empty( $args['include_event_only'] );
	$root_id            = gk_get_root_term_id();
	$target_parent      = ( 0 === (int) $parent_id ) ? $root_id : (int) $parent_id;
	$is_root_query      = ( 0 === (int) $parent_id || ( $root_id && $target_parent === $root_id ) );

	$children = array();
	foreach ( gk_get_all_hierarchy_terms() as $tid => $term ) {
		if ( 'kreisverband' === $term->slug ) {
			continue;
		}
		if ( ! $include_event_only && function_exists( 'gk_is_event_only_term' ) && gk_is_event_only_term( $tid ) ) {
			continue;
		}
		$logical_parent = gk_get_node_parent_id( $tid );
		if ( $is_root_query ) {
			if ( 0 === $logical_parent || $logical_parent === $root_id ) {
				$children[] = $term;
			}
		} elseif ( $logical_parent === $target_parent ) {
			$children[] = $term;
		}
	}

	usort( $children, static fn( $a, $b ) => strcasecmp( $a->name, $b->name ) );
	return $children;
}

/**
 * Return all descendant nodes (recursive DFS) below a given chapter.
 *
 * @param int   $term_id Parent term ID (0 = root).
 * @param array $args    Optional: 'include_self' => bool, 'include_event_only' => bool, 'max_depth' => int.
 * @return WP_Term[]
 */
function gk_get_node_descendants( $term_id = 0, $args = array() ) {
	$include_self = ! empty( $args['include_self'] );
	$max_depth    = isset( $args['max_depth'] ) ? (int) $args['max_depth'] : 20;
	$all          = gk_get_all_hierarchy_terms();
	$result       = array();
	$visited      = array();

	$term_id = (int) $term_id;
	if ( $include_self && $term_id && isset( $all[ $term_id ] ) ) {
		$result[]            = $all[ $term_id ];
		$visited[ $term_id ] = true;
	}

	$walk = static function ( $pid, $depth ) use ( &$walk, &$result, &$visited, $args, $max_depth ) {
		if ( $depth >= $max_depth ) {
			return;
		}
		foreach ( gk_get_node_children( $pid, $args ) as $child ) {
			$cid = (int) $child->term_id;
			if ( isset( $visited[ $cid ] ) ) {
				continue;
			}
			$visited[ $cid ] = true;
			$result[]        = $child;
			$walk( $cid, $depth + 1 );
		}
	};

	$walk( $term_id, 0 );
	return $result;
}

/**
 * Return descendant term IDs (optionally including the node itself).
 *
 * @param int   $term_id      Chapter term ID.
 * @param bool  $include_self Include the node's own ID.
 * @param array $args         Optional arguments forwarded to gk_get_node_descendants().
 * @return int[]
 */
function gk_get_node_descendant_ids( $term_id, $include_self = false, $args = array() ) {
	$args['include_self'] = $include_self;
	$nodes                = gk_get_node_descendants( $term_id, $args );
	return array_values( array_map( static fn( $t ) => (int) $t->term_id, $nodes ) );
}

/**
 * Build a nested tree array of chapters for rendering hierarchical menus, trees, or widgets.
 *
 * @param int   $parent_id Starting parent ID (0 = root).
 * @param array $args      Optional: 'include_event_only' => bool, 'max_depth' => int.
 * @return array[] List of ['term' => WP_Term, 'depth' => int, 'level' => array, 'children' => array].
 */
function gk_get_node_tree( $parent_id = 0, $args = array() ) {
	$max_depth = isset( $args['max_depth'] ) ? (int) $args['max_depth'] : 20;
	$visited   = array();

	$build = static function ( $pid, $rel_depth ) use ( &$build, &$visited, $args, $max_depth ) {
		if ( $rel_depth >= $max_depth ) {
			return array();
		}
		$branch = array();
		foreach ( gk_get_node_children( $pid, $args ) as $child ) {
			$cid = (int) $child->term_id;
			if ( isset( $visited[ $cid ] ) ) {
				continue;
			}
			$visited[ $cid ] = true;
			$branch[]        = array(
				'term'     => $child,
				'depth'    => gk_get_node_depth( $cid ),
				'level'    => gk_get_node_level( $cid ),
				'children' => $build( $cid, $rel_depth + 1 ),
			);
		}
		return $branch;
	};

	return $build( (int) $parent_id, 0 );
}

/**
 * Flatten the chapter tree in depth-first pre-order for dropdowns and admin tables.
 *
 * @param int   $parent_id Starting parent ID (0 = root).
 * @param array $args      Optional: 'include_root' => bool, 'include_event_only' => bool.
 * @return array[] Each item: ['term' => WP_Term, 'depth' => int, 'level' => array, 'indent' => string].
 */
function gk_get_flat_node_tree( $parent_id = 0, $args = array() ) {
	$flat = array();
	if ( ! empty( $args['include_root'] ) && 0 === (int) $parent_id ) {
		$root = gk_get_root_term();
		if ( $root ) {
			$flat[] = array(
				'term'   => $root,
				'depth'  => 0,
				'level'  => gk_get_node_level( $root->term_id ),
				'indent' => '',
			);
		}
	}

	$flatten = static function ( $nodes ) use ( &$flatten, &$flat ) {
		foreach ( $nodes as $node ) {
			$indent_level = max( 0, $node['depth'] - 1 );
			$flat[]       = array(
				'term'   => $node['term'],
				'depth'  => $node['depth'],
				'level'  => $node['level'],
				'indent' => str_repeat( '— ', $indent_level ),
			);
			if ( ! empty( $node['children'] ) ) {
				$flatten( $node['children'] );
			}
		}
	};

	$flatten( gk_get_node_tree( $parent_id, $args ) );
	return $flat;
}

/**
 * Check whether a chapter has any direct child chapters.
 *
 * @param int   $term_id Chapter term ID.
 * @param array $args    Optional arguments forwarded to gk_get_node_children().
 * @return bool
 */
function gk_node_has_children( $term_id, $args = array() ) {
	return ! empty( gk_get_node_children( $term_id, $args ) );
}

// ── Per-Depth Default Levels & Per-Node Type Overrides ──────────────────────

/**
 * Canonical Green Party progression used as intelligent fallback for deeper levels.
 *
 * @return string[] Ordered type keys from top to bottom.
 */
function gk_hierarchy_default_chain() {
	return array(
		'bundesverband',
		'landesverband',
		'bezirksverband',
		'kreisverband',
		'ortsverband',
		'stadtteilgruppe',
		'basisgruppe',
		'arbeitsgruppe',
	);
}

/**
 * Resolve the default terminology forms for a given tree depth.
 *
 * Depth 0 maps to primary; Depth 1 maps to secondary; Depth 2+ checks
 * `gk_kv_info['levels'][ $depth ]` first and falls back smoothly along the
 * Green Party chain based on the configured parent level.
 *
 * @param int $depth Zero-based depth.
 * @return array{type: string, singular: string, plural: string, abbreviation: string}
 */
function gk_get_depth_level( $depth ) {
	$depth = max( 0, (int) $depth );
	$info  = get_option( 'gk_kv_info', array() );
	$info  = is_array( $info ) ? $info : array();
	$types = gk_association_types();

	if ( 0 === $depth ) {
		$forms = gk_association_level( $info, 'primary' );
		$type  = is_string( $info['primary_type'] ?? null ) && '' !== $info['primary_type'] ? $info['primary_type'] : 'kreisverband';
		return array_merge( array( 'type' => $type ), $forms ? $forms : $types['kreisverband'] );
	}

	if ( 1 === $depth ) {
		$forms = gk_association_level( $info, 'secondary' );
		$type  = is_string( $info['secondary_type'] ?? null ) && '' !== $info['secondary_type'] ? $info['secondary_type'] : 'ortsverband';
		return array_merge( array( 'type' => $type ), $forms ? $forms : $types['ortsverband'] );
	}

	// Depth 2+: check explicit `gk_kv_info['levels'][ $depth ]` first.
	if ( ! empty( $info['levels'][ $depth ] ) && is_array( $info['levels'][ $depth ] ) ) {
		$lvl      = $info['levels'][ $depth ];
		$lvl_type = is_string( $lvl['type'] ?? null ) ? $lvl['type'] : '';
		if ( isset( $types[ $lvl_type ] ) ) {
			$forms = $types[ $lvl_type ];
			if ( ! empty( $lvl['prefix'] ) && is_string( $lvl['prefix'] ) ) {
				$forms['abbreviation'] = sanitize_text_field( $lvl['prefix'] );
			}
			return array_merge( array( 'type' => $lvl_type ), $forms );
		}
		if ( 'custom' === $lvl_type && ! empty( $lvl['singular'] ) && ! empty( $lvl['plural'] ) && ! empty( $lvl['abbreviation'] ) ) {
			return array(
				'type'         => 'custom',
				'singular'     => sanitize_text_field( $lvl['singular'] ),
				'plural'       => sanitize_text_field( $lvl['plural'] ),
				'abbreviation' => sanitize_text_field( $lvl['abbreviation'] ),
			);
		}
	}

	// Intelligent fallback: step down from secondary_type along the Green Party chain.
	$chain     = gk_hierarchy_default_chain();
	$sec_type  = is_string( $info['secondary_type'] ?? null ) && '' !== $info['secondary_type'] ? $info['secondary_type'] : 'ortsverband';
	$sec_index = array_search( $sec_type, $chain, true );
	if ( false === $sec_index ) {
		$sec_index = 4; // Default after ortsverband.
	}
	$target_idx = $sec_index + ( $depth - 1 );
	if ( isset( $chain[ $target_idx ] ) && isset( $types[ $chain[ $target_idx ] ] ) ) {
		$fallback_type = $chain[ $target_idx ];
		return array_merge( array( 'type' => $fallback_type ), $types[ $fallback_type ] );
	}

	return array(
		'type'         => 'untergliederung',
		'singular'     => 'Untergliederung',
		'plural'       => 'Untergliederungen',
		'abbreviation' => 'UG',
	);
}

/**
 * Resolve the effective level terminology for a specific chapter node.
 *
 * Checks per-node `_gk_level_type` override first (enabling mixed siblings like
 * Kreisverband + Stadtverband under one Bezirksverband), then falls back to its depth default.
 *
 * @param int $term_id Chapter term ID.
 * @return array{type: string, singular: string, plural: string, abbreviation: string}
 */
function gk_get_node_level( $term_id ) {
	$term_id = (int) $term_id;
	if ( ! $term_id || gk_is_root_term( $term_id ) ) {
		return gk_get_depth_level( 0 );
	}

	$types    = gk_association_types();
	$override = get_term_meta( $term_id, '_gk_level_type', true );

	if ( is_string( $override ) && '' !== $override ) {
		if ( isset( $types[ $override ] ) ) {
			return array_merge( array( 'type' => $override ), $types[ $override ] );
		}
		if ( 'custom' === $override ) {
			$singular = (string) get_term_meta( $term_id, '_gk_level_singular', true );
			$plural   = (string) get_term_meta( $term_id, '_gk_level_plural', true );
			$abbr     = (string) get_term_meta( $term_id, '_gk_level_abbreviation', true );
			if ( '' !== $singular ) {
				return array(
					'type'         => 'custom',
					'singular'     => $singular,
					'plural'       => '' !== $plural ? $plural : $singular,
					'abbreviation' => '' !== $abbr ? $abbr : $singular,
				);
			}
		}
	}

	return gk_get_depth_level( gk_get_node_depth( $term_id ) );
}

/**
 * Return a single display form (singular, plural, abbreviation) for a chapter node.
 *
 * @param int    $term_id Chapter term ID.
 * @param string $form    'singular', 'plural', or 'abbreviation'.
 * @return string
 */
function gk_get_node_label( $term_id, $form = 'singular' ) {
	$level = gk_get_node_level( $term_id );
	return $level[ $form ] ?? $level['singular'];
}

/**
 * Return the expected label for direct children of a chapter node.
 *
 * @param int    $parent_term_id Parent chapter term ID (0 = root).
 * @param string $form           'singular', 'plural', or 'abbreviation'.
 * @return string
 */
function gk_get_child_level_label( $parent_term_id = 0, $form = 'plural' ) {
	$parent_depth = ( ! $parent_term_id || gk_is_root_term( $parent_term_id ) ) ? 0 : gk_get_node_depth( $parent_term_id );
	$child_level  = gk_get_depth_level( $parent_depth + 1 );
	return $child_level[ $form ] ?? $child_level['singular'];
}

/**
 * Generate a clean, collision-free slug for a newly created child chapter.
 *
 * @param string $name           Display name of the new chapter.
 * @param int    $parent_term_id Parent chapter term ID (0 = root).
 * @param string $level_type     Optional explicit level type override.
 * @return string
 */
function gk_new_child_slug( $name, $parent_term_id = 0, $level_type = '' ) {
	$parent_depth = ( ! $parent_term_id || gk_is_root_term( $parent_term_id ) ) ? 0 : gk_get_node_depth( $parent_term_id );

	// Preserve exact legacy slug generation for Depth 1 when no override is given.
	if ( 0 === $parent_depth && '' === $level_type ) {
		return gk_association_new_slug( $name );
	}

	$types = gk_association_types();
	if ( '' !== $level_type && isset( $types[ $level_type ] ) ) {
		$prefix = sanitize_title( $types[ $level_type ]['abbreviation'] );
	} else {
		$child_level = gk_get_depth_level( $parent_depth + 1 );
		$prefix      = sanitize_title( $child_level['abbreviation'] );
	}
	if ( '' === $prefix ) {
		$prefix = 'verband';
	}

	$slug      = sanitize_title( $name );
	$candidate = str_starts_with( $slug, $prefix . '-' ) ? $slug : $prefix . '-' . $slug;

	// Avoid slug collisions across different branches (e.g. two districts with an "AG Klima").
	if ( term_exists( $candidate, 'gk_zuordnung' ) && $parent_term_id && ! gk_is_root_term( $parent_term_id ) ) {
		$parent = get_term( $parent_term_id, 'gk_zuordnung' );
		if ( $parent instanceof WP_Term ) {
			$candidate = sanitize_title( $candidate . '-' . $parent->slug );
		}
	}

	return $candidate;
}

/**
 * Guard against circular parenting when updating a `gk_zuordnung` term.
 *
 * @param int    $parent_id   Proposed parent term ID.
 * @param int    $term_id     Term ID being updated.
 * @param string $taxonomy    Taxonomy slug.
 * @return int Safe parent term ID.
 */
function gk_prevent_hierarchy_cycles( $parent_id, $term_id, $taxonomy ) {
	if ( 'gk_zuordnung' !== $taxonomy || ! $parent_id ) {
		return $parent_id;
	}
	$term_id   = (int) $term_id;
	$parent_id = (int) $parent_id;
	// Root can never have a parent.
	if ( gk_is_root_term( $term_id ) ) {
		return 0;
	}
	// A node cannot be its own parent or child of one of its descendants.
	if ( $parent_id === $term_id ) {
		return 0;
	}
	$descendants = gk_get_node_descendant_ids( $term_id, false, array( 'include_event_only' => true ) );
	if ( in_array( $parent_id, $descendants, true ) ) {
		return 0;
	}
	return $parent_id;
}
add_filter( 'wp_update_term_parent', 'gk_prevent_hierarchy_cycles', 10, 3 );

// ── Multi-User & Subtree Scope Helpers ──────────────────────────────────────

/**
 * Read explicit chapter scope assignments stored on a user (`_gk_user_scopes`).
 *
 * Format: array of `['term_id' => int, 'include_descendants' => bool]`.
 *
 * @param int $user_id User ID.
 * @return array<int, array{term_id: int, include_descendants: bool}>
 */
function gk_get_user_scopes( $user_id ) {
	$raw = get_user_meta( (int) $user_id, '_gk_user_scopes', true );
	if ( ! is_array( $raw ) || empty( $raw ) ) {
		return array();
	}
	$scopes = array();
	foreach ( $raw as $entry ) {
		if ( is_array( $entry ) && ! empty( $entry['term_id'] ) ) {
			$tid = (int) $entry['term_id'];
			if ( $tid > 0 ) {
				$scopes[ $tid ] = array(
					'term_id'             => $tid,
					'include_descendants' => ! empty( $entry['include_descendants'] ),
				);
			}
		} elseif ( is_numeric( $entry ) && (int) $entry > 0 ) {
			$tid            = (int) $entry;
			$scopes[ $tid ] = array(
				'term_id'             => $tid,
				'include_descendants' => false,
			);
		}
	}
	return array_values( $scopes );
}

/**
 * Save explicit chapter scope assignments for a user.
 *
 * Allows multiple personal accounts per chapter AND optional subtree delegation.
 *
 * @param int   $user_id User ID.
 * @param array $scopes  List of ['term_id' => int, 'include_descendants' => bool].
 * @return bool
 */
function gk_set_user_scopes( $user_id, $scopes ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return false;
	}
	$clean = array();
	foreach ( (array) $scopes as $entry ) {
		$tid  = is_array( $entry ) ? absint( $entry['term_id'] ?? 0 ) : absint( $entry );
		$desc = is_array( $entry ) && ! empty( $entry['include_descendants'] );
		if ( $tid > 0 ) {
			$term = get_term( $tid, 'gk_zuordnung' );
			if ( $term instanceof WP_Term ) {
				$clean[ $tid ] = array(
					'term_id'             => $tid,
					'include_descendants' => $desc,
				);
			}
		}
	}
	if ( empty( $clean ) ) {
		delete_user_meta( $user_id, '_gk_user_scopes' );
		return true;
	}
	update_user_meta( $user_id, '_gk_user_scopes', array_values( $clean ) );
	return true;
}

/**
 * Resolve ALL allowed `gk_zuordnung` term IDs for a user.
 *
 * Returns:
 *   - `null` for unrestricted users (administrators, `gk_kvautor_ov`)
 *   - `int[]` (non-empty) for restricted editors with valid assignments (including descendants if granted)
 *   - `array()` (empty) for restricted editors with no valid assignment (fail closed!)
 *
 * Maintains 100% backwards compatibility with legacy `user_login === slug` accounts.
 *
 * @param WP_User|null $user User to inspect, or current user.
 * @return int[]|null
 */
function gk_user_allowed_term_ids( $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	if ( ! $user instanceof WP_User || ! $user->ID ) {
		return null;
	}
	if ( ! function_exists( 'gk_is_restricted_editor' ) || ! gk_is_restricted_editor( $user ) || in_array( 'gk_kvautor_ov', (array) $user->roles, true ) ) {
		return null;
	}

	// 1. Explicit multi-user / subtree scopes stored in `_gk_user_scopes`.
	$explicit = gk_get_user_scopes( $user->ID );
	if ( ! empty( $explicit ) ) {
		$allowed = array();
		foreach ( $explicit as $entry ) {
			$tid  = $entry['term_id'];
			$term = get_term( $tid, 'gk_zuordnung' );
			if ( ! $term instanceof WP_Term ) {
				continue;
			}
			$allowed[] = $tid;
			if ( $entry['include_descendants'] ) {
				$desc    = gk_get_node_descendant_ids( $tid, false, array( 'include_event_only' => true ) );
				$allowed = array_merge( $allowed, $desc );
			}
		}
		return array_values( array_unique( array_map( 'intval', $allowed ) ) );
	}

	// 2. Legacy fallback: gk_kvautor -> root; gk_ovadmin/gk_ovautor -> user_login === term slug.
	$slug = in_array( 'gk_kvautor', (array) $user->roles, true ) ? 'kreisverband' : $user->user_login;
	$term = get_term_by( 'slug', $slug, 'gk_zuordnung' );
	return $term instanceof WP_Term ? array( (int) $term->term_id ) : array();
}

/**
 * Check whether a user is allowed to manage content/settings for a specific chapter term.
 *
 * @param int          $term_id Chapter term ID.
 * @param WP_User|null $user    User to inspect, or current user.
 * @return bool
 */
function gk_user_can_manage_term( $term_id, $user = null ) {
	$term_id = (int) $term_id;
	if ( $term_id <= 0 ) {
		return false;
	}
	$allowed = gk_user_allowed_term_ids( $user );
	return null === $allowed || in_array( $term_id, $allowed, true );
}

/**
 * Check whether a user has subtree-management rights for a chapter (can add child chapters under it).
 *
 * @param int          $parent_term_id Target parent chapter term ID.
 * @param WP_User|null $user           User to inspect, or current user.
 * @return bool
 */
function gk_user_can_manage_subtree( $parent_term_id, $user = null ) {
	$user = $user ? $user : wp_get_current_user();
	if ( ! $user instanceof WP_User || ! $user->ID ) {
		return false;
	}
	if ( user_can( $user, 'manage_options' ) ) {
		return true;
	}
	if ( ! in_array( 'gk_ovadmin', (array) $user->roles, true ) ) {
		return false;
	}
	$parent_term_id = (int) $parent_term_id;
	foreach ( gk_get_user_scopes( $user->ID ) as $entry ) {
		if ( empty( $entry['include_descendants'] ) ) {
			continue;
		}
		if ( $entry['term_id'] === $parent_term_id ) {
			return true;
		}
		$desc = gk_get_node_descendant_ids( $entry['term_id'], false, array( 'include_event_only' => true ) );
		if ( in_array( $parent_term_id, $desc, true ) ) {
			return true;
		}
	}
	return false;
}

// ── Per-Node Map Storage ────────────────────────────────────────────────────

/**
 * Load map data for any chapter node (Depth 0..N).
 *
 * Root (`$term_id === 0` or root term ID) reads `gk_get_kreiskarte_data()` for
 * 100% backwards compatibility; child chapters store their own map in `_gk_map_data`.
 *
 * @param int $term_id Chapter term ID (0 = root).
 * @return array|null
 */
function gk_get_node_map_data( $term_id = 0 ) {
	$term_id = (int) $term_id;
	if ( 0 === $term_id || gk_is_root_term( $term_id ) ) {
		return function_exists( 'gk_get_kreiskarte_data' ) ? gk_get_kreiskarte_data() : null;
	}
	$saved = get_term_meta( $term_id, '_gk_map_data', true );
	return ( is_array( $saved ) && ! empty( $saved['municipalities'] ) ) ? $saved : null;
}

/**
 * Persist map data for any chapter node (Depth 0..N).
 *
 * @param int   $term_id Chapter term ID (0 = root).
 * @param array $data    Validated map payload.
 * @return bool
 */
function gk_save_node_map_data( $term_id, $data ) {
	$term_id = (int) $term_id;
	if ( 0 === $term_id || gk_is_root_term( $term_id ) ) {
		update_option( 'gk_kreiskarte_data', $data, false );
		return true;
	}
	update_term_meta( $term_id, '_gk_map_data', $data );
	return true;
}

/**
 * Return the public homepage URL of any node (including root -> home_url('/')).
 *
 * @param int $term_id Chapter term ID.
 * @return string
 */
function gk_get_node_public_url( $term_id ) {
	if ( ! $term_id || gk_is_root_term( $term_id ) ) {
		return home_url( '/' );
	}
	if ( function_exists( 'gk_get_ov_navigation_url' ) ) {
		return gk_get_ov_navigation_url( $term_id );
	}
	return '';
}

/**
 * Render the slim persistent hierarchy breadcrumb bar for nested chapters.
 *
 * Shown automatically when viewing a chapter at Depth >= 1 (homepage, subpage,
 * post, event, or person) so citizens always see where they are in the Green Party tree
 * and can jump up to parent chapters or switch to sibling chapters cleanly.
 *
 * @param bool $echo Whether to echo (true) or return HTML string (false).
 * @return string
 */
function gk_render_hierarchy_breadcrumb( $echo = true ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.echoFound -- Matches WP/theme template tag convention.
	if ( is_front_page() ) {
		return '';
	}
	$slug = function_exists( 'gk_legal_context_slug' ) ? gk_legal_context_slug() : 'kreisverband';
	if ( ! $slug || 'kreisverband' === $slug ) {
		return '';
	}
	$current = get_term_by( 'slug', $slug, 'gk_zuordnung' );
	if ( ! $current instanceof WP_Term ) {
		return '';
	}

	$chain = gk_get_node_breadcrumb_chain( $current->term_id );
	if ( count( $chain ) < 2 ) {
		// Ensure root is always prepended if root term hasn't been created yet.
		$root_name = function_exists( 'gk_kv_short_name' ) && gk_kv_short_name() ? gk_kv_short_name() : get_bloginfo( 'name' );
		array_unshift(
			$chain,
			(object) array(
				'term_id' => 0,
				'slug'    => 'kreisverband',
				'name'    => $root_name,
			)
		);
	}

	$parent_node = $chain[ count( $chain ) - 2 ];
	$parent_url  = gk_get_node_public_url( (int) $parent_node->term_id );
	$siblings    = gk_get_node_children( (int) $parent_node->term_id );
	$has_sibs    = count( $siblings ) > 1;

	ob_start();
	?>
	<nav class="gk-hierarchy-bar" aria-label="<?php esc_attr_e( 'Verbandsstruktur', 'neurg-kreisverband' ); ?>">
		<div class="inner gk-hierarchy-bar__inner">
			<?php if ( $parent_url ) : ?>
			<a class="gk-hierarchy-bar__back" href="<?php echo esc_url( $parent_url ); ?>">
				<?php echo gk_icon( 'arrow-left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
				<span><?php echo esc_html( gk_is_root_term( $parent_node->term_id ) && function_exists( 'gk_kv_short_name' ) && gk_kv_short_name() ? gk_kv_short_name() : $parent_node->name ); ?></span>
			</a>
			<?php endif; ?>

			<ol class="gk-hierarchy-bar__crumbs">
				<?php
				$total = count( $chain );
				foreach ( $chain as $idx => $node ) :
					$is_last = ( $idx === $total - 1 );
					$label   = ( 0 === $idx && function_exists( 'gk_kv_short_name' ) && gk_kv_short_name() )
						? gk_kv_short_name()
						: $node->name;
					$url     = gk_get_node_public_url( (int) $node->term_id );
					?>
				<li class="gk-hierarchy-bar__crumb<?php echo $is_last ? ' is-current' : ''; ?>">
					<?php if ( $is_last || ! $url ) : ?>
						<span<?php echo $is_last ? ' aria-current="location"' : ''; ?>><?php echo esc_html( $label ); ?></span>
					<?php else : ?>
						<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endif; ?>
					<?php if ( ! $is_last ) : ?>
						<span class="gk-hierarchy-bar__sep" aria-hidden="true"><?php echo gk_icon( 'chevron-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
					<?php endif; ?>
				</li>
				<?php endforeach; ?>
			</ol>

			<?php if ( $has_sibs ) : ?>
			<details class="gk-hierarchy-bar__switcher">
				<summary>
					<span><?php echo esc_html( sprintf( /* translators: %s: sibling chapter level plural */ __( 'Andere %s', 'neurg-kreisverband' ), gk_get_node_label( $current->term_id, 'plural' ) ) ); ?></span>
					<?php echo gk_icon( 'chevron-down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
				</summary>
				<ul class="gk-hierarchy-bar__menu">
					<?php
					foreach ( $siblings as $sib ) :
						$sib_url = gk_get_node_public_url( $sib->term_id );
						if ( ! $sib_url ) {
							continue;
						}
						$is_curr = ( (int) $sib->term_id === (int) $current->term_id );
						?>
					<li>
						<a href="<?php echo esc_url( $sib_url ); ?>"<?php echo $is_curr ? ' aria-current="page" class="is-current"' : ''; ?>>
							<?php echo esc_html( $sib->name ); ?>
						</a>
					</li>
					<?php endforeach; ?>
				</ul>
			</details>
			<?php endif; ?>
		</div>
	</nav>
	<?php
	$html = ob_get_clean();
	if ( $echo ) {
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built entirely from escaped strings and static SVG icons.
	}
	return $html;
}
