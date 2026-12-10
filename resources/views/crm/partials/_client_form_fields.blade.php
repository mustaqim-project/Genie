@php
    $mode = $mode ?? 'create';
    $modelVar = $modelVar ?? ($mode === 'detail' ? 'detailClient' : 'editClient');
    $isCreate = $mode === 'create';
    $isEdit = $mode === 'edit';
    $isDetail = $mode === 'detail';
    $roClass = $isDetail ? 'bg-slate-50/90 dark:bg-white/[0.04] cursor-default text-slate-700 dark:text-slate-200' : '';
@endphp

<div class="space-y-3.5">
    <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 space-y-3">
        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Identitas &amp; Legalitas Dasar</div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2">
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                    Nama Perusahaan / Importir @if(!$isDetail)<span class="text-rose-500">*</span>@endif
                </label>
                @if($isCreate)
                    <input type="text" name="name" required placeholder="Contoh: PT. JINDI MATERIAL INDONESIA" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input type="text" name="name" x-model="{{ $modelVar }}.name" required placeholder="Contoh: PT. JINDI MATERIAL INDONESIA" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input type="text" :value="{{ $modelVar }}.name || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tipe Klien / Usaha</label>
                @if($isCreate)
                    <select name="client_type" class="input-apple !h-9 !text-xs w-full">
                        @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                @elseif($isEdit)
                    <select name="client_type" x-model="{{ $modelVar }}.client_type" class="input-apple !h-9 !text-xs w-full">
                        @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                @else
                    <select :value="{{ $modelVar }}.client_type || 'IMPORTIR_UMUM'" disabled class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                        @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NPWP Perusahaan (16 Digit)</label>
                @if($isCreate)
                    <input type="text" name="npwp" placeholder="Contoh: 75.296.714.1-041.000" class="input-apple !h-9 !text-xs font-mono w-full">
                @elseif($isEdit)
                    <input type="text" name="npwp" x-model="{{ $modelVar }}.npwp" placeholder="Contoh: 75.296.714.1-041.000" class="input-apple !h-9 !text-xs font-mono w-full">
                @else
                    <input type="text" :value="{{ $modelVar }}.npwp || ''" readonly class="input-apple !h-9 !text-xs font-mono w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NIB (Nomor Induk Berusaha)</label>
                @if($isCreate)
                    <input type="text" name="nib" placeholder="Contoh: 1234567890123" class="input-apple !h-9 !text-xs font-mono w-full">
                @elseif($isEdit)
                    <input type="text" name="nib" x-model="{{ $modelVar }}.nib" placeholder="Contoh: 1234567890123" class="input-apple !h-9 !text-xs font-mono w-full">
                @else
                    <input type="text" :value="{{ $modelVar }}.nib || ''" readonly class="input-apple !h-9 !text-xs font-mono w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Masa Berlaku Surat Kuasa PPJK</label>
                @if($isCreate)
                    <input type="date" name="surat_kuasa_expired_at" value="{{ now()->addYear()->format('Y-m-d') }}" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input type="date" name="surat_kuasa_expired_at" x-model="{{ $modelVar }}.surat_kuasa_expired_at" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input type="date" :value="{{ $modelVar }}.surat_kuasa_expired_at_input || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
        </div>
    </div>

    <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 space-y-3">
        <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Kontak Utama, Alamat &amp; Kredit</div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama PIC (Contact Person)</label>
                @if($isCreate)
                    <input type="text" name="pic_name" placeholder="Contoh: Bpk. Hendra / Ibu Maya" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input type="text" name="pic_name" x-model="{{ $modelVar }}.pic_name" placeholder="Contoh: Bpk. Hendra / Ibu Maya" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input type="text" :value="{{ $modelVar }}.pic_name || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor WhatsApp / HP</label>
                @if($isCreate)
                    <input type="text" name="phone" placeholder="Contoh: 081290008888" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input type="text" name="phone" x-model="{{ $modelVar }}.phone" placeholder="Contoh: 081290008888" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input type="text" :value="{{ $modelVar }}.phone || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Resmi Klien</label>
                @if($isCreate)
                    <input type="email" name="email" placeholder="import@perusahaan.co.id" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input type="email" name="email" x-model="{{ $modelVar }}.email" placeholder="import@perusahaan.co.id" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input type="email" :value="{{ $modelVar }}.email || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kota / Kawasan Industri</label>
                @if($isCreate)
                    <input type="text" name="city" placeholder="Contoh: Cikarang / Jakarta Utara" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input type="text" name="city" x-model="{{ $modelVar }}.city" placeholder="Contoh: Cikarang / Jakarta Utara" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input type="text" :value="{{ $modelVar }}.city || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Termin Kredit (TOP Hari)</label>
                @if($isCreate)
                    <input type="number" step="any" name="payment_terms_days" value="14" min="0" max="365" class="input-apple !h-9 !text-xs font-mono w-full">
                @elseif($isEdit)
                    <input type="number" step="any" name="payment_terms_days" x-model="{{ $modelVar }}.payment_terms_days" min="0" max="365" class="input-apple !h-9 !text-xs font-mono w-full">
                @else
                    <input type="number" step="any" :value="{{ $modelVar }}.payment_terms_days ?? 14" readonly class="input-apple !h-9 !text-xs font-mono w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Limit Kredit (Rp)</label>
                @if($isCreate)
                    <input type="number" name="credit_limit_idr" value="0" min="0" step="any" class="input-apple !h-9 !text-xs font-mono w-full">
                @elseif($isEdit)
                    <input type="number" name="credit_limit_idr" x-model="{{ $modelVar }}.credit_limit_idr" min="0" step="any" class="input-apple !h-9 !text-xs font-mono w-full">
                @else
                    <input type="number" step="any" :value="{{ $modelVar }}.credit_limit_idr ?? 0" readonly class="input-apple !h-9 !text-xs font-mono w-full {{ $roClass }}">
                @endif
            </div>
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Alamat Domisili Perusahaan</label>
            @if($isCreate)
                <textarea name="address" rows="2" placeholder="Jalan, Kawasan Industri, Gedung, Kota, Kode Pos" class="input-apple !py-2 !text-xs w-full"></textarea>
            @elseif($isEdit)
                <textarea name="address" x-model="{{ $modelVar }}.address" rows="2" placeholder="Jalan, Kawasan Industri, Gedung, Kota, Kode Pos" class="input-apple !py-2 !text-xs w-full"></textarea>
            @else
                <textarea :value="{{ $modelVar }}.address || ''" rows="2" readonly class="input-apple !py-2 !text-xs w-full {{ $roClass }}"></textarea>
            @endif
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Klien</label>
            @if($isCreate)
                <textarea name="notes" rows="2" placeholder="Catatan operasional, preferensi penagihan, atau instruksi khusus PPJK" class="input-apple !py-2 !text-xs w-full"></textarea>
            @elseif($isEdit)
                <textarea name="notes" x-model="{{ $modelVar }}.notes" rows="2" placeholder="Catatan operasional, preferensi penagihan, atau instruksi khusus PPJK" class="input-apple !py-2 !text-xs w-full"></textarea>
            @else
                <textarea :value="{{ $modelVar }}.notes || ''" rows="2" readonly class="input-apple !py-2 !text-xs w-full {{ $roClass }}"></textarea>
            @endif
        </div>
    </div>
</div>
