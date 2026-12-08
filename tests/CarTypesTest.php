<?php

namespace AmiPraha\AutomotiveJsonLd\Tests;

use AmiPraha\AutomotiveJsonLd\AutomotiveJsonLd;
use AmiPraha\AutomotiveJsonLd\AutomotiveJsonLdServiceProvider;
use Orchestra\Testbench\TestCase;

/**
 * Car sections ('car_types') and itemCondition mapping ('item_conditions') come from the
 * configuration, so a site with another section (Peugeot's "Referenční vozy", PCRAKT-1667)
 * gets its own breadcrumbs. Without these keys the output is the same as before.
 */
class CarTypesTest extends TestCase
{
    private const DEMOCARS = ['name' => 'Referenční vozy', 'slug' => 'referencni-vozy'];

    protected function getPackageProviders($app)
    {
        return [AutomotiveJsonLdServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('automotive-json-ld.car_types.democars', self::DEMOCARS);
        $app['config']->set('automotive-json-ld.item_conditions.2', 'https://schema.org/UsedCondition');
        $app['config']->set('automotive-json-ld.page_type.car_list.generate_conditions.url_segments', ['nove-vozy', 'referencni-vozy']);
    }

    protected function defineRoutes($router)
    {
        $router->get('/referencni-vozy', fn () => response($this->jsonLd([])->generatePageBreadcrumbList('democars')))
            ->name('democars.index');

        $router->get('/referencni-vozy/vysledky-hledani', function () {
            $jsonLd = $this->jsonLd([]);

            return response($jsonLd->generatePageBreadcrumbList('democars') . "\n" . $jsonLd->generateCarList([self::car()]));
        })->name('democars.list');

        $router->get('/referencni-vozy/detail-vozu/{manufacturer}/{model}/{body}/{version}/{id}', function () {
            $jsonLd = $this->jsonLd(self::car());

            return response($jsonLd->generatePageBreadcrumbList('democars') . "\n" . $jsonLd->generateDetailPageJsonLd());
        })->name('democars.detail');

        // no pagetype passed (e.g. a page without one): the section comes from the URL segment
        $router->get('/skladove-vozy/vysledky-hledani', fn () => response($this->jsonLd([])->generatePageBreadcrumbList()))
            ->name('legacy.list');
    }

    public function testSectionIndexPage(): void
    {
        $breadcrumbs = $this->scripts($this->get('/referencni-vozy')->assertOk()->getContent(), 1)[0];

        $this->assertSame(['Domů', 'Referenční vozy'], array_column($breadcrumbs['itemListElement'], 'name'));
        $this->assertSame(url('/referencni-vozy'), $breadcrumbs['itemListElement'][1]['item']);
    }

    public function testListPage(): void
    {
        $response = $this->get('/referencni-vozy/vysledky-hledani?manufacturer%5B0%5D=peugeot&model%5B0%5D=208')->assertOk();
        [$breadcrumbs, $list] = $this->scripts($response->getContent(), 2);

        $this->assertSame(
            ['Domů', 'Referenční vozy', 'Referenční vozy - Výsledky hledání', 'Referenční vozy - Výsledky hledání - Peugeot',
                'Referenční vozy - Výsledky hledání - Peugeot - 208'],
            array_column($breadcrumbs['itemListElement'], 'name')
        );
        $this->assertSame(url('/referencni-vozy/vysledky-hledani'), $breadcrumbs['itemListElement'][2]['item']);
        $this->assertSame(url('/referencni-vozy/vysledky-hledani?manufacturer%5B0%5D=peugeot&model%5B0%5D=208'), $breadcrumbs['itemListElement'][4]['item']);

        $this->assertSame('ItemList', $list['@type']);
        $this->assertSame('https://schema.org/UsedCondition', $list['itemListElement'][0]['item']['itemCondition']);
        $this->assertSame('https://schema.org/UsedCondition', $list['itemListElement'][0]['item']['offers']['itemCondition']);
    }

    public function testDetailPage(): void
    {
        $response = $this->get('/referencni-vozy/detail-vozu/peugeot/208/hatchback/allure-puretech-100/1265453')->assertOk();
        [$breadcrumbs, $product] = $this->scripts($response->getContent(), 2);

        $this->assertSame(
            ['Domů', 'Referenční vozy', 'Referenční vozy - Výsledky hledání', 'Referenční vozy - Výsledky hledání - Peugeot',
                'Referenční vozy - Výsledky hledání - Peugeot - 208', 'Referenční vozy - Výsledky hledání - Peugeot - 208 - hatchback',
                'Referenční vozy - Detail vozu - Peugeot 208 Allure PureTech 100'],
            array_column($breadcrumbs['itemListElement'], 'name')
        );
        $this->assertSame(url('/referencni-vozy/vysledky-hledani?manufacturer%5B0%5D=peugeot&model%5B0%5D=208&body%5B0%5D=hatchback'), $breadcrumbs['itemListElement'][5]['item']);

        $this->assertSame('https://schema.org/UsedCondition', $product['itemCondition']);
        $this->assertSame('https://schema.org/UsedCondition', $product['offers']['itemCondition']);
    }

    public function testAliasSegmentWithoutPagetype(): void
    {
        $breadcrumbs = $this->scripts($this->get('/skladove-vozy/vysledky-hledani')->assertOk()->getContent(), 1)[0];

        $this->assertSame(['Domů', 'Nové vozy', 'Nové vozy - Výsledky hledání'], array_column($breadcrumbs['itemListElement'], 'name'));
    }

    public function testListRouteCanBeConfigured(): void
    {
        $this->app['router']->get('/predvadeci-vozy/hledat', fn () => '')->name('demo.search');
        $this->app['router']->getRoutes()->refreshNameLookups();

        $config = config('automotive-json-ld');
        $config['car_types']['democars']['list_route'] = 'demo.search';

        $this->assertSame(url('/predvadeci-vozy/hledat'), $this->searchResultsUrl($config, 'democars'));
    }

    public function testListUrlFallsBackToSlugWithoutRoute(): void
    {
        $config = config('automotive-json-ld');
        $config['car_types']['democars']['list_route'] = 'missing.route';

        $this->assertSame(url('/referencni-vozy/vysledky-hledani'), $this->searchResultsUrl($config, 'democars'));
    }

    public function testUnknownPagetypeFallsBackToFirstSection(): void
    {
        $this->assertSame(url('/nove-vozy/vysledky-hledani'), $this->searchResultsUrl(config('automotive-json-ld'), 'unknown'));
    }

    public function testDefaultsWithoutCarTypesAndItemConditions(): void
    {
        $config = config('automotive-json-ld');
        unset($config['car_types'], $config['item_conditions']);

        $condition = new \ReflectionMethod(AutomotiveJsonLd::class, 'getCarStageCondition');
        $jsonLd = new AutomotiveJsonLd([], $config);

        $this->assertSame('https://schema.org/UsedCondition', $condition->invoke($jsonLd, 1, []));
        $this->assertSame('https://schema.org/DemoCondition', $condition->invoke($jsonLd, '2', []));
        $this->assertSame('https://schema.org/NewCondition', $condition->invoke($jsonLd, 3, []));
        $this->assertNull($condition->invoke($jsonLd, null, []));
        $this->assertNull($condition->invoke($jsonLd, 'x', []));

        // a section missing from the defaults is not a car section
        $this->assertSame(url('/nove-vozy/vysledky-hledani'), $this->searchResultsUrl($config, 'democars'));
    }

    private function searchResultsUrl(array $config, string $pagetype): string
    {
        $method = new \ReflectionMethod(AutomotiveJsonLd::class, 'buildListUrl');

        return $method->invoke(new AutomotiveJsonLd([], $config), $pagetype, []);
    }

    private function jsonLd(array $car): AutomotiveJsonLd
    {
        return new AutomotiveJsonLd($car, config('automotive-json-ld'));
    }

    private function scripts(string $html, int $count): array
    {
        preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $this->assertCount($count, $matches[1], $html);

        return array_map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
    }

    private static function car(): array
    {
        return [
            'id' => 1265453,
            'car_state_id' => 2,
            'full_title' => 'Peugeot 208 Allure PureTech 100',
            'version' => 'Allure PureTech 100',
            'vin' => 'VR3UHZKXZST000001',
            'year' => 2025,
            'month' => 4,
            'kilometers' => 4500,
            'price' => 429900,
            'url_detail' => 'https://skladovevozy.peugeot.cz/referencni-vozy/detail-vozu/peugeot/208/hatchback/allure-puretech-100/1265453',
            'manufacturer' => ['name' => 'Peugeot', 'slug' => 'peugeot'],
            'model' => ['name' => '208', 'slug' => '208'],
            'body' => ['name' => 'hatchback', 'slug' => 'hatchback'],
            'fuel' => ['name' => 'benzin'],
            'transmission' => ['name' => 'manuální převodovka'],
            'dealer' => [
                'name' => 'IC-WEST, s.r.o.', 'brand' => 'peugeot', 'street' => 'Slovanská alej 24',
                'city' => 'Plzeň', 'zip' => '32600', 'latitude' => 49.72557068, 'longitude' => 13.39737129,
            ],
            'dealer_contacts' => [],
        ];
    }
}
