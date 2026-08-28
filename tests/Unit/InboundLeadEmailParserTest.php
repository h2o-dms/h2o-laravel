<?php

namespace Tests\Unit;

use App\Leads\InboundEmail\InboundEmailMessage;
use App\Leads\InboundEmail\InboundLeadEmailParser;
use App\Leads\LeadSource;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InboundLeadEmailParserTest extends TestCase
{
    #[DataProvider('providerMessages')]
    public function test_it_parses_supported_provider_messages(
        string $from,
        string $subject,
        string $body,
        LeadSource $source,
        string $name,
        string $registration,
    ): void {
        $lead = app(InboundLeadEmailParser::class)->parse(new InboundEmailMessage(
            messageId: 'message-1',
            from: $from,
            replyTo: 'buyer@example.ie',
            subject: $subject,
            textBody: $body,
            htmlBody: '',
        ));

        self::assertSame($source, $lead->source);
        self::assertSame($name, $lead->displayName());
        self::assertSame('buyer@example.ie', $lead->email);
        self::assertSame($registration, $lead->registration);
        self::assertTrue($lead->isContactable());
    }

    /** @return array<string, array{string,string,string,LeadSource,string,string}> */
    public static function providerMessages(): array
    {
        return [
            'DoneDeal' => [
                'leads@donedeal.ie',
                'DoneDeal enquiry',
                "Full Name: Aoife Murphy\nPhone: 0871112222\n261-D-1234\ninterested in: Toyota Corolla",
                LeadSource::DoneDeal,
                'Aoife Murphy',
                '261D1234',
            ],
            'Carzone' => [
                'enquiries@carzone.ie',
                'Carzone lead',
                "Name: Niamh Kelly\nPhone: 0873334444\nVRM: 251-G-999\nMake: Ford\nModel: Focus\nMessage: Please call me",
                LeadSource::Carzone,
                'Niamh Kelly',
                '251G999',
            ],
            'HappyDealer' => [
                'notifications@happydealer.ie',
                'New enquiry',
                "Name: Sean Byrne\nPhone Number: 0862223333\nRegistration: 241-C-42\nwrites: Is this available?\nLink to the vehicle: example",
                LeadSource::HappyDealer,
                'Sean Byrne',
                '241C42',
            ],
        ];
    }
}
