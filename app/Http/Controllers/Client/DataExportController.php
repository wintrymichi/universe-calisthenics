<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Clients\ClientDataExporter;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Il cliente scarica i propri dati: account, schede pubblicate e relativi allegati.
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request, ClientDataExporter $exporter, AuditLogger $audit): BinaryFileResponse
    {
        $user = $request->user();
        $audit->log('client.self_export', $user, $user->fullName(), $user);

        return $exporter->download($user, false);
    }
}
