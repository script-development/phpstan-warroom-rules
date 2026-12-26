# phpstan-warroom-rules — Canonical PHPStan Rules

Composer package distributing war-room-doctrine PHPStan rules across `script-development` Laravel territories. Sister to fs-packages on the PHP side.

## Stack

- **Language:** PHP 8.4+ (uses `private const string` syntax; `mb_ltrim`/`mb_trim` via Pint `mb_str_functions`)
- **Static analysis:** PHPStan 2.x (target framework — the package extends it)
- **Test:** PHPUnit 13 (extends `PHPStan\Testing\RuleTestCase`), which needs PHP 8.4.1+ to install the dev dependencies
- **Format:** Pint (canonical config from war-room `templates/pint.json`)
- **Publish:** Auto-sync to public packagist.org via repository webhook (`https://packagist.org/api/github`, push-trigger; `dev-*` aliases on branch push, versioned releases on tag push — the webhook publishes the tag; `release.yml` only creates the GitHub release). OIDC Trusted Publishing on Packagist is currently a Private Packagist–only feature (`packagist/artifact-publish-github-action`); public packagist.org has no OIDC option today. Migration to Private Packagist was audited in Issue #11 (closed, not adopted) — it would change ally-side Composer consumption.

## Doctrine source

- Canonical reference: [ADR-0021](https://adrs.script.nl/decisions/phpstan-rules-package)
- Origin campaign: war-room `campaigns/war-room/2026-04-29-phpstan-rules-canonical-promotion.md`
- Rules originated inside emmie's `backend/app/PHPStan/` and were promoted here for cross-territory distribution.

## Rules shipped

| Rule | Doctrine | Identifier | Shipped |
|---|---|---|---|
| `EnforceActionTransactionsRule` | ADR-0011 | `enforceActionTransactions.missingTransaction` | v0.1.0 |
| `ForbidDatabaseManagerInActionsRule` | ADR-0021 §Why ConnectionInterface | `forbidDatabaseManager.inAction` | v0.1.0 |
| `ForbidAbortHelperRule` | War-room §Explicit over implicit | `forbidAbortHelper.abortUsed` | v0.1.0 |
| `ForbidHttpExceptionInActionsRule` | War-room §Explicit over implicit + §FormRequest → DTO → Action | `forbidHttpExceptionInActions.httpExceptionInAction` | v0.5.0 |
| `ForbidValidationExceptionInActionsRule` | War-room §Explicit over implicit + §FormRequest → DTO → Action | `forbidValidationExceptionInActions.validationExceptionInAction` | v0.15.0 |
| `ForbidResourceWrappedInJsonResponseRule` | War-room §Explicit over implicit + ADR-0009 | `forbidResourceWrappedInJsonResponse.resourceWrapped` | v0.5.0 |
| `ForbidInlineArrayJsonResponseInControllersRule` | ADR-0009 | `forbidInlineArrayJsonResponseInControllers.arrayPayload` | v0.8.0 |
| `ForbidRawExceptionMessageInResponseRule` | War-room §Explicit over implicit + info-disclosure hardening | `forbidRawExceptionMessageInResponse.rawMessageInResponse` | v0.8.0 |
| `ForbidSentinelFallbackOnNarrowingHelperRule` | War-room §Explicit over implicit + fail-closed data integrity | `forbidSentinelFallbackOnNarrowingHelper.sentinelFallback` | v0.11.0 |
| `LogRule` | ADR-0001 §Append-only | `logRule.logModification` | v0.1.0; static `destroy()` / `forceDestroy()` v0.3.0; the method markers v0.15.0 |
| `LogBuilderTruncateRule` | ADR-0001 §Append-only | `logRule.logModification` (shared with `LogRule`) | v0.3.0; `delete()` / `update()` / `upsert()` / `forceDelete()` and the method markers v0.15.0 |
| `EnforceAuditSnapshotOnRetryRule` | ADR-0001 §Snapshot-on-Retry Safety | `enforceAuditSnapshotOnRetry.firstStatementMustResetState` | v0.2.0; `App\Audit` and the one-hop logger seam v0.15.0 |
| `EnforceAuditTransactionScopeRule` | ADR-0029 | `enforceAuditTransactionScope.nonTransactionalMutationInClosure` | v0.4.0 |
| `ForbidEloquentMutationInControllersRule` | ADR-0011 + ADR-0019 | `forbidEloquentMutationInControllers.eloquentMutationInController` | v0.4.0 |
| `EnforceResourceDataValidatorOptInRule` | ADR-0009 §EAGER_LOAD validator opt-in | `enforceResourceDataValidatorOptIn.missingValidatorCall` | v0.3.0; `EAGER_LOAD` v0.15.0 |
| `ForbidRelationLoadInResourceDataRule` | ADR-0009 (amendment 2026-07-03) | `forbidRelationLoadInResourceData.loadsOwnRelation` | v0.15.0 |
| `EnforceFormRequestToDtoRule` | ADR-0012 §FormRequest → DTO Flow | `enforceFormRequestToDto.missingToDtoMethod` | v0.4.0 |
| `EnforceCurrentUserAttributeRule` | War-room §Explicit over implicit | `enforceCurrentUserAttribute.useAttributeInsteadOfRequestUser` | v0.4.0 |
| `ForbidUntimedHttpClientRule` | War-room §Explicit HTTP timeouts (#8) | `forbidUntimedHttpClient.missingTimeout` | v0.9.0 |
| `EnforceAuditModelProtectionsRule` | ADR-0001 §Append-only | `enforceAuditModelProtections.hasFactoryForbidden` / `.softDeletesForbidden` / `.updatedAtNotDisabled` | v0.7.0 |
| `EnforceActionResultDtoRule` | ADR-0020 + ADR-0011 | `enforceActionResultDto.arrayReturnFromExecute` | v0.8.0 |
| `ForbidCredentialCastBypassRule` | War-room §Explicit over implicit (#1) + §Rotation-invariant credential handling (#10) | `forbidCredentialCastBypass.castBypassedByBuilderWrite` / `.modelSourceUnreadable` / `.castMapIncomplete` / `.configuredModelMissing` | v0.9.0 INERT; the parser fix v0.10.0, so a consumer still on `^0.9` runs the inert wiring; encrypting class casts and the `parent::casts()` override order v0.11.0 |
| `ForbidAdHocDateParsingRule` | ADR-0020 Amd 1 (Semantic Boundary Types) + ADR-0031 | `forbidAdHocDateParsing.stringParsedOutsideBoundary` | v0.9.0 |
| `ForbidCredentialDerivedCacheKeyRule` | War-room §Rotation-invariant cache keys (#10) | `forbidCredentialDerivedCacheKey.keyFromEncryptedAttribute` / `.castMapUnreadable` | v0.11.0 |
| `ForbidSwallowedBroadExceptionRule` | War-room §Explicit over implicit (#1); adjacent to ADR-0048 | `forbidSwallowedBroadException.swallowed` | v0.12.0 |
| `ForbidPlaceholderBodyRule` | War-room §Explicit over implicit (#1) | `forbidPlaceholderBody.elidedCode` / `.notImplemented` | v0.12.0 |
| `ForbidMixedConfigInjectionRule` | ADR-0016 § Type Safety | `forbidMixedConfigInjection.untypedConfigParameter` | v0.14.0 |
| `ForbidNegatedMultiValueExpectationRule` | War-room §The Claim Gate — Choose the assertion that can fail | `forbidNegatedMultiValueExpectation.severalValues` / `.valueInSecondPlace` | v0.14.0; `.valueInSecondPlace` v0.16.0 |
| `ForbidArrayFillableModelRule` | ADR-0019 | `forbidArrayFillableModel.massAssignmentDeclared` | v0.15.0 |
| `ForbidPreviousExceptionChainRule` | NEN 7510 / AVG | `forbidPreviousExceptionChain.chained` | v0.15.0 |
| `ForbidDeadCommandParametersRule` | War-room §Explicit over implicit (#1) | `forbidDeadCommandParameters.neverRegistered` | v0.15.0 |
| `ForbidBlindAssertNothingSentRule` | War-room §The Claim Gate — Choose the assertion that can fail | `forbidBlindAssertNothingSent.noPlainFake` / `.plainFakeFirst` / `.emptiedRecord` | v0.16.0 |
| `ConnectionTransactionReturnTypeExtension` | (type extension, no rule) | — | v0.1.0 |

What each rule flags, and why, is in its class docblock and the README. What neither holds:

- `ForbidCredentialCastBypassRule`: the package's own suite cannot see a cleaning-parser regression, because `PHPStan\Testing\TestCase.neon` overrides `currentPhpVersionSimpleParser!` to `@currentPhpVersionRichParser`, so a `RuleTestCase` never gets a stripped AST; reproducing one needs an injected parser that routes a file through the real `CleaningParser`. The merge-everything cast reading was wrong on 9 of the 23 shapes `CastDispatchShapes.php` first held, 8 of them false positives; the shape test computes its expectation from PHP itself. Seed lokalekeuze PR #65.
- `ForbidAdHocDateParsingRule`: 30 of 354 crit findings in one week were date- or cursor-bound.
- `ForbidCredentialDerivedCacheKeyRule`: seed laravel-skeleton PR #48.
- `ForbidMixedConfigInjectionRule`: measured 2026-11-13, lokalekeuze 16 of 71 `#[Config]` sites, btc-dash 3 of 36, medialab 0 of 6.
- `ConnectionTransactionReturnTypeExtension`: two instruments, two claims. The unit suite catches a missing registration on any tree (`ConnectionTransactionReturnTypeExtensionTest` analyses a connection that re-declares the Laravel 12 `@return mixed` signature); `check-lowest-laravel` proves the extension load-bearing on the real `illuminate/* ^12` `ConnectionInterface`.

Phase 2 expands the rule set: `EnforceAuditSnapshotOnRetryRule` (ADR-0001 §Snapshot-on-Retry Safety) was the first Phase 2 addition, promoted from cross-territory Pest arch tests (emmie PR #187, entreezuil PR #139, ublgenie PR #166, kendo PR #1029). `EnforceResourceDataValidatorOptInRule` (ADR-0009 §EAGER_LOAD validator opt-in) is the second Phase 2 addition, promoted from kendo PR #1084 under war-room enforcement queue #55. `EnforceFormRequestToDtoRule` (ADR-0012) is the third Phase 2 addition, promoted from entreezuil's `tests/Arch/FormRequestsTest.php` under the same queue #55 (instance 2). `EnforceExplicitHydrationRule` (ADR-0019) is the next Phase 2 candidate.

**Shipped PHPStan settings, not rules.** `extension.neon` also sets `reportIgnoresWithoutComments: true`, PHPStan's own option: an inline `@phpstan-ignore id` without `(reason)` is `ignore.noComment`, and `@phpstan-ignore-line` / `@phpstan-ignore-next-line` are `ignore.allLineErrors` whatever text follows. A consumer's `phpstan.neon` overrides it. `ReportIgnoresWithoutCommentsTest` reads it through the container's `FileAnalyser`, because a `RuleTestCase` builds its analyser with the option hard-coded off; `ReportIgnoresWithoutCommentsConsumerOverrideTest` pins the consumer override.

## Conventions

- **Namespace:** `ScriptDevelopment\PhpstanWarroomRules\` (PSR-4, `src/`).
- **Action namespace assumption:** Rules that scope to Actions match `App\Actions\*` — Laravel convention used by every consuming territory. If we onboard a territory with a different actions namespace, lift this into a parameter rather than fork.
- **Namespace prefixes match on the `\` boundary,** through `Support\NamespacePrefix` — `App\Actions` contains `App\Actions\Billing` and never `App\ActionsLegacy`, compared case-folded because PHP resolves namespace names case-insensitively; a configured prefix is normalised once in the constructor. `NamespacePrefixTest` fails on a bare `str_starts_with($namespace, …)` anywhere in `src/Rules/` or `src/Collectors/` (WR-1291).
- **Method names are compared folded** — PHP dispatches them case-insensitively, so a rule lower-cases the call's identifier (`Identifier::toLowerString()`) and compares it against a lower-case vocabulary, while the error names the identifier as written. `MethodNameVocabularyTest` fails on a camelCase entry in any constant named `*_METHOD`, `*_METHODS`, `*_METHOD_NAME`, `*_VERBS`, `*_SINKS` or `*_READERS`, so name a new method list to that convention (WR-2188, WR-1291).
- **Function and class names are compared folded too** — PHP resolves both case-insensitively. A function name read off a call folds with `Name::toLowerString()` against a lower-case name; a class name read off the source (`$scope->resolveName()`, a parameter's type) is compared through `Support\ClassName`. `MethodNameVocabularyTest` reads `*_FUNCTIONS` and `*_HELPER` constants too and fails on a function name compared as written; `ClassNameTest` fails on a class name compared as written (PWR-0023).
- **A new rule, collector or type extension is registered in `extension.neon`,** the only file consumers include; a class left out of its `services:` list runs nowhere while every rule test still passes, because each constructs its rule directly. `ExtensionRegistrationTest` fails until it is: it holds every instantiable class under `src/` implementing `Rule`, `Collector` or `DynamicMethodReturnTypeExtension` equal to the registered set in both directions, checks each carries its kind's tag, and requires every other `src/` class to be named in its `HELPERS` list. A new kind of extension fails it until `SERVICE_TAGS` names that interface. The dead-code usage providers (`MemberUsageProvider`) are the exception: they are registered in the opt-in `dead-code.neon`, and the test fails if `extension.neon` registers one or gains an `includes:`.
- **Doctrine source in docblock:** Every rule's class-level docblock names its doctrine source (ADR or war-room principle). When a rule is added, the docblock is the contract.
- **Error identifiers read `cameLCase.cameLCase`,** and `RuleIdentifierConventionTest` checks that **per rule file** — every file in `src/Rules/` must contribute at least one identifier the test can read, and one that hands `identifier()` an expression it cannot resolve fails by name. It used to scan all rules into one list and assert only that the list was non-empty, which stayed true while `EnforceAuditModelProtectionsRule` (three identifiers routed through a private helper) contributed nothing at all (WR-0853). An identifier that is not a literal must be a string constant of the same class; there is no exemption list, deliberately.
- **No territory-specific exceptions hardcoded.** Per-territory false positives are suppressed via consumer `phpstan.neon` `ignoreErrors`, never by name in the rule code. (See LogRule history: emmie's hardcoded `Terminology::class` exception was dropped during package promotion.)

## Commands

| Command | Purpose |
|---|---|
| `composer test` | Run PHPUnit tests against rule fixtures |
| `composer test:coverage` | PHPUnit with clover coverage output (`build/logs/clover.xml`) |
| `composer coverage:check` | Line-coverage threshold gate (`bin/coverage-check.php`), at 90 % |
| `composer mutation` | Run Infection mutation testing (developer-facing, `--threads=max --show-mutations`) |
| `composer mutation:ci` | Run Infection with `--logger-github` for inline PR annotations + threshold gate. `--with-uncovered` mutates lines no test reaches too and counts them as escaped against `--min-msi` (75), so deleting a test lowers the score; `--min-covered-msi` (80) leaves them out (PWR-0016, PWR-0017) |
| `composer phpstan` | Self-analysis on the package's own source |
| `bin/dead-code-gate <base> <config>` | Ships to consumers as `vendor/bin/dead-code-gate`: fails a change that adds dead code (README, Dead-code detection) |
| `composer format` | Pint write |
| `composer format:check` | Pint check |

## CI

`.github/workflows/ci.yml` runs four jobs, all rolled up into the single required check `ci-passed`:

| Job | Matrix | Runs |
|---|---|---|
| `check` | PHP `8.4`, `8.5` | audit + format + phpstan + coverage + coverage gate; mutation on the `8.4` leg only. Installs the locked versions from `composer.lock`. |
| `check-lowest-laravel` | PHP `8.4`, `8.5` × `illuminate/* ^12.0` | phpstan + tests only. |
| `check-production-tree` | PHP `8.4`, `--no-dev` install | phpstan only, on the tree a consumer actually installs. |
| `release-steps` | none | `bin/release-steps-check.sh`: runs `release.yml`'s three shell steps, read out of the workflow, against fixture changelogs, tags and repositories, with a stub `gh`. |

`ci-passed` requires every upstream lane to report `success`. It previously failed only on `failure` or `cancelled`, so a **skipped** lane passed the rollup — nothing skips today, but `ci-passed` is the only required check on `main`, so the first `if:` added upstream would have hollowed the gate out while still reporting green (WR-0852).

**Mutation runs once, and a pull request mutates only what its diff reaches (WR-1790).** Mutant outcomes were identical mutant-for-mutant on the two PHP legs, so Infection runs on `8.4` alone. On `push` to `main` it mutates all of `src/`. On `pull_request`, `bin/mutation-scope.php` reads the merge ref's diff against its first parent and prints `FULL`, `NONE` or one `SCOPED <src file>` line per file: a changed `src/Rules/`, `src/Type/` or `src/Collectors/` file is scoped whole-file; a changed test is scoped to every package class it `use`s, from any `src/` folder; a changed fixture to the classes imported by every test naming its `Fixtures/<Dir>`; `*.md`, `LICENSE`, `.gitignore`, `CODEOWNERS`, `dependabot.yml` and `release.yml` are inert; **anything it cannot map is `FULL`** — any other `src/` file, config, `composer.*`, `extension.neon`, `tests/Support/`, deletions, and any fixture declaring a namespace outside `App\` (the classmapped framework stubs every test loads). The `--min-msi` / `--min-covered-msi` in `composer mutation:ci` apply to whichever set ran, so a scoped run holds the touched files to 75 on their own — on the full run at `bf26e4f` every file but one cleared it, the lowest `LogRule` at 78.79 %. That one, `ConnectionTransactionReturnTypeExtension`, scored 33.33 % because its test analysed the fixture in a data provider, which runs before coverage is collected; with the analysis in the test body it scores 100 % (PWR-0015). `tests/Bin/MutationScopeTest.php` drives the script against a throwaway git repository, one case per branch (PWR-0016). What mapping by import cannot see — a fixture class reached by name through the classmap from another rule's test — is caught by the full run on `main`, after merge.

**Why the second job exists (WR-0855):** the package supports `illuminate/* ^12 || ^13`, but a PHP-only matrix always resolves to the highest major, so the lower of the two supported majors was never exercised — and `ConnectionTransactionReturnTypeExtension`'s entire reason for existing is a `@return mixed` annotation that Laravel 13 no longer carries. The job asserts the resolved major really is 12 before analysing; a silent fallback to 13 would make the leg pass for the wrong reason.

**Laravel 11 support was dropped (WR-0860, Commander ruling 2026-08-24).** The manifest advertised `^11.0` that Composer refuses to install: CVE-2026-48019's advisory covers all of `>=11.0.0,<12.0.0` and 11.x is past its security window, so `audit.block-insecure` rejects every 11.x release of `illuminate/mail` (measured — `composer update` exits 2 naming `v11.0.0, ..., v11.51.0`). Since no consumer runs Laravel 11, the constraint was removed rather than worked around. **Laravel 12 is now both the declared floor and the `check-lowest-laravel` pin — keep those two in step.**

**Why the third job exists (WR-0854):** six rules name an `illuminate/http` or `symfony/http-kernel` FQCN as an analysis anchor, and neither package is a dependency — those classes exist here only as hand-written fixtures under `tests/Fixtures/`, which `autoload-dev` classmaps. `composer phpstan` was therefore green against a tree no consumer ever installs, and reported **7 `class.notFound`** the moment the dev autoloader was removed. The anchors are now declared for analysis in `stubs/analysis-anchors.php` (wired through `phpstan.neon.dist`'s `scanFiles`, which `extension.neon` does not include, so consumers are untouched), and this job installs `--no-dev` and analyses. It first asserts a fixture-declared class is **not** autoloadable — without that control the job reports a clean analysis both when the production tree is sound and when the fixtures have crept back into the runtime autoloader. `stubs/dead-code-detector.php` declares the same way the surface of the suggested `shipmonk/dead-code-detector` that `src/DeadCode/` uses.

**Why the anchors are `::class` and not FQCN strings.** Pint's `class_keyword` fixer calls `class_exists()` on every string literal and rewrites the resolvable ones back to `::class`; the Pint phar bundles five of the six, and half-bundles `Illuminate\Foundation\Http\FormRequest` so a literal for it makes `composer format` fatal outright. A plain FQCN string does not survive a format run, which is why the anchors are declared to PHPStan instead.

## Versioning

SemVer per ADR-0021:

- **Major** — new errors in code that previously passed.
- **Minor** — new rules added, or new options without changing defaults.
- **Patch** — bug fixes, false-positive narrowing, performance.

**Pre-1.0 (`0.x`) convention:** within `0.x` the package treats minor bumps as breaking, because Composer's `^0.x` caret locks at minor. A v0.2.0 release does not propagate to consumers pinned `^0.1.0` — they must update their pin to `^0.2` (or a wider constraint that crosses minor). Current pins per consumer are tracked in `campaigns/phpstan-warroom-rules/2026-05-06-first-contact-wave.md` § Outcome.

**Today (v0.x):** consuming territories pin `^0.{minor}` (e.g. `^0.2`). Each minor bump requires a coordinated consumer-side pin update. The CHANGELOG `[Unreleased]` block tracks each pending bump's audit demands.

**At 1.0 (when stability target is met):** consuming territories pin `^1.0` and inherit minor + patch automatically. Any rule that would surface new errors in already-clean code waits for a major bump.

## Release process

- `main` is always release-ready.
- Pull requests must update `CHANGELOG.md` under an `[Unreleased]` section.
- A release PR moves `[Unreleased]` to a versioned heading and tags the merge commit (`v1.x.y`).
- Tag with `git tag -a`, so the tag records who made it and when.
- Packagist's webhook picks up the tag push and publishes the version. That happens whatever `release.yml` does: the workflow runs on the same push and creates the GitHub release from the matching CHANGELOG entry, after its `verify` job passes.
- `verify` is a subset of the PR gate, not a re-run of it — format check, phpstan and the unit suite on PHP `8.4` and `8.5`, installed from `composer.lock`. It omits `composer audit`, the coverage threshold, mutation testing, `check-lowest-laravel` and `check-production-tree`. A red `verify` withholds the GitHub release only; it cannot withdraw or prevent the Packagist version.
- The gate on what consumers install is therefore `ci-passed` on the tagged commit **before** the tag is pushed. Tag the merge commit of a release PR on `main`, which `ci-passed` gated at merge. No workflow can stop a `v*` tag pushed from any other commit; only a repository tag rule restricting who may create `v*` tags can.

## War Room ADR Projections

> Distilled operational rules from cross-project Architecture Decision Records.
> Canonical full ADRs at [adrs.script.nl](https://adrs.script.nl). This section is owned by the war room — do not edit directly.
> Last synced: 2026-08-11 (ADR projections). Release-status markers in this section updated by the war room 2026-11-09 for v0.12.0.

### Applicable

- **ADR-0015 (ADR Governance)** — this section exists because ADR-0015 mandates it for non-BIO territories.
- **ADR-0021 (Canonical PHPStan Rules Package)** — this territory is the implementation. Doctrine source: ADR-0021 §Doctrine source in docblock, §Identifier convention, §No territory-specific exceptions, §Action namespace assumption, §Versioning, §Release process. Self-quality contract documented above.

### Non-applicable (the rules ship, the package does not consume them)

> Each bullet's rule→doctrine mapping is authoritative per the rule class's docblock "Doctrine source" line (ADR-0021 §Doctrine source in docblock).

- ADR-0001 (Audit Logging) — package distributes `LogRule` + `LogBuilderTruncateRule` (both §Append-only), `EnforceAuditSnapshotOnRetryRule` (§Snapshot-on-Retry Safety), and `EnforceAuditModelProtectionsRule` (§Append-only — flags audit-log models, discovered by shape, that use `HasFactory` / `SoftDeletes` or fail to disable `updated_at`; a denylist inversion of the consumer-side audit-model arch tests, shipped v0.7.0); does not itself maintain audit logs.
- ADR-0002 (Cascade Deletion) — no application surface.
- ADR-0009 (Unified ResourceData Pattern) — package distributes `EnforceResourceDataValidatorOptInRule` (§EAGER_LOAD validator opt-in, shipped in v0.3.0), `ForbidResourceWrappedInJsonResponseRule` (resources own their own response serialization — bans wrapping a `JsonResource` in `response()->json()` / `new JsonResponse()` inside controllers, shipped v0.5.0), and `ForbidInlineArrayJsonResponseInControllersRule` (the inverse — bans building the base `JsonResponse` / `response()->json()` from an ARRAY payload inside controllers; response shapes belong to a Resource / dedicated JsonResponse subclass, shipped v0.8.0); does not itself ship API resources.
- ADR-0011 (Action Class Architecture) — package distributes `EnforceActionTransactionsRule` + `ForbidDatabaseManagerInActionsRule`, and `ForbidEloquentMutationInControllersRule` (ADR-0011 + ADR-0019, shipped v0.4.0); itself has no Actions.
- ADR-0012 (FormRequest → DTO) — package distributes `EnforceFormRequestToDtoRule` (§FormRequest → DTO Flow, shipped v0.4.0; `toDtos()` plural support v0.6.1); itself has no HTTP surface.
- ADR-0014 (Domain-Driven Frontend) — no frontend.
- ADR-0016 (Config Attribute Injection) — no Laravel container surface.
- ADR-0017 (Page Integration Tests) — no pages.
- ADR-0019 (Explicit Model Hydration) — package distributes `ForbidEloquentMutationInControllersRule` (ADR-0011 + ADR-0019, shipped v0.4.0) covering the controller mutation surface; itself has no models. (The earlier Phase-2 `EnforceExplicitHydrationRule` candidate has been subsumed by the controller-mutation rule for the controller surface; a broader application-wide hydration rule remains a future candidate.)
- ADR-0020 (Input/Result DTO Split) — package distributes `EnforceActionResultDtoRule` (bans an `array` native return type on `App\Actions\*` `execute()` — a compound result is a Result DTO, not a bag of string keys; ADR-0020 + ADR-0011, shipped v0.8.0); itself has no DTOs.
- ADR-0024 (Automated External Provisioning) — no provisioning surface.
- ADR-0029 (Audit Row Durability Contract) — package distributes `EnforceAuditTransactionScopeRule` (§Decision rule 3 — flags non-transactional state mutations inside `transaction(...)` closures in `App\Actions\*`, shipped v0.4.0); itself maintains no audit rows.

### War-room Architectural Principle rules (no published ADR)

- **Explicit over implicit** — package distributes `ForbidAbortHelperRule` (bans `abort()` / `abort_if()` / `abort_unless()`; shipped), `EnforceCurrentUserAttributeRule` (flags `Request::user()` / `Auth::user()` / `auth()->user()` in `App\Http\Controllers`, steering to the `#[CurrentUser]` container attribute per Architectural Principle #9; shipped v0.4.0), `ForbidHttpExceptionInActionsRule` (type-aware sibling of `ForbidAbortHelperRule` — bans throwing the `Symfony\…\HttpException` family from `App\Actions\*`; HTTP status concerns belong to the HTTP layer per Principles #1 + #3; `ValidationException` deliberately out of scope; shipped v0.5.0), `ForbidResourceWrappedInJsonResponseRule` (bans wrapping a `JsonResource` in `response()->json()` / `new JsonResponse()` inside controllers per Principle #1 + ADR-0009; shipped v0.5.0), and `ForbidRawExceptionMessageInResponseRule` (bans a raw `Throwable::getMessage()` — or the `Throwable` itself — reaching a client-facing response sink per Principle #1 + information-disclosure hardening for the ISO 27001 / AVG / NEN 7510 consumers; default sink `Laravel\Mcp\Response::error`, configurable via `rawExceptionMessageSinks`; server-side logging never flags; `// @leak-safe:` exemption; shipped v0.8.0). These enforce war-room §Architectural Principles (some also touching numbered ADRs) — each rule's docblock "Doctrine source" line names its authority.
- **Rotation-invariant credential handling (#10) + Explicit over implicit (#1)** — package distributes `ForbidCredentialCastBypassRule` (flags a `hashed` / `encrypted` / `encrypted:*` or encrypting class cast column named as a key in a query-builder write payload, where the cast never fires and the raw credential reaches SQL; the model path is structurally silent because a `Model` receiver never matches the builder/relation type gate. `DB::table()` resolution is opt-in via `credentialCastTableModels` — a model is never inferred from a table name. Cast resolution mirrors PHP's own member resolution (one surviving `$casts` property declaration; a single virtual dispatch for `casts()`, walking upward only through `parent::casts()`), because merging every declaration in the ancestry invents casts that do not exist at runtime. ISO 27001 A.5.33 / AVG relevance on the compliance consumers. Seed lokalekeuze PR #65, war-room enforcement queue #217; shipped in v0.9.0).
- **Explicit HTTP timeouts (#8)** — package distributes `ForbidUntimedHttpClientRule` (flags an `Http` facade / injected `Illuminate\Http\Client\Factory` chain reaching a send verb without an explicit request timeout, per Architectural Principle #8; the AST-aware, omission-closing successor to the per-territory `ExternalHttpTimeoutTest` named-list Pest tests — conservative single-expression detection, declines split/helper-built chains + Guzzle/SDK surfaces; COMPLEMENTS the named-lists rather than replacing them; shipped in v0.9.0). Seed: war-room enforcement queue #58.

### War-room internal ADRs

- ADR-0005 (Spy System) / ADR-0007 (Soldiers) / ADR-0010 (Squads) — these govern the war-room agent fleet that operates *on* this territory; not consumed by the package itself.

## What this territory does NOT do

- Does not enforce its rules on itself's source code beyond syntactic correctness — the rules target Laravel application code (`App\Actions`, `App\*`), not a static-analysis package.
- Does not ship operational PHP code or services. It is a static-analysis library only.
- Does not maintain a documentation site. Doctrine lives in `adrs.script.nl`; usage docs live in `README.md`.
