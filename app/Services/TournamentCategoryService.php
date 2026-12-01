<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Game;
use App\Models\Team;
use App\Models\Tournament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TournamentCategoryService
{
    public function attach(Tournament $tournament, Category $source, array $pivot = []): Category
    {
        return DB::transaction(function () use ($tournament, $source, $pivot) {
            $category = Category::create(['name_category' => $source->name_category, 'genero_category' => $source->genero_category, 'id_tournament' => $tournament->id]);
            $tournament->categories()->attach($category->getKey(), $pivot);

            return $category;
        });
    }

    public function summary(Tournament $tournament, Category $category, ?int $count = null): array
    {
        $count ??= $tournament->teams()->where('id_category', $category->getKey())->count();

        return [
            'teams_count' => $count,
            'possible_matches' => intdiv($count * ($count - 1), 2),
            'team_limit' => $category->pivot->number_teams === null ? null : (int) $category->pivot->number_teams,
            'registration_closed' => $category->pivot->registration_closed_at !== null,
        ];
    }

    public function linkedCategory(Tournament $tournament, Category $category): Category
    {
        return $tournament->categories()->whereKey($category->getKey())->firstOrFail();
    }

    public function ensureOpen(array $summary): void
    {
        if ($summary['registration_closed']) {
            throw ValidationException::withMessages(['registration' => 'Reabrí las inscripciones de la categoría para realizar este cambio.']);
        }
    }

    public function ensureSpace(array $summary): void
    {
        $this->ensureOpen($summary);
        if ($summary['team_limit'] !== null && $summary['teams_count'] >= $summary['team_limit']) {
            throw ValidationException::withMessages(['team' => 'La categoría alcanzó su cupo de equipos.']);
        }
    }

    public function updateLimit(Tournament $tournament, Category $category, ?int $limit): void
    {
        $summary = $this->summary($tournament, $category);
        if ($limit === $summary['team_limit']) {
            return;
        }

        $this->ensureOpen($summary);
        if ($limit !== null && $limit < $summary['teams_count']) {
            throw ValidationException::withMessages(['number_teams' => "El cupo debe ser al menos {$summary['teams_count']}, la cantidad de equipos cargados."]);
        }

        $tournament->categories()->updateExistingPivot($category->getKey(), ['number_teams' => $limit]);
    }

    public function setClosed(Tournament $tournament, Category $category, bool $closed): void
    {
        DB::transaction(function () use ($tournament, $category, $closed) {
            Tournament::whereKey($tournament->id)->lockForUpdate()->firstOrFail();
            $linked = $this->linkedCategory($tournament, $category);
            abort_unless((int) $linked->id_tournament === (int) $tournament->id, 409);
            $summary = $this->summary($tournament, $linked);

            if ($closed && $summary['team_limit'] !== null) {
                $difference = $summary['team_limit'] - $summary['teams_count'];
                if ($difference !== 0) {
                    $message = $difference > 0
                        ? "Faltan {$difference} equipos para completar el cupo. Agregá equipos o ajustá el cupo."
                        : 'Hay más equipos cargados que el cupo definido. Quitá equipos o ajustá el cupo.';
                    throw ValidationException::withMessages(['registration' => $message]);
                }
            }

            if ($closed !== $summary['registration_closed']) {
                $tournament->categories()->updateExistingPivot($linked->getKey(), ['registration_closed_at' => $closed ? now() : null]);
            }
        });
    }

    public function ensureRemovable(Tournament $tournament, Category $category): void
    {
        if (Team::where('id_tournament', $tournament->id)->where('id_category', $category->getKey())->exists()
            || Game::where('id_tournament', $tournament->id)->where('id_category', $category->getKey())->exists()
            || DB::table('playoff_brackets')->where('tournament_id', $tournament->id)->where('category_id', $category->getKey())->exists()) {
            throw ValidationException::withMessages(['categories' => 'No se puede quitar una categoría con equipos o actividad deportiva.']);
        }
    }
}
