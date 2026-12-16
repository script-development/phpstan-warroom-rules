<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Http\JsonResponse;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use ScriptDevelopment\PhpstanWarroomRules\Support\NamespacePrefix;

/**
 * Forbids constructing the base `Illuminate\Http\JsonResponse`, or its
 * `response()->json(...)` twin, with an ARRAY payload inside a controller
 * namespace (`controllerNamespacePrefixes`, default `App\Http\Controllers`,
 * matched on the `\` boundary). An array payload names no fields at the type
 * level, so the frontend and every later reader re-derive the shape from the
 * controller body. Response shapes belong to a Resource / ResourceData or a
 * dedicated `JsonResponse` subclass, which name their fields and own their
 * serialization.
 *
 * Doctrine source: ADR-0009 (Unified ResourceData Pattern).
 *
 * Inverse of `ForbidResourceWrappedInJsonResponseRule`, which fires when the
 * payload IS a `JsonResource`. The two share the AST match and the namespace
 * gate, and are disjoint: a `JsonResource` payload is not an array type, so a
 * call site fires at most one of them.
 *
 * Detection is type-aware, because a blanket ban on `new JsonResponse(...)`
 * would flag the compliant DTO / Resource / message-object payloads:
 *
 *   1. `new` of EXACTLY `Illuminate\Http\JsonResponse`, by resolved FQCN and
 *      not `isSuperTypeOf`: subclasses (`NoContentResponse`, a territory's
 *      dedicated responses) are the fix, so they stay out of scope.
 *   2. `->json(...)` on the `response()` helper, matched by AST shape: the
 *      helper's `ResponseFactory` return type is unloaded in stub-only analysis
 *      environments (as with `EnforceCurrentUserAttributeRule`'s `auth()`). The
 *      factory always builds a base `JsonResponse`.
 *
 * The payload is the first argument. It fires only when its resolved type is
 * an array, which catches inline literals and array-typed variables alike
 * (`new JsonResponse($result)`). No argument, `null` (`new JsonResponse(null,
 * 204)`; steering that to `NoContentResponse` is another rule's job), and any
 * other type pass: Resource, DTO, `JsonSerializable`, `Arrayable`, mixed or
 * unknown. Uncertain types stay silent; a false negative is acceptable, a false
 * positive is not (ADR-0021). `JsonResponse::fromJsonString(...)` takes a raw
 * JSON string, not an array, and is left uncovered.
 *
 * The rule finds violations by payload SHAPE, so a one-key ack
 * (`['message' => 'Webhook received']`) fires as surely as a domain shape. That
 * noise is accepted, as in `EnforceAuditModelProtectionsRule`. Two escape
 * hatches were rejected: a key-count threshold lets a genuine single-field
 * resource (`{token: ...}`) through, and an ack-shape allowlist is
 * territory-specific config, which ADR-0021 §No territory-specific exceptions
 * forbids in a rule body. Both classes have the same fix: a shared
 * `MessageResponse` / `ErrorResponse` subclass, or a baseline entry for the
 * acks during rollout. When sizing adoption, count the two classes apart: the
 * raw call-site count overstates the ADR-0009 work.
 *
 * @implements Rule<Node>
 */
final class ForbidInlineArrayJsonResponseInControllersRule implements Rule
{
    private const string JSON_RESPONSE_CLASS = JsonResponse::class;

    /** @var list<string> */
    private array $controllerNamespacePrefixes;

    /**
     * @param list<string> $controllerNamespacePrefixes shared with the other
     *                                                  controller-scoped rules
     */
    public function __construct(
        array $controllerNamespacePrefixes = ['App\Http\Controllers'],
    ) {
        $this->controllerNamespacePrefixes = NamespacePrefix::normalise($controllerNamespacePrefixes);
    }

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = $scope->getNamespace();

        if ($namespace === null || !$this->namespaceIsController($namespace)) {
            return [];
        }

        $payloadArg = $this->matchedPayloadArg($node, $scope);

        if ($payloadArg === null) {
            return [];
        }

        if (!$scope->getType($payloadArg->value)->isArray()->yes()) {
            return [];
        }

        return [$this->buildError($node)];
    }

    private function namespaceIsController(string $namespace): bool
    {
        return NamespacePrefix::containsAny($this->controllerNamespacePrefixes, $namespace);
    }

    /**
     * The payload argument of a `new JsonResponse(...)` or `response()->json(...)`.
     */
    private function matchedPayloadArg(Node $node, Scope $scope): ?Arg
    {
        if ($node instanceof New_) {
            return $this->jsonResponsePayloadArg($node, $scope);
        }

        if ($node instanceof MethodCall) {
            return $this->responseJsonPayloadArg($node);
        }

        return null;
    }

    /**
     * Only a literal class name is inspected.
     */
    private function jsonResponsePayloadArg(New_ $node, Scope $scope): ?Arg
    {
        if (!$node->class instanceof Name) {
            return null;
        }

        if ($scope->resolveName($node->class) !== self::JSON_RESPONSE_CLASS) {
            return null;
        }

        return $this->firstArg($node->getArgs());
    }

    private function responseJsonPayloadArg(MethodCall $node): ?Arg
    {
        if (!$node->name instanceof Identifier || $node->name->toLowerString() !== 'json') {
            return null;
        }

        if (!$node->var instanceof FuncCall || !$node->var->name instanceof Name) {
            return null;
        }

        if ($node->var->name->toString() !== 'response') {
            return null;
        }

        return $this->firstArg($node->getArgs());
    }

    /**
     * @param array<array-key, Arg> $args
     */
    private function firstArg(array $args): ?Arg
    {
        return $args[0] ?? null;
    }

    private function buildError(Node $node): IdentifierRuleError
    {
        return RuleErrorBuilder::message(
            'Controllers must not construct JsonResponse with an array payload — '
            . 'return a Resource/ResourceData or a dedicated JsonResponse subclass (ADR-0009).',
        )
            ->identifier('forbidInlineArrayJsonResponseInControllers.arrayPayload')
            ->line($node->getStartLine())
            ->build();
    }
}
