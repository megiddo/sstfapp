<?php

declare(strict_types=1);

namespace Sstf\Api\Services;

use Sstf\Api\Domain\ClockInterface;
use Sstf\Api\Domain\ExercisePlanExporter;
use Sstf\Api\Domain\ExportedPlan;
use Sstf\Api\Domain\PlanExportFormat;
use Sstf\Api\Infrastructure\Sqlite\ScheduleRepository;
use Sstf\Api\Infrastructure\Sqlite\SetRepository;

final class PlanExportService
{
    public function __construct(
        private readonly ScheduleRepository $schedules,
        private readonly SetRepository $sets,
        private readonly ExercisePlanExporter $exporter,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws \Sstf\Api\Domain\ScheduleNotFoundException when the schedule is
     *         unknown, archived, or owned by another user (not in this file)
     */
    public function export(string $emailHash, int $scheduleId, PlanExportFormat $format): ExportedPlan
    {
        $schedule = $this->schedules->getLive($emailHash, $scheduleId);
        $sets = $this->sets->listForSchedule($emailHash, $scheduleId);

        return $this->exporter->export($schedule, $sets, $format, $this->clock->now());
    }
}
