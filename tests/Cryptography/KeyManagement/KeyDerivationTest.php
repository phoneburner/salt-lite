<?php

declare(strict_types=1);

namespace PhoneBurner\SaltLite\Tests\Cryptography\KeyManagement;

use PhoneBurner\SaltLite\Cryptography\Asymmetric\EncryptionKeyPair;
use PhoneBurner\SaltLite\Cryptography\Asymmetric\EncryptionKeyPairSeed;
use PhoneBurner\SaltLite\Cryptography\Asymmetric\SignatureKeyPair;
use PhoneBurner\SaltLite\Cryptography\Asymmetric\SignatureKeyPairSeed;
use PhoneBurner\SaltLite\Cryptography\KeyManagement\KeyDerivation;
use PhoneBurner\SaltLite\Cryptography\Symmetric\SharedKey;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class KeyDerivationTest extends TestCase
{
    #[Test]
    public function happyPathShared(): void
    {
        $key = SharedKey::generate();

        $dk1 = KeyDerivation::shared($key);
        self::assertNotSame($key->bytes(), $dk1->bytes());

        $dk2 = KeyDerivation::shared($key);
        self::assertSame($dk1->bytes(), $dk2->bytes());

        $dk3 = KeyDerivation::shared($key, 'test');
        self::assertNotSame($dk1->bytes(), $dk3->bytes());

        $dk4 = KeyDerivation::shared($key, 'test');
        self::assertSame($dk3->bytes(), $dk4->bytes());

        $dk5 = KeyDerivation::shared($key, 'test1');
        self::assertNotSame($dk1->bytes(), $dk5->bytes());
    }

    #[Test]
    public function happyPathEncryptionKeypair(): void
    {
        $key = SharedKey::generate();

        $dk1 = KeyDerivation::encryption($key);
        self::assertNotSame($key->bytes(), $dk1->bytes());

        $dk2 = KeyDerivation::encryption($key);
        self::assertSame($dk1->bytes(), $dk2->bytes());

        $dk3 = KeyDerivation::encryption($key, 'test');
        self::assertNotSame($dk1->bytes(), $dk3->bytes());

        $dk4 = KeyDerivation::encryption($key, 'test');
        self::assertSame($dk3->bytes(), $dk4->bytes());

        $dk5 = KeyDerivation::encryption($key, 'test1');
        self::assertNotSame($dk1->bytes(), $dk5->bytes());
    }

    #[Test]
    public function happyPathSignatureKeypair(): void
    {
        $key = SharedKey::generate();

        $dk1 = KeyDerivation::signature($key);
        self::assertNotSame($key->bytes(), $dk1->bytes());

        $dk2 = KeyDerivation::signature($key);
        self::assertSame($dk1->bytes(), $dk2->bytes());

        $dk3 = KeyDerivation::signature($key, 'test');
        self::assertNotSame($dk1->bytes(), $dk3->bytes());

        $dk4 = KeyDerivation::signature($key, 'test');
        self::assertSame($dk3->bytes(), $dk4->bytes());

        $dk5 = KeyDerivation::signature($key, 'test1');
        self::assertNotSame($dk1->bytes(), $dk5->bytes());
    }

    #[Test]
    public function happyPathForHkdf(): void
    {
        $key = SharedKey::generate();

        $dk1 = KeyDerivation::hkdf($key, 32, 'test');
        self::assertNotSame($key->bytes(), $dk1);

        $dk2 = KeyDerivation::hkdf($key, 32, 'test');
        self::assertSame($dk1, $dk2);

        $dk3 = KeyDerivation::hkdf($key, 64, 'test');
        self::assertNotSame($dk1, $dk3);
        self::assertSame(64, \strlen($dk3));
        self::assertSame($dk1, \substr($dk3, 0, 32));

        $dk4 = KeyDerivation::hkdf($key, 32, 'test1');
        self::assertNotSame($dk1, $dk4);
    }

    #[Test]
    public function domainSeparationAcrossKeyTypes(): void
    {
        $key = SharedKey::generate();

        $shared = KeyDerivation::shared($key);
        $encryption = KeyDerivation::encryption($key);
        $signature = KeyDerivation::signature($key);

        // Derived keys must not equal raw unprefixed HKDF output
        $raw_seed = KeyDerivation::hkdf($key, SharedKey::LENGTH);
        self::assertNotSame($raw_seed, $shared->bytes());
        self::assertNotSame(
            EncryptionKeyPair::fromSeed(new EncryptionKeyPairSeed($raw_seed))->bytes(),
            $encryption->bytes(),
        );
        self::assertNotSame(
            SignatureKeyPair::fromSeed(new SignatureKeyPairSeed($raw_seed))->bytes(),
            $signature->bytes(),
        );

        // Ed25519 secret key's first 32 bytes are its seed; verify it differs from shared and X25519 seeds
        $signature_seed = \substr($signature->secret->bytes(), 0, SignatureKeyPairSeed::LENGTH);
        self::assertNotSame($shared->bytes(), $signature_seed);
        self::assertNotSame(
            EncryptionKeyPair::fromSeed(new EncryptionKeyPairSeed($signature_seed))->bytes(),
            $encryption->bytes(),
        );
        self::assertNotSame(
            EncryptionKeyPair::fromSeed(new EncryptionKeyPairSeed($shared->bytes()))->bytes(),
            $encryption->bytes(),
        );

        // Even crafted context strings cannot cross domain boundaries
        $crafted_shared = KeyDerivation::shared($key, KeyDerivation::SIGNATURE_KEY_DOMAIN_PREFIX);
        self::assertNotSame($signature_seed, $crafted_shared->bytes());
    }
}
