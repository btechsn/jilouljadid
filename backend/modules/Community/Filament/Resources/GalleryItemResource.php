<?php

namespace Modules\Community\Filament\Resources;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Modules\Community\Filament\Resources\GalleryItemResource\Pages;
use Modules\Community\Models\GalleryItem;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\User;

class GalleryItemResource extends Resource
{
    public static function canViewAny(): bool
    {
        return \Modules\Core\Support\PanelAccess::allows('community');
    }

    protected static ?string $model = GalleryItem::class;

    protected static ?string $navigationIcon = 'heroicon-o-photo';

    protected static ?string $navigationGroup = 'Communauté';

    protected static ?string $navigationLabel = 'Médiathèque';

    protected static ?string $modelLabel = 'média';

    protected static ?string $pluralModelLabel = 'Médiathèque';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('kind')
                ->label('Type')
                ->options([
                    'photo' => 'Photo',
                    'video' => 'Vidéo',
                    'playlist' => 'Playlist YouTube',
                ])
                ->required()
                ->live(),
            Forms\Components\TextInput::make('event_name')
                ->label(fn (Get $get): string => $get('kind') === 'playlist' ? 'Titre de la playlist' : 'Événement')
                ->required(),
            Forms\Components\Select::make('student_id')
                ->label('Élève identifiable sur ce média')
                ->helperText('Facultatif. À renseigner seulement si un élève précis est reconnaissable : son consentement « photo en galerie » devient alors nécessaire pour publier.')
                ->options(fn (): array => User::query()
                    ->orderBy('last_name')->orderBy('first_name')->limit(200)->get()
                    ->mapWithKeys(fn (User $u): array => [$u->getKey() => self::personLabel($u)])->all())
                ->searchable()
                ->preload()
                ->live(),
            Forms\Components\FileUpload::make('media_path')
                ->label('Fichier')
                ->disk('public')
                ->directory('gallery')
                ->visibility('public')
                ->visible(fn (Get $get): bool => $get('kind') !== 'playlist')
                ->acceptedFileTypes(fn (Get $get): array => $get('kind') === 'video'
                    ? ['video/mp4', 'video/webm', 'video/ogg', 'video/quicktime', 'video/x-m4v']
                    : ['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                ->maxSize(fn (Get $get): int => $get('kind') === 'video' ? 102400 : 10240)
                ->required(fn (Get $get): bool => $get('kind') !== 'playlist' && blank($get('media_url')))
                ->helperText(fn (Get $get): string => $get('kind') === 'video'
                    ? 'MP4, WEBM ou MOV, 100 Mo maximum. Inutile si vous collez un lien.'
                    : 'JPG, PNG, WEBP ou GIF, 10 Mo maximum. Inutile si vous collez un lien.'),
            Forms\Components\FileUpload::make('thumbnail_path')
                ->label('Vignette (fichier)')
                ->disk('public')
                ->directory('gallery/thumbnails')
                ->visibility('public')
                ->image()
                ->maxSize(5120)
                ->helperText('Facultatif. Prioritaire sur le lien vignette. Utile pour une vidéo ou une playlist.'),
            Forms\Components\TextInput::make('media_url')
                ->label(fn (Get $get): string => $get('kind') === 'playlist' ? 'Lien de la playlist YouTube' : 'Lien du média')
                ->url()
                ->maxLength(2048)
                ->required(fn (Get $get): bool => $get('kind') === 'playlist' || blank($get('media_path')))
                ->helperText(fn (Get $get): string => $get('kind') === 'playlist'
                    ? 'Exemple : https://www.youtube.com/playlist?list=PLxxxx'
                    : 'Collez une adresse si vous ne téléversez pas de fichier. Le fichier est utilisé en priorité.'),
            Forms\Components\TextInput::make('thumbnail_url')
                ->label('Lien de la vignette')
                ->maxLength(2048)
                ->nullable()
                ->rule(static function () {
                    return static function (string $attribute, mixed $value, \Closure $fail): void {
                        if ($value === null || $value === '') {
                            return;
                        }
                        $value = trim((string) $value);
                        if (str_starts_with($value, '/')) {
                            return;
                        }
                        if (filter_var($value, FILTER_VALIDATE_URL)) {
                            return;
                        }
                        $fail('Le lien de vignette doit être une URL (https://…) ou un chemin local (/brand/…).');
                    };
                })
                ->dehydrated(fn (?string $state): bool => filled(trim((string) $state)))
                ->helperText('Facultatif. Laissez vide si vous uploadez une vignette fichier. Les chemins /brand/… sont acceptés.'),
            Forms\Components\Textarea::make('caption_i18n.fr')
                ->label('Description (français)')
                ->rows(3)
                ->columnSpanFull(),
            Forms\Components\Textarea::make('caption_i18n.en')
                ->label('Description (anglais)')
                ->rows(2),
            Forms\Components\Textarea::make('caption_i18n.ar')
                ->label('Description (arabe)')
                ->rows(2),
            Forms\Components\DatePicker::make('taken_on')->label('Date'),
            Forms\Components\Toggle::make('is_public')
                ->label('Visible sur le site')
                ->helperText(fn (Get $get): string => self::consentHelperText($get('student_id'))),
        ]);
    }

    /**
     * Verrou technique (cahier des charges §8.3, point 1) : si un élève est
     * associé au média et qu'il n'a pas de consentement « photo en
     * galerie » enregistré, la publication est refusée quoi qu'il arrive.
     */
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function sanitizeMediaFields(array $data): array
    {
        foreach (['thumbnail_url', 'media_url', 'thumbnail_path', 'media_path'] as $key) {
            if (array_key_exists($key, $data) && is_string($data[$key]) && trim($data[$key]) === '') {
                $data[$key] = null;
            }
        }

        if (isset($data['thumbnail_url']) && is_string($data['thumbnail_url'])) {
            $data['thumbnail_url'] = trim($data['thumbnail_url']);
            if ($data['thumbnail_url'] === '') {
                $data['thumbnail_url'] = null;
            }
        }

        return $data;
    }

    public static function enforceConsent(array $data): array
    {
        $data = self::sanitizeMediaFields($data);

        if (!($data['is_public'] ?? false) || blank($data['student_id'] ?? null)) {
            return $data;
        }

        $student = User::find($data['student_id']);

        $allowed = $student && $student->hasConsent('gallery_image');

        if (!$allowed) {
            $data['is_public'] = false;
            Notification::make()
                ->title('Publication refusée')
                ->body('Le consentement « photo en galerie » n\'est pas enregistré pour cet élève. Le média reste masqué du site.')
                ->warning()
                ->send();
        }

        AuditLog::log(
            $allowed ? 'gallery.published' : 'gallery.publication_refused',
            $student,
            context: ['student_id' => $data['student_id']],
        );

        return $data;
    }

    public static function consentHelperText(?string $studentId): string
    {
        if (blank($studentId)) {
            return 'Ne publier une photo d\'élève qu\'avec l\'autorisation du tuteur.';
        }

        $student = User::find($studentId);

        return $student && $student->hasConsent('gallery_image')
            ? 'Consentement enregistré : la publication est possible.'
            : 'Aucun consentement enregistré pour cet élève (Conformité & RGPD → Élèves mineurs). La publication sera automatiquement refusée.';
    }

    public static function personLabel(User $user): string
    {
        $name = $user->fullName();

        return $name !== '' ? $name : ($user->email ?: (string) $user->phone);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('kind')
                ->label('Type')
                ->badge()
                ->formatStateUsing(fn (?string $state): string => match ($state) {
                    'video' => 'Vidéo',
                    'playlist' => 'Playlist',
                    default => 'Photo',
                }),
            Tables\Columns\TextColumn::make('event_name')->label('Événement')->searchable(),
            Tables\Columns\TextColumn::make('caption_i18n.fr')->label('Légende'),
            Tables\Columns\TextColumn::make('student.first_name')
                ->label('Élève')
                ->formatStateUsing(fn (mixed $state, GalleryItem $record): string => $record->student ? self::personLabel($record->student) : '—'),
            Tables\Columns\IconColumn::make('is_public')->label('Visible')->boolean(),
            Tables\Columns\TextColumn::make('taken_on')->label('Date')->date(),
        ])->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGalleryItems::route('/'),
            'create' => Pages\CreateGalleryItem::route('/create'),
            'edit' => Pages\EditGalleryItem::route('/{record}/edit'),
        ];
    }
}
