<?php

namespace App\Support;

use App\Models\Restaurant;
use Carbon\CarbonImmutable;

/**
 * Horas que o cliente pode escolher, no fuso do restaurante e dentro do horário:
 * levantar uma encomenda hoje (de 15 em 15 minutos) e reservar mesa (de 30 em 30).
 */
class Slots
{
    public const RESERVATION_DAYS_AHEAD = 60;

    /** Horas para levantar hoje: a partir de agora + tempo de preparação, até 15 minutos antes de fechar. */
    public function pickup(Restaurant $restaurant, ?CarbonImmutable $now = null): array
    {
        $now = $this->now($restaurant, $now);
        $earliest = $this->ceil($now->addMinutes(max(0, (int) $restaurant->takeaway_lead_minutes)), 15);
        $limit = $now->addHours(18);

        $slots = [];
        foreach ([-1, 0] as $offset) {
            $day = $now->startOfDay()->addDays($offset);
            foreach ($this->periods($restaurant, $day) as [$start, $end]) {
                for ($t = $this->ceil($start, 15); $t->lessThanOrEqualTo($end->subMinutes(15)); $t = $t->addMinutes(15)) {
                    if ($t->greaterThanOrEqualTo($earliest) && $t->lessThan($limit)) {
                        $slots[$t->getTimestamp()] = $t;
                    }
                }
            }
        }
        ksort($slots);

        return array_values(array_map(fn (CarbonImmutable $t) => $t->toIso8601String(), $slots));
    }

    /** Horas para reservar num dia: de 30 em 30 minutos, até 1 hora antes de fechar e pelo menos 1 hora a partir de agora. */
    public function reservation(Restaurant $restaurant, string $date, ?CarbonImmutable $now = null): array
    {
        $now = $this->now($restaurant, $now);
        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $restaurant->timezone ?: 'Europe/Lisbon');
        } catch (\Throwable) {
            return [];
        }
        if (! $day || $day->lessThan($now->startOfDay()) || $day->greaterThan($now->startOfDay()->addDays(self::RESERVATION_DAYS_AHEAD))) {
            return [];
        }

        $slots = [];
        foreach ($this->periods($restaurant, $day) as [$start, $end]) {
            for ($t = $this->ceil($start, 30); $t->lessThanOrEqualTo($end->subHour()); $t = $t->addMinutes(30)) {
                if ($t->greaterThanOrEqualTo($now->addHour())) {
                    $slots[$t->getTimestamp()] = $t;
                }
            }
        }
        ksort($slots);

        return array_values(array_map(fn (CarbonImmutable $t) => $t->toIso8601String(), $slots));
    }

    /** A hora escolhida é uma das horas permitidas? (compara ao minuto) */
    public function contains(array $slots, CarbonImmutable $at): bool
    {
        return in_array($at->getTimestamp(), array_map(fn ($s) => CarbonImmutable::parse($s)->getTimestamp(), $slots), true);
    }

    /** @return array<int, array{0: CarbonImmutable, 1: CarbonImmutable}> */
    private function periods(Restaurant $restaurant, CarbonImmutable $day): array
    {
        return $restaurant->loadMissing('openingHours')->openingHours
            ->where('weekday', $day->dayOfWeek)
            ->map(function ($p) use ($day) {
                $start = $day->setTimeFromTimeString($p->opens);
                $end = $day->setTimeFromTimeString($p->closes);

                return [$start, $end->lessThanOrEqualTo($start) ? $end->addDay() : $end];
            })->values()->all();
    }

    private function now(Restaurant $restaurant, ?CarbonImmutable $now): CarbonImmutable
    {
        return ($now ?? CarbonImmutable::now())->setTimezone($restaurant->timezone ?: 'Europe/Lisbon')->startOfMinute();
    }

    private function ceil(CarbonImmutable $t, int $step): CarbonImmutable
    {
        $t = $t->startOfMinute();
        $rest = $t->minute % $step;

        return $rest === 0 ? $t : $t->addMinutes($step - $rest);
    }
}
