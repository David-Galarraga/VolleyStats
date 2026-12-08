import { confirmAction } from '@/Components/ConfirmationProvider';
import React from "react";
import { router } from "@inertiajs/react";
import { Link, Head } from "@inertiajs/react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Button, Input, Select, Text, Icon } from "@/Components/Atoms";

interface Tournament {
    id: number;
    name_tournament: string;
}

interface Fixture {
    id: number;
    id_tournament: number;
    name_fixture: string;
    start_date: string;
    end_date: string;
    status_fixture: string;
    games_count: number;
    tournament?: Tournament;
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

export default function Index({ fixtures, tournaments, selectedTournamentId }: Props) {
    const [search, setSearch] = React.useState("");
    const [statusFilter, setStatusFilter] = React.useState<string>("");

    const visibleFixtures = React.useMemo(() => {
        const term = search.trim().toLowerCase();
        return [...fixtures]
            .filter(
                (f) =>
                    (statusFilter === "" ||
                        f.status_fixture === statusFilter) &&
                    (term === "" ||
                        f.name_fixture.toLowerCase().includes(term) ||
                        f.tournament?.name_tournament
                            .toLowerCase()
                            .includes(term))
            )
            .sort((a, b) => a.start_date.localeCompare(b.start_date));
    }, [fixtures, search, statusFilter]);

    const handleTournamentChange = (value: string) => {
        router.get(route("fixtures.index"), value ? { tournament: value } : {}, {
            preserveScroll: true,
            replace: true,
        });
    };

    const groupedFixtures = React.useMemo(() => {
        const groups = new Map<
            number,
            { tournament?: Tournament; fixtures: Fixture[] }
        >();

        visibleFixtures.forEach((fixture) => {
            const group = groups.get(fixture.id_tournament);
            if (group) {
                group.fixtures.push(fixture);
            } else {
                groups.set(fixture.id_tournament, {
                    tournament: fixture.tournament,
                    fixtures: [fixture],
                });
            }
        });

        return [...groups.entries()].sort((a, b) =>
            (a[1].tournament?.name_tournament ?? "").localeCompare(
                b[1].tournament?.name_tournament ?? ""
            )
        );
    }, [visibleFixtures]);

    const handleDelete = async (id: number) => {
        if (await confirmAction("¿Estás seguro de que deseas eliminar este fixture?")) {
            router.delete(`/fixtures/${id}`);
        }
    };

    return (
        <AuthenticatedLayout
            header={
                <Text variant="h2" color="primary">
                    Fixtures
                </Text>
            }
        >
            <Head title="Fixtures" />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-md border-t-4 border-yellow-400 sm:rounded-lg">
                        <div className="p-8">
                            <div className="flex items-center justify-between mb-6">
                                <Link href="/standings">
                                    <Button variant="secondary" size="sm">
                                        <Icon name="chevronLeft" size="sm" />{" "}
                                        Volver
                                    </Button>
                                </Link>
                                <Link href="/fixtures/create">
                                    <Button variant="primary" size="md">
                                        Nuevo fixture
                                    </Button>
                                </Link>
                            </div>

                            <div className="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <Input
                                    type="search"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Buscar por fixture o torneo…"
                                    aria-label="Buscar fixtures por nombre o torneo"
                                />
                                <Select
                                    value={selectedTournamentId ?? ""}
                                    onChange={(e) => handleTournamentChange(e.target.value)}
                                    aria-label="Filtrar fixtures por torneo"
                                >
                                    <option value="">Selecciona un torneo</option>
                                    {tournaments.map((tournament) => (
                                        <option key={tournament.id} value={tournament.id}>
                                            {tournament.name_tournament}
                                        </option>
                                    ))}
                                </Select>
                                <Select
                                    value={statusFilter}
                                    onChange={(e) =>
                                        setStatusFilter(e.target.value)
                                    }
                                    aria-label="Filtrar fixtures por estado"
                                >
                                    <option value="">Todos los estados</option>
                                    {Object.entries(statusLabels).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        )
                                    )}
                                </Select>
                            </div>

                            {selectedTournamentId ? <div className="space-y-8">
                                {groupedFixtures.length > 0 ? groupedFixtures.map(
                                    ([tournamentId, group]) => (
                                        <div key={tournamentId}>
                                            <Text
                                                variant="h3"
                                                color="primary"
                                                className="mb-4"
                                            >
                                                {group.tournament
                                                    ?.name_tournament ||
                                                    "Sin torneo"}
                                            </Text>
                                            <div className="overflow-x-auto">
                                                <table className="min-w-full divide-y divide-gray-200">
                                                    <thead className="bg-gray-50">
                                                        <tr>
                                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                                Fecha
                                                            </th>
                                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                                Sábado
                                                            </th>
                                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                                Domingo
                                                            </th>
                                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                                Partidos
                                                            </th>
                                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                                Estado
                                                            </th>
                                                            <th className="px-6 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                                Acciones
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="bg-white divide-y divide-gray-200">
                                                        {group.fixtures.map(
                                                            (fixture) => (
                                                                <tr
                                                                    key={
                                                                        fixture.id
                                                                    }
                                                                    className="hover:bg-gray-50 transition-colors"
                                                                >
                                                                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700 font-medium">
                                                                        {
                                                                            fixture.name_fixture
                                                                        }
                                                                    </td>
                                                                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                                                        {formatDate(
                                                                            fixture.start_date
                                                                        )}
                                                                    </td>
                                                                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                                                        {formatDate(
                                                                            fixture.end_date
                                                                        )}
                                                                    </td>
                                                                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                                                        {
                                                                            fixture.games_count
                                                                        }
                                                                    </td>
                                                                    <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                                                        {statusLabels[
                                                                            fixture
                                                                                .status_fixture
                                                                        ] ||
                                                                            fixture.status_fixture ||
                                                                            "-"}
                                                                    </td>
                                                                    <td className="px-6 py-4 whitespace-nowrap text-right">
                                                                        <div className="flex items-center justify-end gap-2">
                                                                            <Link
                                                                                href={`/fixtures/${fixture.id}`}
                                                                            >
                                                                                <Button
                                                                                    variant="secondary"
                                                                                    size="sm"
                                                                                >
                                                                                    Ver
                                                                                </Button>
                                                                            </Link>
                                                                            <Link
                                                                                href={`/fixtures/${fixture.id}/edit`}
                                                                            >
                                                                                <Button
                                                                                    variant="secondary"
                                                                                    size="sm"
                                                                                >
                                                                                    Editar
                                                                                </Button>
                                                                            </Link>
                                                                            <Button
                                                                                variant="danger"
                                                                                size="sm"
                                                                                onClick={() =>
                                                                                    handleDelete(
                                                                                        fixture.id
                                                                                    )
                                                                                }
                                                                            >
                                                                                Eliminar
                                                                            </Button>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            )
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    )
                                ) : <p className="py-8 text-center text-sm text-slate-600">Este torneo no tiene fixtures.</p>}
                            </div> : <p className="py-8 text-center text-sm text-slate-600">Selecciona un torneo para ver sus fixtures y partidos.</p>}

                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
