<?php

declare(strict_types=1);

/**
 * Pure calculation helpers of the Ventilate Calculator.
 * No IP-Symcon dependencies, so the logic can be tested on its own.
 */
class VentilateMath
{
    public const STATUS_IDLE = 0;
    public const STATUS_RUNNING = 1;
    public const STATUS_OUTSIDE_NOT_DRIER = 2;
    public const STATUS_TOO_DRY = 3;
    public const STATUS_NO_DATA = 4;

    /**
     * Saturation vapour pressure over water in hPa (Magnus formula).
     */
    public static function SaturationVapourPressure(float $temperature): float
    {
        return 6.112 * exp(17.62 * $temperature / (243.12 + $temperature));
    }

    /**
     * Absolute humidity in g/m3 from temperature (deg C) and relative humidity (%).
     * The air pressure does not matter for this value.
     */
    public static function AbsoluteHumidity(float $temperature, float $relativeHumidity): float
    {
        $vapourPressure = $relativeHumidity / 100 * self::SaturationVapourPressure($temperature);
        return 216.679 * $vapourPressure / ($temperature + 273.15);
    }

    /**
     * Sensor values that can be used for a calculation.
     */
    public static function IsPlausible(float $temperature, float $relativeHumidity): bool
    {
        return $temperature > -50 && $temperature < 60 && $relativeHumidity >= 0 && $relativeHumidity <= 110;
    }

    /**
     * Scales a value between a lower and an upper level to 0..100.
     */
    public static function Scale(float $value, float $lowerLevel, float $upperLevel): float
    {
        if ($value < $lowerLevel) {
            return 0.0;
        }
        if ($value > $upperLevel || $upperLevel <= $lowerLevel) {
            return 100.0;
        }
        return 100 * (($value - $lowerLevel) / ($upperLevel - $lowerLevel));
    }

    /**
     * Decides whether the fan runs.
     *
     * Start:   inner humidity above the upper limit and the outside air is at least
     *          $minDifference g/m3 drier.
     * Running: keeps running until the inner humidity falls below the lower limit
     *          or the advantage of the outside air drops below half of $minDifference.
     *
     * @return array{0: bool, 1: int} fan on and status
     */
    public static function FanDecision(
        bool $running,
        float $innerRelativeHumidity,
        float $innerAbsoluteHumidity,
        float $outerAbsoluteHumidity,
        float $upperLimit,
        float $lowerLimit,
        float $minDifference
    ): array {
        $difference = $innerAbsoluteHumidity - $outerAbsoluteHumidity;

        if ($innerRelativeHumidity < $lowerLimit) {
            return [false, self::STATUS_TOO_DRY];
        }
        if ($running) {
            if ($difference < $minDifference / 2) {
                return [false, self::STATUS_OUTSIDE_NOT_DRIER];
            }
            return [true, self::STATUS_RUNNING];
        }
        if ($innerRelativeHumidity <= $upperLimit) {
            return [false, self::STATUS_IDLE];
        }
        if ($difference < $minDifference) {
            return [false, self::STATUS_OUTSIDE_NOT_DRIER];
        }
        return [true, self::STATUS_RUNNING];
    }
}
