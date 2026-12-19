<?php
/**
 * Ortsverband (OV) System
 *
 * OVs are managed as gk_zuordnung taxonomy terms.
 * Each term can have term meta for type, homepage, and contact data.
 * The Kreisverband is the default term; all other terms are OVs.
 *
 * Term meta keys:
 *   _gk_ov_type         — 'ov', 'ortsgruppe', 'werbung'
 *   _gk_homepage_id     — page ID for the OV's homepage
 *   _gk_contact_www     — website URL
 *   _gk_contact_email   — email
 *   _gk_contact_facebook
 *   _gk_contact_twitter  — X (formerly Twitter)
 *   _gk_contact_tiktok
 *   _gk_contact_threads
 *   _gk_contact_mastodon
 *   _gk_contact_insta
 *   _gk_contact_telefon
 *   _gk_contact_anschrift
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


// ── OV Term Helpers ─────────────────────────────────────────────────────────

/**
 * Get all OV zuordnung terms (everything except Kreisverband).
 *
 * @param array $args Additional get_terms args.
 * @return WP_Term[]
 */
function gk_get_ov_terms( $args = array() ) {
    $kv_term = get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );

    $defaults = array(
        'taxonomy'   => 'gk_zuordnung',
        'hide_empty' => false,
        'exclude'    => $kv_term ? array( $kv_term->term_id ) : array(),
        'orderby'    => 'name',
    );

    $terms = get_terms( wp_parse_args( $args, $defaults ) );
    return is_wp_error( $terms ) ? array() : ( ! empty( $args['include_event_only'] ) ? $terms : gk_terms_for_content( $terms ) );
}

/**
 * Get OV term by slug.
 *
 * @param string $slug Value used by this helper.
 * @return WP_Term|false
 */
function gk_get_ov_term( $slug ) {
    $term = get_term_by( 'slug', $slug, 'gk_zuordnung' );
    if ( ! $term || 'kreisverband' === $term->slug ) {
        return false;
    }
    return $term;
}

/**
 * Get the zuordnung slug for a given post.
 *
 * @param int|null $post_id Value used by this helper.
 * @return string The zuordnung slug, or empty string.
 */
function gk_get_post_zuordnung_slug( $post_id = null ) {
    if ( ! $post_id ) {
        $post_id = get_the_ID();
    }
    $terms = wp_get_post_terms( $post_id, 'gk_zuordnung', array( 'fields' => 'slugs' ) );
    if ( is_wp_error( $terms ) ) {
        return '';
    }
    if ( empty( $terms ) ) {
        $page = get_post( $post_id );
        if ( $page && 'page' === $page->post_type && 'page-OV.php' === get_page_template_slug( $post_id ) ) {
            $term = gk_get_ov_term( $page->post_name );
            if ( $term && gk_get_ov_public_homepage_id( $term->term_id ) === (int) $post_id ) {
                return $term->slug;
            }
        }
        return '';
    }
    return $terms[0];
}

/**
 * Check if a post belongs to an Ortsverband (not Kreisverband).
 *
 * @param int|null $post_id Value used by this helper.
 * @return bool
 */
function gk_post_is_ov( $post_id = null ) {
    $slug = gk_get_post_zuordnung_slug( $post_id );
    return '' !== $slug && 'kreisverband' !== $slug;
}

/**
 * Get all contact data for an OV term.
 *
 * @param int $term_id Value used by this helper.
 * @return array Associative array of contact fields.
 */
function gk_get_ov_contact( $term_id ) {
    $fields  = array( 'www', 'email', 'facebook', 'twitter', 'tiktok', 'threads', 'mastodon', 'bluesky', 'youtube', 'insta', 'telefon', 'anschrift' );
    $contact = array();
    foreach ( $fields as $field ) {
        $contact[ $field ] = get_term_meta( $term_id, '_gk_contact_' . $field, true );
    }
    $contact['email'] = gk_validate_public_email( $contact['email'] );
    $contact['www']   = gk_public_website_url( $contact['www'] );
    return $contact;
}

/**
 * Resolve contact data with ancestor-chain inheritance (Self -> Parent -> ... -> Root).
 *
 * Empty email, phone, or address fields inherit from the nearest ancestor that defines them.
 *
 * @param int $term_id Chapter term ID.
 * @return array
 */
function gk_get_ov_contact_inherited( $term_id ) {
    $contact = gk_get_ov_contact( $term_id );
    $need    = array( 'email', 'telefon', 'anschrift' );
    if ( function_exists( 'gk_get_node_ancestors' ) ) {
        foreach ( gk_get_node_ancestors( $term_id, false ) as $ancestor ) {
            if ( gk_is_root_term( $ancestor ) ) {
                break;
            }
            $anc_contact = gk_get_ov_contact( $ancestor->term_id );
            foreach ( $need as $key ) {
                if ( '' === (string) $contact[ $key ] && '' !== (string) $anc_contact[ $key ] ) {
                    $contact[ $key ] = $anc_contact[ $key ];
                }
            }
        }
    }
    $kv = function_exists( 'gk_get_kv_info' ) ? gk_get_kv_info() : array();
    if ( '' === (string) $contact['email'] && ! empty( $kv['email'] ) ) {
        $contact['email'] = gk_validate_public_email( $kv['email'] );
    }
    if ( '' === (string) $contact['telefon'] && ! empty( $kv['phone'] ) ) {
        $contact['telefon'] = (string) $kv['phone'];
    }
    if ( '' === (string) $contact['anschrift'] && ! empty( $kv['address'] ) ) {
        $contact['anschrift'] = (string) $kv['address'];
    }
    return $contact;
}

/**
 * Get the homepage page ID for an OV term.
 *
 * @param int $term_id Value used by this helper.
 * @return int Page ID or 0.
 */
function gk_get_ov_homepage_id( $term_id ) {
    return (int) get_term_meta( $term_id, '_gk_homepage_id', true );
}

/**
 * Get the impressum or datenschutz page ID for a zuordnung slug.
 *
 * Walks the N-layer ancestor chain (Self -> Parent -> ... -> Root) before falling back to root KV settings.
 *
 * @param string $zuordnung_slug The zuordnung slug.
 * @param string $type           'impressum' or 'datenschutz'.
 * @return int Page ID or 0.
 */
function gk_get_zuordnung_legal_page( $zuordnung_slug, $type ) {
    if ( ! in_array( $type, array( 'impressum', 'datenschutz' ), true ) ) {
        return 0;
    }
    $term = get_term_by( 'slug', $zuordnung_slug, 'gk_zuordnung' );
    if ( $term && ! is_wp_error( $term ) ) {
        $chain = function_exists( 'gk_get_node_ancestors' )
            ? gk_get_node_ancestors( $term->term_id, true )
            : array( $term );
        foreach ( $chain as $node ) {
            if ( 'kreisverband' === $node->slug ) {
                continue;
            }
            $page_id = gk_public_page_id( get_term_meta( $node->term_id, '_gk_' . $type . '_page', true ) );
            if ( $page_id ) {
                return $page_id;
            }
        }
    }
    return gk_public_page_id( gk_get_kv_info( $type . '_page' ) );
}

/**
 * Resolve the active child-chapter slug for the current request, or empty string on root/non-singular pages.
 *
 * @return string
 */
function gk_current_request_ov_slug() {
    $archive = function_exists( 'gk_ov_subpage_context' ) ? gk_ov_subpage_context() : null;
    if ( ! $archive && function_exists( 'gk_ov_news_context' ) ) {
        $archive = gk_ov_news_context();
    }
    if ( $archive && ! empty( $archive['term']->slug ) ) {
        $slug = sanitize_title( (string) $archive['term']->slug );
        return 'kreisverband' !== $slug ? $slug : '';
    }
    $context = get_query_var( 'gk_ov_context' );
    if ( is_string( $context ) && '' !== $context ) {
        $slug = sanitize_title( $context );
        return 'kreisverband' !== $slug ? $slug : '';
    }
    if ( is_singular() ) {
        $slug = gk_public_post_zuordnung_slug( get_queried_object_id() );
        return ( '' !== $slug && 'kreisverband' !== $slug ) ? $slug : '';
    }
    return '';
}

/**
 * Resolve the legal context from the queried page or explicit OV route.
 */
function gk_legal_context_slug() {
    $archive = function_exists( 'gk_ov_subpage_context' ) ? gk_ov_subpage_context() : null;
    if ( ! $archive && function_exists( 'gk_ov_news_context' ) ) {
        $archive = gk_ov_news_context();
    }
    if ( $archive && ! empty( $archive['term']->slug ) ) {
        return sanitize_title( (string) $archive['term']->slug );
    }
    $slug = get_query_var( 'gk_ov_context' );
    if ( ! $slug && is_singular() ) {
        $slug = gk_public_post_zuordnung_slug( get_queried_object_id() );
        if ( ! $slug ) {
            foreach ( get_post_ancestors( get_queried_object_id() ) as $ancestor ) {
                $slug = gk_get_post_zuordnung_slug( $ancestor );
                if ( $slug ) {
                    break;
                }
            }
        }
    }
    return is_string( $slug ) && $slug ? sanitize_title( $slug ) : 'kreisverband';
}

/**
 * Only published, unprotected pages can be public navigation targets.
 *
 * @param mixed $value Value.
 */
function gk_public_page_id( $value ) {
    $id   = is_scalar( $value ) ? absint( $value ) : 0;
    $page = $id ? get_post( $id ) : null;
    return $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password ? (int) $page->ID : 0;
}

/**
 * Validate a public contact address without repairing malformed input.
 *
 * @param mixed $value Value.
 */
function gk_validate_public_email( $value ) {
    $email = is_string( $value ) ? trim( $value ) : '';
    return is_email( $email ) ? $email : '';
}

/**
 * External OV links permit only absolute HTTP(S) website URLs.
 *
 * @param mixed $value Value.
 */
function gk_public_website_url( $value ) {
    if ( ! is_string( $value ) ) {
        return '';
    }
    $value = trim( $value );
    if ( ! preg_match( '~^https?://~i', $value ) || preg_match( '/\s/', $value ) ) {
        return '';
    }
    $parts = wp_parse_url( $value );
    if ( ! $parts || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || str_ends_with( $value, '#' ) ) {
        return '';
    }
    $host = strtolower( rtrim( $parts['host'], '.' ) );
    if ( preg_match( '/^(www\.)?example\.(com|org|net)$/', $host ) || ! str_contains( $host, '.' ) ) {
        return '';
    }
    return esc_url_raw( $value, array( 'http', 'https' ) );
}

/**
 * Validate public contact metadata on all WordPress write paths.
 */
function gk_register_public_contact_meta() {
    register_term_meta(
        'gk_zuordnung',
        '_gk_contact_email',
        array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'gk_validate_public_email',
        )
    );
    register_term_meta(
        'gk_zuordnung',
        '_gk_contact_www',
        array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'gk_public_website_url',
        )
    );
}
add_action( 'init', 'gk_register_public_contact_meta' );

/**
 * Resolve the public homepage, preserving stored legacy homepage IDs.
 *
 * @param int $term_id Term id.
 */
function gk_get_ov_url( $term_id ) {
    $term = get_term( $term_id, 'gk_zuordnung' );
    if ( ! $term || is_wp_error( $term ) || 'kreisverband' === $term->slug ) {
        return '';
    }
    $map          = gk_get_kreiskarte_data();
    $municipality = $map['municipalities'][ $term->slug ] ?? array();
    if ( 'link' === ( $municipality['type'] ?? '' ) ) {
        $external = gk_public_website_url( $municipality['link'] ?? '' );
        if ( $external ) {
            return $external;
        }
    }
    $page_id = gk_get_ov_public_homepage_id( $term_id );
    if ( $page_id ) {
        return get_permalink( $page_id );
    }
    return 'werbung' === gk_get_ov_type( $term_id ) ? '' : gk_public_website_url( get_term_meta( $term_id, '_gk_contact_www', true ) );
}

/**
 * Public navigation follows the map action where this OV is on the map.
 *
 * @param int $term_id OV term ID.
 * @return string Navigation URL.
 */
function gk_get_ov_navigation_url( $term_id ) {
    $term = get_term( $term_id, 'gk_zuordnung' );
    if ( ! $term || is_wp_error( $term ) || 'kreisverband' === $term->slug ) {
        return '';
    }
    $map = gk_get_kreiskarte_data();
    if ( isset( $map['municipalities'][ $term->slug ] ) ) {
        return gk_get_municipality_url(
            $term->slug,
            $map['municipalities'][ $term->slug ],
            array( $term->slug => (object) array( 'homepage_url' => gk_get_ov_url( $term_id ) ) )
        );
    }
    $url = gk_get_ov_url( $term_id );
    return $url ? $url : gk_ov_info_url( $term->slug );
}

/**
 * Link to a server-rendered information page; also works without JavaScript.
 *
 * @param string $slug OV or municipality slug.
 * @return string URL.
 */
function gk_ov_info_url( $slug ) {
    return add_query_arg( 'gk_ov_info', sanitize_title( $slug ), home_url( '/' ) );
}

/**
 * Resolve the enclosing OV before nested person queries change global state.
 *
 * @return string OV slug or empty for a general overview.
 */
function gk_embedded_ov_context() {
    $slug = get_query_var( 'gk_ov_context' );
    if ( ! $slug ) {
        $slug = gk_get_post_zuordnung_slug( get_the_ID() );
    }
    if ( ! $slug && is_singular() ) {
        $slug = gk_get_post_zuordnung_slug( get_queried_object_id() );
    }
    return $slug && 'kreisverband' !== $slug ? $slug : '';
}

/**
 * Register the fallback page without requiring a permalink flush.
 *
 * @param string[] $vars Public query variables.
 * @return string[] Query variables.
 */
function gk_register_ov_info_query_var( $vars ) {
    $vars[] = 'gk_ov_info';
    return $vars;
}
add_filter( 'query_vars', 'gk_register_ov_info_query_var' );

/** Return validated fallback context, never arbitrary user-provided names. */
function gk_ov_info_context() {
    $slug = get_query_var( 'gk_ov_info' );
    if ( ! is_string( $slug ) || ! $slug ) {
        return null;
    }
    $term         = gk_get_ov_term( $slug );
    $map          = gk_get_kreiskarte_data();
    $municipality = $map['municipalities'][ $slug ] ?? null;
    return $term || $municipality ? array(
		'name' => $term ? $term->name : $municipality['name'],
		'term' => $term,
	) : null;
}

/**
 * Serve the information page for configured municipalities only.
 *
 * @param string $template Current template.
 * @return string Template path.
 */
function gk_ov_info_template( $template ) {
    return gk_ov_info_context() ? GK_DIR . '/page-ov-info.php' : $template;
}
add_filter( 'template_include', 'gk_ov_info_template', 99 );

/**
 * Name the information page in the browser tab.
 *
 * @param string $title Existing document title.
 * @return string Public document title.
 */
function gk_ov_info_document_title( $title ) {
    $context = gk_ov_info_context();
    return $context ? $context['name'] . ' – ' . __( 'Kontakt', 'neurg-kreisverband' ) . ' – ' . get_bloginfo( 'name' ) : $title;
}
add_filter( 'pre_get_document_title', 'gk_ov_info_document_title', 20 );

/**
 * Resolve an explicit homepage or a published legacy page at the OV slug.
 *
 * Stored settings remain untouched; legacy pages must belong to this OV, or
 * use its homepage template with no conflicting assignment.
 *
 * @param int $term_id OV term ID.
 * @return int Public page ID, or zero.
 */
function gk_get_ov_public_homepage_id( $term_id ) {
    $page_id = gk_public_page_id( gk_get_ov_homepage_id( $term_id ) );
    if ( $page_id ) {
        return $page_id;
    }
    $term = get_term( $term_id, 'gk_zuordnung' );
    if ( ! $term || is_wp_error( $term ) || 'kreisverband' === $term->slug ) {
        return 0;
    }
    $page = get_page_by_path( $term->slug, OBJECT, 'page' );
    if ( ! $page || ! gk_public_page_id( $page->ID ) ) {
        return 0;
    }
    $assigned = wp_get_object_terms( $page->ID, 'gk_zuordnung', array( 'fields' => 'ids' ) );
    if ( is_wp_error( $assigned ) ) {
        return 0;
    }
    if ( array( (int) $term_id ) === array_map( 'intval', $assigned ) ||
        ( empty( $assigned ) && 'page-OV.php' === get_page_template_slug( $page->ID ) ) ) {
        return (int) $page->ID;
    }
    return 0;
}

/**
 * Get OV type for a term.
 *
 * @param int $term_id Value used by this helper.
 * @return string 'ov', 'ortsgruppe', or 'werbung'.
 */
function gk_get_ov_type( $term_id ) {
    $type = get_term_meta( $term_id, '_gk_ov_type', true );
    return ! $type || 'full' === $type ? 'ov' : $type;
}

/**
 * Get the header text for an OV term.
 *
 * @param int $term_id Value used by this helper.
 * @return string Header text, or term name as fallback.
 */
function gk_get_ov_header( $term_id ) {
    $header = get_term_meta( $term_id, '_gk_ov_header', true );
    if ( $header ) {
        return $header;
    }
    $term = get_term( $term_id, 'gk_zuordnung' );
    return $term ? $term->name : '';
}

/**
 * Get all OV homepage settings as an array.
 *
 * @param int $term_id Value used by this helper.
 * @return array
 */
function gk_get_ov_homepage_options( $term_id ) {
    $options = get_term_meta( $term_id, '_gk_ov_homepage', true );
    return is_array( $options ) ? $options : array();
}

/**
 * Get a single OV homepage setting.
 *
 * @param int    $term_id Value used by this helper.
 * @param string $key Value used by this helper.
 * @param mixed  $default Value used by this helper.
 * @return mixed
 */
function gk_get_ov_homepage_option( $term_id, $key, $default = '' ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- Keep the public parameter name compatible with existing named arguments.
    $options = gk_get_ov_homepage_options( $term_id );
    $value   = $options[ $key ] ?? '';
    return '' !== $value ? $value : $default;
}


// ── Context Social Bar ──────────────────────────────────────────────────────

/**
 * Render a social media bar for the current KV or OV context.
 *
 * Desktop: floating vertical strip on the right edge.
 * Mobile:  compact horizontal row at the top of the page.
 */
function gk_context_social_bar() {
    $slug = gk_legal_context_slug();
    if ( empty( $slug ) ) {
        $slug = 'kreisverband';
    }

    $term = get_term_by( 'slug', $slug, 'gk_zuordnung' );
    if ( ! $term ) {
        return;
    }

    $contact   = gk_get_ov_contact( $term->term_id );
    $links     = gk_build_social_links( $contact );
    $platforms = gk_social_platforms();

    if ( empty( $links ) ) {
        return;
    }
    ?>
    <nav class="gk-social-bar" aria-label="Soziale Netzwerke">
        <ul>
        <?php
        foreach ( $links as $platform => $url ) :
            $def = $platforms[ $platform ] ?? null;
            if ( ! $def ) {
				continue;
            }
			?>
            <li><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( $def['label'] ); ?>"><?php echo gk_icon( $def['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG from gk_icon(). ?><span class="screen-reader-text"><?php echo esc_html( $def['label'] ); ?></span></a></li>
        <?php endforeach; ?>
        </ul>
    </nav>
    <?php
}


// ── Abteilung × Zuordnung Scoping ──────────────────────────────────────────

/**
 * Register gk_ov_context query var for OV-scoped abteilung archives.
 *
 * @param array $vars Vars.
 */
function gk_register_ov_context_query_var( $vars ) {
    $vars[] = 'gk_ov_context';
    $vars[] = 'gk_ov_team';
    return $vars;
}
add_filter( 'query_vars', 'gk_register_ov_context_query_var' );

/**
 * Add legacy rewrite rules only for chapter slugs that do not yet have a homepage path rule.
 *
 * Actual multi-segment homepage paths (including nested N-layer URLs) are registered
 * collision-free in inc/ov-subpages.php so ordinary pages like /ueber-uns/team/ are never shadowed.
 */
function gk_abteilung_ov_rewrite_rules() {
    $ov_terms = gk_get_ov_terms();
    foreach ( $ov_terms as $term ) {
        $slug_re = preg_quote( $term->slug, '#' );
        add_rewrite_rule(
            '^' . $slug_re . '/abteilung/([^/]+)/page/([0-9]+)/?$',
            'index.php?abteilung=$matches[1]&gk_ov_context=' . rawurlencode( $term->slug ) . '&paged=$matches[2]',
            'top'
        );
        add_rewrite_rule(
            '^' . $slug_re . '/abteilung/([^/]+)/?$',
            'index.php?abteilung=$matches[1]&gk_ov_context=' . rawurlencode( $term->slug ),
            'top'
        );
        add_rewrite_rule(
            '^' . $slug_re . '/team/?$',
            'index.php?gk_ov_team=1&gk_ov_context=' . rawurlencode( $term->slug ),
            'top'
        );
    }
}
add_action( 'init', 'gk_abteilung_ov_rewrite_rules', 21 );

/**
 * Scope abteilung taxonomy archives by zuordnung.
 *
 * - /abteilung/{slug}              → persons with gk_zuordnung=kreisverband
 * - /{ov-slug}/abteilung/{slug}    → persons with gk_zuordnung={ov-slug}
 *
 * @param WP_Query $query Query.
 */
function gk_abteilung_scope_by_zuordnung( $query ) {
    if ( is_admin() || ! $query->is_main_query() || ! $query->is_tax( 'abteilung' ) ) {
        return;
    }

    $ov_context     = get_query_var( 'gk_ov_context' );
    $zuordnung_slug = $ov_context ? sanitize_title( $ov_context ) : 'kreisverband';

    // Validate that the zuordnung term exists.
    $term = get_term_by( 'slug', $zuordnung_slug, 'gk_zuordnung' );
    if ( ! $term && $ov_context ) {
        $query->set_404();
        return;
    }

    $tax_query   = (array) $query->get( 'tax_query' );
    $tax_query[] = array(
        'taxonomy' => 'gk_zuordnung',
        'field'    => 'slug',
        'terms'    => $zuordnung_slug,
    );
    $query->set( 'tax_query', $tax_query );
    $query->set( 'posts_per_page', -1 );
    $query->set( 'orderby', 'menu_order title' );
    $query->set( 'order', 'ASC' );
}
add_action( 'pre_get_posts', 'gk_abteilung_scope_by_zuordnung' );

/**
 * Get the URL for an abteilung archive scoped to a zuordnung.
 *
 * @param WP_Term|string $abteilung      Abteilung term or slug.
 * @param string         $zuordnung_slug Zuordnung slug (default: 'kreisverband').
 * @return string URL.
 */
function gk_abteilung_url( $abteilung, $zuordnung_slug = 'kreisverband' ) {
    if ( is_string( $abteilung ) ) {
        $abteilung = get_term_by( 'slug', $abteilung, 'abteilung' );
    }
    if ( ! $abteilung ) {
        return '';
    }

    if ( ! $zuordnung_slug || 'kreisverband' === $zuordnung_slug ) {
        return get_term_link( $abteilung );
    }

    $term = gk_get_ov_term( $zuordnung_slug );
    $home = $term ? gk_get_ov_public_homepage_id( $term->term_id ) : 0;
    $base = $home ? get_page_uri( $home ) : $zuordnung_slug;
    return home_url( user_trailingslashit( $base . '/abteilung/' . $abteilung->slug ) );
}


// ── OV Navigation ────────────────────────────────────────────────────────────

/**
 * Render OV page navigation for an OV identified by zuordnung slug.
 *
 * @param string $ov_slug The OV zuordnung term slug.
 */
function gk_ov_navi( $ov_slug ) {
    if ( empty( $ov_slug ) || 'kreisverband' === $ov_slug ) {
        return;
    }

    // Get all page IDs with this zuordnung.
    $pages = get_posts(
        array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required taxonomy/date constraints preserve the configured content scope; WordPress caches these queries.
			'tax_query'      => array(
				array(
					'taxonomy' => 'gk_zuordnung',
					'field'    => 'slug',
					'terms'    => $ov_slug,
				),
			),
        )
    );

    if ( ! empty( $pages ) ) {
        update_meta_cache( 'post', $pages );
    }
    // Pages hidden from the area navigation (and everything below them) stay reachable by URL.
    $pages = array_values(
        array_filter(
            $pages,
            static function ( $page_id ) {
                foreach ( array_merge( array( $page_id ), get_post_ancestors( $page_id ) ) as $id ) {
                    if ( get_post_meta( $id, '_gk_hide_in_ov_nav', true ) ) {
                        return false;
                    }
                }
                return true;
            }
        )
    );

    $term  = gk_get_ov_term( $ov_slug );
    $extra = $term && function_exists( 'gk_ov_subpage_menu_html' ) ? gk_ov_subpage_menu_html( $term ) : '';
    if ( empty( $pages ) && '' === $extra ) {
        return;
    }

    $first = $term && '' !== $extra && gk_ov_subpage_config( $term->term_id )['menu_first'];
    echo '<ul class="ovnavi">' . "\n";
    if ( $first ) {
        echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in gk_ov_subpage_menu_html().
        $extra = '';
    }
    if ( ! empty( $pages ) ) {
        wp_list_pages(
            array(
				'include'  => implode( ',', $pages ),
				'title_li' => '',
            )
        );
    }
    echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in gk_ov_subpage_menu_html().
    echo "</ul>\n";
}

/** Per-page switch: hide a page from the area navigation. */
function gk_register_ov_nav_meta() {
    register_post_meta(
        'page',
        '_gk_hide_in_ov_nav',
        array(
			'type'          => 'boolean',
			'single'        => true,
			'default'       => false,
			'show_in_rest'  => true,
			'auth_callback' => static fn( $allowed, $meta_key, $post_id ) => current_user_can( 'edit_post', $post_id ),
        )
    );
}
add_action( 'init', 'gk_register_ov_nav_meta' );

/** Meta box on pages that belong to an area. */
function gk_ov_nav_meta_box() {
    add_meta_box( 'gk_ov_nav', __( 'Bereichsnavigation', 'neurg-kreisverband' ), 'gk_ov_nav_meta_box_cb', 'page', 'side' );
}
add_action( 'add_meta_boxes', 'gk_ov_nav_meta_box' );

/**
 * Render the navigation switch.
 *
 * @param WP_Post $post Page.
 */
function gk_ov_nav_meta_box_cb( $post ) {
    wp_nonce_field( 'gk_ov_nav_' . $post->ID, 'gk_ov_nav_nonce' );
    echo '<label><input type="checkbox" name="gk_hide_in_ov_nav" value="1" ' . checked( (bool) get_post_meta( $post->ID, '_gk_hide_in_ov_nav', true ), true, false ) . '> ' . esc_html__( 'In der Bereichsnavigation (Seitenleiste) ausblenden', 'neurg-kreisverband' ) . '</label>';
    echo '<p class="description">' . esc_html__( 'Gilt auch für alle Unterseiten. Die Seite bleibt über ihre Adresse und Menülinks erreichbar.', 'neurg-kreisverband' ) . '</p>';
}

/**
 * Save the navigation switch.
 *
 * @param int $post_id Page ID.
 */
function gk_ov_nav_meta_save( $post_id ) {
    if ( ! isset( $_POST['gk_ov_nav_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gk_ov_nav_nonce'] ) ), 'gk_ov_nav_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }
    if ( empty( $_POST['gk_hide_in_ov_nav'] ) ) {
        delete_post_meta( $post_id, '_gk_hide_in_ov_nav' );
    } else {
        update_post_meta( $post_id, '_gk_hide_in_ov_nav', true );
    }
}
add_action( 'save_post_page', 'gk_ov_nav_meta_save' );

// Backwards compatibility.
/**
 * Ovnavi.
 *
 * @param int $author_id Author id.
 */
function OVnavi( $author_id ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- Retain public legacy API.
    // Legacy calls pass author_id — try to resolve to zuordnung slug.
    $ov_slug = '';
    $user    = get_user_by( 'id', $author_id );
    if ( $user ) {
        $ov_slug = $user->user_login;
    }
    gk_ov_navi( $ov_slug );
}


// ── OV Template Routing ──────────────────────────────────────────────────────

/**
 * Route event posts by OV to the OV event template.
 *
 * @param string $template Template.
 */
function gk_ov_event_template( $template ) {
    global $post;
    if ( ! is_singular( 'event' ) || ! $post ) {
		return $template;
    }

    if ( gk_post_is_ov( $post->ID ) ) {
        $ov_template = locate_template( 'single-event-OV.php' );
        if ( $ov_template ) {
            add_filter( 'body_class', 'gk_ov_body_class' );
            return $ov_template;
        }
    }
    return $template;
}
add_filter( 'template_include', 'gk_ov_event_template' );


/**
 * Route person posts by OV to the OV single template.
 *
 * Disabled: person posts now always use single-person.php (full-width profile).
 * OV context is shown via badges in the profile header instead of sidebar nav.
 */


/**
 * Route regular posts by OV to the OV single template.
 *
 * @param string $template Template.
 */
function gk_ov_single_template( $template ) {
    global $post;
    if ( ! is_singular( 'post' ) || ! $post ) {
		return $template;
    }

    if ( gk_post_is_ov( $post->ID ) ) {
        $ov_template = locate_template( 'single-OV.php' );
        if ( $ov_template ) {
            add_filter( 'body_class', 'gk_ov_body_class' );
            return $ov_template;
        }
    }
    return $template;
}
add_filter( 'single_template', 'gk_ov_single_template' );


/**
 * Route child pages of chapter homepages to the chapter subpage template.
 *
 * Supports arbitrary-depth nested chapter homepages: a child chapter's own
 * `page-OV.php` homepage keeps its homepage template, while regular subpages
 * walk nearest-first to resolve their owning chapter.
 *
 * @param string $template Template.
 */
function gk_ov_child_template( $template ) {
    global $post;
    if ( ! $post || ! is_page() || ! $post->post_parent ) {
		return $template;
    }

    // Do not override a nested child chapter's own homepage or explicit custom template.
    $own_template = get_page_template_slug( $post->ID );
    if ( 'page-OV.php' === $own_template || ( '' !== $own_template && 'page-OVsubpages.php' !== $own_template ) ) {
        return $template;
    }

    $ancestors = get_post_ancestors( $post->ID );
    if ( empty( $ancestors ) ) {
		return $template;
    }

    // Walk nearest-first so nested chapters at Depth 2..N resolve their immediate chapter.
    foreach ( $ancestors as $ancestor_id ) {
        if ( gk_post_is_ov( $ancestor_id ) ) {
            $ov_template = locate_template( 'page-OVsubpages.php' );
            if ( $ov_template ) {
                add_filter( 'body_class', 'gk_ov_body_class' );
                return $ov_template;
            }
            break;
        }
    }
    return $template;
}
add_filter( 'template_include', 'gk_ov_child_template' );


/**
 * Route {ov-slug}/team/ to the OV team template.
 *
 * @param string $template Template.
 */
function gk_ov_team_template( $template ) {
    if ( ! get_query_var( 'gk_ov_team' ) ) {
        return $template;
    }

    $ov_slug = sanitize_title( get_query_var( 'gk_ov_context' ) );
    $ov_term = $ov_slug ? gk_get_ov_term( $ov_slug ) : false;
    if ( ! $ov_term ) {
        global $wp_query;
        $wp_query->set_404();
        status_header( 404 );
        return get_404_template();
    }

    $ov_template = locate_template( 'page-OV-team.php' );
    if ( $ov_template ) {
        add_filter( 'body_class', 'gk_ov_body_class' );
        return $ov_template;
    }
    return $template;
}
add_filter( 'template_include', 'gk_ov_team_template' );


/**
 * Get the URL for an OV's team overview page.
 *
 * @param string $ov_slug Zuordnung slug.
 * @return string URL.
 */
function gk_ov_team_url( $ov_slug ) {
    $term = gk_get_ov_term( $ov_slug );
    $home = $term ? gk_get_ov_public_homepage_id( $term->term_id ) : 0;
    $base = $home ? get_page_uri( $home ) : $ov_slug;
    return home_url( user_trailingslashit( $base . '/team' ) );
}


/**
 * Add OV body class for styling.
 *
 * @param array $classes Classes.
 */
function gk_ov_body_class( $classes ) {
    $classes[] = 'page-template-page-OVsubpages';
    return $classes;
}


// ── OV Listing Shortcode ────────────────────────────────────────────────────

/**
 * [ortsverband_liste] — Render a list of all OVs from zuordnung terms.
 *
 * @param array $atts Atts.
 */
function gk_shortcode_ortsverband_liste( $atts ) {
    $atts = shortcode_atts(
        array(
			'mode' => '', // filter by type: 'ov', 'ortsgruppe', 'werbung'.
        ),
        $atts
    );

    $ov_terms = gk_get_ov_terms();
    if ( empty( $ov_terms ) ) {
        return '';
    }

    ob_start();
    ?>
    <ul class="ov-liste">
    <?php
    foreach ( $ov_terms as $term ) :
        $type = gk_get_ov_type( $term->term_id );
        $mode = 'full' === $atts['mode'] ? 'ov' : $atts['mode'];
        if ( ! empty( $mode ) && $type !== $mode ) {
			continue;
        }

        $link = gk_get_ov_navigation_url( $term->term_id );
		?>
        <li class="ov-liste-item ov-mode-<?php echo esc_attr( $type ); ?>">
        <?php if ( $link ) : ?>
            <a href="<?php echo esc_url( $link ); ?>">
                <?php echo esc_html( $term->name ); ?>
                <?php if ( str_contains( $link, 'gk_ov_info=' ) ) : ?>
                    <em><?php esc_html_e( 'Im Aufbau', 'neurg-kreisverband' ); ?></em>
                <?php endif; ?>
            </a>
        <?php else : ?>
            <span class="ov-placeholder">
                <?php echo esc_html( $term->name ); ?>
                <em><?php echo esc_html( apply_filters( 'gk_ov_placeholder_text', __( 'Im Aufbau', 'neurg-kreisverband' ) ) ); ?></em>
            </span>
        <?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ul>
    <?php
    return ob_get_clean();
}
add_shortcode( 'ortsverband_liste', 'gk_shortcode_ortsverband_liste' );


// ── Home Query Filter ────────────────────────────────────────────────────────

/**
 * Exclude OV posts from the main blog feed.
 * Only show posts with gk_zuordnung=kreisverband on the home page.
 *
 * @param WP_Query $query Query.
 */
function gk_exclude_ov_from_home( $query ) {
    if ( ! $query->is_main_query() || ! $query->is_home() || is_admin() ) {
        return;
    }

    $excluded_cats = apply_filters( 'gk_home_excluded_categories', array() );
    if ( ! empty( $excluded_cats ) ) {
        $query->set( 'category__not_in', $excluded_cats );
    }

    $kv_term = get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );
    if ( $kv_term ) {
        $tax_query   = (array) $query->get( 'tax_query' );
        $tax_query[] = array(
            'taxonomy' => 'gk_zuordnung',
            'field'    => 'slug',
            'terms'    => 'kreisverband',
        );
        $query->set( 'tax_query', $tax_query );
    }
}
add_action( 'pre_get_posts', 'gk_exclude_ov_from_home' );


// ── Zuordnung Helpers ───────────────────────────────────────────────────────

/**
 * Build query args to filter for KV-only posts.
 */
function gk_kv_query_args() {
    return array(
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required taxonomy/date constraints preserve the configured content scope; WordPress caches these queries.
        'tax_query' => array(
			array(
				'taxonomy' => 'gk_zuordnung',
				'field'    => 'slug',
				'terms'    => 'kreisverband',
			),
		),
    );
}

/**
 * Build query args to filter for a specific OV's posts.
 *
 * @param string $ov_slug The OV slug (zuordnung term slug).
 * @return array WP_Query args.
 */
function gk_ov_query_args( $ov_slug ) {
    return array(
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required taxonomy/date constraints preserve the configured content scope; WordPress caches these queries.
        'tax_query' => array(
			array(
				'taxonomy' => 'gk_zuordnung',
				'field'    => 'slug',
				'terms'    => sanitize_title( $ov_slug ),
			),
		),
    );
}


// ── Zuordnung Migration ─────────────────────────────────────────────────────

/**
 * One-time migration: assign gk_zuordnung to existing posts based on author.
 *
 * Run via admin notice or WP-CLI: wp eval 'gk_migrate_zuordnung();'
 */
function gk_migrate_zuordnung() {
    if ( ! taxonomy_exists( 'gk_zuordnung' ) ) {
        return array( 'error' => 'Taxonomy gk_zuordnung not registered.' );
    }

    gk_ensure_zuordnung_defaults();
    $kv_term = get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );
    if ( ! $kv_term ) {
        return array( 'error' => 'Could not create Kreisverband term.' );
    }

    // Discover OV users: users with login starting with "ov-".
    $ov_users = get_users(
        array(
			'search'         => 'ov-*',
			'search_columns' => array( 'user_login' ),
			'fields'         => array( 'ID', 'user_login', 'display_name' ),
        )
    );

    // Build a map: user_id -> term for OV users.
    $ov_user_term_map = array();
    foreach ( $ov_users as $user ) {
        $term_name = ( $user->display_name ? $user->display_name : $user->user_login );
        $term_slug = sanitize_title( $user->user_login );

        $existing = get_term_by( 'slug', $term_slug, 'gk_zuordnung' );
        if ( ! $existing ) {
            $result = wp_insert_term(
                $term_name,
                'gk_zuordnung',
                array(
					'slug'        => $term_slug,
					'description' => 'Beitraege von ' . $term_name,
                )
            );
            if ( ! is_wp_error( $result ) ) {
                $ov_user_term_map[ (int) $user->ID ] = (int) $result['term_id'];
            }
        } else {
            $ov_user_term_map[ (int) $user->ID ] = (int) $existing->term_id;
        }
    }

    // Process all content types.
    $post_types = array( 'post', 'page', 'person', 'gk_event' );
    // Media assignment requires the separate preview and rollback workflow.
    $migrated = 0;
    $skipped  = 0;

    foreach ( $post_types as $pt ) {
        $posts = get_posts(
            array(
				'post_type'      => $pt,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
            )
        );

        foreach ( $posts as $post_id ) {
            $existing_terms = wp_get_object_terms( $post_id, 'gk_zuordnung', array( 'fields' => 'ids' ) );
            if ( ! is_wp_error( $existing_terms ) && ! empty( $existing_terms ) ) {
                ++$skipped;
                continue;
            }

            $post      = get_post( $post_id );
            $author_id = (int) $post->post_author;

            if ( isset( $ov_user_term_map[ $author_id ] ) ) {
                wp_set_object_terms( $post_id, array( $ov_user_term_map[ $author_id ] ), 'gk_zuordnung' );
            } else {
                wp_set_object_terms( $post_id, array( (int) $kv_term->term_id ), 'gk_zuordnung' );
            }
            ++$migrated;
        }
    }

    update_option( 'gk_zuordnung_migrated', true );

    return array(
        'migrated' => $migrated,
        'skipped'  => $skipped,
        'ov_terms' => count( $ov_user_term_map ),
    );
}


/**
 * Show admin notice if migration hasn't run yet.
 */
function gk_zuordnung_migration_notice() {
    if ( get_option( 'gk_zuordnung_migrated' ) ) {
        return;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    if ( isset( $_GET['gk_run_zuordnung_migration'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'gk_zuordnung_migrate' ) ) {
        $result = gk_migrate_zuordnung();
        echo '<div class="notice notice-success is-dismissible"><p>';
        echo '<strong>Zuordnung-Migration abgeschlossen:</strong> ';
        echo esc_html( $result['migrated'] ) . ' Beiträge zugeordnet, ';
        echo esc_html( $result['skipped'] ) . ' übersprungen, ';
        echo esc_html( $result['ov_terms'] ) . ' OV-Begriffe erstellt.';
        echo '</p></div>';
        return;
    }

    $url = wp_nonce_url( admin_url( '?gk_run_zuordnung_migration=1' ), 'gk_zuordnung_migrate' );
    echo '<div class="notice notice-warning"><p>';
    echo '<strong>Neurg:</strong> Bestehende Beiträge müssen dem Hauptverband oder einer Untergliederung zugeordnet werden. ';
    echo '<a href="' . esc_url( $url ) . '" class="button button-primary">Jetzt zuordnen</a>';
    echo '</p></div>';
}
add_action( 'admin_notices', 'gk_zuordnung_migration_notice' );


/**
 * Show admin notice to create nav menus for all zuordnungen.
 */
function gk_nav_menu_migration_notice() {
    if ( get_option( 'gk_nav_menus_migrated' ) ) {
        return;
    }
    // Only show after zuordnung migration is done.
    if ( ! get_option( 'gk_zuordnung_migrated' ) ) {
        return;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    if ( isset( $_GET['gk_run_nav_menu_migration'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'gk_nav_menu_migrate' ) ) {
        $result = gk_migrate_create_nav_menus();
        update_option( 'gk_nav_menus_migrated', true );
        echo '<div class="notice notice-success is-dismissible"><p>';
        echo '<strong>Men&uuml;-Migration abgeschlossen:</strong> ';
        echo esc_html( $result['created'] ?? 0 ) . ' Men&uuml;s erstellt, ';
        echo esc_html( $result['skipped'] ?? 0 ) . ' &uuml;bersprungen.';
        echo '</p></div>';
        return;
    }

    $url = wp_nonce_url( admin_url( '?gk_run_nav_menu_migration=1' ), 'gk_nav_menu_migrate' );
    echo '<div class="notice notice-warning"><p>';
    echo '<strong>Neurg:</strong> F&uuml;r jeden Bereich kann automatisch ein Hauptmen&uuml; aus den vorhandenen Seiten erstellt werden. ';
    echo '<a href="' . esc_url( $url ) . '" class="button button-primary">Men&uuml;s jetzt erstellen</a>';
    echo '</p></div>';
}
add_action( 'admin_notices', 'gk_nav_menu_migration_notice' );


// ── Navigation Menu Helper ──────────────────────────────────────────────────

/**
 * One-time migration: create a header nav menu for each zuordnung term.
 *
 * For each zuordnung that has no menu assigned to its header location yet,
 * creates a menu containing all published pages (excluding the startpage)
 * as a hierarchical tree matching the page parent structure.
 *
 * Run via WP-CLI: wp eval 'gk_migrate_create_nav_menus();'
 */
function gk_migrate_create_nav_menus() {
    $terms = get_terms(
        array(
			'taxonomy'   => 'gk_zuordnung',
			'hide_empty' => false,
        )
    );

    if ( is_wp_error( $terms ) ) {
        return array( 'error' => 'Could not load zuordnung terms.' );
    }

    $created   = 0;
    $skipped   = 0;
    $locations = get_nav_menu_locations();

    foreach ( gk_terms_for_content( $terms ) as $term ) {
        $location    = 'nav-' . $term->slug;
        $homepage_id = (int) get_term_meta( $term->term_id, '_gk_homepage_id', true );

        // Skip if the location already has a menu.
        if ( ! empty( $locations[ $location ] ) ) {
            ++$skipped;
            continue;
        }

        // Get all published pages for this zuordnung.
        $pages = get_posts(
            array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required taxonomy/date constraints preserve the configured content scope; WordPress caches these queries.
				'tax_query'      => array(
					array(
						'taxonomy' => 'gk_zuordnung',
						'field'    => 'term_id',
						'terms'    => $term->term_id,
					),
				),
            )
        );

        if ( empty( $pages ) ) {
			continue;
        }

        // Collect page IDs (without the homepage).
        $page_ids  = array();
        $by_parent = array();

        foreach ( $pages as $page ) {
            if ( $page->ID === $homepage_id ) {
				continue;
            }
            $page_ids[] = $page->ID;
        }

        if ( empty( $page_ids ) ) {
			continue;
        }

        // Group pages by effective parent.
        // If a page's parent is the homepage or outside this zuordnung, treat it as top-level (parent = 0).
        foreach ( $pages as $page ) {
            if ( $page->ID === $homepage_id ) {
				continue;
            }

            $parent = $page->post_parent;
            if ( $parent === $homepage_id || ( $parent && ! in_array( $parent, $page_ids, true ) ) ) {
                $parent = 0;
            }
            $by_parent[ $parent ][] = $page;
        }

        $top_level = $by_parent[0] ?? array();
        if ( empty( $top_level ) ) {
			continue;
        }

        // Don't overwrite an existing menu with the same name.
        $menu_name     = $term->name;
        $existing_menu = wp_get_nav_menu_object( $menu_name );
        if ( $existing_menu ) {
            $locations[ $location ] = $existing_menu->term_id;
            ++$skipped;
            continue;
        }

        // Create the nav menu and add pages recursively.
        $menu_id = wp_create_nav_menu( $menu_name );
        if ( is_wp_error( $menu_id ) ) {
			continue;
        }

        $position = 0;
        gk_add_pages_to_nav_menu( $menu_id, $top_level, $by_parent, 0, $position );

        $locations[ $location ] = $menu_id;
        ++$created;
    }

    set_theme_mod( 'nav_menu_locations', $locations );

    return array(
		'created' => $created,
		'skipped' => $skipped,
	);
}

/**
 * Recursively add pages as items to a nav menu, preserving hierarchy.
 *
 * @param int       $menu_id        Nav menu term ID.
 * @param WP_Post[] $pages          Pages to add at this level.
 * @param array     $by_parent      Map of parent_id => child pages.
 * @param int       $parent_item_id Parent menu item ID (0 for top-level).
 * @param int       $position       Running position counter (by reference).
 */
function gk_add_pages_to_nav_menu( $menu_id, $pages, &$by_parent, $parent_item_id, &$position ) {
    foreach ( $pages as $page ) {
        ++$position;
        $item_id = wp_update_nav_menu_item(
            $menu_id,
            0,
            array(
				'menu-item-object-id' => $page->ID,
				'menu-item-object'    => 'page',
				'menu-item-type'      => 'post_type',
				'menu-item-parent-id' => $parent_item_id,
				'menu-item-status'    => 'publish',
				'menu-item-position'  => $position,
            )
        );

        if ( ! is_wp_error( $item_id ) && ! empty( $by_parent[ $page->ID ] ) ) {
            gk_add_pages_to_nav_menu( $menu_id, $by_parent[ $page->ID ], $by_parent, $item_id, $position );
        }
    }
}


// ── Media Library Restriction ────────────────────────────────────────────────

/**
 * Limit non-admin users to only see their own media uploads.
 *
 * @param WP_Query $query Query.
 */
function gk_limit_media_library( $query ) {
    $user_id = get_current_user_id();
    if ( $user_id && ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'edit_others_posts' ) ) {
        $query['author'] = $user_id;
    }
    return $query;
}
add_filter( 'ajax_query_attachments_args', 'gk_limit_media_library' );
