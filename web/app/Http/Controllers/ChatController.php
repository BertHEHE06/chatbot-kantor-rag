<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

class ChatController extends Controller
{
    public function index()
    {
        Gate::authorize('use-chat');

        return view('chat');
    }

    public function kirim(Request $request)
    {
        Gate::authorize('use-chat');

        $data = $request->validate([
            'pertanyaan' => 'required|string|max:500',
        ]);
        $pertanyaan = $data['pertanyaan'];

        try {
            $res = Http::timeout(120)
                ->post(config('services.ai.url') . '/tanya-sop', ['teks' => $pertanyaan]);
        } catch (ConnectionException $e) {
            return view('chat', [
                'pertanyaan' => $pertanyaan,
                'error' => 'Layanan AI belum menyala. Jalankan FastAPI di port 8100.',
            ]);
        }

        if ($res->failed()) {
            return view('chat', [
                'pertanyaan' => $pertanyaan,
                'error' => 'Layanan AI mengembalikan error (' . $res->status() . ').',
            ]);
        }

        return view('chat', [
            'pertanyaan' => $pertanyaan,
            'jawaban' => $res['jawaban'],
            'sumber' => $res['sumber'] ?? [],
        ]);
    }
}