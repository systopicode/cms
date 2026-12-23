<?php

declare(strict_types=1);

namespace Systopic\Cms\Tables\Blocks;

use DateTimeImmutable;
use Systopic\Cms\Blocks\BlockItem;
use Systopic\Cms\Blocks\Definition;
use Systopic\Cms\Queries\BlockTree\BlockTree;
use Systopic\Db\Schema\Schema;
use Systopic\Db\Scope;
use Systopic\Db\TableRow;
use Systopic\Db\Type\Text;
use Systopic\System\Tables\Nodes\Model as Node;
use Systopic\System\Tables\Nodes\Operator as NodeOperator;
use Systopic\System\Tables\Texts\Model as NodeText;
use Systopic\System\Tables\Users\Model as User;

/**
 * What the sections, layouts and blocks of a page can do — `cms_blocks`
 * with its nodes and texts.
 *
 * Stateless: the methods return what to save, the caller saves it, except
 * `remove()`, which deletes a branch in one transaction like page removal.
 *
 * Sections, layouts and blocks are one family of siblings: they are ordered
 * among themselves, apart from the pages and media below the same parent.
 */
final class Operator
{
    /** The node types of the family. */
    public const TYPES = Definition::KINDS;

    /**
     * A new entry of a definition, under the page or under a container of
     * its tree, at a position among the family (PHP_INT_MAX: last).
     *
     * @return list<TableRow> what to save: the node, the siblings that moved, the row
     */
    public static function create(Scope $scope, Definition $definition, int $pageNodeId, ?BlockItem $parent, int $index, ?int $userId): array
    {
        $parentNode = $parent?->node ?? Node::withId($pageNodeId);
        $node = new Node();
        $node->type = $definition->kind;
        $node->parentNode = $parentNode;
        $changed = NodeOperator::place(self::siblings($scope, (int) $parentNode->id), $node, $index);
        NodeOperator::inheritingAcl($node);   // the page's groups, like every node below it

        $block = new Model();
        $block->node = $node;
        $block->pageNode = Node::withId($pageNodeId);
        $block->template = $definition->name;
        $block->createdUser = $userId ? User::withId($userId) : null;
        $block->createdDate = new DateTimeImmutable();
        self::touch($block, $userId);

        return [$node, ...array_filter($changed, static fn(Node $n): bool => $n !== $node), $block];
    }

    /**
     * One place up (-1) or down (+1) among its siblings.
     *
     * @return list<TableRow> what to save
     */
    public static function move(Scope $scope, BlockItem $item, int $direction): array
    {
        [, $changed] = NodeOperator::move(self::siblings($scope, (int) $item->node->relationId('parentNode')), $item->node, $direction, static fn(Node $n): Node => $n);
        return $changed;
    }

    /**
     * Under another parent — a container of the same page or the page
     * itself (null) — at a position.
     *
     * @return list<TableRow> what to save
     */
    public static function moveTo(Scope $scope, BlockItem $item, int $pageNodeId, ?BlockItem $parent, int $index): array
    {
        $parentNode = $parent?->node ?? Node::withId($pageNodeId);
        $item->node->parentNode = $parentNode;
        $changed = NodeOperator::place(self::siblings($scope, (int) $parentNode->id), $item->node, $index);
        return in_array($item->node, $changed, true) ? $changed : [$item->node, ...$changed];
    }

    /**
     * The family below a node, in sibling order, hidden ones included.
     *
     * @return list<Node>
     */
    public static function siblings(Scope $scope, int $parentNodeId): array
    {
        return array_values(array_filter(
            NodeOperator::siblings($scope, $parentNodeId, null),
            static fn(Node $n): bool => in_array($n->type, self::TYPES, true),
        ));
    }

    /**
     * Set or clear properties (`props`) or placement values (`place`): NULL
     * takes the value out, so the default applies. Keys the definition does
     * not know are dropped on the way (they belonged to an older version).
     *
     * @param array<string, array<string, mixed>> $specs the definition's props or the parent's place
     * @param array<string, mixed> $values name => typed value or NULL
     * @return list<TableRow>
     */
    public static function withValues(Model $block, string $column, array $specs, array $values, ?int $userId): array
    {
        $current = BlockItem::decode($block->$column);
        if ($column === 'props') {
            $current = array_intersect_key($current, $specs);   // place keeps values of a former parent
        }
        foreach ($values as $name => $value) {
            if (!isset($specs[$name])) {
                continue;
            }
            if ($value === null) {
                unset($current[$name]);
            } else {
                $current[$name] = $value;
            }
        }
        $block->$column = $current === [] ? null : new Text((string) json_encode($current, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        self::touch($block, $userId);
        return [$block];
    }

    /**
     * A name for the page: a slug, unique among the names of the tree.
     * Empty clears it. Throws when it is taken.
     *
     * @return list<TableRow>
     */
    public static function withName(BlockTree $tree, BlockItem $item, string $wanted, ?int $userId): array
    {
        $name = self::slug($wanted);
        if ($name !== '' && !$tree->nameIsFree($name, $item->id)) {
            throw new \DomainException("The name '$name' is already used on this page.");
        }
        $item->block->name = $name === '' ? null : $name;
        self::touch($item->block, $userId);
        return [$item->block];
    }

    /** A free name from a label: `Peter Medaille` → `peter-medaille`, then `-2` … */
    public static function freeName(BlockTree $tree, string $label, int $exceptNodeId = 0): ?string
    {
        $base = self::slug($label);
        if ($base === '') {
            return null;
        }
        $name = $base;
        for ($i = 2; !$tree->nameIsFree($name, $exceptNodeId); $i++) {
            $name = "$base-$i";
        }
        return $name;
    }

    /** Lower case, a–z, 0–9 and `-`; umlauts spelled out. */
    public static function slug(string $value): string
    {
        $value = strtr(mb_strtolower(trim($value), 'UTF-8'), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) : $value;
        return trim((string) preg_replace('~[^a-z0-9]+~', '-', strtolower($ascii)), '-');
    }

    /**
     * The text of a field in a language: a new row, the changed row, or the
     * row to remove when it is emptied.
     *
     * @return array{0: list<TableRow>, 1: list<TableRow>} [save, remove]
     */
    public static function withText(BlockItem $item, string $field, string $lang, string $content, ?int $userId): array
    {
        $text = $item->texts[$field] ?? null;
        if ($text !== null && $text->languageIso !== $lang && $text->languageIso !== '*') {
            $text = null;
        }
        self::touch($item->block, $userId);
        if (trim($content) === '') {
            return [[$item->block], $text !== null ? [$text] : []];
        }
        if ($text === null) {
            $text = new NodeText();
            $text->node = $item->node;
            $text->languageIso = $lang;
            $text->fieldname = $field;
        }
        $text->content = new Text($content);
        return [[$text, $item->block], []];
    }

    public static function touch(Model $block, ?int $userId): void
    {
        $block->modifiedUser = $userId ? User::withId($userId) : null;
        $block->modifiedDate = new DateTimeImmutable();
    }

    /**
     * An entry and everything below it, for good: texts, rows, nodes. Media
     * below it move up to the page, so no file is lost.
     *
     * @return int how many entries went
     */
    public static function remove(Scope $scope, BlockItem $item, int $pageNodeId): int
    {
        // children before their parents (post-order): node_parent_node_id has a
        // foreign key, checked row by row
        $ids = [];
        $walk = static function (BlockItem $at) use (&$walk, &$ids): void {
            foreach ($at->children as $child) {
                $walk($child);
            }
            $ids[] = $at->id;
        };
        $walk($item);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $tables = [
            $nodes = Schema::tableNameOf(Node::class),
            $blocks = Schema::tableNameOf(Model::class),
            $texts = Schema::tableNameOf(NodeText::class),
        ];
        $types = implode(',', array_fill(0, count(self::TYPES), '?'));
        $scope->connection->transactional(static function ($connection) use ($ids, $marks, $pageNodeId, $nodes, $blocks, $texts, $types): void {
            $connection->run("UPDATE $nodes SET node_parent_node_id = ? WHERE node_parent_node_id IN ($marks) AND node_type NOT IN ($types)", [$pageNodeId, ...$ids, ...self::TYPES]);
            $connection->run("DELETE FROM $texts WHERE text_node_id IN ($marks)", $ids);
            $connection->run("DELETE FROM $blocks WHERE block_node_id IN ($marks)", $ids);
            foreach ($ids as $id) {
                $connection->run("DELETE FROM $nodes WHERE node_id = ?", [$id]);
            }
        });
        $scope->forget($tables);
        return count($ids);
    }

    /**
     * Before a branch of nodes is deleted for good (page removal): the
     * `cms_blocks` rows of its sections, layouts and blocks.
     *
     * @param list<int> $nodeIds
     */
    public static function forgetNodes(Scope $scope, array $nodeIds): void
    {
        if ($nodeIds === []) {
            return;
        }
        $blocks = Schema::tableNameOf(Model::class);
        $marks = implode(',', array_fill(0, count($nodeIds), '?'));
        $scope->connection->run("DELETE FROM $blocks WHERE block_node_id IN ($marks)", $nodeIds);
        $scope->forget([$blocks]);
    }
}
