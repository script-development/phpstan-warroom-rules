<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use ScriptDevelopment\PhpstanWarroomRules\Support\ClassName;
use ScriptDevelopment\PhpstanWarroomRules\Support\FacadeServices;
use ScriptDevelopment\PhpstanWarroomRules\Support\NamespacePrefix;

use function sprintf;

/**
 * Flags Request::user() / Auth::user() / auth()->user() calls inside controller methods,
 * and `user()` on the Auth facade's service injected in its place.
 * Use the #[\Illuminate\Container\Attributes\CurrentUser] container attribute on the
 * method parameter instead — eliminates the nullable-then-assert dance.
 *
 * Scoped to classes whose namespace is under one of the configured
 * `controllerNamespacePrefixes` (default `['App\Http\Controllers']`); a
 * consumer with controllers elsewhere adds its prefix in `phpstan.neon`.
 * Controllers are found by namespace because consumer controllers are
 * base-less `final` classes, so an ancestry walk catches nothing. FormRequest
 * (`App\Http\Requests`) is excluded by design: container-attribute injection
 * does not apply to its `rules()` / `toDto()` / `authorize()` calls.
 * Middleware, services, Actions, jobs and console commands are out of scope
 * too: each has its own resolution path (constructor DI for Actions, the
 * authenticated payload threaded into jobs).
 *
 * Detection (four call shapes branch in `processNode`):
 *   1. `MethodCall` — receiver type is a (subtype of) `Illuminate\Http\Request`
 *      and method name is `user`.
 *   2. `MethodCall` — receiver is a `FuncCall` to `auth()` and method name is
 *      `user`. AST-shape match (the helper has no class to type-check against
 *      in a stub-only fixture environment).
 *   3. `StaticCall` — class name resolves to `Illuminate\Support\Facades\Auth`
 *      and method name is `user`. FQCN comparison via `$scope->resolveName()`
 *      handles aliased imports.
 *   4. `MethodCall` — receiver type is the Auth facade's service (`AuthManager`
 *      and the other `Contracts\Auth\Factory` implementations, or a `Guard`)
 *      and method name is `user`. A receiver that is itself a call
 *      (`$this->auth->guard('api')->user()`) stays out, as
 *      `Auth::guard('api')->user()` does.
 *
 * `getNodeType()` returns `CallLike::class` so one registration sees both
 * `MethodCall` and `StaticCall`.
 *
 * Doctrine source: war-room §Architectural Principles — Explicit over implicit.
 *
 * @implements Rule<CallLike>
 */
final class EnforceCurrentUserAttributeRule implements Rule
{
    private const string TARGET_METHOD = 'user';

    private const string REQUEST_FQCN = Request::class;

    private const string AUTH_FACADE_FQCN = Auth::class;

    /** @var list<string> */
    private array $controllerNamespacePrefixes;

    /**
     * @param list<string> $controllerNamespacePrefixes
     */
    public function __construct(
        array $controllerNamespacePrefixes = ['App\Http\Controllers'],
    ) {
        $this->controllerNamespacePrefixes = NamespacePrefix::normalise($controllerNamespacePrefixes);
    }

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$this->insideControllerMethod($scope)) {
            return [];
        }

        if ($node instanceof MethodCall) {
            return $this->processMethodCall($node, $scope);
        }

        if ($node instanceof StaticCall) {
            return $this->processStaticCall($node, $scope);
        }

        return [];
    }

    private function insideControllerMethod(Scope $scope): bool
    {
        $namespace = $scope->getNamespace();

        if ($namespace === null) {
            return false;
        }

        return NamespacePrefix::containsAny($this->controllerNamespacePrefixes, $namespace);
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processMethodCall(MethodCall $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier || $node->name->toLowerString() !== self::TARGET_METHOD) {
            return [];
        }

        // Shape 1: $request->user() — receiver type is Illuminate\Http\Request
        if ($this->receiverIsRequest($node, $scope)) {
            return [$this->buildError('$request->user()')];
        }

        // Shape 2: auth()->user() — receiver is FuncCall('auth')
        if ($this->receiverIsAuthHelper($node)) {
            return [$this->buildError('auth()->user()')];
        }

        // Shape 4: $this->auth->user() — receiver is the injected Auth service
        if (!$node->var instanceof CallLike && FacadeServices::serves(self::AUTH_FACADE_FQCN, $scope->getType($node->var))) {
            return [$this->buildError(new Standard()->prettyPrintExpr($node))];
        }

        return [];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processStaticCall(StaticCall $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier || $node->name->toLowerString() !== self::TARGET_METHOD) {
            return [];
        }

        if (!$node->class instanceof Name) {
            return [];
        }

        if (!ClassName::is($scope->resolveName($node->class), self::AUTH_FACADE_FQCN)) {
            return [];
        }

        return [$this->buildError('Auth::user()')];
    }

    private function receiverIsRequest(MethodCall $node, Scope $scope): bool
    {
        $receiverType = $scope->getType($node->var);
        $requestType = new ObjectType(self::REQUEST_FQCN);

        return $requestType->isSuperTypeOf($receiverType)->yes();
    }

    /**
     * AST-shape gate for shape 2: the receiver is a `FuncCall` to `auth()`.
     * No type-based check because the `auth()` helper's return type
     * (AuthManager / Guard) is not loaded in stub-only fixture environments;
     * the AST shape is unambiguous on its own.
     */
    private function receiverIsAuthHelper(MethodCall $node): bool
    {
        if (!$node->var instanceof FuncCall) {
            return false;
        }

        if (!$node->var->name instanceof Name) {
            return false;
        }

        return $node->var->name->toLowerString() === 'auth' && $node->var->args === [];
    }

    private function buildError(string $callShape): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf(
            'Authenticated-user resolution in controller methods uses the #[CurrentUser] container attribute. '
            . 'Add `#[\Illuminate\Container\Attributes\CurrentUser] User $user` to the method signature instead of calling %s inside the body.',
            $callShape,
        ))
            ->identifier('enforceCurrentUserAttribute.useAttributeInsteadOfRequestUser')
            ->build();
    }
}
