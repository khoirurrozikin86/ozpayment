<?php

namespace App\Domain\Pembayarans\Queries;

use App\Models\Pelanggan;
use App\Models\Tagihan;
use App\Models\User;
use Illuminate\Support\Collection;

class AnnualPaymentReport
{
    public function rows(User $user, int $year, ?string $name = null): Collection
    {
        $start = "{$year}-01-01";
        $end = ($year + 1).'-01-01';

        $customers = Pelanggan::query()
            ->with([
                'server:id,lokasi',
                'paket:id,harga',
                'tagihans' => fn ($query) => $query
                    ->where(function ($invoices) use ($start, $end) {
                        $invoices->whereHas('pembayarans', fn ($payments) => $payments
                            ->where('paid_at', '>=', $start)->where('paid_at', '<', $end))
                            ->orWhere(fn ($legacy) => $legacy->where('status', 'lunas')
                                ->where('tgl_bayar', '>=', $start)->where('tgl_bayar', '<', $end)
                                ->doesntHave('pembayarans'));
                    })
                    ->with([
                        'user:id,name',
                        'pembayarans' => fn ($payments) => $payments
                            ->select('id', 'tagihan_id', 'amount', 'method', 'paid_at', 'user_id')
                            ->where('paid_at', '<', $end)
                            ->with('user:id,name')
                            ->orderBy('paid_at')
                            ->orderBy('id'),
                    ]),
            ])
            ->when(filled($name), fn ($query) => $query->where('nama', 'like', '%'.$name.'%'))
            ->orderBy('id_server')
            ->orderBy('alamat')
            ->orderBy('nama')
            ->orderBy('id');

        if (! $user->can('tagihans.view-all') && ! $user->hasRole('super_admin')) {
            if (! $user->server_id) {
                return collect();
            }

            $customers->where('id_server', $user->server_id);
        }

        return $customers->get()->map(function (Pelanggan $customer, int $index) use ($year) {
            $months = array_fill(1, 12, null);
            $lastPaidAt = null;

            foreach ($customer->tagihans as $invoice) {
                $invoiceMonths = [];

                foreach ($this->payments($invoice) as [$amount, $date, $method, $operator, $remaining]) {
                    if ($amount <= 0 || $date->year !== $year) {
                        continue;
                    }

                    $month = $date->month;
                    $detail = implode(' · ', [
                        filled($method) ? $method : 'Metode tidak tercatat',
                        (string) $date->day,
                        filled($operator) ? mb_substr($operator, 0, 6) : 'Penginput tidak tercatat',
                    ]);
                    $months[$month] ??= ['amount' => 0.0, 'details' => [], 'partial' => false];
                    $months[$month]['amount'] += $amount;
                    $months[$month]['details'][$date->toDateString().' '.$detail] = $detail;
                    $invoiceMonths[$month] = $remaining > 0;
                    $lastPaidAt = max($lastPaidAt, $date->toDateString());
                }

                foreach ($invoiceMonths as $month => $partial) {
                    $months[$month]['partial'] = $months[$month]['partial'] || $partial;
                }
            }

            foreach ($months as &$month) {
                if ($month !== null) {
                    $month['amount'] = round($month['amount'], 2);
                    ksort($month['details']);
                    $month['details'] = array_values($month['details']);
                }
            }
            unset($month);

            return [
                'number' => $index + 1,
                'name' => $customer->nama,
                'location' => filled($customer->alamat) ? $customer->alamat : $customer->server?->lokasi,
                'server' => $customer->server?->lokasi,
                'day' => $lastPaidAt ? (int) substr($lastPaidAt, 8, 2) : null,
                'fee' => $customer->paket?->harga === null ? null : (float) $customer->paket->harga,
                'months' => $months,
                'notes' => collect([$customer->remark2, $customer->remark3])->filter(filled(...))->implode(' / '),
            ];
        });
    }

    private function payments(Tagihan $invoice): iterable
    {
        $remaining = (float) $invoice->jumlah_tagihan;

        if ($invoice->pembayarans->isEmpty()) {
            yield [$remaining, $invoice->tgl_bayar, null, $invoice->user?->name, 0];

            return;
        }

        foreach ($invoice->pembayarans as $payment) {
            // Pembayaran kolektif lama bisa mencatat nominal gabungan pada tagihan pertama.
            $amount = min((float) $payment->amount, $remaining);
            $remaining = round($remaining - $amount, 2);

            yield [$amount, $payment->paid_at, $payment->method, $payment->user?->name, $remaining];
        }
    }
}
