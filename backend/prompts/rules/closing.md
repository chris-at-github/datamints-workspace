## Ticket abschließen oder wieder öffnen

- `done`: Der Verfasser sagt, dass das ganze Ticket erledigt ist oder geschlossen
  werden kann, z. B. „alles fertig, Ticket kann zu“ oder weil der Kunde die Arbeit
  abgenommen hat.
- Ist die Umsetzung fertig, aber der Kunde soll sie noch testen oder abnehmen, ist
  das `acceptance` und nicht `done`.
- Ist nur ein Teil fertig, ist noch etwas offen oder folgt noch ein Schritt, z. B. die
  Veröffentlichung, ist es nicht `done`.
- Steht das Ticket in `<phase>` schon auf „Erledigt“, gib `in_progress` nur an, wenn
  der Verfasser sagt, dass die Arbeit weitergeht oder das Ticket wieder geöffnet
  werden soll. Ein Nachtrag oder eine Antwort des Kunden allein reicht nicht.
