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

final class Sealed
{
    public string $digest = '';
}

interface Sealer
{
    public function seal(string $secret): Sealed;
}

final readonly class Envelope
{
    public function __construct(
        public Sealed $sealed,
        public string $name,
    ) {}
}

final readonly class SealedKeys
{
    public function __construct(
        private Repository $cache,
        private Sealer $sealer,
    ) {}

    public function blank(Sealed $sealed): void
    {
        $sealed->digest = 'none';
    }

    public function leaksAFieldOfAnUnanalysedCallsObjectHeldInALocal(Vault $vault): mixed
    {
        $sealed = $this->sealer->seal($vault->api_key);

        return $this->cache->get($sealed->digest);
    }

    public function leaksAFieldOfAnUnanalysedCallsObjectHandedAsAParameter(Vault $vault): mixed
    {
        return $this->digestOf($this->sealer->seal($vault->api_key));
    }

    public function keepsACleanFieldOfAnObjectAnalysedCodeBuiltFromAnUnanalysedCallsObject(Vault $vault): mixed
    {
        $envelope = new Envelope($this->sealer->seal($vault->api_key), 'sealed');

        return $this->cache->get($envelope->name);
    }

    public function leaksAFieldOfAnUnanalysedCallsObjectSealedFromAParameter(Vault $vault): mixed
    {
        return $this->sealedDigest($vault->api_key);
    }

    public function keepsACleanFieldOfAnObjectAMethodBuiltFromAnUnanalysedCallsObject(Vault $vault): mixed
    {
        return $this->cache->get($this->envelope($this->sealer->seal($vault->api_key))->name);
    }

    public function leaksAFieldOfAnObjectAnUnanalysedConstructorBuilt(Vault $vault, Token $blank): mixed
    {
        $blank->value = 'none';

        return $this->cache->get(new Token($vault->api_key)->value);
    }

    private function digestOf(Sealed $sealed): mixed
    {
        return $this->cache->get($sealed->digest);
    }

    private function sealedDigest(string $secret): mixed
    {
        $sealed = $this->sealer->seal($secret);

        return $this->cache->get($sealed->digest);
    }

    private function envelope(Sealed $sealed): Envelope
    {
        return new Envelope($sealed, 'sealed');
    }
}

interface Splitter
{
    /**
     * @return list<string>
     */
    public function split(string $secret): array;

    public function first(string $secret): ?string;
}

final readonly class ChosenKeys
{
    public function __construct(
        private Repository $cache,
        private Sealer $sealer,
        private Splitter $splitter,
    ) {}

    public function keepsACleanFieldOfAnObjectChosenByStringsAnUnanalysedCallReturned(Vault $vault): mixed
    {
        return $this->cache->get($this->chosen($this->splitter->split($vault->api_key) === [])->name);
    }

    public function keepsACleanFieldOfAnObjectChosenByAStringFieldOfAnUnanalysedCallsObject(Vault $vault): mixed
    {
        return $this->cache->get($this->chosen($this->sealer->seal($vault->api_key)->digest === '')->name);
    }

    public function keepsACleanFieldOfAnObjectChosenByANullableStringAnUnanalysedCallReturned(Vault $vault): mixed
    {
        return $this->cache->get($this->chosen($this->splitter->first($vault->api_key) === null)->name);
    }

    private function chosen(bool $empty): Envelope
    {
        return $empty ? new Envelope($this->sealer->seal('none'), 'empty') : new Envelope($this->sealer->seal('some'), 'full');
    }
}
