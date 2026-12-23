<?php

declare(strict_types = 1);

// Minimal stand-ins for the framework classes the rule reads, classmap-loaded
// through autoload-dev. Bodies follow Laravel 13.48 only as far as the rule reads.

namespace Illuminate\Console\Attributes {
    use Attribute;

    #[Attribute(Attribute::TARGET_CLASS)]
    final class Signature
    {
        public function __construct(
            public string $signature,
        ) {}
    }
}

namespace Illuminate\Console {
    class Command
    {
        /** @var string|null */
        protected $signature;

        /** @var string|null */
        protected $name;

        public function __construct()
        {
            $this->configure();

            if (!isset($this->signature)) {
                $this->specifyParameters();
            }

            $this->configureDefaults();
        }

        protected function configure(): void {}

        protected function configureDefaults(): void {}

        protected function specifyParameters(): void
        {
            $this->getArguments();
            $this->getOptions();
        }

        /**
         * @return list<mixed>
         */
        protected function getArguments(): array
        {
            return [];
        }

        /**
         * @return list<mixed>
         */
        protected function getOptions(): array
        {
            return [];
        }
    }
}

namespace Illuminate\Database\Console\Seeds {
    use Illuminate\Console\Command;

    class SeedCommand extends Command
    {
        protected $signature = 'db:seed {--class=}';

        public function __construct(
            public object $resolver,
        ) {
            parent::__construct();
        }
    }
}

namespace Illuminate\Database\Console\Migrations {
    use Illuminate\Console\Command;

    class RollbackCommand extends Command
    {
        protected $signature = 'migrate:rollback';

        /**
         * @return list<mixed>
         */
        protected function getOptions(): array
        {
            return [['step', null, 4, '']];
        }
    }
}
