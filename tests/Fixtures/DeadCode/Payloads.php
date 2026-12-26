<?php

declare(strict_types = 1);

namespace App\Http\DeadCode;

use Illuminate\Contracts\Routing\ResponseFactory;
use JsonSerializable;
use Symfony\Component\HttpFoundation\JsonResponse;

final readonly class ReportDto
{
    /**
     * @param list<ReportLineDto> $lines
     */
    public function __construct(
        public string $title,
        public array $lines,
    ) {}
}

final readonly class ReportLineDto
{
    public function __construct(
        public string $text,
    ) {}
}

final readonly class ListedDto
{
    public function __construct(
        public string $sentInAnArray,
    ) {}
}

final readonly class FactoryDto
{
    public function __construct(
        public string $sentByTheFactory,
    ) {}
}

final readonly class EncodedDto
{
    public function __construct(
        public string $encodedInAnArray,
    ) {}
}

final readonly class ParentDto
{
    public function __construct(
        public string $sentByASubclass,
    ) {}
}

final readonly class ReturnedDto
{
    public function __construct(
        public string $returnedByAController,
    ) {}
}

final readonly class HeldDto
{
    public function __construct(
        public string $heldBySerializable,
    ) {}
}

final readonly class KeptDto
{
    public function __construct(
        public string $neverSent,
    ) {}
}

final readonly class Envelope implements JsonSerializable
{
    public function __construct(
        public HeldDto $held,
        public string $leftOut,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['held' => $this->held];
    }
}

final class ParentResponse extends JsonResponse
{
    public function __construct(ParentDto $dto)
    {
        parent::__construct(['data' => $dto]);
    }

    public static function describe(KeptDto $dto): string
    {
        return $dto::class;
    }
}

final class ReportController
{
    /**
     * @return array{report?: ReturnedDto}
     */
    public function returned(): array
    {
        return $this->kept()->read === '' ? [] : ['report' => new ReturnedDto('a')];
    }

    private function kept(): InternalDto
    {
        return new InternalDto('a', 'b');
    }
}

final readonly class InternalDto
{
    public function __construct(
        public string $read,
        public string $unread,
    ) {}
}

final class ReportReader
{
    public function read(): KeptDto
    {
        return new KeptDto('a');
    }

    public function json(KeptDto $dto): void
    {
        var_dump($dto);
    }
}

class Note
{
    public function __construct(KeptDto $dto)
    {
        var_dump($dto);
    }
}

final class LongNote extends Note
{
    public function __construct(KeptDto $dto)
    {
        parent::__construct($dto);
    }
}

function respond(ResponseFactory $responses): void
{
    new JsonResponse(new ReportDto('a', [new ReportLineDto('b')]));
    new JsonResponse(['rows' => [new ListedDto('a')]]);
    new JsonResponse;
    new ParentResponse(new ParentDto('a'));
    new Envelope(new HeldDto('a'), 'b');
    $responses->json(['data' => new FactoryDto('a')]);
    json_encode([new EncodedDto('a')]);
    (new ReportController)->returned();
    (new ReportReader)->json((new ReportReader)->read());
    ParentResponse::describe((new ReportReader)->read());
    new LongNote((new ReportReader)->read());
    $responses->make((new ReportReader)->read());
}
