<?php

namespace App\Http\Controllers\App;

use App\Analytics\DateRange;
use App\Analytics\DealerPerformanceMetrics;
use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfilePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Support\AppLandingPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ProfileController extends Controller
{
    public function edit(): Response
    {
        $user = request()->user();
        $dates = request()->validate(['date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from']]);
        $range = DateRange::make($dates['date_from'] ?? now(config('h2o.display_timezone'))->startOfMonth()->toDateString(), $dates['date_to'] ?? now(config('h2o.display_timezone'))->toDateString());

        return Inertia::render('App/Profile/Edit', [
            'profile' => [
                'first_name' => $user->first_name ?: str($user->name)->before(' ')->toString(),
                'last_name' => $user->last_name ?: str($user->name)->after(' ')->toString(),
                'email' => $user->email,
                'chat_email_notifications' => (bool) $user->chat_email_notifications,
                'landing_page' => parse_url((string) $user->landing_page, PHP_URL_PATH) ?: '/app',
                'favourites' => collect(range(1, 5))->map(fn (int $index): array => [
                    'name' => $user->getAttribute("favourite_{$index}_name") ?? '',
                    'url' => $user->getAttribute("favourite_{$index}_url") ?? '',
                ])->all(),
            ],
            'statistics' => app(DealerPerformanceMetrics::class)->personal($user, $range),
            'landing_pages' => AppLandingPage::options($user),
            'action' => route('app.profile.update'),
            'password_action' => route('app.profile.password'),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $attributes = [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'name' => trim($data['first_name'].' '.$data['last_name']),
            'email' => $data['email'],
            'chat_email_notifications' => (bool) ($data['chat_email_notifications'] ?? $request->user()->chat_email_notifications),
            'landing_page' => $data['landing_page'],
        ];

        foreach ($data['favourites'] as $index => $favourite) {
            $number = $index + 1;
            $attributes["favourite_{$number}_name"] = trim((string) ($favourite['name'] ?? '')) ?: null;
            $attributes["favourite_{$number}_url"] = trim((string) ($favourite['url'] ?? '')) ?: null;
        }

        $request->user()->update($attributes);

        return back()->with('status', 'Profile updated successfully.');
    }

    public function addFavourite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'url' => ['required', 'string', 'max:500', 'regex:#^/app(?:/[a-zA-Z0-9_-]+)*/?$#'],
        ]);

        return DB::transaction(function () use ($request, $data): RedirectResponse {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            $available = null;
            foreach (range(1, 5) as $slot) {
                $url = $user->getAttribute("favourite_{$slot}_url");
                if ($url === $data['url']) {
                    return back()->with('status', 'This page is already a favourite.');
                }
                if (blank($url)) {
                    $available ??= $slot;
                }
            }
            if (! $available) {
                return back()->with('error', 'All five favourites are in use. Edit your favourite links in Profile.');
            }

            $user->update([
                "favourite_{$available}_name" => $data['name'],
                "favourite_{$available}_url" => $data['url'],
            ]);

            return back()->with('status', 'Page added to favourites.');
        });
    }

    public function changePassword(): Response|RedirectResponse
    {
        if (! request()->user()->password_reset_required) {
            return redirect()->route('app.profile.edit');
        }

        return Inertia::render('Auth/ChangeTemporaryPassword', [
            'action' => route('app.profile.password'),
            'logout_url' => route('logout'),
        ]);
    }

    public function updatePassword(UpdateProfilePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        $required = $user->password_reset_required;
        $updated = $user->newQuery()->whereKey($user->getKey())->where('password', $user->getAuthPassword())->update([
            'password' => Hash::make($request->validated('password')),
            'password_reset_required' => false,
            'password_reset_at' => now(),
            'password_reset_by_user_id' => $user->getKey(),
        ]);
        if (! $updated) {
            throw ValidationException::withMessages(['current_password' => 'Your password has changed. Sign in again to continue.']);
        }
        $user->refresh();
        $request->session()->regenerate();

        if ($required) {
            return redirect()->intended(AppLandingPage::url($user))->with('status', 'Password updated successfully.');
        }

        return back()->with('status', 'Password updated successfully.');
    }
}
