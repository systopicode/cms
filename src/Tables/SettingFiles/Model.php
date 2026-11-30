<?php

declare(strict_types=1);

namespace Systopic\Cms\Tables\SettingFiles;

use DateTimeImmutable;
use Systopic\Db\Schema\Col;
use Systopic\Db\Schema\Index;
use Systopic\Db\TableRow;
use Systopic\Db\Type\Text;

/**
 * What this database last agreed with a settings file on — `cms_setting_files`,
 * one row per tree (`setting`, `mediaSetting`).
 *
 * The fingerprint (hash, mtime, size) says which file the database was last
 * brought into line with; as long as the file on disk still matches it, there
 * is nothing to reconcile. The base is that file's normalized content: the
 * third side of the three-way reconcile, the one that tells "added on this
 * stage" from "removed from the file" (settings-files.plan.md).
 *
 * The row lives in the database on purpose. It travels with a backup, so a
 * database restored from LIVE brings LIVE's base along and one reconcile runs.
 * A marker file next to the project would not notice a restore at all.
 *
 * Which installation wrote the row is part of it: after a restore the file
 * on DEV is often the very file LIVE reconciled with (same fingerprint), yet
 * LIVE's database may hold what DEV's file lacks. A row of another
 * installation is reconciled once, whatever the fingerprint says.
 *
 * Created by the provisioner on first use, no migration.
 */
final class Model extends TableRow
{
    public const TABLE  = 'setting_files';
    public const PREFIX = 'setting_file';

    /** SettingTree::PAGE or ::MEDIA. */
    #[Col(length: 32, index: Index::Unique)]
    public string $tree {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** The installation (`packages.system.instance`, `DEV.ojhome`, `LIVE`) that reconciled last. */
    #[Col(length: 64)]
    public ?string $instance = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** sha1 of the file text at the last reconcile. */
    #[Col(length: 40)]
    public ?string $hash = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** filemtime() then — the cheap test before the hash. */
    #[Col(unsigned: true)]
    public ?int $mtime = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    #[Col(unsigned: true)]
    public ?int $size = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** The file at the last reconcile, in the normal form of `Settings\Files\Document`. */
    #[Col(length: 16_777_215)]
    public ?Text $base = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /** What the last reconcile did, JSON (`Settings\Files\Reconciler`), for the note in the admin. */
    public ?Text $report = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    /**
     * DEV only: names code asked for that the tree does not declare (E9),
     * JSON `{name: {where, at}}` — for the note in the admin. Kept across
     * reconciles, emptied by dismissing the note.
     */
    public ?Text $unknown = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }

    public ?DateTimeImmutable $reconciledAt = null {
        get => $this->__get__(__PROPERTY__);
        set => $this->__set__(__PROPERTY__, $value);
    }
}
