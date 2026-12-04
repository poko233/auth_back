<?php

declare(strict_types=1);

namespace Lab\Infrastructure\Persistence\Eloquent\Mappers;

use DateTimeImmutable;
use DateTimeInterface;
use Lab\Domain\Credential\ApiKey\ApiKey;
use Lab\Domain\Credential\ApiKey\ApiKeyId;
use Lab\Infrastructure\Persistence\Eloquent\Models\ApiKeyModel;

/**
 * Traductor entre ApiKeyModel (Eloquent) y ApiKey (Domain).
 */
final class ApiKeyMapper
{
    public function toDomain(ApiKeyModel $model): ApiKey
    {
        return ApiKey::reconstitute(
            ApiKeyId::fromInt((int) $model->getAttribute('id')),
            (int) $model->getAttribute('user_id'),
            (string) $model->getAttribute('key_hash'),
            $model->getAttribute('label') !== null ? (string) $model->getAttribute('label') : null,
            $this->toImmutable($model->getAttribute('expires_at')),
            $this->toImmutable($model->getAttribute('revoked_at')),
            $this->toImmutable($model->getAttribute('created_at')),
            $this->toScopes($model->getAttribute('scopes')),
        );
    }

    /**
     * @return list<string>|null
     */
    private function toScopes(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (! is_array($value) || $value === []) {
            return null;
        }

        return array_values(array_map('strval', $value));
    }

    private function toImmutable(mixed $value): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if ($value instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($value);
        }

        return new DateTimeImmutable((string) $value);
    }
}
