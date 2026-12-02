<?php

namespace Modules\Community\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Community\Filament\Resources\TestimonialResource\Pages;
use Modules\Community\Models\Testimonial;

class TestimonialResource extends Resource
{
    public static function canViewAny(): bool
    {
        return \Modules\Core\Support\PanelAccess::allows('community');
    }

    protected static ?string $model = Testimonial::class;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-bottom-center-text';

    protected static ?string $navigationGroup = 'Communauté';

    protected static ?string $navigationLabel = 'Témoignages';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('author_name')
                ->label('Nom')
                ->required(),
            Forms\Components\TextInput::make('relation')
                ->label('Poste')
                ->placeholder('Ex. : Imam, Membre, Coordinateur…')
                ->maxLength(120)
                ->required(),
            Forms\Components\Textarea::make('content_i18n.fr')
                ->label('Témoignage (français)')
                ->rows(4)
                ->required(),
            Forms\Components\Textarea::make('content_i18n.en')
                ->label('Témoignage (anglais)')
                ->rows(4)
                ->required(),
            Forms\Components\Textarea::make('content_i18n.ar')
                ->label('Témoignage (arabe)')
                ->rows(4)
                ->required()
                ->extraInputAttributes(['dir' => 'rtl']),
            Forms\Components\Select::make('status')->options([
                'pending' => 'En attente',
                'approved' => 'Publié',
                'rejected' => 'Refusé',
            ])->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('author_name')->label('Nom'),
            Tables\Columns\TextColumn::make('relation')->label('Poste')->searchable(),
            Tables\Columns\TextColumn::make('status')->label('Statut')->badge(),
        ])->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTestimonials::route('/'),
            'create' => Pages\CreateTestimonial::route('/create'),
            'edit' => Pages\EditTestimonial::route('/{record}/edit'),
        ];
    }
}
