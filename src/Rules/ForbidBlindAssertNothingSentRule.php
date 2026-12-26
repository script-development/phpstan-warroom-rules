<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Support\Facades\Http;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Case_;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Else_;
use PhpParser\Node\Stmt\ElseIf_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPUnit\Framework\Attributes\Test;
use ScriptDevelopment\PhpstanWarroomRules\Support\ClassName;

use function array_any;
use function array_filter;
use function array_values;
use function in_array;
use function preg_match;
use function str_starts_with;

/**
 * Forbids an `Http::assertNothingSent()` that can pass while a request was sent.
 *
 * Laravel's HTTP client records a request only while it is faked, so without any
 * `Http::fake()` the assertion passes whatever is sent. A fake for certain hosts
 * is not enough: under `Http::preventStrayRequests()` a request to another host
 * throws before it is recorded, and where the app swallows that exception the
 * assertion passes again. A plain `Http::fake()` answers, and so records, every
 * request.
 *
 * Its place matters. Laravel takes the first fake that answers, so a plain one
 * that comes before a patterned one switches the pattern off; that order is
 * reported as well. Every `Http::fake()` also empties what was recorded so far,
 * so one that runs after the code under test hides the request it should catch.
 * The rule reports that only where the fake is the statement right before the
 * assertion. In every other case it cannot tell where the tested code stands, so
 * a fake placed too late passes.
 *
 * An assertion is judged inside a test: the closure given to `it()` or `test()`,
 * or a PHPUnit test method. The fakes that count are those in the test before
 * the assertion, and those in the `beforeEach()` of the file or of a `describe()`
 * around the test, or in its class's own `setUp()`. A fake in a helper, a trait,
 * a parent class or `Pest.php` is not seen. One in a function inside the test, a
 * branch or a loop does not count, because nothing shows that it runs, unless the
 * assertion stands in there too. Such a test repeats the line. An assertion in a
 * helper or an `afterEach()` is not judged, because the rule cannot tell which
 * test it runs in. `'*'` as a key makes a fake a plain one.
 *
 * Doctrine source: war-room §The Claim Gate — Choose the assertion that can fail.
 *
 * @implements Rule<FileNode>
 */
final class ForbidBlindAssertNothingSentRule implements Rule
{
    private const string ASSERTION_METHOD = 'assertnothingsent';

    private const string FAKE_METHOD = 'fake';

    private const string SET_UP_METHOD = 'setup';

    private const array TEST_FUNCTIONS = ['it', 'test'];

    private const array GROUP_FUNCTIONS = ['describe'];

    private const array HOOK_FUNCTIONS = ['beforeeach'];

    private const string EVERY_URL = '*';

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $nodes = $node->getNodes();
        $assertions = self::httpCalls($nodes, self::ASSERTION_METHOD);

        if ($assertions === []) {
            return [];
        }

        $tests = [...self::closuresGivenTo($nodes, self::TEST_FUNCTIONS), ...self::testMethods($nodes)];
        $errors = [];

        foreach ($assertions as $assertion) {
            $test = self::innermostAround($tests, $assertion);

            if ($test === null) {
                continue;
            }

            if (self::standsRightAfterAFake($assertion, $test)) {
                $errors[] = RuleErrorBuilder::message(
                    'This Http::assertNothingSent() can never fail: the Http::fake() right before it empties the record of sent requests. Put the fake before the code this test runs.',
                )
                    ->identifier('forbidBlindAssertNothingSent.emptiedRecord')
                    ->line($assertion->getStartLine())
                    ->build();

                continue;
            }

            $error = self::judge($assertion, [
                ...self::setUpFakes($nodes, $test),
                ...array_filter(
                    self::fakesRunIn($test, $assertion),
                    static fn(StaticCall $fake): bool => $fake->getStartFilePos() < $assertion->getStartFilePos(),
                ),
            ]);

            if ($error !== null) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    /**
     * Whether a statement that is an `Http::fake()` comes before the assertion and no other statement starts or ends between.
     */
    private static function standsRightAfterAFake(StaticCall $assertion, Node $test): bool
    {
        $before = $assertion->getStartFilePos();
        $fakes = self::httpCalls([$test], self::FAKE_METHOD);
        $statements = new NodeFinder()->findInstanceOf([$test], Stmt::class);

        return array_any($statements, static fn(Stmt $fake): bool => $fake instanceof Expression
            && in_array($fake->expr, $fakes, true)
            && $fake->getEndFilePos() < $before
            && !array_any($statements, static fn(Stmt $other): bool => ($other->getStartFilePos() > $fake->getEndFilePos() && $other->getStartFilePos() < $before)
                || ($other->getEndFilePos() > $fake->getEndFilePos() && $other->getEndFilePos() < $before)));
    }

    /**
     * @param array<StaticCall> $fakes in the order they run
     */
    private static function judge(StaticCall $assertion, array $fakes): ?IdentifierRuleError
    {
        $plain = false;

        foreach ($fakes as $fake) {
            if (self::answersEveryRequest($fake)) {
                $plain = true;
            } elseif ($plain) {
                return RuleErrorBuilder::message(
                    'A plain Http::fake() comes before a patterned one in this test and switches it off: Laravel takes the first fake that answers. Put the plain Http::fake() after the patterned ones.',
                )
                    ->identifier('forbidBlindAssertNothingSent.plainFakeFirst')
                    ->line($assertion->getStartLine())
                    ->build();
            }
        }

        if ($plain) {
            return null;
        }

        return RuleErrorBuilder::message(
            'Http::assertNothingSent() can pass while a request was sent: only a plain Http::fake() records every request. Add Http::fake() to this test, after its patterned fakes, because Laravel takes the first fake that answers, and before the code the test runs, because a fake empties the record.',
        )
            ->identifier('forbidBlindAssertNothingSent.noPlainFake')
            ->line($assertion->getStartLine())
            ->build();
    }

    private static function answersEveryRequest(StaticCall $fake): bool
    {
        $callback = $fake->getArgs()[0] ?? null;

        if ($callback === null) {
            return true;
        }

        if ($callback->value instanceof ConstFetch) {
            return $callback->value->name->toLowerString() === 'null';
        }

        return $callback->value instanceof Array_ && array_any(
            $callback->value->items,
            static fn(Node\ArrayItem $item): bool => $item->key instanceof String_ && $item->key->value === self::EVERY_URL,
        );
    }

    /**
     * @param array<Node> $nodes
     *
     * @return list<StaticCall>
     */
    private static function setUpFakes(array $nodes, Node $test): array
    {
        $groups = self::closuresGivenTo($nodes, self::GROUP_FUNCTIONS);
        $fakes = [];

        foreach (self::closuresGivenTo($nodes, self::HOOK_FUNCTIONS) as $hook) {
            $group = self::innermostAround($groups, $hook);

            if ($group === null || self::contains($group, $test)) {
                $fakes = [...$fakes, ...self::fakesRunIn($hook, $test)];
            }
        }

        $class = self::innermostAround(new NodeFinder()->findInstanceOf($nodes, Class_::class), $test);

        foreach ($class instanceof Class_ ? $class->getMethods() : [] as $method) {
            if ($method->name->toLowerString() === self::SET_UP_METHOD) {
                $fakes = [...$fakes, ...self::fakesRunIn($method, $test)];
            }
        }

        return $fakes;
    }

    /**
     * The fakes in a test, a hook or a `setUp()`, without those that may not run: one inside a
     * further function, a branch or a loop counts only where the assertion stands in there too.
     *
     * @return list<StaticCall>
     */
    private static function fakesRunIn(Node $function, Node $assertion): array
    {
        $skippable = array_filter(
            self::partsThatMayNotRun($function),
            static fn(array $part): bool => !array_any($part, static fn(Node $node): bool => self::contains($node, $assertion)),
        );

        return array_values(array_filter(
            self::httpCalls([$function], self::FAKE_METHOD),
            static fn(StaticCall $fake): bool => !array_any(
                $skippable,
                static fn(array $part): bool => array_any($part, static fn(Node $node): bool => self::contains($node, $fake)),
            ),
        ));
    }

    /**
     * @return list<array<Node>>
     */
    private static function partsThatMayNotRun(Node $function): array
    {
        $parts = [];

        foreach (new NodeFinder()->findInstanceOf([$function], Node::class) as $node) {
            if ($node instanceof If_ || $node instanceof ElseIf_ || $node instanceof Else_ || $node instanceof Case_ || $node instanceof Catch_
                || $node instanceof Foreach_ || $node instanceof For_ || $node instanceof While_) {
                $parts[] = $node->stmts;
            } elseif ($node instanceof Ternary || $node instanceof MatchArm || $node instanceof BinaryOp
                || ($node instanceof FunctionLike && $node !== $function)) {
                $parts[] = [$node];
            }
        }

        return $parts;
    }

    /**
     * @param array<Node> $nodes
     *
     * @return list<StaticCall>
     */
    private static function httpCalls(array $nodes, string $method): array
    {
        return array_values(array_filter(
            new NodeFinder()->findInstanceOf($nodes, StaticCall::class),
            static fn(StaticCall $call): bool => $call->class instanceof Name
                && ClassName::is($call->class->toString(), Http::class)
                && $call->name instanceof Identifier
                && $call->name->toLowerString() === $method
                && !$call->isFirstClassCallable(),
        ));
    }

    /**
     * @param array<Node>  $nodes
     * @param list<string> $functions
     *
     * @return list<ArrowFunction|Closure>
     */
    private static function closuresGivenTo(array $nodes, array $functions): array
    {
        $closures = [];

        foreach (new NodeFinder()->findInstanceOf($nodes, FuncCall::class) as $call) {
            if (!$call->name instanceof Name || !in_array($call->name->toLowerString(), $functions, true) || $call->isFirstClassCallable()) {
                continue;
            }

            foreach ($call->getArgs() as $argument) {
                if ($argument->value instanceof Closure || $argument->value instanceof ArrowFunction) {
                    $closures[] = $argument->value;
                }
            }
        }

        return $closures;
    }

    /**
     * What PHPUnit runs as a test: a method named `test…`, or one marked `#[Test]` or `@test`.
     *
     * @param array<Node> $nodes
     *
     * @return list<ClassMethod>
     */
    private static function testMethods(array $nodes): array
    {
        return array_values(array_filter(
            new NodeFinder()->findInstanceOf($nodes, ClassMethod::class),
            static fn(ClassMethod $method): bool => str_starts_with($method->name->toString(), 'test')
                || preg_match('/@test\b/', $method->getDocComment()?->getText() ?? '') === 1
                || array_any(
                    $method->attrGroups,
                    static fn(Node\AttributeGroup $group): bool => array_any(
                        $group->attrs,
                        static fn(Node\Attribute $attribute): bool => ClassName::is($attribute->name->toString(), Test::class),
                    ),
                ),
        ));
    }

    /**
     * @template T of Node
     *
     * @param array<T> $candidates
     *
     * @return T|null
     */
    private static function innermostAround(array $candidates, Node $node): ?Node
    {
        $innermost = null;

        foreach ($candidates as $candidate) {
            if (self::contains($candidate, $node) && ($innermost === null || self::contains($innermost, $candidate))) {
                $innermost = $candidate;
            }
        }

        return $innermost;
    }

    private static function contains(Node $outer, Node $inner): bool
    {
        return $outer->getStartFilePos() <= $inner->getStartFilePos()
            && $outer->getEndFilePos() >= $inner->getEndFilePos();
    }
}
