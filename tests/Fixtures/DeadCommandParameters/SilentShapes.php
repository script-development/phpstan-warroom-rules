<?php

declare(strict_types = 1);

namespace App\Console\Commands\DeadCommandParameters;

use App\Console\Concerns\DeadCommandParameters\RegistersTenantsOption;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\Seeds\SeedCommand;

final class NoSignature extends Command
{
    protected $name = 'silent:no-signature';

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

#[Signature('silent:no-override {--force}')]
final class NoOverride extends Command {}

// Only the framework parent declares getOptions().
#[Signature('silent:framework-options')]
final class FrameworkDeclaredOptions extends RollbackCommand {}

#[Signature('silent:trait-constructor')]
final class TraitConstructorRuns extends Command
{
    use RegistersTenantsOption;
}

#[Signature('silent:own-constructor')]
final class OwnConstructorRegisters extends Command
{
    public function __construct()
    {
        parent::__construct();
        $this->specifyParameters();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

#[Signature('silent:helper')]
final class HelperRegisters extends Command
{
    public function __construct()
    {
        parent::__construct();
        $this->registerParameters();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }

    private function registerParameters(): void
    {
        self::specifyParameters();
    }

    /**
     * @param class-string<self> $class
     */
    private function dispatch(string $method, string $class): void
    {
        $this->{$method}();
        self::{$method}();
        $class::create();
    }
}

#[Signature('silent:configure')]
final class ConfigureRegisters extends Command
{
    protected function configure(): void
    {
        parent::configure();
        $this->specifyParameters();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

#[Signature('silent:configure-defaults')]
final class ConfigureDefaultsRegisters extends Command
{
    protected function configureDefaults(): void
    {
        $this->specifyParameters();
    }

    /**
     * @return list<mixed>
     */
    protected function getArguments(): array
    {
        return [['customer', 1, '']];
    }
}

abstract class RegisteringParent extends Command
{
    public function __construct()
    {
        parent::__construct();
        $this->specifyParameters();
    }
}

#[Signature('silent:parent-constructor')]
final class ParentConstructorRegisters extends RegisteringParent
{
    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

#[Signature('silent:parent-constructor-called')]
final class CallsTheRegisteringParent extends RegisteringParent
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

// Abstract: nothing runs it as written.
#[Signature('silent:abstract')]
abstract class AbstractUnderSignature extends Command
{
    abstract protected function forCustomer(): void;

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

final class NotACommand
{
    private string $signature = 'silent:not-a-command';

    /**
     * @return list<mixed>
     */
    private function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

function anonymousCommand(): Command
{
    return new class extends Command {
        protected $signature = 'silent:anonymous';

        /**
         * @return list<mixed>
         */
        protected function getOptions(): array
        {
            return [['force', null, 1, '']];
        }
    };
}

// The framework parent's constructor still runs Command's hooks.
#[Signature('silent:configure-under-framework-parent')]
final class ConfigureUnderAFrameworkParent extends SeedCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->specifyParameters();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['dataset-size', null, 4, '']];
    }
}

abstract class SelfHelperParent extends Command
{
    public function __construct()
    {
        parent::__construct();
        self::prepare();
    }

    protected function prepare(): void
    {
        $this->specifyParameters();
    }
}

// self:: runs the parent's helper, not the override.
#[Signature('silent:overrides-self-helper')]
final class OverridesTheSelfHelper extends SelfHelperParent
{
    protected function prepare(): void {}

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

#[Signature('silent:conditional-registration')]
final class RegistersConditionally extends Command
{
    public function __construct(bool $tenanted = true)
    {
        parent::__construct();

        if ($tenanted) {
            $this->specifyParameters();
        }
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

// Command::__construct() has already run without a signature.
final class AssignsTheSignatureLate extends Command
{
    public function __construct()
    {
        parent::__construct();
        $this->signature = 'silent:assigns-signature-late';
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

final class AssignsANullSignature extends Command
{
    public function __construct()
    {
        $this->signature = null;
        parent::__construct();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

// Only the signature decides; a name does not.
final class AssignsANameFirst extends Command
{
    public function __construct()
    {
        $this->name = 'silent:assigns-name-first';
        parent::__construct();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

final class AssignsAnotherInstancesSignature extends Command
{
    public function __construct(self $other)
    {
        $other->signature = 'silent:assigns-another-signature';
        parent::__construct();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

// Without the parent call nothing gives it a signature, nor registers anything.
final class NeverCallsTheParentConstructor extends Command
{
    public function __construct()
    {
        $this->prepare();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }

    private function prepare(): void {}
}

// An assignment under a condition is not read as a signature.
final class AssignsTheSignatureConditionally extends Command
{
    public function __construct(bool $tenanted = true)
    {
        if ($tenanted) {
            $this->signature = 'silent:assigns-signature-conditionally';
        }

        parent::__construct();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

// Property names are case-sensitive: this sets another property, not the signature.
final class AssignsTheSignatureInCapitals extends Command
{
    public function __construct()
    {
        $this->SIGNATURE = 'silent:assigns-signature-in-capitals';
        parent::__construct();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

final class AssignsTheSignatureAfterAConstructorInCapitals extends Command
{
    public function __construct()
    {
        parent::__CONSTRUCT();
        $this->signature = 'silent:assigns-signature-after-a-constructor-in-capitals';
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

abstract class PrivateHelperParent extends Command
{
    public function __construct()
    {
        parent::__construct();
        $this->register();
    }

    private function register(): void
    {
        $this->specifyParameters();
    }
}

// The parent's call binds to its own private helper, not the command's.
#[Signature('silent:shadows-a-private-helper')]
final class ShadowsThePrivateHelper extends PrivateHelperParent
{
    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }

    private function register(): void {}
}
