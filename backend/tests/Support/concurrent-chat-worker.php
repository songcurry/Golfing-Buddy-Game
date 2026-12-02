<?php

use App\Model\UserModel;
use App\Modules\Chat\Logic\Api\ChatLogic;
use App\Modules\Chat\Model\ConversationModel;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[$script,$actorId,$targetId,$action,$nonce,$tag] = $argv;
try {
    $user = UserModel::findOrFail((int) $actorId);
    if (! str_starts_with($user->email, "process-$tag-")) {
        throw new RuntimeException('Invalid test actor');
    }
    $app['request']->setUserResolver(fn () => $user);
    if ($action === 'direct') {
        $target = UserModel::findOrFail((int) $targetId);
        if (! str_starts_with($target->email, "process-$tag-")) {
            throw new RuntimeException('Invalid test peer');
        }
        $result = ChatLogic::direct($target->id);
        echo json_encode(['id' => $result['id']], JSON_THROW_ON_ERROR);
    } elseif ($action === 'send') {
        $conversation = ConversationModel::findOrFail((int) $targetId);
        if ($conversation->type !== 'direct' || $conversation->members()->count() !== 2 || $conversation->members()->whereHas('user', fn ($query) => $query->where('email', 'like', "process-$tag-%"))->count() !== 2) {
            throw new RuntimeException('Invalid test conversation');
        }
        $result = ChatLogic::send(['body' => '临时并发聊天消息', 'client_id' => $nonce], $conversation->id);
        echo json_encode(['id' => $result['id']], JSON_THROW_ON_ERROR);
    } else {
        throw new RuntimeException('Invalid action');
    }
} catch (Throwable $error) {
    fwrite(STDERR, get_class($error).': '.$error->getMessage());
    exit(1);
}
