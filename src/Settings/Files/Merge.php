<?php

declare(strict_types=1);

namespace Systopic\Cms\Settings\Files;

/**
 * The three-way reconcile of a settings tree — a pure function, no database,
 * no file system (settings-files.plan.md, "Abgleich").
 *
 *     $merge = Merge::of($base, $file, $db);
 *     $merge->actions;   // what to do to the database — never a delete
 *     $merge->file;      // what the file should say afterwards (DEV writes it)
 *     $merge->report;    // what happened, for the note in the admin
 *
 * - **base**: the file as it was at the last reconcile (`cms_setting_files`),
 *   NULL when this database has never been reconciled — then everything only
 *   in the database counts as added here.
 * - **file**: the file on disk now.
 * - **db**: the database now, exported (`Document::fromTree`).
 *
 * An entry is known by its path of names (`motion/zoom_right`); an entry
 * without a name by its place among the unnamed (`#1`), a repeated name by
 * its count (`name~2`). Per entry:
 *
 *     base file db
 *      –    ✓   –    new in the file           create in the db
 *      –    –   ✓    added on a stage          keep; into the file
 *      –    ✓   ✓    new on both sides         property by property, the file wins a conflict
 *      ✓    –   ✓    removed from the file     KEEP in the db, report (never delete)
 *      ✓    ✓   –    deleted on a stage        out of the file — unless the file changed
 *                                              it since: then the file wins, create again
 *      ✓    ✓   ✓    on all three              property by property:
 *                                              only the file changed → db takes it
 *                                              only the db changed   → file takes it
 *                                              both, differently     → the file wins, report
 *
 * The order of siblings is merged the same way: whichever side changed it
 * wins; both changed — the file's order, entries only in the database after.
 */
final class Merge
{
    /** Report kinds. */
    public const CREATED = 'created';
    public const ADDED_HERE = 'addedHere';
    public const REMOVED_FROM_FILE = 'removedFromFile';
    public const DELETED_HERE = 'deletedHere';
    public const CHANGED_IN_FILE = 'changedInFile';
    public const CHANGED_HERE = 'changedHere';
    public const CONFLICT = 'conflict';

    /** Keys that hold children; everything else of an entry is a property. */
    private const CONTAINERS = ['options', 'fields', 'children'];

    /**
     * @var list<array<string, mixed>> database actions, in the order to run them:
     *   ['op' => 'create', 'path' => string, 'parent' => ?string, 'entry' => array]  whole subtree
     *   ['op' => 'update', 'path' => string, 'props' => array<string, mixed>]        NULL removes
     *   ['op' => 'order',  'parent' => ?string, 'keys' => list<string>]             every sibling
     */
    public array $actions = [];

    /** @var list<array<string, mixed>> ['what' => self::*, 'path' => string, 'property'?, 'file'?, 'db'?] */
    public array $report = [];

    /** What the file should say now — DEV writes it. */
    public Document $file;

    /**
     * The base to store afterwards. It is the file the database now agrees
     * with, **plus** what the database keeps against the file (removed from
     * the file, still in the database) — so that the next reconcile, here or
     * on DEV after a backup, still knows it was removed and does not take it
     * for something added on a stage and put it back into the file.
     *
     * Where the file is written (DEV): the merged file plus the kept.
     * Where it is only read: the file as read plus the kept — what this stage
     * added stays out, so it is still "added here" when its backup reaches DEV.
     */
    public Document $baseWhenWriting;
    public Document $baseWhenReading;

    private function __construct() {}

    public static function of(?Document $base, Document $file, Document $db): self
    {
        if ($file->tree !== $db->tree || ($base !== null && $base->tree !== $file->tree)) {
            throw new \InvalidArgumentException('A merge needs three documents of the same tree.');
        }
        $merge = new self();
        [$merged, $writing, $reading] = $merge->level(
            $base === null ? null : self::keyed($base->settings),
            self::keyed($file->settings),
            self::keyed($db->settings),
            null,
        );
        $merge->file = Document::of($file->tree, $merged, 'merged settings');
        $merge->baseWhenWriting = Document::of($file->tree, $writing, 'base after the merge');
        $merge->baseWhenReading = Document::of($file->tree, $reading, 'base after the merge');
        return $merge;
    }

    /** The base to store: after writing the file (DEV) or after only reading it. */
    public function baseAfter(bool $fileWritten): Document
    {
        return $fileWritten ? $this->baseWhenWriting : $this->baseWhenReading;
    }

    /** Nothing to do to the database. */
    public function isClean(): bool
    {
        return $this->actions === [];
    }

    /** The file differs from what it should say now. */
    public function changesFile(Document $file): bool
    {
        return !$this->file->equals($file);
    }

    // ------------------------------------------------------------ one level of siblings

    /**
     * Merge the children of one parent; record what the database needs.
     *
     * @param array<string, array>|null $b keyed entries, NULL: no base at all
     * @param array<string, array>      $f
     * @param array<string, array>      $d
     * @return array{list<array>, list<array>, list<array>} in order: the merged
     *         file, the base when writing it, the base when only reading it
     */
    private function level(?array $b, array $f, array $d, ?string $parent): array
    {
        $merged = [];    // the file
        $writing = [];   // base where the file is written
        $reading = [];   // base where it is only read
        $created = [];
        foreach (array_unique([...array_keys($f), ...array_keys($d), ...array_keys($b ?? [])]) as $key) {
            $key = (string) $key;
            $path = $parent === null ? $key : $parent . '/' . $key;
            $inB = isset($b[$key]);
            $inF = isset($f[$key]);
            $inD = isset($d[$key]);

            if ($inF && !$inD && !$inB) {                       // new in the file
                $merged[$key] = $writing[$key] = $reading[$key] = $f[$key];
                $created[] = $key;
                $this->actions[] = ['op' => 'create', 'path' => $path, 'parent' => $parent, 'entry' => $f[$key]];
                $this->note(self::CREATED, $path);
            } elseif (!$inF && $inD && !$inB) {                 // added on a stage
                $merged[$key] = $writing[$key] = $d[$key];
                $this->note(self::ADDED_HERE, $path);
            } elseif (!$inF && $inD) {                          // removed from the file
                $writing[$key] = $reading[$key] = $d[$key];
                $this->note(self::REMOVED_FROM_FILE, $path);
            } elseif ($inF && !$inD) {                          // deleted on a stage
                if (self::same($b[$key], $f[$key])) {
                    $reading[$key] = $f[$key];
                    $this->note(self::DELETED_HERE, $path);
                } else {
                    $merged[$key] = $writing[$key] = $reading[$key] = $f[$key];
                    $created[] = $key;
                    $this->actions[] = ['op' => 'create', 'path' => $path, 'parent' => $parent, 'entry' => $f[$key]];
                    $this->note(self::CONFLICT, $path, 'entry', 'changed', 'deleted');
                }
            } elseif ($inF && $inD) {                           // on both sides
                [$merged[$key], $writing[$key], $reading[$key]] = $this->entry($inB ? $b[$key] : null, $f[$key], $d[$key], $path);
            }
            // only in the base: gone everywhere, nothing to do
        }

        $fKeys = array_map('strval', array_keys($f));
        $dKeys = array_map('strval', array_keys($d));
        $members = array_map('strval', array_keys($merged));
        $order = $this->order($b === null ? null : array_map('strval', array_keys($b)), $fKeys, $dKeys, $members, $parent);

        // The database: the merged order, and what it keeps against the file
        // stays after the sibling it follows there. Creating appends. The
        // base where the file is written has exactly the database's order.
        $dbTarget = self::weave($order, $dKeys, array_map('strval', array_keys($writing)));
        if (count($dbTarget) > 1 && $dbTarget !== [...$dKeys, ...$created]) {
            $this->actions[] = ['op' => 'order', 'parent' => $parent, 'keys' => $dbTarget];
        }
        $readOrder = self::weave($fKeys, $dKeys, array_map('strval', array_keys($reading)));

        $pick = static fn(array $entries, array $keys): array => array_map(static fn(string $k): array => $entries[$k], $keys);
        return [$pick($merged, $order), $pick($writing, $dbTarget), $pick($reading, $readOrder)];
    }

    /**
     * One entry on both sides: its properties, then its children.
     *
     * @return array{array, array, array} the merged entry, and the entry of
     *         each base: merged properties (writing) or the file's (reading)
     */
    private function entry(?array $b, array $f, array $d, string $path): array
    {
        $out = [];
        $update = [];
        $props = array_unique([...self::props($f), ...self::props($d), ...($b === null ? [] : self::props($b))]);
        foreach ($props as $prop) {
            $fv = $f[$prop] ?? null;
            $dv = $d[$prop] ?? null;
            $bv = $b[$prop] ?? null;
            if ($fv === $dv) {
                $value = $fv;
            } elseif ($fv === $bv) {                          // only the database changed it
                $value = $dv;
                $this->note(self::CHANGED_HERE, $path, $prop, $fv, $dv);
            } elseif ($dv === $bv) {                          // only the file changed it
                $value = $fv;
                $update[$prop] = $fv;
                $this->note(self::CHANGED_IN_FILE, $path, $prop, $fv, $dv);
            } else {                                          // both, differently: the file wins
                $value = $fv;
                $update[$prop] = $fv;
                $this->note(self::CONFLICT, $path, $prop, $fv, $dv);
            }
            if ($value !== null) {
                $out[$prop] = $value;
            }
        }
        if ($update !== []) {
            $this->actions[] = ['op' => 'update', 'path' => $path, 'props' => $update];
        }

        // Children follow the merged form: a choice has options, a group
        // fields, a raw entry children, a plain field none (its hidden value
        // child is not part of the file).
        $writing = $out;
        $reading = array_diff_key($f, array_flip(self::CONTAINERS));
        $container = self::containerOf($out);
        if ($container !== null) {
            [$merged, $writingChildren, $readingChildren] = $this->level(
                $b === null ? null : self::keyed(self::childrenOf($b)),
                self::keyed(self::childrenOf($f)),
                self::keyed(self::childrenOf($d)),
                $path,
            );
            if ($merged !== []) {
                $out[$container] = $merged;
            }
            if ($writingChildren !== []) {
                $writing[$container] = $writingChildren;
            }
            $readContainer = self::containerOf($reading);
            if ($readingChildren !== [] && $readContainer !== null) {
                $reading[$readContainer] = $readingChildren;
            }
        }
        return [self::ordered($out), self::ordered($writing), self::ordered($reading)];
    }

    // ------------------------------------------------------------ helpers

    /**
     * Entries by key: the name, `#n` for the n-th unnamed, `name~n` for the
     * n-th repeat of a name.
     *
     * @param list<array<string, mixed>> $entries
     * @return array<string, array<string, mixed>>
     */
    private static function keyed(array $entries): array
    {
        $keys = self::keys(array_map(static fn(array $entry): ?string => $entry['name'] ?? null, $entries));
        return array_combine($keys, $entries) ?: [];
    }

    /**
     * The keys of siblings with these names, in their order — the same rule
     * wherever a path is resolved (`Apply` finds the rows of an action by it).
     *
     * @param list<?string> $names
     * @return list<string>
     */
    public static function keys(array $names): array
    {
        $out = [];
        $seen = [];
        $unnamed = 0;
        foreach ($names as $name) {
            if ($name === null) {
                $out[] = '#' . (++$unnamed);
            } else {
                $seen[$name] = ($seen[$name] ?? 0) + 1;
                $out[] = $seen[$name] === 1 ? $name : $name . '~' . $seen[$name];
            }
        }
        return $out;
    }

    /**
     * The merged order of siblings, compared on the keys all sides share: the
     * side that changed it wins; both, differently — the file. Keys only one
     * side has are woven in after the sibling they follow there.
     *
     * @param list<string>|null $b
     * @param list<string> $f
     * @param list<string> $d
     * @param list<string> $members the merged keys
     * @return list<string>
     */
    private function order(?array $b, array $f, array $d, array $members, ?string $parent): array
    {
        $common = array_values(array_intersect($members, $f, $d, $b ?? $f));
        $only = static fn(array $list): array => array_values(array_intersect($list, $common));
        [$fo, $do, $bo] = [$only($f), $only($d), $b === null ? null : $only($b)];
        $path = $parent ?? '';
        if ($fo === $do) {
            return self::weave($f, $d, $members);
        }
        if ($bo !== null && $fo === $bo) {                    // only the database reordered
            $this->note(self::CHANGED_HERE, $path, 'order', $fo, $do);
            return self::weave($d, $f, $members);
        }
        if ($bo !== null && $do === $bo) {                    // only the file reordered
            $this->note(self::CHANGED_IN_FILE, $path, 'order', $fo, $do);
        } else {
            $this->note(self::CONFLICT, $path, 'order', $fo, $do);
        }
        return self::weave($f, $d, $members);
    }

    /**
     * `$primary` filtered to `$members`, then every member only `$secondary`
     * has, placed after its nearest predecessor there (first when it has none).
     *
     * @param list<string> $primary
     * @param list<string> $secondary
     * @param list<string> $members
     * @return list<string>
     */
    private static function weave(array $primary, array $secondary, array $members): array
    {
        $out = array_values(array_intersect($primary, $members));
        foreach ($secondary as $index => $key) {
            if (!in_array($key, $members, true) || in_array($key, $out, true)) {
                continue;
            }
            $pos = 0;
            for ($i = $index - 1; $i >= 0; $i--) {
                $found = array_search($secondary[$i], $out, true);
                if ($found !== false) {
                    $pos = $found + 1;
                    break;
                }
            }
            array_splice($out, $pos, 0, [$key]);
        }
        foreach ($members as $key) {
            if (!in_array($key, $out, true)) {
                $out[] = $key;
            }
        }
        return $out;
    }

    /** @return list<string> */
    private static function props(array $entry): array
    {
        return array_values(array_diff(array_keys($entry), self::CONTAINERS));
    }

    /** @return list<array<string, mixed>> */
    private static function childrenOf(array $entry): array
    {
        foreach (self::CONTAINERS as $container) {
            if (isset($entry[$container])) {
                return $entry[$container];
            }
        }
        return [];
    }

    /** Where an entry of this form keeps its children; NULL for a plain field. */
    private static function containerOf(array $entry): ?string
    {
        // An option has no kind either and lands on 'children' — it has none,
        // so nothing is added to it.
        return match ($entry['kind'] ?? null) {
            'choice' => 'options',
            'group' => 'fields',
            null => 'children',
            default => null,
        };
    }

    /** The key order of the file form, whatever order the merge produced. */
    private static function ordered(array $entry): array
    {
        $order = ['name', 'kind', 'type', 'datatype', 'label', 'description', 'visibleIn', 'forKinds', 'default', 'value', 'options', 'fields', 'children'];
        $out = [];
        foreach ($order as $key) {
            if (array_key_exists($key, $entry)) {
                $out[$key] = $entry[$key];
            }
        }
        return $out;
    }

    private static function same(array $a, array $b): bool
    {
        return Json::encode($a) === Json::encode($b);
    }

    private function note(string $what, string $path, ?string $property = null, mixed $file = null, mixed $db = null): void
    {
        $item = ['what' => $what, 'path' => $path];
        if ($property !== null) {
            $item['property'] = $property;
            $item['file'] = $file;
            $item['db'] = $db;
        }
        $this->report[] = $item;
    }
}
