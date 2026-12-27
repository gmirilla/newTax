<?php

namespace App\Http\Controllers;

use App\Mail\ContactMessage;
use App\Models\Plan;
use App\Services\CitService;
use App\Services\PayeService;
use App\Services\TurnstileVerifier;
use App\Services\VatService;
use App\Services\WhtService;
use App\Support\PlanFeatures;
use App\Support\TaxDeadlines;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MarketingController extends Controller
{
    public function home(): View
    {
        $plans = $this->publicPlans();
        $deadlines = TaxDeadlines::upcoming(now());
        $vat = collect($deadlines)->firstWhere('tax', 'VAT return');

        return view('marketing.home', [
            'plans'     => $plans,
            'modules'   => PlanFeatures::modules($plans),
            'deadlines' => $deadlines,
            'vatRate'   => VatService::VAT_RATE,
            'vatPeriod' => $vat['period'],
            'vatDue'    => $vat['date'],
            'tour'      => $this->tourSlides(),
        ]);
    }

    public function features(): View
    {
        $plans = $this->publicPlans();

        return view('marketing.features', [
            'startsOn' => fn (string $key) => PlanFeatures::startsOn($plans, $key),
            'vatRate'  => VatService::VAT_RATE,
        ]);
    }

    public function pricing(): View
    {
        $plans = $this->publicPlans();

        return view('marketing.pricing', ['plans' => $plans, 'rows' => PlanFeatures::comparison($plans)]);
    }

    public function sellOnline(): View
    {
        return view('marketing.sell-online', ['plan' => PlanFeatures::startsOn($this->publicPlans(), 'storefront')]);
    }

    public function accountants(): View
    {
        return view('marketing.accountants');
    }

    public function about(): View
    {
        return view('marketing.about');
    }

    public function faq(): View
    {
        return view('marketing.faq');
    }

    public function taxRules(): View
    {
        return view('marketing.tax-rules', [
            'vatRate' => VatService::VAT_RATE,
            'vatDay'  => VatService::VAT_FILING_DAY,
            'wht'     => $this->whtRows(),
            'bands'   => PayeService::TAX_BANDS,
            'cit'     => [
                'rates'     => CitService::CIT_RATES,
                'threshold' => CitService::SMALL_COMPANY_THRESHOLD,
                'levy'      => CitService::DEVELOPMENT_LEVY_RATE,
                'min_rate'  => CitService::MINIMUM_TAX_RATE,
                'min_floor' => CitService::MINIMUM_TAX_FLOOR,
            ],
        ]);
    }

    public function contact(): View
    {
        return view('marketing.contact');
    }

    public function guides(): View
    {
        return view('marketing.guides.index');
    }

    public function guideVat(): View
    {
        return view('marketing.guides.vat');
    }

    public function guideWht(): View
    {
        return view('marketing.guides.wht', ['wht' => $this->whtRows()]);
    }

    public function guidePaye(): View
    {
        // Same bands the payroll engine uses, so the calculator cannot drift from it.
        return view('marketing.guides.paye', ['bands' => PayeService::TAX_BANDS]);
    }

    public function privacy(): View
    {
        return view('marketing.privacy');
    }

    public function terms(): View
    {
        return view('marketing.terms');
    }

    public function contactSubmit(Request $request, TurnstileVerifier $turnstile): RedirectResponse
    {
        $data = $request->validate([
            'name'    => 'required|string|max:255',
            'email'   => 'required|email|max:255',
            'phone'   => 'nullable|string|max:20',
            'company' => 'nullable|string|max:255',
            'subject' => ['required', Rule::in(array_keys(ContactMessage::TOPICS))],
            'message' => 'required|string|max:3000',
            'website' => 'prohibited', // honeypot: real people never see or fill this
        ]);

        if (! $turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return back()->withInput()->with('error', 'We could not confirm you are not a robot. Please try again.');
        }

        // Sent now, not queued: the visitor must only be told "sent" when it was.
        try {
            Mail::to(config('marketing.contact_email'))->send(new ContactMessage($data));
        } catch (\Throwable $e) {
            Log::error('Contact form message could not be sent: ' . $e->getMessage());

            return back()->withInput()->with('error', 'Your message was not sent because of a problem on our side. Please email us at ' . config('marketing.contact_email') . '.');
        }

        return back()->with('success', 'Your message has been sent. We will reply to ' . $data['email'] . ' within one business day.');
    }

    /** Withholding rates as the tax engine applies them: [label, company %, individual %]. */
    private function whtRows(): array
    {
        $labels = [
            'services' => 'Services', 'contracts' => 'Contracts (construction, supply)', 'rent' => 'Rent and leases',
            'technical_fees' => 'Technical and management fees', 'directors_fees' => "Directors' fees", 'commissions' => 'Commissions',
            'dividends' => 'Dividends', 'interest' => 'Interest', 'royalties' => 'Royalties',
        ];

        return collect($labels)->filter(fn ($label, $key) => isset(WhtService::WHT_RATES[$key]))
            ->map(fn ($label, $key) => [$label, WhtService::WHT_RATES[$key]['company'], WhtService::WHT_RATES[$key]['individual']])
            ->values()->all();
    }

    /** @return \Illuminate\Support\Collection<int, Plan> */
    private function publicPlans()
    {
        return Plan::where('is_active', true)->where('is_public', true)->orderBy('sort_order')->get();
    }

    private function tourSlides(): array
    {
        $slides = [
            'dashboard'      => ['Your dashboard', 'Sales, unpaid invoices, VAT and payroll for the year so far.'],
            'invoice-create' => ['Write an invoice', 'VAT and the total are worked out as you type.'],
            'invoices'       => ['Track what you are owed', 'See which invoices are paid, part paid or still open.'],
            'expenses'       => ['Record expenses', 'Attach the receipt, then approve and pay.'],
            'vat'            => ['Check your VAT return', 'The monthly total, with every invoice and expense behind it.'],
            'tax'            => ['All your taxes in one place', 'VAT, withholding tax and company income tax, with due dates.'],
            'payroll'        => ['Run payroll', 'PAYE, pension and NHF worked out for each person, with payslips.'],
            'profit-loss'    => ['See your profit', 'Download it as a PDF or Excel file.'],
            'ledger'         => ['Open the ledger', 'Every entry behind every figure.'],
            'inventory'      => ['Count your stock', 'What you have, what it is worth and what is running low.'],
            'clients'        => ['Work for several companies', 'Accounting firms open each client from one login.'],
        ];

        return array_map(fn (string $key, array $s) => [
            'src' => asset("images/marketing/app/full-{$key}.webp"), 'title' => $s[0], 'body' => $s[1],
        ], array_keys($slides), $slides);
    }
}
