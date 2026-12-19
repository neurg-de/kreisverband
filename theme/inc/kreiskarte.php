<?php
/**
 * Kreiskarte (District Map) Component
 *
 * Renders an interactive SVG map of the configured district.
 * Bundled polygons are defaults; edited map data is stored in a WordPress option.
 * Links are resolved dynamically from gk_zuordnung taxonomy terms.
 *
 * Usage:
 *   [kreiskarte]                    — full map with all OVs
 *   gk_render_kreiskarte()          — in templates
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ── Polylabel: Visual Center of Polygon ─────────────────────────────────────

/**
 * Parse SVG polygon points string into array of [x, y] pairs.
 *
 * @param string $points_str Points str.
 */
function gk_parse_polygon_points( $points_str ) {
    $nums      = preg_split( '/[\s,]+/', trim( $points_str ), -1, PREG_SPLIT_NO_EMPTY );
    $coords    = array();
    $num_count = count( $nums );
    for ( $i = 0; $i < $num_count - 1; $i += 2 ) {
        $coords[] = array( (float) $nums[ $i ], (float) $nums[ $i + 1 ] );
    }
    return $coords;
}

/**
 * Signed distance from a point to a polygon boundary.
 * Positive = inside, negative = outside.
 *
 * @param float $px Px.
 * @param float $py Py.
 * @param array $polygon Polygon.
 */
function gk_point_to_polygon_dist( $px, $py, $polygon ) {
    $inside   = false;
    $min_dist = PHP_FLOAT_MAX;
    $n        = count( $polygon );

    for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
        $ax = $polygon[ $i ][0];
        $ay = $polygon[ $i ][1];
        $bx = $polygon[ $j ][0];
        $by = $polygon[ $j ][1];

        if ( ( $ay > $py ) !== ( $by > $py ) &&
            $px < ( $bx - $ax ) * ( $py - $ay ) / ( $by - $ay ) + $ax ) {
            $inside = ! $inside;
        }

        $dx  = $bx - $ax;
        $dy  = $by - $ay;
        $len = $dx * $dx + $dy * $dy;
        $t   = $len > 0 ? max( 0, min( 1, ( ( $px - $ax ) * $dx + ( $py - $ay ) * $dy ) / $len ) ) : 0;
        $cx  = $ax + $t * $dx;
        $cy  = $ay + $t * $dy;
        $d   = sqrt( ( $px - $cx ) * ( $px - $cx ) + ( $py - $cy ) * ( $py - $cy ) );

        if ( $d < $min_dist ) {
            $min_dist = $d;
        }
    }

    return $inside ? $min_dist : -$min_dist;
}

/**
 * Compute the centroid of a polygon (area-weighted).
 *
 * @param array $polygon Polygon.
 */
function gk_polygon_centroid( $polygon ) {
    $area = 0;
    $cx   = 0;
    $cy   = 0;
    $n    = count( $polygon );

    if ( 0 === $n ) {
        return array( 0.0, 0.0 );
    }

    for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
        $a     = $polygon[ $i ];
        $b     = $polygon[ $j ];
        $f     = $a[0] * $b[1] - $b[0] * $a[1];
        $cx   += ( $a[0] + $b[0] ) * $f;
        $cy   += ( $a[1] + $b[1] ) * $f;
        $area += $f;
    }

    $area *= 3;
    if ( abs( $area ) < 1e-10 ) {
        // Degenerate polygon: return average of points.
        $sx = 0;
        $sy = 0;
        foreach ( $polygon as $p ) {
			$sx += $p[0];
			$sy += $p[1]; }
        return array( $sx / $n, $sy / $n );
    }

    return array( $cx / $area, $cy / $area );
}

/**
 * Polylabel: find the visual center (pole of inaccessibility) of a polygon.
 *
 * Returns [ x, y, distance ] where distance is the radius of the largest
 * inscribed circle. Based on Mapbox's polylabel algorithm.
 *
 * @param array $polygon Array of [x, y] coordinate pairs.
 * @param float $precision Convergence precision in SVG units.
 * @return array [ x, y, distance ]
 */
function gk_polylabel( $polygon, $precision = 1.0 ) {
    if ( empty( $polygon ) ) {
        return array( 0.0, 0.0, 0.0 );
    }
    $min_x = PHP_FLOAT_MAX;
    $min_y = PHP_FLOAT_MAX;
    $max_x = -PHP_FLOAT_MAX;
    $max_y = -PHP_FLOAT_MAX;

    foreach ( $polygon as $p ) {
        $min_x = min( $min_x, $p[0] );
        $min_y = min( $min_y, $p[1] );
        $max_x = max( $max_x, $p[0] );
        $max_y = max( $max_y, $p[1] );
    }

    $width     = $max_x - $min_x;
    $height    = $max_y - $min_y;
    $cell_size = max( $width, $height );

    if ( $cell_size < $precision ) {
        return array( $min_x, $min_y, 0 );
    }

    $h = $cell_size / 2;

    // Priority queue: max-heap by maximum possible distance.
    $queue = new SplPriorityQueue();

    // phpcs:ignore Generic.CodeAnalysis.JumbledIncrementer.Found -- Both independent grid dimensions use the same immutable cell width; neither loop modifies cell_size.
    for ( $x = $min_x; $x < $max_x; $x += $cell_size ) {
        for ( $y = $min_y; $y < $max_y; $y += $cell_size ) {
            $cx = $x + $h;
            $cy = $y + $h;
            $d  = gk_point_to_polygon_dist( $cx, $cy, $polygon );
            $queue->insert( array( $cx, $cy, $h, $d ), $d + $h * M_SQRT2 );
        }
    }

    // Start with the centroid as initial best guess.
    $centroid = gk_polygon_centroid( $polygon );
    $best_x   = $centroid[0];
    $best_y   = $centroid[1];
    $best_d   = gk_point_to_polygon_dist( $best_x, $best_y, $polygon );

    while ( ! $queue->isEmpty() ) {
        $cell                      = $queue->extract();
        list( $cx, $cy, $ch, $cd ) = $cell;

        if ( $cd > $best_d ) {
            $best_x = $cx;
            $best_y = $cy;
            $best_d = $cd;
        }

        // Max possible distance for this cell.
        if ( $cd + $ch * M_SQRT2 - $best_d <= $precision ) {
            continue;
        }

        $nh = $ch / 2;
        foreach ( array(
            array( $cx - $nh, $cy - $nh ),
            array( $cx + $nh, $cy - $nh ),
            array( $cx - $nh, $cy + $nh ),
            array( $cx + $nh, $cy + $nh ),
        ) as $sub ) {
            $d = gk_point_to_polygon_dist( $sub[0], $sub[1], $polygon );
            $queue->insert( array( $sub[0], $sub[1], $nh, $d ), $d + $nh * M_SQRT2 );
        }
    }

    return array( $best_x, $best_y, $best_d );
}

/**
 * Get polylabel results for all municipalities, cached per request.
 *
 * @param array $data Data.
 */
function gk_get_municipality_labels( $data ) {
    static $cache   = array();
    $municipalities = isset( $data['municipalities'] ) && is_array( $data['municipalities'] ) ? $data['municipalities'] : array();
    $hash           = md5( (string) wp_json_encode( $municipalities ) );
    if ( isset( $cache[ $hash ] ) ) {
        return $cache[ $hash ];
    }

    $transient_key = 'gk_map_labels_' . substr( $hash, 0, 16 );
    $stored        = get_transient( $transient_key );
    if ( is_array( $stored ) ) {
        $cache[ $hash ] = $stored;
        return $stored;
    }

    $computed = array();
    foreach ( $municipalities as $slug => $muni ) {
        if ( ! is_array( $muni ) ) {
            continue;
        }
        $polygon = gk_parse_polygon_points( (string) ( $muni['polygon'] ?? '' ) );
        $result  = gk_polylabel( $polygon, 1.0 );

        $name   = (string) ( $muni['name'] ?? $slug );
        $radius = $result[2];

        // Size category based on inscribed circle radius.
        if ( $radius >= 38 ) {
            $size = 'lg';
        } elseif ( $radius >= 22 ) {
            $size = 'md';
        } else {
            $size = 'sm';
        }

        // Word-wrap: split long names at the space nearest the midpoint.
        $lines      = array( $name );
        $needs_wrap = ( 'sm' === $size && mb_strlen( $name ) > 8 )
                    || ( 'md' === $size && mb_strlen( $name ) > 14 )
                    || mb_strlen( $name ) > 18;

        if ( $needs_wrap && false !== strpos( $name, ' ' ) ) {
            $mid        = mb_strlen( $name ) / 2;
            $words      = explode( ' ', $name );
            $best       = PHP_INT_MAX;
            $best_i     = 0;
            $pos        = 0;
            $word_count = count( $words );
            for ( $i = 0; $i < $word_count - 1; $i++ ) {
                $pos += mb_strlen( $words[ $i ] ) + 1;
                $diff = abs( $pos - $mid );
                if ( $diff < $best ) {
                    $best   = $diff;
                    $best_i = $i;
                }
            }
            $line1 = implode( ' ', array_slice( $words, 0, $best_i + 1 ) );
            $line2 = implode( ' ', array_slice( $words, $best_i + 1 ) );
            $lines = array( $line1, $line2 );
        }

        $computed[ $slug ] = array(
            'x'      => round( $result[0], 1 ),
            'y'      => round( $result[1], 1 ),
            'radius' => round( $radius, 1 ),
            'size'   => $size,
            'lines'  => $lines,
        );
    }

    set_transient( $transient_key, $computed, DAY_IN_SECONDS );
    $cache[ $hash ] = $computed;
    return $computed;
}


// ── Data Loading ────────────────────────────────────────────────────────────

/**
 * Check if kreiskarte data exists.
 */
function gk_has_kreiskarte_data() {
    $saved = get_option( 'gk_kreiskarte_data' );
    return ( is_array( $saved ) && ! empty( $saved['municipalities'] ) ) || file_exists( GK_DIR . '/lib/data/kreiskarte.json' );
}

/**
 * Load the geographic data from the JSON config.
 */
function gk_get_kreiskarte_data() {
    static $default_data = false;
    $saved               = get_option( 'gk_kreiskarte_data' );
    if ( is_array( $saved ) && ! empty( $saved['municipalities'] ) ) {
        return $saved;
    }
    if ( false !== $default_data ) {
        return $default_data;
    }
    if ( ! file_exists( GK_DIR . '/lib/data/kreiskarte.json' ) ) {
        $default_data = null;
        return null;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the bundled local default, never a remote URL.
    $json         = file_get_contents( GK_DIR . '/lib/data/kreiskarte.json' );
    $decoded      = json_decode( (string) $json, true );
    $default_data = is_array( $decoded ) ? $decoded : null;
    return $default_data;
}

/**
 * Get all OV zuordnung terms keyed by slug, with homepage data.
 *
 * Returns array of slug => object{ term, homepage_id, homepage_url, type }
 */
function gk_get_ov_terms_by_slug() {
    $terms    = array();
    $ov_terms = gk_get_ov_terms();

    foreach ( $ov_terms as $term ) {
        $homepage_id  = gk_get_ov_public_homepage_id( $term->term_id );
        $homepage_url = gk_get_ov_url( $term->term_id );

        $terms[ $term->slug ] = (object) array(
            'term'         => $term,
            'name'         => $term->name,
            'homepage_id'  => $homepage_id,
            'homepage_url' => $homepage_url,
            'type'         => gk_get_ov_type( $term->term_id ),
        );
    }

    return $terms;
}

/**
 * Use the same target for municipality polygons and responsive list entries.
 *
 * @param string $slug Municipality's configured OV slug.
 * @param array  $municipality Map configuration for the municipality.
 * @param array  $ov_data Current OV terms and resolved public homepages.
 * @return string Safe URL, or empty for an area still in preparation.
 */
function gk_get_municipality_url( $slug, $municipality, $ov_data ) {
    $type    = $municipality['type'] ?? 'ov';
    $ov_slug = $municipality['ovSlug'] ?? $slug;
    $ov      = $ov_data[ $ov_slug ] ?? null;
    if ( 'keine' === $type ) {
        return '';
    }
    if ( 'link' === $type ) {
        return gk_public_website_url( $municipality['link'] ?? '' );
    }
    if ( 'werbung' === $type ) {
        return gk_ov_info_url( $slug );
    }
    if ( $ov && $ov->homepage_url ) {
        return $ov->homepage_url;
    }
    return '';
}

/**
 * Describe the resolved target according to the saved map action.
 *
 * @param string $url Resolved public URL.
 * @param string $type Saved municipality action.
 * @return string Display type for map colors and list badges.
 */
function gk_municipality_link_type( $url, $type ) {
    if ( 'keine' === $type || ! $url ) {
        return 'keine';
    }
    if ( 'werbung' === $type ) {
        return 'werbung';
    }
    if ( 'link' === $type ) {
        return 'link';
    }
    return 'ortsgruppe' === $type ? 'ortsgruppe' : 'ov';
}

// Backwards compatibility alias.
/**
 * Get ov posts by slug.
 */
function gk_get_ov_posts_by_slug() {
    return gk_get_ov_terms_by_slug();
}

/**
 * Render a simple list of all Ortsverbände (fallback when no map data exists).
 *
 * @param array $args Args.
 */
function gk_render_ov_list( $args = array() ) {
    $defaults = array(
        'class' => 'kreiskarte-list',
    );
    $args     = wp_parse_args( $args, $defaults );

    $ov_data = gk_get_ov_terms_by_slug();

    if ( empty( $ov_data ) ) {
        return '<p class="kreiskarte-empty">Noch keine Ortsverb&auml;nde angelegt.</p>';
    }

    // Sort alphabetically by name.
    uasort(
        $ov_data,
        function ( $a, $b ) {
			return strcasecmp( $a->name, $b->name );
		}
    );

    ob_start();
    ?>
    <div class="<?php echo esc_attr( $args['class'] ); ?>">
        <ul class="ov-list">
            <?php
            foreach ( $ov_data as $slug => $ov ) :
                $link  = $ov->homepage_url;
                $thumb = $ov->homepage_id ? get_the_post_thumbnail( $ov->homepage_id, 'thumbnail' ) : '';
				?>
            <li class="ov-list-item">
                <?php if ( $link ) : ?>
                <a href="<?php echo esc_url( $link ); ?>">
                    <?php if ( $thumb ) : ?>
                        <span class="ov-list-thumb"><?php echo wp_kses_post( $thumb ); ?></span>
                    <?php endif; ?>
                    <span class="ov-list-name"><?php echo esc_html( $ov->name ); ?></span>
                </a>
                <?php else : ?>
                    <span class="ov-list-name"><?php echo esc_html( $ov->name ); ?></span>
                    <em><?php esc_html_e( 'Im Aufbau', 'neurg-kreisverband' ); ?></em>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Render the interactive SVG map.
 *
 * Each municipality polygon links to its Ortsverband page if one exists.
 * Municipalities without a zuordnung term or homepage are shown but not clickable.
 *
 * Falls back to a simple list if no map data is available.
 *
 * @param array $args Args.
 */
function gk_render_kreiskarte( $args = array() ) {
    $defaults = array(
        'class'     => 'kreiskarte',
        'max_width' => '700px',
        'term_id'   => 0,
        'zuordnung' => '',
    );
    $args     = wp_parse_args( $args, $defaults );

    $node_id = (int) $args['term_id'];
    if ( ! $node_id && ! empty( $args['zuordnung'] ) ) {
        $found_term = get_term_by( 'slug', sanitize_title( $args['zuordnung'] ), 'gk_zuordnung' );
        $node_id    = $found_term instanceof WP_Term ? (int) $found_term->term_id : 0;
    }

    $data = ( $node_id && function_exists( 'gk_get_node_map_data' ) ) ? gk_get_node_map_data( $node_id ) : gk_get_kreiskarte_data();

    // Fallback: no map data → render list.
    if ( ! $data || empty( $data['municipalities'] ) ) {
        return gk_render_ov_list( $args );
    }

    $ov_data      = gk_get_ov_terms_by_slug();
    $view_box     = $data['_meta']['viewBox'] ?? '0 0 400 400';
    $labels       = gk_get_municipality_labels( $data );
    $uid          = wp_unique_id( 'kreiskarte-' );
    $svg_id       = $uid . '-svg';
    $title_id     = $uid . '-title';
    $desc_id      = $uid . '-desc';
    $child_plural = function_exists( 'gk_get_child_level_label' ) ? gk_get_child_level_label( $node_id, 'plural' ) : gk_association_label( 'secondary', 'plural' );

    ob_start();
    ?>
    <div class="<?php echo esc_attr( $args['class'] ); ?>" style="max-width: <?php echo esc_attr( $args['max_width'] ); ?>; margin: 0 auto;">
        <svg id="<?php echo esc_attr( $svg_id ); ?>" class="gk-map-svg" xmlns="http://www.w3.org/2000/svg"
            version="1.1" viewBox="<?php echo esc_attr( $view_box ); ?>" role="group"
            aria-labelledby="<?php echo esc_attr( $title_id . ' ' . $desc_id ); ?>">
            <title id="<?php echo esc_attr( $title_id ); ?>"><?php echo esc_html( $data['_meta']['title'] ?? 'Verbandskarte' ); ?> – Verbandskarte</title>
            <desc id="<?php echo esc_attr( $desc_id ); ?>"><?php echo esc_html( 'Interaktive Karte: ' . $child_plural . ' (' . count( $data['municipalities'] ) . ' Gebiete).' ); ?></desc>

            <style>
                /*
                 * Map tokens — built from Grüne design system
                 * (Klee, Tanne, Sand, Himmel scales)
                 */
                :root {
                    --kk-stroke:       var(--tanne-600, #005538);
                    --kk-hover:        var(--tanne-600, #005538);
                    --kk-focus:        #fff;
                    --kk-fill-ov:      var(--klee-100, #CCE7D7);
                    --kk-fill-og:      var(--klee-50,  #E5F3EB);
                    --kk-fill-werbung: var(--sand-100, #FAF8F4);
                    --kk-fill-link:    #fff;
                    --kk-fill-keine:   var(--gray-200, #E8EAEA);
                    --kk-district:     var(--tanne-600, #005538);
                    --kk-lake:         var(--himmel-500, #3CB4E4);
                    --kk-lake-stroke:  var(--himmel-700, #0981B1);
                    --kk-label:        var(--tanne-900, #002216);
                    --kk-label-hover:  #fff;
                }

                .gk-map-svg .district-shadow { fill: var(--kk-district); opacity: .12; }
                .gk-map-svg .district-fill   { fill: var(--kk-district); }

                .gk-map-municipalities :is(polygon, path) {
                    fill: var(--kk-fill-ov);
                    stroke: var(--kk-stroke);
                    stroke-width: 1;
                    stroke-linecap: round;
                    stroke-linejoin: round;
                    vector-effect: non-scaling-stroke;
                    transition: fill .2s ease;
                    cursor: pointer;
                }
                .gk-map-municipalities a:hover :is(polygon, path),
                .gk-map-municipalities a:focus :is(polygon, path) {
                    fill: var(--kk-hover);
                }
                .gk-map-municipalities a:focus-visible :is(polygon, path) {
                    stroke: var(--kk-focus);
                    stroke-width: 3;
                }

                .gk-map-municipalities .ov-ortsgruppe :is(polygon, path) { fill: var(--kk-fill-og); }
                .gk-map-municipalities .ov-werbung :is(polygon, path) { fill: var(--kk-fill-werbung); stroke-dasharray: 4 2; }
                .gk-map-municipalities .ov-link :is(polygon, path) { fill: var(--kk-fill-link); }
                .gk-map-municipalities .ov-inactive :is(polygon, path) { fill: var(--kk-fill-keine); cursor: default; opacity: .6; }

                .gk-map-water path {
                    fill: var(--kk-lake);
                    stroke: var(--kk-lake-stroke);
                    opacity: .7;
                }

                .gk-map-labels text {
                    font-family: 'PT Sans', sans-serif;
                    font-weight: 700;
                    fill: var(--kk-label);
                    text-anchor: middle;
                    dominant-baseline: central;
                    pointer-events: none;
                    transition: fill .2s, opacity .2s;
                }
                .gk-map-labels .kk-label--lg { font-size: 12px; }
                .gk-map-labels .kk-label--md { font-size: 10px; }
                .gk-map-labels .kk-label--sm { font-size: 8.5px; }
                .gk-map-labels .kk-label--hover { fill: var(--kk-label-hover); }

                @media (prefers-color-scheme: dark) {
                    :root {
                        --kk-stroke:       var(--klee-400,  #66B888);
                        --kk-hover:        var(--klee-600,  #008939);
                        --kk-focus:        var(--sonne-600, #FFF17A);
                        --kk-fill-ov:      #1a3d30;
                        --kk-fill-og:      #15332a;
                        --kk-fill-werbung: #112a22;
                        --kk-fill-link:    #183530;
                        --kk-fill-keine:   #0f2920;
                        --kk-district:     #0a1f18;
                        --kk-lake:         var(--himmel-700, #0981B1);
                        --kk-lake-stroke:  #066a90;
                        --kk-label:        var(--sand-200, #F7F4ED);
                        --kk-label-hover:  #fff;
                    }
                }
            </style>

            <!-- District outline -->
            <g class="gk-map-districts">
                <?php if ( ! empty( $data['district']['shadow'] ) ) : ?>
                <path class="district-shadow" d="<?php echo esc_attr( $data['district']['shadow'] ); ?>" fill-rule="evenodd"/>
                <?php endif; ?>
                <?php if ( ! empty( $data['district']['fill'] ) ) : ?>
                <path class="district-fill" d="<?php echo esc_attr( $data['district']['fill'] ); ?>" fill-rule="evenodd"/>
                <?php endif; ?>
            </g>

            <!-- Municipality polygons -->
            <g class="gk-map-municipalities">
                <?php
                foreach ( $data['municipalities'] as $slug => $muni ) :
                    $type = $muni['type'] ?? 'ov';

                    $link       = gk_get_municipality_url( $slug, $muni, $ov_data );
                    $type       = gk_municipality_link_type( $link, $type );
                    $type_class = 'ov-' . sanitize_html_class( $type );
					?>
                    <?php if ( $link ) : ?>
                    <a href="<?php echo esc_url( $link ); ?>" class="<?php echo esc_attr( $type_class ); ?>" aria-label="<?php echo esc_attr( $muni['name'] ); ?>" data-ov-name="<?php echo esc_attr( $muni['name'] ); ?>" data-ov-url="<?php echo esc_url( $link ); ?>" data-ov-slug="<?php echo esc_attr( $slug ); ?>" tabindex="0"
                    >
                    <?php else : ?>
                    <g class="ov-inactive <?php echo esc_attr( $type_class ); ?>" data-ov-slug="<?php echo esc_attr( $slug ); ?>" aria-label="<?php echo esc_attr( $muni['name'] . ' – ' . __( 'Im Aufbau', 'neurg-kreisverband' ) ); ?>">
                    <?php endif; ?>
                        <?php if ( ! empty( $muni['path'] ) ) : ?>
                        <path d="<?php echo esc_attr( $muni['path'] ); ?>" fill-rule="evenodd"/>
                        <?php elseif ( ! empty( $muni['polygon'] ) ) : ?>
                        <polygon points="<?php echo esc_attr( $muni['polygon'] ); ?>"/>
                        <?php endif; ?>
                        <title><?php echo esc_html( $muni['name'] . ( $link ? '' : ' – ' . __( 'Im Aufbau', 'neurg-kreisverband' ) ) ); ?></title>
                    <?php if ( $link ) : ?>
                    </a>
                    <?php else : ?>
                    </g>
                    <?php endif; ?>
                <?php endforeach; ?>
            </g>

            <!-- Water bodies -->
            <g class="gk-map-water">
                <?php foreach ( (array) ( $data['water'] ?? array() ) as $id => $path ) : ?>
                <path d="<?php echo esc_attr( $path ); ?>" stroke-miterlimit="10"/>
                <?php endforeach; ?>
            </g>

            <!-- Labels: auto-centered via polylabel algorithm (decorative for AT; region names live on links above) -->
            <g class="gk-map-labels" aria-hidden="true">
                <?php
                foreach ( $data['municipalities'] as $slug => $muni ) :
                    $label = $labels[ $slug ] ?? null;
                    if ( ! $label ) {
						continue;
                    }
                    $line_count = count( $label['lines'] );
                    // Shift multi-line labels up by half the total height.
                    $dy_start = $line_count > 1 ? -0.6 : 0;
					?>
                <text class="kk-label--<?php echo esc_attr( $label['size'] ); ?>"
                        x="<?php echo esc_attr( $label['x'] ); ?>"
                        y="<?php echo esc_attr( $label['y'] ); ?>"
                        data-slug="<?php echo esc_attr( $slug ); ?>"
                        style="--kk-r: <?php echo esc_attr( $label['radius'] ); ?>">
                    <?php if ( 1 === $line_count ) : ?>
                    <tspan><?php echo esc_html( $label['lines'][0] ); ?></tspan>
                    <?php else : ?>
                    <tspan x="<?php echo esc_attr( $label['x'] ); ?>" dy="<?php echo esc_attr( $dy_start ); ?>em"><?php echo esc_html( $label['lines'][0] ); ?></tspan>
                    <tspan x="<?php echo esc_attr( $label['x'] ); ?>" dy="1.2em"><?php echo esc_html( $label['lines'][1] ); ?></tspan>
                    <?php endif; ?>
                </text>
                <?php endforeach; ?>
            </g>

        </svg>
        <div class="gk-map-footer">
            <ul class="gk-map-legend" aria-label="<?php esc_attr_e( 'Kartenlegende', 'neurg-kreisverband' ); ?>">
                <li><span class="gk-map-swatch gk-map-swatch--ov" aria-hidden="true"></span> <?php echo esc_html( $child_plural ); ?></li>
                <li><span class="gk-map-swatch gk-map-swatch--link" aria-hidden="true"></span> <?php esc_html_e( 'Eigene Website', 'neurg-kreisverband' ); ?></li>
                <li><span class="gk-map-swatch gk-map-swatch--keine" aria-hidden="true"></span> <?php esc_html_e( 'Im Aufbau', 'neurg-kreisverband' ); ?></li>
            </ul>
            <p class="gk-map-attribution"><a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap-Mitwirkende</a></p>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Render the responsive Kreiskarte component.
 *
 * Desktop: SVG map.
 * Mobile:  Searchable list by default, with a toggle to show the map.
 *          Tapping a region on the mobile map opens a bottom sheet
 *          instead of navigating directly (compensates for imprecise taps).
 *
 * @param array $args Args.
 */
function gk_render_kreiskarte_responsive( $args = array() ) {
    $defaults = array(
        'class'     => 'kreiskarte-responsive',
        'max_width' => '700px',
        'term_id'   => 0,
        'zuordnung' => '',
    );
    $args     = wp_parse_args( $args, $defaults );

    $node_id = (int) $args['term_id'];
    if ( ! $node_id && ! empty( $args['zuordnung'] ) ) {
        $found_term = get_term_by( 'slug', sanitize_title( $args['zuordnung'] ), 'gk_zuordnung' );
        $node_id    = $found_term instanceof WP_Term ? (int) $found_term->term_id : 0;
    }

    $data         = ( $node_id && function_exists( 'gk_get_node_map_data' ) ) ? gk_get_node_map_data( $node_id ) : gk_get_kreiskarte_data();
    $ov_data      = gk_get_ov_terms_by_slug();
    $has_map      = $data && ! empty( $data['municipalities'] );
    $child_sing   = function_exists( 'gk_get_child_level_label' ) ? gk_get_child_level_label( $node_id, 'singular' ) : gk_association_label( 'secondary' );
    $child_plural = function_exists( 'gk_get_child_level_label' ) ? gk_get_child_level_label( $node_id, 'plural' ) : gk_association_label( 'secondary', 'plural' );

    // Build list data (for both desktop/mobile searchable list and bottom sheet).
    $ov_items   = array();
    $seen_slugs = array();
    if ( $has_map ) {
        foreach ( $data['municipalities'] as $slug => $muni ) {
            $type = $muni['type'] ?? 'ov';
            $link = gk_get_municipality_url( $slug, $muni, $ov_data );
            $type = gk_municipality_link_type( $link, $type );

            $ov_items[]          = array(
                'slug'        => $slug,
                'name'        => $muni['name'] ?? $slug,
                'type'        => $type,
                'link'        => $link,
                'parent_name' => '',
                'descendant'  => false,
            );
            $seen_slugs[ $slug ] = true;
            if ( ! empty( $muni['ovSlug'] ) ) {
                $seen_slugs[ $muni['ovSlug'] ] = true;
            }
        }
        usort(
            $ov_items,
            function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
        );
    } elseif ( $node_id && function_exists( 'gk_get_node_children' ) ) {
        foreach ( gk_get_node_children( $node_id ) as $child ) {
            $ov                         = $ov_data[ $child->slug ] ?? null;
            $url                        = $ov ? $ov->homepage_url : gk_get_ov_url( $child->term_id );
            $ov_type                    = $ov ? $ov->type : gk_get_ov_type( $child->term_id );
            $ov_items[]                 = array(
                'slug'        => $child->slug,
                'name'        => $child->name,
                'type'        => gk_municipality_link_type( $url, $ov_type ),
                'link'        => $url,
                'parent_name' => '',
                'descendant'  => false,
            );
            $seen_slugs[ $child->slug ] = true;
        }
    } elseif ( ! empty( $ov_data ) ) {
        // No map data — build from direct root children.
        uasort(
            $ov_data,
            function ( $a, $b ) {
				return strcasecmp( $a->name, $b->name );
			}
        );
        foreach ( $ov_data as $slug => $ov ) {
            $ov_items[]          = array(
                'slug'        => $slug,
                'name'        => $ov->name,
                'type'        => gk_municipality_link_type( $ov->homepage_url, $ov->type ),
                'link'        => $ov->homepage_url,
                'parent_name' => '',
                'descendant'  => false,
            );
            $seen_slugs[ $slug ] = true;
        }
    }

    // Append deeper nested descendants (Depth > parent_depth + 1) so cross-level search finds any sub-chapter instantly.
    if ( function_exists( 'gk_get_node_descendants' ) ) {
        $base_depth = ( $node_id && ! gk_is_root_term( $node_id ) ) ? gk_get_node_depth( $node_id ) : 0;
        foreach ( gk_get_node_descendants( $node_id ) as $desc ) {
            if ( isset( $seen_slugs[ $desc->slug ] ) || gk_get_node_depth( $desc->term_id ) <= $base_depth + 1 ) {
                continue;
            }
            $ov                        = $ov_data[ $desc->slug ] ?? null;
            $url                       = $ov ? $ov->homepage_url : gk_get_ov_url( $desc->term_id );
            $ov_type                   = $ov ? $ov->type : gk_get_ov_type( $desc->term_id );
            $p_term                    = gk_get_node_parent( $desc->term_id );
            $ov_items[]                = array(
                'slug'        => $desc->slug,
                'name'        => $desc->name,
                'type'        => gk_municipality_link_type( $url, $ov_type ),
                'link'        => $url,
                'parent_name' => $p_term ? $p_term->name : '',
                'descendant'  => true,
            );
            $seen_slugs[ $desc->slug ] = true;
        }
    }

    ob_start();
    ?>
    <div class="<?php echo esc_attr( $args['class'] ); ?>" data-has-map="<?php echo $has_map ? '1' : '0'; ?>">

        <!-- Search + toggle bar (always visible on desktop AND mobile) -->
        <div class="gk-ov-toolbar">
            <div class="gk-ov-search-wrap">
                <input type="search"
                        class="gk-ov-search"
                        placeholder="<?php echo esc_attr( $child_sing . ' suchen…' ); ?>"
                        aria-label="<?php echo esc_attr( $child_sing . ' suchen' ); ?>" />
                <span class="gk-ov-search-icon" aria-hidden="true">
                    <?php echo gk_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
                </span>
            </div>
            <?php if ( $has_map ) : ?>
            <button type="button" class="gk-ov-toggle gk-btn gk-btn--primary" aria-pressed="false"
                    data-label-map="<?php esc_attr_e( 'Karte anzeigen', 'neurg-kreisverband' ); ?>" data-label-list="<?php esc_attr_e( 'Liste anzeigen', 'neurg-kreisverband' ); ?>">
                <span class="gk-ov-toggle__icon-map" aria-hidden="true">
                    <?php echo gk_icon( 'map' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
                </span>
                <span class="gk-ov-toggle__icon-list" aria-hidden="true">
                    <?php echo gk_icon( 'list' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
                </span>
                <span class="gk-ov-toggle__label"><?php esc_html_e( 'Karte anzeigen', 'neurg-kreisverband' ); ?></span>
            </button>
            <?php endif; ?>
        </div>

        <!-- LIST VIEW (default on mobile; toggled or search-triggered on desktop) -->
        <div class="gk-ov-list-view" role="navigation" aria-label="<?php echo esc_attr( $child_plural ); ?>">
            <?php
            foreach ( $ov_items as $item ) :
                $type_label = '';
                if ( 'ortsgruppe' === $item['type'] ) {
					$type_label = 'Ortsgruppe';
                }
                if ( 'werbung' === $item['type'] ) {
					$type_label = 'Im Aufbau';
                }
                if ( 'link' === $item['type'] ) {
					$type_label = 'Extern';
                }
                if ( ! $item['link'] ) {
                    $type_label = __( 'Im Aufbau', 'neurg-kreisverband' );
                }
                $is_desc      = ! empty( $item['descendant'] );
                $search_index = trim( $item['name'] . ' ' . $item['parent_name'] );
				?>
				<?php if ( $item['link'] ) : ?>
            <a href="<?php echo esc_url( $item['link'] ); ?>" class="gk-ov-chip<?php echo $is_desc ? ' gk-ov-chip--descendant' : ''; ?>"
                data-ov-slug="<?php echo esc_attr( $item['slug'] ); ?>"
                data-ov-name="<?php echo esc_attr( $search_index ); ?>"<?php echo $is_desc ? ' data-descendant="1" hidden' : ''; ?>>
            <?php else : ?>
            <div class="gk-ov-chip gk-ov-chip--inactive<?php echo $is_desc ? ' gk-ov-chip--descendant' : ''; ?>"
                data-ov-slug="<?php echo esc_attr( $item['slug'] ); ?>"
                data-ov-name="<?php echo esc_attr( $search_index ); ?>"<?php echo $is_desc ? ' data-descendant="1" hidden' : ''; ?>>
            <?php endif; ?>
                <span class="gk-ov-chip__arrow" aria-hidden="true">
                    <?php echo gk_icon( 'arrow-right', array( 'size' => '14px' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
                </span>
                <span class="gk-ov-chip__name">
                    <?php echo esc_html( $item['name'] ); ?>
                    <?php if ( ! empty( $item['parent_name'] ) ) : ?>
                        <small class="gk-ov-chip__parent"><?php echo esc_html( $item['parent_name'] ); ?></small>
                    <?php endif; ?>
                </span>
                <?php if ( $type_label ) : ?>
                    <span class="gk-ov-chip__badge"><?php echo esc_html( $type_label ); ?></span>
                <?php endif; ?>
				<?php
                if ( $item['link'] ) :
					?>
                    </a>
                    <?php
else :
	?>
                    </div><?php endif; ?>
            <?php endforeach; ?>
            <p class="gk-ov-no-results" hidden>Keine passende Untergliederung gefunden.</p>
        </div>

        <?php if ( $has_map ) : ?>
        <!-- MAP VIEW (default on desktop, toggled on mobile) -->
        <div class="gk-ov-map-view">
            <?php
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- gk_render_kreiskarte() escapes dynamic SVG attributes and labels; HTML post filters would remove the required SVG markup.
            echo gk_render_kreiskarte(
                array(
					'max_width' => $args['max_width'],
					'class'     => 'kreiskarte gk-ov-map-svg',
					'term_id'   => $node_id,
                )
            );
            ?>
        </div>

        <!-- BOTTOM SHEET (mobile only, for imprecise map taps) -->
			<?php $sheet_title_id = wp_unique_id( 'gk-ov-sheet-title-' ); ?>
        <div class="gk-ov-sheet" hidden role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $sheet_title_id ); ?>">
            <div class="gk-ov-sheet__backdrop"></div>
            <div class="gk-ov-sheet__panel">
                <div class="gk-ov-sheet__handle" aria-hidden="true"><span></span></div>
                <h3 id="<?php echo esc_attr( $sheet_title_id ); ?>" class="gk-ov-sheet__title"></h3>
                <a class="gk-ov-sheet__cta gk-btn gk-btn--primary">Zur Seite &rarr;</a>
                <button type="button" class="gk-ov-sheet__close">Abbrechen</button>
            </div>
        </div>
        <?php endif; ?>

    </div>
    <?php
    return ob_get_clean();
}


/**
 * Shortcode: [kreiskarte]
 *
 * @param array $atts Atts.
 */
function gk_shortcode_kreiskarte( $atts ) {
    $atts = shortcode_atts(
        array(
			'class'     => 'kreiskarte',
			'max_width' => '700px',
			'zuordnung' => '',
			'term_id'   => 0,
        ),
        $atts,
        'kreiskarte'
    );

    return gk_render_kreiskarte( $atts );
}
add_shortcode( 'kreiskarte', 'gk_shortcode_kreiskarte' );
