@extends('website.layout')
@section('title', 'Book an appointment | '.$clinic.', '.$site->area())
@section('description', 'Request an appointment at '.$clinic.' in '.$site->text('location').' in four quick steps: choose a branch, a treatment, a time and leave your number. We call to confirm.')
@php
    $options = $site->treatments()->pluck('title')->values();
    $pickBranch = (int) request('branch');
    $pickTreatment = (string) request('treatment');
    $slots = array_keys(config('website.time_slots'));
@endphp
@section('content')
@include('website.partials.page-hero', ['current' => 'Book an appointment', 'heading' => __('Book an <span class="serif">appointment</span>'), 'lead' => 'Four short steps. No payment online: we will call you to confirm a time.'])
<section class="section ivory">
    <div class="wrap book">
        <div class="form-card book-card" data-enquiry-wrap>
            <ol class="stepper" aria-label="{{ __('Progress') }}" data-stepper>
                @foreach (['Branch', 'Treatment', 'Date & time', 'Your details'] as $i => $label)<li data-dot="{{ $i + 1 }}" @if ($i === 0) aria-current="step" @endif><span class="n">{{ $i + 1 }}</span><span class="l">{{ $label }}</span></li>@endforeach
            </ol>
            <form action="{{ route('public.enquiry') }}" method="POST" data-enquiry-form data-steps novalidate>
                @csrf
                <fieldset class="bstep" data-step="1"><legend>{{ __('Which branch is easiest for you?') }}</legend>
                    @if (count($cards) > 1)
                        <div class="choices">@foreach ($cards as $i => $c)<label class="choice"><input type="radio" name="branch_id" value="{{ $c['id'] }}" @checked($pickBranch ? $pickBranch === $c['id'] : $i === 0) data-label="{{ $c['name'] }}"><span><b>{{ $c['name'] }}</b>@if ($c['address'])<small>{{ \Illuminate\Support\Str::limit($c['address'], 70) }}</small>@endif</span></label>@endforeach</div>
                    @elseif (count($cards) === 1)<input type="hidden" name="branch_id" value="{{ $cards[0]['id'] }}" data-label="{{ $cards[0]['name'] }}"><p class="choice-one"><i class="bi bi-geo-alt-fill"></i>{{ $cards[0]['name'] }}</p>@endif
                </fieldset>
                <fieldset class="bstep" data-step="2"><legend>{{ __('What do you need?') }}</legend>
                    <div class="choices chips">
                        <label class="choice chip"><input type="radio" name="treatment" value="" @checked($pickTreatment === '') data-label="Check-up / not sure"><span>{{ __('Check-up / not sure') }}</span></label>
                        @foreach ($options as $o)<label class="choice chip"><input type="radio" name="treatment" value="{{ $o }}" @checked($pickTreatment === $o) data-label="{{ $o }}"><span>{{ $o }}</span></label>@endforeach
                    </div>
                </fieldset>
                <fieldset class="bstep" data-step="3"><legend>{{ __('When would you like to come?') }}</legend>
                    <div class="fgrid one">
                        <div class="field"><label for="book-date">{{ __('Preferred date') }} <span class="opt">{{ __('(optional)') }}</span></label><input class="input" id="book-date" name="preferred_date" type="date" min="{{ today()->toDateString() }}" data-label-date><div class="err-msg" data-err="preferred_date"></div></div>
                        <div class="field"><span class="lbl">{{ __('Preferred time') }}</span>
                            <div class="choices chips"><label class="choice chip"><input type="radio" name="time_slot" value="" checked data-label="Any time"><span>{{ __('Any time') }}</span></label>@foreach ($slots as $slot)<label class="choice chip"><input type="radio" name="time_slot" value="{{ $slot }}" data-label="{{ $slot }}"><span>{{ preg_replace('/\b0(\d)/', '$1', str_replace([':00', ' - '], ['', ' – '], $slot)) }}</span></label>@endforeach</div></div>
                    </div>
                </fieldset>
                <fieldset class="bstep" data-step="4"><legend>{{ __('Where can we reach you?') }}</legend>
                    <div class="fgrid">
                        <div class="field"><label for="book-name">{{ __('Your name') }} <em>*</em></label><input class="input" id="book-name" name="name" autocomplete="name" placeholder="{{ __('Full name') }}" required><div class="err-msg" data-err="name"></div></div>
                        <div class="field"><label for="book-phone">{{ __('Mobile number') }} <em>*</em></label><div class="phone"><span>+91</span><input class="input" id="book-phone" name="phone" type="tel" inputmode="numeric" maxlength="10" autocomplete="tel-national" placeholder="{{ __('10-digit number') }}" required></div><div class="err-msg" data-err="phone"></div></div>
                        <div class="field full"><label for="book-msg">{{ __('Anything we should know?') }} <span class="opt">{{ __('(optional)') }}</span></label><textarea class="textarea" id="book-msg" name="message" rows="3" maxlength="1000" placeholder="{{ __('e.g. pain in the upper right tooth') }}"></textarea></div>
                    </div>
                    <div class="summary" data-summary aria-live="polite"></div>
                    <label class="consent" for="book-consent"><input type="checkbox" id="book-consent" name="consent" value="1" required><span>{{ __('I agree that :v1 may use these details to contact me about this appointment request.', ['v1' => $clinic]) }} <a href="{{ route('site.privacy') }}" target="_blank">{{ __('Privacy') }}</a></span></label>
                    <div class="err-msg" data-err="consent"></div>
                </fieldset>
                <div class="hp" aria-hidden="true"><label>{{ __('Company') }} <input type="text" name="company" tabindex="-1" autocomplete="off"></label></div>
                <div class="err-msg" data-form-error role="alert"></div>
                <div class="bnav">
                    <button type="button" class="btn btn-line" data-back hidden><i class="bi bi-arrow-left"></i>{{ __('Back') }}</button>
                    <button type="button" class="btn btn-gold" data-next>{{ __('Next') }}<i class="bi bi-arrow-right"></i></button>
                    <button type="submit" class="btn btn-gold" data-submit hidden><i class="bi bi-calendar2-check-fill"></i><span>{{ __('Request Appointment') }}</span></button>
                </div>
                <div class="form-note"><i class="bi bi-lock-fill"></i>{{ __('This is a request, not a confirmed booking. Nothing to pay online.') }}</div>
            </form>
            <div class="done" data-enquiry-done role="status" aria-live="polite">
                <div class="tick"><i class="bi bi-check-lg"></i></div>
                <h3>{{ __('Request received') }}</h3>
                <p data-done-text></p>
                @if ($wa)<a class="btn btn-brand" data-done-wa target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}"><i class="bi bi-whatsapp"></i>{{ __('Message us on WhatsApp') }}</a>@endif
            </div>
        </div>
        <aside class="book-side">
            <h2 class="sr-only">{{ __('Before you book') }}</h2>
            <ul class="perks light">
                <li><i class="bi bi-telephone-inbound-fill"></i><span><b>{{ __('We call to confirm') }}</b>{{ __('A real person rings you to agree the day and time.') }}</span></li>
                <li><i class="bi bi-shield-check"></i><span><b>{{ __('Nothing to pay online') }}</b>{{ __('You pay at the clinic, after your treatment.') }}</span></li>
                <li><i class="bi bi-lightning-charge-fill"></i><span><b>{{ __('Toothache or emergency?') }}</b>{{ __('Please call us instead for the quickest help.') }}</span></li>
            </ul>
            @if ($phone)<div class="callbox"><small>{{ __('Prefer to talk? Call us') }}</small><a href="tel:+{{ $phoneDigits }}">{{ $phone }}</a></div>@endif
        </aside>
    </div>
</section>
@endsection
