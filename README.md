# [Neurg](https://neurg.de)

Kostenloses, DSGVO-konformes WordPress-Theme für **GRÜNE Verbände auf allen Ebenen** — vom einzelnen Ortsverband bis hin zu beliebig tief verschachtelten Strukturen (*Bundesverband → Landesverband → Bezirksverband → Kreisverband → Ortsverband → Stadtteilgruppe / AG*).

**[neurg.de](https://neurg.de)** — Live-Demo im Browser, Online-Handbuch und Download.

- **Für Ehrenamtliche & Redaktionen:** [Benutzerhandbuch (Schritt für Schritt, ohne Fachchinesisch)](docs/BENUTZERHANDBUCH.md)
- **Für die Verbandsstruktur:** [Beliebig viele Verbandsebenen & Vererbung](docs/VERBANDSEBENEN.md)
- **Für Entwickler*innen & Administration:** [Architektur, Tests & WordPress.org-Paket](docs/ENTWICKLUNG.md)

![Screenshot](theme/screenshot.png)

## Warum Neurg?

- **Einfach starten — WordPress + Theme hochladen = fertig:** Der Einrichtungsassistent legt auf Wunsch Startseite, Termine, Mitmachen, Kontakt, Impressum (§ 5 DDG / § 18 Abs. 2 MStV), Datenschutz und Hauptmenü mit einem Klick an.
- **Automatische 1-Klick-Updates:** Eingebauter WordPress-Updater (`Update URI: https://neurg.de/updates/`), plus optionaler Split-Build (`make wporg-dist`) für das WordPress.org-Verzeichnis (`neurg` Theme + `neurg-verband` Begleit-Plugin).
- **Beliebig tiefe N-Ebenen-Hierarchie:** Startet auf jeder Ebene und ergänzt jederzeit weitere Untergliederungen darunter — inklusive Pfadleiste (Breadcrumb), Vererbung (Impressum, Datenschutz, Spenden, Footer, Social Links), Beitrags-/Termin-Bündelung und eigener Karte je Ebene.
- **8 visuelle Gutenberg-Blöcke statt Shortcode-Tippen:** Kategorie **Verband (Neurg)** für Karte, Termine, Team, Abteilung, Untergliederungen, Kontaktformular, Newsletter und Spenden.
- **Mehrere persönliche Konten & Teilbaum-Verwaltung:** Jedes Mitglied bekommt ein eigenes WordPress-Konto mit flexibler Zuordnung zu einer oder mehreren Gliederungen (optional inkl. aller Untergliederungen).
- **100 % DSGVO-freundlich & barrierefrei (WCAG 2.1 AA):** Null externe CDN-/Schrift-Requests (alle Icons als lokale Inline-SVGs, lokale *PT Sans*, optional same-origin Upload für lizenzierte *GrueneTypeNeue*), Grünes Design System 2024, Dark Mode, OpenStreetMap-Karten & -Routen.

## Schnellstart für lokale Entwicklung

```bash
make setup       # Docker-Container starten, WordPress installieren, Theme aktivieren & Demodaten anlegen
make test        # PHPUnit-Suite ausführen
make phpcs       # WordPress Coding Standards & PHP 8.1–8.4 Compatibility prüfen
make js-check    # JS-Syntax & Kartengenerator-Tests prüfen
make zip         # Einzel-ZIP (neurg-kreisverband-X.Y.Z.zip) bauen
make wporg-dist  # WordPress.org Split-Pakete (neurg + neurg-verband) bauen
```

## Lizenz

GPL-2.0-or-later — siehe [LICENSE](LICENSE).

Inspiriert von „Joseph knows best“ von Benjamin Jopen (kre8tiv.de) und der Weiterentwicklung von Andreas Gregor (andreasgregor.de). Vollständig neu aufgebaut von Severin Kistner ([neurg.de](https://neurg.de)).
