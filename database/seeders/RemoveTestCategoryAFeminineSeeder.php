<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RemoveTestCategoryAFeminineSeeder extends Seeder
{
    public function run(): void
    {
        $tournamentId = DB::table('tournaments')
            ->where('name_tournament', 'Torneo de Prueba 2026')
            ->value('id');

        if (! $tournamentId) {
            return;
        }

        DB::transaction(function () use ($tournamentId): void {
            $category = DB::table('categories')
                ->where('id_tournament', $tournamentId)
                ->where('name_category', 'A')
                ->where('genero_category', 'femenino')
                ->first();

            if ($category) {
                $categoryId = $category->id_category;
                $teamIds = DB::table('teams')->where('id_category', $categoryId)->pluck('id')->all();
                $delegateIds = DB::table('teams')->whereIn('id', $teamIds)->pluck('id_delegate')->unique()->all();
                $trainerIds = DB::table('teams')->whereIn('id', $teamIds)->whereNotNull('id_trainer')->pluck('id_trainer')->unique()->all();

                // Remove games first so dependent results, sheets, and rosters cascade cleanly.
                DB::table('games')->where('id_tournament', $tournamentId)->where('id_category', $categoryId)->delete();
                DB::table('playoff_brackets')->where('tournament_id', $tournamentId)->where('category_id', $categoryId)->delete();
                DB::table('standings')->where('id_category', $categoryId)->delete();
                if ($teamIds !== []) {
                    DB::table('standings')->whereIn('id_team', $teamIds)->delete();
                    DB::table('team_availabilities')->whereIn('id_team', $teamIds)->delete();
                }
                DB::table('tournament_categories')->where('id_tournament', $tournamentId)->where('id_category', $categoryId)->delete();
                DB::table('teams')->whereIn('id', $teamIds)->delete();

                foreach ($delegateIds as $delegateId) {
                    if (! DB::table('teams')->where('id_delegate', $delegateId)->exists()) {
                        DB::table('delegates')->where('id_delegate', $delegateId)->delete();
                    }
                }
                foreach ($trainerIds as $trainerId) {
                    if (! DB::table('teams')->where('id_trainer', $trainerId)->exists()) {
                        DB::table('trainers')->where('id_trainer', $trainerId)->delete();
                    }
                }

                DB::table('categories')->where('id_category', $categoryId)->delete();
            }

            // Older runs mistakenly generated regular matches in playoff fixtures.
            $playoffFixtureIds = DB::table('fixtures')
                ->where('id_tournament', $tournamentId)
                ->where('phase', 'playoff')
                ->pluck('id');

            if ($playoffFixtureIds->isNotEmpty()) {
                $emptyGameIds = DB::table('games as g')
                    ->where('g.id_tournament', $tournamentId)
                    ->whereIn('g.id_fixture', $playoffFixtureIds)
                    ->where('g.phase', 'regular')
                    ->where('g.status_game', 'pending')
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('results')->whereColumn('results.game_id', 'g.id'))
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('game_sheets')->whereColumn('game_sheets.game_id', 'g.id'))
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('match_rosters')->whereColumn('match_rosters.game_id', 'g.id'))
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('game_planillero')->whereColumn('game_planillero.game_id', 'g.id'))
                    ->pluck('g.id');

                DB::table('games')->whereIn('id', $emptyGameIds)->delete();
            }
        });
    }
}
