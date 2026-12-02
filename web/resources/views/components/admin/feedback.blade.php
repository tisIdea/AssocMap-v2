@props(['heading' => 'Review the highlighted fields.', 'validation' => true])

@if (session('status'))
    <p class="workspace-notice" role="status">{{ session('status') }}</p>
@endif
@if ($validation && $errors->any())
    <div class="admin-form-alert" role="alert">
        <strong>{{ $heading }}</strong>
        <ul>
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif
