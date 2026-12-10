<?php

namespace App\Filament\Resources\CvVersions;

use App\Filament\Resources\CvVersions\Pages\CreateCvVersion;
use App\Filament\Resources\CvVersions\Pages\EditCvVersion;
use App\Filament\Resources\CvVersions\Pages\ListCvVersions;
use App\Filament\Resources\CvVersions\Schemas\CvVersionForm;
use App\Filament\Resources\CvVersions\Tables\CvVersionsTable;
use App\Models\CvVersion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Master profile: CV versions. The PDF files stay in storage/app/private, outside Git.
 */
class CvVersionResource extends Resource
{
    protected static ?string $model = CvVersion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Profil maître';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Versions du CV';

    protected static ?string $modelLabel = 'version du CV';

    protected static ?string $pluralModelLabel = 'versions du CV';

    protected static ?string $breadcrumb = 'Versions du CV';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return CvVersionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CvVersionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCvVersions::route('/'),
            'create' => CreateCvVersion::route('/create'),
            'edit' => EditCvVersion::route('/{record}/edit'),
        ];
    }
}
