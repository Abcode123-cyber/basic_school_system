@props(['name', 'size' => null])
<svg {{ $attributes->class(['icon', 'icon-'.$size => $size]) }} aria-hidden="true" focusable="false"><use href="#i-{{ $name }}"/></svg>
