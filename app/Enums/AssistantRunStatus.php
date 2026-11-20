<?php

namespace App\Enums;

/**
 * One Claude API call. `refused` = the model declined; `skipped` = not sent (assistant off,
 * out of scope, sender is an employee, daily budget reached).
 */
enum AssistantRunStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refused = 'refused';
    case Skipped = 'skipped';

    public function isFinished(): bool
    {
        return ! in_array($this, [self::Queued, self::Running], true);
    }
}
