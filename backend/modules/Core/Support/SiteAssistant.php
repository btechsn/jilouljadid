<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Illuminate\Support\Facades\Http;
use Modules\Core\Events\AssistantKnowledgeCollecting;
use Throwable;

/**
 * Répond aux questions avec les fiches publiques du site.
 * Une clé OpenAI optionnelle reformule sans sortir de ces fiches.
 */
final class SiteAssistant
{
    private string $lastQuestion = '';

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return array{reply: string, sources: list<array{title: string, url: ?string}>}
     */
    public function answer(string $question, string $locale, array $history = []): array
    {
        $pageLocale = in_array($locale, ['fr', 'en', 'ar'], true) ? $locale : 'fr';
        $question = trim(mb_substr($question, 0, 500));
        $this->lastQuestion = $question;
        // Répond dans la langue de la question (FR / EN / AR), sinon celle de la page.
        $locale = $question === '' ? $pageLocale : $this->resolveReplyLocale($question, $pageLocale);
        if ($question === '') {
            return [
                'reply' => $this->emptyPrompt($locale),
                'sources' => [],
            ];
        }

        $chunks = $this->knowledge($locale);
        $intent = $this->intent($question);
        if ($intent !== null) {
            $focused = array_values(array_filter(
                $chunks,
                fn (array $chunk): bool => $this->chunkMatchesIntent($chunk['id'], $intent),
            ));
            if ($focused !== []) {
                $chunks = $focused;
            }
        }
        $ranked = $this->rank($question, $chunks, $intent);
        $top = array_slice($ranked, 0, in_array($intent, ['sections', 'events'], true) ? 12 : 6);

        if ($top === [] || ($top[0]['score'] ?? 0) < 1.5) {
            return [
                'reply' => $this->unknown($locale),
                'sources' => [],
            ];
        }

        $sources = [];
        foreach ($top as $item) {
            if (($item['chunk']['url'] ?? null) === null) {
                continue;
            }
            $sources[] = [
                'title' => $item['chunk']['title'],
                'url' => $item['chunk']['url'],
            ];
            if (count($sources) >= 3) {
                break;
            }
        }

        $llm = $this->llmReply($question, $locale, $top, $history);
        if ($llm !== null) {
            return [
                'reply' => $llm,
                'sources' => $sources,
            ];
        }

        return [
            'reply' => $this->compose($locale, $top, $intent),
            'sources' => $sources,
        ];
    }

    /**
     * @return list<array{id: string, title: string, body: string, url: ?string}>
     */
    private function knowledge(string $locale): array
    {
        if (! $this->databaseReachable()) {
            return $this->offlineChunks($locale);
        }

        $event = new AssistantKnowledgeCollecting($locale);
        event($event);

        return $event->chunks;
    }

    private function databaseReachable(): bool
    {
        $connection = (string) config('database.default', 'pgsql');
        $host = (string) config("database.connections.{$connection}.host", '127.0.0.1');
        $port = (int) config("database.connections.{$connection}.port", 5432);
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 0.4);
        if (! is_resource($socket)) {
            return false;
        }
        fclose($socket);

        return true;
    }

    /**
     * @return list<array{id: string, title: string, body: string, url: ?string}>
     */
    private function offlineChunks(string $locale): array
    {
        $event = new AssistantKnowledgeCollecting($locale);
        $event->add(
            'contact',
            match ($locale) {
                'en' => 'Contact details',
                'ar' => 'بيانات الاتصال',
                default => 'Coordonnées',
            },
            (static function () use ($locale): string {
                $contact = SiteSettings::publicPayload();
                $address = trim(($contact['address'] ?? '').', '.($contact['city'] ?? ''), ' ,');
                $phone = (string) ($contact['phone'] ?? '');
                $email = (string) ($contact['email'] ?? '');

                return match ($locale) {
                    'en' => "Address: {$address}\nPhone: {$phone}\nEmail: {$email}",
                    'ar' => "العنوان: {$address}\nالهاتف: {$phone}\nالبريد: {$email}",
                    default => "Adresse : {$address}\nTéléphone : {$phone}\nE-mail : {$email}",
                };
            })(),
            '/'.$locale.'/contact',
        );
        $event->add(
            'movement',
            'Jiloul Jadid',
            match ($locale) {
                'en' => 'A youth movement founded by Seydina Aliou Cissé, son of Imam Cheikh Tidiane Cissé. Together for the good. Join a section via the Community page.',
                'ar' => 'حركة شبابية أسسها سيدنا علي سيسي، نجل الإمام الشيخ تجاني سيسي. معاً من أجل الخير. انضم إلى قسم عبر صفحة المجتمع.',
                default => 'Mouvement de jeunesse fondé par Seydina Aliou Cissé, fils de l’Imam Cheikh Tidiane Cissé. Ensemble pour le bien. Rejoignez une section via la page Communauté.',
            },
            '/'.$locale,
        );

        return $event->chunks;
    }

    /**
     * @param  list<array{id: string, title: string, body: string, url: ?string}>  $chunks
     * @return list<array{score: float, chunk: array{id: string, title: string, body: string, url: ?string}}>
     */
    /**
     * @param  list<array{id: string, title: string, body: string, url: ?string}>  $chunks
     * @return list<array{score: float, chunk: array{id: string, title: string, body: string, url: ?string}}>
     */
    private function rank(string $question, array $chunks, ?string $intent = null): array
    {
        $tokens = $this->tokens($question);
        if ($tokens === [] && $intent === null) {
            return [];
        }

        $scored = [];
        foreach ($chunks as $chunk) {
            $haystack = ' '.$this->words($chunk['title'].' '.$chunk['body']).' ';
            $titleFold = ' '.$this->words($chunk['title']).' ';
            $score = 0.0;
            foreach ($tokens as $token) {
                $needle = ' '.$token.' ';
                if (mb_strpos($haystack, $needle) !== false) {
                    $score += mb_strlen($token) > 4 ? 2.0 : 1.0;
                    if (mb_strpos($titleFold, $needle) !== false) {
                        $score += 1.5;
                    }
                }
            }
            $score += $this->intentBoost($intent, $chunk['id']);
            if ($intent !== null && $this->chunkMatchesIntent($chunk['id'], $intent)) {
                $score += 8.0;
            }
            if ($score <= 0) {
                continue;
            }
            $scored[] = ['score' => $score, 'chunk' => $chunk];
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $scored;
    }

    private function intent(string $question): ?string
    {
        $fold = $this->fold($question);
        if (preg_match('/\b(telephone|tel|phone|adresse|address|email|mail|contact|coordonnees|appeler|هاتف|عنوان)\b/u', $fold) === 1) {
            return 'contact';
        }
        if (preg_match('/\b(direct|directs|live|replay|youtube|بث|مباشر)\b/u', $fold) === 1) {
            return 'live';
        }
        if (preg_match('/\b(evenement|evenements|event|events|rencontre|activite|فعالية|فعاليات)\b/u', $fold) === 1) {
            return 'events';
        }
        if (preg_match('/\b(sinscrire|inscrire|inscription|inscriptions|rejoindre|adherer|membre|join|enroll|تسجيل|انضمام)\b/u', $fold) === 1) {
            return 'join';
        }
        if (preg_match('/\b(section|sections|dahira|communaute|community|قسم|أقسام)\b/u', $fold) === 1) {
            return 'sections';
        }
        if (preg_match('/\b(jiloul|jadid|mouvement|fondateur|seydina|aliou|cisse|حركة|جيلول|جديد)\b/u', $fold) === 1
            || preg_match('/جيلول|الجديد/u', $question) === 1) {
            return 'movement';
        }
        if (preg_match('/\b(don|dons|soutien|soutenir|wave|orange|paiement|donation|donate|تبرع)\b/u', $fold) === 1) {
            return 'payments';
        }

        return null;
    }

    private function chunkMatchesIntent(string $id, string $intent): bool
    {
        return match ($intent) {
            'contact' => $id === 'contact',
            'live' => $id === 'live.index' || str_starts_with($id, 'live.'),
            'events' => $id === 'events.index' || str_starts_with($id, 'event.'),
            'sections' => $id === 'sections.index' || str_starts_with($id, 'section.'),
            'join' => $id === 'join.index' || str_contains($id, 'join'),
            'movement' => in_array($id, ['movement', 'institute'], true),
            'payments' => $id === 'payments',
            default => false,
        };
    }

    private function intentBoost(?string $intent, string $id): float
    {
        if ($intent === null) {
            return 0.0;
        }

        return $this->chunkMatchesIntent($id, $intent) ? 4.0 : 0.0;
    }

    /**
     * Choisit FR / EN / AR d’après la question, avec repli sur la langue de la page.
     */
    private function resolveReplyLocale(string $question, string $pageLocale): string
    {
        if (preg_match('/\p{Arabic}/u', $question) === 1) {
            return 'ar';
        }

        $fold = $this->fold($question);
        $en = preg_match_all(
            '/\b(what|where|when|how|who|why|which|is|are|can|could|do|does|did|the|a|an|please|hello|hi|hey|join|contact|event|events|about|tell|me|my|your|you|i|we|want|need|help|thanks|thank)\b/u',
            $fold,
        );
        $fr = preg_match_all(
            '/\b(quoi|comment|ou|où|quand|qui|pourquoi|quel|quelle|est|sont|peux|pouvez|puis|bonjour|salut|rejoindre|coordonnees|evenement|evenements|inscription|inscrire|sinscrire|merci|aide|c)\b/u',
            $fold,
        );
        if (preg_match('/[àâäéèêëïîôùûüçœ]/u', $question) === 1) {
            $fr += 2;
        }
        // « c'est / cest / c est » → français
        if (preg_match('/\bc[\s\']?est\b/u', $fold) === 1) {
            $fr += 2;
        }

        if ($en >= 2 && $en > $fr) {
            return 'en';
        }
        if ($fr >= 2 && $fr > $en) {
            return 'fr';
        }

        return in_array($pageLocale, ['fr', 'en', 'ar'], true) ? $pageLocale : 'fr';
    }

    private function fold(string $text): string
    {
        $text = mb_strtolower($text);
        $map = [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a',
            'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ñ' => 'n',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
        ];

        return strtr($text, $map);
    }

    private function words(string $text): string
    {
        $normalized = $this->fold($text);
        $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $normalized) ?? $normalized;

        return trim(preg_replace('/\s+/u', ' ', $normalized) ?? $normalized);
    }

    private function tokens(string $text): array
    {
        $normalized = $this->words($text);
        $normalized = str_replace(
            ['s inscrire', 'sinscrire'],
            ['inscrire', 'inscrire'],
            $normalized,
        );
        $parts = preg_split('/\s+/u', $normalized) ?: [];
        $stop = [
            'le', 'la', 'les', 'un', 'une', 'des', 'de', 'du', 'et', 'ou', 'a', 'à', 'au', 'aux',
            'en', 'dans', 'pour', 'par', 'sur', 'avec', 'est', 'sont', 'je', 'tu', 'il', 'elle',
            'nous', 'vous', 'ils', 'elles', 'mon', 'ma', 'mes', 'ton', 'ta', 'tes', 'son', 'sa', 'ses',
            'notre', 'nos', 'votre', 'vos', 'leur', 'leurs', 'quoi', 'que', 'qui', 'comment',
            'ou', 'où', 'the', 'a', 'an', 'and', 'or', 'of', 'to', 'in', 'on', 'for', 'is', 'are',
            'what', 'where', 'when', 'how', 'do', 'does', 'me', 'my', 'your', 'please',
            'من', 'في', 'على', 'إلى', 'عن', 'ما', 'هل', 'هذا', 'هذه',
        ];
        $aliases = [
            'inscrire' => ['inscription', 'inscriptions', 'enroll'],
            'inscription' => ['inscrire', 'inscriptions', 'enroll'],
            'inscriptions' => ['inscription', 'inscrire'],
            'parcours' => ['programme', 'programmes'],
            'enseignants' => ['enseignant', 'professeur'],
            'enseignant' => ['enseignants', 'professeur'],
            'tisbar' => ['tisbaar', 'dhuhr', 'priere', 'horaire'],
            'tisbaar' => ['tisbar', 'dhuhr', 'priere', 'horaire'],
            'takussaan' => ['asr', 'priere', 'horaire'],
            'takusan' => ['asr', 'takussaan', 'priere'],
            'timis' => ['maghrib', 'priere', 'horaire'],
            'subax' => ['fajr', 'priere', 'horaire'],
            'sobah' => ['fajr', 'subax', 'priere'],
            'gee' => ['isha', 'priere', 'horaire'],
            'pris' => ['priere', 'horaire'],
            'prie' => ['priere', 'horaire'],
            'heure' => ['horaire', 'horaires', 'priere'],
        ];
        $out = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if (mb_strlen($part) < 3 || in_array($part, $stop, true)) {
                continue;
            }
            $out[] = $part;
            foreach ($aliases[$part] ?? [] as $alias) {
                $out[] = $alias;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param  list<array{score: float, chunk: array{id: string, title: string, body: string, url: ?string}}>  $top
     * @param  list<array{role: string, text: string}>  $history
     */
    private function llmReply(string $question, string $locale, array $top, array $history): ?string
    {
        $key = trim((string) config('services.openai.key', ''));
        if ($key === '') {
            return null;
        }

        $facts = [];
        foreach ($top as $item) {
            $chunk = $item['chunk'];
            $facts[] = trim($chunk['title']."\n".$chunk['body']);
        }

        $system = match ($locale) {
            'en' => 'You are Babacar, a helpful assistant for the Jiloul Jadid youth movement (not a school or mosque timetable service). ALWAYS answer in English only. Answer naturally, in the first person, using only the facts below. Never say “according to the site”. If the facts do not contain the answer, say you do not have that information and suggest contacting the movement. Be concise. Do not invent names, prices, times or schedules. Do not talk about prayer times, school programmes or Nujum Al Huda.',
            'ar' => 'أنت باباكار، مساعد لحركة الشباب جيلول جديد (وليست مدرسة ولا خدمة مواقيت صلاة). أجب دائماً بالعربية فقط. أجب بأسلوب طبيعي وبضمير المتكلم اعتماداً فقط على المعلومات أدناه. لا تقل «حسب الموقع». إذا لم تجد الجواب فقل إن المعلومة غير متوفرة واقترح الاتصال بالحركة. كن موجزاً. لا تخترع أسماء أو أسعاراً أو أوقاتاً. لا تتحدث عن مواقيت الصلاة أو البرامج المدرسية أو نجوم الهدى.',
            default => 'Tu es Babacar, assistant du mouvement de jeunesse Jiloul Jadid (pas une école ni un service d’horaires de prière). Réponds toujours en français uniquement. Réponds naturellement, à la première personne, uniquement avec les fiches ci-dessous. Ne dis jamais « d\'après le site ». Si l\'information manque, dis que tu ne l\'as pas et oriente vers le contact du mouvement. Sois concis. N\'invente aucun nom, tarif, horaire ou date. Ne parle pas d\'horaires de prière, de programmes scolaires ni de Nujum Al Huda.',
        };

        $messages = [
            ['role' => 'system', 'content' => $system."\n\n".$this->labelFacts($locale)."\n".implode("\n\n---\n\n", $facts)],
        ];
        foreach (array_slice($history, -6) as $turn) {
            $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $text = trim((string) ($turn['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $messages[] = ['role' => $role, 'content' => mb_substr($text, 0, 800)];
        }
        $messages[] = ['role' => 'user', 'content' => $question];

        try {
            $endpoint = rtrim((string) config('services.openai.base_url', 'https://api.openai.com/v1'), '/').'/chat/completions';
            $response = Http::withToken($key)
                ->timeout(25)
                ->post($endpoint, [
                    'model' => (string) config('services.openai.model', 'gpt-4o-mini'),
                    'temperature' => 0.2,
                    'messages' => $messages,
                ]);
            if (! $response->successful()) {
                return null;
            }
            $text = trim((string) data_get($response->json(), 'choices.0.message.content', ''));

            return $text !== '' ? $text : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<array{score: float, chunk: array{id: string, title: string, body: string, url: ?string}}>  $top
     */
    /**
     * @param  list<array{score: float, chunk: array{id: string, title: string, body: string, url: ?string}}>  $top
     */
    private function compose(string $locale, array $top, ?string $intent = null): string
    {
        foreach ($top as $item) {
            $id = $item['chunk']['id'] ?? '';
            if ($intent === 'sections' && $id === 'sections.index') {
                $intro = match ($locale) {
                    'en' => 'Here are our sections:',
                    'ar' => 'إليك أقسامنا:',
                    default => 'Voici nos sections :',
                };

                return $intro."\n".$item['chunk']['body'];
            }
            if ($intent === 'contact' && $id === 'contact') {
                $intro = match ($locale) {
                    'en' => 'You can reach us here:',
                    'ar' => 'يمكنك التواصل معنا هنا:',
                    default => 'Vous pouvez nous joindre ici :',
                };

                return $intro."\n".trim(html_entity_decode(strip_tags($item['chunk']['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($intent === 'join' && $id === 'join.index') {
                return trim(html_entity_decode(strip_tags($item['chunk']['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($intent === 'live' && $id === 'live.index') {
                return trim(html_entity_decode(strip_tags($item['chunk']['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if ($intent === 'movement' && in_array($id, ['movement', 'institute'], true)) {
                return trim(html_entity_decode(strip_tags($item['chunk']['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        $parts = [];
        foreach (array_slice($top, 0, 3) as $item) {
            $chunk = $item['chunk'];
            $body = trim(html_entity_decode(strip_tags($chunk['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $parts[] = $body !== ''
                ? $chunk['title']."\n".$body
                : $chunk['title'];
        }

        return implode("\n\n", $parts);
    }

    private function focusPrayer(string $locale, string $body): ?string
    {
        // Rempli dans answer() via la question courante.
        $question = $this->fold($this->lastQuestion ?? '');
        $map = [
            'fajr' => ['fajr', 'subax', 'sobah'],
            'dhuhr' => ['dhuhr', 'zuhr', 'tisbar', 'tisbaar', 'tisbaa'],
            'asr' => ['asr', 'takussaan', 'takusan'],
            'maghrib' => ['maghrib', 'timis'],
            'isha' => ['isha', 'gee'],
        ];
        $wanted = null;
        foreach ($map as $key => $aliases) {
            foreach ($aliases as $alias) {
                if (preg_match('/\b'.preg_quote($alias, '/').'\b/u', $question) === 1) {
                    $wanted = $key;
                    break 2;
                }
            }
        }
        if ($wanted === null) {
            return null;
        }

        foreach (preg_split("/\n+/", $body) ?: [] as $line) {
            $fold = $this->fold($line);
            foreach ($map[$wanted] as $alias) {
                if (str_contains($fold, $alias)) {
                    $label = match ($wanted) {
                        'fajr' => match ($locale) {
                            'en' => 'Fajr (Subax)',
                            'ar' => 'الفجر (صباح)',
                            default => 'Fajr (Subax)',
                        },
                        'dhuhr' => match ($locale) {
                            'en' => 'Dhuhr (Tisbaar)',
                            'ar' => 'الظهر (تيسبار)',
                            default => 'Dhuhr (Tisbaar)',
                        },
                        'asr' => match ($locale) {
                            'en' => 'Asr (Takussaan)',
                            'ar' => 'العصر (تاكوسان)',
                            default => 'Asr (Takussaan)',
                        },
                        'maghrib' => match ($locale) {
                            'en' => 'Maghrib (Timis)',
                            'ar' => 'المغرب (تيميس)',
                            default => 'Maghrib (Timis)',
                        },
                        'isha' => match ($locale) {
                            'en' => 'Isha (Gee)',
                            'ar' => 'العشاء (كيي)',
                            default => 'Isha (Gee)',
                        },
                        default => $wanted,
                    };
                    if (preg_match('/(\d{1,2}:\d{2}).*?(\d{1,2}:\d{2})/', $line, $times) === 1) {
                        return match ($locale) {
                            'en' => "{$label} is at {$times[1]}, iqama at {$times[2]}.",
                            'ar' => "{$label} في الساعة {$times[1]}، والإقامة الساعة {$times[2]}.",
                            default => "{$label} est à {$times[1]}, iqama à {$times[2]}.",
                        };
                    }
                    if (preg_match('/(\d{1,2}:\d{2})/', $line, $times) === 1) {
                        return match ($locale) {
                            'en' => "{$label} is at {$times[1]}.",
                            'ar' => "{$label} في الساعة {$times[1]}.",
                            default => "{$label} est à {$times[1]}.",
                        };
                    }
                }
            }
        }

        return null;
    }

    private function unknown(string $locale): string
    {
        return match ($locale) {
            'en' => 'I don’t have that information yet. You can write to Jilouljadid1@gmail.com or use the contact page.',
            'ar' => 'ليست لدي هذه المعلومة بعد. يمكنك مراسلة Jilouljadid1@gmail.com أو استخدام صفحة الاتصال.',
            default => 'Je n’ai pas encore cette information. Vous pouvez écrire à Jilouljadid1@gmail.com ou passer par la page contact.',
        };
    }

    private function emptyPrompt(string $locale): string
    {
        return match ($locale) {
            'en' => 'Ask a question about the movement, sections, joining, lives, events or contact details.',
            'ar' => 'اسأل عن الحركة أو الأقسام أو الانضمام أو المباشر أو الفعاليات أو بيانات الاتصال.',
            default => 'Posez une question sur le mouvement, les sections, l’adhésion, les directs, les événements ou les coordonnées.',
        };
    }

    private function labelFacts(string $locale): string
    {
        return match ($locale) {
            'en' => 'Facts you may use:',
            'ar' => 'معلومات يمكنك استخدامها:',
            default => 'Informations disponibles :',
        };
    }
}
