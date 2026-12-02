<?php

namespace App\Modules\Region\Logic\Api;

use App\Exceptions\ApiException;
use App\Modules\Region\Model\RegionModel;
use Illuminate\Support\Facades\Cache;

class RegionLogic
{
    public const DATA_VERSION = '2023-06-30-v1';

    public static function list(string $parentCode): array
    {
        $key = 'regions:'.self::DATA_VERSION.':children:'.($parentCode ?: 'root');

        return self::cached($key, function () use ($parentCode) {
            $items = self::query()->where('parent_code', $parentCode)->orderBy('code')->get(['code', 'name', 'level', 'has_children'])->map(fn ($region) => self::present($region))->all();
            if ($parentCode === '' && ! $items) {
                throw new ApiException('地址库尚未导入，请稍后重试或手动填写地址', 503);
            }

            return ['items' => $items, 'version' => self::DATA_VERSION];
        });
    }

    public static function bootstrap(): array
    {
        return self::cached('regions:'.self::DATA_VERSION.':bootstrap', function () {
            $rows = self::query()->where('level', '<=', 3)->orderBy('code')->get(['code', 'parent_code', 'name', 'level', 'has_children']);
            if ($rows->isEmpty()) {
                throw new ApiException('地址库尚未导入，请稍后重试或手动填写地址', 503);
            }

            return self::group($rows, '');
        });
    }

    public static function subtree(string $parentCode): array
    {
        return self::cached('regions:'.self::DATA_VERSION.':subtree:'.$parentCode, function () use ($parentCode) {
            $rows = self::query()->where('code', 'like', $parentCode.'%')->where('level', '>=', 4)->orderBy('code')->get(['code', 'parent_code', 'name', 'level', 'has_children']);

            return self::group($rows, $parentCode);
        });
    }

    private static function query()
    {
        return RegionModel::where('is_on', 1)->where('data_version', self::DATA_VERSION);
    }

    private static function present(RegionModel $region): array
    {
        return ['code' => $region->code, 'name' => $region->name, 'level' => $region->level, 'leaf' => ! $region->has_children];
    }

    private static function group($rows, string $root): array
    {
        $groups = [$root => []];
        foreach ($rows as $region) {
            $groups[$region->parent_code][] = self::present($region);
            if ($region->level < ($root === '' ? 3 : 5)) {
                $groups[$region->code] ??= [];
            }
        }

        // Preserve numeric region codes as JSON object keys, including an unknown subtree.
        return ['groups' => (object) $groups, 'version' => self::DATA_VERSION];
    }

    private static function cached(string $key, \Closure $load): array
    {
        $cacheAvailable = true;
        try {
            $cached = Cache::store('redis')->get($key);
            if (is_array($cached)) {
                return $cached;
            }
        } catch (\Throwable $exception) {
            $cacheAvailable = false;
            report($exception);
        }

        $result = $load();
        $count = isset($result['items']) ? count($result['items']) : array_sum(array_map('count', (array) $result['groups']));
        if ($cacheAvailable) {
            try {
                Cache::store('redis')->put($key, $result, $count ? 86400 : 60);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $result;
    }
}
