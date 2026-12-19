<?php
/**
 * Admin customizations: security, editor, role-based restrictions
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * Check if the current user has the administrator role.
 *
 * Do NOT use current_user_can('edit_theme_options') for this purpose
 * because gk_ovadmin also has that capability (for menu management).
 */
function gk_current_user_is_admin() {
    return in_array( 'administrator', (array) wp_get_current_user()->roles, true );
}


// ── Pages Sidebar: KV + OV navigation ───────────────────────────────────────

/**
 * Build zuordnung-based submenus for a post type.
 *
 * KV roles see Kreisverband + all OVs. OV roles see only their own OV.
 *
 * @param string $menu_slug  Parent menu slug (e.g. 'edit.php' or 'edit.php?post_type=page').
 * @param string $capability Capability required to see the submenu items.
 */
function gk_zuordnung_submenu( $menu_slug, $capability ) {
    global $submenu;

    $preserved = array();
    if ( isset( $submenu[ $menu_slug ] ) && is_array( $submenu[ $menu_slug ] ) ) {
        foreach ( $submenu[ $menu_slug ] as $item ) {
            $slug = (string) ( $item[2] ?? '' );
            if (
                str_starts_with( $slug, 'post-new.php' ) ||
                'media-new.php' === $slug ||
                ( str_starts_with( $slug, 'edit-tags.php' ) && ! str_contains( $slug, 'taxonomy=gk_zuordnung' ) )
            ) {
                $preserved[] = $item;
            }
        }
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress admin-menu API exposes submenu through this global for intentional menu customization.
        $submenu[ $menu_slug ] = $preserved;
    }

    $user        = wp_get_current_user();
    $roles       = (array) $user->roles;
    $sep         = str_contains( $menu_slug, '?' ) ? '&' : '?';
    $is_event    = 'edit.php?post_type=gk_event' === $menu_slug;
    $kv_roles    = array( 'administrator', 'gk_kvautor', 'gk_kvautor_ov' );
    $is_kv       = array_intersect( $kv_roles, $roles );
    $ov_roles    = array( 'gk_ovadmin', 'gk_ovautor', 'ovautor' );
    $is_ov       = array_intersect( $ov_roles, $roles );
    $allowed_ids = function_exists( 'gk_user_allowed_term_ids' ) ? gk_user_allowed_term_ids() : null;

    if ( $is_kv ) {
        if ( $is_event && null === $allowed_ids ) {
            add_submenu_page( $menu_slug, 'Alle Termine', 'Alle Termine', $capability, $menu_slug );
        }
        $kv_term = get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );
        if ( $kv_term ) {
            add_submenu_page(
                $menu_slug,
                gk_association_label(),
                gk_association_label(),
                $capability,
                $menu_slug . $sep . 'gk_zuordnung=' . $kv_term->slug
            );
        }

        $nodes = function_exists( 'gk_get_flat_node_tree' )
            ? gk_get_flat_node_tree(
                0,
                array(
                    'include_root'       => false,
                    'include_event_only' => $is_event,
                )
            )
            : array();

        foreach ( $nodes as $node ) {
            $term = $node['term'];
            if ( $is_event && ! gk_ov_in_event_menu( $term ) ) {
                continue;
            }
            if ( ! $is_event && gk_is_event_only_term( $term->term_id ) ) {
                continue;
            }
            $label = $node['indent'] . $term->name;
            add_submenu_page(
                $menu_slug,
                $term->name,
                $label,
                $capability,
                $menu_slug . $sep . 'gk_zuordnung=' . $term->slug
            );
        }
    } elseif ( $is_ov ) {
        $nodes = function_exists( 'gk_get_flat_node_tree' )
            ? gk_get_flat_node_tree(
                0,
                array(
                    'include_root'       => true,
                    'include_event_only' => $is_event,
                )
            )
            : array();

        foreach ( $nodes as $node ) {
            $term = $node['term'];
            if ( is_array( $allowed_ids ) && ! in_array( (int) $term->term_id, $allowed_ids, true ) ) {
                continue;
            }
            if ( ! $is_event && gk_is_event_only_term( $term->term_id ) ) {
                continue;
            }
            $label = ( is_array( $allowed_ids ) && count( $allowed_ids ) > 1 ) ? $node['indent'] . $term->name : $term->name;
            add_submenu_page(
                $menu_slug,
                $term->name,
                $label,
                'read',
                $menu_slug . $sep . 'gk_zuordnung=' . $term->slug
            );
        }
    }
}

/**
 * Resolve the currently selected zuordnung filter in admin lists without crossing user scope.
 *
 * @param string $post_type Post type slug.
 * @return WP_Term|false
 */
function gk_admin_selected_zuordnung_term( $post_type = 'post' ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter context; writes enforce capabilities and scope separately.
    $slug = isset( $_GET['gk_zuordnung'] ) && is_string( $_GET['gk_zuordnung'] ) ? sanitize_title( wp_unslash( $_GET['gk_zuordnung'] ) ) : '';
    if ( '' === $slug ) {
        return false;
    }
    $term = get_term_by( 'slug', $slug, 'gk_zuordnung' );
    if ( ! $term instanceof WP_Term ) {
        return false;
    }
    if ( 'gk_event' !== $post_type && gk_is_event_only_term( $term->term_id ) ) {
        return false;
    }
    $allowed = function_exists( 'gk_user_allowed_term_ids' ) ? gk_user_allowed_term_ids() : null;
    if ( is_array( $allowed ) && ! in_array( (int) $term->term_id, $allowed, true ) ) {
        return false;
    }
    return $term;
}

/**
 * Preserve active gk_zuordnung filter when clicking "Erstellen" from any scoped list table.
 *
 * @param string $url  Generated admin URL.
 * @param string $path Relative admin path.
 * @return string
 */
function gk_scoped_new_post_url( $url, $path ) {
    if ( ! function_exists( 'get_current_screen' ) ) {
        return $url;
    }
    $map = array(
        'post-new.php'                  => array( 'edit-post', 'post' ),
        'post-new.php?post_type=page'   => array( 'edit-page', 'page' ),
        'post-new.php?post_type=person' => array( 'edit-person', 'person' ),
    );
    if ( ! isset( $map[ $path ] ) ) {
        return $url;
    }
    $screen = get_current_screen();
    if ( ! $screen || $screen->id !== $map[ $path ][0] ) {
        return $url;
    }
    $term = gk_admin_selected_zuordnung_term( $map[ $path ][1] );
    return $term ? add_query_arg( 'gk_zuordnung', $term->slug, $url ) : $url;
}
add_filter( 'admin_url', 'gk_scoped_new_post_url', 10, 2 );

/**
 * Apply zuordnung submenus to Posts, Pages, Personen, Termine, and Media.
 */
function gk_register_zuordnung_submenus() {
    gk_zuordnung_submenu( 'edit.php', 'edit_posts' );
    gk_zuordnung_submenu( 'edit.php?post_type=page', 'edit_pages' );
    gk_zuordnung_submenu( 'edit.php?post_type=person', 'edit_posts' );
    gk_zuordnung_submenu( 'edit.php?post_type=gk_event', 'edit_posts' );
    gk_zuordnung_submenu( 'upload.php', 'upload_files' );
}
add_action( 'admin_menu', 'gk_register_zuordnung_submenus', 20 );


// ── Settings Admin Page ─────────────────────────────────────────────────────

/**
 * Register the "Verband" top-level admin page.
 * KV configuration (homepage) + Ortsverband management.
 */
function gk_settings_admin_menu() {
    $hook = add_menu_page(
        'Verband',
        'Verband',
        // phpcs:ignore WordPress.WP.Capabilities.Unknown -- gk_manage_ov is registered for authorized roles in inc/roles.php.
        'gk_manage_ov',
        'gk-settings',
        'gk_settings_page',
        'dashicons-admin-generic',
        26
    );

    add_action( 'load-' . $hook, 'gk_enqueue_settings_media' );
}
add_action( 'admin_menu', 'gk_settings_admin_menu' );

/** Load WordPress media tools for authorized settings editors. */
function gk_enqueue_settings_media() {
    // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Theme settings capability is registered in roles.php.
    if ( current_user_can( 'gk_manage_ov' ) && current_user_can( 'upload_files' ) ) {
        wp_enqueue_media();
    }
}

/**
 * Check a new homepage image while preserving unchanged legacy references.
 *
 * @param int $image_id Requested image ID; zero removes the selection.
 * @param int $previous_id Stored image ID for this exact field.
 * @return bool Whether the selection can be saved.
 */
function gk_can_select_ov_homepage_image( $image_id, $previous_id ) {
    if ( ! $image_id || $image_id === $previous_id ) {
        return true;
    }
    return current_user_can( 'upload_files' ) &&
        'attachment' === get_post_type( $image_id ) &&
        wp_attachment_is_image( $image_id ) && gk_object_in_scope( $image_id );
}

/** Render a known save outcome, including rejected image selections. */
function gk_ov_settings_notice() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only save outcome; handlers authenticate all writes.
    $message  = sanitize_key( wp_unslash( $_GET['message'] ?? '' ) );
    $messages = array(
        'saved'          => __( 'Gespeichert.', 'neurg-kreisverband' ),
        'deleted'        => __( 'Untergliederung gelöscht.', 'neurg-kreisverband' ),
        'media-rejected' => __( 'Die neue Bildauswahl gehört nicht zu deinem Bereich oder ist kein freigegebenes Bild. Die bisherige Bildzuordnung bleibt erhalten; die übrigen Angaben wurden gespeichert.', 'neurg-kreisverband' ),
    );
    if ( isset( $messages[ $message ] ) ) {
        $class = 'media-rejected' === $message ? 'notice-warning' : 'notice-success';
        echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $messages[ $message ] ) . '</p></div>';
    }
}

/**
 * Render unified quick-navigation workspace tabs for a chapter across Verband, Startseite, Menüs, and Karte.
 *
 * @param int    $term_id Chapter term ID.
 * @param string $active  Active tab key ('settings', 'home', 'menus', 'map').
 */
function gk_render_chapter_workspace_tabs( $term_id, $active = 'settings' ) {
    $term_id = (int) $term_id;
    $term    = $term_id ? get_term( $term_id, 'gk_zuordnung' ) : null;
    if ( ! $term instanceof WP_Term ) {
        return;
    }

    $is_root       = 'kreisverband' === $term->slug;
    $is_event_only = gk_is_event_only_term( $term_id );
    $public_url    = function_exists( 'gk_get_node_public_url' ) ? gk_get_node_public_url( $term_id ) : gk_get_ov_url( $term_id );

    echo '<nav class="nav-tab-wrapper wp-clearfix" aria-label="' . esc_attr__( 'Bereichs-Navigation', 'neurg-kreisverband' ) . '" style="margin-bottom:18px;">';
    if ( ! $is_root ) {
        printf(
            '<a href="%s" class="nav-tab %s">%s</a>',
            esc_url( admin_url( 'admin.php?page=gk-settings&action=edit&term_id=' . $term_id ) ),
            'settings' === $active ? 'nav-tab-active' : '',
            esc_html__( 'Stammdaten & Kontakt', 'neurg-kreisverband' )
        );
        if ( ! $is_event_only && function_exists( 'gk_can_edit_ov_home' ) && gk_can_edit_ov_home( $term_id ) ) {
            printf(
                '<a href="%s" class="nav-tab %s">%s</a>',
                esc_url( admin_url( 'admin.php?page=gk-ov-home&ov=' . $term_id ) ),
                'home' === $active ? 'nav-tab-active' : '',
                esc_html__( 'Startseite gestalten', 'neurg-kreisverband' )
            );
        }
    } else {
        printf(
            '<a href="%s" class="nav-tab %s">%s</a>',
            esc_url( admin_url( 'admin.php?page=gk-settings' ) ),
            'settings' === $active ? 'nav-tab-active' : '',
            esc_html__( 'Übersicht & Gliederungen', 'neurg-kreisverband' )
        );
    }

    if ( ! $is_event_only && current_user_can( 'edit_theme_options' ) ) {
        printf(
            '<a href="%s" class="nav-tab %s">%s</a>',
            esc_url( admin_url( 'admin.php?page=gk-menus-' . $term->slug ) ),
            'menus' === $active ? 'nav-tab-active' : '',
            esc_html__( 'Menüs', 'neurg-kreisverband' )
        );
    }

    if ( current_user_can( 'manage_options' ) && ! $is_event_only ) {
        $map_url = $is_root
            ? admin_url( 'admin.php?page=kreiskarte-generator' )
            : admin_url( 'admin.php?page=kreiskarte-generator&term_id=' . $term_id );
        printf(
            '<a href="%s" class="nav-tab %s">%s</a>',
            esc_url( $map_url ),
            'map' === $active ? 'nav-tab-active' : '',
            esc_html__( 'Karte', 'neurg-kreisverband' )
        );
    }

    if ( $public_url ) {
        printf(
            '<a href="%s" class="button" target="_blank" rel="noopener noreferrer" style="float:right;margin-top:4px;">%s &#8599;</a>',
            esc_url( $public_url ),
            esc_html__( 'Live ansehen', 'neurg-kreisverband' )
        );
    }
    echo '</nav>';
}

/**
 * Provision a chapter homepage and dedicated menu in one click when requested.
 *
 * @param int $term_id Chapter term ID.
 * @return int Created homepage ID, or 0 on failure.
 */
function gk_auto_provision_chapter_assets( $term_id ) {
    $term_id = (int) $term_id;
    $term    = get_term( $term_id, 'gk_zuordnung' );
    if ( ! $term instanceof WP_Term || 'kreisverband' === $term->slug || gk_is_event_only_term( $term_id ) ) {
        return 0;
    }

    $homepage_id = gk_get_ov_homepage_id( $term_id );
    if ( ! $homepage_id ) {
        $parent_term_id = function_exists( 'gk_get_node_parent_id' ) ? gk_get_node_parent_id( $term_id ) : 0;
        $parent_page_id = 0;
        if ( $parent_term_id && ( ! function_exists( 'gk_is_root_term' ) || ! gk_is_root_term( $parent_term_id ) ) ) {
            $parent_page_id = gk_get_ov_homepage_id( $parent_term_id );
        }

        $page_id = wp_insert_post(
            array(
                'post_type'   => 'page',
                'post_status' => 'publish',
                'post_title'  => $term->name,
                'post_name'   => $term->slug,
                'post_parent' => $parent_page_id,
                'post_author' => get_current_user_id(),
            )
        );
        if ( $page_id && ! is_wp_error( $page_id ) ) {
            update_post_meta( $page_id, '_wp_page_template', 'page-OV.php' );
            wp_set_object_terms( $page_id, array( $term_id ), 'gk_zuordnung' );
            update_term_meta( $term_id, '_gk_homepage_id', (int) $page_id );
            $homepage_id = (int) $page_id;
        }
    }

    // Also create and bind a dedicated menu if none exists yet for this chapter.
    $location  = 'nav-' . $term->slug;
    $locations = get_nav_menu_locations();
    if ( empty( $locations[ $location ] ) ) {
        $menu_name = $term->name . ' — Menü';
        $menu_obj  = wp_get_nav_menu_object( $menu_name );
        $menu_id   = $menu_obj ? (int) $menu_obj->term_id : wp_create_nav_menu( $menu_name );
        if ( $menu_id && ! is_wp_error( $menu_id ) ) {
            if ( $homepage_id && ! wp_get_nav_menu_items( $menu_id ) ) {
                wp_update_nav_menu_item(
                    $menu_id,
                    0,
                    array(
                        'menu-item-title'     => __( 'Startseite', 'neurg-kreisverband' ),
                        'menu-item-object'    => 'page',
                        'menu-item-object-id' => $homepage_id,
                        'menu-item-type'      => 'post_type',
                        'menu-item-status'    => 'publish',
                    )
                );
            }
            $locations[ $location ] = (int) $menu_id;
            set_theme_mod( 'nav_menu_locations', $locations );
        }
    }

    if ( function_exists( 'gk_ov_subpage_paths_invalidate' ) ) {
        gk_ov_subpage_paths_invalidate();
    }

    return $homepage_id;
}

/**
 * Router for the settings admin page.
 *
 * Admins see full settings + hierarchical chapter tree.
 * OV-Admins see their own chapter(s) edit form.
 */
function gk_settings_page() {
    $is_admin = gk_current_user_is_admin();

    // Chapter admins (single or multi-chapter/subtree via _gk_user_scopes).
    if ( ! $is_admin ) {
        $allowed = function_exists( 'gk_user_allowed_term_ids' ) ? gk_user_allowed_term_ids() : array();
        $allowed = is_array( $allowed ) ? array_values( array_filter( $allowed, static fn( $tid ) => ! gk_is_event_only_term( $tid ) ) ) : array();
        if ( empty( $allowed ) ) {
            echo '<div class="wrap"><h1>Verband</h1>';
            echo '<p>' . esc_html__( 'Keine Untergliederung für deinen Account gefunden.', 'neurg-kreisverband' ) . '</p></div>';
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selector verified against user's allowed terms.
        $requested = absint( $_GET['term_id'] ?? 0 );
        if ( $requested && in_array( $requested, $allowed, true ) ) {
            $_GET['term_id'] = $requested;
            gk_ortsverband_edit_page();
            return;
        }
        if ( 1 === count( $allowed ) ) {
            $_GET['term_id'] = $allowed[0];
            gk_ortsverband_edit_page();
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__( 'Meine Gliederungen', 'neurg-kreisverband' ) . '</h1><ul class="ul-disc">';
        foreach ( $allowed as $tid ) {
            $t = get_term( $tid, 'gk_zuordnung' );
            if ( $t instanceof WP_Term ) {
                printf(
                    '<li><a href="%s"><strong>%s</strong></a> (%s)</li>',
                    esc_url( admin_url( 'admin.php?page=gk-settings&action=edit&term_id=' . $tid ) ),
                    esc_html( $t->name ),
                    esc_html( function_exists( 'gk_get_node_label' ) ? gk_get_node_label( $tid ) : gk_association_label( 'secondary' ) )
                );
            }
        }
        echo '</ul></div>';
        return;
    }

    // Admin sub-views: OV edit / delete.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view/filter parameter; no state changes occur here and write handlers check their own nonce.
    if ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] && isset( $_GET['term_id'] ) ) {
        gk_ortsverband_edit_page();
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view/filter parameter; no state changes occur here and write handlers check their own nonce.
    if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['term_id'] ) ) {
        gk_ortsverband_delete_page();
        return;
    }

    // Admin: full settings + chapter tree.
    gk_settings_main_page();
}

/**
 * Handle save actions for OV term editing.
 */
function gk_ortsverband_handle_save() {
    if ( ! isset( $_POST['gk_ov_save_nonce'] ) ) {
		return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gk_ov_save_nonce'] ) ), 'gk_ov_save' ) ) {
		return;
    }
    // phpcs:ignore WordPress.WP.Capabilities.Unknown -- gk_manage_ov is registered for authorized roles in inc/roles.php.
    if ( ! current_user_can( 'gk_manage_ov' ) ) {
		return;
    }

    $term_id  = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
    $is_admin = gk_current_user_is_admin();

    // Chapter admins: can only edit chapters in their allowed scope, not create new ones.
    if ( ! $is_admin ) {
        if ( ! $term_id || ! function_exists( 'gk_user_can_manage_term' ) || ! gk_user_can_manage_term( $term_id ) ) {
			return;
        }
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw value is type-checked and validated by gk_validate_public_email(), gk_public_page_id() or the field-specific sanitizer immediately below.
    $public_email = wp_unslash( $_POST['ov_contact_email'] ?? '' );
    if ( '' !== $public_email && ! gk_validate_public_email( $public_email ) ) {
        wp_die(
            esc_html__( 'Bitte eine gültige öffentliche Kontakt-E-Mail-Adresse eingeben. Es wurden keine Änderungen gespeichert.', 'neurg-kreisverband' ),
            '',
            array(
				'response'  => 400,
				'back_link' => true,
            )
        );
    }
    foreach ( array( 'impressum', 'datenschutz' ) as $legal_type ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw value is type-checked and validated by gk_validate_public_email(), gk_public_page_id() or the field-specific sanitizer immediately below.
        $requested_page = wp_unslash( $_POST[ 'ov_' . $legal_type . '_page' ] ?? '0' );
        if ( ! is_scalar( $requested_page ) || ( absint( $requested_page ) && ! gk_public_page_id( $requested_page ) ) ) {
            wp_die(
                esc_html__( 'Bitte eine veröffentlichte, nicht passwortgeschützte Seite wählen oder die Seite des Hauptverbands übernehmen. Es wurden keine Änderungen gespeichert.', 'neurg-kreisverband' ),
                '',
                array(
					'response'  => 400,
					'back_link' => true,
                )
            );
        }
    }

    $name = sanitize_text_field( wp_unslash( $_POST['ov_name'] ?? '' ) );
    $slug = sanitize_title( wp_unslash( $_POST['ov_slug'] ?? '' ) );

    if ( empty( $name ) ) {
		return;
    }

    if ( $is_admin && ! empty( $_POST['ov_event_only'] ) ) {
        $valid = gk_validate_event_only_term( $term_id );
        if ( absint( $_POST['ov_homepage_id'] ?? 0 ) || is_wp_error( $valid ) ) {
            wp_die(
                esc_html( is_wp_error( $valid ) ? $valid->get_error_message() : 'Eine lokale Startseite benötigt einen vollständigen Verbandsbereich.' ),
                '',
                array(
					'response'  => 400,
					'back_link' => true,
                )
            );
        }
    }

    $parent_id  = $is_admin && isset( $_POST['ov_parent_id'] ) ? absint( $_POST['ov_parent_id'] ) : 0;
    $level_type = $is_admin && isset( $_POST['ov_level_type'] ) ? sanitize_key( wp_unslash( $_POST['ov_level_type'] ) ) : '';

    if ( $term_id ) {
        // Update existing term. OV-Admins cannot change name/slug/parent.
        if ( $is_admin ) {
            $update_args = array(
                'name' => $name,
                'slug' => $slug,
            );
            if ( isset( $_POST['ov_parent_id'] ) ) {
                $update_args['parent'] = $parent_id;
            }
            wp_update_term( $term_id, 'gk_zuordnung', $update_args );
        }
    } else {
        // Create new term (admin only — guarded above).
        $generated_slug = $slug
            ? $slug
            : ( function_exists( 'gk_new_child_slug' ) ? gk_new_child_slug( $name, $parent_id, $level_type ) : gk_association_new_slug( $name ) );
        $insert_args    = array(
            'slug' => $generated_slug,
        );
        if ( $parent_id ) {
            $insert_args['parent'] = $parent_id;
        }
        $result = wp_insert_term( $name, 'gk_zuordnung', $insert_args );
        if ( is_wp_error( $result ) ) {
			return;
        }
        $term_id = $result['term_id'];
    }

    // Usage is explicit; existing full OVs are never inferred from map settings.
    if ( $is_admin ) {
        update_term_meta( $term_id, '_gk_event_only', empty( $_POST['ov_event_only'] ) ? '0' : '1' );

        // Optional per-node level override (e.g. Arbeitsgruppe inside Kreisverband).
        if ( isset( $_POST['ov_level_type'] ) ) {
            $valid_types = function_exists( 'gk_association_types' ) ? array_keys( gk_association_types() ) : array();
            if ( '' === $level_type ) {
                delete_term_meta( $term_id, '_gk_level_type' );
            } elseif ( in_array( $level_type, $valid_types, true ) ) {
                update_term_meta( $term_id, '_gk_level_type', $level_type );
            }
        }
    }

    // Save type (admin only).
    if ( $is_admin ) {
        $type = sanitize_text_field( wp_unslash( $_POST['ov_type'] ?? 'ov' ) );
        if ( in_array( $type, array( 'ov', 'ortsgruppe', 'werbung' ), true ) ) {
            update_term_meta( $term_id, '_gk_ov_type', $type );
        }

        // Save homepage (or auto-provision homepage + menu when checked).
        $homepage_id = absint( $_POST['ov_homepage_id'] ?? 0 );
        update_term_meta( $term_id, '_gk_homepage_id', $homepage_id );
        if ( 0 === $homepage_id && ! empty( $_POST['ov_auto_provision'] ) && empty( $_POST['ov_event_only'] ) ) {
            gk_auto_provision_chapter_assets( $term_id );
        }
    }

    // Save header (both admin and OV-Admin).
    $header_value = sanitize_text_field( wp_unslash( $_POST['ov_header'] ?? '' ) );
    $is_new_term  = ( absint( $_POST['term_id'] ?? 0 ) ) === 0;
    if ( $is_new_term && empty( $header_value ) ) {
        $type_for_header = sanitize_text_field( wp_unslash( $_POST['ov_type'] ?? 'ov' ) );
        $header_value    = match ( $type_for_header ) {
            'ortsgruppe' => 'Ortsgruppe Grüne ' . $name,
            'werbung'    => 'Grüne in ' . $name,
            default      => gk_association_label( 'secondary' ) . ' Grüne ' . $name,
        };
    }
    update_term_meta( $term_id, '_gk_ov_header', $header_value );

    $media_rejected = false;
    // Save homepage settings (both admin and OV-Admin).
    if ( isset( $_POST['ov_hp'] ) && is_array( $_POST['ov_hp'] ) ) {
        $raw       = map_deep( wp_unslash( $_POST['ov_hp'] ), 'sanitize_text_field' );
        $hp        = array();
        $text_keys = array(
            'landing_mode',
			'hero_title',
			'hero_subtitle',
			'cta_label',
			'cta_url',
            'election_name',
			'election_date',
			'election_slogan',
            'candidate_name',
			'candidate_role',
			'candidate_quote',
            'candidate_cta_label',
			'candidate_cta_url',
        );
        foreach ( $text_keys as $k ) {
            if ( isset( $raw[ $k ] ) ) {
                if ( in_array( $k, array( 'cta_url', 'candidate_cta_url' ), true ) ) {
                    $val      = trim( (string) $raw[ $k ] );
                    $hp[ $k ] = ( '' !== $val && ( 0 === strpos( $val, '/' ) || preg_match( '#^https?://#i', $val ) ) ) ? esc_url_raw( $val ) : '';
                } elseif ( 'election_date' === $k ) {
                    $val      = trim( (string) $raw[ $k ] );
                    $hp[ $k ] = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $val ) ? $val : '';
                } else {
                    $hp[ $k ] = sanitize_text_field( $raw[ $k ] );
                }
            }
        }
        $previous = get_term_meta( $term_id, '_gk_ov_homepage', true );
        $previous = is_array( $previous ) ? $previous : array();
        $int_keys = array( 'hero_image', 'candidate_image', 'fundraising_goal', 'fundraising_current' );
        foreach ( $int_keys as $k ) {
            if ( isset( $raw[ $k ] ) ) {
                $hp[ $k ] = absint( $raw[ $k ] );
                if ( in_array( $k, array( 'hero_image', 'candidate_image' ), true ) && ! gk_can_select_ov_homepage_image( $hp[ $k ], absint( $previous[ $k ] ?? 0 ) ) ) {
                    $hp[ $k ]       = absint( $previous[ $k ] ?? 0 );
                    $media_rejected = true;
                }
            }
        }
        // Checkboxes: present = '1', absent = '0'.
        foreach ( array( 'show_team', 'show_aktuelles', 'show_termine', 'show_contact', 'show_engage' ) as $k ) {
            $hp[ $k ] = isset( $raw[ $k ] ) ? '1' : '0';
        }
        update_term_meta( $term_id, '_gk_ov_homepage', $hp );
    }

    // Save contact fields (both admin and OV-Admin).
    $contact_fields = array( 'www', 'email', 'facebook', 'twitter', 'tiktok', 'threads', 'mastodon', 'bluesky', 'youtube', 'insta', 'telefon' );
    foreach ( $contact_fields as $field ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw value is type-checked and validated by gk_validate_public_email(), gk_public_page_id() or the field-specific sanitizer immediately below.
        $raw   = wp_unslash( $_POST[ 'ov_contact_' . $field ] ?? '' );
        $value = 'email' === $field ? gk_validate_public_email( $raw ) : sanitize_text_field( $raw );
        if ( 'www' === $field ) {
            $value = gk_public_website_url( $raw );
        }
        update_term_meta( $term_id, '_gk_contact_' . $field, $value );
    }
    if ( isset( $_POST['ov_contact_anschrift'] ) ) {
        update_term_meta( $term_id, '_gk_contact_anschrift', sanitize_textarea_field( wp_unslash( $_POST['ov_contact_anschrift'] ) ) );
    }

    // Save legal page assignments (chapter admins may only link pages inside their own scope, or 0 for fallback).
    $legal_fields = array(
        'ov_impressum_page'   => '_gk_impressum_page',
        'ov_datenschutz_page' => '_gk_datenschutz_page',
    );
    foreach ( $legal_fields as $post_key => $meta_key ) {
        if ( ! isset( $_POST[ $post_key ] ) ) {
            continue;
        }
        $legal_page_id = absint( $_POST[ $post_key ] );
        if ( 0 === $legal_page_id ) {
            update_term_meta( $term_id, $meta_key, 0 );
        } elseif ( $is_admin || in_array( (int) $term_id, gk_object_scope_ids( $legal_page_id ), true ) ) {
            update_term_meta( $term_id, $meta_key, $legal_page_id );
        }
    }

    if ( function_exists( 'gk_ov_subpage_paths_invalidate' ) ) {
        gk_ov_subpage_paths_invalidate();
    }

    $message      = $media_rejected ? 'media-rejected' : 'saved';
    $redirect_url = $is_admin
        ? add_query_arg( 'message', $message, admin_url( 'admin.php?page=gk-settings' ) )
        : add_query_arg(
            array(
                'action'  => 'edit',
                'term_id' => $term_id,
                'message' => $message,
            ),
            admin_url( 'admin.php?page=gk-settings' )
        );
    wp_safe_redirect( $redirect_url );
    exit;
}
add_action( 'admin_init', 'gk_ortsverband_handle_save' );

/**
 * Handle OV deletion with cascade.
 */
function gk_ortsverband_handle_delete() {
    if ( ! isset( $_POST['gk_ov_delete_nonce'] ) ) {
		return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gk_ov_delete_nonce'] ) ), 'gk_ov_delete' ) ) {
		return;
    }
    // phpcs:ignore WordPress.WP.Capabilities.Unknown -- gk_manage_ov is registered for authorized roles in inc/roles.php.
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'gk_manage_ov' ) ) {
		return;
    }

    $term_id = absint( $_POST['term_id'] ?? 0 );
    $term    = get_term( $term_id, 'gk_zuordnung' );
    if ( ! $term || is_wp_error( $term ) || 'kreisverband' === $term->slug || ! current_user_can( 'delete_term', $term_id ) ) {
		return;
    }

    // Cascade: trash all content (including attachments with inherit status) with this zuordnung.
    $related = get_posts(
        array(
			'post_type'      => array( 'post', 'page', 'person', 'gk_event', 'attachment' ),
			'post_status'    => array( 'publish', 'pending', 'draft', 'auto-draft', 'future', 'private', 'inherit' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required taxonomy/date constraints preserve the configured content scope; WordPress caches these queries.
			'tax_query'      => array(
				array(
					'taxonomy' => 'gk_zuordnung',
					'field'    => 'term_id',
					'terms'    => $term_id,
				),
			),
        )
    );
    foreach ( $related as $related_id ) {
        wp_trash_post( $related_id );
    }

    // Clean up chapter-owned categories.
    $owned_cats = get_terms(
        array(
            'taxonomy'   => 'category',
            'hide_empty' => false,
            'fields'     => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Cleanup on explicit admin deletion.
            'meta_query' => array(
                array(
                    'key'   => '_gk_category_owner',
                    'value' => (string) $term_id,
                ),
            ),
        )
    );
    if ( ! is_wp_error( $owned_cats ) ) {
        foreach ( $owned_cats as $cat_id ) {
            delete_term_meta( (int) $cat_id, '_gk_category_owner' );
        }
    }

    // Clean up nav menu location bindings for the deleted chapter.
    $locations = get_nav_menu_locations();
    $changed   = false;
    foreach ( array( 'nav-' . $term->slug, 'nav-' . $term->slug . '-footer' ) as $loc_key ) {
        if ( isset( $locations[ $loc_key ] ) ) {
            unset( $locations[ $loc_key ] );
            $changed = true;
        }
    }
    if ( $changed ) {
        set_theme_mod( 'nav_menu_locations', $locations );
    }

    // Clean up map ovSlug references pointing to the deleted chapter.
    $map_data = get_option( 'gk_kreiskarte_data' );
    if ( is_array( $map_data ) && ! empty( $map_data['municipalities'] ) ) {
        $map_dirty = false;
        foreach ( $map_data['municipalities'] as &$muni ) {
            if ( is_array( $muni ) && isset( $muni['ovSlug'] ) && $muni['ovSlug'] === $term->slug ) {
                unset( $muni['ovSlug'] );
                $map_dirty = true;
            }
        }
        unset( $muni );
        if ( $map_dirty ) {
            update_option( 'gk_kreiskarte_data', $map_data, false );
        }
    }

    wp_delete_term( $term_id, 'gk_zuordnung' );
    if ( function_exists( 'gk_ov_subpage_paths_invalidate' ) ) {
        gk_ov_subpage_paths_invalidate();
    }

    wp_safe_redirect( admin_url( 'admin.php?page=gk-settings&message=deleted' ) );
    exit;
}
add_action( 'admin_init', 'gk_ortsverband_handle_delete' );

/**
 * Protect the root "kreisverband" term from accidental slug rename or deletion.
 *
 * @param array  $data     Term data to be updated.
 * @param int    $term_id  Term ID.
 * @param string $taxonomy Taxonomy slug.
 * @return array
 */
function gk_protect_root_term_slug( $data, $term_id, $taxonomy ) {
    if ( 'gk_zuordnung' !== $taxonomy ) {
        return $data;
    }
    $existing = get_term( $term_id, 'gk_zuordnung' );
    if ( $existing instanceof WP_Term && 'kreisverband' === $existing->slug ) {
        $data['slug'] = 'kreisverband';
    }
    return $data;
}
add_filter( 'wp_update_term_data', 'gk_protect_root_term_slug', 10, 3 );

/**
 * Main settings page: KV setup at top, then Ortsverbände list.
 */
function gk_settings_main_page() {
    if ( ! gk_current_user_is_admin() ) {
        return;
    }

    // Load variant settings files for render callbacks.
    gk_load_variant_settings_files();

    $hp               = get_option( 'gk_homepage', array() );
    $all_variant_data = $hp['variants'] ?? array();
    gk_ov_settings_notice();
    ?>
    <div class="wrap">
        <h1>Verband</h1>
        <p><a href="<?php echo esc_url( admin_url( 'admin.php?page=gk-setup' ) ); ?>">Verbandsebenen und Stammdaten ändern</a></p>

        <!-- ── KV Setup: Startseite ──────────────────────── -->
        <form method="post" action="options.php">
            <?php settings_fields( 'gk_settings' ); ?>

            <h2>Startseite</h2>
            <input type="hidden" name="gk_homepage[home_variant]" value="neue-energie" />

            <?php
            $variant_data = $all_variant_data['neue-energie'] ?? array();
            if ( function_exists( 'gk_home_neue_energie_render' ) ) {
                gk_home_neue_energie_render( $variant_data );
            }
            ?>

            <hr />

            <!-- ── Spenden ────────────────────────────────────── -->
            <?php
            if ( function_exists( 'gk_donation_settings_section' ) ) {
                gk_donation_settings_section();
            }
            ?>

            <?php submit_button( 'Speichern' ); ?>
        </form>

        <hr />

        <!-- ── Gliederungen (mehrstufiger Baum) ─────────────── -->
        <?php
        $flat_nodes = function_exists( 'gk_get_flat_node_tree' )
            ? gk_get_flat_node_tree(
                0,
                array(
                    'include_root'       => false,
                    'include_event_only' => true,
                )
            )
            : array();
        ?>
        <h2 class="wp-heading-inline"><?php echo esc_html( gk_association_label( 'secondary', 'plural' ) . ' & Untergliederungen' ); ?></h2>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=gk-settings&action=edit&term_id=0' ) ); ?>" class="page-title-action"><?php echo esc_html( gk_association_label( 'secondary' ) . ' hinzufügen' ); ?></a>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=kreiskarte-generator' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Karte & Gebiete bearbeiten', 'neurg-kreisverband' ); ?></a>
        <hr class="wp-header-end" />

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th style="width:28%;">Gliederung</th>
                    <th style="width:14%;">Ebene</th>
                    <th style="width:12%;">Typ</th>
                    <th style="width:18%;">Startseite</th>
                    <th style="width:8%;">Inhalte</th>
                    <th style="width:20%;">Aktionen</th>
                </tr>
            </thead>
            <tbody>
            <?php if ( empty( $flat_nodes ) ) : ?>
                <tr><td colspan="6"><?php echo esc_html( 'Noch keine ' . gk_association_label( 'secondary', 'plural' ) . ' angelegt.' ); ?></td></tr>
				<?php
            else :
				foreach ( $flat_nodes as $node ) :
					$term          = $node['term'];
					$depth         = (int) $node['depth'];
					$level_label   = $node['level']['singular'] ?? gk_association_label( 'secondary' );
					$type          = gk_get_ov_type( $term->term_id );
					$is_event_only = gk_is_event_only_term( $term->term_id );
					$homepage_id   = gk_get_ov_homepage_id( $term->term_id );
					$homepage      = $homepage_id ? get_post( $homepage_id ) : null;
					$public_url    = function_exists( 'gk_get_node_public_url' ) ? gk_get_node_public_url( $term->term_id ) : gk_get_ov_url( $term->term_id );
					$edit_url      = admin_url( 'admin.php?page=gk-settings&action=edit&term_id=' . $term->term_id );
					$home_edit_url = admin_url( 'admin.php?page=gk-ov-home&ov=' . $term->term_id );
					$map_url       = admin_url( 'admin.php?page=kreiskarte-generator&term_id=' . $term->term_id );
					$add_child_url = admin_url( 'admin.php?page=gk-settings&action=edit&term_id=0&parent_id=' . $term->term_id );
					$delete_url    = admin_url( 'admin.php?page=gk-settings&action=delete&term_id=' . $term->term_id );

					$type_labels = array(
						'ov'         => $level_label,
						'ortsgruppe' => 'Ortsgruppe',
						'werbung'    => 'Werbeseite',
					);
					$pad_px      = max( 0, $depth - 1 ) * 20;
					?>
                <tr>
                    <td style="padding-left:<?php echo esc_attr( 10 + $pad_px ); ?>px;">
                        <?php if ( $depth > 1 ) : ?>
                            <span aria-hidden="true" style="color:#646970;">&#8627; </span>
                        <?php endif; ?>
                        <a href="<?php echo esc_url( $edit_url ); ?>"><strong><?php echo esc_html( $term->name ); ?></strong></a>
                        <?php if ( $is_event_only ) : ?>
                            <span style="display:inline-block;margin-left:6px;padding:1px 6px;border-radius:3px;background:#f0f0f1;font-size:11px;color:#50575e;">Nur Termine</span>
                        <?php endif; ?>
                        <div style="font-size:11px;color:#646970;"><code><?php echo esc_html( $term->slug ); ?></code></div>
                    </td>
                    <td>
                        <span style="display:inline-block;padding:2px 8px;border-radius:12px;background:#e6f4ea;color:#005538;font-size:12px;font-weight:600;"><?php echo esc_html( $level_label ); ?></span>
                    </td>
                    <td><?php echo esc_html( $type_labels[ $type ] ?? $type ); ?></td>
                    <td>
                        <?php if ( $homepage ) : ?>
                            <a href="<?php echo esc_url( get_edit_post_link( $homepage_id ) ); ?>"><?php echo esc_html( $homepage->post_title ); ?></a>
                            <?php if ( $public_url ) : ?>
                                <br><a href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener noreferrer" style="font-size:12px;">Ansehen &#8599;</a>
                            <?php endif; ?>
                        <?php elseif ( $public_url ) : ?>
                            <a href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener noreferrer">Extern &#8599;</a>
                        <?php else : ?>
                            &mdash;
                        <?php endif; ?>
                    </td>
                    <td><?php echo esc_html( $term->count ); ?></td>
                    <td>
                        <a href="<?php echo esc_url( $edit_url ); ?>">Bearbeiten</a>
                        <?php if ( ! $is_event_only ) : ?>
                            | <a href="<?php echo esc_url( $home_edit_url ); ?>">Startseite</a>
                            | <a href="<?php echo esc_url( $map_url ); ?>">Karte</a>
                            | <a href="<?php echo esc_url( $add_child_url ); ?>">+ Untergliederung</a>
                        <?php endif; ?>
                        | <a href="<?php echo esc_url( $delete_url ); ?>" style="color:#b32d2e;">L&ouml;schen</a>
                    </td>
                </tr>
					<?php
            endforeach;
endif;
			?>
            </tbody>
        </table>
    </div>

    <?php gk_render_settings_media_picker(); ?>
    <?php
}

/** Render the shared image picker used by KV settings and OV edit forms. */
function gk_render_settings_media_picker() {
    // phpcs:ignore WordPress.WP.Capabilities.Unknown -- Theme settings capability is registered in roles.php.
    if ( ! current_user_can( 'gk_manage_ov' ) || ! current_user_can( 'upload_files' ) ) {
        return;
    }
    ?>
    <script>
    jQuery(function($) {
        // ── Generic media picker ──
        var mediaFrames = {};
        $(document).on('click', '.gk-media-pick', function(e) {
            e.preventDefault();
            if (!window.wp || !wp.media) return;
            var target = $(this).data('target');
            if (mediaFrames[target]) { mediaFrames[target].open(); return; }
            mediaFrames[target] = wp.media({
                title: 'Bild waehlen',
                button: { text: 'Bild verwenden' },
                multiple: false,
                library: { type: 'image' }
            });
            mediaFrames[target].on('select', function() {
                var att = mediaFrames[target].state().get('selection').first().toJSON();
                $('#' + target).val(att.id);
                var src = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
                $('.gk-media-preview[data-target="' + target + '"]').html(
                    $('<img>', { src: src, alt: att.alt || '', style: 'max-width:300px;height:auto;' })
                );
                var $pick = $('.gk-media-pick[data-target="' + target + '"]');
                if (!$pick.next('.gk-media-remove').length) {
                    $pick.after(' <button type="button" class="button gk-media-remove" data-target="' + target + '">Entfernen</button>');
                }
            });
            mediaFrames[target].open();
        });
        $(document).on('click', '.gk-media-remove', function() {
            var target = $(this).data('target');
            $('#' + target).val('');
            $('.gk-media-preview[data-target="' + target + '"]').empty();
            $(this).remove();
        });

        // ── Remove row ──
        $(document).on('click', '.gk-remove-row', function() {
            $(this).closest('tr').remove();
        });
    });
    </script>

    <style>
    .gk-media-preview { margin-bottom: 8px; }
    .gk-media-preview img { max-width: 300px; height: auto; border-radius: 4px; }
    </style>
    <?php
}

/**
 * Edit page: add/edit an OV zuordnung term with all meta.
 *
 * Admins see all fields. OV-Admins only see contact fields.
 */
function gk_ortsverband_edit_page() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view/filter parameter; no state changes occur here and write handlers check their own nonce.
    $term_id = absint( $_GET['term_id'] ?? 0 );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only prefill for new child chapter creation.
    $prefill_parent = absint( $_GET['parent_id'] ?? 0 );
    $term           = $term_id ? get_term( $term_id, 'gk_zuordnung' ) : null;
    $is_new         = ! $term || is_wp_error( $term );
    $is_admin       = gk_current_user_is_admin();

    $name       = $is_new ? '' : $term->name;
    $slug       = $is_new ? '' : $term->slug;
    $type       = $is_new ? 'ov' : gk_get_ov_type( $term_id );
    $homepage   = $is_new ? 0 : gk_get_ov_homepage_id( $term_id );
    $header     = $is_new ? '' : get_term_meta( $term_id, '_gk_ov_header', true );
    $contact    = $is_new ? array() : gk_get_ov_contact( $term_id );
    $hp         = $is_new ? array() : gk_get_ov_homepage_options( $term_id );
    $parent_id  = $is_new ? $prefill_parent : (int) $term->parent;
    $level_type = $is_new ? '' : (string) get_term_meta( $term_id, '_gk_level_type', true );
    $node_label = $is_new
        ? ( $parent_id && function_exists( 'gk_get_child_level_label' ) ? gk_get_child_level_label( $parent_id ) : gk_association_label( 'secondary' ) )
        : ( function_exists( 'gk_get_node_label' ) ? gk_get_node_label( $term_id ) : gk_association_label( 'secondary' ) );

    $title = $is_new ? $node_label . ' hinzufügen' : ( $is_admin ? $name . ' bearbeiten' : $name );
    ?>
    <div class="wrap">
        <h1><?php echo esc_html( $title ); ?></h1>

        <?php
        if ( ! $is_new ) {
            gk_render_chapter_workspace_tabs( $term_id, 'settings' );
        }
        gk_ov_settings_notice();
        ?>

        <form method="post" action="">
            <?php wp_nonce_field( 'gk_ov_save', 'gk_ov_save_nonce' ); ?>
            <input type="hidden" name="term_id" value="<?php echo esc_attr( $term_id ); ?>" />
            <?php if ( ! $is_admin ) : ?>
                <input type="hidden" name="ov_name" value="<?php echo esc_attr( $name ); ?>" />
            <?php endif; ?>

            <?php if ( $is_admin ) : ?>
            <table class="form-table">
                <tr>
                    <th><label for="ov_name">Name</label></th>
                    <td><input type="text" name="ov_name" id="ov_name" value="<?php echo esc_attr( $name ); ?>" class="regular-text" required /></td>
                </tr>
                <tr>
                    <th><label for="ov_parent_id"><?php esc_html_e( 'Übergeordnete Gliederung', 'neurg-kreisverband' ); ?></label></th>
                    <td>
                        <?php
                        $root_term     = function_exists( 'gk_get_root_term' ) ? gk_get_root_term() : null;
                        $root_id       = $root_term ? (int) $root_term->term_id : 0;
                        $excluded_ids  = $is_new ? array() : ( function_exists( 'gk_get_node_descendant_ids' ) ? gk_get_node_descendant_ids( $term_id, true, array( 'include_event_only' => true ) ) : array( $term_id ) );
                        $parent_nodes  = function_exists( 'gk_get_flat_node_tree' ) ? gk_get_flat_node_tree(
                            0,
                            array(
                                'include_root'       => false,
                                'include_event_only' => false,
                            )
                        ) : array();
                        $sel_parent_id = ( $parent_id && $parent_id !== $root_id ) ? $parent_id : 0;
                        ?>
                        <select name="ov_parent_id" id="ov_parent_id">
                            <option value="0" <?php selected( $sel_parent_id, 0 ); ?>>
                                <?php echo esc_html( gk_association_label( 'primary' ) . ' (oberste Ebene)' ); ?>
                            </option>
                            <?php
                            foreach ( $parent_nodes as $pnode ) :
                                $pid = (int) $pnode['term']->term_id;
                                if ( in_array( $pid, $excluded_ids, true ) ) {
                                    continue;
                                }
                                ?>
                                <option value="<?php echo esc_attr( $pid ); ?>" <?php selected( $sel_parent_id, $pid ); ?>>
                                    <?php echo esc_html( $pnode['indent'] . $pnode['term']->name . ' (' . ( $pnode['level']['singular'] ?? '' ) . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e( 'Hier lässt sich diese Gliederung beliebig tief unter einer anderen Gliederung einordnen (z. B. Landesverband → Bezirksverband → Kreisverband → Ortsverband → AG).', 'neurg-kreisverband' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ov_level_type"><?php esc_html_e( 'Ebene / Bezeichnung', 'neurg-kreisverband' ); ?></label></th>
                    <td>
                        <select name="ov_level_type" id="ov_level_type">
                            <option value="" <?php selected( $level_type, '' ); ?>>
                                <?php esc_html_e( '— Standard für diese Hierarchie-Ebene —', 'neurg-kreisverband' ); ?>
                            </option>
                            <?php
                            $assoc_types = function_exists( 'gk_association_types' ) ? gk_association_types() : array();
                            foreach ( $assoc_types as $tkey => $tinfo ) :
                                if ( 'custom' === $tkey ) {
                                    continue;
                                }
                                ?>
                                <option value="<?php echo esc_attr( $tkey ); ?>" <?php selected( $level_type, $tkey ); ?>>
                                    <?php echo esc_html( $tinfo['singular'] . ' (' . $tinfo['abbreviation'] . ')' ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e( 'Optional überschreiben, z. B. wenn auf derselben Ebene neben Ortsverbänden auch Arbeitsgruppen oder Basisgruppen stehen.', 'neurg-kreisverband' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ov_slug">Slug</label></th>
                    <td><input type="text" name="ov_slug" id="ov_slug" value="<?php echo esc_attr( $slug ); ?>" class="regular-text" />
                    <p class="description">URL-Slug. Leer erzeugt automatisch einen passenden Slug. Bei bestehenden Einträgen möglichst unverändert lassen.</p></td>
                </tr>
                <tr>
                    <th>Verwendung</th>
                    <td><label><input type="checkbox" name="ov_event_only" value="1" <?php checked( gk_is_event_only_term( $term_id ) ); ?> /> Nur Termine</label>
                    <p class="description">Nur in der Terminverwaltung verwenden. Kein eigener Bereich für Seiten, Beiträge, Personen, Medien oder Menüs. Kartenlinks bleiben unverändert.</p></td>
                </tr>
                <tr>
                    <th>Typ</th>
                    <td>
                        <?php
                        $types = array(
                            'ov'         => array( $node_label, 'Eigener redaktioneller Bereich' ),
                            'ortsgruppe' => array( 'Ortsgruppe', 'Aktive Mitglieder vor Ort, kein eigener Verband' ),
                            'werbung'    => array( 'Werbeseite', 'Einladung zum Mitmachen und zur Gründung einer lokalen Gruppe' ),
                        );
                        foreach ( $types as $value => $info ) :
							?>
                        <label style="display:block; margin:4px 0;">
                            <input type="radio" name="ov_type" value="<?php echo esc_attr( $value ); ?>" <?php checked( $type, $value ); ?> />
                            <strong><?php echo esc_html( $info[0] ); ?></strong> &mdash; <?php echo esc_html( $info[1] ); ?>
                        </label>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <tr>
                    <th><label for="ov_homepage_id">Startseite</label></th>
                    <td>
                        <?php
                        wp_dropdown_pages(
                            array(
								'name'              => 'ov_homepage_id',
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its option values, labels and attributes; selected is a numeric page ID.
								'selected'          => $homepage,
								'show_option_none'  => '&mdash; Keine Startseite &mdash;',
								'option_none_value' => 0,
                            )
                        );
                        ?>
                        <?php if ( ! $homepage ) : ?>
                        <p style="margin-top:8px;">
                            <label>
                                <input type="checkbox" name="ov_auto_provision" value="1" <?php checked( $is_new ); ?> />
                                <strong><?php esc_html_e( 'Startseite & eigenes Bereichsmenü automatisch anlegen', 'neurg-kreisverband' ); ?></strong>
                            </label>
                        </p>
                        <?php endif; ?>
                        <p class="description">Die Startseite dieser Untergliederung (wird automatisch unterhalb der übergeordneten Gliederung einsortiert und vor versehentlichem Löschen geschützt).</p>
                    </td>
                </tr>
            </table>
            <?php endif; ?>

            <h2>Header</h2>
            <table class="form-table">
                <tr>
                    <th><label for="ov_header">Header-Text</label></th>
                    <td>
                        <input type="text" name="ov_header" id="ov_header" value="<?php echo esc_attr( $header ); ?>" class="regular-text" />
                        <p class="description">Anzeigename im Header der Website (z.B. &bdquo;Gr&uuml;ne Musterort&ldquo;). Wenn leer, wird der Name verwendet.</p>
                    </td>
                </tr>
            </table>

            <?php if ( ! $is_new ) : ?>
            <h2>Startseite</h2>
            <table class="form-table">
                <tr>
                    <th><label for="ov_landing_mode">Hero-Modus</label></th>
                    <td>
                        <select name="ov_hp[landing_mode]" id="ov_landing_mode">
                            <?php
                            $modes        = array(
                                'standard'    => 'Standard (Bild + Titel)',
                                'election'    => 'Wahl (Countdown)',
                                'candidate'   => 'Kandidat:in (Portrait)',
                                'news'        => 'Aktueller Beitrag',
                                'fundraising' => 'Spendenkampagne',
                                'minimal'     => 'Minimal (nur Titel)',
                            );
                            $current_mode = $hp['landing_mode'] ?? 'standard';
                            foreach ( $modes as $val => $label ) :
								?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $current_mode, $val ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
            </table>

            <!-- Standard fields -->
            <div class="gk-mode-fields" data-mode="standard election news fundraising">
                <table class="form-table">
                    <tr>
                        <th><label for="ov_hero_title">Hero-Titel</label></th>
                        <td>
                            <input type="text" name="ov_hp[hero_title]" id="ov_hero_title" value="<?php echo esc_attr( $hp['hero_title'] ?? '' ); ?>" class="regular-text" />
                            <p class="description">Wenn leer, wird der Seitentitel verwendet.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="ov_hero_subtitle">Untertitel</label></th>
                        <td>
                            <input type="text" name="ov_hp[hero_subtitle]" id="ov_hero_subtitle" value="<?php echo esc_attr( $hp['hero_subtitle'] ?? '' ); ?>" class="large-text" aria-describedby="ov_hero_subtitle_help" />
                            <p class="description" id="ov_hero_subtitle_help">Optionaler kurzer Text im Einstiegsbereich. Leer lassen, wenn dort nur der Titel stehen soll. Der Seiteninhalt erscheint separat darunter.</p>
                        </td>
                    </tr>
                    <tr>
                        <th>Hero-Bild</th>
                        <td>
                            <div class="gk-media-preview" data-target="ov_hero_image">
                                <?php
                                if ( ! empty( $hp['hero_image'] ) ) :
                                    echo wp_get_attachment_image( (int) $hp['hero_image'], 'medium', false, array( 'style' => 'max-width:300px;height:auto;' ) );
                                endif;
                                ?>
                            </div>
                            <input type="hidden" name="ov_hp[hero_image]" id="ov_hero_image" value="<?php echo esc_attr( $hp['hero_image'] ?? '' ); ?>" class="gk-media-value" />
                            <button type="button" class="button gk-media-pick" data-target="ov_hero_image">Bild w&auml;hlen</button>
                            <?php if ( ! empty( $hp['hero_image'] ) ) : ?>
                                <button type="button" class="button gk-media-remove" data-target="ov_hero_image">Entfernen</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="ov_cta_label">CTA-Button</label></th>
                        <td>
                            <input type="text" name="ov_hp[cta_label]" id="ov_cta_label" value="<?php echo esc_attr( $hp['cta_label'] ?? '' ); ?>" placeholder="Button-Text" style="width:200px" />
                            <input type="url" name="ov_hp[cta_url]" value="<?php echo esc_attr( $hp['cta_url'] ?? '' ); ?>" placeholder="https://..." class="regular-text" />
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Election fields -->
            <div class="gk-mode-fields" data-mode="election">
                <table class="form-table">
                    <tr>
                        <th><label>Wahl-Name</label></th>
                        <td><input type="text" name="ov_hp[election_name]" value="<?php echo esc_attr( $hp['election_name'] ?? '' ); ?>" class="regular-text" placeholder="z.B. Kommunalwahl 2026" /></td>
                    </tr>
                    <tr>
                        <th><label>Wahltag</label></th>
                        <td><input type="date" name="ov_hp[election_date]" value="<?php echo esc_attr( $hp['election_date'] ?? '' ); ?>" /></td>
                    </tr>
                    <tr>
                        <th><label>Slogan</label></th>
                        <td><input type="text" name="ov_hp[election_slogan]" value="<?php echo esc_attr( $hp['election_slogan'] ?? '' ); ?>" class="large-text" /></td>
                    </tr>
                </table>
            </div>

            <!-- Candidate fields -->
            <div class="gk-mode-fields" data-mode="candidate">
                <table class="form-table">
                    <tr>
                        <th><label>Name</label></th>
                        <td><input type="text" name="ov_hp[candidate_name]" value="<?php echo esc_attr( $hp['candidate_name'] ?? '' ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th><label>Position</label></th>
                        <td><input type="text" name="ov_hp[candidate_role]" value="<?php echo esc_attr( $hp['candidate_role'] ?? '' ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th><label>Zitat</label></th>
                        <td><input type="text" name="ov_hp[candidate_quote]" value="<?php echo esc_attr( $hp['candidate_quote'] ?? '' ); ?>" class="large-text" /></td>
                    </tr>
                    <tr>
                        <th>Portrait</th>
                        <td>
                            <div class="gk-media-preview" data-target="ov_candidate_image">
                                <?php
                                if ( ! empty( $hp['candidate_image'] ) ) :
                                    echo wp_get_attachment_image( (int) $hp['candidate_image'], 'medium', false, array( 'style' => 'max-width:200px;height:auto;' ) );
                                endif;
                                ?>
                            </div>
                            <input type="hidden" name="ov_hp[candidate_image]" id="ov_candidate_image" value="<?php echo esc_attr( $hp['candidate_image'] ?? '' ); ?>" class="gk-media-value" />
                            <button type="button" class="button gk-media-pick" data-target="ov_candidate_image">Bild w&auml;hlen</button>
                            <?php if ( ! empty( $hp['candidate_image'] ) ) : ?>
                                <button type="button" class="button gk-media-remove" data-target="ov_candidate_image">Entfernen</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><label>CTA-Button</label></th>
                        <td>
                            <input type="text" name="ov_hp[candidate_cta_label]" value="<?php echo esc_attr( $hp['candidate_cta_label'] ?? '' ); ?>" placeholder="Button-Text" style="width:200px" />
                            <input type="url" name="ov_hp[candidate_cta_url]" value="<?php echo esc_attr( $hp['candidate_cta_url'] ?? '' ); ?>" placeholder="https://..." class="regular-text" />
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Fundraising fields -->
            <div class="gk-mode-fields" data-mode="fundraising">
                <table class="form-table">
                    <tr>
                        <th><label>Spendenziel (&euro;)</label></th>
                        <td><input type="number" name="ov_hp[fundraising_goal]" value="<?php echo esc_attr( $hp['fundraising_goal'] ?? '' ); ?>" style="width:120px" /></td>
                    </tr>
                    <tr>
                        <th><label>Aktueller Stand (&euro;)</label></th>
                        <td><input type="number" name="ov_hp[fundraising_current]" value="<?php echo esc_attr( $hp['fundraising_current'] ?? '' ); ?>" style="width:120px" /></td>
                    </tr>
                </table>
            </div>

            <p><a class="button button-secondary" href="<?php echo esc_url( admin_url( 'admin.php?page=gk-ov-home&ov=' . $term_id ) ); ?>"><?php esc_html_e( 'Startseite gestalten: Reihenfolge, Sichtbarkeit, Aktuelles, Team und Rubriken →', 'neurg-kreisverband' ); ?></a></p>
				<?php if ( ! metadata_exists( 'term', $term_id, '_gk_home_sections' ) ) : ?>
            <!-- Legacy section toggles (shown only before the modern section editor is saved) -->
            <table class="form-table">
                <tr>
                    <th>Bereiche</th>
                    <td>
                        <label style="display:block;margin:4px 0;">
                            <input type="checkbox" name="ov_hp[show_team]" value="1" <?php checked( $hp['show_team'] ?? '1', '1' ); ?> />
                            Team anzeigen
                        </label>
                        <label style="display:block;margin:4px 0;">
                            <input type="checkbox" name="ov_hp[show_aktuelles]" value="1" <?php checked( $hp['show_aktuelles'] ?? '1', '1' ); ?> />
                            Aktuelles anzeigen
                        </label>
                        <label style="display:block;margin:4px 0;">
                            <input type="checkbox" name="ov_hp[show_termine]" value="1" <?php checked( $hp['show_termine'] ?? '1', '1' ); ?> />
                            Termine anzeigen
                        </label>
                        <label style="display:block;margin:4px 0;">
                            <input type="checkbox" name="ov_hp[show_contact]" value="1" <?php checked( $hp['show_contact'] ?? '1', '1' ); ?> />
                            Kontaktdaten anzeigen
                        </label>
                        <label style="display:block;margin:4px 0;">
                            <input type="checkbox" name="ov_hp[show_engage]" value="1" <?php checked( $hp['show_engage'] ?? '1', '1' ); ?> />
                            Engagement-CTAs anzeigen
                        </label>
                    </td>
                </tr>
            </table>
			<?php else : ?>
            <p class="description"><?php esc_html_e( 'Reihenfolge und Sichtbarkeit der Bereiche werden über „Startseite gestalten“ gesteuert.', 'neurg-kreisverband' ); ?></p>
			<?php endif; ?>

            <script>
            jQuery(function($) {
                var $mode = $('#ov_landing_mode');
                function toggleModeFields() {
                    var val = $mode.val();
                    $('.gk-mode-fields').each(function() {
                        var modes = $(this).data('mode').split(' ');
                        $(this).toggle(modes.indexOf(val) !== -1);
                    });
                }
                $mode.on('change', toggleModeFields);
                toggleModeFields();
            });
            </script>
            <?php endif; ?>

            <h2>Kontaktdaten</h2>
            <table class="form-table">
                <tr>
                    <th><label for="ov_contact_www">Website</label></th>
                    <td><input type="url" name="ov_contact_www" id="ov_contact_www" value="<?php echo esc_attr( $contact['www'] ?? '' ); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_email"><?php esc_html_e( 'Öffentliche Kontakt-E-Mail', 'neurg-kreisverband' ); ?></label></th>
                    <td><input type="email" name="ov_contact_email" id="ov_contact_email" value="<?php echo esc_attr( $contact['email'] ?? '' ); ?>" class="regular-text" aria-describedby="ov_contact_email_help" /><p id="ov_contact_email_help" class="description"><?php esc_html_e( 'Diese Adresse wird öffentlich angezeigt. Keine Zugangsdaten eintragen; hier wird kein Postfach angelegt.', 'neurg-kreisverband' ); ?></p></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_telefon">Telefon</label></th>
                    <td><input type="text" name="ov_contact_telefon" id="ov_contact_telefon" value="<?php echo esc_attr( $contact['telefon'] ?? '' ); ?>" class="regular-text" /></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_anschrift">Anschrift</label></th>
                    <td><textarea name="ov_contact_anschrift" id="ov_contact_anschrift" rows="3" cols="50"><?php echo esc_textarea( $contact['anschrift'] ?? '' ); ?></textarea></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_insta">Instagram</label></th>
                    <td><input type="text" name="ov_contact_insta" id="ov_contact_insta" value="<?php echo esc_attr( $contact['insta'] ?? '' ); ?>" class="regular-text" /><br><span class="description">URL oder Username</span></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_facebook">Facebook</label></th>
                    <td><input type="text" name="ov_contact_facebook" id="ov_contact_facebook" value="<?php echo esc_attr( $contact['facebook'] ?? '' ); ?>" class="regular-text" /><br><span class="description">URL oder Username</span></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_twitter">X</label></th>
                    <td><input type="text" name="ov_contact_twitter" id="ov_contact_twitter" value="<?php echo esc_attr( $contact['twitter'] ?? '' ); ?>" class="regular-text" /><br><span class="description">URL oder Username</span></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_tiktok">TikTok</label></th>
                    <td><input type="text" name="ov_contact_tiktok" id="ov_contact_tiktok" value="<?php echo esc_attr( $contact['tiktok'] ?? '' ); ?>" class="regular-text" /><br><span class="description">URL oder Username</span></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_threads">Threads</label></th>
                    <td><input type="text" name="ov_contact_threads" id="ov_contact_threads" value="<?php echo esc_attr( $contact['threads'] ?? '' ); ?>" class="regular-text" /><br><span class="description">URL oder Username</span></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_mastodon">Mastodon</label></th>
                    <td><input type="text" name="ov_contact_mastodon" id="ov_contact_mastodon" value="<?php echo esc_attr( $contact['mastodon'] ?? '' ); ?>" class="regular-text" /><br><span class="description">URL oder @user@instanz</span></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_bluesky">Bluesky</label></th>
                    <td><input type="text" name="ov_contact_bluesky" id="ov_contact_bluesky" value="<?php echo esc_attr( $contact['bluesky'] ?? '' ); ?>" class="regular-text" /><br><span class="description">URL oder Benutzername</span></td>
                </tr>
                <tr>
                    <th><label for="ov_contact_youtube">YouTube</label></th>
                    <td><input type="text" name="ov_contact_youtube" id="ov_contact_youtube" value="<?php echo esc_attr( $contact['youtube'] ?? '' ); ?>" class="regular-text" /><br><span class="description">URL oder Kanalname</span></td>
                </tr>
            </table>

            <?php if ( ! $is_new ) : ?>
            <h2>Impressum &amp; Datenschutz</h2>
                <?php
                $legal_dropdown_extra = array();
                if ( ! $is_admin ) {
                    $scoped_pages = get_posts(
                        array(
                            'post_type'      => 'page',
                            'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
                            // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded legal-page selector for a single chapter.
                            'posts_per_page' => 200,
                            'fields'         => 'ids',
                            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Scope legal page selector for OV admins.
                            'tax_query'      => array(
                                array(
                                    'taxonomy'         => 'gk_zuordnung',
                                    'field'            => 'term_id',
                                    'terms'            => array( $term_id ),
                                    'include_children' => false,
                                ),
                            ),
                        )
                    );
                    $legal_dropdown_extra['include'] = ! empty( $scoped_pages ) ? $scoped_pages : array( -1 );
                }
                ?>
            <table class="form-table">
                <tr>
                    <th><label for="ov_impressum_page">Impressum</label></th>
                    <td>
                        <?php
                        $ov_impressum = (int) get_term_meta( $term_id, '_gk_impressum_page', true );
                        $imp_args     = array_merge(
                            array(
                                'name'              => 'ov_impressum_page',
                                'id'                => 'ov_impressum_page',
                                'selected'          => $ov_impressum,
                                'show_option_none'  => '&mdash; Impressum des Hauptverbands verwenden &mdash;',
                                'option_none_value' => 0,
                            ),
                            $legal_dropdown_extra
                        );
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its own HTML output.
                        wp_dropdown_pages( $imp_args );
                        ?>
                        <p class="description">Veröffentlichte eigene Impressum-Seite wählen oder bewusst „Impressum des Hauptverbands verwenden“ auswählen. Nicht veröffentlichte Seiten fallen auf die Seite des Hauptverbands zurück.</p>
                    </td>
                </tr>
                <tr>
                    <th><label for="ov_datenschutz_page">Datenschutz</label></th>
                    <td>
                        <?php
                        $ov_datenschutz = (int) get_term_meta( $term_id, '_gk_datenschutz_page', true );
                        $ds_args        = array_merge(
                            array(
                                'name'              => 'ov_datenschutz_page',
                                'id'                => 'ov_datenschutz_page',
                                'selected'          => $ov_datenschutz,
                                'show_option_none'  => '&mdash; Datenschutz des Hauptverbands verwenden &mdash;',
                                'option_none_value' => 0,
                            ),
                            $legal_dropdown_extra
                        );
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_dropdown_pages() escapes its own HTML output.
                        wp_dropdown_pages( $ds_args );
                        ?>
                        <p class="description">Veröffentlichte eigene Datenschutz-Seite wählen oder bewusst „Datenschutz des Hauptverbands verwenden“ auswählen. Nicht veröffentlichte Seiten fallen auf die Seite des Hauptverbands zurück.</p>
                    </td>
                </tr>
            </table>
            <?php endif; ?>

            <?php submit_button( $is_new ? gk_association_label( 'secondary' ) . ' anlegen' : 'Speichern' ); ?>
        </form>
    </div>
    <?php
    gk_render_settings_media_picker();
}

/**
 * Delete confirmation page for an OV.
 */
function gk_ortsverband_delete_page() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view/filter parameter; no state changes occur here and write handlers check their own nonce.
    $term_id = absint( $_GET['term_id'] ?? 0 );
    $term    = get_term( $term_id, 'gk_zuordnung' );

    if ( ! $term || is_wp_error( $term ) || 'kreisverband' === $term->slug ) {
        wp_safe_redirect( admin_url( 'admin.php?page=gk-settings' ) );
        exit;
    }

    $count = gk_get_zuordnung_content_count( $term_id );
    ?>
    <div class="wrap">
        <h1><?php echo esc_html( gk_association_label( 'secondary' ) . ' löschen' ); ?></h1>

        <div class="notice notice-error inline">
            <p><strong><?php echo esc_html( $term->name ); ?></strong> hat
            <strong><?php echo esc_html( $count ); ?> zugeordnete Inhalte</strong>
            (Seiten, Beitr&auml;ge, Personen, Termine, Medien).</p>
            <p style="color:#d63638;font-weight:bold;">
            Beim L&ouml;schen werden alle diese Inhalte in den Papierkorb verschoben!</p>
        </div>

        <form method="post" action="">
            <?php wp_nonce_field( 'gk_ov_delete', 'gk_ov_delete_nonce' ); ?>
            <input type="hidden" name="term_id" value="<?php echo esc_attr( $term_id ); ?>" />
            <p>
                <button type="submit" class="button button-primary" style="background:#d63638;border-color:#d63638;">
                    Ja, Untergliederung und alle Inhalte l&ouml;schen
                </button>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=gk-settings' ) ); ?>" class="button">Abbrechen</a>
            </p>
        </form>
    </div>
    <?php
}

/**
 * Count content items belonging to a zuordnung term.
 *
 * @param int $term_id Term id.
 */
function gk_get_zuordnung_content_count( $term_id ) {
    $related = get_posts(
        array(
			'post_type'      => array( 'post', 'page', 'person', 'gk_event', 'attachment' ),
			'post_status'    => array( 'publish', 'pending', 'draft', 'auto-draft', 'future', 'private', 'inherit' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Required taxonomy/date constraints preserve the configured content scope; WordPress caches these queries.
			'tax_query'      => array(
				array(
					'taxonomy' => 'gk_zuordnung',
					'field'    => 'term_id',
					'terms'    => $term_id,
				),
			),
        )
    );
    return count( $related );
}


// ── Homepage Page Protection ────────────────────────────────────────────────

/**
 * Get all page IDs set as an OV homepage (from zuordnung term meta).
 */
function gk_get_homepage_page_ids() {
    static $ids = null;
    if ( null !== $ids ) {
		return $ids;
    }

    $ids      = array();
    $ov_terms = gk_get_ov_terms();
    foreach ( $ov_terms as $term ) {
        $page_id = gk_get_ov_homepage_id( $term->term_id );
        if ( $page_id ) {
            $ids[ $page_id ] = $term->term_id;
        }
    }
    return $ids;
}

/**
 * Prevent deletion of pages set as an OV homepage.
 *
 * @param array $caps Caps.
 * @param mixed $cap Cap.
 * @param int   $user_id User id.
 * @param array $args Args.
 */
function gk_protect_homepage_pages( $caps, $cap, $user_id, $args ) {
    if ( 'delete_post' !== $cap || empty( $args[0] ) ) {
		return $caps;
    }

    $post = get_post( $args[0] );
    if ( ! $post || 'page' !== $post->post_type ) {
		return $caps;
    }

    $homepages = gk_get_homepage_page_ids();
    if ( isset( $homepages[ $post->ID ] ) ) {
        $caps[] = 'do_not_allow';
    }
    return $caps;
}
add_filter( 'map_meta_cap', 'gk_protect_homepage_pages', 10, 4 );

/**
 * Mark homepage pages in the admin list with "Startseite: OV Name".
 *
 * @param mixed   $states States.
 * @param WP_Post $post Post.
 */
function gk_mark_homepage_in_list( $states, $post ) {
    if ( 'page' !== $post->post_type ) {
		return $states;
    }

    $homepages = gk_get_homepage_page_ids();
    if ( isset( $homepages[ $post->ID ] ) ) {
        $term                  = get_term( $homepages[ $post->ID ], 'gk_zuordnung' );
        $states['gk_homepage'] = sprintf(
            /* translators: %s: name of the KV or OV whose homepage this is. */
            __( 'Startseite: %s', 'neurg-kreisverband' ),
            $term ? $term->name : '?'
        );
    }
    return $states;
}
add_filter( 'display_post_states', 'gk_mark_homepage_in_list', 10, 2 );


// ── Navigation Menus per Zuordnung ──────────────────────────────────────────

/**
 * Register nav menu locations for each zuordnung term.
 * Each gets exactly one header and one footer menu.
 */
function gk_register_zuordnung_nav_menus() {
    $terms = get_terms(
        array(
			'taxonomy'   => 'gk_zuordnung',
			'hide_empty' => false,
        )
    );

    if ( is_wp_error( $terms ) ) {
		return;
    }

    $locations = array();
    foreach ( gk_terms_for_content( $terms ) as $term ) {
        $locations[ 'nav-' . $term->slug ]             = $term->name . ' — Hauptmenü';
        $locations[ 'nav-' . $term->slug . '-footer' ] = $term->name . ' — Footer';
    }

    register_nav_menus( $locations );
}
add_action( 'init', 'gk_register_zuordnung_nav_menus', 20 );

/**
 * Add "Menüs" top-level admin page with zuordnung submenus.
 *
 * Admins see all zuordnungen in the sidebar.
 * OV-Admins see only their own zuordnung.
 */
function gk_menus_admin_page() {
    add_menu_page(
        'Men&uuml;s',
        'Men&uuml;s',
        'edit_theme_options',
        'gk-menus',
        'gk_menus_page_cb',
        'dashicons-menu',
        27
    );

    $is_admin = gk_current_user_is_admin();

    if ( $is_admin ) {
        $nodes = function_exists( 'gk_get_flat_node_tree' )
            ? gk_get_flat_node_tree(
                0,
                array(
                    'include_root'       => true,
                    'include_event_only' => false,
                )
            )
            : array();
        foreach ( $nodes as $node ) {
            $term = $node['term'];
            if ( gk_is_event_only_term( $term->term_id ) ) {
                continue;
            }
            $label = 'kreisverband' === $term->slug ? gk_association_label() : $node['indent'] . $term->name;
            add_submenu_page(
                'gk-menus',
                $term->name . ' — Men&uuml;s',
                $label,
                'edit_theme_options',
                'gk-menus-' . $term->slug,
                'gk_menus_page_cb'
            );
        }
    } else {
        $allowed_ids = function_exists( 'gk_user_allowed_term_ids' ) ? gk_user_allowed_term_ids() : array();
        $nodes       = function_exists( 'gk_get_flat_node_tree' )
            ? gk_get_flat_node_tree(
                0,
                array(
                    'include_root'       => true,
                    'include_event_only' => false,
                )
            )
            : array();
        foreach ( $nodes as $node ) {
            $term = $node['term'];
            if ( is_array( $allowed_ids ) && ! in_array( (int) $term->term_id, $allowed_ids, true ) ) {
                continue;
            }
            if ( gk_is_event_only_term( $term->term_id ) ) {
                continue;
            }
            add_submenu_page(
                'gk-menus',
                $term->name . ' — Men&uuml;s',
                ( is_array( $allowed_ids ) && count( $allowed_ids ) > 1 ) ? $node['indent'] . $term->name : $term->name,
                'edit_theme_options',
                'gk-menus-' . $term->slug,
                'gk_menus_page_cb'
            );
        }
    }

    // WordPress auto-adds a parent duplicate as the first submenu entry.
    // Remove it so only the zuordnung entries remain.
    global $submenu;
    if ( isset( $submenu['gk-menus'][0] ) && 'gk-menus' === $submenu['gk-menus'][0][2] ) {
        unset( $submenu['gk-menus'][0] );
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress admin-menu API exposes submenu through this global for intentional menu customization.
        $submenu['gk-menus'] = array_values( $submenu['gk-menus'] );
    }
}
add_action( 'admin_menu', 'gk_menus_admin_page' );

/**
 * Handle menu location assignments (scoped to one zuordnung).
 */
function gk_menus_handle_save() {
    if ( ! isset( $_POST['gk_menus_nonce'] ) ) {
		return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gk_menus_nonce'] ) ), 'gk_menus_save' ) ) {
		return;
    }
    if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
    }

    $zuordnung_slug = sanitize_key( $_POST['gk_zuordnung_slug'] ?? '' );
    if ( empty( $zuordnung_slug ) ) {
		return;
    }

    // Chapter admin: can only save chapters in their allowed scope.
    if ( ! gk_current_user_is_admin() ) {
        $target_term = get_term_by( 'slug', $zuordnung_slug, 'gk_zuordnung' );
        if ( ! $target_term || ! function_exists( 'gk_user_can_manage_term' ) || ! gk_user_can_manage_term( $target_term->term_id ) ) {
			return;
        }
    }

    $locations         = get_nav_menu_locations();
    $submitted         = isset( $_POST['menu_locations'] ) ? map_deep( (array) wp_unslash( $_POST['menu_locations'] ), 'absint' ) : array();
    $allowed_locations = 'kreisverband' === $zuordnung_slug
        ? array( 'nav-main', 'nav-mobile', 'nav-footer', 'nav-sozial', 'nav-kreisverband', 'nav-kreisverband-footer' )
        : array( 'nav-' . $zuordnung_slug, 'nav-' . $zuordnung_slug . '-footer' );

    foreach ( $submitted as $location => $menu_id ) {
        $location = sanitize_key( $location );
        if ( ! in_array( $location, $allowed_locations, true ) ) {
			continue;
        }
        $locations[ $location ] = absint( $menu_id );
    }

    // Keep nav-mobile synced with nav-main when root main menu is updated via this screen.
    if ( 'kreisverband' === $zuordnung_slug && isset( $submitted['nav-main'] ) && ! isset( $submitted['nav-mobile'] ) ) {
        $locations['nav-mobile'] = absint( $submitted['nav-main'] );
    }

    set_theme_mod( 'nav_menu_locations', $locations );

    wp_safe_redirect( admin_url( 'admin.php?page=gk-menus-' . $zuordnung_slug . '&message=saved' ) );
    exit;
}
add_action( 'admin_init', 'gk_menus_handle_save' );

/**
 * Render the menu management page for a single zuordnung.
 *
 * The parent page (gk-menus) redirects to the first available zuordnung.
 * Sub-pages (gk-menus-{slug}) show the two menu locations for that zuordnung
 * with dropdowns to assign menus and links to the native menu editor.
 */
function gk_menus_page_cb() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view/filter parameter; no state changes occur here and write handlers check their own nonce.
    $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) );

    // Parent page: redirect to the first zuordnung.
    if ( 'gk-menus' === $page ) {
        if ( gk_current_user_is_admin() ) {
            $kv_term = get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );
            if ( $kv_term ) {
                wp_safe_redirect( admin_url( 'admin.php?page=gk-menus-kreisverband' ) );
                exit;
            }
        } else {
            $first_id = gk_user_scope();
            $term     = $first_id ? get_term( $first_id, 'gk_zuordnung' ) : null;
            if ( $term instanceof WP_Term ) {
                wp_safe_redirect( admin_url( 'admin.php?page=gk-menus-' . $term->slug ) );
                exit;
            }
        }
        echo '<div class="wrap"><h1>Men&uuml;s</h1><p>Kein Bereich gefunden.</p></div>';
        return;
    }

    // Extract zuordnung slug from page slug.
    $zuordnung_slug = substr( $page, strlen( 'gk-menus-' ) );
    $term           = get_term_by( 'slug', $zuordnung_slug, 'gk_zuordnung' );

    if ( ! $term ) {
        echo '<div class="wrap"><h1>Men&uuml;s</h1><p>Bereich nicht gefunden.</p></div>';
        return;
    }

    // Scope check for non-admins.
    if ( ! gk_current_user_is_admin() ) {
        if ( ! function_exists( 'gk_user_can_manage_term' ) || ! gk_user_can_manage_term( $term->term_id ) ) {
            wp_die( 'Zugriff verweigert.' );
        }
    }

    $slug_main      = 'kreisverband' === $term->slug ? 'nav-main' : 'nav-' . $term->slug;
    $slug_footer    = 'kreisverband' === $term->slug ? 'nav-footer' : 'nav-' . $term->slug . '-footer';
    $locations      = get_nav_menu_locations();
    $all_menus      = wp_get_nav_menus();
    $main_menu_id   = $locations[ $slug_main ] ?? 0;
    $footer_menu_id = $locations[ $slug_footer ] ?? 0;

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view/filter parameter; no state changes occur here and write handlers check their own nonce.
    if ( isset( $_GET['message'] ) && 'saved' === $_GET['message'] ) {
        echo '<div class="notice notice-success is-dismissible"><p>Men&uuml;s gespeichert.</p></div>';
    }
    ?>
    <div class="wrap">
        <h1><?php echo esc_html( $term->name ); ?> &mdash; Men&uuml;s</h1>
        <?php gk_render_chapter_workspace_tabs( $term->term_id, 'menus' ); ?>

        <form method="post" action="">
            <?php wp_nonce_field( 'gk_menus_save', 'gk_menus_nonce' ); ?>
            <input type="hidden" name="gk_zuordnung_slug" value="<?php echo esc_attr( $term->slug ); ?>" />

            <table class="form-table">
                <tr>
                    <th>Hauptmen&uuml;</th>
                    <td>
                        <select name="menu_locations[<?php echo esc_attr( $slug_main ); ?>]">
                            <option value="0">&mdash; Kein Men&uuml; &mdash;</option>
                            <?php foreach ( $all_menus as $menu ) : ?>
                                <option value="<?php echo esc_attr( $menu->term_id ); ?>" <?php selected( $main_menu_id, $menu->term_id ); ?>>
                                    <?php echo esc_html( $menu->name ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ( $main_menu_id ) : ?>
                            <a href="<?php echo esc_url( admin_url( 'nav-menus.php?action=edit&menu=' . $main_menu_id ) ); ?>" class="button">Bearbeiten</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th>Footer</th>
                    <td>
                        <select name="menu_locations[<?php echo esc_attr( $slug_footer ); ?>]">
                            <option value="0">&mdash; Kein Men&uuml; &mdash;</option>
                            <?php foreach ( $all_menus as $menu ) : ?>
                                <option value="<?php echo esc_attr( $menu->term_id ); ?>" <?php selected( $footer_menu_id, $menu->term_id ); ?>>
                                    <?php echo esc_html( $menu->name ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ( $footer_menu_id ) : ?>
                            <a href="<?php echo esc_url( admin_url( 'nav-menus.php?action=edit&menu=' . $footer_menu_id ) ); ?>" class="button">Bearbeiten</a>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <p>
                <?php submit_button( 'Speichern', 'primary', 'submit', false ); ?>
                <a href="<?php echo esc_url( admin_url( 'nav-menus.php' ) ); ?>" class="button" style="margin-left:8px;">Neues Men&uuml; erstellen</a>
            </p>
        </form>
    </div>
    <?php
}

/**
 * On nav-menus.php, scope visible locations and available content
 * to the current user's zuordnung. Admins see everything.
 */
function gk_scope_nav_menus_for_user() {
    $screen = get_current_screen();
    if ( ! $screen || 'nav-menus' !== $screen->id ) {
		return;
    }
    if ( gk_current_user_is_admin() ) {
		return;
    }

    $allowed_term_ids = function_exists( 'gk_user_allowed_term_ids' ) ? gk_user_allowed_term_ids() : null;
    if ( null === $allowed_term_ids ) {
		return;
    }

    // Scope menu locations strictly to this user's exact allowed chapters (no prefix-collision IDOR).
    global $_wp_registered_nav_menus;
    $allowed_locations = array();
    foreach ( $allowed_term_ids as $tid ) {
        $t = get_term( $tid, 'gk_zuordnung' );
        if ( $t instanceof WP_Term ) {
            $allowed_locations[] = 'nav-' . $t->slug;
            $allowed_locations[] = 'nav-' . $t->slug . '-footer';
        }
    }
    foreach ( array_keys( $_wp_registered_nav_menus ) as $location ) {
        if ( ! in_array( $location, $allowed_locations, true ) ) {
            unset( $_wp_registered_nav_menus[ $location ] );
        }
    }

    // Scope the "add items" meta boxes (Pages, Posts, etc.) to this user's allowed chapters.
    add_filter(
        'pre_get_posts',
        function ( $query ) use ( $allowed_term_ids ) {
			// Only filter front-facing post type queries used by nav menu meta boxes.
			$post_type = $query->get( 'post_type' );
			if ( empty( $post_type ) ) {
				return;
			}

			// Skip nav_menu_item queries (those are the menu items themselves).
			$types = (array) $post_type;
			if ( in_array( 'nav_menu_item', $types, true ) ) {
				return;
			}

			$query->set(
                'tax_query',
                array(
					array(
						'taxonomy'         => 'gk_zuordnung',
						'field'            => 'term_id',
						'terms'            => ! empty( $allowed_term_ids ) ? $allowed_term_ids : array( -1 ),
						'include_children' => false,
					),
                )
			);
		}
    );

    // Scope the menu selector dropdown strictly to menus assigned to this exact zuordnung.
    $locations   = get_nav_menu_locations();
    $allowed_ids = array();
    foreach ( $allowed_locations as $loc ) {
        if ( ! empty( $locations[ $loc ] ) ) {
            $allowed_ids[] = (int) $locations[ $loc ];
        }
    }
    $allowed_ids = array_values( array_unique( $allowed_ids ) );

    add_filter(
        'wp_get_nav_menus',
        function ( $menus ) use ( $allowed_ids ) {
			return array_values(
                array_filter(
                    $menus,
                    function ( $menu ) use ( $allowed_ids ) {
                        return in_array( (int) $menu->term_id, $allowed_ids, true );
                    }
                )
			);
		}
    );
}
add_action( 'current_screen', 'gk_scope_nav_menus_for_user' );


// ── Security: Block user enumeration cleanly (without breaking REST API) ─────

/**
 * Block frontend ?author=N enumeration queries while preserving REST & admin requests.
 */
function gk_block_author_enum_frontend() {
    if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
        return;
    }
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only security check on public query param.
    $author_param = isset( $_GET['author'] ) ? sanitize_text_field( wp_unslash( $_GET['author'] ) ) : '';
    if ( '' !== $author_param && is_numeric( $author_param ) ) {
        wp_safe_redirect( home_url( '/' ), 301 );
        exit;
    }
}
add_action( 'template_redirect', 'gk_block_author_enum_frontend', 1 );

/**
 * Prevent canonical redirect from revealing author login slugs on ?author=N.
 *
 * @param string|false $redirect Proposed redirect URL.
 * @param string       $request  Requested URL.
 * @return string|false
 */
function gk_block_enum( $redirect, $request ) {
    if ( preg_match( '/[?&]author=[0-9]+/i', (string) $request ) ) {
        return false;
    }
    return $redirect;
}
add_filter( 'redirect_canonical', 'gk_block_enum', 10, 2 );

/**
 * Restrict unauthenticated /wp/v2/users enumeration via REST API.
 *
 * @param array $endpoints Registered REST endpoints.
 * @return array
 */
function gk_restrict_rest_users_endpoint( $endpoints ) {
    if ( ! is_user_logged_in() ) {
        unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
    }
    return $endpoints;
}
add_filter( 'rest_endpoints', 'gk_restrict_rest_users_endpoint' );

/**
 * Remove user archives from WordPress XML sitemaps to avoid exposing login slugs.
 *
 * @param WP_Sitemaps_Provider $provider Sitemap provider.
 * @param string               $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function gk_disable_users_sitemap( $provider, $name ) {
    return 'users' === $name ? false : $provider;
}
add_filter( 'wp_sitemaps_add_provider', 'gk_disable_users_sitemap', 10, 2 );


// ── Editor: Custom MCE styles ────────────────────────────────────────────────

add_filter( 'mce_buttons_2', 'gk_mce_buttons' );
/**
 * Mce buttons.
 *
 * @param mixed $buttons Buttons.
 */
function gk_mce_buttons( $buttons ) {
    array_unshift( $buttons, 'styleselect' );
    return $buttons;
}

add_filter( 'tiny_mce_before_init', 'gk_mce_custom_styles' );
/**
 * Mce custom styles.
 *
 * @param mixed $init_array Init array.
 */
function gk_mce_custom_styles( $init_array ) {
    $style_formats               = array(
        array(
            'title'   => 'Absatz Einleitung',
            'block'   => 'p',
            'classes' => 'intro',
            'wrapper' => false,
        ),
        array(
            'title'   => 'Link - Button',
            'block'   => 'span',
            'classes' => 'button',
            'wrapper' => true,
        ),
        array(
            'title'   => 'Überschrift - Kontrast',
            'block'   => 'span',
            'classes' => 'kontrast',
            'wrapper' => true,
        ),
    );
    $init_array['style_formats'] = wp_json_encode( $style_formats );
    return $init_array;
}


// ── Disable comments completely ──────────────────────────────────────────────

add_action( 'admin_init', 'gk_disable_comments_support' );
/**
 * Disable comments support.
 */
function gk_disable_comments_support() {
    foreach ( get_post_types() as $post_type ) {
        if ( post_type_supports( $post_type, 'comments' ) ) {
            remove_post_type_support( $post_type, 'comments' );
            remove_post_type_support( $post_type, 'trackbacks' );
        }
    }
}

add_action( 'admin_menu', 'gk_disable_comments_menu' );
/**
 * Disable comments menu.
 */
function gk_disable_comments_menu() {
    remove_menu_page( 'edit-comments.php' );
}

add_action( 'wp_before_admin_bar_render', 'gk_disable_comments_adminbar' );
/**
 * Disable comments adminbar.
 */
function gk_disable_comments_adminbar() {
    global $wp_admin_bar;
    $wp_admin_bar->remove_menu( 'comments' );
}

add_filter( 'comments_array', 'gk_hide_existing_comments', 10, 2 );
/**
 * Hide existing comments.
 */
function gk_hide_existing_comments() {
    return array();
}


// ── Admin Menu Order ───────────────────────────────────────────────────────

add_filter( 'custom_menu_order', '__return_true' );
add_filter( 'menu_order', 'gk_custom_menu_order' );

/**
 * Custom menu order.
 *
 * @param mixed $menu_order Menu order.
 */
function gk_custom_menu_order( $menu_order ) {
    $preferred = array(
        'index.php',                    // Dashboard.
        'separator1',
        'gk-menus',                     // Menüs.
        'edit.php?post_type=page',      // Pages.
        'edit.php',                     // Posts.
        'edit.php?post_type=gk_event',  // Events.
        'edit.php?post_type=person',    // Personen.
        'gk-settings',                  // Verband.
        'upload.php',                   // Media.
        'separator2',
    );

    // Items in $preferred come first in given order; everything else follows.
    $ordered   = array();
    $remaining = array();

    foreach ( $preferred as $item ) {
        if ( in_array( $item, $menu_order, true ) ) {
            $ordered[] = $item;
        }
    }

    foreach ( $menu_order as $item ) {
        if ( ! in_array( $item, $ordered, true ) ) {
            $remaining[] = $item;
        }
    }

    return array_merge( $ordered, $remaining );
}

// ── Multi-User & Subtree Chapter Assignment UI (User Profile / New User) ────

/**
 * Render chapter scope assignment fields on user creation and edit screens.
 *
 * Allows multiple personal WordPress accounts per chapter plus optional subtree delegation.
 *
 * @param WP_User|string $user User object on edit screens, or context string on user-new.php.
 */
function gk_render_user_scope_fields( $user ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    $user_id      = ( $user instanceof WP_User ) ? (int) $user->ID : 0;
    $saved_scopes = $user_id && function_exists( 'gk_get_user_scopes' ) ? gk_get_user_scopes( $user_id ) : array();
    $selected_ids = array();
    $has_subtrees = false;
    foreach ( $saved_scopes as $entry ) {
        $selected_ids[] = (int) $entry['term_id'];
        if ( ! empty( $entry['include_descendants'] ) ) {
            $has_subtrees = true;
        }
    }
    $nodes = function_exists( 'gk_get_flat_node_tree' )
        ? gk_get_flat_node_tree(
            0,
            array(
                'include_root'       => true,
                'include_event_only' => true,
            )
        )
        : array();
    ?>
    <h2><?php esc_html_e( 'Gliederungs-Zuordnung (Verband)', 'neurg-kreisverband' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'Weise diesem persönlichen Konto eine oder mehrere Gliederungen zu. So können mehrere Personen gleichzeitig mit eigenem Login für dieselbe Gliederung arbeiten. Ohne Auswahl gilt bei Bereichsrollen weiterhin die automatische Zuordnung über den Benutzernamen.', 'neurg-kreisverband' ); ?>
    </p>
    <?php wp_nonce_field( 'gk_user_scopes_save', 'gk_user_scopes_nonce' ); ?>
    <table class="form-table" role="presentation">
        <tr>
            <th><?php esc_html_e( 'Zugeordnete Gliederungen', 'neurg-kreisverband' ); ?></th>
            <td>
                <fieldset style="max-height:240px;overflow-y:auto;padding:8px 12px;border:1px solid #dcdcde;background:#fff;max-width:460px;">
                    <legend class="screen-reader-text"><?php esc_html_e( 'Gliederungen auswählen', 'neurg-kreisverband' ); ?></legend>
                    <?php if ( empty( $nodes ) ) : ?>
                        <p class="description"><?php esc_html_e( 'Noch keine Gliederungen vorhanden.', 'neurg-kreisverband' ); ?></p>
                    <?php else : ?>
                        <?php foreach ( $nodes as $node ) : ?>
                            <?php
                            $t          = $node['term'];
                            $tid        = (int) $t->term_id;
                            $is_checked = in_array( $tid, $selected_ids, true );
                            ?>
                            <label style="display:block;margin:4px 0;">
                                <input type="checkbox" name="gk_user_scope_terms[]" value="<?php echo esc_attr( $tid ); ?>" <?php checked( $is_checked ); ?> />
                                <?php echo esc_html( $node['indent'] . $t->name ); ?>
                                <span style="color:#646970;font-size:12px;">(<?php echo esc_html( $node['level']['singular'] ?? '' ); ?>)</span>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </fieldset>
                <p style="margin-top:8px;">
                    <label>
                        <input type="checkbox" name="gk_user_scope_descendants" value="1" <?php checked( $has_subtrees ); ?> />
                        <strong><?php esc_html_e( 'Inkl. aller Untergliederungen (Teilbaum-Verwaltung)', 'neurg-kreisverband' ); ?></strong>
                    </label>
                </p>
                <p class="description"><?php esc_html_e( 'Wenn aktiviert, darf dieses Konto neben den gewählten Gliederungen automatisch auch alle darunterliegenden Untergliederungen bearbeiten.', 'neurg-kreisverband' ); ?></p>
            </td>
        </tr>
    </table>
    <?php
}
add_action( 'show_user_profile', 'gk_render_user_scope_fields' );
add_action( 'edit_user_profile', 'gk_render_user_scope_fields' );
add_action( 'user_new_form', 'gk_render_user_scope_fields' );

/**
 * Save chapter scope assignments from user creation and profile edit screens.
 *
 * @param int $user_id User ID.
 */
function gk_save_user_scope_fields( $user_id ) {
    if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['gk_user_scopes_nonce'] ) ) {
        return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gk_user_scopes_nonce'] ) ), 'gk_user_scopes_save' ) ) {
        return;
    }
    if ( ! function_exists( 'gk_set_user_scopes' ) ) {
        return;
    }
    $term_ids            = isset( $_POST['gk_user_scope_terms'] ) && is_array( $_POST['gk_user_scope_terms'] )
        ? array_map( 'absint', wp_unslash( $_POST['gk_user_scope_terms'] ) )
        : array();
    $include_descendants = ! empty( $_POST['gk_user_scope_descendants'] );

    $scopes = array();
    foreach ( array_unique( array_filter( $term_ids ) ) as $tid ) {
        $scopes[] = array(
            'term_id'             => $tid,
            'include_descendants' => $include_descendants,
        );
    }
    gk_set_user_scopes( $user_id, $scopes );
}
add_action( 'personal_options_update', 'gk_save_user_scope_fields' );
add_action( 'edit_user_profile_update', 'gk_save_user_scope_fields' );
add_action( 'user_register', 'gk_save_user_scope_fields' );
