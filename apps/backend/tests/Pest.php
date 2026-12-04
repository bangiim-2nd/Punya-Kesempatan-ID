<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Test Feature memakai MySQL 8 (bukajalan_test) — bukan SQLite — karena aturan
| kuota atomik (AC04) bergantung pada row lock InnoDB. Lihat phpunit.xml.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');
