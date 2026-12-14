@php
    $modalId = $modalId ?? 'modal-pull-ceisa';
    $docCode = $docCode ?? '20';
    $docTitle = $docTitle ?? ($docCode === '30' ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)');
    $sampleAju = $sampleAju ?? ($docCode === '30' ? '00003001020320261214000001' : '00002001020320261214000001');
    $clientOptions = $clients ?? \App\Models\Client::where('is_active', true)->orderBy('name')->get(['id', 'name', 'npwp']);
    $oldDocCode = old('pull_doc_code');
    $shouldAutoOpen = (($errors->has('nomor_aju') || $errors->has('ceisa_file')) && $oldDocCode === $docCode);
@endphp

<div id="{{ $modalId }}"
     x-data="{
        nomorAju: @js($oldDocCode === $docCode ? (string) old('nomor_aju', '') : ''),
        hasFile: false,
        submitting: false,
        cleanAju() {
            return (this.nomorAju || '').replace(/[^0-9A-Za-z]/g, '');
        }
     }"
     @keydown.escape.window="document.getElementById('{{ $modalId }}').classList.add('hidden')"
     class="{{ $shouldAutoOpen ? '' : 'hidden' }} fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
     role="dialog"
     aria-modal="true"
     aria-labelledby="{{ $modalId }}-title">
    <div onclick="document.getElementById('{{ $modalId }}').classList.add('hidden')"
         class="fixed inset-0 bg-black/55 dark:bg-black/75"></div>

    <div class="relative z-10 w-full sm:max-w-lg max-h-[94vh] bg-white dark:bg-[#1C1C1E] rounded-t-[26px] sm:rounded-[22px] border border-black/[0.08] dark:border-white/[0.12] shadow-2xl text-xs flex flex-col overflow-hidden">
        <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
            <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
        </div>

        <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-9 h-9 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                    <i data-lucide="download-cloud" class="w-4 h-4"></i>
                </div>
                <div class="min-w-0">
                    <h3 id="{{ $modalId }}-title" class="text-sm font-bold text-slate-900 dark:text-white truncate">
                        Tarik &amp; Buat {{ $docTitle }} dari CEISA
                    </h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                        Masukkan Nomor Aju untuk menarik data pabean dan membuat dokumen &amp; proyek otomatis di GENIE.
                    </p>
                </div>
            </div>
            <button type="button"
                    onclick="document.getElementById('{{ $modalId }}').classList.add('hidden')"
                    class="w-9 h-9 rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-black/[0.04] dark:hover:bg-white/[0.08] flex items-center justify-center shrink-0 cursor-pointer"
                    aria-label="Tutup Modal Tarik CEISA">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="{{ $actionRoute }}"
              method="POST"
              enctype="multipart/form-data"
              @submit="submitting = true"
              class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1">
            @csrf
            <input type="hidden" name="pull_doc_code" value="{{ $docCode }}">

            <div>
                <div class="flex items-center justify-between gap-2 mb-1.5">
                    <label for="{{ $modalId }}_nomor_aju" class="block font-semibold text-slate-700 dark:text-slate-200">
                        Nomor Aju CEISA 4.0 <span x-show="!hasFile" class="text-rose-500">*</span><span x-show="hasFile" x-cloak class="text-slate-400 font-normal">(Otomatis dari file jika kosong)</span>
                    </label>
                    <span class="font-mono text-[11px] tabular-nums"
                          :class="cleanAju().length >= 26 ? 'text-emerald-600 dark:text-emerald-400 font-semibold' : 'text-slate-400'"
                          x-text="cleanAju().length + ' / 26 karakter'"></span>
                </div>
                <input id="{{ $modalId }}_nomor_aju"
                       type="text"
                       name="nomor_aju"
                       x-model="nomorAju"
                       @input="nomorAju = $event.target.value.replace(/\s+/g, '')"
                       :required="!hasFile"
                       minlength="10"
                       maxlength="35"
                       autocomplete="off"
                       placeholder="Contoh: {{ $sampleAju }}"
                       class="w-full h-10 px-3.5 rounded-xl border border-black/15 dark:border-white/15 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                <p class="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                    Jika Nomor Aju belum ada di GENIE, sistem otomatis membuat dokumen {{ $docTitle }}, proyek pengapalan, serta menyinkronkan pos barang &amp; status CEISA. Jika sudah ada, datanya diperbarui.
                </p>
                @if($shouldAutoOpen && $errors->has('nomor_aju'))
                    <p class="mt-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $errors->first('nomor_aju') }}</p>
                @endif
            </div>

            <div>
                <label for="{{ $modalId }}_ceisa_file" class="block font-semibold text-slate-700 dark:text-slate-200 mb-1.5">
                    File Ekspor Portal CEISA <span class="text-slate-400 font-normal">(Direkomendasikan: .xlsx / .xls / .json / .pdf)</span>
                </label>
                <input id="{{ $modalId }}_ceisa_file"
                       type="file"
                       name="ceisa_file"
                       accept=".xlsx,.xls,.json,.pdf"
                       @change="hasFile = ($event.target.files && $event.target.files.length > 0)"
                       class="w-full px-3 py-2 rounded-xl border border-dashed border-black/15 dark:border-white/15 bg-black/[0.015] dark:bg-white/[0.03] text-slate-700 dark:text-slate-200 text-[11px] file:mr-3 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7]">
                <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
                    Open API status CEISA hanya mengembalikan status &amp; respon resmi. Unggah file Excel ekspor dari Portal CEISA 4.0 untuk mengisi otomatis entitas, dokumen, nilai CIF/FOB, &amp; rincian barang (Nomor Aju otomatis terbaca dari Excel).
                </p>
                @if($shouldAutoOpen && $errors->has('ceisa_file'))
                    <p class="mt-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ $errors->first('ceisa_file') }}</p>
                @endif
            </div>

            <div>
                <label for="{{ $modalId }}_client_id" class="block font-semibold text-slate-700 dark:text-slate-200 mb-1.5">
                    Klien / Perusahaan <span class="text-slate-400 font-normal">(Opsional)</span>
                </label>
                <select id="{{ $modalId }}_client_id"
                        name="client_id"
                        class="w-full h-10 px-3 rounded-xl border border-black/15 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Deteksi otomatis dari NPWP / Nama di CEISA --</option>
                    @foreach($clientOptions as $client)
                        <option value="{{ $client->id }}" {{ old('client_id') == $client->id ? 'selected' : '' }}>
                            {{ $client->name }}{{ !empty($client->npwp) ? ' (NPWP: ' . $client->npwp . ')' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <span class="block font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Setelah Berhasil Ditarik</span>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.015] dark:bg-white/[0.03] cursor-pointer hover:border-[#0284c7]/50">
                        <input type="radio" name="after_action" value="show" class="text-[#0284c7] focus:ring-[#0284c7]" {{ old('after_action', 'show') === 'show' ? 'checked' : '' }}>
                        <span class="text-slate-800 dark:text-slate-200 font-medium">Buka Detail Dokumen</span>
                    </label>
                    <label class="flex items-center gap-2 p-2.5 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.015] dark:bg-white/[0.03] cursor-pointer hover:border-[#0284c7]/50">
                        <input type="radio" name="after_action" value="edit" class="text-[#0284c7] focus:ring-[#0284c7]" {{ old('after_action') === 'edit' ? 'checked' : '' }}>
                        <span class="text-slate-800 dark:text-slate-200 font-medium">Lanjut Edit Wizard</span>
                    </label>
                </div>
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end gap-2">
                <button type="button"
                        onclick="document.getElementById('{{ $modalId }}').classList.add('hidden')"
                        class="btn-apple-gray !h-10 !px-4 !text-xs cursor-pointer">
                    Batal
                </button>
                <button type="submit"
                        :disabled="submitting || (!hasFile && cleanAju().length < 10)"
                        class="btn-apple-filled !h-10 !px-4 !text-xs inline-flex items-center gap-1.5 disabled:opacity-50 cursor-pointer">
                    <template x-if="!submitting">
                        <span class="inline-flex items-center gap-1.5">
                            <i data-lucide="download-cloud" class="w-3.5 h-3.5 shrink-0"></i>
                            <span x-text="hasFile && cleanAju().length < 10 ? 'Impor Excel &amp; Buat ke GENIE' : 'Tarik &amp; Buat ke GENIE'">Tarik &amp; Buat ke GENIE</span>
                        </span>
                    </template>
                    <template x-if="submitting">
                        <span class="inline-flex items-center gap-1.5">
                            <i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin shrink-0"></i>
                            <span x-text="hasFile ? 'Mengimpor Excel &amp; Sinkron CEISA...' : 'Menarik dari CEISA...'">Menarik dari CEISA...</span>
                        </span>
                    </template>
                </button>
            </div>
        </form>
    </div>
</div>
