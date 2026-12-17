<?php
declare(strict_types=1);

namespace Systopic\Cms\Pages;

use Systopic\Cms\Tables\Pages\Model;
use Systopic\Cms\Tables\Pages\Operator;
use Systopic\Db\Extractor;
use Systopic\System\Auth\Approval;

/** Sidebar, editor and tree must authorise the same page revision. */
final class PublicationApproval
{
    public static function revision(Model $row): string
    {
        $state = [];
        foreach ([...Operator::CONTENT, 'id', 'languageIso', 'isPublished', 'startPublishing', 'endPublishing'] as $name) {
            $state[$name] = Extractor::toDb($row->$name ?? null);
        }
        return hash('sha256', serialize($state));
    }

    public static function check(Model $row, int $node, string $field, mixed $value): bool
    {
        if (!Approval::required()) return true;
        $property = Operator::propertyOf($field);
        if ($property === null) return false;
        $toggle = $field === 'is_published';
        $schedule = in_array($field, ['start_publishing', 'end_publishing'], true);
        if (!$toggle && !$schedule && !$row->isPublished) return true;
        $next = Extractor::toDb(Operator::convert($property, $value));
        if ($next === Extractor::toDb($row->$property ?? null)) return true;
        $action = $toggle ? ($next ? 'pages.publish' : 'pages.unpublish')
            : ($schedule ? 'pages.schedule' : 'pages.live');
        $target = ['node'=>$node, 'page'=>(int)$row->id, 'language'=>$row->languageIso,
            'title'=>mb_substr(preg_replace('/[\p{C}\p{Z}]+/u', ' ', (string)$row->label), 0, 110)];
        if (!$toggle) $target['field'] = $field;
        if ($schedule) $target['time'] = $next ?? 'Remove limit';
        return Approval::change($action, $target, [self::revision($row), $next]);
    }
}
