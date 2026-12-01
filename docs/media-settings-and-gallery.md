# Media Settings, Media-Liste und Galerie

Stand: 30. November 2026.

## Was es gibt

- **Media Settings** (`admin/settings/media`): Felder, die jedes Medium tragen
  kann – wie die Page Settings, aber pro Media-Node. Sichtbarkeit pro
  **Media-Gruppe** statt pro Template.
- **Media-Liste** im Main-Panel von Pages (`admin/pages/?id=<seite>&media=<gruppe>`):
  die Gruppe als Liste mit Vorschau, Dateiinfos und Settings (4 Spalten),
  sortierbar per Ziehen oder ↑/↓, Upload-Feld (+, Drag & Drop) am Ende.
  Kopf: `Seite › Media Library › [Gruppe ▾]`. Einstieg: Listen-Knopf am
  Gruppentitel der Media Library im Pylon. Klick auf Vorschau/Dateiinfo wählt
  das Medium; die eigene Sidebar zeigt dessen Tags und Rechte.
  Videos zeigen ihre **Dauer** in der Dateiinfo der Zeile und unter
  „Details“ (Sidebar, Datei-Editor): `Media::$duration`, gelesen von
  `Systopic\System\Media\VideoDuration` – MP4/M4V/MOV in PHP aus dem
  Movie-Header (`moov/mvhd`, kein Binary, ~3 ms), andere Container per
  ffprobe, wenn vorhanden.
- **Galerie** (`Systopic\Cms\Media\Gallery`): eine Gruppe als Galerie gelesen,
  erstes Medium = Poster.

## Datenmodell

Ein Baum, zwei Arten – beide in `cms_settings`, Werte in `cms_junctions`:

| Knotenart | Konstante | Werte hängen an |
|---|---|---|
| `setting` | `SettingTree::PAGE` | Page-Node |
| `mediaSetting` | `SettingTree::MEDIA` | Media-Node |

`SettingTree::load/byName/byNodeId/all`, `SettingValues::of/forNodes`,
`TemplateEditor::create` und `Settings\Operator::create` nehmen die Knotenart
als letzten Parameter, Vorgabe ist `PAGE`. Optionen erben die Art ihres
Elternteils (`Definition::$nodeType`).

`setting_show_in_templates` heißt bei Media Settings „in diesen Gruppen“
(`Definition::visibleIn`, `isVisibleIn()`). Keine neue Spalte, keine Migration.

Das Panel `030_settings/020_media` ist das Page-Settings-Panel mit
`$nodeType = MEDIA`, eigener `visibilityChoices()` (Gruppen aus
`packages.cms.media.groups`) und eigenen Texten (`visibilityWords`). Templates
und Actions sind die von `010_page` (per `include`), die Panel-Klassen erben
(`require_once` der Elternklasse – der Builder lädt per `include_once`).

Schreiben auf einen Node: `Settings\NodeSettings::store()` (Text/Zahl/Schalter,
leer = Zeile weg) und `::choose()` (Auswahl, 0 = keine). Zahlen mit Komma
(`1,5`) werden angenommen. Die Seitenleiste der Page Settings schreibt weiter
selbst (mit Konfliktprüfung).

## Das Panel der Liste: `admin/pages/media/`

```
010_pages/media/            Panel (state: selectedId)
  main.tpl.php              die Liste
  controls.tpl.php          Kopf mit Gruppenschalter
  sidebar.tpl.php           → sidebar/main
  actions.php               selectMedia, moveMedia, updateMediaValue, updateMediaSelect
  sidebar/                  Sidebar des gewählten Mediums (Sektionen = Ordner, bequests)
    005_file/  010_tags/  020_permissions/   weitere Media-Panels als Ordner
                            (file/ nutzt editor/file/facts.php)
    actions.php             toggleSidebar, Tag- und Rechte-Aktionen
```

**Die Adresse bleibt die von Pages** (`admin/pages/?id=…&media=…`,
`Pages\Panel::checkMediaView()`), und Pages zeichnet `main`, `controls` und
`sidebar` des Panels (`mediaView()`, `withChild('media', …)`). Grund: Der
Client löst relative Aktionen gegen die Adresse im Browser auf
(`http.parseURL`). Unter `admin/pages/media/` gingen die relativen Aktionen
des Pylons (`mml/…`, `upload/`, `new`, Baum) ins Leere – ein unbekannter
Pfadteil wird serverseitig zum Elternpanel, der Rest zur Aktion
(`PanelBuilder::buildChildren`). Die Requests der Liste und ihrer Sidebar
gehen deshalb an absolute Adressen (`$this->href . 'selectMedia'`).

Tags und Rechte sind der Code der Seiten-Sidebar: die Tag-Aktionen laufen
auf der Seiten-Sidebar mit `$cmsMediaTagsOnly` (wie im Datei-Editor), die
Rechte mit `$permissionNode`. Breite und Eingeklappt teilt die Media-Sidebar
mit der Seiten-Sidebar.

## Nullable und Poster

Alle Media Settings sind nullable: leer heißt „nicht gesetzt“, nicht 0.
**Das erste Medium einer Gruppe ist das Poster.** Was es setzt, gilt für alle
anderen Medien der Gruppe, die das Feld leer lassen; ein eigener Wert geht vor.
Danach käme die in admin/settings/media gesetzte Vorgabe (für die Galerie
bewusst keine gesetzt), sonst NULL – dann entscheidet das Template bzw. Skript.

**Felder pro Medientyp.** Ein Media Setting kann für Bilder, Videos oder
beide gelten (Lightbox „Media types“, Spalte `setting_show_for_types`, leer =
alle; `Definition::forKinds`, `isVisibleForKind()`, Typ über
`Gallery::kindOf()`: `image`, `video`, `file`). Ein Medium bekommt nur die
Felder seines Typs – auch beim Erben: die Bilddauer des Posters erreicht
kein Video. **Das Poster zeigt alle Felder** (mit Typangabe am Label), es
setzt die Vorgaben der ganzen Galerie für beide Typen. Ist das erste Medium
kein Bild, warnt die Liste („The poster should be an image“) – es bleibt
trotzdem Poster.

Die Spalte legt der Provisioner von `SettingTree.sql` beim ersten Lesen an
(1054 → ADD COLUMN aus dem Model), keine Migration nötig.

Die Media-Liste zeigt das: Die erste Zeile ist als Poster markiert, leere
Felder der anderen Zeilen zeigen den Poster-Wert als Platzhalter
(„As poster: Crossfade“). Ändert sich ein Poster-Wert, wird die Liste neu
gezeichnet (Fokus über `data-focus-id`), sonst nicht.

## Galerie im Template

```php
$gallery = \Systopic\Cms\Media\Gallery::of($page, 'main');
$gallery->poster;              // erstes Medium – Teaser, Träger der Settings
$gallery->items;               // die übrigen, in Library-Reihenfolge
$gallery->settings($media);    // name => Wert (eigener ?? Poster ?? Vorgabe ?? null)
$gallery->isEmpty();           // nur ein Poster
```

Werte: Auswahl → Schlüssel der Option (`crossfade`), Schalter → bool,
Zahl → float, Text → string. Felder einer Settings-Gruppe stehen unter ihrem
eigenen Namen.

## systopic.net

- Gruppe `main` (jetzt auch `webp, mp4`): Poster + Galerie.
- Media Settings (nur `main`): `duration` (Bilder: Anzeigedauer),
  `start_time` und `play_time` (Videos), `blend` (crossfade | through_black |
  cut), `blend_time`, `motion` (Preset-Auswahl), `align` (top | bottom |
  left | right | center, leer = center: welche Kante sichtbar bleibt, wo
  `cover` beschneidet). Die Deklarationen stehen
  zusätzlich in `config/settings/media.json` und entstehen daraus auf jeder
  Stage von selbst (`settings-files.md`). Ändern im Admin auf DEV, die Datei
  folgt.
- **Motion-Presets** sind die Optionen der Auswahl `motion`. Neue Presets:
  Settings › Media Settings › Motion › Add option, mit **Value** in der Form
  `zoomStart zoomEnd[, x0 y0 x1 y1]` – Zoom 1 füllt den Rahmen; ein Punkt
  „x y“ (0–1) ist die Bildstelle in der Mitte des Rahmens, von → nach.
  Ein Zoom allein (`1.3, …`) ist ein fester Zoom. Dezimalpunkt, kein Komma
  (das Komma trennt Zoom und Weg). Vorhanden: Still `1`, Zoom center
  `1 1.2`, Zoom right/left/up/down `1 1.2, …`, Pan right/left/up/down
  `1.3 1.3, …`. Unlesbarer Wert = Stillstand. Ein Preset, das auf LIVE
  angelegt wird, bleibt dort und kommt mit dem nächsten Backup auf DEV in die
  Datei.
- Options-Werte sind allgemein (auch Page Settings): Lightbox einer Option hat
  „Value (optional)“, gespeichert als Vorgabe-Junction der Option (`varchar`),
  gelesen über `Definition::$optionValue`; `Gallery::choices('motion')` gibt
  Schlüssel → Wert, das Template legt sie als `data-gallery-motions` an die
  Galerie.
- Video-Ausschnitt: `start_time` (s) + `play_time` spielt einen Teil des Films;
  ohne `play_time` bis zum Ende. `play_time` 0 heißt ebenfalls „bis zum Ende“ –
  so überstimmt ein Video eine Spielzeit, die das Poster setzt. Ein einzelnes Video wiederholt den Ausschnitt
  (das native `loop` würde bei 0 beginnen), die serverseitige erste Folie
  startet per `#t=<start_time>`. Ein Start hinter dem Filmende spielt ab 0.
- `templates/components/gallery.tpl.php` + `public/js/gallery.js` +
  `public/css/gallery.css`. Skript-Vorgaben für Leeres: 6 s, crossfade, 1 s,
  keine Bewegung; Video ohne duration läuft ganz. Die Bewegung des Presets
  läuft über duration + Blende (Ken Burns), die Position wird so begrenzt,
  dass nie ein Rand sichtbar wird.
- `align`: Das Template schreibt `data-align` an die Folie, `gallery.css`
  setzt daraus `object-position` (wirkt auch in der CMS-Vorschau ohne JS).
  Ein Zoom-Preset ohne Weg (`1 1.2`) zoomt auf die ausgerichtete Kante zu,
  statt sie abzuschneiden; Presets mit Weg gehen ihren Weg. Steht nur das
  Poster als Hintergrund (Header, Teaser), setzt sein `align` die
  `background-position`.
- Projektseite (`800_project`): Header zeigt die Galerie ohne Poster; gibt es
  nur das Poster, steht es wie bisher als Hintergrund. Die erste Folie wird
  serverseitig gerendert (auch die CMS-Vorschau, die kein Site-JS lädt, zeigt sie).
- Lesbarkeit der Headline über der Galerie: Page Setting
  `project_header_background_opacity` (Zahl 0–100, leer/0 = kein Element).
  Ab 1 legt `800_project` eine Fläche `.headlinePlate` hinter den Text,
  über die ganze Breite und Höhe der Headline (samt Padding), weiß, bei `invert_project_header` schwarz (der Invert-Filter der Headline
  dreht sie mit). CSS in `templates.css` (`div.headline`).
- Projektliste (`810_project_onepager/filterResults`): Poster als Teaser,
  bei Hover lädt und spielt die Galerie (`data-gallery-lazy`, `funcs.js`).

## Fallen

**Löschen schlug fehl, sobald ein Medium Settings oder Tags hatte**
(`1451 … fk_cms_junctions_junction_node_id`). `Tables\Medias\Removal` löschte
nur Crops und Node. Seit 2026-12-01 löscht es die Junctions und
`tags_in_nodes` der Nodes mit. Kommt eine neue Tabelle dazu, die auf einen
Media-Node zeigt, gehört sie in `Removal` (löschen) und in
`Tables\Medias\Duplicate` (Burger-Menü der Kachel, kopiert sie mit).

CSS und JS kommen nur aus den Ordnern des **ausgewählten** Panel-Pfads
(`head.tpl.php`). Die Liste läuft unter der Adresse von Pages, ihr CSS liegt
deshalb in `010_pages/pages.medialist.css`, nicht in `media/`.

CSS-Dateien eines Panel-Ordners werden alphabetisch geladen:
`pages.medialist.css` kommt vor `pages.mml.css`. Bei gleicher Spezifität
gewinnt also mml – der Listen-Knopf im Gruppentitel fiel dadurch in eine
zweite Zeile. Überschreiben mit mehr Gewicht (`h4:has(> .mediaGroupList)`),
nicht mit gleichem Selektor.

## Prüfen

- `tests/media-settings.php` (DEV-DB, Rollback):
  `FLUXO_TEMPLATE_TEST_CONFIG=<DEV.*.json mit "db"> php tests/media-settings.php`
- `tests/template-editor.php` (Page Settings, unverändert grün).
- Settings-Dateien: `tests/setting-files*.php`, siehe `settings-files.md`.
