<?php

namespace App\Console\Commands;

use App\Models\AlertNotification;
use App\Models\AlertPreference;
use App\Models\ProcessPriority;
use Illuminate\Console\Command;

class QueueDeadlineAlerts extends Command
{
    protected $signature = 'app:queue-deadline-alerts';

    protected $description = 'Registra avisos de prazos próximos e vencidos para os membros da equipe.';

    public function handle(): int
    {
        $created = 0;
        $preferences = AlertPreference::where('enabled', true)->get();

        foreach ($preferences as $preference) {
            $cutoff = today()->addDays($preference->lead_days);
            $period = intdiv(now()->timestamp, max(1, $preference->frequency_hours) * 3600);
            $priorities = ProcessPriority::where('team_id', $preference->team_id)
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<=', $cutoff)
                ->whereHas('status', fn ($query) => $query->where('is_closed', false))
                ->get(['id', 'process_number', 'due_date']);

            foreach ($priorities as $priority) {
                $overdue = $priority->due_date->lt(today());
                $state = $overdue ? 'está atrasado' : 'vence em '.$priority->due_date->format('d/m/Y');
                $alertKey = implode(':', [
                    $priority->id,
                    $priority->due_date->toDateString(),
                    $period,
                ]);
                $alert = AlertNotification::firstOrCreate([
                    'user_id' => $preference->user_id,
                    'alert_key' => $alertKey,
                ], [
                    'team_id' => $preference->team_id,
                    'priority_process_id' => $priority->id,
                    'message' => "O processo {$priority->process_number} {$state}.",
                    'due_date' => $priority->due_date->toDateString(),
                ]);

                if ($alert->wasRecentlyCreated) {
                    $created++;
                }
            }
        }

        $this->info("Avisos novos registrados: {$created}");

        return self::SUCCESS;
    }
}

