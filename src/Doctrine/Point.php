<?php

namespace App\Doctrine;

final readonly class Point
{
    public function __construct(
        public float $longitude,
        public float $latitude,
    ) {}
}