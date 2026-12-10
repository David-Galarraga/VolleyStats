<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\GameSheet;
use App\Models\PlayoffBracket;
use App\Models\PlayoffMatch;
use App\Models\Result;
use App\Models\Team;
use App\Models\Tournament;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PlayoffTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlayoffTestSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_brackets_linked_games_and_only_leaves_finals_pending(): void
    {
        $this->seed(DatabaseSeeder::class);

        $tournament = Tournament::where('name_tournament', 'Torneo de Prueba 2026')->firstOrFail();
        $this->assertSame(4, PlayoffBracket::where('tournament_id', $tournament->id)->count());
        $matches = PlayoffMatch::where('tournament_id', $tournament->id)->with('game.sheet')->get();
        $this->assertCount(28, $matches);
        $this->assertSame(28, $matches->filter(fn (PlayoffMatch $match) => $match->game_id !== null)->count());

        $this->assertSame(0, $matches->where('stage', 'Octavos')->count());
        $this->assertSame(16, $matches->where('stage', 'Cuartos de final')->count());
        $this->assertSame(8, $matches->where('stage', 'Semifinal')->count());
        $this->assertSame(4, $matches->where('stage', 'Final')->count());

        foreach ($matches as $match) {
            $this->assertNotNull($match->game);
            $this->assertSame('playoff', $match->game->phase);
            $this->assertSame($match->stage, $match->game->phase_instance);
            $this->assertNotNull($match->game->id_fixture);
            $this->assertSame('playoff', Fixture::findOrFail($match->game->id_fixture)->phase);

            if ($match->stage === 'Final') {
                $this->assertSame('pending', $match->game->status_game);
                $this->assertNull($match->game->sheet);
                $this->assertNull(Result::where('game_id', $match->game_id)->first());
            } else {
                $this->assertSame('finished', $match->game->status_game);
                $this->assertSame('closed', $match->game->sheet?->status_sheet);
                $this->assertNotNull(Result::where('game_id', $match->game_id)->first());
            }
        }

        foreach ($matches as $match) {
            foreach (['a' => 'id_team_local', 'b' => 'id_team_visitor'] as $side => $gameTeamField) {
                $sourceId = $side === 'a' ? $match->source_a_match_id : $match->source_b_match_id;
                if (! $sourceId) {
                    continue;
                }

                $sourceMatch = $matches->firstWhere('id', $sourceId);
                $this->assertNotNull($sourceMatch);
                $this->assertSame((int) $sourceMatch->resolvedTeam('a')->id, (int) $match->game->{$gameTeamField});
            }
        }

        foreach ($tournament->categories as $category) {
            $bracketMatches = $matches->where('bracket_id', PlayoffBracket::where('tournament_id', $tournament->id)
                ->where('category_id', $category->id_category)->value('id'));
            $teamCount = Team::forCompetition($tournament->id)->where('id_category', $category->id_category)->count();
            $this->assertSame(8, $teamCount);
            $this->assertSame(0, $bracketMatches->where('stage', 'Octavos')->count());
            $this->assertSame(4, $bracketMatches->where('stage', 'Cuartos de final')->count());

            $final = $bracketMatches->firstWhere('stage', 'Final');
            $this->assertSame('winner', $final->source_a_type);
            $this->assertSame('winner', $final->source_b_type);
            $this->assertSame('winner', $bracketMatches->where('stage', 'Semifinal')->first()->source_a_type);
        }

        $this->assertFalse($tournament->categories()->where('name_category', 'A')->where('genero_category', 'femenino')->exists());

        $fixtureCount = Fixture::where('id_tournament', $tournament->id)->where('phase', 'playoff')->count();
        (new PlayoffTestSeeder)->run();
        (new PlayoffTestSeeder)->run();

        $this->assertSame(3, $fixtureCount);
        $this->assertSame(3, Fixture::where('id_tournament', $tournament->id)->where('phase', 'playoff')->count());
        $this->assertSame(28, PlayoffMatch::where('tournament_id', $tournament->id)->count());
        $this->assertSame(24, GameSheet::whereIn('game_id', $matches->pluck('game_id'))->count());
    }
}
