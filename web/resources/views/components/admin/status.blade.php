@props(['active' => false])

<span {{ $attributes->class(['admin-record-badge', 'admin-record-badge-active' => $active]) }}>{{ $slot }}</span>
