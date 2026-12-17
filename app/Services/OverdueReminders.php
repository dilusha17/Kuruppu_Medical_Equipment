<?php

namespace App\Services;

use App\Mail\OverdueReminder;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\ReminderSetting;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Sleep;

/**
 * Decides which overdue reminders are due and sends them.
 *
 * An invoice reaches a stage 30, 60 or 90 days after its date. Each stage is sent once,
 * and only if it is reached on or after the day reminders were first switched on.
 */
class OverdueReminders
{
    public const STAGES = [30, 60, 90];

    /**
     * One entry per email to send: a customer's invoices from one company at one stage.
     * Entries for customers without a confirmed address are included and marked.
     */
    public function due(): Collection
    {
        $today = Carbon::today();
        // Before the first switch-on, show what switching on today would send.
        $start = ReminderSetting::current()->start_date ?? $today;

        $invoices = Invoice::with(['customer.vatDetail', 'businessEntity', 'taxInvoice', 'receivables', 'creditNotes'])
            ->whereIn('status', ['unpaid', 'partial'])
            // Old enough for the first stage, and young enough to still reach a stage after the start.
            ->whereDate('invoice_date', '<=', $today->copy()->subDays(min(self::STAGES)))
            ->whereDate('invoice_date', '>=', $start->copy()->subDays(max(self::STAGES)))
            ->orderBy('invoice_date')
            ->get();

        $done = InvoiceReminder::whereIn('invoice_id', $invoices->pluck('id'))
            ->whereIn('status', ['sent', 'skipped'])
            ->get(['invoice_id', 'stage'])
            ->groupBy('invoice_id')
            ->map(fn($rows) => $rows->pluck('stage')->all());

        $lines = $invoices->map(function (Invoice $invoice) use ($today, $start, $done) {
            if (!$invoice->customer) {
                return null;
            }

            $paid     = (float) $invoice->receivables->sum('amount');
            $credited = (float) $invoice->creditNotes->sum('grand_total');
            $balance  = round((float) $invoice->grand_total - $paid - $credited, 2);
            if ($balance <= 0) {
                return null;
            }

            $date    = Carbon::parse($invoice->invoice_date)->startOfDay();
            $handled = $done->get($invoice->id, []);
            $highest = $handled ? max($handled) : 0;

            $pending = array_values(array_filter(self::STAGES, function (int $stage) use ($date, $today, $start, $highest) {
                $reached = $date->copy()->addDays($stage);

                return $stage > $highest && $reached->lte($today) && $reached->gte($start);
            }));
            if (!$pending) {
                return null;
            }

            $stage = max($pending);

            return [
                'invoice'        => $invoice,
                'stage'          => $stage,
                // Earlier stages that were never sent are dropped in favour of this one.
                'skipped_stages' => array_values(array_diff($pending, [$stage])),
                'number'         => $invoice->invoice_number,
                'tax_number'     => $invoice->taxInvoice?->vat_invoice_number,
                'date'           => $date,
                'days'           => (int) $date->diffInDays($today),
                'total'          => (float) $invoice->grand_total,
                'paid'           => $paid + $credited,
                'balance'        => $balance,
            ];
        })->filter();

        return $lines
            ->groupBy(fn($line) => $line['invoice']->customer_id . '-' . $line['invoice']->business_entity_id . '-' . $line['stage'])
            ->map(function (Collection $group, string $key) {
                $invoice  = $group->first()['invoice'];
                $customer = $invoice->customer;

                return [
                    'key'       => $key,
                    'stage'     => $group->first()['stage'],
                    'customer'  => $customer,
                    'name'      => $customer->vatDetail?->company_name ?: $customer->name,
                    'entity'    => $invoice->businessEntity,
                    'email'     => (string) $customer->email,
                    'sendable'  => $customer->hasSendableEmail(),
                    'lines'     => $group->values()->all(),
                    'total_due' => round($group->sum('balance'), 2),
                ];
            })
            // Red notices first, then the longest overdue.
            ->sortBy([
                fn($a, $b) => $b['stage'] <=> $a['stage'],
                fn($a, $b) => $b['lines'][0]['days'] <=> $a['lines'][0]['days'],
            ])
            ->values();
    }

    /**
     * Send what is due to confirmed addresses, up to the per-run limit.
     *
     * @return array{sent:int, failed:int, waiting:int, remaining:int}
     */
    public function send(): array
    {
        $due   = $this->due();
        $ready = $due->where('sendable', true)->values();
        $batch = $ready->take(config('reminders.per_run'));

        $result = [
            'sent'      => 0,
            'failed'    => 0,
            'waiting'   => $due->count() - $ready->count(),
            'remaining' => $ready->count() - $batch->count(),
        ];

        foreach ($batch as $index => $group) {
            if ($index > 0) {
                Sleep::for(config('reminders.delay_ms'))->milliseconds();
            }

            try {
                Mail::to($group['email'])->send(new OverdueReminder($group));
                $this->record($group, 'sent');
                $result['sent']++;
            } catch (\Throwable $e) {
                report($e);
                $this->record($group, 'failed', $e->getMessage());
                $result['failed']++;
            }
        }

        return $result;
    }

    // A failed row is overwritten by the next attempt.
    private function record(array $group, string $status, ?string $error = null): void
    {
        foreach ($group['lines'] as $line) {
            $key = ['invoice_id' => $line['invoice']->id];
            $row = [
                'customer_id' => $group['customer']->id,
                'email'       => $group['email'],
                'error'       => $error,
                'sent_at'     => $status === 'sent' ? now() : null,
            ];

            InvoiceReminder::updateOrCreate($key + ['stage' => $group['stage']], $row + ['status' => $status]);

            if ($status === 'sent') {
                foreach ($line['skipped_stages'] as $stage) {
                    InvoiceReminder::updateOrCreate($key + ['stage' => $stage], ['status' => 'skipped', 'sent_at' => null] + $row);
                }
            }
        }
    }
}
