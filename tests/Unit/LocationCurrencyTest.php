<?php

namespace Tests\Unit;

use App\Support\LocationCurrency;
use Tests\TestCase;

class LocationCurrencyTest extends TestCase
{
    public function test_maps_revenuecat_country_to_storefront_currency(): void
    {
        $this->assertSame('GBP', LocationCurrency::codeFromCountry('GB'));
        $this->assertSame('GBP', LocationCurrency::codeFromCountry('uk'));
        $this->assertSame('USD', LocationCurrency::codeFromCountry('US'));
        $this->assertSame('EUR', LocationCurrency::codeFromCountry('IE'));
        $this->assertSame('AUD', LocationCurrency::codeFromCountry('Australia'));
        $this->assertNull(LocationCurrency::codeFromCountry(''));
        $this->assertNull(LocationCurrency::codeFromCountry('ZZ'));
    }

    public function test_normalizes_codes_countries_and_symbols(): void
    {
        $this->assertSame('USD', LocationCurrency::normalizeCode('usd'));
        $this->assertSame('USD', LocationCurrency::normalizeCode('US'));
        $this->assertSame('$', LocationCurrency::symbolFromCode('USD'));
        $this->assertSame('£', LocationCurrency::symbolFromCode('GB'));
        $this->assertSame('$', LocationCurrency::knownSymbol('$'));
        $this->assertSame('€', LocationCurrency::knownSymbol('IE'));
        $this->assertNull(LocationCurrency::knownSymbol(''));
    }
}
