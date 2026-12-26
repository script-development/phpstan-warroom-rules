<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode\Gate;

use RuntimeException;

/**
 * The dead-code check could not do its work, so it has no verdict.
 */
final class Broken extends RuntimeException {}
