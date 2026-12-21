<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Console;

use App\Models\SystemParameter;
use App\Modules\Notifications\Services\ReminderService;
use Illuminate\Console\Command;

class SendRemindersCommand extends Command
{
    protected $signature = 'erp:send-reminders {--dry-run : Solo lista a quién se enviaría} {--force : Ignora el parámetro de envío automático}';

    protected $description = 'Envía recordatorios de pago por correo (cuotas vencidas o por vencer).';

    public function handle(ReminderService $reminders): int
    {
        if (! $this->option('force') && ! $this->option('dry-run') && ! SystemParameter::value('notifications.auto_enabled', false)) {
            $this->info('Envío automático desactivado (parámetro notifications.auto_enabled). Nada que hacer.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            foreach ($reminders->candidates() as $c) {
                $this->line(sprintf('%s | %s | S/ %s | %s', $c['name'], $c['email'] ?? '(sin correo)', $c['total'], $c['can_send'] ? 'se enviaría' : $c['reason']));
            }

            return self::SUCCESS;
        }

        $r = $reminders->send(null, null);
        $this->info("Enviados: {$r['sent']} · Fallidos: {$r['failed']} · Omitidos: {$r['skipped']}");

        return $r['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
