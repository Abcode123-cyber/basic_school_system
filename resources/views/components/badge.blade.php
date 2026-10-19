@props(['status' => null, 'type' => null])
@php
  $map = ['active' => 'ok', 'current' => 'ok', 'completed' => 'ok', 'inactive' => 'warn', 'suspended' => 'warn', 'graduated' => 'info', 'withdrawn' => 'bad', 'transferred_out' => 'bad',
          'resigned' => 'warn', 'terminated' => 'bad', 'retired' => 'info', 'previewed' => 'info', 'cancelled' => 'warn', 'exception' => 'warn'];
  $t = $type ?? ($map[$status] ?? 'neutral');
@endphp
<span {{ $attributes->class(['badge', 'badge-'.$t => $t !== 'neutral']) }}>{{ $slot->isEmpty() ? ucfirst(str_replace('_', ' ', (string) $status)) : $slot }}</span>
