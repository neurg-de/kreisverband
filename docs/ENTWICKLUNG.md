# Entwicklung, Architektur & Betrieb (Neurg)

Diese technische Dokumentation richtet sich an Entwickler*innen und Administrator*innen. Die leicht verständliche Anleitung für Redaktionen findest du in [BENUTZERHANDBUCH.md](BENUTZERHANDBUCH.md).

## Modularer Aufbau (`theme/inc/`)

`theme/functions.php` trennt die Theme-Darstellung sauber vom Verbands-Kern (`if ( ! defined( 'NEURG_VERBAND_PLUGIN' ) )`):

- **Präsentation (immer im Theme):** `icons.php` (lokale Inline-SVG-Registry), `theme-setup.php` (Theme-Support, Menüs, lokale Schrift-Customizer-Option, `gk_page_navi()`), `updater.php` (nativer `update_themes_neurg.de` Auto-Updater).
- **Verbands-Kern (im Einzel-ZIP enthalten; im WP.org-Split als Begleit-Plugin `neurg-verband`):**
  - `association.php`, `hierarchy.php`: Beliebig tiefe N-Ebenen-Hierarchie auf `gk_zuordnung`, Zyklusschutz, Ahnenketten-Vererbung, `_gk_user_scopes` Multi-User-/Teilbaum-Scopes, Breadcrumb.
  - `post-types.php`, `events.php`, `event-scopes.php`, `meta-boxes.php`, `abteilung-meta.php`, `person-affiliation.php`: CPTs `person` & `gk_event`, iCal-Export mit Cache-Versionierung, Duplizieren-Aktion, reaktive Abteilungs-Meta-Box.
  - `roles.php`, `role-security.php`, `role-overview.php`, `media-scope.php`, `media-review.php`: Strikte Mandantentrennung für Classic Editor, REST API, `post_parent`, `wp_block`/FSE-CPTs, Medienbibliothek und Menüs.
  - `ortsverband.php`, `ov-home.php`, `ov-editor.php`, `ov-subpages.php`: Bereichs-Startseiten, Sektionssteuerung, Roll-up, kollisionsfreie Multi-Segment-Rewrite-Regeln.
  - `blocks.php`, `shortcodes.php`, `team-carousel.php`: 8 servergerenderte Gutenberg-Blöcke (`neurg` Kategorie) + abwärtskompatible Shortcodes.
  - `kreiskarte.php`, `kreiskarte-generator.php`: Per-Node-SVG-Karten aus OpenStreetMap mit strenger server- & clientseitiger Geometrie-/Pfad-Sanitierung.
  - `setup-wizard.php`, `admin.php`, `settings.php`, `contact-form.php`, `donation.php`, `cookie-consent.php`, `seo.php`, `social-links.php`, `social-share.php`, `widgets.php`.

## Distribution: Einzel-ZIP & WordPress.org Split

| Paket | Befehl | Beschreibung |
|---|---|---|
| **Einzel-ZIP** | `make zip` | `neurg-kreisverband-X.Y.Z.zip` — Alles in einem Theme inkl. nativem 1-Klick-Auto-Updater über `https://neurg.de/update.json`. |
| **WP.org Theme** | `make wporg-dist` | `dist/wporg/neurg-X.Y.Z.zip` — Reine Darstellung ohne CPTs/Shortcodes/Update-URI, mit freundlichem Hinweis auf das Begleit-Plugin. |
| **WP.org Plugin** | `make wporg-dist` | `dist/wporg/neurg-verband-X.Y.Z.zip` — Eigenständiges Begleit-Plugin, das `NEURG_VERBAND_PLUGIN` definiert und alle Kernmodule lädt. |

Auto-Updates lassen sich in der `wp-config.php` bei Bedarf deaktivieren:

```php
define( 'GK_DISABLE_AUTO_UPDATES', true );
```

## Lokale Tests & Qualitätssicherung

```bash
# SCSS kompilieren
npm run build

# PHP-Syntax, PHPUnit & WordPress Coding Standards (PHP 8.1–8.4)
make test
make phpcs

# JavaScript-Syntax & Kartengenerator-Tests
make js-check

# Pakete erzeugen
make zip
make wporg-dist
```

Die GitHub-Actions-Workflows (`.github/workflows/lint.yml` und `.github/workflows/release.yml`) führen vor jedem Release automatisiert PHP-Lint, PHPCS/PHPCompatibilityWP (PHP 8.1–8.4), PHPUnit, JS-Tests und den SCSS-Build aus.

## Sicherheitshinweise

- Alle dynamischen JSON-LD-Ausgaben verwenden `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`.
- Der Kartengenerator sanitisiert SVG-Pfade, Punkte, ViewBox und Transforms sowohl im Browser als auch serverseitig vor dem Speichern.
- Benutzer-Enumeration wird über `template_redirect`, `redirect_canonical`, `/wp/v2/users` (unauthentifiziert) und XML-Sitemap-Filter unterbunden, ohne REST-Endpunkte zu beschädigen.
- Das Kontaktformular prüft Empfänger gegen bekannte Verbands-Adressen (Anti-Relay), verwendet IPv6-`/64`-Präfix-Rate-Limiting und konsumiert Rate-Limit-Slots erst nach erfolgreichem `wp_mail()`.
