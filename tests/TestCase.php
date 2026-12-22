<?php

namespace Tests;

use App\Support\Training;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Trainingsmodus ist statisch; jeder Test beginnt ohne Filter
        Training::set(null);
    }
}
