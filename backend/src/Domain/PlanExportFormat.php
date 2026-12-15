<?php

declare(strict_types=1);

namespace Sstf\Api\Domain;

enum PlanExportFormat: string
{
    case Json = 'json';
    case Csv = 'csv';
    case Markdown = 'markdown';

    public function extension(): string
    {
        return match ($this) {
            self::Json => 'json',
            self::Csv => 'csv',
            self::Markdown => 'md',
        };
    }

    public function contentType(): string
    {
        return match ($this) {
            self::Json => 'application/json',
            self::Csv => 'text/csv; charset=utf-8',
            self::Markdown => 'text/markdown; charset=utf-8',
        };
    }
}
