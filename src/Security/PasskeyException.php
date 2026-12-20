<?php

declare(strict_types=1);

namespace App\Security;

/**
 * A passkey could not be registered or checked; the message is for the log, never for the user.
 */
final class PasskeyException extends \RuntimeException
{
}
