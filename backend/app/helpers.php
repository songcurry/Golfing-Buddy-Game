<?php

use Illuminate\Database\Eloquent\Model;

function get_msectime(): int
{
    return (int) floor(microtime(true) * 1000);
}
function set_save_data(Model $model, array $data, array $exceptedKey = [], array $htmlKey = []): void
{
    foreach ($data as $key => $value) {
        if (in_array($key, $exceptedKey, true)) {
            continue;
        }
        // HTML is never rendered as trusted markup; plain user content is preserved.
        $model->setAttribute($key, $value);
    }
}
