<?php

declare(strict_types = 1);

// Stub of Pest's expectation surface for the NegatedMultiValueExpectation fixtures,
// with the real FQCNs and the declarations PHPStan reads: `$not` and `$each` as
// `@property` on `Pest\Expectation`, the assertions on `Pest\Mixins\Expectation`
// returning `self`, and the `@mixin` lines that join them. composer.json does not
// require pestphp/pest.

namespace Pest {
    use Pest\Expectations\EachExpectation;
    use Pest\Expectations\OppositeExpectation;

    /**
     * @property OppositeExpectation $not
     * @property EachExpectation     $each
     *
     * @mixin Mixins\Expectation
     */
    final class Expectation
    {
        public function __construct(
            public mixed $value,
        ) {}

        /**
         * @param array<int|string, mixed> $parameters
         */
        public function __call(string $method, array $parameters): self
        {
            return $this;
        }

        public function __get(string $name): mixed
        {
            return $this->value;
        }

        public function and(mixed $value): self
        {
            return new self($value);
        }

        public function not(): OppositeExpectation
        {
            return new OppositeExpectation($this);
        }
    }
}

namespace Pest\Mixins {
    /**
     * @mixin \Pest\Expectation
     */
    final class Expectation
    {
        public function toContain(mixed ...$needles): self
        {
            return $this;
        }

        public function toContainEqual(mixed ...$needles): self
        {
            return $this;
        }

        /**
         * @param iterable<array-key, mixed> $names
         */
        public function toHaveProperties(iterable $names, string $message = ''): self
        {
            return $this;
        }

        /**
         * @param array<array-key, mixed> $keys
         */
        public function toHaveKeys(array $keys, string $message = ''): self
        {
            return $this;
        }

        public function toHaveKey(int|string $key, mixed $value = null, string $message = ''): self
        {
            return $this;
        }

        public function toHaveProperty(string $name, mixed $value = null, string $message = ''): self
        {
            return $this;
        }

        public function toBeArray(string $message = ''): self
        {
            return $this;
        }
    }
}

namespace Pest\Expectations {
    use Pest\Expectation;

    /**
     * @mixin Expectation
     */
    final class OppositeExpectation
    {
        public function __construct(
            private readonly Expectation $original,
        ) {}

        /**
         * @param array<int|string, mixed> $arguments
         */
        public function __call(string $name, array $arguments): Expectation
        {
            return $this->original;
        }

        /**
         * @param array<array-key, mixed> $keys
         */
        public function toHaveKeys(array $keys): Expectation
        {
            return $this->original;
        }
    }

    /**
     * @mixin Expectation
     */
    final class EachExpectation
    {
        public function __construct(
            private readonly Expectation $original,
        ) {}

        /**
         * @param array<int|string, mixed> $arguments
         */
        public function __call(string $name, array $arguments): self
        {
            return $this;
        }

        public function __get(string $name): self
        {
            return $this;
        }
    }
}
