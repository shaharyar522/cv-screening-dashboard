<x-guest-page title="Sign in">
    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <x-input label="Email" name="email" type="email" :value="old('email')" required autofocus autocomplete="username" />
        <x-input label="Password" name="password" type="password" required autocomplete="current-password" />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
        <button class="btn btn-primary min-h-11! w-full">Sign in</button>
        <p class="text-center text-sm"><a class="link" href="{{ route('password.request') }}">Forgot your password?</a></p>
    </form>
</x-guest-page>
