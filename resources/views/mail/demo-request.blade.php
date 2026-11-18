New demo request on {{ config('product.name') }}

Name: {{ $demo->name }}
Clinic: {{ $demo->clinic_name }}
Email: {{ $demo->email }}
@if ($demo->phone)
Phone: {{ $demo->phone }}
@endif
@if ($demo->specialty)
Specialty: {{ config('specialties.registry.'.$demo->specialty.'.label', $demo->specialty) }}
@endif
@if ($demo->branches)
Branches: {{ $demo->branches }}
@endif
@if ($demo->message)

Message:
{{ $demo->message }}
@endif
