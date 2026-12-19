<?php
/**
 * Per-Abteilung Meta for Persons
 *
 * Stores position, function, and number-visibility per abteilung term
 * in a single structured meta field: _gk_abteilung_meta
 *
 * Structure (serialized array keyed by abteilung slug):
 *   [
 *       'ortsvorstand'   => [ 'position' => '1', 'function' => 'Sprecherin', 'hidden' => false ],
 *       'stadtratsliste' => [ 'position' => '3', 'function' => '',           'hidden' => false ],
 *   ]
 *
 * - position:  Optional number for sorting AND display (e.g. Listenplatz).
 *              Numbers sort first (ASC), empty = last.
 * - function:  Optional role label (e.g. "Sprecherin", "Fraktionsvorsitzende").
 * - hidden:    Hides the position number from display (sorting still works).
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'GK_ABTEILUNG_META_KEY', '_gk_abteilung_meta' );


// ── Helpers ─────────────────────────────────────────────────────────────────

/**
 * Get all per-abteilung data for a person.
 *
 * @param int $post_id Content ID.
 * @return array Keyed by abteilung slug.
 */
function gk_get_abteilung_meta( $post_id ) {
    $data = get_post_meta( $post_id, GK_ABTEILUNG_META_KEY, true );
    return is_array( $data ) ? $data : array();
}

/**
 * Get per-abteilung data for a specific abteilung.
 *
 * @param int    $post_id Content ID.
 * @param string $abt_slug Department taxonomy slug.
 * @return array { position: string, function: string, hidden: bool }
 */
function gk_get_abteilung_meta_for( $post_id, $abt_slug ) {
    $all   = gk_get_abteilung_meta( $post_id );
    $entry = $all[ $abt_slug ] ?? array();
    return wp_parse_args(
        $entry,
        array(
			'position' => '',
			'function' => '',
			'hidden'   => false,
        )
    );
}

/**
 * Save all per-abteilung data for a person.
 *
 * @param int   $post_id Content ID.
 * @param array $data Keyed by abteilung slug.
 */
function gk_save_abteilung_meta( $post_id, $data ) {
    // Strip empty entries (abteilung no longer assigned).
    $clean = array();
    foreach ( $data as $slug => $entry ) {
        if ( ! is_array( $entry ) ) {
            continue;
        }
        $slug           = sanitize_title( $slug );
        $clean[ $slug ] = array(
            'position' => sanitize_text_field( $entry['position'] ?? '' ),
            'function' => sanitize_text_field( $entry['function'] ?? '' ),
            'hidden'   => ! empty( $entry['hidden'] ),
        );
    }
    update_post_meta( $post_id, GK_ABTEILUNG_META_KEY, $clean );
}


// ── Meta Box ────────────────────────────────────────────────────────────────

add_action( 'add_meta_boxes', 'gk_add_abteilung_meta_box' );
add_action( 'save_post_person', 'gk_save_abteilung_meta_box' );

/**
 * Add abteilung meta box.
 */
function gk_add_abteilung_meta_box() {
    add_meta_box(
        'gk_abteilung_meta',
        'Abteilungen',
        'gk_abteilung_meta_cb',
        'person',
        'normal',
        'high'
    );
}

/**
 * Abteilung meta cb.
 *
 * @param WP_Post $post Content object.
 */
function gk_abteilung_meta_cb( $post ) {
    $assigned     = wp_get_post_terms( $post->ID, 'abteilung', array( 'fields' => 'ids' ) );
    $assigned_ids = is_wp_error( $assigned ) ? array() : array_map( 'intval', $assigned );
    $all_terms    = get_terms(
        array(
            'taxonomy'   => 'abteilung',
            'hide_empty' => false,
            'orderby'    => 'name',
            'order'      => 'ASC',
        )
    );
    $meta         = gk_get_abteilung_meta( $post->ID );

    wp_nonce_field( 'gk_abteilung_meta_nonce', 'gk_abteilung_meta_nonce' );

    if ( empty( $all_terms ) || is_wp_error( $all_terms ) ) {
        echo '<p class="description">Es sind noch keine Abteilungen (z.&nbsp;B. Vorstand, Fraktion) angelegt. Lege rechts in der Seitenleiste zuerst eine Abteilung an.</p>';
        return;
    }

    ?>
    <p id="gk-abt-meta-empty" class="description"<?php echo ! empty( $assigned_ids ) ? ' style="display:none"' : ''; ?>>Wähle rechts unter <strong>Abteilungen</strong> eine oder mehrere Abteilungen aus – die Felder für Funktion und Reihenfolge erscheinen hier sofort, ohne vorher zu speichern.</p>
    <table id="gk-abt-meta-table" class="widefat fixed striped"<?php echo empty( $assigned_ids ) ? ' style="display:none"' : ''; ?>>
        <thead>
            <tr>
                <th style="width:25%">Abteilung</th>
                <th style="width:15%">Reihenfolge / Platz</th>
                <th style="width:38%">Funktion / Rolle</th>
                <th style="width:22%">Listenplatz-Nummer</th>
            </tr>
        </thead>
        <tbody>
        <?php
        foreach ( $all_terms as $term ) :
            $slug   = $term->slug;
            $active = in_array( (int) $term->term_id, $assigned_ids, true );
            $entry  = wp_parse_args(
                $meta[ $slug ] ?? array(),
                array(
					'position' => '',
					'function' => '',
					'hidden'   => false,
                )
            );
            $prefix = "gk_abt_meta[{$slug}]";
			?>
            <tr class="gk-abt-meta-row" data-term-id="<?php echo esc_attr( $term->term_id ); ?>"<?php echo $active ? '' : ' style="display:none"'; ?>>
                <td><strong><?php echo esc_html( $term->name ); ?></strong></td>
                <td>
                    <input type="text" name="<?php echo esc_attr( $prefix ); ?>[position]"
                            value="<?php echo esc_attr( $entry['position'] ); ?>"
                            class="small-text" placeholder="z.B. 1" <?php disabled( ! $active ); ?> />
                </td>
                <td>
                    <input type="text" name="<?php echo esc_attr( $prefix ); ?>[function]"
                            value="<?php echo esc_attr( $entry['function'] ); ?>"
                            class="regular-text" placeholder="z.B. Sprecherin" <?php disabled( ! $active ); ?> />
                </td>
                <td>
                    <label>
                        <input type="checkbox" name="<?php echo esc_attr( $prefix ); ?>[hidden]" value="1"
                                <?php checked( $entry['hidden'] ); ?> <?php disabled( ! $active ); ?> />
                        Nummer ausblenden
                    </label>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="description">„Reihenfolge / Platz“ bestimmt die Sortierung (1 zuerst). Mit „Nummer ausblenden“ bleibt die Sortierung aktiv, die Zahl wird aber nicht als Listenplatz angezeigt.</p>
    <script>
    (function(){
        var table = document.getElementById('gk-abt-meta-table');
        var emptyMsg = document.getElementById('gk-abt-meta-empty');
        var checklist = document.getElementById('abteilungchecklist');
        if (!table || !checklist) return;
        function syncRows() {
            var checked = {};
            checklist.querySelectorAll('input[type="checkbox"]:checked').forEach(function(cb) {
                checked[String(cb.value)] = true;
            });
            var visibleCount = 0;
            table.querySelectorAll('tr.gk-abt-meta-row').forEach(function(row) {
                var active = !!checked[row.getAttribute('data-term-id')];
                row.style.display = active ? '' : 'none';
                row.querySelectorAll('input').forEach(function(inp) { inp.disabled = !active; });
                if (active) visibleCount++;
            });
            table.style.display = visibleCount ? '' : 'none';
            if (emptyMsg) emptyMsg.style.display = visibleCount ? 'none' : '';
        }
        checklist.addEventListener('change', syncRows);
    })();
    </script>
    <?php
}

/**
 * Save abteilung meta box.
 *
 * @param int $post_id Content ID.
 */
function gk_save_abteilung_meta_box( $post_id ) {
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
    }
    if ( ! isset( $_POST['gk_abteilung_meta_nonce'] ) ) {
		return;
    }
    if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gk_abteilung_meta_nonce'] ) ), 'gk_abteilung_meta_nonce' ) ) {
		return;
    }
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
    }

    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each submitted field is sanitized by gk_save_abteilung_meta below.
    $raw = isset( $_POST['gk_abt_meta'] ) ? wp_unslash( $_POST['gk_abt_meta'] ) : array();
    if ( ! is_array( $raw ) ) {
		return;
    }

    gk_save_abteilung_meta( $post_id, $raw );
}
