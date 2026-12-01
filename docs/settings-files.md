# Settings-Dateien (`config/settings/*.json`)

Stand: 30. November 2026. Plan und Entscheidungen (E1–E9):
`SYS/.cursor/plans/settings-files.plan.md`.

## Wozu

Page Settings und Media Settings werden im Admin angelegt und stehen in der
DB (`cms_settings`, `cms_nodes`, Vorgaben in `cms_junctions` an Node 1). Der
Code fragt sie nur per Name ab. Fehlt eine Deklaration, bekommt er still
`null`. So gingen die Gallery-Settings von systopic.net verloren: Sie standen
nur in der DEV-DB eines Rechners.

Deshalb steht jede Deklaration zusätzlich in einer Datei im Projekt, die mit
Sync und Deploy reist:

| Baum | Knotenart | Datei |
|---|---|---|
| Page Settings | `setting` (`SettingTree::PAGE`) | `config/settings/page.json` |
| Media Settings | `mediaSetting` (`SettingTree::MEDIA`) | `config/settings/media.json` |

Die GUI bleibt das Werkzeug. Die Datei wird mitgeschrieben, ähnlich „ACF Local
JSON“. Werte von Seiten und Medien sind Inhalt und stehen **nicht** in der
Datei.

## Wer macht was

| | DEV | STAGING / LIVE |
|---|---|---|
| Settings im Admin ändern | ja, die Datei folgt sofort | ja, nur die DB |
| Datei schreiben | ja | **nie** |
| Neues aus der Datei anlegen | ja | ja |
| Änderungen aus der Datei übernehmen | ja | ja |
| Fehlt die Datei | wird aus der DB geschrieben (Bootstrap) | nichts |
| Aus der DB löschen | **nie automatisch** | **nie automatisch** |

Der Rückweg LIVE → DEV läuft über das **Backup** (DB-Dump), nicht über Sync.
Was auf LIVE entstanden oder geändert ist, schreibt DEV nach dem Einspielen
ohne Rückfrage in die Datei. Was passiert ist, steht als Hinweis im Admin.

## Arbeitsweise

- **Neues Setting oder neue Option:** auf DEV im Admin anlegen. Die Datei ist
  danach schon geschrieben und geht mit dem nächsten Deploy raus. Auf LIVE
  entsteht es beim ersten Request nach dem Deploy.
- **Auf LIVE etwas ergänzen** (z. B. ein Motion-Preset): geht, die Option
  bleibt dort. Sie kommt mit dem nächsten Backup auf DEV in die Datei.
- **Datei von Hand bearbeiten:** geht. Der nächste Request, der den Baum lädt,
  gleicht ab. Ein Fehler in der Datei ändert nichts an der DB, er steht im
  Hinweis und im Log.
- **Löschen:** im Admin, auf jeder Stage. Fehlt etwas in der Datei, wird es nur
  gemeldet („removed from the file, still in the database“), nie gelöscht. Auf
  DEV verschwindet ein im Admin gelöschtes Setting auch aus der Datei.
- **Schlüssel umbenennen** (`name`): Der Schlüssel ist die Identität. Für die
  anderen Stages ist ein Umbenennen „altes weg, neues da“. Darum dort ebenfalls
  im Admin umbenennen, am besten vor dem Deploy. Sonst legt der Abgleich das
  neue leer an, und das alte mit allen gespeicherten Werten bleibt mit Hinweis
  stehen. Dann das neue löschen und das alte umbenennen.
- **Feldart ändern:** Zwischen text, number, decimal und switch übernimmt der
  Abgleich das. Alles andere (Feld → Auswahl, Gruppe, Rohform) lehnt er ab,
  die DB bleibt unverändert, der Hinweis sagt es. Das gehört in den Admin der
  jeweiligen Stage.

## Dateiformat

```json
{
  "format": 1,
  "tree": "mediaSetting",
  "settings": [
    { "name": "duration", "kind": "decimal", "label": "Duration",
      "description": "Seconds the picture stays on screen.", "visibleIn": ["main"], "forKinds": ["image"] },
    { "name": "motion", "kind": "choice", "label": "Motion", "visibleIn": ["main"],
      "options": [ { "name": "still", "label": "Still", "value": "1" } ] },
    { "name": "layout", "kind": "group", "label": "Layout",
      "fields": [ { "name": "columns", "kind": "number", "label": "Columns", "default": 3 } ] }
  ]
}
```

| Schlüssel | Bedeutung |
|---|---|
| `name` | Template-Schlüssel, Identität des Eintrags. Kann bei Altdaten `null` sein |
| `kind` | `text`, `number`, `decimal`, `switch`, `choice`, `group` (wie `TemplateEditor::KINDS`) |
| `label`, `description` | Text im Admin |
| `visibleIn` | Templates (Page) bzw. Media-Gruppen (Media). Fehlt = überall |
| `forKinds` | nur Media: `image`, `video`. Fehlt = alle |
| `default` | Vorgabe (nicht bei choice/group), Typ nach Feldart |
| `options` | Optionen einer `choice`: `name`, `label`, `description`, `value` (Wert der Option, z. B. Motion-Preset) |
| `fields` | Felder einer `group` (keine Gruppe in der Gruppe) |

- Die versteckte Wert-Option eines Felds (`value` bzw. `true`) steht nicht in
  der Datei. Sie entsteht beim Anlegen mit.
- Leere Angaben fehlen. Die Reihenfolge im Array ist die Reihenfolge im Admin.
- Unbekannte Schlüssel, falsche Arten, eine Vorgabe vom falschen Typ, `;` in
  Listen: Die Datei wird abgelehnt, mit Angabe des Eintrags.
- **Rohform:** Altdaten, die die GUI so nicht mehr erzeugt (Typ `div`,
  Datatype `bool`, Checkbox mit eigenem Wert …), schreibt der Export als `type`
  + `datatype` + alle `children`. Nichts geht verloren, und solche Einträge
  lesen sich zurück in denselben Text. Von Hand muss man sie nicht schreiben.
- Geschrieben wird immer die ganze Datei: LF, zwei Leerzeichen, kurze Objekte
  (≤ 100 Zeichen) auf einer Zeile. Ein Diff zeigt so nur, was sich geändert hat.

## Wann abgeglichen wird

Nicht dauernd. Beim **ersten `SettingTree::load()` eines Baums je Request**
(`Reconciler::check()`):

1. Datei fehlt: auf DEV, wenn der Baum nicht leer ist, die Datei einmal aus der
   DB schreiben (Bootstrap). Sonst nichts.
2. Die Zeile in `cms_setting_files` stammt von einer **anderen Installation**:
   abgleichen. Das ist der Fall nach einem Restore (LIVE-Dump auf DEV) oder
   wenn ein DEV-Dump auf LIVE eingespielt wird.
3. mtime und Größe wie gespeichert: fertig. Das ist der Normalfall, ein `stat`.
4. Hash wie gespeichert: nur mtime/Größe nachtragen (Sync hat die Datei berührt).
5. Sonst abgleichen, unter `GET_LOCK` je DB und Baum. Wer die Sperre nicht
   bekommt, liest den Baum ohne Abgleich.

Innerhalb einer Transaktion wird nie geprüft; das nächste `load()` außerhalb
holt es nach.

Nach einer **Admin-Änderung auf DEV** (Trait `AdminWrites` in den Panels Liste,
Edit, Delete) wird am Ende des Requests abgeglichen, ohne auf den Fingerabdruck
zu schauen: Die Datei folgt der DB. Das läuft als Shutdown-Funktion, weil
Aktionen mit `http::redirect` enden können.

## Der Abgleich

Drei Seiten: **Basis** (die Datei beim letzten Abgleich, in der DB
gespeichert), **Datei**, **DB**. Schlüssel ist der Namenspfad
(`motion/zoom_right`); Unbenannte heißen `#1`, `#2`, Wiederholungen `name~2`.

| Basis | Datei | DB | Bedeutung | DB | Datei (nur DEV) |
|---|---|---|---|---|---|
| – | ja | – | neu in der Datei | anlegen | – |
| – | – | ja | neu auf einer Stage | behalten | aufnehmen |
| ja | – | ja | aus der Datei entfernt | **behalten**, melden | – |
| ja | ja | – | auf einer Stage gelöscht | nicht neu anlegen | entfernen |
| ja | geändert | gleich | in der Datei geändert | übernehmen | – |
| ja | gleich | geändert | auf einer Stage geändert | – | übernehmen |
| ja | geändert | anders geändert | Konflikt | **Datei gilt**, DB-Wert im Hinweis | – |

Je Eigenschaft (`label`, `description`, `visibleIn`, `forKinds`, `default`,
Options-`value`, Art) und für die Reihenfolge der Geschwister gilt dasselbe.
Ohne Basis (erste Begegnung) gilt alles nur in der DB als „neu auf einer
Stage“.

Alle Änderungen an der DB laufen in **einer Transaktion**, alles oder nichts.
Danach wird die Basis gespeichert:

- **DEV:** die geschriebene Datei plus das, was die DB gegen die Datei behält.
- **andere Stages:** die gelesene Datei plus das Behaltene, aber **ohne** die
  eigenen Ergänzungen. So sieht DEV sie nach dem Backup als „neu auf einer
  Stage“ und nimmt sie auf.

Warum das nötig ist, zeigt `tests/setting-files-merge.php` über mehrere Runden
(DEV → Deploy → LIVE → Backup → DEV).

## Hinweis im Admin

Über der Liste in admin/settings/page|media steht, was der letzte Abgleich
getan hat: je Art eine Zeile, mit den Namen (z. B. „Created from the file:
duration, start_time, …“). Der Wortlaut hängt davon ab, ob diese Installation
die Datei schreibt. Ein Fehler wird hervorgehoben.

Der Hinweis bleibt bis zum nächsten Abgleich oder bis ✕ (`dismissFileNote`).
Admin-Änderungen sind keine Nachricht und erzeugen nie einen. Jeder Abgleich
mit Ergebnis, jeder Bootstrap und jeder Fehler steht zusätzlich im PHP-Log:
`[settings-files] <tree>: …`.

## Unbekannte Namen (nur DEV)

Fragt Code nach einem Namen, der im Baum nicht deklariert ist, schreibt DEV
einmal je Request und Name eine Logzeile mit der fragenden Stelle, z. B.
`templates/components/gallery.tpl.php:26`. Der Hinweis im Admin listet den
Namen, bis er deklariert oder weggeklickt ist.

Erfasst: alle Namenszugriffe von `SettingValues` (`value`, `stored`,
`chosen`, `chosenAll`, `key`, `isChecked`, also die Page-Templates) und
`Gallery::choices()`.

**Nicht** erfasst: Schlüssel aus dem Array von `Gallery::settings()`. Darin
stehen nur die Felder der Gruppe und der Medienart, ein fehlender Schlüssel
kann dort gewollt sein.

## Code

| Klasse | Aufgabe |
|---|---|
| `Settings\Files\Document` | Format: lesen, prüfen, normalisieren, aus der DB exportieren (`fromTree`), schreiben |
| `Settings\Files\Json` | der Writer (feste Einrückung, kurze Teile auf einer Zeile) |
| `Settings\Files\Merge` | der Drei-Wege-Abgleich als reine Funktion: Aktionen, neue Datei, Meldungen, Basis danach |
| `Settings\Files\Apply` | die Aktionen auf die DB (über `Settings\Operator`, `TemplateEditor::valueChild()`), nie löschen |
| `Settings\Files\Reconciler` | Prüfen, Abgleichen, Bootstrap, Sperre, Fingerabdruck, Log |
| `Settings\Files\AdminWrites` | Trait für die Settings-Panels: Datei nach Admin-Änderung (DEV) |
| `Settings\Files\Note` | der Hinweis im Admin |
| `Settings\Files\UnknownNames` | unbekannte Namen (DEV) |
| `Tables\SettingFiles\Model`, `Queries\SettingFiles\SettingFiles` | die Tabelle `cms_setting_files` |

Der Einstieg ist `SettingTree::tree()`. Vor dem ersten Bau eines Baums im
Request ruft er `Reconciler::check()` auf.

## Tabelle `cms_setting_files`

Eine Zeile je Baum, vom Provisioner angelegt (keine Migration):

| Spalte | Inhalt |
|---|---|
| `setting_file_tree` | `setting` / `mediaSetting` (eindeutig) |
| `setting_file_instance` | Installation, die zuletzt abgeglichen hat (`DEV.ojhome`, `LIVE`) |
| `setting_file_hash`, `_mtime`, `_size` | Fingerabdruck der Datei |
| `setting_file_base` | die Basis (normalisierte Datei, JSON) |
| `setting_file_report` | letzte Meldung (JSON: `at`, `instance`, `trigger`, `fileWritten`, `notes`, ggf. `error`, `dismissed`) |
| `setting_file_unknown` | unbekannte Namen `{name: {where, at}}` |
| `setting_file_reconciled_at` | Zeitpunkt |

Die Tabelle reist mit dem Backup. Darum weiß DEV nach einem Restore, was auf
LIVE entstanden ist. Die Abfrage nennt die Spalten einzeln, nicht `*`: Eine
neu deklarierte Spalte führt so zu Fehler 1054, und der Provisioner trägt sie
nach.

## Fallen

- **Gleichzeitig auf zwei DEV-Rechnern** Settings ändern: Jeder schreibt seine
  Datei, Sync sieht einen Konflikt. Die Dateien sind kurz und lesbar; zusammenführen
  und speichern, der nächste Request gleicht beide DBs ab.
- **Ein Request ohne Settings** (Datei, Bild) gleicht nichts ab. Erst der
  nächste, der einen Baum lädt.
- **Prüfung in Transaktionen:** `check()` überspringt sie. Tests mit Rollback lösen darum nie einen echten Abgleich aus.
  `tests/setting-files.php` ruft `Reconciler::run()` direkt auf.
- Zeiten im Hinweis kommen aus `LocalTime`. Im CLI fehlt das Zeitzonen-Cookie,
  dort steht UTC.
- **Hinweis-Kachel zerschossen** (Titel rutscht über die Liste, Datum fehlt):
  `70_components.css` gibt jedem `h2` im Widget-Kopf `flex: 1 1 9rem`. In der
  Spalte `.settingFileNoteTitle` wird daraus eine Höhe von 9rem, und der Kopf
  hat eine feste Basis. Seit 2026-12-01 setzt `010_page/page.css` beides auf
  `flex: 0 0 auto`. Wer im Widget-Kopf Titel untereinander stapelt, braucht
  dasselbe.

## Prüfen

- `php tests/setting-files-document.php`: Format, ohne DB
- `php tests/setting-files-merge.php`: Abgleich, ohne DB, mehrere Runden
- `php tests/setting-files-note.php`: Hinweistexte, ohne DB
- `FLUXO_TEMPLATE_TEST_CONFIG=<DEV.*.json mit "db"> php tests/setting-files.php`:
  DEV-DB mit Rollback, Projektordner im Temp. Nur der Teil zu unbekannten Namen
  schreibt kurz außerhalb der Transaktion und stellt die Zeile danach wieder her.
