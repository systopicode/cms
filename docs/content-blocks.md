# Abschnitte, Layouts, Blöcke (`cms_blocks`)

Stand 2026-12-23. Erste Fassung, im Pilotprojekt erprobt (eine ganze
Bildschirmseite umgebaut, Pixel-Vergleich vorher/nachher gleich). Die
ausführliche Herleitung mit allen Entscheidungen steht im Konzeptpapier
`docs/content-structure.concept.md`; das enthält Projektdetails und liegt
deshalb nicht im Repo (es reist per Sync).

## Grundsatz

- **Seiten** sind nur, was eine eigene Adresse hat. Alles darunter, was nur
  der Gliederung dient, ist ein Knoten eigener Art in `cms_nodes`:
  `section` (Abschnitt mit Anker), `layout` (Stapel, Reihe, Raster) und
  `block` (Inhalt). Daten je Knoten in `cms_blocks` (Template, Name,
  `props`/`place` als JSON), Texte in `cms_texts`, Medien als Medienknoten
  unter dem Block.
- Templates heißen nach Funktion, nicht nach Inhalt. Layouts lassen sich
  schachteln. Die Ausgabe hat keine Inline-Styles; Platzierung steht als
  `data-*` am Element, das Projekt-CSS bildet sie ab.

## Wo was liegt

| Was | Ort |
|---|---|
| Tabelle und Schreiben | `src/Tables/Blocks/Model.php`, `Operator.php` (anlegen, verschieben, ein-/ausrücken, Werte, Name, Text, entfernen) |
| Lesen | `src/Queries/BlockTree/` (ganzer Baum einer Seite in einer Abfrage, Texte in einer zweiten, Medien beim ersten Bedarf) |
| Definitionen | `src/Blocks/Definition.php`, `Definitions.php` — `block.json` aus `packages/cms/blocks` und `<projekt>/templates/blocks`, das Projekt gewinnt |
| Rendern | `src/Blocks/Renderer.php`, `BlockNode.php` (`$this` im Block-Template), `BlockField.php` |
| Seiten-Template | `$this->content()` gibt alles aus, `$this->sections()` liefert die Abschnitte fürs Kapitelmenü (`RouteNode`) |
| Sidebar-Tab „Layout“ | `panels/admin/010_pages/sidebar/015_layout/`, Aktionen in `sidebar/actions.layout.php` |
| Rechte | Recht `layout` im Pages-Panel (`panel.config.json`, Standard `cmsAdmin`): Layouts anlegen, Platzierung ändern. Texte, Blöcke, Reihenfolge nach dem normalen Bearbeitungsrecht |
| Config | `packages.cms.layout.columns` (Spalten eines Rasters ohne eigene Angabe, Standard 12) |
| Endgültig löschen | `src/Tables/Pages/Removal.php` räumt `cms_blocks` mit ab, Knoten tiefste zuerst |

Grundbausteine in `blocks/`: `section`, `layout/stack`, `layout/row`,
`layout/grid`, `text`, `heading`, `page_teaser`.

## Einen Block schreiben

Ordner unter `templates/blocks/<name>/` (Projekt) mit `block.json` und
`main.tpl.php`. Format siehe Doc-Block in `src/Blocks/Definition.php`:

- `kind`: `section`, `layout` oder `block`
- `fields` (Texte, Arten `text`, `html`)
- `props` (Arten `text`, `number`, `decimal`, `switch`, `choice`, `page`)
- `place`: nur bei Layouts, das tragen ihre Kinder
- `parents`: wo der Block stehen darf

Choice-Optionen als Liste (`["left","right"]`) oder als Objekt
`{"wert": "Label"}`. Das Objekt behält seine Schlüssel, auch `"0"`/`"1"`.

Im Template: `$this->field('body')`, `$this->prop('side', 'left')`,
`$this->place('span')`, `$this->children()`, `$this->media('images')`,
`$this->attributes([...])` fürs äußere Element (setzt `id`, die
Platzierungswerte als `data-<kebab>`, im CMS `data-block`). Ein Schalter
mit `true` wird ein Attribut ohne Wert, `false`/`null` fällt weg.

Eine andere Seite als Teaser: `page_teaser` rendert deren View `teaser`
(`teaser.tpl.php` im Seiten-Template).

## Prüfen

- `php packages/system/.cursor/tools/layout-tab-check.php <publicDir> [userId] [template]`:
  legt eine Testseite an, spielt alle Aktionen des Tabs über die CLI durch,
  prüft DB und Vorschau und räumt ab (L0–L7). Stand 2026-12-23: alles grün.
- Umbau einer bestehenden Seite vergleichen:
  `packages/system/.cursor/tools/page-shot.py <url> <out.png>` (Edge
  headless, ganze Höhe) und `png-diff.py a.png b.png [crop.png y0 y1 x0 x1]`.
  Den Vorher-Screenshot **vor** dem Umbauskript machen.
- Die Werkzeuge unter `.cursor/` reisen per Sync, nicht per Git.

## Nächste Session

Stand am Ende der Sitzung 2026-12-23:

- Der Pilotumbau ist auf den ersten Blick abgenommen. Noch offen dort:
  CMS-Vorschau und Layout-Tab von Hand ansehen, Signage-Build der Seite
  prüfen, danach die alten Kapitel-Templates und die Kapitelseiten im
  Papierkorb löschen. Die Projektdetails (Skript, Knoten, offene Punkte)
  stehen im Konzeptpapier §16 „Pilot …“.
- Dann die übrigen Seiten des Pilotprojekts nach demselben Muster
  (Umbauskript je Seite, Vorher-/Nachher-Screenshot).
- Offen im CMS:
  - Medien eines Blocks in der Oberfläche hochladen/tauschen (lesen geht:
    `BlockNode::media()`), Grundblock `image`.
  - Inline-Editor in der Vorschau; ein Klick in der Vorschau wählt den Block
    in der Gliederung.
  - Abschnitte im Seitenbaum, Seiten unter Abschnitten, Referenz `section:`.
  - Strukturelles `layout.css` aus dem CMS (bis dahin bildet das Projekt-CSS
    `data-span`/`data-start`/`data-width` ab).
  - Duplizieren; Suche, `MediaUsage`, `LinkCheck` und `Translations` lesen
    `cms_texts` der Blöcke noch nicht mit.
  - Inline-Styles in `rem` stimmen in der CMS-Vorschau nicht ganz.
- **Gestaltung des Tabs mit Lars abstimmen** (GUI-Lead); bisher nur die
  kleinste Gestaltung auf vorhandenen Mustern (`panel.css`, Abschnitt
  „Layout tab“).
