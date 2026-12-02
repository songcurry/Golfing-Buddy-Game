<?php

namespace App\Modules\Chat\Model;

use App\Model\BaseModel;
use App\Model\UserModel;

/**
 * @property int $id
 * @property int $conversation_id
 * @property int $sender_id
 * @property string $client_id
 * @property string $body
 * @property int $created_at
 * @property int $updated_at
 * @property int $is_on
 */
class MessageModel extends BaseModel
{
    protected $table = 'chat_messages';

    protected $hidden = ['client_id'];

    protected $casts = ['id' => 'integer', 'conversation_id' => 'integer', 'sender_id' => 'integer', 'created_at' => 'integer', 'updated_at' => 'integer', 'is_on' => 'integer'];

    public function sender()
    {
        return $this->belongsTo(UserModel::class, 'sender_id')->where('is_on', 1);
    }

    public function conversation()
    {
        return $this->belongsTo(ConversationModel::class, 'conversation_id')->where('is_on', 1);
    }
}
