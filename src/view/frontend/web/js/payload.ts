// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
export type Decoder<T> = (value: unknown) => T;

export type Decoded<D> = D extends Decoder<infer T> ? T : never;

export type Fields = Record<string, Decoder<unknown>>;

export type Shape<F extends Fields> = { [K in keyof F]: Decoded<F[K]> };

const DECIMAL_TEXT = /^-?\d+(\.\d+)?$/;

const TRUE_VALUES: readonly unknown[] = [true, 1, "1", "true"];

const FALSE_VALUES: readonly unknown[] = [false, 0, "0", "false", ""];

const finite = (number: number): number | null => (Number.isFinite(number) ? number : null);

const toNumber = (value: unknown): number | null => {
    if (typeof value === "number") {
        return finite(value);
    }
    return typeof value === "string" && DECIMAL_TEXT.test(value) ? finite(Number(value)) : null;
};

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === "object" && value !== null && !Array.isArray(value);

const isPlainObject = (value: unknown): value is Record<string, unknown> => {
    if (!isRecord(value)) {
        return false;
    }
    try {
        const prototype = Object.getPrototypeOf(value);
        return prototype === null || Object.getPrototypeOf(prototype) === null;
    } catch {
        return false;
    }
};

export function int<F = number>(fallback: F): Decoder<number | F> {
    return (value) => {
        const number = toNumber(value);
        return number !== null && Number.isInteger(number) ? number : fallback;
    };
}

export function num<F = number>(fallback: F): Decoder<number | F> {
    return (value) => toNumber(value) ?? fallback;
}

export function bool<F = boolean>(fallback: F): Decoder<boolean | F> {
    return (value) => {
        if (TRUE_VALUES.includes(value)) {
            return true;
        }
        return FALSE_VALUES.includes(value) ? false : fallback;
    };
}

export function text<F = string>(fallback: F): Decoder<string | F> {
    return (value) => {
        if (typeof value === "string") {
            return value;
        }
        return typeof value === "number" && Number.isFinite(value) ? String(value) : fallback;
    };
}

export function list<T>(item: Decoder<T>): Decoder<NonNullable<T>[]> {
    return (value) => {
        if (!Array.isArray(value)) {
            return [];
        }
        return value.map(item).filter((decoded): decoded is NonNullable<T> => decoded != null);
    };
}

export function map<T>(item: Decoder<T>): Decoder<Record<string, NonNullable<T>>> {
    return (value) => {
        if (typeof value !== "object" || value === null) {
            return {};
        }
        return Object.fromEntries(
            Object.entries(value)
                .map(([key, entry]) => [key, item(entry)] as const)
                .filter((entry): entry is readonly [string, NonNullable<T>] => entry[1] != null),
        );
    };
}

const decodeFields = <F extends Fields>(fields: F, value: Record<string, unknown>): Shape<F> =>
    Object.fromEntries(
        Object.entries(fields).map(([key, field]) => [
            key,
            field(Object.hasOwn(value, key) ? value[key] : undefined),
        ]),
    ) as Shape<F>;

export function shape<F extends Fields>(fields: F): Decoder<Shape<F> | null> {
    return (value) => (isRecord(value) ? { ...value, ...decodeFields(fields, value) } : null);
}

export function strictShape<F extends Fields>(fields: F): Decoder<Shape<F> | null> {
    return (value) => {
        if (!isPlainObject(value)) {
            return null;
        }
        try {
            return decodeFields(fields, value);
        } catch {
            return null;
        }
    };
}
