<?php

namespace App\Ai;

use RuntimeException;

/** Сеть, HTTP-ошибка или пустой ответ провайдера. Текст безопасен для показа: без ключа и заголовков. */
class LlmException extends RuntimeException {}
