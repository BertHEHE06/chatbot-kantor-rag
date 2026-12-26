<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Data Penjualan</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            <div class="flex gap-6 border-b border-gray-300 text-sm">
                @foreach (['data' => 'Data', 'grafik' => 'Grafik'] as $kunci => $judul)
                    <a href="{{ route('penjualan', $query + ['tab' => $kunci]) }}"
                       class="pb-2 border-b-2 {{ $tab === $kunci ? 'border-gray-800 font-medium text-gray-900' : 'border-transparent text-gray-500 hover:text-gray-700' }}">{{ $judul }}</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('penjualan') }}" class="bg-white shadow sm:rounded-lg p-4 flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="text-sm text-gray-600">Bulan
                    <select name="bulan" class="block mt-1 rounded-md border-gray-300 text-sm">
                        @foreach ($daftarBulan as $nilai => $nama)
                            <option value="{{ $nilai }}" @selected($nilai === $bulan)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="text-sm text-gray-600">Dari
                    <input type="date" name="dari" value="{{ $dari }}" class="block mt-1 rounded-md border-gray-300 text-sm">
                </label>

                <label class="text-sm text-gray-600">Sampai
                    <input type="date" name="sampai" value="{{ $sampai }}" class="block mt-1 rounded-md border-gray-300 text-sm">
                </label>

                <label class="text-sm text-gray-600">Produk
                    <select name="produk" class="block mt-1 rounded-md border-gray-300 text-sm">
                        <option value="">Semua produk</option>
                        @foreach ($daftarProduk as $nama)
                            <option value="{{ $nama }}" @selected($nama === $produk)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="text-sm text-gray-600">Penjual
                    <select name="penjual" class="block mt-1 rounded-md border-gray-300 text-sm">
                        <option value="">Semua penjual</option>
                        @foreach ($daftarPenjual as $id => $nama)
                            <option value="{{ $id }}" @selected($id === $penjual)>{{ $nama }}</option>
                        @endforeach
                    </select>
                </label>

                <button type="submit" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md">Tampilkan</button>
                <a href="{{ route('penjualan', ['tab' => $tab]) }}" class="py-2 text-sm text-gray-500 underline">Reset</a>

                <p class="w-full text-xs text-gray-500">Kalau Dari atau Sampai diisi, pilihan Bulan tidak dipakai.</p>
            </form>

            @if ($catatan !== '')
                <div class="bg-yellow-50 text-yellow-800 text-sm rounded-md p-3">{{ $catatan }}</div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-sm text-gray-600">Menampilkan: <span class="font-medium text-gray-900">{{ $label }}</span></div>

                @if ($transaksi->total() > 0)
                    <a href="{{ route('penjualan.excel', $query) }}" class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md">Download Excel</a>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white shadow sm:rounded-lg p-4">
                    <div class="text-xs text-gray-500">Omzet</div>
                    <div class="text-xl font-semibold text-gray-900">{{ $rupiah($ringkasan['omzet']) }}</div>
                </div>
                <div class="bg-white shadow sm:rounded-lg p-4">
                    <div class="text-xs text-gray-500">Transaksi</div>
                    <div class="text-xl font-semibold text-gray-900">{{ number_format($ringkasan['transaksi'], 0, ',', '.') }}</div>
                </div>
                <div class="bg-white shadow sm:rounded-lg p-4">
                    <div class="text-xs text-gray-500">Unit terjual</div>
                    <div class="text-xl font-semibold text-gray-900">{{ number_format($ringkasan['unit'], 0, ',', '.') }}</div>
                </div>
            </div>

            @if ($tab === 'data')
            <div class="bg-white shadow sm:rounded-lg p-4">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm border-collapse">
                        <thead>
                            <tr>
                                @foreach (['Tanggal', 'Produk', 'Penjual', 'Unit', 'Harga', 'Total'] as $judul)
                                    <th class="px-3 py-2 text-left font-medium bg-gray-100 border border-gray-200">{{ $judul }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($transaksi as $t)
                                <tr>
                                    <td class="px-3 py-2 whitespace-nowrap border border-gray-200">{{ \Illuminate\Support\Carbon::parse($t->sale_date)->format('d/m/Y') }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap border border-gray-200">{{ $t->product }}</td>
                                    <td class="px-3 py-2 whitespace-nowrap border border-gray-200">{{ $daftarPenjual[$t->user_id] ?? '-' }}</td>
                                    <td class="px-3 py-2 text-right border border-gray-200">{{ $t->quantity }}</td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap border border-gray-200">{{ $rupiah($t->unit_price) }}</td>
                                    <td class="px-3 py-2 text-right whitespace-nowrap border border-gray-200">{{ $rupiah($t->total) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-3 py-6 text-center text-gray-500 border border-gray-200">Tidak ada transaksi untuk filter ini.</td>
                                </tr>
                            @endforelse

                            {{-- Halaman terakhir diisi baris kosong supaya tombolnya tidak naik --}}
                            @if ($transaksi->lastPage() > 1)
                                @for ($i = $transaksi->count(); $i < $transaksi->perPage(); $i++)
                                    <tr>
                                        <td colspan="6" class="px-3 py-2 border border-transparent">&nbsp;</td>
                                    </tr>
                                @endfor
                            @endif
                        </tbody>
                    </table>
                </div>

                @if ($transaksi->lastPage() > 1)
                    <div class="mt-3 flex items-center gap-2 text-sm">
                        @if ($transaksi->onFirstPage())
                            <span class="px-3 py-1 text-gray-400 border border-gray-200 rounded-md">Sebelumnya</span>
                        @else
                            <a href="{{ $transaksi->previousPageUrl() }}" class="px-3 py-1 text-gray-700 bg-gray-100 border border-gray-300 rounded-md hover:bg-gray-200">Sebelumnya</a>
                        @endif

                        <span class="text-gray-500">Halaman {{ $transaksi->currentPage() }} dari {{ $transaksi->lastPage() }}</span>

                        @if ($transaksi->hasMorePages())
                            <a href="{{ $transaksi->nextPageUrl() }}" class="px-3 py-1 text-gray-700 bg-gray-100 border border-gray-300 rounded-md hover:bg-gray-200">Berikutnya</a>
                        @else
                            <span class="px-3 py-1 text-gray-400 border border-gray-200 rounded-md">Berikutnya</span>
                        @endif
                    </div>
                @endif
            </div>
            @else
                <div class="bg-white shadow sm:rounded-lg p-4">
                    <div class="font-medium text-gray-900">Omzet 12 bulan</div>
                    @if ($grafik['tren']['berjalan'])
                        <div class="text-xs text-gray-500">Batang paling kanan adalah bulan berjalan, belum selesai.</div>
                    @endif
                    <div class="relative h-72 mt-3"><canvas id="grafik-tren"></canvas></div>
                    <details class="mt-2 text-sm text-gray-600">
                        <summary class="cursor-pointer">Lihat angka</summary>
                        <ul class="mt-2 max-w-xs">
                            @foreach ($grafik['tren']['label'] as $i => $nama)
                                <li class="flex justify-between gap-6"><span>{{ $nama }}</span><span>{{ $rupiah($grafik['tren']['nilai'][$i]) }}</span></li>
                            @endforeach
                        </ul>
                    </details>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    @foreach (['produk' => 'Omzet per produk', 'penjual' => 'Omzet per penjual'] as $kunci => $judul)
                        <div class="bg-white shadow sm:rounded-lg p-4">
                            <div class="font-medium text-gray-900">{{ $judul }}</div>
                            @if (empty($grafik[$kunci]['nilai']))
                                <div class="py-8 text-center text-sm text-gray-500">Tidak ada transaksi untuk filter ini.</div>
                            @else
                                <div class="relative h-56 mt-3"><canvas id="grafik-{{ $kunci }}"></canvas></div>
                                <ul class="mt-3 text-sm space-y-1">
                                    @foreach ($grafik[$kunci]['label'] as $i => $nama)
                                        <li class="flex items-center justify-between gap-3">
                                            <span class="flex items-center gap-2 text-gray-700">
                                                @if ($kunci === 'produk')
                                                    <span class="inline-block w-3 h-3 rounded-sm" style="background: {{ $grafik['produk']['warna'][$i] }}"></span>
                                                @endif
                                                {{ $nama }}
                                            </span>
                                            <span class="text-gray-900 whitespace-nowrap">{{ $rupiah($grafik[$kunci]['nilai'][$i]) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </div>

                <script type="application/json" id="data-grafik">@json($grafik)</script>
            @endif
        </div>
    </div>
</x-app-layout>