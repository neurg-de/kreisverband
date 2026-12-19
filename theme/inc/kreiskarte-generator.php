<?php
/**
 * Kreiskarte — Admin Tool
 *
 * Two-phase workflow:
 *   Phase 1 (one-time): Search Landkreis → preview map → confirm & save
 *   Phase 2 (ongoing):  Configure Gemeinden — types, links, create OV entries
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'admin_menu', 'gk_kreiskarte_generator_menu' );
add_action( 'wp_ajax_gk_save_kreiskarte', 'gk_ajax_save_kreiskarte' );
add_action( 'wp_ajax_gk_update_kreiskarte_mappings', 'gk_ajax_update_kreiskarte_mappings' );
add_action( 'wp_ajax_gk_create_ortsverbaende', 'gk_ajax_create_ortsverbaende' );
add_action( 'wp_ajax_gk_get_ortsverbaende', 'gk_ajax_get_ortsverbaende' );

/**
 * Kreiskarte generator menu.
 */
function gk_kreiskarte_generator_menu() {
    add_submenu_page(
        'gk-settings',
        'Verbandskarte',
        'Verbandskarte',
        'manage_options',
        'kreiskarte-generator',
        'gk_kreiskarte_generator_page'
    );
}

add_action(
    'admin_enqueue_scripts',
    function ( $hook ) {
		if ( 'verband_page_kreiskarte-generator' !== $hook ) {
			return;
		}
		wp_enqueue_script( 'gk-map-geometry', GK_URI . '/lib/js/map-geometry.js', array(), GK_VERSION, true );
		wp_enqueue_script(
            'gk-kreiskarte-generator',
            GK_URI . '/lib/js/kreiskarte-generator.js',
            array( 'gk-map-geometry' ),
            GK_VERSION,
            true
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only chapter selector for per-node maps.
		$node_id    = isset( $_GET['term_id'] ) ? absint( $_GET['term_id'] ) : 0;
		$node_label = function_exists( 'gk_get_child_level_label' ) ? gk_get_child_level_label( $node_id, 'singular' ) : gk_association_label( 'secondary' );
		$url_prefix = gk_association_url_prefix();
		if ( $node_id && ! gk_is_root_term( $node_id ) && function_exists( 'gk_get_child_level_label' ) ) {
			$abbr       = sanitize_title( gk_get_child_level_label( $node_id, 'abbreviation' ) );
			$url_prefix = $abbr ? $abbr : $url_prefix;
		}
		wp_localize_script(
            'gk-kreiskarte-generator',
            'gkKreiskarte',
            array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( 'gk_kreiskarte' ),
				'termId'         => $node_id,
                'secondaryLabel' => $node_label,
                'urlPrefix'      => $url_prefix,
            )
		);
		wp_enqueue_style(
            'gk-kreiskarte-generator',
            GK_URI . '/lib/css/kreiskarte-generator.css',
            array(),
            GK_VERSION
		);
	}
);

/**
 * Kreiskarte generator page.
 */
function gk_kreiskarte_generator_page() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only node selector for per-node maps.
    $node_id   = isset( $_GET['term_id'] ) ? absint( $_GET['term_id'] ) : 0;
    $node_term = ( $node_id && ! gk_is_root_term( $node_id ) ) ? get_term( $node_id, 'gk_zuordnung' ) : null;
    if ( ! $node_term instanceof WP_Term ) {
        $node_id   = 0;
        $node_term = null;
    }
    $map_data  = function_exists( 'gk_get_node_map_data' ) ? gk_get_node_map_data( $node_id ) : gk_get_kreiskarte_data();
    $has_map   = is_array( $map_data ) && ! empty( $map_data['municipalities'] );
    $all_nodes = function_exists( 'gk_get_flat_node_tree' ) ? gk_get_flat_node_tree( 0, array( 'include_root' => true ) ) : array();
    ?>
    <div class="wrap gk-kreiskarte-generator">
        <h1><?php echo esc_html( $node_term ? sprintf( 'Verbandskarte – %s', $node_term->name ) : 'Verbandskarte' ); ?></h1>
        <?php
        if ( function_exists( 'gk_render_chapter_workspace_tabs' ) ) {
            $tab_term_id = $node_term ? (int) $node_term->term_id : ( function_exists( 'gk_get_root_term_id' ) ? gk_get_root_term_id() : 0 );
            if ( $tab_term_id ) {
                gk_render_chapter_workspace_tabs( $tab_term_id, 'map' );
            }
        }
        ?>
        <?php if ( count( $all_nodes ) > 1 ) : ?>
        <form method="get" style="margin:0 0 1rem;display:flex;gap:.5rem;align-items:center;flex-wrap:wrap;">
            <input type="hidden" name="page" value="kreiskarte-generator" />
            <label for="gk-map-node-select"><strong><?php esc_html_e( 'Karte für Gliederung:', 'neurg-kreisverband' ); ?></strong></label>
            <select id="gk-map-node-select" name="term_id">
                <option value="0" <?php selected( 0, $node_id ); ?>><?php echo esc_html( gk_association_label( 'primary' ) . ' (Hauptebene)' ); ?></option>
                <?php
                foreach ( $all_nodes as $n ) :
                    if ( gk_is_root_term( $n['term'] ) ) {
                        continue;
                    }
                    ?>
                <option value="<?php echo esc_attr( $n['term']->term_id ); ?>" <?php selected( $node_id, $n['term']->term_id ); ?>><?php echo esc_html( $n['indent'] . $n['term']->name ); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="button"><?php esc_html_e( 'Wechseln', 'neurg-kreisverband' ); ?></button>
        </form>
        <?php endif; ?>
        <p>Wähle das Gebiet <?php echo esc_html( $node_term ? 'von ' . $node_term->name : 'des Hauptverbands' ); ?> und die geografischen Untergebiete. Diese können unabhängig von ihrem Namen den Untergliederungen zugeordnet werden. Mehrere Gebiete können auf dieselbe Untergliederung verweisen.</p>
        <p><label for="gk-subdivision-level">Unterteilung der Karte</label>
            <select id="gk-subdivision-level">
                <?php
                foreach ( array(
					'auto' => 'Automatisch passend zum Gebiet',
					'4'    => 'Bundesländer',
					'5'    => 'Regierungsbezirke / regionale Grenzen',
					'6'    => 'Landkreise / kreisfreie Städte',
					'7'    => 'Verwaltungsgemeinschaften / Ämter',
					'8'    => 'Städte / Gemeinden',
					'9'    => 'Stadtbezirke',
					'10'   => 'Stadtteile / Ortsteile',
					'11'   => 'Weitere lokale Untergebiete',
				) as $value => $label ) :
					?>
                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $map_data['_meta']['subdivisionLevel'] ?? 'auto', $value ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
        </p>
        <p class="description">Die verfügbaren Grenzen und ihre Ebenen unterscheiden sich regional. Prüfe die Vorschau vor der Übernahme. Parteigrenzen können von Verwaltungsgrenzen abweichen.</p>

        <!-- ============================================================
            PHASE 1 — Load a map (hidden once a map exists)
            ============================================================ -->
        <div id="gk-phase-load"
        <?php
        if ( $has_map ) {
			echo 'style="display:none"';}
		?>
        >

            <h2>Karte einrichten</h2>
            <p class="description">
                Suche eine Stadt, einen Landkreis oder ein größeres Verbandsgebiet. Das Tool l&auml;dt die Gebietsgrenzen von OpenStreetMap
                und erstellt eine interaktive Karte.
            </p>

            <!-- Search -->
            <div id="gk-search" class="gk-card">
                <div class="gk-search-row">
                    <input type="text" id="gk-search-input"
                            placeholder="Stadt, Landkreis oder Region suchen…"
                            class="regular-text" autofocus />
                    <button type="button" id="gk-search-btn" class="button button-primary">Suchen</button>
                </div>
                <div id="gk-search-results"></div>
            </div>

            <!-- Loading -->
            <div id="gk-loading" class="gk-card" style="display:none">
                <div class="gk-progress">
                    <div class="gk-progress-bar"></div>
                </div>
                <p id="gk-loading-status">Lade Gebietsgrenzen...</p>
            </div>

            <!-- Preview (after loading, before saving) -->
            <div id="gk-preview" class="gk-card" style="display:none">
                <div id="gk-preview-map"></div>
                <div id="gk-preview-info"></div>
                <div class="gk-preview-actions">
                    <button type="button" id="gk-confirm-btn" class="button button-primary button-hero">
                        Karte &uuml;bernehmen
                    </button>
                    <button type="button" id="gk-back-btn" class="button">
                        Andere suchen
                    </button>
                </div>
                <div id="gk-confirm-status"></div>
            </div>
        </div>

        <!-- ============================================================
            PHASE 2 — Configure Gemeinden (permanent workspace)
            ============================================================ -->
        <div id="gk-phase-config"
        <?php
        if ( ! $has_map ) {
			echo 'style="display:none"';}
		?>
        >

            <h2>Gebiete zuordnen</h2>

            <div id="gk-config-map"></div>

            <h3>Untergebiete konfigurieren</h3>
            <p class="description">
                W&auml;hle f&uuml;r jedes Gebiet den Typ und das gew&uuml;nschte Ziel. Die Spalte
                &bdquo;Klickziel auf der Website&ldquo; zeigt den aktuell gespeicherten Stand.
                &Auml;nderungen werden erst nach &bdquo;Speichern&ldquo; &ouml;ffentlich.
            </p>
            <p class="description">
                <strong>Im Terminmen&uuml; anzeigen</strong> ist unabh&auml;ngig vom Kartenlink.
                Beim Speichern wird bei Bedarf eine interne Zuordnung ohne lokale Unterseite angelegt.
                Abw&auml;hlen blendet nur den Men&uuml;eintrag aus; vorhandene Termine bleiben erhalten.
            </p>

            <div id="gk-config-table"></div>

            <div class="gk-config-actions">
                <button type="button" id="gk-save-btn" class="button button-primary button-hero">
                    Speichern
                </button>
                <button type="button" id="gk-create-btn" class="button button-hero">
                    Markierte Eintr&auml;ge anlegen
                </button>
            </div>
            <div id="gk-config-status" role="status" aria-live="polite"></div>

            <hr />
            <details class="gk-reload-section">
                <summary>Karte neu laden</summary>
                <p class="description">
                    Lade die Karte von OpenStreetMap neu. Bei demselben Gebiet und derselben Unterteilung bleiben Zuordnungen anhand der OSM-Gebietskennung erhalten. Bei einem anderen Gebiet oder einer anderen Unterteilung müssen die Zuordnungen neu geprüft werden.
                </p>
                <div class="gk-search-row">
                    <input type="text" id="gk-reload-input"
                            placeholder="Stadt, Landkreis oder Region suchen…"
                            class="regular-text" />
                    <button type="button" id="gk-reload-btn" class="button button-primary">Suchen</button>
                </div>
                <div id="gk-reload-results"></div>
                <div id="gk-reload-loading" style="display:none">
                    <div class="gk-progress"><div class="gk-progress-bar"></div></div>
                    <p id="gk-reload-status">Lade Gemeindegrenzen...</p>
                </div>
            </details>
        </div>

    </div>

    <script>
        window.gkExistingKreiskarte = <?php echo wp_json_encode( $has_map ? $map_data : null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?>;
    </script>
    <?php
}


// ── AJAX Handlers ──────────────────────────────────────────────────────────

/**
 * Ajax save kreiskarte.
 */
function gk_ajax_save_kreiskarte() {
    check_ajax_referer( 'gk_kreiskarte', 'nonce' );
    $node_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
    if ( ! current_user_can( 'manage_options' ) && ! ( $node_id && function_exists( 'gk_user_can_manage_subtree' ) && gk_user_can_manage_subtree( $node_id ) ) ) {
        wp_send_json_error( 'Keine Berechtigung.' );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The JSON decoder validates scalar input and sanitizes every nested string.
    $data = gk_sanitize_kreiskarte_json( isset( $_POST['kreiskarte_data'] ) ? wp_unslash( $_POST['kreiskarte_data'] ) : '' );
    if ( ! is_array( $data ) || empty( $data['municipalities'] ) || ! is_array( $data['municipalities'] ) ) {
        wp_send_json_error( 'Ungültige Kartendaten.' );
    }

    $data = gk_ensure_map_event_scopes( $data, $node_id );
    if ( is_wp_error( $data ) ) {
        wp_send_json_error( $data->get_error_message() );
    }
    if ( function_exists( 'gk_save_node_map_data' ) ) {
        gk_save_node_map_data( $node_id, $data );
    } else {
        update_option( 'gk_kreiskarte_data', $data, false );
    }
    wp_send_json_success( array( 'bytes' => strlen( wp_json_encode( $data ) ) ) );
}

/**
 * Ajax update kreiskarte mappings.
 */
function gk_ajax_update_kreiskarte_mappings() {
    check_ajax_referer( 'gk_kreiskarte', 'nonce' );
    $node_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
    if ( ! current_user_can( 'manage_options' ) && ! ( $node_id && function_exists( 'gk_user_can_manage_subtree' ) && gk_user_can_manage_subtree( $node_id ) ) ) {
        wp_send_json_error( 'Keine Berechtigung.' );
    }

    $data = function_exists( 'gk_get_node_map_data' ) ? gk_get_node_map_data( $node_id ) : gk_get_kreiskarte_data();
    if ( ! is_array( $data ) || empty( $data['municipalities'] ) || ! is_array( $data['municipalities'] ) ) {
        wp_send_json_error( 'Ungültige Kartendaten.' );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The JSON decoder validates scalar input and sanitizes every nested string.
    $mappings = gk_sanitize_kreiskarte_json( isset( $_POST['mappings'] ) ? wp_unslash( $_POST['mappings'] ) : '' );
    if ( ! is_array( $mappings ) ) {
        wp_send_json_error( 'Ungültige Zuordnungsdaten.' );
    }

    $new_munis = array();
    foreach ( $data['municipalities'] as $slug => $muni ) {
        if ( ! is_array( $muni ) ) {
            continue;
        }
        if ( isset( $mappings[ $slug ] ) && is_array( $mappings[ $slug ] ) ) {
            $m    = $mappings[ $slug ];
            $type = sanitize_text_field( $m['type'] ?? $muni['type'] ?? 'ov' );
            if ( ! in_array( $type, array( 'ov', 'ortsgruppe', 'werbung', 'link', 'keine' ), true ) ) {
                wp_send_json_error( 'Ungültiger Gemeindetyp.' );
            }
            $muni['type']          = $type;
            $muni['eventsEnabled'] = isset( $m['eventsEnabled'] ) ? true === $m['eventsEnabled'] : gk_map_events_enabled( $slug, $muni );

            // Link field only for the 'link' type.
            if ( 'link' === $type ) {
                $link = gk_public_website_url( $m['link'] ?? '' );
                if ( $link ) {
                    $muni['link'] = $link;
                } else {
                    wp_send_json_error( sprintf( 'Für %s fehlt eine gültige externe Website.', sanitize_text_field( $muni['name'] ?? $slug ) ) );
                }
            } else {
                unset( $muni['link'] );
            }

            // Keep the municipality key stable; multiple municipalities may share one OV.
            $ov_slug = sanitize_title( $m['ovSlug'] ?? '' );
            if ( $ov_slug ) {
                if ( ! get_term_by( 'slug', $ov_slug, 'gk_zuordnung' ) ) {
                    wp_send_json_error( sprintf( 'Die zugeordnete Untergliederung für %s existiert nicht.', sanitize_text_field( $muni['name'] ?? $slug ) ) );
                }
                $muni['ovSlug'] = $ov_slug;
            } else {
                unset( $muni['ovSlug'] );
            }
            $new_munis[ $slug ] = $muni;
        } else {
            $new_munis[ $slug ] = $muni;
        }
    }
    $data['municipalities'] = $new_munis;

    $data = gk_ensure_map_event_scopes( $data, $node_id );
    if ( is_wp_error( $data ) ) {
        wp_send_json_error( $data->get_error_message() );
    }
    if ( function_exists( 'gk_save_node_map_data' ) ) {
        gk_save_node_map_data( $node_id, $data );
    } else {
        update_option( 'gk_kreiskarte_data', $data, false );
    }
    wp_send_json_success( array( 'bytes' => strlen( wp_json_encode( $data ) ) ) );
}

/**
 * Create only the internal assignment needed for events, never a public page.
 *
 * @param array $data    Validated map data.
 * @param int   $node_id Optional parent chapter term ID (0 = root).
 * @return array|WP_Error Map with explicit assignments, or an actionable error.
 */
function gk_ensure_map_event_scopes( $data, $node_id = 0 ) {
    $created    = array();
    $parent_id  = ( $node_id && ! gk_is_root_term( $node_id ) ) ? (int) $node_id : 0;
    $child_abbr = function_exists( 'gk_get_child_level_label' ) ? gk_get_child_level_label( $parent_id, 'abbreviation' ) : gk_association_label( 'secondary', 'abbreviation' );
    foreach ( $data['municipalities'] as $slug => &$municipality ) {
        if ( true !== ( $municipality['eventsEnabled'] ?? false ) ) {
            continue;
        }
        $ov_slug = sanitize_title( ! empty( $municipality['ovSlug'] ) ? $municipality['ovSlug'] : $slug );
        $term    = get_term_by( 'slug', $ov_slug, 'gk_zuordnung' );
        if ( ! $term ) {
            $is_group    = 'ortsgruppe' === ( $municipality['type'] ?? '' );
            $name        = ( $is_group ? 'Ortsgruppe ' : $child_abbr . ' ' ) . sanitize_text_field( $municipality['name'] ?? $slug );
            $insert_args = array( 'slug' => $ov_slug );
            if ( $parent_id ) {
                $insert_args['parent'] = $parent_id;
            }
            $result = wp_insert_term( $name, 'gk_zuordnung', $insert_args );
            if ( is_wp_error( $result ) ) {
                foreach ( $created as $id ) {
                    wp_delete_term( $id, 'gk_zuordnung' );
                }
                return new WP_Error( 'gk_event_scope', sprintf( 'Terminzuordnung für %s konnte nicht angelegt werden: %s', $name, $result->get_error_message() ) );
            }
            $created[] = (int) $result['term_id'];
            update_term_meta( $result['term_id'], '_gk_event_only', '1' );
            update_term_meta( $result['term_id'], '_gk_ov_type', $is_group ? 'ortsgruppe' : 'ov' );
        }
        $municipality['ovSlug'] = $ov_slug;
    }
    unset( $municipality );
    return $data;
}

/**
 * Ajax create ortsverbaende.
 */
function gk_ajax_create_ortsverbaende() {
    check_ajax_referer( 'gk_kreiskarte', 'nonce' );
    $node_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
    if ( ! current_user_can( 'manage_options' ) && ! ( $node_id && function_exists( 'gk_user_can_manage_subtree' ) && gk_user_can_manage_subtree( $node_id ) ) ) {
        wp_send_json_error( 'Keine Berechtigung.' );
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The JSON decoder validates scalar input and sanitizes every nested string.
    $municipalities = gk_sanitize_kreiskarte_json( isset( $_POST['municipalities'] ) ? wp_unslash( $_POST['municipalities'] ) : '' );
    if ( ! is_array( $municipalities ) ) {
        wp_send_json_error( 'Ungültige Daten.' );
    }

    $parent_id      = ( $node_id && ! gk_is_root_term( $node_id ) ) ? (int) $node_id : 0;
    $parent_home_id = $parent_id ? gk_get_ov_public_homepage_id( $parent_id ) : 0;
    $child_abbr     = function_exists( 'gk_get_child_level_label' ) ? gk_get_child_level_label( $parent_id, 'abbreviation' ) : gk_association_label( 'secondary', 'abbreviation' );
    $child_sing     = function_exists( 'gk_get_child_level_label' ) ? gk_get_child_level_label( $parent_id, 'singular' ) : gk_association_label( 'secondary' );

    $created = 0;
    $skipped = 0;
    $errors  = array();

    foreach ( $municipalities as $muni ) {
        if ( ! is_array( $muni ) ) {
            continue;
        }
        $slug = sanitize_title( $muni['slug'] ?? '' );
        $name = sanitize_text_field( $muni['name'] ?? '' );
        if ( ! $slug || ! $name ) {
			continue;
        }

        $type = sanitize_text_field( $muni['type'] ?? 'ov' );
        if ( ! in_array( $type, array( 'ov', 'ortsgruppe', 'werbung' ), true ) ) {
            continue;
        }
        $existing = get_term_by( 'slug', $slug, 'gk_zuordnung' );
        if ( $existing && ( 'werbung' === $type || gk_get_ov_homepage_id( $existing->term_id ) || gk_get_ov_public_homepage_id( $existing->term_id ) ) ) {
            ++$skipped;
            continue;
        }

        $display_name = match ( $type ) {
            'ortsgruppe' => 'Ortsgruppe ' . $name,
            'werbung'    => 'Grüne in ' . $name,
            default      => $child_abbr . ' ' . $name,
        };

        $insert_args = array( 'slug' => $slug );
        if ( $parent_id ) {
            $insert_args['parent'] = $parent_id;
        }
        $result = $existing ? array( 'term_id' => $existing->term_id ) : wp_insert_term( $display_name, 'gk_zuordnung', $insert_args );
        if ( is_wp_error( $result ) ) {
            $errors[] = $name . ': ' . $result->get_error_message();
            continue;
        }

        $term_id = $result['term_id'];
        if ( ! $existing ) {
            update_term_meta( $term_id, '_gk_ov_type', $type );
        }

        $header_text = match ( $type ) {
            'ortsgruppe' => 'Ortsgruppe Grüne ' . $name,
            'werbung'    => 'Grüne in ' . $name,
            default      => $child_sing . ' Grüne ' . $name,
        };
        if ( ! $existing ) {
            update_term_meta( $term_id, '_gk_ov_header', $header_text );
        }

        if ( 'ov' === $type || 'ortsgruppe' === $type ) {
            $page_id = wp_insert_post(
                array(
					'post_type'     => 'page',
					'post_title'    => $display_name,
					'post_name'     => $slug,
					'post_parent'   => $parent_home_id,
					'post_status'   => 'publish',
					'post_content'  => '',
					'page_template' => 'page-OV.php',
                ),
                true
            );

            if ( is_wp_error( $page_id ) ) {
                $errors[] = $name . ': ' . $page_id->get_error_message();
                continue;
            } else {
                wp_set_object_terms( $page_id, array( $term_id ), 'gk_zuordnung' );
                update_term_meta( $term_id, '_gk_homepage_id', $page_id );
                delete_term_meta( $term_id, '_gk_event_only' );
            }
        }

        ++$created;
    }

    wp_send_json_success(
        array(
			'created' => $created,
			'skipped' => $skipped,
			'errors'  => $errors,
        )
    );
}

/**
 * Ajax get ortsverbaende.
 */
function gk_ajax_get_ortsverbaende() {
    check_ajax_referer( 'gk_kreiskarte', 'nonce' );
    $node_id = isset( $_POST['term_id'] ) ? absint( $_POST['term_id'] ) : 0;
    if ( ! current_user_can( 'manage_options' ) && ! ( $node_id && function_exists( 'gk_user_can_manage_subtree' ) && gk_user_can_manage_subtree( $node_id ) ) ) {
        wp_send_json_error( 'Keine Berechtigung.' );
    }

    $result = array();
    $terms  = ( $node_id && ! gk_is_root_term( $node_id ) && function_exists( 'gk_get_node_descendants' ) )
        ? gk_get_node_descendants( $node_id, array( 'include_event_only' => true ) )
        : gk_get_ov_terms( array( 'include_event_only' => true ) );
    foreach ( $terms as $term ) {
        $result[] = array(
            'id'        => $term->term_id,
            'slug'      => $term->slug,
            'title'     => $term->name,
            'type'      => gk_get_ov_type( $term->term_id ),
            'eventOnly' => gk_is_event_only_term( $term->term_id ),
            'editUrl'   => admin_url( 'admin.php?page=gk-settings&action=edit&term_id=' . $term->term_id ),
            'eventsUrl' => admin_url( 'edit.php?post_type=gk_event&gk_zuordnung=' . $term->slug ),
            'hasPage'   => (bool) ( gk_get_ov_homepage_id( $term->term_id ) || gk_get_ov_public_homepage_id( $term->term_id ) ),
        );
    }
    $map     = function_exists( 'gk_get_node_map_data' ) ? gk_get_node_map_data( $node_id ) : gk_get_kreiskarte_data();
    $targets = array();
    if ( is_array( $map ) && ! empty( $map['municipalities'] ) ) {
        $ov_data = gk_get_ov_terms_by_slug();
        foreach ( $map['municipalities'] as $slug => $municipality ) {
            $url  = gk_get_municipality_url( $slug, $municipality, $ov_data );
            $kind = 'keine' === ( $municipality['type'] ?? '' ) ? 'Ohne Link' : 'Im Aufbau';
            if ( $url ) {
                if ( 'link' === ( $municipality['type'] ?? '' ) ) {
                    $kind = 'Externe Website';
                } elseif ( str_contains( $url, 'gk_ov_info=' ) ) {
                    $kind = 'Kontaktseite';
                } elseif ( str_starts_with( $url, trailingslashit( home_url() ) ) ) {
                    $kind = 'Lokale Verbandsseite';
                } else {
                    $kind = 'Website der Untergliederung';
                }
            }
            $targets[ $slug ] = array(
                'url'  => $url,
                'kind' => $kind,
            );
        }
    }
    wp_send_json_success(
        array(
            'ovs'     => $result,
            'map'     => $map,
            'targets' => $targets,
        )
    );
}

/**
 * Validate an SVG path data string strictly against SVG path commands and numbers.
 *
 * @param mixed $value Candidate SVG path string.
 * @return string Safe path string or empty string.
 */
function gk_sanitize_svg_path( $value ) {
    if ( ! is_string( $value ) ) {
        return '';
    }
    $value = trim( $value );
    return preg_match( '/^[MmLlHhVvCcSsQqTtAaZz0-9.,\s+\-eE]*$/', $value ) ? $value : '';
}

/**
 * Validate SVG polygon points strictly against numeric coordinate tokens.
 *
 * @param mixed $value Candidate polygon points string.
 * @return string Safe points string or empty string.
 */
function gk_sanitize_svg_points( $value ) {
    if ( ! is_string( $value ) ) {
        return '';
    }
    $value = trim( $value );
    return preg_match( '/^[0-9.,\s+\-eE]*$/', $value ) ? $value : '';
}

/**
 * Validate SVG viewBox attribute strictly against four numbers.
 *
 * @param mixed $value Candidate viewBox string.
 * @return string Safe viewBox string.
 */
function gk_sanitize_svg_viewbox( $value ) {
    if ( is_string( $value ) && preg_match( '/^-?\d+(?:\.\d+)?(?:\s+-?\d+(?:\.\d+)?){3}$/', trim( $value ) ) ) {
        return trim( $value );
    }
    return '0 0 400 400';
}

/**
 * Validate SVG transform attribute strictly against basic transform functions.
 *
 * @param mixed $value Candidate transform string.
 * @return string Safe transform string or empty string.
 */
function gk_sanitize_svg_transform( $value ) {
    if ( ! is_string( $value ) ) {
        return '';
    }
    $value = trim( $value );
    return preg_match( '/^(?:(?:translate|matrix|scale|rotate)\(\s*[0-9.,\s+\-eE]+\)\s*)+$/', $value ) ? $value : '';
}

/**
 * Decode structured map input, sanitize text and strictly validate SVG geometry fields.
 *
 * @param mixed $raw Submitted JSON string.
 * @return array|null
 */
function gk_sanitize_kreiskarte_json( $raw ) {
    if ( ! is_string( $raw ) ) {
        return null;
    }
    $data = json_decode( $raw, true );
    if ( ! is_array( $data ) ) {
        return null;
    }
    $clean = map_deep(
        $data,
        static function ( $value ) {
			return is_string( $value ) ? sanitize_text_field( $value ) : $value;
		}
    );

    // Strictly validate SVG geometry fields when present in map payloads.
    if ( isset( $clean['_meta'] ) && is_array( $clean['_meta'] ) && isset( $clean['_meta']['viewBox'] ) ) {
        $clean['_meta']['viewBox'] = gk_sanitize_svg_viewbox( $clean['_meta']['viewBox'] );
    }
    if ( isset( $clean['district'] ) && is_array( $clean['district'] ) ) {
        if ( isset( $clean['district']['fill'] ) ) {
            $clean['district']['fill'] = gk_sanitize_svg_path( $clean['district']['fill'] );
        }
        if ( isset( $clean['district']['shadow'] ) ) {
            $clean['district']['shadow'] = gk_sanitize_svg_path( $clean['district']['shadow'] );
        }
    }
    if ( isset( $clean['water'] ) && is_array( $clean['water'] ) ) {
        $water = array();
        foreach ( $clean['water'] as $water_id => $water_path ) {
            $safe_path = gk_sanitize_svg_path( $water_path );
            if ( '' !== $safe_path ) {
                $water[ sanitize_key( (string) $water_id ) ] = $safe_path;
            }
        }
        $clean['water'] = $water;
    }
    if ( isset( $clean['municipalities'] ) && is_array( $clean['municipalities'] ) ) {
        foreach ( $clean['municipalities'] as $slug => &$muni ) {
            if ( ! is_array( $muni ) ) {
                continue;
            }
            if ( isset( $muni['path'] ) ) {
                $muni['path'] = gk_sanitize_svg_path( $muni['path'] );
            }
            if ( isset( $muni['polygon'] ) ) {
                $muni['polygon'] = gk_sanitize_svg_points( $muni['polygon'] );
            }
            if ( isset( $muni['label'] ) && is_array( $muni['label'] ) && isset( $muni['label']['transform'] ) ) {
                $muni['label']['transform'] = gk_sanitize_svg_transform( $muni['label']['transform'] );
            }
        }
        unset( $muni );
    }

    return $clean;
}
