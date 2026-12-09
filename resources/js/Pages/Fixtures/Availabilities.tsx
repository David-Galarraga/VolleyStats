import { confirmAction } from '@/Components/ConfirmationProvider';
import React from "react";
import { router, Link, Head } from "@inertiajs/react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Button, Text, Input, Label, Select, Icon } from "@/Components/Atoms";
import FormErrors from "@/Components/FormErrors";
import type { Availability } from "@/utils/availability";

interface Category {
    id_category: number;
    name_category: string;
    genero_category: string;
}

interface Team {
    id: number;
    name_team: string;
    id_category: number;
}

interface Tournament {
    id: number;
    name_tournament: string;
}

interface Fixture {
    id: number;
    name_fixture: string;
    start_date: string;
    end_date: string;
    tournament?: Tournament;
}

interface Props {
    fixture: Fixture;
    categories: Category[];
    teams: Team[];
    availabilities: Availability[];
}

const formatTime = (time: string) => (time ? time.slice(0, 5) : "-");

const formatDate = (iso: string) => {
    if (!iso) return "-";
    const normalized = iso.slice(0, 10);
    const [year, month, day] = normalized.split("-");
    if (!year || !month || !day) return "-";
    return `${day}/${month}/${year}`;
};

const dayLabel = (date: string, fixture: Fixture) => {
    if (date === fixture.start_date) return "Sábado";
    if (date === fixture.end_date) return "Domingo";
    return `Fuera del fixture (${formatDate(date)})`;
};

export default function Availabilities({
    fixture,
    categories,
    teams,
    availabilities,
}: Props) {
    const normalizedStart = fixture.start_date.slice(0, 10);
    const normalizedEnd = fixture.end_date.slice(0, 10);
    const dateOptions = React.useMemo(() => {
        const options = [
            { value: normalizedStart, label: "Sábado" },
        ];

        if (normalizedEnd !== normalizedStart) {
            options.push({ value: normalizedEnd, label: "Domingo" });
        }

        return options;
    }, [normalizedStart, normalizedEnd]);

    const [idCategory, setIdCategory] = React.useState<number | "">("");
    const [idTeam, setIdTeam] = React.useState<number | "">("");
    const [dates, setDates] = React.useState<string[]>([normalizedStart]);
    const [dateError, setDateError] = React.useState<string | null>(null);
    const [startTime, setStartTime] = React.useState("");
    const [endTime, setEndTime] = React.useState("");
    const [editingId, setEditingId] = React.useState<number | null>(null);

    const availableTeams = React.useMemo(
        () => teams.filter((team) => team.id_category === Number(idCategory)),
        [teams, idCategory]
    );

    const resetForm = () => {
        setIdCategory("");
        setIdTeam("");
        setDates([normalizedStart]);
        setDateError(null);
        setStartTime("");
        setEndTime("");
        setEditingId(null);
    };

    const handleDateChange = (value: string) => {
        setDateError(null);

        if (editingId) {
            setDates([value]);
            return;
        }

        setDates((current) =>
            current.includes(value)
                ? current.filter((item) => item !== value)
                : [...current, value]
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (dates.length === 0) {
            setDateError("Seleccioná al menos un día.");
            return;
        }

        const payload = {
            id_category: idCategory,
            id_team: idTeam,
            ...(editingId ? { date: dates[0] } : { dates }),
            start_time: startTime,
            end_time: endTime,
        };

        if (editingId) {
            router.put(`/availabilities/${editingId}`, payload);
        } else {
            router.post(`/fixtures/${fixture.id}/availabilities`, payload);
        }
    };

    const handleEdit = (availability: Availability) => {
        const team = teams.find((item) => item.id === availability.id_team);

        setEditingId(availability.id);
        setIdCategory(team?.id_category ?? "");
        setIdTeam(availability.id_team);
        setDates([availability.date.slice(0, 10)]);
        setDateError(null);
        setStartTime(availability.start_time.slice(0, 5));
        setEndTime(availability.end_time.slice(0, 5));
    };

    const handleDelete = async (id: number) => {
        if (await confirmAction("¿Eliminar esta franja horaria?")) {
            router.delete(`/availabilities/${id}`);
        }
    };

    return (
        <AuthenticatedLayout
            header={
                <Text variant="h2" color="primary">
                    Disponibilidad del fixture
                </Text>
            }
        >
            <Head title={`Disponibilidad - ${fixture.name_fixture}`} />

            <div className="py-12">
                <div className="mx-auto max-w-7xl sm:px-6 lg:px-8">
                    <div className="overflow-hidden bg-white shadow-md border-t-4 border-yellow-400 sm:rounded-lg">
                        <div className="p-8">
                            <div className="flex items-center justify-between mb-8">
                                <Link href={`/fixtures/${fixture.id}`}>
                                    <Button variant="secondary" size="sm">
                                        <Icon name="chevronLeft" size="sm" />{" "}
                                        Volver
                                    </Button>
                                </Link>
                                <Text variant="p" color="secondary">
                                    {fixture.name_fixture}
                                    {fixture.tournament
                                        ? ` — ${fixture.tournament.name_tournament}`
                                        : ""}
                                </Text>
                            </div>

                            <div className="mb-10 rounded-md border border-yellow-300 bg-yellow-50 px-4 py-3 text-sm text-gray-700">
                                Sábado {formatDate(fixture.start_date)} y domingo{" "}
                                {formatDate(fixture.end_date)}.
                                <p className="mt-2">
                                    Las franjas son restricciones: si un equipo
                                    no tiene ninguna franja en este fixture, se
                                    considera disponible todo el tiempo. Si
                                    tiene al menos una, solo podrá jugar dentro
                                    de ellas y en los días declarados.
                                </p>
                            </div>

                            <form
                                onSubmit={handleSubmit}
                                className="space-y-6 max-w-xl mb-12"
                            >
                                <FormErrors />
                                <Text variant="h3" color="primary">
                                    {editingId
                                        ? "Editar franja"
                                        : "Agregar franja"}
                                </Text>

                                <div>
                                    <Label
                                        text="Categoría"
                                        htmlFor="id_category"
                                    />
                                    <div className="mt-1">
                                        <Select
                                            id="id_category"
                                            value={idCategory}
                                            onChange={(e) => {
                                                setIdCategory(
                                                    e.target.value === ""
                                                        ? ""
                                                        : Number(e.target.value)
                                                );
                                                setIdTeam("");
                                            }}
                                            required
                                        >
                                            <option value="">
                                                Seleccione una categoría
                                            </option>
                                            {categories.map((category) => (
                                                <option
                                                    key={category.id_category}
                                                    value={category.id_category}
                                                >
                                                    {category.name_category} (
                                                    {category.genero_category})
                                                </option>
                                            ))}
                                        </Select>
                                    </div>
                                </div>

                                <div>
                                    <Label text="Equipo" htmlFor="id_team" />
                                    <div className="mt-1">
                                        <Select
                                            id="id_team"
                                            value={idTeam}
                                            onChange={(e) =>
                                                setIdTeam(Number(e.target.value))
                                            }
                                            required
                                            disabled={!idCategory}
                                        >
                                            <option value="">
                                                {idCategory
                                                    ? "Seleccione un equipo"
                                                    : "Seleccione una categoría primero"}
                                            </option>
                                            {availableTeams.map((team) => (
                                                <option
                                                    key={team.id}
                                                    value={team.id}
                                                >
                                                    {team.name_team}
                                                </option>
                                            ))}
                                        </Select>
                                    </div>
                                </div>

                                <div>
                                    <Label text="Día" />
                                    <div className="mt-2 flex flex-col gap-2 sm:flex-row sm:gap-6">
                                        {dateOptions.map((option) => (
                                            <label
                                                key={option.value}
                                                className="flex items-center gap-2 text-sm text-gray-700"
                                            >
                                                <input
                                                    type={
                                                        editingId
                                                            ? "radio"
                                                            : "checkbox"
                                                    }
                                                    name={
                                                        editingId
                                                            ? "date"
                                                            : "dates"
                                                    }
                                                    value={option.value}
                                                    checked={dates.includes(
                                                        option.value
                                                    )}
                                                    onChange={() =>
                                                        handleDateChange(
                                                            option.value
                                                        )
                                                    }
                                                    className="h-4 w-4 border-gray-300 text-yellow-500 focus:ring-yellow-400"
                                                />
                                                {option.label} (
                                                {formatDate(option.value)})
                                            </label>
                                        ))}
                                    </div>
                                    {dateError && (
                                        <p className="mt-1 text-sm text-red-600">
                                            {dateError}
                                        </p>
                                    )}
                                    {!editingId && dateOptions.length > 1 && (
                                        <p className="mt-2 text-xs text-gray-500">
                                            Podés seleccionar uno o ambos días.
                                            Se creará una franja independiente
                                            por día.
                                        </p>
                                    )}
                                    {editingId && (
                                        <p className="mt-2 text-xs text-gray-500">
                                            En edición se modifica únicamente
                                            esta franja.
                                        </p>
                                    )}
                                </div>

                                <div className="grid grid-cols-2 gap-4">
                                    <div>
                                        <Label
                                            text="Hora de inicio"
                                            htmlFor="start_time"
                                        />
                                        <div className="mt-1">
                                            <Input
                                                id="start_time"
                                                type="time"
                                                value={startTime}
                                                onChange={(e) =>
                                                    setStartTime(
                                                        e.target.value
                                                    )
                                                }
                                                required
                                            />
                                        </div>
                                    </div>
                                    <div>
                                        <Label
                                            text="Hora de fin"
                                            htmlFor="end_time"
                                        />
                                        <div className="mt-1">
                                            <Input
                                                id="end_time"
                                                type="time"
                                                value={endTime}
                                                onChange={(e) =>
                                                    setEndTime(e.target.value)
                                                }
                                                required
                                            />
                                        </div>
                                    </div>
                                </div>

                                <div className="flex items-center gap-4 pt-2">
                                    <Button variant="primary" type="submit">
                                        {editingId
                                            ? "Guardar cambios"
                                            : "Agregar franja"}
                                    </Button>
                                    {editingId && (
                                        <Button
                                            variant="secondary"
                                            size="sm"
                                            onClick={resetForm}
                                        >
                                            Cancelar
                                        </Button>
                                    )}
                                </div>
                            </form>

                            <Text variant="h3" color="primary">
                                Franjas registradas
                            </Text>

                            <div className="mt-4 overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                Equipo
                                            </th>
                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                Categoría
                                            </th>
                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                Día
                                            </th>
                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                Inicio
                                            </th>
                                            <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                Fin
                                            </th>
                                            <th className="px-6 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">
                                                Acciones
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="bg-white divide-y divide-gray-200">
                                        {availabilities.map((availability) => (
                                            <tr
                                                key={availability.id}
                                                className="hover:bg-gray-50 transition-colors"
                                            >
                                                <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700 font-medium">
                                                    {availability.team
                                                        ?.name_team || "-"}
                                                </td>
                                                <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                                    {availability.team?.category
                                                        ? `${availability.team.category.name_category} (${availability.team.category.genero_category})`
                                                        : "-"}
                                                </td>
                                                <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                                    {dayLabel(
                                                        availability.date,
                                                        fixture
                                                    )}{" "}
                                                    (
                                                    {formatDate(
                                                        availability.date
                                                    )}
                                                    )
                                                </td>
                                                <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                                    {formatTime(
                                                        availability.start_time
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                                    {formatTime(
                                                        availability.end_time
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 whitespace-nowrap text-right">
                                                    <div className="flex items-center justify-end gap-2">
                                                        <Button
                                                            variant="secondary"
                                                            size="sm"
                                                            onClick={() =>
                                                                handleEdit(
                                                                    availability
                                                                )
                                                            }
                                                        >
                                                            Editar
                                                        </Button>
                                                        <Button
                                                            variant="danger"
                                                            size="sm"
                                                            onClick={() =>
                                                                handleDelete(
                                                                    availability.id
                                                                )
                                                            }
                                                        >
                                                            Eliminar
                                                        </Button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {availabilities.length === 0 && (
                                <div className="text-center py-8">
                                    <Text variant="p" color="secondary">
                                        Todavía no hay franjas registradas.
                                    </Text>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
