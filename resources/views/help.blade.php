@extends('layouts.app')
@section('title', __('How it works'))
@section('subtitle', __('The front desk in five minutes: one person, one screen, from the first hello to the receipt.'))
@section('breadcrumbs')<li class="breadcrumb-item active">{{ __('How it works') }}</li>@endsection

@section('content')
<div class="row g-4">
    <div class="col-lg-8">

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-lightbulb text-warning me-2"></i>{{ __('The idea') }}</div>
            <div class="card-body">
                <p class="mb-2"><strong>{!! __('The patient\'s page is your desk.') !!}</strong> {{ __('You never have to hunt through Bills, Receipts and Visits separately. Open the patient, and everything you need is right there: what happened before, what they owe, and the buttons to do the next thing.') }}</p>
                <div class="row g-2 text-center mt-2">
                    <div class="col-6 col-md-3"><div class="chip chip-brand w-100 justify-content-center py-2"><i class="bi bi-search"></i>{{ __('1 · Find') }}</div></div>
                    <div class="col-6 col-md-3"><div class="chip chip-brand w-100 justify-content-center py-2"><i class="bi bi-receipt"></i>{{ __('2 · New bill') }}</div></div>
                    <div class="col-6 col-md-3"><div class="chip chip-brand w-100 justify-content-center py-2"><i class="bi bi-cash-coin"></i>{{ __('3 · Take payment') }}</div></div>
                    <div class="col-6 col-md-3"><div class="chip chip-brand w-100 justify-content-center py-2"><i class="bi bi-printer"></i>{{ __('4 · Print receipt') }}</div></div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><span class="badge bg-success me-2">{{ __('First time') }}</span>{{ __('A new patient walks in') }}</div>
            <div class="card-body py-2">
                <div class="help-step"><span class="n">1</span><div><strong>{{ __('Search first.') }}</strong> {{ __('Type their name or phone in the box at the top (press') }} <kbd>/</kbd> {{ __('to jump there). Always check: they may already be registered.') }}</div></div>
                <div class="help-step"><span class="n">2</span><div><strong>{{ __('Not found? Register.') }}</strong> {{ __('The search offers') }} <em>{{ __('“Register … as a new patient”') }}</em>{{ __('. Fill the name, gender and mobile number (age or date of birth helps). The system gives them an ID like') }} <code>{{ __('PAT-2026-00013') }}</code>.</div></div>
                <div class="help-step"><span class="n">3</span><div><strong>{{ __('Click “Save & start bill”.') }}</strong> {{ __('Their page opens with the bill panel already open.') }}</div></div>
                <div class="help-step"><span class="n">4</span><div><strong>{{ __('Make the bill.') }}</strong> {{ __('Pick the doctor, add the services (price fills in; you can change it), add a discount if allowed. Leave') }} <em>{!! __('“Also record today\'s visit”') !!}</em> {{ __('on.') }}</div></div>
                <div class="help-step"><span class="n">5</span><div><strong>{{ __('Take the money in the same panel.') }}</strong> {{ __('Type what they are paying now (or press') }} <em>{{ __('Pay full') }}</em>{{ __('), choose Cash / UPI / Card…, add the reference number for non-cash.') }} <em>{{ __('Save bill.') }}</em></div></div>
                <div class="help-step"><span class="n">6</span><div><strong>{{ __('Print.') }}</strong> {{ __('A banner on the patient page gives') }} <em>{{ __('Print bill') }}</em> {{ __('and') }} <em>{{ __('Print receipt') }}</em> {{ __('buttons.') }}</div></div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><span class="badge bg-info me-2">{{ __('Coming back') }}</span>{{ __('The same patient comes a second time') }}</div>
            <div class="card-body py-2">
                <div class="help-step"><span class="n">1</span><div><strong>{{ __('Search') }}</strong> {!! __('by name or phone and open them. You\'ll see at once:') !!} <em>{{ __('how much they owe') }}</em> {{ __('(red box),') }} <em>{!! __('what\'s already happened today') !!}</em>{{ __(', and their full history, newest first.') }}</div></div>
                <div class="help-step"><span class="n">2</span><div><strong>{{ __('Did they owe money from last time?') }}</strong> {{ __('Click') }} <em>{{ __('Receive payment') }}</em>{{ __('. Type what they hand over. It is applied to their') }} <em>{{ __('oldest unpaid bill first') }}</em>{{ __(', then the next, and you print one receipt for the whole amount.') }}</div></div>
                <div class="help-step"><span class="n">3</span><div><strong>{{ __('New treatment today?') }}</strong> {{ __('Click') }} <em>{{ __('New bill') }}</em>{{ __(', exactly as for a new patient. It is a separate bill with its own number; the old bills stay as they were.') }}</div></div>
                <div class="help-step"><span class="n">4</span><div><strong>{{ __('Doctor wants them back?') }}</strong> <em>{{ __('Set follow-up') }}</em> {{ __('on the same page: date, optional time, reason.') }}</div></div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-wallet2 me-2 text-primary"></i>{{ __('How money works (so it never feels confusing)') }}</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4">{{ __('Bill') }}</dt><dd class="col-sm-8">{{ __('What was done and what it costs. Printed as an') }} <em>{{ __('Invoice') }}</em> (<code>{{ __('INV-…') }}</code>{{ __('). Never deleted: if it was a mistake, an admin') }} <em>{{ __('cancels') }}</em> {{ __('it with a reason.') }}</dd>
                    <dt class="col-sm-4">{{ __('Paid / Balance') }}</dt><dd class="col-sm-8">{{ __('A bill is') }} <strong>{{ __('Unpaid') }}</strong>, <strong>{{ __('Partially paid') }}</strong> {{ __('or') }} <strong>{{ __('Paid') }}</strong>{{ __('. It updates by itself when you take payment. The red') }} <em>{{ __('Due') }}</em> {{ __('box on the patient page is the total balance across all their bills.') }}</dd>
                    <dt class="col-sm-4">{{ __('Receipt') }}</dt><dd class="col-sm-8">{{ __('Proof of every payment (') }}<code>{{ __('RCP-…') }}</code>{{ __('). Each payment gets one; a') }} <em>{{ __('Receive payment') }}</em> {{ __('that covers several bills prints as one combined receipt.') }}</dd>
                    <dt class="col-sm-4">{{ __('Pay later / part payment') }}</dt><dd class="col-sm-8">{{ __('Save the bill with 0 or a smaller amount. The rest stays as') }} <em>{{ __('Due') }}</em> {!! __('on the patient\'s page until it is received.') !!}</dd>
                    <dt class="col-sm-4">{{ __('Wrong amount?') }}</dt><dd class="col-sm-8">{!! __('You can\'t edit a saved bill, which protects the books. Ask an admin to cancel it (reason required), then make a correct one.') !!}</dd>
                </dl>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-list-check me-2 text-primary"></i>{!! __('Doctor\'s fee, changing prices, new services') !!}</div>
            <div class="card-body">
                <p><strong>{!! __('Doctor\'s fee.') !!}</strong> {{ __('When you choose the doctor on a bill, their consultation fee is added as the first line. Change the price, or press the red ✕ to remove it (for example a free follow-up).') }}</p>
                <p><strong>{{ __('Prices that are not fixed.') }}</strong> {!! __('Under each price you\'ll see the') !!} <em>{{ __('standard price') }}</em>{{ __('. If you charge less, it shows') }} <em>{{ __('↓ ₹300 less') }}</em> {{ __('and the total shows') }} <em>{{ __('Below standard prices') }}</em>{{ __(', so you always know how much was reduced. A') }} <em>{{ __('discount') }}</em> {{ __('is different: it is for the whole bill and needs a reason.') }}</p>
                <p class="mb-0"><strong>{{ __('A treatment that is not in the list.') }}</strong> {{ __('Type its name in the service box and choose') }} <em>{{ __('Add “…” as a new service') }}</em>{{ __('. Enter the category and the usual price, and it is added and used on the bill immediately.') }}</p>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><i class="bi bi-calendar2-check me-2 text-primary"></i>{{ __('Treatment paid in instalments (EMI)') }}</div>
            <div class="card-body">
                <p>{!! __('For big treatments, like braces for ₹30,000 at ₹3,000 a month: on the patient\'s page choose') !!} <strong>{{ __('More → New EMI plan') }}</strong>{{ __('. Enter the total and either the months or the monthly amount; the schedule is shown before you save.') }}</p>
                <p><strong>{{ __('Bill or no bill?') }}</strong> {!! __('A plan can stand alone, or you can pick one of the patient\'s') !!} <em>{{ __('unpaid bills') }}</em> {{ __('on the EMI form to split it into instalments. Then payments on the plan also settle that bill, so nothing is counted twice, and the bill is paid through the plan from then on.') }}</p>
                <p class="mb-0">{{ __('The patient can then pay') }} <em>{{ __('any amount, any day') }}</em>{{ __('. It goes to the oldest unpaid instalment first and carries over. Their EMI shows in the') }} <em>{{ __('Due') }}</em> {{ __('box, and') }} <em>{{ __('Receive payment') }}</em> {{ __('has a tab for each plan, so bills and instalments are taken from the same dialog. Overdue instalments appear on the dashboard with a WhatsApp reminder button.') }}</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-sunset me-2 text-primary"></i>{{ __('End of the day') }}</div>
            <div class="card-body py-2">
                <div class="help-step"><span class="n">1</span><div><strong>{{ __('Attendance') }}</strong>: <em>{{ __('Take attendance') }}</em> {{ __('(under “+ New”): press') }} <em>{{ __('Mark all present') }}</em>{{ __(', change the exceptions, save.') }}</div></div>
                <div class="help-step"><span class="n">2</span><div><strong>{{ __('Check the money.') }}</strong> {!! __('The dashboard shows today\'s collection by mode. An admin can open') !!} <em>{{ __('Reports → Daily Collection') }}</em> {{ __('and tally cash against the drawer.') }}</div></div>
                <div class="help-step"><span class="n">3</span><div><strong>{{ __('Tomorrow: appointments and branches.') }}</strong> {{ __('Book from the patient page, then') }} <em>{{ __('Confirm') }}</em> {{ __('once the patient says yes. Press') }} <em>{{ __('Arrived') }}</em> {{ __('on the day. If you work in more than one branch, switch from the top bar: each branch has its own bills, visits and appointments, while patients are shared.') }}</div></div>
                <div class="help-step"><span class="n">4</span><div><strong>{{ __('Follow-ups.') }}</strong> {{ __('Missed ones are flagged overnight and show under') }} <em>{{ __('Follow-ups → Overdue / Missed') }}</em>{{ __('; one tap sends a WhatsApp message.') }}</div></div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card is-sticky-top">
            <div class="card-header">{{ __('Quick answers') }}</div>
            <div class="card-body small">
                <p><strong>{!! __('I can\'t find the patient.') !!}</strong><br>{!! __('Search by phone number, or just the first few letters of the name. If they\'re really new, use “Register”.') !!}</p>
                <p><strong>{{ __('Two people share a phone.') }}</strong><br>{{ __('Each patient needs their own number in the system; use an alternate number for the second person, or ask the admin.') }}</p>
                <p><strong>{{ __('They paid more than the bill.') }}</strong><br>{!! __('The system won\'t accept more than what is due. Record only the bill amount.') !!}</p>
                <p><strong>{!! __('Why can\'t I see a button?') !!}</strong><br>{!! __('Your role doesn\'t allow it (for example, only admins cancel bills or reschedule EMI).') !!}</p>
                <p class="mb-0"><strong>{{ __('Keyboard shortcuts.') }}</strong><br><kbd>/</kbd> {{ __('search patients ·') }} <kbd>{{ __('Enter') }}</kbd> {{ __('next field in a bill ·') }} <kbd>{{ __('Alt') }}</kbd>+<kbd>A</kbd> {{ __('add a bill row.') }}</p>
            </div>
        </div>
    </div>
</div>
@endsection
