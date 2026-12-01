<?php

namespace App\Exceptions;

use DomainException;

/**
 * Thrown when a domain/business rule prevents completing an action.
 * Rendered cleanly to the user as a friendly Arabic warning/error without triggering a 500 screen.
 */
class BusinessRuleException extends DomainException
{
    public function __construct(
        string $message,
        public readonly string $title = 'تنبيه قاعدة عمل',
        public readonly int $status = 422,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message, $status);
    }
}
