<?php

namespace Tests\Unit\Property;

use App\Services\Property\TenantCreditService;
use App\Services\Property\WaterBillingService;
use Illuminate\Container\Container;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use Illuminate\Validation\Factory as ValidatorFactory;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

class WaterBillingValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $container = new Container();
        $translator = new Translator(new ArrayLoader(), 'en');
        $container->instance('translator', $translator);
        $container->instance('validator', new ValidatorFactory($translator, $container));
        Facade::setFacadeApplication($container);
    }

    protected function tearDown(): void
    {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);

        parent::tearDown();
    }

    private function service(): WaterBillingService
    {
        return new WaterBillingService($this->createMock(TenantCreditService::class));
    }

    public function test_current_reading_lower_than_previous_is_rejected(): void
    {
        try {
            $this->service()->calculateReadingAmount(120.0, 80.0, 200.0);
            $this->fail('Expected a ValidationException for a lower current reading.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('current_reading', $e->errors());
            $this->assertStringContainsString('cannot be less than previous reading', $e->errors()['current_reading'][0]);
        }
    }

    public function test_meter_reset_allows_lower_current_reading_without_negative_amount(): void
    {
        $calc = $this->service()->calculateReadingAmount(120.0, 5.0, 200.0, 0.0, true);

        $this->assertSame(5.0, $calc['units_used']);
        $this->assertSame(1000.0, $calc['amount']);
    }

    public function test_normal_reading_computes_usage_and_amount(): void
    {
        $calc = $this->service()->calculateReadingAmount(100.0, 112.5, 200.0);

        $this->assertSame(12.5, $calc['units_used']);
        $this->assertSame(2500.0, $calc['amount']);
    }
}
