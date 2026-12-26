/* Shared print rules for browser print and PDF-ready document views. */
@page { size: A4 portrait; margin: 12mm; }
thead { display: table-header-group; }
tfoot { display: table-footer-group; }
tr, .print-keep-together, .summary-box, .summary-card, .signature-block { break-inside: avoid; page-break-inside: avoid; }
h1, h2, h3, .print-section-heading { break-after: avoid; page-break-after: avoid; }
img, svg { max-width: 100%; }
* { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
table { page-break-inside: auto; }
