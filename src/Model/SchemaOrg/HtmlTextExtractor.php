<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2024 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Model\SchemaOrg;

use DOMDocument;
use DOMNode;

final class HtmlTextExtractor
{
    private const array REMOVED_ELEMENTS = [
        'script',
        'style',
        'noscript',
        'template',
    ];

    private const array BLOCK_ELEMENTS = [
        'article' => true,
        'aside' => true,
        'blockquote' => true,
        'div' => true,
        'dd' => true,
        'dt' => true,
        'figcaption' => true,
        'figure' => true,
        'footer' => true,
        'h1' => true,
        'h2' => true,
        'h3' => true,
        'h4' => true,
        'h5' => true,
        'h6' => true,
        'header' => true,
        'hr' => true,
        'li' => true,
        'main' => true,
        'nav' => true,
        'ol' => true,
        'p' => true,
        'pre' => true,
        'section' => true,
        'table' => true,
        'td' => true,
        'th' => true,
        'tr' => true,
        'ul' => true,
    ];

    public static function extract(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (!str_contains($decoded, '<')) {
            return self::collapseWhitespace($decoded);
        }

        $protected = preg_replace(
            '/&(?!(?:[a-zA-Z][a-zA-Z0-9]*|#\d+|#x[0-9a-fA-F]+);)/',
            '&amp;',
            $decoded
        ) ?? $decoded;

        $protected = preg_replace(
            '/<(?!(?:\/?[a-zA-Z][a-zA-Z0-9:-]*(?:\s[^<>]*)?\/?>|!--|!DOCTYPE|!\[CDATA\[|\?))/',
            '&lt;',
            $protected
        ) ?? $protected;

        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div>'
            . $protected
            . '</div></body></html>';

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $loaded = $document->loadHTML($wrapped, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            return self::collapseWhitespace($decoded);
        }

        foreach (self::REMOVED_ELEMENTS as $tagName) {
            while (($elements = $document->getElementsByTagName($tagName))->length > 0) {
                $element = $elements->item(0);
                $element?->parentNode?->removeChild($element);
            }
        }

        $body = $document->getElementsByTagName('body')->item(0);
        $rawText = $body !== null ? self::collectNodeText($body) : ($document->textContent ?? '');

        return self::collapseWhitespace($rawText);
    }

    private static function collectNodeText(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            return $node->nodeValue ?? '';
        }

        if ($node->nodeType !== XML_ELEMENT_NODE) {
            return '';
        }

        $tag = strtolower($node->nodeName);
        if ($tag === 'br') {
            return ' ';
        }

        $buffer = '';
        foreach ($node->childNodes as $child) {
            $buffer .= self::collectNodeText($child);
        }

        return isset(self::BLOCK_ELEMENTS[$tag]) ? ' ' . $buffer . ' ' : $buffer;
    }

    private static function collapseWhitespace(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
