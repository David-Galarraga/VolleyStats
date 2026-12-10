<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolesSeeder::class);

        DB::table('user_types')->insertOrIgnore([
            [
                'id_user_type' => 1,
                'name_user_type' => 'Usuario',
                'description_user_type' => 'Usuario registrado general',
            ],
            [
                'id_user_type' => 2,
                'name_user_type' => 'Administrador',
                'description_user_type' => 'Administrador del sistema',
            ],
        ]);

        $user = User::query()->where('email', 'test@example.com')->first()
            ?? User::factory()->create([
                'name_user' => 'Admin',
                'email' => 'test@example.com',
                'id_user_type' => 1,
                'fecha_creation_user' => now(),
            ]);

        $user->assignRole('Administrador');

        $this->call([
            CategorySeeder::class,
            TournamentSeeder::class,
            RemoveTestCategoryAFeminineSeeder::class,
            DelegateSeeder::class,
            TrainerSeeder::class,
            TeamSeeder::class,
            PlayerSeeder::class,
            ConfirmSeededTeams::class,
            RefereeSeeder::class,
            FixtureSeeder::class,
            GameSeeder::class,
            CompleteTestTournamentGamesSeeder::class,
            PlayoffTestSeeder::class,
        ]);
    }
}
