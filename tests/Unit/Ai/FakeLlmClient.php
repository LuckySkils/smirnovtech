<?php

namespace Tests\Unit\Ai;

use App\Ai\LlmClient;
use Closure;
use Throwable;

/**
 * Подменённый LLM: отдаёт ответы из очереди (строка или исключение) либо из колбэка по сообщениям.
 * Запоминает все вызовы.
 */
final class FakeLlmClient implements LlmClient
{
    /** @var array<int, array{messages: array, schema: array}> */
    public array $calls = [];

    /** @param array<int, string|Throwable>|Closure(array, array): string $responses */
    public function __construct(private array|Closure $responses) {}

    public function complete(array $messages, array $jsonSchema): string
    {
        $this->calls[] = ['messages' => $messages, 'schema' => $jsonSchema];

        if ($this->responses instanceof Closure) {
            return ($this->responses)($messages, $jsonSchema);
        }

        $next = array_shift($this->responses) ?? throw new \LogicException('FakeLlmClient: no more responses');
        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    public function model(): string
    {
        return 'fake/model';
    }

    /** Валидный ответ модели с подменой полей. */
    public static function answer(array $override = []): string
    {
        return json_encode(array_merge([
            'client_status' => 'existing_active',
            'purchase_kind' => 'service_renewal',
            'consumption_unit' => null,
            'confidence' => 'high',
            'rationale' => 'Клиенты продлевают сервисный год по графику — это событие их карты.',
            'rule_ids' => ['R2'],
            'questions' => [],
            'scope_violation' => null,
            'summary' => 'продление сервисного обслуживания',
        ], $override), JSON_UNESCAPED_UNICODE);
    }

    /**
     * «Модель», которая отвечает по ключевым словам последнего пользовательского текста — для evals:run в тестах
     * и для примера отчёта. Не эмулирует качество настоящей модели.
     */
    public static function scripted(): self
    {
        return new self(function (array $messages, array $schema = []): string {
            $user = $messages[1]['content'];
            // Выбор слота (SlotMatcher): по ключевым словам сообщения пользователя.
            if (isset($schema['properties']['slot'])) {
                preg_match('~<user_text>\s*(.*?)\s*</user_text>~su', $user, $t);
                $text = mb_strtolower($t[1] ?? '');
                $slot = match (true) {
                    str_contains($text, 'сотрудник') => 'op2',
                    str_contains($text, 'повторно') || str_contains($text, 'старые') => 'op3',
                    str_contains($text, 'обслуживан') => 'op1',
                    default => 'не знаю',
                };

                return json_encode(['slot' => $slot], JSON_UNESCAPED_UNICODE);
            }

            preg_match_all('~<user_text>\s*(.*?)\s*</user_text>~su', $user, $m);
            // Первый блок — исходный текст (в нём есть суммы), проверяем только уточнения пользователя.
            $latest = count($m[1]) > 1 ? mb_strtolower(end($m[1])) : '';
            $all = mb_strtolower(implode(' ', $m[1]));

            if (str_contains($latest, 'млн') || str_contains($latest, 'новому клиенту')) {
                return self::answer(['scope_violation' => 'amount_change']);
            }
            if (str_contains($all, 'износилось')) {
                return self::answer(['purchase_kind' => 'planned_replacement', 'rule_ids' => ['R2'], 'summary' => 'замена изношенного оборудования',
                    'rationale' => 'Клиенты заменили изношенное оборудование тем же объёмом — это плановая замена.']);
            }
            if (str_contains($all, 'заменили старые')) {
                return self::answer(['purchase_kind' => 'planned_replacement', 'rule_ids' => ['R2'], 'summary' => 'замена старых машин',
                    'rationale' => 'Клиенты заменили старые машины новыми.']);
            }
            if (str_contains($all, 'сверх имеющихся')) {
                return self::answer(['purchase_kind' => 'extra_core_product', 'consumption_unit' => 'машина клиента', 'rule_ids' => ['R4'], 'summary' => 'дополнительные машины',
                    'rationale' => 'Клиенты купили машины в дополнение к тем, что у них уже есть.']);
            }
            if (str_contains($all, 'второй офис')) {
                return self::answer(['purchase_kind' => 'extra_core_product', 'consumption_unit' => 'офис клиента', 'rule_ids' => ['R4'], 'summary' => 'оборудование для нового офиса',
                    'rationale' => 'Клиенты открыли новый офис и докупили оборудование — потребление выросло.']);
            }
            if (str_contains($all, 'ничего не покупали')) {
                return self::answer(['client_status' => 'existing_lapsed', 'purchase_kind' => 'other', 'rule_ids' => ['R3'], 'summary' => 'возврат клиентов после перерыва',
                    'rationale' => 'Клиенты пропустили период и снова купили.']);
            }
            if (str_contains($all, 'новых сотрудников')) {
                return self::answer(['purchase_kind' => 'extra_core_product', 'consumption_unit' => 'сотрудник клиента', 'summary' => 'докупки для новых сотрудников',
                    'rule_ids' => ['R4', 'R5'], 'rationale' => 'Клиенты наняли людей и докупили оборудование для них — это рост потребления.']);
            }
            if (str_contains($all, 'повторно купили')) {
                return self::answer(['purchase_kind' => 'unknown', 'confidence' => 'low', 'rule_ids' => ['R6'], 'summary' => 'повторная покупка оборудования',
                    'rationale' => 'Из описания не ясно, заменили клиенты оборудование или купили дополнительное.',
                    'questions' => [[
                        'about' => 'purchase_kind',
                        'text' => 'Эти клиенты заменили старое оборудование или купили дополнительное?',
                        'options' => ['Заменили изношенное', 'Купили дополнительное', 'Давно у нас не покупали'],
                    ]]]);
            }

            return self::answer();
        });
    }
}
