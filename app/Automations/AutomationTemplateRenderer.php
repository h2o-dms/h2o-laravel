<?php

namespace App\Automations;

use App\Models\EmailTemplate;
use App\Models\JobCard;
use App\Models\ScheduleEntry;

final class AutomationTemplateRenderer
{
    /** @return array{recipient:string,recipient_name:string,subject:string,content:string,reply_to:?string} */
    public function render(EmailTemplate $template, JobCard $jobCard, ScheduleEntry $entry): array
    {
        $jobCard->loadMissing(['contact', 'dealer']);
        $entry->loadMissing('user');
        $timezone = config('h2o.display_timezone');
        $eventStart = $entry->start?->clone()->setTimezone($timezone);
        $jobDate = $jobCard->date?->clone()->setTimezone($timezone);
        $now = now($timezone);
        $contactName = trim((string) $jobCard->contact_name)
            ?: trim(implode(' ', array_filter([$jobCard->contact?->first_name, $jobCard->contact?->last_name])));
        $address = is_array($jobCard->dealer->address)
            ? collect($jobCard->dealer->address)->flatten()->filter()->implode(', ')
            : (string) $jobCard->dealer->address;
        $replacements = [
            '[DEALER]' => (string) $jobCard->dealer->name,
            '[ADDRESS]' => $address,
            '[CONTACT NUMBER]' => (string) ($jobCard->dealer->contact_number ?? ''),
            '[NAME]' => $contactName,
            '[FIRST NAME]' => trim((string) ($jobCard->contact?->first_name ?: strtok($contactName, ' '))),
            '[EMAIL]' => (string) $jobCard->contact_email,
            '[USERNAME]' => (string) ($entry->user?->name ?? ''),
            '[DATE]' => $now->format('d/m/Y'),
            '[TIME]' => $now->format('H:i'),
            '[JOBCARD]' => (string) $jobCard->number,
            '[JOBDATE]' => (string) $jobDate?->format('d/m/Y'),
            '[REGISTRATION]' => (string) $jobCard->registration,
            '[REGISTRATION NUMBER]' => (string) $jobCard->registration,
            '[MAKE]' => (string) $jobCard->vehicle_make,
            '[MODEL]' => (string) $jobCard->vehicle_model,
            '[SALEDATE]' => '',
            '[INVOICE NUMBER]' => '',
            '[SALESPERSON]' => '',
            '[DATE BOOKED IN]' => (string) $eventStart?->format('d/m/Y'),
            '[TIME BOOKED IN]' => (string) $eventStart?->format('H:i'),
        ];

        return [
            'recipient' => (string) $jobCard->contact_email,
            'recipient_name' => $contactName,
            'subject' => strtr((string) $template->subject, $replacements),
            'content' => strtr((string) $template->content, $replacements),
            'reply_to' => $template->reply_address ?: $jobCard->dealer->reply_to_email ?: $jobCard->dealer->email,
        ];
    }
}
