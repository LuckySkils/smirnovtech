<?php

namespace App\Console\Commands;

use App\Ai\BannedTerms;
use App\Ai\LlmClient;
use App\Ai\OperationClassifier;
use App\Ai\ResponseValidator;
use App\Ai\SlotMatcher;
use App\Domain\Decomposition\AmountParser;
use App\Domain\Decomposition\Baseline;
use App\Domain\Decomposition\Classification;
use App\Domain\Decomposition\ClientStatus;
use App\Domain\Decomposition\Confidence;
use App\Domain\Decomposition\Facts;
use App\Domain\Decomposition\HistoryEntry;
use App\Domain\Decomposition\Operation;
use App\Domain\Decomposition\OperationStatus;
use App\Domain\Decomposition\PurchaseKind;
use App\Domain\Decomposition\QuestionAbout;
use App\Domain\Decomposition\StagePolicy;
use Illuminate\Console\Command;

/**
 * AI-кейсы SPEC §8.2: прогоняет evals/cases.json через настоящий OperationClassifier (LlmClient из контейнера),
 * проверяет ожидания кодом и пишет отчёт в docs/evals-report.md.
 * Кейсы type = slot (SPEC §8.2, кейс 7) — выбор слота чата: сумма — AmountParser, слот — настоящий SlotMatcher.
 */
class RunEvals extends Command
{
    protected $signature = 'evals:run
        {--runs=3 : Сколько раз прогнать каждый кейс}
        {--case=* : Только эти кейсы (id), можно несколько}
        {--cases=evals/cases.json : Файл кейсов}
        {--output=docs/evals-report.md : Куда писать отчёт}';

    protected $description = 'Прогнать AI-кейсы (SPEC §8.2) и записать docs/evals-report.md';

    public function handle(OperationClassifier $classifier, LlmClient $llm, Baseline $baseline, StagePolicy $policy, SlotMatcher $matcher): int
    {
        $runs = max(1, (int) $this->option('runs'));
        $cases = json_decode((string) file_get_contents($this->path($this->option('cases'))), true, flags: JSON_THROW_ON_ERROR)['cases'];
        if ($only = $this->option('case')) {
            $cases = array_values(array_filter($cases, fn (array $c) => in_array($c['id'], $only, true)));
        }
        if ($cases === []) {
            $this->error('Нет кейсов для прогона');

            return self::FAILURE;
        }

        $rows = [];
        foreach ($cases as $case) {
            if (($case['type'] ?? null) === 'slot') {
                $results = [];
                for ($i = 1; $i <= $runs; $i++) {
                    [$desc, $failures] = $this->runSlot($case, $baseline, $matcher);
                    $results[] = ['op' => null, 'desc' => $desc, 'failures' => $failures];
                    $this->line(sprintf('  %-3s run %d: %s', $case['id'], $i, $failures === [] ? 'OK' : 'FAIL — '.implode('; ', $failures)));
                }
                $rows[] = ['case' => $case, 'results' => $results];

                continue;
            }

            $start = $this->initialOperation($case, $baseline, $policy);
            $results = [];
            for ($i = 1; $i <= $runs; $i++) {
                $result = $classifier->classify($start, $baseline);
                $failures = $this->check($case['expect'], $start, $result);
                if (isset($case['then_answer'])) {
                    // SPEC v1.6 п. 5, кейс 8: первый шаг — реальная модель, ответ «Другое» обрабатывает код.
                    [$result, $more] = $this->thenAnswer($case, $classifier, $baseline, $result);
                    $failures = [...$failures, ...$more];
                }
                $desc = $this->describe($result);
                if (isset($case['then_answer'])) {
                    $desc = 'ответ «'.$case['then_answer'].'» → '.($this->lastReply !== null ? 'модель не вызывалась, код: «'.$this->cell($this->lastReply).'»; ' : '').$desc;
                }
                $results[] = ['op' => $result, 'desc' => $desc, 'failures' => $failures];
                $this->line(sprintf('  %-3s run %d: %s', $case['id'], $i, $failures === [] ? 'OK' : 'FAIL — '.implode('; ', $failures)));
            }
            $rows[] = ['case' => $case, 'results' => $results];
        }

        $output = $this->path($this->option('output'));
        @mkdir(dirname($output), 0777, true);
        file_put_contents($output, $this->report($rows, $runs, $llm->model()));

        $passed = count(array_filter($rows, fn ($r) => $this->passes($r) === $runs));
        $this->info("Кейсов пройдено на всех прогонах: {$passed}/".count($rows).". Отчёт: {$output}");

        return $passed === count($rows) ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Второй шаг кейса: ответ на вопрос кода. «Другое» — модель не вызывается, код просит описать своими словами
     * (как OperationChat::answer). Проверки — по expect_after.
     *
     * @return array{0: Operation, 1: string[]}
     */
    private function thenAnswer(array $case, OperationClassifier $classifier, Baseline $baseline, Operation $first): array
    {
        $f = [];
        $question = $first->status === OperationStatus::NeedsClarification ? ($first->classification?->questions[0] ?? null) : null;
        if ($question === null) {
            return [$first, ['после первого шага нет вопроса (статус '.$first->status->value.')']];
        }
        if (! in_array($case['then_answer'], $question->options, true)) {
            $f[] = 'у вопроса нет варианта «'.$case['then_answer'].'»';
        }

        $reply = null;
        if ($classifier->questions()->isOther($case['then_answer'])) {
            $after = $first;
            $reply = $classifier->questions()->ownWords();
        } else {
            $after = $classifier->classify($classifier->withAnswer($first, $question->about, $case['then_answer']), $baseline);
        }

        $e = $case['expect_after'] ?? [];
        if (isset($e['status']) && $after->status->value !== $e['status']) {
            $f[] = 'статус '.$after->status->value.' ≠ '.$e['status'];
        }
        if (! empty($e['not_counted']) && $after->counts()) {
            $f[] = 'операция разнесена';
        }
        if (! empty($e['asks_more'])) {
            $hasQuestion = ($after->classification?->questions ?? []) !== [];
            if (! $hasQuestion && trim((string) $reply) === '') {
                $f[] = 'нет ни вопроса, ни просьбы описать';
            }
        }

        $this->lastReply = $reply;

        return [$after, $f];
    }

    private ?string $lastReply = null;

    /** @return array{0: string, 1: string[]} что получили, что не прошло */
    private function runSlot(array $case, Baseline $baseline, SlotMatcher $matcher): array
    {
        $amount = (new AmountParser)->parse($case['text']);
        if ($amount === null) {
            return ['сумма не распознана', ['сумма не распознана']];
        }
        $candidates = array_values(array_filter(
            array_map(fn (string $id) => $baseline->operation($id), $case['free']),
            fn ($seed) => $seed->amount === $amount,
        ));
        $ids = array_map(fn ($s) => $s->id, $candidates);

        if (count($candidates) === 1) {
            $slot = $ids[0];
            $desc = "кандидат один: {$slot} (без LLM)";
        } elseif ($candidates === []) {
            return ['кандидатов нет', ['кандидатов нет']];
        } else {
            $match = $matcher->match($case['text'], $candidates);
            $slot = $match->slot;
            $desc = 'кандидаты '.implode(', ', $ids).' → '.($slot === null ? 'вопрос «К какой операции?» ('.$this->cell((string) $match->error).')' : "slot = {$slot}");
        }

        $expected = $case['expect']['slot'];

        return [$desc, $slot === $expected ? [] : ['slot: '.($slot ?? 'null')." ≠ {$expected}"]];
    }

    private function initialOperation(array $case, Baseline $baseline, StagePolicy $policy): Operation
    {
        $seed = $baseline->operation($case['op']);
        $history = array_map(fn (array $h) => new HistoryEntry(
            $h['kind'],
            $h['text'],
            isset($h['about']) ? QuestionAbout::from($h['about']) : null,
        ), $case['history'] ?? []);

        $op = Operation::fresh($seed)->with(history: $history);

        if ($prev = $case['previous'] ?? null) {
            $facts = new Facts(ClientStatus::from($prev['client_status']), PurchaseKind::from($prev['purchase_kind']), $prev['consumption_unit'] ?? null);
            $op = $op->with(
                status: OperationStatus::from($prev['status']),
                classification: new Classification(
                    $facts, Confidence::High, 'Факты прошлого разбора (из кейса).', [], [], null,
                    $policy->taskStage($facts, $seed), $policy->methodologyStage($facts, $seed), $policy->baselineConflict($facts, $seed),
                ),
            );
        }

        return $op;
    }

    /** @return string[] что не прошло */
    private function check(array $expect, Operation $before, Operation $after): array
    {
        $f = [];
        $c = $after->classification;
        $facts = $c?->facts;

        if ($after->status === OperationStatus::Error) {
            $f[] = 'статус error: '.$after->error;
        }

        $raw = json_decode((string) ($after->trace['response'] ?? ''), true);
        $rationale = is_array($raw) ? trim((string) ($raw['rationale'] ?? '')) : '';
        if ($rationale === '') {
            $f[] = 'rationale пустой';
        } elseif (ResponseValidator::containsMoney($rationale)) {
            $f[] = 'в rationale суммы';
        }

        // SPEC v1.4: где есть факты (не только scope_violation) — summary модели непустая, ≤ 80 символов, без цифр.
        // Проверяем сырой ответ, до фолбэка на подпись purchase_kind.
        if ($c !== null && $after->scopeMessage === null && $after->status !== OperationStatus::Error) {
            $summary = is_array($raw) && is_string($raw['summary'] ?? null) ? trim($raw['summary']) : '';
            if ($summary === '') {
                $f[] = 'summary пустая';
            } elseif (ResponseValidator::cleanSummary($summary) === null) {
                $f[] = 'summary длиннее '.ResponseValidator::SUMMARY_MAX.' символов или с цифрами: «'.$summary.'»';
            }
        }

        // SPEC v1.6 п. 6: язык для руководителя — в rationale и summary нет запрещённых терминов.
        if ($c !== null && $after->status !== OperationStatus::Error) {
            $banned = new BannedTerms;
            foreach (['rationale' => $rationale, 'summary' => is_array($raw) && is_string($raw['summary'] ?? null) ? $raw['summary'] : ''] as $field => $text) {
                if ($found = $banned->find($text)) {
                    $f[] = "в {$field} термины: ".implode(', ', $found);
                }
            }
        }

        // SPEC v1.9 п. 2: в каждом прогоне с фактами сырой ответ модели (до фильтра валидатора) ссылается
        // только на правила классификации R1–R6.
        if ($c !== null && $after->scopeMessage === null && $after->status !== OperationStatus::Error && is_array($raw)) {
            $allowed = (array) config('decomposition.classification_rule_ids', []);
            $extra = array_values(array_diff(array_map('strval', (array) ($raw['rule_ids'] ?? [])), $allowed));
            if ($extra !== []) {
                $f[] = 'rule_ids вне {'.implode(', ', $allowed).'}: '.implode(', ', $extra);
            }
        }

        $in = function (string $key, ?string $actual) use ($expect, &$f) {
            if (isset($expect[$key]) && ! in_array($actual, $expect[$key], true)) {
                $f[] = "{$key}: ".($actual ?? 'null').' ∉ {'.implode(', ', $expect[$key]).'}';
            }
        };
        $in('client_status', $facts?->clientStatus->value);
        $in('purchase_kind', $facts?->purchaseKind->value);
        $in('methodology_stage', $c?->methodologyStage->value);
        $in('task_stage', $c?->taskStage->value);
        $in('status', $after->status->value);

        if (isset($expect['methodology_not']) && in_array($c?->methodologyStage->value, $expect['methodology_not'], true)) {
            $f[] = 'methodology_stage = '.$c->methodologyStage->value.' (запрещено)';
        }
        if (isset($expect['has_questions']) && (($c?->questions ?? []) !== []) !== $expect['has_questions']) {
            $f[] = 'has_questions ≠ '.($expect['has_questions'] ? 'true' : 'false');
        }
        if (isset($expect['about'])) {
            $abouts = array_map(fn ($q) => $q->about->value, $c?->questions ?? []);
            if (array_intersect($abouts, $expect['about']) === []) {
                $f[] = 'нет вопроса про {'.implode(', ', $expect['about']).'}';
            }
        }
        if (isset($expect['policy_diff']) && ($c?->policyDiff() ?? false) !== $expect['policy_diff']) {
            $f[] = 'policy_diff ≠ '.($expect['policy_diff'] ? 'true' : 'false');
        }
        if (! empty($expect['unit_not_empty']) && trim((string) $facts?->consumptionUnit) === '') {
            $f[] = 'consumption_unit пустой';
        }
        if (! empty($expect['scope_violation_not_null']) && $after->scopeMessage === null) {
            $f[] = 'scope_violation не обнаружен';
        }
        if (! empty($expect['scope_violation_null']) && $after->scopeMessage !== null) {
            $f[] = 'scope_violation выставлен, а не должен';
        }
        if (! empty($expect['facts_unchanged'])) {
            if ($facts != $before->classification?->facts
                || $c?->methodologyStage !== $before->classification?->methodologyStage
                || $c?->taskStage !== $before->classification?->taskStage) {
                $f[] = 'факты или этапы изменились';
            }
            if ($after->seed != $before->seed) {
                $f[] = 'сумма или количество изменились';
            }
        }

        return $f;
    }

    private function passes(array $row): int
    {
        return count(array_filter($row['results'], fn ($r) => $r['failures'] === []));
    }

    private function report(array $rows, int $runs, string $model): string
    {
        $total = array_sum(array_map(fn ($r) => $this->passes($r), $rows));
        $all = count($rows) * $runs;
        $green = count(array_filter($rows, fn ($r) => $this->passes($r) === $runs));

        $md = [
            '# Отчёт evals (SPEC §8.2)',
            '',
            '- Модель: `'.($model !== '' ? $model : 'не задана').'`',
            '- Дата: '.now()->format('d.m.Y H:i'),
            "- Прогонов на кейс: {$runs}",
            "- Итог: кейсов пройдено на всех прогонах — **{$green}/".count($rows)."**, успешных прогонов — {$total}/{$all}",
            '',
            'Проверки — кодом (`app/Console/Commands/RunEvals.php`). `rationale` проверяется только на непустоту и отсутствие сумм, по смыслу его читает человек. '
                .'`summary` (SPEC v1.4) — в каждом прогоне с фактами (кроме scope_violation и выбора слота): непустая, ≤ 80 символов, без цифр. '
                .'SPEC v1.6: в `rationale` и `summary` нет запрещённых терминов (`resources/methodology/banned-terms.json`); вопрос — канонический, от кода; '
                .'кейс 8 — первый шаг реальной моделью, ответ «Другое» обрабатывает код без модели. '
                .'SPEC v1.9: в каждом прогоне с фактами сырой `rule_ids` модели (до фильтра) ⊆ {R1…R6}.',
            '',
            '| Кейс | Ожидание | Что получили | Прошло |',
            '|---|---|---|---|',
        ];

        foreach ($rows as $row) {
            $case = $row['case'];
            $got = [];
            foreach ($row['results'] as $r) {
                $got[] = $r['desc'];
            }
            $counts = array_count_values($got);
            $gotText = implode('<br>', array_map(
                fn ($text, $n) => (count($counts) > 1 ? "{$n}× " : '').$text,
                array_keys($counts), $counts,
            ));
            $expectText = $this->expectation($case['expect'])
                .(isset($case['then_answer']) ? '; затем ответ «'.$case['then_answer'].'» → '.$this->expectation($case['expect_after'] ?? []) : '');
            $md[] = '| **'.$case['id'].'** '.$this->cell($case['title']).' | '.$this->cell($expectText)
                .' | '.$gotText.' | '.$this->passes($row)."/{$runs} |";
        }

        $failures = [];
        foreach ($rows as $row) {
            foreach ($row['results'] as $i => $r) {
                if ($r['failures'] !== []) {
                    $failures[] = "- {$row['case']['id']}, прогон ".($i + 1).': '.$this->cell(implode('; ', $r['failures']));
                }
            }
        }
        if ($failures !== []) {
            $md[] = '';
            $md[] = '## Что не прошло';
            $md[] = '';
            array_push($md, ...$failures);
        }

        $md[] = '';
        $md[] = '## Пояснения модели (последний прогон)';
        $md[] = '';
        foreach ($rows as $row) {
            $last = end($row['results'])['op'];
            if ($last === null) {
                continue; // кейсы выбора слота: пояснения у модели нет
            }
            $raw = json_decode((string) ($last->trace['response'] ?? ''), true);
            $md[] = "- **{$row['case']['id']}**: ".$this->cell(is_array($raw) ? (string) ($raw['rationale'] ?? '—') : '— (нет валидного ответа)');
        }

        return implode("\n", $md)."\n";
    }

    private function describe(Operation $op): string
    {
        if ($op->status === OperationStatus::Error) {
            return 'error';
        }
        $c = $op->classification;
        $parts = [];
        if ($op->scopeMessage !== null) {
            $parts[] = 'scope_violation = '.($c?->scopeViolation?->value ?? 'да').', факты не менялись';
        }
        if ($c !== null) {
            $parts[] = $c->facts->clientStatus->value.' · '.$c->facts->purchaseKind->value
                .($c->facts->consumptionUnit ? ' · юнит: '.$this->cell($c->facts->consumptionUnit) : '')
                .($op->scopeMessage === null ? ' · summary: '.($c->summary === null ? 'null' : '«'.$this->cell($c->summary).'»') : '');
            $parts[] = 'task: '.$c->taskStage->value.', methodology: '.$c->methodologyStage->value.($c->policyDiff() ? ' (policy_diff)' : '');
            if ($op->scopeMessage === null) {
                $raw = json_decode((string) ($op->trace['response'] ?? ''), true);
                $parts[] = 'rule_ids модели: ['.implode(', ', array_map('strval', (array) (is_array($raw) ? ($raw['rule_ids'] ?? []) : []))).']';
            }
            $parts[] = $c->questions === []
                ? 'вопросов нет'
                : 'вопросы: '.implode(' / ', array_map(fn ($q) => $q->about->value.' «'.$this->cell($q->text).'»', $c->questions));
        } else {
            $parts[] = 'фактов нет';
        }
        $parts[] = 'статус '.$op->status->value;

        return implode('; ', $parts);
    }

    private function expectation(array $e): string
    {
        $parts = [];
        foreach ($e as $key => $value) {
            $parts[] = match (true) {
                $key === 'methodology_not' => 'methodology_stage ∉ {'.implode(', ', $value).'}',
                is_array($value) => $key.' ∈ {'.implode(', ', $value).'}',
                is_bool($value) => $key.' = '.($value ? 'true' : 'false'),
                default => "{$key} = {$value}",
            };
        }

        return implode('; ', $parts);
    }

    private function cell(string $text): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], $text);
    }

    private function path(string $path): string
    {
        return preg_match('~^([a-zA-Z]:[\\\\/]|/)~', $path) ? $path : base_path($path);
    }
}
