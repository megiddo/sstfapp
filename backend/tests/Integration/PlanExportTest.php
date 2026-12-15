<?php

declare(strict_types=1);

namespace Sstf\Api\Tests\Integration;

use PHPUnit\Framework\Attributes\CoversClass;
use Sstf\Api\Domain\ExercisePlanExporter;
use Sstf\Api\Domain\ExportedPlan;
use Sstf\Api\Domain\PlanExportFormat;
use Sstf\Api\Domain\Schedule;
use Sstf\Api\Domain\ScheduleNotFoundException;
use Sstf\Api\Domain\SetExercise;
use Sstf\Api\Domain\TrainingSet;
use Sstf\Api\Http\Controllers\ExportController;
use Sstf\Api\Http\FileResponder;
use Sstf\Api\Http\JsonResponder;
use Sstf\Api\Http\Middleware\SessionAuth;
use Sstf\Api\Infrastructure\Sqlite\ScheduleRepository;
use Sstf\Api\Infrastructure\Sqlite\SetRepository;
use Sstf\Api\Services\PlanExportService;
use Sstf\Api\Tests\HttpTestCase;

#[CoversClass(ExportController::class)]
#[CoversClass(PlanExportService::class)]
#[CoversClass(ExercisePlanExporter::class)]
#[CoversClass(ExportedPlan::class)]
#[CoversClass(PlanExportFormat::class)]
#[CoversClass(ScheduleRepository::class)]
#[CoversClass(SetRepository::class)]
#[CoversClass(Schedule::class)]
#[CoversClass(TrainingSet::class)]
#[CoversClass(SetExercise::class)]
#[CoversClass(ScheduleNotFoundException::class)]
#[CoversClass(FileResponder::class)]
#[CoversClass(JsonResponder::class)]
#[CoversClass(SessionAuth::class)]
final class PlanExportTest extends HttpTestCase
{
    public function testExportsPlanInAllFormatsWithoutAccountOrLogData(): void
    {
        $email = 'plan-' . bin2hex(random_bytes(4)) . '@example.com';
        $this->signIn($email, 'America/Chicago');
        $seeded = $this->seedEvening();

        $this->freezeAt('2026-12-15 07:21:02', 'America/Chicago');
        $log = $this->request('POST', '/api/logs', [
            'set_id' => $seeded['eveningId'],
            'global_exercise_id' => $seeded['benchId'],
            'weight' => 185,
            'reps' => 8,
        ]);
        $this->assertSame(200, $log->getStatusCode());

        $json = $this->request('GET', '/api/schedules/' . $seeded['scheduleId'] . '/export');
        $this->assertSame(200, $json->getStatusCode());
        $this->assertSame('application/json', $json->getHeaderLine('Content-Type'));
        $this->assertSame(
            'attachment; filename="sstf-plan-hypertrophy.json"',
            $json->getHeaderLine('Content-Disposition'),
        );
        $body = (string) $json->getBody();
        $this->assertSame((string) strlen($body), $json->getHeaderLine('Content-Length'));

        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('sstf-exercise-plan', $decoded['format']);
        $this->assertSame(1, $decoded['version']);
        $this->assertSame('2026-12-15T13:21:02+00:00', $decoded['exported_at']);
        $this->assertSame(['name' => 'Hypertrophy', 'is_active' => true], $decoded['schedule']);
        $this->assertCount(1, $decoded['sets']);
        $this->assertSame('Evening', $decoded['sets'][0]['name']);
        $this->assertSame(3, $decoded['sets'][0]['day_of_week']);
        $this->assertSame('Wednesday', $decoded['sets'][0]['day']);
        $this->assertSame(1080, $decoded['sets'][0]['start_minutes']);
        $this->assertSame('18:00', $decoded['sets'][0]['start_time']);
        $this->assertSame('Bench Press', $decoded['sets'][0]['exercises'][0]['name']);
        $this->assertSame($seeded['benchId'], $decoded['sets'][0]['exercises'][0]['global_exercise_id']);
        $this->assertSame('Barbell Row', $decoded['sets'][0]['exercises'][1]['name']);
        $this->assertArrayNotHasKey('id', $decoded['sets'][0]);
        $this->assertNoAccountData($body, $email);

        $explicit = $this->request(
            'GET',
            '/api/schedules/' . $seeded['scheduleId'] . '/export?format=json',
        );
        $this->assertSame($body, (string) $explicit->getBody());

        $csv = $this->request(
            'GET',
            '/api/schedules/' . $seeded['scheduleId'] . '/export?format=csv',
        );
        $this->assertSame(200, $csv->getStatusCode());
        $this->assertSame('text/csv; charset=utf-8', $csv->getHeaderLine('Content-Type'));
        $this->assertSame(
            'attachment; filename="sstf-plan-hypertrophy.csv"',
            $csv->getHeaderLine('Content-Disposition'),
        );
        $csvBody = (string) $csv->getBody();
        $lines = explode("\n", trim($csvBody));
        $this->assertCount(3, $lines);
        $this->assertSame(
            'schedule,day,day_of_week,start_time,start_minutes,set,set_sort_order,'
            . 'exercise_order,exercise,muscle_group,equipment,global_exercise_id',
            $lines[0],
        );
        $benchRow = str_getcsv($lines[1], ',', '"', '');
        $this->assertSame(
            ['Hypertrophy', 'Wednesday', '3', '18:00', '1080', 'Evening', '0', '1', 'Bench Press'],
            array_slice($benchRow, 0, 9),
        );
        $this->assertSame((string) $seeded['benchId'], $benchRow[11]);
        $rowRow = str_getcsv($lines[2], ',', '"', '');
        $this->assertSame('2', $rowRow[7]);
        $this->assertSame('Barbell Row', $rowRow[8]);
        $this->assertNoAccountData($csvBody, $email);

        $markdown = $this->request(
            'GET',
            '/api/schedules/' . $seeded['scheduleId'] . '/export?format=markdown',
        );
        $this->assertSame(200, $markdown->getStatusCode());
        $this->assertSame('text/markdown; charset=utf-8', $markdown->getHeaderLine('Content-Type'));
        $this->assertSame(
            'attachment; filename="sstf-plan-hypertrophy.md"',
            $markdown->getHeaderLine('Content-Disposition'),
        );
        $markdownBody = (string) $markdown->getBody();
        $this->assertStringStartsWith("# Hypertrophy\n\n## Wednesday\n\n### Evening · 6:00 PM\n", $markdownBody);
        $this->assertStringContainsString('1. Bench Press', $markdownBody);
        $this->assertStringContainsString('2. Barbell Row', $markdownBody);
        $this->assertNoAccountData($markdownBody, $email);
    }

    public function testPlanExportRequiresSession(): void
    {
        $response = $this->request('GET', '/api/schedules/1/export');
        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('unauthenticated', $this->json($response)['error']['code']);
        $this->assertSame('', $response->getHeaderLine('Content-Disposition'));
    }

    public function testUnknownArchivedAndMalformedIdsAre404(): void
    {
        $email = 'plan404-' . bin2hex(random_bytes(4)) . '@example.com';
        $this->signIn($email, 'UTC');
        $seeded = $this->seedEvening();

        foreach (['99999', 'abc', '0', '-1', '1.5'] as $id) {
            $response = $this->request('GET', '/api/schedules/' . $id . '/export');
            $this->assertSame(404, $response->getStatusCode(), 'id ' . $id);
            $this->assertSame('not_found', $this->json($response)['error']['code']);
            $this->assertSame('Schedule not found', $this->json($response)['error']['message']);
        }

        $archived = $this->request('DELETE', '/api/schedules/' . $seeded['scheduleId'], []);
        $this->assertSame(200, $archived->getStatusCode());
        $response = $this->request('GET', '/api/schedules/' . $seeded['scheduleId'] . '/export');
        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('not_found', $this->json($response)['error']['code']);
    }

    public function testUnknownFormatIs400(): void
    {
        $email = 'plan400-' . bin2hex(random_bytes(4)) . '@example.com';
        $this->signIn($email, 'UTC');
        $seeded = $this->seedEvening();

        foreach (['xml', 'JSON', 'md', ''] as $format) {
            $response = $this->request(
                'GET',
                '/api/schedules/' . $seeded['scheduleId'] . '/export?format=' . $format,
            );
            $this->assertSame(400, $response->getStatusCode(), 'format ' . $format);
            $this->assertSame('invalid_request', $this->json($response)['error']['code']);
            $this->assertSame('Invalid export format', $this->json($response)['error']['message']);
        }

        $arrayFormat = $this->request(
            'GET',
            '/api/schedules/' . $seeded['scheduleId'] . '/export?format[]=json',
        );
        $this->assertSame(400, $arrayFormat->getStatusCode());
    }

    public function testAnotherUsersScheduleIs404(): void
    {
        $alice = 'alice-plan-' . bin2hex(random_bytes(4)) . '@example.com';
        $bob = 'bob-plan-' . bin2hex(random_bytes(4)) . '@example.com';
        $this->signIn($alice, 'UTC');
        $this->seedEvening();
        $second = $this->json($this->request('POST', '/api/schedules', ['name' => 'Alice Only']))['data'];

        $this->request('POST', '/api/auth/logout', []);
        $this->signIn($bob, 'UTC');
        $bobs = $this->json($this->request('POST', '/api/schedules', ['name' => 'Bob Plan']))['data'];
        $this->assertNotSame($second['id'], $bobs['id']);

        $response = $this->request('GET', '/api/schedules/' . $second['id'] . '/export');
        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('not_found', $this->json($response)['error']['code']);

        $own = $this->request('GET', '/api/schedules/' . $bobs['id'] . '/export?format=markdown');
        $this->assertSame(200, $own->getStatusCode());
        $this->assertSame("# Bob Plan\n\n_No sets yet._\n", (string) $own->getBody());
        $this->assertSame(
            'attachment; filename="sstf-plan-bob-plan.md"',
            $own->getHeaderLine('Content-Disposition'),
        );
    }

    private function assertNoAccountData(string $body, string $email): void
    {
        $this->assertStringNotContainsString($email, $body);
        $this->assertStringNotContainsString('@example.com', $body);
        $this->assertStringNotContainsString('password', strtolower($body));
        $this->assertStringNotContainsString('account', strtolower($body));
        $this->assertStringNotContainsString('weight', strtolower($body));
        $this->assertStringNotContainsString('reps', strtolower($body));
        $this->assertStringNotContainsString('185', $body);
    }

    /**
     * @return array{scheduleId: int, eveningId: int, benchId: int}
     */
    private function seedEvening(): array
    {
        $schedule = $this->json($this->request('POST', '/api/schedules', ['name' => 'Hypertrophy']))['data'];
        $evening = $this->json($this->request('POST', '/api/schedules/' . $schedule['id'] . '/sets', [
            'name' => 'Evening',
            'day_of_week' => 3,
            'start_minutes' => 1080,
        ]))['data'];
        $catalog = $this->json($this->request('GET', '/api/exercises'))['data']['exercises'];
        $byName = [];
        foreach ($catalog as $row) {
            $byName[$row['name']] = $row;
        }
        $this->request('PUT', '/api/sets/' . $evening['id'] . '/exercises', [
            'exercises' => [
                ['global_exercise_id' => $byName['Bench Press']['id']],
                ['global_exercise_id' => $byName['Barbell Row']['id']],
            ],
        ]);

        return [
            'scheduleId' => $schedule['id'],
            'eveningId' => $evening['id'],
            'benchId' => $byName['Bench Press']['id'],
        ];
    }
}
