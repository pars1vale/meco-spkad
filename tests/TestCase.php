<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pengaman: RefreshDatabase mengosongkan database. Hanya boleh database khusus pengujian.
        $db = config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with((string) $db, '_phpunit')) {
            $this->fail("Pengujian dihentikan: database '$db' bukan database pengujian (*_phpunit). Periksa phpunit.xml.");
        }
    }
}
