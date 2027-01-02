<?php

namespace MichaelKaefer\Table\Tests\Fixture;

class MenuLink
{
    public function __construct(
        public string $name,
    ) {
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
