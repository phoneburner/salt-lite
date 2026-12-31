<?php

declare(strict_types=1);

namespace PhoneBurner\SaltLite\Domain\IpAddress;

use PhoneBurner\SaltLite\Attribute\Usage\Contract;

#[Contract]
readonly class IpAddress implements \Stringable
{
    public IpAddressType $type;

    public function __construct(public string $value)
    {
        \filter_var($value, \FILTER_VALIDATE_IP) ?: throw new \InvalidArgumentException('invalid ip address: ' . $value);
        $this->type = \str_contains($this->value, ':') ? IpAddressType::IPv6 : IpAddressType::IPv4;
    }

    public static function make(string $address): self
    {
        return new self($address);
    }

    public static function tryFrom(mixed $address): self|null
    {
        try {
            return match (true) {
                $address instanceof self => $address,
                \is_string($address) => $address !== '' ? new self($address) : null,
                $address instanceof \Stringable => self::tryFrom((string)$address),
                default => null,
            };
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    #[\Override]
    public function __toString(): string
    {
        return $this->value;
    }

    public function __serialize(): array
    {
        return ['value' => $this->value];
    }

    /**
     * @param array{value: string} $data
     */
    public function __unserialize(array $data): void
    {
        $this->__construct($data['value']);
    }

    /**
     * @param array<string, mixed> $data Often $_SERVER, but could be any array with IP address headers
     * @param array<string> $trusted_proxies Trusted proxy IP addresses or CIDR ranges (IPv4 or IPv6)
     */
    public static function marshall(array $data, array $trusted_proxies = []): self|null
    {
        $remote_addr = self::tryFrom($data['REMOTE_ADDR'] ?? null);
        if ($remote_addr === null) {
            return null;
        }

        if ($trusted_proxies === [] || ! self::matchesAny($remote_addr, $trusted_proxies)) {
            return $remote_addr;
        }

        $forwarded_for = $data['HTTP_X_FORWARDED_FOR'] ?? null;
        if (! \is_string($forwarded_for) || \trim($forwarded_for) === '') {
            return $remote_addr;
        }

        $fallback = $remote_addr;
        foreach (\array_reverse(\explode(',', $forwarded_for)) as $entry) {
            $hop = self::tryFrom(\trim($entry));
            if ($hop === null) {
                return $fallback;
            }

            if (! self::matchesAny($hop, $trusted_proxies)) {
                return $hop;
            }

            $fallback = $hop;
        }

        return $fallback;
    }

    public static function local(): self
    {
        return new self(\gethostbyname(\gethostname() ?: 'localhost'));
    }

    /**
     * @param array<string> $proxies
     */
    private static function matchesAny(self $address, array $proxies): bool
    {
        $address_bytes = @\inet_pton($address->value);
        if ($address_bytes === false) {
            return false;
        }

        foreach ($proxies as $proxy) {
            if (self::matchesRange($address_bytes, \trim($proxy))) {
                return true;
            }
        }

        return false;
    }

    private static function matchesRange(string $address_bytes, string $range): bool
    {
        if ($range === '') {
            return false;
        }

        if (! \str_contains($range, '/')) {
            $proxy_bytes = @\inet_pton($range);
            return $proxy_bytes !== false && $address_bytes === $proxy_bytes;
        }

        $parts = \explode('/', $range, 3);
        if (\count($parts) !== 2 || ! \ctype_digit($parts[1])) {
            return false;
        }

        $subnet_bytes = @\inet_pton($parts[0]);
        if ($subnet_bytes === false || \strlen($subnet_bytes) !== \strlen($address_bytes)) {
            return false;
        }

        $prefix_length = (int)$parts[1];
        $max_bits = \strlen($address_bytes) * 8;
        if ($prefix_length < 0 || $prefix_length > $max_bits) {
            return false;
        }

        $full_bytes = \intdiv($prefix_length, 8);
        $remaining_bits = $prefix_length % 8;

        if ($full_bytes > 0 && \substr($address_bytes, 0, $full_bytes) !== \substr($subnet_bytes, 0, $full_bytes)) {
            return false;
        }

        if ($remaining_bits === 0) {
            return true;
        }

        $shift = 8 - $remaining_bits;
        $mask = 0xFF << $shift & 0xFF;

        return (\ord($address_bytes[$full_bytes]) & $mask) === (\ord($subnet_bytes[$full_bytes]) & $mask);
    }
}
