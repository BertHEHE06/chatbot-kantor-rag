<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Tanya Chatbot</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-4">

            <form method="POST" action="{{ route('chat.kirim') }}"
                  class="bg-white p-6 shadow sm:rounded-lg"
                  onsubmit="const b = this.querySelector('button'); b.disabled = true; b.textContent = 'Mencari jawaban...';">
                @csrf
                <label for="pertanyaan" class="block text-sm font-medium text-gray-700">
                    Tanyakan aturan perusahaan, data penjualan, atau gaji sesuai akses Anda
                </label>
                <textarea id="pertanyaan" name="pertanyaan" rows="2" maxlength="500" required
                          class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">{{ old('pertanyaan') }}</textarea>
                @error('pertanyaan')
                    <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
                @enderror
                <button type="submit" class="mt-3 px-4 py-2 bg-gray-800 text-white rounded-md">
                    Kirim
                </button>
            </form>

            @if (!empty($pertanyaan) && (isset($jawaban) || isset($error)))
                <div class="bg-gray-100 p-4 sm:rounded-lg">
                    <p class="text-xs font-medium text-gray-500">Pertanyaan Anda</p>
                    <p class="text-gray-900">{{ $pertanyaan }}</p>
                </div>
            @endif

            @isset($error)
                <div class="bg-red-50 text-red-700 p-4 sm:rounded-lg">{{ $error }}</div>
            @endisset

            @isset($jawaban)
                <div class="bg-white p-6 shadow sm:rounded-lg">
                    <p class="text-gray-900">{{ $jawaban }}</p>

                    {{-- Blok sumber hanya untuk jawaban dari SOP ($sumber bukan null) --}}
                    @isset($sumber)
                        <div class="mt-4 text-sm text-gray-600">
                            @if (!empty($sumber))
                                <p class="font-medium">Sumber:</p>
                                <ul class="list-disc ml-5">
                                    @foreach ($sumber as $s)
                                        <li>{{ $s }}</li>
                                    @endforeach
                                </ul>
                            @else
                                <p>Tidak ada sumber (jawaban tidak ditemukan di SOP).</p>
                            @endif
                        </div>
                    @endisset
                </div>
            @endisset

        </div>
    </div>
</x-app-layout>