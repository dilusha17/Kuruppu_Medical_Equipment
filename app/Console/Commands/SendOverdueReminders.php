<?php

namespace App\Console\Commands;

use App\Models\ReminderSetting;
use App\Services\OverdueReminders;
use Illuminate\Console\Command;

class SendOverdueReminders extends Command
{
    protected $signature = 'reminders:send {--dry-run : List what is due without sending anything}';

    protected $description = 'Email customers about invoices that have reached 30, 60 or 90 days unpaid';

    public function handle(OverdueReminders $reminders): int
    {
        if ($this->option('dry-run')) {
            $due = $reminders->due();
            $this->table(['Stage', 'Customer', 'Invoices', 'Total due', 'Address confirmed'], $due->map(fn($g) => [
                $g['stage'],
                $g['name'],
                count($g['lines']),
                number_format($g['total_due'], 2),
                $g['sendable'] ? 'yes' : 'no',
            ])->all());
            $this->info($due->count() . ' email(s) due.');

            return self::SUCCESS;
        }

        if (!ReminderSetting::current()->enabled) {
            $this->info('Reminders are switched off.');

            return self::SUCCESS;
        }

        $result = $reminders->send();
        $this->info("Sent {$result['sent']}, failed {$result['failed']}, waiting for a confirmed address {$result['waiting']}, left for the next run {$result['remaining']}.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
