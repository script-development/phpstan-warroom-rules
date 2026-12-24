<?php

declare(strict_types = 1);

namespace App\Console\Commands\DeadCommandParameters;

use App\Console\Concerns\DeadCommandParameters\RegistersTenantsOption;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Console\Seeds\SeedCommand;

#[Signature('customers:seed {--dataset-size=}')]
final class OwnOverrideUnderSignature extends SeedCommand
{
    public function __construct(object $resolver)
    {
        parent::__construct($resolver);
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['dataset-size', null, 4, '']];
    }
}

// Its constructor shadows the trait's, which is the one that registers.
#[Signature('customers:migrate-fresh')]
final class TraitConstructorShadowed extends Command
{
    use RegistersTenantsOption;

    public function __construct()
    {
        parent::__construct();
        $this->addOption('drop-views');
    }
}

final class BothUnderSignatureProperty extends Command
{
    protected $signature = 'report:both';

    /**
     * @return list<mixed>
     */
    protected function getArguments(): array
    {
        return [['customer', 1, '']];
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

#[Signature('report:recursive-helper')]
final class RecursiveHelper extends Command
{
    public function __construct()
    {
        parent::__construct();
        $this->prepare();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }

    private function prepare(): void
    {
        $this->prepare();
    }
}

// Registering another instance registers nothing on this one.
#[Signature('report:registers-another')]
final class RegistersAnotherInstance extends Command
{
    public function __construct(self $other)
    {
        parent::__construct();
        $other->specifyParameters();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

abstract class StaticHelperParent extends Command
{
    public function __construct()
    {
        parent::__construct();
        static::prepare();
    }

    protected function prepare(): void
    {
        $this->specifyParameters();
    }
}

// static:: runs the override, which registers nothing.
#[Signature('report:overrides-static-helper')]
final class OverridesTheStaticHelper extends StaticHelperParent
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

// A closure the constructor never calls registers nothing.
#[Signature('report:registers-in-closure')]
final class RegistersOnlyInAClosure extends Command
{
    public function __construct()
    {
        parent::__construct();
        $later = function(): void {
            $this->specifyParameters();
        };
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

#[Signature('report:registers-in-anonymous-class')]
final class RegistersOnlyInAnAnonymousClass extends Command
{
    public function __construct()
    {
        parent::__construct();
        $later = new class extends Command {
            public function register(): void
            {
                $this->specifyParameters();
            }
        };
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

final class AssignsTheSignatureFirst extends Command
{
    public function __construct()
    {
        $this->signature = 'report:assigns-signature-first';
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

final class AssignsTheSignatureAfterAParentHelper extends Command
{
    public function __construct()
    {
        parent::configure();
        $this->signature = 'report:assigns-signature-after-a-parent-helper';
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

final class CallsAParentHelperAfterTheConstructor extends Command
{
    public function __construct()
    {
        $this->signature = 'report:calls-a-parent-helper-after-the-constructor';
        parent::__construct();
        parent::configure();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

abstract class ProtectedHelperParent extends Command
{
    public function __construct()
    {
        parent::__construct();
        $this->register();
    }

    protected function register(): void
    {
        $this->specifyParameters();
    }
}

#[Signature('report:overrides-a-protected-helper')]
final class OverridesTheProtectedHelper extends ProtectedHelperParent
{
    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }

    protected function register(): void {}
}

abstract class GrandparentWithAPrivateHelper extends Command
{
    private function register(): void
    {
        $this->specifyParameters();
    }
}

abstract class CallsAHelperItCannotSee extends GrandparentWithAPrivateHelper
{
    public function __construct()
    {
        parent::__construct();
        $this->register();
    }
}

// The grandparent's private helper is not the caller's own, so the command's runs.
#[Signature('report:overrides-a-grandparent-private-helper')]
final class OverridesAGrandparentPrivateHelper extends CallsAHelperItCannotSee
{
    public function register(): void {}

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}
