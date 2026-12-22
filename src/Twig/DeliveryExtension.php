<?php

declare(strict_types=1);

namespace App\Twig;

use App\Enum\DeliveryHint;
use Twig\Attribute\AsTwigFunction;

/**
 * Plain-language causes for the error messages of mail servers.
 */
final class DeliveryExtension
{
    /** Error while sending: from the SMTP server of the own mailbox. */
    #[AsTwigFunction('send_error_hint')]
    public function sendErrorHint(string $error): ?DeliveryHint
    {
        return DeliveryHint::fromSendError($error);
    }

    /** Address not reached: refused while sending a circular letter, or reported by the recipient's server. */
    #[AsTwigFunction('delivery_hint')]
    public function deliveryHint(string $reason): ?DeliveryHint
    {
        return str_contains($reason, 'Expected response code') ? DeliveryHint::fromSendError($reason) : DeliveryHint::fromReport($reason);
    }
}
