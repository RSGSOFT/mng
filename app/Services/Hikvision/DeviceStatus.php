<?php

namespace App\Services\Hikvision;

use Carbon\CarbonImmutable;

/**
 * Answer of the connectivity check: what the device says about itself and what its clock shows.
 * The field names were read from a real DS-K1T343EWX answer (firmware V4.48.0) on 2026-11-25.
 */
final readonly class DeviceStatus
{
    /** `deviceType` of an access control terminal. */
    public const ACCESS_CONTROL = 'ACS';

    public function __construct(
        public string $name,
        public string $model,
        public string $serialNumber,
        public string $firmware,
        public string $deviceType,
        public ?CarbonImmutable $deviceTime,
        public ?string $timeMode,
        public ?int $clockDriftSeconds,
    ) {}

    /** False for a camera or a recorder: it has no attendance events. */
    public function isAttendanceTerminal(): bool
    {
        return $this->deviceType === self::ACCESS_CONTROL;
    }

    public function clockIsOff(): bool
    {
        return $this->clockDriftSeconds !== null && $this->clockDriftSeconds > (int) config('hikvision.clock_tolerance', 120);
    }

    /** The clock is set by hand, so it will drift, and the attendance times with it. */
    public function clockIsManual(): bool
    {
        return $this->timeMode === 'manual';
    }
}
