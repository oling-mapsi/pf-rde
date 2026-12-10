<?php

declare(strict_types=1);

namespace App\Application\Common\Service;

final readonly class FormSubmissionClaim
{
    public function __construct(
        public bool $acquired,
        public bool $completed,
        public ?string $resultReference = null,
    ) {
    }
}
