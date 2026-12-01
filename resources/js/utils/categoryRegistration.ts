export interface CategoryRegistration {
    teams_count: number;
    possible_matches: number;
    team_limit: number | null;
    registration_closed: boolean;
}

export function registrationSummary({ teams_count, possible_matches, team_limit }: CategoryRegistration): string {
    const teams = team_limit !== null
        ? teams_count + " de " + team_limit + " equipos cargados"
        : teams_count === 0 ? "Aún no hay equipos asociados" : teams_count + (teams_count === 1 ? " equipo" : " equipos");

    return teams + " · " + possible_matches + (possible_matches === 1 ? " partido posible" : " partidos posibles");
}
