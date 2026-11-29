<?php

namespace Tests\Unit;

use App\Models\OpeningHour;
use App\Models\Restaurant;
use App\Support\OpeningStatus;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OpeningStatusTest extends TestCase
{
    private function restaurant(array $periods): Restaurant
    {
        $r = new Restaurant(['timezone' => 'Europe/Lisbon']);
        $r->setRelation('openingHours', collect($periods)->map(fn ($p) => new OpeningHour([
            'weekday' => $p[0], 'opens' => $p[1], 'closes' => $p[2],
        ])));

        return $r;
    }

    public static function cases(): array
    {
        // [agora (Lisboa), aberto?, fecha às, próxima abertura]
        return [
            'sexta à noite, aberto' => ['2026-11-27 22:00', true, '02:00', null],
            'sábado 01:30, ainda do período de sexta' => ['2026-11-28 01:30', true, '02:00', null],
            'sábado 02:00, acabou de fechar' => ['2026-11-28 02:00', false, null, ['weekday' => 6, 'time' => '19:00', 'is_today' => true]],
            'domingo, fechado até sexta' => ['2026-11-29 12:00', false, null, ['weekday' => 5, 'time' => '19:00', 'is_today' => false]],
        ];
    }

    #[DataProvider('cases')]
    public function test_handles_periods_that_cross_midnight(string $now, bool $open, ?string $closesAt, ?array $next): void
    {
        // Sexta e sábado das 19:00 às 02:00.
        $restaurant = $this->restaurant([[5, '19:00', '02:00'], [6, '19:00', '02:00']]);

        $status = (new OpeningStatus)->for($restaurant, CarbonImmutable::parse($now, 'Europe/Lisbon'));

        $this->assertSame($open, $status['is_open']);
        $this->assertSame($closesAt, $status['closes_at']);
        $this->assertSame($next, $status['next_opening']);
    }

    public function test_uses_the_restaurant_timezone_not_the_server_timezone(): void
    {
        $restaurant = $this->restaurant([[1, '09:00', '17:00']]);

        // 08:30 UTC no inverno é 08:30 em Lisboa: ainda fechado.
        $status = (new OpeningStatus)->for($restaurant, CarbonImmutable::parse('2026-11-30 08:30', 'UTC'));
        $this->assertFalse($status['is_open']);

        // 16:30 UTC = 16:30 Lisboa: aberto até às 17:00.
        $status = (new OpeningStatus)->for($restaurant, CarbonImmutable::parse('2026-11-30 16:30', 'UTC'));
        $this->assertSame('17:00', $status['closes_at']);
    }
}
