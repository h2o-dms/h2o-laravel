<?php

namespace App\JobCards;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Link;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Validation\ValidationException;

final class LinkJobCardVehicle
{
    public function handle(JobCard $jobCard, User $actor, bool $reassign): void
    {
        if (! $jobCard->contact_id) {
            throw ValidationException::withMessages(['contact_id' => 'Choose or create a customer to link this vehicle.']);
        }

        $contact = Contact::query()->forDealer((int) $actor->dealer_id)->where('status', 'active')->findOrFail($jobCard->contact_id);
        abort_unless($actor->can('update', $contact), 403);
        Dealer::query()->whereKey($actor->dealer_id)->lockForUpdate()->firstOrFail();
        $registration = str_replace([' ', '-'], '', strtoupper(trim($jobCard->registration)));
        if ($registration === '') {
            throw ValidationException::withMessages(['registration' => 'Enter a valid registration to link this vehicle.']);
        }
        validator([
            'registration' => $registration, 'vehicle_make' => $jobCard->vehicle_make,
            'vehicle_model' => $jobCard->vehicle_model, 'vehicle_trim' => $jobCard->vehicle_trim,
            'vehicle_vin' => $jobCard->vehicle_vin, 'previous_registration' => $jobCard->previous_registration,
        ], [
            'registration' => ['required', 'regex:/^[A-Z0-9]+$/', 'max:255'],
            'vehicle_make' => ['nullable', 'max:255'], 'vehicle_model' => ['nullable', 'max:255'],
            'vehicle_trim' => ['nullable', 'max:255'], 'vehicle_vin' => ['nullable', 'max:255'],
            'previous_registration' => ['nullable', 'max:100'],
        ])->validate();
        $links = Link::query()->forDealer((int) $actor->dealer_id)->where('status', 'active')
            ->whereRaw("REPLACE(REPLACE(UPPER(TRIM(registration)), ' ', ''), '-', '') = ?", [$registration])
            ->lockForUpdate()->get();
        $conflicts = $links->filter(fn (Link $link): bool => (int) $link->contact_id !== (int) $contact->id);
        if ($conflicts->isNotEmpty() && ! $reassign) {
            throw ValidationException::withMessages(['reassign_vehicle_contact' => 'This registration is linked to another customer. Confirm reassignment or save without linking.']);
        }
        $conflicts->each->update(['status' => 'archived']);
        $link = $links->first(fn (Link $link): bool => (int) $link->contact_id === (int) $contact->id) ?? new Link;
        $vehicleId = $jobCard->vehicle_id ?: Vehicle::query()->forDealer((int) $actor->dealer_id)
            ->where('status', '!=', 'deleted')
            ->whereRaw("REPLACE(REPLACE(UPPER(TRIM(registration)), ' ', ''), '-', '') = ?", [$registration])
            ->orderByDesc('id')->value('id');
        $link->fill([
            'dealer_id' => $actor->dealer_id, 'contact_id' => $contact->id, 'vehicle_id' => $vehicleId,
            'registration' => $registration, 'make' => $jobCard->vehicle_make, 'model' => $jobCard->vehicle_model,
            'trim' => $jobCard->vehicle_trim, 'vin' => $jobCard->vehicle_vin,
            'previous_registration' => $jobCard->previous_registration, 'saved' => now(), 'status' => 'active',
        ])->save();
    }
}
