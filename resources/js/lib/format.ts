// Форматтеры для вывода. Деньги приходят в целых рублях, доли — в bp (1% = 100).
import type { Unit } from '../types';

const nf = (digits: number) =>
    new Intl.NumberFormat('ru-RU', { minimumFractionDigits: digits, maximumFractionDigits: digits });

const nfMax = (digits: number) => new Intl.NumberFormat('ru-RU', { maximumFractionDigits: digits });

/** 18 000 000 → «18,0 млн ₽», 5 333 333 → «5,33 млн ₽», 100 000 → «100 тыс. ₽». */
export function money(rub: number, withCurrency = true): string {
    const sign = rub < 0 ? '−' : '';
    const abs = Math.abs(rub);
    let text: string;
    if (abs >= 1_000_000) {
        // Один знак, если число им точно описывается; иначе два (5,33 млн, а не 5,3 млн).
        const hundredths = Math.round(abs / 10_000);
        text = `${nf(hundredths % 10 === 0 ? 1 : 2).format(abs / 1_000_000)} млн`;
    } else if (abs >= 1_000) {
        text = `${nfMax(1).format(abs / 1_000)} тыс.`;
    } else {
        text = nfMax(0).format(abs);
    }
    return `${sign}${text}${withCurrency ? ' ₽' : ''}`;
}

/** Целое с разрядами: 5333333 → «5 333 333». */
export function count(n: number): string {
    return nfMax(0).format(n);
}

/** bp → проценты: 2000 → «20%», 6667 → «67%» (digits = 1 → «66,7%»). */
export function percent(bp: number, digits = 0): string {
    return `${nfMax(digits).format(bp / 100)}%`;
}

/** Отклонение со знаком: 3333 → «+33%», −500 → «−5%», 0 → «0%». */
export function signedPercent(bp: number, digits = 0): string {
    const rounded = Number((bp / 100).toFixed(digits));
    if (rounded === 0) return '0%';
    return `${rounded > 0 ? '+' : '−'}${nfMax(digits).format(Math.abs(rounded))}%`;
}

/** Значение метрики по её единице. */
export function formatValue(value: number | null, unit: Unit): string {
    if (value === null) return '—';
    if (unit === 'rub') return money(value, false);
    if (unit === 'bp') return percent(value);
    return count(value);
}

/** Разбор числа из поля ввода: «6,0» → 6, «» → NaN. */
export function parseInput(text: string): number {
    const cleaned = text.replace(/\s/g, '').replace(',', '.');
    return cleaned === '' ? NaN : Number(cleaned);
}

/** Число для поля ввода: 6 → «6», 66.67 → «66,67». */
export function toInput(n: number, digits = 2): string {
    return nfMax(digits).format(n).replace(/\s/g, '');
}
