# Printable document standard

## Page setup

- Standard documents use A4 portrait (210 × 297 mm) with 12 mm margins.
- Wide financial schedules use A4 landscape (297 × 210 mm) with 10 mm margins.
- Legal agreements may keep wider margins when needed for signing and annotation.
- Browser print and PDF views should declare page size and margins explicitly.

## Document structure

1. Branded organization header: logo, organization name, contact details, and document title.
2. Document identification: reference number, issue date, period, and status where relevant.
3. Recipient or property details.
4. Main content, with repeatable table headings and rows kept together where possible.
5. Totals, balances, and any required payment or approval instructions.
6. Generated date and relevant notes or footer text.

## Layout rules

- Use the shared rules in `resources/views/layouts/partials/print-document-css.blade.php`.
- Use the existing `property.partials.document_letterhead` component for branded property documents where its header fits the document.
- Keep each document's content and orientation suited to its purpose; wide settlement schedules should remain landscape.
- Hide screen controls and navigation in print output.
- Avoid splitting table rows, summary panels, and signature blocks across pages. Repeat table headers on later pages.
- Keep document content readable in grayscale and do not rely on color alone for status or meaning.
