<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Models\CompanySetting;
use App\Models\SystemParameter;
use App\Models\User;
use App\Modules\Notifications\Mail\PaymentReminderMail;
use App\Modules\Notifications\Models\NotificationLog;
use App\Shared\Services\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Recordatorios de pago por correo (versión simple de la demo).
 *
 * Supuestos: se recuerdan las cuotas vencidas y las que vencen dentro de
 * `notifications.due_soon_days` días, UN correo por cliente con todas sus
 * cuotas; no se repite a un cliente antes de `notifications.min_days_between`
 * días; clientes sin correo se registran como "omitido". El envío falla de
 * forma aislada: el error de un cliente no detiene a los demás.
 */
class ReminderService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Clientes que hoy corresponde recordar.
     *
     * @return list<array{customer_id: int, name: string, email: ?string, total: string, overdue: string, count: int, last_sent: ?string, can_send: bool, reason: ?string, installments: list<array{sale: string, number: int, due_date: string, pending: string, overdue: bool}>}>
     */
    public function candidates(): array
    {
        $today = now()->toDateString();
        $limit = now()->addDays((int) SystemParameter::value('notifications.due_soon_days', 3))->toDateString();
        $minDays = (int) SystemParameter::value('notifications.min_days_between', 7);

        $rows = DB::table('installments as i')
            ->join('sales as s', 's.id', '=', 'i.sale_id')->join('customers as c', 'c.id', '=', 's.customer_id')
            ->where('s.status', 'completed')->where('c.is_active', true)
            ->whereColumn('i.paid_amount', '<', 'i.amount')->where('i.due_date', '<=', $limit)
            ->orderBy('c.name')->orderBy('i.due_date')->orderBy('i.number')
            ->get(['c.id as customer_id', 'c.name', 'c.email', 's.number as sale', 'i.number', 'i.due_date', DB::raw('(i.amount - i.paid_amount) as pending')]);

        $lastSent = NotificationLog::query()->where('type', 'payment_reminder')->where('status', NotificationLog::SENT)
            ->groupBy('customer_id')->selectRaw('customer_id, max(created_at) as last')->pluck('last', 'customer_id');

        $out = [];
        foreach ($rows->groupBy('customer_id') as $customerId => $items) {
            $first = $items->first();
            $total = '0';
            $overdue = '0';
            $lines = [];
            foreach ($items as $r) {
                $isOver = (string) $r->due_date < $today;
                $total = bcadd($total, (string) $r->pending, 2);
                if ($isOver) {
                    $overdue = bcadd($overdue, (string) $r->pending, 2);
                }
                $lines[] = ['sale' => $r->sale, 'number' => (int) $r->number, 'due_date' => (string) $r->due_date, 'pending' => bcadd((string) $r->pending, '0', 2), 'overdue' => $isOver];
            }

            $last = $lastSent[$customerId] ?? null;
            $reason = null;
            if (! $first->email) {
                $reason = 'Sin correo registrado';
            } elseif ($last && now()->diffInDays(Carbon::parse($last), true) < $minDays) {
                $reason = "Recordado hace menos de {$minDays} días";
            }

            $out[] = [
                'customer_id' => (int) $customerId, 'name' => $first->name, 'email' => $first->email, 'total' => bcadd($total, '0', 2), 'overdue' => bcadd($overdue, '0', 2),
                'count' => count($lines), 'last_sent' => $last ? (string) $last : null, 'can_send' => $reason === null, 'reason' => $reason, 'installments' => $lines,
            ];
        }

        return $out;
    }

    /**
     * Envía los recordatorios. $onlyCustomers = null → todos los que corresponde.
     *
     * @param  list<int>|null  $onlyCustomers
     * @return array{sent: int, failed: int, skipped: int}
     */
    public function send(?array $onlyCustomers, ?User $actor): array
    {
        $company = CompanySetting::current();
        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0];

        foreach ($this->candidates() as $c) {
            if ($onlyCustomers !== null && ! in_array($c['customer_id'], $onlyCustomers, true)) {
                continue;
            }

            $base = [
                'type' => 'payment_reminder', 'customer_id' => $c['customer_id'], 'to_email' => $c['email'],
                'subject' => "Recordatorio de pago · {$company->legal_name}", 'amount_due' => $c['total'],
                'installments_count' => $c['count'], 'created_by' => $actor?->id,
            ];

            if (! $c['can_send']) {
                // Solo se deja constancia del "omitido" cuando no hay correo (el resto es un descarte silencioso por frecuencia).
                if ($c['email'] === null) {
                    NotificationLog::query()->create([...$base, 'status' => NotificationLog::SKIPPED, 'error' => $c['reason']]);
                }
                $result['skipped']++;

                continue;
            }

            try {
                Mail::to($c['email'])->send(new PaymentReminderMail($c['name'], $company->legal_name, $c['installments'], $c['total']));
                NotificationLog::query()->create([...$base, 'status' => NotificationLog::SENT]);
                $result['sent']++;
            } catch (Throwable $e) {
                NotificationLog::query()->create([...$base, 'status' => NotificationLog::FAILED, 'error' => mb_substr($e->getMessage(), 0, 300)]);
                $result['failed']++;
            }
        }

        $this->audit->log('notifications.reminders_sent', 'Recordatorios de pago enviados', null, $result, $actor);

        return $result;
    }
}
