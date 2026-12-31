<?php

declare(strict_types=1);

namespace PhoneBurner\SaltLite\Tests\Domain\Ip;

use Generator;
use InvalidArgumentException;
use PhoneBurner\SaltLite\Domain\IpAddress\IpAddress;
use PhoneBurner\SaltLite\Domain\IpAddress\IpAddressType;
use PhoneBurner\SaltLite\Tests\Fixtures\IpAddressTestStruct;
use PhoneBurner\SaltLite\Uuid\Uuid;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IpAddressTest extends TestCase
{
    #[DataProvider('provideValidAddresses')]
    #[Test]
    public function marshallIgnoresForwardedHeadersWithoutTrustedProxies(IpAddressTestStruct $address): void
    {
        $data = [
            'HTTP_TRUE_CLIENT_IP' => '203.0.113.10',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.20, 127.0.0.1',
            'REMOTE_ADDR' => $address->value,
        ];
        $sut = IpAddress::marshall($data);
        self::assertSame($address->value, (string)$sut);
        self::assertSame($address->value, $sut?->value);
        self::assertSame($address->type, $sut->type);
        self::assertEquals(\unserialize(\serialize($sut)), $sut);
    }

    #[DataProvider('provideValidAddresses')]
    #[Test]
    public function marshallReturnsNullWithoutRemoteAddrEvenWhenForwardedHeadersPresent(
        IpAddressTestStruct $address,
    ): void {
        $data = [
            'HTTP_TRUE_CLIENT_IP' => $address->value,
            'HTTP_X_FORWARDED_FOR' => $address->value,
        ];
        self::assertNull(IpAddress::marshall($data, ['10.0.0.0/8']));
    }

    #[DataProvider('provideValidAddresses')]
    #[Test]
    public function marshallReturnsValueFromRemoteIp(IpAddressTestStruct $address): void
    {
        $data = [
            'REMOTE_ADDR' => $address->value,
        ];
        $sut = IpAddress::marshall($data);
        self::assertSame($address->value, (string)$sut);
        self::assertSame($address->value, $sut?->value);
        self::assertSame($address->type, $sut->type);
        self::assertEquals(\unserialize(\serialize($sut)), $sut);
    }

    #[Test]
    public function marshallResolvesRightMostUntrustedHopWhenBehindTrustedProxy(): void
    {
        $data = [
            'REMOTE_ADDR' => '10.0.0.2',
            'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.50, 10.0.0.1',
        ];

        // Untrusted REMOTE_ADDR ignores X-Forwarded-For
        self::assertSame('10.0.0.2', IpAddress::marshall($data, ['192.168.0.0/16'])?->value);

        // Exact trusted proxy matches REMOTE_ADDR and resolves 10.0.0.1 (since 10.0.0.1 is not trusted)
        self::assertSame('10.0.0.1', IpAddress::marshall($data, ['10.0.0.2'])?->value);

        // CIDR trusted proxy skips trusted hops and picks right-most untrusted hop (ignoring spoofed 1.2.3.4)
        self::assertSame('203.0.113.50', IpAddress::marshall($data, ['10.0.0.0/8'])?->value);
    }

    #[Test]
    public function marshallSupportsIpv4NonByteAlignedCidrAndIpv6Cidr(): void
    {
        $ipv4_data = [
            'REMOTE_ADDR' => '172.31.255.254',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
        ];
        self::assertSame('198.51.100.7', IpAddress::marshall($ipv4_data, ['172.16.0.0/12'])?->value);
        self::assertSame('172.32.0.1', IpAddress::marshall([
            'REMOTE_ADDR' => '172.32.0.1',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.7',
        ], ['172.16.0.0/12'])?->value);

        $ipv6_data = [
            'REMOTE_ADDR' => '2001:db8:abcd::1',
            'HTTP_X_FORWARDED_FOR' => '2001:db9::99, 2001:db8::2',
        ];
        self::assertSame('2001:db9::99', IpAddress::marshall($ipv6_data, ['2001:db8::/32'])?->value);
        self::assertSame('2001:db9::99', IpAddress::marshall([
            'REMOTE_ADDR' => '0:0:0:0:0:0:0:1',
            'HTTP_X_FORWARDED_FOR' => '2001:db9::99',
        ], ['::1'])?->value);
    }

    #[Test]
    public function marshallStopsAtMalformedForwardedForEntry(): void
    {
        $data = [
            'REMOTE_ADDR' => '10.0.0.2',
            'HTTP_X_FORWARDED_FOR' => '1.2.3.4, not-an-ip, 10.0.0.1',
        ];

        self::assertSame('10.0.0.1', IpAddress::marshall($data, ['10.0.0.0/8'])?->value);
    }

    #[Test]
    public function marshallReturnsNullOnSadPath(): void
    {
        $sut = IpAddress::marshall([]);
        self::assertNull($sut);
    }

    #[DataProvider('provideValidAddresses')]
    #[Test]
    public function makeReturnsValue(IpAddressTestStruct $address): void
    {
        $sut = IpAddress::make($address->value);
        self::assertSame($address->value, (string)$sut);
        self::assertSame($address->value, $sut->value);
        self::assertSame($address->type, $sut->type);
        self::assertEquals(\unserialize(\serialize($sut)), $sut);
    }

    #[DataProvider('provideInvalidAddresses')]
    #[Test]
    public function makeThrowsInvalidArgument(string $address): void
    {
        $this->expectException(InvalidArgumentException::class);
        IpAddress::make($address);
    }

    #[DataProvider('provideValidAddresses')]
    #[Test]
    public function tryFromReturnsValueFromString(IpAddressTestStruct $address): void
    {
        $sut = IpAddress::tryFrom($address->value);
        self::assertNotNull($sut);
        self::assertSame($address->value, (string)$sut);
        self::assertSame($address->value, $sut->value);
        self::assertSame($address->type, $sut->type);
        self::assertEquals(\unserialize(\serialize($sut)), $sut);
    }

    #[DataProvider('provideValidAddresses')]
    #[Test]
    public function tryFromReturnsValueFromSelf(IpAddressTestStruct $address): void
    {
        $address = IpAddress::make($address->value);
        self::assertSame($address, IpAddress::tryFrom($address));
    }

    #[DataProvider('provideValidAddresses')]
    #[Test]
    public function tryFromReturnsValueFromStringable(IpAddressTestStruct $address): void
    {
        $value = IpAddress::tryFrom(new readonly class ($address->value) implements \Stringable {
            public function __construct(private string $address)
            {
            }

            public function __toString(): string
            {
                return $this->address;
            }
        });

        self::assertNotNull($value);
        self::assertSame($address->value, (string)$value);
    }

    #[DataProvider('provideInvalidAddresses')]
    #[DataProvider('provideNonStringInvalidAddresses')]
    #[Test]
    public function tryFromReturnsNullWhenInvalid(mixed $address): void
    {
        self::assertNull(IpAddress::tryFrom($address));
    }

    public static function provideValidAddresses(): Generator
    {
        foreach (
            [
            ['106.112.47.159', IpAddressType::IPv4],
            ['15.146.108.213', IpAddressType::IPv4],
            ['187.73.69.189', IpAddressType::IPv4],
            ['74.240.149.252', IpAddressType::IPv4],
            ['109.247.203.56', IpAddressType::IPv4],
            ['8.165.230.95', IpAddressType::IPv4],
            ['35.104.24.140', IpAddressType::IPv4],
            ['191.178.203.40', IpAddressType::IPv4],
            ['178.245.90.92', IpAddressType::IPv4],
            ['2.52.178.30', IpAddressType::IPv4],
            ['0d65:08ca:fadf:10d3:8a3c:3efa:422d:0df7', IpAddressType::IPv6],
            ['94a9:fbc4:4883:5be2:31d3:642f:b9c3:93dc', IpAddressType::IPv6],
            ['cfe1:bb61:368b:f6a3:251f:502d:5a12:24b9', IpAddressType::IPv6],
            ['fefa:8895:88fc:085b:77b0:7ca8:b096:3680', IpAddressType::IPv6],
            ['4814:d98e:8a2a:791d:2c4d:65f8:659b:6ad5', IpAddressType::IPv6],
            ['68ab:8fbb:8264:3cf4:8a01:0c49:4b30:2b6b', IpAddressType::IPv6],
            ['3e2c:0c16:fce3:d292:0404:3bce:1b6a:f43e', IpAddressType::IPv6],
            ['0f57:1e3f:b0b9:f8b4:4fd2:05ae:baf2:352c', IpAddressType::IPv6],
            ['93b4:ca80:1611:a65b:b643:b9aa:faff:357b', IpAddressType::IPv6],
            ['9a9e:6857:7f05:f213:1391:2093:c1f7:2d92', IpAddressType::IPv6],
            ['::', IpAddressType::IPv6],
            ['::0', IpAddressType::IPv6],
            ] as [$address, $type]
        ) {
            yield $address => [new IpAddressTestStruct($address, $type)];
        }
    }

    public static function provideInvalidAddresses(): Generator
    {
        foreach (
            [
            'not_an_ip',
            Uuid::random()->toString(),
            '192-168-0-1',
            '255.255.255.256',
            ] as $address
        ) {
            yield $address => [$address];
        }
    }

    public static function provideNonStringInvalidAddresses(): Generator
    {
        yield 'null' => [null];
        yield 'empty_string' => [''];
        yield 'empty_array' => [[]];
        yield 'int' => [234];
        yield 'float' => [234.23];
        yield 'bool_true' => [true];
        yield 'bool_false' => [false];
        yield 'object' => [new \stdClass()];
    }
}
