<?php
/**
 * A grid of n columns; each child says how many it spans and where it
 * starts (`data-span`, `data-start`). The stylesheet maps the attributes.
 *
 * @var \Systopic\Cms\Blocks\BlockNode $this
 */
?>
<div class="cms-grid"<?= $this->attributes([
    'data-columns' => (int) ($this->prop('columns') ?: \Systopic\Cms\Blocks\Layout::columns()),
    'data-gap' => $this->prop('gap'),
    'data-variant' => $this->prop('variant'),
]) ?>>
<?php $this->children(); ?>
</div>
