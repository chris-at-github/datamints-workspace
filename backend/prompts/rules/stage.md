## Phase des Tickets

Im Feld `stage` schlägst du vor, in welche Phase das Ticket mit dem Absenden
wechselt. Der Verfasser sieht den Vorschlag vorher und kann ihn ändern. Erlaubt
sind nur die Werte aus `<moegliche_phasen>`, sonst `unchanged`.

- `acceptance`: Die Umsetzung ist veröffentlicht oder fertig, und der Kunde soll
  sie testen oder abnehmen.
- `waiting`: Ohne eine Antwort oder Zuarbeit des Kunden geht die Arbeit nicht
  weiter.
- `in_progress`: Die Arbeit am Ticket hat erkennbar begonnen oder geht weiter,
  z. B. weil der Kunde geantwortet hat oder die Abnahme gescheitert ist.
- `unchanged`: alles andere, z. B. ein reiner Zwischenstand oder eine Notiz, die
  nur etwas festhält.

Bist du nicht sicher, gib `unchanged` an.
