<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Pelanggan;
use App\Models\Tagihan;
use App\Models\Pembayaran;
use App\Models\Server;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    // app/Http/Controllers/Super/DashboardController.php

    public function index(Request $r)
    {
        $user = $r->user();
        $canViewAll = $user->can('tagihans.view-all') || $user->hasRole('super_admin');
        $servers = Server::query()
            ->whereNotIn(DB::raw('UPPER(TRIM(lokasi))'), ['BREYON', 'TLOGO', 'PABELAN'])
            ->when(! $canViewAll,
                fn ($query) => $query->where('servers.id', $user->server_id));

        $serverIds = (clone $servers)->select('servers.id');
        $visibleInvoices = fn ($query) => $query->whereHas('pelanggan',
            fn ($customer) => $customer->whereIn('id_server', $serverIds));
        $tagihanQ = $visibleInvoices(Tagihan::query());
        $pembayaranQ = Pembayaran::query()->whereHas('tagihan', $visibleInvoices);

        // ====== 1) DETEKSI PERIODE AKTIF ======
        $today      = now();
        $bulanStr   = $today->format('m');            // "01" .. "12"
        $tahun      = (int) $today->format('Y');
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd   = $today->copy()->endOfMonth();

        // Cek apakah ada tagihan di bulan berjalan
        $hasTagihanThisMonth = (clone $tagihanQ)
            ->where('tahun', $tahun)
            ->where('id_bulan', $bulanStr)
            ->exists();

        // Jika kosong, fallback ke periode terakhir yang ada datanya
        if (!$hasTagihanThisMonth) {
            $lastPeriod = (clone $tagihanQ)
                ->select('tahun', 'id_bulan')
                ->orderBy('tahun', 'desc')
                ->orderBy('id_bulan', 'desc') // id_bulan CHAR "01".."12" aman diurut desc
                ->first();

            if ($lastPeriod) {
                $tahun    = (int) $lastPeriod->tahun;
                $bulanStr = $lastPeriod->id_bulan;
                // (jangan ubah $monthStart/$monthEnd untuk "Paid Bulan Ini", biarkan tetap bulan berjalan)
            }
        }

        $totalUsers = User::whereIn('server_id', $serverIds)->count();
        $pelangganByLokasi = Pelanggan::query()
            ->join('servers', 'servers.id', '=', 'pelanggans.id_server')
            ->whereIn('pelanggans.id_server', $serverIds)
            ->selectRaw('servers.id, servers.lokasi AS name, COUNT(*) AS total')
            ->groupBy('servers.id', 'servers.lokasi')
            ->orderByDesc('total')
            ->get();
        $totalPelanggan = (int) $pelangganByLokasi->sum('total');

        // Tagihan periode aktif (bulan berjalan ATAU fallback periode terakhir)
        $tagihanAmountThisPeriod = (float) (clone $tagihanQ)
            ->where('tahun', $tahun)
            ->where('id_bulan', $bulanStr)
            ->sum('jumlah_tagihan');

        // Dibayar Bulan Ini (tetap bulan berjalan, bukan periode fallback)
        $paidAmountThisMonth = (float) (clone $pembayaranQ)
            ->whereBetween('paid_at', [$monthStart, $monthEnd])
            ->sum('amount');

        // Outstanding total
        $scopedTagihanSub = (clone $tagihanQ)->select('tagihans.id', 'tagihans.jumlah_tagihan');
        $outstandingTotal = (float) DB::query()
            ->fromSub($scopedTagihanSub, 't')
            ->leftJoinSub(
                Pembayaran::select('tagihan_id', DB::raw('SUM(amount) AS total_paid'))->groupBy('tagihan_id'),
                'tp',
                'tp.tagihan_id',
                '=',
                't.id'
            )
            ->selectRaw('COALESCE(SUM(t.jumlah_tagihan - COALESCE(tp.total_paid, 0)), 0) AS ar_total')
            ->value('ar_total');

        // Lunas/Belum untuk periode aktif (biar nyambung dengan kartu "Tagihan Periode Ini")
        $paidCountThisPeriod = (clone $tagihanQ)
            ->where('tahun', $tahun)->where('id_bulan', $bulanStr)
            ->where('status', 'lunas')->count();

        $unpaidCountThisPeriod = (clone $tagihanQ)
            ->where('tahun', $tahun)->where('id_bulan', $bulanStr)
            ->where('status', 'belum')->count();

        $periodStart = $today->copy()->setDate($tahun, (int) $bulanStr, 1)->startOfDay();
        $metrics = [
            'users'                   => $totalUsers,
            'pelanggans'              => $totalPelanggan,
            'tagihan_amount_period'   => $tagihanAmountThisPeriod, // note: period aktif (mungkin fallback)
            'paid_amount_month'       => $paidAmountThisMonth,     // bulan berjalan
            'outstanding_total'       => $outstandingTotal,
            'paid_count_period'       => $paidCountThisPeriod,
            'unpaid_count_period'     => $unpaidCountThisPeriod,
            'active_period_label'     => $periodStart->isoFormat('MMM Y'),
            'active_period_bulan'     => $bulanStr,
            'active_period_tahun'     => $tahun,
            'is_fallback_period'      => !$hasTagihanThisMonth,
        ];

        // ====== 3) TREN 6 BULAN (pakai bulan berjalan kebelakang, tetap terscope)
        $trend = collect(range(5, 0))->map(function ($i) use ($tagihanQ, $pembayaranQ) {
            $d        = now()->subMonths($i);
            $bulanStr = $d->format('m');
            $tahun    = (int) $d->format('Y');

            $tagihan = (float) (clone $tagihanQ)
                ->where('tahun', $tahun)->where('id_bulan', $bulanStr)
                ->sum('jumlah_tagihan');

            $paid = (float) (clone $pembayaranQ)
                ->whereBetween('paid_at', [$d->copy()->startOfMonth(), $d->copy()->endOfMonth()])
                ->sum('amount');

            return [
                'label'   => $d->format('M Y'),
                'tagihan' => $tagihan,
                'paid'    => $paid,
            ];
        })->values();

        // ====== 4) RECENT PAYMENTS (scope)
        $recentPayments = (clone $pembayaranQ)
            ->with([
                'tagihan:id,no_tagihan,id_pelanggan',
                'tagihan.pelanggan:id_pelanggan,nama',
                'user:id,name',
            ])
            ->latest('paid_at')
            ->limit(8)
            ->get(['id', 'amount', 'method', 'ref_no', 'paid_at', 'tagihan_id', 'user_id']);

        // ====== 5) TOP PIUTANG (scope)
        $topAr = (clone $tagihanQ)
            ->where('status', 'belum')
            ->with(['pelanggan:id_pelanggan,nama'])
            ->withSum('pembayarans as total_paid', 'amount')
            ->get(['id', 'no_tagihan', 'id_pelanggan', 'jumlah_tagihan'])
            ->map(function ($t) {
                $paid = (float) ($t->total_paid ?? 0);
                return (object) [
                    'id'         => $t->id,
                    'no_tagihan' => $t->no_tagihan,
                    'pelanggan'  => $t->pelanggan?->nama,
                    'sisa'       => max(0, (float)$t->jumlah_tagihan - $paid),
                ];
            })
            ->sortByDesc('sisa')
            ->take(5)
            ->values();

        $revenuePeriod = null;
        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            $additions = [
                'NAMAR' => 2575000,
                'BREYON' => 875000,
                'TLOGO' => 525000,
                'PABELAN' => 1200000,
                'DEREKAN' => 1000000,
                'WINET' => 600000,
            ];
            $expenses = [
                'MyRep Doplang 1' => 450000,
                'MyRep Doplang 2' => 450000,
                'ASRI' => 600000,
                'MyRep Lemi' => 450000,
                'Indibis Lemi' => 660000,
            ];
            $revenuePeriod = [
                'period_total' => $tagihanAmountThisPeriod,
                'additions' => $additions,
                'expenses' => $expenses,
                'total' => $tagihanAmountThisPeriod + array_sum($additions) - array_sum($expenses),
            ];
        }

        return view('super.dashboard', compact('metrics', 'trend', 'recentPayments', 'topAr', 'pelangganByLokasi', 'revenuePeriod'));
    }
}
