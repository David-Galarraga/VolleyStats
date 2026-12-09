export interface Availability {
    id: number;
    id_fixture: number;
    id_team: number;
    date: string;
    start_time: string;
    end_time: string;
    team?: {
        id: number;
        name_team: string;
        id_category?: number;
        category?: {
            id_category: number;
            name_category: string;
            genero_category: string;
        };
    };
}

export interface TimeRange {
    start: string;
    end: string;
}

export function toMinutes(time: string): number {
    const [hours, minutes] = time.split(":").map(Number);
    return hours * 60 + minutes;
}

export function fromMinutes(minutes: number): string {
    const clamped = Math.max(0, Math.min(minutes, 24 * 60 - 1));
    const hours = Math.floor(clamped / 60);
    const mins = clamped % 60;
    return `${String(hours).padStart(2, "0")}:${String(mins).padStart(2, "0")}`;
}

export function overlaps(
    a: Pick<Availability, "start_time" | "end_time">,
    b: Pick<Availability, "start_time" | "end_time">
): boolean {
    // Intervalo semiabierto [start, end): contiguas no se solapan.
    // Mantener sincronizado con App\Services\AvailabilityService::overlaps().
    return (
        toMinutes(a.start_time) < toMinutes(b.end_time) &&
        toMinutes(b.start_time) < toMinutes(a.end_time)
    );
}

/** Un instante pertenece a la ventana si cae en [start, end). */
export function windowContainsTime(
    window: Pick<Availability, "start_time" | "end_time">,
    time: string
): boolean {
    const minutes = toMinutes(time);
    return (
        minutes >= toMinutes(window.start_time) &&
        minutes < toMinutes(window.end_time)
    );
}

export function intersection(
    a: Pick<Availability, "start_time" | "end_time">,
    b: Pick<Availability, "start_time" | "end_time">
): TimeRange | null {
    if (!overlaps(a, b)) return null;

    const start = Math.max(toMinutes(a.start_time), toMinutes(b.start_time));
    const end = Math.min(toMinutes(a.end_time), toMinutes(b.end_time));

    return { start: fromMinutes(start), end: fromMinutes(end) };
}

/**
 * Un equipo está restringido si tiene al menos una franja en el fixture.
 * Sin franjas, se considera disponible todo el tiempo.
 */
export function isTeamRestricted(
    availabilities: Availability[],
    teamId: number
): boolean {
    return availabilities.some((a) => a.id_team === teamId);
}

export function windowsForTeam(
    availabilities: Availability[],
    teamId: number,
    date: string
): Availability[] {
    const target = date.slice(0, 10);
    return availabilities.filter(
        (a) => a.id_team === teamId && a.date.slice(0, 10) === target
    );
}

/**
 * Si el equipo no tiene restricciones, está disponible siempre.
 * Si tiene franjas, solo puede jugar dentro de ellas y en los días declarados.
 */
export function isTeamAvailable(
    availabilities: Availability[],
    teamId: number,
    date: string,
    time: string
): boolean {
    if (!isTeamRestricted(availabilities, teamId)) return true;

    return windowsForTeam(availabilities, teamId, date).some((window) =>
        windowContainsTime(window, time)
    );
}

/**
 * Franjas horarias permitidas para un partido entre dos equipos en una fecha.
 * Devuelve [] cuando ambos están restringidos y no hay coincidencia, o cuando
 * alguno está restringido pero no declaró franjas para ese día.
 */
export function compatibleTimeRanges(
    availabilities: Availability[],
    localTeamId: number,
    visitorTeamId: number,
    date: string
): TimeRange[] {
    const localRestricted = isTeamRestricted(availabilities, localTeamId);
    const visitorRestricted = isTeamRestricted(availabilities, visitorTeamId);

    if (!localRestricted && !visitorRestricted) return [];

    const localWindows = localRestricted
        ? windowsForTeam(availabilities, localTeamId, date)
        : null;
    const visitorWindows = visitorRestricted
        ? windowsForTeam(availabilities, visitorTeamId, date)
        : null;

    if (localWindows?.length === 0 || visitorWindows?.length === 0) {
        return [];
    }

    if (!localWindows) {
        return mergeRanges(
            visitorWindows!.map((window) => ({
                start: window.start_time,
                end: window.end_time,
            }))
        );
    }

    if (!visitorWindows) {
        return mergeRanges(
            localWindows.map((window) => ({
                start: window.start_time,
                end: window.end_time,
            }))
        );
    }

    const ranges: TimeRange[] = [];

    for (const localWindow of localWindows) {
        for (const visitorWindow of visitorWindows) {
            const inter = intersection(localWindow, visitorWindow);
            if (inter) ranges.push(inter);
        }
    }

    return mergeRanges(ranges);
}

/** Si un equipo no tiene restricciones, es compatible con cualquier rival. */
export function isOpponentCompatible(
    availabilities: Availability[],
    localTeamId: number,
    visitorTeamId: number,
    date: string
): boolean {
    if (
        !isTeamRestricted(availabilities, localTeamId) &&
        !isTeamRestricted(availabilities, visitorTeamId)
    ) {
        return true;
    }

    return (
        compatibleTimeRanges(
            availabilities,
            localTeamId,
            visitorTeamId,
            date
        ).length > 0
    );
}

export function compatibleOpponentIds(
    availabilities: Availability[],
    localTeamId: number,
    date: string,
    candidateTeamIds: number[]
): Set<number> {
    // Espejo de App\Services\AvailabilityService::compatibleOpponentIds().
    // Mantener sincronizado.
    return new Set(
        candidateTeamIds.filter(
            (teamId) =>
                teamId !== localTeamId &&
                isOpponentCompatible(
                    availabilities,
                    localTeamId,
                    teamId,
                    date
                )
        )
    );
}

function mergeRanges(ranges: TimeRange[]): TimeRange[] {
    const sorted = [...ranges].sort(
        (a, b) => toMinutes(a.start) - toMinutes(b.start)
    );

    const merged: TimeRange[] = [];

    for (const range of sorted) {
        const last = merged[merged.length - 1];

        if (last && toMinutes(range.start) <= toMinutes(last.end)) {
            if (toMinutes(range.end) > toMinutes(last.end)) {
                last.end = range.end;
            }
        } else {
            merged.push({ ...range });
        }
    }

    return merged;
}
