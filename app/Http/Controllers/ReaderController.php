<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\Tournament;
use App\Services\PlayoffBracketService;
use App\Services\StandingsService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ReaderController extends Controller
{
    public function index(
        Request $request,
        StandingsService $standingsService,
        PlayoffBracketService $playoffBracketService
    ) {
        $data = $standingsService->forRequestedCombination($request->query('combination'));
        $data['playoffBracket'] = $playoffBracketService->forCombination($data['selectedCombination']);

        return Inertia::render('Reader/Index', $data);
    }

    public function fixtures(Request $request)
    {
        $tournaments = Tournament::query()->orderByDesc('start_date')->get(['id', 'name_tournament']);
        $selectedTournamentId = $request->integer('tournament');
        $selectedTournamentId = $tournaments->contains('id', $selectedTournamentId) ? $selectedTournamentId : null;
        $fixtures = $selectedTournamentId
            ? Fixture::with(['tournament', 'games.teamLocal', 'games.teamVisitor', 'games.matchResult'])
                ->where('id_tournament', $selectedTournamentId)
                ->orderBy('start_date')
                ->get()
            : collect();

        return Inertia::render('Reader/Fixtures', [
            'fixtures' => $fixtures,
            'tournaments' => $tournaments,
            'selectedTournamentId' => $selectedTournamentId,
        ]);
    }

    public function showFixture(Fixture $fixture)
    {
        return Inertia::render('Reader/FixtureShow', [
            'fixture' => $fixture->load(['tournament', 'games.teamLocal', 'games.teamVisitor', 'games.matchResult', 'availabilities.team']),
        ]);
    }
}
