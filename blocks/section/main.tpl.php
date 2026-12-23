<?php
/**
 * A section: a named place on the page (`id` = its name) for the anchor and
 * the chapter menu. The label is not printed; a heading block is.
 *
 * @var \Systopic\Cms\Blocks\BlockNode $this
 */
?>
<section class="cms-section"<?= $this->attributes(['data-variant' => $this->prop('variant')]) ?>>
<?php $this->children(); ?>
</section>
