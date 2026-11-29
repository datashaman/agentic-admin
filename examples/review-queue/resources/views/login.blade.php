<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Review Queue</title>
</head>
<body>
    <main>
        <h1>Sign in to the review queue</h1>
        @if ($errors->any())
            <p role="alert">{{ $errors->first() }}</p>
        @endif
        <form method="post" action="{{ route('login') }}">
            @csrf
            <p>
                <label for="email">Email</label>
                <input id="email" name="email" type="email" autocomplete="username" value="{{ is_string(old('email')) ? old('email') : '' }}" required>
            </p>
            <p>
                <label for="password">Password</label>
                <input id="password" name="password" type="password" autocomplete="current-password" required>
            </p>
            <button type="submit">Sign in</button>
        </form>
    </main>
</body>
</html>
