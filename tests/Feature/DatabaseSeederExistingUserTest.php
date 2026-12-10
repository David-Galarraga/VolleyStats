<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederExistingUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reuses_existing_test_user_and_continues_seeding(): void
    {
        $password = Hash::make('keep-this-password');
        $user = User::factory()->create([
            'name_user' => 'Cuenta existente',
            'email' => 'test@example.com',
            'password' => $password,
        ]);

        $this->seed();

        $user->refresh();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame('Cuenta existente', $user->name_user);
        $this->assertSame($password, $user->password);
        $this->assertTrue($user->hasRole('Administrador'));
        $this->assertDatabaseHas('tournaments', ['name_tournament' => 'Torneo de Prueba 2026']);
        $this->assertDatabaseHas('games', ['status_game' => 'finished']);
    }
}
