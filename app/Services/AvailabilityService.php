<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Team;
use App\Models\TeamAvailability;
use Illuminate\Database\Eloquent\Collection;

class AvailabilityService
{
    /**
     * Convert a "HH:MM" or "HH:MM:SS" time string to minutes since midnight.
     */
    public static function toMinutes(string $time): int
    {
        $parts = array_pad(explode(':', $time), 2, 0);

        return (int) $parts[0] * 60 + (int) $parts[1];
    }

    /**
     * Convert minutes since midnight back to a "HH:MM" string.
     */
    public static function fromMinutes(int $minutes): string
    {
        $minutes = max(0, min($minutes, 24 * 60 - 1));

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * Whether two time windows overlap.
     */
    public static function overlaps(string $startA, string $endA, string $startB, string $endB): bool
    {
        return self::toMinutes($startA) < self::toMinutes($endB)
            && self::toMinutes($startB) < self::toMinutes($endA);
    }

    /**
     * Intersection of two time windows, or null if they don't overlap.
     *
     * @return array{start: string, end: string}|null
     */
    public static function intersection(string $startA, string $endA, string $startB, string $endB): ?array
    {
        if (! self::overlaps($startA, $endA, $startB, $endB)) {
            return null;
        }

        $start = max(self::toMinutes($startA), self::toMinutes($startB));
        $end = min(self::toMinutes($endA), self::toMinutes($endB));

        return [
            'start' => self::fromMinutes($start),
            'end' => self::fromMinutes($end),
        ];
    }

    /**
     * Whether a time falls within a window.
     *
     * Half-open interval [start, end): consistente con overlaps(),
     * dos ventanas contiguas (14:00-17:00 y 17:00-19:00) no se solapan
     * y un partido a las 17:00 no pertenece a la primera.
     * Mantener sincronizado con resources/js/utils/availability.ts.
     */
    public static function windowContainsTime(string $start, string $end, string $time): bool
    {
        $minutes = self::toMinutes($time);

        return $minutes >= self::toMinutes($start) && $minutes < self::toMinutes($end);
    }

    /**
     * Whether a team has any availability window in the fixture.
     *
     * Un equipo con al menos una franja queda restringido a ellas. Si no
     * tiene ninguna, se considera disponible durante todo el fixture.
     */
    public static function teamHasRestrictions(Fixture $fixture, int $teamId): bool
    {
        return $fixture->availabilities()
            ->where('id_team', $teamId)
            ->exists();
    }

    /**
     * Availability windows declared by a team for a given date.
     */
    public static function windowsForTeam(Fixture $fixture, int $teamId, string $date): Collection
    {
        return $fixture->availabilities()
            ->where('id_team', $teamId)
            ->where('date', $date)
            ->get();
    }

    /**
     * Whether a team can play at the given date and time.
     *
     * Los equipos sin restricciones están disponibles siempre. Los equipos
     * con franjas solo pueden jugar dentro de ellas y en los días declarados.
     */
    public static function teamIsAvailable(Fixture $fixture, int $teamId, string $date, string $time): bool
    {
        if (! self::teamHasRestrictions($fixture, $teamId)) {
            return true;
        }

        return self::windowsForTeam($fixture, $teamId, $date)
            ->contains(fn (TeamAvailability $window) => self::windowContainsTime(
                $window->start_time,
                $window->end_time,
                $time
            ));
    }

    /**
     * Whether two teams can face each other on the given date under their
     * availability restrictions.
     */
    public static function teamIsCompatible(Fixture $fixture, int $localTeamId, int $visitorTeamId, string $date): bool
    {
        $localRestricted = self::teamHasRestrictions($fixture, $localTeamId);
        $visitorRestricted = self::teamHasRestrictions($fixture, $visitorTeamId);

        if (! $localRestricted && ! $visitorRestricted) {
            return true;
        }

        $localWindows = $localRestricted
            ? self::windowsForTeam($fixture, $localTeamId, $date)
            : null;
        $visitorWindows = $visitorRestricted
            ? self::windowsForTeam($fixture, $visitorTeamId, $date)
            : null;

        if ($localWindows?->isEmpty() || $visitorWindows?->isEmpty()) {
            return false;
        }

        if (! $localWindows || ! $visitorWindows) {
            return true;
        }

        foreach ($localWindows as $localWindow) {
            foreach ($visitorWindows as $visitorWindow) {
                if (self::overlaps(
                    $localWindow->start_time,
                    $localWindow->end_time,
                    $visitorWindow->start_time,
                    $visitorWindow->end_time
                )) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * IDs of confirmed teams in the local team's category that are compatible
     * with the local team on the given date.
     *
     * Lógica espejo en resources/js/utils/availability.ts::compatibleOpponentIds.
     * Mantener ambas sincronizadas.
     *
     * @return array<int, int>
     */
    public static function compatibleOpponentIds(Fixture $fixture, int $localTeamId, string $date): array
    {
        $localTeam = Team::find($localTeamId);

        if (! $localTeam) {
            return [];
        }

        return Team::forCompetition($fixture->id_tournament)
            ->where('id_category', $localTeam->id_category)
            ->where('id', '!=', $localTeamId)
            ->pluck('id')
            ->filter(fn (int $teamId) => self::teamIsCompatible(
                $fixture,
                $localTeamId,
                $teamId,
                $date
            ))
            ->values()
            ->all();
    }
}
