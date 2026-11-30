New {{ strtolower($enquiry->typeLabel()) }} on {{ \App\Marketing\Site::name() }}

Name: {{ $enquiry->name }}
Email: {{ $enquiry->email }}
@foreach (['phone' => 'Phone', 'organization' => 'Organisation', 'subject' => 'Subject', 'product' => 'Product', 'plan' => 'Plan', 'branches' => 'Branches'] as $k => $label)
@if ($enquiry->{$k})
{{ $label }}: {{ $enquiry->{$k} }}
@endif
@endforeach
@if ($enquiry->message)

Message:
{{ $enquiry->message }}
@endif
