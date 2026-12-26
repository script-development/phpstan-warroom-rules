# phpstan-warroom-rules

[![Packagist Version](https://img.shields.io/packagist/v/script-development/phpstan-warroom-rules.svg)](https://packagist.org/packages/script-development/phpstan-warroom-rules)
[![PHP Version](https://img.shields.io/packagist/dependency-v/script-development/phpstan-warroom-rules/php.svg)](https://packagist.org/packages/script-development/phpstan-warroom-rules)
[![CI](https://github.com/script-development/phpstan-warroom-rules/actions/workflows/ci.yml/badge.svg)](https://github.com/script-development/phpstan-warroom-rules/actions/workflows/ci.yml)
[![License](https://img.shields.io/packagist/l/script-development/phpstan-warroom-rules.svg)](LICENSE)

Canonical PHPStan rules enforcing war-room doctrine across `script-development` Laravel territories.

Distributed via Composer as `script-development/phpstan-warroom-rules`. Doctrine source is [ADR-0021](https://adrs.script.nl/decisions/phpstan-rules-package).

## Why

Several doctrine claims need static-analysis enforcement that out-of-the-box PHPStan + Larastan cannot provide:

- Multi-write Actions must wrap operations in a database transaction.
- Audit log records are append-only.
- The `abort()` family of helpers is forbidden in favor of an explicit exception — an HTTP exception in the HTTP layer, a domain exception inside an Action.
- Action constructors inject `ConnectionInterface`, never `DatabaseManager`.

Those four were the first rules, written inside one territory's own codebase. The set has since grown to the rules indexed below, each promoted here from a territory-local architecture test or code review, so every consuming territory gets the same enforcement on `composer require`.

## Installation

```bash
composer require --dev script-development/phpstan-warroom-rules
```

The package ships with `phpstan/extension-installer` metadata. If you have the installer, the extension is auto-loaded. Otherwise, add it to your `phpstan.neon`:

```neon
includes:
    - vendor/script-development/phpstan-warroom-rules/extension.neon
```

## Rules

| Rule | Identifier | Forbids / requires |
|---|---|---|
| `EnforceActionResultDtoRule` | `enforceActionResultDto.arrayReturnFromExecute` | An Action's `execute()` declares no `array` / `iterable` return type; a compound result is a Result DTO. |
| `EnforceActionTransactionsRule` | `enforceActionTransactions.missingTransaction` | An Action's `execute()` with two or more writes wraps them in `transaction()`. |
| `ForbidDatabaseManagerInActionsRule` | `forbidDatabaseManager.inAction` | Action constructors inject `ConnectionInterface`, never `DatabaseManager`. |
| `ForbidAbortHelperRule` | `forbidAbortHelper.abortUsed` | No `abort()` / `abort_if()` / `abort_unless()`; throw an explicit exception. |
| `ForbidHttpExceptionInActionsRule` | `forbidHttpExceptionInActions.httpExceptionInAction` | Actions throw no Symfony `HttpException`-family exception. |
| `ForbidValidationExceptionInActionsRule` | `forbidValidationExceptionInActions.validationExceptionInAction` | Actions neither create nor throw `ValidationException`; a refusal is a named domain exception. |
| `LogRule` | `logRule.logModification` | No update, delete or destroy call on a class whose name contains "log", unless a keyed method marker sanctions it. |
| `LogBuilderTruncateRule` | `logRule.logModification` | No `truncate()`, `delete()`, `update()`, `upsert()` or `forceDelete()` on a query whose `table()` names a log table, unless a keyed method marker sanctions it. |
| `EnforceAuditSnapshotOnRetryRule` | `enforceAuditSnapshotOnRetry.firstStatementMustResetState` | An Action or audit logger writing entity audit rows resets the model's state as the first statement of its `transaction()` closure. |
| `EnforceAuditTransactionScopeRule` | `enforceAuditTransactionScope.nonTransactionalMutationInClosure` | No non-transactional side effect (auth, session, cache, queue, mail, …) inside an Action's `transaction()` closure. |
| `ForbidEloquentMutationInControllersRule` | `forbidEloquentMutationInControllers.eloquentMutationInController` | Controllers call no Eloquent persistence API; an Action does. |
| `ForbidResourceWrappedInJsonResponseRule` | `forbidResourceWrappedInJsonResponse.resourceWrapped` | Controllers return a `JsonResource` directly, never wrapped in a JSON response. |
| `ForbidInlineArrayJsonResponseInControllersRule` | `forbidInlineArrayJsonResponseInControllers.arrayPayload` | Controllers build no base `JsonResponse` from an inline array. |
| `ForbidRawExceptionMessageInResponseRule` | `forbidRawExceptionMessageInResponse.rawMessageInResponse` | A raw exception message never reaches a client-facing response sink. |
| `ForbidSentinelFallbackOnNarrowingHelperRule` | `forbidSentinelFallbackOnNarrowingHelper.sentinelFallback` | No literal fallback (`?? ''`, `?? 0`, …) on a helper whose `null` means "unreadable input". |
| `EnforceResourceDataValidatorOptInRule` | `enforceResourceDataValidatorOptIn.missingValidatorCall` | A `ResourceData` declaring `EAGER_LOAD` / `EAGER_LOAD_COUNT` / `EAGER_LOAD_SUM` calls `validateRelationsLoaded()`. |
| `ForbidRelationLoadInResourceDataRule` | `forbidRelationLoadInResourceData.loadsOwnRelation` | A `ResourceData` never loads relations itself; its caller does. |
| `EnforceFormRequestToDtoRule` | `enforceFormRequestToDto.missingToDtoMethod` | Every concrete FormRequest defines `toDto()` or `toDtos()`. |
| `EnforceCurrentUserAttributeRule` | `enforceCurrentUserAttribute.useAttributeInsteadOfRequestUser` | Controllers take the user through `#[CurrentUser]`, not `Request::user()` / `Auth::user()` / `auth()->user()`. |
| `EnforceAuditModelProtectionsRule` | `enforceAuditModelProtections.*` (three) | Audit models use neither `HasFactory` nor `SoftDeletes`, and disable `updated_at`. |
| `ForbidUntimedHttpClientRule` | `forbidUntimedHttpClient.missingTimeout` | Every Laravel HTTP-client request sets an explicit timeout. |
| `ForbidCredentialCastBypassRule` | `forbidCredentialCastBypass.*` (four) | No query-builder write to a `hashed` / `encrypted` cast column, where the cast never runs. |
| `ForbidCredentialDerivedCacheKeyRule` | `forbidCredentialDerivedCacheKey.*` (two) | No cache key derived from an encrypted attribute; key by the entity's id. |
| `ForbidAdHocDateParsingRule` | `forbidAdHocDateParsing.stringParsedOutsideBoundary` | A string becomes a date only inside the configured boundary namespaces. |
| `ForbidSwallowedBroadExceptionRule` | `forbidSwallowedBroadException.swallowed` | A `catch` of `Throwable` / `Exception` / `Error` rethrows, always calls something typed `never`, reports, or reads the exception it caught. |
| `ForbidPlaceholderBodyRule` | `forbidPlaceholderBody.elidedCode` / `.notImplemented` | No `// ... existing code ...` comment and no body that only throws "not implemented". |
| `ForbidMixedConfigInjectionRule` | `forbidMixedConfigInjection.untypedConfigParameter` | A `#[Config]`-injected parameter declares the config value's real type, never `mixed` or no type. |
| `ForbidNegatedMultiValueExpectationRule` | `forbidNegatedMultiValueExpectation.*` (two) | A negated Pest `toContain()` / `toContainEqual()` takes one value, a negated `toHaveProperties()` one name, and a negated `toHaveKey()` / `toHaveProperty()` no value. |
| `ForbidBlindAssertNothingSentRule` | `forbidBlindAssertNothingSent.*` (three) | A test that asserts `Http::assertNothingSent()` holds a plain `Http::fake()`, after its patterned fakes and before the code it tests. |
| `ForbidArrayFillableModelRule` | `forbidArrayFillableModel.massAssignmentDeclared` | A model declares no `$fillable` / `$guarded` and no `#[Fillable]` / `#[Guarded]` / `#[Unguarded]`; every field is set by name. |
| `ForbidPreviousExceptionChainRule` | `forbidPreviousExceptionChain.chained` | A class marked `@no-previous-chain` constructs no exception with a `$previous` Throwable. |
| `ForbidDeadCommandParametersRule` | `forbidDeadCommandParameters.neverRegistered` | A console command with a signature declares its options and arguments in the signature, or registers its `getOptions()` / `getArguments()` itself. |

### Rule details

| Rule | Identifier | Detects | Forbids / Requires |
|---|---|---|---|
| `EnforceActionResultDtoRule` | `enforceActionResultDto.arrayReturnFromExecute` | The `execute()` method of `App\Actions\*` classes (namespace prefix) | Declaring an `array` native return type (bare `array`, `?array`, a union/intersection member `array|SomeResultDto`, or `iterable` in any of those forms) on `execute()` is an error — a compound result is a struct that should be a Result DTO. Everything else passes: Result-DTO classes, `void`, models, `Collection`, scalars, `bool`, or no declared type. **Signature-only** — a phpdoc-only `@return array{...}` on an untyped `execute()` is a deliberate miss (every consumer enforces native return types via its own tooling). **No `list<T>` carve-out** (`list<string>` is spelled `array` natively and converts all the same). Only the `execute()` method is inspected; private array-returning helpers are silent. Doctrine: ADR-0020 (Input/Result DTO Split by Usage Direction) + ADR-0011 (Action Class Architecture). Seed: kendo PR #1653. |
| `EnforceActionTransactionsRule` | `enforceActionTransactions.missingTransaction` | Action `execute()` methods | If ≥2 write operations appear without `->transaction()`, error, unless `execute()` opens by throwing outside a transaction. See below. |
| `ForbidDatabaseManagerInActionsRule` | `forbidDatabaseManager.inAction` | Action constructors | Constructor parameter typed `DatabaseManager` is an error. Inject `ConnectionInterface` instead. |
| `ForbidAbortHelperRule` | `forbidAbortHelper.abortUsed` | Function calls | `abort()`, `abort_if()`, `abort_unless()` are errors. Outside `App\Actions\*` the message prescribes an explicit `HttpException` subclass; inside it, a domain exception the exception renderer maps to a status, because `ForbidHttpExceptionInActionsRule` forbids the HTTP exception there. |
| `ForbidHttpExceptionInActionsRule` | `forbidHttpExceptionInActions.httpExceptionInAction` | `throw` statements inside `App\Actions\*` classes (namespace prefix, incl. sub-namespaces) | Throwing a `Symfony\Component\HttpKernel\Exception\HttpException`-family exception (`HttpException` + every subclass — `NotFoundHttpException`, `AccessDeniedHttpException`, `UnprocessableEntityHttpException`, …) from an Action is an error. Type-aware: the thrown expression's type, or one member of it when it is a union, must be a subtype of `Symfony\Component\HttpKernel\Exception\HttpExceptionInterface` (catches subclasses, fully-qualified throws, and typed-value throws an import-checking arch test would miss). HTTP status concerns belong to the HTTP layer — put a uniqueness rule in the FormRequest, or throw a custom domain exception the renderer maps to a status. `Illuminate\Validation\ValidationException` is **out of scope** (not a Symfony `HttpException`); `ForbidValidationExceptionInActionsRule` reports it. Type-aware sibling of `ForbidAbortHelperRule`. Doctrine: war-room §Architectural Principles — Explicit over implicit (#1) + Form Request → DTO → Action pipeline (#3). |
| `ForbidValidationExceptionInActionsRule` | `forbidValidationExceptionInActions.validationExceptionInAction` | `new`, `withMessages()` and `throw` inside `App\Actions\*` classes (namespace prefix, incl. sub-namespaces) | Creating or throwing an `Illuminate\Validation\ValidationException`, or any subclass, in an Action is an error: `new ValidationException(...)` and `ValidationException::withMessages(...)` wherever they stand, and a `throw` of any other expression typed `ValidationException` (a typed variable, a rethrow from a `catch`, a subclass's named constructor, a union with a `ValidationException` member). Matched by type, so an aliased import and a fully-qualified name count. The exception belongs to the FormRequest; an Action refuses with a named domain exception that holds its reason and renders its own response. Known limit: a guard or helper class the Action calls that throws it, and the framework's `validate()` calls, are not reported, and neither is a static call whose class or method name is an expression. Third of three with `ForbidAbortHelperRule` and `ForbidHttpExceptionInActionsRule`. Doctrine: war-room §Architectural Principles — Explicit over implicit (#1) + Form Request → DTO → Action pipeline (#3). |
| `LogRule` | `logRule.logModification` | Instance `update()` / `delete()` / `forceDelete()` / `forceDeleteQuietly()` and static `destroy()` / `forceDestroy()` calls | If the receiver type's class name contains `"Log"` or `"logs"` (case-insensitive), error, unless the enclosing method carries a keyed `@audit-retention-prune` (deletes and destroys) or `@audit-anonymisation` (`update()`) marker. |
| `LogBuilderTruncateRule` | `logRule.logModification` | `Builder->truncate()`, `delete()`, `update()`, `upsert()` and `forceDelete()` calls | If the fluent chain's most recent `table()` call targets a Log-named table (string-literal argument matching `"log"` / `"logs"`, case-insensitive), error, unless the enclosing method carries a keyed `@audit-retention-prune` (`delete()`, `forceDelete()`) or `@audit-anonymisation` (`update()`, `upsert()`) marker; `truncate()` is never exempt. Sibling rule to `LogRule`; shares the `logRule.logModification` identifier so a single `ignoreErrors` entry covers both. Eloquent `from()` chains and Model-`$table`-property-driven tables are acceptable misses. Doctrine: ADR-0001 §Append-only. |
| `EnforceAuditSnapshotOnRetryRule` | `enforceAuditSnapshotOnRetry.firstStatementMustResetState` | `App\Actions\*` and `App\Audit\*` classes whose constructor injects an entity audit logger, or a class whose own constructor injects one (one hop, not further); under `App\Audit\*`, an entity audit logger's own transactions too | The first statement inside `$connection->transaction(...)` must reset the model's in-memory state (`$model->refresh()`, fresh fetch, or fresh instantiation). Doctrine: ADR-0001 §Snapshot-on-Retry Safety. |
| `EnforceAuditTransactionScopeRule` | `enforceAuditTransactionScope.nonTransactionalMutationInClosure` | `App\Actions\*` whose `execute()` calls `transaction(...)` with a literal closure | Mutating `StatefulGuard` / `Session` / `Cache` / `Bus` / `Queue` / `Mailer` / `Notification` / `Broadcaster` / `Filesystem` state (or their `Illuminate\Support\Facades\*` counterparts, or the service such a facade resolves to injected in its place: `AuthManager`, `CacheManager`, `SessionManager`, …) inside the closure is an error. Reads (`Auth::user()`, `Session::get()`, `Cache::get()`) are permitted. Doctrine: ADR-0029 (Audit Row Durability Contract) §Decision rule 3. |
| `ForbidEloquentMutationInControllersRule` | `forbidEloquentMutationInControllers.eloquentMutationInController` | `App\Http\Controllers\*` (including sub-namespaces; configurable via `controllerNamespacePrefixes`) | Calling Eloquent persistence APIs (`save`, `update`, `delete`, `create`, `destroy`, `forceDelete`, `forceFill`, `push`, `restore`, `touch`, and their `*OrFail` / `*Quietly` / `*OrCreate` variants — 24-method blocklist) on `Illuminate\Database\Eloquent\Model` subclasses or `Illuminate\Database\Eloquent\Builder` chains is an error. Reads (`find`, `where`, `get`, `first`, `paginate`, `pluck`, `count`, `exists`, `query`) are permitted. Delegate mutations to an Action. Doctrine: ADR-0011 (Action Class Architecture) + ADR-0019 (Explicit Model Hydration). |
| `ForbidResourceWrappedInJsonResponseRule` | `forbidResourceWrappedInJsonResponse.resourceWrapped` | `response()->json(...)` (the helper `FuncCall` receiver, matched by AST shape) and `new Illuminate\Http\JsonResponse(...)` in any code whose NAMESPACE starts with a `controllerNamespacePrefixes` entry (default `App\Http\Controllers`) — the scope is the namespace, not the enclosing class, so a namespaced helper function there is in scope too — when the FIRST argument's resolved type is a subtype of `Illuminate\Http\Resources\Json\JsonResource` | Wrapping a `JsonResource` in an explicit JSON response is an error — a resource is already `Responsable`, so the wrap double-wraps the payload and discards the resource's own response shaping; return the resource directly (`return XxxResource::fromModel($model);`). **Type-aware, deliberately:** a plain array / DTO / scalar / message envelope and `response()->json(null, 204)` are silent, and a resource nested under a named key (`response()->json(['registrations' => Resource::collect(...)])`) is a deliberate envelope whose first argument is an `array`, so it stays silent by design. Doctrine: war-room §Explicit over implicit (#1) + ADR-0009 (resources own their own serialization). Shares `controllerNamespacePrefixes` with `ForbidEloquentMutationInControllersRule` and `EnforceCurrentUserAttributeRule`. |
| `ForbidInlineArrayJsonResponseInControllersRule` | `forbidInlineArrayJsonResponseInControllers.arrayPayload` | `App\Http\Controllers\*` (including sub-namespaces; configurable via `controllerNamespacePrefixes`) | Constructing the base `Illuminate\Http\JsonResponse` — exact-FQCN, **NOT subclasses** — or its `response()->json(...)` factory twin with an **array** payload is an error. Type-aware: fires when the first argument's resolved type `isArray()->yes()`, catching both inline literals (`new JsonResponse(['enabled' => …])`) and array-typed variables (`new JsonResponse($result)` — the same violation laundered through a variable). Passes on Resource / DTO / `JsonSerializable` / mixed / unknown payloads, `null` (`new JsonResponse(null, 204)`), no-args, and any JsonResponse **subclass** (`NoContentResponse`, … — the compliant fix; matching by supertype would criminalize it). Response shapes belong to a Resource/ResourceData or a dedicated JsonResponse subclass. Deliberate miss: `JsonResponse::fromJsonString(...)`. Sibling/inverse of `ForbidResourceWrappedInJsonResponseRule` (same JsonResponse × payload boundary, opposite direction — that rule fires on a Resource payload, this one on an array). Doctrine: ADR-0009 (Unified ResourceData Pattern). Seed: kendo PR #1653. |
| `ForbidRawExceptionMessageInResponseRule` | `forbidRawExceptionMessageInResponse.rawMessageInResponse` | Calls to a configured client-facing response sink (default `Laravel\Mcp\Response::error`; add more via `rawExceptionMessageSinks`) | Passing a raw `Throwable::getMessage()` — directly or via string concat (`'x: ' . $e->getMessage()`) — or the `Throwable` itself into a response sink is an error: it leaks internal detail (stack traces, SQL, file paths) to the API client. Log the raw message server-side (`Log::` / `report()`) and return a stable, app-authored message. **Type-aware:** only a `getMessage()` on an actual `\Throwable` receiver fires (`$validator->getMessage()` is silent). **Never flags** server-side logging — `Log::` / `logger()->` / PSR `LoggerInterface` log-level calls and `report()` are the remediation, not the leak. Exempt a proven-safe app-authored message per exception CLASS via `safeMessageExceptionClasses` (arch-test-pinned; message only — the Throwable itself still fires) or per call site with a `// @leak-safe: <rationale>` comment on/above the sink line. Doctrine: war-room §Explicit over implicit (#1); information-disclosure hardening. |
| `ForbidSentinelFallbackOnNarrowingHelperRule` | `forbidSentinelFallbackOnNarrowingHelper.sentinelFallback` | `??` / short-`?:` fallbacks whose left side is a **narrowing helper** call — a first-party method / static method / function (namespace prefix, default `App\`, configurable via `narrowingHelperNamespacePrefixes`) that takes at least one **required** `mixed` (or untyped) parameter and returns a nullable scalar (`?string`, `?int`, `?float`, `?bool`, `string\|int\|null`) | Following such a call with a **literal sentinel** (`?? ''`, `?? 0`, `?: 'unknown'`, `?? false`, `?? []`, `?? Foo::BAR`, `?? SOME_APP_DEFAULT`) is an error: `null` means "this input was unreadable", and the sentinel converts that failure into a plausible value that then gets persisted or unlocks a branch. Skip the write, fail closed, or handle `null` explicitly. **`?? null` is never flagged** — it preserves the failure signal — and neither is a constant whose value is `null` (`?? null` by name). Nor is `?? false` in a function whose declared return can be `false` but never `true`: there `false` is the function's typed refusal. Shape-keyed, not a helper-name list; a helper whose null only means absent is exempted by name in `narrowingHelperNullMeansAbsent`; a union receiver is checked per class branch and fires when any branch is a narrowing helper; the return-type check runs on the PHPStan Type API (`TypeCombinator::containsNull` + a per-member scalar probe), never on type-name strings. Vendor/builtin callees (`filter_var(...) ?? ''`), coalesces on properties/array offsets, helpers with no required `mixed` parameter (a lookup's optional `mixed $default = null` is the caller's own default, not external data), and non-nullable or non-scalar returns are all silent. A **non-literal** fallback (variable, call) is a deliberate miss (the false-positive-rich half of the shape), as is the long ternary (an explicit null test IS the remediation). Residual FP: a helper with a required `mixed` key plus a default parameter still fires, and so does a default for an input validation already made absent-or-valid — inline-ignore the identifier. Doctrine: war-room §Explicit over implicit; fail-closed data integrity. Seed: tc-api PR #360 (`?? ''` seeding `['']` that unlocked a `forceDelete()` wipe, empty-string gender; the `now()`-as-date-of-birth bug in the same PR motivated the rule but is out of scope — no literal sentinel, the `null` is swallowed by a downstream sink). |
| `EnforceResourceDataValidatorOptInRule` | `enforceResourceDataValidatorOptIn.missingValidatorCall` | Classes extending `App\Http\Resources\ResourceData` | If the class declares a non-empty `EAGER_LOAD` / `EAGER_LOAD_COUNT` / `EAGER_LOAD_SUM` constant but never calls `validateRelationsLoaded()` in any method, and no ancestor up to the base calls it in a final `from()`, error. |
| `ForbidRelationLoadInResourceDataRule` | `forbidRelationLoadInResourceData.loadsOwnRelation` | Method calls inside classes extending `App\Http\Resources\ResourceData` (the same `resourceDataBaseClass`; the base itself is not read) | Calling one of Eloquent's loading methods (`load()`, `loadMissing()`, `loadCount()`, `loadSum()`, `loadMorph()` and the rest of the `load*()` family) on a model or an Eloquent collection is an error: on `$this`'s model, on a relation read from it, or on a collection built in the class. `loadMissing()` counts too: it does nothing when the caller did its job, and runs a query per row when it did not. Matched by receiver type, so a `load()` on any other class, and reading a loaded relation, never fire. The caller loads what `EAGER_LOAD` lists; the resource only reads it. Doctrine: ADR-0009, amendment of 2026-07-03. |
| `EnforceFormRequestToDtoRule` | `enforceFormRequestToDto.missingToDtoMethod` | Concrete classes extending `Illuminate\Foundation\Http\FormRequest` | If the class neither declares nor inherits a `toDto()` or `toDtos()` method, error. Abstract intermediates (`BaseFormRequest`) are exempt. Hand Actions a typed DTO, not `$request->validated()` arrays. Doctrine: ADR-0012 (FormRequest → DTO Flow). |
| `EnforceCurrentUserAttributeRule` | `enforceCurrentUserAttribute.useAttributeInsteadOfRequestUser` | `Request::user()` / `Auth::user()` / `auth()->user()` calls, and `user()` on the Auth service injected in their place (`AuthManager`, a `Guard`; not one reached through a call such as `->guard('api')`), inside `App\Http\Controllers\*` classes (namespace prefix, incl. sub-namespaces; configurable via `controllerNamespacePrefixes`) | Use `#[\Illuminate\Container\Attributes\CurrentUser] User $user` on the method parameter. Scope is decided by namespace, not class ancestry — a base-less `final` controller in `App\Http\Controllers` fires; FormRequests (`App\Http\Requests`), middleware (`App\Http\Middleware`), services, Actions (`App\Actions`), jobs, and console commands are silent because their namespaces do not start with the controller prefix (container-attribute injection does not apply to FormRequest methods regardless). |
| `EnforceAuditModelProtectionsRule` | `enforceAuditModelProtections.hasFactoryForbidden` / `.softDeletesForbidden` / `.updatedAtNotDisabled` | Eloquent models recognised as audit records by SHAPE — short name ends with a configured suffix (default `AuditLog`) OR FQCN sits under a configured namespace (default `App\Models\Audit`) | Three append-only protections, each firing independently: using `HasFactory` (a factory is a direct-insert path bypassing the hash-chained writer), using `SoftDeletes` (audit rows are never removed), or not disabling `updated_at` (an audit row is written once and never mutated — declare `public const UPDATED_AT = null;`) is an error. Discovery is by pattern, never a hand-maintained class list — a denylist inversion, so a newly-added audit model cannot escape the protections by omission. Abstract intermediates are exempt (their concrete leaves carry inherited violations). Non-model classes named `*AuditLog` are excluded by the Eloquent `Model` type gate. Doctrine: ADR-0001 §Append-only. |
| `ForbidUntimedHttpClientRule` | `forbidUntimedHttpClient.missingTimeout` | A fluent Laravel HTTP-client chain that reaches a terminal send verb (`get` / `post` / `put` / `patch` / `delete` / `head` / `send`) from either entry point — the `Illuminate\Support\Facades\Http` facade or an injected `Illuminate\Http\Client\Factory` (anchored by TYPE, so the property alias is irrelevant) — with the whole chain visible in one expression; a chained dynamic verb (`->{$method}(...)`) counts as a send unless its type names only other methods | Sending without an explicit request timeout is an error: the chain must carry `->timeout(...)`, or a `->withOptions(...)` or `send($method, $url, $options)` whose options type provably carries a `'timeout'` key (TYPE-aware — a variable holding a literal array is seen through). `connectTimeout()` alone is NOT sufficient (it bounds the handshake, not the response). **Conservative by design — declines rather than guessing:** split chains (`$req = $this->http->timeout(5); $req->get(...)`, or a `PendingRequest`-typed root, since the timeout may have been set upstream), `withOptions($computed)` whose type is not a constant array, chain members outside the known `PendingRequest` builder surface (`Macroable` extensions such as `Http::github()`, `when()` / `unless()`), raw `GuzzleHttp\Client` construction, vendor SDKs, and DI-bound pre-timed clients. No parameters. The AST-aware successor to the per-territory `ExternalHttpTimeoutTest` named-list Pest tests, which detect wrong-shape on enrolled classes but are blind to OMISSION. Doctrine: war-room §Architectural Principles #8 (explicit timeouts on external HTTP calls). Seed: war-room enforcement queue #58. |
| `ForbidCredentialCastBypassRule` | `forbidCredentialCastBypass.castBypassedByBuilderWrite` | Write calls (`update`, `insert`, `insertOrIgnore`, `insertGetId`, `upsert`, `updateOrInsert`, `updateFrom`, `insertOrIgnoreReturning`, `incrementOrCreate`, and the increment family loud and quiet) whose receiver is an `Illuminate\Database\Eloquent\Builder`, `Illuminate\Database\Query\Builder`, or `Illuminate\Database\Eloquent\Relations\Relation` | Naming a column that carries a `hashed`, `encrypted` or `encrypted:*` cast, or an encrypting class cast (`AsEncryptedArrayObject`, `AsEncryptedCollection`), as a key in the write payload is an error. Casts fire on the MODEL path only; a builder write delegates to `toBase()->update()` and ships the raw value to SQL — no hash, no encryption, no exception, and a green test suite. The model path is **structurally** silent (a `Model` receiver never matches), and so are the builder methods that route through a model (`create`, `updateOrCreate`, `firstOrCreate`, `createOrFirst`) — they are the remediation. The increment family is included because `Query\Builder::incrementEach()` is literally `update(array_merge($columns, $extra))` — its extra payload is an ordinary uncast write — and for that family a **`Model` receiver is in scope too**: `Model::__call()` re-exposes the protected increment methods, and `Model::incrementOrDecrement()` casts the in-memory attribute via `forceFill($extra)` while passing the same `$extra` uncast to the query builder. Payload arguments are addressed by parameter NAME as well as position, since `increment('votes', extra: [...])` puts the payload at index 1 rather than 2. An unpacked argument is read through the array: a string key names a parameter, integer keys fill positions in element order, and a spread of unknown length may reach every later slot. The model comes from the builder's/relation's generic type argument, read per UNION branch so `Builder<User>|Builder<AuditLog>` is checked against both cast maps, and a union mixing a builder, a relation and a model (`Builder<User>|HasMany<User, …>`, `User|Builder<User>`) sends each branch down its own path; a `DB::table('…')` chain carries none and resolves only through the opt-in `credentialCastTableModels` map, keyed by the literal argument of the nearest `table()` or `from()` call walking back (a nearer `fromSub()` or `fromRaw()` declines) (empty by default ⇒ silent, never inferred from the table name). The cast map is read from the model SOURCE — both the `casts()` method and a `$casts` property — and then resolved the way PHP resolves them rather than merged: `$casts` is a property, so ONE declaration survives (most derived, replacing not merging), while `casts()` is a single virtual dispatch, so only the nearest body runs and an ancestor contributes only through an explicit `parent::casts()`. Laravel merges the two as `array_merge($this->casts, $this->casts())`, so the method half wins on a shared column whatever order the file declares them in; inside one `casts()` body the parent's map sits where PHP puts it, so `['password' => 'string', ...parent::casts()]` keeps the parent's cast. Fail-open shapes each get their OWN identifier rather than reading as "declares no casts" — `forbidCredentialCastBypass.modelSourceUnreadable` (source cannot be located or parsed), `.castMapIncomplete` (source read, but a declaration carries no array literal at all — `return self::CASTS;` — or a `casts()` body carries no `return` whatsoever, which means the source handed to the rule is not the source that runs), and `.configuredModelMissing` (`credentialCastTableModels` names a class that does not exist). Because the cast map is read from a file the analyser is not analysing, this rule is registered with `@currentPhpVersionRichParser` rather than `@defaultAnalysisParser`, whose cleaning path strips method bodies and made the rule inert in every consumer of `v0.9.0` (WR-1462). Payload keys are read from the resolved **constant array type**, so a payload hoisted into a variable is caught and a dynamic payload is silent. Deliberate misses: a cast value built by a call (`AsEncryptedCollection::of(…)`), dynamic keys, `upsert()`'s third argument, `Model::where(...)` static-magic entry without larastan, and a `DB::table()` builder hoisted into a variable (the variable's type carries no table name). Doctrine: war-room §Architectural Principles #1 + #10; ISO 27001 A.5.33 / AVG. Seed: lokalekeuze PR #65. |
| `ForbidCredentialDerivedCacheKeyRule` | `forbidCredentialDerivedCacheKey.keyFromEncryptedAttribute` / `.castMapUnreadable` | The key argument of cache calls — any type in the `Illuminate\Contracts\Cache` / `Illuminate\Cache` families, the `Cache` facade, the `cache()` helper — and of `RateLimiter` | A key derived from an Eloquent attribute whose cast encrypts it (`encrypted`, `encrypted:*`, `AsEncryptedArrayObject`, `AsEncryptedCollection`) is an error, however it got there: concatenated, interpolated, hashed, or built into a value object in another class. Key the cache by the owning entity's id — a digest of the credential is still keyed by it and outlives a rotation. Reading the credential to call a provider while keying by the id passes. Traced across methods and classes by a collector. **Reach:** attribute reads by literal or constant name, locals, properties, and class-method bodies with their parameters and returns. **Not followed** — each a known false negative: attributes named at runtime, attributes returned by a model method it has no body for (Eloquent's `only()` / `toArray()`), named-function bodies, closure bodies, what an interface or abstract method's implementation reads for itself, and array access on a cache handle. A model whose casts cannot be read is reported, not missed: any of its attributes that reaches a cache key reports under `.castMapUnreadable`. Imprecision only ever adds a report. The rule docblock lists both sides. Doctrine: war-room Principle 10. Seed: war-room enforcement queue #24. |
| `ForbidAdHocDateParsingRule` | `forbidAdHocDateParsing.stringParsedOutsideBoundary` | Construction of a date/time value from a STRING outside the configured boundary namespaces (`dateParsingNamespaces`, default `App\Support\Time` / `App\Support\DateTime` / `App\Casts`) | Three shapes are errors: a **static call** whose class resolves to a `DateTimeInterface` subtype (`Carbon\Carbon`, `Carbon\CarbonImmutable`, `Illuminate\Support\Carbon`, `\DateTime`, `\DateTimeImmutable`, any subclass) or to the `Illuminate\Support\Facades\Date` facade, with a method in `parse`, `rawParse`, `parseFromLocale`, `createFromFormat`, `rawCreateFromFormat`, `createFromIsoFormat`, `createFromLocaleFormat`, `createFromLocaleIsoFormat`, `createFromTimeString`, `createFromDate`, `createMidnightDate`, `create`, `make` — **matched case-insensitively**, because PHP dispatches `Carbon::PARSE()` to the same method; **`new` on a `DateTimeInterface` subtype**; and a **function call whose callee resolves to** `strtotime`, `date_create`, `date_create_immutable`, `date_create_from_format`, `date_create_immutable_from_format`, `date_parse` or `date_parse_from_format` — resolved, not matched on the written token, so a same-namespace helper of your own named `strtotime()` is silent while `use function strtotime as decode;` fires under the real name. **One argument gate on all three shapes:** the call fires only when the argument in its **decoded slot** is present and its type is not provably non-string — `Carbon::create(2026, 9, 7)`, `Carbon::make($carbon)`, `Carbon::create()` and `date_create()` are silent; `Carbon::create($raw)` with `$raw` a `string`, `mixed`, `int\|string` or `?string` fires. The slot is per verb, not argument zero: `createFromFormat` decodes its second parameter, `createFromLocaleFormat` its third, `create` its `$year`. It is read by **argument name first, position second**, so `Carbon::create(timezone: 'Europe/Amsterdam')` is silent (no date input at all) and `Carbon::create(month: 1, year: $raw)` fires. Decode the string ONCE at the boundary and pass the value object onward. **Type-aware** — an aliased import (`use Carbon\CarbonImmutable as C;`) fires and reports under the real class, while a local class merely NAMED `Carbon` does not. **Deliberate misses, none of which decodes a string:** a listed call whose decoded slot is absent or provably not a string (`new DateTimeImmutable()` is "now", `createFromDate(2026, 9, 7)` assembles from integers, `Carbon::create(timezone: …)` names no date slot at all); the clock reads `now` / `today` / `yesterday` / `tomorrow`; the `createFromTimestamp*` family, `instance` and `fromSerialized` (a timestamp is already an instant); **`createFromTime`, `createStrict` and `createSafe`**, which read like decoders and are not — `create()` parses `$year` and nothing else, so a `$hour` is a component; `createStrict()` declares `?int`; `createSafe()` rejects every component that is not an `int` before it calls `create()`; instance calls on an already-decoded value (`->format()`, `->addDays()`, `->startOfDay()`); and a dynamic class expression (`$class::parse()`), where the receiver has no resolvable name. **An unpacked argument is resolved through the array, not read as one.** `Carbon::parse(...$raw)` carries a single AST argument whose value is the whole array, so reading it asks "is this array a string" and the analyser's confident *no* suppresses the finding. The slot's type is therefore taken from INSIDE the spread — by element order where the slot lands, whatever the integer keys, past every length an earlier spread can have, and by KEY where the spread is string-keyed, since `parse(...['time' => $raw])` is a named-argument spread. **Where the spread carries no element information (`array`, `mixed`, an unpacked request bag) it FIRES**, because unknown means it may be a string — the same direction the gate takes on a bare `mixed` scalar. A **Traversable** spread is a deliberate miss: it has neither an order nor a length, so nothing can be said about which value reaches the slot and the rule declines rather than guessing. **The method table is reflection-checked, not hand-maintained:** every public static factory of `Carbon\Carbon`, `Carbon\CarbonImmutable` and `Illuminate\Support\Carbon` must be classified either as a decoder in the list above or as a non-decoder in the rule's `NON_DECODING_FACTORIES` constant, each with a stated reason, and a Carbon release that adds a factory fails the suite by name instead of opening a silent hole. **The allowlist's own gate is behavioural, not a signature read:** where an allowlisted factory's signature admits a string in a slot-spelled parameter, the suite CALLS it with a date string and requires the result not to be the instant `parse()` reads from the same string, with a genuine decoder probed the same way as the positive control. A signature check could not answer for `createSafe`, whose `$year` is untyped. A class in the GLOBAL namespace is outside every prefix and therefore fires. Doctrine: ADR-0020 Amendment 1 (Semantic Boundary Types) + ADR-0031 (instant vs wall-clock). Seed: war-room enforcement queue #222. |
| `ForbidSwallowedBroadExceptionRule` | `forbidSwallowedBroadException.swallowed` | `catch` clauses naming `Throwable`, `Exception` or `Error` (resolved FQCN, case-folded; alone or in a union) | Error when the body, nested closures included, has no `throw`, no call typed `never` that always runs (a statement of the catch body or what it returns; one under a condition, a loop or a short-circuit, a nullsafe one, or one inside a closure the catch only creates does not count), no reporting call (a call that resolves to the global `report()` / `report_if()` / `report_unless()` / `logger()` / `info()` helper, so a same-namespace function of that name does not count, a static call on the `Log` facade, a call on a receiver typed `Psr\Log\LoggerInterface`) and never reads the caught variable. A narrow catch never fires. See below. |
| `ForbidPlaceholderBodyRule` | `forbidPlaceholderBody.elidedCode` / `.notImplemented` | Function, method and closure bodies | Error on a comment of at most eight words that marks elided code (`// ... existing code ...`, `// rest of the method unchanged`, `// your logic goes here`), and on a body whose only statement throws a new exception whose literal message says it is not written yet (`Not implemented`, `TODO: …`, `stub`) or, with no message, whose class name contains `NotImplemented`. See below. |
| `ForbidMixedConfigInjectionRule` | `forbidMixedConfigInjection.untypedConfigParameter` | Parameters of any function, method, closure or arrow function, constructor-promoted ones included, that carry `Illuminate\Container\Attributes\Config` (resolved FQCN, case-folded, so an aliased import counts and a first-party attribute named `Config` does not) | Error when the parameter declares no type or the type `mixed`. Any other declared type passes: scalar, nullable, union (`array\|string\|null`), `array`, a class. `mixed` without the attribute never fires, since framework contracts (`ValidationRule::validate()`, `CastsAttributes::get()`) require it. No escape hatch: a union expresses any config shape, and the container coerces a scalar into a scalar parameter rather than failing. Doctrine: ADR-0016 § Type Safety. |
| `ForbidNegatedMultiValueExpectationRule` | `forbidNegatedMultiValueExpectation.severalValues` / `.valueInSecondPlace` | Method calls in Pest tests whose receiver is a negated expectation | Error on `->not->toContain(a, b)` and `->not->toContainEqual(a, b)` with more than one argument or a spread one, and on `->not->toHaveProperties(…)` given anything but a literal list of at most one name. Each of these asserts its values in turn, and a negated expectation passes as soon as the call it negates throws, so the line fails only when every value is there. `->and($x)->not->…` and `->each->not->…` count too. See below. On `->not->toHaveKey(…)` and `->not->toHaveProperty(…)`, error on a second argument, `value:` by name or a spread argument: Pest reads it as the value held, so an explanation there makes the line pass while the key is there. |
| `ForbidBlindAssertNothingSentRule` | `forbidBlindAssertNothingSent.noPlainFake` / `.plainFakeFirst` / `.emptiedRecord` | `Http::assertNothingSent()` (resolved facade name, case-folded, so an alias counts) in a closure given to `it()` / `test()` or in a PHPUnit test method | Error when no plain `Http::fake()` runs before the assertion, in the test itself, in a `beforeEach()` of the file or of a `describe()` around the test, or in the class's own `setUp()`; when a patterned fake comes after a plain one, which switches it off; and when an `Http::fake()` is the statement right before the assertion, which empties the record. See § *`ForbidBlindAssertNothingSentRule`* below. |
| `ForbidArrayFillableModelRule` | `forbidArrayFillableModel.massAssignmentDeclared` | Classes extending `Illuminate\Database\Eloquent\Model`, `Pivot` and `MorphPivot` included, and the traits they use | A `$fillable` or `$guarded` property, or a `#[Fillable]`, `#[Guarded]` or `#[Unguarded]` attribute (matched by resolved class name, so an alias counts), declared by the model or a trait it uses, or inherited from a vendor parent outside `Illuminate\Database\Eloquent` when the model declares none itself, whatever its value. |
| `ForbidPreviousExceptionChainRule` | `forbidPreviousExceptionChain.chained` | `new` of a Throwable, and `parent::__construct()` in a Throwable, inside a class whose own docblock carries `@no-previous-chain` | Error when the argument bound to the constructor's `$previous` parameter can be anything other than `null`: Laravel's `report()` serialises every `getPrevious()` message, and a client exception's message carries part of the response body. See below. |
| `ForbidDeadCommandParametersRule` | `forbidDeadCommandParameters.neverRegistered` | Concrete subclasses of `Illuminate\Console\Command` with a signature (a `$signature` default or a `#[Signature]` attribute on the class) that inherit or declare a `getOptions()` or `getArguments()` of their own, a trait's or an app parent's | Error when no constructor that runs reaches `specifyParameters()`: `Command::__construct()` calls it only without a signature, so those options and arguments are never registered and reading one throws at run time. See below. |

### `EnforceActionTransactionsRule` — write-method list

The rule counts the following methods as "writes":

`save`, `saveQuietly`, `create`, `update`, `delete`, `forceDelete`, `sync`, `attach`, `detach`, `insert`, `upsert`, `updateOrCreate`, `firstOrCreate`, `push`, `restore`, `toggle`, `syncWithoutDetaching`, `syncWithPivotValues`.

Calls on constructor properties typed as non-database services (`FilesystemManager`, `Filesystem`, `Cache\Repository`, `CacheManager` or `Contracts\Cache\Factory`, `LogManager`, `LoggerInterface`, `Mailer`), or a subtype of one, are excluded — `$this->files->delete($path)` does not trigger the rule. So are calls on the store a filesystem or cache manager hands out: `$this->filesystemManager->disk()->delete($path)`, `->drive()`, `$this->cacheManager->store()->delete($key)`, `->driver()`. A store kept in a local variable is still counted.

An Action that runs inside its caller's transaction passes when `execute()` opens by refusing to run outside one: its first statement is an `if` testing a `transactionLevel()` call `=== 0`, on a receiver declared as a database connection (a `ConnectionInterface` property or parameter, `$model->getConnection()`), and its branch ends in a `throw` and makes no write, closures in it included. A guard further down, one that returns, and one written `< 1` are still reported, and so is an Action that only says so in a comment or docblock: nothing then stops a caller that holds no transaction.

### `LogRule` — false positives

The rule uses substring matching on class names. It will fire on classes named `Catalog`, `Blog`, `Terminology`, or any business model containing `log` as a substring. Suppress per-territory via `phpstan.neon`:

```neon
parameters:
    ignoreErrors:
        -
            identifier: logRule.logModification
            path: app/Models/Catalog.php
```

Each ignore should carry a comment with rationale. Future versions may add an explicit allow-list parameter — file an issue if you have a recurring need.

`LogBuilderTruncateRule` shares the `logRule.logModification` identifier with `LogRule`. A single `ignoreErrors` entry keyed on `logRule.logModification` therefore covers both rules for the suppressed path.

### `LogRule` and `LogBuilderTruncateRule` — sanctioned prunes and anonymisation

A retention prune or an anonymisation that a decision allows is marked on the method that makes the write, with the ADR id or ticket key behind it:

```php
/**
 * @audit-retention-prune ADR-0033
 */
public function execute(CarbonImmutable $cutoff): void
{
    DB::table('audit_logs')->where('created_at', '<', $cutoff)->delete();
}
```

`@audit-retention-prune <KEY>` lets the method's `delete()`, `forceDelete()`, `forceDeleteQuietly()`, `destroy()` and `forceDestroy()` stand; `@audit-anonymisation <KEY>` lets its `update()` and `upsert()` stand. Each covers only its own writes, in the marked method and the closures inside it, and `truncate()` is never exempt. KEY is an ADR id or a ticket key, written first after the tag and ending at a space or the end of the line (`ADR-0033`, `ISMS-0072`); a marker without one exempts nothing, and the error says so. For a class that is not a log, ignore the identifier as above instead.

### `EnforceResourceDataValidatorOptInRule` — configurable base class

The rule scopes to classes extending `App\Http\Resources\ResourceData` by default. If a territory ships its abstract resource base under a different FQCN, override the `resourceDataBaseClass` parameter in `phpstan.neon`:

```neon
parameters:
    resourceDataBaseClass: 'App\Resources\BaseResource'
```

A class named here that does not exist stops analysis, the default's own name included. Left unset, the rule takes the default, and a tree that lacks it leaves the rule silent.

Inheritance is matched via PHPStan reflection (FQCN ancestor traversal), not short-name matching — a class named `ResourceData` in an unrelated namespace will not be matched. Compliant call shapes are `self::validateRelationsLoaded($model)`, `static::validateRelationsLoaded($model)`, and `$this->validateRelationsLoaded($model)` — the production base method is `protected static`, but the instance form is also accepted for compatibility with the source-of-truth Pest arch test's permissive matcher. Empty-array constants (`EAGER_LOAD_COUNT = []`) do not fire — they are no-ops.

A class whose ancestor, up to and including the base, declares a final `from()` that calls `validateRelationsLoaded()` is not reported: a base whose final `from()` calls a private validator validates every subclass, and no subclass can override `from()` or make the call itself. A non-final `from()` does not count, since a subclass can override it, and neither does another final method that makes the call. An ancestor outside the analysed paths is not read.

`ForbidRelationLoadInResourceDataRule` reads the same `resourceDataBaseClass`.

### `EnforceFormRequestToDtoRule` — configurable base class, method names and exemptions

The rule scopes to concrete classes extending `Illuminate\Foundation\Http\FormRequest` by default. To narrow the contract to a territory-local base FQCN, override the `formRequestBaseClass` parameter in `phpstan.neon`:

```neon
parameters:
    formRequestBaseClass: 'App\Http\Requests\BaseFormRequest'
```

A class named here that does not exist stops analysis, the default's own name included. Left unset, the rule takes the default, and a tree that lacks it leaves the rule silent.

Inheritance is matched via PHPStan reflection (FQCN ancestor traversal), not short-name matching. Abstract classes never fire — a per-territory abstract `BaseFormRequest` intermediate is exempt by shape, not by name. A `toDto()` or `toDtos()` declared on a parent class or provided by a trait satisfies the contract (mirroring the source-of-truth entreezuil Pest arch test's `method_exists()` matcher).

A consumer whose requests hand over their DTO through a method of another name, such as a filter request's `toFilterDto()`, lists it in `formRequestToDtoMethodNames`. The names are added to `toDto()` and `toDtos()`, which always satisfy the contract, and they are compared as PHP compares method names, ignoring case. An entry that is not a method name, such as `'toFilterDto()'`, stops analysis. Default empty.

```neon
parameters:
    formRequestToDtoMethodNames:
        - toFilterDto
```

A consumer that registers the rule as its own service, rather than through `extension.neon`, passes the same list as the `dtoMethodNames` argument.

Legitimately DTO-less requests (e.g. a `LoginRequest` whose auth flow calls `AuthManager::attempt()` directly, or read-only filter/query requests) are suppressed per territory in one of two consumer-config-driven ways — never by name inside the rule.

**Option A — per-file `ignoreErrors` (path-keyed):**

```neon
parameters:
    ignoreErrors:
        -
            identifier: enforceFormRequestToDto.missingToDtoMethod
            path: app/Http/Requests/LoginRequest.php
```

Each ignore should carry a comment with rationale.

**Option B — `formRequestToDtoExemptClasses` (class-keyed):** a list of fully-qualified class names to skip, matched by **exact FQCN**. This is the class-keyed alternative to `ignoreErrors` — predictable across file moves, and it ports a retiring local arch test's exempt-class list into package config 1:1. Default empty ⇒ no exemptions.

```neon
parameters:
    formRequestToDtoExemptClasses:
        # login handler: auth flow calls Auth::attempt() directly, no Action DTO
        - 'App\Http\Requests\Auth\LoginRequest'
```

A consumer-supplied FQCN list is *config*, not a rule-body literal — the "never by name inside the rule" convention is preserved.

#### Retiring a local FormRequest→DTO arch test

Where a territory already enforces "every concrete FormRequest exposes `toDto()`" via a local Pest arch test (e.g. entreezuil's `backend/tests/Architecture/FormRequestsTest.php`), this rule now duplicates that invariant. To retire the local test cleanly:

1. Move the arch test's exempt-class list into `formRequestToDtoExemptClasses` as FQCNs. For entreezuil that is:
   ```neon
   parameters:
       formRequestToDtoExemptClasses:
           # framework Auth::attempt() path, no Action DTO
           - 'App\Http\Requests\Auth\LoginRequest'
           # intermediate base (make it `abstract` and it drops out entirely)
           - 'App\Http\Requests\BaseFormRequest'
   ```
2. Delete the local arch test — the package rule (identifier `enforceFormRequestToDto.missingToDtoMethod`) is now the single enforcement authority.

### `EnforceCurrentUserAttributeRule` — false positives

`#[\Illuminate\Container\Attributes\CurrentUser]` resolves the authenticated user at **method-entry DI time**. A controller method that resolves the user *after* `Auth::attempt()` succeeds — the canonical **login handler** on a `guest` / throttle-only route — cannot use the attribute: at method entry no user exists yet, so injection yields `null` and breaks login. The rule fires on any `Auth::user()` / `$request->user()` / `auth()->user()` inside the `App\Http\Controllers` namespace and **cannot see routes**, so it will flag these legitimate login handlers. Suppress per territory via `phpstan.neon` — never by name inside the rule:

```neon
parameters:
    ignoreErrors:
        -
            identifier: enforceCurrentUserAttribute.useAttributeInsteadOfRequestUser
            # login handler: Auth::user() resolves after Auth::attempt() on a guest route
            path: app/Http/Controllers/Auth/AuthenticatedSessionController.php
```

Confirmed cross-territory (n=2, 2026-06-15): entreezuil `AuthenticatedSessionController::store`, ublgenie `AuthController::store`. Each consumer with such a handler adds this entry when it adopts the rule.

### Configurable controller namespaces (`controllerNamespacePrefixes`)

The four controller-scoped rules — `ForbidEloquentMutationInControllersRule`, `EnforceCurrentUserAttributeRule`, `ForbidResourceWrappedInJsonResponseRule`, and `ForbidInlineArrayJsonResponseInControllersRule` — decide "is this class a controller?" by namespace prefix, not class ancestry (consumer controllers are base-less `final` classes with no `extends Controller`, so an ancestry walk catches nothing). The prefix set is the shared `controllerNamespacePrefixes` parameter, default `['App\Http\Controllers']`:

```neon
parameters:
    controllerNamespacePrefixes:
        - 'App\Http\Controllers'
```

A class is in scope when its namespace equals **any** listed prefix or continues it across a `\` separator, so canonical sub-namespaces (kendo's `App\Http\Controllers\Central\*`) are covered by the default automatically while `App\Http\ControllersLegacy` is not. A trailing `\` on a configured prefix is ignored. Nothing checks that a prefix matches any class: one that matches none, such as a typo, leaves the four rules silent there without a word.

#### Covering sub-namespaced controllers

A territory that ships controllers **outside** `App\Http\Controllers` — e.g. emmie's `App\Http\Client\Controllers` and `App\Http\Admin\Controllers` — opts them into all four rules by listing their prefixes:

```neon
parameters:
    controllerNamespacePrefixes:
        - 'App\Http\Controllers'
        - 'App\Http\Client\Controllers'
        - 'App\Http\Admin\Controllers'
```

All four rules then flag inline Eloquent mutations, `Request::user()` / `Auth::user()` / `auth()->user()` calls, `JsonResource`-wrapped JSON responses and inline-array JSON responses in those namespaces too. Prefixes are *config* — no consumer namespace is ever hardcoded in a rule body, preserving the "never by name inside the rule" convention. (Each backslash is single — NEON only unescapes `\\` inside double quotes; single-quoted `\\` stays two literal characters and would match nothing.)
### `EnforceAuditModelProtectionsRule` — configurable discovery (denylist inversion)

This rule is the **inverse** of an allowlist arch test. The Pest predecessors it supersedes (kendo `tests/Arch/AuditTest.php`, entreezuil `tests/Architecture/AuditTest.php`, ublgenie `tests/Arch/AuditTest.php`) enumerate audit models — by a hand-maintained FQCN list or a namespace directory sweep — and assert each lacks `HasFactory` / `SoftDeletes` / a mutable `updated_at`. A hand-maintained list silently exempts every future audit model added outside it. This rule scans for the audit-model *shape* and flags any that lacks a protection, so nothing escapes by being forgotten.

**Discovery** — an Eloquent `Model` subclass is an audit record if its short name ends with any configured suffix **OR** its FQCN sits under any configured namespace prefix. The two signals are a union covering both fleet strategies. Defaults:

```neon
parameters:
    auditModelNamespacePrefixes:
        - 'App\Models\Audit'   # entreezuil / ublgenie convention (incl. channel logs: AuthEventLog, SmsEventLog)
    auditModelNameSuffixes:
        - 'AuditLog'           # kendo *AuditLog models, scattered across App\Models + App\Models\Central
```

A consumer whose audit models use a different family widens either list — for example, to bring a kendo-style channel-log pair (`AiOutboundLog`, `AiMcpLog`) into scope alongside the `*AuditLog` entity models:

```neon
parameters:
    auditModelNameSuffixes:
        - 'AuditLog'
        - 'OutboundLog'
        - 'McpLog'
```

Nothing checks that a prefix or suffix matches any class: one that matches none, such as a typo, finds no audit model and the rule stays silent without a word.

Configuration expresses **patterns**, never enumerated class names — no consumer class name is ever hardcoded in the rule body, and a non-model class named `*AuditLog` (a DTO, a service) is excluded by the Eloquent `Model` type gate.

**Protections** — three checks fire independently (a model missing several yields several errors at the class line):

| Identifier | Fires when |
|---|---|
| `enforceAuditModelProtections.hasFactoryForbidden` | the model uses `HasFactory` (transitively — an inherited trait on an abstract base counts). A factory is a direct-insert path that bypasses the hash-chained audit writer. |
| `enforceAuditModelProtections.softDeletesForbidden` | the model uses `SoftDeletes`. Audit rows are append-only and never removed. |
| `enforceAuditModelProtections.updatedAtNotDisabled` | the model does not declare `public const UPDATED_AT = null`. The framework `Model` base sets `UPDATED_AT = 'updated_at'`, so a model that never overrides it keeps a mutable timestamp — an audit row is written once and never mutated. A model that disables timestamps wholesale (`public $timestamps = false;`) never writes `updated_at` at all and is recognised natively as compliant. |

Abstract intermediates (`abstract class BaseAuditLog`) are exempt — the concrete leaf carries any inherited violation.

**Migrating off the local arch test** — move the arch test's model-discovery convention into the parameters above, delete the local `HasFactory` / `SoftDeletes` / `updated_at` model checks, and the package rule becomes the single enforcement authority. (The append-only `update()` / `delete()` ban on `*Log` classes is a separate concern already covered by `LogRule`.) A `$timestamps = false` model needs no suppression — the rule recognises disabled-wholesale timestamps natively. A remaining genuine non-audit false positive is suppressed per-file via `ignoreErrors` keyed on the specific identifier, with a rationale comment:

```neon
parameters:
    ignoreErrors:
        -
            identifier: enforceAuditModelProtections.hasFactoryForbidden
            # seeded read-model projection, not an audit record; factory is test-only
            path: app/Models/Audit/SomeProjectionLog.php
```

### `ForbidCredentialCastBypassRule` — resolving `DB::table()` writes

A builder or relation write carries its model in its type — `Voucher::query()->…`
is a `Builder<Voucher>`, `$user->apiKeys()->…` is a `HasMany<ApiKey, …>` — so the
rule finds the cast map on its own and needs no configuration.

`DB::table('users')->update([...])` carries no model at all. The rule will not
guess one from the table name (an inflection guess is exactly the false-positive
source a credential-flavoured rule cannot afford), so raw-table writes are
**silent by default**. Opt a table in by mapping it:

```neon
parameters:
    credentialCastTableModels:
        users: 'App\Models\User'
        api_keys: 'App\Models\ApiKey'
```

Only tables whose model declares a credential cast (`hashed`, `encrypted`,
`encrypted:*`, or an encrypting class cast) are worth listing; a mapped table whose model has no credential cast changes
nothing. Single backslashes in the FQCN — NEON only unescapes `\\` inside
double quotes.

Chain forms all resolve, including `DB::connection('mysql')->table('users')` and
any number of intermediate hops (`->where(...)->limit(...)`). What does **not**
resolve is a builder hoisted into a variable:

```php
$query = DB::table('users');
$query->update(['password' => $plain]);   // silent — see below
```

The walk needs the `table('…')` string literal, and the variable's type is a bare
`Illuminate\Database\Query\Builder` carrying no table name, so there is nothing
left to read. This is a limitation of the query builder's type rather than of the
walk, and it is a false negative, never a false positive.

### `ForbidCredentialCastBypassRule` — how the cast map is resolved

Laravel builds a model's effective cast map exactly once, in
`HasAttributes::initializeHasAttributes()`:

```php
$this->casts = array_merge($this->casts, $this->casts());
```

Two halves, two different PHP rules, and the difference decides whether a write
is flagged:

| Shape | Effective at runtime | Rule |
|---|---|---|
| `casts()` on the model, or inherited with no override | the declared map | flagged |
| `casts()` override that does **not** call `parent::casts()` | ONLY the override's map — the ancestor's body never runs | not flagged |
| `casts()` override calling `parent::casts()` (directly, via `array_merge`, or via a spread) | both, nearer wins | flagged |
| `$casts` property, own or inherited | the declared map | flagged |
| `$casts` property redeclared in a child | ONLY the child's — a property redeclaration replaces | not flagged |
| both `$casts` and `casts()` on one class | the METHOD wins, whatever the source order | per the method |
| trait `casts()` with a class-declared `casts()` too | ONLY the class's — the trait's body never runs | not flagged |
| trait `casts()` or `$casts` with no class declaration | the trait's map | flagged |

The practical consequence: **cutting the `casts()` chain removes a cast.** A
subclass that overrides `casts()` without calling its parent does not inherit the
parent's `hashed` column — at runtime *or* here — so a builder write to that
column is not a cast bypass, and this rule will not claim it is. If you meant to
keep the parent's casts, compose them:

```php
protected function casts(): array
{
    return array_merge(parent::casts(), ['api_token' => 'encrypted']);
}
```

### `ForbidCredentialCastBypassRule` — when the cast map cannot be read in full

Several different things can stop the rule from reading a complete cast map, and
each reports under its own identifier — MISSING, FAILED and MISCONFIGURED must
not arrive as the same silent outcome, and the remediation differs:

| Identifier | Cause | Fix |
|---|---|---|
| `forbidCredentialCastBypass.modelSourceUnreadable` | a declaring class or trait's PHP cannot be located or parsed | fix the source |
| `forbidCredentialCastBypass.castMapIncomplete` | the source was read, but a `casts()` return or a `$casts` default carries no array literal at all (`return self::CASTS;`, `return $this->buildCasts();`) | restate the credential columns as literal string pairs |
| `forbidCredentialCastBypass.castMapIncomplete` | the `casts()` body carries no `return` at all, which no valid PHP can — the method declares an `array` return type, so the source the rule was handed is not the source that runs | fix the analysis wiring, not the model — see the note below |
| `forbidCredentialCastBypass.configuredModelMissing` | `credentialCastTableModels` maps a table to a class that does not exist (a typo, or a stale rename) | fix the FQCN, or drop the mapping |

All are deliberately independent of the payload: with an incomplete map, a
credential column in that payload would go unreported. Suppress an identifier
alone (per file or per line) if a write is known safe; the real check stays armed.

**This rule reads model source, so it needs a parser that keeps method bodies.**
Unlike every other rule in the package it parses a file it is not being asked to
analyse — the model named by the write's receiver type. PHPStan's
`@defaultAnalysisParser` routes any file outside the current invocation's
analysed set through `CleaningParser`, which empties every method body, so a
`casts()` read that way comes back with no statements and the map resolves EMPTY.
`extension.neon` therefore wires `@currentPhpVersionRichParser`, and a
container-resolution test asserts the wired parser's class. In `v0.9.0` the
rule was wired to `@defaultAnalysisParser` and was **inert** in consumers,
reporting nothing at all rather than a fault (WR-1462) — measured on three
territories, one of them under a full project run with a warm result cache, since
a warm cache narrows the analysed set to the changed files. If you override this
rule's registration in your own `phpstan.neon`, keep a non-cleaning parser.

**A cast edit re-analyses the writes to that model.** PHPStan's result cache
re-analyses a file when a signature or PHPDoc it depends on changes, and a cast
lives in a `casts()` body or a `$casts` default, so the rule declares every file
it reads a cast map from (the model, its ancestors and their traits) to the
result cache itself. A warm run then reports a cast added to any of them at every
unchanged write to the model, as a cold run does. This needs PHPStan 2.3 or
later.

**Composed and pass-through cast maps are read, not reported.**
`return array_merge(parent::casts(), ['password' => 'hashed']);`,
`return [...parent::casts(), 'password' => 'hashed'];` and a bare
`return parent::casts();` all resolve: the first two contribute their literal and
the parent call continues the chain walk, and the third needs no literal of its
own. None triggers `castMapIncomplete`. A composition mixing a readable
contributor with a *dynamic* one (`array_merge($this->dynamicCasts(), [...])`,
`array_merge(parent::casts(), self::EXTRA)`) reads the readable half and stays
silent about the rest — flagging it would mean flagging every model that composes
at all.

**Casts added at runtime are invisible.** `mergeCasts()` and
`withCasts()` declare nothing for a static analyser to read, so a column cast
only that way is a false negative. This is documented rather than diagnosed on
measured grounds: across the war-room fleet `mergeCasts()` appears in application
code once, inside a copy-pasted `newInstance()` override propagating a map the
rule already reads, and `withCasts()` once, on a non-credential column — so a
diagnostic keyed on those calls would produce a false positive and catch nothing.

### `ForbidRawExceptionMessageInResponseRule` — configurable sinks + `@leak-safe` exemption

The rule flags a raw `Throwable::getMessage()` (or the `Throwable` itself) reaching a **client-facing response sink** — an information-disclosure leak. The built-in default sink `Laravel\Mcp\Response::error` is always armed; a consumer adds more (a persist-error setter, a `MarkInvoiceFailed` Action) via the `rawExceptionMessageSinks` parameter — a list of `FQCN::method` signatures, default `[]`:

```neon
parameters:
    rawExceptionMessageSinks:
        # single backslashes — NEON keeps them literal outside double quotes
        - 'App\Support\InvoiceLog::recordError'
        - 'App\Actions\Invoice\MarkInvoiceFailed::execute'
```

An entry that is not a `FQCN::method` signature, or whose class does not exist, stops analysis. The built-in sink is not checked, so a tree without `laravel/mcp` runs as before.

A signature matches BOTH call forms — a static call whose resolved class equals the FQCN, and an instance call whose receiver is a subtype of the FQCN — so an injected persist sink is caught without a rule change. A sink naming a Laravel facade (`Illuminate\Support\Facades\Response::make`) also matches the facade's service injected in its place (`$this->responseFactory->make(...)`).

**Server-side logging is never flagged** — `Log::`, `logger()->`, PSR `LoggerInterface` log-level calls, and `report()` are the remediation. Log the raw message; return a stable, app-authored message to the client:

```php
} catch (\Throwable $e) {
    logger()->error('invoice.show failed', ['exception' => $e->getMessage()]); // fine — server-side
    return Response::error('Could not load the invoice.');                      // fine — app-authored
    // return Response::error('Failed: ' . $e->getMessage());                   // ERROR — raw leak
}
```

**Exempting a proven-safe exception CLASS** — when a domain exception's message discipline is proven app-authored (the codebook `DependentModelRelationException` shape, pinned by an arch test in the consuming territory), list it in `safeMessageExceptionClasses` (default `[]`) instead of annotating every call site. Type-aware — subtypes inherit the allowance; the exemption covers the **message only** (passing the Throwable itself still fires: `__toString` carries class, file, and trace regardless of message discipline). List a class here only when an arch test pins its message discipline — config without the pin is a hole, not an exemption:

```neon
parameters:
    safeMessageExceptionClasses:
        - 'App\Exceptions\DependentModelRelationException'
```

**Exempting a proven-safe call site** — when the exception message is app-authored and carries no raw payload but a class-level listing does not fit (the codebook `SendCodyReportAction` shape), mark it with a `// @leak-safe: <rationale>` comment on the sink line or in the comment block directly above it:

```php
// @leak-safe: SendCodyReportException carries only an app-authored, payload-free message
return Response::error('Report failed: ' . $e->getMessage());
```

The standard PHPStan inline-ignore on `forbidRawExceptionMessageInResponse.rawMessageInResponse` is the alternative. `getTraceAsString()` / `__toString()` and a Throwable laundered through a formatter call are deliberate v1 misses.

### `ForbidAdHocDateParsingRule` — configuring the boundary namespaces

The rule is silent inside the namespaces where the decode is *supposed* to live, and fires everywhere else. Which namespaces those are is configuration, not a hardcoded carve-out:

```neon
parameters:
    dateParsingNamespaces:
        - 'App\Support\Time'
        - 'App\Support\DateTime'
        - 'App\Casts'
```

A namespace matches when it **equals** a prefix or continues one across a namespace **separator**, so a prefix covers its sub-namespaces naturally — `App\Support\Time` exempts `App\Support\Time\Parsing\IsoBounds` without a second entry — while a namespace that merely shares an opening substring does not: `App\CastsReport` is outside `App\Casts` and fires. A trailing backslash in a configured prefix is normalised, so `App\Casts\` and `App\Casts` name the same boundary. **Single backslashes** — see the NEON-quoting note in `extension.neon`.

The default names the two boundary doors ADR-0020 Amendment 1 recognises:

- **A dedicated decode helper.** emmie ships `App\Support\DateTime\InstantParser`; lokalekeuze's lands under `App\Support\Time`. This is where a request string, a query parameter or a cursor becomes a value object, with the instant-vs-wall-clock question of ADR-0031 answered once and in one place.
- **The row-to-model cast** (`App\Casts`). A database column is genuinely a string arriving from outside, and the cast is the one place the application is entitled to interpret it.

A territory narrows or widens the list from its own `phpstan.neon`; the rule itself knows nothing about any territory's layout. **Setting it to `[]` is legal and arms the rule everywhere** — useful on a territory whose decoding already lives behind a value object, but it will flag the value object's own constructor.

Adoption on a tree with existing violations is a `phpstan.neon` baseline or an `ignoreErrors` entry on `forbidAdHocDateParsing.stringParsedOutsideBoundary`, drained as the parses are folded into the boundary type. The rule deliberately has **no per-call-site comment exemption**: a call site that needs one is a boundary namespace that has not been named yet.

### `ForbidSentinelFallbackOnNarrowingHelperRule` — configurable first-party namespaces

A **narrowing helper** is a boundary helper: `mixed` external data in (an XML leaf, a CSV cell, a decoded JSON node), a nullable scalar out, where `null` means "this input was unreadable". A sentinel fallback throws that signal away:

```php
$gender = $this->text($leaf) ?? '';                  // ERROR — empty SET value gets persisted
$names  = [$this->text($leaf) ?? ''];                // ERROR — [''] reads as non-empty

$text = $this->text($leaf);

if ($text === null) {
    return;                                          // fine — skip the write
}

// never flagged:
$dob   = Carbon::parse($this->text($leaf) ?? null);  // `?? null` KEEPS the failure signal — the
                                                     // now()-as-date-of-birth damage happens in the
                                                     // sink that swallows the null, one call later
$city  = $this->lookup->get('city') ?? '';           // a lookup helper: its only `mixed` parameter
                                                     // is the OPTIONAL $default, not external data
```

The `Carbon::parse(… ?? null)` case is the bug that motivated this rule, and it is deliberately out of its scope: there is no literal sentinel to match, so catching it needs sink-aware analysis (which callees swallow `null`) rather than a wider fallback matcher.

Detection is keyed on the SHAPE, never on a helper-name list: the callee must be declared under a configured first-party namespace, take at least one **required** `mixed` (or untyped) parameter, and return a nullable scalar. The namespace prefixes are configurable, default `App`:

```neon
parameters:
    narrowingHelperNamespacePrefixes:
        # single backslashes — NEON keeps them literal outside double quotes
        - 'App'
        - 'Domain\Import'
```

Matching is namespace-BOUNDARY aware — `App` and `App\` behave identically, and `Application\Foo` is never swept in by the `App` default. The prefix gate is also what keeps builtins and vendor code out of scope: `filter_var($x, FILTER_VALIDATE_EMAIL) ?? ''` never fires, because a vendor helper's null contract is not ours to reason about. Nothing checks that a prefix matches any class: one that matches none, such as a typo, leaves the rule silent there without a word.

`?? null` is never flagged — it hands the failure signal to the caller, which is the point. A non-literal fallback (`?? $default`, `?? $this->fetch($leaf)`) is a deliberate miss, as is a helper result laundered through a variable before the coalesce.

An array-key reader (`intValue(array $source, string $key): ?int`) is a deliberate miss too: the same signature reads an external decode and the app's own row, and the rule cannot tell which, so counting an `array` parameter would report lookups.

A sentinel is a **fixed, plausible value written at the call site**: a scalar literal, `true` / `false`, a class constant, an empty array — and a **bare global constant** (`?? SOME_APP_DEFAULT`), which is the same decision with a name on it. There is no allowlist of constant names; a fallback that is genuinely the caller's own default belongs in a variable (`?? $default`), which is a deliberate miss.

A `false` fallback that a function whose declared return can be `false` but never `true` (`false|int|null`) returns as the whole `return` expression is that function's typed refusal, which its caller tests for, and stays silent. A `?? false` assigned to a variable or nested inside the returned expression is not the refusal and fires, as it does in a closure, or where the declared return admits `true` (`bool`).

The boundary tell is a **required** `mixed` parameter. An optional one is the caller's own default flowing in, so `get(string $key, mixed $default = null): ?string` is a lookup helper and its `?? ''` stays silent. Known residual false positive: a helper with a **required** `mixed` key plus a default parameter (`get(mixed $key, string $default = ''): ?string`) is indistinguishable from a narrowing helper by signature alone and still fires — the escape hatch is an inline `@phpstan-ignore forbidSentinelFallbackOnNarrowingHelper.sentinelFallback (reason)`, the reason being required (see [Inline ignores need a reason](#inline-ignores-need-a-reason)).

A second residual false positive: a default for an input the request's validation already made absent-or-valid (`self::whole($validated['per_page'] ?? null) ?? self::DEFAULT_PER_PAGE`). The helper's `null` there can only mean absent, but what makes it so is a validation rule the rule cannot see; the same call on unvalidated input hides a failure. Measured on 2026-12-23: 5 such sites in lokalekeuze and 5 in emmie, each carrying the inline ignore.

A helper whose `null` only ever means the value is absent, and that throws on unreadable input, has nothing for a sentinel to hide. List it by its declaring class, and its fallbacks stay silent:

```neon
parameters:
    narrowingHelperNullMeansAbsent:
        # single backslashes — NEON keeps them literal outside double quotes
        - 'App\Support\Database\RawColumn::optionalText'
```

An entry that is not a `FQCN::method` signature stops analysis. A renamed helper drops off the list, so the rule fires on it again.

### `ForbidSwallowedBroadExceptionRule` — what counts as handling, and the escape hatch

A broad catch also catches the failures nobody planned for: a type error, a dropped connection, a bug. The rule fires when such a catch lets the failure go nowhere — no `throw`, no call typed `never`, no reporting call, and no read of the caught variable. A function, method or static method whose declared return type, native or PHPDoc, is `never` always throws or exits, so calling one (`$this->reject($reason)`) is a rethrow by another name. A nullsafe call (`$this->next?->reject()`) may not run, and a generic return that only resolves to `never` was not declared so; neither counts. Reading the variable counts because it carries the failure somewhere: into a failure result, an error state, a wrapped rethrow. Writing to it (`$e = null`) does not.

Not counted as handling: an arbitrary call (`$this->cleanup()`), a flag without the exception (`$this->failed = true`), a returned response that never names the exception. A catch naming only narrow types (`ModelNotFoundException $e` → `return null`) is control flow and never fires.

A deliberate fail-open — telemetry, the review bus, an error sink that must never throw back into its caller — takes the standard inline ignore on `forbidSwallowedBroadException.swallowed` at the `catch` line, with the reason in its parentheses. A comment inside the catch does not exempt it.

Credit: the broad-type set and the "the failure goes nowhere" framing follow `SwallowedExceptionRule` (SL107) of [heyosseus/sloppy](https://github.com/heyosseus/sloppy) (MIT). Where this rule differs: sloppy counts any call or property write as handling and lowers severity for a three-word comment; this rule counts only reporting calls and reads of the exception, and has no severity to lower.

### `ForbidPlaceholderBodyRule` — what is and is not a placeholder

The rule reads two artefacts an agent leaves when it makes code compile instead of writing it. Both phrase lists are constants in the rule, taken from `PlaceholderImplementationRule` (SL112) of [heyosseus/sloppy](https://github.com/heyosseus/sloppy) (MIT).

Only line (`//`, `#`) and block (`/* */`) comments are read; a docblock (`/** */`) is documentation and never an elision, wherever it sits. Silent by design: a bare `// ...` (Laravel's "intentionally empty"), a comment longer than eight words (prose about the code, not a hole in it), the same text inside a string literal or a docblock, an abstract or interface method, an empty body, a message that names a reason (`Method not implemented by Laravel.`, `Cannot stub a final class`), and a throw that is not the body's only statement. A comment inside a nested closure or anonymous class is reported once, against that body. A docblock on a nested declaration (a function or class declared inside a body) belongs to that declaration and is never read; so does a plain comment written directly above one. Not ported from sloppy: its "TODO over an empty or constant return" check.

### `ForbidNegatedMultiValueExpectationRule` — what it matches, and `toHaveKeys`

The receiver is matched by type: `Pest\Expectation` declares `$not` as `Pest\Expectations\OppositeExpectation`. After an assertion such as `toBeArray()`, Pest's own declarations leave PHPStan without a type for `->not` (`Pest\Mixins\Expectation` declares none), so there a `->not` is matched by name, in a chain whose last typed link is a Pest expectation. Another class's `not` and `toContain()` never match.

`->not->toHaveKeys([a, b])` is not reported: `OppositeExpectation` has its own `toHaveKeys()`, which checks one key at a time and fails on the first one present.

The fix is one negation per value: `->not->toContain(a)->not->toContain(b)`. A value that was only an explanation goes in a message instead, such as `expect(str_contains($text, $secret))->toBeFalse('the secret never reaches the log')`.

`->not->toHaveKey($key, 'explanation')` is reported as `.valueInSecondPlace`: the third argument is the explanation, the second is the value. Write `message: 'explanation'` by name, which Pest accepts behind `->not` and prints. The rule cannot tell an explanation from a value, so `->not->toHaveKey('status', 1)`, meant as "not this status", is reported too; write that as `expect($row['status'])->not->toBe(1)`. A spread argument is reported as well, because it can hold the value.

The rule needs PHPStan to analyse the tests. A consumer whose `phpstan.neon` leaves `tests/` out can run a second analysis over `tests/` that loads only this rule.

### `ForbidBlindAssertNothingSentRule` — why a plain fake, and where it goes

Laravel's HTTP client records a request only while it is faked. Tried on `illuminate/http` 13, with a request the app sends and whose exception it swallows:

| Faked in the test | `Http::assertNothingSent()` |
|---|---|
| nothing, or only `Http::preventStrayRequests()` | passes |
| `Http::fake([...])` for another host, with `preventStrayRequests()` | passes |
| `Http::fake()` | fails |

The fix is one line, `Http::fake();`, after the patterned fakes and before the code under test. Laravel takes the first fake that answers, so a plain one that comes first, also from a `beforeEach()`, answers every request and the patterns are never reached. `Http::fake(['*' => ...])` counts as a plain one.

Every `Http::fake()`, plain or patterned, also empties what was recorded so far. One that runs after the code under test hides the request it should catch, so the assertion can never fail. The rule reports that only where the fake is the statement right before the assertion. In every other case it cannot see where the code under test stands, so a fake placed too late passes: read that when you add the line.

The rule reads one file. A fake in a helper, a trait, a parent class or `Pest.php` is not seen, and one in a function inside the test, a branch or a loop does not count unless the assertion stands in there too, because nothing shows that it runs. A test that leans on such a fake repeats the line. An assertion in a helper or an `afterEach()` is not judged: the rule cannot tell which test it runs in. `Mail::assertNothingSent()` and `Notification::assertNothingSent()` never match, and neither does an injected `Illuminate\Http\Client\Factory`.

The rule needs PHPStan to analyse the tests, as `ForbidNegatedMultiValueExpectationRule` does; a second analysis over `tests/` must list this rule too.

### `ForbidArrayFillableModelRule` — where a declaration is reported, and `$guarded = ['*']`

A declaration is reported once, on the class that makes it, at the class line: the model's own body, or a trait the model uses. A parent model in the app's code is reported at its own declaration, and its children are not reported again. A model that declares none of the five itself is reported for the nearest vendor parent that does, such as Laravel Cashier's `Subscription` with its `$guarded = []`: `App\Models\Subscription declares $guarded through parent Laravel\Cashier\Subscription`. A vendor parent is a class whose file sits in a `vendor/` folder the model's own file is not in. Laravel's own `Illuminate\Database\Eloquent` classes are never reported, so `$fillable = []`, `$guarded = ['*']` and `Pivot`'s `$guarded = []` stay silent. A property on a trait used through another trait is reported through the trait the model uses. An attribute there is not read, and Laravel does not read it either: it reads attributes on a model's direct traits only.

Every declaration is reported whatever its value, `$guarded = ['*']` included, though on a model it repeats Laravel's totally-guarded default. On a pivot it does not: `Pivot` declares `$guarded = []`, so a pivot that redeclares `$guarded = ['*']` closes mass assignment. Silence that one in your own `phpstan.neon` on `forbidArrayFillableModel.massAssignmentDeclared` rather than removing the line.

Laravel 12 has none of the three attributes, so there the rule reports the properties only. Existing models go in the consumer's baseline, which may only get shorter.

### `ForbidPreviousExceptionChainRule` — the marker and what it reads

Put `@no-previous-chain` in the docblock of a class that wraps an API returning personal data, and of an exception class whose factory builds the failure for one. Inside that class, every construction of a Throwable is read, thrown or not, so `return new self('…', 0, $e)` in a factory counts, and so does a `parent::__construct()` call. `$previous` is found by the constructor's own signature, so a positional or named argument reaches it wherever the parameter sits, and a third argument that is not `$previous` is not mistaken for it. An unpacked array is read inside, by the element that lands on `$previous` or its key `previous`, so `new FooException(...[$message, 0, $e])` is reported. PHP numbers an unpacked array's elements from where it starts, whatever their integer keys, so `...[2 => $e]` lands on the first parameter and passes. After an array whose length varies, a later element is read at every position it can land on: `...$first, ...[$e]` with `$first` typed `array{0: string, 1?: int}` is reported. An array whose element there is not known, such as `array` or `list<mixed>`, can hold a Throwable and is reported too. `previous: null`, a literal `null` and a value that cannot be a Throwable pass.

What it does not see:

- A class's own code only: a class whose marker sits on an ancestor, or a parent constructor that chains on the marked class's behalf, is not read. lokalekeuze's `NoPreviousChainTest` walks those parents, and stays the check for them.
- A Throwable parameter under another name than `$previous`.

The fix is to log what is safe to keep and construct the exception without `$previous`.

### `ForbidDeadCommandParametersRule` — what it follows, and when it declines

The rule follows the constructor that runs: the class's own, a trait's or a parent's, through `$this->`, `static::`, `self::` and `parent::` calls, and the `configure()` and `configureDefaults()` hooks the framework's constructors call. A `self::` call runs the method the calling class sees, even where the command overrides it. Calls inside a closure, a nested function or an anonymous class are not followed. A signature is a `#[Signature]` attribute, a `$signature` default, or a `$this->signature` the constructor assigns before `parent::__construct()`. A trait's constructor counts only when the class declares none, so a class constructor that shadows a trait's registering one (stancl/tenancy's `HasATenantsOption`) is reported. Framework classes (`Illuminate\`, `Symfony\`) are taken as never calling `specifyParameters()` but from `Command::__construct()`, as in Laravel 13.48, and a `getOptions()` the framework itself declares is never reported.

It declines, never reports, when the way to `specifyParameters()` passes through code the run did not analyse: a parent class or trait from a vendor package other than the framework, or one a partial run leaves out. PHPStan reads a trait's methods only when the trait's file is analysed, so a command whose constructor comes from a vendor trait is not reported either way. `phpstan analyse` on one file reports only what the analysed files settle. A `specifyParameters()` call under a condition counts as registration. A `$this->signature` assigned under a condition, or in a parent constructor the running one calls, is not read, so that command is not reported. Abstract commands are not reported.

The fix is to declare the options and arguments in the signature, or to call `$this->specifyParameters()` after `parent::__construct()`.

### Action namespace assumption

Six rules only fire inside `App\Actions` — the namespace itself or anything under it on the `\` separator, so `App\Actions\Billing` is in and `App\ActionsLegacy` is not: `EnforceActionResultDtoRule`, `EnforceActionTransactionsRule`, `EnforceAuditTransactionScopeRule`, `ForbidDatabaseManagerInActionsRule`, `ForbidHttpExceptionInActionsRule` and `ForbidValidationExceptionInActionsRule`. `EnforceAuditSnapshotOnRetryRule` fires inside `App\Actions` and `App\Audit`, on the same boundary. `ForbidAbortHelperRule` fires everywhere but reads the same boundary to pick its remedy. The namespace is not configurable; it matches the Laravel convention used in every `script-development` territory. Territories using a different actions namespace should open a PR to make it configurable.

## Inline ignores need a reason

`extension.neon` sets PHPStan's own `reportIgnoresWithoutComments: true`. Every inline ignore names the identifier it suppresses and says why, in parentheses after that identifier:

```php
// Rejected: ignore.noComment, and the suppressed error is reported again.
$value = legacyLookup($key); // @phpstan-ignore argument.type

// Accepted.
$value = legacyLookup($key); // @phpstan-ignore argument.type (the vendor stub types the key as string; int keys are accepted since v3)
```

What PHPStan reports, per form:

| Form | Result |
|---|---|
| `@phpstan-ignore id (reason)` | Accepted, on the same line or on the line above. |
| `@phpstan-ignore id` or `@phpstan-ignore id ()` | `ignore.noComment`. Empty parentheses are not a reason. |
| `@phpstan-ignore a (reason), b` | `ignore.noComment` for `b`. Each identifier carries its own reason. |
| `@phpstan-ignore-line`, `@phpstan-ignore-next-line` | `ignore.allLineErrors`, whatever text follows. Replace them with `@phpstan-ignore id (reason)`. |

In each rejected case the ignore stops suppressing, so the original error is reported as well. Text after an identifier without parentheses (`@phpstan-ignore id because …`) is an `ignore.parseError` with or without this option.

The option judges inline comments only. `ignoreErrors` entries and baseline files in `phpstan.neon` are unaffected. A consumer that cannot adopt it yet sets `reportIgnoresWithoutComments: false` in its own `phpstan.neon`, which overrides the shipped value.

## Type extension

`ConnectionTransactionReturnTypeExtension` is registered alongside the rules. It resolves the return type of `$connection->transaction(fn () => $foo)` to the closure's return type instead of `mixed`, enabling strict typing of transaction call sites. It is load-bearing on `illuminate/* ^12`, whose `ConnectionInterface::transaction()` is annotated `@return mixed`; Laravel 13 annotates the method generically and PHPStan infers the same type without it.

## Dead-code detection (opt-in)

`dead-code.neon` runs [shipmonk/dead-code-detector](https://github.com/shipmonk-rnd/dead-code-detector) with its Laravel, Eloquent and Blade providers on, and adds usage providers for what those miss:

- a policy method reached by a route's `->can('ability', $models)`. The policy is the one Laravel's `Gate` guesses from the first model: a class name, or a route parameter, read from the type of the action's parameter of that name. When a method returns the ability, every method of that policy counts as used;
- a controller method given to `Route::middleware(...)->get(...)` or another call on a `RouteRegistrar`, and `join()` of a class given to a broadcaster's `channel()`;
- the public properties of an object that goes out as JSON, nested ones included: through `JsonResponse`, `response()->json()`, `json_encode()`, a `JsonSerializable`, or what a controller's public method returns;
- a member a Blade file under `resources/views` names, by its name alone, since a view's data has no types;
- every case of a backed enum given as `Kind::class`, to a cast or a validation rule for instance;
- the constructor of a class the container makes: the type of a parameter that Laravel fills in, one whose `Service::class` goes into a call, an attribute or a list, a policy and a seeder. Laravel fills in the parameters of a closure, a controller's public method and any method named `__construct`, `__invoke`, `after`, `authorize`, `boot`, `handle`, `rules` or `run`;
- the properties Laravel and Laravel Auditing read by name, such as `$tries`;
- a public property of a `ShouldBroadcast` event without `broadcastWith()`, which Laravel broadcasts as the payload;
- a model method marked `#[Scope]`.

`extension.neon` does not include it, so a consumer that doesn't include it sees no change. To use it, require the detector (the providers are tested against 1.6.1) and include both files in a config of its own:

```bash
composer require --dev shipmonk/dead-code-detector:1.6.1
```

```neon
includes:
    - phpstan.neon
    - vendor/shipmonk/dead-code-detector/rules.neon
    - vendor/script-development/phpstan-warroom-rules/dead-code.neon
```

Run it over the config's `paths`: the detector judges a member by every use in the project, and with paths given on the command line it reported nothing. With `phpstan/extension-installer`, requiring the detector also loads its `rules.neon` into every other analysis.

### A gate on new dead code

`vendor/bin/dead-code-gate <base> <config> [<phpstan option>...]` fails a change that adds dead code and lets through what was there already. In a pull request's CI, on its merge commit checked out with `fetch-depth: 2`:

```bash
vendor/bin/dead-code-gate HEAD^1 dead-code-gate.neon --memory-limit=1G
```

The config includes the two files above and names the `paths`, without the app's `phpstan.neon`: any error that is not the detector's stops the gate. PHPStan runs on the head only. A finding fails the change when its class member did not exist at the merge base. A member that moved with its file, or whose class got another name, passes, and so does one that lost its last caller. A dead method or property of an interface is reported on the classes behind it, a dead constant on the interface.

| Exit | Meaning |
|---|---|
| 0 | no new dead code |
| 1 | new dead code, each with its place |
| 2 | the check itself did not work: PHPStan stopped, the base is unknown, or the detector missed the dead method the gate plants for it |

`@api <who uses it, and how>` in a member's docblock lets it through.

## Production dependencies

The `illuminate/*` packages (`database`, `contracts`, `cache`, `filesystem`, `log`, `mail`) sit in `require`, not `require-dev`, on purpose. The rules and `ConnectionTransactionReturnTypeExtension` reflect against Illuminate contracts and classes (e.g. `Illuminate\Database\ConnectionInterface`, the cache/mail/queue facades the audit-scope rule reasons about) *at analysis time* — when a consumer runs PHPStan, this package's code resolves those symbols, so they are genuine analysis-time (runtime-for-the-extension) dependencies, not test-only tooling. Moving them to `require-dev` would omit them from a normal `composer require --dev` install and break consumers that analyse non-Laravel or partial trees where the Illuminate symbols are not otherwise present.

## Versioning

Semantic versioning, per [ADR-0021](https://adrs.script.nl/decisions/phpstan-rules-package):

- **Major** — a rule's behavior changes in a way that surfaces *new* errors in code that previously passed (e.g. expanding the write-method list, tightening `LogRule`'s match).
- **Minor** — a new rule is added, or a rule gains an option that doesn't change defaults.
- **Patch** — bug fixes, false-positive suppression, performance improvements.

A new rule can surface new errors too. Before 1.0 that does not reach a consumer unannounced: Composer's `^0.x` caret locks at the minor, so every minor bump is treated as breaking and is adopted only through a deliberate pin bump (`^0.11` → `^0.12`). At 1.0, a rule that would surface new errors in already-clean code waits for a major. Pin to the current 0.x minor (see the Packagist badge above).

## License

MIT — see `LICENSE`.
