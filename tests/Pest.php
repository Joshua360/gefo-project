<?php

use Tests\TestCase;

/*
| Pest runs both kinds of tests: Pest files like the ones below, and the
| PHPUnit classes already in tests/Feature. Pest feature tests boot Laravel
| through Tests\TestCase. Unit tests run without the framework.
| Tests that write to the database opt in with uses(RefreshDatabase::class).
*/

pest()->extend(TestCase::class)->in('Feature');
