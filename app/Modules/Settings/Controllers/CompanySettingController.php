<?php

declare(strict_types=1);

namespace App\Modules\Settings\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Modules\Settings\Requests\UpdateCompanyRequest;
use App\Shared\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CompanySettingController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(): Response
    {
        $company = CompanySetting::current();

        return Inertia::render('Settings/Company', [
            'company' => $company->only([
                'ruc', 'legal_name', 'trade_name', 'fiscal_address', 'phone', 'email', 'website', 'currency',
            ]),
        ]);
    }

    public function update(UpdateCompanyRequest $request): RedirectResponse
    {
        $company = CompanySetting::current();

        DB::transaction(function () use ($request, $company): void {
            $company->fill($request->validated());
            $company->updated_by = $request->user()->id;
            $changed = array_values(array_diff(array_keys($company->getDirty()), ['updated_by']));
            $company->save();

            $this->audit->log('settings.company_updated', 'Actualizó los datos de la empresa', $company, [
                'changed_fields' => $changed,
            ]);
        });

        return back()->with('success', 'Datos de la empresa guardados.');
    }
}
