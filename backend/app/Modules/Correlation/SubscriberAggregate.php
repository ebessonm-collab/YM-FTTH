<?php

namespace App\Modules\Correlation;

final class SubscriberAggregate
{
    public function __construct(
        public readonly int $userId,
        public bool $admissible = false,
        public bool $abnormal = false,
        public bool $technicalSignal = false,
        public bool $reportSignal = false,
        public bool $technicalAbnormal = false,
        public bool $reportAbnormal = false,
        public bool $hasSimulated = false,
        public bool $hasReal = false,
        public int $technicalSignalCount = 0,
        public int $reportSignalCount = 0,
    ) {}

    public function addTechnical(bool $abnormal, bool $simulated): void
    {
        $this->admissible = true;
        $this->technicalSignal = true;
        $this->technicalSignalCount++;
        if ($abnormal) {
            $this->abnormal = true;
            $this->technicalAbnormal = true;
        }
        $this->markSimulation($simulated);
    }

    public function addReport(bool $abnormal, bool $simulated): void
    {
        $this->admissible = true;
        $this->reportSignal = true;
        $this->reportSignalCount++;
        if ($abnormal) {
            $this->abnormal = true;
            $this->reportAbnormal = true;
        }
        $this->markSimulation($simulated);
    }

    private function markSimulation(bool $simulated): void
    {
        if ($simulated) {
            $this->hasSimulated = true;
        } else {
            $this->hasReal = true;
        }
    }
}
