@component('layouts.app', ['title' => 'My account'])
    <h1>My account</h1>
    <div class="card max-w-md">
        <p class="hint mb-4">{{ auth()->user()->name }}, {{ auth()->user()->email }} ({{ auth()->user()->getRoleNames()->join(', ') }})</p>
        <h2 class="mb-3">Change password</h2>
        <form method="POST" action="{{ route('account') }}" class="space-y-4">
            @csrf
            <x-input label="Current password" name="current_password" type="password" required autocomplete="current-password" />
            <x-input label="New password" name="password" type="password" required autocomplete="new-password" />
            <x-input label="New password again" name="password_confirmation" type="password" required autocomplete="new-password" />
            <p class="hint">At least 10 characters, with letters and numbers.</p>
            <button class="btn btn-primary">Change password</button>
        </form>
    </div>
@endcomponent
