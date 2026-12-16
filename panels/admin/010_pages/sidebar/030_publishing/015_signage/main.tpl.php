<?php
$page = $this->pages()->page;
$row = $page->row;
$publishing = \Systopic\Cms\Pages\PublishingState::of($row !== null, (bool) $page->node->isTrashed,
    (bool) $row?->isPublished, $row?->startPublishing, $row?->endPublishing);
\Systopic\Signage\Gui\PageLinks::sidebar($this->sidebar()->signageGroups(), (int) $page->id,
    $publishing['public'] && \Systopic\Cms\Pages\PageAccess::mayEdit($page));
