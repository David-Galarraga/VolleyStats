import type { ReactNode } from "react";

interface MatchupCardProps {
    localTeam: string;
    visitorTeam: string;
    time: string;
    result: string;
    action?: ReactNode;
}

export default function MatchupCard({ localTeam, visitorTeam, time, result, action }: MatchupCardProps) {
    return (
        <article className="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
            <div className="flex flex-wrap items-center justify-center gap-x-5 gap-y-1 bg-primary px-3 py-2 text-xs text-white sm:text-sm">
                <span><span className="font-semibold">Hora:</span> {time || "-"}</span>
                <span><span className="font-semibold">Resultado:</span> {result || "-"}</span>
            </div>
            <div className="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-stretch gap-2 p-3 sm:gap-4 sm:p-4">
                <div className="flex min-w-0 items-center justify-center rounded-md border border-slate-200 bg-gray-50 px-2 py-3 text-center sm:px-4">
                    <span className="break-words text-sm font-semibold text-gray-700 sm:text-base">{localTeam || "-"}</span>
                </div>
                <span className="flex items-center text-xs font-bold uppercase tracking-wide text-primary sm:text-sm">VS</span>
                <div className="flex min-w-0 items-center justify-center rounded-md border border-slate-200 bg-gray-50 px-2 py-3 text-center sm:px-4">
                    <span className="break-words text-sm font-semibold text-gray-700 sm:text-base">{visitorTeam || "-"}</span>
                </div>
            </div>
            {action && <div className="flex justify-end border-t border-slate-200 bg-gray-50 px-3 py-2 sm:px-4">
                {action}
            </div>}
        </article>
    );
}
