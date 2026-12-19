@extends('layouts.app')

@section('title', 'Booking')
@section('description', 'Booking layanan atau pilih capster favorit Anda di HOMCUTS Bulurokeng.')

@section('content')
    @php
        $initialArtist = old('artist_id', $selectedArtist ?: 'made');
        $initialMode = old('booking_type', $selectedArtist ? 'artist' : 'service');
    @endphp

    <section class="border-b border-ink bg-cream px-6 pb-16 pt-20 md:px-[6vw] md:pb-20 md:pt-28">
        <div class="grid items-end gap-8 lg:grid-cols-[1.4fr_.6fr]">
            <div><p class="section-kicker">01 / BOOKING</p><h1 class="page-title">Kursi Anda<br><em>sudah menunggu.</em></h1></div>
            <p class="max-w-md font-display text-lg leading-relaxed text-muted">Pesan dalam waktu kurang dari satu menit. Pilih capster yang tersedia atau capster yang paling mengenal gaya Anda.</p>
        </div>
    </section>

    <section class="grid gap-12 px-6 py-20 md:px-[6vw] lg:grid-cols-[1.25fr_.75fr] lg:py-24">
        <div class="border border-ink bg-paper shadow-[10px_10px_0_#9faa8d]">
            <form action="{{ route('bookings.store') }}" method="POST" class="p-5 md:p-8" data-booking-form data-minute-availability-url="{{ route('bookings.minute-availability') }}" data-service-duration="{{ $serviceDurationMinutes }}" data-open-time="{{ $storeOpenTime }}" data-close-time="{{ $storeCloseTime }}" data-latest-time="{{ $latestBookingTime }}">
                @csrf
                <input id="booking-type" type="hidden" name="booking_type" value="{{ $initialMode }}">
                <div class="-mx-5 -mt-5 mb-7 grid grid-cols-2 border-b border-ink md:-mx-8 md:-mt-8" role="tablist" aria-label="Jenis booking">
                    <button class="booking-tab" data-booking-mode="service" type="button" role="tab" aria-controls="artist-options">01 · Booking cepat</button>
                    <button class="booking-tab border-l border-ink" data-booking-mode="artist" type="button" role="tab" aria-controls="artist-options">02 · Pilih capster</button>
                </div>

                <fieldset id="artist-options" class="mb-6 hidden">
                    <legend class="field-label mb-3">Pilih capster Anda</legend>
                    <div class="grid gap-2 md:grid-cols-3">
                        @foreach ($artists as $artist)
                            <label class="artist-option cursor-pointer border border-ink/20 p-2 has-checked:border-ink has-checked:bg-cream">
                                <input class="sr-only" type="radio" name="artist_id" value="{{ $artist['slug'] }}" @checked($initialArtist === $artist['slug'])>
                                <span class="flex items-center gap-2">
                                    <span class="size-10 shrink-0 bg-cover bg-center" style="background-image:url('{{ asset($artist->image_path ?: 'og.png') }}');background-position:{{ $artist->image_position }};background-size:{{ $artist->image_size }}"></span>
                                    <span class="min-w-0"><b class="block truncate text-[10px]">{{ $artist['name'] }}</b><small class="block truncate text-[7px] text-muted">{{ $artist['role'] }}</small></span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <label class="field-label" for="service_id">Pilih layanan</label>
                <select class="form-control mt-2" id="service_id" name="service_id" required>
                    @foreach ($services as $service)
                        <option value="{{ $service['slug'] }}" @selected(old('service_id') === $service['slug'])>{{ $service['name'] }} — {{ $service['details'] }}</option>
                    @endforeach
                </select>

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div><label class="field-label" for="appointment_date">Tanggal</label><input class="form-control mt-2" id="appointment_date" name="appointment_date" type="date" min="{{ now()->toDateString() }}" value="{{ old('appointment_date', now()->addDay()->toDateString()) }}" required></div>
                    <div>
                        <label class="field-label" for="booking-time-trigger">Pilih waktu (mulai {{ str_replace(':', '.', $storeOpenTime) }})</label>
                        <input id="appointment_time" name="appointment_time" type="hidden" value="{{ old('appointment_time') }}">
                        <div class="booking-time-picker mt-2" data-time-picker>
                            <button class="form-control flex items-center justify-between text-left" id="booking-time-trigger" type="button" aria-haspopup="dialog" aria-expanded="false" aria-controls="booking-time-panel" disabled>
                                <span data-time-label>Pilih tanggal dan layanan terlebih dahulu</span><span aria-hidden="true">◷</span>
                            </button>
                            <div class="booking-time-panel hidden" id="booking-time-panel" role="dialog" aria-label="Pilih waktu booking">
                                <p class="mb-3 text-[10px] text-muted">Pilih jam, lalu pilih menit. Waktu abu-abu tidak tersedia; arahkan kursor untuk melihat alasannya.</p>
                                <div class="booking-time-columns">
                                    <section class="booking-time-column">
                                        <h3 class="booking-time-column-title">JAM</h3>
                                        <div class="booking-time-hours" data-time-hours aria-label="Pilihan jam"></div>
                                    </section>
                                    <section class="booking-time-column">
                                        <h3 class="booking-time-column-title">MENIT</h3>
                                        <div class="booking-time-minutes" data-time-minutes aria-label="Pilihan menit"></div>
                                    </section>
                                </div>
                            </div>
                        </div>
                        <p id="booking-time-help" class="mt-2 text-[8px] leading-relaxed text-muted">Estimasi layanan {{ $serviceDurationMinutes }} menit.</p>
                    </div>
                </div>
                @if ($customer)
                    <div class="mt-5 border border-sage bg-sage/15 p-4 text-xs leading-relaxed">
                        <p class="field-label">Booking sebagai {{ $customer->name }}</p>
                        <p class="mt-2 text-muted">Nama dan nomor WhatsApp dari akun Anda akan dipakai otomatis. <a class="border-b border-current text-ink" href="{{ route('customer.dashboard') }}">Ubah data akun</a></p>
                    </div>
                @else
                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <div><label class="field-label" for="name">Nama Anda</label><input class="form-control mt-2" id="name" name="name" value="{{ old('name') }}" placeholder="Nama lengkap" required></div>
                        <div><label class="field-label" for="phone">Nomor WhatsApp</label><input class="form-control mt-2" id="phone" name="phone" value="{{ old('phone') }}" placeholder="+62 812 3456 7890" required></div>
                    </div>
                    <p class="mt-4 text-[9px] leading-relaxed text-muted">Sudah punya akun? <a class="border-b border-current text-ink" href="{{ route('customer.login') }}">Masuk agar data terisi otomatis</a>.</p>
                @endif
                <div id="booking-availability" class="mt-4 hidden border px-3 py-3 text-xs" role="status" aria-live="polite"></div>
                <input type="hidden" name="payment_method" value="cash">
                <div class="mt-5 border border-ink/15 bg-cream p-4">
                    <p class="field-label">Pembayaran tunai di kasir</p>
                    <p class="mt-2 text-[9px] leading-relaxed text-muted">Pembayaran berlaku {{ \App\Support\PaymentPolicy::expiryMinutes() }} menit. Jadwal baru terkunci setelah kasir mengonfirmasi DP 50% atau pelunasan.</p>
                </div>
                @if ($errors->any())
                    <div class="mt-4 border border-orange bg-orange/10 p-3 text-xs text-orange">{{ $errors->first() }}</div>
                @endif
                <button class="btn-primary mt-5 w-full" type="submit">Buat booking <span>↗</span></button>
                <p class="mt-4 text-center text-[8px] text-muted">Bayar langsung di kasir · Slot aktif setelah pembayaran dikonfirmasi</p>
            </form>
        </div>

        <aside>
            <p class="section-kicker">CAPSTER ANDA</p>
            <h2 class="mb-8 mt-3 font-display text-4xl tracking-[-.04em]">Pilih tangan yang tepat.</h2>
            <div class="border-t border-ink">
                @foreach ($artists as $artist)
                    <button class="grid w-full grid-cols-[56px_1fr_auto] items-center gap-4 border-b border-ink/20 py-5 text-left" type="button" data-book-artist="{{ $artist['slug'] }}">
                        <span class="size-14 bg-cover bg-center" style="background-image:url('{{ asset($artist->image_path ?: 'og.png') }}');background-position:{{ $artist->image_position }};background-size:{{ $artist->image_size }}"></span>
                        <span><b class="block font-display text-xl">{{ $artist['name'] }}</b><small class="text-[8px] uppercase tracking-[.08em] text-muted">{{ $artist['role'] }}</small></span>
                        <span class="text-orange">→</span>
                    </button>
                @endforeach
            </div>
            <div class="mt-10 flex gap-4 border-t border-ink/20 pt-6 text-[11px] leading-relaxed text-muted">
                <span class="text-2xl text-orange">◎</span>
                <p><b class="text-[10px] tracking-[.08em] text-ink">{{ strtoupper($siteSettings->get('shop_name', 'HOMCUTS')) }}</b><br>{{ $siteSettings->get('address_line_1', 'Jl. Ir. Sutami') }}<br>{{ $siteSettings->get('address_line_2', 'Bulurokeng, Makassar') }}</p>
            </div>
        </aside>
    </section>
@endsection
