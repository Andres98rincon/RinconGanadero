<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function publicPages(): array
    {
        return [
            'inicio de sesión' => ['login'],
            'registro' => ['signup'],
            'términos' => ['legal.terms'],
            'privacidad' => ['legal.privacy'],
        ];
    }

    #[DataProvider('publicPages')]
    public function test_public_pages_can_be_indexed_and_shared(string $route): void
    {
        $this->logOutTestUser();

        $response = $this->get(route($route))->assertOk()
            ->assertSee('<meta name="robots" content="index, follow', false)
            ->assertSee('<link rel="canonical" href="'.route($route).'">', false)
            ->assertSee('<meta property="og:title"', false)
            ->assertSee('images/compartir.jpg');

        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{60,200}">/u', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), '<title>'));
    }

    public function test_login_page_has_valid_structured_data(): void
    {
        $this->logOutTestUser();

        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $this->get(route('login'))->getContent(), $matches);
        $data = json_decode($matches[1] ?? '', true);

        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('SoftwareApplication', $data['@type']);
    }

    public function test_private_and_recovery_pages_are_not_indexed(): void
    {
        $this->get(route('dashboard'))->assertOk()->assertSee('content="noindex, nofollow"', false);

        $this->logOutTestUser();

        $this->get(route('password.request'))->assertOk()->assertSee('content="noindex, nofollow"', false);
    }

    public function test_robots_points_to_the_sitemap_with_the_public_pages(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'));
        $this->get('/sitemap.xml')->assertOk()
            ->assertHeader('Content-Type', 'application/xml')
            ->assertSee(route('login'))
            ->assertSee(route('signup'))
            ->assertDontSee(route('dashboard'));
    }
}
