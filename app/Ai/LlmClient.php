<?php

namespace App\Ai;

use Illuminate\Container\Attributes\Bind;

/**
 * Клиент OpenAI-совместимого chat completions API.
 * По умолчанию контейнер подставляет OpenRouterClient (атрибут Bind), в тестах — фейк через app()->instance().
 */
#[Bind(OpenRouterClient::class)]
interface LlmClient
{
    /**
     * @param array<int, array{role: string, content: string}> $messages
     * @param array<string, mixed> $jsonSchema JSON-схема ответа (response.schema.json)
     * @return string сырой текст ответа модели (content первого choice)
     *
     * @throws LlmException
     */
    public function complete(array $messages, array $jsonSchema): string;

    /** Имя модели — для отчёта evals. */
    public function model(): string;
}
