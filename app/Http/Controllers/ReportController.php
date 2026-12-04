<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Http\Requests\ReportRequest;
use App\Models\Charge;
use App\Support\LineIdentifier;
use App\Support\Reports\AssignmentsReport;
use App\Support\Reports\MembersReport;
use App\Support\Reports\PaymentsReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Informes de la Directiva: solo reports.view (gerente; el admin no lo tiene). Cada ruta lleva el middleware
 * y aquí se repite con can() como segunda barrera. Los totales se calculan en la base de datos.
 */
class ReportController extends Controller
{
    private const FILTER_KEYS = [
        'payments' => ['charge_id', 'date_from', 'date_to', 'method', 'status'],
        'members' => ['member_status'],
        'assignments' => ['date_from', 'date_to', 'line'],
    ];

    public function index(ReportRequest $request): Response
    {
        $this->authorizeView($request);

        $filters = $request->filters();
        $tab = $filters['tab'] ?? 'payments';

        // Cada pestaña usa solo sus filtros; los valores por defecto se devuelven ya resueltos.
        $applied = array_intersect_key($filters, array_flip(self::FILTER_KEYS[$tab]));
        if ($tab === 'members') {
            $applied['member_status'] = (new MembersReport($applied))->status();
        } elseif ($tab === 'assignments') {
            $range = new AssignmentsReport($applied);
            $applied = ['date_from' => $range->from(), 'date_to' => $range->to()] + $applied;
        }

        $props = [
            'tab' => $tab,
            'filters' => $applied + ['tab' => $tab],
            // Solo se calcula la pestaña activa.
            'payments' => null, 'members' => null, 'assignments' => null,
        ];

        if ($tab === 'payments') {
            $report = new PaymentsReport($applied);
            $props['payments'] = [
                'rows' => $report->paginate()->appends($applied + ['tab' => $tab]),
                'totals' => $report->totals(),
                'by_method' => $report->byMethod(),
                'charges' => Charge::orderBy('name')->get(['id', 'name']),
            ];
        } elseif ($tab === 'members') {
            $report = new MembersReport($applied);
            $props['members'] = [
                'rows' => $report->paginate()->appends($applied + ['tab' => $tab]),
                'totals' => $report->totals(),
                'status' => $report->status(),
            ];
        } else {
            $report = new AssignmentsReport($applied);
            $props['assignments'] = [
                'from' => $report->from(),
                'to' => $report->to(),
                'by_line' => $report->byLine(),
                'by_day' => $report->byDay(),
                'totals' => $report->totals(),
                'rows' => $report->paginate()->appends($applied + ['tab' => $tab]),
                'lines' => LineIdentifier::options(),
            ];
        }

        return Inertia::render('Reports/Index', $props);
    }

    public function exportPayments(ReportRequest $request): BinaryFileResponse
    {
        $this->authorizeView($request);

        $report = new PaymentsReport($request->filters());
        $totals = $report->totals();
        $byMethod = $report->byMethod();

        $columns = [
            ['key' => 'ci', 'heading' => 'CI', 'type' => 'text', 'width' => 14],
            ['key' => 'member', 'heading' => 'Afiliado', 'type' => 'text', 'width' => 36],
            ['key' => 'charge', 'heading' => 'Cobro', 'type' => 'text', 'width' => 28],
            ['key' => 'amount', 'heading' => 'Monto (Bs)', 'type' => 'money', 'width' => 14],
            ['key' => 'paid', 'heading' => 'Pagado (Bs)', 'type' => 'money', 'width' => 14],
            ['key' => 'balance', 'heading' => 'Saldo (Bs)', 'type' => 'money', 'width' => 14],
            ['key' => 'status', 'heading' => 'Estado', 'type' => 'text', 'width' => 12],
            ['key' => 'method', 'heading' => 'Método', 'type' => 'text', 'width' => 15],
            ['key' => 'date', 'heading' => 'Fecha', 'type' => 'date', 'width' => 12],
        ];

        return $this->download('pagos', new ReportExport('Pagos', $columns, $report->lazyRows(), [
            ['member' => 'TOTAL', 'amount' => $totals['charged'], 'paid' => $totals['paid'], 'balance' => $totals['balance']],
            ['member' => 'Subtotal efectivo', 'paid' => $byMethod['efectivo']['total']],
            ['member' => 'Subtotal transferencia', 'paid' => $byMethod['transferencia']['total']],
        ]));
    }

    public function exportMembers(ReportRequest $request): BinaryFileResponse
    {
        $this->authorizeView($request);

        $report = new MembersReport($request->filters());
        $totals = $report->totals();

        $columns = [
            ['key' => 'ci', 'heading' => 'CI', 'type' => 'text', 'width' => 14],
            ['key' => 'member', 'heading' => 'Afiliado', 'type' => 'text', 'width' => 36],
            ['key' => 'phone', 'heading' => 'Teléfono', 'type' => 'text', 'width' => 14],
            ['key' => 'status', 'heading' => 'Estado', 'type' => 'text', 'width' => 12],
            ['key' => 'affiliation_date', 'heading' => 'Fecha de afiliación', 'type' => 'date', 'width' => 18],
            ['key' => 'license', 'heading' => 'Licencia', 'type' => 'text', 'width' => 16],
            ['key' => 'license_expiration', 'heading' => 'Vencimiento de licencia', 'type' => 'date', 'width' => 22],
            ['key' => 'vehicles', 'heading' => 'Vehículos', 'type' => 'int', 'width' => 11],
        ];

        return $this->download('afiliados', new ReportExport('Afiliados', $columns, $report->lazyRows(), [
            ['member' => 'TOTAL: '.$totals['members'].' afiliados', 'vehicles' => $totals['vehicles']],
        ]));
    }

    public function exportAssignments(ReportRequest $request): BinaryFileResponse
    {
        $this->authorizeView($request);

        $report = new AssignmentsReport($request->filters());
        $totals = $report->totals();

        $columns = [
            ['key' => 'date', 'heading' => 'Fecha', 'type' => 'date', 'width' => 12],
            ['key' => 'ci', 'heading' => 'CI', 'type' => 'text', 'width' => 14],
            ['key' => 'member', 'heading' => 'Afiliado', 'type' => 'text', 'width' => 36],
            ['key' => 'line', 'heading' => 'Línea', 'type' => 'text', 'width' => 16],
        ];

        return $this->download('asignaciones', new ReportExport('Asignaciones', $columns, $report->lazyRows(), [
            ['member' => 'TOTAL: '.$totals['assignments'].' asignaciones'],
        ]));
    }

    private function download(string $name, ReportExport $export): BinaryFileResponse
    {
        return Excel::download($export, "informe-$name-".today()->toDateString().'.xlsx', null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless($request->user()?->can('reports.view'), 403);
    }
}
