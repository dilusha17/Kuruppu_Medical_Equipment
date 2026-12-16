<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Invoice;
use App\Models\Receivable;
use App\Models\DepositAccount;
use Illuminate\Support\Facades\DB;

class ReceivableController extends Controller
{
    public function invoices(Request $request)
    {
        $query = Invoice::with(['customer', 'receivables', 'creditNotes', 'taxInvoice'])->latest();

        if ($request->filled('status')) {
            if ($request->status === 'outstanding') {
                $query->whereIn('status', ['unpaid', 'partial']);
            } elseif ($request->status === 'paid') {
                $query->where('status', 'paid');
            }
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('taxInvoice', fn ($t) => $t->where('vat_invoice_number', 'like', "%{$search}%"))
                  ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")
                      ->orWhereHas('vatDetail', fn ($v) => $v->where('company_name', 'like', "%{$search}%")));
            });
        }

        $paginated = $query->paginate(50);

        $paginated->getCollection()->transform(function ($inv) {
            $collected = $inv->receivables->sum('amount');
            $credited  = $inv->creditNotes->sum('grand_total');
            return [
                'id'             => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'tax_invoice_no' => $inv->taxInvoice?->vat_invoice_number,
                'invoice_date'   => $inv->invoice_date,
                'customer'       => $inv->customer?->name ?? 'Walk-in Customer',
                'customer_id'    => $inv->customer_id,
                'grand_total'    => $inv->grand_total,
                'collected'      => $collected,
                'credited'       => $credited,
                'outstanding'    => max(0, $inv->grand_total - $collected - $credited),
                'status'         => $inv->status,
            ];
        });

        return response()->json($paginated);
    }

    // Card figures for this month's invoices: what was billed, paid on them and is still owed.
    public function customerSummary()
    {
        $invoices = Invoice::with(['receivables', 'creditNotes'])
            ->whereBetween('invoice_date', [
                now()->startOfMonth()->toDateString(),
                now()->endOfMonth()->toDateString(),
            ])
            ->get();

        return response()->json([
            'total_invoiced'    => $invoices->sum('grand_total'),
            'total_collected'   => $invoices->sum(fn($i) => $i->receivables->sum('amount')),
            // Per invoice, so an overpaid one does not reduce what the others owe.
            'total_outstanding' => $invoices->sum(fn($i) => max(
                0,
                $i->grand_total - $i->receivables->sum('amount') - $i->creditNotes->sum('grand_total')
            )),
        ]);
    }

    public function paymentHistory($id)
    {
        $records = Receivable::where('invoice_id', $id)
            ->orderByDesc('dateTime')
            ->get(['id', 'amount', 'dateTime', 'note']);

        return response()->json($records);
    }

    public function recordPayment(Request $request)
    {
        $validated = $request->validate([
            'reference_id'       => 'required|exists:invoices,id',
            'amount'             => 'required|numeric|min:0.01',
            'date'               => 'required|date',
            'notes'              => 'nullable|string',
            'user_id'            => 'required|exists:users,id',
            'payment_method_id'  => 'required|exists:payment_methods,id',
            'deposit_account_id' => 'required|exists:deposit_accounts,id',
        ]);

        $invoice = Invoice::findOrFail($validated['reference_id']);

        $collected   = $invoice->receivables()->sum('amount');
        $credited    = $invoice->creditNotes()->sum('grand_total');
        $outstanding = max(0, $invoice->grand_total - $credited - $collected);

        if ($validated['amount'] > $outstanding) {
            return response()->json([
                'message' => "Payment exceeds outstanding amount of Rs. {$outstanding}"
            ], 422);
        }

        $receivable = DB::transaction(function () use ($validated, $invoice) {
            $receivable = Receivable::create([
                'invoice_id'         => $validated['reference_id'],
                'amount'             => $validated['amount'],
                'dateTime'           => $validated['date'],
                'note'               => $validated['notes'] ?? 'Additional Payment',
                'payment_method_id'  => $validated['payment_method_id'],
                'deposit_account_id' => $validated['deposit_account_id'],
            ]);

            DepositAccount::where('id', $validated['deposit_account_id'])
                ->increment('current_balance', $validated['amount']);

            $invoice->syncPaymentStatus();

            return $receivable;
        });

        return response()->json($receivable, 201);
    }

    public function batchPayment(Request $request)
    {
        $validated = $request->validate([
            'invoice_ids'        => 'required|array|min:1',
            'invoice_ids.*'      => 'required|exists:invoices,id',
            'date'               => 'required|date',
            'payment_method_id'  => 'required|exists:payment_methods,id',
            'deposit_account_id' => 'required|exists:deposit_accounts,id',
            'reference_no'       => 'nullable|string|max:100',
            'notes'              => 'nullable|string',
            'user_id'            => 'required|exists:users,id',
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['invoice_ids'] as $invoiceId) {
                $invoice     = Invoice::findOrFail($invoiceId);
                $collected   = $invoice->receivables()->sum('amount');
                $credited    = $invoice->creditNotes()->sum('grand_total');
                $outstanding = max(0, $invoice->grand_total - $credited - $collected);

                if ($outstanding <= 0) continue;

                Receivable::create([
                    'invoice_id'         => $invoiceId,
                    'amount'             => $outstanding,
                    'dateTime'           => $validated['date'],
                    'note'               => $validated['notes'] ?? 'Batch Settlement',
                    'payment_method_id'  => $validated['payment_method_id'],
                    'deposit_account_id' => $validated['deposit_account_id'],
                    'reference_no'       => $validated['reference_no'] ?? null,
                ]);

                DepositAccount::where('id', $validated['deposit_account_id'])
                    ->increment('current_balance', $outstanding);

                $invoice->syncPaymentStatus();
            }
        });

        return response()->json(['message' => 'Batch settlement recorded successfully.'], 201);
    }
}
