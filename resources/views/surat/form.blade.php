@php
    $isEdit = $surat->exists;
    $isRevision = $isEdit && $surat->status_terkini === \App\Models\Surat::PERLU_REVISI;
    $initialTpl = $surat->template;
    $signatureUrl = auth()->user()->path_tanda_tangan ? route('profil.signature.show') : null;
@endphp

@extends('layouts.app', [
    'title' => $isEdit ? ($isRevision ? 'Revisi Surat' : 'Edit Pengajuan Surat') : 'Buat & Kirim Surat Baru',
    'subtitle' => 'Pilihan tambahan untuk menyusun surat di WKMail atau mengeditnya di Microsoft Word.',
])

@section('content')
    <div class="mx-auto max-w-5xl">
        @if($isEdit && $surat->catatan_admin && $surat->status_terkini === \App\Models\Surat::PERLU_REVISI)
            <div class="mb-3 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs text-rose-900">
                <span class="font-bold">Catatan Revisi dari Admin Surat Rektorat:</span> {{ $surat->catatan_admin }}
            </div>
        @endif

        <div class="card"
             x-data="{
                loadingTpl: false,
                importingWord: false,
                wordStatus: '',
                wordError: '',
                kodePengirim: @js(old('kode_pengirim_surat', $surat->kode_pengirim_surat ?? $kodePengirimDefault)),
                kodeBidang: @js(old('kode_bidang', $surat->kode_bidang ?? '')),
                nomorBerikutnya: @js($nomorBerikutnya),
                nomorSaatIni: @js($komponenNomorSaatIni),
                bulanNomor: @js($bulanNomor),
                tahunNomor: @js($tahunNomor),
                isiSurat: @js(old('isi_surat', $surat->isi_surat ?? '')),
                signatureUrl: @js($signatureUrl),
                kopUrl: '{{ $initialTpl?->path_kop ? route('template.kop', $initialTpl) : asset('kop-ukwk.jpeg') }}',
                fileTplUrl: '{{ $initialTpl?->path_file_template ? route('template.unduh', $initialTpl) : asset('kop-ukwk.docx') }}',
                fileTplNama: '{{ $initialTpl?->nama_file_template ?? 'Kop-Surat-UKWK.docx' }}',
                get nomorPreview() {
                    if (!this.kodePengirim || !this.kodeBidang) return 'Pilih kode pengirim dan kode bidang';
                    const existing = this.nomorSaatIni && this.nomorSaatIni.kode_pengirim === this.kodePengirim
                        ? this.nomorSaatIni
                        : null;
                    const sequence = existing ? existing.urut : (this.nomorBerikutnya[this.kodePengirim] || 1);
                    const month = existing ? existing.bulan : this.bulanNomor;
                    const year = existing ? existing.tahun : this.tahunNomor;
                    return `${String(sequence).padStart(3, '0')}/${this.kodePengirim}/${this.kodeBidang}/${month}/${year}`;
                },
                get signaturePreview() {
                    const lines = String(this.isiSurat || '').replace(/\r\n?/g, '\n').trim().split('\n');
                    const marker = /^(Scientia\s+ad\s+Laborem|Hormat\s+kami)\s*,?$/i;
                    const closingIndex = lines.findIndex(line => marker.test(line.trim()));
                    if (closingIndex < 0) {
                        return { body: lines.join('\n').trim(), closing: [], signer: [] };
                    }

                    const closing = [];
                    let index = closingIndex;
                    while (index < lines.length) {
                        const line = lines[index].trim();
                        if (!line && closing.length) {
                            index++;
                            continue;
                        }
                        if (!marker.test(line)) break;
                        closing.push(line);
                        index++;
                    }

                    return {
                        body: lines.slice(0, closingIndex).join('\n').trim(),
                        closing,
                        signer: lines.slice(index).map(line => line.trim()).filter(Boolean),
                    };
                },
                pilihTemplate(e) {
                    const id = e.target.value;
                    if (!id) {
                        this.kopUrl = '{{ asset('kop-ukwk.jpeg') }}';
                        this.fileTplUrl = '{{ asset('kop-ukwk.docx') }}';
                        this.fileTplNama = 'Kop-Surat-UKWK.docx';
                        return;
                    }
                    this.loadingTpl = true;
                    fetch(`{{ url('/template') }}/${id}/render`, {
                        headers: { 'Accept': 'application/json' }
                    })
                    .then(r => r.json())
                    .then(data => {
                        this.$refs.perihal.value = data.perihal;
                        this.isiSurat = data.isi;
                        this.$refs.isi.value = data.isi;
                        this.sinkronkanNomor();
                        this.kopUrl = data.kop_url || '{{ asset('kop-ukwk.jpeg') }}';
                        this.fileTplUrl = data.file_template_url || '{{ asset('kop-ukwk.docx') }}';
                        this.fileTplNama = data.nama_file_template || 'Kop-Surat-UKWK.docx';
                    })
                    .finally(() => { this.loadingTpl = false; });
                },
                sinkronkanNomor() {
                    const nomor = this.$refs.nomor ? this.$refs.nomor.value.trim() : '';
                    if (!nomor || !this.$refs.isi) return;
                    const lines = String(this.isiSurat || '').replace(/\r\n?/g, '\n').split('\n');
                    const index = lines.findIndex(line => /^\s*Nomor\s*:/i.test(line));
                    if (index < 0) return;
                    lines[index] = lines[index].replace(/^(\s*Nomor\s*:\s*).*$/i, (_, prefix) => prefix + nomor);
                    this.isiSurat = lines.join('\n');
                    this.$refs.isi.value = this.isiSurat;
                },
                unduhDrafWord() {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.action = '{{ route('surat.word-draft') }}';
                    const fields = {
                        _token: '{{ csrf_token() }}',
                        nomor_surat: this.$refs.nomor ? this.$refs.nomor.value : '',
                        tanggal_surat: this.$refs.tanggal ? this.$refs.tanggal.value : '',
                        perihal: this.$refs.perihal ? this.$refs.perihal.value : '',
                        isi_surat: this.$refs.isi ? this.$refs.isi.value : '',
                    };
                    for (const [k, v] of Object.entries(fields)) {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = k;
                        input.value = v;
                        form.appendChild(input);
                    }
                    document.body.appendChild(form);
                    form.submit();
                    document.body.removeChild(form);
                },
                imporDariWord(e) {
                    const file = e.target.files[0];
                    if (!file) return;
                    this.importingWord = true;
                    this.wordStatus = '';
                    this.wordError = '';

                    const fd = new FormData();
                    fd.append('_token', '{{ csrf_token() }}');
                    fd.append('file_word', file);

                    fetch('{{ route('surat.import-word') }}', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json' },
                        body: fd,
                    })
                    .then(async r => {
                        const data = await r.json();
                        if (!r.ok || !data.ok) {
                            throw new Error(data.message || 'Gagal membaca berkas Word (.docx).');
                        }
                        if (data.perihal && this.$refs.perihal) {
                            this.$refs.perihal.value = data.perihal;
                        }
                        if (typeof data.isi_surat === 'string' && this.$refs.isi) {
                            this.isiSurat = data.isi_surat;
                            this.$refs.isi.value = data.isi_surat;
                            this.sinkronkanNomor();
                        }
                        this.wordStatus = `Isi surat berhasil disinkronkan dari berkas Word '${data.nama_file}' dan akan dilampirkan otomatis saat disimpan.`;
                    })
                    .catch(err => {
                        this.wordError = err.message || 'Pastikan berkas berformat Microsoft Word (.docx).';
                    })
                    .finally(() => {
                        this.importingWord = false;
                    });
                }
             }">
            <div class="card-header">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="card-title">{{ $isEdit ? ($isRevision ? 'Editor / Revisi Surat (' . $surat->nomor_surat . ')' : 'Editor / Edit Pengajuan (' . $surat->nomor_surat . ')') : 'Editor Surat (Opsional)' }}</h2>
                    <button type="button" @click="unduhDrafWord()" class="btn-secondary btn-sm text-brand-700 border-brand-200 bg-brand-50/60 hover:bg-brand-100/70">
                        ↓ Edit Surat Ini di Microsoft Word (.docx)
                    </button>
                    @unless($isEdit)
                        <a href="{{ route('surat.create') }}" class="btn-secondary btn-sm">Kembali ke formulir tautan Drive</a>
                    @endunless
                </div>
                <a href="{{ $isEdit ? route('surat.show', $surat) : route('surat.index') }}" class="btn-secondary btn-sm">Kembali</a>
            </div>

            <form method="POST"
                  action="{{ $isEdit ? route('surat.update', $surat) : route('surat.editor.store') }}"
                  enctype="multipart/form-data"
                  class="card-body space-y-3">
                @csrf
                @if($isEdit)
                    @method('PUT')
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
                    <div class="sm:col-span-2 lg:col-span-4">
                        <label class="form-label">Template & Kop Surat Otomatis</label>
                        <select name="id_template" @change="pilihTemplate($event)" class="form-input">
                            <option value="">— Pilih Template Isi Otomatis —</option>
                            @foreach($templates as $tpl)
                                <option value="{{ $tpl->id_template }}" @selected(old('id_template', $surat->id_template) == $tpl->id_template)>
                                    {{ $tpl->nama_template }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="lg:col-span-3">
                        <label for="kode_pengirim_surat" class="form-label">Pengirim <span class="text-rose-600">*</span></label>
                        <select id="kode_pengirim_surat" name="kode_pengirim_surat" x-model="kodePengirim"
                                @change="$nextTick(() => sinkronkanNomor())" required class="form-input">
                            @foreach($kodePengirimOptions as $kode => $nama)
                                <option value="{{ $kode }}">{{ $nama }} ({{ $kode }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lg:col-span-3">
                        <label for="kode_bidang" class="form-label">Kode Bidang <span class="text-rose-600">*</span></label>
                        <select id="kode_bidang" name="kode_bidang" x-model="kodeBidang"
                                @change="$nextTick(() => sinkronkanNomor())" required class="form-input">
                            <option value="">Pilih kode bidang</option>
                            @foreach($kodeBidangPilihan as $bidang)
                                <option value="{{ $bidang->kode_bidang }}">{{ $bidang->kode_bidang }} — {{ $bidang->nama_bidang }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="lg:col-span-3">
                        <label for="nomor_surat" class="form-label">Nomor Surat Otomatis</label>
                        <input x-ref="nomor" id="nomor_surat" :value="nomorPreview" disabled class="form-input bg-slate-100 font-mono disabled:cursor-not-allowed disabled:opacity-100">
                    </div>
                    <div class="lg:col-span-6">
                        <label class="form-label">Tanggal Surat <span class="text-rose-600">*</span></label>
                        <input x-ref="tanggal" type="date" name="tanggal_surat"
                               value="{{ old('tanggal_surat', $surat->tanggal_surat?->format('Y-m-d') ?? now()->toDateString()) }}"
                               required class="form-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 lg:grid-cols-12">
                    <div class="lg:col-span-8">
                        <label class="form-label">Perihal Surat <span class="text-rose-600">*</span></label>
                        <input x-ref="perihal" type="text" name="perihal"
                               value="{{ old('perihal', $surat->perihal) }}" required
                               placeholder="Contoh: Permohonan Izin Pelaksanaan Seminar Nasional" class="form-input">
                    </div>
                    <div class="lg:col-span-4">
                        <label class="form-label">Pengirim & Unit Asal</label>
                        <input type="text" disabled
                               value="{{ auth()->user()->nama }} ({{ auth()->user()->unit?->nama_unit ?? '-' }})"
                               class="form-input bg-slate-100 text-slate-600">
                    </div>
                </div>

                <p class="rounded-lg bg-slate-50 px-3 py-2 text-[11px] text-slate-500">
                    Nomor surat dibuat otomatis berdasarkan kode pengirim dan kode bidang. Admin Rektorat dapat mengoreksi kode bidang saat validasi; nomor agenda tetap diterbitkan terpisah oleh Admin.
                </p>

                <!-- Panel Integrasi Microsoft Word (.docx) -->
                <div class="rounded-xl border border-brand-200 bg-brand-50/40 p-3">
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-brand-800">
                                Mode Edit dengan Microsoft Word (.docx) Ber-Kop Resmi UKWK
                            </p>
                            <p class="text-[11px] text-slate-600 leading-snug">
                                1) Klik <span class="font-semibold text-brand-700">Unduh Draf .docx</span> untuk mengedit surat di Microsoft Word →
                                2) Simpan di Word lalu pilih berkasnya pada tombol <span class="font-semibold text-brand-700">Impor Hasil Edit Word</span> agar isi surat di web otomatis diperbarui.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button type="button" @click="unduhDrafWord()"
                                    class="btn-secondary btn-sm border-brand-300 bg-white text-brand-700 hover:bg-brand-50">
                                ↓ 1. Unduh Draf .docx
                            </button>
                            <label class="btn-primary btn-sm cursor-pointer">
                                <span x-show="!importingWord">↑ 2. Impor Hasil Edit Word (.docx)</span>
                                <span x-show="importingWord" x-cloak>Membaca Word...</span>
                                <input type="file" name="file_word_edit" accept=".docx" class="hidden" @change="imporDariWord($event)">
                            </label>
                        </div>
                    </div>

                    <template x-if="wordStatus">
                        <div class="mt-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-800" x-text="'✓ ' + wordStatus"></div>
                    </template>
                    <template x-if="wordError">
                        <div class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-medium text-rose-800" x-text="'⚠ ' + wordError"></div>
                    </template>
                </div>

                <div>
                    <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
                        <label class="form-label mb-0">Isi / Ringkasan Surat (Otomatis Sinkron dengan Word)</label>
                        <template x-if="fileTplUrl">
                            <a :href="fileTplUrl" class="text-[11px] font-semibold text-brand-600 hover:underline">
                                Unduh Kop Kosong (<span x-text="fileTplNama"></span>)
                            </a>
                        </template>
                    </div>
                    <template x-if="kopUrl">
                        <div class="mb-1.5 rounded-t-xl border border-b-0 border-slate-300 bg-white p-2 text-center">
                            <img :src="kopUrl" alt="Kop Surat UKWK" class="mx-auto max-h-20 object-contain">
                        </div>
                    </template>
                    <textarea x-ref="isi" x-model="isiSurat" name="isi_surat" rows="7"
                              placeholder="Tuliskan isi surat di sini, pilih template di atas, atau impor dari berkas Microsoft Word (.docx)..."
                              class="form-input font-mono text-xs leading-relaxed">{{ old('isi_surat', $surat->isi_surat) }}</textarea>
                    <div class="mt-2 rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm">
                        <div class="mb-2 flex items-center justify-between gap-2 border-b border-slate-200 pb-2">
                            <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pratinjau Format Surat</h3>
                            <span class="text-[10px] text-slate-400">Isi rata kiri-kanan • tanda tangan rata kanan</span>
                        </div>
                        <div class="font-serif text-xs leading-relaxed text-slate-800">
                            <div class="whitespace-pre-wrap text-justify break-words" x-text="signaturePreview.body || 'Isi surat akan tampil di sini.'"></div>
                            <div x-show="signaturePreview.closing.length || signaturePreview.signer.length || signatureUrl"
                                 class="mt-4 ml-auto max-w-[16rem] whitespace-pre-line text-right">
                                <template x-for="(line, index) in signaturePreview.closing" :key="'closing-' + index">
                                    <p x-text="line"></p>
                                </template>
                                @if($signatureUrl)
                                    <img src="{{ $signatureUrl }}" alt="Tanda tangan profil"
                                         class="ml-auto my-1 block max-h-14 max-w-36 object-contain">
                                @endif
                                <div x-show="!signatureUrl && signaturePreview.signer.length" class="h-8"></div>
                                <template x-for="(line, index) in signaturePreview.signer" :key="'signer-' + index">
                                    <p x-text="line"></p>
                                </template>
                            </div>
                        </div>
                        <p class="mt-2 text-[10px] text-slate-400">
                            @if($signatureUrl)
                                Tanda tangan diambil dari profil dan disimpan sebagai salinan saat surat dikirim.
                            @else
                                Unggah tanda tangan di Profil & Keamanan untuk menampilkannya pada dokumen.
                            @endif
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-2.5">
                    <div class="flex-1 min-w-[260px]">
                        <label class="form-label">Lampiran Tambahan (PDF/Word/Excel/Gambar/ZIP, maks. 10 MB)</label>
                        <input type="file" name="lampiran[]" multiple
                               accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.zip"
                               class="block w-full rounded-lg border border-slate-300 bg-slate-50 p-1.5 text-xs text-slate-700 file:mr-2.5 file:rounded-md file:border-0 file:bg-brand-600 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white hover:file:bg-brand-700">
                    </div>
                    <div class="flex items-center gap-2 pt-3">
                        <a href="{{ $isEdit ? route('surat.show', $surat) : route('surat.index') }}" class="btn-secondary">Batal</a>
                        <button type="submit" class="btn-primary">
                            {{ $isEdit ? ($isRevision ? 'Simpan & Kirim Ulang' : 'Simpan Perubahan') : 'Kirim Surat ke Rektorat' }}
                        </button>
                    </div>
                </div>
            </form>
        </div>

        @if($isEdit && $surat->lampiran->isNotEmpty())
            <div class="card mt-3">
                <div class="card-header">
                    <h3 class="card-title">Lampiran Saat Ini ({{ $surat->lampiran->count() }})</h3>
                </div>
                <div class="card-body flex flex-wrap gap-2">
                    @foreach($surat->lampiran as $lamp)
                        <div class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs">
                            <a href="{{ route('lampiran.unduh', $lamp) }}" class="font-semibold text-brand-600 hover:underline">{{ $lamp->nama_file }}</a>
                            <span class="text-slate-400">({{ $lamp->ukuran_label }})</span>
                            <form method="POST" action="{{ route('lampiran.destroy', $lamp) }}" onsubmit="return confirm('Hapus lampiran ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-rose-600 font-bold hover:underline">×</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endsection
