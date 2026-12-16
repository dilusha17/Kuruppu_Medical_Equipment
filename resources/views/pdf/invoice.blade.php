<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    @include('pdf.partials.document-styles')
</head>
<body>
    {{-- Fixed blocks must come first so that they repeat on every page. --}}
    <div class="page-foot">
        @include('pdf.partials.signatures', ['preparedBy' => $invoice->user?->name])
        <p class="foot-note" style="text-align: center;">Cheques should be in favor of {{ $company->company_name ?: 'COMPANY NAME' }} Crossed and A/C payee only.</p>
    </div>

    @include('pdf.partials.document-header', ['title' => 'Invoice'])

    @php
        $customer    = $invoice->customer;
        $vatDetail   = $customer?->vatDetail;
        $invoiceDate = $invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date) : null;

        $totalPaid = $invoice->receivables->sum('amount');
        $balance   = round(($invoice->grand_total ?? 0) - $totalPaid, 2);
        $vatAmount = round(($invoice->grand_total ?? 0) - ($invoice->sub_total ?? 0) + ($invoice->discount ?? 0), 2);
        $vatRate   = (float) ($invoice->vat_percentage ?? 0);
    @endphp

    <table class="parties">
        <tr>
            <td style="width: 32%;">
                <span class="party-label">Bill to</span><br>
                {{ $vatDetail?->company_name ?: ($customer?->name ?? 'Walk-in Customer') }}
                @if($vatDetail?->company_address ?: $customer?->address)<br>{{ $vatDetail?->company_address ?: $customer?->address }}@endif
                @if($vatDetail?->vat_number)<br>VAT No. {{ $vatDetail->vat_number }}@endif
            </td>
            <td style="width: 30%;">
                <span class="party-label">Ship to</span><br>
                {{ $customer?->name ?? 'Walk-in Customer' }}
                @if($customer?->address)<br>{{ $customer->address }}@endif
                @if($customer?->contact_no)<br>{{ $customer->contact_no }}@endif
            </td>
            <td style="width: 38%; padding-right: 0;">
                <table class="doc-meta">
                    <tr><td class="k">Invoice No.</td><td>{{ $invoice->invoice_number }}</td></tr>
                    <tr><td class="k">Date</td><td>{{ $invoiceDate?->format('d/m/Y') ?? '—' }}</td></tr>
                    <tr><td class="k">Due date</td><td>{{ $invoiceDate?->copy()->addDays(30)->format('d/m/Y') ?? '—' }}</td></tr>
                    <tr><td class="k">Terms</td><td>Net 30</td></tr>
                    @if($invoice->po_number)
                        <tr><td class="k">PO No.</td><td>{{ $invoice->po_number }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 27%;">Product</th>
                <th style="width: 21%;">SKU</th>
                <th style="width: 18%;">Batch</th>
                <th class="r" style="width: 8%;">Qty</th>
                <th class="r" style="width: 11%;">Rate</th>
                <th class="r" style="width: 15%;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                <tr>
                    <td class="b">{{ $item->stockBatch?->product?->generic_name ?? '—' }}</td>
                    <td>{{ $item->stockBatch?->product?->sku ?? '—' }}</td>
                    <td>{{ $item->stockBatch?->batch_number ?? '—' }}</td>
                    <td class="r">{{ $item->quantity }}</td>
                    <td class="r">{{ number_format($item->unit_price, 2) }}</td>
                    <td class="r">{{ number_format($item->unit_price * $item->quantity, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="separator"></div>

    <div class="totals-wrap">
        <table>
            <tr>
                <td style="width: 46%;"></td>
                <td style="width: 54%;">
                    <table class="totals">
                        <tr><td class="lbl">Subtotal</td><td class="amt">{{ number_format($invoice->sub_total ?? 0, 2) }}</td></tr>
                        @if(($invoice->discount ?? 0) > 0)
                            <tr><td class="lbl">Discount</td><td class="amt">-{{ number_format($invoice->discount, 2) }}</td></tr>
                        @endif
                        <tr><td class="lbl">Tax</td><td class="amt">{{ number_format(max(0, $vatAmount), 2) }}</td></tr>
                        <tr><td class="lbl">Total</td><td class="amt">{{ number_format($invoice->grand_total ?? 0, 2) }}</td></tr>
                        @if($totalPaid > 0)
                            <tr><td class="lbl">Paid</td><td class="amt">{{ number_format($totalPaid, 2) }}</td></tr>
                        @endif
                        @if($balance < 0)
                            <tr><td class="lbl">Change</td><td class="amt">{{ number_format(abs($balance), 2) }}</td></tr>
                        @endif
                        <tr class="balance"><td class="lbl">Balance due</td><td class="amt">Rs.{{ number_format(max(0, $balance), 2) }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    @if($vatAmount > 0)
        <div class="section" style="page-break-inside: avoid;">
            <p class="section-title">Tax summary</p>
            <table class="items">
                <thead>
                    <tr>
                        <th class="r" style="width: 34%;">Rate</th>
                        <th class="r" style="width: 33%;">Tax</th>
                        <th class="r" style="width: 33%;">Net</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="r">VAT @ {{ rtrim(rtrim(number_format($vatRate, 2), '0'), '.') }}%</td>
                        <td class="r">{{ number_format($vatAmount, 2) }}</td>
                        <td class="r">{{ number_format(($invoice->sub_total ?? 0) - ($invoice->discount ?? 0), 2) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    @if($invoice->receivables->count() > 0)
        <div class="section">
            <p class="section-title">Payment history</p>
            <table class="items">
                <thead>
                    <tr>
                        <th style="width: 6%;">#</th>
                        <th style="width: 22%;">Date</th>
                        <th class="r" style="width: 22%;">Amount</th>
                        <th style="width: 50%; padding-left: 20px;">Note</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoice->receivables as $i => $receipt)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ \Carbon\Carbon::parse($receipt->dateTime)->format('d/m/Y') }}</td>
                            <td class="r">{{ number_format($receipt->amount, 2) }}</td>
                            <td style="padding-left: 20px;">{{ $receipt->note ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</body>
</html>
