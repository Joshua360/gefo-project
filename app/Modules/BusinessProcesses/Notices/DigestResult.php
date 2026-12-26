<?php

namespace App\Modules\BusinessProcesses\Notices;

/** What one run of the approvers' digest did. */
final class DigestResult
{
    public bool $workingDay = true;

    public int $sent = 0;

    public int $hadItAlready = 0;

    public int $nothingWaiting = 0;

    public static function notAWorkingDay(): self
    {
        $result = new self;
        $result->workingDay = false;

        return $result;
    }
}
