<?php

declare(strict_types = 1);

namespace App\Services\Swallowing;

use RuntimeException;
use Throwable;

final class Pwr0004NeverCalls
{
    public Collaborator $service;

    public ?Pwr0004NeverCalls $next = null;

    public function rejectsThroughANeverMethod(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $this->reject('fetch failed');
        }
    }

    public function rejectsThroughANeverStaticMethod(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            self::refuse();
        }
    }

    public function rejectsThroughANeverFunction(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            pwr0004_refuse();
        }
    }

    public function rejectsThroughAPhpdocNeverMethod(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $this->refuseByDocblock();
        }
    }

    public function callsANeverMethodThatMayNotRun(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $this->next?->reject('fetch failed');
        }
    }

    public function callsAnOrdinaryMethod(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $this->note('fetch failed');
        }
    }

    public function callsAGenericFunctionOnNothing(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            pwr0004_first([]);
        }
    }

    public function onlyCreatesAClosure(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $reject = function(): never {
                $this->reject('fetch failed');
            };
        }
    }

    public function onlyCreatesAnArrowFunction(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $reject = fn() => $this->reject('fetch failed');
        }
    }

    public function onlyCreatesAClass(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $rejecter = new class {
                public function now(): void
                {
                    pwr0004_refuse();
                }
            };
        }
    }

    public function invokesAClosureThatNeverReturns(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            (function(): never {
                $this->reject('fetch failed');
            })();
        }
    }

    public function rejectsInsideACondition(bool $strict): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            if ($strict) {
                $this->reject('fetch failed');
            }
        }
    }

    public function rejectsBehindAShortCircuit(bool $strict): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $strict && $this->reject('fetch failed');
        }
    }

    public function rejectsInsideALoop(array $reasons): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            foreach ($reasons as $reason) {
                $this->reject($reason);
            }
        }
    }

    public function returnsANeverCall(): string
    {
        try {
            return $this->service->fetch();
        } catch (Throwable) {
            return $this->reject('fetch failed');
        }
    }

    public function coalescesANeverCall(): void
    {
        try {
            $this->service->fetch();
        } catch (Throwable) {
            $this->reject('fetch failed') ?? null;
        }
    }

    public function note(string $reason): void {}

    public function reject(string $reason): never
    {
        throw new RuntimeException($reason);
    }

    public static function refuse(): never
    {
        throw new RuntimeException('refused');
    }

    /**
     * @return never
     */
    public function refuseByDocblock()
    {
        throw new RuntimeException('refused');
    }
}

function pwr0004_refuse(): never
{
    throw new RuntimeException('refused');
}

/**
 * @template T
 *
 * @param list<T> $items
 *
 * @return T
 */
function pwr0004_first(array $items): mixed
{
    return $items[0];
}
