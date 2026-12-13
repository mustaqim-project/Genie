@php
    $mode = $mode ?? 'create';
    $modelVar = $modelVar ?? ($mode === 'detail' ? 'detailClient' : 'editClient');
    $isCreate = $mode === 'create';
    $isEdit = $mode === 'edit';
    $isDetail = $mode === 'detail';
    $roClass = $isDetail ? 'bg-black/[0.03] dark:bg-white/[0.04] cursor-default text-slate-700 dark:text-slate-200' : '';
@endphp

<div class="space-y-4">
    <div class="space-y-3">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Identitas &amp; Legalitas Dasar</div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2">
                <label for="crm-{{ $mode }}-name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">
                    Nama Perusahaan / Importir @if(!$isDetail)<span class="text-rose-500">*</span>@endif
                </label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-name" type="text" name="name" required placeholder="Contoh: PT. JINDI MATERIAL INDONESIA" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-name" type="text" name="name" x-model="{{ $modelVar }}.name" required placeholder="Contoh: PT. JINDI MATERIAL INDONESIA" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input id="crm-{{ $mode }}-name" type="text" :value="{{ $modelVar }}.name || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label for="crm-{{ $mode }}-client-type" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tipe Klien / Usaha</label>
                @if($isCreate)
                    <select id="crm-{{ $mode }}-client-type" name="client_type" class="input-apple !h-9 !text-xs w-full">
                        @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                @elseif($isEdit)
                    <select id="crm-{{ $mode }}-client-type" name="client_type" x-model="{{ $modelVar }}.client_type" class="input-apple !h-9 !text-xs w-full">
                        @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                @else
                    <select id="crm-{{ $mode }}-client-type" :value="{{ $modelVar }}.client_type || 'IMPORTIR_UMUM'" disabled class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                        @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label for="crm-{{ $mode }}-npwp" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NPWP Perusahaan (16 Digit)</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-npwp" type="text" name="npwp" placeholder="Contoh: 75.296.714.1-041.000" class="input-apple !h-9 !text-xs font-mono w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-npwp" type="text" name="npwp" x-model="{{ $modelVar }}.npwp" placeholder="Contoh: 75.296.714.1-041.000" class="input-apple !h-9 !text-xs font-mono w-full">
                @else
                    <input id="crm-{{ $mode }}-npwp" type="text" :value="{{ $modelVar }}.npwp || ''" readonly class="input-apple !h-9 !text-xs font-mono w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label for="crm-{{ $mode }}-nib" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NIB (Nomor Induk Berusaha)</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-nib" type="text" name="nib" placeholder="Contoh: 1234567890123" class="input-apple !h-9 !text-xs font-mono w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-nib" type="text" name="nib" x-model="{{ $modelVar }}.nib" placeholder="Contoh: 1234567890123" class="input-apple !h-9 !text-xs font-mono w-full">
                @else
                    <input id="crm-{{ $mode }}-nib" type="text" :value="{{ $modelVar }}.nib || ''" readonly class="input-apple !h-9 !text-xs font-mono w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label for="crm-{{ $mode }}-sk-exp" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Masa Berlaku Surat Kuasa PPJK</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-sk-exp" type="date" name="surat_kuasa_expired_at" value="{{ now()->addYear()->format('Y-m-d') }}" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-sk-exp" type="date" name="surat_kuasa_expired_at" x-model="{{ $modelVar }}.surat_kuasa_expired_at" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input id="crm-{{ $mode }}-sk-exp" type="date" :value="{{ $modelVar }}.surat_kuasa_expired_at_input || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
        </div>
    </div>

    <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] space-y-3">
        <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Kontak Utama, Alamat &amp; Kredit</div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label for="crm-{{ $mode }}-pic" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama PIC (Contact Person)</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-pic" type="text" name="pic_name" placeholder="Contoh: Bpk. Hendra / Ibu Maya" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-pic" type="text" name="pic_name" x-model="{{ $modelVar }}.pic_name" placeholder="Contoh: Bpk. Hendra / Ibu Maya" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input id="crm-{{ $mode }}-pic" type="text" :value="{{ $modelVar }}.pic_name || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label for="crm-{{ $mode }}-phone" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor WhatsApp / HP</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-phone" type="text" name="phone" placeholder="Contoh: 081290008888" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-phone" type="text" name="phone" x-model="{{ $modelVar }}.phone" placeholder="Contoh: 081290008888" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input id="crm-{{ $mode }}-phone" type="text" :value="{{ $modelVar }}.phone || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label for="crm-{{ $mode }}-email" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Resmi Klien</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-email" type="email" name="email" placeholder="import@perusahaan.co.id" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-email" type="email" name="email" x-model="{{ $modelVar }}.email" placeholder="import@perusahaan.co.id" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input id="crm-{{ $mode }}-email" type="email" :value="{{ $modelVar }}.email || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label for="crm-{{ $mode }}-city" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kota / Kawasan Industri</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-city" type="text" name="city" placeholder="Contoh: Cikarang / Jakarta Utara" class="input-apple !h-9 !text-xs w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-city" type="text" name="city" x-model="{{ $modelVar }}.city" placeholder="Contoh: Cikarang / Jakarta Utara" class="input-apple !h-9 !text-xs w-full">
                @else
                    <input id="crm-{{ $mode }}-city" type="text" :value="{{ $modelVar }}.city || ''" readonly class="input-apple !h-9 !text-xs w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label for="crm-{{ $mode }}-top" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Termin Kredit (TOP Hari)</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-top" type="number" step="any" name="payment_terms_days" value="14" min="0" max="365" class="input-apple !h-9 !text-xs font-mono tabular-nums w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-top" type="number" step="any" name="payment_terms_days" x-model="{{ $modelVar }}.payment_terms_days" min="0" max="365" class="input-apple !h-9 !text-xs font-mono tabular-nums w-full">
                @else
                    <input id="crm-{{ $mode }}-top" type="number" step="any" :value="{{ $modelVar }}.payment_terms_days ?? 14" readonly class="input-apple !h-9 !text-xs font-mono tabular-nums w-full {{ $roClass }}">
                @endif
            </div>
            <div>
                <label for="crm-{{ $mode }}-credit-limit" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Limit Kredit (Rp)</label>
                @if($isCreate)
                    <input id="crm-{{ $mode }}-credit-limit" type="number" name="credit_limit_idr" value="0" min="0" step="any" class="input-apple !h-9 !text-xs font-mono tabular-nums w-full">
                @elseif($isEdit)
                    <input id="crm-{{ $mode }}-credit-limit" type="number" name="credit_limit_idr" x-model="{{ $modelVar }}.credit_limit_idr" min="0" step="any" class="input-apple !h-9 !text-xs font-mono tabular-nums w-full">
                @else
                    <input id="crm-{{ $mode }}-credit-limit" type="number" step="any" :value="{{ $modelVar }}.credit_limit_idr ?? 0" readonly class="input-apple !h-9 !text-xs font-mono tabular-nums w-full {{ $roClass }}">
                @endif
            </div>
        </div>

        <div>
            <label for="crm-{{ $mode }}-address" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Alamat Domisili Perusahaan</label>
            @if($isCreate)
                <textarea id="crm-{{ $mode }}-address" name="address" rows="2" placeholder="Jalan, Kawasan Industri, Gedung, Kota, Kode Pos" class="input-apple !py-2 !text-xs w-full"></textarea>
            @elseif($isEdit)
                <textarea id="crm-{{ $mode }}-address" name="address" x-model="{{ $modelVar }}.address" rows="2" placeholder="Jalan, Kawasan Industri, Gedung, Kota, Kode Pos" class="input-apple !py-2 !text-xs w-full"></textarea>
            @else
                <textarea id="crm-{{ $mode }}-address" :value="{{ $modelVar }}.address || ''" rows="2" readonly class="input-apple !py-2 !text-xs w-full {{ $roClass }}"></textarea>
            @endif
        </div>

        <div>
            <label for="crm-{{ $mode }}-notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Klien</label>
            @if($isCreate)
                <textarea id="crm-{{ $mode }}-notes" name="notes" rows="2" placeholder="Catatan operasional, preferensi penagihan, atau instruksi khusus PPJK" class="input-apple !py-2 !text-xs w-full"></textarea>
            @elseif($isEdit)
                <textarea id="crm-{{ $mode }}-notes" name="notes" x-model="{{ $modelVar }}.notes" rows="2" placeholder="Catatan operasional, preferensi penagihan, atau instruksi khusus PPJK" class="input-apple !py-2 !text-xs w-full"></textarea>
            @else
                <textarea id="crm-{{ $mode }}-notes" :value="{{ $modelVar }}.notes || ''" rows="2" readonly class="input-apple !py-2 !text-xs w-full {{ $roClass }}"></textarea>
            @endif
        </div>
    </div>
</div>
