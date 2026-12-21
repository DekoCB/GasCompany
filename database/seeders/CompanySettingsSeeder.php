<?php

namespace Database\Seeders;

use App\Models\CompanySetting;
use Illuminate\Database\Seeder;

class CompanySettingsSeeder extends Seeder
{
    public function run(): void
    {
        if (CompanySetting::query()->exists()) {
            return;
        }

        // Razón social y RUC según la cotización N° 00001142. La dirección fiscal,
        // teléfono y correo se completan desde Configuración > Empresa.
        CompanySetting::create([
            'ruc' => '20415747986',
            'legal_name' => 'ENVASADORA ANDINA DE GAS COMPANY S.A.',
            'currency' => 'PEN',
        ]);
    }
}
