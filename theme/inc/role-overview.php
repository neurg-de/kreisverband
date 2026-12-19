<?php
/**
 * Minimal administrator-only role overview.
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Administrator gate, kept separate from editorial OV management. */
function gk_can_manage_editorial_roles() {
    return current_user_can( 'manage_options' ) && current_user_can( 'list_users' ) && current_user_can( 'promote_users' );
}

/**
 * Validated role change, shared by the form handler and regression tests.
 *
 * @param int    $user_id Target user ID.
 * @param string $role Requested theme role.
 * @param string $nonce Per-object security nonce.
 */
function gk_change_editorial_role( $user_id, $role, $nonce ) {
    if ( ! gk_can_manage_editorial_roles() || ! current_user_can( 'promote_user', $user_id ) ) {
        return new WP_Error( 'gk_role_forbidden', __( 'Keine Berechtigung zur Rollenänderung.', 'neurg-kreisverband' ) );
    }
    if ( ! wp_verify_nonce( $nonce, 'gk_role_change_' . $user_id ) ) {
        return new WP_Error( 'gk_role_nonce', __( 'Sicherheitsprüfung fehlgeschlagen. Bitte die Übersicht neu laden.', 'neurg-kreisverband' ) );
    }
    $user = get_userdata( $user_id );
    if ( ! $user || get_current_user_id() === $user_id || user_can( $user, 'manage_options' ) || ! in_array( $role, gk_editorial_roles(), true ) || ! array_intersect( $user->roles, gk_editorial_roles() ) ) {
        return new WP_Error( 'gk_role_invalid', __( 'Hier können nur andere bestehende Theme-Redaktionskonten geändert werden.', 'neurg-kreisverband' ) );
    }
    // Preserve designated office accounts (filterable or marked via user meta).
    $protected_logins = (array) apply_filters( 'gk_protected_office_logins', array( 'geschaeftsstelle' ) );
    $is_protected     = in_array( $user->user_login, $protected_logins, true ) || (bool) get_user_meta( $user_id, '_gk_protected_office', true );
    if ( $is_protected && 'gk_kvautor_ov' !== $role ) {
        return new WP_Error( 'gk_office_role', __( 'Die Geschäftsstelle behält die Autorenrolle mit Zugang zu allen Bereichen.', 'neurg-kreisverband' ) );
    }
    if ( in_array( $role, array( 'gk_ovadmin', 'gk_ovautor' ), true ) ) {
        $explicit = function_exists( 'gk_get_user_scopes' ) ? gk_get_user_scopes( $user_id ) : array();
        $term     = get_term_by( 'slug', $user->user_login, 'gk_zuordnung' );
        $has_leg  = $term && 'kreisverband' !== $term->slug;
        if ( empty( $explicit ) && ! $has_leg ) {
            return new WP_Error( 'gk_role_scope', __( 'Für eine Rolle der Untergliederung muss dem Konto eine Gliederung zugeordnet sein (über das Benutzerprofil oder den Benutzernamen).', 'neurg-kreisverband' ) );
        }
    }
    $user->set_role( $role );
    return true;
}

/** Register under Users, never under the editorial OV menus. */
function gk_register_role_overview() {
    add_users_page( __( 'Theme-Rollen', 'neurg-kreisverband' ), __( 'Theme-Rollen', 'neurg-kreisverband' ), 'promote_users', 'gk-role-overview', 'gk_render_role_overview' );
}
add_action( 'admin_menu', 'gk_register_role_overview' );

/**
 * Read actual object capabilities for an OV account without changing its login.
 *
 * @param WP_User $user Account to inspect.
 * @return array Capability results and counts, without private content.
 */
function gk_ov_access_report( $user ) {
    $scope = gk_user_scope( $user );
    if ( ! $scope || ! array_intersect( array( 'gk_ovadmin', 'gk_ovautor' ), $user->roles ) ) {
        return array();
    }
    $report = array(
        'upload'           => user_can( $user, 'upload_files' ),
        'page_templates'   => user_can( $user, 'edit_pages' ),
        'global_design'    => user_can( $user, 'edit_theme_options' ),
        'global_settings'  => user_can( $user, 'manage_options' ),
        'own_editable'     => 0,
        'foreign_editable' => 0,
        'checked'          => 0,
    );
    $ids    = get_posts(
        array(
			'post_type'      => gk_scoped_post_types(),
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'inherit' ),
			// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Bounded diagnostic audit sample; prevents memory exhaustion on large sites.
			'posts_per_page' => 500,
			'fields'         => 'ids',
			'no_found_rows'  => true,
        )
    );
    foreach ( $ids as $id ) {
        ++$report['checked'];
        if ( user_can( $user, 'edit_post', $id ) ) {
            $key = gk_object_in_scope( $id, $user ) ? 'own_editable' : 'foreign_editable';
            ++$report[ $key ];
        }
    }
    return $report;
}

/** Show only login, theme role and responsibility; no email or credential fields. */
function gk_render_role_overview() {
    if ( ! gk_can_manage_editorial_roles() ) {
        wp_die( esc_html__( 'Keine Berechtigung.', 'neurg-kreisverband' ), '', array( 'response' => 403 ) );
    }
    echo '<div class="wrap"><h1>' . esc_html__( 'Theme-Rollen und Zuständigkeiten', 'neurg-kreisverband' ) . '</h1>';
    echo '<p>' . esc_html__( 'Autoren des Hauptverbands pflegen eigene Inhalte. Die Autorenrolle mit Zugang zu Untergliederungen arbeitet in allen Bereichen. Administratoren einer Untergliederung pflegen deren Inhalte; Autoren einer Untergliederung pflegen eigene Beiträge, Personen und Termine in ihrem Bereich. Eingeschränkte Rollen dürfen den Papierkorb verwenden, aber nicht dauerhaft löschen. Die Zuordnung zu einer Untergliederung folgt dem Benutzernamen, der ihrem Zuordnungsslug entsprechen muss.', 'neurg-kreisverband' ) . '</p>';
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- gk_change_editorial_role verifies the per-user nonce before mutation.
    if ( isset( $_POST['gk_role_user'], $_POST['gk_role'], $_POST['gk_role_nonce'] ) ) {
        $result = gk_change_editorial_role( absint( $_POST['gk_role_user'] ), sanitize_key( wp_unslash( $_POST['gk_role'] ) ), sanitize_text_field( wp_unslash( $_POST['gk_role_nonce'] ) ) );
        echo '<div class="notice ' . ( is_wp_error( $result ) ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( is_wp_error( $result ) ? $result->get_error_message() : __( 'Rolle gespeichert.', 'neurg-kreisverband' ) ) . '</p></div>';
    }
    // phpcs:enable WordPress.Security.NonceVerification.Missing
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified explicitly below before running diagnostic check.
    $check_user_id = isset( $_GET['check_user'] ) ? absint( $_GET['check_user'] ) : 0;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified explicitly below.
    $check_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
    $verified_id = ( $check_user_id && wp_verify_nonce( $check_nonce, 'gk_role_check_' . $check_user_id ) ) ? $check_user_id : 0;

    $roles = wp_roles()->roles;
    echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Benutzername', 'neurg-kreisverband' ) . '</th><th>' . esc_html__( 'Theme-Rolle', 'neurg-kreisverband' ) . '</th><th>' . esc_html__( 'Zuständigkeit', 'neurg-kreisverband' ) . '</th><th>' . esc_html__( 'Rolle ändern', 'neurg-kreisverband' ) . '</th></tr></thead><tbody>';
    foreach ( get_users(
        array(
			'role__in' => array_merge( gk_editorial_roles(), array( 'administrator' ) ),
			'orderby'  => 'login',
        )
    ) as $user ) {
        $names = array();
        foreach ( $user->roles as $role ) {
            $names[] = translate_user_role( $roles[ $role ]['name'] ?? $role );
        }
        $allowed  = function_exists( 'gk_user_allowed_term_ids' ) ? gk_user_allowed_term_ids( $user ) : null;
        $scope    = gk_user_scope( $user );
        $explicit = function_exists( 'gk_get_user_scopes' ) ? gk_get_user_scopes( $user->ID ) : array();
        if ( null === $allowed ) {
            $label = __( 'Hauptverband und alle Untergliederungen', 'neurg-kreisverband' );
        } elseif ( ! empty( $explicit ) ) {
            $parts = array();
            foreach ( $explicit as $entry ) {
                $t = get_term( $entry['term_id'], 'gk_zuordnung' );
                if ( $t instanceof WP_Term ) {
                    $parts[] = $t->name . ( $entry['include_descendants'] ? ' (' . __( 'inkl. Untergliederungen', 'neurg-kreisverband' ) . ')' : '' );
                }
            }
            $label = ! empty( $parts ) ? implode( ', ', $parts ) : __( 'Keine gültige Verbandszuordnung – Zugriff gesperrt', 'neurg-kreisverband' );
        } else {
            $term  = $scope ? get_term( $scope, 'gk_zuordnung' ) : null;
            $label = ( $term && ! is_wp_error( $term ) ) ? $term->name : __( 'Keine gültige Verbandszuordnung – Zugriff gesperrt', 'neurg-kreisverband' );
        }
        echo '<tr><td>' . esc_html( $user->user_login ) . '</td><td>' . esc_html( implode( ', ', $names ) ) . '</td><td>' . esc_html( $label ) . '</td><td>';
        if ( get_current_user_id() !== $user->ID && ! user_can( $user, 'manage_options' ) ) {
            echo '<form method="post"><input type="hidden" name="gk_role_user" value="' . esc_attr( $user->ID ) . '">';
            wp_nonce_field( 'gk_role_change_' . $user->ID, 'gk_role_nonce' );
            echo '<label class="screen-reader-text" for="gk-role-' . esc_attr( $user->ID ) . '">' . esc_html__( 'Neue Theme-Rolle', 'neurg-kreisverband' ) . '</label><select id="gk-role-' . esc_attr( $user->ID ) . '" name="gk_role">';
            foreach ( gk_editorial_roles() as $role ) {
                echo '<option value="' . esc_attr( $role ) . '" ' . selected( in_array( $role, $user->roles, true ), true, false ) . '>' . esc_html( translate_user_role( $roles[ $role ]['name'] ) ) . '</option>';
            }
            echo '</select> ';
            submit_button( __( 'Rolle speichern', 'neurg-kreisverband' ), 'secondary', 'submit', false );
            echo '</form>';
        }
        echo '</td></tr>';
        if ( $scope && array_intersect( array( 'gk_ovadmin', 'gk_ovautor' ), $user->roles ) ) {
            echo '<tr><td colspan="4">';
            if ( $verified_id === (int) $user->ID ) {
                $report = gk_ov_access_report( $user );
                $labels = array(
                    'upload'           => __( 'Medien hochladen', 'neurg-kreisverband' ),
                    'page_templates'   => __( 'Seitenvorlagen verwenden', 'neurg-kreisverband' ),
                    'global_design'    => __( 'Globales Design bearbeiten', 'neurg-kreisverband' ),
                    'global_settings'  => __( 'Globale Einstellungen bearbeiten', 'neurg-kreisverband' ),
                    'own_editable'     => __( 'Bearbeitbare eigene Inhalte', 'neurg-kreisverband' ),
                    'foreign_editable' => __( 'Bearbeitbare fremde Inhalte (erwartet: 0)', 'neurg-kreisverband' ),
                    'checked'          => __( 'Geprüfte Inhalte', 'neurg-kreisverband' ),
                );
                echo '<strong>' . esc_html__( 'Bereichsrechte-Prüfung:', 'neurg-kreisverband' ) . '</strong><ul>';
                foreach ( $report as $key => $value ) {
                    $display = is_bool( $value ) ? ( $value ? __( 'Ja', 'neurg-kreisverband' ) : __( 'Nein', 'neurg-kreisverband' ) ) : (string) $value;
                    echo '<li>' . esc_html( $labels[ $key ] . ': ' . $display ) . '</li>';
                }
                echo '</ul>';
            } else {
                $check_url = wp_nonce_url(
                    add_query_arg(
                        array(
                            'page'       => 'gk-role-overview',
                            'check_user' => $user->ID,
                        ),
                        admin_url( 'users.php' )
                    ),
                    'gk_role_check_' . $user->ID
                );
                echo '<a class="button button-small" href="' . esc_url( $check_url ) . '">' . esc_html__( 'Tatsächliche Bereichsrechte prüfen', 'neurg-kreisverband' ) . '</a>';
            }
            echo '</td></tr>';
        }
    }
    echo '</tbody></table></div>';
}
