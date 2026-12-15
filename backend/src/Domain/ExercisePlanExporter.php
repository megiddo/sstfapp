<?php

declare(strict_types=1);

namespace Sstf\Api\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Pure serializer for one schedule ("plan"): its sets in repository order
 * and each set's exercises in order. No account data, no logs, no internal
 * row ids; `global_exercise_id` is kept so a future importer can re-link
 * exercises to the catalog.
 */
final class ExercisePlanExporter
{
    private const DAY_NAMES = [
        'Sunday',
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
        'Saturday',
    ];

    private const CSV_COLUMNS = [
        'schedule',
        'day',
        'day_of_week',
        'start_time',
        'start_minutes',
        'set',
        'set_sort_order',
        'exercise_order',
        'exercise',
        'muscle_group',
        'equipment',
        'global_exercise_id',
    ];

    private const SLUG_MAX_LENGTH = 40;

    /**
     * @param list<TrainingSet> $sets sets in repository order
     *                                 (day_of_week, start_minutes, sort_order, id)
     */
    public function export(
        Schedule $schedule,
        array $sets,
        PlanExportFormat $format,
        DateTimeImmutable $exportedAt,
    ): ExportedPlan {
        $bytes = match ($format) {
            PlanExportFormat::Json => $this->toJson($schedule, $sets, $exportedAt),
            PlanExportFormat::Csv => $this->toCsv($schedule, $sets),
            PlanExportFormat::Markdown => $this->toMarkdown($schedule, $sets),
        };

        return new ExportedPlan(
            $bytes,
            'sstf-plan-' . $this->slug($schedule->name) . '.' . $format->extension(),
            $format->contentType(),
        );
    }

    /**
     * @param list<TrainingSet> $sets
     */
    private function toJson(Schedule $schedule, array $sets, DateTimeImmutable $exportedAt): string
    {
        $setRows = [];
        foreach ($sets as $set) {
            $exerciseRows = [];
            foreach ($set->exercises as $exercise) {
                $exerciseRows[] = [
                    'name' => $exercise->name,
                    'muscle_group' => $exercise->muscleGroup,
                    'equipment' => $exercise->equipment,
                    'global_exercise_id' => $exercise->globalExerciseId,
                    'sort_order' => $exercise->sortOrder,
                ];
            }
            $setRows[] = [
                'name' => $set->name,
                'day_of_week' => $set->dayOfWeek,
                'day' => $this->dayName($set->dayOfWeek),
                'start_minutes' => $set->startMinutes,
                'start_time' => $this->startTime($set->startMinutes),
                'sort_order' => $set->sortOrder,
                'exercises' => $exerciseRows,
            ];
        }

        $payload = [
            'format' => 'sstf-exercise-plan',
            'version' => 1,
            'exported_at' => $exportedAt->setTimezone(new DateTimeZone('UTC'))->format('c'),
            'schedule' => [
                'name' => $schedule->name,
                'is_active' => $schedule->isActive,
            ],
            'sets' => $setRows,
        ];

        return json_encode(
            $payload,
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ) . "\n";
    }

    /**
     * @param list<TrainingSet> $sets
     */
    private function toCsv(Schedule $schedule, array $sets): string
    {
        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to buffer plan export');
        }

        fputcsv($stream, self::CSV_COLUMNS, ',', '"', '');
        foreach ($sets as $set) {
            $base = [
                $schedule->name,
                $this->dayName($set->dayOfWeek),
                $set->dayOfWeek,
                $this->startTime($set->startMinutes),
                $set->startMinutes,
                $set->name,
                $set->sortOrder,
            ];
            if ($set->exercises === []) {
                fputcsv($stream, [...$base, '', '', '', '', ''], ',', '"', '');
                continue;
            }
            foreach ($set->exercises as $index => $exercise) {
                fputcsv($stream, [
                    ...$base,
                    $index + 1,
                    $exercise->name,
                    $exercise->muscleGroup ?? '',
                    $exercise->equipment ?? '',
                    $exercise->globalExerciseId ?? '',
                ], ',', '"', '');
            }
        }

        rewind($stream);
        $bytes = stream_get_contents($stream);
        fclose($stream);
        if ($bytes === false) {
            throw new RuntimeException('Unable to buffer plan export');
        }

        return $bytes;
    }

    /**
     * @param list<TrainingSet> $sets
     */
    private function toMarkdown(Schedule $schedule, array $sets): string
    {
        $lines = ['# ' . $this->inline($schedule->name), ''];
        if ($sets === []) {
            $lines[] = '_No sets yet._';

            return implode("\n", $lines) . "\n";
        }

        $currentDay = null;
        foreach ($sets as $set) {
            if ($set->dayOfWeek !== $currentDay) {
                $currentDay = $set->dayOfWeek;
                $lines[] = '## ' . $this->dayName($set->dayOfWeek);
                $lines[] = '';
            }
            $lines[] = '### ' . $this->inline($set->name)
                . ' · ' . $this->startTime12($set->startMinutes);
            $lines[] = '';
            if ($set->exercises === []) {
                $lines[] = '_No exercises._';
            } else {
                foreach ($set->exercises as $index => $exercise) {
                    $line = ($index + 1) . '. ' . $this->inline($exercise->name);
                    $details = [];
                    if ($exercise->muscleGroup !== null && $exercise->muscleGroup !== '') {
                        $details[] = $this->inline($exercise->muscleGroup);
                    }
                    if ($exercise->equipment !== null && $exercise->equipment !== '') {
                        $details[] = $this->inline($exercise->equipment);
                    }
                    if ($details !== []) {
                        $line .= ' — ' . implode(' · ', $details);
                    }
                    $lines[] = $line;
                }
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    private function slug(string $name): string
    {
        $slug = strtolower($name);
        $slug = (string) preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        if (strlen($slug) > self::SLUG_MAX_LENGTH) {
            $slug = rtrim(substr($slug, 0, self::SLUG_MAX_LENGTH), '-');
        }
        if ($slug === '') {
            return 'schedule';
        }

        return $slug;
    }

    private function dayName(int $dayOfWeek): string
    {
        return self::DAY_NAMES[$dayOfWeek] ?? '';
    }

    private function startTime(int $startMinutes): string
    {
        return sprintf('%02d:%02d', intdiv($startMinutes, 60), $startMinutes % 60);
    }

    private function startTime12(int $startMinutes): string
    {
        $hour = intdiv($startMinutes, 60);
        $suffix = $hour >= 12 ? 'PM' : 'AM';
        $hour12 = $hour % 12 === 0 ? 12 : $hour % 12;

        return sprintf('%d:%02d %s', $hour12, $startMinutes % 60, $suffix);
    }

    private function inline(string $value): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($value));
    }
}
