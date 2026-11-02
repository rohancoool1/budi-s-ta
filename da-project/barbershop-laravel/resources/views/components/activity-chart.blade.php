@props(['id', 'title', 'series', 'kind' => 'bar', 'description' => ''])

@php
    $points = $series['points'];
    $count = count($points);
    $maximum = max([1, ...array_column($points, 'value')]);
    $roughStep = $maximum / 4;
    $magnitude = pow(10, floor(log10($roughStep)));
    $step = max(1, ceil($roughStep / $magnitude) * $magnitude);
    $top = ceil($maximum / $step) * $step;
    $width = max(640, $count * 16 + 100);
    $left = 80;
    $plotWidth = $width - $left - 20;
    $plotHeight = 180;
    $baseline = 214;
    $slot = $plotWidth / max(1, $count);
    $labelEvery = max(1, (int) ceil($count / 8));
    $isMoney = $series['unit'] === 'rupiah';
    $formatValue = fn ($value) => ($isMoney ? 'Rp ' : '').number_format($value, 0, ',', '.');
    $formatTick = function ($value) use ($isMoney) {
        if (! $isMoney) return number_format($value, 0, ',', '.');
        if ($value >= 1000000000) return number_format($value / 1000000000, 1, ',', '.').' M';
        if ($value >= 1000000) return number_format($value / 1000000, 1, ',', '.').' jt';
        if ($value >= 1000) return number_format($value / 1000, 1, ',', '.').' rb';
        return number_format($value, 0, ',', '.');
    };
    $coordinates = [];
    foreach ($points as $index => $point) {
        $coordinates[] = ($left + ($index + .5) * $slot).','.($baseline - $point['value'] / $top * $plotHeight);
    }
@endphp

<section class="activity-chart" aria-labelledby="{{ $id }}-heading" data-activity-chart="{{ $id }}">
    <div class="activity-chart__heading">
        <div>
            <p class="activity-chart__eyebrow">{{ $series['interval'] }}</p>
            <h2 id="{{ $id }}-heading" class="font-display text-2xl">{{ $title }}</h2>
        </div>
        <p class="activity-chart__total">{{ $formatValue($series['total']) }}<span>{{ $isMoney ? 'Pembayaran diterima' : $series['unit'] }}</span></p>
    </div>
    <p id="{{ $id }}-description" class="activity-chart__description">{{ $description }}</p>

    <div class="activity-chart__viewport" tabindex="0" role="region" aria-label="Grafik {{ $title }}; geser horizontal untuk melihat seluruh periode">
        <svg viewBox="0 0 {{ $width }} 264" style="min-width: {{ $width }}px" role="img" aria-labelledby="{{ $id }}-svg-title {{ $id }}-svg-description">
            <title id="{{ $id }}-svg-title">{{ $title }}</title>
            <desc id="{{ $id }}-svg-description">Total {{ $formatValue($series['total']) }} {{ $isMoney ? '' : $series['unit'] }}. {{ $description }} Nilai setiap titik tersedia pada tabel data di bawah grafik.</desc>
            <text x="{{ $left }}" y="17" class="activity-chart__axis">{{ $isMoney ? 'Rupiah (rb = ribu, jt = juta, M = miliar)' : ucfirst($series['unit']) }}</text>
            @for ($tick = 0; $tick <= (int) round($top / $step); $tick++)
                @php
                    $y = $baseline - $tick * $step / $top * $plotHeight;
                @endphp
                <line x1="{{ $left }}" y1="{{ $y }}" x2="{{ $width - 20 }}" y2="{{ $y }}" class="activity-chart__grid" />
                <text x="{{ $left - 10 }}" y="{{ $y + 4 }}" text-anchor="end" class="activity-chart__axis">{{ $formatTick($tick * $step) }}</text>
            @endfor

            @if ($kind === 'line' && $count > 0)
                <polyline points="{{ implode(' ', $coordinates) }}" class="activity-chart__line" />
            @endif
            @foreach ($points as $index => $point)
                @php
                    $x = $left + ($index + .5) * $slot;
                    $height = $point['value'] / $top * $plotHeight;
                    $barWidth = min(34, $slot * .66);
                @endphp
                @if ($kind === 'line')
                    <circle cx="{{ $x }}" cy="{{ $baseline - $height }}" r="3.5" class="activity-chart__dot">
                        <title>{{ $point['full_label'] }}: {{ $formatValue($point['value']) }}</title>
                    </circle>
                @else
                    <rect x="{{ $x - $barWidth / 2 }}" y="{{ $baseline - $height }}" width="{{ $barWidth }}" height="{{ $height }}" rx="2" class="activity-chart__bar">
                        <title>{{ $point['full_label'] }}: {{ $formatValue($point['value']) }} {{ $series['unit'] }}</title>
                    </rect>
                @endif
                @if ($index % $labelEvery === 0 || $index === $count - 1)
                    <text x="{{ $x }}" y="240" text-anchor="middle" class="activity-chart__axis">{{ $point['label'] }}</text>
                @endif
            @endforeach
        </svg>
    </div>
    @if ($series['total'] === 0)
        <p class="activity-chart__empty" role="status">Belum ada data yang cocok dengan periode ini.</p>
    @endif
    <p class="activity-chart__hint">Geser grafik jika layar sempit. Buka tabel untuk melihat angka lengkap.</p>
    <details class="activity-chart__details">
        <summary>Lihat tabel data grafik</summary>
        <div class="activity-chart__data">
            <table>
                <caption class="sr-only">Data {{ $title }}</caption>
                <thead><tr><th scope="col">Periode</th><th scope="col">{{ $isMoney ? 'Pembayaran diterima' : ucfirst($series['unit']) }}</th></tr></thead>
                <tbody>
                    @forelse ($points as $point)
                        <tr><th scope="row">{{ $point['full_label'] }}</th><td>{{ $formatValue($point['value']) }}</td></tr>
                    @empty
                        <tr><td colspan="2">Belum ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </details>
</section>
