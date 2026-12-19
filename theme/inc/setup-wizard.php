<?php
/**
 * Setup Wizard
 *
 * Forces essential configuration on first activation:
 *   - Kreisverband name, address, contact
 *   - Impressum page (legally required in Germany)
 *   - Datenschutz page (GDPR required)
 *
 * Shows an admin notice until setup is complete.
 *
 * @package Neurg_Kreisverband
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


// ── Setup Status ────────────────────────────────────────────────────────────

/**
 * Setup is complete.
 */
function gk_setup_is_complete() {
    $kv = get_option( 'gk_kv_info', array() );
    return is_array( $kv )
        && null !== gk_association_level( $kv, 'primary' )
        && null !== gk_association_level( $kv, 'secondary' )
        && ! empty( $kv['name'] )
        && ! empty( $kv['impressum_page'] )
        && ! empty( $kv['datenschutz_page'] );
}


// ── Admin Notice ────────────────────────────────────────────────────────────

/**
 * Setup admin notice.
 */
function gk_setup_admin_notice() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view/filter parameter; no state changes occur here and write handlers check their own nonce.
    if ( isset( $_GET['page'] ) && 'gk-setup' === $_GET['page'] ) {
		return;
    }
    if ( ! current_user_can( 'manage_options' ) ) {
		return;
    }

    $kv             = get_option( 'gk_kv_info', array() );
    $impressum_id   = ! empty( $kv['impressum_page'] ) ? (int) $kv['impressum_page'] : 0;
    $datenschutz_id = ! empty( $kv['datenschutz_page'] ) ? (int) $kv['datenschutz_page'] : 0;
    $url            = admin_url( 'admin.php?page=gk-setup' );

    // Full setup incomplete — generic notice.
    if ( ! gk_setup_is_complete() ) {
        echo '<div class="notice notice-warning is-dismissible">';
        echo '<p><strong>Neurg Kreisverband:</strong> Bitte schliesse die ';
        echo '<a href="' . esc_url( $url ) . '">Ersteinrichtung</a> ab ';
        echo '(Verbandsebenen, Impressum, Datenschutz, Verbandsdaten).</p>';
        echo '</div>';
        return;
    }

    // Setup complete but legal pages have issues — specific warnings.
    $problems = array();

    if ( ! $impressum_id || 'publish' !== get_post_status( $impressum_id ) ) {
        $problems[] = 'Impressum-Seite ist nicht veröffentlicht';
    }
    if ( ! $datenschutz_id || 'publish' !== get_post_status( $datenschutz_id ) ) {
        $problems[] = 'Datenschutz-Seite ist nicht veröffentlicht';
    }

    if ( ! empty( $problems ) ) {
        echo '<div class="notice notice-error">';
        echo '<p><strong>Rechtliche Pflichtseiten fehlen im Footer:</strong> ';
        echo esc_html( implode( ', ', $problems ) ) . '. ';
        echo 'Bitte unter <a href="' . esc_url( $url ) . '">Verbands-Setup</a> prüfen. ';
        echo 'Impressum und Datenschutz müssen veröffentlicht sein, damit sie im Footer erscheinen.</p>';
        echo '</div>';
    }
}
add_action( 'admin_notices', 'gk_setup_admin_notice' );


// ── Setup Page ──────────────────────────────────────────────────────────────

/**
 * Setup menu.
 */
function gk_setup_menu() {
    add_menu_page(
        'Ersteinrichtung',
        'Verbands-Setup',
        'manage_options',
        'gk-setup',
        'gk_setup_page_cb',
        'dashicons-admin-generic',
        2
    );
}
add_action( 'admin_menu', 'gk_setup_menu' );

/**
 * Register setup settings.
 */
function gk_register_setup_settings() {
    register_setting(
        'gk_setup',
        'gk_kv_info',
        array(
			'type'              => 'array',
			'sanitize_callback' => 'gk_sanitize_kv_info',
			'default'           => array(),
        )
    );
}
add_action( 'admin_init', 'gk_register_setup_settings' );

/**
 * Resolve an existing page ID (published OR draft) for admin setup selection so saving
 * the wizard never silently wipes an unpublished Datenschutz draft.
 *
 * @param mixed $value Candidate page ID.
 * @return int Valid page ID or 0.
 */
function gk_setup_page_id( $value ) {
    $id   = is_scalar( $value ) ? absint( $value ) : 0;
    $page = $id ? get_post( $id ) : null;
    return ( $page && 'page' === $page->post_type && in_array( $page->post_status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) ? (int) $page->ID : 0;
}

/**
 * Provision starter pages (Startseite, Termine, Mitmachen, Kontakt) and initial Main Menu
 * in a single click so non-technical volunteers never land on a blank "Hello World!" site.
 *
 * @param array $kv Cleaned setup info.
 * @return array{front_page_id: int, termine_id: int, mitmachen_id: int, kontakt_id: int, menu_id: int}
 */
function gk_setup_provision_starter_site( $kv = array() ) {
    $root_term = function_exists( 'gk_get_root_term' ) ? gk_get_root_term() : get_term_by( 'slug', 'kreisverband', 'gk_zuordnung' );
    $root_id   = $root_term ? (int) $root_term->term_id : 0;

    $ensure_page = static function ( $slug, $title, $content, $template = '' ) use ( $root_id ) {
        $existing = get_page_by_path( $slug, OBJECT, 'page' );
        if ( $existing && 'trash' !== $existing->post_status ) {
            return (int) $existing->ID;
        }
        $args = array(
            'post_type'    => 'page',
            'post_title'   => $title,
            'post_name'    => $slug,
            'post_content' => $content,
            'post_status'  => 'publish',
        );
        if ( '' !== $template ) {
            $args['page_template'] = $template;
        }
        $page_id = wp_insert_post( $args, true );
        if ( is_wp_error( $page_id ) ) {
            return 0;
        }
        if ( $root_id ) {
            wp_set_object_terms( $page_id, array( $root_id ), 'gk_zuordnung' );
        }
        return (int) $page_id;
    };

    $site_label = ! empty( $kv['short_name'] ) ? $kv['short_name'] : ( ! empty( $kv['name'] ) ? $kv['name'] : get_bloginfo( 'name' ) );
    $home_id    = $ensure_page( 'startseite', 'Startseite', '<p>Willkommen bei ' . esc_html( $site_label ) . '!</p>', 'page-home.php' );
    $termine_id = $ensure_page( 'termine', 'Termine', '[termine]', 'page-termine.php' );
    $mitmachen  = $ensure_page( 'mitmachen', 'Mitmachen', '<p>Schön, dass du dich engagieren möchtest! Schreib uns einfach oder komm zu unserem nächsten Treffen vorbei.</p>', 'page-templates/mach-mit.php' );
    $kontakt_id = $ensure_page( 'kontakt', 'Kontakt', '<p>Du hast Fragen oder Anregungen? Schreib uns eine Nachricht:</p>[kontaktformular]' );

    if ( $home_id && 'page' !== get_option( 'show_on_front' ) ) {
        update_option( 'show_on_front', 'page' );
        update_option( 'page_on_front', $home_id );
    }

    // Create & bind initial Main Menu to both nav-main and nav-mobile if none assigned yet.
    $locations = get_nav_menu_locations();
    $menu_id   = (int) ( $locations['nav-main'] ?? 0 );
    if ( empty( $locations['nav-main'] ) ) {
        $menu_name = 'Hauptmenü';
        $menu_obj  = wp_get_nav_menu_object( $menu_name );
        $menu_id   = $menu_obj ? (int) $menu_obj->term_id : wp_create_nav_menu( $menu_name );
        if ( ! is_wp_error( $menu_id ) && $menu_id ) {
            $existing_items = wp_get_nav_menu_items( $menu_id );
            if ( empty( $existing_items ) ) {
                $starter_pages = array_filter(
                    array(
                        'Termine'   => $termine_id,
                        'Mitmachen' => $mitmachen,
                        'Kontakt'   => $kontakt_id,
                    )
                );
                foreach ( $starter_pages as $label => $pid ) {
                    wp_update_nav_menu_item(
                        $menu_id,
                        0,
                        array(
                            'menu-item-title'     => $label,
                            'menu-item-object'    => 'page',
                            'menu-item-object-id' => $pid,
                            'menu-item-type'      => 'post_type',
                            'menu-item-status'    => 'publish',
                        )
                    );
                }
            }
            $locations['nav-main']   = $menu_id;
            $locations['nav-mobile'] = $menu_id;
            set_theme_mod( 'nav_menu_locations', $locations );
        }
    }

    // Fresh starter installs have no legacy unassigned posts — suppress legacy migration notice.
    if ( ! get_option( 'gk_zuordnung_migrated' ) ) {
        update_option( 'gk_zuordnung_migrated', '1', false );
    }

    return array(
        'front_page_id' => (int) $home_id,
        'termine_id'    => (int) $termine_id,
        'mitmachen_id'  => (int) $mitmachen,
        'kontakt_id'    => (int) $kontakt_id,
        'menu_id'       => is_wp_error( $menu_id ) ? 0 : (int) $menu_id,
    );
}

/**
 * Sanitize kv info.
 *
 * @param array $input Input.
 */
function gk_sanitize_kv_info( $input ) {
    if ( ! is_array( $input ) ) {
		return array();
    }

    if ( ! empty( $input['email'] ) && ! gk_validate_public_email( $input['email'] ) ) {
        add_settings_error( 'gk_kv_info', 'invalid_public_email', __( 'Bitte eine gültige öffentliche Kontakt-E-Mail-Adresse eingeben. Die ungültige Adresse wurde nicht gespeichert.', 'neurg-kreisverband' ) );
    }

    $clean = array(
        'name'             => sanitize_text_field( $input['name'] ?? '' ),
        'short_name'       => sanitize_text_field( $input['short_name'] ?? '' ),
        'address'          => sanitize_textarea_field( $input['address'] ?? '' ),
        'email'            => gk_validate_public_email( $input['email'] ?? '' ),
        'newsletter_email' => gk_validate_public_email( $input['newsletter_email'] ?? '' ),
        'phone'            => sanitize_text_field( $input['phone'] ?? '' ),
        'website'          => esc_url_raw( $input['website'] ?? '' ),
        'impressum_page'   => gk_setup_page_id( $input['impressum_page'] ?? 0 ),
        'datenschutz_page' => gk_setup_page_id( $input['datenschutz_page'] ?? 0 ),
        'social_facebook'  => sanitize_text_field( $input['social_facebook'] ?? '' ),
        'social_instagram' => sanitize_text_field( $input['social_instagram'] ?? '' ),
        'social_x'         => sanitize_text_field( $input['social_x'] ?? '' ),
        'social_tiktok'    => sanitize_text_field( $input['social_tiktok'] ?? '' ),
        'social_threads'   => sanitize_text_field( $input['social_threads'] ?? '' ),
        'social_mastodon'  => sanitize_text_field( $input['social_mastodon'] ?? '' ),
        'social_bluesky'   => sanitize_text_field( $input['social_bluesky'] ?? '' ),
        'social_youtube'   => sanitize_text_field( $input['social_youtube'] ?? '' ),
    );

    // Keep WordPress site title in sync with the chapter's short name (or full name) when explicitly requested or default.
    $sync_title = $clean['short_name'] ? $clean['short_name'] : $clean['name'];
    if ( '' !== $sync_title && ! empty( $input['sync_blogname'] ) ) {
        update_option( 'blogname', $sync_title );
    }

    // Sanitize Verbände list.
    $verbaende = array();
    if ( ! empty( $input['verbaende'] ) && is_array( $input['verbaende'] ) ) {
        foreach ( $input['verbaende'] as $entry ) {
            $name = sanitize_text_field( $entry['name'] ?? '' );
            $url  = esc_url_raw( $entry['url'] ?? '' );
            if ( $name && $url ) {
                $verbaende[] = array(
					'name' => $name,
					'url'  => $url,
				);
            }
        }
    }
    $clean['verbaende'] = $verbaende;
    $clean              = array_merge( $clean, gk_sanitize_association_structure( $input ) );

    // Auto-create Impressum page if requested.
    if ( ! empty( $input['create_impressum'] ) && empty( $clean['impressum_page'] ) ) {
        $page_id = wp_insert_post(
            array(
				'post_title'   => 'Impressum',
				'post_content' => gk_impressum_template( $clean ),
				'post_status'  => 'publish',
				'post_type'    => 'page',
            )
        );
        if ( ! is_wp_error( $page_id ) ) {
            $clean['impressum_page'] = $page_id;
        }
    }

    // Auto-create Datenschutz page if requested.
    if ( ! empty( $input['create_datenschutz'] ) && empty( $clean['datenschutz_page'] ) ) {
        $page_id = wp_insert_post(
            array(
				'post_title'   => 'Datenschutzerklärung',
				'post_content' => "<h2>Datenschutzerklärung</h2>\n<p>[Bitte ergänze hier die Datenschutzerklärung eures Verbands. Vorlagen findet ihr im Grünen Netz. Sobald der Text vollständig ist, klicke oben rechts auf „Veröffentlichen“.]</p>",
				'post_status'  => 'draft',
				'post_type'    => 'page',
            )
        );
        if ( ! is_wp_error( $page_id ) ) {
            $clean['datenschutz_page'] = $page_id;
            update_option( 'wp_page_for_privacy_policy', $page_id );
        }
    }

    // Optional 1-click starter pages & menu provisioning.
    if ( ! empty( $input['create_starter_site'] ) ) {
        gk_setup_provision_starter_site( $clean );
    }

    return $clean;
}

/**
 * Impressum template.
 *
 * @param mixed $kv Kv.
 */
function gk_impressum_template( $kv ) {
    $content  = "<h2>Angaben gemäß § 5 DDG</h2>\n";
    $content .= '<p>' . esc_html( $kv['name'] ?? '' ) . "<br>\n";
    $content .= nl2br( esc_html( $kv['address'] ?? '' ) ) . "</p>\n\n";
    $content .= "<h3>Vertretungsberechtigter Vorstand</h3>\n";
    $content .= "<p>[Bitte Namen der vertretungsberechtigten Personen ergänzen]</p>\n\n";
    $content .= "<h3>Kontakt</h3>\n<p>";
    if ( ! empty( $kv['phone'] ) ) {
		$content .= 'Telefon: ' . esc_html( $kv['phone'] ) . "<br>\n";
    }
    if ( $kv['email'] ) {
		$content .= 'E-Mail: ' . esc_html( $kv['email'] );
    }
    $content .= "</p>\n\n";
    $content .= "<h3>Verantwortlich für den Inhalt nach § 18 Abs. 2 MStV</h3>\n";
    $content .= '<p>[Bitte Namen der verantwortlichen Person ergänzen]<br>' . "\n";
    $content .= esc_html( $kv['name'] ) . "<br>\n";
    $content .= nl2br( esc_html( $kv['address'] ) ) . "</p>\n";
    return $content;
}


/**
 * Setup page cb.
 */
function gk_setup_page_cb() {
    if ( ! current_user_can( 'manage_options' ) ) {
		return;
    }

    $kv = get_option( 'gk_kv_info', array() );

    // Migrate social_twitter → social_x (one-time, on display).
    if ( empty( $kv['social_x'] ) && ! empty( $kv['social_twitter'] ) ) {
        $kv['social_x'] = $kv['social_twitter'];
    }

    $kv = wp_parse_args(
        $kv,
        array(
			'name'             => '',
			'short_name'       => '',
			'address'          => '',
			'email'            => '',
			'newsletter_email' => '',
			'phone'            => '',
			'website'          => '',
			'impressum_page'   => 0,
			'datenschutz_page' => 0,
			'social_facebook'  => '',
			'social_instagram' => '',
			'social_x'         => '',
			'social_tiktok'    => '',
			'social_threads'   => '',
			'social_mastodon'  => '',
			'social_bluesky'   => '',
			'social_youtube'   => '',
			'verbaende'        => array(),
        )
    );

    // Pre-fill defaults when empty.
    if ( empty( $kv['verbaende'] ) ) {
        $kv['verbaende'] = gk_verbaende_defaults();
    }

    $complete = gk_setup_is_complete();
    $pages    = get_pages(
        array(
			'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
			'sort_order'  => 'ASC',
			'sort_column' => 'post_title',
        )
    );
    ?>
    <div class="wrap">
        <h1>Verband einrichten</h1>
        <?php settings_errors( 'gk_kv_info' ); ?>

        <div class="card" style="max-width:860px;border-left:4px solid #005538;padding:12px 18px;margin-bottom:16px;">
            <p style="margin:0;"><strong>Willkommen bei Neurg!</strong> In drei Minuten ist eure Verbands-Website einsatzbereit. Keine Sorge: Du kannst jederzeit alles ändern – und nichts kaputtmachen. Alle Bezeichnungen, Seiten und beliebig viele Untergliederungen lassen sich später jederzeit anpassen.</p>
        </div>

        <?php if ( $complete ) : ?>
            <div class="notice notice-success"><p>Einrichtung abgeschlossen! <a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer">Website ansehen &rarr;</a> &nbsp;|&nbsp; <a href="<?php echo esc_url( admin_url( 'admin.php?page=gk-settings' ) ); ?>">Gliederungen &amp; Startseite verwalten</a></p></div>
        <?php else : ?>
            <div class="notice notice-info"><p>Bitte fülle alle Pflichtfelder (*) aus, um die Ersteinrichtung abzuschließen.</p></div>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields( 'gk_setup' ); ?>

            <h2>1. Verbandsebenen auswählen</h2>
            <p>Eure Website startet auf eurer Hauptebene (z.&nbsp;B. Kreisverband, Ortsverband, Bezirksverband oder Landesverband) und kann <strong>beliebig viele weitere Untergliederungen</strong> darunter abbilden – vom Bund über Land, Bezirk und Kreis bis zum Ort, Stadtteil oder zur Arbeitsgruppe. Alle Bezeichnungen können hier jederzeit geändert werden.</p>
            <?php gk_render_association_setup( $kv ); ?>

            <details style="margin:0.5rem 0 1.5rem;padding:10px 14px;background:#fff;border:1px solid #dcdcde;border-radius:4px;">
                <summary style="cursor:pointer;font-weight:600;">Weitere Ebenen (optional, für 3 oder mehr Gliederungsebenen)</summary>
                <p class="description">Standardmäßig benennt Neurg tiefere Ebenen automatisch entlang der GRÜNEN Gliederungskette (z.&nbsp;B. Landesverband &rarr; Bezirksverband &rarr; Kreisverband &rarr; Ortsverband &rarr; Stadtteilgruppe &rarr; Arbeitsgruppe). Hier kannst du bei Bedarf eigene Standardnamen für Ebene 3 und Ebene 4 festlegen. Einzelne Gliederungen können außerdem individuell benannt werden.</p>
                <table class="form-table">
                    <?php
                    foreach ( array(
						2 => '3. Ebene (Untergliederung der 2. Ebene)',
						3 => '4. Ebene (weitere Untergliederung)',
					) as $depth_num => $depth_label ) :
						?>
                    <tr>
                        <th><label for="gk-level-<?php echo esc_attr( $depth_num ); ?>"><?php echo esc_html( $depth_label ); ?></label></th>
                        <td>
                            <select id="gk-level-<?php echo esc_attr( $depth_num ); ?>" name="gk_kv_info[levels][<?php echo esc_attr( $depth_num ); ?>][type]">
                                <option value="">— Automatisch (Standard) —</option>
                                <?php foreach ( gk_association_types() as $val => $forms ) : ?>
                                <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $kv['levels'][ $depth_num ]['type'] ?? '', $val ); ?>><?php echo esc_html( $forms['plural'] ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </details>

            <h2>2. Angaben zum Hauptverband</h2>
            <table class="form-table">
            <tr>
                <th><label for="gk_kv_name">Name *</label></th>
                <td><input type="text" name="gk_kv_info[name]" id="gk_kv_name" value="<?php echo esc_attr( $kv['name'] ); ?>" class="regular-text" required /><br><span class="description">Vollständiger Name, z.B. „BÜNDNIS 90/DIE GRÜNEN Stadtverband Musterstadt“.</span></td>
            </tr>
            <tr>
                <th><label for="gk_kv_short">Kurzname</label></th>
                <td><input type="text" name="gk_kv_info[short_name]" id="gk_kv_short" value="<?php echo esc_attr( $kv['short_name'] ); ?>" class="regular-text" /><br>
                <label><input type="checkbox" name="gk_kv_info[sync_blogname]" value="1" <?php checked( ! $complete ); ?> /> Auch als WordPress-Website-Titel übernehmen</label><br>
                <span class="description">z.B. „Grüne Musterstadt“ (für Kopfzeile, Navigation und Browser-Tab)</span></td>
            </tr>
            <tr>
                <th><label for="gk_kv_address">Anschrift *</label></th>
                <td><textarea name="gk_kv_info[address]" id="gk_kv_address" rows="3" cols="50" required><?php echo esc_textarea( $kv['address'] ); ?></textarea></td>
            </tr>
            <tr>
                <th><label for="gk_kv_email">E-Mail *</label></th>
                <td><input type="email" name="gk_kv_info[email]" id="gk_kv_email" value="<?php echo esc_attr( $kv['email'] ); ?>" class="regular-text" required /></td>
            </tr>
            <tr>
                <th><label for="gk_kv_newsletter_email">Newsletter-Empfänger</label></th>
                <td><input type="email" name="gk_kv_info[newsletter_email]" id="gk_kv_newsletter_email" value="<?php echo esc_attr( $kv['newsletter_email'] ); ?>" class="regular-text" /><br><span class="description">Empfängt Anfragen aus <code>[newsletter_anfrage]</code>. Leer: die E-Mail-Adresse oben.</span></td>
            </tr>
            <tr>
                <th><label for="gk_kv_phone">Telefon</label></th>
                <td><input type="text" name="gk_kv_info[phone]" id="gk_kv_phone" value="<?php echo esc_attr( $kv['phone'] ); ?>" class="regular-text" /></td>
            </tr>
            <tr>
                <th><label for="gk_kv_website">Website</label></th>
                <td><input type="url" name="gk_kv_info[website]" id="gk_kv_website" value="<?php echo esc_attr( $kv['website'] ); ?>" class="regular-text" /></td>
            </tr>
            </table>

            <h2>Soziale Medien</h2>
            <p class="description">URL oder Username &mdash; beides funktioniert.</p>
            <table class="form-table">
            <tr>
                <th><label for="gk_social_instagram">Instagram</label></th>
                <td><input type="text" name="gk_kv_info[social_instagram]" id="gk_social_instagram" value="<?php echo esc_attr( $kv['social_instagram'] ); ?>" class="regular-text" /></td>
            </tr>
            <tr>
                <th><label for="gk_social_facebook">Facebook</label></th>
                <td><input type="text" name="gk_kv_info[social_facebook]" id="gk_social_facebook" value="<?php echo esc_attr( $kv['social_facebook'] ); ?>" class="regular-text" /></td>
            </tr>
            <tr>
                <th><label for="gk_social_x">X</label></th>
                <td><input type="text" name="gk_kv_info[social_x]" id="gk_social_x" value="<?php echo esc_attr( $kv['social_x'] ); ?>" class="regular-text" /></td>
            </tr>
            <tr>
                <th><label for="gk_social_tiktok">TikTok</label></th>
                <td><input type="text" name="gk_kv_info[social_tiktok]" id="gk_social_tiktok" value="<?php echo esc_attr( $kv['social_tiktok'] ); ?>" class="regular-text" /></td>
            </tr>
            <tr>
                <th><label for="gk_social_threads">Threads</label></th>
                <td><input type="text" name="gk_kv_info[social_threads]" id="gk_social_threads" value="<?php echo esc_attr( $kv['social_threads'] ); ?>" class="regular-text" /></td>
            </tr>
            <tr>
                <th><label for="gk_social_bluesky">Bluesky</label></th>
                <td><input type="text" name="gk_kv_info[social_bluesky]" id="gk_social_bluesky" value="<?php echo esc_attr( $kv['social_bluesky'] ); ?>" class="regular-text" /></td>
            </tr>
            <tr>
                <th><label for="gk_social_mastodon">Mastodon</label></th>
                <td><input type="text" name="gk_kv_info[social_mastodon]" id="gk_social_mastodon" value="<?php echo esc_attr( $kv['social_mastodon'] ); ?>" class="regular-text" /><br><span class="description">URL oder @user@instanz</span></td>
            </tr>
            <tr>
                <th><label for="gk_social_youtube">YouTube</label></th>
                <td><input type="text" name="gk_kv_info[social_youtube]" id="gk_social_youtube" value="<?php echo esc_attr( $kv['social_youtube'] ); ?>" class="regular-text" /></td>
            </tr>
            </table>

            <h2>Verbände</h2>
            <p class="description">Links zu übergeordneten Verbänden, die im Footer angezeigt werden. Grüne.de und die Bundestagsfraktion sind vorausgefüllt.</p>
            <table class="form-table" id="gk-verbaende-table">
                <thead>
                <tr>
                    <th style="width:40%">Name</th>
                    <th style="width:50%">URL</th>
                    <th style="width:10%"></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ( $kv['verbaende'] as $i => $v ) : ?>
                <tr class="gk-verband-row">
                    <td><input type="text" name="gk_kv_info[verbaende][<?php echo esc_html( $i ); ?>][name]" value="<?php echo esc_attr( $v['name'] ); ?>" class="regular-text" /></td>
                    <td><input type="url" name="gk_kv_info[verbaende][<?php echo esc_html( $i ); ?>][url]" value="<?php echo esc_attr( $v['url'] ); ?>" class="regular-text" /></td>
                    <td><button type="button" class="button gk-remove-verband" title="Entfernen">&times;</button></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><button type="button" class="button" id="gk-add-verband">+ Verband hinzufügen</button></p>

            <script>
            (function(){
                var table = document.getElementById('gk-verbaende-table');
                var tbody = table.querySelector('tbody');

                document.getElementById('gk-add-verband').addEventListener('click', function(){
                    var idx = tbody.querySelectorAll('tr').length;
                    var tr = document.createElement('tr');
                    tr.className = 'gk-verband-row';
                    tr.innerHTML =
                        '<td><input type="text" name="gk_kv_info[verbaende][' + idx + '][name]" value="" class="regular-text" /></td>' +
                        '<td><input type="url" name="gk_kv_info[verbaende][' + idx + '][url]" value="" class="regular-text" /></td>' +
                        '<td><button type="button" class="button gk-remove-verband" title="Entfernen">&times;</button></td>';
                    tbody.appendChild(tr);
                });

                tbody.addEventListener('click', function(e){
                    if ( e.target.classList.contains('gk-remove-verband') ) {
                        e.target.closest('tr').remove();
                        // Re-index names so PHP receives a clean array.
                        tbody.querySelectorAll('tr').forEach(function(tr, i){
                            tr.querySelectorAll('input').forEach(function(inp){
                                inp.name = inp.name.replace(/\[verbaende\]\[\d+\]/, '[verbaende][' + i + ']');
                            });
                        });
                    }
                });
            })();
            </script>

            <h2>Pflichtseiten</h2>
            <p class="description">Impressum und Datenschutz sind gesetzlich vorgeschrieben (§ 5 DDG, § 18 Abs. 2 MStV, DSGVO) und erscheinen automatisch im Footer der Website. Beide Seiten müssen veröffentlicht sein.</p>
            <table class="form-table">
            <tr>
                <th><label for="gk_impressum">Impressum *</label></th>
                <td>
                    <select name="gk_kv_info[impressum_page]" id="gk_impressum">
                        <option value="">-- Seite wählen --</option>
                        <?php foreach ( $pages as $p ) : ?>
                            <option value="<?php echo esc_attr( $p->ID ); ?>" <?php selected( $kv['impressum_page'], $p->ID ); ?>><?php echo esc_html( $p->post_title . ( 'publish' !== $p->post_status ? ' (Entwurf)' : '' ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label style="margin-left:1em"><input type="checkbox" name="gk_kv_info[create_impressum]" value="1" <?php checked( ! $kv['impressum_page'] ); ?> /> Neue Impressum-Seite erstellen</label>
                    <?php if ( ! empty( $kv['impressum_page'] ) ) : ?>
                        <a class="button button-small" style="margin-left:.5em" href="<?php echo esc_url( get_edit_post_link( (int) $kv['impressum_page'] ) ); ?>">Bearbeiten</a>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th><label for="gk_datenschutz">Datenschutz *</label></th>
                <td>
                    <select name="gk_kv_info[datenschutz_page]" id="gk_datenschutz">
                        <option value="">-- Seite wählen --</option>
                        <?php foreach ( $pages as $p ) : ?>
                            <option value="<?php echo esc_attr( $p->ID ); ?>" <?php selected( $kv['datenschutz_page'], $p->ID ); ?>><?php echo esc_html( $p->post_title . ( 'publish' !== $p->post_status ? ' (Entwurf – noch veröffentlichen)' : '' ) ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label style="margin-left:1em"><input type="checkbox" name="gk_kv_info[create_datenschutz]" value="1" <?php checked( ! $kv['datenschutz_page'] ); ?> /> Neue Datenschutz-Seite erstellen (Entwurf)</label>
                    <?php if ( ! empty( $kv['datenschutz_page'] ) ) : ?>
                        <a class="button button-small" style="margin-left:.5em" href="<?php echo esc_url( get_edit_post_link( (int) $kv['datenschutz_page'] ) ); ?>">Bearbeiten &amp; veröffentlichen</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php if ( 'page' !== get_option( 'show_on_front' ) || empty( get_nav_menu_locations()['nav-main'] ) ) : ?>
            <tr>
                <th>Schnellstart</th>
                <td>
                    <label><input type="checkbox" name="gk_kv_info[create_starter_site]" value="1" <?php checked( ! $complete ); ?> /> <strong>Startseite, Termine, Mitmachen, Kontakt &amp; Hauptmenü automatisch einrichten</strong></label>
                    <p class="description">Empfohlen bei Neuinstallation: Legt alle wichtigen Standardseiten und das Hauptmenü an, damit die Website sofort startklar ist.</p>
                </td>
            </tr>
            <?php endif; ?>
            </table>

            <?php submit_button( 'Einstellungen speichern' ); ?>
        </form>
    </div>
    <?php
}


// ── Template Tags: Access KV Info ───────────────────────────────────────────

/**
 * Get kv info.
 *
 * @param string $key Key.
 */
function gk_get_kv_info( $key = '' ) {
    $kv          = get_option( 'gk_kv_info', array() );
    $kv          = is_array( $kv ) ? $kv : array();
    $kv['email'] = gk_validate_public_email( $kv['email'] ?? '' );
    if ( $key ) {
        return isset( $kv[ $key ] ) ? $kv[ $key ] : '';
    }
    return $kv;
}

/**
 * Kv name.
 */
function gk_kv_name() {
    return gk_get_kv_info( 'name' );
}

/**
 * Kv short name.
 */
function gk_kv_short_name() {
    $short = gk_get_kv_info( 'short_name' );
    return $short ? $short : gk_get_kv_info( 'name' );
}

/**
 * Verbaende defaults.
 */
function gk_verbaende_defaults() {
    return array(
        array(
			'name' => 'Bundesverband',
			'url'  => 'https://www.gruene.de',
		),
        array(
			'name' => 'Bundestagsfraktion',
			'url'  => 'https://www.gruene-bundestag.de',
		),
    );
}

/**
 * Get verbaende.
 */
function gk_get_verbaende() {
    $verbaende = gk_get_kv_info( 'verbaende' );
    if ( empty( $verbaende ) || ! is_array( $verbaende ) ) {
        return gk_verbaende_defaults();
    }
    return $verbaende;
}
