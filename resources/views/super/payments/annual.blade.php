@extends('layouts.admin')
@section('title', 'Rekap Pembayaran Tahunan')

@section('breadcrumb')
    <nav aria-label="Breadcrumb" class="page-breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('super.payments.index') }}">Pembayaran</a></li>
            <li class="breadcrumb-item active" aria-current="page">Rekap Tahunan</li>
        </ol>
    </nav>
@endsection

@section('content')
    @php
        $rupiah = static fn ($amount) => $amount === null
            ? ''
            : number_format($amount, floor($amount) === $amount ? 0 : 2, ',', '.');
    @endphp

    <style>
        .annual-payment-month {
            width: 6rem;
            white-space: normal;
            overflow-wrap: anywhere;
        }
    </style>

    <div class="card">
        <div class="card-body">
            <h1 class="h4 mb-3">Rekap Pembayaran Tahunan</h1>
            <form action="{{ route('super.payments.annual') }}" method="GET" class="d-flex flex-wrap gap-2 align-items-center mb-3">
                <label for="year" class="form-label mb-0">Tahun</label>
                <input id="year" name="year" type="number" min="1901" max="2155" required
                    value="{{ old('year', $year) }}" class="form-control form-control-sm w-auto @error('year') is-invalid @enderror">
                <label for="customer-name" class="form-label mb-0">Nama pelanggan</label>
                <input id="customer-name" name="name" type="search" maxlength="255"
                    value="{{ old('name', $name) }}" class="form-control form-control-sm w-auto @error('name') is-invalid @enderror">
                <button class="btn btn-primary btn-sm" type="submit">Tampilkan</button>
                <button class="btn btn-outline-primary btn-sm ms-auto" type="submit" name="format" value="xlsx">Unduh Excel</button>
                @error('year')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </form>

            <div class="table-responsive border rounded">
                <table id="annual-payments-table" class="table table-bordered table-hover align-middle mb-0">
                    <caption class="px-3">
                        TGL adalah hari pembayaran terakhir pada tahun yang dipilih. JML adalah tarif paket saat ini.
                        Nominal dalam rupiah dan dikelompokkan menurut tanggal bayar.
                        Kuning menandakan masih ada sisa tagihan setelah pembayaran bulan tersebut. Hijau menandakan lunas.
                    </caption>
                    <thead class="text-center text-nowrap text-dark">
                        <tr style="background: #dce8f5">
                            <th scope="col" rowspan="2" class="align-middle">NO</th>
                            <th scope="col" rowspan="2" class="align-middle">NAMA</th>
                            <th scope="col" rowspan="2" class="align-middle">LOK</th>
                            <th scope="col" rowspan="2" class="align-middle">SERVER</th>
                            <th scope="col" rowspan="2" class="align-middle">TGL</th>
                            <th scope="col" rowspan="2" class="align-middle">JML</th>
                            <th scope="colgroup" colspan="12">BULAN / {{ $year }}</th>
                            <th scope="col" rowspan="2" class="align-middle">KET</th>
                        </tr>
                        <tr style="background: #2f508c" class="text-white">
                            @foreach ($months as $month)
                                <th scope="col">{{ $month }}</th>
                            @endforeach
                        </tr>
                        <tr class="table-light">
                            @foreach (['No', 'Nama', 'Lokasi', 'Server', 'Tanggal', 'Jumlah', ...array_map(fn ($month) => "Bulan $month", $months), 'Keterangan'] as $label)
                                <td class="px-2">
                                    <input type="search" class="form-control form-control-sm w-100" data-column-filter
                                        aria-label="Filter {{ $label }}" placeholder="Filter">
                                </td>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="text-nowrap">
                                <td class="text-center">{{ $row['number'] }}</td>
                                <th scope="row">{{ $row['name'] }}</th>
                                <td>{{ $row['location'] }}</td>
                                <td>{{ $row['server'] }}</td>
                                <td class="text-center" data-order="{{ $row['day'] ?? 0 }}">{{ $row['day'] }}</td>
                                <td class="text-end" data-order="{{ $row['fee'] ?? 0 }}">{{ $rupiah($row['fee']) }}</td>
                                @foreach ($months as $month)
                                    @php($payment = $row['months'][$month])
                                    <td data-order="{{ $payment['amount'] ?? 0 }}"
                                        @class(['text-end px-2', 'table-warning' => $payment['partial'] ?? false,
                                        'table-success' => $payment && ! $payment['partial']])>
                                        <div class="annual-payment-month">
                                            @if ($payment)
                                                <div class="fw-semibold">{{ $rupiah($payment['amount']) }}</div>
                                                @if ($payment['partial'])
                                                    <div class="small fw-semibold">Belum lunas</div>
                                                @endif
                                                @foreach ($payment['details'] as $detail)
                                                    <div class="small text-muted">{{ $detail }}</div>
                                                @endforeach
                                            @endif
                                        </div>
                                    </td>
                                @endforeach
                                <td class="text-wrap">{{ $row['notes'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="table-light fw-bold text-nowrap">
                        <tr>
                            <th scope="row" colspan="5">Total</th>
                            <td class="text-end" data-total-column="5">{{ $rupiah(round($rows->sum('fee'), 2)) }}</td>
                            @foreach ($months as $month)
                                <td class="text-end" data-total-column="{{ $loop->index + 6 }}">
                                    {{ $rupiah(round($rows->sum("months.$month.amount"), 2)) }}
                                </td>
                            @endforeach
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('vendor-styles')
    <link rel="stylesheet" href="{{ asset('vendor/nobleui/assets/vendors/datatables.net-bs5/dataTables.bootstrap5.css') }}">
@endpush

@push('scripts')
    <script>
        $(function () {
            const $report = $('#annual-payments-table');
            const table = $report.DataTable({
                dom: 't',
                paging: false,
                autoWidth: false,
                order: [],
                orderCellsTop: true,
                language: {
                    emptyTable: 'Tidak ada data pelanggan.',
                    zeroRecords: 'Tidak ada data yang cocok dengan filter.',
                },
            });

            $report.find('[data-column-filter]').each(function (index) {
                const column = table.column(index);
                $(this).on('input', function () {
                    column.search(this.value).draw();
                });
            });

            const rupiah = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
            table.on('draw', function () {
                $report.find('[data-total-column]').each(function () {
                    const cells = table.column(Number(this.dataset.totalColumn), { search: 'applied' }).nodes();
                    const total = cells.toArray().reduce((sum, cell) => sum + Number(cell.dataset.order), 0);
                    this.textContent = rupiah.format(total);
                });
            });
        });
    </script>
@endpush
