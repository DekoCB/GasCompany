<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Models\NotificationLog;
use App\Modules\Notifications\Services\ReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function __construct(private readonly ReminderService $reminders) {}

    public function index(): Response
    {
        $mailer = (string) config('mail.default');

        return Inertia::render('Notifications/Index', [
            'candidates' => array_map(fn (array $c) => collect($c)->except('installments')->all(), $this->reminders->candidates()),
            // Solo el nombre del transporte (nunca host, usuario ni clave).
            'mailer' => $mailer,
            'log' => NotificationLog::query()->with('customer:id,name')->latest('id')->limit(50)->get()->map(fn (NotificationLog $l) => [
                'id' => $l->id, 'time' => $l->created_at->toIso8601String(), 'customer' => $l->customer?->name, 'email' => $l->to_email,
                'status' => $l->status, 'amount' => $l->amount_due, 'count' => $l->installments_count, 'error' => $l->error,
            ]),
        ]);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customers' => ['nullable', 'array', 'max:500'],
            'customers.*' => ['integer', 'exists:customers,id'],
        ], [], ['customers' => 'clientes']);

        $r = $this->reminders->send(isset($data['customers']) ? array_map('intval', $data['customers']) : null, $request->user());

        $msg = "Recordatorios: {$r['sent']} enviados, {$r['failed']} fallidos, {$r['skipped']} omitidos.";

        return back()->with($r['failed'] > 0 ? 'error' : 'success', $msg);
    }
}
