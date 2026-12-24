<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">Tanya Chatbot</h2>
    </x-slot>

    @php
        $data = ($riwayat ?? collect())->map(fn ($p) => [
            'pesan_id' => $p->id,
            'pertanyaan' => $p->pertanyaan,
            'jawaban' => $p->jawaban,
            'sumber' => $p->sumber,
            'jenis' => $p->jenis,
            'tabel' => $p->tabel,
        ])->values();
    @endphp

    <div class="py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow sm:rounded-lg overflow-hidden">
                <div id="pesan" class="h-[60vh] overflow-y-auto bg-gray-50 p-4 space-y-3"></div>

                <form id="form" class="border-t border-gray-200 p-3 flex gap-2 items-end">
                    <textarea id="pertanyaan" rows="2" maxlength="500"
                              placeholder="Tanyakan aturan perusahaan, penjualan, atau gaji sesuai akses Anda"
                              class="flex-1 rounded-md border-gray-300 shadow-sm resize-none"></textarea>
                    <button type="submit" id="kirim"
                            class="px-4 py-2 bg-gray-800 text-white rounded-md disabled:opacity-50">
                        Kirim
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
        const riwayat = @json($data);
        const urlKirim = @json(route('chat.kirim', [], false));
        const urlExcel = @json(route('chat.excel', ['pesan' => '__ID__'], false));
        const csrf = @json(csrf_token());

        const kotak = document.getElementById('pesan');
        const form = document.getElementById('form');
        const input = document.getElementById('pertanyaan');
        const tombol = document.getElementById('kirim');
        let menunggu = false;

        const IKON_GEMBOK = '<svg class="inline w-4 h-4 mr-1 -mt-0.5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="M12 1.5a5.25 5.25 0 0 0-5.25 5.25v3a3 3 0 0 0-3 3v6.75a3 3 0 0 0 3 3h10.5a3 3 0 0 0 3-3v-6.75a3 3 0 0 0-3-3v-3c0-2.9-2.35-5.25-5.25-5.25Zm3.75 8.25v-3a3.75 3.75 0 1 0-7.5 0v3h7.5Z"/></svg>';

        function el(tag, kelas, teks) {
            const e = document.createElement(tag);
            if (kelas) e.className = kelas;
            if (teks !== undefined) e.textContent = teks;
            return e;
        }

        function tambah(elemen) {
            kotak.appendChild(elemen);
            kotak.scrollTop = kotak.scrollHeight;
        }

        function gelembungPertanyaan(teks) {
            const baris = el('div', 'flex justify-end');
            baris.appendChild(el('div', 'max-w-[75%] bg-gray-800 text-white px-4 py-2 rounded-2xl text-sm whitespace-pre-wrap break-words', teks));
            return baris;
        }

        function gelembungPesan(teks, kelasWarna) {
            const baris = el('div', 'flex justify-start');
            baris.appendChild(el('div', 'max-w-[85%] px-4 py-2 rounded-2xl text-sm whitespace-pre-wrap break-words ' + kelasWarna, teks));
            return baris;
        }

        function gelembungError(teks) {
            return gelembungPesan(teks, 'bg-red-50 text-red-700');
        }

        const BARIS_PER_HALAMAN = 10;

        function tabelHasil(t) {
            const bungkus = el('div', 'mt-2 overflow-x-auto whitespace-normal');
            const tabel = el('table', 'min-w-full text-xs border-collapse');

            const kepala = el('tr');
            t.kolom.forEach(judul => {
                kepala.appendChild(el('th', 'px-2 py-1 text-left font-medium whitespace-nowrap bg-gray-100 border border-gray-200', judul));
            });
            const thead = el('thead');
            thead.appendChild(kepala);
            tabel.appendChild(thead);

            const badan = el('tbody');
            tabel.appendChild(badan);
            bungkus.appendChild(tabel);

            const jumlahHalaman = Math.max(1, Math.ceil(t.baris.length / BARIS_PER_HALAMAN));
            const gayaTombol = 'px-3 py-1 font-medium text-gray-700 bg-gray-100 border border-gray-300 rounded-md hover:bg-gray-200 disabled:opacity-40';
            const sebelumnya = el('button', gayaTombol, 'Sebelumnya');
            const berikutnya = el('button', gayaTombol, 'Berikutnya');
            const keterangan = el('span', 'text-gray-500');
            let halaman = 0;

            function isiHalaman() {
                const mulai = halaman * BARIS_PER_HALAMAN;
                const isi = t.baris.slice(mulai, mulai + BARIS_PER_HALAMAN).map(baris => {
                    const tr = el('tr');
                    baris.forEach(sel => {
                        const angka = /^([+-]?(Rp )?[\d.,]+%?|-|baru)$/.test(sel);
                        tr.appendChild(el('td', 'px-2 py-1 whitespace-nowrap border border-gray-200 ' + (angka ? 'text-right' : 'text-left'), sel));
                    });
                    return tr;
                });

                // Halaman terakhir diisi baris kosong supaya tombolnya tidak naik.
                while (jumlahHalaman > 1 && isi.length < BARIS_PER_HALAMAN) {
                    const tr = el('tr');
                    t.kolom.forEach(() => tr.appendChild(el('td', 'px-2 py-1 border border-transparent', '\u00a0')));
                    isi.push(tr);
                }

                badan.replaceChildren(...isi);
                keterangan.textContent = 'Halaman ' + (halaman + 1) + ' dari ' + jumlahHalaman;
                sebelumnya.disabled = halaman === 0;
                berikutnya.disabled = halaman === jumlahHalaman - 1;
            }

            if (jumlahHalaman > 1) {
                sebelumnya.type = 'button';
                berikutnya.type = 'button';
                sebelumnya.addEventListener('click', () => { halaman--; isiHalaman(); });
                berikutnya.addEventListener('click', () => { halaman++; isiHalaman(); });

                const navigasi = el('div', 'mt-2 flex items-center gap-2 text-xs');
                navigasi.append(sebelumnya, keterangan, berikutnya);
                bungkus.appendChild(navigasi);
            }
            isiHalaman();

            if (t.total_baris > t.baris.length) {
                bungkus.appendChild(el('div', 'mt-1 text-xs text-gray-500', 'Menampilkan ' + t.baris.length + ' dari ' + t.total_baris + ' baris. File Excel berisi semua baris.'));
            }
            return bungkus;
        }

        // Link biasa ke route unduhan; browser langsung mengunduh file .xlsx
        function tombolExcel(pesanId) {
            const a = el('a', 'inline-block mt-2 px-3 py-1 text-xs font-medium whitespace-normal text-gray-700 bg-gray-100 border border-gray-300 rounded-md hover:bg-gray-200', 'Download Excel');
            a.href = urlExcel.replace('__ID__', encodeURIComponent(pesanId));
            return a;
        }

        function gelembungJawaban(p) {
            const teks = p.jawaban ?? p.error ?? '';
            if (p.jenis === 'error' || p.error) {
                return gelembungError(teks);
            }

            const ditolak = (p.jenis === 'sales' || p.jenis === 'gaji') && teks.startsWith('Maaf');
            const baris = gelembungPesan(
                teks,
                ditolak ? 'bg-yellow-50 text-yellow-800' : 'bg-white border border-gray-200 text-gray-900'
            );
            const isi = baris.firstChild;

            if (ditolak) {
                const ikon = el('span');
                ikon.innerHTML = IKON_GEMBOK; // konstanta di atas, bukan dari user
                isi.prepend(ikon);
            }

            // Tabel dan tombol Excel hanya ada untuk jawaban sales yang punya data
            if (p.tabel) {
                isi.appendChild(tabelHasil(p.tabel));
                if (p.jenis === 'sales' && p.pesan_id && p.tabel.excel !== false) {
                    isi.appendChild(tombolExcel(p.pesan_id));
                }
            }

            // Blok sumber hanya untuk jawaban SOP (sumber bukan null)
            if (p.sumber !== null && p.sumber !== undefined) {
                const sumber = el('div', 'mt-2 pt-2 border-t border-gray-200 text-xs text-gray-500');
                if (p.sumber.length > 0) {
                    sumber.appendChild(el('div', 'font-medium', 'Sumber:'));
                    p.sumber.forEach(s => sumber.appendChild(el('div', '', s)));
                } else {
                    sumber.textContent = 'Tidak ada sumber (jawaban tidak ditemukan di SOP).';
                }
                isi.appendChild(sumber);
            }

            return baris;
        }

        function indikatorMenunggu() {
            const baris = el('div', 'flex justify-start');
            const isi = el('div', 'bg-white border border-gray-200 px-4 py-3 rounded-2xl flex items-center gap-2');
            const titik = el('span', 'flex gap-1');
            [0, 150, 300].forEach(tunda => {
                const t = el('span', 'w-2 h-2 rounded-full bg-gray-400 animate-bounce');
                t.style.animationDelay = tunda + 'ms';
                titik.appendChild(t);
            });
            isi.appendChild(titik);
            isi.appendChild(el('span', 'text-xs text-gray-500', 'Mencari jawaban...'));
            baris.appendChild(isi);
            return baris;
        }

        async function kirim() {
            if (menunggu) return;
            const teks = input.value.trim();
            if (!teks) return;

            menunggu = true;
            tombol.disabled = true;
            input.disabled = true;
            document.getElementById('kosong')?.remove();

            tambah(gelembungPertanyaan(teks));
            input.value = '';
            const loading = indikatorMenunggu();
            tambah(loading);

            let hasil;
            try {
                const res = await fetch(urlKirim, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({ pertanyaan: teks }),
                });

                if (res.status === 419 || res.status === 401) {
                    hasil = gelembungError('Sesi berakhir, muat ulang halaman.');
                } else if (res.status === 422) {
                    hasil = gelembungError('Pertanyaan harus diisi dan maksimal 500 karakter.');
                } else if (res.status === 403) {
                    hasil = gelembungError('Anda tidak punya akses ke chat ini.');
                } else if (!res.ok) {
                    hasil = gelembungError('Server error (' + res.status + '). Coba lagi.');
                } else {
                    hasil = gelembungJawaban(await res.json());
                }
            } catch (e) {
                hasil = gelembungError('Tidak bisa menghubungi server. Coba lagi.');
            }

            loading.remove();
            tambah(hasil);
            menunggu = false;
            tombol.disabled = false;
            input.disabled = false;
            input.focus();
        }

        form.addEventListener('submit', e => {
            e.preventDefault();
            kirim();
        });

        input.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                kirim();
            }
        });

        if (riwayat.length === 0) {
            const kosong = el('div', 'text-center text-sm text-gray-500 py-8', 'Belum ada percakapan. Tanyakan aturan perusahaan, penjualan, atau gaji sesuai akses Anda.');
            kosong.id = 'kosong';
            kotak.appendChild(kosong);
        }
        riwayat.forEach(p => {
            tambah(gelembungPertanyaan(p.pertanyaan));
            tambah(gelembungJawaban(p));
        });
    </script>
</x-app-layout>