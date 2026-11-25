<?php

namespace App\Support\Reports;

use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Support\PaymentBalances;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * Informe de pagos. Los montos salen de payment_transactions con la MISMA lógica de
 * PaymentBalances que usa el estado de cuenta; los totales se calculan en la base de datos.
 * La fecha filtrada es payments.date: la del pago registrado (realizados) o la del cobro (pendientes).
 */
class PaymentsReport
{
    /** @param array{charge_id?: ?int, date_from?: ?string, date_to?: ?string, method?: ?string, status?: ?string} $filters */
    public function __construct(private array $filters)
    {
    }

    /** Pagos que cumplen los filtros (sin joins ni select: sirve para totales y subconsultas). */
    public function query(): Builder
    {
        $f = $this->filters;

        return Payment::query()
            ->when($f['charge_id'] ?? null, fn ($q, $v) => $q->where('payments.charge_id', $v))
            ->when($f['date_from'] ?? null, fn ($q, $v) => $q->whereDate('payments.date', '>=', $v))
            ->when($f['date_to'] ?? null, fn ($q, $v) => $q->whereDate('payments.date', '<=', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('payments.status', $v))
            ->when($f['method'] ?? null, fn ($q, $v) => $q->whereExists(
                fn ($sub) => $sub->select(DB::raw(1))->from('payment_transactions as m')
                    ->whereColumn('m.payment_id', 'payments.id')->where('m.method', $v)
            ));
    }

    /** Filas con afiliado, cobro, pagado, saldo y método (una sola consulta, sin N+1). */
    public function rowsQuery(): Builder
    {
        return PaymentBalances::withPaid(
            $this->query()
                ->join('members', 'members.id', '=', 'payments.member_id')
                ->join('people', 'people.ci', '=', 'members.person_id')
                ->join('charges', 'charges.id', '=', 'payments.charge_id')
                ->select([
                    'payments.id', 'payments.amount', 'payments.status', 'payments.date',
                    'people.ci', 'people.name', 'people.first_surname', 'people.second_surname',
                    'charges.name as charge_name',
                ])
                ->selectSub(
                    PaymentTransaction::query()->select('method')->whereColumn('payment_id', 'payments.id')->orderBy('id')->limit(1),
                    'method'
                )
        )
            ->orderBy('people.first_surname')->orderBy('people.second_surname')->orderBy('people.name')
            ->orderBy('payments.id');   // desempate único (necesario para paginar y para chunks)
    }

    public function paginate(int $perPage = 20)
    {
        return $this->rowsQuery()->paginate($perPage)->withQueryString()
            ->through(fn ($p) => $this->row($p));
    }

    /** @return LazyCollection<int, array> Todas las filas, por chunks (para exportar). */
    public function lazyRows(): LazyCollection
    {
        return $this->rowsQuery()->lazy(1000)->map(fn ($p) => $this->row($p));
    }

    /** @return array{count: int, charged: float, paid: float, balance: float} */
    public function totals(): array
    {
        return PaymentBalances::totals($this->query());
    }

    /**
     * Subtotal por método: lo cobrado en efectivo y por transferencia de los pagos filtrados.
     *
     * @return array{efectivo: array{count: int, total: float}, transferencia: array{count: int, total: float}}
     */
    public function byMethod(): array
    {
        $rows = PaymentTransaction::query()
            ->whereIn('payment_id', $this->query()->select('payments.id'))
            ->when($this->filters['method'] ?? null, fn ($q, $v) => $q->where('method', $v))
            ->groupBy('method')
            ->selectRaw('method, COUNT(*) as c, COALESCE(SUM(amount), 0) as total')
            ->get()->keyBy('method');

        return collect(['efectivo', 'transferencia'])->mapWithKeys(fn ($m) => [$m => [
            'count' => (int) ($rows[$m]->c ?? 0),
            'total' => round((float) ($rows[$m]->total ?? 0), 2),
        ]])->all();
    }

    private function row($p): array
    {
        $paid = round((float) $p->getRawOriginal('paid_amount'), 2);

        return [
            'id' => $p->id,
            'ci' => $p->ci,
            'member' => trim("{$p->first_surname} {$p->second_surname} {$p->name}"),
            'charge' => $p->charge_name,
            'amount' => round((float) $p->amount, 2),
            'paid' => $paid,
            'balance' => PaymentBalances::balance($p->amount, $paid),
            'status' => $p->status,
            'method' => $p->method,
            'date' => Carbon::parse($p->getRawOriginal('date'))->toDateString(),
        ];
    }
}
