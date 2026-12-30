<?php

declare(strict_types=1);

namespace PhoneBurner\SaltLite\Tests\Serialization;

use PhoneBurner\SaltLite\Domain\Memory\Bytes;
use PhoneBurner\SaltLite\Serialization\Exception\SerializationFailure;
use PhoneBurner\SaltLite\Serialization\Marshaller;
use PhoneBurner\SaltLite\Serialization\Serializer;
use PhoneBurner\SaltLite\String\Encoding\Encoding;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MarshallerTest extends TestCase
{
    #[Test]
    public function serializeAndDeserializeCommonValues(): void
    {
        self::assertNull(Marshaller::deserialize(Marshaller::serialize(null)));
        self::assertTrue(Marshaller::deserialize(Marshaller::serialize(true)));
        self::assertFalse(Marshaller::deserialize(Marshaller::serialize(false)));
        self::assertSame([], Marshaller::deserialize(Marshaller::serialize([])));
        self::assertSame(42, Marshaller::deserialize(Marshaller::serialize(42, serializer: Serializer::Php)));
        self::assertSame(3.14, Marshaller::deserialize(Marshaller::serialize(3.14, serializer: Serializer::Php)));
        self::assertSame('test', Marshaller::deserialize(Marshaller::serialize('test', serializer: Serializer::Php)));

        self::assertSame(42, Marshaller::deserialize(Marshaller::serialize(42), allowed_classes: true));
        self::assertSame(3.14, Marshaller::deserialize(Marshaller::serialize(3.14), allowed_classes: true));
        self::assertSame('test', Marshaller::deserialize(Marshaller::serialize('test'), allowed_classes: true));
    }

    #[Test]
    public function serializeAndDeserializeComplexValues(): void
    {
        $array = ['nested' => ['value' => 42]];
        self::assertSame($array, Marshaller::deserialize(Marshaller::serialize($array, serializer: Serializer::Php)));
        self::assertSame($array, Marshaller::deserialize(Marshaller::serialize($array), allowed_classes: true));

        $object = new \stdClass();
        $object->property = 'value';
        $php_serialized = Marshaller::serialize($object, serializer: Serializer::Php);
        self::assertInstanceOf(\__PHP_Incomplete_Class::class, Marshaller::deserialize($php_serialized));
        self::assertEquals($object, Marshaller::deserialize($php_serialized, allowed_classes: [\stdClass::class]));
        self::assertEquals($object, Marshaller::deserialize($php_serialized, allowed_classes: true));
        self::assertEquals($object, Marshaller::deserialize(Marshaller::serialize($object), allowed_classes: true));
    }

    #[Test]
    public function deserializeRejectsDisallowedPhpClasses(): void
    {
        $object = new \stdClass();
        $object->property = 'secret';
        $serialized = Marshaller::serialize($object, serializer: Serializer::Php);

        $deserialized = Marshaller::deserialize($serialized, allowed_classes: [\DateTimeImmutable::class]);
        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $deserialized);
    }

    #[Test]
    public function deserializeRejectsIgbinaryByDefault(): void
    {
        $serialized = Marshaller::serialize(['key' => 'value'], serializer: Serializer::Igbinary);

        $this->expectException(SerializationFailure::class);
        $this->expectExceptionMessage('igbinary serializer does not support class allowlisting');
        Marshaller::deserialize($serialized);
    }

    #[Test]
    public function deserializeRejectsIgbinaryWhenAllowlistArrayPassed(): void
    {
        $object = new \stdClass();
        $object->property = 'value';
        $serialized = Marshaller::serialize($object, serializer: Serializer::Igbinary);

        $this->expectException(SerializationFailure::class);
        $this->expectExceptionMessage('igbinary serializer does not support class allowlisting');
        Marshaller::deserialize($serialized, allowed_classes: [\stdClass::class]);
    }

    #[Test]
    public function serializeWithEncoding(): void
    {
        $serialized = Marshaller::serialize('test', Encoding::Base64, true, serializer: Serializer::Php);
        self::assertStringStartsWith(Encoding::BASE64_PREFIX, $serialized);
        self::assertSame('test', Marshaller::deserialize($serialized));
    }

    #[Test]
    public function compression(): void
    {
        $large_string = \str_repeat('test', 1000);
        $serialized = Marshaller::serialize($large_string, null, false, true, serializer: Serializer::Php);
        self::assertStringStartsWith("\x78", $serialized);
        self::assertSame($large_string, Marshaller::deserialize($serialized));
    }

    #[Test]
    public function compressionWithCustomThreshold(): void
    {
        $string = \str_repeat('test', 10);
        $serialized = Marshaller::serialize($string, null, false, true, new Bytes(10), Serializer::Php);
        self::assertStringStartsWith("\x78", $serialized);
        self::assertSame($string, Marshaller::deserialize($serialized));
    }

    #[Test]
    public function decompressionRejectsPayloadExceedingMaxDecompressedBytes(): void
    {
        $large_string = \str_repeat('A', 4096);
        $serialized = Marshaller::serialize($large_string, null, false, true, new Bytes(10), Serializer::Php);
        self::assertStringStartsWith("\x78", $serialized);

        $this->expectException(SerializationFailure::class);
        $this->expectExceptionMessage('invalid zlib string');
        Marshaller::deserialize($serialized, max_decompressed_bytes: 128);
    }

    #[Test]
    public function deserializeRejectsNonPositiveMaxDecompressedBytes(): void
    {
        $this->expectException(SerializationFailure::class);
        $this->expectExceptionMessage('max_decompressed_bytes must be a positive integer');
        Marshaller::deserialize('s:4:"test";', max_decompressed_bytes: 0);
    }

    #[Test]
    public function serializerSelection(): void
    {
        if (\extension_loaded('igbinary')) {
            $serialized = Marshaller::serialize('test', null, false, false, new Bytes(1000), Serializer::Igbinary);
            self::assertStringStartsWith("\x00\x00\x00\x02", $serialized);
        } else {
            $serialized = Marshaller::serialize('test', null, false, false, new Bytes(1000), Serializer::Php);
            self::assertStringStartsWith('s:', $serialized);
        }
    }

    #[Test]
    public function errorCases(): void
    {
        $this->expectException(SerializationFailure::class);
        $this->expectExceptionMessage('cannot serialize resource');
        Marshaller::serialize(\fopen('php://memory', 'r'));
    }

    #[Test]
    public function invalidSerializedData(): void
    {
        $this->expectException(SerializationFailure::class);
        $this->expectExceptionMessage('unsupported serialization format');
        Marshaller::deserialize('invalid:data');
    }

    #[Test]
    public function edgeCases(): void
    {
        self::assertSame('', Marshaller::deserialize(Marshaller::serialize('')));
        self::assertSame([], Marshaller::deserialize(Marshaller::serialize([])));
        self::assertSame(0, Marshaller::deserialize(Marshaller::serialize(0)));
    }
}
