<x-guest-page title="Choose a new password">
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-input label="Email" name="email" type="email" :value="old('email', $email)" required autocomplete="username" />
        <x-input label="New password" name="password" type="password" required autocomplete="new-password" />
        <x-input label="New password again" name="password_confirmation" type="password" required autocomplete="new-password" />
        <p class="hint">At least 10 characters, with letters and numbers.</p>
        <button class="btn btn-primary min-h-11! w-full">Change password</button>
    </form>
</x-guest-page>
