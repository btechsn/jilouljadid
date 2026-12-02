<?php

namespace Modules\Dahira\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Core\Enums\OrganizationType;
use Modules\Core\Models\Organization;
use Modules\Dahira\Filament\Concerns\ScopesToDahira;
use Modules\Dahira\Filament\Resources\DahiraGroupResource\Pages;
use Modules\Dahira\Models\DahiraGroup;
use Modules\Dahira\Services\DahiraAccess;

class DahiraGroupResource extends Resource
{
    use ScopesToDahira;

    public static function canViewAny(): bool
    {
        return \Modules\Core\Support\PanelAccess::allows('dahira_office');
    }

    protected static function officerRoles(): array
    {
        return DahiraAccess::OFFICER_ROLES;
    }

    protected static function dahiraScope(): string
    {
        return 'organization';
    }

    protected static ?string $model = DahiraGroup::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationGroup = 'Sections';

    protected static ?string $navigationLabel = 'Sections';

    protected static ?string $modelLabel = 'section';

    protected static ?string $pluralModelLabel = 'Sections';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('organization_id')
                ->label('Organisation')
                ->options(fn () => Organization::query()->where('type', OrganizationType::DAHIRA)->pluck('slug', 'id'))
                ->searchable()
                ->required(),
            Forms\Components\TextInput::make('name_i18n.fr')->label('Nom (français)')->required(),
            Forms\Components\TextInput::make('name_i18n.en')->label('Nom (anglais)'),
            Forms\Components\TextInput::make('name_i18n.ar')->label('Nom (arabe)'),
            Forms\Components\Textarea::make('description_i18n.fr')->label('Description'),
            Forms\Components\DatePicker::make('founded_on')->label('Fondé le'),
            Forms\Components\TextInput::make('meeting_weekday')
                ->label('Jour de réunion')
                ->numeric()
                ->minValue(0)
                ->maxValue(6)
                ->helperText('0 = dimanche, 5 = vendredi'),
            Forms\Components\TextInput::make('location')->label('Lieu'),
            Forms\Components\Toggle::make('is_active')->label('Actif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('name_i18n.fr')->label('Nom')->searchable(),
            Tables\Columns\TextColumn::make('organization.slug')->label('Organisation'),
            Tables\Columns\TextColumn::make('location')->label('Lieu'),
            Tables\Columns\TextColumn::make('members_count')
                ->label('Membres')
                ->getStateUsing(fn (DahiraGroup $record): int => \Modules\Core\Models\Membership::query()
                    ->where('organization_id', $record->organization_id)
                    ->where('status', 'active')
                    ->count())
                ->badge()
                ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray'),
            Tables\Columns\IconColumn::make('is_active')->label('Actif')->boolean(),
        ])->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDahiraGroups::route('/'),
            'create' => Pages\CreateDahiraGroup::route('/create'),
            'edit' => Pages\EditDahiraGroup::route('/{record}/edit'),
        ];
    }
}
