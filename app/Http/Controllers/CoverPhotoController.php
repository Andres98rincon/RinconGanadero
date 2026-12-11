<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCoverPhotoRequest;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Foto de portada del panel: cada cuenta pone la de su finca o su ganado en lugar de la foto de la plataforma.
 */
class CoverPhotoController extends Controller
{
    public function update(UpdateCoverPhotoRequest $request): RedirectResponse
    {
        $tenant = $this->tenantOf($request);
        $tenant->addMediaFromRequest('photo')->toMediaCollection('cover-photo');

        activity('tenants')
            ->causedBy($request->user())
            ->performedOn($tenant)
            ->event('cover_photo_updated')
            ->log('Cambió la foto de portada del panel');

        return back()->with('success', 'Listo, la foto de portada se cambió.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $tenant = $this->tenantOf($request);
        $tenant->clearMediaCollection('cover-photo');

        activity('tenants')
            ->causedBy($request->user())
            ->performedOn($tenant)
            ->event('cover_photo_removed')
            ->log('Quitó la foto de portada del panel');

        return back()->with('success', 'Se quitó tu foto y volvió la foto de siempre.');
    }

    private function tenantOf(Request $request): Tenant
    {
        $tenant = $request->user()->tenant;
        abort_if($tenant === null, 404, 'Esta cuenta no tiene una foto de portada propia.');

        return $tenant;
    }
}
