<?php

namespace Tests\Feature\Admin;

use App\Models\Signature;

class SignatureTest extends AdminTestCase
{
    public function test_pasted_html_code_is_saved_sanitised_with_inline_styles(): void
    {
        $code = '<html><head><style>p { color: red }</style><script>alert(1)</script></head><body>'
            .'<table style="border-collapse: collapse"><tr><td style="color: #0055aa; font-size: 13px" onclick="alert(2)">'
            .'<b>{{agent.name}}</b><br><img src="https://example.com/logo.png" alt="Logo" width="120"></td></tr></table>'
            .'</body></html>';

        $this->asAdmin()->post(route('admin.signatures.store'), ['name' => 'Branded', 'format' => 'html', 'body' => $code])
            ->assertSessionHasNoErrors();

        $body = Signature::firstOrFail()->body;
        $this->assertSame('html', Signature::firstOrFail()->format);
        $this->assertStringNotContainsString('<script', $body);
        $this->assertStringNotContainsString('<style', $body);
        $this->assertStringNotContainsString('alert', $body);
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringContainsString('color:#0055aa', str_replace(' ', '', $body));
        $this->assertStringContainsString('src="https://example.com/logo.png"', $body);
        $this->assertStringContainsString('{{agent.name}}', $body);
    }

    public function test_the_form_lets_the_editor_show_inline_styles_and_https_images(): void
    {
        $signature = Signature::create(['name' => 'Branded', 'format' => 'html', 'body' => '<p style="color:red">Hi</p>']);

        foreach ([route('admin.signatures.create'), route('admin.signatures.edit', $signature)] as $url) {
            $response = $this->asAdmin()->get($url)->assertOk()->assertSee('data-editor-code', false);
            $csp = $response->headers->get('Content-Security-Policy');

            $this->assertStringContainsString("style-src-attr 'unsafe-inline'", $csp);
            $this->assertMatchesRegularExpression("/img-src 'self' data: https: /", $csp);
            $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[^']+';/", $csp);
            $this->assertMatchesRegularExpression("/style-src 'self' 'nonce-[^']+';/", $csp);
        }

        // Other pages keep the strict policy.
        $csp = $this->asAdmin()->get(route('admin.signatures.index'))->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('style-src-attr', $csp);
        $this->assertStringNotContainsString('https: ', $csp);
    }
}
