<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Pembayarans\Queries\PaymentLookupQuery;
use App\Domain\Pembayarans\Queries\PaymentTableQuery;
use App\Http\Controllers\Controller;
use App\Models\Server;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CashierController extends Controller
{
    public function __invoke(Request $request, PaymentLookupQuery $lookup, PaymentTableQuery $payments): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'tab' => ['nullable', 'in:payments,recap'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $keyword = trim($filters['q'] ?? '');
        $tab = $filters['tab'] ?? 'payments';
        $today = now('Asia/Jakarta')->toDateString();
        $date = $filters['date'] ?? $today;
        $user = $request->user();
        $customers = $tab === 'payments' ? $lookup->pelangganBuilder($keyword)->get() : collect();
        $invoices = $lookup->tagihansByPelanggan($customers->pluck('id_pelanggan')->all());

        Inertia::setRootView('cashier');

        return Inertia::render('Cashier', [
            'keyword' => $keyword,
            'tab' => $tab,
            'today' => $today,
            'date' => $date,
            'summary' => fn () => $this->paymentSummary($payments, $today),
            'recap' => fn () => $tab === 'recap' ? $payments->builder()
                ->whereDate('pembayarans.paid_at', $date)
                ->orderByDesc('pembayarans.id')
                ->paginate(12)->withQueryString()
                ->through(fn ($payment) => [
                    'id' => $payment->id,
                    'name' => $payment->nama_pelanggan,
                    'customerId' => $payment->id_pelanggan,
                    'invoice' => $payment->no_tagihan,
                    'amount' => (float) $payment->amount,
                    'method' => $payment->method,
                    'cashier' => $payment->user_name,
                ]) : null,
            'cashier' => $user->name,
            'server' => Server::whereKey($user->server_id)->value('lokasi'),
            'customers' => $customers->map(fn ($customer) => [
                'id' => $customer->id_pelanggan,
                'name' => $customer->nama,
                'hasInvoices' => $invoices->get($customer->id_pelanggan, collect())->isNotEmpty(),
                'invoices' => $invoices->get($customer->id_pelanggan, collect())
                    ->filter(fn ($invoice) => $invoice->status === 'belum' && $invoice->sisa_tagihan > 0)
                    ->map(fn ($invoice) => [
                        'id' => $invoice->id,
                        'number' => $invoice->no_tagihan,
                        'period' => trim($invoice->nama_bulan . ' ' . $invoice->tahun),
                        'balance' => $invoice->sisa_tagihan,
                    ])->values(),
            ]),
            'urls' => [
                'search' => route('super.cashier', absolute: false),
                'pay' => route('super.payments.bulk', absolute: false),
                'logout' => route('logout', absolute: false),
            ],
        ]);
    }

    private function paymentSummary(PaymentTableQuery $payments, string $date): array
    {
        $summary = $payments->builder()->whereDate('pembayarans.paid_at', $date)
            ->select([])->selectRaw('COUNT(*) as transactions, COALESCE(SUM(pembayarans.amount), 0) as total')
            ->first();

        return ['count' => (int) $summary->transactions, 'total' => (float) $summary->total];
    }
}
