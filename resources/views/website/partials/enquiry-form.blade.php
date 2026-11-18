{{-- The enquiry form. $uid keeps ids unique when it appears twice on a page; $treatment pre-selects what they asked about. --}}
@php
    $uid = $uid ?? 'f';
    $treatment = $treatment ?? '';
    $options = collect($site->treatments())->pluck('title')->merge(config('website.more_treatments'))->unique()->values();
@endphp
<div data-enquiry-wrap>
    <form action="{{ route('public.enquiry') }}" method="POST" data-enquiry-form novalidate>
        @csrf
        <div class="fgrid {{ ($compact ?? false) ? 'one' : '' }}">
            <div class="field"><label for="{{ $uid }}-name">{{ __('Your name') }} <em>*</em></label><input class="input" id="{{ $uid }}-name" name="name" autocomplete="name" placeholder="{{ __('Full name') }}" value="{{ old('name') }}" required><div class="err-msg" data-err="name">{{ $errors->first('name') }}</div></div>
            <div class="field"><label for="{{ $uid }}-phone">{{ __('Mobile number') }} <em>*</em></label><div class="phone"><span>+91</span><input class="input" id="{{ $uid }}-phone" name="phone" type="tel" inputmode="numeric" maxlength="10" autocomplete="tel-national" placeholder="{{ __('10-digit number') }}" value="{{ old('phone') }}" required></div><div class="err-msg" data-err="phone">{{ $errors->first('phone') }}</div></div>
            @if (count($cards) > 1)
                <div class="field"><label for="{{ $uid }}-branch">{{ __('Preferred branch') }}</label><select class="select" id="{{ $uid }}-branch" name="branch_id">@foreach ($cards as $c)<option value="{{ $c['id'] }}" @selected(old('branch_id') == $c['id'])>{{ $c['name'] }}</option>@endforeach</select></div>
            @elseif (count($cards) === 1)
                <input type="hidden" name="branch_id" value="{{ $cards[0]['id'] }}">
            @endif
            <div class="field"><label for="{{ $uid }}-treatment">{{ __('What do you need?') }}</label>
                <select class="select" id="{{ $uid }}-treatment" name="treatment">
                    <option value="">{{ __('Check-up / not sure') }}</option>
                    @foreach ($options as $o)<option value="{{ $o }}" @selected($treatment === $o)>{{ $o }}</option>@endforeach
                </select></div>
            <div class="field"><label for="{{ $uid }}-date">{{ __('Preferred date') }}</label><input class="input" id="{{ $uid }}-date" name="preferred_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('preferred_date') }}"><div class="err-msg" data-err="preferred_date">{{ $errors->first('preferred_date') }}</div></div>
            <div class="field"><label for="{{ $uid }}-slot">{{ __('Preferred time') }}</label>
                <select class="select" id="{{ $uid }}-slot" name="time_slot"><option value="">{{ __('Any time') }}</option>@foreach (array_keys(config('website.time_slots')) as $slot)<option value="{{ $slot }}">{{ preg_replace('/\b0(\d)/', '$1', str_replace([':00', ' - '], ['', ' – '], $slot)) }}</option>@endforeach</select></div>
            <div class="field full"><label for="{{ $uid }}-msg">{{ __('Anything we should know?') }} <span style="font-weight:500;color:var(--muted)">{{ __('(optional)') }}</span></label><textarea class="textarea" id="{{ $uid }}-msg" name="message" rows="3" maxlength="1000" placeholder="{{ __('e.g. pain in the upper right tooth, sensitivity to cold…') }}">{{ old('message') }}</textarea></div>
            <div class="hp" aria-hidden="true"><label>{{ __('Company') }} <input type="text" name="company" tabindex="-1" autocomplete="off"></label></div>
        </div>
        <label class="consent" for="{{ $uid }}-consent"><input type="checkbox" id="{{ $uid }}-consent" name="consent" value="1" required @checked(old('consent'))><span>{{ __('I agree that :v1 may use these details to contact me about this appointment request.', ['v1' => $clinic]) }} <a href="{{ route('site.privacy') }}" target="_blank">{{ __('Privacy') }}</a></span></label>
        <div class="err-msg" data-err="consent">{{ $errors->first('consent') }}</div>
        <div class="err-msg" data-form-error role="alert" style="margin-top:14px"></div>
        <button class="btn btn-gold btn-block" type="submit" style="margin-top:20px"><i class="bi bi-calendar2-check-fill"></i><span>{{ __('Request Appointment') }}</span></button>
        <div class="form-note"><i class="bi bi-lock-fill"></i>{{ __('This is a request, not a confirmed booking. Nothing to pay online.') }}</div>
    </form>
    <div class="done" data-enquiry-done role="status" aria-live="polite">
        <div class="tick"><i class="bi bi-check-lg"></i></div>
        <h3>{{ __('Request received') }}</h3>
        <p data-done-text></p>
        @if ($wa)<a class="btn btn-brand" data-done-wa target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}"><i class="bi bi-whatsapp" style="color:#4ade80"></i>{{ __('Message us on WhatsApp') }}</a>@endif
    </div>
</div>
