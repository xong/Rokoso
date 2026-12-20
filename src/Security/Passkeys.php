<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Passkey;
use App\Entity\User;
use App\Repository\PasskeyRepository;
use Cose\Algorithm\Manager;
use Cose\Algorithm\Signature\ECDSA\ES256;
use Cose\Algorithm\Signature\RSA\RS256;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AndroidKeyAttestationStatementSupport;
use Webauthn\AttestationStatement\AppleAttestationStatementSupport;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\FidoU2FAttestationStatementSupport;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AttestationStatement\PackedAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Passkeys (WebAuthn) with web-auth/webauthn-lib: discoverable credentials with user verification, so a passkey
 * alone is enough to sign in (it counts as two factors, see PasskeyAuthenticator). The challenge of each ceremony
 * lives in the session and is used once. Relying party = the host of the request, so every instance has its own.
 */
final readonly class Passkeys
{
    private const string CREATION = 'passkey_creation';
    private const string REQUEST = 'passkey_request';
    private const int TIMEOUT = 120_000;

    private SerializerInterface $serializer;
    private AttestationStatementSupportManager $attestations;

    public function __construct(
        private EntityManagerInterface $em,
        private PasskeyRepository $passkeys,
        private ClockInterface $clock,
        #[Autowire('%kernel.secret%')]
        private string $secret,
    ) {
        $this->attestations = AttestationStatementSupportManager::create([
            NoneAttestationStatementSupport::create(),
            PackedAttestationStatementSupport::create(self::algorithms()),
            FidoU2FAttestationStatementSupport::create(),
            AppleAttestationStatementSupport::create(),
            AndroidKeyAttestationStatementSupport::create(),
        ]);
        $this->serializer = new WebauthnSerializerFactory($this->attestations)->create();
    }

    /**
     * Options for navigator.credentials.create() as JSON; existing passkeys of the user are excluded.
     */
    public function creationOptions(User $user, Request $request): string
    {
        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create('Rokoso', $request->getHost()),
            PublicKeyCredentialUserEntity::create($user->getEmail(), $this->userHandle($user), $user->getName()),
            random_bytes(32),
            [PublicKeyCredentialParameters::createPk(-7), PublicKeyCredentialParameters::createPk(-257)],
            AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            array_map(fn (Passkey $p) => $this->record($p)->getPublicKeyCredentialDescriptor(), $this->passkeys->findForUser($user)),
            self::TIMEOUT,
        );
        $json = $this->json($options);
        $request->getSession()->set(self::CREATION, $json);

        return $json;
    }

    /**
     * Checks the answer of navigator.credentials.create() and stores the passkey.
     *
     * @throws PasskeyException
     */
    public function register(User $user, string $credential, string $name, Request $request): Passkey
    {
        $stored = $request->getSession()->remove(self::CREATION);
        if (!\is_string($stored)) {
            throw new PasskeyException('No registration in progress.');
        }
        try {
            $options = $this->serializer->deserialize($stored, PublicKeyCredentialCreationOptions::class, 'json');
            $response = $this->credential($credential)->response;
            if (!$response instanceof AuthenticatorAttestationResponse) {
                throw new PasskeyException('Not an attestation.');
            }
            $record = AuthenticatorAttestationResponseValidator::create($this->ceremonies($request)->creationCeremony())
                ->check($response, $options, $request->getHost());
        } catch (PasskeyException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new PasskeyException($e->getMessage(), previous: $e);
        }
        if (null !== $this->passkeys->findByCredentialId($record->publicKeyCredentialId)) {
            throw new PasskeyException('Passkey already registered.');
        }

        $passkey = new Passkey($user, Passkey::hashCredentialId($record->publicKeyCredentialId), $this->json($record), $name);
        $this->em->persist($passkey);
        $this->em->flush();

        return $passkey;
    }

    /**
     * Options for navigator.credentials.get() as JSON: no user given, the browser offers the passkeys for this site.
     */
    public function requestOptions(Request $request): string
    {
        $options = PublicKeyCredentialRequestOptions::create(
            random_bytes(32),
            $request->getHost(),
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            timeout: self::TIMEOUT,
        );
        $json = $this->json($options);
        $request->getSession()->set(self::REQUEST, $json);

        return $json;
    }

    /**
     * Checks the answer of navigator.credentials.get() and returns whose passkey it was.
     *
     * @throws PasskeyException
     */
    public function authenticate(string $credential, Request $request): User
    {
        $stored = $request->getSession()->remove(self::REQUEST);
        if (!\is_string($stored)) {
            throw new PasskeyException('No sign-in in progress.');
        }
        try {
            $options = $this->serializer->deserialize($stored, PublicKeyCredentialRequestOptions::class, 'json');
            $publicKeyCredential = $this->credential($credential);
            $response = $publicKeyCredential->response;
            if (!$response instanceof AuthenticatorAssertionResponse) {
                throw new PasskeyException('Not an assertion.');
            }
            $passkey = $this->passkeys->findByCredentialId($publicKeyCredential->rawId)
                ?? throw new PasskeyException('Unknown passkey.');
            $record = AuthenticatorAssertionResponseValidator::create($this->ceremonies($request)->requestCeremony())
                ->check($this->record($passkey), $response, $options, $request->getHost(), $response->userHandle);
        } catch (PasskeyException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new PasskeyException($e->getMessage(), previous: $e);
        }

        $passkey->used($this->json($record), $this->clock->now());
        $this->em->flush();

        return $passkey->getUser();
    }

    /** Opaque, stable id of the user on the authenticator (no e-mail address, no database id). */
    private function userHandle(User $user): string
    {
        return hash_hmac('sha256', 'passkey-user:'.$user->getId(), $this->secret, true);
    }

    private function record(Passkey $passkey): CredentialRecord
    {
        return $this->serializer->deserialize($passkey->getRecord(), CredentialRecord::class, 'json');
    }

    private function credential(string $json): PublicKeyCredential
    {
        return $this->serializer->deserialize($json, PublicKeyCredential::class, 'json');
    }

    private function json(object $data): string
    {
        return $this->serializer->serialize($data, 'json', [
            AbstractObjectNormalizer::SKIP_NULL_VALUES => true,
            JsonEncode::OPTIONS => \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES,
        ]);
    }

    private function ceremonies(Request $request): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory();
        $factory->setAllowedOrigins([$request->getSchemeAndHttpHost()]);
        $factory->setAttestationStatementSupportManager($this->attestations);
        $factory->setAlgorithmManager(self::algorithms());

        return $factory;
    }

    private static function algorithms(): Manager
    {
        return Manager::create()->add(ES256::create(), RS256::create());
    }
}
