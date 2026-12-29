# CSS

Pfade beziehen sich auf `frontend/`.

## Aufbau der globalen Styles

**Problem:** Globale Angaben (Variablen, Normalisierung, HTML-Elemente) sollen
getrennt von Komponenten-Styles liegen und eine feste Rangfolge haben.

**Vorgehen:** Alle globalen Dateien liegen in `src/styles/`. `src/root.tsx`
importiert nur `application.css`.

| Datei | Inhalt | Layer |
| --- | --- | --- |
| `application.css` | Einstiegspunkt, importiert alle anderen Dateien | – |
| `layers.css` | Reihenfolge der Layer | – |
| `normalize.css` | Browser-Defaults angleichen bzw. entfernen | `normalize` |
| `fonts.css` | DM Sans aus `src/fonts/` (`@font-face`) | – |
| `variables.css` | Design-Tokens und Themes als Custom Properties | `base` |
| `base.css` | Styles für HTML-Elemente, `[data-theme]` und der CSS-Tooltip | `base` |
| `layout.css` | Seitenlayout (`.page`) in BEM-Schreibweise | `layout` |
| `utilities.css` | Hilfsklassen wie `.visually-hidden`, dazu `[hidden]` | `utilities` |
| `src/components/*/*.module.css` | Komponenten-Styles (CSS-Module) | `components` |

Jede Datei schließt ihre Regeln selbst in ihren Layer ein:

```css
@layer base {
  body { … }
}
```

**Hinweise:**

- `layers.css` muss der **erste** Import in `application.css` bleiben und `application.css` der
  erste eigene Import in `root.tsx`. Der Browser legt die Reihenfolge der Layer beim ersten
  Auftreten fest.
- CSS-Variablen funktionieren nicht in Media Queries
  (`@media (min-width: var(--x))` ist ungültig).

## Rangfolge der Layer

**Problem:** Welche Regel gewinnt, wenn globale Styles und Komponenten-Styles dasselbe Element
treffen?

**Vorgehen:** Die Reihenfolge in `layers.css` entscheidet. Spätere Layer gewinnen, unabhängig von
der Spezifität der Selektoren:

```
normalize  <  base  <  layout  <  components  <  utilities  <  Module/Routen (ohne Layer)
```

**Hinweise:**

- CSS-Module in `src/components/` schließen ihre Regeln in `@layer components { … }` ein.
  CSS-Module in `src/modules/` und `src/routes/` bekommen **keinen** Layer. CSS ohne Layer gewinnt
  immer.
- Folge: Ein Modul kann Komponenten-Styles per `className` überschreiben, ohne den Selektor zu
  verschärfen.
- Warum: Ohne Layer gewinnt bei gleicher Spezifität die später geladene Regel. Die Ladereihenfolge
  hängt davon ab, welche Seite zuerst geöffnet wird.

## Themes

**Problem:** Ein Bereich soll grau hinterlegt oder dunkel sein, und alle
Komponenten darin sollen ihre Farben passend dazu wählen.

**Vorgehen:** Das Attribut `data-theme` setzen. Alles darin übernimmt die
`--theme-*`-Variablen aus `variables.css`, `base.css` setzt Hintergrund und
Textfarbe:

```tsx
<div data-theme="muted">…</div>
```

**Hinweise:**

- Verfügbar: `default` (weiß, gilt ohne Attribut), `muted` (grau, Karten und
  Felder werden weiß), `dark`.
- Komponenten verwenden nur `--theme-*`-Farben, nie die Palette
  (`--color-*`) direkt. Bedeutung der Variablen: [Styleguide](../design/styleguide.md).
- Popups aus Portals hängen am Ende von `<body>`, also außerhalb jedes
  Bereichs mit `data-theme`. Sie setzen ihr Theme deshalb selbst (Menü und
  Popover `muted`, Dialog `default`, Toast `dark`).

## Farben mischen

**Problem:** Eine Fläche soll eine getönte Variante einer Farbe bekommen, z. B. der Hintergrund einer
Fehlermeldung.

**Vorgehen:** `color-mix` mit `oklab` statt `oklch` verwenden:

```css
background: color-mix(in oklab, var(--theme-error) 9%, var(--theme-surface));
```

**Hinweise:**

- `oklch` mischt auch den Farbton. Das Rot wandert dann zum Beige der grauen Fläche und die
  Fehlermeldung wird gelblich.
- Beim Mischen mit `transparent` macht es keinen Unterschied.

## Tooltip

**Problem:** Ein Icon-Button oder eine Zeitangabe braucht einen kurzen
erklärenden Text beim Überfahren oder Fokussieren.

**Vorgehen:** `data-tooltip` statt `title` setzen. Die Regeln stehen in
`base.css`:

```tsx
<button aria-label="Close" data-tooltip="Close" data-tooltip-position="left">…</button>
```

**Hinweise:**

- Position: Standard oben mittig, `data-tooltip-position="right|bottom|left"`,
  am Rand zusätzlich `data-tooltip-align="start|end"`.
- Der Tooltip ist nur sichtbar, nicht vorgelesen: Icon-Buttons brauchen
  weiterhin `aria-label`.
- Liegt im Layer `base`, **nicht** in `utilities`: `[data-tooltip] { position:
  relative; }` würde dort jede Komponente überstimmen, die das Element selbst
  positioniert (z. B. den Schließen-Button im Dialog mit `position: absolute`).
- Funktioniert nicht auf `input`/`textarea` (kein `::after`) und wird in
  Containern mit `overflow: hidden` abgeschnitten. Dort den Base-UI-Wrapper
  `Tooltip` aus `src/components/` verwenden.

## Wohin gehört ein neuer Style?

**Problem:** Neue CSS-Regel — global oder CSS-Modul?

**Vorgehen:**

- Gilt für ein HTML-Element überall (`h1`, `a`, `body`) → `base.css`
- Wert, der mehrfach verwendet wird (Farbe, Abstand, Schriftgröße) → `variables.css`
- Seitenlayout, das für alle Seiten gilt (`.page`) → `layout.css`
- Einzweck-Hilfsklasse ohne Bezug zu einer Komponente → `utilities.css`
- Alles, was zu einer Komponente oder einem Modul gehört → dessen CSS-Modul
  (bei Komponenten innerhalb von `@layer components`)

## Komponenten und Module anlegen

**Problem:** Einheitlicher Ort für React-Datei und zugehöriges CSS-Modul.

**Vorgehen:** Jede Komponente und jedes Modul bekommt einen eigenen Ordner:

```
src/components/Button/Button.tsx
src/components/Button/Button.module.css
src/modules/Gallery/Gallery.tsx
src/modules/Gallery/Gallery.module.css
```

```tsx
import styles from "./Button.module.css";

export function Button() {
  return <button className={styles.button}>…</button>;
}
```

**Hinweise:**

- **Komponenten** sind kleine Bausteine (Button, Icon, Badge), **Module** eigene
  Inhaltsbereiche aus Komponenten (Bildergalerie, Text-Bild).
- Native CSS-Verschachtelung ist erlaubt (`&:hover`, `&[data-open]`), ein
  Präprozessor ist nicht nötig.
- Neue Komponenten-CSS-Module beginnen mit `@layer components {`, Modul-CSS
  bleibt ohne Layer (siehe [Rangfolge der Layer](#rangfolge-der-layer)).

## Styles über Komponentengrenzen

**Problem:** Ein Element soll in einer anderen Komponente anders aussehen. Ein Selektor wie
`.list-row .ticket` greift in CSS-Modulen nicht, weil die Klassennamen je Datei eindeutig sind.

**Vorgehen:**

- Einmalige Anpassung: `className` aus dem Modul des Eltern-Elements übergeben.
- Gleiche Anpassung an mehreren Stellen: Variante als Prop, z. B. `size="small"`.
- Wert von außen: Custom Property, z. B. `--list-row-columns`.
- Icon in einer Komponente: Element-Selektor, z. B. `.tag svg`.

## Vorbereitung für Base UI

**Problem:** Base UI braucht zwei globale Regeln, damit Popups und Scroll-Lock
funktionieren.

**Vorgehen:** `.page` steht in `layout.css`, `body` in `base.css`:

- `.page { isolation: isolate; }` — `AppShell` umschließt alle Seiten mit der
  Klasse `page`. Der eigene Stacking-Context sorgt dafür, dass
  Popups aus Portals immer über dem Seiteninhalt liegen.
- Der Wrapper muss ein eigenes Element direkt in `<body>` sein: Portals werden
  ans Ende von `<body>` gehängt, also neben den Wrapper. `body` selbst würde die
  Portals mit isolieren, `<main>` würde Header und Footer nicht umschließen.
- `body { position: relative; }` — nötig für den Scroll-Lock in iOS Safari.

**Hinweise:**

- Base UI liefert keine Styles. Zustände werden als `data-*`-Attribute gesetzt
  und im CSS-Modul angesprochen, z. B. `.trigger[data-popup-open] { … }`.
- Aufbau eigener Komponenten um Base UI: siehe [base-ui.md](base-ui.md).

## Textfelder mit dem Inhalt wachsen lassen

**Problem:** Ein `<textarea>` soll so hoch werden, wie sein Inhalt es braucht,
ohne die Höhe per JavaScript (`scrollHeight`) zu messen.

**Vorgehen:** `field-sizing: content` im CSS-Modul setzen, die Starthöhe kommt
aus `rows`:

```css
.field--multiline {
  field-sizing: content;
  resize: none;
}
```

```tsx
<textarea rows={1} className={styles["field--multiline"]} />
```

**Hinweise:**

- Browser ohne Unterstützung zeigen das Feld mit fester Höhe (`rows`), es geht
  also nichts kaputt.
- Ohne `rows` greift die Mindesthöhe aus `normalize.css` (`min-height: 10em`).
- `resize: none`, weil ein manuell gezogenes Feld nicht mehr mitwächst.
