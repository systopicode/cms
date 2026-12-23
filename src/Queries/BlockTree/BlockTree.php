<?php

declare(strict_types=1);

namespace Systopic\Cms\Queries\BlockTree;

use Systopic\Cms\Blocks\BlockItem;
use Systopic\Cms\Blocks\Definitions;
use Systopic\Cms\Tables\Blocks\Model as Block;
use Systopic\Db\Schema\Provisioner;
use Systopic\Db\Scope;
use Systopic\System\Queries\MediaNodes\MediaNodes;
use Systopic\System\Tables\Medias\Media;
use Systopic\System\Tables\Nodes\Model as Node;
use Systopic\System\Tables\Texts\Model as NodeText;

/**
 * The sections, layouts and blocks of one page, as a tree — two statements,
 * once per request and language until something of it is written.
 *
 * The first read of a project creates `cms_blocks` (provisioner).
 */
final class BlockTree
{
    /**
     * @param list<BlockItem> $roots the entries right below the page
     * @param array<int, BlockItem> $byId node id => entry
     */
    /** @var array<int, list<Media>>|null node id => its media, loaded at the first ask */
    private ?array $media = null;

    private function __construct(
        private readonly Scope $scope,
        public readonly int $pageNodeId,
        public readonly string $lang,
        public readonly array $roots,
        public readonly array $byId,
    ) {}

    public static function of(Scope $scope, int $pageNodeId, string $lang): self
    {
        return $scope->objectFor(self::class, $pageNodeId . '#' . $lang, static fn(): self => self::build($scope, $pageNodeId, $lang));
    }

    private static function build(Scope $scope, int $pageNodeId, string $lang): self
    {
        $rows = $scope->rows(__DIR__ . '/BlockTree.sql', ['pageNodeId' => $pageNodeId], provisioner: new Provisioner($scope->connection));
        $texts = [];
        $textRows = $scope->rows(__DIR__ . '/BlockTree.texts.sql', ['pageNodeId' => $pageNodeId, 'lang' => $lang], provisioner: new Provisioner($scope->connection));
        foreach ($textRows->all(NodeText::class) as $text) {
            $nodeId = (int) $text->relationId('node');
            // the language of the tree wins over '*'
            if (!isset($texts[$nodeId][$text->fieldname]) || $text->languageIso !== '*') {
                $texts[$nodeId][$text->fieldname] = $text;
            }
        }

        $byId = [];
        $parentOf = [];
        foreach ($rows->records() as $record) {
            $node = $record[Node::class] ?? null;
            $block = $record[Block::class] ?? null;
            if (!$node instanceof Node || !$block instanceof Block) {
                continue;
            }
            $id = (int) $node->id;
            $byId[$id] = new BlockItem($node, $block, Definitions::get($block->template), $texts[$id] ?? []);
            $parentOf[$id] = (int) $node->relationId('parentNode');
        }

        $roots = [];
        foreach ($byId as $id => $item) {
            $parent = $byId[$parentOf[$id]] ?? null;
            if ($parent !== null) {
                $item->parent = $parent;
                $parent->children[] = $item;
            } elseif ($parentOf[$id] === $pageNodeId) {
                $roots[] = $item;
            }
            // anything else hangs below a page of its own; it is that page's
        }
        return new self($scope, $pageNodeId, $lang, $roots, $byId);
    }

    public function item(int $nodeId): ?BlockItem
    {
        return $this->byId[$nodeId] ?? null;
    }

    /**
     * The media hanging below an entry, in node order, those the user may
     * read — for the whole tree in one statement, at the first ask.
     *
     * @return list<Media>
     */
    public function mediaOf(int $nodeId): array
    {
        if ($this->media === null) {
            $this->media = [];
            foreach (MediaNodes::underParents($this->scope, array_keys($this->byId), false) as $parent => $rows) {
                foreach ($rows as $row) {
                    $medium = new Media($row);
                    if ($medium->readable) {
                        $this->media[$parent][] = $medium;
                    }
                }
            }
        }
        return $this->media[$nodeId] ?? [];
    }

    /** Every entry, depth first, in sibling order. @return list<BlockItem> */
    public function flat(): array
    {
        $flat = [];
        $walk = static function (array $items) use (&$walk, &$flat): void {
            foreach ($items as $item) {
                $flat[] = $item;
                $walk($item->children);
            }
        };
        $walk($this->roots);
        return $flat;
    }

    /** The sections, depth first. @return list<BlockItem> */
    public function sections(): array
    {
        return array_values(array_filter($this->flat(), static fn(BlockItem $item): bool => $item->kind === 'section'));
    }

    /** Is the name free on this page (apart from that node)? */
    public function nameIsFree(string $name, int $exceptNodeId = 0): bool
    {
        foreach ($this->byId as $id => $item) {
            if ($id !== $exceptNodeId && $item->name === $name) {
                return false;
            }
        }
        return true;
    }
}
