<?php
/**
 * Below one another.
 *
 * @var \Systopic\Cms\Blocks\BlockNode $this
 */
?>
<div class="cms-stack"<?= $this->attributes(['data-gap' => $this->prop('gap'), 'data-variant' => $this->prop('variant')]) ?>>
<?php $this->children(); ?>
</div>
