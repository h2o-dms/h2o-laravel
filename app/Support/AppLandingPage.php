<?php

namespace App\Support;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Part;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vehicle;
use App\Users\DealerUserRole;

final class AppLandingPage
{
    /** @return array<int, array{label:string,value:string}> */
    public static function options(User $user): array
    {
        return collect([
            ['label' => 'My Job Cards', 'value' => route('app.technician.job-cards.index'), 'allowed' => $user->operationalRole() === DealerUserRole::Technician->value],
            ['label' => 'Dashboard', 'value' => route('app.dashboard'), 'allowed' => true],
            ['label' => 'Current Stock', 'value' => route('app.vehicles.index'), 'allowed' => $user->can('viewAny', Vehicle::class)],
            ['label' => 'Contacts', 'value' => route('app.contacts.index'), 'allowed' => $user->can('viewAny', Contact::class)],
            ['label' => 'Lead Manager', 'value' => route('app.leads.index'), 'allowed' => $user->can('viewAny', Lead::class)],
            ['label' => 'Quotes', 'value' => route('app.quotes.index'), 'allowed' => $user->can('viewAny', Quote::class)],
            ['label' => 'Parts', 'value' => route('app.parts.index'), 'allowed' => $user->can('viewAny', Part::class)],
        ])->where('allowed', true)->map(fn (array $option): array => [
            'label' => $option['label'],
            'value' => parse_url($option['value'], PHP_URL_PATH) ?: '/app',
        ])->values()->all();
    }

    public static function url(User $user): string
    {
        if ($user->operationalRole() === DealerUserRole::Technician->value) {
            return route('app.technician.job-cards.index');
        }

        $allowed = collect(self::options($user))->pluck('value');
        $landing = parse_url((string) $user->landing_page, PHP_URL_PATH) ?: '';

        return $allowed->contains($landing) ? $landing : route('app.dashboard');
    }
}
