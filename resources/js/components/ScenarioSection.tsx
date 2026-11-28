// §5.5 Секция 4 — Сценарий к цели (v1.1: сверху вниз, от денег).
import { useState, type ReactNode } from 'react';
import { formatValue, money, parseInput, percent, signedPercent, toInput } from '../lib/format';
import { usePost } from '../lib/usePost';
import type { FlowProps, ScenarioValue, ScenarioValueKey, Stage } from '../types';
import { useMode } from '../lib/mode';
import { largestRemainderPercents } from '../lib/simple';
import { useViewLabel } from './DecompositionSection';
import { Button, FieldError, Section, Spinner } from './ui';

const sourceStages: Stage[] = ['acquisition', 'retention', 'development'];

// Строки таблицы расчёта: ключ и отступ (вложенность как в SPEC §5.5).
const tableRows: { key: ScenarioValueKey; indent: number; hint?: string }[] = [
    { key: 'revenue', indent: 0 },
    { key: 'new_revenue', indent: 1 },
    { key: 'clients', indent: 2 },
    { key: 'leads', indent: 2 },
    { key: 'retention_revenue', indent: 1, hint: 'количество неизвестно → рост в %' },
    { key: 'development_revenue', indent: 1 },
    { key: 'development_units', indent: 2 },
];

export default function ScenarioSection({ props }: { props: FlowProps }) {
    const { scenario, baseline: b } = props;
    const { input, result, warnings, base } = scenario;
    const serverErrors = props.errors ?? {};
    const { busy, post } = usePost();
    const { isSimple } = useMode();
    const viewLabel = useViewLabel();

    const values = new Map(result.values.map((v) => [v.key, v]));
    const factOf = (k: ScenarioValueKey) => values.get(k)?.fact ?? null;

    // SPEC v1.9 п. 4: доли как в простом режиме — вводятся удержание и развитие целыми %, новые = остаток.
    // По умолчанию — доли факта выбранного вида, округлённые методом наибольшего остатка (сумма 100).
    const baseRows = props.decomposition[base].rows;
    const factShares = largestRemainderPercents(sourceStages.map((s) => baseRows.find((r) => r.stage === s)?.revenue ?? 0));
    const startShares = input.sharesBp ? input.sharesBp.map((bp) => Math.round(bp / 100)) : factShares;

    const [form, setForm] = useState({
        target: toInput(input.targetProfit / 1_000_000),
        retention: String(startShares[1]),
        development: String(startShares[2]),
        conversion: toInput(input.conversionBp / 100),
        avgNew: toInput(input.avgNew / 1000),
        avgDev: toInput(input.avgDev / 1000),
    });
    const [clientErrors, setClientErrors] = useState<Record<string, string>>({});
    const errors = { ...serverErrors, ...clientErrors };

    const isShare = (v: string) => /^\d{1,3}$/.test(v.trim());
    const retention = Number(form.retention.trim());
    const development = Number(form.development.trim());
    const sharesValid = isShare(form.retention) && isShare(form.development) && retention + development <= 100;
    const newShare = sharesValid ? 100 - retention - development : null;
    const atFact = sharesValid && retention === factShares[1] && development === factShares[2];

    const resetShares = () => setForm({ ...form, retention: String(factShares[1]), development: String(factShares[2]) });

    const submit = () => {
        const target = parseInput(form.target);
        const conversion = parseInput(form.conversion);
        const avgNew = parseInput(form.avgNew);
        const avgDev = parseInput(form.avgDev);

        const e: Record<string, string> = {};
        const positive = (n: number) => Number.isFinite(n) && n > 0;
        if (!positive(target)) e.target_profit = 'Введите прибыль больше нуля';
        if (!isShare(form.retention) || !isShare(form.development)) e.shares = 'Доли — целые проценты от 0 до 100';
        else if (retention + development > 100) e.shares = 'Удержание и развитие вместе — не больше 100%';
        if (!positive(conversion) || conversion > 100) e.conversion = 'Конверсия — от 0 до 100%';
        if (!positive(avgNew)) e.avg_new = 'Введите чек больше нуля';
        if (!positive(avgDev)) e.avg_dev = 'Введите чек больше нуля';
        setClientErrors(e);
        if (Object.keys(e).length > 0) return;

        post('/scenario', {
            target_profit: Math.round(target * 1_000_000),
            // Как в простом режиме: [новые, удержание, развитие] целыми процентами, новые — остаток.
            shares: [100 - retention - development, retention, development],
            conversion,
            avg_new: Math.round(avgNew * 1000),
            avg_dev: Math.round(avgDev * 1000),
        });
    };

    const SOURCE_REVENUE = new Set<ScenarioValueKey>(['new_revenue', 'retention_revenue', 'development_revenue']);
    const flagged = new Set(warnings.flatMap((w) => w.valueKeys));
    const labelOf = (k: ScenarioValueKey) => values.get(k)?.label ?? k;
    const inputCls = 'w-24 rounded-md border border-line-strong bg-raised px-2 py-1 text-right tabular-nums';

    return (
        <Section title="4. Сценарий к цели" aside={<Spinner show={busy} />}>
            <p className="mb-4 text-sm text-muted">
                База сценария: вид «{viewLabel[base]}» (меняется переключателем в секции 3). Расчёт сверху вниз: цель → выручка → источники →
                штуки → лиды.
            </p>

            <div className="overflow-x-auto">
                <table className="w-full min-w-[36rem] text-sm">
                    <thead>
                        <tr className="text-left text-muted">
                            <th className="py-1 pr-3 font-medium">Вход</th>
                            <th className="py-1 pr-3 font-medium" />
                            <th className="py-1 pr-3 text-right font-medium">факт</th>
                            <th className="py-1 text-right font-medium">отклонение</th>
                        </tr>
                    </thead>
                    <tbody>
                        <InputRow label="Целевая прибыль" error={errors.target_profit} fact={money(b.profit, false)} value={values.get('target_profit')}>
                            <input className={inputCls} inputMode="decimal" value={form.target} onChange={(e) => setForm({ ...form, target: e.target.value })} /> млн ₽
                        </InputRow>
                        <InputRow
                            label="Пропорции источников"
                            error={errors.shares}
                            fact={factShares.map((s) => `${s}%`).join(' / ')}
                        >
                            <div className="flex flex-wrap items-center gap-2">
                                {(
                                    [
                                        ['retention', 'Удерж.'],
                                        ['development', 'Разв.'],
                                    ] as const
                                ).map(([key, name]) => (
                                    <label key={key} className="flex items-center gap-1">
                                        {name}
                                        <input
                                            className="w-16 rounded-md border border-line-strong bg-raised px-2 py-1 text-right tabular-nums"
                                            inputMode="numeric"
                                            value={form[key]}
                                            onChange={(e) => setForm({ ...form, [key]: e.target.value })}
                                        />
                                        %
                                    </label>
                                ))}
                                <span className="tabular-nums">
                                    Новые — остаток: <b>{newShare === null ? '—' : `${newShare}%`}</b>
                                </span>
                                {atFact ? (
                                    <span className="text-xs text-muted">по умолчанию — доли выбранного вида</span>
                                ) : (
                                    <Button variant="ghost" onClick={resetShares}>
                                        сбросить к факту
                                    </Button>
                                )}
                            </div>
                        </InputRow>
                        <InputRow label="Конверсия лид → клиент" error={errors.conversion} fact={formatFact(factOf('conversion'), 'bp')} value={values.get('conversion')}>
                            <input className={inputCls} inputMode="decimal" value={form.conversion} onChange={(e) => setForm({ ...form, conversion: e.target.value })} /> %
                        </InputRow>
                        <InputRow label="Средний чек новых" error={errors.avg_new} fact={formatFact(factOf('avg_new'), 'rub')} value={values.get('avg_new')}>
                            <input className={inputCls} inputMode="decimal" value={form.avgNew} onChange={(e) => setForm({ ...form, avgNew: e.target.value })} /> тыс. ₽
                        </InputRow>
                        <InputRow label="Средний чек развития" error={errors.avg_dev} fact={formatFact(factOf('avg_dev'), 'rub')} value={values.get('avg_dev')}>
                            <input className={inputCls} inputMode="decimal" value={form.avgDev} onChange={(e) => setForm({ ...form, avgDev: e.target.value })} /> тыс. ₽
                        </InputRow>
                    </tbody>
                </table>
            </div>
            <div className="mt-3 flex justify-end">
                <Button variant="primary" disabled={busy} onClick={submit}>
                    Пересчитать
                </Button>
            </div>

            <h3 className="mt-5 mb-1 font-semibold">Расчёт</h3>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[36rem] text-sm">
                    <thead>
                        <tr className="border-b border-line-strong text-left text-muted">
                            <th className="py-1.5 pr-3 font-medium">Величина</th>
                            <th className="py-1.5 pr-3 text-right font-medium">нужно</th>
                            <th className="py-1.5 pr-3 text-right font-medium">факт</th>
                            <th className="py-1.5 text-right font-medium">отклонение</th>
                        </tr>
                    </thead>
                    <tbody>
                        {tableRows.map(({ key, indent, hint }) => {
                            const v = values.get(key);
                            if (!v) return null;
                            // Выручка трёх источников подсвечивается по одному правилу — рост выше порога W1
                            // (раньше развитие подсвечивалось по W3, а новые — нет). Остальные строки — по предупреждениям.
                            const hot = SOURCE_REVENUE.has(key)
                                ? v.deviationBp !== null && v.deviationBp > scenario.w1ThresholdBp
                                : flagged.has(key);
                            return (
                                <tr key={key} className={`border-b border-line ${hot ? 'bg-warn-bg' : ''}`}>
                                    <td className="py-1.5 pr-3" style={{ paddingLeft: `${indent * 1.25}rem` }}>
                                        {v.label}
                                        {key === 'revenue' && (
                                            <span className="text-xs text-muted">
                                                {' '}
                                                (= {money(input.targetProfit, false)} / {percent(b.marginBp)})
                                            </span>
                                        )}
                                        {hint && <span className="text-xs text-muted"> ({hint})</span>}
                                    </td>
                                    <td className="py-1.5 pr-3 text-right tabular-nums">{formatValue(v.value, v.unit)}</td>
                                    <td className="py-1.5 pr-3 text-right text-muted tabular-nums">{v.fact === null ? 'факт неизвестен' : formatValue(v.fact, v.unit)}</td>
                                    <td className={`py-1.5 text-right tabular-nums ${hot ? 'font-semibold text-warn-fg' : ''}`}>
                                        {v.deviationBp === null ? '—' : signedPercent(v.deviationBp)}
                                        {v.fact === null && v.deviationBp !== null && <span className="block text-xs font-normal text-muted">по выручке источника</span>}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            {result.fixed > 0 && (
                <p className="mt-2 text-sm text-muted">
                    Возврат и не разнесено постоянны (как в факте): {money(result.fixed, false)}. На источники делится{' '}
                    {money(result.targetRevenue - result.fixed, false)}.
                </p>
            )}

            <h3 className="mt-5 mb-1 font-semibold">Предупреждения</h3>
            {warnings.length === 0 ? (
                <p className="text-sm text-muted">Нет: сценарий опирается на факт.</p>
            ) : (
                <ul className="space-y-2">
                    {warnings.map((w) => (
                        <li key={w.code} className="rounded-md border border-warn-line bg-warn-bg px-3 py-2 text-sm text-warn-fg">
                            <b>⚠{isSimple ? '' : ` ${w.code}.`}</b> {w.text}
                            {w.valueKeys.length > 0 && (
                                <div className="mt-0.5 text-xs text-warn-fg">Сработало на: {w.valueKeys.map(labelOf).join(', ')}</div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

function formatFact(value: number | null, unit: 'rub' | 'bp'): string {
    return value === null ? '—' : formatValue(value, unit);
}

function InputRow({
    label,
    error,
    fact,
    value,
    children,
}: {
    label: string;
    error?: string;
    fact: string;
    value?: ScenarioValue;
    children: ReactNode;
}) {
    return (
        <tr className="border-t border-line align-top">
            <td className="py-2 pr-3">{label}</td>
            <td className="py-2 pr-3">
                {children}
                <FieldError message={error} />
            </td>
            <td className="py-2 pr-3 text-right text-muted tabular-nums">{fact}</td>
            <td className="py-2 text-right tabular-nums">{value?.deviationBp == null ? '' : signedPercent(value.deviationBp)}</td>
        </tr>
    );
}
