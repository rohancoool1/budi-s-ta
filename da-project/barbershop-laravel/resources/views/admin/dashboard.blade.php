@extends('admin.layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div class="mb-9 flex flex-col justify-between gap-5 md:flex-row md:items-end">
        <div>
            <p class="text-[9px] font-black uppercase tracking-[.2em] text-orange">Ringkasan operasional</p>
            <h1 class="mt-2 font-display text-5xl tracking-[-.045em] sm:text-6xl">Halo, {{ str(auth()->user()->name)->before(' ') }}.</h1>
            <p class="mt-3 text-sm text-muted">Berikut kondisi terbaru bisnis barbershop Anda.</p>
        </div>
        <p class="text-[9px] font-black uppercase tracking-[.13em] text-muted">{{ now()->translatedFormat('l, d F Y') }}</p>
    </div>

    <div data-live-region="dashboard-no-show-alert">
    @if ($overdueBookings->isNotEmpty())
        <section class="mb-8 border-2 border-orange bg-orange/10" role="alert">
            <div class="flex flex-col justify-between gap-3 border-b border-orange/30 p-5 sm:flex-row sm:items-center">
                <div>
                    <p class="text-[9px] font-black uppercase tracking-[.15em] text-orange">Perlu tindak lanjut · {{ $overdueBookingCount }} booking</p>
                    <h2 class="mt-1 font-display text-2xl">Waktu toleransi booking sudah lewat</h2>
                    <p class="mt-2 text-xs leading-5 text-muted">Perbarui status: tandai selesai jika layanan sudah dilakukan. Jika pelanggan tidak datang, hubungi pelanggan lalu batalkan booking. Booking yang sudah DP atau lunas harus direfund terlebih dahulu.</p>
                </div>
                <a class="shrink-0 border border-ink bg-ink px-4 py-3 text-center text-[8px] font-black uppercase tracking-[.1em] text-white" href="{{ route('admin.resources.index', ['resource' => 'orders', 'tab' => 'booking']) }}">Kelola booking →</a>
            </div>
            <div class="divide-y divide-orange/20 md:grid md:grid-cols-2 md:divide-y-0">
                @foreach ($overdueBookings as $booking)
                    <a href="{{ route('admin.resources.edit', ['resource' => 'bookings', 'record' => $booking]) }}" class="flex items-center justify-between gap-4 border-b border-orange/20 p-5 hover:bg-orange/10 md:odd:border-r">
                        <div>
                            <p class="text-sm font-bold">{{ $booking->name }}</p>
                            <p class="mt-1 text-[10px] text-muted">{{ $booking->starts_at?->translatedFormat('d M Y, H:i') }} · {{ $booking->service?->name ?? $booking->service_id }} · {{ $booking->barber?->name ?? $booking->artist_id }}</p>
                        </div>
                        <span class="shrink-0 border border-orange/40 bg-paper px-2 py-1 text-[8px] font-black uppercase tracking-[.1em] text-orange">{{ $booking->workflow_label }} · Tindak lanjuti</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
    </div>

    <section data-live-region="dashboard-metrics" class="grid gap-px border border-ink/15 bg-ink/15 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($metrics as $metric)
            <a href="{{ route('admin.resources.index', array_merge(['resource' => $metric['resource']], $metric['query'] ?? [])) }}" class="group bg-paper p-6 transition hover:bg-cream">
                <div class="flex items-start justify-between">
                    <p class="text-[9px] font-black uppercase tracking-[.14em] text-muted">{{ $metric['label'] }}</p>
                    <span class="text-orange transition group-hover:translate-x-1">→</span>
                </div>
                <p class="mt-8 font-display {{ ($metric['format'] ?? null) === 'money' ? 'text-3xl' : 'text-6xl' }} tracking-[-.06em]">{{ ($metric['format'] ?? null) === 'money' ? 'Rp '.number_format($metric['value'], 0, ',', '.') : str_pad($metric['value'], 2, '0', STR_PAD_LEFT) }}</p>
            </a>
        @endforeach
    </section>

    {{-- Outside live regions so a refresh cannot discard an unfinished filter. --}}
    <form id="dashboard-chart-filters" method="GET" action="{{ route('admin.dashboard') }}" class="mt-8 border border-ink/15 bg-paper p-5">
        <h2 class="font-display text-2xl">Grafik transaksi</h2>
        @foreach (['transaction_q', 'transaction_source', 'transaction_payment', 'transaction_sort', 'transaction_direction'] as $key)
            @if (is_string(request($key)) && request($key) !== '')
                <input type="hidden" name="{{ $key }}" value="{{ request($key) }}">
            @endif
        @endforeach
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div>
                <label for="chart-date" class="field-label mb-2">Tanggal</label>
                <input id="chart-date" name="chart_date" type="date" min="1900-01-01" max="9998-12-31" class="form-control" value="{{ old('chart_date', $chartFilters['date']) }}" required>
                @error('chart_date')<p class="mt-2 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="chart-period" class="field-label mb-2">Periode</label>
                <select id="chart-period" name="chart_period" class="form-control">
                    @foreach (['day' => 'Berdasarkan hari', 'month' => 'Berdasarkan bulan', 'year' => 'Berdasarkan tahun'] as $value => $label)
                        <option value="{{ $value }}" @selected($chartFilters['period'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('chart_period')<p class="mt-2 text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-4">
            <button class="btn-primary" type="submit">Tampilkan grafik <span>→</span></button>
            <a class="link-button" href="{{ route('admin.dashboard', ['chart_date' => today()->toDateString(), 'chart_period' => 'day']) }}">Hari ini</a>
            <a class="link-button" href="{{ route('admin.dashboard') }}">Bulan ini</a>
        </div>
        <p class="mt-3 text-xs leading-6 text-muted">Filter ini berlaku untuk kedua grafik. Kartu ringkasan dan daftar transaksi terbaru tetap memakai cakupannya sendiri. Zona waktu {{ config('app.timezone') }}.</p>
    </form>

    <div data-live-region="dashboard-content">
    <div class="activity-chart-pair mt-4">
        <x-activity-chart id="dashboard-transactions" title="Jumlah transaksi" :series="$activityCharts['transactions']"
            :description="$activityCharts['label'].'. Dihitung dari tanggal pembuatan transaksi. Transaksi atau booking yang dibatalkan tidak dihitung. Satu transaksi dihitung sekali walaupun memiliki beberapa item atau pembayaran.'" />
        <x-activity-chart id="dashboard-payments" title="Pembayaran diterima" kind="line" :series="$activityCharts['payments']"
            :description="$activityCharts['label'].'. Pembayaran yang telah dikonfirmasi, berdasarkan tanggal pembayaran. DP dan pelunasan masuk pada tanggal masing-masing. Angka ini menunjukkan penerimaan pembayaran sebelum pengembalian dana.'" />
    </div>

    <section class="mt-8 border border-ink/15 bg-paper">
        <div class="flex flex-col justify-between gap-4 border-b border-ink/15 p-5 sm:flex-row sm:items-center">
            <div><p class="text-[9px] font-black uppercase tracking-[.15em] text-orange">Pekerjaan tertunda</p><h2 class="mt-1 font-display text-2xl">Booking yang belum selesai</h2></div>
            <a class="text-[8px] font-black uppercase tracking-[.12em]" href="{{ route('admin.resources.index', ['resource' => 'orders', 'tab' => 'booking']) }}">Kelola semua booking →</a>
        </div>
        <div class="divide-y divide-ink/10 md:grid md:grid-cols-2 md:divide-y-0">
            @forelse ($activeBookings as $booking)
                <a href="{{ route('admin.resources.edit', ['resource' => 'bookings', 'record' => $booking]) }}" class="flex items-center justify-between gap-4 border-b border-ink/10 p-5 hover:bg-cream md:odd:border-r">
                    <div><p class="text-sm font-bold">{{ $booking->name }}</p><p class="mt-1 text-[10px] text-muted">{{ $booking->appointment_date->translatedFormat('d M Y') }} · {{ substr($booking->appointment_time, 0, 5) }} · {{ $booking->service?->name ?? $booking->service_id }} · {{ $booking->barber?->name }}</p></div>
                    <span data-live-booking="{{ $booking->id }}" class="shrink-0 border px-2 py-1 text-[8px] font-black uppercase tracking-[.1em] {{ in_array($booking->status, ['deposit', 'confirmed', 'completed'], true) ? 'border-green-600/40 bg-green-50 text-green-700' : 'border-orange/40 bg-orange/10 text-orange' }}">{{ $booking->workflow_label }}</span>
                </a>
            @empty
                <p class="p-8 text-center text-sm text-muted md:col-span-2">Semua booking sudah diselesaikan.</p>
            @endforelse
        </div>
    </section>

    <section class="mt-8 overflow-hidden border border-ink/15 bg-paper">
        <div class="flex flex-col justify-between gap-4 border-b border-ink/15 p-5 sm:flex-row sm:items-center">
            <div><p class="text-[9px] font-black uppercase tracking-[.15em] text-orange">Keuangan terpadu</p><h2 class="mt-1 font-display text-2xl">Transaksi terbaru</h2><p class="mt-1 text-[10px] text-muted">Booking langsung masuk saat dibuat bersama walk-in dan pesanan aplikasi.</p></div>
            <div class="flex items-center gap-4">
                <span class="hidden text-[8px] font-black uppercase tracking-[.12em] text-orange" data-sort-loading>Mengurutkan…</span>
                <a class="text-[8px] font-black uppercase tracking-[.12em]" href="{{ route('admin.resources.index', ['resource' => 'orders']) }}">Lihat seluruh riwayat →</a>
            </div>
        </div>
        <div class="admin-table-wrap">
            <table class="admin-data-table w-full border-collapse text-left">
                <thead class="bg-cream">
                    <tr>
                        @foreach ([
                            'created_at' => 'Waktu',
                            'channel' => 'Kategori',
                            'customer_name' => 'Pelanggan',
                            'barber_name' => 'Capster',
                            'transaction_type' => 'Jenis',
                            'status' => 'Status',
                            'total' => 'Total',
                        ] as $sortKey => $label)
                            @php
                                $activeSort = request('transaction_sort', 'created_at');
                                $activeDirection = request('transaction_direction', 'desc');
                                $isActiveSort = $activeSort === $sortKey;
                                $nextDirection = $isActiveSort && $activeDirection === 'asc' ? 'desc' : 'asc';
                                $sortUrl = request()->fullUrlWithQuery(['transaction_sort' => $sortKey, 'transaction_direction' => $nextDirection]);
                            @endphp
                            <th class="px-3 py-3 text-[8px] font-black uppercase tracking-[.1em] 2xl:px-4" aria-sort="{{ $isActiveSort ? ($activeDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <a class="group inline-flex w-full items-center gap-2 hover:text-orange" href="{{ $sortUrl }}" data-admin-sort data-sort-region="dashboard-content" aria-label="Urutkan berdasarkan {{ strtolower($label) }} {{ $nextDirection === 'asc' ? 'menaik' : 'menurun' }}">
                                    <span>{{ $label }}</span>
                                    <span class="text-[12px] {{ $isActiveSort ? 'text-orange' : 'text-ink/35 group-hover:text-orange' }}" aria-hidden="true">{{ $isActiveSort ? ($activeDirection === 'asc' ? '↑' : '↓') : '⇅' }}</span>
                                </a>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink/10">
                    @forelse ($recentOrders as $order)
                        <tr class="hover:bg-cream/70">
                            <td class="px-3 py-4 text-[10px] 2xl:px-4" data-label="Waktu">{{ $order->created_at->translatedFormat('d M Y, H:i') }}</td>
                            <td class="px-3 py-4 text-[10px] font-bold 2xl:px-4" data-label="Kategori">{{ $order->booking_id || $order->channel === 'booking' ? 'Booking' : ($order->channel === 'cashier' ? 'Walk-in / Kasir' : 'Pesanan aplikasi') }}</td>
                            <td class="px-3 py-4 2xl:px-4" data-label="Pelanggan"><a class="text-xs font-bold underline decoration-ink/20 underline-offset-4" href="{{ route('admin.resources.edit', ['resource' => 'orders', 'record' => $order]) }}">#{{ str_pad($order->id, 5, '0', STR_PAD_LEFT) }} · {{ $order->customer_name }}</a></td>
                            <td class="px-3 py-4 text-[10px] font-bold 2xl:px-4" data-label="Capster">{{ $order->barber_name ?? '—' }}</td>
                            <td class="px-3 py-4 text-[10px] 2xl:px-4" data-label="Jenis">{{ ['service' => 'Layanan', 'product' => 'Produk', 'mixed' => 'Layanan + produk'][$order->transaction_type] ?? $order->transaction_type }}</td>
                            <td class="px-3 py-4 2xl:px-4" data-label="Status"><span data-live-order="{{ $order->id }}" class="inline-flex border px-2 py-1 text-[8px] font-black uppercase tracking-[.1em] {{ in_array($order->workflow_status, ['upcoming', 'waiting', 'completed', 'collected'], true) ? 'border-green-600/40 bg-green-50 text-green-700' : 'border-orange/40 bg-orange/10 text-orange' }}">{{ $order->workflow_label }}</span></td>
                            <td class="px-3 py-4 font-display text-lg 2xl:px-4" data-label="Total">Rp {{ number_format($order->total, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td class="admin-table-empty p-8 text-center text-sm text-muted" colspan="7">Belum ada transaksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    </div>
@endsection
