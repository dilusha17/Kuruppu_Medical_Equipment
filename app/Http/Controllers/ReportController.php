<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\BusinessEntity;
use App\Models\Customers;
use App\Models\Invoice;
use App\Models\Grn;
use App\Models\TaxInvoice;
use App\Models\Expense;
use App\Models\ExpensesCategory;
use App\Models\Suppliers;
use App\Models\Receivable;
use App\Models\Payable;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Carbon\Carbon;

class ReportController extends Controller
{
    public function outstanding(Request $request)
    {
        $data = $this->outstandingRows($request);

        return response()->json([
            'invoices'          => $data,
            'total_outstanding' => $data->sum('outstanding'),
            'total_invoiced'    => $data->sum('grand_total'),
            'count'             => $data->count(),
        ]);
    }

    // Shared by the outstanding grid, PDF and CSV so their figures always match.
    private function outstandingRows(Request $request)
    {
        $cutoff = Carbon::now()->subDays((int) ($request->period ?? 30));

        $query = Invoice::with(['customer', 'taxInvoice', 'receivables', 'creditNotes'])
            ->whereIn('status', ['unpaid', 'partial'])
            ->where('invoice_date', '<=', $cutoff);

        if ($customerIds = $this->customerIds($request)) {
            $query->whereIn('customer_id', $customerIds);
        }

        return $query->latest('invoice_date')->get()->map(function ($inv) {
            $collected = $inv->receivables->sum('amount');
            // A credit note reduces what is owed, same as on the Receivables page.
            $credited  = $inv->creditNotes->sum('grand_total');

            return [
                'id'             => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'tax_invoice_no' => $inv->taxInvoice?->vat_invoice_number,
                'invoice_date'   => $inv->invoice_date,
                'customer'       => $inv->customer?->name ?? 'Walk-in Customer',
                'grand_total'    => $inv->grand_total,
                'collected'      => $collected,
                'outstanding'    => max(0, $inv->grand_total - $collected - $credited),
                'days_overdue'   => (int) Carbon::parse($inv->invoice_date)->diffInDays(Carbon::now()),
            ];
        })->filter(fn($i) => $i['outstanding'] > 0)->values();
    }

    // The customer filter arrives as a comma-separated list, e.g. customer_ids=3,8,12.
    private function customerIds(Request $request): array
    {
        $request->validate(['customer_ids' => ['nullable', 'string', 'regex:/^\d+(,\d+)*$/']]);

        return $request->filled('customer_ids')
            ? array_values(array_unique(array_map('intval', explode(',', $request->customer_ids))))
            : [];
    }

    // Names of the filtered customers for a PDF heading; null when not filtered.
    private function customerNames(Request $request): ?string
    {
        $ids = $this->customerIds($request);
        if (!$ids) {
            return null;
        }

        $names = Customers::whereIn('id', $ids)->orderBy('name')->pluck('name');
        $shown = $names->take(5)->implode(', ');

        return $names->count() > 5 ? $shown . ' +' . ($names->count() - 5) . ' more' : $shown;
    }

    public function profitLoss(Request $request)
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();

        // Cash-basis figures: actual money received/paid in the date range, not invoiced/billed totals.
        $revenue   = Receivable::whereBetween('dateTime', [$from, $to])->sum('amount');
        $purchases = Payable::whereBetween('dateTime', [$from, $to])->sum('amount');
        $expenses  = Expense::whereBetween('date', [$from, $to])->sum('paid_amount');

        $categorySummary = Expense::whereBetween('date', [$from, $to])
            ->selectRaw('category_id, SUM(paid_amount) as total')
            ->groupBy('category_id')
            ->with('category:id,name')
            ->get()
            ->map(fn($e) => [
                'category' => $e->category?->name ?? 'Uncategorized',
                'total'    => $e->total,
            ]);

        return response()->json([
            'revenue'           => $revenue,
            'purchases'         => $purchases,
            'expenses'          => $expenses,
            'profit'            => $revenue - $purchases - $expenses,
            'expense_breakdown' => $categorySummary,
            'date_from'         => $from,
            'date_to'           => $to,
        ]);
    }

    public function expenses(Request $request)
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();

        $query = Expense::with('category:id,name', 'user:id,name')
            ->whereBetween('date', [$from, $to]);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        $expenses = $query->latest('date')->paginate(50);

        $totalAmount = Expense::whereBetween('date', [$from, $to])
            ->when($request->filled('category_id'), fn($q) => $q->where('category_id', $request->category_id))
            ->sum('amount');

        $categorySummary = Expense::whereBetween('date', [$from, $to])
            ->when($request->filled('category_id'), fn($q) => $q->where('category_id', $request->category_id))
            ->selectRaw('category_id, SUM(amount) as total')
            ->groupBy('category_id')
            ->with('category:id,name')
            ->get()
            ->map(fn($e) => [
                'category' => $e->category?->name ?? 'Uncategorized',
                'total'    => $e->total,
            ]);

        return response()->json([
            'expenses'         => $expenses,
            'total_amount'     => $totalAmount,
            'category_summary' => $categorySummary,
        ]);
    }

    public function purchases(Request $request)
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();

        $query = Grn::with('supplier:id,name')
            ->whereBetween('received_date', [$from, $to]);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        $grns = $query->latest('received_date')->paginate(50);

        $totalAmount = Grn::whereBetween('received_date', [$from, $to])
            ->when($request->filled('supplier_id'), fn($q) => $q->where('supplier_id', $request->supplier_id))
            ->sum('total_amount');

        return response()->json([
            'grns'         => $grns,
            'total_amount' => $totalAmount,
        ]);
    }

    // ── PDF Methods ─────────────────────────────────────────────────

    public function outstandingPdf(Request $request)
    {
        $period  = (int) ($request->period ?? 30);
        $company = BusinessEntity::query()->first();

        $data = $this->outstandingRows($request);

        $reportData = [
            'invoices'          => $data->toArray(),
            'total_outstanding' => $data->sum('outstanding'),
            'total_invoiced'    => $data->sum('grand_total'),
            'total_collected'   => $data->sum('collected'),
            'count'             => $data->count(),
        ];

        $customerName = $this->customerNames($request);

        $pdf = Pdf::loadView('pdf.report-outstanding', [
            'data'     => $reportData,
            'company'  => $company,
            'period'   => $period,
            'customer' => $customerName,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream('Outstanding-Report.pdf');
    }

    public function profitLossPdf(Request $request)
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();
        $company = BusinessEntity::query()->first();

        // Cash-basis figures: actual money received/paid in the date range, not invoiced/billed totals.
        $revenue   = Receivable::whereBetween('dateTime', [$from, $to])->sum('amount');
        $purchases = Payable::whereBetween('dateTime', [$from, $to])->sum('amount');
        $expenses  = Expense::whereBetween('date', [$from, $to])->sum('paid_amount');

        $categorySummary = Expense::whereBetween('date', [$from, $to])
            ->selectRaw('category_id, SUM(paid_amount) as total')
            ->groupBy('category_id')
            ->with('category:id,name')
            ->get()
            ->map(fn($e) => [
                'category' => $e->category?->name ?? 'Uncategorized',
                'total'    => $e->total,
            ]);

        $data = [
            'revenue'           => $revenue,
            'purchases'         => $purchases,
            'expenses'          => $expenses,
            'profit'            => $revenue - $purchases - $expenses,
            'expense_breakdown' => $categorySummary,
            'date_from'         => $from,
            'date_to'           => $to,
        ];

        $pdf = Pdf::loadView('pdf.report-profit-loss', [
            'data'    => $data,
            'company' => $company,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream('Profit-Loss-Report.pdf');
    }

    public function expensesPdf(Request $request)
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();
        $company = BusinessEntity::query()->first();

        $query = Expense::with('category:id,name')
            ->whereBetween('date', [$from, $to]);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        $expenses = $query->latest('date')->get();

        $totalAmount = $expenses->sum('amount');

        $categorySummary = $expenses->groupBy(fn($e) => $e->category?->name ?? 'Uncategorized')
            ->map(fn($group, $name) => ['category' => $name, 'total' => $group->sum('amount')])
            ->values()
            ->toArray();

        $categoryName = $request->filled('category_id')
            ? ExpensesCategory::find($request->category_id)?->name
            : null;

        $pdf = Pdf::loadView('pdf.report-expenses', [
            'expenses'        => $expenses,
            'totalAmount'     => $totalAmount,
            'categorySummary' => $categorySummary,
            'company'         => $company,
            'dateFrom'        => $from,
            'dateTo'          => $to,
            'categoryName'    => $categoryName,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream('Expenses-Report.pdf');
    }

    public function purchasesPdf(Request $request)
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();
        $company = BusinessEntity::query()->first();

        $query = Grn::with('supplier:id,name')
            ->whereBetween('received_date', [$from, $to]);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        $grns = $query->latest('received_date')->get();
        $totalAmount = $grns->sum('total_amount');

        $supplierName = $request->filled('supplier_id')
            ? Suppliers::find($request->supplier_id)?->name
            : null;

        $pdf = Pdf::loadView('pdf.report-purchases', [
            'grns'         => $grns,
            'totalAmount'  => $totalAmount,
            'company'      => $company,
            'dateFrom'     => $from,
            'dateTo'       => $to,
            'supplierName' => $supplierName,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream('Purchases-Report.pdf');
    }

    // ── CSV Export Methods ──────────────────────────────────────────

    public function outstandingCsv(Request $request): StreamedResponse
    {
        $data = $this->outstandingRows($request);

        $filename = 'outstanding-report-' . now()->format('Y-m-d') . '.csv';

        return new StreamedResponse(function () use ($data) {
            $h = fopen('php://output', 'w');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, ['#', 'Invoice #', 'Tax Invoice No.', 'Date', 'Customer', 'Total', 'Collected', 'Outstanding', 'Days Overdue']);

            foreach ($data as $i => $row) {
                fputcsv($h, [
                    $i + 1,
                    $row['invoice_number'],
                    $row['tax_invoice_no'] ?? '-',
                    $row['invoice_date'],
                    $row['customer'],
                    number_format($row['grand_total'], 2, '.', ''),
                    number_format($row['collected'], 2, '.', ''),
                    number_format($row['outstanding'], 2, '.', ''),
                    $row['days_overdue'],
                ]);
            }
            fputcsv($h, ['', '', '', '', 'TOTAL',
                number_format($data->sum('grand_total'), 2, '.', ''),
                number_format($data->sum('collected'), 2, '.', ''),
                number_format($data->sum('outstanding'), 2, '.', ''),
                '',
            ]);
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }

    public function profitLossCsv(Request $request): StreamedResponse
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();

        // Cash-basis figures: actual money received/paid in the date range, not invoiced/billed totals.
        $revenue   = Receivable::whereBetween('dateTime', [$from, $to])->sum('amount');
        $purchases = Payable::whereBetween('dateTime', [$from, $to])->sum('amount');
        $expenses  = Expense::whereBetween('date', [$from, $to])->sum('paid_amount');
        $profit    = $revenue - $purchases - $expenses;

        $categorySummary = Expense::whereBetween('date', [$from, $to])
            ->selectRaw('category_id, SUM(paid_amount) as total')
            ->groupBy('category_id')
            ->with('category:id,name')
            ->get()
            ->map(fn($e) => [
                'category' => $e->category?->name ?? 'Uncategorized',
                'total'    => $e->total,
            ]);

        $filename = 'profit-loss-report-' . $from . '-to-' . $to . '.csv';

        return new StreamedResponse(function () use ($revenue, $purchases, $expenses, $categorySummary, $profit, $from, $to) {
            $h = fopen('php://output', 'w');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, ['Profit & Loss Statement']);
            fputcsv($h, [$from . ' to ' . $to]);
            fputcsv($h, []);
            fputcsv($h, ['Revenue (Collected)', number_format($revenue, 2, '.', '')]);
            fputcsv($h, ['Purchases (Paid)', number_format($purchases, 2, '.', '')]);
            fputcsv($h, ['Expenses', number_format($expenses, 2, '.', '')]);
            foreach ($categorySummary as $cat) {
                fputcsv($h, ['  ' . $cat['category'], number_format($cat['total'], 2, '.', '')]);
            }
            fputcsv($h, []);
            fputcsv($h, ['Net Profit / (Loss)', number_format($profit, 2, '.', '')]);
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }

    public function expensesCsv(Request $request): StreamedResponse
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();

        $query = Expense::with('category:id,name')
            ->whereBetween('date', [$from, $to]);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        $expenses    = $query->latest('date')->get();
        $totalAmount = $expenses->sum('amount');

        $filename = 'expenses-report-' . $from . '-to-' . $to . '.csv';

        return new StreamedResponse(function () use ($expenses, $totalAmount) {
            $h = fopen('php://output', 'w');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, ['#', 'Expense #', 'Date', 'Category', 'Description', 'Amount']);

            foreach ($expenses as $i => $exp) {
                fputcsv($h, [
                    $i + 1,
                    $exp->expense_number,
                    $exp->date,
                    $exp->category?->name ?? 'Uncategorized',
                    $exp->description,
                    number_format($exp->amount, 2, '.', ''),
                ]);
            }
            fputcsv($h, ['', '', '', '', 'TOTAL', number_format($totalAmount, 2, '.', '')]);
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }

    public function purchasesCsv(Request $request): StreamedResponse
    {
        $from = $request->date_from ?? Carbon::now()->startOfMonth()->toDateString();
        $to   = $request->date_to   ?? Carbon::now()->endOfMonth()->toDateString();

        $query = Grn::with('supplier:id,name')
            ->whereBetween('received_date', [$from, $to]);

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        $grns        = $query->latest('received_date')->get();
        $totalAmount = $grns->sum('total_amount');

        $filename = 'purchases-report-' . $from . '-to-' . $to . '.csv';

        return new StreamedResponse(function () use ($grns, $totalAmount) {
            $h = fopen('php://output', 'w');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, ['#', 'GRN #', 'Date', 'Supplier', 'Tax Invoice No.', 'Amount', 'Status']);

            foreach ($grns as $i => $grn) {
                fputcsv($h, [
                    $i + 1,
                    $grn->grn_number,
                    // received_date is date-cast (Carbon instance), so format explicitly —
                    // letting fputcsv stringify it would fall back to Carbon's full datetime string.
                    $grn->received_date?->format('Y-m-d'),
                    $grn->supplier?->name ?? '—',
                    $grn->supplier_invoice_no ?: '—',
                    number_format($grn->total_amount, 2, '.', ''),
                    strtoupper($grn->payment_status ?? 'UNPAID'),
                ]);
            }
            fputcsv($h, ['', '', '', '', 'TOTAL', number_format($totalAmount, 2, '.', ''), '']);
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }

    // ── Invoice Summary (Output Tax) ──────────────────────────────────

    public function invoiceSummary(Request $request)
    {
        $request->validate([
            'date_from'   => 'required|date',
            'date_to'     => 'required|date|after_or_equal:date_from',
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('is_vat', 1)],
        ]);

        $from = Carbon::parse($request->date_from)->startOfDay();
        $to   = Carbon::parse($request->date_to)->endOfDay();

        $query = $this->buildInvoiceSummaryQuery($from, $to, $request->customer_id);

        $totals = DB::query()->fromSub($query, 'combined')
            // Voided tax invoices are listed but carry no value.
            ->selectRaw('SUM(CASE WHEN voided_at IS NULL THEN sub_total ELSE 0 END) AS sum_net,
                         SUM(CASE WHEN voided_at IS NULL THEN vat_amount ELSE 0 END) AS sum_vat')
            ->first();

        $records = $query->orderByDesc('vat_invoice_date')
            ->orderByDesc('vat_invoice_number')
            ->paginate(50);

        $page   = $records->currentPage();
        $perPage = $records->perPage();

        $records->getCollection()->transform(function ($row, $index) use ($page, $perPage) {
            return $this->mapInvoiceSummaryRow($row, ($page - 1) * $perPage, $index);
        });

        return response()->json([
            'records' => $records,
            'totals'  => [
                'sum_net' => round((float) $totals->sum_net, 2),
                'sum_vat' => round((float) $totals->sum_vat, 2),
            ],
        ]);
    }

    public function invoiceSummaryCsv(Request $request): StreamedResponse
    {
        $request->validate([
            'date_from'   => 'required|date',
            'date_to'     => 'required|date|after_or_equal:date_from',
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('is_vat', 1)],
        ]);

        $from = Carbon::parse($request->date_from)->startOfDay();
        $to   = Carbon::parse($request->date_to)->endOfDay();

        // Tax invoice numbers look like 26OCT_PH93_01289. Sorting them as text would order by
        // month and customer code, so sort by year and then the running number, which restarts yearly.
        $rows = $this->buildInvoiceSummaryQuery($from, $to, $request->customer_id)
            ->get()
            ->sortBy([
                fn($a, $b) => substr($a->vat_invoice_number, 0, 2) <=> substr($b->vat_invoice_number, 0, 2),
                fn($a, $b) => $this->runningNumber($a->vat_invoice_number) <=> $this->runningNumber($b->vat_invoice_number),
            ])
            ->values();

        $filename = 'invoice-summary-' . $request->date_from . '-to-' . $request->date_to . '.csv';

        return new StreamedResponse(function () use ($rows) {
            $h = fopen('php://output', 'w');
            fputcsv($h, ['#', 'Invoice Date', 'Tax Invoice No', "Purchaser's TIN",
                         'Name of the Purchaser', 'Description', 'Value of Supply', 'VAT Amount']);

            $sumNet = $sumVat = 0.0;
            foreach ($rows as $i => $row) {
                $mapped = $this->mapInvoiceSummaryRow($row, 0, $i);
                $sumNet += $mapped['net_amount'];
                $sumVat += $mapped['vat_amount'];
                fputcsv($h, [
                    $mapped['serial_no'],
                    $mapped['invoice_date'],
                    $mapped['tax_invoice_no'],
                    $mapped['tin'],
                    $mapped['purchaser_name'],
                    $mapped['description'],
                    number_format($mapped['net_amount'], 2, '.', ''),
                    number_format($mapped['vat_amount'], 2, '.', ''),
                ]);
            }
            fputcsv($h, ['', '', '', '', '', '', number_format($sumNet, 2, '.', ''), number_format($sumVat, 2, '.', '')]);
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }

    // The last run of digits in a document number: 01289 in 26OCT_PH93_01289, 911 in "911".
    private function runningNumber(?string $number): int
    {
        return preg_match('/(\d+)\D*$/', (string) $number, $match) ? (int) $match[1] : 0;
    }

    private function buildInvoiceSummaryQuery(Carbon $from, Carbon $to, $customerId = null)
    {
        $query = TaxInvoice::query()
            ->with([
                'customer.vatDetail',
                // Deleted products and categories still describe the documents that used them.
                'invoice.items.stockBatch.product' => fn($q) => $q->withTrashed(),
                'invoice.items.stockBatch.product.category' => fn($q) => $q->withTrashed(),
            ])
            // Only tax invoices of the VAT-registered company (the Pvt Ltd). withTrashed keeps a
            // voided tax invoice listed even if its invoice was deleted afterwards.
            ->whereHas('invoice', fn($q) => $q->withTrashed()
                ->whereHas('businessEntity', fn($e) => $e->where('is_vat_registered', true)))
            ->whereBetween('vat_invoice_date', [$from, $to]);

        if ($customerId) {
            $query->where('customer_id', $customerId);
        }

        return $query;
    }

    private function mapInvoiceSummaryRow($row, int $offset, int $index): array
    {
        $vatDetail = $row->customer?->vatDetail;
        $vatNumber = $vatDetail?->vat_number;
        $tin       = $vatNumber ? substr($vatNumber, 0, 9) : '';
        $name      = $vatDetail?->company_name ?: ($row->customer?->name ?? '—');
        $voided    = $row->voided_at !== null;

        return [
            'id'              => $row->id,
            'serial_no'       => $offset + $index + 1,
            'invoice_date'    => Carbon::parse($row->vat_invoice_date)->format('Y-m-d'),
            'tax_invoice_no'  => $row->vat_invoice_number,
            'tin'             => $tin,
            'purchaser_name'  => $name,
            'description'     => $voided
                ? 'Voided. ' . $row->void_reason
                : $this->categoryNames($row->invoice?->items, fn($item) => $item->stockBatch?->product),
            'net_amount'      => $voided ? 0.0 : round((float) $row->sub_total, 2),
            'vat_amount'      => $voided ? 0.0 : round((float) $row->vat_amount, 2),
        ];
    }

    // The distinct product categories on a document, e.g. "Hair Net, Gloves".
    private function categoryNames($items, callable $product): string
    {
        return collect($items)
            ->map(fn($item) => $product($item)?->category?->name)
            ->filter()
            ->unique()
            ->implode(', ');
    }

    // ── Purchase Summary (Input Tax) ──────────────────────────────────

    public function purchaseSummary(Request $request)
    {
        $request->validate([
            'date_from'    => 'required|date',
            'date_to'      => 'required|date|after_or_equal:date_from',
            'supplier_id'  => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('is_vat', 1)],
        ]);

        $from = Carbon::parse($request->date_from)->startOfDay();
        $to   = Carbon::parse($request->date_to)->endOfDay();

        $query = $this->buildPurchaseSummaryQuery($from, $to, $request->supplier_id);

        $totals = DB::query()->fromSub($query->toBase(), 'combined')
            ->selectRaw('SUM(sub_total) AS sum_net, SUM(vat_amount) AS sum_vat')
            ->first();

        $records = $this->buildPurchaseSummaryQuery($from, $to, $request->supplier_id)
            ->orderBy('received_date')
            ->orderBy('grn_number')
            ->paginate(50);

        $page    = $records->currentPage();
        $perPage = $records->perPage();

        $records->getCollection()->transform(function ($row, $index) use ($page, $perPage) {
            return $this->mapPurchaseSummaryRow($row, ($page - 1) * $perPage, $index);
        });

        return response()->json([
            'records' => $records,
            'totals'  => [
                'sum_net' => round((float) $totals->sum_net, 2),
                'sum_vat' => round((float) $totals->sum_vat, 2),
            ],
        ]);
    }

    public function purchaseSummaryCsv(Request $request): StreamedResponse
    {
        $request->validate([
            'date_from'    => 'required|date',
            'date_to'      => 'required|date|after_or_equal:date_from',
            'supplier_id'  => ['nullable', 'integer', Rule::exists('suppliers', 'id')->where('is_vat', 1)],
        ]);

        $from = Carbon::parse($request->date_from)->startOfDay();
        $to   = Carbon::parse($request->date_to)->endOfDay();

        // Supplier numbers are free text, so order by the last number in the value shown.
        $shownNumber = fn($grn) => $grn->supplier_invoice_no ?: $grn->grn_number;
        $rows = $this->buildPurchaseSummaryQuery($from, $to, $request->supplier_id)
            ->get()
            ->sortBy([
                fn($a, $b) => $this->runningNumber($shownNumber($a)) <=> $this->runningNumber($shownNumber($b)),
                fn($a, $b) => $a->received_date <=> $b->received_date,
                fn($a, $b) => $a->id <=> $b->id,
            ])
            ->values();

        $filename = 'purchase-summary-' . $request->date_from . '-to-' . $request->date_to . '.csv';

        return new StreamedResponse(function () use ($rows) {
            $h = fopen('php://output', 'w');
            fputcsv($h, ['#', 'Date', 'Tax Invoice No.', "Supplier's TIN",
                         'Name of the Supplier', 'Description', 'Value of Purchase', 'VAT Amount']);

            $sumNet = $sumVat = 0.0;
            foreach ($rows as $i => $row) {
                $mapped = $this->mapPurchaseSummaryRow($row, 0, $i);
                $sumNet += (float) $row->sub_total;
                $sumVat += (float) $row->vat_amount;
                fputcsv($h, [
                    $mapped['serial_no'],
                    $mapped['date'],
                    $mapped['supplier_invoice_no'],
                    $mapped['tin'],
                    $mapped['supplier_name'],
                    $mapped['description'],
                    number_format($row->sub_total, 2, '.', ''),
                    number_format($row->vat_amount, 2, '.', ''),
                ]);
            }
            fputcsv($h, ['', '', '', '', '', '', number_format($sumNet, 2, '.', ''), number_format($sumVat, 2, '.', '')]);
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }

    private function buildPurchaseSummaryQuery(Carbon $from, Carbon $to, $supplierId = null)
    {
        $query = Grn::query()
            ->with([
                'supplier.vatDetail',
                'items.product' => fn($q) => $q->withTrashed(),
                'items.product.category' => fn($q) => $q->withTrashed(),
            ])
            ->where('is_vat', true)
            // Only what the VAT-registered company (the Pvt Ltd) received.
            ->whereHas('businessEntity', fn($q) => $q->where('is_vat_registered', true))
            ->whereBetween('received_date', [$from, $to]);

        if ($supplierId) {
            $query->where('supplier_id', $supplierId);
        }

        return $query;
    }

    private function mapPurchaseSummaryRow($row, int $offset, int $index): array
    {
        $vatDetail = $row->supplier?->vatDetail;
        $vatNumber = $vatDetail?->vat_number;
        $tin       = $vatNumber ? substr($vatNumber, 0, 9) : '';
        $name      = $vatDetail?->company_name ?: ($row->supplier?->name ?? '—');

        return [
            'id'                  => $row->id,
            'serial_no'           => $offset + $index + 1,
            'date'                => Carbon::parse($row->received_date)->format('Y-m-d'),
            'supplier_invoice_no' => $row->supplier_invoice_no ?: $row->grn_number,
            'tin'                 => $tin,
            'supplier_name'       => $name,
            'description'         => $this->categoryNames($row->items, fn($item) => $item->product),
            'net_amount'          => round((float) $row->sub_total, 2),
            'vat_amount'          => round((float) $row->vat_amount, 2),
        ];
    }

    // ── Sales Report ───────────────────────────────────────────────────

    public function sales(Request $request)
    {
        $request->validate([
            'date_from'          => 'required|date',
            'date_to'            => 'required|date|after_or_equal:date_from',
            'business_entity_id' => 'nullable|integer|exists:business_entities,id',
        ]);

        $from = Carbon::parse($request->date_from)->startOfDay();
        $to   = Carbon::parse($request->date_to)->endOfDay();

        $records = $this->buildSalesQuery($request, $from, $to)
            ->orderByDesc('invoice_date')
            ->orderByDesc('invoice_number')
            ->paginate(50);

        $page    = $records->currentPage();
        $perPage = $records->perPage();

        $records->getCollection()->transform(function ($row, $index) use ($page, $perPage) {
            return $this->mapSalesRow($row, ($page - 1) * $perPage, $index);
        });

        return response()->json([
            'records' => $records,
            'totals'  => $this->salesTotals($request, $from, $to),
        ]);
    }

    public function salesCsv(Request $request): StreamedResponse
    {
        $request->validate([
            'date_from'          => 'required|date',
            'date_to'            => 'required|date|after_or_equal:date_from',
            'business_entity_id' => 'nullable|integer|exists:business_entities,id',
        ]);

        $from = Carbon::parse($request->date_from)->startOfDay();
        $to   = Carbon::parse($request->date_to)->endOfDay();

        $rows = $this->buildSalesQuery($request, $from, $to)
            ->orderBy('invoice_date')
            ->orderBy('invoice_number')
            ->get();

        $filename = 'sales-report-' . $request->date_from . '-to-' . $request->date_to . '.csv';
        $sumKeys  = ['sub_total', 'discount', 'vat', 'grand_total', 'credited', 'collected', 'balance'];

        return new StreamedResponse(function () use ($rows, $sumKeys) {
            $h = fopen('php://output', 'w');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, ['#', 'Date', 'Invoice No', 'Customer', 'Business Entity', 'Sub Total',
                         'Discount', 'VAT', 'Grand Total', 'Credited', 'Collected', 'Balance', 'Status']);

            $sums = array_fill_keys($sumKeys, 0.0);
            foreach ($rows as $i => $row) {
                $mapped = $this->mapSalesRow($row, 0, $i);
                foreach ($sumKeys as $key) {
                    $sums[$key] += $mapped[$key];
                }
                fputcsv($h, [
                    $mapped['serial_no'],
                    $mapped['invoice_date'],
                    $mapped['invoice_number'],
                    $mapped['customer_name'],
                    $mapped['business_entity'],
                    number_format($mapped['sub_total'], 2, '.', ''),
                    number_format($mapped['discount'], 2, '.', ''),
                    number_format($mapped['vat'], 2, '.', ''),
                    number_format($mapped['grand_total'], 2, '.', ''),
                    number_format($mapped['credited'], 2, '.', ''),
                    number_format($mapped['collected'], 2, '.', ''),
                    number_format($mapped['balance'], 2, '.', ''),
                    ucfirst($mapped['status']),
                ]);
            }
            fputcsv($h, array_merge(['', '', '', '', ''], array_map(
                fn($key) => number_format($sums[$key], 2, '.', ''),
                $sumKeys
            ), ['']));
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'no-store, no-cache',
        ]);
    }

    public function salesPdf(Request $request)
    {
        $request->validate([
            'date_from'          => 'required|date',
            'date_to'            => 'required|date|after_or_equal:date_from',
            'business_entity_id' => 'nullable|integer|exists:business_entities,id',
        ]);

        $from = Carbon::parse($request->date_from)->startOfDay();
        $to   = Carbon::parse($request->date_to)->endOfDay();

        $rows = $this->buildSalesQuery($request, $from, $to)
            ->orderBy('invoice_date')
            ->orderBy('invoice_number')
            ->get()
            ->values()
            ->map(fn($row, $i) => $this->mapSalesRow($row, 0, $i));

        $company = $request->filled('business_entity_id')
            ? BusinessEntity::find($request->business_entity_id)
            : BusinessEntity::query()->first();

        $entityName = $request->filled('business_entity_id') ? $company?->name : null;
        $customerName = $this->customerNames($request);

        $pdf = Pdf::loadView('pdf.report-sales', [
            'rows'         => $rows,
            'totals'       => $this->salesTotals($request, $from, $to),
            'company'      => $company,
            'dateFrom'     => $request->date_from,
            'dateTo'       => $request->date_to,
            'entityName'   => $entityName,
            'customerName' => $customerName,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('Sales-Report.pdf');
    }

    private function buildSalesQuery(Request $request, Carbon $from, Carbon $to)
    {
        $query = Invoice::query()
            ->with(['customer.vatDetail', 'businessEntity'])
            ->withSum('receivables as collected_sum', 'amount')
            ->withSum('creditNotes as credited_sum', 'grand_total')
            ->whereBetween('invoice_date', [$from, $to]);

        if ($request->filled('business_entity_id')) {
            $query->where('business_entity_id', $request->business_entity_id);
        }

        if ($customerIds = $this->customerIds($request)) {
            $query->whereIn('customer_id', $customerIds);
        }

        return $query;
    }

    private function salesTotals(Request $request, Carbon $from, Carbon $to): array
    {
        $rows = $this->buildSalesQuery($request, $from, $to)->get();

        $sumKeys = ['sub_total', 'discount', 'vat', 'grand_total', 'credited', 'collected', 'balance'];
        $sums    = array_fill_keys($sumKeys, 0.0);

        foreach ($rows as $row) {
            $mapped = $this->mapSalesRow($row, 0, 0);
            foreach ($sumKeys as $key) {
                $sums[$key] += $mapped[$key];
            }
        }

        $sums['count'] = $rows->count();

        return $sums;
    }

    private function mapSalesRow($row, int $offset, int $index): array
    {
        $vatDetail    = $row->customer?->vatDetail;
        $customerName = $vatDetail?->company_name ?: ($row->customer?->name ?? 'Walk-in Customer');

        $subTotal   = (float) $row->sub_total;
        $discount   = (float) $row->discount;
        $grandTotal = (float) $row->grand_total;
        $vat        = round($grandTotal - ($subTotal - $discount), 2);
        $credited   = round((float) ($row->credited_sum ?? 0), 2);
        $collected  = round((float) ($row->collected_sum ?? 0), 2);
        $balance    = max(0, round($grandTotal - $credited - $collected, 2));

        return [
            'id'              => $row->id,
            'serial_no'       => $offset + $index + 1,
            'invoice_date'    => Carbon::parse($row->invoice_date)->format('Y-m-d'),
            'invoice_number'  => $row->invoice_number,
            'customer_name'   => $customerName,
            'business_entity' => $row->businessEntity?->name ?? '—',
            'sub_total'       => round($subTotal, 2),
            'discount'        => round($discount, 2),
            'vat'             => $vat,
            'grand_total'     => round($grandTotal, 2),
            'credited'        => $credited,
            'collected'       => $collected,
            'balance'         => $balance,
            'status'          => $row->status,
        ];
    }
}
