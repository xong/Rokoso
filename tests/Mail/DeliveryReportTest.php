<?php

declare(strict_types=1);

namespace App\Tests\Mail;

use App\Enum\DeliveryHint;
use App\Mail\MessageParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeliveryReportTest extends TestCase
{
    public function testStandardReportNamesRecipientsAndOriginalMail(): void
    {
        $parsed = new MessageParser()->parse((string) file_get_contents(__DIR__.'/../fixtures/bounce.eml'));
        $report = $parsed->deliveryReport;

        self::assertNotNull($report);
        self::assertSame('0123456789abcdef0123456789abcdef@example.org', $report->originalMessageId);
        self::assertSame('Grüße vom Vorstand', $report->originalSubject);
        self::assertSame([
            ['address' => 'eva@example.net', 'action' => 'failed', 'reason' => '550 5.1.1 <eva@example.net>: Recipient address rejected: User unknown'],
            ['address' => 'bert@example.net', 'action' => 'delayed', 'reason' => 'connect to mx.example.net: Connection timed out'],
        ], $report->recipients);
        self::assertStringContainsString('could not', (string) $parsed->text);
    }

    public function testPlainTextReportOfOlderServers(): void
    {
        $exim = "From: Mail Delivery System <Mailer-Daemon@example.org>\r\nTo: sev@example.org\r\nSubject: Mail delivery failed: returning message to sender\r\n"
            ."X-Failed-Recipients: eva@example.net\r\nAuto-Submitted: auto-replied\r\nContent-Type: text/plain\r\n\r\n"
            ."This message was created automatically by mail delivery software.\r\n\r\n  eva@example.net\r\n    host mx.example.net [192.0.2.10]\r\n    SMTP error from remote mail server after RCPT TO:<eva@example.net>:\r\n    552 5.2.2 Mailbox full\r\n\r\n"
            ."------ This is a copy of the message, including all the headers. ------\r\n\r\nFrom: sev@example.org\r\nMessage-ID: <abc@example.org>\r\n\r\nHallo\r\n";
        $report = new MessageParser()->parse($exim)->deliveryReport;
        self::assertNotNull($report);
        self::assertSame('abc@example.org', $report->originalMessageId);
        self::assertSame('eva@example.net', $report->recipients[0]['address']);
        self::assertStringContainsString('552 5.2.2 Mailbox full', $report->recipients[0]['reason']);
        self::assertStringNotContainsString('This is a copy', $report->recipients[0]['reason']);

        $qmail = "From: MAILER-DAEMON@example.org\r\nTo: sev@example.org\r\nSubject: failure notice\r\nContent-Type: text/plain\r\n\r\n"
            ."Hi. This is the qmail-send program.\r\n\r\n<eva@example.net>:\r\n192.0.2.10 does not like recipient.\r\nRemote host said: 550 no such user\r\n\r\n"
            ."--- Below this line is a copy of the message.\r\n\r\nMessage-ID: <def@example.org>\r\nSubject: Hallo\r\n";
        $report = new MessageParser()->parse($qmail)->deliveryReport;
        self::assertNotNull($report);
        self::assertSame('def@example.org', $report->originalMessageId);
        self::assertSame('192.0.2.10 does not like recipient. Remote host said: 550 no such user', $report->recipients[0]['reason']);
    }

    public function testOrdinaryMailIsNoReport(): void
    {
        self::assertNull(new MessageParser()->parse((string) file_get_contents(__DIR__.'/../fixtures/simple.eml'))->deliveryReport);
        // somebody forwards a report by hand
        $forwarded = "From: Eva <eva@example.net>\r\nSubject: Fwd: failure notice\r\nContent-Type: text/plain\r\n\r\n<bert@example.net>:\r\nno such user\r\n";
        self::assertNull(new MessageParser()->parse($forwarded)->deliveryReport);
    }

    #[DataProvider('sendErrors')]
    public function testSendErrorsAreExplained(string $error, ?DeliveryHint $hint): void
    {
        self::assertSame($hint, DeliveryHint::fromSendError($error));
    }

    /**
     * @return iterable<array{string, ?DeliveryHint}>
     */
    public static function sendErrors(): iterable
    {
        yield ['Failed to authenticate on SMTP server with username "sev@example.org" using the following authenticators: "LOGIN". Authenticator "LOGIN" returned "Expected response code "235" but got code "535", with message "535 5.7.8 Error: authentication failed".', DeliveryHint::Login];
        yield ['Connection could not be established with host "ssl://smtp.example.org:465": stream_socket_client(): php_network_getaddresses: getaddrinfo for smtp.example.org failed', DeliveryHint::Connection];
        yield ['Connection to "smtp.example.org:587" timed out.', DeliveryHint::Connection];
        yield ['Expected response code "250/251/252" but got code "553", with message "553 5.7.1 <info@example.org>: Sender address rejected: not owned by user sev@example.org".', DeliveryHint::Sender];
        yield ['Expected response code "250/251/252" but got code "550", with message "550 5.1.1 <eva@example.net>: Recipient address rejected: User unknown".', DeliveryHint::UnknownRecipient];
        yield ['Expected response code "250" but got code "552", with message "552 5.3.4 Message size exceeds fixed limit".', DeliveryHint::TooLarge];
        yield ['Expected response code "250" but got code "554", with message "554 5.7.1 Message rejected as spam".', DeliveryHint::Rejected];
        yield ['Something else', null];
    }

    #[DataProvider('reports')]
    public function testReportsAreExplained(string $reason, ?DeliveryHint $hint): void
    {
        self::assertSame($hint, DeliveryHint::fromReport($reason));
    }

    /**
     * @return iterable<array{string, ?DeliveryHint}>
     */
    public static function reports(): iterable
    {
        yield ['550 5.1.1 The email account that you tried to reach does not exist.', DeliveryHint::UnknownRecipient];
        yield ['550 no such user', DeliveryHint::UnknownRecipient];
        yield ['Host or domain name not found. Name service error for name=exampel.net type=A: Host not found', DeliveryHint::UnknownDomain];
        yield ['552 5.2.2 Mailbox full', DeliveryHint::MailboxFull];
        yield ['550 5.7.26 This mail is unauthenticated. SPF did not pass', DeliveryHint::Rejected];
        // the server of the recipient, not the own one
        yield ['connect to mx.example.net[192.0.2.10]:25: Connection timed out', DeliveryHint::Unreachable];
        yield ['5.0.0', null];
    }
}
