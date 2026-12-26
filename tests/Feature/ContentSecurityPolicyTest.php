<?php

namespace Tests\Feature;

use App\Http\Controllers\CspReportController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ContentSecurityPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_policy_is_report_only_by_default(): void
    {
        $r = $this->get(route('home'));

        $r->assertHeaderMissing('Content-Security-Policy');
        $policy = $r->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString("script-src 'self' https://challenges.cloudflare.com", $policy);
        $this->assertStringNotContainsString("'unsafe-eval'", $policy);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertStringContainsString('report-uri /csp-report', $policy);
    }

    public function test_enforce_flag_switches_header_name(): void
    {
        config(['csp.enforce' => true]);
        $r = $this->get(route('home'));

        $this->assertNotNull($r->headers->get('Content-Security-Policy'));
        $r->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_policy_can_be_disabled(): void
    {
        config(['csp.enabled' => false]);
        $r = $this->get(route('home'));

        $r->assertHeaderMissing('Content-Security-Policy');
        $r->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_report_endpoint_accepts_a_browser_report_without_csrf_and_logs_it_sanitised(): void
    {
        Log::shouldReceive('channel')->with('csp')->once()->andReturnSelf();
        Log::shouldReceive('info')->once()->withArgs(function ($msg, $ctx) {
            return $ctx['directive'] === 'script-src-elem'
                && $ctx['blocked'] === 'inline'
                && $ctx['page'] === 'https://accounttaxng.com/reset-password/…'
                && ! str_contains(json_encode($ctx), 'SECRETTOKEN');
        });

        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode(['csp-report' => [
            'document-uri'        => 'https://accounttaxng.com/reset-password/SECRETTOKEN?email=a@b.c',
            'effective-directive' => 'script-src-elem',
            'blocked-uri'         => 'inline',
            'line-number'         => 12,
        ]]))->assertNoContent();
    }

    public function test_query_strings_are_stripped_from_blocked_and_source_urls(): void
    {
        $e = CspReportController::sanitise([
            'document-uri' => 'https://x.test/invoices/abc123/pay?token=zzz', 'effective-directive' => 'img-src',
            'blocked-uri' => 'https://cdn.example/p.png?sig=SECRET', 'source-file' => 'https://x.test/app.js?v=SECRET#frag',
        ]);

        $this->assertSame('https://cdn.example/p.png', $e['blocked']);
        $this->assertSame('https://x.test/app.js', $e['source']);
        $this->assertSame('https://x.test/invoices/…', $e['page']);
    }

    public function test_extension_noise_and_empty_reports_are_dropped(): void
    {
        $this->assertNull(CspReportController::sanitise(['effective-directive' => 'script-src', 'blocked-uri' => 'chrome-extension://abc/x.js']));
        $this->assertNull(CspReportController::sanitise(['effective-directive' => 'script-src', 'source-file' => 'moz-extension://abc/x.js']));
        $this->assertNull(CspReportController::sanitise(['blocked-uri' => 'inline']));
        $this->assertNotNull(CspReportController::sanitise(['effective-directive' => 'script-src', 'blocked-uri' => 'eval']));
    }

    public function test_garbage_and_oversized_bodies_are_ignored_without_logging(): void
    {
        Log::shouldReceive('channel')->never();

        $this->call('POST', '/csp-report', [], [], [], [], 'not json')->assertNoContent();
        $this->call('POST', '/csp-report', [], [], [], [], json_encode(['csp-report' => ['effective-directive' => 'x', 'blocked-uri' => str_repeat('a', 9000)]]))->assertNoContent();
    }

    public function test_report_endpoint_is_throttled(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->call('POST', '/csp-report', [], [], [], [], '{}')->assertNoContent();
        }
        $this->call('POST', '/csp-report', [], [], [], [], '{}')->assertStatus(429);
    }

    public function test_long_fields_are_truncated(): void
    {
        $e = CspReportController::sanitise(['effective-directive' => 'script-src', 'blocked-uri' => 'inline', 'script-sample' => str_repeat('x', 500)]);
        $this->assertLessThanOrEqual(80, mb_strlen($e['sample']));
    }
}
