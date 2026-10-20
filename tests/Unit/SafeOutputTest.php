<?php

namespace Tests\Unit;

use App\Http\Controllers\Admin\PreviewController;
use App\Rules\SafeUrl;
use App\Support\Format;
use App\Support\HtmlSanitizer;
use App\Support\TemporaryPassword;
use App\Support\Text;
use Tests\TestCase;

class SafeOutputTest extends TestCase
{
    public function test_plain_text_is_escaped_and_placeholders_are_highlighted(): void
    {
        $html = (string) Text::format("<b>Ciao</b>\n[Da completare: orari]");

        $this->assertStringContainsString('&lt;b&gt;Ciao&lt;/b&gt;', $html);
        $this->assertStringContainsString('<mark class="todo">[Da completare: orari]</mark>', $html);
        $this->assertStringContainsString('<br>', $html);
    }

    public function test_rich_text_is_sanitized_again_when_shown(): void
    {
        $html = (string) Text::rich('<p>[Da verificare]<a href="https://example.com/[x]">x</a></p><script>alert(1)</script>');

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('<mark class="todo">[Da verificare]</mark>', $html);
        // I segnaposto non vengono cercati dentro gli attributi dei tag.
        $this->assertStringNotContainsString('href="https://example.com/<mark', $html);
    }

    public function test_sanitizer_keeps_only_the_allowed_tags(): void
    {
        $clean = app(HtmlSanitizer::class)->clean('<h3>Titolo</h3><p style="color:red" class="x">a</p><table><tr><td>b</td></tr></table><a href="https://x.ch" target="_blank">l</a>');

        $this->assertStringContainsString('<h3>Titolo</h3>', $clean);
        $this->assertStringNotContainsString('style=', $clean);
        $this->assertStringNotContainsString('class=', $clean);
        $this->assertStringNotContainsString('<table', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertSame('', app(HtmlSanitizer::class)->clean('<p></p>'));
    }

    public function test_safe_url_rule(): void
    {
        foreach (['/contatti', '/orari#lunedi', 'https://universecalisthenics.ch', 'mailto:info@example.com', 'tel:+41 78 215 45 88', '#mappa'] as $url) {
            $this->assertTrue(SafeUrl::isSafe($url), $url);
        }

        foreach (['javascript:alert(1)', 'JavaScript:alert(1)', 'data:text/html,x', '//esempio.invalid', '/\\esempio.invalid', 'vbscript:x', 'https://x.ch/"onmouseover="x', 'ftp://x.ch'] as $url) {
            $this->assertFalse(SafeUrl::isSafe($url), $url);
        }
    }

    public function test_preview_redirect_accepts_only_local_paths(): void
    {
        $this->assertSame('/abbonamenti', PreviewController::localPath('/abbonamenti'));
        $this->assertNull(PreviewController::localPath('https://esempio.invalid'));
        $this->assertNull(PreviewController::localPath('//esempio.invalid'));
        $this->assertNull(PreviewController::localPath('/\\esempio.invalid'));
        $this->assertNull(PreviewController::localPath(['/']));
    }

    public function test_swiss_formats(): void
    {
        $this->assertSame("CHF 1'350", Format::chf(1350));
        $this->assertSame('CHF 157.50', Format::chf('157.5'));
        $this->assertSame('+41782154588', Text::tel('078 215 45 88'));
        $this->assertSame('+41782154588', Text::tel('+41(0)78 215 45 88'));
    }

    public function test_temporary_passwords_are_random_and_easy_to_read_aloud(): void
    {
        $password = TemporaryPassword::generate();

        $this->assertMatchesRegularExpression('/^[a-km-zA-HJ-NP-Z2-9]{4}(-[a-km-zA-HJ-NP-Z2-9]{4}){3}$/', $password);
        $this->assertNotSame($password, TemporaryPassword::generate());
    }
}
