<?php

/**
 * Import catalogue bibliothèque depuis inbox/library avec titres, auteurs et ordre.
 * Usage: docker compose exec -T app php /var/www/scripts/import-library-catalog.php
 * (monté via bind host scripts → à placer dans le conteneur ou exécuter via php artisan tinker-like bootstrap)
 */

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Resources\Models\LibraryResource;

require __DIR__.'/../backend/vendor/autoload.php';
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$inbox = storage_path('app/library-inbox');
$keep = true; // ne pas supprimer les PDF de l'inbox

/** @return string|null chemin absolu du fichier inbox (match flexible) */
$find = static function (string $needle) use ($inbox): ?string {
    foreach (scandir($inbox) ?: [] as $name) {
        if ($name === '.' || $name === '..' || ! str_ends_with(strtolower($name), '.pdf')) {
            continue;
        }
        if ($name === $needle || str_contains($name, $needle)) {
            return $inbox.'/'.$name;
        }
    }

    return null;
};

$importOne = static function (
    string $sourcePath,
    string $slug,
    array $titles,
    ?string $author,
    int $order,
    string $tradition = 'baye_niasse',
    string $language = 'ar',
    array $descriptions = ['fr' => '', 'en' => '', 'ar' => ''],
) use ($keep): string {
    if (! is_file($sourcePath)) {
        return "MISSING {$sourcePath}";
    }

    $existing = LibraryResource::withTrashed()->where('slug', $slug)->first();
    if ($existing) {
        return "SKIP slug={$slug} (déjà en base)";
    }

    $ulid = (string) Str::ulid();
    $relative = 'library/'.$ulid.'.pdf';
    $target = Storage::disk('public')->path($relative);
    $dir = dirname($target);
    if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
        return "ERR mkdir {$dir}";
    }
    if (! copy($sourcePath, $target)) {
        return "ERR copy {$sourcePath}";
    }
    @chmod($target, 0664);

    LibraryResource::query()->create([
        'slug' => $slug,
        'title_i18n' => $titles,
        'description_i18n' => $descriptions,
        'author' => $author,
        'tradition' => $tradition,
        'kind' => 'pdf',
        'language' => $language,
        'file_path' => $relative,
        'file_size_bytes' => filesize($sourcePath) ?: null,
        'is_public' => true,
        'display_order' => $order,
        'download_count' => 0,
    ]);

    if (! $keep) {
        @unlink($sourcePath);
    }

    return "OK {$slug} ← ".basename($sourcePath)." (order={$order})";
};

$attachToExisting = static function (string $slug, string $sourcePath): string {
    $item = LibraryResource::withTrashed()->where('slug', $slug)->first();
    if (! $item) {
        return "ATTACH-MISS slug={$slug}";
    }
    if (! is_file($sourcePath)) {
        return "ATTACH-MISS file=".basename($sourcePath);
    }
    if ($item->file_path) {
        return "ATTACH-SKIP {$slug} (fichier déjà présent)";
    }

    $ulid = (string) Str::ulid();
    $relative = 'library/'.$ulid.'.pdf';
    $target = Storage::disk('public')->path($relative);
    $dir = dirname($target);
    if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
        return "ERR mkdir {$dir}";
    }
    if (! copy($sourcePath, $target)) {
        return "ERR copy";
    }
    @chmod($target, 0664);
    $item->file_path = $relative;
    $item->file_size_bytes = filesize($sourcePath) ?: null;
    $item->save();

    return "ATTACHED {$slug} ← ".basename($sourcePath);
};

$t = static function (string $fr, ?string $ar = null, ?string $en = null): array {
    return [
        'fr' => $fr,
        'en' => $en ?? $fr,
        'ar' => $ar ?? $fr,
    ];
};

$results = [];

// Attacher Kashif al-Ilbas manquant
$kashif = $find('FCCEE484697E8657.pdf');
if ($kashif) {
    $results[] = $attachToExisting('kashif-ilbas', $kashif);
    LibraryResource::where('slug', 'kashif-ilbas')->update([
        'author' => 'Cheikh Ibrahim Niasse',
        'display_order' => 3,
        'title_i18n' => [
            'fr' => 'Kāshif al-Ilbās',
            'en' => 'Kashif al-Ilbas',
            'ar' => 'كاشف الإلباس عن فيضة الختم أبي العباس',
        ],
    ]);
}

// ——— Série في رياض التفسير (tomes 1→6) ———
$tafsir = [
    ['D795A1EEEC523AF7.pdf', 'fi-riyad-al-tafsir-1', 10, '1', 'الأول'],
    ['A94BC364A187AC82.pdf', 'fi-riyad-al-tafsir-2', 11, '2', 'الثاني'],
    ['ADEBD1F373F17876.pdf', 'fi-riyad-al-tafsir-3', 12, '3', 'الثالث'],
    ['9E56293E49BCFFF0.pdf', 'fi-riyad-al-tafsir-4', 13, '4', 'الرابع'],
    ['A27AF3EAB9174434.pdf', 'fi-riyad-al-tafsir-5', 14, '5', 'الخامس'],
    ['E27774ED3C2E16DB.pdf', 'fi-riyad-al-tafsir-6', 15, '6', 'السادس'],
];
foreach ($tafsir as [$file, $slug, $order, $n, $arN]) {
    $path = $find($file);
    if (! $path) {
        $results[] = "MISS {$file}";
        continue;
    }
    $results[] = $importOne(
        $path,
        $slug,
        $t(
            "Fī Riyāḍ al-Tafsīr — tome {$n}",
            "في رياض التفسير للقرآن الكريم — الجزء {$arN}",
            "Fi Riyad al-Tafsir — volume {$n}"
        ),
        'Cheikh Ibrahim Niasse',
        $order,
        'baye_niasse',
        'ar',
        $t(
            'Tafsīr du Coran par Cheikh Ibrahim Niasse (Kaolack, 1383 H). Compilation : Muhammad b. Abd Allah al-Tijani.',
            'تفسير مولانا الشيخ إبراهيم نياس الكولخي، مدينة كولخ عام ١٣٨٣ هـ.',
            'Quranic exegesis by Shaykh Ibrahim Niasse (Kaolack, 1383 AH).'
        )
    );
}

// ——— موسوعة الآثار النثرية (axes présents) ———
$encyclopedia = [
    // file needle, slug, order, title_fr, title_ar, axis label
    ['المحول', 'mawsuat-athar-1-asanid', 20,
        'Encyclopédie des œuvres en prose — Axe 1 : les chaînes (al-Asānīd)',
        'موسوعة الآثار النثرية — المحور الأول : الأسانيد'],
    ['الفردية', 'mawsuat-athar-2-rasail-fardiya', 21,
        'Encyclopédie des œuvres en prose — Axe 2 : lettres individuelles',
        'موسوعة الآثار النثرية — المحور الثاني : الرسائل الفردية'],
    ['الجماعية', 'mawsuat-athar-3-rasail-jamaia', 22,
        'Encyclopédie des œuvres en prose — Axe 3 : lettres collectives',
        'موسوعة الآثار النثرية — المحور الثالث : الرسائل الجماعية'],
    ['الخامس', 'mawsuat-athar-5-fatawa', 23,
        'Encyclopédie des œuvres en prose — Axe 5 : fatwas et réponses',
        'موسوعة الآثار النثرية — المحور الخامس : الفتاوى والأجوبة'],
    ['السادس', 'mawsuat-athar-6-adhkar', 24,
        'Encyclopédie des œuvres en prose — Axe 6 : adhkār, protections et ruqya',
        'موسوعة الآثار النثرية — المحور السادس : الأذكار والتحاصين والرقى'],
    ['السابع', 'mawsuat-athar-7-faaliyat', 25,
        'Encyclopédie des œuvres en prose — Axe 7 : activités extérieures',
        'موسوعة الآثار النثرية — المحور السابع : من فعالياته الخارجية'],
    ['لفات', 'mawsuat-athar-8-muallafat-1', 26,
        'Encyclopédie des œuvres en prose — Axe 8 : de ses ouvrages (tome 1)',
        'موسوعة الآثار النثرية — المحور الثامن : من مؤلفاته (الجزء الأول)'],
    ['التاسع', 'mawsuat-athar-9-durar', 27,
        'Encyclopédie des œuvres en prose — Axe 9 : perles et raretés',
        'موسوعة الآثار النثرية — المحور التاسع : درر ونوادر'],
];

foreach ($encyclopedia as [$needle, $slug, $order, $fr, $ar]) {
    $path = $find($needle);
    if (! $path) {
        $results[] = "MISS encyclopédie needle={$needle}";
        continue;
    }
    $results[] = $importOne(
        $path,
        $slug,
        $t($fr, $ar, $fr),
        'Cheikh Ibrahim Niasse (compil. Muhammad b. Abd Allah al-Tijani)',
        $order,
        'baye_niasse',
        'ar',
        $t(
            'Volume de la Mawsūʿat al-Āthār al-Nathriyya (œuvres en prose de Cheikh Ibrahim Niasse).',
            'من موسوعة الآثار النثرية لصاحب الفيضة التجانية، جمع وترتيب الشيخ محمد بن الشيخ عبد الله التجاني.',
            'Volume from the Encyclopedia of Prose Works of Shaykh Ibrahim Niasse.'
        )
    );
}

// ——— Autres ouvrages ———
$others = [
    [
        'الكنز', 'al-kanz-al-masun', 30,
        'Al-Kanz al-Maṣūn wa al-Luʾluʾ al-Maknūn',
        'الكنز المصون واللؤلؤ المكنون',
        'Cheikh Ibrahim Niasse (suivi : Hassan Cissé)',
        'Trésor spirituel ; suivi de Kanz al-Awliyāʾ (Sheikh Hassan Cissé). 4e édition.',
    ],
    [
        'اتحاف', 'ithaf-al-sami', 31,
        'Ithāf al-Sāmiʿ wa al-Rāwī — réponses et fatwas',
        'إتحاف السامع والراوي ببعض أجوبة الشيخ والفتاوى',
        'Cheikh Ibrahim Niasse (compil. Tijani Cissé)',
        'Recueil de réponses et fatwas de Cheikh Ibrahim Niasse, réuni par Sheikh Tijani Cissé.',
    ],
    [
        'سعادة', 'saadat-al-anam', 32,
        'Saʿādat al-Anām — paroles de Cheikh al-Islam',
        'سعادة الأنام بأقوال شيخ الإسلام',
        'Cheikh Ibrahim Niasse (compil. Tijani Ali Cissé)',
        'Discours de Mawlid, écrits et réponses de Cheikh Ibrahim Niasse, réunis par Sheikh Tijani Ali Cissé.',
    ],
    [
        '790D2DB7CB7EE904.pdf', 'dua-khatm-al-quran', 33,
        'Duʿāʾ khatm al-Qurʾān al-Karīm',
        'دعاء ختم القرآن الكريم',
        'Cheikh Ibrahim Niasse',
        'Invocation de clôture du Coran — édition spéciale pour Sheikh Muhammad al-Amin Ibrahim Niasse.',
    ],
    [
        'هذه_', 'qasaid-abyat-baye', 34,
        'Poèmes et vers récités par Cheikh Ibrahim Niasse',
        'هذه القصائد والأبيات التي كان يقرؤها صاحب الفيضة',
        'Cheikh Ibrahim Niasse',
        'Poèmes récités au début de Rabīʿ al-Nabawī après la wazīfa (édition Sheikh Muhammad al-Amin Ibrahim Niasse).',
    ],
    [
        'مرام', 'maram-al-nukhab', 35,
        'Marām al-Nukhab fī taʾṣīl rūḥ al-adab',
        'مرام النخب في تأصيل روح الأدب',
        'Sheikh Muhammad b. Abd Allah al-Tijani',
        'Ouvrage sur la connaissance de Cheikh Ibrahim et de sa Fayda.',
    ],
    [
        'جواهر المعاني', 'jawahir-al-maani', 36,
        'Jawāhir al-Maʿānī wa Bulūgh al-Amānī',
        'جواهر المعاني وبلوغ الأماني في فيض سيدي أبي العباس التجاني',
        'Ali Harazim al-Fasi',
        'Classique tijānī ; édition vérifiée par Muhammad al-Radi Kannun.',
    ],
    [
        'arabe.pdf', 'burda-madih-mubaraka', 37,
        'Burdat al-Madīḥ al-Mubāraka (édition Mawlid Kaolack)',
        'بردة المديح المباركة',
        'Imam al-Busiri',
        'Édition spéciale Hadra Ibrahimiyya pour le Mawlid à Kaolack ; calligraphie Muhammad al-Amin Tahir Ndiaye.',
    ],
];

foreach ($others as [$needle, $slug, $order, $fr, $ar, $author, $desc]) {
    $path = $find($needle);
    if (! $path) {
        $results[] = "MISS {$needle}";
        continue;
    }
    $results[] = $importOne(
        $path,
        $slug,
        $t($fr, $ar, $fr),
        $author,
        $order,
        'baye_niasse',
        'ar',
        $t($desc, $desc, $desc)
    );
}

echo implode("\n", $results)."\n";
echo "\n--- Catalogue actuel ---\n";
foreach (LibraryResource::orderBy('display_order')->orderBy('slug')->get(['display_order', 'slug', 'author', 'title_i18n']) as $row) {
    $title = $row->title_i18n['fr'] ?? '';
    echo sprintf("%3d  %-40s  %-45s  %s\n", $row->display_order, $row->slug, mb_substr((string) $row->author, 0, 40), mb_substr($title, 0, 60));
}
