<?php
/**
 * This file is part of the MageObsidian - ModernFrontend project.
 *
 * SPDX-FileCopyrightText: 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: MIT
 */
declare(strict_types=1);

namespace MageObsidian\ModernFrontend\Service\I18n;

use PhpToken;

class PhpPhraseExtractor
{
    private const array EXCLUDED_PREVIOUS_TOKENS = [
        T_FUNCTION,
        T_OBJECT_OPERATOR,
        T_NULLSAFE_OBJECT_OPERATOR,
        T_PAAMAYIM_NEKUDOTAYIM,
        T_NEW,
        T_CONST,
        T_CLASS,
        T_INTERFACE,
        T_TRAIT,
        T_ENUM,
    ];

    public function extractFromString(string $contents): array
    {
        if ($contents === '' || !str_contains($contents, '__')) {
            return [];
        }

        $tokens = $this->significantTokens($contents);
        $count = count($tokens);
        $phrases = [];

        for ($index = 0; $index < $count; $index++) {
            if (!$this->isTranslationCallToken($tokens, $index)) {
                continue;
            }

            $phrase = $this->extractFirstLiteralArgument($tokens, $index + 2);
            if ($phrase !== null && $phrase !== '' && !in_array($phrase, $phrases, true)) {
                $phrases[] = $phrase;
            }
        }

        return $phrases;
    }

    private function significantTokens(string $contents): array
    {
        $significant = [];
        foreach (PhpToken::tokenize($contents) as $token) {
            if ($token->id === T_WHITESPACE || $token->id === T_COMMENT || $token->id === T_DOC_COMMENT) {
                continue;
            }
            $significant[] = $token;
        }

        return $significant;
    }

    private function isTranslationCallToken(array $tokens, int $index): bool
    {
        $token = $tokens[$index];
        $isShort = $token->id === T_STRING && $token->text === '__';
        $isFullyQualified = $token->id === T_NAME_FULLY_QUALIFIED && $token->text === '\\__';
        if (!$isShort && !$isFullyQualified) {
            return false;
        }

        $next = $tokens[$index + 1] ?? null;
        if (!$next instanceof PhpToken || $next->text !== '(') {
            return false;
        }

        $prev = $index > 0 ? $tokens[$index - 1] : null;
        if ($prev instanceof PhpToken && in_array($prev->id, self::EXCLUDED_PREVIOUS_TOKENS, true)) {
            return false;
        }

        return true;
    }

    private function extractFirstLiteralArgument(array $tokens, int $start): ?string
    {
        $count = count($tokens);
        if ($start >= $count) {
            return null;
        }

        $cursor = $start;
        $segments = [];

        while ($cursor < $count) {
            $part = $this->consumeSingleLiteral($tokens, $cursor);
            if ($part === null) {
                return null;
            }
            [$text, $nextCursor] = $part;
            $segments[] = $text;
            $cursor = $nextCursor;

            $delimiter = $tokens[$cursor] ?? null;
            if (!$delimiter instanceof PhpToken) {
                return null;
            }

            if ($delimiter->text === '.') {
                $cursor++;
                continue;
            }

            if ($delimiter->text === ',' || $delimiter->text === ')') {
                return implode('', $segments);
            }

            return null;
        }

        return null;
    }

    private function consumeSingleLiteral(array $tokens, int $cursor): ?array
    {
        $token = $tokens[$cursor] ?? null;
        if (!$token instanceof PhpToken) {
            return null;
        }

        if ($token->id === T_CONSTANT_ENCAPSED_STRING) {
            $decoded = $this->decodeQuotedLiteral($token->text);

            return $decoded === null ? null : [$decoded, $cursor + 1];
        }

        if ($token->id === T_START_HEREDOC) {
            $afterOpen = $tokens[$cursor + 1] ?? null;
            if (!$afterOpen instanceof PhpToken) {
                return null;
            }
            if ($afterOpen->id === T_END_HEREDOC) {
                return ['', $cursor + 2];
            }
            $endToken = $tokens[$cursor + 2] ?? null;
            if ($afterOpen->id === T_ENCAPSED_AND_WHITESPACE && $endToken instanceof PhpToken && $endToken->id === T_END_HEREDOC) {
                $isNowdoc = str_contains($token->text, "'");
                $body = $this->stripHeredocIndentation($afterOpen->text, $endToken->text);
                $decoded = $isNowdoc ? $body : $this->unescapeDoubleQuoted($body);

                return [$decoded, $cursor + 3];
            }
        }

        return null;
    }

    private function stripHeredocIndentation(string $body, string $endTokenText): string
    {
        $trimmedBody = preg_replace('/\r?\n\z/', '', $body) ?? $body;
        if (preg_match('/^([ \t]+)/', $endTokenText, $match) !== 1) {
            return $trimmedBody;
        }
        $indent = $match[1];
        $indentLen = strlen($indent);
        $lines = explode("\n", $trimmedBody);
        foreach ($lines as &$line) {
            if (str_starts_with($line, $indent)) {
                $line = substr($line, $indentLen);
            }
        }

        return implode("\n", $lines);
    }

    private function decodeQuotedLiteral(string $literal): ?string
    {
        $prefixOffset = ($literal[0] === 'b' || $literal[0] === 'B') ? 1 : 0;
        if (strlen($literal) < $prefixOffset + 2) {
            return null;
        }

        $quote = $literal[$prefixOffset];
        if (($quote !== "'" && $quote !== '"') || $literal[strlen($literal) - 1] !== $quote) {
            return null;
        }

        $inner = substr($literal, $prefixOffset + 1, -1);
        if ($quote === "'") {
            return strtr($inner, ['\\\\' => '\\', "\\'" => "'"]);
        }

        return $this->unescapeDoubleQuoted($inner);
    }

    private function unescapeDoubleQuoted(string $raw): string
    {
        $length = strlen($raw);
        $out = '';
        $index = 0;

        while ($index < $length) {
            if ($raw[$index] !== '\\' || $index + 1 >= $length) {
                $out .= $raw[$index];
                $index++;
                continue;
            }

            $next = $raw[$index + 1];
            switch ($next) {
                case '\\':
                    $out .= '\\';
                    $index += 2;
                    break;
                case '"':
                    $out .= '"';
                    $index += 2;
                    break;
                case '$':
                    $out .= '$';
                    $index += 2;
                    break;
                case 'n':
                    $out .= "\n";
                    $index += 2;
                    break;
                case 'r':
                    $out .= "\r";
                    $index += 2;
                    break;
                case 't':
                    $out .= "\t";
                    $index += 2;
                    break;
                case 'v':
                    $out .= "\v";
                    $index += 2;
                    break;
                case 'e':
                    $out .= "\e";
                    $index += 2;
                    break;
                case 'f':
                    $out .= "\f";
                    $index += 2;
                    break;
                case 'x':
                case 'X':
                    if (preg_match('/^[0-9a-fA-F]{1,2}/', substr($raw, $index + 2, 2), $m) === 1) {
                        $out .= chr((int)hexdec($m[0]));
                        $index += 2 + strlen($m[0]);
                    } else {
                        $out .= '\\' . $next;
                        $index += 2;
                    }
                    break;
                case 'u':
                    if (
                        isset($raw[$index + 2])
                        && $raw[$index + 2] === '{'
                        && preg_match('/^\{([0-9a-fA-F]+)\}/', substr($raw, $index + 2), $m) === 1
                    ) {
                        $codepoint = (int)hexdec($m[1]);
                        $out .= mb_chr($codepoint, 'UTF-8') ?: '';
                        $index += 2 + strlen($m[0]);
                    } else {
                        $out .= '\\u';
                        $index += 2;
                    }
                    break;
                default:
                    if ($next >= '0' && $next <= '7') {
                        preg_match('/^[0-7]{1,3}/', substr($raw, $index + 1, 3), $m);
                        $out .= chr((int)octdec($m[0]) & 0xFF);
                        $index += 1 + strlen($m[0]);
                    } else {
                        $out .= '\\' . $next;
                        $index += 2;
                    }
                    break;
            }
        }

        return $out;
    }
}
