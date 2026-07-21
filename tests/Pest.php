<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Los tests de Feature corren sobre el framework completo (DB, auth, HTTP) y
| refrescan la base en cada test. La base de test es SQLite en memoria
| (ver phpunit.xml), asi que RefreshDatabase es barato.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Unit');
