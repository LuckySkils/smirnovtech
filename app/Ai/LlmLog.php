<?php

namespace App\Ai;

use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;

/** Отдельный лог storage/logs/llm.log (канал строится в коде, config/logging.php не трогаем). Ключ и заголовки сюда не пишутся. */
final class LlmLog
{
    public static function channel(): LoggerInterface
    {
        return Log::build([
            'driver' => 'single',
            'path' => storage_path('logs/llm.log'),
            'level' => 'debug',
            'replace_placeholders' => true,
        ]);
    }
}
