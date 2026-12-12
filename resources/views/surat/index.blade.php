@php
    /** @var \App\Models\Pengguna $authUser */
    $authUser = auth()->user();
    $sortUrl = fn (string $column) => route('surat.index', array_merge(request()->except('page'), [
        'sort' => $column,
        'direction' => request('sort') === $column && request('direction') === 'asc' ? 'desc' : 'asc',
    ]));
    $sortIndicator = fn (string $column) => request('sort') === $column
        ? (request('direction') === 'desc' ? ' ↓' : ' ↑')
        : '';
@endphp

@extends('layouts.app', [
    'title' => $authUser->isPengirimInternal() ? 'Surat Saya' : 'Daftar & Arsip Surat',
    'subtitle' => 'Pencarian, filter klasifikasi, dan pengelolaan surat',
])

@section('content')
    <!-- Responsive Filter Toolbar -->
    <div class="card p-3.5 mb-3.5" x-data="{ showDate: {{ request()->filled('dari') || request()->filled('sampai') ? 'true' : 'false' }} }">
        <form method="GET" action="{{ route('surat.index') }}" class="space-y-2.5">
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-12 gap-2 items-center">
                <div class="sm:col-span-2 md:col-span-3 xl:col-span-3">
                    <input type="text" name="q" value="{{ request('q') }}" placeholder="Cari nomor / perihal / pengirim..."
                           class="form-input">
                </div>

                <div class="xl:col-span-2">
                    <select name="status" class="form-input">
                        <option value="">Semua Status</option>
                        @foreach(\App\Models\Surat::STATUSES as $st)
                            <option value="{{ $st }}" @selected(request('status') === $st)>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="xl:col-span-1">
                    <select name="sifat" class="form-input">
                        <option value="">Sifat</option>
                        <option value="Biasa" @selected(request('sifat') === 'Biasa')>Biasa</option>
                        <option value="Urgent" @selected(request('sifat') === 'Urgent')>Urgent</option>
                    </select>
                </div>

                <div class="xl:col-span-2">
                    <select name="kode_sumber" class="form-input">
                        <option value="">Sumber (A/B/C)</option>
                        @foreach($kategori as $k)
                            <option value="{{ $k->kode_sumber }}" @selected(request('kode_sumber') === $k->kode_sumber)>
                                Kode {{ $k->kode_sumber }} — {{ $k->nama_kategori }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="xl:col-span-2">
                    <select name="kode_bidang" class="form-input">
                        <option value="">Semua Bidang</option>
                        @foreach($bidang as $b)
                            <option value="{{ $b->kode_bidang }}" @selected(request('kode_bidang') === $b->kode_bidang)>
                                {{ $b->kode_bidang }} — {{ $b->nama_bidang }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2 md:col-span-3 xl:col-span-2 flex flex-wrap items-center justify-end gap-1.5">
                    <button type="button" @click="showDate = !showDate" class="btn-secondary btn-sm">Tgl</button>
                    <button type="submit" class="btn-primary btn-sm">Filter</button>
                    @if(request()->anyFilled(['q', 'status', 'sifat', 'kode_sumber', 'kode_bidang', 'dari', 'sampai']))
                        <a href="{{ route('surat.index') }}" class="btn-secondary btn-sm">Reset</a>
                    @endif
                    @if($authUser->isPengirimInternal())
                        <a href="{{ route('surat.create') }}" class="btn-success btn-sm">+ Surat</a>
                    @endif
                </div>
            </div>

            <div x-show="showDate" x-cloak class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100 text-xs text-slate-600">
                <span class="font-medium">Periode Tanggal Surat:</span>
                <input type="date" name="dari" value="{{ request('dari') }}" class="form-input py-1 w-auto">
                <span>s/d</span>
                <input type="date" name="sampai" value="{{ request('sampai') }}" class="form-input py-1 w-auto">
            </div>
        </form>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>
                        <a href="{{ $sortUrl('nomor') }}" class="hover:text-brand-700">Nomor{{ $sortIndicator('nomor') }}</a>
                        <span class="text-slate-400">/</span>
                        <a href="{{ $sortUrl('tanggal') }}" class="hover:text-brand-700">Tanggal{{ $sortIndicator('tanggal') }}</a>
                    </th>
                    <th><a href="{{ $sortUrl('perihal') }}" class="hover:text-brand-700">Perihal{{ $sortIndicator('perihal') }}</a></th>
                    <th><a href="{{ $sortUrl('pengirim') }}" class="hover:text-brand-700">Pengirim{{ $sortIndicator('pengirim') }}</a></th>
                    <th><a href="{{ $sortUrl('kode') }}" class="hover:text-brand-700">Kode{{ $sortIndicator('kode') }}</a></th>
                    <th><a href="{{ $sortUrl('status') }}" class="hover:text-brand-700">Status{{ $sortIndicator('status') }}</a></th>
                    <th class="text-right">Aksi</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($surat as $s)
                    @php
                        $bisaRevisi = $authUser->isPengirimInternal()
                            && $s->id_pengirim === $authUser->id_pengguna
                            && in_array($s->status_terkini, [\App\Models\Surat::TERKIRIM, \App\Models\Surat::PERLU_REVISI], true);
                        $bisaHapus = $authUser->isPengirimInternal()
                            && $s->id_pengirim === $authUser->id_pengguna
                            && $s->status_terkini === \App\Models\Surat::TERKIRIM
                            && (int) $s->jumlah_permintaan_revisi === 0;
                        $labelEdit = $s->status_terkini === \App\Models\Surat::PERLU_REVISI
                            ? 'Revisi'
                            : 'Edit';
                    @endphp
                    <tr>
                        <td class="whitespace-nowrap">
                            <p class="font-mono text-xs font-semibold text-slate-800">{{ $s->nomor_surat ?: 'Nomor surat belum dicatat' }}</p>
                            @if($s->nomor_agenda)
                                <p class="font-mono text-[11px] text-brand-700">Agenda {{ $s->nomor_agenda }}/{{ $s->tahun_agenda }}</p>
                            @endif
                            <p class="text-[11px] text-slate-400">{{ $s->tanggal_surat?->format('d M Y') }}</p>
                        </td>
                        <td class="min-w-[200px] max-w-md">
                            <div class="flex items-start gap-1.5">
                                <span class="mt-0.5 shrink-0"><x-sifat-badge :sifat="$s->sifat_surat" /></span>
                                <a href="{{ route('surat.show', $s) }}" class="font-semibold text-slate-800 hover:text-brand-600 leading-snug">
                                    {{ $s->perihal }}
                                </a>
                            </div>
                        </td>
                        <td class="min-w-[160px]">
                            <p class="font-medium text-slate-800 leading-snug">{{ $s->nama_pengirim_tampilan }}</p>
                            <p class="text-[11px] text-slate-400 leading-snug">{{ $s->unit_pengirim_tampilan ?? '—' }}</p>
                        </td>
                        <td class="whitespace-nowrap">
                            @if($s->kode_klasifikasi)
                                <span class="badge bg-slate-100 text-slate-700 ring-slate-400/20 font-mono">
                                    {{ $s->kode_klasifikasi }}
                                </span>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td><x-status-badge :status="$s->status_terkini" /></td>
                        <td class="text-right">
                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                <a href="{{ route('surat.show', $s) }}" class="btn-secondary btn-sm">Detail</a>
                                @if($bisaRevisi)
                                    <a href="{{ route('surat.edit', $s) }}" class="btn-secondary btn-sm">{{ $labelEdit }}</a>
                                @endif
                                @if($bisaHapus)
                                    <form method="POST" action="{{ route('surat.destroy', $s) }}"
                                          onsubmit="return confirm('Hapus permanen pengajuan awal ini beserta riwayat dan notifikasi WKMail? Dokumen di Google Drive tidak akan dihapus.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-danger btn-sm">Hapus</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-8 text-center text-xs text-slate-400">Tidak ditemukan data surat yang sesuai kriteria.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($surat->hasPages())
            <div class="border-t border-slate-100 px-4 py-2.5">
                {{ $surat->links() }}
            </div>
        @endif
    </div>
@endsection
