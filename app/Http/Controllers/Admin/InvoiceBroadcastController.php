<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Tagihans\Queries\TagihanTableQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class InvoiceBroadcastController extends Controller
{
    public function preview(Request $request, TagihanTableQuery $query)
    {
        $recipients = $this->recipients($request, $query);
        $automatic = $this->configured() && $request->user()->can('tagihans.update');

        return response()->json([
            'html' => view('super.tagihans.partials.broadcast-recipients', compact('recipients', 'automatic'))->render(),
        ]);
    }

    public function send(Request $request, TagihanTableQuery $query)
    {
        abort_unless($this->configured(), 503, 'WhatsApp Business belum dikonfigurasi.');

        $recipients = $this->recipients($request, $query);
        abort_unless($recipients->count() === 1 && $recipients->first()['phone'], 422,
            'Tagihan sudah lunas atau nomor WhatsApp tidak tersedia.');
        $recipient = $recipients->first();
        $settings = config('services.whatsapp');

        try {
            $response = Http::withToken($settings['token'])->acceptJson()->timeout(12)->post(
                "https://graph.facebook.com/{$settings['version']}/{$settings['phone_number_id']}/messages",
                [
                    'messaging_product' => 'whatsapp',
                    'to' => $recipient['phone'],
                    'type' => 'template',
                    'template' => [
                        'name' => $settings['template'],
                        'language' => ['code' => 'id'],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => array_map(
                                fn (string $value) => ['type' => 'text', 'text' => $value],
                                [$recipient['name'], $recipient['invoices'], $recipient['total']],
                            ),
                        ]],
                    ],
                ],
            );
        } catch (ConnectionException) {
            abort(504, 'Status pengiriman belum diketahui. Periksa WhatsApp sebelum mengirim ulang.');
        }

        abort_unless($response->successful() && $response->json('messages.0.id'), 502,
            'WhatsApp belum menerima pesan. Periksa konfigurasi dan status template.');
        return response()->json(['message' => 'Pesan diterima WhatsApp untuk diproses.']);
    }

    private function recipients(Request $request, TagihanTableQuery $query): Collection
    {
        $data = $request->validate([
            'tagihan_ids' => ['required', 'array', 'min:1'],
            'tagihan_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        return $query->builder()
            ->whereIn('tagihans.id', $data['tagihan_ids'])
            ->where('tagihans.status', 'belum')
            ->addSelect('pelanggans.no_hp')
            ->orderBy('tagihans.tahun')
            ->orderBy('tagihans.id_bulan')
            ->get()
            ->filter(fn ($invoice) => $invoice->sisa_tagihan > 0)
            ->groupBy('id_pelanggan')
            ->map(function (Collection $invoices) {
                $customer = $invoices->first();
                $name = trim(preg_replace('/\s+/', ' ', $customer->nama_pelanggan));
                $phone = $this->phone($customer->no_hp);
                $numbers = $invoices->pluck('no_tagihan')->implode(', ');
                $total = $invoices->sum('sisa_tagihan');
                $formatted = 'Rp'.number_format($total, round($total, 0) == $total ? 0 : 2, ',', '.');
                $message = "Halo {$name}, sisa tagihan internet Anda untuk nomor {$numbers} adalah {$formatted}. Mohon lakukan pembayaran. Terima kasih.";

                return [
                    'name' => $name,
                    'phone' => $phone,
                    'ids' => $invoices->pluck('id')->all(),
                    'invoices' => $numbers,
                    'total' => $formatted,
                    'message' => $message,
                ];
            });
    }

    private function phone(?string $number): ?string
    {
        $phone = preg_replace('/[\s()+.-]/', '', $number ?? '');
        $phone = match (true) {
            str_starts_with($phone, '08') => '62'.substr($phone, 1),
            str_starts_with($phone, '8') => '62'.$phone,
            default => $phone,
        };

        return preg_match('/^628\d{7,12}$/D', $phone) ? $phone : null;
    }

    private function configured(): bool
    {
        $settings = config('services.whatsapp');

        return filled($settings['token']) && filled($settings['template'])
            && preg_match('/^v\d+\.\d+$/D', $settings['version'] ?? '')
            && ctype_digit($settings['phone_number_id'] ?? '');
    }
}
