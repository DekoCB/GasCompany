<?php

declare(strict_types=1);

namespace App\Modules\Users\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Users\Requests\StoreUserRequest;
use App\Modules\Users\Requests\UpdateUserRequest;
use App\Modules\Users\Services\UserService;
use App\Shared\Enums\RoleName;
use App\Shared\Support\DataTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function index(Request $request): Response
    {
        $status = $request->query('status');
        $role = (string) $request->query('role', '');

        $query = User::query()
            ->with('roles:id,name')
            ->when($status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when(
                in_array($role, RoleName::values(), true),
                fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $role)),
            );

        $users = DataTable::paginate(
            $request,
            $query,
            searchable: ['name', 'email', 'phone'],
            sortable: ['name', 'email', 'is_active', 'last_login_at', 'created_at'],
            defaultSort: ['sort' => 'name', 'direction' => 'asc'],
        )->through(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_active' => $user->is_active,
            'is_superadmin' => $user->isSuperadmin(),
            'roles' => $user->roles->map(fn ($r) => RoleName::tryFrom($r->name)?->label() ?? $r->name)->values(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
        ]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => [
                ...DataTable::state($request, 'name', 'asc'),
                'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
                'role' => in_array($role, RoleName::values(), true) ? $role : '',
            ],
            'roleOptions' => $this->roleOptions($request->user()),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Users/Form', [
            'user' => null,
            'roleOptions' => $this->roleOptions($request->user()),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $user = $this->users->create($request->validated(), $request->validated('roles'), $request->user());

        return redirect()->route('users.index')->with('success', "Usuario {$user->name} creado.");
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render('Users/Form', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'is_active' => $user->is_active,
                'roles' => $user->getRoleNames()->values(),
            ],
            'roleOptions' => $this->roleOptions($request->user()),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->users->update($user, $request->validated(), $request->validated('roles'), $request->user());

        return redirect()->route('users.index')->with('success', "Usuario {$user->name} actualizado.");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('toggleActive', $user);

        $this->users->setActive($user, ! $user->is_active, $request->user());

        return back()->with('success', $user->is_active ? 'Usuario activado.' : 'Usuario desactivado.');
    }

    /**
     * Roles que el usuario actual puede asignar (solo un superadmin asigna superadmin).
     *
     * @return list<array{value: string, label: string}>
     */
    private function roleOptions(User $actor): array
    {
        return collect(RoleName::cases())
            ->reject(fn (RoleName $r) => $r->isSuperadmin() && ! $actor->isSuperadmin())
            ->map(fn (RoleName $r) => ['value' => $r->value, 'label' => $r->label()])
            ->values()
            ->all();
    }
}
