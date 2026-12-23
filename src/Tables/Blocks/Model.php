<?php

declare(strict_types=1);

namespace Systopic\Cms\Tables\Blocks;

use DateTimeImmutable;
use Systopic\Db\Schema\Col;
use Systopic\Db\Schema\Index;
use Systopic\Db\TableRow;
use Systopic\Db\Type\Text;
use Systopic\System\Tables\Nodes\Model as Node;
use Systopic\System\Tables\Users\Model as User;

/**
 * One section, layout or block of a page — `cms_blocks`.
 *
 * The node (`cms_nodes`, type `section`, `layout` or `block`) holds the place
 * in the tree; this row says what the node is and how it looks. Its texts are
 * rows of `cms_texts` (node, language, field name), its files media nodes
 * below it. Concept: `packages/cms/docs/content-structure.concept.md`.
 *
 * `props` and `place` are JSON objects, checked against the definition
 * (`Blocks\Definition`, from `block.json`) when written:
 *
 *  - `props` belong to the block itself (`{"frame":"left"}`);
 *  - `place` belongs to the block's place in its parent and is read by the
 *    parent layout (`{"span":6,"start":3}`). It stays when the block moves
 *    into a layout of another kind, which then reads only what it knows.
 */
final class Model extends TableRow
{
    public const TABLE  = 'blocks';
    public const PREFIX = 'block';

    /** The node this row describes — one row per node. */
    public ?Node $node {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /**
     * The page the node belongs to: the nearest page above it. A shortcut, so
     * the whole tree of a page comes in one query and a name is unique per
     * page. The operator keeps it right when a node moves.
     */
    public ?Node $pageNode {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** The definition: `section`, `layout/grid`, `quote_box` … */
    #[Col(length: 191)]
    public string $template = '' {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /**
     * Anchor and key: the `id` in the markup, the target of `section:` links,
     * the source key of an import. NULL or unique within the page.
     */
    #[Col(length: 191, index: Index::Plain)]
    public ?string $name = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** JSON object: the properties of the block. */
    public ?Text $props {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** JSON object: its placement in the parent layout. */
    public ?Text $place {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** Left out of the output; shown dimmed in the CMS. */
    public bool $isHidden = false {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    public ?User $createdUser {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    public ?User $modifiedUser {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    public ?DateTimeImmutable $createdDate {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    public ?DateTimeImmutable $modifiedDate {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }
}
