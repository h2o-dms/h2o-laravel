<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin Backoffice</title>
    <style>
        body {
            margin: 0;
            font-family: Inter, ui-sans-serif, system-ui, sans-serif;
            background: #f4f6fb;
            color: #18212f;
        }

        main {
            max-width: 880px;
            margin: 48px auto;
            padding: 0 20px;
        }

        .panel {
            background: #fff;
            border: 1px solid #d7dfeb;
            border-radius: 8px;
            padding: 24px;
        }

        h1 {
            margin-top: 0;
        }

        dl {
            display: grid;
            grid-template-columns: 180px 1fr;
            gap: 10px 14px;
        }

        dt {
            font-weight: 700;
        }

        form {
            margin-top: 20px;
        }

        button,
        a {
            display: inline-block;
            border-radius: 6px;
            padding: 10px 14px;
            font: inherit;
            text-decoration: none;
        }

        button {
            border: 0;
            background: #1d4ed8;
            color: #fff;
            cursor: pointer;
        }

        a {
            margin-left: 10px;
            color: #1d4ed8;
        }
    </style>
</head>
<body>
    <main>
        <section class="panel">
            <h1>Admin Backoffice Dashboard</h1>
            <p>This is the first working Laravel auth slice for the global admin side.</p>

            <dl>
                <dt>User</dt>
                <dd>{{ $user->admin_name ?: $user->name }}</dd>
                <dt>Email</dt>
                <dd>{{ $user->email }}</dd>
                <dt>Admin Status</dt>
                <dd>{{ $user->admin_status ?? 'None' }}</dd>
                <dt>Admin Access</dt>
                <dd>{{ $user->canAccessAdmin() ? 'Yes' : 'No' }}</dd>
                <dt>Admin Permissions</dt>
                <dd>{{ json_encode($user->admin_permissions ?? []) }}</dd>
                <dt>Dealer Context</dt>
                <dd>{{ $user->dealer_id ?? 'None' }}</dd>
            </dl>

            <form method="post" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit">Sign out</button>

                <a href="{{ route('login') }}">Open app login</a>
            </form>
        </section>
    </main>
</body>
</html>
