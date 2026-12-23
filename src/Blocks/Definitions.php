<?php

declare(strict_types=1);

namespace Systopic\Cms\Blocks;

/**
 * Every section, layout and block there is: the `block.json` files below the
 * blocks roots, last wins.
 *
 *     packages/cms/blocks/              the CMS: section, layout/*, text, heading, page_teaser
 *     <project>/templates/blocks/       the project: its own blocks, and overrides by name
 *
 * A name is the folder path below its root (`layout/grid`). Read once per
 * request.
 */
final class Definitions
{
    /** @var array<string, Definition>|null */
    private static ?array $all = null;

    /** @var list<array{0: string, 1: string}> extra roots: [dir, origin] (tests, packages) */
    private static array $extraRoots = [];

    /** The roots, first to last: later ones win. @return list<array{0: string, 1: string}> */
    public static function roots(): array
    {
        $roots = [[dirname(__DIR__, 2) . '/blocks', 'cms'], ...self::$extraRoots];
        $project = \fs::$projectRoot ?? null;
        if ($project) {
            $roots[] = [rtrim(\fs::toNative((string) $project), '/\\') . '/templates/blocks', 'project'];
        }
        return $roots;
    }

    /** Another root, after the CMS and before the project. */
    public static function addRoot(string $dir, string $origin): void
    {
        self::$extraRoots[] = [$dir, $origin];
        self::$all = null;
    }

    /** @return array<string, Definition> name => definition, sorted by label within kind */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        $all = [];
        foreach (self::roots() as [$dir, $origin]) {
            foreach (self::scan($dir) as $name => $folder) {
                $source = (string) file_get_contents($folder . '/block.json');
                $json = json_decode($source, true);
                if (!is_array($json)) {
                    throw new \UnexpectedValueException("$folder/block.json is not a JSON object.");
                }
                $json = self::optionMaps($json, json_decode($source, false));
                $all[$name] = Definition::fromJson($name, $json, $folder, $origin);
            }
        }
        $order = array_flip(Definition::KINDS);
        uasort($all, static fn(Definition $a, Definition $b): int
            => [$order[$a->kind], $a->label] <=> [$order[$b->kind], $b->label]);
        return self::$all = $all;
    }

    /**
     * Choice options written as an object keep their keys: `{"0": "None",
     * "1": "One"}` decodes to a PHP list and would read as `["None", "One"]`.
     * Such an object becomes a list of `{"name": key, "label": value}`.
     *
     * @param array<string, mixed> $json the file decoded to arrays
     * @param mixed $objects the same file decoded to objects
     * @return array<string, mixed>
     */
    private static function optionMaps(array $json, mixed $objects): array
    {
        foreach (['props', 'place'] as $group) {
            foreach ((array) ($objects->$group ?? []) as $name => $spec) {
                if (isset($spec->options) && $spec->options instanceof \stdClass) {
                    $pairs = [];
                    foreach (get_object_vars($spec->options) as $value => $label) {
                        $pairs[] = ['name' => (string) $value, 'label' => (string) $label];
                    }
                    $json[$group][$name]['options'] = $pairs;
                }
            }
        }
        return $json;
    }

    public static function get(string $name): ?Definition
    {
        return self::all()[$name] ?? null;
    }

    /**
     * What may be placed under a page (null) or an entry of that definition.
     *
     * @return array<string, Definition>
     */
    public static function fitting(?Definition $parent): array
    {
        return array_filter(self::all(), static fn(Definition $d): bool => $d->fitsUnder($parent));
    }

    /** Forget what was read (tests). */
    public static function reset(): void
    {
        self::$all = null;
    }

    /**
     * Folders with a block.json, two levels deep: `text`, `layout/grid`.
     *
     * @return array<string, string> name => folder
     */
    private static function scan(string $root): array
    {
        if (!is_dir($root)) {
            return [];
        }
        $found = [];
        foreach (scandir($root) ?: [] as $first) {
            if ($first[0] === '.' || !is_dir("$root/$first")) {
                continue;
            }
            if (is_file("$root/$first/block.json")) {
                $found[$first] = "$root/$first";
                continue;
            }
            foreach (scandir("$root/$first") ?: [] as $second) {
                if ($second[0] !== '.' && is_file("$root/$first/$second/block.json")) {
                    $found["$first/$second"] = "$root/$first/$second";
                }
            }
        }
        ksort($found);
        return $found;
    }
}
