<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

class ContactPolicy
{
    private const ACCESS_LEVELS = [
        'accounts',
        'parts advisor', 'parts manager',
        'sales executive',
        'sales manager',
        'salesperson',
        'service advisor',
        'service manager',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasOperationalPermission(self::ACCESS_LEVELS);
    }

    public function view(User $user, Contact $contact): bool
    {
        return $this->viewAny($user)
            && $contact->belongsToDealer((int) $user->dealer_id);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Contact $contact): bool
    {
        return $this->view($user, $contact)
            && $contact->status === 'active';
    }

    public function archive(User $user, Contact $contact): bool
    {
        return $this->view($user, $contact)
            && $contact->status === 'active'
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }

    public function merge(User $user, Contact $contact): bool
    {
        return $this->update($user, $contact)
            && $user->hasOperationalPermission(['accounts', 'sales manager', 'service manager']);
    }

    public function restore(User $user, Contact $contact): bool
    {
        return $this->view($user, $contact)
            && $contact->status === 'archived'
            && ! $contact->merged_into_contact_id
            && ($user->isDealerAdministrator() || $user->isSuperAdmin());
    }
}
