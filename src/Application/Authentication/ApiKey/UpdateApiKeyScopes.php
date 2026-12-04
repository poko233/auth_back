<?php

declare(strict_types=1);

namespace Lab\Application\Authentication\ApiKey;

use Lab\Domain\Credential\ApiKey\ApiKey;
use Lab\Domain\Credential\ApiKey\ApiKeyId;
use Lab\Domain\Credential\ApiKey\ApiKeyRepository;
use Lab\Domain\Credential\ApiKey\Exception\ApiKeyNotFound;
use Lab\Domain\Credential\ApiKey\Exception\ApiKeyRevoked;

/**
 * Cambia los alcances de una API Key sin reemitirla.
 *
 * Surte efecto en la siguiente solicitud: los alcances viajan en la misma
 * fila que se lee al autenticar. Una clave revocada no se puede modificar.
 */
final class UpdateApiKeyScopes
{
    public function __construct(
        private ApiKeyRepository $apiKeys,
    ) {}

    /**
     * @param list<string>|null $scopes null = quitar la restricción.
     */
    public function execute(ApiKeyId $id, ?array $scopes): ApiKey
    {
        $apiKey = $this->apiKeys->findById($id);

        if ($apiKey === null) {
            throw new ApiKeyNotFound("API Key no encontrada: {$id->value()}.");
        }

        if ($apiKey->isRevoked()) {
            throw new ApiKeyRevoked("La API Key {$id->value()} está revocada.");
        }

        $apiKey->changeScopes($scopes);

        return $this->apiKeys->save($apiKey);
    }
}
