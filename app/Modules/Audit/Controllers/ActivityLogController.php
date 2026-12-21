<?php

declare(strict_types=1);

namespace App\Modules\Audit\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Shared\Support\DataTable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $event = trim((string) $request->query('event', ''));

        $query = ActivityLog::query()
            ->with('user:id,name,email')
            ->when($event !== '', fn ($q) => $q->where('event', 'like', addcslashes($event, '\\%_').'%'));

        $logs = DataTable::paginate(
            $request,
            $query,
            searchable: ['event', 'description', 'ip_address'],
            sortable: ['id', 'event', 'created_at'],
            defaultSort: ['sort' => 'id', 'direction' => 'desc'],
        )->through(fn (ActivityLog $log) => [
            'id' => $log->id,
            'event' => $log->event,
            'description' => $log->description,
            'user' => $log->user ? ['name' => $log->user->name, 'email' => $log->user->email] : null,
            'ip_address' => $log->ip_address,
            'properties' => $log->properties,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Audit/Index', [
            'logs' => $logs,
            'filters' => [
                ...DataTable::state($request, 'id', 'desc'),
                'event' => $event,
            ],
            // Prefijos de evento para el filtro rápido.
            'eventGroups' => [
                ['value' => 'auth', 'label' => 'Autenticación'],
                ['value' => 'user', 'label' => 'Usuarios'],
                ['value' => 'role', 'label' => 'Roles y permisos'],
                ['value' => 'settings', 'label' => 'Configuración'],
            ],
        ]);
    }
}
