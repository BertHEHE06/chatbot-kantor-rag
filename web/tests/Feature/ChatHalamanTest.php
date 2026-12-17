<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatHalamanTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_chat_menampilkan_form_dan_endpoint(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'team' => 'sales']);

        $this->actingAs($user)->get(route('chat'))
            ->assertOk()
            ->assertSee('Tanya Chatbot')
            ->assertSee('Kirim')
            ->assertSee(json_encode(route('chat.kirim', [], false)), false);
    }
}