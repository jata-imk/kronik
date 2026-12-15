<?php

use Database\Seeders\E2ePoliticaOriginacionSeeder;
use Database\Seeders\E2eRecorridoSolicitudSeeder;
use Database\Seeders\E2eSicResumenSeeder;
use Database\Seeders\E2eTableroSeeder;

test('los seeders del navegador rechazan el entorno testing sin escribir fixtures ni dominio', function (string $seeder) {
    expect(app()->environment('testing'))->toBeTrue();
    $users = \App\Models\User::count();
    $activities = \Illuminate\Support\Facades\DB::table('activity_log')->count();

    expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class);

    expect(\App\Models\User::count())->toBe($users)
        ->and(\Illuminate\Support\Facades\DB::table('activity_log')->count())->toBe($activities);
})->with([E2ePoliticaOriginacionSeeder::class, E2eRecorridoSolicitudSeeder::class, E2eSicResumenSeeder::class, E2eTableroSeeder::class]);
