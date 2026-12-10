<?php

namespace Database\Seeders;

use App\Models\Fixture;
use App\Models\Game;
use App\Models\GameSheet;
use App\Models\GameSheetPlayer;
use App\Models\PlayoffBracket;
use App\Models\PlayoffMatch;
use App\Models\Referee;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\User;
use App\Services\StandingsService;
use App\Support\TournamentPeople;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class PlayoffTestSeeder extends Seeder
{
    private const TOURNAMENT_NAME = 'Torneo de Prueba 2026';

    private const TIME_SLOTS = [
        '09:00:00', '10:00:00', '11:00:00', '12:00:00', '14:00:00',
        '15:00:00', '16:00:00', '17:00:00', '18:00:00', '19:00:00',
    ];

    public function run(): void
    {
        $tournament = Tournament::where('name_tournament', self::TOURNAMENT_NAME)->firstOrFail();
        $categories = $tournament->categories()->orderBy('id_category')->get();
        $standings = app(StandingsService::class);
        $rounds = ['initial' => [], 'semifinal' => [], 'final' => []];

        foreach ($categories as $category) {
            $rankedTeams = $standings->calculate($tournament->id, $category->id_category)
                ->map(fn (array $row) => Team::findOrFail($row['team_id']))
                ->values();

            if ($rankedTeams->count() !== 8) {
                throw new LogicException("La categoría {$category->name_category} ({$category->genero_category}) debe tener 8 u 11 equipos confirmados para seedear sus playoffs.");
            }

            $entrants = $rankedTeams;
            $bracket = PlayoffBracket::firstOrCreate([
                'tournament_id' => $tournament->id,
                'category_id' => $category->id_category,
            ]);
            $prefix = 'C'.$category->id_category.'-';
            $initialStage = 'Cuartos de final';
            $firstRound = [];

            foreach ([[0, 7], [3, 4], [2, 5], [1, 6]] as $index => [$seedA, $seedB]) {
                $number = $index + 1;
                $suffix = "Q{$number}";
                $firstRound[] = $this->saveBracketMatch($bracket, $tournament, $prefix.$suffix, $initialStage, [
                    'team_a_id' => $entrants[$seedA]->id,
                    'team_b_id' => $entrants[$seedB]->id,
                    'source_a_type' => null,
                    'source_a_match_id' => null,
                    'source_b_type' => null,
                    'source_b_match_id' => null,
                ]);
            }

            $semifinals = [];
            foreach ([[0, 1], [2, 3]] as $index => [$sourceA, $sourceB]) {
                $number = $index + 1;
                $semifinals[] = $this->saveBracketMatch($bracket, $tournament, $prefix."S{$number}", 'Semifinal', [
                    'team_a_id' => null,
                    'team_b_id' => null,
                    'source_a_type' => 'winner',
                    'source_a_match_id' => $firstRound[$sourceA]->id,
                    'source_b_type' => 'winner',
                    'source_b_match_id' => $firstRound[$sourceB]->id,
                ]);
            }

            $final = $this->saveBracketMatch($bracket, $tournament, $prefix.'F', 'Final', [
                'team_a_id' => null,
                'team_b_id' => null,
                'source_a_type' => 'winner',
                'source_a_match_id' => $semifinals[0]->id,
                'source_b_type' => 'winner',
                'source_b_match_id' => $semifinals[1]->id,
            ]);

            $rounds['initial'] = [...$rounds['initial'], ...$firstRound];
            $rounds['semifinal'] = [...$rounds['semifinal'], ...$semifinals];
            $rounds['final'][] = $final;
        }

        $fixtures = $this->fixturesFor($tournament);
        $refereeId = Referee::query()->orderBy('id')->value('id');
        $closedBy = User::query()->orderBy('id_user')->value('id_user');

        $this->seedRound($rounds['initial'], $fixtures['initial'], $refereeId, $closedBy, complete: true);
        $this->seedRound($rounds['semifinal'], $fixtures['semifinal'], $refereeId, $closedBy, complete: true);
        $this->seedRound($rounds['final'], $fixtures['final'], $refereeId, $closedBy, complete: false);
    }

    private function saveBracketMatch(PlayoffBracket $bracket, Tournament $tournament, string $code, string $stage, array $participants): PlayoffMatch
    {
        if (strlen($code) > 8) {
            throw new LogicException("El código {$code} supera el límite permitido para un cruce.");
        }

        $match = PlayoffMatch::where('tournament_id', $tournament->id)->where('code', $code)->first();
        if ($match && (int) $match->bracket_id !== (int) $bracket->id) {
            throw new LogicException("El código {$code} ya está usado por otro prode del torneo.");
        }

        $attributes = [
            'bracket_id' => $bracket->id,
            'tournament_id' => $tournament->id,
            'code' => $code,
            'stage' => $stage,
            'cup' => 'gold',
            ...$participants,
        ];

        if (! $match) {
            return PlayoffMatch::create($attributes);
        }

        $match->loadMissing('game.sheet');
        if ($match->game?->sheet?->isClosed()) {
            return $match;
        }

        $match->fill($attributes)->save();

        return $match->refresh();
    }

    private function fixturesFor(Tournament $tournament): array
    {
        $lastRegularFixture = Fixture::where('id_tournament', $tournament->id)
            ->where('phase', 'regular')
            ->orderByDesc('end_date')
            ->first();

        if (! $lastRegularFixture) {
            throw new LogicException('No hay un fixture regular para calcular el inicio de los playoffs.');
        }

        $firstSaturday = Carbon::parse($lastRegularFixture->end_date)->next(Carbon::SATURDAY);
        $definitions = [
            'initial' => ['Play off - Ronda inicial', 0],
            'semifinal' => ['Play off - Semifinales', 1],
            'final' => ['Play off - Finales', 2],
        ];
        $fixtures = [];

        foreach ($definitions as $round => [$name, $weekOffset]) {
            $saturday = $firstSaturday->copy()->addWeeks($weekOffset);
            $fixture = Fixture::firstOrCreate(
                ['id_tournament' => $tournament->id, 'name_fixture' => $name],
                [
                    'phase' => 'playoff',
                    'start_date' => $saturday->toDateString(),
                    'end_date' => $saturday->copy()->addDay()->toDateString(),
                    'status_fixture' => 'scheduled',
                ]
            );

            if ($fixture->phase !== 'playoff') {
                throw new LogicException("El fixture {$name} existe con una fase distinta de playoff.");
            }

            $fixtures[$round] = $fixture;
        }

        return $fixtures;
    }

    /** @param array<int, PlayoffMatch> $matches */
    private function seedRound(array $matches, Fixture $fixture, ?int $refereeId, ?int $closedBy, bool $complete): void
    {
        $perDay = max(1, (int) ceil(count($matches) / 2));
        if ($perDay > count(self::TIME_SLOTS)) {
            throw new LogicException("Hay demasiados partidos para programar {$fixture->name_fixture} en un fin de semana.");
        }

        foreach ($matches as $index => $match) {
            $dayIndex = intdiv($index, $perDay);
            $slotIndex = $index % $perDay;
            $date = $dayIndex === 0 ? $fixture->start_date : $fixture->end_date;
            $this->seedMatch($match, $fixture, $date->format('Y-m-d'), self::TIME_SLOTS[$slotIndex], $refereeId, $closedBy, $complete);
        }
    }

    private function seedMatch(PlayoffMatch $match, Fixture $fixture, string $date, string $time, ?int $refereeId, ?int $closedBy, bool $complete): void
    {
        DB::transaction(function () use ($match, $fixture, $date, $time, $refereeId, $closedBy, $complete): void {
            $match->refresh()->load([
                'teamA', 'teamB',
                'sourceA.game.matchResult', 'sourceA.game.teamLocal', 'sourceA.game.teamVisitor',
                'sourceB.game.matchResult', 'sourceB.game.teamLocal', 'sourceB.game.teamVisitor',
                'game.sheet',
            ]);

            $game = $match->game;
            if ($game?->sheet?->isClosed()) {
                return;
            }

            $teamA = $match->resolvedTeam('a');
            $teamB = $match->resolvedTeam('b');
            if (! $teamA || ! $teamB || (int) $teamA->id === (int) $teamB->id) {
                throw new LogicException("No se pudieron resolver dos equipos distintos para el cruce {$match->code}.");
            }

            if (! $game) {
                $game = Game::create([
                    'id_tournament' => $match->tournament_id,
                    'id_category' => $match->bracket->category_id,
                    'id_fixture' => $fixture->id,
                    'id_team_local' => $teamA->id,
                    'id_team_visitor' => $teamB->id,
                    'id_referee' => $refereeId,
                    'phase' => 'playoff',
                    'phase_instance' => $match->stage,
                    'set_format' => 'best_of_3',
                    'date' => $date,
                    'time' => $time,
                    'status_game' => 'pending',
                    'result' => 'pending',
                ]);
                $match->update(['game_id' => $game->id]);
            } elseif (! $complete && ($game->sheet || $game->matchResult)) {
                // Preserve any manually entered final result or scoresheet.
                return;
            } else {
                $game->update([
                    'id_tournament' => $match->tournament_id,
                    'id_category' => $match->bracket->category_id,
                    'id_fixture' => $fixture->id,
                    'id_team_local' => $teamA->id,
                    'id_team_visitor' => $teamB->id,
                    'id_referee' => $refereeId,
                    'phase' => 'playoff',
                    'phase_instance' => $match->stage,
                    'set_format' => 'best_of_3',
                    'date' => $date,
                    'time' => $time,
                ]);
            }

            if (! $complete) {
                return;
            }

            $teamA->load('players');
            $teamB->load('players');
            if ($teamA->players->count() < 6 || $teamB->players->count() < 6) {
                throw new LogicException("Cada equipo del cruce {$match->code} necesita al menos seis jugadoras para cerrar la planilla.");
            }

            $result = [
                'sets_local' => 2,
                'sets_visitor' => 0,
                'set_1_points_local' => 25,
                'set_1_points_visitor' => 19,
                'set_2_points_local' => 25,
                'set_2_points_visitor' => 21,
                'set_3_points_local' => null,
                'set_3_points_visitor' => null,
                'set_4_points_local' => null,
                'set_4_points_visitor' => null,
                'set_5_points_local' => null,
                'set_5_points_visitor' => null,
            ];
            $game->matchResult()->updateOrCreate([], $result);
            $game->update([
                'status_game' => 'finished',
                'result' => 'finished',
                'set_local' => 2,
                'set_visitor' => 0,
            ]);

            $sheet = GameSheet::updateOrCreate(
                ['game_id' => $game->id],
                [
                    'status_sheet' => 'closed',
                    'venue' => 'Polideportivo Municipal',
                    'referee_name' => $game->referee?->name_referee ?? 'Árbitro de prueba',
                    'scorekeeper_name' => 'Planillero de prueba',
                    'observations' => 'Resultado de playoff seed',
                    'opened_by' => $closedBy,
                    'closed_by' => $closedBy,
                    'closed_at' => now(),
                    'local_absent' => false,
                    'visitor_absent' => false,
                ]
            );

            $sheet->players()->delete();
            $this->snapshotPlayers($sheet, $teamA->players, (int) $teamA->id);
            $this->snapshotPlayers($sheet, $teamB->players, (int) $teamB->id);
        });
    }

    private function snapshotPlayers(GameSheet $sheet, Collection $players, int $teamId): void
    {
        foreach ($players as $player) {
            GameSheetPlayer::create([
                'game_sheet_id' => $sheet->id,
                'player_id' => $player->id,
                'team_id' => $teamId,
                'name_player' => $player->name_player,
                'dni_player' => TournamentPeople::dni($player->dni_player),
                'present' => true,
            ]);
        }
    }
}
