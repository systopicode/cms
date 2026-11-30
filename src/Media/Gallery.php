<?php

declare(strict_types=1);

namespace Systopic\Cms\Media;

use Systopic\Cms\Queries\SettingTree\Definition;
use Systopic\Cms\Queries\SettingTree\SettingTree;
use Systopic\Cms\Queries\SettingValues\SettingValues;
use Systopic\Cms\Settings\Files\UnknownNames;
use Systopic\Cms\Tables\Pages\Page;
use Systopic\Db\Scope;
use Systopic\System\Tables\Medias\Media;

/**
 * A media group read as a gallery: the first medium is the poster, the
 * others are the gallery.
 *
 *   $gallery = Gallery::of($page, 'main');
 *   $gallery->poster                  the first medium — the teaser picture
 *   $gallery->items                   the rest, in library order
 *   $gallery->settings($media)        name => value, the medium's own or the poster's
 *   $gallery->posterSettings()        name => value of the poster alone
 *   $gallery->choices('motion')       option key => what it stands for (motion presets)
 *
 * **The poster carries the settings of the whole gallery.** A value set on
 * the poster applies to every item that sets none itself; an item's own
 * value wins. The poster may set every field - those for pictures and those
 * for videos (a media setting can be for one kind, `Definition::forKinds`);
 * an item gets only the fields for its kind, so a picture's duration never
 * reaches a video. Every setting is nullable: NULL means nobody set anything and
 * the template (or its script) decides. A default declared in
 * admin/settings/media comes last, after the poster.
 *
 * Values by kind: a choice gives the key of the chosen option (`crossfade`),
 * a switch a bool, a number a float, a text a string. Fields of a setting
 * group appear under their own name.
 *
 * The Media Library list (admin/pages, media.tpl.php) follows the same rule
 * and shows the poster's value as placeholder of the other rows.
 */
final class Gallery
{
    /** @var array<int, SettingValues> media node id => what it carries */
    private array $values;

    /** @var list<Definition> the fields the group shows, groups flattened */
    public readonly array $fields;

    /**
     * @param list<Media> $media the group in library order
     */
    public function __construct(
        private readonly Scope $scope,
        public readonly string $group,
        array $media,
    ) {
        $this->poster = $media[0] ?? null;
        $this->items = array_slice($media, 1);
        $this->fields = self::fieldsFor($scope, $group);
        $ids = array_values(array_filter(array_map(static fn(Media $m): int => (int) $m->nodeId, $media)));
        $this->values = SettingValues::forNodes($scope, $ids, SettingTree::MEDIA);
    }

    public readonly ?Media $poster;

    /** @var list<Media> */
    public readonly array $items;

    /** The gallery of a page's media group. */
    public static function of(Page $page, string $group = 'main'): self
    {
        return new self(Scope::default(), $group, $page->medias->group($group)->all);
    }

    /** Nothing to play: no items beside the poster. */
    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * What a medium plays with: its own value, else the poster's, else the
     * declared default, else NULL.
     *
     * @return array<string, mixed>
     */
    public function settings(Media $media): array
    {
        $own = $this->ownSettings((int) $media->nodeId);
        $poster = $this->posterSettings();
        $kind = self::kindOf($media->type, $media->mimetype);
        $out = [];
        // only the fields for its kind: a picture's duration never reaches a video
        foreach (array_filter($this->fields, static fn(Definition $f): bool => $f->isVisibleForKind($kind)) as $field) {
            $out[$field->name] = $own[$field->name] ?? $poster[$field->name] ?? self::defaultOf($field);
        }
        return $out;
    }

    /** @return array<string, mixed> what the poster sets, NULL where it sets nothing */
    public function posterSettings(): array
    {
        return $this->poster === null ? [] : $this->ownSettings((int) $this->poster->nodeId);
    }

    /** @return array<string, mixed> what one medium sets itself */
    public function ownSettings(int $nodeId): array
    {
        $values = $this->values[$nodeId] ?? SettingValues::of($this->scope, $nodeId, SettingTree::MEDIA);
        $out = [];
        foreach ($this->fields as $field) {
            $out[$field->name] = self::valueOf($values, $field);
        }
        return $out;
    }

    /**
     * The options of a choice field: key => the value the option stands for
     * (NULL without one). `settings()` names the key; this says what it
     * means — e.g. `motion`: `['zoom_right' => '1 1.2, 0 0.5 1 0.5', …]`.
     *
     * @return array<string, ?string> empty when the group has no such choice
     */
    public function choices(string $name): array
    {
        foreach ($this->fields as $field) {
            if ($field->name === $name && $field->type === 'select') {
                $out = [];
                foreach ($field->options as $option) {
                    if ($option->name !== null) {
                        $out[$option->name] = $option->optionValue;
                    }
                }
                return $out;
            }
        }
        // Not in this group may be meant; not declared at all is noted (DEV).
        if (SettingTree::byName($this->scope, $name, SettingTree::MEDIA) === null) {
            UnknownNames::note($this->scope, SettingTree::MEDIA, $name);
        }
        return [];
    }

    /**
     * The fields a media group shows: top-level media settings visible
     * there, the fields of a setting group in its place.
     *
     * @return list<Definition>
     */
    public static function fieldsFor(Scope $scope, string $group, ?string $kind = null): array
    {
        $fields = [];
        foreach (SettingTree::load($scope, SettingTree::MEDIA) as $definition) {
            if ($definition->name === null || !$definition->isVisibleIn($group)) {
                continue;
            }
            foreach ($definition->type === 'group' ? $definition->options : [$definition] as $field) {
                if ($field->name !== null && in_array($field->type, ['input', 'checkbox', 'select'], true)
                    && ($kind === null || $field->isVisibleForKind($kind))) {
                    $fields[] = $field;
                }
            }
        }
        return $fields;
    }

    /**
     * The kind of a medium the media settings tell apart: `image`, `video`,
     * else `file`. By type and mime type, as the library stores them.
     */
    public static function kindOf(?string $type, ?string $mime): string
    {
        $mime = strtolower((string) $mime);
        return match (true) {
            $type === 'video' || str_starts_with($mime, 'video/') => 'video',
            $type === 'image' || str_starts_with($mime, 'image/') => 'image',
            default => 'file',
        };
    }

    /** What a node carries itself for a field — NULL when it sets nothing. */
    public static function valueOf(SettingValues $values, Definition $field): mixed
    {
        if ($field->type === 'select') {
            foreach ($field->options as $option) {
                if ($values->has($option->nodeId)) {
                    return $option->name;
                }
            }
            return null;
        }
        $option = $field->options[0] ?? $field;
        $junction = $values->junction($option->nodeId);
        if ($junction === null) {
            return null;
        }
        return self::plain(Definition::valueIn($junction, $option->datatype), $field);
    }

    private static function defaultOf(Definition $field): mixed
    {
        return $field->type === 'select' ? null : self::plain($field->default, $field);
    }

    private static function plain(mixed $value, Definition $field): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        return match (true) {
            $field->type === 'checkbox' => (bool) $value,
            $value instanceof \Systopic\Db\Type\Decimal => $value->toFloat(),
            default => $value,
        };
    }
}
