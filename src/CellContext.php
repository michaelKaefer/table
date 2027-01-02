<?php

namespace MichaelKaefer\Table;

use Symfony\Component\PropertyAccess\PropertyPathInterface;

/**
 * Allows column types to build nested views at runtime to prevent circular
 * dependencies which would appear if the factories would be injected via the
 * constructor of column types.
 */
final readonly class CellContext
{
    /**
     * @internal
     */
    public function __construct(
        private CellViewFactory $cellViewFactory,
        private TableFactoryInterface $tableFactory,
        private TableViewFactoryInterface $tableViewFactory,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     * @param iterable<mixed>      $items
     */
    public function createTableView(string $tableType, array $options, iterable $items): TableView
    {
        return $this->tableViewFactory->create($this->tableFactory->create($tableType, $options), $items);
    }

    /**
     * @param array<string, mixed> $options
     * @param iterable<mixed>      $items
     *
     * @return array<int, CellView>
     */
    public function createCellViews(string $columnType, array $options, iterable $items): array
    {
        $entry = $this->cellViewFactory->resolveColumn(null, $columnType, $options);

        $cellViews = [];
        foreach ($items as $item) {
            $cellViews[] = $this->cellViewFactory->createCell($entry, $item, $this);
        }

        return $cellViews;
    }

    /**
     * Reads a property path with the accessor of the table factory, e.g. the children of a node of TreeType.
     *
     * @return mixed Null if the value is neither an object nor an array or the property path is not readable
     */
    public function getValue(mixed $objectOrArray, PropertyPathInterface $propertyPath): mixed
    {
        return $this->cellViewFactory->getValue($objectOrArray, $propertyPath);
    }
}
