<?php

declare(strict_types=1);

namespace Sstf\Api\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sstf\Api\Domain\ExercisePlanExporter;
use Sstf\Api\Domain\ExportedPlan;
use Sstf\Api\Domain\PlanExportFormat;
use Sstf\Api\Domain\Schedule;
use Sstf\Api\Domain\SetExercise;
use Sstf\Api\Domain\TrainingSet;

#[CoversClass(ExercisePlanExporter::class)]
#[CoversClass(ExportedPlan::class)]
#[CoversClass(PlanExportFormat::class)]
#[CoversClass(Schedule::class)]
#[CoversClass(TrainingSet::class)]
#[CoversClass(SetExercise::class)]
final class ExercisePlanExporterTest extends TestCase
{
    private ExercisePlanExporter $exporter;

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        parent::setUp();
        $this->exporter = new ExercisePlanExporter();
        $this->at = new DateTimeImmutable('2026-12-15 07:21:02', new DateTimeZone('America/Chicago'));
    }

    public function testFormatsExposeExtensionAndContentType(): void
    {
        $this->assertSame('json', PlanExportFormat::Json->value);
        $this->assertSame('csv', PlanExportFormat::Csv->value);
        $this->assertSame('markdown', PlanExportFormat::Markdown->value);
        $this->assertSame('json', PlanExportFormat::Json->extension());
        $this->assertSame('csv', PlanExportFormat::Csv->extension());
        $this->assertSame('md', PlanExportFormat::Markdown->extension());
        $this->assertSame('application/json', PlanExportFormat::Json->contentType());
        $this->assertSame('text/csv; charset=utf-8', PlanExportFormat::Csv->contentType());
        $this->assertSame('text/markdown; charset=utf-8', PlanExportFormat::Markdown->contentType());
        $this->assertSame(PlanExportFormat::Csv, PlanExportFormat::tryFrom('csv'));
        $this->assertNull(PlanExportFormat::tryFrom('xml'));
        $this->assertNull(PlanExportFormat::tryFrom('JSON'));
        $this->assertNull(PlanExportFormat::tryFrom(''));
    }

    public function testJsonExportMatchesDesignShape(): void
    {
        $plan = $this->exporter->export(
            $this->schedule('Hypertrophy', true),
            [$this->evening()],
            PlanExportFormat::Json,
            $this->at,
        );

        $this->assertSame('sstf-plan-hypertrophy.json', $plan->filename);
        $this->assertSame('application/json', $plan->contentType);
        $this->assertStringEndsWith("}\n", $plan->bytes);
        $this->assertStringContainsString("\n    \"version\": 1,", $plan->bytes);

        $decoded = json_decode($plan->bytes, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([
            'format' => 'sstf-exercise-plan',
            'version' => 1,
            'exported_at' => '2026-12-15T13:21:02+00:00',
            'schedule' => ['name' => 'Hypertrophy', 'is_active' => true],
            'sets' => [
                [
                    'name' => 'Evening',
                    'day_of_week' => 3,
                    'day' => 'Wednesday',
                    'start_minutes' => 1080,
                    'start_time' => '18:00',
                    'sort_order' => 0,
                    'exercises' => [
                        [
                            'name' => 'Bench Press',
                            'muscle_group' => 'Chest',
                            'equipment' => 'Barbell',
                            'global_exercise_id' => 1,
                            'sort_order' => 0,
                        ],
                        [
                            'name' => 'Barbell Row',
                            'muscle_group' => 'Back',
                            'equipment' => null,
                            'global_exercise_id' => null,
                            'sort_order' => 1,
                        ],
                    ],
                ],
            ],
        ], $decoded);
    }

    public function testJsonEmptyScheduleAndEmptySet(): void
    {
        $empty = $this->exporter->export(
            $this->schedule('Cut', false),
            [],
            PlanExportFormat::Json,
            $this->at,
        );
        $decoded = json_decode($empty->bytes, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $decoded['sets']);
        $this->assertSame(['name' => 'Cut', 'is_active' => false], $decoded['schedule']);

        $noExercises = $this->exporter->export(
            $this->schedule('Cut', false),
            [new TrainingSet(5, 9, 'Morning', 0, 360, 2, [])],
            PlanExportFormat::Json,
            $this->at,
        );
        $decoded = json_decode($noExercises->bytes, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Sunday', $decoded['sets'][0]['day']);
        $this->assertSame('06:00', $decoded['sets'][0]['start_time']);
        $this->assertSame(2, $decoded['sets'][0]['sort_order']);
        $this->assertSame([], $decoded['sets'][0]['exercises']);
    }

    public function testCsvExportRowsQuotingAndEmptyCases(): void
    {
        $plan = $this->exporter->export(
            $this->schedule('Hypertrophy, "Heavy"', true),
            [
                $this->evening(),
                new TrainingSet(6, 9, "Empty\nSet", 5, 0, 1, []),
            ],
            PlanExportFormat::Csv,
            $this->at,
        );

        $this->assertSame('sstf-plan-hypertrophy-heavy.csv', $plan->filename);
        $this->assertSame('text/csv; charset=utf-8', $plan->contentType);

        $rows = $this->parseCsv($plan->bytes);
        $this->assertSame([
            'schedule', 'day', 'day_of_week', 'start_time', 'start_minutes', 'set',
            'set_sort_order', 'exercise_order', 'exercise', 'muscle_group',
            'equipment', 'global_exercise_id',
        ], $rows[0]);
        $this->assertSame([
            'Hypertrophy, "Heavy"', 'Wednesday', '3', '18:00', '1080', 'Evening',
            '0', '1', 'Bench Press', 'Chest', 'Barbell', '1',
        ], $rows[1]);
        $this->assertSame([
            'Hypertrophy, "Heavy"', 'Wednesday', '3', '18:00', '1080', 'Evening',
            '0', '2', 'Barbell Row', 'Back', '', '',
        ], $rows[2]);
        $this->assertSame([
            'Hypertrophy, "Heavy"', 'Friday', '5', '00:00', '0', "Empty\nSet",
            '1', '', '', '', '', '',
        ], $rows[3]);
        $this->assertCount(4, $rows);
        $this->assertStringContainsString('"Hypertrophy, ""Heavy"""', $plan->bytes);

        $empty = $this->exporter->export(
            $this->schedule('Cut', false),
            [],
            PlanExportFormat::Csv,
            $this->at,
        );
        $this->assertCount(1, $this->parseCsv($empty->bytes));
        $this->assertStringEndsWith("\n", $empty->bytes);
    }

    public function testMarkdownExportGroupsDaysAndFormatsTimes(): void
    {
        $plan = $this->exporter->export(
            $this->schedule('Hypertrophy', true),
            [
                new TrainingSet(4, 9, 'Midnight', 3, 0, 0, [
                    new SetExercise(1, 7, 'Squat', null, 'Barbell', 0),
                    new SetExercise(2, null, 'Plank', 'Core', null, 1),
                    new SetExercise(3, null, 'Walk', null, null, 2),
                    new SetExercise(4, null, 'Curl', '', '', 3),
                ]),
                $this->evening(),
                new TrainingSet(6, 9, 'Noon', 5, 720, 0, []),
                new TrainingSet(7, 9, 'Early', 6, 65, 0, []),
            ],
            PlanExportFormat::Markdown,
            $this->at,
        );

        $this->assertSame('sstf-plan-hypertrophy.md', $plan->filename);
        $this->assertSame('text/markdown; charset=utf-8', $plan->contentType);
        $this->assertSame(implode("\n", [
            '# Hypertrophy',
            '',
            '## Wednesday',
            '',
            '### Midnight · 12:00 AM',
            '',
            '1. Squat — Barbell',
            '2. Plank — Core',
            '3. Walk',
            '4. Curl',
            '',
            '### Evening · 6:00 PM',
            '',
            '1. Bench Press — Chest · Barbell',
            '2. Barbell Row — Back',
            '',
            '## Friday',
            '',
            '### Noon · 12:00 PM',
            '',
            '_No exercises._',
            '',
            '## Saturday',
            '',
            '### Early · 1:05 AM',
            '',
            '_No exercises._',
            '',
        ]), $plan->bytes);
    }

    public function testMarkdownEmptyScheduleAndInlineNames(): void
    {
        $empty = $this->exporter->export(
            $this->schedule("  Cut\nPhase  ", false),
            [],
            PlanExportFormat::Markdown,
            $this->at,
        );
        $this->assertSame("# Cut Phase\n\n_No sets yet._\n", $empty->bytes);

        $plan = $this->exporter->export(
            $this->schedule('Cut', false),
            [new TrainingSet(5, 9, "Legs\nDay", 1, 1020, 0, [
                new SetExercise(1, null, "Press\nHeavy", "Chest\nUpper", 'Barbell', 0),
            ])],
            PlanExportFormat::Markdown,
            $this->at,
        );
        $this->assertStringContainsString('## Monday', $plan->bytes);
        $this->assertStringContainsString('### Legs Day · 5:00 PM', $plan->bytes);
        $this->assertStringContainsString('1. Press Heavy — Chest Upper · Barbell', $plan->bytes);
    }

    public function testSlugRules(): void
    {
        $cases = [
            'Hypertrophy' => 'sstf-plan-hypertrophy.json',
            'Push / Pull / Legs!' => 'sstf-plan-push-pull-legs.json',
            '  --Weird__Name--  ' => 'sstf-plan-weird-name.json',
            'Plan 2027 v2' => 'sstf-plan-plan-2027-v2.json',
            '!!!' => 'sstf-plan-schedule.json',
            '' => 'sstf-plan-schedule.json',
            'Café' => 'sstf-plan-caf.json',
            str_repeat('a', 60) => 'sstf-plan-' . str_repeat('a', 40) . '.json',
            str_repeat('a', 39) . ' bbbb' => 'sstf-plan-' . str_repeat('a', 39) . '.json',
            str_repeat('a', 40) . ' b' => 'sstf-plan-' . str_repeat('a', 40) . '.json',
        ];
        foreach ($cases as $name => $filename) {
            $plan = $this->exporter->export(
                $this->schedule($name, false),
                [],
                PlanExportFormat::Json,
                $this->at,
            );
            $this->assertSame($filename, $plan->filename, 'slug for ' . var_export($name, true));
        }
    }

    public function testPreservesGivenOrderAndOmitsInternalIds(): void
    {
        $sets = [
            new TrainingSet(30, 9, 'Zulu', 5, 1080, 0, [
                new SetExercise(31, 3, 'Zercher Squat', 'Legs', 'Barbell', 0),
            ]),
            new TrainingSet(10, 9, 'Alpha', 1, 360, 0, [
                new SetExercise(11, 4, 'Arnold Press', 'Shoulders', 'Dumbbell', 0),
            ]),
        ];
        $plan = $this->exporter->export(
            $this->schedule('Order', true),
            $sets,
            PlanExportFormat::Json,
            $this->at,
        );
        $decoded = json_decode($plan->bytes, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('Zulu', $decoded['sets'][0]['name']);
        $this->assertSame('Alpha', $decoded['sets'][1]['name']);
        $this->assertArrayNotHasKey('id', $decoded['schedule']);
        $this->assertArrayNotHasKey('id', $decoded['sets'][0]);
        $this->assertArrayNotHasKey('schedule_id', $decoded['sets'][0]);
        $this->assertArrayNotHasKey('id', $decoded['sets'][0]['exercises'][0]);
        $this->assertStringNotContainsString('email', $plan->bytes);
        $this->assertStringNotContainsString('password', $plan->bytes);
    }

    public function testUnknownDayOfWeekYieldsEmptyDayName(): void
    {
        $plan = $this->exporter->export(
            $this->schedule('Odd', false),
            [new TrainingSet(5, 9, 'Whenever', 9, 600, 0, [])],
            PlanExportFormat::Json,
            $this->at,
        );
        $decoded = json_decode($plan->bytes, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('', $decoded['sets'][0]['day']);
        $this->assertSame('10:00', $decoded['sets'][0]['start_time']);
    }

    private function schedule(string $name, bool $isActive): Schedule
    {
        return new Schedule(9, $name, $isActive, 1);
    }

    private function evening(): TrainingSet
    {
        return new TrainingSet(5, 9, 'Evening', 3, 1080, 0, [
            new SetExercise(1, 1, 'Bench Press', 'Chest', 'Barbell', 0),
            new SetExercise(2, null, 'Barbell Row', 'Back', null, 1),
        ]);
    }

    /**
     * @return list<list<string>>
     */
    private function parseCsv(string $bytes): array
    {
        $stream = fopen('php://temp', 'r+b');
        $this->assertNotFalse($stream);
        fwrite($stream, $bytes);
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }
}
