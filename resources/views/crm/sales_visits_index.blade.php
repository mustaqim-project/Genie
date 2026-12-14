@extends('layouts.app')

@section('title', 'Sales Field Visits (GPS Verification)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <!-- Header Page -->
    <x-module-header
        title="Sales Field Visits"
        subtitle="Verifikasi geofencing 200m kunjungan lapangan, bukti pertemuan, dan riwayat negosiasi klien importir/eksportir."
        badge="Field Sales"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Commercial & CRM', 'url' => route('crm.index')],
            ['label' => 'Sales Field Visits'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('crm.sales-tracking.index') }}" class="btn-apple-gray">
                <i data-lucide="radar" class="w-4 h-4"></i>
                <span>Live Tracking</span>
            </a>
            @canany(['crm.visit.manage', 'crm.manage', 'crm.deal'])
            <button type="button" onclick="openCheckInModal()" class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-500 cursor-pointer">
                <i data-lucide="map-pin" class="w-4 h-4"></i>
                <span>Check-in Lokasi Klien</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    <!-- UNIFIED SEAMLESS METRIC STRIP -->
    <section aria-label="Ringkasan kunjungan lapangan"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Kunjungan</div>
                <div class="text-[24px] font-semibold text-black dark:text-white tabular-nums mt-1">{{ number_format($stats['total']) }}</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Kunjungan Hari Ini</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['today'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-black dark:text-white' }}">{{ number_format($stats['today']) }}</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Di Luar Radius (&gt;200m)</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['out_of_radius'] ?? 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-black dark:text-white' }}">{{ number_format($stats['out_of_radius']) }}</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Deal Closed</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['deal_closed'] ?? 0) > 0 ? 'text-indigo-600 dark:text-indigo-400' : 'text-black dark:text-white' }}">{{ number_format($stats['deal_closed']) }}</div>
            </div>
        </div>
    </section>

    <!-- Tabel Riwayat Kunjungan -->
    <div class="bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] rounded-2xl overflow-hidden">
        <div class="table-responsive overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-700 dark:text-slate-300">
                <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 font-semibold border-b border-black/[0.06] dark:border-white/[0.08] text-[11px]">
                    <tr>
                        <th class="px-4 py-3">Waktu &amp; Sales</th>
                        <th class="px-4 py-3">Klien Target</th>
                        <th class="px-4 py-3">Jarak Geofence</th>
                        <th class="px-4 py-3">Hasil Negosiasi</th>
                        <th class="px-4 py-3">Catatan / Alasan</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($visits as $v)
                    <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $v->salesUser?->name }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">{{ $v->check_in_time->format('d/m/Y H:i') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-medium text-slate-900 dark:text-white">{{ $v->client?->name }}</span>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $v->client?->address ?? 'Lokasi belum diset' }}</div>
                        </td>
                        <td class="px-4 py-3 tabular-nums">
                            @if($v->is_out_of_radius)
                                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-rose-500/12 text-rose-700 dark:text-rose-300">
                                    {{ $v->distance_meters }} m (Luar Radius)
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300">
                                    {{ $v->distance_meters }} m (Valid)
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded text-[11px] font-semibold
                                @if($v->result_status === 'DEAL_CLOSE') bg-emerald-500/12 text-emerald-700 dark:text-emerald-300
                                @elseif($v->result_status === 'INTERESTED') bg-indigo-500/12 text-indigo-700 dark:text-indigo-300
                                @elseif($v->result_status === 'REJECTED') bg-rose-500/12 text-rose-700 dark:text-rose-300
                                @else bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300 @endif">
                                {{ $v->result_status }}
                            </span>
                        </td>
                        <td class="px-4 py-3 max-w-xs truncate">
                            @if($v->out_of_radius_reason)
                                <div class="text-[11px] text-amber-600 dark:text-amber-400 font-medium">[Alasan Geofence]: {{ $v->out_of_radius_reason }}</div>
                            @endif
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ $v->notes ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if(!$v->check_out_time)
                                @canany(['crm.visit.manage', 'crm.manage', 'crm.deal'])
                                <button type="button" onclick="openCheckOutModal('{{ $v->id }}')" class="btn-apple-filled !h-8 !px-3 !text-xs !bg-indigo-600 hover:!bg-indigo-500 cursor-pointer">
                                    Check-out
                                </button>
                                @else
                                <span class="text-[11px] text-amber-600 dark:text-amber-400 font-mono">Aktif</span>
                                @endcanany
                            @else
                                <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">Selesai ({{ $v->check_out_time->format('H:i') }})</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada catatan kunjungan sales lapangan. Klik "Check-in Lokasi Klien" untuk mencatat kunjungan baru.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-black/[0.06] dark:border-white/[0.08]">
            {{ $visits->links() }}
        </div>
    </div>
</div>

<!-- Modal Check-In Geofence -->
<div id="modalCheckIn" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center hidden p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="visit-checkin-title">
    <div onclick="document.getElementById('modalCheckIn').classList.add('hidden')" class="fixed inset-0 bg-black/55"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 rounded-t-[28px] sm:rounded-[24px] p-6 pb-24 sm:pb-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h3 id="visit-checkin-title" class="font-bold text-slate-900 dark:text-white text-base">Check-in Kunjungan Sales</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Sistem otomatis mendeteksi GPS perangkat untuk memvalidasi batas radius 200 meter.</p>
            </div>
            <button type="button" onclick="document.getElementById('modalCheckIn').classList.add('hidden')" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-900 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Check-in">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="{{ route('crm.sales-visits.check-in') }}" method="POST" class="mt-4 space-y-4">
            @csrf
            <div>
                <label for="checkin-client" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilih Klien *</label>
                <select id="checkin-client" name="client_id" required class="w-full bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    @foreach($clients as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="geoLat" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Latitude</label>
                    <input type="text" id="geoLat" name="latitude" required readonly class="w-full bg-black/[0.03] dark:bg-white/[0.05] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-700 dark:text-slate-300 font-mono">
                </div>
                <div>
                    <label for="geoLng" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Longitude</label>
                    <input type="text" id="geoLng" name="longitude" required readonly class="w-full bg-black/[0.03] dark:bg-white/[0.05] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-700 dark:text-slate-300 font-mono">
                </div>
            </div>

            <div>
                <label for="checkin-reason" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Alasan Check-in Luar Radius (Jika &gt; 200m)</label>
                <input id="checkin-reason" type="text" name="out_of_radius_reason" placeholder="Contoh: Bertemu di kantor cabang klien..." class="w-full bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
            </div>

            <div>
                <label for="checkin-notes" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Awal</label>
                <textarea id="checkin-notes" name="notes" rows="2" placeholder="Tujuan agenda pertemuan hari ini..." class="w-full bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="document.getElementById('modalCheckIn').classList.add('hidden')" class="btn-apple-gray cursor-pointer">Batal</button>
                <button type="submit" class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-500 cursor-pointer">Simpan Check-in</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Check-Out Kunjungan Sales -->
<div id="modalCheckOut" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center hidden p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="visit-checkout-title">
    <div onclick="document.getElementById('modalCheckOut').classList.add('hidden')" class="fixed inset-0 bg-black/55"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 rounded-t-[28px] sm:rounded-[24px] p-6 pb-24 sm:pb-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h3 id="visit-checkout-title" class="font-bold text-slate-900 dark:text-white text-base">Check-out Kunjungan Sales</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Catat hasil negosiasi, nilai potensi deal, dan ringkasan pertemuan.</p>
            </div>
            <button type="button" onclick="document.getElementById('modalCheckOut').classList.add('hidden')" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-900 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Check-out">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="formCheckOut" action="" method="POST" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" id="checkOutLat" name="latitude" value="">
            <input type="hidden" id="checkOutLng" name="longitude" value="">

            <div>
                <label for="checkout-status" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Hasil Negosiasi *</label>
                <select id="checkout-status" name="result_status" required class="w-full bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    <option value="INTERESTED">Tertarik (Interested)</option>
                    <option value="DEAL_CLOSE">Deal Closed (Closing)</option>
                    <option value="FOLLOW_UP_REQUIRED">Perlu Follow-Up Lanjutan</option>
                    <option value="NEEDS_QUOTATION">Minta Penawaran Harga (Quotation)</option>
                    <option value="REJECTED">Belum Sepakat / Ditolak</option>
                </select>
            </div>

            <div>
                <label for="checkout-deal" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Estimasi Nilai Deal (IDR) <span class="text-slate-400 dark:text-slate-500 font-normal">(Opsional)</span></label>
                <input id="checkout-deal" type="number" min="0" step="any" name="deal_value_idr" placeholder="Contoh: 25000000" class="w-full bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white font-mono tabular-nums">
            </div>

            <div>
                <label for="checkout-notes" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Ringkasan Hasil Kunjungan *</label>
                <textarea id="checkout-notes" name="notes" rows="3" required placeholder="Tuliskan hasil diskusi, tindak lanjut, atau kebutuhan layanan klien..." class="w-full bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="document.getElementById('modalCheckOut').classList.add('hidden')" class="btn-apple-gray cursor-pointer">Batal</button>
                <button type="submit" class="btn-apple-filled !bg-indigo-600 hover:!bg-indigo-500 cursor-pointer">Simpan Check-out</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.getElementById('modalCheckIn')?.classList.add('hidden');
        document.getElementById('modalCheckOut')?.classList.add('hidden');
    }
});
function openCheckOutModal(visitId) {
    var form = document.getElementById('formCheckOut');
    var modal = document.getElementById('modalCheckOut');
    if (!form || !modal || !visitId) return;

    form.action = '/crm/sales-visits/' + encodeURIComponent(visitId) + '/check-out';
    modal.classList.remove('hidden');

    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(pos) {
            document.getElementById('checkOutLat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('checkOutLng').value = pos.coords.longitude.toFixed(7);
        }, function() {});
    }
}

function openCheckInModal() {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function(pos) {
            document.getElementById('geoLat').value = pos.coords.latitude.toFixed(7);
            document.getElementById('geoLng').value = pos.coords.longitude.toFixed(7);
            document.getElementById('modalCheckIn').classList.remove('hidden');
        }, function(err) {
            if (window.SwalToast) {
                window.SwalToast.fire({ icon: 'warning', title: 'Gagal mendapatkan lokasi GPS perangkat. Menggunakan lokasi default kantor.' });
            }
            document.getElementById('geoLat').value = '-6.2088000';
            document.getElementById('geoLng').value = '106.8456000';
            document.getElementById('modalCheckIn').classList.remove('hidden');
        });
    } else {
        Swal.fire({
            icon: 'error',
            title: 'Tidak Didukung',
            text: 'Geolocation tidak didukung oleh browser Anda.',
            confirmButtonColor: '#0284c7'
        });
    }
}
</script>
@endsection
