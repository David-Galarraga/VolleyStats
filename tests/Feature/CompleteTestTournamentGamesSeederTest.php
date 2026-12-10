<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Delegate;
use App\Models\Fixture;
use App\Models\Game;
use App\Models\Player;
use App\Models\Team;
use App\Models\Tournament;
use Database\Seeders\CompleteTestTournamentGamesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompleteTestTournamentGamesSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_completes_the_first_three_fixtures_with_two_walkovers_and_is_idempotent(): void
    {
        $tournament = Tournament::create([
            'name_tournament' => 'Torneo de Prueba 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2027-02-28',
        ]);

        $category = Category::create(['name_category' => 'A', 'genero_category' => 'femenino']);
        $local = $this->createTeam($tournament, $category, 'Local');
        $visitor = $this->createTeam($tournament, $category, 'Visitante');

        foreach ([$local, $visitor] as $team) {
            for ($index = 1; $index <= 6; $index++) {
                Player::create([
                    'id_tournament' => $tournament->id,
                    'id_team' => $team->id,
                    'name_player' => "Jugadora {$team->id}-{$index}",
                    'dni_player' => (string) (10000000 + $team->id * 100 + $index),
                    'birthdate_player' => '2008-05-12',
                ]);
            }
        }

        $games = collect();
        foreach (['2026-11-07', '2026-11-14', '2026-11-21'] as $index => $startDate) {
            $round = $index + 1;
            $fixture = Fixture::create([
                'id_tournament' => $tournament->id,
                'name_fixture' => "Fecha {$round}",
                'start_date' => $startDate,
                'end_date' => date('Y-m-d', strtotime($startDate.' +1 day')),
                'status_fixture' => 'scheduled',
            ]);
            $games->push(Game::create([
                'id_tournament' => $tournament->id,
                'id_fixture' => $fixture->id,
                'id_category' => $category->id_category,
                'id_team_local' => $local->id,
                'id_team_visitor' => $visitor->id,
                'date' => $fixture->start_date,
                'time' => '15:00:00',
            ]));
        }

        $outsideFixture = Fixture::create([
            'id_tournament' => $tournament->id,
            'name_fixture' => 'Fecha 4',
            'start_date' => '2026-12-05',
            'end_date' => '2026-12-06',
            'status_fixture' => 'scheduled',
        ]);
        $outsideGame = Game::create([
            'id_tournament' => $tournament->id,
            'id_fixture' => $outsideFixture->id,
            'id_category' => $category->id_category,
            'id_team_local' => $local->id,
            'id_team_visitor' => $visitor->id,
            'date' => $outsideFixture->start_date,
            'time' => '15:00:00',
        ]);

        (new CompleteTestTournamentGamesSeeder)->run();

        $this->assertDatabaseCount('game_sheets', 3);
        $this->assertDatabaseCount('game_sheet_players', 36);
        $this->assertDatabaseCount('results', 3);
        $this->assertDatabaseHas('games', ['id' => $outsideGame->id, 'status_game' => 'pending', 'forfeit_type' => null]);

        foreach ($games as $index => $game) {
            $game->refresh()->load(['sheet.players', 'matchResult']);
            $this->assertSame('finished', $game->status_game);
            $this->assertSame('closed', $game->sheet->status_sheet);
            $this->assertNotNull($game->sheet->closed_at);
            $this->assertCount(12, $game->sheet->players);

            if ($index < 2) {
                $this->assertSame('wo', $game->forfeit_type);
                $this->assertSame(6, $game->sheet->players->where('present', true)->count());
                $this->assertSame(2, max($game->matchResult->sets_local, $game->matchResult->sets_visitor));
            } else {
                $this->assertNull($game->forfeit_type);
                $this->assertTrue($game->matchResult->isValidForFormat('best_of_3'));
                $this->assertSame(12, $game->sheet->players->where('present', true)->count());
            }
        }

        $closedAt = $games[0]->fresh()->sheet->closed_at->toDateTimeString();
        (new CompleteTestTournamentGamesSeeder)->run();

        $this->assertDatabaseCount('game_sheets', 3);
        $this->assertDatabaseCount('game_sheet_players', 36);
        $this->assertDatabaseCount('results', 3);
        $this->assertSame($closedAt, $games[0]->fresh()->sheet->closed_at->toDateTimeString());
    }

    private function createTeam(Tournament $tournament, Category $category, string $name): Team
    {
        $delegate = Delegate::create([
            'name_delegate' => "Delegado {$name}",
            'phone_delegate' => '2222222222',
            'email_delegate' => strtolower($name).'@example.test',
        ]);

        return Team::create([
            'id_tournament' => $tournament->id,
            'id_category' => $category->id_category,
            'id_delegate' => $delegate->id_delegate,
            'name_team' => $name,
            'city_team' => 'Gualeguaychú',
            'registration_status' => 'confirmed',
        ]);
    }
}
