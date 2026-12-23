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
