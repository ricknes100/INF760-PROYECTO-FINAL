<?php

namespace App\Http\Controllers;

use App\Exports\PadronTemplateExport;
use App\Http\Requests\ImportMembersRequest;
use App\Support\PadronImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * Importación del padrón desde Excel (members.create: secretario y admin). El archivo se procesa
 * directamente desde el temporal de PHP (nunca se guarda en el disco público ni en ningún otro).
 */
class ImportController extends Controller
{
    public function template(Request $request): BinaryFileResponse
    {
        $this->authorizeImport($request);

        return Excel::download(new PadronTemplateExport, 'plantilla-padron.xlsx', null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(ImportMembersRequest $request, PadronImporter $importer): JsonResponse
    {
        $this->authorizeImport($request);

        $path = $request->file('file')->getRealPath();

        // Además del tipo MIME: un .xlsx real es un ZIP con xl/workbook.xml.
        $zip = new ZipArchive;
        $isXlsx = $zip->open($path) === true && $zip->locateName('xl/workbook.xml') !== false;
        $zip->close();

        if (! $isXlsx) {
            return response()->json([
                'message' => 'El contenido del archivo no es un Excel .xlsx válido.',
                'errors' => ['file' => ['El contenido del archivo no es un Excel .xlsx válido.']],
            ], 422);
        }

        // 1) Se valida TODO el archivo. Si hay errores no se escribe nada.
        $result = $importer->analyze($path);

        if ($result['error_count'] > 0) {
            $shown = count($result['errors']);
            $total = $result['error_count'];

            return response()->json([
                'message' => $total === 1
                    ? 'El archivo tiene 1 error. No se importó nada.'
                    : "El archivo tiene {$total} errores. No se importó nada.",
                'import_errors' => $result['errors'],
                'error_count' => $total,
                'truncated' => $total > $shown,
            ], 422);
        }

        if ($result['rows'] === 0) {
            return response()->json(['message' => 'El archivo no tiene filas de datos.'], 422);
        }

        // 2) Todo válido: se importa en una sola transacción.
        try {
            $summary = $importer->import($result['groups']);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'No se pudo importar el padrón. No se guardó nada; inténtelo de nuevo.'], 500);
        }

        return response()->json([
            'message' => "Padrón importado: {$summary['members']} afiliados y {$summary['vehicles']} vehículos.",
            'summary' => $summary,
        ]);
    }

    private function authorizeImport(Request $request): void
    {
        abort_unless($request->user()?->can('members.create'), 403);
    }
}
