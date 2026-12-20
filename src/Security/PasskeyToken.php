<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;

/**
 * Token after a passkey sign-in. Its own class keeps it out of scheb_two_factor.security_tokens: a passkey with
 * user verification already is possession plus PIN or biometrics, so no TOTP code is asked.
 */
final class PasskeyToken extends PostAuthenticationToken
{
}
