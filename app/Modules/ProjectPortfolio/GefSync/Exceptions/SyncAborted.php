<?php

namespace App\Modules\ProjectPortfolio\GefSync\Exceptions;

/** The run found something too suspicious to apply, such as many projects leaving at once. */
final class SyncAborted extends GefSyncException {}
