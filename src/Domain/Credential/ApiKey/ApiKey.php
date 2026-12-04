<?php

declare(strict_types=1);

namespace Lab\Domain\Credential\ApiKey;

use DateTimeImmutable;

/**
 * Credencial API Key de larga vida.
 *
 * Solo viaja el hash (sha256 del plano): el plano se entrega una sola vez al
 * emitir y nunca se persiste. Expiración y revocación las evalúa
 * AuthenticateWithApiKey.
 */
final class ApiKey
{
    private function __construct(
        private ?ApiKeyId $id,
        private int $userId,
        private string $keyHash,
        private ?string $label,
        private ?DateTimeImmutable $expiresAt,
        private ?DateTimeImmutable $revokedAt,
        private ?DateTimeImmutable $createdAt = null,
        private ?array $scopes = null,
    ) {}

    /**
     * @param list<string>|null $scopes null = sin restricción (todo lo que pueda su dueño).
     */
    public static function create(int $userId, string $keyHash, ?string $label = null, ?DateTimeImmutable $expiresAt = null, ?array $scopes = null): self
    {
        return new self(null, $userId, $keyHash, $label, $expiresAt, null, null, self::normalizeScopes($scopes));
    }

    public static function reconstitute(
        ApiKeyId $id,
        int $userId,
        string $keyHash,
        ?string $label,
        ?DateTimeImmutable $expiresAt,
        ?DateTimeImmutable $revokedAt,
        ?DateTimeImmutable $createdAt = null,
        ?array $scopes = null,
    ): self {
        return new self($id, $userId, $keyHash, $label, $expiresAt, $revokedAt, $createdAt, self::normalizeScopes($scopes));
    }

    public function id(): ?ApiKeyId
    {
        return $this->id;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function keyHash(): string
    {
        return $this->keyHash;
    }

    public function label(): ?string
    {
        return $this->label;
    }

    public function expiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function revokedAt(): ?DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function isRevoked(): bool
    {
        return $this->revokedAt !== null;
    }

    public function createdAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expiresAt !== null && $now >= $this->expiresAt;
    }

    public function revoke(DateTimeImmutable $now): void
    {
        $this->revokedAt ??= $now;
    }

    /**
     * Permisos a los que se restringe la clave; null = sin restricción.
     *
     * @return list<string>|null
     */
    public function scopes(): ?array
    {
        return $this->scopes;
    }

    /**
     * @param list<string>|null $scopes
     */
    public function changeScopes(?array $scopes): void
    {
        $this->scopes = self::normalizeScopes($scopes);
    }

    /**
     * ¿La clave incluye este permiso? Es una condición adicional: el RBAC del
     * dueño se evalúa aparte, la clave nunca puede superar a su dueño.
     */
    public function allowsScope(string $permission): bool
    {
        return $this->scopes === null || in_array($permission, $this->scopes, true);
    }

    /**
     * @param array<array-key, mixed>|null $scopes
     * @return list<string>|null
     */
    private static function normalizeScopes(?array $scopes): ?array
    {
        if ($scopes === null) {
            return null;
        }

        $names = [];

        foreach ($scopes as $scope) {
            if (! is_string($scope) || trim($scope) === '') {
                throw new \InvalidArgumentException('Los alcances de la API Key deben ser nombres de permiso.');
            }

            $names[] = strtoupper(trim($scope));
        }

        $names = array_values(array_unique($names));

        if ($names === []) {
            throw new \InvalidArgumentException('La API Key debe tener al menos un alcance (o ninguno para no restringirla).');
        }

        return $names;
    }
}
