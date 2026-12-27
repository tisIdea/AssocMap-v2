<details class="my-4 rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-800" @if($errors->has('returning')) open @endif>
    <summary class="cursor-pointer font-semibold text-blue-900">{{ $assisted ? 'Assist a returning member' : 'Already have an account from a former association?' }}</summary>
    <form method="post" action="{{ route($assisted ? 'admin.claims.return' : 'account.return') }}" class="mt-4 grid gap-3">
        @csrf
        <p>Link your approved membership to the original account. For conflicting records or lost access, contact an administrator.</p>
        @foreach(['email'=>['Existing account email','email'],'birth_date'=>['Date of birth','date'],'tracking_number'=>['Complete tracking number','password']] as $key=>[$label,$type])
            <label>{{ $label }}<input required class="block min-h-11 w-full rounded-lg border p-2" type="{{ $type }}" name="{{ $key }}" autocomplete="off"></label>
        @endforeach
        @if ($assisted)
            <label><input type="checkbox" name="identity_checked" required> I verified account ownership and both membership records against independent evidence.</label>
            <label>Reason for assistance<input name="reason" maxlength="500" required class="block w-full rounded-lg border p-2"></label>
        @else
            <label>Existing password<input required class="block min-h-11 w-full rounded-lg border p-2" type="password" name="password" autocomplete="current-password"></label>
        @endif
        <button class="min-h-11 rounded-lg bg-blue-800 px-3 font-semibold text-white">Link membership</button>
    </form>
</details>
