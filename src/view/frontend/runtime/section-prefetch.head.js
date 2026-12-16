// This file is part of the MageObsidian - ModernFrontend project.
//
// SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
// SPDX-License-Identifier: MIT
(function (scope) {
    "use strict";

    var doc = scope && scope.document;
    var config = pageConfig("section-prefetch-config");
    if (!config || typeof scope.fetch !== "function") {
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

    function storeBaseUrl() {
        var block =
            doc && typeof doc.getElementById === "function"
                ? doc.getElementById("mage-obsidian-site-config")
                : doc && typeof doc.querySelector === "function"
                  ? doc.querySelector("#mage-obsidian-site-config")
                  : null;
        try {
            var parsed = block ? JSON.parse(block.textContent) : null;
            return parsed && typeof parsed.baseUrl === "string" ? parsed.baseUrl : "";
        } catch (e) {
            return "";
        }
    }

    function stringList(list) {
        if (!(list instanceof Array)) {
            return [];
        }
        var out = [];
        for (var i = 0; i < list.length; i++) {
            if (typeof list[i] === "string" && list[i] !== "") {
                out.push(list[i]);
            }
        }
        return out;
    }

    function readCookie(cookieString, name) {
        if (typeof cookieString !== "string" || cookieString === "" || !name) {
            return "";
        }
        var parts = cookieString.split(";");
        for (var i = 0; i < parts.length; i++) {
            var idx = parts[i].indexOf("=");
            if (idx !== -1 && parts[i].slice(0, idx).trim() === name) {
                return parts[i].slice(idx + 1).trim();
            }
        }
        return "";
    }

    function resolveUrl(rawUrl, baseUrl) {
        if (/^(?:https?:)?\/\//i.test(rawUrl) || !baseUrl) {
            return rawUrl;
        }
        var base = baseUrl.slice(-1) === "/" ? baseUrl : baseUrl + "/";
        if (rawUrl.charAt(0) !== "/") {
            return base + rawUrl;
        }
        var pathMatch = /^(?:https?:)?\/\/[^/]+(\/.*)$/i.exec(base);
        var basePath = pathMatch ? pathMatch[1] : base;
        if (basePath !== "/" && rawUrl.indexOf(basePath) !== 0) {
            return base + rawUrl.slice(1);
        }
        return rawUrl;
    }

    function rewriteSectionsQuery(rawUrl, names) {
        var joined = names.join(",");
        if (/([?&])sections=[^&]*/.test(rawUrl)) {
            return rawUrl.replace(/([?&])sections=[^&]*/, "$1sections=" + joined);
        }
        var sep = rawUrl.indexOf("?") === -1 ? "?" : "&";
        return rawUrl + sep + "sections=" + joined;
    }

    function decorateRequest(init, url) {
        var decorators = scope.__MAGE_OBSIDIAN_REQUEST_DECORATORS__;
        if (!(decorators instanceof Array) || !decorators.length) {
            return init;
        }
        var current = {
            credentials: init.credentials,
            headers: { "X-Requested-With": "XMLHttpRequest" },
        };
        for (var i = 0; i < decorators.length; i++) {
            var fn = decorators[i];
            if (typeof fn === "function") {
                var next = fn(current, url);
                if (next && typeof next === "object") {
                    var mergedHeaders = {};
                    var prevHeaders = current.headers || {};
                    for (var pk in prevHeaders) {
                        if (Object.prototype.hasOwnProperty.call(prevHeaders, pk)) {
                            mergedHeaders[pk] = prevHeaders[pk];
                        }
                    }
                    if (next.headers && typeof next.headers === "object") {
                        for (var nk in next.headers) {
                            if (Object.prototype.hasOwnProperty.call(next.headers, nk)) {
                                mergedHeaders[nk] = next.headers[nk];
                            }
                        }
                    }
                    var copy = {};
                    for (var ck in current) {
                        if (Object.prototype.hasOwnProperty.call(current, ck)) {
                            copy[ck] = current[ck];
                        }
                    }
                    for (var rk in next) {
                        if (Object.prototype.hasOwnProperty.call(next, rk)) {
                            copy[rk] = next[rk];
                        }
                    }
                    copy.headers = mergedHeaders;
                    current = copy;
                }
            }
        }
        return current;
    }

    var sections = stringList(config.sections);
    if (!sections.length || typeof config.url !== "string" || config.url === "") {
        return;
    }

    var required = stringList(config.requiredSections);
    var versionCookieName =
        typeof config.versionCookie === "string" && config.versionCookie !== ""
            ? config.versionCookie
            : "private_content_version";
    var hasVersion = readCookie(doc && doc.cookie, versionCookieName) !== "";

    var activeSections = sections;
    var targetUrl = resolveUrl(config.url, storeBaseUrl());
    if (!hasVersion) {
        if (!required.length) {
            return;
        }
        activeSections = required;
        targetUrl = rewriteSectionsQuery(targetUrl, activeSections);
    }

    var init = decorateRequest(
        {
            credentials: "same-origin",
            headers: { "X-Requested-With": "XMLHttpRequest" },
        },
        targetUrl,
    );

    scope.__MAGE_OBSIDIAN_SECTION_PREFETCH__ = {
        sections: activeSections,
        data: scope
            .fetch(targetUrl, init)
            .then(function (response) {
                return response.ok ? response.json() : null;
            })
            .catch(function () {
                return null;
            }),
    };
})(typeof window !== "undefined" ? window : undefined);
