<?php

namespace App\Modules\Incidents;

use RuntimeException;

class IncidentRuleException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly ?string $incidentId = null,
    ) {
        parent::__construct($reason);
    }
}
