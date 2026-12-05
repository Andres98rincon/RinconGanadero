<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * Lee titulares ganaderos de fuentes RSS públicas. Solo conserva titular, fecha, fuente y enlace
 * al artículo original; nunca copia el contenido ni las imágenes del medio.
 */
class LivestockNewsService
{
    public const CACHE_KEY = 'dashboard.livestock-news';

    /**
     * Titulares más recientes; se refrescan en segundo plano cada hora (se sirven hasta 6 h si una fuente falla).
     *
     * @return list<array{title: string, url: string, source: string, published_at: string|null}>
     */
    public function latest(int $limit = 6): array
    {
        if (! config('services.livestock_news.enabled')) {
            return [];
        }

        $items = Cache::flexible(self::CACHE_KEY, [3600, 21600], fn (): array => $this->fetchAll());

        return array_slice($items, 0, $limit);
    }

    /**
     * @return list<array{title: string, url: string, source: string, published_at: string|null}>
     */
    public function fetchAll(): array
    {
        $items = collect(config('services.livestock_news.feeds', []))
            ->flatMap(fn (array $feed): array => $this->fetchFeed($feed['name'], $feed['url']))
            ->unique('url')
            ->sortByDesc(fn (array $item): string => $item['published_at'] ?? '')
            ->values()
            ->take(20)
            ->all();

        return $items;
    }

    /**
     * @return list<array{title: string, url: string, source: string, published_at: string|null}>
     */
    private function fetchFeed(string $source, string $url): array
    {
        try {
            $response = Http::timeout(6)
                ->connectTimeout(4)
                ->withUserAgent('HatoSoft-NewsReader/1.0')
                ->accept('application/rss+xml, application/xml, text/xml')
                ->get($url);

            if (! $response->successful()) {
                return [];
            }

            $previousErrors = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($response->body(), SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        } catch (Throwable) {
            return [];
        }

        if (! $xml instanceof SimpleXMLElement) {
            return [];
        }

        $entries = isset($xml->channel->item) ? $xml->channel->item : ($xml->entry ?? []);
        $items = [];

        foreach ($entries as $entry) {
            $link = (string) ($entry->link['href'] ?? $entry->link);
            $title = Str::limit(trim(html_entity_decode(strip_tags((string) $entry->title), ENT_QUOTES | ENT_HTML5)), 160);

            if ($title === '' || ! preg_match('#^https?://#i', $link)) {
                continue;
            }

            $date = (string) ($entry->pubDate ?? $entry->updated ?? $entry->published ?? '');

            $items[] = [
                'title' => $title,
                'url' => $link,
                'source' => $source,
                'published_at' => $this->parseDate($date),
            ];

            if (count($items) >= 12) {
                break;
            }
        }

        return $items;
    }

    private function parseDate(string $date): ?string
    {
        if ($date === '') {
            return null;
        }

        try {
            return Carbon::parse($date)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }
}
