<?php

namespace App\Modules\IdentityAdministration\Users;

use RuntimeException;

/**
 * A change to someone's account that the rules don't allow. The message is
 * written for the super admin and shown on the Users screen.
 */
final class StaffManagementRefused extends RuntimeException {}
