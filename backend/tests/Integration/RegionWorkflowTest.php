<?php

namespace Tests\Integration;

use App\Modules\Region\Logic\Api\RegionLogic;
use App\Modules\Region\Model\RegionModel;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

final class RegionWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BALLMATE_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Requires MySQL and imported region data.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Requires dedicated ballmate database.');
        }
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_complete_source_is_imported_with_five_valid_levels(): void
    {
        $manifest = json_decode(file_get_contents(database_path('sql/regions-2023.manifest.json')), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($manifest['total'], RegionModel::where('data_version', RegionLogic::DATA_VERSION)->count());
        $counts = RegionModel::selectRaw('level, count(*) as total')->groupBy('level')->orderBy('level')->pluck('total')->map(fn ($value) => (int) $value)->all();
        self::assertSame(array_values($manifest['counts']), $counts);
        $knownParents = RegionModel::where('level', '<', 5)->pluck('code')->all();
        $parents = RegionModel::where('level', '>', 1)->distinct()->pluck('parent_code')->all();
        self::assertSame([], array_values(array_diff($parents, $knownParents)));
    }

    public function test_five_levels_load_in_order_and_the_second_read_hits_cache(): void
    {
        $repository = new Repository(new ArrayStore);
        Cache::shouldReceive('store')->with('redis')->andReturn($repository);
        DB::enableQueryLog();
        $root = $this->getJson('/api/regions')->assertOk()->assertJsonCount(31, 'data.items')->json('data');
        $queries = count(DB::getQueryLog());
        $this->getJson('/api/regions')->assertOk()->assertJsonPath('data', $root);
        self::assertSame($queries, count(DB::getQueryLog()));
        $this->getJson('/api/regions?parent_code=44')->assertOk()->assertJsonFragment(['name' => '广州市']);
        $this->getJson('/api/regions?parent_code=4401')->assertOk()->assertJsonFragment(['name' => '天河区']);
        $town = $this->getJson('/api/regions?parent_code=440106')->assertOk()->json('data.items.0');
        self::assertSame(4, $town['level']);
        self::assertFalse($town['leaf']);
        $village = $this->getJson('/api/regions?parent_code='.$town['code'])->assertOk()->json('data.items.0');
        self::assertSame(5, $village['level']);
        self::assertTrue($village['leaf']);
        $this->getJson('/api/regions?parent_code='.$village['code'])->assertOk()->assertJsonPath('data.items', []);
        $this->getJson('/api/regions?parent_code=99')->assertOk()->assertJsonPath('data.items', []);
        DB::disableQueryLog();
    }

    public function test_redis_outage_falls_back_to_mysql(): void
    {
        $store = Mockery::mock();
        $store->shouldReceive('get')->once()->andThrow(new \RuntimeException('simulated Redis outage'));
        $store->shouldNotReceive('put');
        Cache::shouldReceive('store')->once()->with('redis')->andReturn($store);
        $this->getJson('/api/regions?parent_code=44')->assertOk()->assertJsonFragment(['name' => '广州市']);
    }

    public function test_bootstrap_returns_all_first_three_levels_without_claiming_county_children_are_loaded(): void
    {
        Cache::shouldReceive('store')->with('redis')->andReturn(new Repository(new ArrayStore));
        $result = $this->getJson('/api/regions/bootstrap')->assertOk()->assertJsonMissingPath('data.groups.440106')->json('data.groups');
        self::assertCount(31, $result['']);
        self::assertSame(3351, array_sum(array_map('count', $result)));
        self::assertContains('广州市', array_column($result['44'], 'name'));
        self::assertContains('从化区', array_column($result['4401'], 'name'));
    }

    public function test_county_bundle_includes_all_towns_and_villages_with_cached_second_read(): void
    {
        Cache::shouldReceive('store')->with('redis')->andReturn(new Repository(new ArrayStore));
        DB::enableQueryLog();
        try {
            $result = $this->getJson('/api/regions/subtree?parent_code=440117')->assertOk()->assertJsonCount(10, 'data.groups.440117')->json('data.groups');
            self::assertContains('太平镇', array_column($result['440117'], 'name'));
            self::assertContains('钱岗村委会', array_column($result['440117111'], 'name'));
            self::assertSame(RegionModel::where('code', 'like', '440117%')->where('level', '>=', 4)->count(), array_sum(array_map('count', $result)));
            $queries = count(DB::getQueryLog());
            $this->getJson('/api/regions/subtree?parent_code=440117')->assertOk();
            self::assertSame($queries, count(DB::getQueryLog()));
            $this->getJson('/api/regions/subtree?parent_code=990000')->assertOk()->assertJsonPath('data.groups.990000', []);
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_real_redis_persists_lookup_and_prevents_second_database_read(): void
    {
        if (getenv('BALLMATE_REDIS_TESTS') !== '1') {
            $this->markTestSkipped('Requires Redis.');
        }
        $store = Cache::store('redis');
        $store->getStore()->setPrefix('ballmate_region_test_'.bin2hex(random_bytes(6)).'_');
        $key = 'regions:'.RegionLogic::DATA_VERSION.':children:440106';
        $bundleKeys = ['regions:'.RegionLogic::DATA_VERSION.':bootstrap', 'regions:'.RegionLogic::DATA_VERSION.':subtree:440117'];
        try {
            DB::enableQueryLog();
            $first = RegionLogic::list('440106');
            self::assertNotEmpty($first['items']);
            self::assertSame($first, $store->get($key));
            $queries = count(DB::getQueryLog());
            self::assertGreaterThan(0, $queries);
            self::assertSame($first, RegionLogic::list('440106'));
            self::assertSame($queries, count(DB::getQueryLog()));
            self::assertGreaterThan(0, $store->getStore()->connection()->ttl($store->getStore()->getPrefix().$key));
            foreach (['bootstrap', 'subtree'] as $index => $type) {
                $lookup = fn () => $type === 'bootstrap' ? RegionLogic::bootstrap() : RegionLogic::subtree('440117');
                $bundle = $lookup();
                self::assertEquals($bundle, $store->get($bundleKeys[$index]));
                $queries = count(DB::getQueryLog());
                self::assertEquals($bundle, $lookup());
                self::assertSame($queries, count(DB::getQueryLog()));
            }
        } finally {
            $store->forget($key);
            foreach ($bundleKeys as $bundleKey) {
                $store->forget($bundleKey);
            }
            DB::disableQueryLog();
            Cache::purge('redis');
        }
    }
}
