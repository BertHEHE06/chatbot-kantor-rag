<?php

namespace App\Http\Controllers;

use App\Models\Pesan;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatController extends Controller
{
    public function index()
    {
        Gate::authorize('use-chat');

        // Riwayat selalu dari user yang login (session), bukan dari input request.
        $riwayat = auth()->user()->pesan()->orderByDesc('id')->limit(50)->get()->reverse()->values();

        return view('chat', ['riwayat' => $riwayat]);
    }

    public function kirim(Request $request): JsonResponse
    {
        Gate::authorize('use-chat');

        $data = $request->validate([
            'pertanyaan' => 'required|string|max:500',
        ]);
        $pertanyaan = $data['pertanyaan'];
        $user = $request->user();

        $hasil = $this->proses($user, $pertanyaan);

        Pesan::create([
            'user_id' => $user->id,
            'pertanyaan' => $pertanyaan,
            'jawaban' => $hasil['jawaban'] ?? $hasil['error'],
            'jenis' => $hasil['jenis'],
            'sumber' => $hasil['sumber'],
        ]);

        return response()->json(['pertanyaan' => $pertanyaan] + $hasil);
    }

    // Klasifikasi, routing, dan pengecekan hak akses (selalu di Laravel, bukan di model).
    private function proses(User $user, string $pertanyaan): array
    {
        try {
            $k = Http::timeout(120)
                ->post(config('services.ai.url') . '/klasifikasi', ['teks' => $pertanyaan]);
        } catch (ConnectionException) {
            return $this->hasil('error', error: 'Layanan AI belum menyala. Jalankan FastAPI di port 8100.');
        }

        if ($k->failed()) {
            // Jika classifier gagal, jatuh ke jalur SOP (dokumen SOP tidak berisi data gaji).
            $jenis = 'sop';
            $namaOrang = '';
        } else {
            $jenis = $k['jenis'] ?? 'sop';
            $namaOrang = trim($k['nama_orang'] ?? '');
        }

        return match ($jenis) {
            'gaji' => $this->jalurGaji($user, $pertanyaan, $namaOrang),
            'sales' => $this->jalurSales(),
            'lainnya' => $this->hasil(
                'lainnya',
                jawaban: 'Saya hanya bisa membantu soal aturan perusahaan, penjualan, dan gaji sesuai akses Anda.'
            ),
            default => $this->jalurSop($pertanyaan),
        };
    }

    private function jalurSop(string $pertanyaan): array
    {
        try {
            $res = Http::timeout(120)
                ->post(config('services.ai.url') . '/tanya-sop', ['teks' => $pertanyaan]);
        } catch (ConnectionException) {
            return $this->hasil('error', error: 'Layanan AI belum menyala. Jalankan FastAPI di port 8100.');
        }

        if ($res->failed()) {
            return $this->hasil('error', error: 'Layanan AI mengembalikan error (' . $res->status() . ').');
        }

        return $this->hasil('sop', jawaban: $res['jawaban'], sumber: $res['sumber'] ?? []);
    }

    private function jalurSales(): array
    {
        if (! Gate::allows('view-sales')) {
            return $this->hasil('sales', jawaban: 'Maaf, Anda tidak memiliki akses ke data penjualan.');
        }

        // TODO: ambil data penjualan dari MySQL + tabel + Excel
        return $this->hasil('sales', jawaban: 'Fitur data penjualan segera tersedia.');
    }

    private function jalurGaji(User $user, string $pertanyaan, string $namaOrang): array
    {
        $targets = $this->cariTarget($namaOrang, $pertanyaan);

        // Log sementara untuk debugging (storage/logs/laravel.log)
        Log::info('gaji', [
            'user' => $user->email,
            'nama_orang' => $namaOrang,
            'target' => $targets->pluck('email')->all(),
        ]);

        // Ditolak jika target tidak ketemu, atau ada SATU saja target yang tidak boleh dilihat.
        // Pesan sengaja sama supaya tidak membocorkan siapa saja yang ada di sistem.
        if ($targets->isEmpty() || $targets->contains(fn ($t) => Gate::denies('view-salary', $t))) {
            return $this->hasil('gaji', jawaban: 'Maaf, Anda tidak memiliki akses ke informasi gaji yang diminta.');
        }

        // TODO: ambil gaji $targets dari MySQL (tanpa melibatkan model)
        return $this->hasil('gaji', jawaban: 'Fitur gaji segera tersedia.');
    }

    private function cariTarget(string $nama, string $pertanyaan): Collection
    {
        // 1. Kelompok dari nama_orang ("staff it"), atau dari kalimat jika nama_orang kosong
        $kelompok = $this->cariKelompok($nama !== '' ? $nama : $pertanyaan);
        if ($kelompok !== null) {
            return $kelompok;
        }

        // 2. Satu orang dari nama: "pak Joko" -> "joko"
        $n = mb_strtolower(trim($nama));
        $n = trim(preg_replace('/^(pak|bapak|bu|ibu|mas|mbak)\s+/i', '', $n));
        if ($n === '') {
            return collect();
        }
        $hasil = User::where('name', 'like', '%' . $n . '%')->limit(2)->get();

        return $hasil->count() === 1 ? $hasil : collect();
    }

    // Kembalikan null jika teks tidak menyebut jabatan/team.
    private function cariKelompok(string $teks): ?Collection
    {
        $n = mb_strtolower($teks);
        $role = null;
        $team = null;

        if (preg_match('/\b(manager|manajer|mgr)\b/', $n)) {
            $role = 'manager';
        } elseif (preg_match('/\b(staff|staf)\b/', $n)) {
            $role = 'staff';
        } elseif (preg_match('/\bhr\b/', $n)) {
            $role = 'hr';
        }
        if (preg_match('/\bsales\b/', $n)) {
            $team = 'sales';
        } elseif (preg_match('/\bit\b/', $n)) {
            $team = 'it';
        }

        if (! $role && ! $team) {
            return null;
        }

        $q = User::query();
        if ($role) {
            $q->where('role', $role);
        }
        if ($team) {
            $q->where('team', $team);
        }

        return $q->limit(50)->get();
    }

    // sumber = null artinya jawaban bukan dari SOP (penjualan, gaji, sapaan, error).
    private function hasil(string $jenis, ?string $jawaban = null, ?array $sumber = null, ?string $error = null): array
    {
        return ['jawaban' => $jawaban, 'sumber' => $sumber, 'jenis' => $jenis, 'error' => $error];
    }
}