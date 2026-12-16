{{-- Shared by the invoice and GRN printouts. The bottom page margin is reserved for .page-foot. --}}
<style>
    @page { margin: 14mm 14mm 42mm 14mm; size: 9.5in 11in portrait; }
    * { box-sizing: border-box; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 10pt; color: #000; line-height: 1.35; margin: 0; padding: 0; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .r { text-align: right; }
    .b { font-weight: bold; }

    /* Company block and logo */
    .company { line-height: 1.55; }
    .company-name { font-weight: bold; font-size: 10.5pt; }
    .logo { width: 140px; margin: -28px 0 -28px 0; }
    .doc-title { font-size: 22pt; font-weight: normal; margin: 22px 0 14px 0; }

    /* Party and document number columns */
    .parties { border-bottom: 1px solid #000; margin-bottom: 26px; }
    .parties > tbody > tr > td { padding: 0 8px 10px 0; line-height: 1.55; }
    .party-label { font-weight: bold; text-transform: uppercase; }
    .doc-meta td { padding: 0 0 2px 0; }
    .doc-meta td.k { font-weight: bold; text-align: right; padding-right: 6px; white-space: nowrap; text-transform: uppercase; }

    /* Item and history tables */
    .items { table-layout: fixed; }
    .items thead { display: table-header-group; }
    .items tr { page-break-inside: avoid; }
    .items th { background-color: #e3e3e3; font-weight: normal; font-size: 8.5pt; text-transform: uppercase; text-align: left; padding: 6px 5px; }
    .items td { padding: 5px 5px; word-wrap: break-word; }
    .items th.r, .items td.r { text-align: right; }

    .separator { border-top: 1px dashed #888; margin: 14px 0 8px 0; height: 0; }

    /* Totals */
    .totals-wrap { page-break-inside: avoid; }
    .totals td { padding: 2px 5px; }
    .totals td.lbl { text-transform: uppercase; }
    .totals td.amt { text-align: right; white-space: nowrap; }
    .totals tr.balance td { padding-top: 6px; vertical-align: middle; }
    .totals tr.balance td.amt { font-size: 17pt; font-weight: bold; }

    .section { margin-top: 24px; }
    .section-title { font-size: 10.5pt; text-transform: uppercase; margin: 0 0 5px 0; page-break-after: avoid; }

    /* Signatures and footer line, repeated on every page */
    .page-foot { position: fixed; left: 0; right: 0; bottom: -34mm; height: 30mm; }
    .signatures td { width: 33.33%; text-align: center; padding: 0 22px; }
    .signatures .line { border-bottom: 1.5px dotted #000; padding: 20px 0 2px 0; font-size: 9pt; }
    .signatures .caption { padding-top: 4px; font-size: 9.5pt; }
    .foot-note { margin-top: 18px; font-size: 9pt; }
</style>
