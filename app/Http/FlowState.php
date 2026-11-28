<?php

namespace App\Http;

use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\Policy;
use App\Domain\Decomposition\ScenarioInput;
use Illuminate\Contracts\Session\Session;

/**
 * Состояние прототипа в сессии (SPEC §7, без БД): операции с историей и ответами модели,
 * выбранный вид, вход сценария.
 */
final class FlowState
{
    private const OPS = 'flow.operations';

    private const VIEW = 'flow.view';

    private const SCENARIO = 'flow.scenario';

    private const CHAT = 'flow.chat';

    public function __construct(private readonly Session $session, private readonly Baseline $baseline) {}

    /** @return array<string, Operation> по id, в порядке baseline */
    public function operations(): array
    {
        $stored = $this->session->get(self::OPS, []);
        $ops = [];
        foreach ($this->baseline->operations as $seed) {
            $ops[$seed->id] = isset($stored[$seed->id])
                ? Operation::fromArray($stored[$seed->id])
                : Operation::fresh($seed);
        }

        return $ops;
    }

    public function operation(string $id): ?Operation
    {
        return $this->operations()[$id] ?? null;
    }

    public function save(Operation $op): void
    {
        $stored = $this->session->get(self::OPS, []);
        $stored[$op->seed->id] = $op->toArray();
        $this->session->put(self::OPS, $stored);
    }

    public function view(): Policy
    {
        return Policy::tryFrom((string) $this->session->get(self::VIEW, config('decomposition.default_view')))
            ?? Policy::Task;
    }

    public function setView(Policy $view): void
    {
        $this->session->put(self::VIEW, $view->value);
    }

    public function scenarioInput(): ?ScenarioInput
    {
        $a = $this->session->get(self::SCENARIO);

        return is_array($a) ? ScenarioInput::fromArray($a) : null;
    }

    public function setScenarioInput(?ScenarioInput $in): void
    {
        $in === null ? $this->session->forget(self::SCENARIO) : $this->session->put(self::SCENARIO, $in->toArray());
    }

    /** Лента чата (SPEC §5.3a): [{id, role, kind, text, operationId, question, at}] */
    public function chat(): array
    {
        return $this->session->get(self::CHAT, []);
    }

    /**
     * @param 'user'|'system' $role
     * @param 'text'|'info'|'warning'|'question'|'analysis' $kind
     */
    public function addChat(string $role, string $kind, string $text, ?string $operationId = null, ?array $question = null, ?string $simpleText = null): void
    {
        $chat = $this->chat();
        $chat[] = [
            'id' => 'm'.(count($chat) + 1),
            'role' => $role,
            'kind' => $kind,
            'text' => $text,
            'operationId' => $operationId,
            'question' => $question,
            'simpleText' => $simpleText,   // SPEC v1.6: текст для простого режима (null — как text)
            'at' => now()->toIso8601String(),
        ];
        $this->session->put(self::CHAT, $chat);
    }

    /** @return string[] id свободных слотов (описание из чата ещё не введено) */
    public function slotsFree(): array
    {
        return array_values(array_map(
            fn (Operation $o) => $o->seed->id,
            array_filter($this->operations(), fn (Operation $o) => ! $o->isOccupied()),
        ));
    }

    public function reset(): void
    {
        $this->session->forget([self::OPS, self::VIEW, self::SCENARIO, self::CHAT]);
    }
}
