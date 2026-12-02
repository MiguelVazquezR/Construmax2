<?php

namespace App\Services\Payroll\Exceptions;

use Exception;

/**
 * The requested punch does not follow the daily attendance sequence.
 *
 * The identified collaborator travels with the exception so every client can
 * show a "this is you" block in the rejection dialog without an extra request.
 */
class AttendancePunchNotAllowedException extends Exception
{
    /**
     * @param  array<int, array{
     *     type: string,
     *     label: string,
     *     allowed: bool,
     *     reason: string|null,
     *     last_registered_at: string|null
     * }>  $options
     * @param  string|null  $userName  Name of the collaborator being rejected, when known.
     * @param  string|null  $employeeNumber  Employee number of that collaborator, when known.
     */
    public function __construct(
        public readonly string $punchType,
        string $message,
        public readonly ?string $lastRegisteredAt = null,
        public readonly array $options = [],
        public readonly ?string $userName = null,
        public readonly ?string $employeeNumber = null,
    ) {
        parent::__construct($message);
    }
}
