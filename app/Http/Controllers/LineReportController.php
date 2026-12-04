<?php

namespace App\Http\Controllers;

use App\Models\Line;
use App\Models\User;
use App\Support\LineView;
use App\Support\RouteDiagram;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Reporte PDF del detalle de una línea (lines.view en la ruta: secretario y admin). */
class LineReportController extends Controller
{
    public function show(Request $request, Line $line): Response
    {
        abort_unless($request->user()->can('lines.view'), 403);

        $data = self::data($line, $request->user());

        $pdf = Pdf::setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->loadView('pdf.line', $data)
            ->setPaper('a4');

        $filename = self::filename($data['line']['label'], now()->setTimezone('America/La_Paz')->format('Y-m-d'));

        $response = $request->boolean('download') ? $pdf->download($filename) : $pdf->stream($filename);

        return $response
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    /** Datos de la vista pdf.line (separados para poder inspeccionarlos sin generar el PDF). */
    public static function data(Line $line, User $user): array
    {
        $rep = LineView::load($line);
        $directions = LineView::directions($rep);

        foreach ($directions as $key => $direction) {
            if ($direction) {
                $directions[$key]['diagram'] = RouteDiagram::dataUri($direction['path'], $direction['stops'], $rep->color);
            }
        }

        $assigned = DB::table('line_member')
            ->whereIn('line_id', array_filter([$rep->id, $rep->pair_id]))
            ->where('status', 'aprobado')
            ->where('date', today()->toDateString())
            ->count();

        return [
            'union'       => config('sindicato.name'),
            'city'        => config('sindicato.city'),
            'line'        => [
                'label'  => $rep->label,
                // Identificador de cada sentido, solo cuando son distintos.
                'identifiers' => str_contains($rep->label, '/')
                    ? [$rep->direction => $rep->name, $rep->pair->direction => $rep->pair->name]
                    : [],
                'color'  => RouteDiagram::safeColor($rep->color),
                'active' => LineView::active($rep),
            ],
            'assigned'    => $assigned,
            'directions'  => $directions,
            'generatedAt' => now()->setTimezone('America/La_Paz')->format('d/m/Y H:i'),
            'generatedBy' => $user->name,
        ];
    }

    /** linea-A-AAAA-MM-DD.pdf, con el nombre reducido a caracteres seguros. */
    public static function filename(string $name, string $date): string
    {
        $safe = trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', Str::ascii($name)), '-');

        return 'linea-'.($safe !== '' ? $safe : 'sin-nombre')."-$date.pdf";
    }
}
