<?php

namespace Tests\Unit;

use App\Exceptions\TimeBudgetExceeded;
use App\Support\TimeBudget;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** KAN-128, parte B: el plazo compartido de una operación. */
class TimeBudgetTest extends TestCase
{
    private float $now = 0.0;

    protected function setUp(): void
    {
        TimeBudget::useClock(fn () => $this->now);
    }

    protected function tearDown(): void
    {
        TimeBudget::useClock(null);
    }

    #[Test]
    public function sin_plazo_activo_no_hace_nada(): void
    {
        $this->assertNull(TimeBudget::active());
        $this->assertSame(10, TimeBudget::cap(10));
        TimeBudget::check();

        // Ni siquiera una porción crea un plazo: los cortes pasan por el mismo
        // código y tienen que comportarse igual que siempre.
        $this->assertNull(TimeBudget::slice(1, fn () => TimeBudget::active()));
    }

    #[Test]
    public function recorta_los_timeouts_a_lo_que_queda(): void
    {
        TimeBudget::run(18, function (TimeBudget $budget) {
            $this->assertSame(10, TimeBudget::cap(10));

            $this->now += 15;
            $this->assertEqualsWithDelta(3.0, TimeBudget::cap(10), 0.001);
            $this->assertFalse($budget->expired());
        });
    }

    #[Test]
    public function al_vencer_lanza(): void
    {
        $this->expectException(TimeBudgetExceeded::class);

        TimeBudget::run(18, function () {
            $this->now += 18;
            TimeBudget::cap(10);
        });
    }

    #[Test]
    public function un_plazo_interior_nunca_alarga_el_exterior(): void
    {
        TimeBudget::run(5, function () {
            TimeBudget::run(90, fn (TimeBudget $inner) => $this->assertEqualsWithDelta(5.0, $inner->remaining(), 0.001));
        });
    }

    #[Test]
    public function una_porcion_vencida_no_vence_el_plazo_entero(): void
    {
        TimeBudget::run(18, function (TimeBudget $budget) {
            try {
                TimeBudget::slice(6, function () {
                    $this->now += 6;
                    TimeBudget::check();
                });
                $this->fail('La porción tenía que vencer.');
            } catch (TimeBudgetExceeded) {
            }

            $this->assertFalse($budget->expired());
            $this->assertEqualsWithDelta(12.0, TimeBudget::active()->remaining(), 0.001);
        });
    }

    #[Test]
    public function se_limpia_aunque_la_operacion_reviente(): void
    {
        try {
            TimeBudget::run(18, fn () => throw new \LogicException('boom'));
        } catch (\LogicException) {
        }

        $this->assertNull(TimeBudget::active());
    }
}
