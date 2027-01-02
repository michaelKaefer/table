<?php

namespace MichaelKaefer\Table\ColumnType;

use MichaelKaefer\Table\AbstractColumnType;
use MichaelKaefer\Table\CellContext;
use MichaelKaefer\Table\Exception\UnexpectedTypeException;
use MichaelKaefer\Table\TableView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @deprecated since michaelkaefer/table 1.4, use NestedTableType instead
 */
final class TableType extends AbstractColumnType
{
    public function __construct()
    {
        trigger_deprecation('michaelkaefer/table', '1.4', 'The column type "%s" is deprecated, use "%s" instead.', self::class, NestedTableType::class);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('table_type')
            ->setDefault('table_options', [])
            ->setAllowedTypes('table_type', ['string'])
            ->setAllowedTypes('table_options', ['array']);
    }

    /**
     * @param array{
     *     table_type: string,
     *     table_options: array<string, mixed>,
     *     ...<string, mixed>
     * } $options
     */
    public function transformData(mixed $data, array $options, CellContext $context): TableView
    {
        if (!\is_iterable($data)) {
            throw new UnexpectedTypeException(\sprintf('Could not build cell view for value of type "%s". Expected an iterable of rows.', \get_debug_type($data)));
        }

        return $context->createTableView($options['table_type'], $options['table_options'], $data);
    }
}
