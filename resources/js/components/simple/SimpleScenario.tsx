// SPEC §5.0 v1.3 + v1.5, шаг 4 «Сценарий» в простом режиме: цель по прибыли, ползунки с полями ввода и отметкой факта,
// список «Что нужно для цели» и цепочка расчёта новых. Пересчёт при отпускании ползунка и при blur/Enter в поле.
import { useState } from 'react';
import { parseInput, signedPercent, toInput } from '../../lib/format';
import { deviationOf, goalNeeds, growth, growthWarn, largestRemainderPercents, newClientsChain, short, warningPhrase } from '../../lib/simple';
import { usePost } from '../../lib/usePost';
import type { FlowProps, ScenarioValueKey, Stage } from '../../types';
import { Spinner } from '../ui';

const sourceStages: Stage[] = ['acquisition', 'retention', 'development'];
const scenarioFields = ['target_profit', 'shares', 'conversion', 'avg_new', 'avg_dev'];

interface SliderSpec {
    min: number;
    max: number;
    step: number;
}

const ranges = {
    conversion: { min: 5, max: 50, step: 1 },
    avgNew: { min: 50, max: 200, step: 5 },
    avgDev: { min: 20, max: 150, step: 5 },
    share: { min: 0, max: 60, step: 1 },
} satisfies Record<string, SliderSpec>;

const clamp = (v: number, { min, max }: SliderSpec) => Math.min(max, Math.max(min, v));
/** Ширина бегунка ползунка — совпадает с --thumb в .range-slider (resources/css/app.css). */
const THUMB_PX = 16;

interface Form {
    targetProfit: number; // млн
    conversion: number; // %
    avgNew: number; // тыс.
    avgDev: number; // тыс.
    retention: number; // целые %
    development: number; // целые %
}

interface FieldProps {
    value: number;
    onChange: (v: number) => void;
    onCommit: (v: number) => void;
    disabled: boolean;
}

export default function SimpleScenario({ props }: { props: FlowProps }) {
    const { scenario, baseline: b } = props;
    const { input, result, warnings, base, w1ThresholdBp } = scenario;
    const { busy, post } = usePost();

    const values = new Map(result.values.map((v) => [v.key, v]));
    const factOf = (k: ScenarioValueKey) => values.get(k)?.fact ?? null;

    // Фактические доли источников вида, на котором построен сценарий, — целыми процентами
    // методом наибольшего остатка (сумма 100): 12 : 4 : 2 → 67 / 22 / 11.
    const baseRows = props.decomposition[base].rows;
    const factShares = largestRemainderPercents(sourceStages.map((s) => baseRows.find((r) => r.stage === s)?.revenue ?? 0));
    const startShares = input.sharesBp ? input.sharesBp.map((bp) => Math.round(bp / 100)) : factShares;

    const [form, setForm] = useState<Form>({
        targetProfit: input.targetProfit / 1_000_000,
        conversion: input.conversionBp / 100,
        avgNew: input.avgNew / 1000,
        avgDev: input.avgDev / 1000,
        retention: startShares[1],
        development: startShares[2],
    });
    const newShare = 100 - form.retention - form.development;

    // Простой режим всегда отправляет доли целыми процентами (SPEC v1.5 п. 3), не null.
    const submit = (next: Form) => {
        post('/scenario', {
            target_profit: Math.round(next.targetProfit * 1_000_000),
            shares: [100 - next.retention - next.development, next.retention, next.development],
            conversion: next.conversion,
            avg_new: Math.round(next.avgNew * 1000),
            avg_dev: Math.round(next.avgDev * 1000),
        });
    };

    const shareValue = (key: 'retention' | 'development', v: number) => {
        const other = key === 'retention' ? form.development : form.retention;
        return Math.max(0, Math.min(Math.round(v), 100 - other));
    };

    const field = (key: 'targetProfit' | 'conversion' | 'avgNew' | 'avgDev'): FieldProps => ({
        value: form[key],
        onChange: (v) => setForm((f) => ({ ...f, [key]: v })),
        onCommit: (v) => submit({ ...form, [key]: v }),
        disabled: busy,
    });

    const shareField = (key: 'retention' | 'development'): FieldProps => ({
        value: form[key],
        onChange: (v) => setForm((f) => ({ ...f, [key]: shareValue(key, v) })),
        onCommit: (v) => submit({ ...form, [key]: shareValue(key, v) }),
        disabled: busy,
    });

    const errors = props.errors ?? {};
    const error = scenarioFields.map((k) => errors[k]).find(Boolean);
    const revenue = values.get('revenue');
    const needs = goalNeeds(values, w1ThresholdBp);
    const chain = newClientsChain(values);
    // W1 в простом режиме заменён значками ⚠ в списке (SPEC v1.5 п. 4); W2–W5 — одной фразой.
    const shownWarnings = warnings.filter((w) => w.code !== 'W1');

    return (
        <div>
            <div className="mb-5 flex flex-wrap items-center gap-3">
                <span className="font-medium">Цель по прибыли</span>
                <NumberInput {...field('targetProfit')} digits={2} min={0.01} suffix="млн" ariaLabel="Цель по прибыли, млн" />
                <span className="text-sm text-muted">сейчас {short(b.profit)}</span>
            </div>

            <div className="grid gap-x-8 gap-y-5 md:grid-cols-2">
                {/* SPEC v1.6 п. 1: у вводимых рычагов — прирост к факту и ⚠ при росте выше порога W1, как у строк итога. */}
                <Slider label="Конверсия лид → клиент" spec={ranges.conversion} fact={(factOf('conversion') ?? b.conversionBp) / 100} digits={1} suffix="%" threshold={w1ThresholdBp} {...field('conversion')} />
                <Slider label="Средний чек новых" spec={ranges.avgNew} fact={(factOf('avg_new') ?? b.avgNew) / 1000} digits={0} suffix="тыс." threshold={w1ThresholdBp} {...field('avgNew')} />
                <Slider label="Средний чек развития" spec={ranges.avgDev} fact={(factOf('avg_dev') ?? b.crmDevAvg) / 1000} digits={0} suffix="тыс." threshold={w1ThresholdBp} {...field('avgDev')} />
                <div />
                <Slider label="Доля удержания" spec={ranges.share} fact={factShares[1]} digits={0} suffix="%" {...shareField('retention')} />
                <Slider label="Доля развития" spec={ranges.share} fact={factShares[2]} digits={0} suffix="%" {...shareField('development')} />
            </div>
            <p className="mt-2 text-sm text-muted">
                Доля новых — остаток: <b className="text-fg-soft">{newShare}%</b> (сейчас {factShares[0]}%)
            </p>

            {error && <p className="mt-3 text-sm text-danger-fg">{error}</p>}

            <div className="mt-6 rounded-lg border border-line bg-raised p-4">
                <div className="flex items-center gap-3">
                    <h3 className="text-lg font-semibold">Что нужно для цели</h3>
                    <Spinner show={busy} />
                </div>
                {revenue && (
                    <p className="mt-0.5 text-sm text-muted">
                        Выручка {short(revenue.value)} — сейчас {short(revenue.fact ?? b.revenue)}
                        {revenue.deviationBp !== null && ` (${signedPercent(revenue.deviationBp)})`}
                    </p>
                )}
                <ul className="mt-3 divide-y divide-line">
                    {needs.map((n) => (
                        <li key={n.label} className="flex flex-wrap items-baseline gap-x-3 py-1.5">
                            <span className="w-44 text-fg-soft">{n.label}</span>
                            <b className="w-24 text-lg tabular-nums">{n.value}</b>
                            <span className="text-sm text-muted">сейчас {n.fact}</span>
                            <span className={`tabular-nums ${n.warn ? 'text-warn-fg' : 'text-fg-soft'}`}>
                                {growth(n.deviationBp)}
                                {n.warn && <span title="Сильно дальше от факта, чем обычный шаг роста"> ⚠</span>}
                            </span>
                            {n.note && <span className="basis-full text-xs text-muted">{n.note}</span>}
                        </li>
                    ))}
                </ul>
                {chain && <p className="mt-3 text-sm text-muted">{chain}</p>}
            </div>

            {shownWarnings.length > 0 && (
                <ul className="mt-3 space-y-1">
                    {shownWarnings.map((w) => (
                        <li key={w.code} className="rounded-md border border-warn-line bg-warn-bg px-3 py-1.5 text-sm text-warn-fg">
                            ⚠ {warningPhrase(w, values)}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * Поле ввода числа, синхронизированное со значением в обе стороны: пока поле редактируется — показывает набранный текст
 * и сразу двигает ползунок; иначе показывает текущее значение (сдвинули ползунок — поле обновилось). Пересчёт — по blur/Enter.
 */
function NumberInput({
    value,
    onChange,
    onCommit,
    disabled,
    digits,
    min = 0,
    suffix,
    ariaLabel,
}: FieldProps & { digits: number; min?: number; suffix: string; ariaLabel: string }) {
    const [text, setText] = useState<string | null>(null); // null — поле не редактируется
    const [start, setStart] = useState(value); // значение на момент фокуса: без правки пересчёт не нужен
    const parsed = text === null ? NaN : parseInput(text);
    const valid = Number.isFinite(parsed) && parsed >= min;

    const commit = () => {
        if (text === null) return;
        setText(null);
        if (valid && parsed !== start) onCommit(parsed);
        else if (!valid) onChange(start); // неверный ввод — вернуть ползунок
    };

    return (
        <span className="inline-flex items-baseline gap-1">
            <input
                type="text"
                inputMode="decimal"
                aria-label={ariaLabel}
                className={`w-20 rounded border bg-raised px-2 py-0.5 text-right tabular-nums ${text !== null && !valid ? 'border-danger-line' : 'border-line-strong'}`}
                value={text ?? toInput(value, digits)}
                disabled={disabled}
                onFocus={() => setStart(value)}
                onChange={(e) => {
                    setText(e.target.value);
                    const v = parseInput(e.target.value);
                    if (Number.isFinite(v) && v >= min) onChange(v);
                }}
                onBlur={commit}
                onKeyDown={(e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        e.currentTarget.blur();
                    }
                }}
            />
            <span className="text-sm text-muted">{suffix}</span>
        </span>
    );
}

function Slider({
    label,
    spec,
    value,
    fact,
    digits,
    suffix,
    onChange,
    onCommit,
    disabled,
    threshold,
}: FieldProps & { label: string; spec: SliderSpec; fact: number; digits: number; suffix: string; threshold?: number }) {
    // Та же формула, что у центра бегунка (.range-slider, --thumb = 16px): p × (100% − thumb) + thumb / 2.
    const p = (clamp(fact, spec) - spec.min) / (spec.max - spec.min);
    const markLeft = `calc(${p} * (100% - ${THUMB_PX}px) + ${THUMB_PX / 2}px)`;
    // Подпись рядом с треугольником не должна уходить за край на узком окне: у краёв выравниваем её внутрь.
    const labelShift = p < 0.2 ? '0%' : p > 0.8 ? '-100%' : '-50%';
    const unit = suffix === '%' ? '%' : ` ${suffix}`;
    // Прирост к факту — только у рычагов с порогом (конверсия, чеки); у долей не показываем.
    const dev = threshold === undefined ? null : deviationOf(value, fact);
    const warn = threshold !== undefined && growthWarn(dev, threshold);
    return (
        <div>
            <span className="flex items-baseline justify-between gap-2 text-sm">
                <span className="text-fg-soft">{label}</span>
                <span className="inline-flex items-baseline gap-2">
                    <NumberInput value={value} onChange={onChange} onCommit={onCommit} disabled={disabled} digits={digits} suffix={suffix} ariaLabel={label} />
                    {dev !== null && (
                        <span className={`w-16 text-right tabular-nums ${warn ? 'text-warn-fg' : 'text-muted'}`} data-testid="lever-growth">
                            {growth(dev)}
                            {warn && <span title="Сильно дальше от факта, чем обычный шаг роста"> ⚠</span>}
                        </span>
                    )}
                </span>
            </span>
            <input
                type="range"
                aria-label={label}
                className="range-slider mt-1"
                min={spec.min}
                max={spec.max}
                step={spec.step}
                value={clamp(value, spec)}
                disabled={disabled}
                onChange={(e) => onChange(Number(e.currentTarget.value))}
                onPointerUp={(e) => onCommit(Number(e.currentTarget.value))}
                onKeyUp={(e) => {
                    if (e.key.startsWith('Arrow') || e.key === 'Home' || e.key === 'End' || e.key.startsWith('Page')) onCommit(Number(e.currentTarget.value));
                }}
            />
            {/* Отметка факта на шкале */}
            <span className="relative block h-8 text-xs text-muted">
                {/* Центр треугольника — ровно под центром бегунка при значении = факт. */}
                <span
                    className="absolute top-0 leading-none"
                    style={{ left: markLeft, transform: 'translateX(-50%)' }}
                    aria-hidden="true"
                    data-testid="fact-mark"
                >
                    ▲
                </span>
                <span
                    className="absolute top-3.5 whitespace-nowrap"
                    style={{ left: markLeft, transform: `translateX(${labelShift})` }}
                >
                    факт {toInput(fact, digits)}
                    {unit}
                </span>
            </span>
        </div>
    );
}
