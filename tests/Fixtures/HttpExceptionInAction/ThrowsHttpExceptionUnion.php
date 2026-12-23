<?php

declare(strict_types = 1);

namespace App\Actions\Location;

use DomainException;
use Exception;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class ThrowsHttpExceptionUnion
{
    public function execute(DomainException|HttpException $error): void
    {
        throw $error;
    }

    public function rethrowsBroadly(): void
    {
        try {
            $this->work();
        } catch (Exception $e) {
            throw $e;
        }
    }

    public function throwsDomainException(): void
    {
        throw new DomainException('refused');
    }

    private function work(): void {}
}
