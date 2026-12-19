<?php

namespace Modules\KapsoWhatsApp\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * PHP 8.4 deprecates implicitly nullable parameters (`Foo $x = null`
 * without `?`). The deprecation fires when the file is compiled, and
 * FreeScout's error handler turns it into an ErrorException, so the class
 * never loads: on a PHP 8.4 host every WhatsApp reply died in
 * SendReplyToWhatsApp ("listener failed ... SendReplyMessage::failed():
 * Implicitly marking parameter $e as nullable is deprecated") and was never
 * sent. The development PHP is older and stays silent, so this test scans
 * the source itself.
 *
 * Plain PHPUnit TestCase: needs no database and no active module.
 */
class ExplicitNullableTest extends TestCase
{
    public function test_no_parameter_is_implicitly_nullable()
    {
        $offenders = [];

        foreach ($this->phpFiles(dirname(__DIR__, 2)) as $file) {
            foreach ($this->implicitlyNullable(file_get_contents($file)) as [$line, $param]) {
                $offenders[] = substr($file, strlen(dirname(__DIR__, 2)) + 1).':'.$line.' '.$param;
            }
        }

        $this->assertSame([], $offenders, 'Write these parameters as ?Type $x = null (PHP 8.4 deprecates the implicit form).');
    }

    public function test_the_scanner_finds_the_implicit_form_and_accepts_the_explicit_ones()
    {
        $code = '<?php
            function a(\Throwable $e = null) {}
            function b(?\Throwable $e = null, array $x = [], $y = null) {}
            function c(int|null $i = null, mixed $m = null, null|string $s = null) {}
            $f = function (array $body = NULL) {};
            class K { public function __construct(private Foo $foo = null) {} }';

        $found = array_map(function ($hit) {
            return $hit[1];
        }, $this->implicitlyNullable($code));

        $this->assertSame(['\Throwable $e', 'array $body', 'Foo $foo'], $found);
    }

    private function phpFiles(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            $path = $file->getPathname();
            if ($file->isFile() && substr($path, -4) === '.php' && strpos($path, DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR) === false) {
                $files[] = $path;
            }
        }
        sort($files);

        return $files;
    }

    /**
     * [line, "Type $name"] for every typed parameter whose default is null
     * while its type does not admit null (no ?, no |null, not mixed).
     */
    private function implicitlyNullable(string $code): array
    {
        $tokens = array_values(array_filter(token_get_all($code), function ($t) {
            return !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
        }));
        $hits = [];
        $count = count($tokens);

        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || !in_array($tokens[$i][0], [T_FUNCTION, T_FN], true)) {
                continue;
            }
            // Skip to the opening parenthesis of the parameter list.
            for ($j = $i + 1; $j < $count && $tokens[$j] !== '('; $j++);

            $depth = 0;
            $param = [];
            for ($k = $j; $k < $count; $k++) {
                $t = $tokens[$k];
                if ($t === '(' || $t === '[') {
                    $depth++;
                    if ($depth === 1) {
                        continue;
                    }
                } elseif ($t === ')' || $t === ']') {
                    $depth--;
                    if ($depth === 0) {
                        $hits = array_merge($hits, $this->check($param));
                        break;
                    }
                } elseif ($t === ',' && $depth === 1) {
                    $hits = array_merge($hits, $this->check($param));
                    $param = [];
                    continue;
                }
                $param[] = $t;
            }
            $i = $k;
        }

        return $hits;
    }

    private function check(array $param): array
    {
        $var = null;
        foreach ($param as $n => $t) {
            if (is_array($t) && $t[0] === T_VARIABLE) {
                $var = $n;
                break;
            }
        }
        if ($var === null) {
            return [];
        }

        $default = array_slice($param, $var + 1);
        if (count($default) !== 2 || $default[0] !== '=' || !is_array($default[1]) || strtolower($default[1][1]) !== 'null') {
            return [];
        }

        $type = [];
        foreach (array_slice($param, 0, $var) as $t) {
            if (is_array($t) && in_array($t[0], [T_PUBLIC, T_PROTECTED, T_PRIVATE], true)) {
                continue;
            }
            if (defined('T_READONLY') && is_array($t) && $t[0] === T_READONLY) {
                continue;
            }
            if ($t === '&' || (is_array($t) && in_array($t[0], [T_ELLIPSIS], true))) {
                continue;
            }
            if (is_array($t) && defined('T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG') && in_array($t[0], [T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG], true)) {
                continue;
            }
            $type[] = is_array($t) ? $t[1] : $t;
        }
        if (!$type) {
            return [];
        }

        $text = implode('', $type);
        $lower = strtolower($text);
        if ($text[0] === '?' || $lower === 'mixed' || preg_match('/(^|\|)null(\||$)/', $lower)) {
            return [];
        }

        return [[$param[$var][2], $text.' '.$param[$var][1]]];
    }
}
