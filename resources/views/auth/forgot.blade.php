<x-guest-page title="Reset password">
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <p class="hint">Enter your email and we will send you a link to choose a new password.</p>
        <x-input label="Email" name="email" type="email" required autofocus autocomplete="username" />
        <button class="btn btn-primary min-h-11! w-full">Send reset link</button>
        <p class="text-center text-sm"><a class="link" href="{{ route('login') }}">Back to sign in</a></p>
    </form>
</x-guest-page>
