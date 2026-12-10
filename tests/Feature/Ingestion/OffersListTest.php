<?php

use App\Enums\ApplicationStatus;
use App\Enums\SourceType;
use App\Filament\Resources\Offers\Pages\ListOffers;
use App\Models\Offer;
use App\Models\Setting;
use App\Models\Source;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Filters and order of the offer list, on the fictional demonstration.
 * The browser tests check the screen itself (tests/Browser/OffersTest.php).
 */

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->create());
});

function offers(string ...$externalIds)
{
    return Offer::whereIn('external_id', $externalIds)->get();
}

it('sorts the offers by date, then by score', function () {
    Livewire::test(ListOffers::class)
        ->assertCanSeeTableRecords(Offer::query()->orderByRaw('COALESCE(published_at, first_seen_at) DESC')->orderByDesc('score')->orderByDesc('id')->get(), inOrder: true);
});

it('filters by verdict, "to analyse" included', function () {
    Offer::where('external_id', 'DEMO0002')->update(['verdict' => null]);

    Livewire::test(ListOffers::class)
        ->filterTable('verdict', ['no', 'pending'])
        ->assertCanSeeTableRecords(offers('DEMO0005', 'DEMO0006', 'DEMO0002'))
        ->assertCanNotSeeTableRecords(offers('DEMO0001', 'demo-li-57'));
});

it('filters by application status', function () {
    Livewire::test(ListOffers::class)
        ->filterTable('application_status', [ApplicationStatus::Sent->value])
        ->assertCountTableRecords(1);
});

it('filters by source, sightings included', function () {
    $linkedin = Source::ofType(SourceType::GmailLinkedin);

    Livewire::test(ListOffers::class)
        ->filterTable('source', (string) $linkedin->id)
        ->assertCanSeeTableRecords(offers('demo-li-57', 'DEMO0001'))
        ->assertCountTableRecords(2);
});

it('filters by period', function () {
    Livewire::test(ListOffers::class)
        ->filterTable('period', ['from' => now()->subDays(2)->toDateString(), 'until' => now()->subDay()->toDateString()])
        ->assertCanSeeTableRecords(offers('DEMO0002', 'demo-fw-12'))
        ->assertCanNotSeeTableRecords(offers('DEMO0001', 'DEMO0008'));
});

it('shows the old or recycled offers, with the thresholds of the settings', function () {
    Livewire::test(ListOffers::class)
        ->filterTable('recycled')
        ->assertCanSeeTableRecords(offers('DEMO0008'))
        ->assertCountTableRecords(1);

    Setting::put(Setting::RECYCLED_REPOSTS, 5);
    Setting::put(Setting::RECYCLED_DAYS, 80);

    Livewire::test(ListOffers::class)
        ->filterTable('recycled')
        ->assertCountTableRecords(0);
});

it('hides the discarded offers unless asked', function () {
    Offer::where('external_id', 'DEMO0005')->update(['archived_at' => now()]);

    Livewire::test(ListOffers::class)
        ->assertCanNotSeeTableRecords(offers('DEMO0005'))
        ->filterTable('archived', true)
        ->assertCanSeeTableRecords(offers('DEMO0005'))
        ->assertCountTableRecords(1)
        ->filterTable('archived', null)
        ->assertCountTableRecords(8);
});
