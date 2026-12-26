<?php

declare(strict_types = 1);

namespace App\Conventions\DeadCode;

use Closure;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Route;
use OwenIt\Auditing\Contracts\Auditable;

enum StoredKind: string
{
    case Filled = 'filled';
}

enum UnreachedKind: string
{
    case Never = 'never';
}

final class Job implements ShouldQueue
{
    public int $tries = 3;

    public int $attempts = 3;
}

final class Letter extends Mailable
{
    public string $salutation = 'a';

    protected string $internal = 'b';
}

final class PeriodRule implements ValidationRule
{
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void {}
}

final class AuditedPlan implements Auditable
{
    /** @var list<string> */
    private array $auditInclude = ['a'];
}

final class Wrapper
{
    /** @var resource|null */
    public $context;

    public function stream_open(): bool
    {
        return true;
    }
}

final class PlainThing
{
    public int $tries = 3;
}

final class PlanChannel
{
    public function join(): bool
    {
        return true;
    }

    public function leave(): bool
    {
        return true;
    }
}

final class PlanController
{
    public function shown(): void {}

    public function hidden(): void {}
}

final class Address
{
    public const string PHONE = 'a';

    public const string FAX = 'b';

    public function __construct(
        public string $street = 'a',
        public string $country = 'b',
    ) {}

    public static function phoneLink(): string
    {
        return 'a';
    }

    public function formatted(): string
    {
        return 'a';
    }

    public function unprinted(): string
    {
        return 'a';
    }
}

function wire(Broadcaster $broadcaster): string
{
    $broadcaster->channel('plan', PlanChannel::class);
    Route::middleware('auth')->get('plan', [PlanController::class, 'shown']);
    new Address;
    new Wrapper;

    return StoredKind::class;
}
