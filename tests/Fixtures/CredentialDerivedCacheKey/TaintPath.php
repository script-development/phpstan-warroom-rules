<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\TaintPath;

use App\CredentialDerivedCacheKey\Models\Ledger;
use App\CredentialDerivedCacheKey\Models\Vault;
use Illuminate\Cache\Repository;

final readonly class TaintPath
{
    public function __construct(
        private Repository $cache,
        private SecretBox $box,
    ) {}

    public function namesNoPlaceBetweenTheEnds(Vault $vault): mixed
    {
        $key = 'vault:' . $vault->api_key;

        return $this->cache->get($key);
    }

    public function namesOnePlace(Vault $vault): mixed
    {
        $secret = $vault->api_key;
        $key = 'vault:' . $secret;

        return $this->cache->get($key);
    }

    public function startsAtTheReadWhereItIsNotOnTheWritesLine(Vault $vault): mixed
    {
        $secret = 'vault:'
            . $vault->api_key;
        $key = $secret . ':v1';

        return $this->cache->get($key);
    }

    public function namesAChainedAssignmentOnce(Vault $vault): mixed
    {
        $first = $second = $vault->api_key;
        $key = 'vault:' . $first;

        return $this->cache->get($key);
    }

    public function namesAPropertyAndAReturn(Vault $vault): mixed
    {
        $this->box->hold($vault->api_key);

        return $this->cache->get($this->box->key());
    }

    public function namesEachCredentialsPath(Vault $vault, Ledger $ledger): mixed
    {
        $secret = $vault->api_key;
        $iban = $ledger->iban;
        $key = $secret . $iban;

        return $this->cache->get($key);
    }

    public function namesEveryPlaceOfAPathAtTheCap(Vault $vault): mixed
    {
        $a1 = $vault->api_key;
        $a2 = $a1;
        $a3 = $a2;
        $a4 = $a3;
        $a5 = $a4;
        $a6 = $a5;
        $a7 = $a6;
        $a8 = $a7;
        $a9 = $a8;
        $a10 = $a9;
        $a11 = $a10;
        $a12 = $a11;
        $a13 = $a12;
        $a14 = $a13;
        $a15 = $a14;
        $a16 = $a15;
        $a17 = $a16;
        $a18 = $a17;
        $a19 = $a18;
        $a20 = $a19;
        $a21 = $a20;

        return $this->cache->get($a21);
    }

    public function elidesTheMiddleOfAPathPastTheCap(Vault $vault): mixed
    {
        $a1 = $vault->api_key;
        $a2 = $a1;
        $a3 = $a2;
        $a4 = $a3;
        $a5 = $a4;
        $a6 = $a5;
        $a7 = $a6;
        $a8 = $a7;
        $a9 = $a8;
        $a10 = $a9;
        $a11 = $a10;
        $a12 = $a11;
        $a13 = $a12;
        $a14 = $a13;
        $a15 = $a14;
        $a16 = $a15;
        $a17 = $a16;
        $a18 = $a17;
        $a19 = $a18;
        $a20 = $a19;
        $a21 = $a20;
        $a22 = $a21;
        $a23 = $a22;

        return $this->cache->get($a23);
    }
}

final class SecretBox
{
    private string $secret = '';

    public function hold(string $secret): void
    {
        $this->secret = $secret;
    }

    public function key(): string
    {
        return 'box:' . $this->secret;
    }
}
