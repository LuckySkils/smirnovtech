<?php

namespace App\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/** OpenRouter (OpenAI-совместимый API): POST {base_url}/chat/completions, temperature 0, строгий JSON-ответ. */
final class OpenRouterClient implements LlmClient
{
    public function complete(array $messages, array $jsonSchema): string
    {
        $cfg = config('llm');
        $key = (string) ($cfg['api_key'] ?? '');
        $model = (string) ($cfg['model'] ?? '');
        if ($key === '' || $model === '') {
            throw new LlmException('LLM не настроена: задайте LLM_API_KEY и LLM_MODEL');
        }

        $payload = [
            'model' => $model,
            'temperature' => 0,
            'messages' => $messages,
            'response_format' => $this->responseFormat((string) ($cfg['response_format'] ?? 'json_schema'), $jsonSchema),
        ];

        $log = LlmLog::channel();
        $log->info('llm.request', ['model' => $model, 'messages' => $messages, 'response_format' => $payload['response_format']['type']]);

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->timeout((int) ($cfg['timeout'] ?? 30))
                ->post(rtrim((string) $cfg['base_url'], '/').'/chat/completions', $payload)
                ->throw();
        } catch (ConnectionException $e) {
            $log->error('llm.connection_error', ['message' => $e->getMessage()]);
            throw new LlmException('Модель недоступна: нет соединения или истёк таймаут', previous: $e);
        } catch (RequestException $e) {
            $status = $e->response->status();
            $log->error('llm.http_error', ['status' => $status, 'body' => mb_substr($e->response->body(), 0, 2000)]);
            throw new LlmException("Модель вернула ошибку HTTP {$status}", previous: $e);
        }

        $content = $response->json('choices.0.message.content');
        $log->info('llm.response', ['content' => $content, 'usage' => $response->json('usage')]);

        if (! is_string($content) || trim($content) === '') {
            throw new LlmException('Модель вернула пустой ответ');
        }

        return $content;
    }

    public function model(): string
    {
        return (string) config('llm.model');
    }

    private function responseFormat(string $mode, array $schema): array
    {
        if ($mode === 'json_object') {
            return ['type' => 'json_object'];
        }

        // Имя схемы — из title (operation_facts, slot_choice), иначе прежнее.
        $name = preg_match('~^[A-Za-z0-9_-]{1,64}$~', (string) ($schema['title'] ?? '')) ? $schema['title'] : 'operation_facts';
        unset($schema['$schema'], $schema['title']);

        return [
            'type' => 'json_schema',
            'json_schema' => ['name' => $name, 'strict' => true, 'schema' => self::forProvider($schema)],
        ];
    }

    /**
     * Строгий режим провайдеров (Anthropic, Google) не принимает ограничения длины, шаблоны и количества элементов.
     * Провайдеру уходит каркас схемы (типы, enum, required), полную схему проверяет ResponseValidator.
     */
    public static function forProvider(array $schema): array
    {
        foreach (['maxLength', 'minLength', 'pattern', 'maxItems', 'minItems'] as $k) {
            unset($schema[$k]);
        }
        foreach ($schema as $k => $v) {
            if (is_array($v)) {
                $schema[$k] = self::forProvider($v);
            }
        }

        return $schema;
    }
}
