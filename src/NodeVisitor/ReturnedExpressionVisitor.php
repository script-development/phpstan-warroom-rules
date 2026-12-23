<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\NodeVisitor;

use PhpParser\Node;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeVisitorAbstract;

/**
 * Marks the expression a `return` statement returns, since PHPStan gives a rule
 * no parent node. `ForbidSentinelFallbackOnNarrowingHelperRule` reads the mark
 * to tell a function's returned refusal from the same fallback anywhere else.
 */
final class ReturnedExpressionVisitor extends NodeVisitorAbstract
{
    public const string ATTRIBUTE = 'phpstanWarroomRulesReturned';

    public function enterNode(Node $node): null
    {
        if ($node instanceof Return_ && $node->expr !== null) {
            $node->expr->setAttribute(self::ATTRIBUTE, true);
        }

        return null;
    }
}
