<?php

use App\Filament\Resources\Applications\Pages\ListApplications;
use App\Models\User;
use App\Tracking\DemarchesExport;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Server side of "Candidatures" (decisions 0070 and 0071): the CSV file
 * downloaded by "Exporter les démarches", with or without a period.
 */

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-12-10 09:00'));
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create());
});

it('downloads every démarche as a CSV file', function () {
    Livewire::test(ListApplications::class)
        ->callAction('exportDemarches', data: ['from' => null, 'to' => null])
        ->assertFileDownloaded('demarches-2026-12-10.csv', app(DemarchesExport::class)->csv(), 'text/csv; charset=UTF-8');
});

it('downloads the démarches of a period', function () {
    Livewire::test(ListApplications::class)
        ->callAction('exportDemarches', data: ['from' => '2026-11-01', 'to' => '2026-11-30'])
        ->assertFileDownloaded('demarches-2026-12-10.csv', "\u{FEFF}Date;Entreprise;Poste;Lien;Source;Statut\r\n28/11/2026;\"Glycine Conseil\";\"Chef de projet technique web\";https://offres.example.com/glycine-conseil/chef-de-projet;\"Saisie manuelle\";Envoyée\r\n");
});
