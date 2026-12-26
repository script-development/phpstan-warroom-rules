@php
    use App\Conventions\DeadCode\Address;
@endphp
{{ $address->street }} {{ $address?->formatted() }}
<a href="{{ \App\Conventions\DeadCode\Address::phoneLink() }}">{{ Address::PHONE }}</a>
