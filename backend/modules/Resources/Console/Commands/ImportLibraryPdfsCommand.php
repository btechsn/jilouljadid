<?php

declare(strict_types=1);

namespace Modules\Resources\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Resources\Models\LibraryResource;
use Symfony\Component\Finder\Finder;

/**
 * Importe les PDF déposés dans le dossier inbox (hors limite navigateur / chat).
 *
 * Dépôt hôte : /var/www/jilouljadid/inbox/library
 * Conteneur  : /var/www/backend/storage/app/library-inbox
 */
class ImportLibraryPdfsCommand extends Command
{
    protected $signature = 'resources:import-library-pdfs
        {--path= : Dossier source (défaut : storage/app/library-inbox)}
        {--author= : Auteur commun}
        {--tradition=baye_niasse : baye_niasse|sunnite}
        {--language=ar : Code langue du document}
        {--dry-run : Lister sans importer}
        {--keep : Garder les fichiers dans l’inbox après import}';

    protected $description = 'Importe les PDF volumineux depuis le dossier inbox vers la bibliothèque';

    public function handle(): int
    {
        $path = $this->option('path') ?: storage_path('app/library-inbox');
        $tradition = (string) $this->option('tradition');
        $author = trim((string) $this->option('author'));
        $language = (string) $this->option('language');
        $dryRun = (bool) $this->option('dry-run');
        $keep = (bool) $this->option('keep');

        if (! in_array($tradition, ['baye_niasse', 'sunnite'], true)) {
            $this->error('Tradition invalide (baye_niasse|sunnite).');

            return self::FAILURE;
        }

        if (! is_dir($path)) {
            if (! mkdir($path, 0775, true) && ! is_dir($path)) {
                $this->error("Impossible de créer le dossier : {$path}");

                return self::FAILURE;
            }
            $this->warn("Dossier inbox créé (vide) : {$path}");
            $this->line('Déposez vos PDF puis relancez la commande.');

            return self::SUCCESS;
        }

        $finder = Finder::create()
            ->files()
            ->in($path)
            ->depth('== 0')
            ->name('/\.pdf$/i')
            ->sortByName();

        $files = iterator_to_array($finder, false);

        if ($files === []) {
            $this->warn("Aucun PDF dans {$path}");
            $this->line('Déposez les fichiers (SFTP / SCP) puis relancez.');

            return self::SUCCESS;
        }

        $created = 0;
        $skipped = 0;

        foreach ($files as $file) {
            $original = $file->getFilename();
            $base = pathinfo($original, PATHINFO_FILENAME);
            $slug = Str::slug(Str::ascii($base)) ?: 'livre-'.Str::lower(Str::random(8));
            $title = trim(str_replace(['_', '-'], ' ', $base)) ?: $slug;
            $sizeMb = round($file->getSize() / 1048576, 1);

            $existing = LibraryResource::withTrashed()->where('slug', $slug)->first();
            if ($existing) {
                $this->line("— skip  {$original} ({$sizeMb} Mo) → slug déjà pris : {$slug}");
                $skipped++;

                continue;
            }

            if ($dryRun) {
                $this->info("· dry   {$original} ({$sizeMb} Mo) → {$slug}");
                $created++;

                continue;
            }

            $ulid = (string) Str::ulid();
            $relative = 'library/'.$ulid.'.pdf';
            $absoluteTarget = Storage::disk('public')->path($relative);
            $targetDir = dirname($absoluteTarget);

            if (! is_dir($targetDir) && ! mkdir($targetDir, 0775, true) && ! is_dir($targetDir)) {
                $this->error("Impossible d’écrire dans {$targetDir}");

                return self::FAILURE;
            }

            if (! copy($file->getRealPath(), $absoluteTarget)) {
                $this->error("Échec copie : {$original}");

                return self::FAILURE;
            }

            @chmod($absoluteTarget, 0664);

            LibraryResource::query()->create([
                'slug' => $slug,
                'title_i18n' => [
                    'fr' => $title,
                    'en' => $title,
                    'ar' => $title,
                ],
                'description_i18n' => [
                    'fr' => '',
                    'en' => '',
                    'ar' => '',
                ],
                'author' => $author !== '' ? $author : null,
                'tradition' => $tradition,
                'kind' => 'pdf',
                'language' => $language,
                'file_path' => $relative,
                'file_size_bytes' => $file->getSize(),
                'is_public' => true,
                'display_order' => 0,
                'download_count' => 0,
            ]);

            if (! $keep) {
                @unlink($file->getRealPath());
            }

            $this->info("✓ import {$original} ({$sizeMb} Mo) → {$slug}");
            $created++;
        }

        $this->newLine();
        $this->line(($dryRun ? 'À importer' : 'Importés')." : {$created} — ignorés : {$skipped}");

        if (! $dryRun && $created > 0) {
            $this->comment('Complétez titres / descriptions / couvertures dans le BO → Bibliothèque.');
        }

        return self::SUCCESS;
    }
}
