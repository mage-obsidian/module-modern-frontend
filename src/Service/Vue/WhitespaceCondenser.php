<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\Vue;

final class WhitespaceCondenser
{
    private const string TOKEN_PATTERN
        = '#(<pre\b[^>]*>.*?</pre\s*>|<textarea\b[^>]*>.*?</textarea\s*>|<!--.*?-->|<[^>]+>)#is';

    private const array VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
        'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    private const string START = 'start';
    private const string OPEN = 'open';
    private const string CLOSE = 'close';
    private const string ELEMENT = 'element';
    private const string COMMENT = 'comment';
    private const string TEXT = 'text';

    public static function condense(string $html): string
    {
        $tokens = preg_split(self::TOKEN_PATTERN, trim($html), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if ($tokens === false) {
            return trim($html);
        }

        $condensed = '';
        foreach ($tokens as $index => $token) {
            if (!self::isWhitespace($token)) {
                $condensed .= $token;
                continue;
            }
            $previous = $index > 0 ? self::kindOf($tokens[$index - 1]) : self::START;
            $next = isset($tokens[$index + 1]) ? self::kindOf($tokens[$index + 1]) : self::START;
            $condensed .= self::dropsBetween($previous, $next, $token) ? '' : ' ';
        }

        return $condensed;
    }

    private static function dropsBetween(string $previous, string $next, string $whitespace): bool
    {
        if (in_array($previous, [self::START, self::OPEN, self::COMMENT], true)
            || in_array($next, [self::START, self::CLOSE, self::COMMENT], true)
        ) {
            return true;
        }

        return preg_match('/[\r\n]/', $whitespace) === 1;
    }

    private static function isWhitespace(string $token): bool
    {
        return preg_match('/^[\t\r\n\f ]+$/', $token) === 1;
    }

    private static function kindOf(string $token): string
    {
        if (!str_starts_with($token, '<')) {
            return self::TEXT;
        }
        if (str_starts_with($token, '<!--')) {
            return self::COMMENT;
        }
        if (str_starts_with($token, '</')) {
            return self::CLOSE;
        }
        if (preg_match('#^<([a-z][a-z0-9-]*)#i', $token, $match) !== 1) {
            return self::ELEMENT;
        }

        $selfContained = str_ends_with($token, '/>')
            || in_array(strtolower($match[1]), self::VOID_ELEMENTS, true)
            || preg_match('#</(pre|textarea)\s*>$#i', $token) === 1;

        return $selfContained ? self::ELEMENT : self::OPEN;
    }
}
