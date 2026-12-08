<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Delegate;
use App\Models\Tournament;
use App\Models\Trainer;
use App\Services\TournamentCategoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Services\TeamRegistrationService;
use Inertia\Inertia;

class TournamentController extends Controller
{
    public function index()
    {
        $tournaments = Tournament::with('categories')->get();

        return Inertia::render('Tournaments/Index', [
            'tournaments' => $tournaments,
        ]);
    }

    public function show(Tournament $tournament)
    {
        $tournament->load([
            'categories' => fn ($query) => $query
                ->orderBy('name_category'),
        ]);

        $this->loadRegistrationSummaries($tournament);

        return Inertia::render('Tournaments/Show', [
            'tournament' => $tournament,
        ]);
    }

    public function categories(Tournament $tournament)
    {
        $tournament->load(['categories' => fn ($query) => $query->orderBy('name_category')]);
        $this->loadRegistrationSummaries($tournament);
        $linkedCategoryIds = $tournament->categories->pluck('id_category');

        return Inertia::render('Tournaments/Categories', [
            'tournament' => $tournament->only(['id', 'name_tournament']),
            'categories' => $tournament->categories,
            'availableCategories' => Category::query()
                ->whereNull('id_tournament')->whereNotIn('id_category', $linkedCategoryIds)
                ->orderBy('genero_category')
                ->orderBy('name_category')
                ->get(),
        ]);
    }

    private function loadRegistrationSummaries(Tournament $tournament): void
    {
        $counts = $tournament->teams()->selectRaw('id_category, count(*) as total')
            ->groupBy('id_category')->pluck('total', 'id_category');
        $service = app(TournamentCategoryService::class);

        foreach ($tournament->categories as $category) {
            $category->setAttribute('registration', $service->summary($tournament, $category, (int) ($counts[$category->getKey()] ?? 0)));
        }
    }

    public function closeRegistration(Tournament $tournament, Category $category, TournamentCategoryService $service)
    {
        $service->setClosed($tournament, $category, true);

        return back();
    }

    public function reopenRegistration(Tournament $tournament, Category $category, TournamentCategoryService $service)
    {
        $service->setClosed($tournament, $category, false);

        return back();
    }

    public function storeCategory(Request $request, Tournament $tournament)
    {
        $data = $request->validate([
            'id_category' => 'nullable|integer|exists:categories,id_category',
            'name_category' => 'required_without:id_category|string|max:50',
            'genero_category' => 'required_without:id_category|string|max:50',
            'number_teams' => 'nullable|integer|min:0',
        ]);

        if (! empty($data['id_category'])) {
            if ($tournament->categories()->where('categories.id_category', $data['id_category'])->exists()) {
                return back()->withErrors(['id_category' => 'La categoría ya está asociada a este torneo.']);
            }

            app(TournamentCategoryService::class)->attach($tournament, Category::findOrFail($data['id_category']), [
                'number_teams' => $data['number_teams'] ?? null,
            ]);
        } else {
            DB::transaction(function () use ($data, $tournament) {
                $category = Category::create([
                    'name_category' => $data['name_category'],
                    'genero_category' => $data['genero_category'],
                    'id_tournament' => $tournament->id,
                ]);

                $tournament->categories()->attach($category->id_category, [
                    'number_teams' => $data['number_teams'] ?? null,
                ]);
            });
        }

        return redirect()->route('tournaments.categories.index', $tournament);
    }

    public function updateCategory(Request $request, Tournament $tournament, Category $category)
    {
        abort_unless($tournament->categories()->where('categories.id_category', $category->id_category)->exists(), 404);

        abort_if($category->tournaments()->where('tournaments.id', '!=', $tournament->id)->exists(), 409, 'Separá las categorías históricas antes de editarlas.');
        $data = $request->validate([
            'name_category' => 'required|string|max:50',
            'genero_category' => 'required|string|max:50',
            'number_teams' => 'nullable|integer|min:0',
        ]);

        DB::transaction(function () use ($data, $category, $tournament) {
            Tournament::whereKey($tournament->id)->lockForUpdate()->firstOrFail();
            $service = app(TournamentCategoryService::class);
            $linked = $service->linkedCategory($tournament, $category);
            $service->updateLimit($tournament, $linked, isset($data['number_teams']) ? (int) $data['number_teams'] : null);

            $category->update([
                'name_category' => $data['name_category'],
                'genero_category' => $data['genero_category'],
            ]);
        });

        return redirect()->route('tournaments.categories.index', $tournament);
    }

    public function detachCategory(Tournament $tournament, Category $category)
    {
        abort_unless($tournament->categories()->where('categories.id_category', $category->id_category)->exists(), 404);

        DB::transaction(function () use ($tournament, $category) {
            Tournament::whereKey($tournament->id)->lockForUpdate()->firstOrFail();
            $service = app(TournamentCategoryService::class);
            $linked = $service->linkedCategory($tournament, $category);
            $service->ensureOpen($service->summary($tournament, $linked));
            $service->ensureRemovable($tournament, $linked);
            $tournament->categories()->detach($linked->getKey());
        });

        return redirect()->route('tournaments.categories.index', $tournament);
    }

    public function create()
    {
        return Inertia::render('Tournaments/Create', [
            'categories' => Category::whereNull('id_tournament')->get(),
        ]);
    }

    public function store(Request $request, TeamRegistrationService $registration)
    {
        $request->validate([
            'name_tournament' => 'required|string|max:100',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status_tournament' => ['nullable', 'string', Rule::in(['scheduled', 'in_progress', 'finished', 'canceled'])],

            'categories' => 'required|array|min:1',
            'categories.*.id_category' => 'required|exists:categories,id_category',
            'categories.*.number_teams' => 'nullable|integer|min:0',
            'categories.*.teams' => 'sometimes|array',
            'categories.*.teams.*' => 'array',
        ]);

        DB::transaction(function () use ($request, $registration) {
            $tournament = Tournament::create([
                'name_tournament' => $request->input('name_tournament'),
                'start_date' => $request->input('start_date'),
                'end_date' => $request->input('end_date'),
                'status_tournament' => $request->input('status_tournament'),
            ]);

            foreach ($request->input('categories') as $categoryIndex => $category) {
                $ownedCategory = app(TournamentCategoryService::class)->attach($tournament, Category::findOrFail($category['id_category']), [
                    'number_teams' => $category['number_teams'] ?? null,
                ]);
                foreach ($category['teams'] ?? [] as $teamIndex => $team) {
                    try {
                        $registration->save($tournament, $ownedCategory, [
                            ...collect($team)->only(['name_team', 'city_team', 'delegate', 'trainer', 'players'])->all(),
                            'action' => 'draft',
                        ]);
                    } catch (ValidationException $exception) {
                        $errors = collect($exception->errors())->mapWithKeys(fn ($messages, $field) => [
                            "categories.$categoryIndex.teams.$teamIndex.$field" => $messages,
                        ]);
                        throw ValidationException::withMessages($errors->all());
                    }
                }
            }
        });

        return redirect()->route('tournaments.index');
    }

    public function edit(Tournament $tournament)
    {
        return Inertia::render('Tournaments/Edit', [
            'tournament' => $tournament->load('categories'),
            'categories' => Category::whereNull('id_tournament')->orWhere('id_tournament', $tournament->id)->get(),
        ]);
    }

    public function update(Request $request, Tournament $tournament)
    {
        $request->validate([
            'name_tournament' => 'required|string|max:100',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after_or_equal:start_date',
            'status_tournament' => ['nullable', 'string', Rule::in(['scheduled', 'in_progress', 'finished', 'canceled'])],

            'categories' => 'required|array|min:1',
            'categories.*.id_category' => 'required|exists:categories,id_category',
            'categories.*.number_teams' => 'nullable|integer|min:0',
        ]);

        $selected = collect($request->input('categories'));
        DB::transaction(function () use ($tournament, $selected, $request) {
            Tournament::whereKey($tournament->id)->lockForUpdate()->firstOrFail();
            $service = app(TournamentCategoryService::class);
            foreach ($tournament->categories()->get() as $existing) {
                if (! $selected->contains('id_category', $existing->getKey())) {
                    $service->ensureOpen($service->summary($tournament, $existing));
                    $service->ensureRemovable($tournament, $existing);
                }
            }
            $tournament->update($request->only(['name_tournament', 'start_date', 'end_date', 'status_tournament']));
            $keep = [];
            foreach ($selected as $item) {
                $pivot = ['number_teams' => $item['number_teams'] ?? null];
                $category = $tournament->categories()->whereKey($item['id_category'])->first();
                if ($category) {
                    $service->updateLimit($tournament, $category, $pivot['number_teams'] === null ? null : (int) $pivot['number_teams']);
                } else {
                    $category = app(TournamentCategoryService::class)->attach($tournament, Category::findOrFail($item['id_category']), $pivot);
                }
                $keep[] = $category->getKey();
            }
            $tournament->categories()->detach($tournament->categories()->whereNotIn('categories.id_category', $keep)->pluck('categories.id_category'));
        });

        return redirect()->route('tournaments.index');
    }

    public function destroy(Tournament $tournament)
    {

        if ($tournament->fixtures()->exists() || $tournament->games()->exists() || $tournament->teams()->exists() || Delegate::where('id_tournament', $tournament->id)->exists() || Trainer::where('id_tournament', $tournament->id)->exists()
            || DB::table('playoff_matches')->where('tournament_id', $tournament->id)->exists()
            || DB::table('tournament_legacy_links')->where('id_tournament', $tournament->id)->exists()) {
            return redirect()->back()->withErrors([
                'tournament' => 'No se puede eliminar el torneo porque tiene equipos, personas, fixtures o actividad histórica asociada.',
            ]);
        }

        DB::transaction(function () use ($tournament) {
            $tournament->categories()->detach();
            Category::where('id_tournament', $tournament->id)->delete();
            $tournament->delete();
        });

        return redirect()->route('tournaments.index');
    }
}
