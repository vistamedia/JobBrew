<?php

namespace App\Filament\Resources\ProfileRevisions;

use App\Filament\Resources\ProfileRevisions\Pages\ListProfileRevisions;
use App\Filament\Resources\ProfileRevisions\Pages\ViewProfileRevision;
use App\Filament\Resources\ProfileRevisions\Schemas\ProfileRevisionInfolist;
use App\Filament\Resources\ProfileRevisions\Tables\ProfileRevisionsTable;
use App\Models\ProfileRevision;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * History of the master profile: read-only, with a restore action (decision 0029).
 */
class ProfileRevisionResource extends Resource
{
    protected static ?string $model = ProfileRevision::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Profil maître';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Historique';

    protected static ?string $modelLabel = 'version précédente';

    protected static ?string $pluralModelLabel = 'historique du profil';

    protected static ?string $breadcrumb = 'Historique du profil';

    protected static ?string $slug = 'historique-du-profil';

    public static function infolist(Schema $schema): Schema
    {
        return ProfileRevisionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProfileRevisionsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProfileRevisions::route('/'),
            'view' => ViewProfileRevision::route('/{record}'),
        ];
    }
}
