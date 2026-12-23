<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\FieldSensitiveRead;

use App\CredentialDerivedCacheKey\Models\Vault;
use Illuminate\Cache\Repository;
use PhpParser\Node\Scalar\String_;

final readonly class Content
{
    /**
     * @param list<string> $rows
     */
    public function __construct(
        public string $body,
        public array $rows = [],
    ) {}
}

final readonly class Composed
{
    public function __construct(
        public Content $content,
    ) {}
}

interface Composer
{
    public function compose(int $id): Composed;
}

final readonly class SecretMail
{
    public function compose(Vault $vault): Composed
    {
        return new Composed(new Content('ends in ' . $vault->api_key));
    }
}

final readonly class CodeMail implements Composer
{
    public function compose(int $id): Composed
    {
        return new Composed(new Content('welcome', ['code:' . $id]));
    }
}

interface Hydrator
{
    public function string(string $data): String_;
}

final readonly class Keys
{
    public function __construct(
        private Repository $cache,
        private Composer $composer,
        private SecretMail $secretMail,
        private Hydrator $hydrator,
    ) {}

    public function keepsACleanFieldOfAnotherInstance(int $id): mixed
    {
        $mail = $this->composer->compose($id);

        return $this->cache->get(implode(',', $mail->content->rows));
    }

    /**
     * The slot is one per class, so another instance's credential is read: the known instance-sharing imprecision.
     */
    public function overReportsTheFieldAnotherInstanceWasGivenTheCredentialIn(int $id): mixed
    {
        $mail = $this->composer->compose($id);

        return $this->cache->get($mail->content->body);
    }

    public function leaksTheFieldTheCredentialWasWrittenTo(Vault $vault): mixed
    {
        $mail = $this->secretMail->compose($vault);

        return $this->cache->get($mail->content->body);
    }

    public function keepsACleanFieldOfTheInstanceHoldingTheCredential(Vault $vault): mixed
    {
        $mail = $this->secretMail->compose($vault);

        return $this->cache->get(implode(',', $mail->content->rows));
    }

    public function leaksAFieldNoAnalysedCodeWritesOfAnObjectBuiltFromTheCredential(Vault $vault): mixed
    {
        return $this->cache->get($this->hydrator->string($vault->api_key)->value);
    }
}
