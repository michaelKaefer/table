<?php

namespace MichaelKaefer\Table\Tests\ColumnType;

use MichaelKaefer\Table\AccessorInterface;
use MichaelKaefer\Table\CellView;
use MichaelKaefer\Table\ColumnType\TextType;
use MichaelKaefer\Table\ColumnType\TreeType;
use MichaelKaefer\Table\Exception\CircularReferenceException;
use MichaelKaefer\Table\Exception\UnexpectedTypeException;
use MichaelKaefer\Table\Tables;
use MichaelKaefer\Table\TableType\TableType;
use MichaelKaefer\Table\Tests\BaseColumnTypeTestCase;
use MichaelKaefer\Table\Tests\Fixture\ColumnType\LinkType;
use MichaelKaefer\Table\Tests\Fixture\MenuItem;
use MichaelKaefer\Table\Tests\Fixture\MenuLink;
use MichaelKaefer\Table\Tests\Fixture\RoomDeskScreen;
use Symfony\Component\OptionsResolver\Exception\MissingOptionsException;
use Symfony\Component\PropertyAccess\PropertyPath;
use Symfony\Component\PropertyAccess\PropertyPathInterface;

final class TreeTypeTest extends BaseColumnTypeTestCase
{
    public const string TESTED_TYPE = TreeType::class;

    /**
     * @return array<int, MenuItem>
     */
    protected function getValidData(): array
    {
        return [new MenuItem('foo', [new MenuItem('bar')])];
    }

    protected function getTestOptions(): array
    {
        return ['children' => 'items'];
    }

    public function testBlockPrefixes(): void
    {
        $view = $this->createCellView(self::TESTED_TYPE, [], $this->getTestOptions());

        $this->assertSame(['tree', 'column'], $view->vars['block_prefixes']);
    }

    public function testChildrenIsRequired(): void
    {
        $this->expectException(MissingOptionsException::class);

        $this->createCellView(self::TESTED_TYPE, []);
    }

    public function testEmpty(): void
    {
        $this->assertSame([], $this->createCellView(self::TESTED_TYPE, [], $this->getTestOptions())->vars['value']);
    }

    public function testTree(): void
    {
        $home = new MenuItem('home');
        $about = new MenuItem('about', [new MenuItem('team'), new MenuItem('jobs', [new MenuItem('developer')])]);

        $nodes = $this->createCellView(self::TESTED_TYPE, [$home, $about], $this->getTestOptions())->vars['value'];

        $this->assertSame([
            'home' => [],
            'about' => ['team' => [], 'jobs' => ['developer' => []]],
        ], self::tree($nodes));
        $this->assertSame(['text', 'column'], self::cells($nodes)[0]->vars['block_prefixes']);
    }

    public function testNodeWithoutChildrenPropertyIsLeaf(): void
    {
        $nodes = $this->createCellView(self::TESTED_TYPE, [new MenuItem('group', [new MenuLink('link')]), new MenuLink('other')], $this->getTestOptions())->vars['value'];

        $this->assertSame(['group' => ['link' => []], 'other' => []], self::tree($nodes));
    }

    public function testScalarNodeIsLeaf(): void
    {
        $nodes = $this->createCellView(self::TESTED_TYPE, ['foo', 'bar'], $this->getTestOptions())->vars['value'];

        $this->assertSame(['foo' => [], 'bar' => []], self::tree($nodes));
    }

    public function testPropertyPathObject(): void
    {
        $nodes = $this->createCellView(self::TESTED_TYPE, $this->getValidData(), ['children' => new PropertyPath('items')])->vars['value'];

        $this->assertSame(['foo' => ['bar' => []]], self::tree($nodes));
    }

    public function testArrays(): void
    {
        $nodes = $this->createCellView(self::TESTED_TYPE, [['name' => 'foo', 'items' => [['name' => 'bar']]]], [
            'children' => '[items]',
            'entry_options' => ['property_path' => new PropertyPath('[name]')],
        ])->vars['value'];

        $this->assertSame(['foo' => ['bar' => []]], self::tree($nodes));
    }

    public function testClosure(): void
    {
        $nodes = $this->createCellView(self::TESTED_TYPE, [new MenuItem('foo', [new MenuItem('bar', [new MenuItem('baz')])])], [
            'children' => static fn (MenuItem $item): ?array => 'foo' === $item->name ? $item->items : null,
        ])->vars['value'];

        $this->assertSame(['foo' => ['bar' => []]], self::tree($nodes));
    }

    public function testIterator(): void
    {
        $nodes = $this->createCellView(self::TESTED_TYPE, new \ArrayIterator(['foo' => 'a', 'bar' => 'b']), [
            'children' => static fn (string $node): ?\Iterator => 'a' === $node ? new \ArrayIterator(['c']) : null,
        ])->vars['value'];

        $this->assertSame(['a' => ['c' => []], 'b' => []], self::tree($nodes));
    }

    public function testEntryTypeAndOptions(): void
    {
        $nodes = $this->createCellView(self::TESTED_TYPE, [new RoomDeskScreen(1, 'screen1')], [
            'children' => 'items',
            'entry_type' => LinkType::class,
            'entry_options' => ['attr' => ['class' => 'foo']],
        ])->vars['value'];

        $this->assertSame([['target' => 'book/1', 'label' => 'screen1']], self::cellValues($nodes));
        $this->assertSame(['link', 'column'], self::cells($nodes)[0]->vars['block_prefixes']);
        $this->assertSame(['class' => 'foo'], self::cells($nodes)[0]->vars['attr']);
    }

    public function testChildrenAreRenderedWithEntryOptions(): void
    {
        $nodes = $this->createCellView(self::TESTED_TYPE, $this->getValidData(), [
            'children' => 'items',
            'entry_type' => TextType::class,
            'entry_options' => ['attr' => ['class' => 'foo']],
        ])->vars['value'];

        $vars = self::cells($nodes)[0]->vars;
        $this->assertArrayHasKey('tree_children', $vars);
        $children = $vars['tree_children'];

        $this->assertSame(['class' => 'foo'], self::cells($children)[0]->vars['attr']);
    }

    public function testNotIterable(): void
    {
        $this->expectException(UnexpectedTypeException::class);
        $this->expectExceptionMessageIs('The given value is not iterable. Value is of type string.');

        $this->createCellView(self::TESTED_TYPE, 'foo', $this->getTestOptions());
    }

    public function testChildrenNotIterable(): void
    {
        $this->expectException(UnexpectedTypeException::class);
        $this->expectExceptionMessageIs('The children of a node must be iterable or null. Children are of type string.');

        $this->createCellView(self::TESTED_TYPE, [new MenuLink('foo')], ['children' => 'name']);
    }

    public function testCircularReference(): void
    {
        $about = new MenuItem('about');
        $about->items = [new MenuItem('team', [$about])];

        $this->expectException(CircularReferenceException::class);
        $this->expectExceptionMessageIs('Circular reference detected: a node of type MichaelKaefer\\Table\\Tests\\Fixture\\MenuItem is its own descendant.');

        $this->createCellView(self::TESTED_TYPE, [$about], $this->getTestOptions());
    }

    public function testSameNodeInSeveralBranches(): void
    {
        $team = new MenuItem('team');

        $nodes = $this->createCellView(self::TESTED_TYPE, [new MenuItem('about', [$team]), new MenuItem('jobs', [$team])], $this->getTestOptions())->vars['value'];

        $this->assertSame(['about' => ['team' => []], 'jobs' => ['team' => []]], self::tree($nodes));
    }

    public function testChildrenAreReadWithConfiguredAccessor(): void
    {
        $builder = Tables::createTableFactoryBuilder()->setAccessor(new class implements AccessorInterface {
            public function getValue(object|array $objectOrArray, ?PropertyPathInterface $propertyPath, ?callable $getter): mixed
            {
                return $objectOrArray instanceof MenuItem ? $objectOrArray->items : null;
            }

            public function isReadable(object|array $objectOrArray, ?PropertyPathInterface $propertyPath, ?callable $getter): bool
            {
                return 'kids' === (string) $propertyPath;
            }
        });

        $table = $builder->getTableFactory()->createBuilder(TableType::class, ['head' => false])
            ->add('menu', TreeType::class, ['children' => 'kids', 'property_path' => false])
            ->getTable();

        $cell = $builder->getTableViewFactory()->create($table, [[new MenuItem('about', [new MenuItem('team')])]])->vars['body'][0][0];

        $this->assertSame(['about' => ['team' => []]], self::tree($cell->vars['value']));
    }

    /**
     * Maps nodes to their values as keys and their children as values.
     *
     * @return array<string, mixed>
     */
    private static function tree(mixed $nodes): array
    {
        $tree = [];
        foreach (self::cells($nodes) as $cell) {
            self::assertArrayHasKey('tree_children', $cell->vars);
            $tree[self::label($cell)] = self::tree($cell->vars['tree_children']);
        }

        return $tree;
    }

    private static function label(CellView $cell): string
    {
        $value = $cell->vars['value'];

        return \is_string($value) || $value instanceof \Stringable ? (string) $value : throw new \LogicException(\sprintf('Expected a string value, got %s.', \get_debug_type($value)));
    }
}
