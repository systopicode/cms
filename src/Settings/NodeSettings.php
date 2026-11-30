<?php

declare(strict_types=1);

namespace Systopic\Cms\Settings;

use Systopic\Cms\Queries\SettingTree\Definition;
use Systopic\Cms\Queries\SettingValues\SettingValues;
use Systopic\Db\Scope;
use Systopic\Db\Type\Decimal;
use Systopic\System\Tables\Junctions\Model as NodeJunction;
use Systopic\System\Tables\Nodes\Model as Node;

/**
 * Writes the value a node carries for a setting — a page or a medium.
 *
 * The same two moves as the settings sidebar of Pages (`actions.settings.php`):
 * a select is the junction to the chosen option, an input or a checkbox is a
 * value on the declaration's one option. Without the sidebar's edit-conflict
 * guard: the media list writes one field per change and redraws nothing.
 *
 * Commits through the scope; a committed junction throws `SettingValues` away.
 */
final class NodeSettings
{
    /**
     * Point a select at one of its options, or at none (`$optionNodeId` 0).
     */
    public static function choose(Scope $scope, int $nodeId, Definition $select, int $optionNodeId): void
    {
        $values = SettingValues::of($scope, $nodeId, $select->nodeType);
        $uow = $scope->uow();
        foreach ($select->options as $option) {
            $existing = $values->junction($option->nodeId);
            if ($existing !== null) {
                $uow->remove($existing);
            }
        }
        if ($optionNodeId !== 0 && $select->optionByNodeId($optionNodeId) !== null) {
            $junction = new NodeJunction();
            $junction->node = Node::withId($nodeId);
            $junction->settingNode = Node::withId($optionNodeId);
            $uow->persist($junction);
        }
        $uow->commit();
    }

    /**
     * Store a value on an option (the one child of an input or a checkbox).
     * An empty value removes the row, so the default applies again.
     */
    public static function store(Scope $scope, int $nodeId, Definition $option, mixed $value): void
    {
        $values = SettingValues::of($scope, $nodeId, $option->nodeType);
        $junction = $values->junction($option->nodeId);
        $uow = $scope->uow();
        $value = is_string($value) ? trim($value) : $value;
        if ($value === null || $value === '') {
            if ($junction !== null) {
                $uow->remove($junction)->commit();
            }
            return;
        }
        if ($junction === null) {
            $junction = new NodeJunction();
            $junction->node = Node::withId($nodeId);
            $junction->settingNode = Node::withId($option->nodeId);
        }
        match ($option->datatype) {
            'int' => $junction->int = (int) $value,
            'decimal' => $junction->decimal = Decimal::from(self::number($value)),
            default => $junction->varchar = (string) $value,
        };
        $uow->persist($junction)->commit();
    }

    /** "1,5" is what people type in a German interface; the column wants 1.5. */
    public static function number(mixed $value): string
    {
        $number = str_replace(',', '.', trim((string) $value));
        if (!is_numeric($number)) {
            throw new \InvalidArgumentException('Enter a number, for example 1.5.');
        }
        return $number;
    }
}
