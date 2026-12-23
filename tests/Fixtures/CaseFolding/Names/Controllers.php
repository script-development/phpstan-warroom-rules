<?php

declare(strict_types = 1);

namespace App\Http\Controllers\CaseFolding\Names;

use App\Http\Resources\EmailResource;
use Illuminate\Http\jsonresponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\auth;
use Illuminate\Support\Facades\log;
use Laravel\Mcp\response;
use RuntimeException;

final class LowerCaseNamesController extends Controller
{
    public function inlineArray(): jsonresponse
    {
        return RESPONSE()->json(['request_id' => 'r'], 202);
    }

    public function newInlineArray(): jsonresponse
    {
        return new jsonresponse(['request_id' => 'r'], 202);
    }

    public function wrappedResource(object $email): jsonresponse
    {
        return Response()->json(EmailResource::fromModel($email), 201);
    }

    public function newWrappedResource(object $email): jsonresponse
    {
        return new jsonresponse(EmailResource::fromModel($email), 201);
    }

    public function authHelper(): ?object
    {
        return AUTH()->user();
    }

    public function authFacade(): ?object
    {
        return auth::user();
    }
}

final class LowerCaseNamesMcpTool
{
    public function leaks(RuntimeException $e): response
    {
        return response::error($e->getMessage());
    }

    public function logs(RuntimeException $e): void
    {
        log::error($e->getMessage());
    }
}
