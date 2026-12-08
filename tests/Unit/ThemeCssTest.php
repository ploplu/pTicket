<?php

namespace Tests\Unit;

use App\Support\ThemeCss;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThemeCssTest extends TestCase
{
    public function test_plain_rules_and_media_blocks_are_normalised(): void
    {
        $css = "/* header */ .topbar{ border-bottom : 3px solid var(--primary) ;box-shadow:none}\n"
            ."@media (max-width: 600px) { .brand span { display:none } a:hover, .btn[disabled] { color: rgb(0 0 0 / .5) !important; } }";

        $this->assertSame(
            ".topbar {\n  border-bottom: 3px solid var(--primary);\n  box-shadow: none;\n}\n"
            ."@media (max-width: 600px) {\n  .brand span {\n    display: none;\n  }\n  a:hover, .btn[disabled] {\n    color: rgb(0 0 0 / .5) !important;\n  }\n}",
            (new ThemeCss)->sanitize($css),
        );
    }

    public function test_empty_input_stays_empty(): void
    {
        $this->assertSame('', (new ThemeCss)->sanitize("  /* nothing */  \n"));
    }

    /** @return array<string, array{string}> */
    public static function dangerous(): array
    {
        return [
            'import' => ['@import "https://evil.example/x.css";'],
            'font-face' => ['@font-face { font-family: x; src: local(x); }'],
            'url' => ['body { background: url(https://evil.example/track.png); }'],
            'url uppercase with space' => ['body { background: URL (x.png); }'],
            'image-set' => ['body { background-image: image-set("a.png" 1x); }'],
            'expression' => ['body { width: expression(alert(1)); }'],
            'javascript' => ['a { cursor: javascript:alert(1); }'],
            'binding' => ['body { -moz-binding: x; }'],
            'behavior' => ['body { behavior: x; }'],
            'escape' => ['body { background: \\75 rl(x); }'],
            'closing style tag' => ['</style><script>alert(1)</script>'],
            'child combinator' => ['.a > .b { color: red; }'],
            'unbalanced' => ['body { color: red;'],
            'stray brace' => ['body { color: red; } }'],
            'nested media' => ['@media screen { @media print { a { color: red } } }'],
            'unclosed comment' => ['body { color: red } /* oops'],
            'bad property' => ['body { co lor: red; }'],
            'braces in value' => ['body { color: red { } }'],
            'semicolon junk in selector' => ['a; b { color: red }'],
            'charset' => ['@charset "utf-8";'],
            'keyframes' => ['@keyframes spin { from { opacity: 0 } }'],
        ];
    }

    #[DataProvider('dangerous')]
    public function test_dangerous_or_malformed_css_is_refused(string $css): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ThemeCss)->sanitize($css);
    }

    public function test_length_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ThemeCss)->sanitize(str_repeat('a{color:red}', 2000));
    }
}
