<?php

namespace App\Services\SupportBot;

use App\Models\SupportKbArticle;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SupportKnowledgeBaseService
{
    /**
     * @var array<int, string>
     */
    private const STOPWORDS = [
        'de', 'la', 'el', 'en', 'y', 'a', 'los', 'las', 'un', 'una', 'unos', 'unas',
        'por', 'para', 'con', 'sin', 'sobre', 'que', 'como', 'cuando', 'donde', 'cual',
        'mi', 'mis', 'tu', 'tus', 'su', 'sus', 'me', 'te', 'se', 'lo', 'le', 'les',
        'es', 'son', 'esta', 'estan', 'hay', 'tengo', 'puedo', 'hacer', 'si', 'no',
        'del', 'al', 'o', 'pero', 'porque', 'ya', 'muy', 'mas',
    ];

    public function ensureSeeded(): void
    {
        if (! Schema::hasTable('support_kb_articles')) {
            return;
        }

        if (SupportKbArticle::query()->exists()) {
            return;
        }

        foreach (DefaultSupportKnowledgeBase::articles() as $article) {
            SupportKbArticle::query()->firstOrCreate(
                ['slug' => $article['slug']],
                [
                    'category' => $article['category'],
                    'title' => $article['title'],
                    'keywords' => $article['keywords'],
                    'content' => $article['content'],
                    'action_label' => $article['action_label'],
                    'action_url' => $article['action_url'],
                    'is_active' => true,
                    'position' => $article['position'],
                ]
            );
        }
    }

    /**
     * @return Collection<int, SupportKbArticle>
     */
    public function searchRelevantArticles(string $query, int $limit = 4): Collection
    {
        $this->ensureSeeded();

        if (! Schema::hasTable('support_kb_articles')) {
            return collect();
        }

        $articles = SupportKbArticle::query()
            ->where('is_active', true)
            ->orderBy('position')
            ->get();

        if ($articles->isEmpty()) {
            return collect();
        }

        $tokens = $this->tokenize($query);
        if ($tokens === []) {
            return $articles->take($limit);
        }

        $scored = $articles->map(function (SupportKbArticle $article) use ($tokens): array {
            $title = $this->normalize((string) $article->title);
            $keywords = $this->normalize((string) ($article->keywords ?? ''));
            $category = $this->normalize((string) $article->category);
            $content = $this->normalize((string) $article->content);

            $score = 0;
            foreach ($tokens as $token) {
                if (str_contains($title, $token)) {
                    $score += 5;
                }
                if ($keywords !== '' && str_contains($keywords, $token)) {
                    $score += 4;
                }
                if (str_contains($category, $token)) {
                    $score += 2;
                }
                if (str_contains($content, $token)) {
                    $score += 1;
                }
            }

            return [
                'article' => $article,
                'score' => $score,
            ];
        });

        $matched = $scored
            ->filter(fn (array $item) => $item['score'] > 0)
            ->sortByDesc('score')
            ->take($limit)
            ->pluck('article')
            ->values();

        if ($matched->isEmpty()) {
            return $articles->take(min(2, $limit));
        }

        return $matched;
    }

    /**
     * @return array<int, string>
     */
    private function tokenize(string $text): array
    {
        $normalized = $this->normalize($text);
        $parts = preg_split('/[^a-z0-9]+/', $normalized) ?: [];

        $tokens = [];
        foreach ($parts as $part) {
            if (strlen($part) < 2 || in_array($part, self::STOPWORDS, true)) {
                continue;
            }
            $tokens[] = $part;
        }

        return array_values(array_unique($tokens));
    }

    private function normalize(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
