<?php

namespace App\Http\Controllers;

use App\Models\BusinessEntity;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceItems;
use App\Models\StockBatches;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CreditNoteController extends Controller
{
    public function nextNumber() {

        $last = CreditNote::withTrashed()->latest()->first();
        $next = $last ? ($last->id + 1) : 1;
        return response()->json([
            'credit_note_number' => 'CN-' . str_pad($next, 4, '0', STR_PAD_LEFT)
        ]);
    }

    public function searchInvoice(Request $request) {

        $query = trim((string) $request->input('query'));
        if ($query === '') {
            return response()->json([]);
        }

        // Match either the invoice number (INV-0012) or its tax invoice number (26JUL_TAX_00014).
        $invoices = Invoice::with(['customer:id,name', 'taxInvoice:id,invoice_id,vat_invoice_number'])
            ->where(function ($q) use ($query) {
                $q->where('invoice_number', 'like', "%{$query}%")
                  ->orWhereHas('taxInvoice', fn ($t) => $t->where('vat_invoice_number', 'like', "%{$query}%"));
            })
            ->latest()
            ->limit(20)
            ->get(['id', 'invoice_number', 'invoice_date', 'customer_id', 'grand_total'])
            ->map(fn ($inv) => [
                'id'             => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'tax_invoice_no' => $inv->taxInvoice?->vat_invoice_number,
                'invoice_date'   => $inv->invoice_date,
                'customer'       => $inv->customer?->name ?? 'Walk-in Customer',
                'grand_total'    => $inv->grand_total,
            ]);

        return response()->json($invoices);
    }

    // Returns invoice + items annotated with how much of each item is still creditable
    public function invoiceItems($id) {

        $invoice = Invoice::with([
            'customer:id,name,contact_no,address',
            'taxInvoice:id,invoice_id,vat_invoice_number',
            'items.stockBatch:id,batch_number,product_id',
            'items.stockBatch.product:id,generic_name',
        ])->findOrFail($id);

        $items = $invoice->items->map(function ($item) {
            // Excess rows are extra goods beyond the invoice, so they never use up creditable quantity.
            $alreadyCredited = CreditNoteItem::where('invoice_item_id', $item->id)
                ->where('reason', '!=', 'excess')
                ->sum('quantity');
            return [
                'invoice_item_id'    => $item->id,
                'stock_batch_id'     => $item->stock_batch_id,
                'product_name'       => $item->stockBatch?->product?->generic_name ?? 'N/A',
                'batch_number'       => $item->stockBatch?->batch_number ?? 'N/A',
                'invoiced_qty'       => $item->quantity,
                'unit_price'         => $item->unit_price,
                'already_credited'   => $alreadyCredited,
                'creditable_qty'     => max(0, $item->quantity - $alreadyCredited),
            ];
        });

        return response()->json([
            'invoice' => [
                'id'             => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'tax_invoice_no' => $invoice->taxInvoice?->vat_invoice_number,
                'invoice_date'   => $invoice->invoice_date,
                'customer_id'    => $invoice->customer_id,
                'customer'       => $invoice->customer?->name ?? 'Walk-in Customer',
                'grand_total'    => $invoice->grand_total,
                'vat_percentage' => $invoice->vat_percentage,
                'business_entity_id' => $invoice->business_entity_id,
            ],
            'items' => $items,
        ]);
    }

    public function all(Request $request) {

        $query = CreditNote::with([
                'invoice:id,invoice_number',
                'customer:id,name',
                'items.stockBatch:id,batch_number,product_id',
                'items.stockBatch.product:id,generic_name',
            ])
            ->latest();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('credit_note_number', 'like', "%{$search}%")
                  ->orWhereHas('invoice', fn ($q) => $q->where('invoice_number', 'like', "%{$search}%")
                      ->orWhereHas('taxInvoice', fn ($t) => $t->where('vat_invoice_number', 'like', "%{$search}%")));
            });
        }

        if ($request->filled('date')) {
            $query->whereDate('credit_note_date', $request->date);
        }

        return response()->json($query->paginate(50));
    }

    public function show($id) {

        $creditNote = CreditNote::with([
            'invoice:id,invoice_number,invoice_date,grand_total',
            'invoice.taxInvoice:id,invoice_id,vat_invoice_number',
            'customer:id,name,contact_no,address',
            'businessEntity:id,name',
            'user:id,name',
            'items.stockBatch:id,batch_number,product_id',
            'items.stockBatch.product:id,generic_name',
        ])->findOrFail($id);

        return response()->json(['credit_note' => $creditNote]);
    }

    public function store(Request $request) {

        $validated = $request->validate([
            'invoice_id'                    => 'required|exists:invoices,id',
            'credit_note_date'               => 'required|date',
            'notes'                           => 'nullable|string',
            'items'                           => 'required|array|min:1',
            'items.*.invoice_item_id'        => 'required|exists:invoice_items,id',
            'items.*.quantity'                => 'required|integer|min:1',
            'items.*.reason'                  => 'required|in:shortage,damage,excess,return,cancelled',
            'items.*.restock_action'          => 'required_if:items.*.reason,damage|nullable|in:restock,write_off',
        ]);

        $creditNote = DB::transaction(function () use ($validated) {

            $invoice = Invoice::findOrFail($validated['invoice_id']);

            $last   = CreditNote::withTrashed()->latest()->first();
            $next   = $last ? ($last->id + 1) : 1;
            $cnNumber = 'CN-' . str_pad($next, 4, '0', STR_PAD_LEFT);

            $creditNote = CreditNote::create([
                'credit_note_number'  => $cnNumber,
                'invoice_id'          => $invoice->id,
                'customer_id'         => $invoice->customer_id,
                'business_entity_id'  => $invoice->business_entity_id,
                // Taken from the session, never from the request, so it can't be faked.
                'user_id'             => Auth::id(),
                'credit_note_date'    => $validated['credit_note_date'],
                'notes'               => $validated['notes'] ?? null,
                'sub_total'           => 0,
                'vat_percentage'      => $invoice->vat_percentage,
                'vat_amount'          => 0,
                'grand_total'         => 0,
            ]);

            $subTotal = 0;

            foreach ($validated['items'] as $row) {
                $invoiceItem = InvoiceItems::findOrFail($row['invoice_item_id']);
                if ($invoiceItem->invoice_id !== $invoice->id) {
                    throw new \Exception('Invoice item does not belong to the selected invoice.');
                }

                $reason = $row['reason'];

                // Excess isn't capped by the invoiced quantity — those units were never on the
                // invoice to begin with, so the only real limit is available stock (checked below).
                if ($reason !== 'excess') {
                    $alreadyCredited = CreditNoteItem::where('invoice_item_id', $invoiceItem->id)
                        ->where('reason', '!=', 'excess')
                        ->sum('quantity');
                    $creditableQty   = $invoiceItem->quantity - $alreadyCredited;

                    if ($row['quantity'] > $creditableQty) {
                        throw new \Exception("Credit quantity exceeds creditable amount for: " . $invoiceItem->stockBatch?->product?->generic_name);
                    }
                }

                $batch = StockBatches::findOrFail($invoiceItem->stock_batch_id);

                // Shortage/Return/Cancelled: the goods never actually left (or came back), so restock.
                // Excess: extra goods beyond what was invoiced went out, so deduct stock for them.
                //         It changes stock only — the customer's bill is not reduced (see subtotal below).
                // Damage: user chooses whether the returned goods go back to stock or are written off.
                if ($reason === 'shortage' || $reason === 'return' || $reason === 'cancelled') {
                    $batch->update(['current_quantity' => $batch->current_quantity + $row['quantity']]);
                    $storedRestockAction = 'restocked';
                } elseif ($reason === 'excess') {
                    if ($row['quantity'] > $batch->current_quantity) {
                        throw new \Exception("Cannot reduce stock below 0 for: " . ($invoiceItem->stockBatch?->product?->generic_name ?? 'item') . ". Current stock: {$batch->current_quantity}");
                    }
                    $batch->update(['current_quantity' => $batch->current_quantity - $row['quantity']]);
                    $storedRestockAction = 'deducted';
                } else {
                    $userAction = $row['restock_action'] ?? 'write_off';
                    if ($userAction === 'restock') {
                        $batch->update(['current_quantity' => $batch->current_quantity + $row['quantity']]);
                        $storedRestockAction = 'restocked';
                    } else {
                        $storedRestockAction = 'written_off';
                    }
                }

                CreditNoteItem::create([
                    'credit_note_id'   => $creditNote->id,
                    'invoice_item_id'  => $invoiceItem->id,
                    'stock_batch_id'   => $invoiceItem->stock_batch_id,
                    'quantity'         => $row['quantity'],
                    'unit_price'       => $invoiceItem->unit_price,
                    'reason'           => $reason,
                    'restock_action'   => $storedRestockAction,
                ]);

                // Excess affects stock only; it must not reduce what the customer owes.
                if ($reason !== 'excess') {
                    $subTotal += $row['quantity'] * $invoiceItem->unit_price;
                }
            }

            $vatAmount  = $subTotal * ($invoice->vat_percentage / 100);
            $grandTotal = $subTotal + $vatAmount;

            $creditNote->update([
                'sub_total'   => $subTotal,
                'vat_amount'  => $vatAmount,
                'grand_total' => $grandTotal,
            ]);

            // Recompute invoice status now that a credit note has been issued against it.
            // A credit note reduces what is owed, it is not cash received, so an invoice
            // with no payments stays 'unpaid' even after a credit note is issued.
            $invoice->syncPaymentStatus();

            return $creditNote;
        });

        return response()->json(['message' => 'Credit note issued successfully', 'id' => $creditNote->id], 201);
    }

    public function printView($id) {

        $creditNote = CreditNote::with([
            'invoice:id,invoice_number,invoice_date',
            'invoice.taxInvoice:id,invoice_id,vat_invoice_number',
            'customer:id,name,contact_no,address',
            'businessEntity',
            'user:id,name',
            'items.stockBatch:id,batch_number,product_id',
            'items.stockBatch.product:id,generic_name',
        ])->findOrFail($id);

        $entity = $creditNote->businessEntity
            ?? BusinessEntity::query()->first();

        $company = (object) [
            'company_name'    => $entity?->name ?? '',
            'company_address' => $entity?->address ?? '',
            'company_phone'   => $entity?->phone ?? '',
        ];

        $pdf = Pdf::loadView('pdf.credit-note', [
            'creditNote' => $creditNote,
            'company'    => $company,
        ])->setPaper([0, 0, 684, 792], 'portrait');

        return $pdf->stream('CreditNote-' . $creditNote->credit_note_number . '.pdf');
    }

    public function delete($id) {

        try {
        DB::transaction(function () use ($id) {
            $creditNote = CreditNote::with('items.stockBatch.product')->findOrFail($id);
            $invoice    = Invoice::findOrFail($creditNote->invoice_id);

            // Undo exactly what issuing this credit note did to stock.
            foreach ($creditNote->items as $item) {
                $batch = StockBatches::lockForUpdate()->find($item->stock_batch_id);
                if (!$batch) {
                    continue;
                }

                if ($item->restock_action === 'restocked') {
                    // Goods were added back when issued, so take them out again.
                    if ($item->quantity > $batch->current_quantity) {
                        throw new \DomainException("Cannot delete: stock for " . ($item->stockBatch?->product?->generic_name ?? 'item') . " (batch {$batch->batch_number}) has already been used. Current stock: {$batch->current_quantity}, needed: {$item->quantity}");
                    }
                    $batch->update(['current_quantity' => $batch->current_quantity - $item->quantity]);
                } elseif ($item->restock_action === 'deducted') {
                    // Excess was deducted when issued, so put it back.
                    $batch->update(['current_quantity' => $batch->current_quantity + $item->quantity]);
                }
                // 'written_off' never touched stock, so there is nothing to reverse.
            }

            $creditNote->items()->delete();
            $creditNote->delete();

            $invoice->syncPaymentStatus();
        });
        } catch (\DomainException $e) {
            // Only the stock message above is meant for the user; anything else stays a normal error.
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Credit note deleted']);
    }
}
