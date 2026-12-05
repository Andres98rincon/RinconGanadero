<?php

namespace Tests\Feature;

use App\Services\LivestockNewsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LivestockNewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_feed_headlines_with_links_and_skips_unsafe_items(): void
    {
        config([
            'services.livestock_news.enabled' => true,
            'services.livestock_news.feeds' => [
                ['name' => 'CONtexto Ganadero', 'url' => 'https://news.test/feed'],
                ['name' => 'FEDEGAN', 'url' => 'https://fedegan.test/rss.xml'],
            ],
        ]);
        cache()->forget(LivestockNewsService::CACHE_KEY);
        Http::preventStrayRequests();
        Http::fake([
            'news.test/*' => Http::response(<<<'XML'
                <?xml version="1.0"?>
                <rss version="2.0"><channel>
                    <item><title>Precio del ganado gordo sube &amp; se estabiliza</title><link>https://news.test/precio</link><pubDate>Fri, 04 Dec 2026 10:00:00 GMT</pubDate><description>&lt;p&gt;Texto completo&lt;/p&gt;</description></item>
                    <item><title>Enlace inseguro</title><link>javascript:alert(1)</link></item>
                </channel></rss>
                XML),
            'fedegan.test/*' => Http::response('', 500),
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Noticias ganaderas')
            ->assertSee('Precio del ganado gordo sube &amp; se estabiliza', false)
            ->assertSee('https://news.test/precio')
            ->assertDontSee('Texto completo')
            ->assertDontSee('Enlace inseguro');
    }

    public function test_dashboard_shows_a_friendly_message_when_feeds_are_unavailable(): void
    {
        config([
            'services.livestock_news.enabled' => true,
            'services.livestock_news.feeds' => [['name' => 'CONtexto Ganadero', 'url' => 'https://news.test/feed']],
        ]);
        cache()->forget(LivestockNewsService::CACHE_KEY);
        Http::preventStrayRequests();
        Http::fake(['news.test/*' => Http::response('no es xml', 200)]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('No pudimos cargar las noticias');
    }
}
