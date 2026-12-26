<?php

declare(strict_types = 1);

/**
 * Analysis anchors for FQCNs this package deliberately does NOT depend on.
 *
 * WR-0854. Six rules carry a `Foo::class` constant naming a Laravel or Symfony
 * class that exists only in a CONSUMER's tree — `illuminate/http` and
 * `symfony/http-kernel` are in neither `require` nor `require-dev`, and adding
 * them is not an option: `tests/Fixtures/*` hand-declares the same FQCNs and a
 * second declaration in one autoload map is a fatal collision. Without a
 * declaration PHPStan reports `class.notFound` on every one of them the moment
 * the dev autoloader (which classmaps those fixtures) is out of the picture —
 * i.e. on the tree consumers actually install.
 *
 * These declarations are read by `phpstan.neon.dist` ONLY. `extension.neon` is
 * what consumers include, so nothing here reaches a consumer's analysis and
 * nothing here is autoloadable at runtime (the file sits outside every
 * autoload path). Bodies are empty on purpose: `src/` only ever takes the name,
 * never calls a member, and an empty body keeps that honest — a rule that
 * starts calling a method on one of these gets an error rather than a stub's
 * blessing.
 *
 * The CI leg `check-production-tree` is what makes this real: it installs
 * production dependencies only and analyses, so a seventh anchor added without
 * a declaration here fails the merge gate.
 */

namespace Illuminate\Http;

class Request {}

class JsonResponse {}

namespace Illuminate\Http\Client;

class Factory {}

namespace Illuminate\Http\Resources\Json;

class JsonResource {}

namespace Illuminate\Foundation\Http;

class FormRequest {}

namespace Symfony\Component\HttpKernel\Exception;

interface HttpExceptionInterface {}

namespace Illuminate\Validation;

// `ForbidValidationExceptionInActionsRule` names it; `illuminate/validation` is not a dependency either.
class ValidationException {}

namespace Illuminate\Session;

// `Support\FacadeServices` names it; `illuminate/session` is not a dependency either.
class SessionManager {}

namespace Pest;

// `ForbidNegatedMultiValueExpectationRule` names it; `pestphp/pest` is not a dependency either.
final class Expectation {}

namespace Pest\Expectations;

// `ForbidNegatedMultiValueExpectationRule` names it, as above.
final class OppositeExpectation {}

namespace Pest\Mixins;

// `ForbidNegatedMultiValueExpectationRule` names it, as above.
final class Expectation {}

namespace Illuminate\Database\Eloquent\Attributes;

// `ForbidArrayFillableModelRule` names them; `illuminate/database` 12 has none of the three.
class Fillable {}

class Guarded {}

class Unguarded {}

namespace Illuminate\Routing;

// `DeadCode\RouteAbilityUsageProvider` names it; `illuminate/routing` is not a dependency either.
class Route {}

namespace Illuminate\Console;

// `ForbidDeadCommandParametersRule` and its collectors name it; `illuminate/console` is not a dependency either.
class Command {}

namespace Illuminate\Console\Attributes;

// `ForbidDeadCommandParametersRule` names it, as above.
final class Signature {}

namespace Illuminate\Routing;

// `DeadCode\RouteActionUsageProvider` names it; `illuminate/routing` is not a dependency either.
class RouteRegistrar {}

namespace Illuminate\Broadcasting\Broadcasters;

// `DeadCode\RouteActionUsageProvider` names it, as above.
abstract class Broadcaster {}

namespace Symfony\Component\HttpFoundation;

// `DeadCode\JsonPayloadUsageProvider` names it; `symfony/http-foundation` is not a dependency either.
class JsonResponse {}

namespace OwenIt\Auditing\Contracts;

// `DeadCode\ConventionPropertyUsageProvider` names it; `owen-it/laravel-auditing` is not a dependency either.
interface Auditable {}

namespace PHPUnit\Framework\Attributes;

// `ForbidBlindAssertNothingSentRule` names it; `phpunit/phpunit` is a dev dependency only.
final class Test {}
