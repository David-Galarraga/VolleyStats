<?php

namespace App\Http\Controllers;

use App\Models\Fixture;
use App\Models\Tournament;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class FixtureController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $tournaments = Tournament::query()->orderByDesc('start_date')->get(['id', 'name_tournament']);
        $selectedTournamentId = $request->integer('tournament');
        $selectedTournamentId = $tournaments->contains('id', $selectedTournamentId) ? $selectedTournamentId : null;
        $fixtures = $selectedTournamentId
            ? Fixture::with('tournament')->withCount('games')
                ->where('id_tournament', $selectedTournamentId)
                ->orderByDesc('start_date')
                ->get()
            : collect();

        return Inertia::render('Fixtures/Index', [
            'fixtures' => $fixtures,
            'tournaments' => $tournaments,
            'selectedTournamentId' => $selectedTournamentId,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return Inertia::render('Fixtures/Create', [
            'tournaments' => Tournament::all(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate($this->rules());

        $tournamentId = (int) $request->input('id_tournament');

        Fixture::create([
            'id_tournament' => $tournamentId,
            'phase' => $request->input('phase'),
            'name_fixture' => $request->input('phase') === 'playoff' ? 'Play off' : $this->nextFixtureName($tournamentId),
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'status_fixture' => $request->input('status_fixture', 'scheduled'),
        ]);

        return redirect()->route('fixtures.index');
    }

    /**
     * Display the specified resource.
     */
    public function show(Fixture $fixture)
    {
        return Inertia::render('Fixtures/Show', [
            'fixture' => $fixture->load(['tournament', 'games.teamLocal', 'games.teamVisitor', 'availabilities.team']),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Fixture $fixture)
    {
        return Inertia::render('Fixtures/Edit', [
            'fixture' => $fixture,
            'tournaments' => Tournament::all(),
            'hasGames' => $fixture->games()->exists(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Fixture $fixture)
    {
        $request->validate($this->rules($fixture, true));

        $phase = $fixture->games()->exists() ? $fixture->phase : $request->input('phase');
        $name = $fixture->name_fixture;
        if (! $fixture->games()->exists() && $phase !== $fixture->phase) {
            $name = $phase === 'playoff' ? 'Play off' : $this->nextFixtureName((int) $request->input('id_tournament'), $fixture->id);
        }

        $fixture->update([
            'id_tournament' => $request->input('id_tournament'),
            'phase' => $phase,
            'name_fixture' => $name,
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
            'status_fixture' => $request->input('status_fixture', 'scheduled'),
        ]);

        return redirect()->route('fixtures.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Fixture $fixture)
    {
        if ($fixture->games()->exists()) {
            return redirect()->back()->withErrors([
                'fixture' => 'No se puede eliminar el fixture porque tiene partidos asociados.',
            ]);
        }

        $fixture->delete();

        return redirect()->route('fixtures.index');
    }

    /**
     * Generate the next fixture name for a tournament (Fecha 1, Fecha 2, ...).
     */
    private function nextFixtureName(int $tournamentId, ?int $exceptFixtureId = null): string
    {
        $max = Fixture::query()
            ->where('id_tournament', $tournamentId)
            ->when($exceptFixtureId, fn ($query) => $query->where('id', '!=', $exceptFixtureId))
            ->pluck('name_fixture')
            ->reduce(function (int $carry, string $name): int {
                return preg_match('/^Fecha\s+(\d+)/i', trim($name), $matches)
                    ? max($carry, (int) $matches[1])
                    : $carry;
            }, 0);

        return 'Fecha '.($max + 1);
    }

    /**
     * Validation rules shared by store and update.
     */
    private function rules(?Fixture $fixture = null, bool $updating = false): array
    {
        return [
            'phase' => [
                $updating && $fixture?->games()->exists() ? 'nullable' : 'required',
                Rule::in(['regular', 'playoff']),
                function ($attribute, $value, $fail) use ($fixture, $updating) {
                    if ($updating && $fixture?->games()->exists() && $value !== null && $value !== $fixture->phase) {
                        $fail('No se puede cambiar la fase porque el fixture ya tiene partidos asociados.');
                    }
                },
            ],
            'id_tournament' => [
                'required',
                'exists:tournaments,id',
                function ($attribute, $value, $fail) use ($fixture) {
                    if ($fixture
                        && (int) $value !== (int) $fixture->id_tournament
                        && ($fixture->games()->exists() || $fixture->availabilities()->exists())
                    ) {
                        $fail('No se puede cambiar el torneo porque el fixture ya tiene partidos asociados.');
                    }
                },
            ],
            'start_date' => [
                'required',
                'date',
                function ($attribute, $value, $fail) {
                    try {
                        $start = Carbon::parse($value);
                    } catch (\Throwable) {
                        $fail('La fecha de inicio no es válida.');

                        return;
                    }

                    if ($start->dayOfWeek !== Carbon::SATURDAY) {
                        $fail('La fecha de inicio debe ser un sábado.');
                    }
                },
            ],
            'end_date' => [
                'required',
                'date',
                'after:start_date',
                function ($attribute, $value, $fail) {
                    try {
                        $start = Carbon::parse((string) request()->input('start_date'));
                    } catch (\Throwable) {
                        $fail('La fecha de inicio no es válida.');

                        return;
                    }

                    try {
                        $end = Carbon::parse($value);
                    } catch (\Throwable) {
                        $fail('La fecha de fin no es válida.');

                        return;
                    }

                    if ($end->dayOfWeek !== Carbon::SUNDAY) {
                        $fail('La fecha de fin debe ser un domingo.');
                    }
                    if (! $start->copy()->addDay()->isSameDay($end)) {
                        $fail('El fixture debe abarcar solo sábado y domingo.');
                    }
                },
            ],
            'status_fixture' => ['nullable', 'string', Rule::in(['scheduled', 'in_progress', 'finished', 'canceled'])],
        ];
    }
}
