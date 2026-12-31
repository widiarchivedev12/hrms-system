<?php

namespace Tests\Unit;

use App\Services\GeoDistance;
use PHPUnit\Framework\TestCase;

class GeoDistanceTest extends TestCase
{
    public function test_distance_between_same_points_is_zero(): void
    {
        $this->assertSame(0.0, (new GeoDistance)->meters(-6.2, 106.8, -6.2, 106.8));
    }

    public function test_one_thousandth_degree_latitude_is_about_111_meters(): void
    {
        $this->assertEqualsWithDelta(111.2, (new GeoDistance)->meters(-6.2, 106.8, -6.201, 106.8), 1.0);
    }

    public function test_distance_is_symmetric(): void
    {
        $distance = new GeoDistance;

        $this->assertEqualsWithDelta(
            $distance->meters(-6.2, 106.8, -7.25, 112.75),
            $distance->meters(-7.25, 112.75, -6.2, 106.8),
            0.001,
        );
    }
}
