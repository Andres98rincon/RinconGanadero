<?php

namespace App\Http\Controllers;

use App\Exports\AccountDataExport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * "Descargar todos mis datos": el administrador de la cuenta baja en un Excel toda la información de su
 * ganadería. Sigue disponible aunque la cuenta esté en solo lectura o suspendida (las rutas profile.* no se
 * bloquean por el plan), porque la información es del cliente.
 */
class AccountDataExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        abort_if($tenant === null, 404);

        activity('users')->causedBy($user)->performedOn($user)->event('data_exported')->log('Descargó todos los datos de la cuenta');

        $fileName = 'mis-datos-'.(Str::slug($tenant->name) ?: 'cuenta').'-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new AccountDataExport($tenant), $fileName, ExcelWriter::XLSX);
    }
}
