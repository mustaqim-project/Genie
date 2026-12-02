@extends('layouts.app')

@section('title', 'Kunjungan Sales Lapangan (Geofencing 200m)')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12">
    <!-- Header Page -->
    <x-module-header
        title="Kunjungan Sales Lapangan (Geofencing 200m)"
        subtitle="Verifikasi lokasi nyata, foto bukti pertemuan, dan riwayat negosiasi klien importir/eksportir."
        badge="CRM Lapangan"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'CRM', 'url' => route('crm.index')],
            ['label' => 'Kunjungan Sales'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('crm.sales-tracking.index') }}" class="btn-apple-gray">
                <i data-lucide="radar" class="w-4 h-4"></i>
                <span>Live Tracking</span>
            </a>
            <button type="button" onclick="openCheckInModal()" class="btn-apple-filled !bg-emerald-600 hover:!bg-emerald-500 cursor-pointer">
                <i data-lucide="map-pin" class="w-4 h-4"></i>
                <span>Check-in Lokasi Klien</span>
            </button>
        </x-slot>
    </x-module-header>

    <!-- Bento Stats -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:mx-0 sm:px-0 sm:pb-0 sm:grid sm:grid-cols-2 md:grid-cols-4 sm:gap-4">
        <div class="shrink-0 w-[64vw] max-w-[240px] sm:w-auto sm:max-w-none snap-start bg-white dark:bg-[#1C1C1E] border border-slate-200 dark:border-white/10 rounded-2xl p-4 shadow-xs">
            <span class="text-xs text-slate-500 dark:text-slate-400">Total Kunjungan</span>
            <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">{{ number_format($stats['total']) }}</div>
        </div>
        <div class="shrink-0 w-[64vw] max-w-[240px] sm:w-auto sm:max-w-none snap-start bg-white dark:bg-[#1C1C1E] border border-slate-200 dark:border-white/10 rounded-2xl p-4 shadow-xs">
            <span class="text-xs text-slate-500 dark:text-slate-400">Kunjungan Hari Ini</span>
            <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1">{{ number_format($stats['today']) }}</div>
        </div>
        <div class="shrink-0 w-[64vw] max-w-[240px] sm:w-auto sm:max-w-none snap-start bg-white dark:bg-[#1C1C1E] border border-slate-200 dark:border-white/10 rounded-2xl p-4 shadow-xs">
            <span class="text-xs text-slate-500 dark:text-slate-400">Di Luar Radius (&gt;200m)</span>
            <div class="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1">{{ number_format($stats['out_of_radius']) }}</div>
        </div>
        <div class="shrink-0 w-[64vw] max-w-[240px] sm:w-auto sm:max-w-none snap-start bg-white dark:bg-[#1C1C1E] border border-slate-200 dark:border-white/10 rounded-2xl p-4 shadow-xs">
            <span class="text-xs text-slate-500 dark:text-neutral-400">Deal Closed (Closing)</span>
            <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1">{{ number_format($stats['deal_closed']) }}</div>
        </div>
    </div>

    <!-- Tabel Riwayat Kunjungan -->
    <div class="bg-white dark:bg-neutral-900/60 border border-slate-200 dark:border-neutral-800 rounded-2xl overflow-hidden shadow-sm dark:shadow-xl">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-700 dark:text-neutral-300">
                <thead class="bg-slate-50 dark:bg-neutral-950 text-slate-500 dark:text-neutral-400 font-semibold border-b border-slate-200 dark:border-neutral-800">
                    <tr>
                        <th class="px-4 py-3">Waktu & Sales</th>
                        <th class="px-4 py-3">Klien Target</th>
                        <th class="px-4 py-3">Jarak Geofence</th>
                        <th class="px-4 py-3">Hasil Negosiasi</th>
                        <th class="px-4 py-3">Catatan / Alasan</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-neutral-800/60">
                    @forelse($visits as $v)
                    <tr class="hover:bg-slate-50 dark:hover:bg-neutral-800/30 transition">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $v->salesUser?->name }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-neutral-500 font-mono">{{ $v->check_in_time->format('d/m/Y H:i') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-medium text-slate-900 dark:text-white">{{ $v->client?->name }}</span>
                            <div class="text-[11px] text-slate-500 dark:text-neutral-400">{{ $v->client?->address ?? 'Lokasi belum diset' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @if($v->is_out_of_radius)
                                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20">
                                    {{ $v->distance_meters }} m (Luar Radius)
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded text-[11px] font-semibold bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                                    {{ $v->distance_meters }} m (Valid)
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded text-[11px] font-semibold
                                @if($v->result_status === 'DEAL_CLOSE') bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20
                                @elseif($v->result_status === 'INTERESTED') bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border border-indigo-500/20
                                @elseif($v->result_status === 'REJECTED') bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20
                                @else bg-slate-100 dark:bg-neutral-800 text-slate-700 dark:text-neutral-300 @endif">
                                {{ $v->result_status }}
                            </span>
                        </td>
                        <td class="px-4 py-3 max-w-xs truncate">
                            @if($v->out_of_radius_reason)
                                <div class="text-[11px] text-amber-600 dark:text-amber-400 font-medium">[Alasan Geofence]: {{ $v->out_of_radius_reason }}</div>
                            @endif
                            <div class="text-[11px] text-slate-500 dark:text-neutral-400 truncate">{{ $v->notes ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if(!$v->check_out_time)
                                <button onclick="openCheckOutModal('{{ $v->id }}')" class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg text-xs font-semibold">
                                    Check-out
                                </button>
                            @else
                                <span class="text-[11px] text-slate-500 dark:text-neutral-500 font-mono">Selesai ({{ $v->check_out_time->format('H:i') }})</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-400 dark:text-neutral-500">Belum ada catatan kunjungan sales lapangan.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-3 border-t border-slate-200 dark:border-neutral-800">
            {{ $visits->links() }}
        </div>
    </div>
</div>

<!-- Modal Check-In Geofence -->
<div id="modalCheckIn" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center hidden p-0 sm:p-6">
    <div onclick="document.getElementById('modalCheckIn').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 bg-white dark:bg-[#1C1C1E] border border-slate-200 dark:border-white/10 rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[92vh] overflow-y-auto p-6 pb-24 sm:pb-6 shadow-2xl">
        <h3 class="font-bold text-slate-900 dark:text-white text-base">Check-in Kunjungan Sales</h3>
        <p class="text-xs text-slate-500 dark:text-neutral-400 mt-1">Sistem otomatis mendeteksi GPS perangkat untuk memvalidasi batas radius 200 meter.</p>

        <form action="{{ route('crm.sales-visits.check-in') }}" method="POST" class="mt-4 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Pilih Klien *</label>
                <select name="client_id" required class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    @foreach($clients as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Latitude</label>
                    <input type="text" id="geoLat" name="latitude" required readonly class="w-full bg-slate-100 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-600 dark:text-neutral-400 font-mono">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Longitude</label>
                    <input type="text" id="geoLng" name="longitude" required readonly class="w-full bg-slate-100 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-600 dark:text-neutral-400 font-mono">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Alasan Check-in Luar Radius (Jika > 200m)</label>
                <input type="text" name="out_of_radius_reason" placeholder="Contoh: Bertemu di kafe/kantor cabang klien..." class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Catatan Awal</label>
                <textarea name="notes" rows="2" placeholder="Tujuan agenda pertemuan hari ini..." class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white"></textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-neutral-800">
                <button type="button" onclick="document.getElementById('modalCheckIn').classList.add('hidden')" class="px-4 py-2 bg-slate-100 dark:bg-neutral-800 text-slate-700 dark:text-neutral-300 rounded-xl text-xs font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-semibold">Simpan Check-in</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Check-Out Kunjungan Sales -->
<div id="modalCheckOut" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center hidden p-0 sm:p-6">
    <div onclick="document.getElementById('modalCheckOut').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 bg-white dark:bg-[#1C1C1E] border border-slate-200 dark:border-white/10 rounded-t-[28px] sm:rounded-[24px] w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[92vh] overflow-y-auto p-6 pb-24 sm:pb-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-neutral-800">
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white text-base">Check-out Kunjungan Sales</h3>
                <p class="text-xs text-slate-500 dark:text-neutral-400 mt-0.5">Catat hasil negosiasi, nilai potensi deal, dan ringkasan pertemuan.</p>
            </div>
            <button type="button" onclick="document.getElementById('modalCheckOut').classList.add('hidden')" class="text-slate-400 hover:text-slate-900 dark:hover:text-white text-lg font-bold px-2">&times;</button>
        </div>

        <form id="formCheckOut" action="" method="POST" class="mt-4 space-y-4">
            @csrf
            <input type="hidden" id="checkOutLat" name="latitude" value="">
            <input type="hidden" id="checkOutLng" name="longitude" value="">

            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Hasil Negosiasi *</label>
                <select name="result_status" required class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    <option value="INTERESTED">Tertarik (Interested)</option>
                    <option value="DEAL_CLOSE">Deal Closed (Closing)</option>
                    <option value="FOLLOW_UP_REQUIRED">Perlu Follow-Up Lanjutan</option>
                    <option value="NEEDS_QUOTATION">Minta Penawaran Harga (Quotation)</option>
                    <option value="REJECTED">Belum Sepakat / Ditolak</option>
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Estimasi Nilai Deal (IDR) <span class="text-slate-400 dark:text-neutral-500 font-normal">(Opsional)</span></label>
                <input type="number" min="0" step="1000" name="deal_value_idr" placeholder="Contoh: 25000000" class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white font-mono">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Ringkasan Hasil Kunjungan *</label>
                <textarea name="notes" rows="3" required placeholder="Tuliskan hasil diskusi, tindak lanjut, atau kebutuhan layanan klien..." class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white"></textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-neutral-800">
                <button type="button" onclick="document.getElementById('modalCheckOut').classList.add('hidden')" class="px-4 py-2 bg-slate-100 dark:bg-neutral-800 text-slate-700 dark:text-neutral-300 rounded-xl text-xs font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-semibold">Simpan Check-out</button>
            </div>
        </form>
    </div>
</div>

<script>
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
