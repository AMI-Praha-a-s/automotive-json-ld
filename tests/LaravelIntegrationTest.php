<?php

namespace AmiPraha\AutomotiveJsonLd\Tests;

use AmiPraha\AutomotiveJsonLd\AutomotiveJsonLd;
use AmiPraha\AutomotiveJsonLd\AutomotiveJsonLdServiceProvider;
use Orchestra\Testbench\TestCase;

/**
 * Boots a real Laravel app (Orchestra Testbench) and exercises everything that
 * depends on the framework: config merge and publish, request(), url(), route().
 */
class LaravelIntegrationTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [AutomotiveJsonLdServiceProvider::class];
    }

    protected function defineRoutes($router)
    {
        $router->get('/nove-vozy/vysledky-hledani', function () {
            $jsonLd = new AutomotiveJsonLd([], config('automotive-json-ld'));

            return response($jsonLd->generatePageBreadcrumbList('stockcars') . "\n" . $jsonLd->generateCarList([self::car()]));
        })->name('stockcars.list');

        $router->get('/nove-vozy/detail-vozu/{manufacturer}/{model}/{body}/{version}/{id}', function () {
            $jsonLd = new AutomotiveJsonLd(self::car(), config('automotive-json-ld'));

            return response($jsonLd->generatePageBreadcrumbList('stockcars') . "\n" . $jsonLd->generateDetailPageJsonLd());
        })->name('stockcars.detail');
    }

    public function testServiceProviderMergesConfig(): void
    {
        $this->assertNotEmpty(config('automotive-json-ld.page_type.detail.elements.car'));
        $this->assertNotEmpty(config('automotive-json-ld.breadcrumb.items'));
    }

    public function testConfigCanBePublished(): void
    {
        $target = config_path('automotive-json-ld.php');
        @unlink($target);

        $this->artisan('vendor:publish', ['--tag' => 'config', '--provider' => AutomotiveJsonLdServiceProvider::class])->assertSuccessful();

        $this->assertFileExists($target);
        $this->assertSame(require __DIR__ . '/../config/automotive-json-ld.php', require $target);
        unlink($target);
    }

    public function testDetailPage(): void
    {
        $response = $this->get('/nove-vozy/detail-vozu/citroen/c3/hatchback/12-turbo-100k-manual-you/1245929')->assertOk();
        [$breadcrumbs, $product] = $this->scripts($response->getContent());

        $this->assertSame('BreadcrumbList', $breadcrumbs['@type']);
        $this->assertSame(
            ['Domů', 'Nové vozy', 'Nové vozy - Výsledky hledání', 'Nové vozy - Výsledky hledání - Citroën',
                'Nové vozy - Výsledky hledání - Citroën - C3', 'Nové vozy - Výsledky hledání - Citroën - C3 - hatchback',
                'Nové vozy - Detail vozu - Citroën C3 1.2 Turbo 100k Manual YOU'],
            array_column($breadcrumbs['itemListElement'], 'name')
        );
        $this->assertSame(url('/nove-vozy/vysledky-hledani?manufacturer%5B0%5D=citroen'), $breadcrumbs['itemListElement'][3]['item']);

        $this->assertSame(['Product', 'Car'], $product['@type']);
        $this->assertSame('2026', $product['dateVehicleFirstRegistered']);
        $this->assertSame('https://schema.org/NewCondition', $product['offers']['itemCondition']);
        $this->assertSame(329900, $product['offers']['price']);
    }

    public function testCarList(): void
    {
        $response = $this->get('/nove-vozy/vysledky-hledani?manufacturer%5B0%5D=citroen')->assertOk();
        [$breadcrumbs, $list] = $this->scripts($response->getContent());

        $this->assertCount(4, $breadcrumbs['itemListElement']);
        $this->assertSame('ItemList', $list['@type']);
        $this->assertSame(1, $list['numberOfItems']);
        $this->assertSame(['Product', 'Car'], $list['itemListElement'][0]['item']['@type']);
        $this->assertSame('2026', $list['itemListElement'][0]['item']['dateVehicleFirstRegistered']);
    }

    private function scripts(string $html): array
    {
        preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $this->assertCount(2, $matches[1], $html);

        return array_map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
    }

    private static function car(): array
    {
        return [
            'id' => 1245929,
            'car_state_id' => 3,
            'full_title' => 'Citroën C3 1.2 Turbo 100k Manual YOU',
            'version' => '1.2 Turbo 100k Manual YOU',
            'vin' => 'VR7CCHPV0ST010935',
            'year' => 2026,
            'month' => 0,
            'kilometers' => 3,
            'price' => 329900,
            'url_detail' => 'https://skladovevozy.citroen.cz/nove-vozy/detail-vozu/citroen/c3/hatchback/12-turbo-100k-manual-you/1245929',
            'manufacturer' => ['name' => 'Citroën', 'slug' => 'citroen'],
            'model' => ['name' => 'C3', 'slug' => 'c3'],
            'body' => ['name' => 'hatchback', 'slug' => 'hatchback'],
            'fuel' => ['name' => 'benzin'],
            'transmission' => ['name' => 'manuální převodovka'],
            'dealer' => [
                'name' => 'MOTO MORAVA, s.r.o.', 'brand' => 'citroen', 'street' => 'Brněnská 404/57',
                'city' => 'Olomouc', 'zip' => '78301', 'latitude' => 49.5719339, 'longitude' => 17.2320969,
            ],
            'dealer_contacts' => [],
        ];
    }
}
