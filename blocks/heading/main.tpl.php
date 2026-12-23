<?php
/**
 * A heading, h1 to h4.
 *
 * @var \Systopic\Cms\Blocks\BlockNode $this
 */
$level = max(1, min(4, (int) $this->prop('level', 2)));
?>
<h<?= $level ?> class="cms-heading"<?= $this->attributes(['data-variant' => $this->prop('variant')]) ?>><?= $this->field('text') ?></h<?= $level ?>>
