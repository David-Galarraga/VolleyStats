<?php

namespace Database\Seeders;

use App\Models\Fixture;
use App\Models\Game;
use App\Models\GameSheet;
use App\Models\GameSheetPlayer;
use App\Models\Result;
use App\Models\Tournament;
use App\Models\User;
use App\Support\TournamentPeople;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class CompleteTestTournamentGamesSeeder extends Seeder
{
    private const TOURNAMENT_NAME = 'Torneo de Prueba 2026';

    public function run(): void
    {
        $tournament = Tournament::where('name_tournament', self::TOURNAMENT_NAME)->firstOrFail();
        $fixtures = Fixture::where('id_tournament', $tournament->id)
            ->whereIn('name_fixture', ['Fecha 1', 'Fecha 2', 'Fecha 3'])
            ->get()
            ->keyBy('name_fixture');

        foreach (['Fecha 1', 'Fecha 2', 'Fecha 3'] as $fixtureName) {
            if (! $fixtures->has($fixtureName)) {
                throw new LogicException("No existe {$fixtureName} para el Torneo de Prueba 2026.");
            }
        }

        $games = Game::with(['fixture', 'teamLocal.players', 'teamVisitor.players', 'referee', 'sheet'])
            ->where('id_tournament', $tournament->id)
            ->whereIn('id_fixture', $fixtures->pluck('id'))
            ->orderBy('id_fixture')
            ->orderBy('id')
            ->get();

        foreach ($fixtures as $fixtureName => $fixture) {
            if (! $games->contains(fn (Game $game) => (int) $game->id_fixture === (int) $fixture->id)) {
                throw new LogicException("No hay partidos en {$fixtureName} del Torneo de Prueba 2026. Ejecutá antes GameSeeder.");
            }
        }

        $woGames = $this->selectWalkoverGames($games, $fixtures);
        $closedBy = User::query()->orderBy('id_user')->value('id_user');

        foreach ($games as $index => $game) {
            if ($game->sheet?->isClosed()) {
                continue;
            }

            DB::transaction(function () use ($game, $index, $woGames, $closedBy): void {
                $forfeitSide = $woGames[$game->id] ?? null;
                $winnerIsLocal = $forfeitSide === 'visitor'
                    ? true
                    : ($forfeitSide === 'local' ? false : $index % 2 === 0);

                $result = $forfeitSide === null
                    ? $this->normalResult($game, $index, $winnerIsLocal)
                    : $this->walkoverResult($winnerIsLocal);

                $game->matchResult()->updateOrCreate([], $result);
                $game->update([
                    'status_game' => 'finished',
                    'result' => 'finished',
                    'set_local' => $result['sets_local'],
                    'set_visitor' => $result['sets_visitor'],
                    'forfeit_team_id' => $forfeitSide === null
                        ? null
                        : ($forfeitSide === 'local' ? $game->id_team_local : $game->id_team_visitor),
                    'forfeit_type' => $forfeitSide === null ? null : 'wo',
                    'suspended' => false,
                    'suspension_reason' => null,
                ]);

                $sheet = GameSheet::updateOrCreate(
                    ['game_id' => $game->id],
                    [
                        'status_sheet' => 'closed',
                        'venue' => 'Polideportivo Municipal',
                        'referee_name' => $game->referee?->name_referee ?? 'Árbitro de prueba',
                        'scorekeeper_name' => 'Planillero de prueba',
                        'observations' => $forfeitSide === null ? null : 'Equipo ausente - WO 2-0 (25-0/25-0)',
                        'opened_by' => $closedBy,
                        'closed_by' => $closedBy,
                        'closed_at' => now(),
                        'local_absent' => $forfeitSide === 'local',
                        'visitor_absent' => $forfeitSide === 'visitor',
                    ]
                );

                $sheet->players()->delete();
                $this->snapshotPlayers($sheet, $game->teamLocal->players, (int) $game->id_team_local, $forfeitSide !== 'local');
                $this->snapshotPlayers($sheet, $game->teamVisitor->players, (int) $game->id_team_visitor, $forfeitSide !== 'visitor');
            });
        }
    }

    /** @return array<int, string> Game ID to absent side. */
    private function selectWalkoverGames(Collection $games, Collection $fixtures): array
    {
        $selected = [];

        foreach (['Fecha 1', 'Fecha 2'] as $fixtureName) {
            $fixture = $fixtures->get($fixtureName);
            if (! $fixture) {
                throw new LogicException("No existe {$fixtureName} para el Torneo de Prueba 2026.");
            }

            $fixtureGames = $games->filter(fn (Game $candidate) => (int) $candidate->id_fixture === (int) $fixture->id);
            $alreadyHasClosedWo = $fixtureGames->contains(fn (Game $candidate) => $candidate->sheet?->isClosed()
                && $candidate->forfeit_type === 'wo');
            if ($alreadyHasClosedWo) {
                continue;
            }

            $game = $fixtureGames->first(fn (Game $candidate) => ! $candidate->sheet?->isClosed());

            if (! $game) {
                throw new LogicException("No hay un partido pendiente en {$fixtureName} para asignar el WO de prueba.");
            }

            // Se alterna el equipo ausente para representar ambos lados del WO.
            $selected[$game->id] = $fixtureName === 'Fecha 1' ? 'visitor' : 'local';
        }

        return $selected;
    }

    private function normalResult(Game $game, int $index, bool $winnerIsLocal): array
    {
        $target = ($game->set_format ?? 'best_of_3') === 'best_of_5' ? 3 : 2;
        $loserSets = $index % 2 === 0 ? 0 : $target - 1;
        $winnerSets = $target;
        $playedSets = $winnerSets + $loserSets;
        $result = [
            'sets_local' => $winnerIsLocal ? $winnerSets : $loserSets,
            'sets_visitor' => $winnerIsLocal ? $loserSets : $winnerSets,
        ];

        for ($set = 1; $set <= 5; $set++) {
            $localField = "set_{$set}_points_local";
            $visitorField = "set_{$set}_points_visitor";
            $result[$localField] = null;
            $result[$visitorField] = null;

            if ($set > $playedSets) {
                continue;
            }

            $winnerWonSet = $set <= $winnerSets;
            $decidingSet = $target === 3 && $set === 5;
            $winnerPoints = $decidingSet ? 15 : 25;
            $loserPoints = $decidingSet ? 12 : 21;
            $localWonSet = $winnerIsLocal === $winnerWonSet;
            $result[$localField] = $localWonSet ? $winnerPoints : $loserPoints;
            $result[$visitorField] = $localWonSet ? $loserPoints : $winnerPoints;
        }

        return $result;
    }

    private function walkoverResult(bool $winnerIsLocal): array
    {
        return [
            'sets_local' => $winnerIsLocal ? 2 : 0,
            'sets_visitor' => $winnerIsLocal ? 0 : 2,
            'set_1_points_local' => $winnerIsLocal ? 25 : 0,
            'set_1_points_visitor' => $winnerIsLocal ? 0 : 25,
            'set_2_points_local' => $winnerIsLocal ? 25 : 0,
            'set_2_points_visitor' => $winnerIsLocal ? 0 : 25,
            'set_3_points_local' => null,
            'set_3_points_visitor' => null,
            'set_4_points_local' => null,
            'set_4_points_visitor' => null,
            'set_5_points_local' => null,
            'set_5_points_visitor' => null,
        ];
    }

    private function snapshotPlayers(GameSheet $sheet, Collection $players, int $teamId, bool $present): void
    {
        foreach ($players as $player) {
            GameSheetPlayer::create([
                'game_sheet_id' => $sheet->id,
                'player_id' => $player->id,
                'team_id' => $teamId,
                'name_player' => $player->name_player,
                'dni_player' => TournamentPeople::dni($player->dni_player),
                'present' => $present,
            ]);
        }
    }
}
