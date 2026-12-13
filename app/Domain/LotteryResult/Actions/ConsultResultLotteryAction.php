<?php

namespace App\Domain\LotteryResult\Actions;

use App\Contracts\Action;
use App\Domain\LotteryResult\Models\LotteryResults;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Mlopez\Supergiros\Supergiros;

class ConsultResultLotteryAction implements Action
{
    public static function execute(?array $data = null): array|Collection
    {
        if (is_null($data)) {
            $data = [
                'date' => Carbon::now()->format('Y-m-d'),
            ];
        }

        if (!Carbon::create($data['date'])->isToday() && Carbon::create($data['date'])->isPast()) {
            return ConsultResultLotteryLocalAction::execute($data);
        }

        $results = (new Supergiros())->call(Carbon::create($data['date'])->format('Y-m-d'));

        Log::info('[LOTTERY] Consulta de resultados de lotería', [
            'date' => $data['date'],
            'ip' => request()->ip(),
        ]);

        return self::saveRecord($results);
    }

    private static function saveRecord(array $results): array|Collection
    {
        if ($results === []) {
            return collect();
        }

        $records = collect($results)->map(function (array $result): array {
            $data = [
                'lottery' => $result['loteria'],
                'date' => $result['fecha'],
                'result' => $result['resultados'],
                'series' => $result['serie'],
            ];

            $data['finger_print'] = LotteryResults::generateFingerPrint(implode(', ', $data));
            $data['slug'] = Str::slug($result['loteria']);

            return $data;
        });

        $fingerPrints = $records->pluck('finger_print')->unique()->values()->all();

        $existing = LotteryResults::query()
            ->whereIn('finger_print', $fingerPrints)
            ->pluck('finger_print')
            ->all();

        $newRecords = $records
            ->reject(fn (array $record): bool => in_array($record['finger_print'], $existing, true))
            ->unique('finger_print')
            ->values();

        if ($newRecords->isNotEmpty()) {
            $timestamp = now();

            LotteryResults::query()->insert(
                $newRecords->map(fn (array $record): array => $record + [
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ])->all()
            );
        }

        $saved = LotteryResults::query()
            ->whereIn('finger_print', $fingerPrints)
            ->get()
            ->keyBy(fn (LotteryResults $result): string => $result->fingerPrint());

        return $records
            ->map(fn (array $record) => $saved->get($record['finger_print']))
            ->filter()
            ->values();
    }
}
