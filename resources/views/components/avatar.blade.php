@props(['initials', 'large' => false])
<span {{ $attributes->class(['avatar', 'avatar-lg' => $large]) }} aria-hidden="true">{{ $initials }}</span>
