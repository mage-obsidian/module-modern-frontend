// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from "vitest";
import { bindIslandInteraction, settleInteraction } from "mage-obsidian/runtime/islandInteraction.ts";

function mountRoot(html) {
    document.body.innerHTML = `<div id="root">${html}</div>`;
    return document.getElementById("root");
}

function handlersSpy() {
    return { prefetch: vi.fn(), activate: vi.fn() };
}

describe("bindIslandInteraction", () => {
    beforeEach(() => {
        document.body.innerHTML = "";
    });

    it("prefetches on pointer, touch and focus without activating", () => {
        const root = mountRoot('<button id="go" type="button">Go</button>');
        const handlers = handlersSpy();
        bindIslandInteraction(root, handlers);

        root.dispatchEvent(new Event("pointerenter"));
        root.dispatchEvent(new Event("touchstart"));
        root.querySelector("#go").dispatchEvent(new Event("focusin", { bubbles: true }));

        expect(handlers.prefetch).toHaveBeenCalledTimes(1);
        expect(handlers.activate).not.toHaveBeenCalled();
    });

    it("activates once on the first click and ignores the rest", () => {
        const root = mountRoot('<button id="go" type="button">Go</button>');
        const handlers = handlersSpy();
        bindIslandInteraction(root, handlers);
        const button = root.querySelector("#go");

        button.click();
        button.click();

        expect(handlers.activate).toHaveBeenCalledTimes(1);
        expect(handlers.activate.mock.calls[0][0]).toMatchObject({ type: "click", target: button });
    });

    it("activates on a key press and on typing", () => {
        const first = mountRoot('<input id="q" name="q">');
        const keyHandlers = handlersSpy();
        bindIslandInteraction(first, keyHandlers);
        first.querySelector("#q").dispatchEvent(new KeyboardEvent("keydown", { key: "a", bubbles: true }));
        expect(keyHandlers.activate).toHaveBeenCalledTimes(1);

        const second = mountRoot('<input id="q" name="q">');
        const inputHandlers = handlersSpy();
        bindIslandInteraction(second, inputHandlers);
        second.querySelector("#q").dispatchEvent(new Event("input", { bubbles: true }));
        expect(inputHandlers.activate).toHaveBeenCalledTimes(1);
    });

    it("activates when a text field receives focus but not a button", () => {
        const root = mountRoot('<button id="go" type="button">Go</button><input id="q" name="q">');
        const handlers = handlersSpy();
        bindIslandInteraction(root, handlers);

        root.querySelector("#go").dispatchEvent(new Event("focusin", { bubbles: true }));
        expect(handlers.activate).not.toHaveBeenCalled();

        root.querySelector("#q").dispatchEvent(new Event("focusin", { bubbles: true }));
        expect(handlers.activate).toHaveBeenCalledTimes(1);
    });

    it("captures the typed text and caret of the field being used", () => {
        const root = mountRoot('<input id="q" name="q">');
        const input = root.querySelector("#q");
        const handlers = handlersSpy();
        bindIslandInteraction(root, handlers);

        input.focus();
        input.value = "boots";
        input.setSelectionRange(2, 4);
        input.dispatchEvent(new Event("input", { bubbles: true }));
        const trigger = handlers.activate.mock.calls[0][0];
        input.value = "boots and";
        input.setSelectionRange(9, 9);
        input.dispatchEvent(new Event("input", { bubbles: true }));

        expect(trigger.field).toMatchObject({
            value: "boots and",
            selectionStart: 9,
        });
        trigger.dispose();
    });

    it("captures the text and caret present when the field activated the island", () => {
        const root = mountRoot('<input id="q" name="q">');
        const input = root.querySelector("#q");
        const handlers = handlersSpy();
        bindIslandInteraction(root, handlers);
        input.value = "boots";
        input.setSelectionRange(2, 4);
        input.dispatchEvent(new Event("input", { bubbles: true }));

        expect(handlers.activate.mock.calls[0][0].field).toMatchObject({
            id: "q",
            name: "q",
            value: "boots",
            selectionStart: 2,
            selectionEnd: 4,
        });
        handlers.activate.mock.calls[0][0].dispose();
    });

    it("stops listening after release", () => {
        const root = mountRoot('<button id="go" type="button">Go</button>');
        const handlers = handlersSpy();
        const release = bindIslandInteraction(root, handlers);

        release();
        root.querySelector("#go").click();

        expect(handlers.activate).not.toHaveBeenCalled();
    });
});

describe("settleInteraction", () => {
    it("repeats the click on a control that survived the mount, exactly once", () => {
        const root = mountRoot('<button id="go" type="button">Go</button>');
        const button = root.querySelector("#go");
        const clicks = vi.fn();
        button.addEventListener("click", clicks);

        settleInteraction(root, { type: "click", target: button, field: null });

        expect(clicks).toHaveBeenCalledTimes(1);
    });

    it("does not resubmit a form: submit buttons and links keep their native action", () => {
        const root = mountRoot(
            '<form id="f"><button id="submit" type="submit">Send</button></form><a id="link" href="#x">x</a>',
        );
        const clicks = vi.fn();
        root.addEventListener("click", clicks);

        settleInteraction(root, { type: "click", target: root.querySelector("#submit"), field: null });
        settleInteraction(root, { type: "click", target: root.querySelector("#link"), field: null });

        expect(clicks).not.toHaveBeenCalled();
    });

    it("activates the control that replaced a summary the mount threw away, once", () => {
        const root = mountRoot('<details><summary id="old">Estimate</summary></details>');
        const handlers = handlersSpy();
        bindIslandInteraction(root, handlers);
        root.querySelector("#old").click();
        const trigger = handlers.activate.mock.calls[0][0];

        root.innerHTML = '<details><summary id="fresh">Estimate</summary></details>';
        const clicks = vi.fn();
        root.querySelector("#fresh").addEventListener("click", clicks);
        settleInteraction(root, trigger);

        expect(clicks).toHaveBeenCalledTimes(1);
    });

    it("leaves a summary alone when the mount kept it, since the browser already toggled it", () => {
        const root = mountRoot('<details><summary id="same">Estimate</summary></details>');
        const handlers = handlersSpy();
        bindIslandInteraction(root, handlers);
        root.querySelector("#same").click();
        const trigger = handlers.activate.mock.calls[0][0];
        const clicks = vi.fn();
        root.addEventListener("click", clicks);

        settleInteraction(root, trigger);

        expect(clicks).not.toHaveBeenCalled();
    });

    it("moves focus to the first control when the clicked node is gone", () => {
        const root = mountRoot('<button id="fresh" type="button">New</button>');
        const gone = document.createElement("button");

        settleInteraction(root, { type: "click", target: gone, field: null });

        expect(document.activeElement).toBe(root.querySelector("#fresh"));
    });

    it("stops tracking the field once the island has settled", () => {
        const root = mountRoot('<input id="q" name="q">');
        const input = root.querySelector("#q");
        const handlers = handlersSpy();
        bindIslandInteraction(root, handlers);
        input.value = "a";
        input.dispatchEvent(new Event("input", { bubbles: true }));
        const trigger = handlers.activate.mock.calls[0][0];

        settleInteraction(root, trigger);
        input.value = "later";
        input.dispatchEvent(new Event("input", { bubbles: true }));

        expect(trigger.field.value).toBe("a");
    });

    it("restores the text, the caret and the focus on the adopted field", () => {
        const root = mountRoot('<input id="q" name="q">');
        const input = root.querySelector("#q");

        settleInteraction(root, {
            type: "input",
            target: input,
            field: { id: "q", name: "q", value: "boots", selectionStart: 2, selectionEnd: 4 },
        });

        expect(input.value).toBe("boots");
        expect(document.activeElement).toBe(input);
        expect([input.selectionStart, input.selectionEnd]).toEqual([2, 4]);
    });

    it("finds a replaced field by name when its id is gone", () => {
        const root = mountRoot('<input name="q">');

        settleInteraction(root, {
            type: "input",
            target: null,
            field: { id: "old", name: "q", value: "boots", selectionStart: 5, selectionEnd: 5 },
        });

        expect(root.querySelector("[name=q]").value).toBe("boots");
        expect(document.activeElement).toBe(root.querySelector("[name=q]"));
    });

    it("does nothing without a trigger", () => {
        const root = mountRoot('<button type="button">Go</button>');

        expect(() => settleInteraction(root, undefined)).not.toThrow();
        expect(document.activeElement).not.toBe(root.querySelector("button"));
    });
});
