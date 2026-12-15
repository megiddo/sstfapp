<?php

declare(strict_types=1);

namespace Sstf\Api\Http\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Sstf\Api\Domain\PlanExportFormat;
use Sstf\Api\Domain\ScheduleNotFoundException;
use Sstf\Api\Domain\UnauthenticatedException;
use Sstf\Api\Http\FileResponder;
use Sstf\Api\Http\JsonResponder;
use Sstf\Api\Services\ExportService;
use Sstf\Api\Services\PlanExportService;

final class ExportController
{
    public function __construct(
        private readonly ExportService $export,
        private readonly PlanExportService $planExport,
    ) {
    }

    public function download(Request $request, Response $response): Response
    {
        $hash = $request->getAttribute('email_hash');
        if (!is_string($hash) || $hash === '') {
            return JsonResponder::error('unauthenticated', 'Authentication required', 401);
        }

        try {
            $bytes = $this->export->bytes($hash);
        } catch (UnauthenticatedException) {
            return JsonResponder::error('unauthenticated', 'Authentication required', 401);
        }

        return FileResponder::download(
            $bytes,
            FileResponder::SQLITE_FILENAME,
            FileResponder::SQLITE_TYPE,
        );
    }

    /**
     * @param array<string, string> $args
     */
    public function plan(Request $request, Response $response, array $args): Response
    {
        $hash = $request->getAttribute('email_hash');
        if (!is_string($hash) || $hash === '') {
            return JsonResponder::error('unauthenticated', 'Authentication required', 401);
        }
        $id = $this->positiveId($args['id'] ?? null);
        if ($id === null) {
            return JsonResponder::error('not_found', 'Schedule not found', 404);
        }

        $rawFormat = $request->getQueryParams()['format'] ?? PlanExportFormat::Json->value;
        $format = is_string($rawFormat) ? PlanExportFormat::tryFrom($rawFormat) : null;
        if ($format === null) {
            return JsonResponder::error('invalid_request', 'Invalid export format', 400);
        }

        try {
            $plan = $this->planExport->export($hash, $id, $format);
        } catch (ScheduleNotFoundException) {
            return JsonResponder::error('not_found', 'Schedule not found', 404);
        }

        return FileResponder::download($plan->bytes, $plan->filename, $plan->contentType);
    }

    private function positiveId(mixed $raw): ?int
    {
        if (is_int($raw) && $raw > 0) {
            return $raw;
        }
        if (!is_string($raw) || preg_match('/^[1-9][0-9]*$/', $raw) !== 1) {
            return null;
        }

        return (int) $raw;
    }
}
