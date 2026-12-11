<?php

namespace App\Providers;

use App\Ai\AiClients;
use App\Ingestion\Geo\Communes;
use App\Models\CvVersion;
use App\Models\Experience;
use App\Models\ProfileSetting;
use App\Models\Skill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The communes dataset is read once per process (decision 0039).
        $this->app->singleton(Communes::class, fn (): Communes => new Communes(
            database_path('data/geo/communes.csv.gz'),
            database_path('data/geo/regions.csv'),
            database_path('data/geo/arrondissements.csv'),
        ));

        // One set of AI clients per process, so the tests can put fake clients in place (decision 0057).
        $this->app->singleton(AiClients::class);
    }

    public function boot(): void
    {
        // Short, stable names in profile_revisions.subject_type instead of class names.
        Relation::morphMap([
            'skill' => Skill::class,
            'experience' => Experience::class,
            'profile_setting' => ProfileSetting::class,
            'cv_version' => CvVersion::class,
        ]);

        // Catch lazy loading and silently discarded attributes while developing and testing.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
