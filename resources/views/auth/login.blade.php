<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        :root {
            color-scheme: light;
            font-family: Inter, ui-sans-serif, system-ui, sans-serif;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #f4f6fb;
            color: #18212f;
        }

        .panel {
            width: min(100%, 420px);
            box-sizing: border-box;
            background: #fff;
            border: 1px solid #d7dfeb;
            border-radius: 8px;
            padding: 28px;
            box-shadow: 0 18px 50px rgba(24, 33, 47, 0.08);
        }

        h1 {
            margin: 0 0 8px;
            font-size: 1.5rem;
        }

        p {
            margin: 0 0 20px;
            color: #526075;
            line-height: 1.5;
        }

        label {
            display: block;
            margin-bottom: 14px;
            font-size: 0.95rem;
            font-weight: 600;
        }

        input {
            width: 100%;
            box-sizing: border-box;
            margin-top: 6px;
            border: 1px solid #c9d3e2;
            border-radius: 6px;
            padding: 12px 14px;
            font: inherit;
            background: #fff;
        }

        input:focus {
            outline: 2px solid #3b82f6;
            outline-offset: 1px;
            border-color: #3b82f6;
        }

        button {
            width: 100%;
            border: 0;
            border-radius: 6px;
            padding: 12px 14px;
            font: inherit;
            font-weight: 700;
            background: #1d4ed8;
            color: #fff;
            cursor: pointer;
        }

        .errors {
            margin: 0 0 16px;
            padding: 12px 14px;
            border-radius: 6px;
            background: #fef2f2;
            color: #991b1b;
        }

        .switch {
            margin-top: 16px;
            font-size: 0.95rem;
        }

        .switch a {
            color: #1d4ed8;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <main class="panel">
        <h1>{{ $heading }}</h1>
        <p>{{ $emailHint }}</p>

        @if ($errors->any())
            <div class="errors">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="post" action="{{ $action }}">
            @csrf

            <label>
                Email
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required>
            </label>

            <label>
                Password
                <input type="password" name="password" autocomplete="current-password" required>
            </label>

            <button type="submit">Sign in</button>
        </form>

        <div class="switch">
            @if ($action === route('login.store'))
                Need backoffice access? <a href="{{ route('admin.login') }}">Go to admin login</a>
            @else
                Need the dealer app instead? <a href="{{ route('login') }}">Go to app login</a>
            @endif
        </div>
    </main>
</body>
</html>
