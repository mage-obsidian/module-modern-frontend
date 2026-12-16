<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Csp;

use DOMDocument;
use DOMElement;
use DOMNode;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

class SecureInlineHtml
{
    public const string ATTRIBUTE = 'data-mo-style';

    private const int HASH_LENGTH = 12;

    private const array SKIPPED_CONTAINERS = ['script', 'style', 'noscript'];

    public function __construct(
        private readonly SecureHtmlRenderer $secureHtmlRenderer
    ) {
    }

    public function rewrite(string $html): string
    {
        if ($html === '' || stripos($html, 'style') === false) {
            return $html;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div>'
            . $html
            . '</div></body></html>';

        if (!@$dom->loadHTML($wrapped, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET | LIBXML_COMPACT)) {
            return $html;
        }

        $body = $dom->getElementsByTagName('body')->item(0);
        $root = $body?->firstChild;
        if (!$root instanceof DOMElement) {
            return $html;
        }

        $rules = [];
        $mutated = false;
        $this->rewriteChildren($root, $rules, $mutated);

        if (!$mutated) {
            return $html;
        }

        $rewritten = '';
        foreach ($root->childNodes as $child) {
            $fragment = $dom->saveHTML($child);
            if (is_string($fragment)) {
                $rewritten .= $fragment;
            }
        }

        if ($rules === []) {
            return $rewritten;
        }

        $css = implode('', array_values($rules));
        $styleTag = $this->secureHtmlRenderer->renderTag('style', [], $css, false);

        return $styleTag . $rewritten;
    }

    private function rewriteChildren(DOMNode $parent, array &$rules, bool &$mutated): void
    {
        foreach ($parent->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->nodeName);
            if (in_array($tag, self::SKIPPED_CONTAINERS, true)) {
                continue;
            }

            if ($child->hasAttribute('style')) {
                $raw = $child->getAttribute('style');
                $child->removeAttribute('style');
                $mutated = true;

                $normalized = $this->normalizeDeclarations($raw);
                if ($normalized !== null) {
                    $hash = substr(hash('sha256', $normalized), 0, self::HASH_LENGTH);
                    $child->setAttribute(self::ATTRIBUTE, $hash);
                    $rules[$hash] ??= sprintf('[%s="%s"]{%s}', self::ATTRIBUTE, $hash, $normalized);
                }
            }

            if ($child->hasChildNodes()) {
                $this->rewriteChildren($child, $rules, $mutated);
            }
        }
    }

    private function normalizeDeclarations(string $raw): ?string
    {
        if (str_contains($raw, "\0")) {
            return null;
        }

        $cleaned = trim(rtrim(trim($raw), "; \t\r\n"));
        if ($cleaned === '') {
            return null;
        }

        if (stripos($cleaned, '</') !== false
            || strpbrk($cleaned, '{}') !== false
            || stripos($cleaned, '@import') !== false
            || str_contains($cleaned, '/*')
            || str_contains($cleaned, '*/')
        ) {
            return null;
        }

        return $cleaned;
    }
}
