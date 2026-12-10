<?php

namespace App\Domain\Pembayarans\Services;

use App\Domain\Pembayarans\DTOs\PaymentData;
use App\Domain\Pembayarans\Actions\{CreatePaymentAction, DeletePaymentAction};
use App\Models\Pembayaran;
use App\Models\Tagihan;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(
        protected CreatePaymentAction $create,
        protected DeletePaymentAction $delete,
    ) {}

    public function create(array $payload): Pembayaran
    {
        return ($this->create)(PaymentData::fromArray($payload));
    }

    /** @return array{payment_id: int, total: float} */
    public function payMultiple(array $payload): array
    {
        return DB::transaction(function () use ($payload) {
            $tagihans = Tagihan::forUser(auth()->user())
                ->whereIn('id', $payload['tagihan_ids'])
                ->where('status', 'belum')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($tagihans->count() !== count(array_unique($payload['tagihan_ids']))) {
                throw new \RuntimeException('Sebagian tagihan sudah lunas atau tidak tersedia untuk akun ini.');
            }

            $paymentId = null;
            $total = 0.0;
            $paidAt = $payload['paid_at'] ?? now()->toDateString();

            foreach ($tagihans as $tagihan) {
                $remaining = $tagihan->sisa_tagihan;
                if ($remaining <= 0) {
                    continue;
                }

                $payment = $this->create([
                    'tagihan_id' => $tagihan->id,
                    'amount' => $remaining,
                    'paid_at' => $paidAt,
                    'method' => $payload['method'],
                    'note' => $payload['note'] ?? 'Pembayaran kolektif',
                    'user_id' => auth()->id(),
                ]);
                $paymentId ??= $payment->id;
                $total += $remaining;
            }

            if ($paymentId === null) {
                throw new \RuntimeException('Tidak ada tagihan dengan sisa pembayaran.');
            }

            return ['payment_id' => $paymentId, 'total' => round($total, 2)];
        });
    }

    public function delete(Pembayaran $payment): void
    {
        ($this->delete)($payment);
    }
}
