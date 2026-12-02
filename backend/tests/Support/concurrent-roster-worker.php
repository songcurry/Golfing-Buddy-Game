<?php

use App\Exceptions\ApiException;
use App\Logic\Api\GameLogic;
use App\Model\GameModel;
use App\Model\UserModel;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script,$userId,$gameId,$action,$tag] = $argv;
try {
    $user = UserModel::findOrFail((int) $userId);
    $game = GameModel::findOrFail((int) $gameId);
    if (! str_starts_with($user->email, "process-$tag-") || $game->title !== "process-$tag") {
        throw new RuntimeException('Invalid test scope.');
    }
    $app['request']->setUserResolver(fn ($guard = null) => $user);
    $result = match ($action) {
        'join' => GameLogic::join((int) $gameId),
        'leave' => (function () use ($gameId) {
            GameLogic::leave((int) $gameId);

            return ['status' => 'left'];
        })(),
        'edit' => (function () use ($gameId, $argv) {
            try {
                return ['status' => 'edited', ...GameLogic::edit(json_decode($argv[5], true, 512, JSON_THROW_ON_ERROR), (int) $gameId)];
            } catch (ApiException $error) {
                return ['status' => 'rejected', 'http_status' => $error->status];
            }
        })(),
        default => throw new RuntimeException('Unsupported action.'),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage());
    exit(1);
}
