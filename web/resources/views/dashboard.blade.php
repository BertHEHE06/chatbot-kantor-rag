<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Dashboard</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 space-y-4">

            <div class="bg-gray-800 text-white shadow sm:rounded-lg p-6">
                <div class="text-2xl font-semibold">Halo, {{ Auth::user()->name }}</div>
                <div class="text-sm text-gray-300">{{ now()->locale('id')->translatedFormat('l, d F Y') }}</div>
            </div>

            @if ($ringkasan)
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="bg-white shadow sm:rounded-lg p-4">
                        <div class="text-xs text-gray-500">Omzet bulan ini</div>
                        <div class="text-2xl font-semibold text-gray-900">{{ $rupiah($ringkasan['omzet']) }}</div>
                        @if ($ringkasan['persen'] === null)
                            <div class="text-xs text-gray-500">Belum ada pembanding</div>
                        @else
                            <div class="text-xs {{ $ringkasan['persen'] < 0 ? 'text-red-700' : 'text-green-700' }}">
                                {{ $ringkasan['persen'] < 0 ? '▼ turun' : '▲ naik' }} {{ abs($ringkasan['persen']) }}%
                                <span class="text-gray-500">dibanding {{ $pembanding }}</span>
                            </div>
                        @endif
                    </div>
                    <div class="bg-white shadow sm:rounded-lg p-4">
                        <div class="text-xs text-gray-500">Transaksi bulan ini</div>
                        <div class="text-2xl font-semibold text-gray-900">{{ number_format($ringkasan['transaksi'], 0, ',', '.') }}</div>
                    </div>
                    <div class="bg-white shadow sm:rounded-lg p-4">
                        <div class="text-xs text-gray-500">Unit terjual bulan ini</div>
                        <div class="text-2xl font-semibold text-gray-900">{{ number_format($ringkasan['unit'], 0, ',', '.') }}</div>
                    </div>
                </div>
            @endif

            @if ($contoh !== [])
                <div class="bg-white shadow sm:rounded-lg p-4">
                    <div class="font-medium text-gray-900">Coba tanyakan ke chatbot</div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @foreach ($contoh as $pertanyaan)
                            <a href="{{ route('chat', ['tanya' => $pertanyaan]) }}"
                               class="px-3 py-2 text-sm text-gray-700 bg-gray-100 border border-gray-300 rounded-full hover:bg-gray-200">{{ $pertanyaan }}</a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($ringkasan)
                <div class="bg-white shadow sm:rounded-lg p-4">
                    <div class="flex items-center justify-between">
                        <div class="font-medium text-gray-900">Transaksi terakhir</div>
                        <a href="{{ route('penjualan') }}" class="text-sm text-gray-600 underline">Lihat semua</a>
                    </div>
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full text-sm">
                            @forelse ($terbaru as $t)
                                <tr class="border-t border-gray-200">
                                    <td class="py-2 pr-4 whitespace-nowrap text-gray-500">{{ \Illuminate\Support\Carbon::parse($t->sale_date)->format('d/m/Y') }}</td>
                                    <td class="py-2 pr-4 whitespace-nowrap">{{ $t->product }}</td>
                                    <td class="py-2 pr-4 whitespace-nowrap text-gray-500">{{ $namaPenjual[$t->user_id] ?? '-' }}</td>
                                    <td class="py-2 text-right whitespace-nowrap">{{ $rupiah($t->total) }}</td>
                                </tr>
                            @empty
                                <tr><td class="py-4 text-center text-gray-500">Belum ada transaksi.</td></tr>
                            @endforelse
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>