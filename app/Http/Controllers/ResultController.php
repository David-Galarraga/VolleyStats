<?php

namespace App\Http\Controllers;

use App\Models\Game;
use App\Models\Result;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class ResultController extends Controller
{
    public function update(Request $request, Game $game): RedirectResponse
    {
        Gate::authorize('update', $game);
        $game->ensureRegisteredParticipants();

        $format = $game->set_format ?? 'best_of_3';
        $target = $format === 'best_of_5' ? 3 : 2;
        $rules = [
            'sets_local' => ['required', 'integer', "between:0,$target"],
            'sets_visitor' => ['required', 'integer', "between:0,$target"],
        ];
        $scoreFields = [];
        for ($set = 1; $set <= 5; $set++) {
            $scoreFields[$set] = ["set_{$set}_points_local", "set_{$set}_points_visitor"];
            foreach ($scoreFields[$set] as $field) {
                $rules[$field] = [$set <= $target ? 'required' : 'nullable', 'integer', 'min:0'];
            }
        }

        $validator = Validator::make($request->all(), $rules);
        $validator->after(function ($validator) use ($format, $target, $scoreFields) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->getData();
            $localWins = (int) $data['sets_local'];
            $visitorWins = (int) $data['sets_visitor'];
            if (max($localWins, $visitorWins) !== $target || $localWins === $visitorWins) {
                $validator->errors()->add('sets_local', 'El resultado general no corresponde al formato del partido.');

                return;
            }

            foreach ($scoreFields as $set => [$localField, $visitorField]) {
                $local = $data[$localField] ?? null;
                $visitor = $data[$visitorField] ?? null;
                if ($set > $localWins + $visitorWins) {
                    if ($local !== null || $visitor !== null) {
                        $validator->errors()->add($localField, 'Solo se cargan tanteadores de sets disputados.');
                    }
                } elseif ($local === null || $visitor === null || abs((int) $local - (int) $visitor) < 2) {
                    $message = 'Los dos tanteadores son obligatorios y deben diferir por al menos 2 puntos.';
                    $validator->errors()->add($localField, $message);
                    $validator->errors()->add($visitorField, $message);
                }
            }

            if ($validator->errors()->isEmpty() && ! (new Result($data))->isValidForFormat($format)) {
                $validator->errors()->add('sets_local', 'El resultado general no coincide con los tanteadores de los sets.');
            }
        });

        if ($validator->fails()) {
            return redirect()
                ->route('games.sheet.show', $game)
                ->withErrors($validator)
                ->withInput();
        }

        $data = $validator->validated();
        foreach ($scoreFields as $fields) {
            foreach ($fields as $field) {
                $data[$field] ??= null;
            }
        }

        DB::transaction(function () use ($game, $data) {
            $game->matchResult()->updateOrCreate([], $data);
        });

        return redirect()->route('games.sheet.show', $game);
    }
}
