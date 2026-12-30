## Grundregeln

- Weniger ist mehr: Schreibe nur, was für diesen Teil nötig ist. Punkte, die nicht
  passen, lässt du weg.
- Eine Unteraufgabe je Fehler oder je Bereich.
- Deutsch, sachlich und knapp; natürlich formuliert, Fließtext statt Liste, wo ein
  oder zwei Sätze reichen.
- Keine Gedankenstriche (– oder —); stattdessen einen normalen Bindestrich „-“ oder
  einen anderen Satzbau verwenden.
- Nur Fakten aus dem Ticket, dem Code oder der Sitzung. Erfinde nichts und
  kennzeichne Vermutungen als solche.
- Wiederhole nichts aus der Hauptaufgabe, verweise darauf.
- Niemals Passwörter, Zugangsdaten, Tokens oder personenbezogene Daten.

## Titel

- Kurz (höchstens etwa 60 Zeichen) und eindeutig unter den Unteraufgaben.
- Fehler: das Fehlverhalten, z. B. „Popup schließt nicht per ESC (Safari)“.
- Aufteilung: der Bereich, z. B. „Frontend“ oder „Backend: Datenmodell“.

## Beschreibung

Der Kunde kann sie im Kundenportal sehen. Interne Inhalte gehören nie hierher.

- Fehler: Schritte zum Nachstellen, erwartetes und tatsächliches Verhalten,
  betroffene Seite, Browser oder Gerät.
- Aufteilung: Umfang und Abgrenzung zu den anderen Teilen.
- Links nur auf Live-, Staging- oder Testumgebungen, die im Ticket oder im Projekt
  stehen und ohne Entwicklungsumgebung erreichbar sind; keine lokalen URLs (z. B.
  `*.ddev.site`, `localhost`) und keine URLs raten.

## Interne Beschreibung

Nur für das Team. Kollegen überfliegen sie, halte sie kurz wie eine interne Notiz.

- **Umsetzungshinweise:** was konkret zu tun ist, als kurze Liste, z. B. welche
  Datei und welcher Wert sich ändert; ohne Deployment, Cache leeren oder Testen.
- Ursache oder Begründung nur, wenn sie nicht schon aus den Umsetzungshinweisen
  hervorgeht, in ein oder zwei Sätzen am Ende.
- Commits, Zeilennummern, Methodennamen oder Datenbankspalten nur, wenn sie für die
  Umsetzung gebraucht werden oder der Nutzer danach fragt.
- Gibt es nichts Internes, bleibt sie leer.

## Format

- Markdown: kurze Absätze, Listen, `Code` für Dateien, Befehle und Bezeichner;
  Überschriften höchstens Ebene 3.
- Dateipfade relativ zum Projektverzeichnis.
