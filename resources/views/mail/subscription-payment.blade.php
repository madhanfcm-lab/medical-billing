<!DOCTYPE html>
<html><body style="font-family: Arial, sans-serif; color:#1d2b36; font-size:15px; line-height:1.5">
<p>Hello,</p>
<p>Thank you. We received <strong>{{ money($payment->amount) }}</strong> for <strong>{{ $org->name }}</strong> ({{ $payment->mode_label }}, {{ format_date($payment->paid_on) }}).</p>
<p>Your subscription is now paid until <strong>{{ format_date($payment->new_paid_until) }}</strong>. Your invoice <strong>{{ $payment->invoice_number }}</strong> is attached.</p>
<p>{{ $platform['name'] }}</p>
</body></html>
