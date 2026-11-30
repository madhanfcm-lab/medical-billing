@if (session('enquiry_sent'))
    <div class="alert alert-ok" role="status"><strong>Thank you. Your message has been received.</strong> Our team will get back to you soon.</div>
@endif
@if (session('enquiry_failed'))
    <div class="alert alert-bad" role="alert"><strong>Sorry, we could not save your message.</strong> Please try again in a moment.</div>
@endif
@if (session('notice'))
    <div class="alert alert-info" role="status">{{ session('notice') }}</div>
@endif
@if ($errors->any())
    <div class="alert alert-bad" role="alert"><strong>Please check the form.</strong> {{ $errors->count() }} {{ \Illuminate\Support\Str::plural('field', $errors->count()) }} need attention.</div>
@endif
