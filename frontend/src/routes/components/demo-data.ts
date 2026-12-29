// Sample data of the component page.

export const STAGES = [
  { value: "progress", label: "In Bearbeitung" },
  { value: "waiting", label: "Warten auf Kundeninfo" },
  { value: "review", label: "Zur Abnahme" },
];

export const RICH_TEXT = `
<h2>Ablauf</h2>
<p>Der Export bricht nach <strong>500 Zeilen</strong> ab, siehe <a href="https://example.com">Protokoll</a>.</p>
<ul class="o_checklist"><li class="o_checked">Fehler nachgestellt</li><li>Ursache behoben</li></ul>
<table><tbody><tr><th>Zeilen</th><th>Ergebnis</th></tr><tr><td>500</td><td>vollständig</td></tr></tbody></table>
<blockquote>Bitte bis Freitag.</blockquote>`;
