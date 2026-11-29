<?php

namespace App\Support;

use App\Models\Restaurant;
use Carbon\CarbonImmutable;

/**
 * Estado de abertura calculado no fuso do restaurante.
 * Um período com fecho antes da abertura (ex.: 19:00–02:00) termina no dia seguinte.
 */
class OpeningStatus
{
    public function for(Restaurant $restaurant, ?CarbonImmutable $now = null): array
    {
        $tz = $restaurant->timezone ?: 'Europe/Lisbon';
        $now = ($now ?? CarbonImmutable::now())->setTimezone($tz);
        $periods = $restaurant->openingHours->sortBy(['weekday', 'opens'])->values();

        $closesAt = null;
        // Períodos de hoje e de ontem (para os que passam da meia-noite).
        foreach ([0, -1] as $offset) {
            $day = $now->addDays($offset);
            foreach ($periods->where('weekday', $day->dayOfWeek) as $p) {
                [$start, $end] = $this->bounds($day, $p->opens, $p->closes);
                if ($now->betweenIncluded($start, $end->subSecond())) {
                    $closesAt = $end->format('H:i');
                    break 2;
                }
            }
        }

        $next = null;
        if ($closesAt === null) {
            for ($i = 0; $i < 8 && $next === null; $i++) {
                $day = $now->startOfDay()->addDays($i);
                foreach ($periods->where('weekday', $day->dayOfWeek) as $p) {
                    [$start] = $this->bounds($day, $p->opens, $p->closes);
                    if ($start->greaterThan($now)) {
                        $next = ['weekday' => $start->dayOfWeek, 'time' => $start->format('H:i'), 'is_today' => $start->isSameDay($now)];
                        break;
                    }
                }
            }
        }

        return [
            'is_open' => $closesAt !== null,
            'closes_at' => $closesAt,
            'next_opening' => $next,
            'weekly' => $periods->map(fn ($p) => [
                'weekday' => (int) $p->weekday,
                'opens' => substr($p->opens, 0, 5),
                'closes' => substr($p->closes, 0, 5),
            ])->all(),
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function bounds(CarbonImmutable $day, string $opens, string $closes): array
    {
        $start = $day->setTimeFromTimeString($opens);
        $end = $day->setTimeFromTimeString($closes);

        return [$start, $end->lessThanOrEqualTo($start) ? $end->addDay() : $end];
    }
}
