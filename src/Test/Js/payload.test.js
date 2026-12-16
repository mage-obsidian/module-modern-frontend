// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
import { describe, it, expect } from "vitest";
import * as payload from "../../view/frontend/web/js/payload.ts";
import {
    bool,
    int,
    list,
    map,
    num,
    shape,
    strictShape,
    text,
} from "../../view/frontend/web/js/payload.ts";

const NOT_DECIMAL_TEXT = [
    "",
    "  ",
    " 7",
    "7 ",
    "0x1A",
    "1e3",
    "Infinity",
    "-Infinity",
    "NaN",
    "abc",
    "7px",
    "+7",
    ".5",
    "5.",
];

const hostile = {
    toString() {
        throw new Error("toString called");
    },
    valueOf() {
        throw new Error("valueOf called");
    },
    [Symbol.toPrimitive]() {
        throw new Error("toPrimitive called");
    },
};

const ODD_VALUES = [undefined, null, NaN, Symbol("odd"), [], [1, 2], {}, hostile, () => 1, 10n];

const FACTORIES = {
    "int(0)": int(0),
    "num(0)": num(0),
    "bool(false)": bool(false),
    "text('')": text(""),
    "list(int(0))": list(int(0)),
    "map(text(''))": map(text("")),
    "shape({ id: int(0) })": shape({ id: int(0) }),
    "strictShape({ id: int(0) })": strictShape({ id: int(0) }),
};

describe("int", () => {
    const decode = int(-1);

    it.each([
        [7, 7],
        [0, 0],
        [-3, -3],
        ["7", 7],
        ["0", 0],
        ["-3", -3],
        ["2.0000", 2],
        ["10.0", 10],
    ])("decodes %j as %j", (value, expected) => {
        expect(decode(value)).toBe(expected);
    });

    it.each([
        [2.5],
        ["2.5"],
        ["2.0001"],
        [Infinity],
        [true],
        [false],
        ...NOT_DECIMAL_TEXT.map((value) => [value]),
    ])("falls back for %j", (value) => {
        expect(decode(value)).toBe(-1);
    });

    it("accepts a null fallback", () => {
        expect(int(null)("x")).toBeNull();
        expect(int(null)("4")).toBe(4);
    });
});

describe("num", () => {
    const decode = num(-1);

    it.each([
        [2.5, 2.5],
        [7, 7],
        ["2.5", 2.5],
        ["2.0000", 2],
        ["-0.75", -0.75],
        ["19.9900", 19.99],
    ])("decodes %j as %j", (value, expected) => {
        expect(decode(value)).toBe(expected);
    });

    it.each([[Infinity], [-Infinity], [true], ...NOT_DECIMAL_TEXT.map((value) => [value])])(
        "falls back for %j",
        (value) => {
            expect(decode(value)).toBe(-1);
        },
    );

    it.each([
        ["400 nines", "9".repeat(400)],
        ["400 negative nines", "-" + "9".repeat(400)],
        ["400 nines with decimals", "9".repeat(400) + ".5"],
    ])("falls back for decimal text too large to be finite: %s", (_, value) => {
        expect(decode(value)).toBe(-1);
    });
});

describe("bool", () => {
    it.each([[true], [1], ["1"], ["true"]])("reads %j as on", (value) => {
        expect(bool(false)(value)).toBe(true);
    });

    it.each([[false], [0], ["0"], ["false"], [""]])("reads %j as off", (value) => {
        expect(bool(true)(value)).toBe(false);
    });

    it.each([[2], ["2"], ["yes"], ["TRUE"], [" 1"]])("falls back for %j", (value) => {
        expect(bool(true)(value)).toBe(true);
        expect(bool(false)(value)).toBe(false);
    });
});

describe("text", () => {
    const decode = text("fallback");

    it.each([
        ["abc", "abc"],
        ["", ""],
        ["7", "7"],
        [7, "7"],
        [2.5, "2.5"],
        [0, "0"],
    ])("decodes %j as %j", (value, expected) => {
        expect(decode(value)).toBe(expected);
    });

    it.each([[Infinity], [true], [false]])("falls back for %j", (value) => {
        expect(decode(value)).toBe("fallback");
    });

    it("gives the same text for an id that arrives as text and as a number", () => {
        expect(decode("7")).toBe(decode(7));
    });
});

describe("list", () => {
    it("decodes every item", () => {
        expect(list(int(0))(["1", 2, "3.0000"])).toEqual([1, 2, 3]);
    });

    it("drops the items its decoder turns into null", () => {
        expect(list(int(null))(["1", "x", 3])).toEqual([1, 3]);
    });

    it("drops an item that is not an object and keeps the others", () => {
        const decode = list(shape({ id: int(0) }));

        expect(decode([{ id: "1" }, "oops", null, 7, [], { id: "2" }])).toEqual([
            { id: 1 },
            { id: 2 },
        ]);
    });

    it.each([[{ 0: "a" }], ["1,2"], [3]])("is empty for %j", (value) => {
        expect(list(text(""))(value)).toEqual([]);
    });
});

describe("map", () => {
    it("decodes every value and keeps the keys", () => {
        expect(map(text(""))({ checkmo: "Check / Money order", banktransfer: 5 })).toEqual({
            checkmo: "Check / Money order",
            banktransfer: "5",
        });
    });

    it("drops the values its decoder turns into null", () => {
        expect(map(int(null))({ a: "1", b: "x" })).toEqual({ a: 1 });
    });

    it("reads an array the way PHP encodes a map whose keys are 0, 1, 2", () => {
        expect(map(text(""))(["first", "second"])).toEqual({ 0: "first", 1: "second" });
    });

    it("reads the empty array PHP encodes for an empty map", () => {
        expect(map(text(""))([])).toEqual({});
    });

    it("keeps a __proto__ key as data", () => {
        const decoded = map(text(""))(JSON.parse('{"__proto__": "x", "a": "b"}'));

        expect(Object.getPrototypeOf(decoded)).toBe(Object.prototype);
        expect(Object.keys(decoded)).toEqual(["__proto__", "a"]);
    });

    it.each([["a"], [3], [true]])("is empty for %j", (value) => {
        expect(map(text(""))(value)).toEqual({});
    });
});

describe("shape", () => {
    const agreement = shape({
        agreementId: int(0),
        mode: int(0),
        checkboxText: text(""),
        active: bool(false),
    });

    it("decodes each declared field", () => {
        expect(
            agreement({ agreementId: "7", mode: "1", checkboxText: "I agree", active: "1" }),
        ).toEqual({
            agreementId: 7,
            mode: 1,
            checkboxText: "I agree",
            active: true,
        });
    });

    it("gives a missing field its fallback", () => {
        expect(agreement({ agreementId: "7" })).toEqual({
            agreementId: 7,
            mode: 0,
            checkboxText: "",
            active: false,
        });
    });

    it("keeps a field it does not declare", () => {
        expect(agreement({ agreementId: "7", region: "eu" })).toMatchObject({
            agreementId: 7,
            region: "eu",
        });
    });

    it("leaves the object it was given untouched", () => {
        const raw = { agreementId: "7", mode: "1" };

        agreement(raw);

        expect(raw).toEqual({ agreementId: "7", mode: "1" });
    });

    it("decodes a nested shape and list", () => {
        const cart = shape({
            summary_count: int(0),
            items: list(shape({ item_id: text(""), qty: num(0) })),
        });

        expect(cart({ summary_count: "2", items: [{ item_id: 41, qty: "2.0000" }] })).toEqual({
            summary_count: 2,
            items: [{ item_id: "41", qty: 2 }],
        });
    });

    it("keeps a __proto__ key as data", () => {
        const decoded = shape({ id: int(0) })(
            JSON.parse('{"__proto__": {"polluted": true}, "id": "1"}'),
        );

        expect(Object.getPrototypeOf(decoded)).toBe(Object.prototype);
        expect(decoded.polluted).toBeUndefined();
        expect(decoded.id).toBe(1);
    });

    it.each([[null], [undefined], ["{}"], [7], [[]], [[{ agreementId: "7" }]]])(
        "is null for %j",
        (value) => {
            expect(agreement(value)).toBeNull();
        },
    );
});

describe("strictShape", () => {
    const message = strictShape({ type: text(undefined), text: text(undefined) });

    it("decodes each declared field", () => {
        expect(message({ type: "error", text: 7 })).toEqual({ type: "error", text: "7" });
    });

    it("drops every field it does not declare", () => {
        const decoded = message({
            type: "error",
            text: "Session expired",
            html: true,
            class: "fixed inset-0",
            nested: { url: "https://evil.test/" },
        });

        expect(Object.keys(decoded).sort()).toEqual(["text", "type"]);
    });

    it("gives a missing field its fallback instead of a value from the prototype", () => {
        const decoded = strictShape({ toString: text("none"), constructor: text("none") })({});

        expect(decoded).toEqual({ toString: "none", constructor: "none" });
    });

    it("keeps a __proto__ key out of the result and the prototype", () => {
        const decoded = message(
            JSON.parse('{"__proto__": {"polluted": true}, "type": "notice", "text": "Hi"}'),
        );

        expect(Object.getPrototypeOf(decoded)).toBe(Object.prototype);
        expect(decoded.polluted).toBeUndefined();
        expect(decoded).toEqual({ type: "notice", text: "Hi" });
    });

    it("decodes a nested strict shape inside a list", () => {
        const section = strictShape({ messages: list(message) });

        expect(
            section({ messages: [{ type: "error", text: "x", extra: 1 }], foreign: "y" }),
        ).toEqual({ messages: [{ type: "error", text: "x" }] });
    });

    it("leaves the object it was given untouched", () => {
        const raw = { type: "error", text: "x", extra: 1 };

        message(raw);

        expect(raw).toEqual({ type: "error", text: "x", extra: 1 });
    });

    it.each([
        [null],
        [undefined],
        ["{}"],
        [7],
        [[]],
        [[{ type: "error" }]],
        [new Date(0)],
        [/error/],
        [new Map()],
        [new Set()],
    ])("is null for %j", (value) => {
        expect(message(value)).toBeNull();
    });

    it("accepts null-prototype plain objects and rejects class instances or throwing getters without throwing", () => {
        const nullProto = Object.assign(Object.create(null), {
            type: "notice",
            text: "ok",
            extra: 1,
        });
        expect(message(nullProto)).toEqual({ type: "notice", text: "ok" });

        class Box {
            type = "notice";
            text = "ok";
        }
        expect(message(new Box())).toBeNull();

        const poisoned = {};
        Object.defineProperty(poisoned, "type", {
            get() {
                throw new Error("boom");
            },
        });
        expect(() => message(poisoned)).not.toThrow();
        expect(message(poisoned)).toBeNull();
    });
});

describe("every factory", () => {
    it.each(Object.entries(FACTORIES))("%s never throws", (_, decode) => {
        for (const value of ODD_VALUES) {
            expect(() => decode(value)).not.toThrow();
        }
    });
});

describe("public API contract", () => {
    it("exposes exactly the documented decoder factories", () => {
        expect(Object.keys(payload).sort()).toEqual([
            "bool",
            "int",
            "list",
            "map",
            "num",
            "shape",
            "strictShape",
            "text",
        ]);
    });
});
