<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CierrePorInactividadTest extends TestCase
{
    use RefreshDatabase;

    public function test_renovar_la_sesion_requiere_haber_iniciado_sesion(): void
    {
        $this->get('/sesion/mantener')->assertRedirect('/login');

        $this->actingAs(User::factory()->create())->get('/sesion/mantener')->assertNoContent();
    }
}
