<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Datos del emisor de las facturas e instrucciones de pago que ven los clientes.
 */
class PlatformSettingsController extends Controller
{
    public function edit(): View
    {
        return view('platform.settings', ['fields' => PlatformSetting::FIELDS, 'values' => PlatformSetting::values()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'issuer_name' => ['nullable', 'string', 'max:150'],
            'issuer_tax_id' => ['nullable', 'string', 'max:40'],
            'issuer_email' => ['nullable', 'email', 'max:150'],
            'issuer_phone' => ['nullable', 'string', 'max:40'],
            'issuer_address' => ['nullable', 'string', 'max:200'],
            'payment_instructions' => ['nullable', 'string', 'max:2000'],
            'invoice_footer' => ['nullable', 'string', 'max:1000'],
        ]);

        PlatformSetting::store($validated);

        return to_route('platform.settings.edit')->with('success', 'La configuración se guardó.');
    }
}
