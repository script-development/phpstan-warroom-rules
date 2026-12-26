<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Resources\EmailResource;

final class NotAJsonResponseCall
{
    public function viaAVariableMethodName(object $email, string $method): mixed
    {
        // A method name held in a variable is not `json`.
        return response()->{$method}(EmailResource::fromModel($email));
    }

    public function viaAnotherFactoryMethod(object $email): mixed
    {
        // response() is the helper, but make() is not json().
        return response()->make(EmailResource::fromModel($email));
    }

    public function viaAnotherClass(object $email): ResourceEnvelope
    {
        // A resource handed to a class other than JsonResponse.
        return new ResourceEnvelope(EmailResource::fromModel($email));
    }
}

final class ResourceEnvelope
{
    public function __construct(
        public mixed $data,
    ) {}
}
