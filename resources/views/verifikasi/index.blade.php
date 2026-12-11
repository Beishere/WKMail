@extends('layouts.app', [
    'title' => 'Verifikasi & Klasifikasi Surat (Rektorat)',
    'subtitle' => 'Validasi kelengkapan surat dan klasifikasi kode sumber (A/B/C) serta bidang',
])

@section('content')
    <div class="mb-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex flex-wrap rounded-xl bg-white p-1 shadow-sm ring-1 ring-slate-200 text-xs font-semibold gap-1">
            <a href="{{ route('verifikasi.index', ['tab' => 'antrian']) }}"
               class="rounded-lg px-3 py-1.5 {{ $tab === 'antrian' ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-50' }}">
                Antrian Validasi ({{ $jumlah['antrian'] }})
            </a>
            <a href="{{ route('verifikasi.index', ['tab' => 'revisi']) }}"
               class="rounded-lg px-3 py-1.5 {{ $tab === 'revisi' ? 'bg-rose-600 text-white' : 'text-slate-600 hover:bg-slate-50' }}">
                Perlu Revisi / Perbaikan ({{ $jumlah['revisi'] }})
            </a>
            <a href="{{ route('verifikasi.index', ['tab' => 'tervalidasi']) }}"
               class="rounded-lg px-3 py-1.5 {{ $tab === 'tervalidasi' ? 'bg-brand-600 text-white' : 'text-slate-600 hover:bg-slate-50' }}">
                Telah Divalidasi
            </a>
        </div>

        <form method="GET" action="{{ route('verifikasi.index') }}" class="flex items-center gap-2 w-full sm:w-auto">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label for="sort" class="sr-only">Urutkan berdasarkan tanggal</label>
            <select id="sort" name="sort" class="form-input w-auto" onchange="this.form.submit()">
                <option value="terbaru" @selected($sort === 'terbaru')>Tanggal terbaru</option>
                <option value="terlama" @selected($sort === 'terlama')>Tanggal terlama</option>
            </select>
            <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari surat..." class="form-input flex-1 sm:w-56">
            <button type="submit" class="btn-secondary btn-sm">Cari</button>
        </form>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Nomor & Tanggal</th>
                    <th>Perihal</th>
                    <th>Pengirim & Sumber</th>
                    <th>Lampiran</th>
                    <th>Status</th>
                    <th></th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($surat as $s)
                    <tr>
                        <td>
                            <p class="font-mono text-xs font-semibold text-slate-800">{{ $s->nomor_surat ?: 'Nomor belum dicatat' }}</p>
                            <p class="text-xs text-slate-400">{{ $s->tanggal_surat?->format('d/m/Y') }}</p>
                            @if($s->nomor_agenda)
                                <p class="mt-0.5 font-mono text-[11px] text-brand-700">Agenda {{ $s->nomor_agenda }}/{{ $s->tahun_agenda }}</p>
                            @endif
                        </td>
                        <td class="whitespace-normal max-w-md">
                            <div class="flex items-center gap-2">
                                <x-sifat-badge :sifat="$s->sifat_surat" />
                                <a href="{{ route('surat.show', $s) }}" class="font-semibold text-slate-800 hover:text-brand-600">{{ $s->perihal }}</a>
                            </div>
                        </td>
                        <td class="text-xs">
                            <p class="font-medium text-slate-800">{{ $s->nama_pengirim_tampilan }}</p>
                            <p class="text-slate-400">
                                {{ $s->unit_pengirim_tampilan ?? '—' }}
                                @if($s->kode_sumber) · Kode {{ $s->kode_sumber }} @endif
                            </p>
                        </td>
                        <td class="text-xs text-slate-600">
                            {{ $s->lampiran->count() }} berkas
                            @if($s->tautan_dokumen)
                                <a href="{{ $s->tautan_dokumen }}" target="_blank" rel="noopener noreferrer" class="mt-1 block font-semibold text-brand-700 hover:underline">Buka Drive ↗</a>
                            @endif
                        </td>
                        <td><x-status-badge :status="$s->status_terkini" /></td>
                        <td class="text-right space-x-1.5">
                            @if($tab === 'revisi' && $s->nama_pengirim_eksternal)
                                <a href="{{ route('surat.eksternal.edit', $s) }}" class="btn-danger btn-sm">Perbaiki & Kirim Ulang</a>
                            @else
                                <a href="{{ route('surat.show', $s) }}" class="{{ $tab === 'antrian' ? 'btn-primary' : 'btn-secondary' }} btn-sm">
                                    {{ $tab === 'antrian' ? 'Periksa & Klasifikasi' : 'Detail' }}
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 text-center text-sm text-slate-400">Tidak ada surat pada tab ini.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($surat->hasPages())
            <div class="border-t border-slate-100 px-5 py-3">{{ $surat->links() }}</div>
        @endif
    </div>
@endsection
