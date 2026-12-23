<?php

declare(strict_types=1);

namespace Systopic\Cms\Blocks;

use Stringable;
use Systopic\Cms\Pages\Fields\FieldOutput;
use Systopic\Cms\Pages\Route\Route;
use Systopic\Cms\Refs\Resolver;
use Systopic\Db\Scope;

/**
 * One text field of a block in a template: `<?= $this->field('quote') ?>`.
 *
 * Like a page field (`$page->text01`): the value in its tag on the site.
 * `text` is escaped, `html` goes through the reference resolver (`page:`,
 * `media:`). In the CMS an empty field shows its label, so the block can be
 * seen; the texts are edited in the sidebar (Layout, Element).
 *
 * `tag()` and `class()` return a copy.
 */
final class BlockField implements Stringable
{
    private ?string $tag = null;

    private ?string $class = null;

    public function __construct(
        public readonly BlockItem $item,
        public readonly string $name,
        public readonly string $lang,
    ) {}

    /** The stored value, as it is. */
    public string $raw { get => $this->item->text($this->name); }

    public bool $isHtml { get => ($this->item->definition?->fields[$this->name]['kind'] ?? 'text') === 'html'; }

    public bool $isVisible { get => trim(strip_tags($this->raw, '<img><video><iframe>')) !== ''; }

    /** Escaped text without tags. */
    public string $plain {
        get => htmlspecialchars(trim(html_entity_decode(strip_tags($this->raw), ENT_QUOTES | ENT_HTML5, 'UTF-8')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function tag(?string $tag): self
    {
        $copy = clone $this;
        $copy->tag = $tag;
        return $copy;
    }

    public function class(?string $class): self
    {
        $copy = clone $this;
        $copy->class = $class;
        return $copy;
    }

    public function __toString(): string
    {
        if (!$this->isVisible) {
            if (!FieldOutput::editing()) {
                return '';
            }
            $label = htmlspecialchars((string) ($this->item->definition?->fields[$this->name]['label'] ?? $this->name), ENT_QUOTES);
            return $this->wrap("<span class='cmsBlockEmptyField'>$label</span>");
        }
        $content = $this->isHtml
            ? (new Resolver(Scope::default(), Route::paramsFor($this->lang)))->render($this->raw)
            : nl2br(htmlspecialchars($this->raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
        return $this->wrap($content);
    }

    private function wrap(string $content): string
    {
        $tag = $this->tag ?? ($this->item->definition?->fields[$this->name]['tag'] ?? null);
        if ($tag === null || $tag === '') {
            return $content;
        }
        $tag = preg_replace('~[^a-z0-9]~', '', strtolower($tag));
        $class = $this->class !== null ? " class='" . htmlspecialchars($this->class, ENT_QUOTES) . "'" : '';
        return "<$tag$class>$content</$tag>";
    }
}
