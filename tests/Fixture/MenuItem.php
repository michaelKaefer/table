<?php

namespace MichaelKaefer\Table\Tests\Fixture;

class MenuItem
{
    /**
     * @param array<int, MenuItem|MenuLink>|null $items Null for a link, which has no items
     */
    public function __construct(
        public string $name,
        public ?array $items = null,
    ) {
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
