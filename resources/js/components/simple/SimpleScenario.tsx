// SPEC §5.0 v1.3, шаг 4 «Сценарий» в простом режиме: ползунки с отметкой факта, пересчёт при отпускании.
import { useState } from 'react';
import { count, toInput } from '../../lib/format';
import { plural, short, warningPhrase } from '../../lib/simple';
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

export default function SimpleScenario({ props }: { props: FlowProps }) {
    const { scenario, baseline: b } = props;
    const { input, result, warnings, base } = scenario;
    const { busy, post } = usePost();

    const values = new Map(result.values.map((v) => [v.key, v]));
    const factOf = (k: ScenarioValueKey) => values.get(k)?.fact ?? null;

    // Фактические доли источников — по выручкам этапов вида, на котором построен сценарий.
    const baseRows = props.decomposition[base].rows;
    const sourceRevenue = sourceStages.map((s) => baseRows.find((r) => r.stage === s)?.revenue ?? 0);
    const sourceTotal = sourceRevenue.reduce((a, x) => a + x, 0) || 1;
    const factShares = sourceRevenue.map((r) => (r * 100) / sourceTotal);
    const startShares = input.sharesBp ? input.sharesBp.map((bp) => bp / 100) : factShares;

    const [form, setForm] = useState({
        conversion: input.conversionBp / 100,
        avgNew: input.avgNew / 1000,
        avgDev: input.avgDev / 1000,
        retention: startShares[1],
        development: startShares[2],
    });
    const [sharesTouched, setSharesTouched] = useState(input.sharesBp !== null);
    const newShare = 100 - form.retention - form.development;

    const submit = (next = form, touched = sharesTouched) => {
        const shares = [100 - next.retention - next.development, next.retention, next.development];
        post('/scenario', {
            target_profit: input.targetProfit,
            shares: touched ? shares : null,
            conversion: next.conversion,
            avg_new: Math.round(next.avgNew * 1000),
            avg_dev: Math.round(next.avgDev * 1000),
        });
    };

    const setShare = (key: 'retention' | 'development', v: number) => {
        const other = key === 'retention' ? form.development : form.retention;
        setSharesTouched(true);
        setForm({ ...form, [key]: Math.min(v, 100 - other) });
    };

    const leads = values.get('leads');
    const revenue = values.get('revenue');
    const clients = values.get('clients');
    const errors = props.errors ?? {};
    const error = scenarioFields.map((k) => errors[k]).find(Boolean);

    const commit = () => submit(form, sharesTouched);

    return (
        <div>
            <div className="grid gap-x-8 gap-y-5 md:grid-cols-2">
                <Slider
                    label="Конверсия лид → клиент"
                    spec={ranges.conversion}
                    value={form.conversion}
                    fact={(factOf('conversion') ?? b.conversionBp) / 100}
                    format={(v) => `${toInput(v, 1)}%`}
                    onChange={(v) => setForm({ ...form, conversion: v })}
                    onCommit={commit}
                    disabled={busy}
                />
                <Slider
                    label="Средний чек новых"
                    spec={ranges.avgNew}
                    value={form.avgNew}
                    fact={(factOf('avg_new') ?? b.avgNew) / 1000}
                    format={(v) => `${toInput(v, 0)} тыс.`}
                    onChange={(v) => setForm({ ...form, avgNew: v })}
                    onCommit={commit}
                    disabled={busy}
                />
                <Slider
                    label="Средний чек развития"
                    spec={ranges.avgDev}
                    value={form.avgDev}
                    fact={(factOf('avg_dev') ?? b.crmDevAvg) / 1000}
                    format={(v) => `${toInput(v, 0)} тыс.`}
                    onChange={(v) => setForm({ ...form, avgDev: v })}
                    onCommit={commit}
                    disabled={busy}
                />
                <div />
                <Slider
                    label="Доля удержания"
                    spec={ranges.share}
                    value={form.retention}
                    fact={factShares[1]}
                    format={(v) => `${toInput(v, 0)}%`}
                    onChange={(v) => setShare('retention', v)}
                    onCommit={commit}
                    disabled={busy}
                />
                <Slider
                    label="Доля развития"
                    spec={ranges.share}
                    value={form.development}
                    fact={factShares[2]}
                    format={(v) => `${toInput(v, 0)}%`}
                    onChange={(v) => setShare('development', v)}
                    onCommit={commit}
                    disabled={busy}
                />
            </div>
            <p className="mt-2 text-sm text-muted">
                Доля новых — остаток: <b className="text-fg-soft">{toInput(newShare, 0)}%</b> (сейчас {toInput(factShares[0], 0)}%)
            </p>

            {error && <p className="mt-3 text-sm text-danger-fg">{error}</p>}

            <div className="mt-6 rounded-lg border border-line bg-raised p-4">
                <div className="flex items-center gap-3">
                    <p className="text-2xl font-semibold">
                        {leads ? (
                            <>
                                Нужно {count(leads.value)} {plural(leads.value, ['лид', 'лида', 'лидов'])} в год — сейчас {count(leads.fact ?? b.leads)}
                            </>
                        ) : (
                            '—'
                        )}
                    </p>
                    <Spinner show={busy} />
                </div>
                <p className="mt-1 text-fg-soft">
                    {revenue && <>Выручка {short(revenue.value)} (сейчас {short(revenue.fact ?? b.revenue)})</>}
                    {revenue && clients && ' · '}
                    {clients && (
                        <>
                            Новых клиентов {count(clients.value)} (сейчас {count(clients.fact ?? b.newClients)})
                        </>
                    )}
                </p>
            </div>

            {warnings.length > 0 && (
                <ul className="mt-3 space-y-1">
                    {warnings.slice(0, 4).map((w) => (
                        <li key={w.code} className="rounded-md border border-warn-line bg-warn-bg px-3 py-1.5 text-sm text-warn-fg">
                            ⚠ {warningPhrase(w, values)}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function Slider({
    label,
    spec,
    value,
    fact,
    format,
    onChange,
    onCommit,
    disabled,
}: {
    label: string;
    spec: SliderSpec;
    value: number;
    fact: number;
    format: (v: number) => string;
    onChange: (v: number) => void;
    onCommit: () => void;
    disabled: boolean;
}) {
    const pos = ((clamp(fact, spec) - spec.min) * 100) / (spec.max - spec.min);
    return (
        <label className="block">
            <span className="flex items-baseline justify-between text-sm">
                <span className="text-fg-soft">{label}</span>
                <b className="tabular-nums">{format(value)}</b>
            </span>
            <input
                type="range"
                className="mt-1 w-full accent-accent"
                min={spec.min}
                max={spec.max}
                step={spec.step}
                value={clamp(value, spec)}
                disabled={disabled}
                onChange={(e) => onChange(Number(e.target.value))}
                onPointerUp={onCommit}
                onKeyUp={(e) => {
                    if (e.key.startsWith('Arrow') || e.key === 'Home' || e.key === 'End' || e.key.startsWith('Page')) onCommit();
                }}
            />
            {/* Отметка факта на шкале */}
            <span className="relative block h-5 text-xs text-muted">
                <span className="absolute top-0 -translate-x-1/2 whitespace-nowrap" style={{ left: `${pos}%` }}>
                    ▲ факт {format(fact)}
                </span>
            </span>
        </label>
    );
}
