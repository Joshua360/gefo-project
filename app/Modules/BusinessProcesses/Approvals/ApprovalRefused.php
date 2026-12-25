<?php

namespace App\Modules\BusinessProcesses\Approvals;

use RuntimeException;

/** Approvals refused a step, and changed nothing. The message says why, for staff to read. */
final class ApprovalRefused extends RuntimeException {}
