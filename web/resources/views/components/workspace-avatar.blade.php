@props(['account'])
<span class="workspace-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($account->first_name, 0, 1).mb_substr($account->last_name ?? '', 0, 1)) }}</span>
