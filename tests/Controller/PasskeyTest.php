<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Passkey;
use App\Entity\SecurityEvent;
use App\Entity\User;
use App\Tests\AppTestCase;

/**
 * Passkeys end to end with a software authenticator (P-256 key, attestation "none"): add in the profile,
 * sign in without password and without the TOTP code, one-time challenges, removing.
 */
final class PasskeyTest extends AppTestCase
{
    private ?\OpenSSLAsymmetricKey $key = null;
    private string $credentialId = '';

    public function testRegisterSignInAndRemove(): void
    {
        $user = $this->createUser();
        $user->setTotpSecret('JBSWY3DPEHPK3PXP');
        $this->em()->flush();
        $this->login($user);

        // add a passkey in the profile
        $crawler = $this->client->request('GET', '/profile/security');
        self::assertSelectorExists('form[action="/profile/security/passkeys"][data-controller="passkey"]');
        $token = (string) $crawler->filter('form[action="/profile/security/passkeys"] input[name="_token"]')->attr('value');
        $options = $this->json('/profile/security/passkeys/options');
        self::assertSame('localhost', $options['rp']['id']);
        self::assertSame('required', $options['authenticatorSelection']['residentKey']);
        $userHandle = $options['user']['id'];
        self::assertStringNotContainsString('anna', $userHandle);

        $this->client->request('POST', '/profile/security/passkeys', ['name' => 'Handy', 'credential' => $this->attestation($options['challenge']), '_token' => $token]);
        self::assertResponseRedirects('/profile/security#passkeys-heading');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="passkeys"]', 'Handy');
        $passkey = $this->em()->getRepository(Passkey::class)->findOneBy(['name' => 'Handy']);
        self::assertNotNull($passkey);

        // the same answer again (challenge used up) is refused
        $this->client->request('POST', '/profile/security/passkeys', ['name' => 'Nochmal', 'credential' => $this->attestation($options['challenge']), '_token' => $token]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'konnte nicht gespeichert werden');
        self::assertCount(1, $this->em()->getRepository(Passkey::class)->findAll());

        // sign in with the passkey: no password, no TOTP code
        $this->client->request('GET', '/logout');
        $this->client->request('GET', '/login');
        self::assertSelectorExists('form[action="/login/passkey"]');
        $request = $this->json('/login/passkey/options');
        self::assertSame('required', $request['userVerification']);
        $assertion = $this->assertion($request['challenge'], $userHandle, 1);
        $this->client->request('POST', '/login/passkey', ['credential' => $assertion, '_target_path' => '//evil.example/']);
        self::assertResponseRedirects('/start');
        $this->client->request('GET', '/profile/security');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="passkeys"]', 'zuletzt benutzt');
        $events = $this->em()->getRepository(SecurityEvent::class)->findBy(['type' => 'login']);
        self::assertCount(1, $events);
        self::assertStringEndsWith('(Passkey)', (string) $events[0]->getDetail());

        // replaying the answer fails: the challenge was used up
        $this->client->request('GET', '/logout');
        $this->client->request('POST', '/login/passkey', ['credential' => $assertion]);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'nicht bekannt oder konnte nicht geprüft werden');

        // a signature over another challenge fails as well
        $this->json('/login/passkey/options');
        $this->client->request('POST', '/login/passkey', ['credential' => $this->assertion(rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), $userHandle, 2), '_failure_path' => '/p/sev/forum/login']);
        self::assertResponseRedirects('/p/sev/forum/login');

        // removing: only the owner
        $other = $this->createUser('bert@example.org', 'Bert');
        $this->em()->persist(new Passkey($other, str_repeat('0', 64), '{}', 'Berts Laptop'));
        $this->em()->flush();
        $this->login($other);
        $this->client->request('POST', '/profile/security/passkeys/'.$passkey->getId().'/delete', ['_token' => $this->deleteToken()]);
        self::assertResponseStatusCodeSame(404);

        $owner = $this->em()->find(User::class, $user->getId());
        self::assertNotNull($owner);
        $this->login($owner);
        $this->client->request('GET', '/profile/security');
        $this->client->request('POST', '/profile/security/passkeys/'.$passkey->getId().'/delete', ['_token' => $this->deleteToken()]);
        self::assertResponseRedirects('/profile/security#passkeys-heading');
        self::assertNull($this->em()->getRepository(Passkey::class)->findOneBy(['name' => 'Handy']));
    }

    private function deleteToken(): string
    {
        $crawler = $this->client->request('GET', '/profile/security');

        return (string) $crawler->filter('form[action$="/delete"] input[name="_token"]')->attr('value');
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function attestation(string $challenge): string
    {
        if (null === $this->key) {
            $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            self::assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
            $this->key = $key;
            $this->credentialId = random_bytes(16);
        }
        $details = openssl_pkey_get_details($this->key);
        self::assertIsArray($details);
        $cose = self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => new Bytes($details['ec']['x']), -3 => new Bytes($details['ec']['y'])]);
        $authData = hash('sha256', 'localhost', true)."\x45".pack('N', 0).str_repeat("\0", 16).pack('n', \strlen($this->credentialId)).$this->credentialId.$cose;
        $clientData = json_encode(['type' => 'webauthn.create', 'challenge' => $challenge, 'origin' => 'http://localhost', 'crossOrigin' => false], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);

        return json_encode([
            'id' => self::b64($this->credentialId),
            'rawId' => self::b64($this->credentialId),
            'type' => 'public-key',
            'clientExtensionResults' => new \stdClass(),
            'response' => [
                'clientDataJSON' => self::b64($clientData),
                'attestationObject' => self::b64(self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => new Bytes($authData)])),
                'transports' => ['internal'],
            ],
        ], \JSON_THROW_ON_ERROR);
    }

    private function assertion(string $challenge, string $userHandle, int $counter): string
    {
        $authData = hash('sha256', 'localhost', true)."\x05".pack('N', $counter);
        $clientData = json_encode(['type' => 'webauthn.get', 'challenge' => $challenge, 'origin' => 'http://localhost', 'crossOrigin' => false], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        self::assertNotNull($this->key);
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, \OPENSSL_ALGO_SHA256);

        return json_encode([
            'id' => self::b64($this->credentialId),
            'rawId' => self::b64($this->credentialId),
            'type' => 'public-key',
            'clientExtensionResults' => new \stdClass(),
            'response' => [
                'clientDataJSON' => self::b64($clientData),
                'authenticatorData' => self::b64($authData),
                'signature' => self::b64($signature),
                'userHandle' => $userHandle,
            ],
        ], \JSON_THROW_ON_ERROR);
    }

    private static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** Minimal CBOR: integers, text, byte strings (Bytes) and maps – what an authenticator sends. */
    private static function cbor(mixed $value): string
    {
        $head = static function (int $major, int $length): string {
            return match (true) {
                $length < 24 => pack('C', $major << 5 | $length),
                $length < 256 => pack('CC', $major << 5 | 24, $length),
                default => pack('Cn', $major << 5 | 25, $length),
            };
        };

        return match (true) {
            \is_int($value) => $value >= 0 ? $head(0, $value) : $head(1, -1 - $value),
            $value instanceof Bytes => $head(2, \strlen($value->data)).$value->data,
            \is_string($value) => $head(3, \strlen($value)).$value,
            \is_array($value) => $head(5, \count($value)).implode('', array_map(static fn (int|string $k, mixed $v): string => self::cbor($k).self::cbor($v), array_keys($value), $value)),
            default => throw new \LogicException('Unsupported CBOR value'),
        };
    }
}

/** @internal byte string for the CBOR encoder of PasskeyTest */
final readonly class Bytes
{
    public function __construct(public string $data)
    {
    }
}
