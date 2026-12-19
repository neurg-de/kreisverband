# Beliebig viele Verbandsebenen in Neurg

Neurg bildet die föderale Struktur von BÜNDNIS 90/DIE GRÜNEN in einer einzigen WordPress-Installation ab — **auf jeder beliebigen Ebene und beliebig tief verschachtelbar**.

## Grundprinzip

Ihr startet genau auf der Ebene eures Verbands (Tiefe 0 = Hauptebene) und könnt jederzeit beliebig viele Untergliederungen darunter anlegen:

- **1 Ebene:** Einzelner Ortsverband ohne Untergliederungen
- **2 Ebenen:** Kreisverband → Ortsverbände (oder Stadtverband → Stadtteilgruppen)
- **3–6+ Ebenen:** z. B. *Bundesverband → Landesverband → Bezirksverband → Kreisverband → Ortsverband → Stadtteilgruppe / Basisgruppe / Arbeitsgruppe*

Auf derselben Ebene lassen sich unterschiedliche Typen frei mischen (z. B. unter einem Kreisverband gleichzeitig *Ortsverbände*, *Ortsgruppen* und *Arbeitsgruppen*).

## Technische Abbildung (100 % rückwärtskompatibel)

- Die Taxonomie `gk_zuordnung` ist hierarchisch (`parent = term_id`).
- Der Wurzel-Term behält seinen kanonischen Slug `kreisverband` (Anzeigename frei im Setup wählbar).
- Bestehende flache Installationen (v0.11.x mit `parent = 0` auf allen OVs) werden automatisch und ohne Datenbank-Migration als Tiefe 1 direkt unterhalb der Hauptebene interpretiert.
- Ein eingebauter Zyklusschutz (`gk_prevent_hierarchy_cycles`) verhindert, dass eine Gliederung sich selbst oder einem eigenen Nachfahren untergeordnet wird.

## Automatische Vererbung über die gesamte Ahnenkette

Für jede Untergliederung sucht Neurg Einstellungen entlang der Kette **Selbst → Übergeordnete Gliederung → … → Hauptverband**:

| Einstellung | Verhalten |
|---|---|
| **Impressum & Datenschutz** | Eigene veröffentlichte Seite → sonst nächste höhere Ebene → sonst Hauptverband |
| **Footer-Menü** | Eigenes `nav-{slug}-footer` → sonst nächste höhere Ebene → sonst `nav-footer` |
| **Social-Media-Leiste** | Eigene Profile → sonst nächste höhere Ebene → sonst Hauptverband |
| **Spenden-Konfiguration** | Eigenes `_gk_donation` → sonst nächste höhere Ebene → sonst `gk_donation` |
| **Kontaktdaten** | Eigene Kontaktfelder → sonst geerbte Kontaktdaten der nächsthöheren Ebene |

## Orientierung & Inhalte über Ebenen hinweg

- **Pfadleiste (Breadcrumb):** Zeigt auf jeder Unterebene den vollständigen Pfad ab Hauptebene (z. B. *LV Musterland › BV Musterbezirk › KV Musterkreis › OV Musterstadt*).
- **Untergliederungen-Abschnitt:** Jede Ebene mit Untergliederungen (oder eigener Karte) kann auf ihrer Startseite den Abschnitt **Untergliederungen** einblenden.
- **Beiträge & Termine bündeln (Roll-up):** Übergeordnete Gliederungen können per Option **„Beiträge und Termine aus Untergliederungen automatisch mitanzeigen“** Inhalte aus ihrem gesamten Teilbaum aggregieren — jeder übernommene Eintrag trägt automatisch ein klickbares Schild mit dem Namen der Ursprungsgliederung.
- **Eigene Karte je Ebene:** Unter **Verbandskarte** (oder direkt über den Reiter **Karte** einer Gliederung) lässt sich für *jede* Ebene eine eigene OpenStreetMap-SVG-Karte erzeugen; das Suchfeld durchsucht automatisch auch alle tieferliegenden Ebenen.
- **Multi-User & Teilbaum-Verwaltung:** Im Benutzerprofil (`_gk_user_scopes`) können einer Person beliebig viele Gliederungen sowie optional die Option **„Inkl. aller Untergliederungen“** zugewiesen werden. Legacy-Konten mit `user_login === slug` bleiben vollständig kompatibel.
