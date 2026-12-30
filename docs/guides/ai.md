# KI

Die KI bereitet Ticket-Entwürfe auf. Der Client steht in `backend/src/Service/Ai/`, die Anweisungen an die KI in `backend/prompts/ticket-draft.md`.

## API-Key einrichten

**Problem:** Ohne Key ist die Aufbereitung nicht verfügbar, alles andere funktioniert.

**Vorgehen:** Den Team-Key in `backend/.env.local` ergänzen, vorhandene Einträge stehen lassen:

```bash
AI_API_KEY="…"
```

**Hinweise:**

- `.env.local` ist nicht in Git. Den Key nie in `.env`, Code oder Dokumentation eintragen.
- Alle Benutzer teilen sich den Key. Ein Ausgabenlimit wird in der Konsole des Anbieters gesetzt.
- Jeder Lauf sendet die Texte des Entwurfs an den Anbieter und kostet Geld. Zum Ausprobieren Notizen ohne echte Kundendaten verwenden.
- Die Tests rufen die KI nicht auf.
- Ein Lauf dauert höchstens 90 Sekunden. Produktiv muss der Webserver deshalb 120 Sekunden auf PHP warten (nginx: `fastcgi_read_timeout 120s;`).

## Modell ändern

**Problem:** Die Ergebnisse sollen besser oder die Läufe günstiger werden.

**Vorgehen:** Die Standardwerte aus `backend/.env` in `backend/.env.local` überschreiben:

| Eintrag | Bedeutung |
| --- | --- |
| `AI_MODEL` | Name des Modells beim Anbieter |
| `AI_EFFORT` | Gründlichkeit: `low`, `medium`, `high`, `xhigh` oder `max`. Mehr kostet mehr und dauert länger |

**Hinweise:**

- Ein anderer Anbieter braucht eine eigene Klasse, die `AiClient` implementiert.

## Nutzung nachsehen

**Problem:** Wer hat die KI wie oft genutzt, und was hat es verbraucht?

**Vorgehen:**

```bash
tail backend/var/log/ai.dev.log
```

Jede Zeile ist ein Lauf mit Zeit, Benutzer-ID, Zweck, Modell, Tokens und Dauer in Sekunden.

**Hinweise:**

- Die Texte stehen nie im Log. Läufe ohne brauchbare Antwort fehlen dort, auch wenn der Anbieter sie berechnet.
- Produktiv heißt die Datei `ai.prod.log`. Sie wird nicht automatisch gekürzt.

## Fehler

**Problem:** Die Aufbereitung zeigt eine Fehlermeldung. Welche Ursache steckt dahinter?

| Meldung | Ursache |
| --- | --- |
| `The AI preparation is not set up.` | `AI_API_KEY` fehlt, oder `AI_MODEL` bzw. `AI_EFFORT` ist ungültig |
| `The AI provider does not accept the API key, or the credit is used up.` | Key falsch oder gesperrt, Guthaben oder Ausgabenlimit erreicht |
| `The AI does not respond. Try again in a moment.` | Anbieter überlastet, nicht erreichbar oder zu langsam |
| `The AI declined to work on this text.` | Die KI lehnt den Inhalt ab |
| `The AI gave no usable answer. Try again.` | Antwort abgeschnitten oder nicht im erwarteten Format |
| `The AI answered with an error.` | Unerwarteter Fehler, Einzelheiten stehen im Log von Symfony |
