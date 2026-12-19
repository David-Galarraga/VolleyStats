import React from "react";
import { Head, Link, router } from "@inertiajs/react";
import PublicLayout from "@/Layouts/PublicLayout";
import { Button, Input, Select, Text } from "@/Components/Atoms";
import MatchupCard from "@/Components/MatchupCard";

interface Tournament {
    id: number;
    name_tournament: string;
}

interface Team {
    id: number;
    name_team: string;
}

interface MatchResult {
    sets_local: number;
    sets_visitor: number;
}

interface Game {
    id: number;
    date: string;
    time: string;
    team_local?: Team;
    team_visitor?: Team;
    result?: string;
    match_result?: MatchResult | null;
}

interface Fixture {
    id: number;
    id_tournament: number;
    name_fixture: string;
    start_date: string;
    end_date: string;
    status_fixture: string;
    tournament?: Tournament;
    games: Game[];
}

interface Props {
    fixtures: Fixture[];
    tournaments: Tournament[];
    selectedTournamentId: number | null;
}

const statusLabels: Record<string, string> = {
    scheduled: "Programado",
    in_progress: "En curso",
    finished: "Finalizado",
    canceled: "Cancelado",
};

const formatDate = (iso: string) => {
    if (!iso) return "-";
    const normalized = iso.slice(0, 10);
    const [year, month, day] = normalized.split("-");
    if (!year || !month || !day) return "-";
    return `${day}/${month}/${year}`;
};

const sortByTime = (games: Game[]) =>
    [...games].sort((a, b) => (a.time || "").localeCompare(b.time || ""));

export default function Fixtures({ fixtures, tournaments, selectedTournamentId }: Props) {
    const [search, setSearch] = React.useState("");

    const visibleFixtures = React.useMemo(() => {
        const term = search.trim().toLowerCase();
        return fixtures.filter(
            (fixture) =>
                (term === "" ||
                    fixture.name_fixture.toLowerCase().includes(term) ||
                    (fixture.tournament?.name_tournament ?? "").toLowerCase().includes(term))
        );
    }, [fixtures, search]);

    const handleTournamentChange = (value: string) => {
        router.get(route("lector.fixtures.index"), value ? { tournament: value } : {}, {
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <PublicLayout>
            <Head title="Fixtures" />
            <div className="py-10">
                <div className="mx-auto max-w-7xl space-y-8 px-4 sm:px-6 lg:px-8">
                    <section className="overflow-hidden rounded-lg border-t-4 border-yellow-400 bg-white shadow-md">
                        <div className="p-6 sm:p-8">
                            <Text variant="h1" color="primary">Fixtures</Text>
                            <Text variant="p" className="mt-2 text-slate-600">
                                Consulta partidos anteriores y proximos por torneo.
                            </Text>
                        </div>
                    </section>

                    <section className="overflow-hidden rounded-lg border-t-4 border-indigo-400 bg-white shadow-md">
                        <div className="border-b border-slate-100 px-5 py-5 sm:px-8">
                            <Text variant="h2" color="primary">Fixtures y partidos</Text>
                        </div>

                        <div className="grid grid-cols-1 gap-3 px-5 pt-5 sm:grid-cols-2 sm:px-8">
                            <Select
                                value={selectedTournamentId ?? ""}
                                onChange={(event) => handleTournamentChange(event.target.value)}
                                aria-label="Seleccionar torneo"
                            >
                                <option value="">Selecciona un torneo</option>
                                {tournaments.map((tournament) => (
                                    <option key={tournament.id} value={tournament.id}>
                                        {tournament.name_tournament}
                                    </option>
                                ))}
                            </Select>
                            {selectedTournamentId && <Input
                                type="search"
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Buscar por fixture..."
                                aria-label="Buscar fixtures"
                            />}
                        </div>

                        {selectedTournamentId ? <div className="space-y-6 p-5 sm:p-8">
                            {visibleFixtures.length > 0 ? (
                                visibleFixtures.map((fixture) => (
                                    <div key={fixture.id} className="rounded-lg border border-slate-200 p-4">
                                        <div className="mb-2 flex items-center justify-between gap-3">
                                            <div>
                                                <Text variant="h3" color="primary">
                                                    {fixture.tournament?.name_tournament ?? "Sin torneo"}
                                                </Text>
                                                <p className="text-sm text-slate-600">
                                                    {fixture.name_fixture} — {formatDate(fixture.start_date)} a{" "}
                                                    {formatDate(fixture.end_date)}
                                                </p>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-2">
                                                <span className="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">
                                                    {statusLabels[fixture.status_fixture] ?? fixture.status_fixture}
                                                </span>
                                                <Link href={`/lector/fixtures/${fixture.id}`}>
                                                    <Button variant="secondary" size="sm">
                                                        Ver
                                                    </Button>
                                                </Link>
                                            </div>
                                        </div>
                                        {fixture.games && fixture.games.length > 0 ? (
                                            <div className="mt-3 space-y-3">
                                                {sortByTime(fixture.games).map((game) => (
                                                    <MatchupCard
                                                        key={game.id}
                                                        localTeam={game.team_local?.name_team ?? "-"}
                                                        visitorTeam={game.team_visitor?.name_team ?? "-"}
                                                        time={game.time ? game.time.slice(0, 5) : "-"}
                                                        result={game.match_result
                                                            ? String(game.match_result.sets_local) + "-" + String(game.match_result.sets_visitor)
                                                            : game.result || "-"}
                                                    />
                                                ))}
                                            </div>
                                        ) : (
                                            <p className="mt-2 text-sm text-slate-500">
                                                Sin partidos cargados.
                                            </p>
                                        )}
                                    </div>
                                ))
                            ) : (
                                <p className="py-8 text-center text-sm text-slate-600">
                                    {fixtures.length === 0
                                        ? "Este torneo no tiene fixtures."
                                        : "No hay coincidencias para la busqueda."}
                                </p>
                            )}
                        </div> : <p className="p-8 text-center text-sm text-slate-600">Selecciona un torneo para ver sus fixtures y partidos.</p>}
                    </section>
                </div>
            </div>
        </PublicLayout>
    );
}
