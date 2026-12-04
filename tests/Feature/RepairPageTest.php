<?php

namespace Tests\Feature;

use Tests\TestCase;

class RepairPageTest extends TestCase
{
    public function test_repair_page_is_reachable_and_clears_browser_data(): void
    {
        $response = $this->get('/reparer');

        $response->assertOk();
        $response->assertHeader('Clear-Site-Data', '"cache", "storage"');
        $response->assertSee('Nettoyage de la connexion', false);
    }

    public function test_repair_page_links_to_the_login_page_on_the_same_host(): void
    {
        $response = $this->get('/reparer');

        $html = $response->getContent();

        $this->assertStringNotContainsString('fiducia-erp.duckdns.org', $html);
        $this->assertStringContainsString('href="/login"', $html);
    }

    public function test_offline_page_points_to_the_current_host(): void
    {
        $html = file_get_contents(public_path('offline.html'));

        $this->assertStringNotContainsString('fiducia-erp.duckdns.org', $html);
        $this->assertStringContainsString("href=\"/login\"", $html);
        $this->assertStringContainsString("var loginUrl = '/login';", $html);
    }

    public function test_boot_alert_stays_hidden_when_the_app_mounts(): void
    {
        $response = $this->get('/login');

        $response->assertOk();

        $html = $response->getContent();

        // Un display inline écrasait l'attribut hidden : l'alerte recouvrait
        // l'application même quand React était monté.
        $this->assertStringContainsString('#boot-alert[hidden] { display: none !important; }', $html);
        $this->assertMatchesRegularExpression('/id="boot-alert"\s+hidden/', $html);
        $this->assertStringContainsString('app.children.length > 0', $html);
    }
}
