<?php

namespace AmiPraha\AutomotiveJsonLd\Tests;

use AmiPraha\AutomotiveJsonLd\AutomotiveJsonLd;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * dateVehicleFirstRegistered must be a valid ISO 8601 date: "YYYY-MM-01" when the
 * registration month is known, otherwise only "YYYY". New cars have month = 0, which
 * used to produce "YYYY-00-01" on the car detail page (CITAKT-1005).
 */
class DateVehicleFirstRegisteredTest extends TestCase
{
    public static function registrationDates(): array
    {
        return [
            'new car, month 0' => [2026, 0, '2026'],
            'month as string "0"' => ['2026', '0', '2026'],
            'month as string "00"' => ['2026', '00', '2026'],
            'month missing' => [2026, null, '2026'],
            'month empty string' => [2026, '', '2026'],
            'month out of range' => [2026, 13, '2026'],
            'negative month' => [2026, -1, '2026'],
            'january' => [2025, 1, '2025-01-01'],
            'march as string' => ['2025', '3', '2025-03-01'],
            'march zero-padded' => ['2025', '03', '2025-03-01'],
            'december' => [2024, 12, '2024-12-01'],
        ];
    }

    #[DataProvider('registrationDates')]
    public function testDetailPageUsesValidDate($year, $month, string $expected): void
    {
        $json = $this->detailPageJson($this->car(['year' => $year, 'month' => $month]));

        $this->assertSame($expected, $json['dateVehicleFirstRegistered']);
    }

    public function testDetailPageOmitsDateWithoutYear(): void
    {
        $car = $this->car(['month' => 3]);
        unset($car['year']);

        $json = $this->detailPageJson($car);

        $this->assertArrayNotHasKey('dateVehicleFirstRegistered', $json);
        $this->assertSame('Citroën C3 1.2 Turbo 100k Manual YOU', $json['name']);
    }

    public function testDetailPageOmitsDateWithEmptyYear(): void
    {
        $json = $this->detailPageJson($this->car(['year' => null, 'month' => 3]));

        $this->assertArrayNotHasKey('dateVehicleFirstRegistered', $json);
    }

    #[DataProvider('registrationDates')]
    public function testLegacyPageUsesValidDate($year, $month, string $expected): void
    {
        $jsonLd = new AutomotiveJsonLd($this->car(['year' => $year, 'month' => $month]), $this->configuration());

        $json = $this->decodeScript($jsonLd->generatePageJsonLd());

        $this->assertSame($expected, $json['itemOffered']['dateVehicleFirstRegistered']);
    }

    #[DataProvider('registrationDates')]
    public function testCarListUsesValidDate($year, $month, string $expected): void
    {
        $json = $this->listItemJson($this->car(['year' => $year, 'month' => $month]));

        $this->assertSame($expected, $json['dateVehicleFirstRegistered']);
        $this->assertSame((string) $year, $json['vehicleModelDate']);
    }

    private function detailPageJson(array $car): array
    {
        $jsonLd = new AutomotiveJsonLd($car, $this->configuration());

        return $this->decodeScript($jsonLd->generateDetailPageJsonLd());
    }

    private function listItemJson(array $car): array
    {
        $jsonLd = new AutomotiveJsonLd([], $this->configuration());

        // generateCarList() needs a Laravel request, so build the single list item directly.
        $method = new ReflectionMethod(AutomotiveJsonLd::class, 'createSimplifiedCarObject');

        return $method->invoke($jsonLd, $car)->toArray();
    }

    private function decodeScript(string $script): array
    {
        $this->assertSame(1, preg_match('/^<script type="application\/ld\+json">(.*)<\/script>$/s', $script, $matches), $script);

        return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
    }

    private function configuration(): array
    {
        return require __DIR__ . '/../config/automotive-json-ld.php';
    }

    /**
     * A new car as the app passes it in, trimmed to the fields the generators read.
     */
    private function car(array $overrides = []): array
    {
        return array_merge([
            'id' => 1245929,
            'car_state_id' => 3,
            'full_title' => 'Citroën C3 1.2 Turbo 100k Manual YOU',
            'version' => '1.2 Turbo 100k Manual YOU',
            'description' => 'Vozidlo k okamžitému odběru.',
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
                'name' => 'MOTO MORAVA, s.r.o.',
                'brand' => 'citroen',
                'street' => 'Brněnská 404/57',
                'city' => 'Olomouc',
                'zip' => '78301',
                'latitude' => 49.5719339,
                'longitude' => 17.2320969,
                'web' => 'https://dealer.citroen.cz/moto-morava/',
            ],
            'dealer_contacts' => [],
        ], $overrides);
    }
}
