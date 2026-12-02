<?php

use App\Enums\PostReactionType;
use App\Model\UserModel;
use App\Modules\Community\Logic\Api\PostLogic;
use App\Modules\Community\Model\PostModel;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script, $userId, $postId, $type, $tag] = $argv;
try {
    $user = UserModel::findOrFail((int) $userId);
    $post = PostModel::findOrFail((int) $postId);
    if (! str_starts_with($user->email, "process-$tag-") || $post->title !== "process-$tag" || ! in_array($type, [PostReactionType::LIKE, PostReactionType::FAVORITE], true)) {
        throw new RuntimeException('Invalid test scope.');
    }
    $app['request']->setUserResolver(fn () => $user);
    echo json_encode(PostLogic::reaction($post->id, $type, true), JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage());
    exit(1);
}
