<?php

namespace MichaelKaefer\Table\ColumnType;

use MichaelKaefer\Table\AbstractColumnType;
use MichaelKaefer\Table\CellContext;
use MichaelKaefer\Table\CellView;
use MichaelKaefer\Table\Exception\CircularReferenceException;
use MichaelKaefer\Table\Exception\UnexpectedTypeException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\PropertyAccess\PropertyPath;
use Symfony\Component\PropertyAccess\PropertyPathInterface;

final class TreeType extends AbstractColumnType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('children')
            ->setDefaults([
                'entry_type' => TextType::class,
                'entry_options' => [],
            ])
            ->setAllowedTypes('children', ['string', PropertyPathInterface::class, \Closure::class])
            ->setAllowedTypes('entry_type', ['string'])
            ->setAllowedTypes('entry_options', ['array'])
            ->setNormalizer('children', static fn (Options $options, string|PropertyPathInterface|\Closure $children): PropertyPathInterface|\Closure => \is_string($children) ? new PropertyPath($children) : $children)
            ->setInfo('children', 'The property path or closure that returns the children of a node; a node without them (null or not readable) is a leaf.')
            ->setInfo('entry_type', 'The column type of the nodes.')
            ->setInfo('entry_options', 'The options of the nodes.');
    }

    /**
     * @param array{
     *     children: PropertyPathInterface|\Closure(mixed): ?iterable<mixed>,
     *     entry_type: string,
     *     entry_options: array<string, mixed>,
     *     ...<string, mixed>
     * } $options
     *
     * @return list<CellView>
     */
    public function transformData(mixed $data, array $options, CellContext $context): array
    {
        if (!\is_iterable($data)) {
            throw new UnexpectedTypeException(\sprintf('The given value is not iterable. Value is of type %s.', \get_debug_type($data)));
        }

        return $this->createNodes($data, $options, $context, []);
    }

    /**
     * @param iterable<mixed> $nodes
     * @param array{
     *     children: PropertyPathInterface|\Closure(mixed): ?iterable<mixed>,
     *     entry_type: string,
     *     entry_options: array<string, mixed>,
     *     ...<string, mixed>
     * } $options
     * @param array<int, true> $ancestors The object ids of the nodes above, to detect cycles
     *
     * @return list<CellView>
     */
    private function createNodes(iterable $nodes, array $options, CellContext $context, array $ancestors): array
    {
        $nodes = \is_array($nodes) ? \array_values($nodes) : \iterator_to_array($nodes, false);
        $cells = \array_values($context->createCellViews($options['entry_type'], $options['entry_options'], $nodes));

        foreach ($nodes as $i => $node) {
            $children = $options['children'] instanceof \Closure ? ($options['children'])($node) : $context->getValue($node, $options['children']);

            if (null === $children) {
                $cells[$i]->vars['tree_children'] = [];

                continue;
            }

            if (!\is_iterable($children)) {
                throw new UnexpectedTypeException(\sprintf('The children of a node must be iterable or null. Children are of type %s.', \get_debug_type($children)));
            }

            $cells[$i]->vars['tree_children'] = $this->createNodes($children, $options, $context, self::withAncestor($ancestors, $node));
        }

        return $cells;
    }

    /**
     * @param array<int, true> $ancestors
     *
     * @return array<int, true>
     */
    private static function withAncestor(array $ancestors, mixed $node): array
    {
        if (!\is_object($node)) {
            return $ancestors;
        }

        $id = \spl_object_id($node);
        if (isset($ancestors[$id])) {
            throw new CircularReferenceException(\sprintf('Circular reference detected: a node of type %s is its own descendant.', \get_debug_type($node)));
        }

        return $ancestors + [$id => true];
    }
}
