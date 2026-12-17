<?php

namespace App\Mail;

use App\Models\BusinessEntity;
use Carbon\Carbon;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * One overdue reminder. The wording depends on the stage: 30 days is a friendly
 * reminder, 60 a firmer second one, and 90 a red notice.
 */
class OverdueReminder extends Mailable
{
    /** @param array $group an entry from OverdueReminders::due() */
    public function __construct(public array $group, public bool $isTest = false)
    {
    }

    public function envelope(): Envelope
    {
        $amount  = 'Rs. ' . number_format($this->group['total_due'], 2);
        $company = $this->group['entity']?->name ?? config('app.name');

        $subject = match ($this->group['stage']) {
            30      => "Payment reminder: {$amount} outstanding - {$company}",
            60      => "Second reminder: {$amount} overdue - {$company}",
            default => "RED NOTICE: {$amount} unpaid for over 90 days - {$company}",
        };

        return new Envelope(subject: ($this->isTest ? '[TEST] ' : '') . $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: "emails.overdue.stage-{$this->group['stage']}",
            text: 'emails.overdue.text',
            with: [
                'stage'    => $this->group['stage'],
                'name'     => $this->group['name'],
                'entity'   => $this->group['entity'],
                'lines'    => $this->group['lines'],
                'totalDue' => $this->group['total_due'],
            ],
        );
    }

    // Made-up figures for test emails and previews, so no customer data leaves in them.
    public static function sample(int $stage): array
    {
        $date = Carbon::today()->subDays($stage);

        return [
            'stage'     => $stage,
            'name'      => 'Sample Customer (Pvt) Ltd',
            'entity'    => BusinessEntity::where('is_vat_registered', true)->first() ?? BusinessEntity::first(),
            'lines'     => [[
                'number'     => 'INV-0000',
                'tax_number' => null,
                'date'       => $date,
                'days'       => $stage,
                'total'      => 25000.00,
                'paid'       => 5000.00,
                'balance'    => 20000.00,
            ]],
            'total_due' => 20000.00,
        ];
    }
}
