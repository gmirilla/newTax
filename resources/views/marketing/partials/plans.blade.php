{{-- $plans, and $short to leave out the feature lists --}}
@php
    $trialId = $plans->first(fn ($p) => $p->trial_days > 0)?->id;
    $n = fn ($v) => '₦' . number_format((float) $v);
@endphp
<div class="mk-plans">
    @foreach($plans as $plan)
    @php $free = (float) $plan->price_monthly == 0; $yearly = (float) $plan->price_yearly; @endphp
    <div class="mk-plan {{ $plan->id === $trialId ? 'mk-plan-trial' : '' }}">
        <h3>{{ $plan->name }}</h3>
        <p class="mt-1.5 mb-6">{{ $plan->description }}</p>
        @if($free)
            <p class="mk-price">₦0</p><p class="mt-2">Free for as long as you like</p>
        @else
            <div class="mk-monthly"><p class="mk-price">{{ $n($plan->price_monthly) }}</p><p class="mt-2">per month</p></div>
            <div class="mk-yearly">
                @if($yearly > 0)
                <p class="mk-price">{{ $n($yearly / 12) }}</p><p class="mt-2">per month, {{ $n($yearly) }} paid once a year{{ $plan->yearlyDiscount() > 0 ? ". You save {$plan->yearlyDiscount()}%." : '' }}</p>
                @else
                <p class="mk-price">{{ $n($plan->price_monthly) }}</p><p class="mt-2">per month, billed monthly only</p>
                @endif
            </div>
        @endif
        @unless($short ?? false)
        <ul class="mk-ticks mt-6">
            @foreach(\App\Support\PlanFeatures::summary($plan) as $line)<li>{{ $line }}</li>@endforeach
        </ul>
        @endunless
        <div class="mt-auto pt-7">
            <a href="{{ route('register') }}" class="mk-btn w-full {{ $plan->id === $trialId ? 'mk-btn-main' : 'mk-btn-line' }}">Start free trial</a>
            @if($plan->id === $trialId)<p class="mt-3 text-center">Your trial runs on this plan</p>@endif
        </div>
    </div>
    @endforeach
</div>
