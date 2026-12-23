<?php
/**
 * Paragraphs.
 *
 * @var \Systopic\Cms\Blocks\BlockNode $this
 */
?>
<div class="cms-text"<?= $this->attributes(['data-variant' => $this->prop('variant')]) ?>><?= $this->field('body') ?></div>
