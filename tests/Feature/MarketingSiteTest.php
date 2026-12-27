<?php

namespace Tests\Feature;

use App\Mail\ContactMessage;
use App\Models\Plan;
use App\Services\PayeService;
use App\Services\WhtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MarketingSiteTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = [
        'home', 'marketing.features', 'marketing.pricing', 'marketing.sell-online', 'marketing.accountants', 'marketing.about',
        'marketing.faq', 'marketing.tax-rules', 'marketing.contact', 'marketing.guides', 'marketing.guide.paye', 'marketing.guide.vat',
        'marketing.guide.wht', 'marketing.privacy', 'marketing.terms',
    ];

    private function plans(): void
    {
        Plan::create(['name' => 'Free', 'slug' => 'free', 'price_monthly' => 0, 'trial_days' => 0, 'limits' => ['invoices_per_month' => 5], 'is_active' => true, 'is_public' => true, 'sort_order' => 1]);
        Plan::create(['name' => 'Growth', 'slug' => 'growth', 'price_monthly' => 8000, 'price_yearly' => 76800, 'trial_days' => 14, 'limits' => ['invoices_per_month' => null, 'storefront' => true], 'is_active' => true, 'is_public' => true, 'sort_order' => 2]);
        Plan::create(['name' => 'Secret', 'slug' => 'secret', 'price_monthly' => 1, 'limits' => [], 'is_active' => true, 'is_public' => false, 'sort_order' => 3]);
    }

    private function message(array $override = []): array
    {
        return array_merge(['name' => 'Amaka Obi', 'email' => 'amaka@example.test', 'subject' => 'demo', 'message' => 'Please show me payroll.'], $override);
    }

    public function test_every_page_opens_with_and_without_plans_and_has_one_heading(): void
    {
        foreach ([false, true] as $withPlans) {
            if ($withPlans) {
                $this->plans();
            }
            foreach (self::PAGES as $page) {
                $html = $this->get(route($page))->assertOk()->assertHeaderMissing('X-Robots-Tag')->getContent();
                $this->assertSame(1, substr_count($html, '<h1'), $page);
            }
        }
    }

    public function test_no_dead_links_placeholders_or_inline_script(): void
    {
        $this->plans();

        foreach (self::PAGES as $page) {
            $html = $this->get(route($page))->getContent();
            $this->assertStringNotContainsString('href="#"', $html, $page);
            $this->assertStringNotContainsString('800 000 0000', $html, $page);
            // Data blocks are fine; anything that runs must come from our own files, so the CSP can be enforced here.
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*(src=|application\/))/', $html, $page);
            $this->assertDoesNotMatchRegularExpression('/\son(click|change|submit|load)=/', $html, $page);
        }
    }

    public function test_images_on_the_pages_exist(): void
    {
        $this->plans();

        foreach (self::PAGES as $page) {
            preg_match_all('#/(images/[\w./-]+\.(?:webp|png|jpg))#', $this->get(route($page))->getContent(), $m);
            $this->assertNotEmpty($m[1]);
            foreach (array_unique($m[1]) as $file) {
                $this->assertFileExists(public_path($file), $page);
            }
        }
    }

    public function test_pricing_shows_public_plans_with_both_billing_cycles(): void
    {
        $this->plans();

        $this->get(route('marketing.pricing'))->assertSee('₦8,000')->assertSee('₦6,400')->assertSee('You save 20%')
            ->assertSee('Your trial runs on this plan')->assertDontSee('Secret');
    }

    public function test_sell_online_names_the_plan_that_includes_it(): void
    {
        $this->plans();

        $this->get(route('marketing.sell-online'))->assertSee('The online shop is included from the Growth plan.');
    }

    public function test_tax_pages_show_the_rates_the_engine_applies(): void
    {
        $rate = WhtService::WHT_RATES['technical_fees'];

        foreach (['marketing.tax-rules', 'marketing.guide.wht'] as $page) {
            $html = preg_replace('/\s+/', ' ', $this->get(route($page))->getContent());
            $this->assertStringContainsString("Technical and management fees</th><td class=\"num\">{$rate['company']}%</td><td class=\"num\">{$rate['individual']}%</td>", $html);
        }
        foreach (PayeService::TAX_BANDS as $band) {
            $this->get(route('marketing.tax-rules'))->assertSee($band['rate'] . '%');
        }
    }

    public function test_new_pages_are_in_the_sitemap(): void
    {
        $this->get(route('sitemap'))->assertSee(route('marketing.sell-online'))->assertSee(route('marketing.accountants'));
    }

    public function test_a_contact_message_is_emailed_to_the_team_with_a_reply_address(): void
    {
        Mail::fake();
        config(['marketing.contact_email' => 'team@example.test']);

        $this->post(route('marketing.contact.submit'), $this->message(['name' => "Amaka\r\nBcc: x@example.test"]))->assertSessionHas('success');

        Mail::assertSent(ContactMessage::class, function (ContactMessage $mail) {
            $this->assertStringNotContainsString("\n", $mail->envelope()->subject);
            $this->assertStringContainsString('Please show me payroll.', $mail->render());

            return $mail->hasTo('team@example.test') && $mail->hasReplyTo('amaka@example.test');
        });
    }

    public function test_the_visitor_is_told_when_the_message_could_not_be_sent(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP down'));

        $this->from(route('marketing.contact'))->post(route('marketing.contact.submit'), $this->message())
            ->assertRedirect(route('marketing.contact'))->assertSessionHas('error')->assertSessionMissing('success')
            ->assertSessionHasInput('message', 'Please show me payroll.');
    }

    public function test_contact_form_rejects_bots_and_bad_input(): void
    {
        Mail::fake();

        $this->post(route('marketing.contact.submit'), $this->message(['website' => 'http://spam.test']))->assertSessionHasErrors('website');
        $this->post(route('marketing.contact.submit'), $this->message(['subject' => 'other']))->assertSessionHasErrors('subject');
        $this->post(route('marketing.contact.submit'), $this->message(['email' => 'nope']))->assertSessionHasErrors('email');

        Mail::assertNothingSent();
    }

    public function test_contact_form_is_throttled(): void
    {
        Mail::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('marketing.contact.submit'), $this->message())->assertRedirect();
        }
        $this->post(route('marketing.contact.submit'), $this->message())->assertStatus(429);
    }
}
