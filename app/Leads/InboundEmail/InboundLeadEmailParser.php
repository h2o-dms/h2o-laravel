<?php

namespace App\Leads\InboundEmail;

use App\Leads\LeadSource;

final class InboundLeadEmailParser
{
    public function parse(InboundEmailMessage $email): ParsedInboundLead
    {
        $body = $this->cleanBody($email->textBody, $email->htmlBody);
        $source = $this->sourceFor($email);

        return match ($source) {
            LeadSource::DoneDeal => $this->doneDeal($body, $email->replyTo),
            LeadSource::Carzone => $this->carzone($body, $email->replyTo),
            LeadSource::HappyDealer => $this->happyDealer($body, $email->replyTo),
            default => $this->other($body, $email->replyTo),
        };
    }

    public function sourceFor(InboundEmailMessage $email): LeadSource
    {
        return $this->source($email->subject, $email->from);
    }

    public function isLeadEnquiry(InboundEmailMessage $email): bool
    {
        $subject = mb_strtolower($email->subject);

        return match ($this->sourceFor($email)) {
            LeadSource::DoneDeal => str_contains($subject, 'enquired on')
                || str_contains($subject, 'enquiry about'),
            LeadSource::Carzone => str_contains($subject, 'query'),
            LeadSource::HappyDealer => str_contains($subject, 'enquiry')
                || str_contains($subject, 'trade in')
                || str_contains($subject, 'trade-in')
                || str_contains($subject, 'contact details'),
            default => false,
        };
    }

    private function doneDeal(string $body, string $replyTo): ParsedInboundLead
    {
        $message = $this->section($body, 'interested in');
        $marketPosition = stripos($message, 'View average market value');
        if ($marketPosition !== false) {
            $message = substr($message, 0, $marketPosition);
        }
        $message = trim((string) preg_replace('/\s*(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun)\s+\d{1,2}:\d{2}\s?[AP]M.*$/is', '', $message));

        return $this->build(
            LeadSource::DoneDeal,
            $this->field($body, 'Full Name'),
            $this->field($body, 'Phone'),
            $this->validEmail($replyTo) ?: $this->validEmail($this->field($body, 'Email')),
            $this->firstRegistrationLine($body),
            '',
            '',
            $message,
        );
    }

    private function carzone(string $body, string $replyTo): ParsedInboundLead
    {
        $message = $this->messageText($body, 'Message', ['Please note the customers', 'www.carzone.ie']);
        $tradeIn = $this->section($body, 'Customer Vehicle Details', 'Customer Details');
        if ($tradeIn !== '') {
            $message .= ($message !== '' ? "\n" : '').$tradeIn;
        }

        return $this->build(
            LeadSource::Carzone,
            $this->field($body, 'Name'),
            $this->field($body, 'Phone'),
            $this->validEmail($replyTo) ?: $this->validEmail($this->field($body, 'Email')),
            $this->registration($this->field($body, 'VRM')),
            $this->field($body, 'Make'),
            $this->field($body, 'Model'),
            $message,
        );
    }

    private function happyDealer(string $body, string $replyTo): ParsedInboundLead
    {
        $message = $this->messageText($body, 'writes', ['Link to the vehicle']);
        $registration = $this->registration($this->field($body, 'Registration') ?: $this->field($body, 'Reg'));
        $tradeIn = $this->field($body, 'Trade-in');
        $mileage = $this->field($body, 'Mileage');

        if ($tradeIn !== '') {
            $message = 'Trade-in: '.$tradeIn.($message !== '' ? "\n".$message : '');
        } elseif ($registration !== '') {
            $message = 'Trade-in: '.$registration.($mileage !== '' ? ' - '.$mileage : '');
        }

        return $this->build(
            LeadSource::HappyDealer,
            $this->field($body, 'Name'),
            $this->field($body, 'Phone Number') ?: $this->field($body, 'Phone'),
            $this->validEmail($replyTo) ?: $this->validEmail($this->field($body, 'Email Address') ?: $this->field($body, 'Email')),
            $registration,
            '',
            '',
            $message,
        );
    }

    private function other(string $body, string $replyTo): ParsedInboundLead
    {
        return $this->build(
            LeadSource::Email,
            $this->field($body, 'Full Name') ?: $this->field($body, 'Name'),
            $this->field($body, 'Phone Number') ?: $this->field($body, 'Phone') ?: $this->field($body, 'Mobile'),
            $this->validEmail($replyTo) ?: $this->validEmail($this->field($body, 'Email Address') ?: $this->field($body, 'Email')),
            $this->registration($this->field($body, 'VRM') ?: $this->field($body, 'Registration') ?: $this->field($body, 'Reg')),
            $this->field($body, 'Make'),
            $this->field($body, 'Model'),
            trim($body),
        );
    }

    private function source(string $subject, string $from): LeadSource
    {
        $haystack = strtolower($subject.' '.$from);

        return match (true) {
            str_contains($haystack, 'donedeal') => LeadSource::DoneDeal,
            str_contains($haystack, 'carzone') => LeadSource::Carzone,
            str_contains($haystack, 'happydealer') => LeadSource::HappyDealer,
            default => LeadSource::Email,
        };
    }

    private function build(LeadSource $source, string $name, string $phone, string $email, string $registration, string $make, string $model, string $message): ParsedInboundLead
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return new ParsedInboundLead(
            source: $source,
            firstName: $parts[0] ?? '',
            lastName: $parts[1] ?? '',
            email: strtolower($email),
            phone: trim($phone),
            registration: $registration,
            make: trim($make),
            model: trim($model),
            message: trim($message),
        );
    }

    private function cleanBody(string $text, string $html): string
    {
        $body = $text !== '' ? $text : $this->htmlToText($html);
        $body = (string) preg_replace('/\*?(?:From|Date|To|Subject|Reply-To)\*?\s*:\s*[^\r\n]*\r?\n/i', '', $body);
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = (string) preg_replace('/\*([^*]+)\*/', '$1', $body);
        $body = (string) preg_replace('/[ \t]+/', ' ', $body);

        return trim((string) preg_replace('/\n{3,}/', "\n\n", $body));
    }

    private function htmlToText(string $html): string
    {
        $html = (string) preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html);
        $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);
        $html = (string) preg_replace('#<(br|/p|/div|/tr|/li|/h[1-6])\s*/?>#i', "\n", $html);
        $text = html_entity_decode((string) preg_replace('/<[^>]+>/', ' ', $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/[ \t]+/', ' ', $text);

        return trim((string) preg_replace('/\n\s+/', "\n", $text));
    }

    private function field(string $body, string $label): string
    {
        $position = stripos($body, $label.':');
        if ($position === false) {
            return '';
        }

        $value = substr($body, $position + strlen($label) + 1);
        $value = substr($value, 0, strcspn($value, "\r\n"));

        return trim(substr($value, 0, strcspn($value, '<')));
    }

    private function section(string $body, string $startLabel, string $endLabel = ''): string
    {
        $start = stripos($body, $startLabel.':');
        if ($start === false) {
            return '';
        }

        if ($endLabel === '') {
            return substr($body, $start);
        }

        $end = stripos($body, $endLabel.':', $start + strlen($startLabel) + 1);

        return substr($body, $start, $end !== false ? $end - $start : strlen($body) - $start);
    }

    /** @param array<int, string> $endings */
    private function messageText(string $body, string $startLabel, array $endings): string
    {
        $start = stripos($body, $startLabel.':');
        if ($start === false) {
            return '';
        }

        $message = substr($body, $start + strlen($startLabel) + 1);
        $cut = strlen($message);
        foreach ($endings as $ending) {
            $position = stripos($message, $ending);
            if ($position !== false && $position < $cut) {
                $cut = $position;
            }
        }

        return trim(substr($message, 0, $cut));
    }

    private function validEmail(string $email): string
    {
        return filter_var(trim($email), FILTER_VALIDATE_EMAIL) ? trim($email) : '';
    }

    private function registration(string $registration): string
    {
        $registration = strtoupper((string) preg_replace('/[\s-]/', '', $registration));

        return strlen($registration) >= 4
            && strlen($registration) <= 9
            && preg_match('/[A-Z]/', $registration)
            && preg_match('/[0-9]/', $registration)
                ? $registration
                : '';
    }

    private function firstRegistrationLine(string $body): string
    {
        foreach (explode("\n", $body) as $line) {
            $registration = $this->registration(trim($line));
            if ($registration !== '') {
                return $registration;
            }
        }

        return '';
    }
}
