<?php

namespace App\Http\Controllers;

use App\Mail\OverdueReminder;
use App\Models\InvoiceReminder;
use App\Models\ReminderSetting;
use App\Services\OverdueReminders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ReminderController extends Controller
{
    public function status(OverdueReminders $reminders)
    {
        $settings = ReminderSetting::current();

        return response()->json([
            'enabled'    => $settings->enabled,
            'start_date' => $settings->start_date?->format('Y-m-d'),
            'per_run'    => config('reminders.per_run'),
            'from'       => config('mail.from.address'),
            // These mailers write the email to a file or memory instead of sending it.
            'not_sending' => in_array(config('mail.default'), ['log', 'array'], true),
            'due'        => $reminders->due()->map(fn($group) => [
                'key'       => $group['key'],
                'stage'     => $group['stage'],
                'customer'  => $group['name'],
                'company'   => $group['entity']?->name,
                'email'     => $group['email'],
                'sendable'  => $group['sendable'],
                'invoices'  => array_column($group['lines'], 'number'),
                'total_due' => $group['total_due'],
                'days'      => $group['lines'][0]['days'],
            ])->values(),
        ]);
    }

    public function toggle(Request $request)
    {
        $validated = $request->validate(['enabled' => 'required|boolean']);

        $settings = ReminderSetting::current();
        $settings->enabled = $validated['enabled'];
        // Kept from the first switch-on, so older invoices stay skipped after a pause.
        if ($settings->enabled && !$settings->start_date) {
            $settings->start_date = today();
        }
        $settings->save();

        return response()->json(['enabled' => $settings->enabled]);
    }

    // Shows one email as the customer would see it, or a made-up sample of a stage.
    public function preview(Request $request, OverdueReminders $reminders)
    {
        $request->validate([
            'key'    => 'required_without:sample|string',
            'sample' => 'required_without:key|in:30,60,90',
        ]);

        $group = $request->filled('sample')
            ? OverdueReminder::sample((int) $request->sample)
            : $reminders->due()->firstWhere('key', $request->key);

        abort_if(!$group, 404, 'This email is no longer due.');

        return (new OverdueReminder($group))->render();
    }

    // Sends a sample, never customer data, to an address typed by the user.
    public function test(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email:filter',
            'stage' => 'required|in:30,60,90',
        ]);

        try {
            Mail::to($validated['email'])->send(new OverdueReminder(OverdueReminder::sample((int) $validated['stage']), true));
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'The email could not be sent: ' . $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Test email sent.']);
    }

    public function history()
    {
        return response()->json(
            InvoiceReminder::with(['invoice:id,invoice_number', 'customer:id,name'])
                ->latest('updated_at')
                ->latest('id')
                ->paginate(50)
        );
    }
}
