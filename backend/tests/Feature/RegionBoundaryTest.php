<?php

namespace Tests\Feature;

use App\Modules\Region\Logic\Api\RegionLogic;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

final class RegionBoundaryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_invalid_codes_are_rejected_before_cache_or_database_access(): void
    {
        foreach (['../11', '1', '1234567', '440100;DROP', '-1'] as $code) {
            $this->getJson('/api/regions?parent_code='.urlencode($code))->assertUnprocessable()->assertJsonValidationErrors('parent_code');
        }
        $this->getJson('/api/regions?parent_code[]=11')->assertUnprocessable();
        foreach (['', '11', '440106001', '../440106'] as $code) {
            $this->getJson('/api/regions/subtree?parent_code='.urlencode($code))->assertUnprocessable()->assertJsonValidationErrors('parent_code');
        }
    }

    public function test_public_region_lookup_uses_cached_result_without_a_database_query(): void
    {
        $result = ['items' => [['code' => '44', 'name' => '广东省', 'level' => 1, 'leaf' => false]], 'version' => RegionLogic::DATA_VERSION];
        $store = Mockery::mock();
        $store->shouldReceive('get')->once()->with('regions:'.RegionLogic::DATA_VERSION.':children:root')->andReturn($result);
        Cache::shouldReceive('store')->once()->with('redis')->andReturn($store);
        $this->getJson('/api/regions')->assertOk()->assertExactJson(['message' => '操作成功', 'data' => $result]);
    }

    public function test_cached_empty_children_are_a_hit_too(): void
    {
        $result = ['items' => [], 'version' => RegionLogic::DATA_VERSION];
        $store = Mockery::mock();
        $store->shouldReceive('get')->once()->with('regions:'.RegionLogic::DATA_VERSION.':children:440106001001')->andReturn($result);
        Cache::shouldReceive('store')->once()->with('redis')->andReturn($store);
        $this->getJson('/api/regions?parent_code=440106001001')->assertOk()->assertJsonPath('data.items', []);
    }

    public function test_bundled_endpoints_can_be_served_entirely_from_redis(): void
    {
        $result = ['groups' => (object) ['' => []], 'version' => RegionLogic::DATA_VERSION];
        $store = Mockery::mock();
        $store->shouldReceive('get')->once()->with('regions:'.RegionLogic::DATA_VERSION.':bootstrap')->andReturn($result);
        $store->shouldReceive('get')->once()->with('regions:'.RegionLogic::DATA_VERSION.':subtree:440117')->andReturn($result);
        Cache::shouldReceive('store')->twice()->with('redis')->andReturn($store);
        $this->getJson('/api/regions/bootstrap')->assertOk()->assertJsonPath('data.version', RegionLogic::DATA_VERSION);
        $this->getJson('/api/regions/subtree?parent_code=440117')->assertOk()->assertJsonPath('data.version', RegionLogic::DATA_VERSION);
    }
}
