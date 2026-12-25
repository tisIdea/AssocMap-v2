@use('App\Models\AssociationPosition')
<ul class="member-officers">
    @foreach (AssociationPosition::OFFICER_CODES as $code)
        @foreach ($officers[$code] ?? [null] as $officer)
            <li class="user-identity">
                <span aria-hidden="true">{{ $officer ? mb_strtoupper(mb_substr($officer->first_name, 0, 1).mb_substr($officer->last_name, 0, 1)) : '—' }}</span>
                <div>
                    <small>{{ AssociationPosition::from($code)->label() }}</small>
                    <strong>{{ $officer?->full_name ?? 'Vacant' }}</strong>
                    @if ($officer?->id === $membership->id)<x-admin.status active>You</x-admin.status>@endif
                </div>
            </li>
        @endforeach
    @endforeach
</ul>
