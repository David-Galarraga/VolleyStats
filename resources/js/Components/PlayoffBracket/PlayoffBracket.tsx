import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import Icon from '@/Components/Atoms/Icon/Icon';
import React from "react";

export interface BracketMatch {
    team_a_id: number | null; team_b_id: number | null;
    id: number; code: string; stage: string; cup: "gold" | "silver";
    team_a: string | null; team_b: string | null; result: string | null;
    score_a: number | null; score_b: number | null; winner_side: "a" | "b" | null;
    source_a_type: "winner" | "loser" | null; source_a_match_id: number | null; source_a_code: string | null;
    source_b_type: "winner" | "loser" | null; source_b_match_id: number | null; source_b_code: string | null;
}

type BracketSide = "left" | "center" | "right";

const STAGE_ORDER = ["32avos", "16avos", "Octavos", "Cuartos de final", "Semifinal", "Final"];
const STAGE_LABEL: Record<string, string> = { "Cuartos de final": "Cuartos" };
interface LayoutMetrics {
    cardHeight: number;
    rowStep: number;
    cardGap: number;
    columnWidth: number;
    columnGap: number;
    panelHeaderHeight: number;
    stageHeaderHeight: number;
    podiumHeight: number;
}

const DESKTOP_LAYOUT: LayoutMetrics = {
    cardHeight: 112,
    rowStep: 156,
    cardGap: 44,
    columnWidth: 168,
    columnGap: 16,
    panelHeaderHeight: 38,
    stageHeaderHeight: 30,
    podiumHeight: 180,
};
const COMPACT_LAYOUT: LayoutMetrics = {
    cardHeight: 176,
    rowStep: 208,
    cardGap: 32,
    columnWidth: 66,
    columnGap: 3,
    panelHeaderHeight: 38,
    stageHeaderHeight: 30,
    podiumHeight: 160,
};

interface MatchPlacement {
    match: BracketMatch;
    side: BracketSide;
    column: number;
    y: number;
}

interface CupLayout {
    cup: "gold" | "silver";
    matches: BracketMatch[];
    columns: { stage: string; side: BracketSide }[];
    placements: MatchPlacement[];
    width: number;
    height: number;
    finalPlacements: MatchPlacement[];
    podiumTop?: number;
    columnOffset: number;
}

function nextStage(stage: string): string | null {
    const index = STAGE_ORDER.indexOf(stage);
    return index >= 0 && index < STAGE_ORDER.length - 1 ? STAGE_ORDER[index + 1] : null;
}

function validWinnerSource(target: BracketMatch, source: BracketMatch | undefined, sourceType: string | null): source is BracketMatch {
    return !!source && target.cup === source.cup && sourceType === "winner" && nextStage(source.stage) === target.stage;
}

function buildCupLayout(cup: "gold" | "silver", allMatches: BracketMatch[], metrics: LayoutMetrics, cardHeights: Record<number, number>, podiumHeights: Record<string, number>): CupLayout {
    const thirdPlace = allMatches.filter((match) => match.cup === cup && match.stage === "3er puesto");
    const matches = allMatches.filter((match) => match.cup === cup && match.stage !== "3er puesto");
    if (!matches.length && !thirdPlace.length) {
        return { cup, matches, columns: [], placements: [], width: metrics.columnWidth, height: 72, finalPlacements: [], columnOffset: 0 };
    }
    const presentStages = new Set(matches.map((match) => match.stage));
    const presentIndexes = [...presentStages].map((stage) => STAGE_ORDER.indexOf(stage)).filter((index) => index >= 0);
    const firstStageIndex = (presentIndexes.length ? Math.min(...presentIndexes) : 0);
    const lastStageIndex = (presentIndexes.length ? Math.max(...presentIndexes) : -1);
    const stageValues = STAGE_ORDER.slice(firstStageIndex, lastStageIndex + 1);
    const centerStage = stageValues.includes("Final") ? "Final" : stageValues[stageValues.length - 1];
    const byId = new Map(matches.map((match) => [match.id, match]));
    const heightFor = (match: BracketMatch) => Math.max(metrics.cardHeight, cardHeights[match.id] ?? metrics.cardHeight);
    const sides = new Map<number, BracketSide>();
    const visited = new Set<string>();

    const validSourceFor = (target: BracketMatch, slot: "a" | "b"): BracketMatch | undefined => {
        const sourceId = slot === "a" ? target.source_a_match_id : target.source_b_match_id;
        const sourceType = slot === "a" ? target.source_a_type : target.source_b_type;
        const source = sourceId ? byId.get(sourceId) : undefined;
        return validWinnerSource(target, source, sourceType) ? source : undefined;
    };

    const assignBranch = (match: BracketMatch | undefined, side: "left" | "right") => {
        if (!match || match.stage === centerStage || visited.has(`${match.id}:${side}`)) return;
        visited.add(`${match.id}:${side}`);
        if (!sides.has(match.id)) sides.set(match.id, side);
        assignBranch(validSourceFor(match, "a"), side);
        assignBranch(validSourceFor(match, "b"), side);
    };

    const roots = matches.filter((match) => match.stage === centerStage).sort((a, b) => a.id - b.id);
    roots.forEach((match) => {
        sides.set(match.id, "center");
        assignBranch(validSourceFor(match, "a"), "left");
        assignBranch(validSourceFor(match, "b"), "right");
    });

    for (const stage of stageValues) {
        const unassigned = matches.filter((match) => match.stage === stage && !sides.has(match.id)).sort((a, b) => a.id - b.id);
        unassigned.forEach((match, index) => sides.set(match.id, index % 2 === 0 ? "left" : "right"));
    }

    const yPositions = new Map<number, number>();
    for (const stage of stageValues) {
        for (const side of ["left", "center", "right"] as const) {
            const group = matches.filter((match) => match.stage === stage && sides.get(match.id) === side).sort((a, b) => a.id - b.id);
            const candidates = group.map((match, index) => {
                const feederCenters = [validSourceFor(match, "a"), validSourceFor(match, "b")]
                    .filter((source): source is BracketMatch => !!source)
                    .map((source) => {
                        const sourceTop = yPositions.get(source.id);
                        return sourceTop === undefined ? undefined : sourceTop + heightFor(source) / 2;
                    })
                    .filter((position): position is number => position !== undefined);
                const center = feederCenters.length
                    ? feederCenters.reduce((sum, value) => sum + value, 0) / feederCenters.length
                    : index * metrics.rowStep + heightFor(match) / 2;
                return { match, center };
            }).sort((a, b) => a.center - b.center || a.match.id - b.match.id);

            let previousBottom = Number.NEGATIVE_INFINITY;
            candidates.forEach(({ match, center }) => {
                const top = Math.max(center - heightFor(match) / 2, previousBottom + metrics.cardGap, 0);
                yPositions.set(match.id, top);
                previousBottom = top + heightFor(match);
            });
        }
    }

    const centerIndex = Math.max(0, stageValues.indexOf(centerStage));
    const outerStages = stageValues.slice(0, centerIndex);
    const columns = [
        ...outerStages.map((stage) => ({ stage, side: "left" as const })),
        ...(centerStage ? [{ stage: centerStage, side: "center" as const }] : []),
        ...outerStages.slice().reverse().map((stage) => ({ stage, side: "right" as const })),
    ];
    const placements = matches.map((match) => {
        const side = sides.get(match.id) ?? "left";
        const stageIndex = stageValues.indexOf(match.stage);
        const column = side === "center" ? centerIndex : side === "left" ? stageIndex : columns.length - 1 - stageIndex;
        return { match, side, column, y: metrics.panelHeaderHeight + metrics.stageHeaderHeight + (yPositions.get(match.id) ?? 0) };
    });
    const finalPlacements = placements.filter(({ match }) => match.stage === "Final");
    const bracketWidth = Math.max(metrics.columnWidth, columns.length * metrics.columnWidth + Math.max(0, columns.length - 1) * metrics.columnGap);
    const minimumPodiumWidth = metrics.columnWidth * 3 + metrics.columnGap * 2;
    const width = Math.max(bracketWidth, minimumPodiumWidth);
    const columnOffset = (width - bracketWidth) / 2;

    const currentBottom = Math.max(0, ...placements.map(({ match, y }) => y + heightFor(match)));
    const finalBottom = finalPlacements.length
        ? Math.max(...finalPlacements.map(({ match, y }) => y + heightFor(match)))
        : currentBottom;
    const thirdTop = finalBottom + metrics.cardGap;
    let nextThirdTop = thirdTop;
    thirdPlace.forEach((match) => {
        placements.push({ match, side: "center", column: centerIndex, y: nextThirdTop });
        nextThirdTop += heightFor(match) + metrics.cardGap;
    });
    const placementsBottom = Math.max(0, ...placements.map(({ match, y }) => y + heightFor(match)));
    const podiumTop = placementsBottom + 32;
    return {
        podiumTop,
        cup,
        matches: [...matches, ...thirdPlace],
        columns,
        placements,
        width,
        height: Math.max(podiumTop + Math.max(metrics.podiumHeight, podiumHeights[cup] ?? metrics.podiumHeight), placementsBottom + 18),
        finalPlacements,
        columnOffset,
    };
}

export interface PlayoffBracketProps {
    matches: BracketMatch[];
    canManage?: boolean;
    busy?: boolean;
    onEdit?: (match: BracketMatch) => void;
    onDelete?: (match: BracketMatch) => void;
}

export default function PlayoffBracket({ matches, canManage = false, busy = false, onEdit, onDelete }: PlayoffBracketProps) {
    const hostRef = React.useRef<HTMLDivElement>(null);
    const [paths, setPaths] = React.useState<{ key: string; d: string }[]>([]);
    const [cardHeights, setCardHeights] = React.useState<Record<number, number>>({});
    const [podiumHeights, setPodiumHeights] = React.useState<Record<string, number>>({});
    const [compact, setCompact] = React.useState(false);
    React.useEffect(() => {
        const updateLayout = () => setCompact(window.matchMedia("(max-width: 640px)").matches);
        updateLayout();
        window.addEventListener("resize", updateLayout);
        return () => window.removeEventListener("resize", updateLayout);
    }, []);
    const metrics = React.useMemo(() => {
        const base = compact ? COMPACT_LAYOUT : DESKTOP_LAYOUT;
        const cardHeight = compact ? (canManage ? 176 : 104) : (canManage ? 112 : 78);
        return { ...base, cardHeight, rowStep: cardHeight + base.cardGap };
    }, [compact, canManage]);
    const gold = React.useMemo(() => buildCupLayout("gold", matches, metrics, cardHeights, podiumHeights), [matches, metrics, cardHeights, podiumHeights]);
    const silver = React.useMemo(() => buildCupLayout("silver", matches, metrics, cardHeights, podiumHeights), [matches, metrics, cardHeights, podiumHeights]);
    const showGold = gold.matches.length > 0;
    const showSilver = silver.matches.length > 0;
    const silverTop = showGold ? gold.height + 32 : 0;
    const contentWidth = Math.max(showGold ? gold.width : 0, showSilver ? silver.width : 0, metrics.columnWidth);
    const contentHeight = (showGold ? gold.height : 0) + (showGold && showSilver ? 32 : 0) + (showSilver ? silver.height : 0);
    const matchesById = React.useMemo(() => new Map(matches.map((match) => [match.id, match])), [matches]);

    React.useLayoutEffect(() => {
        const host = hostRef.current;
        if (!host) return;

        const measureCards = () => {
            const measured: Record<number, number> = {};
            host.querySelectorAll<HTMLElement>("[data-bracket-id]").forEach((card) => {
                const id = Number(card.dataset.bracketId);
                if (Number.isFinite(id)) measured[id] = Math.ceil(card.getBoundingClientRect().height);
            });
            setCardHeights((current) => {
                const currentIds = Object.keys(current);
                const measuredIds = Object.keys(measured);
                const unchanged = currentIds.length === measuredIds.length
                    && measuredIds.every((id) => Math.abs((current[Number(id)] ?? 0) - measured[Number(id)]) < 1);
                return unchanged ? current : measured;
            });
        };

        const measurePodiums = () => {
            const measured: Record<string, number> = {};
            host.querySelectorAll<HTMLElement>("[data-podium-cup]").forEach((podium) => {
                const cup = podium.dataset.podiumCup;
                if (cup) measured[cup] = Math.ceil(podium.getBoundingClientRect().height);
            });
            setPodiumHeights((current) => {
                const currentCups = Object.keys(current);
                const measuredCups = Object.keys(measured);
                const unchanged = currentCups.length === measuredCups.length
                    && measuredCups.every((cup) => Math.abs((current[cup] ?? 0) - measured[cup]) < 1);
                return unchanged ? current : measured;
            });
        };

        const draw = () => {
            const hostRect = host.getBoundingClientRect();
            const nextPaths: { key: string; d: string }[] = [];

            (["gold", "silver"] as const).forEach((cup) => {
                matches.filter((target) => target.cup === cup).forEach((target) => {
                    ([ ["a", target.source_a_match_id, target.source_a_type], ["b", target.source_b_match_id, target.source_b_type] ] as const).forEach(([slot, sourceId, sourceType]) => {
                        if (!sourceId) return;
                        const source = matchesById.get(sourceId);
                        const loser = sourceType === "loser" && target.stage === "3er puesto" && source?.stage === "Semifinal" && target.cup === source.cup;
                        if (target.stage === "3er puesto" ? !loser : !validWinnerSource(target, source, sourceType)) return;
                        if (!source) return;

                        const sourceCard = host.querySelector<HTMLElement>(`[data-bracket-id="${sourceId}"]`);
                        const targetSlot = host.querySelector<HTMLElement>(`[data-bracket-slot="${target.id}:${slot}"]`);
                        if (!sourceCard || !targetSlot) return;
                        const outputSide = loser && source.winner_side ? (source.winner_side === "a" ? "b" : "a") : source.winner_side;
                        const outputSlot = outputSide ? host.querySelector<HTMLElement>(`[data-bracket-slot="${sourceId}:${outputSide}"]`) : null;
                        const sourceRect = (loser ? sourceCard : outputSlot ?? sourceCard).getBoundingClientRect();
                        const targetRect = targetSlot.getBoundingClientRect();
                        const sourceCenterX = sourceRect.left + sourceRect.width / 2;
                        const sourceIsLeft = sourceCenterX <= targetRect.left + targetRect.width / 2;
                        const x1 = loser ? sourceCenterX - hostRect.left : (sourceIsLeft ? sourceRect.right : sourceRect.left) - hostRect.left;
                        const x2 = (sourceIsLeft ? targetRect.left : targetRect.right) - hostRect.left;
                        const y1 = (loser ? sourceRect.bottom : sourceRect.top + sourceRect.height / 2) - hostRect.top;
                        const y2 = targetRect.top + targetRect.height / 2 - hostRect.top;
                        const mid = x1 + (x2 - x1) / 2;
                        nextPaths.push({
                            key: `${cup}-${sourceId}-${target.id}-${slot}`,
                            d: loser ? `M ${x1} ${y1} V ${y2} H ${x2}` : `M ${x1} ${y1} H ${mid} V ${y2} H ${x2}`,
                        });
                    });
                });
            });

            setPaths(nextPaths);
        };

        const redrawAndMeasure = () => {
            measureCards();
            measurePodiums();
            draw();
        };
        const observer = new ResizeObserver(redrawAndMeasure);
        observer.observe(host);
        host.querySelectorAll<HTMLElement>("[data-bracket-id]").forEach((card) => observer.observe(card));
        host.querySelectorAll<HTMLElement>("[data-podium-cup]").forEach((podium) => observer.observe(podium));
        measureCards();
        measurePodiums();
        draw();
        window.addEventListener("resize", redrawAndMeasure);
        return () => { observer.disconnect(); window.removeEventListener("resize", redrawAndMeasure); };
    }, [matches, matchesById, contentWidth, contentHeight, silverTop, cardHeights, podiumHeights]);

    if (!matches.length) return <p className="mt-4 text-sm text-slate-500">Todavía no hay cruces configurados para esta categoría.</p>;

    const renderCup = (layout: CupLayout, top: number) => (
        <React.Fragment key={layout.cup}>
            <div className={`absolute z-10 flex h-8 items-center px-3 text-sm font-bold ${layout.cup === "gold" ? "text-primary" : "text-slate-700"}`} style={{ left: 0, top, width: layout.width }}>
                {layout.cup === "gold" ? "Copa de Oro" : "Copa de Plata"}
            </div>
            {layout.columns.map((column, index) => (
                <div key={`${layout.cup}-${column.stage}-${column.side}`} className="absolute z-10 text-center" style={{ left: layout.columnOffset + index * (metrics.columnWidth + metrics.columnGap), top: top + metrics.panelHeaderHeight, width: metrics.columnWidth }}>
                    <h4 className={`truncate font-bold uppercase tracking-wide ${compact ? "px-0 text-[10px]" : "px-2 text-xs"} ${column.side === "center" ? "text-primary" : "text-slate-600"}`}>
                        {column.stage === "Final" ? "Final" : STAGE_LABEL[column.stage] ?? column.stage}
                    </h4>
                </div>
            ))}
            {(() => {
                const final = layout.matches.find(match => match.stage === "Final");
                const third = layout.matches.find(match => match.stage === "3er puesto");
                const team = (match: BracketMatch | undefined, loser = false) => {
                    if (!match?.winner_side) return "Por definir";
                    const side = loser ? (match.winner_side === "a" ? "b" : "a") : match.winner_side;
                    return (side === "a" ? match.team_a : match.team_b) ?? "Por definir";
                };
                const podiumPlaces = [
                    { key: "second", rank: "2", label: "Segundo puesto", team: team(final, true), award: "text-slate-300", height: compact ? 88 : 100 },
                    { key: "first", rank: "1", label: "Primer puesto", team: team(final), award: "text-amber-300", height: compact ? 112 : 132 },
                    { key: "third", rank: "3", label: "Tercer puesto", team: team(third), award: "text-amber-700", height: compact ? 78 : 88 },
                ];
                return <div data-podium-cup={layout.cup} aria-label={`Podio de ${layout.cup === "gold" ? "Oro" : "Plata"}`} className="absolute z-10 grid grid-cols-3 items-end text-center" style={{ left: 0, top: top + (layout.podiumTop ?? 0), width: layout.width }}>
                    {podiumPlaces.map(({ key, rank, label, team: teamName, award, height }) => <div key={key} role="group" aria-label={`${label}: ${teamName}`} className="flex min-w-0 flex-col items-center justify-end">
                        <Icon name="award" size={compact ? "md" : "lg"} className={`mb-1 shrink-0 ${award}`} />
                        <div className={`flex w-full min-w-0 flex-col items-center justify-center border-x border-t border-white/30 bg-primary px-1 py-1 text-white ${compact ? "rounded-t-sm" : "rounded-t-md"}`} style={{ minHeight: height }}>
                            <span className={`font-extrabold ${compact ? "text-lg leading-5" : "text-2xl"}`}>{rank}</span>
                            <span title={teamName} className={`block w-full break-words font-semibold ${compact ? "text-[9px] leading-3" : "text-xs leading-4"}`}>{teamName}</span>
                        </div>
                    </div>)}
                </div>;
            })()}
            {layout.placements.map(({ match, column, y }) => {
                return (
                    <React.Fragment key={`${layout.cup}-match-${match.id}`}>
                        {match.stage === "3er puesto" && <div className={`absolute z-10 -translate-x-1/2 whitespace-nowrap text-center font-bold uppercase tracking-wide text-slate-600 ${compact ? "text-[10px]" : "text-xs"}`} style={{ left: layout.columnOffset + column * (metrics.columnWidth + metrics.columnGap) + metrics.columnWidth / 2, top: top + y - (compact ? 24 : 22), width: compact ? 136 : 200 }}>3er puesto</div>}
                        <div
                            data-bracket-id={match.id}
                            aria-label={`Cruce ${match.code}`}
                            className="absolute z-10 flex flex-col overflow-hidden rounded-md border border-primary bg-primary shadow-sm"
                            style={{ left: layout.columnOffset + column * (metrics.columnWidth + metrics.columnGap), top: top + y, width: metrics.columnWidth, minHeight: metrics.cardHeight }}
                        >
                            {([ ["a", match.team_a, match.score_a], ["b", match.team_b, match.score_b] ] as const).map(([slot, team, score]) => {
                                const isWinner = match.winner_side === slot;
                                return <div key={slot} data-bracket-slot={`${match.id}:${slot}`} className="flex min-h-9 items-stretch border-b border-white/40 bg-primary last:border-b-0">
                                    <span title={team ?? "-"} className={`flex min-w-0 flex-1 items-center break-words px-2 py-1 text-white ${compact ? "text-[11px] leading-[13px]" : "text-xs leading-4"} ${isWinner ? "font-semibold" : ""}`}>{team ?? "-"}</span>
                                    {score !== null && <span aria-label={`Resultado ${score}`} className={`flex shrink-0 items-center justify-center border-l border-amber-600 bg-amber-500 font-bold text-white ${compact ? "min-w-5 px-1 text-[10px]" : "min-w-7 px-1.5 text-sm"}`}>{score}</span>}
                                </div>;
                            })}
                            {match.result === "WO" && <div className={`border-t border-white/40 bg-primary text-right font-bold uppercase tracking-wide text-white ${compact ? "px-1 py-0.5 text-[9px]" : "px-2 py-1 text-[12px]"}`}>WO</div>}
                            {canManage && <div className="mt-auto flex justify-center border-t border-white/40 bg-primary py-1">
                                <Menu>
                                    <MenuButton type="button" disabled={busy} aria-label={`Acciones del cruce ${match.code}`} className="inline-flex h-7 w-8 items-center justify-center rounded-md text-white transition hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:opacity-50">
                                        <Icon name="chevronDown" size="sm" />
                                    </MenuButton>
                                    <MenuItems anchor="bottom end" portal className="z-[100] min-w-32 rounded-md border border-slate-200 bg-white p-1 shadow-lg outline-none">
                                        <MenuItem disabled={busy}>
                                            {({ focus }) => <button type="button" disabled={busy} onClick={() => onEdit?.(match)} className={`block w-full rounded px-3 py-2 text-left text-sm font-semibold text-slate-700 ${focus ? "bg-gray-100" : ""} disabled:cursor-not-allowed disabled:opacity-50`}>Editar</button>}
                                        </MenuItem>
                                        <MenuItem disabled={busy}>
                                            {({ focus }) => <button type="button" disabled={busy} onClick={() => onDelete?.(match)} className={`block w-full rounded px-3 py-2 text-left text-sm font-semibold text-red-600 ${focus ? "bg-red-50" : ""} disabled:cursor-not-allowed disabled:opacity-50`}>Eliminar</button>}
                                        </MenuItem>
                                    </MenuItems>
                                </Menu>
                            </div>}
                        </div>
                    </React.Fragment>
                );
            })}
        </React.Fragment>
    );

    return (
        <div className="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
            <div ref={hostRef} className="relative mx-auto" style={{ width: contentWidth, height: contentHeight }}>
                <svg aria-hidden="true" className="pointer-events-none absolute inset-0 z-0" width={contentWidth} height={contentHeight}>
                    <defs>
                        <marker id="playoff-arrow" viewBox="0 0 8 8" refX="7" refY="4" markerWidth="7" markerHeight="7" orient="auto">
                            <path d="M 0 0 L 8 4 L 0 8 z" fill="#0b178a" fillOpacity="0.65" />
                        </marker>
                    </defs>
                    {paths.map((path) => <path key={path.key} d={path.d} fill="none" stroke="#0b178a" strokeOpacity="0.65" strokeWidth="2" markerEnd="url(#playoff-arrow)" />)}
                </svg>
                {showGold && renderCup(gold, 0)}
                {showSilver && renderCup(silver, silverTop)}
            </div>
        </div>
    );
}
