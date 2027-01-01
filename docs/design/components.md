# Komponenten und Muster

Referenz für neue Seiten, übernommen aus dem `datamints-coworker` und auf React Router angepasst.
Farben, Schrift und Abstände beschreibt [styleguide.md](styleguide.md).

- **Markup, ARIA und Styles** stehen im Code unter `frontend/src/components/<Name>/`.
- **Alle Varianten** zeigt die Komponentenseite `/components` (nur in der Entwicklung).
- Neue Komponenten kommen auf die Komponentenseite und in die Tabelle unten.

## 1. Gestaltungsprinzipien

**Flächen statt Linien**
- Keine Schatten. Container, Karten und Buttons haben keinen Rahmen.
- Gruppen über Themes trennen: grauer Bereich (`data-theme="muted"`) mit weißen Karten.
- Rahmen nur als Markierung: Auswahl (2px `--theme-primary`), aktuelles Element (2px
  `--theme-border`), Fehler (`--theme-error`), Fokus (Outline).

**Wenig Text, klare Hierarchie**
- Keine Erklärsätze unter Überschriften, keine Hinweistexte neben Buttons, keine
  Sichtbarkeits-Hinweise („Visible to the customer“). Wenn nötig: Tooltip oder `Field.Hint`.
- Nebeninformationen (Nummer, Projekt, Zeit) klein und grau in einer Zeile.
- Zähler immer als `Indicator`, nie im Button. Die Anzahl steht als `ActionBarNote` daneben
  („3 selected“).
- Nebensächliche Bereiche als `Collapsible`, standardmäßig zugeklappt.

**Orange (`--theme-primary`)** nur für die Hauptaktion eines Bereichs, `Indicator isPrimary`
(etwas wartet auf den Nutzer), Hover und Fokus von Text-Links, die Auswahl und den Fokus von Feldern.

**Buttons**
- Höhe 38px, klein 31px. In Listenzeilen nur kleine Buttons.
- Reihenfolge in Aktionsleisten: Hauptaktion links, dann sekundäre Aktion, destruktive Aktion
  (Ghost) ganz rechts nach `ActionBarSpacer`.
- Umkehrbare Aktionen ohne Rückfrage, dafür Toast mit „Undo“. „Revoke“ und „Delete“ in Listen mit
  Inline-Bestätigung (`variant="danger"`, 3 s).

**Dialoge**
- Schließen oben rechts (`Dialog.Close` ohne Inhalt), kein „Cancel“. Hauptaktion im Footer rechts.
- Breite: normal für zwei Spalten oder Vergleiche, `size="medium"` für wenige Felder, `AlertDialog` für Rückfragen.
- Kopf und Footer bleiben stehen, nur der Inhalt scrollt. Auf dem Desktop am Kopf verschiebbar.
- Höchstens zwei Dialoge übereinander, der obere mit eigenem Hintergrund. Esc schließt nur den oberen.
- Gibt es Ungespeichertes, fragt das Schließen vorher nach (`DiscardDialog`). Während eine Anfrage läuft, bleibt der
  Dialog offen.

## 2. App-Rahmen

`src/modules/AppShell/`: Seitenleiste im Theme `muted`, Hauptbereich `default`. Navigation in
Gruppen mit Label. Unter 60rem wird die Seitenleiste zur schmalen Icon-Leiste: Labels versteckt,
Name als Tooltip, Zähler als Badge am Icon. Unten steht der angemeldete Benutzer mit seinem Menü.
Der Login steht ohne App-Rahmen.

## 3. Seitenmuster

| Muster | Aufbau |
| --- | --- |
| Liste | `PageHeader` → optional `Notice` → `Tabs.Toolbar` mit `Tabs.List` → je Abschnitt `ListSection` > `ListSectionPanel` > `CardList` > `CardListItem` > `ListRow` |
| Detail | `DetailHeader` mit `BackLink` → `MetaList` → `Section` > `Panel` mit Feldern und `ActionBar` |
| Dialog | `Dialog.Popup` > `Dialog.Header` (`Title`, `Close`) → `Dialog.Body` (`Main`, `Aside`, `Wide`) → `Dialog.Footer` |
| Text nach Odoo | `Dialog` mit `size="medium"` und dem Modul `TicketInput`: Textfeld, „Improve with AI“, optionale Instruction. Ein Klick schreibt, ein Widerspruch hält an |
| Nachricht an den Kunden | Modul `CustomerMessage`: Entwurf auf der Ticketseite, gesendet wird nur aus `SendMessageDialog`, der Empfänger, Text, Anhänge und Phase zeigt |
| Kurze Rückfrage | `AlertDialog`, nur Kopf und Footer |

- Unterelemente teilen sich die Karte mit dem Eltern-Eintrag: zweite `ListRow isChild` im selben
  `CardListItem`.
- Fehler einer Aktion stehen in `ListRow full` oder direkt unter der Aktion.
- `ListSection isTight` direkt nach einem anderen Abschnitt, wenn nur ein `Collapsible` folgt.
- Alles, was über die API kommt, braucht einen Lade-, Leer- und Fehlerzustand: `Loading`,
  `EmptyState`, `Alert`.

## 4. Komponenten

| Komponente | Verwendung |
| --- | --- |
| `Button` | Varianten `default`, `primary`, `ghost`, `danger` (nur Bestätigung). `Button.Icon` braucht `aria-label` und `data-tooltip`. Links als `Button.Link` oder `Button.IconLink`, Split-Button als `Button.Split` |
| `Icon` | Lucide-Icon, dekorativ. Größe und Strichstärke kommen aus dem CSS |
| `Indicator` | Zähler in Navigation, Tabs und Überschriften |
| `Tag`, `Status` | Kurze Zusatzinfo; Status mit Punkt nur auf Detailseiten. Der Tag „Claude“ kennzeichnet, was Claude geschrieben hat |
| `Live`, `Time` | Punkt für „gerade aktiv“; Zeitangabe mit vollem Datum im Tooltip |
| `Alert` | Fehlgeschlagene Aktion (`error`) oder Warnung, die nichts blockiert |
| `Notice` | Hinweisleiste über einer Liste, mit Aktion |
| `Toast` | Bestätigung nach einer Aktion über `useToast()`, 4 s, mit Aktion 7 s |
| `Loading`, `EmptyState` | Ladezustand und Leerzustand mit einem Satz |
| `PageHeader`, `DetailHeader`, `BackLink` | Kopf einer Seite; die `<h1>` steht immer hier |
| `Section`, `Panel`, `Card` | Seitenbereich, graue Fläche, Karte mit großem Icon |
| `ActionBar`, `InlineBar` | Aktionen eines Panels, haftet beim Scrollen unten; `isStatic`, wenn darüber Meldungen erscheinen; Sammelaktion in einem `Collapsible` |
| `MetaList` | Wenige Fakten eines Datensatzes in einer Zeile |
| `ListSection`, `CardList`, `ListRow` | Listen aus weißen Karten auf grauer Fläche |
| `DataTable` | Nur lesend, Zebra-Zeilen. Jede Zelle braucht `label` für die mobile Ansicht |
| `Collapsible` | Natives `<details>` für nebensächliche Bereiche |
| `Field` | Verbindet Label, Hinweis, Fehler und Feld. Gruppen mit `Field.Set`, mehrere kurze Felder mit `Field.Row` |
| `Composer` | Formular in einem `Panel`: `ComposerHeader` mit Überschrift, `ComposerColumns` für zwei Spalten, `ComposerGroup` beginnt einen Abschnitt mit Linie |
| `FileUpload`, `FileList` | Button und Ablagefläche für mehrere Dateien, der Aufrufer lädt sie hoch; Dateien mit Größe, Zustand als `Tag` und kleinen Aktionen |
| `Checkbox`, `Choice`, `Segmented` | Native Eingaben: an/aus, Auswahlkarten, genau eine von wenigen Optionen |
| `Dialog`, `AlertDialog` | Formular oder Details; kurze Rückfrage |
| `Menu`, `Popover` | Liste von Aktionen; kleines Formular am Auslöser |
| `Tabs` | Filter innerhalb einer Seite |
| `Navigation` | Einträge der Seitenleiste, der aktive kommt aus der URL. `NavigationButton` öffnet etwas, z. B. ein Menü. Mit `variant="picker"` schaltet er die Liste in einem `Picker` um |
| `Ticket`, `TicketBadge` | Ticket mit Kürzel, Titel, Nummer und Gruppe: `large` auf der Detailseite, `default` in Listen, `small` mit `isInline` in Optionen |
| `Picker`, `OptionList` | Auswahl in einem Dialog: links die Bereiche, rechts die Optionen. Den fertigen Ticketfinder gibt es als Modul `TicketFinder`, die Auswahl von Team oder Projekt als `GroupFinder` |
| `RichText` | Formatierter Text aus Odoo, nur mit HTML, das die API bereinigt hat |
| `EmailPreview`, `RecipientList` | Text einer E-Mail, wie ihn der Empfänger bekommt, und wer sie bekommt. Beide in einem grauen Bereich. Die Vorschau ist so hoch wie ein Textfeld daneben, im Dialog mit `isCompact` |
| `Diff` | Vergleicht zwei reine Texte, z. B. Markdown. In einem Text zum Prüfen einer eigenen Änderung, mit `headings` nebeneinander für zwei gültige Versionen, Unterschiede sind dort nur hinterlegt |
| `Tooltip` | Nur in Containern mit `overflow`. Sonst `data-tooltip`, siehe [CSS](../guides/css.md#tooltip) |

Für Claude gibt es fertige Module: `ReleaseRequests` (offene Anfragen, `Choice` bei zwei Tickets mit derselben Nummer),
`ClaudeActivity` (Protokoll auf der Ticket- und der Entwurfsseite, mit geänderten Feldern oder der Nummer der
Unteraufgabe), `ClaudeToken` (Einstellungen) und `NotificationNotice`. Die Freigabe ist überall eine `CheckboxField`
mit dem Text „Release for Claude“. Den Zähler neben „Tickets“ füllt `useNotifications()`.

`StageChoice` (Modul `TicketStage`) wählt die Phase, die sich mit einer Nachricht oder Notiz ändert. Bis vier Optionen
als `Segmented`, sonst als `Choice`. Schließt die gewählte Phase das Ticket und sind Unteraufgaben offen, steht darunter
ein Hinweis mit ihrer Anzahl. `StageProblemNotice` zeigt, wenn nur die Phase nicht geklappt hat.

`AiPanel` nimmt die letzte Änderung der KI oder von Claude zurück, `undoable` bestimmt den Text des Buttons.
Wurde ein Entwurf inzwischen anderswo geändert, speichert die Seite nicht: `Alert` im Seitenkopf mit „Keep my text“
(nur bei eigenen Änderungen) und „Load new version“.

Der Entwurf einer Nachricht hat dafür „Undo assistant change“ neben „Discard“ und fragt nach, wenn eigene Änderungen
verloren gehen. Legt der Assistent einen Entwurf an, erscheint er auf der offenen Ticketseite ohne Neuladen.

**Noch nicht übernommen**, folgt mit dem jeweiligen Feature aus `../datamints-coworker/src/components/`.
Bei der Planung eines Features prüfen, welche davon dazugehören:

| Komponente | Feature |
| --- | --- |
| `TicketSelect` | Timesheet |

## 5. Texte und Formate

- Englisch, Satzanfang groß, kurz. Buttons als Verb („Grant“, „Send …“ mit Auslassungspunkten, wenn
  ein Dialog folgt).
- Zeiten in Listen relativ („4 min ago“), absolut im Tooltip. Absolute Angaben: „Today, 18:20“,
  „Yesterday, 12:26“, sonst „03.12.2026, 18:20“.
- Datum als Seitentitel: „Tue 01.12.2026“. Dauer: „01:30“, Summe „09:30 h“. Größen: „412 KB“.

## 6. Checkliste für eine neue Seite

1. Route in `src/routes.ts` eintragen, Navigationspunkt im App-Rahmen ergänzen.
2. Seitenmuster aus Abschnitt 3 wählen und vorhandene Komponenten verwenden.
3. Lade-, Leer- und Fehlerzustand umsetzen.
4. Bei 375 px und 1200 px prüfen, ohne seitliches Scrollen.
5. Mit der Tastatur bedienen: Fokus sichtbar, Esc schließt, Fokus kehrt zum Auslöser zurück.
