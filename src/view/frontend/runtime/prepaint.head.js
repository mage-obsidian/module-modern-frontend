// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
(function (scope) {
    "use strict";

    var doc = scope && scope.document;
    var root = doc && doc.documentElement;
    var config = pageConfig("prepaint");
    if (!config || !root) {
        return;
    }

    function pageConfig(name) {
        var block =
            doc && typeof doc.querySelector === "function"
                ? doc.querySelector('script[type="application/json"][data-mage-obsidian-config="' + name + '"]')
                : null;
        try {
            return block ? JSON.parse(block.textContent) : null;
        } catch (e) {
            return null;
        }
    }

    function cookie(name) {
        if (!name) {
            return "";
        }
        var parts = String(doc.cookie || "").split(";");
        for (var i = 0; i < parts.length; i++) {
            var at = parts[i].indexOf("=");
            if (at === -1) {
                continue;
            }
            if (parts[i].slice(0, at).trim() !== name) {
                continue;
            }
            var raw = parts[i].slice(at + 1).trim();
            try {
                return decodeURIComponent(raw);
            } catch (e) {
                return raw;
            }
        }
        return "";
    }

    function stored(key) {
        try {
            return scope.localStorage.getItem(key);
        } catch (e) {
            return null;
        }
    }

    function parse(raw) {
        if (typeof raw !== "string" || raw === "") {
            return null;
        }
        try {
            var value = JSON.parse(raw);
            return value && typeof value === "object" && !(value instanceof Array) ? value : null;
        } catch (e) {
            return null;
        }
    }

    var sections = parse(stored(config.storageKey));
    if (!sections) {
        return;
    }

    var now = Math.floor(new Date().getTime() / 1000);
    var version = cookie(config.versionCookie);
    var synced = stored(config.versionKey) || "";
    if (version !== "" && version !== synced) {
        return;
    }
    if (config.versionCookie && version === "" && synced !== "") {
        return;
    }
    if (config.sessionCookie) {
        var marker = cookie(config.sessionCookie);
        if (marker === "" || (config.sessionKey && marker !== (stored(config.sessionKey) || ""))) {
            return;
        }
    }
    var sessionLifetime = Number(config.sessionLifetime);
    if (config.expiresKey && isFinite(sessionLifetime) && sessionLifetime > 0) {
        var deadline = Number(stored(config.expiresKey) || "");
        if (!isFinite(deadline) || deadline <= now) {
            return;
        }
    }

    var lifetime = Number(config.lifetime);
    var expirable = config.expirable instanceof Array ? config.expirable : [];

    function section(name) {
        var value = sections[name];
        if (!value || typeof value !== "object" || value instanceof Array) {
            return null;
        }
        if (!isFinite(lifetime) || lifetime <= 0) {
            return value;
        }
        var stamp = Number(value.data_id);
        if (!isFinite(stamp) || stamp <= 0) {
            return value;
        }
        var ages = false;
        for (var i = 0; i < expirable.length; i++) {
            if (expirable[i] === name) {
                ages = true;
                break;
            }
        }
        return ages && stamp + lifetime <= now ? null : value;
    }

    function size(value) {
        if (!value || typeof value !== "object") {
            return 0;
        }
        return value instanceof Array ? value.length : Object.keys(value).length;
    }

    var rules = [];
    var counters = config.counters instanceof Array ? config.counters : [];
    for (var c = 0; c < counters.length; c++) {
        var counter = counters[c];
        var counted = section(counter.section);
        if (!counted) {
            continue;
        }
        var total =
            counter.kind === "size" ? size(counted[counter.field]) : Number(counted[counter.field]);
        if (!isFinite(total) || total < 0) {
            total = 0;
        }
        total = Math.floor(total);
        root.style.setProperty(counter.property, String(total));
        root.setAttribute(counter.attribute, total > 0 ? "1" : "0");

        if (total > 0 && counter.island) {
            var target =
                '[data-mage-island]:not([data-mage-island-ready])[data-component$="' +
                counter.island +
                '"]';
            rules.push(target + "{position:relative}");
            rules.push(target + '::after{content:"' + total + '"}');
        }
    }

    function adopt(text) {
        var Sheet = scope.CSSStyleSheet;
        if (typeof Sheet !== "function" || !("adoptedStyleSheets" in doc)) {
            return false;
        }
        try {
            var sheet = new Sheet();
            if (typeof sheet.replaceSync !== "function") {
                return false;
            }
            sheet.replaceSync(text);
            doc.adoptedStyleSheets = Array.prototype.slice.call(doc.adoptedStyleSheets).concat([sheet]);
            return true;
        } catch (e) {
            return false;
        }
    }

    if (rules.length) {
        var text = rules.join("");
        if (!adopt(text) && doc.head) {
            var style = doc.createElement("style");
            style.setAttribute("data-mo-prepaint", "");
            style.appendChild(doc.createTextNode(text));
            doc.head.appendChild(style);
        }
    }

    var flags = config.flags instanceof Array ? config.flags : [];
    for (var f = 0; f < flags.length; f++) {
        var flag = flags[f];
        var flagged = section(flag.section);
        if (!flagged) {
            continue;
        }
        root.setAttribute(flag.attribute, flagged[flag.field] ? "1" : "0");
    }
})(typeof window !== "undefined" ? window : undefined);
