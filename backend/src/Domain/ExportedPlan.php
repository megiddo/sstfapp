<?php

declare(strict_types=1);

namespace Sstf\Api\Domain;

final readonly class ExportedPlan
{
    public function __construct(
        public string $bytes,
        public string $filename,
        public string $contentType,
    ) {
    }
}
